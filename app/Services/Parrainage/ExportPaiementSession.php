<?php

namespace App\Services\Parrainage;

use App\Models\BeneficiaireSession;
use App\Models\Commune;
use App\Models\Ecole;
use App\Models\Oev;
use App\Models\Province;
use App\Models\Region;
use App\Models\SessionParrainage;
use App\Support\Perimetre;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Fichier Excel du paiement d'une session (onglet « Paiement ») : feuilles et colonnes choisies par
 * l'utilisateur, mêmes données que l'onglet (dont la réception des fonds). Conçu pour être lu sans explication :
 *  - « Résumé » (toujours en premier) : chiffres clés, contenu du fichier et définitions des montants ;
 *  - « Par établissement » : un bandeau par région, ses établissements, le total de la région, puis le total général ;
 *  - « Par région » : établissements, OEV, à verser, reçu, reste ;
 *  - nominatif : une feuille par région ; un bandeau par établissement (banque, RIB, nombre d'OEV, montant),
 *    ses OEV numérotés, puis le total de l'établissement.
 */
class ExportPaiementSession
{
    public const FEUILLES = [
        'etablissements' => 'Par établissement',
        'regions' => 'Par région',
        'nominatif' => 'Liste nominative (une feuille par région)',
    ];

    public const COLONNES = [
        'etablissements' => [
            'region' => 'Région', 'province' => 'Province', 'commune' => 'Commune', 'etablissement' => 'Établissement',
            'nature' => 'Nature', 'banque' => 'Banque', 'rib' => 'RIB', 'nombre_oev' => 'Nombre d’OEV',
            'montant' => 'Montant à verser (FCFA)', 'paiement' => 'Paiement', 'reference' => 'Référence du virement',
        ],
        'regions' => [
            'region' => 'Région', 'nombre_etablissements' => 'Établissements', 'etablissements_payes' => 'Établissements payés',
            'nombre_oev' => 'Nombre d’OEV', 'montant' => 'À verser (FCFA)', 'montant_paye' => 'Reçu (FCFA)', 'reste' => 'Reste (FCFA)',
        ],
        'nominatif' => [
            'numero' => 'N°', 'province' => 'Province', 'etablissement' => 'Établissement', 'banque' => 'Banque', 'rib' => 'RIB',
            'code' => 'Code OEV', 'nom' => 'Nom', 'prenom' => 'Prénom(s)', 'sexe' => 'Sexe', 'date_naissance' => 'Date de naissance',
            'commune' => 'Commune de l’OEV', 'type_appui' => 'Type d’appui', 'classe' => 'Classe ou filière',
            'tuteur' => 'Parent / tuteur', 'telephone_tuteur' => 'Téléphone du tuteur',
            'frais_reels' => 'Frais réels (FCFA)', 'montant_retenu' => 'Montant retenu (FCFA)',
        ],
    ];

    /** Toujours présentes : elles portent les totaux. */
    public const OBLIGATOIRES = [
        'etablissements' => ['etablissement', 'nombre_oev', 'montant'],
        'regions' => ['region', 'montant'],
        'nominatif' => ['numero', 'nom', 'montant_retenu'],
    ];

    public const PAR_DEFAUT = [
        'etablissements' => ['region', 'province', 'etablissement', 'banque', 'rib', 'nombre_oev', 'montant', 'paiement'],
        'regions' => ['region', 'nombre_etablissements', 'nombre_oev', 'montant', 'montant_paye', 'reste'],
        'nominatif' => ['code', 'nom', 'prenom', 'sexe', 'classe', 'frais_reels', 'montant_retenu'],
    ];

    private const MONTANTS = ['montant', 'montant_paye', 'reste', 'frais_reels', 'montant_retenu'];

    /** Colonnes de nombres : le libellé d'un total s'écrit juste avant la première d'entre elles (ou d'un montant). */
    private const NOMBRES = ['nombre_oev', 'nombre_etablissements', 'etablissements_payes'];

    /** Libellé des bénéficiaires sans établissement (exclus du nombre d'établissements par région). */
    private const SANS_ETABLISSEMENT = 'Établissement non renseigné';

    public function __construct(private readonly PaiementsParrainage $paiements)
    {
    }

    /**
     * Colonnes choisies d'une feuille, dans l'ordre du catalogue, avec les obligatoires.
     *
     * @return array<string, string>
     */
    public static function colonnes(string $feuille, ?array $choix): array
    {
        $cles = array_merge($choix ?? self::PAR_DEFAUT[$feuille], self::OBLIGATOIRES[$feuille]);

        return array_intersect_key(self::COLONNES[$feuille], array_flip(array_map('strval', $cles)));
    }

    /** Nombre de lignes de la liste nominative (contrôle de taille avant de préparer le fichier). */
    public function nombreNominatif(SessionParrainage $session, Perimetre $zone, array $f): int
    {
        return (int) \Illuminate\Support\Facades\DB::query()->fromSub($this->paiements->parEtablissement($session, $zone, $f), 'x')->sum('x.nombre_oev');
    }

    /**
     * Feuilles du classeur.
     *
     * @param  array<string, array<string, string>>  $colonnes  feuille => colonnes choisies (feuilles retenues seulement)
     */
    public function feuilles(SessionParrainage $session, Perimetre $zone, array $f, array $colonnes): array
    {
        $regions = Region::pluck('nom', 'id');
        $provinces = Province::pluck('nom', 'id');
        $etablissements = $this->paiements->parEtablissement($session, $zone, $f)->get()
            ->map(fn ($e) => $this->ligneEtablissement($e, $regions, $provinces))
            ->sortBy([['region', 'asc'], ['province', 'asc'], ['etablissement', 'asc']])
            ->values();

        $feuilles = [];
        $contenu = [];
        if (isset($colonnes['etablissements'])) {
            $feuilles[] = ['titre' => 'Par établissement', 'colonnes' => $colonnes['etablissements'], 'montants' => self::MONTANTS, 'nombres' => self::NOMBRES,
                'alerte' => 'rib_manquant', 'lignes' => $this->avecSousTotaux($etablissements)];
            $contenu['Par établissement'] = 'Les établissements à payer, région par région : banque, RIB, nombre d’OEV, montant à verser et état du paiement. Total de chaque région, puis total général.';
        }
        if (isset($colonnes['regions'])) {
            $feuilles[] = ['titre' => 'Par région', 'colonnes' => $colonnes['regions'], 'montants' => self::MONTANTS, 'nombres' => self::NOMBRES,
                'lignes' => $this->lignesRegions($etablissements)];
            $contenu['Par région'] = 'Une ligne par région : établissements, OEV, montant à verser, déjà reçu et reste à verser.';
        }
        if (isset($colonnes['nominatif'])) {
            foreach ($this->nominatif($session, $zone, $f, $regions, $provinces)->groupBy('region') as $region => $oevs) {
                $feuilles[] = ['titre' => $region, 'colonnes' => $colonnes['nominatif'], 'montants' => self::MONTANTS, 'nombres' => self::NOMBRES,
                    'lignes' => $this->avecSousTotauxNominatif($region, $oevs)];
            }
            $contenu['Une feuille par région'] = 'La liste nominative des OEV de la région, établissement par établissement (bandeau vert : banque, RIB, nombre d’OEV, montant), avec le total de chaque établissement.';
        }

        array_unshift($feuilles, ['titre' => 'Résumé', 'resume' => $this->resume($session, $etablissements, $contenu)]);

        return $feuilles;
    }

    /** Feuille « Résumé » : chiffres clés, contenu du fichier et définitions. */
    private function resume(SessionParrainage $session, Collection $etablissements, array $contenu): array
    {
        $avecEtablissement = $etablissements->where('etablissement', '!=', self::SANS_ETABLISSEMENT);
        $montant = (int) $etablissements->sum('montant');
        $recu = (int) $etablissements->where('paye', true)->sum('montant');
        $plafond = $session->plafond_beneficiaire === null ? 'sans plafond' : 'au plus ' . \App\Support\Montant::fcfa($session->plafond_beneficiaire) . ' par OEV';

        return [
            'chiffres' => array_filter([
                'OEV à payer' => (int) $etablissements->sum('nombre_oev'),
                'Établissements' => $avecEtablissement->count(),
                'Montant total à verser (FCFA)' => $montant,
                'Déjà reçu par les établissements (FCFA)' => $recu,
                'Reste à verser (FCFA)' => $montant - $recu,
                'Établissements sans RIB (à compléter)' => $avecEtablissement->where('rib_manquant', true)->count() ?: null,
                'OEV sans établissement (ne peuvent pas être payés)' => (int) $etablissements->where('etablissement', self::SANS_ETABLISSEMENT)->sum('nombre_oev') ?: null,
            ], fn ($v) => $v !== null),
            'contenu' => $contenu,
            'definitions' => [
                'Montant retenu' => "Montant payé pour un OEV : ses frais réels de scolarité ou de formation, {$plafond} (plafond de la session).",
                'Frais réels' => 'Frais demandés par l’établissement pour l’OEV.',
                'Montant à verser' => 'Somme des montants retenus des OEV d’un établissement : c’est le montant à virer sur son compte.',
                'Paiement' => '« Reçu le … » quand la réception des fonds a été confirmée ; sinon « À payer ».',
                'RIB manquant (ligne rouge)' => 'L’établissement ne peut pas être payé tant que son RIB n’est pas renseigné (Listes validées, par le DR).',
                'Chèque trésor' => 'Établissement sans compte bancaire : il est payé par chèque du Trésor.',
                self::SANS_ETABLISSEMENT => 'OEV dont l’école ou le centre n’est pas encore connu : à compléter avant le paiement.',
            ],
        ];
    }

    private function ligneEtablissement(object $e, Collection $regions, Collection $provinces): array
    {
        $rib = self::ribAffiche($e);

        return [
            'niveau' => null,
            'region' => $regions[$e->region_id] ?? 'Région non renseignée',
            'province' => $provinces[$e->province_id] ?? '',
            'commune' => $e->commune,
            'etablissement' => $e->etablissement_id ? $e->nom : self::SANS_ETABLISSEMENT,
            'nature' => $e->etablissement_id ? (Ecole::NATURES[$e->nature] ?? '') : '',
            'banque' => $e->banque,
            'rib' => $e->etablissement_id ? ($rib ?? 'RIB manquant') : '',
            'rib_manquant' => $e->etablissement_id && $rib === null,
            'nombre_oev' => (int) $e->nombre_oev,
            'montant' => (int) $e->montant,
            'paye' => $e->paiement_id !== null,
            'paiement' => match (true) {
                (bool) $e->paiement_id => 'Reçu le ' . Carbon::parse($e->recu_le)->format('d/m/Y'),
                $e->etablissement_id && $rib === null => 'À payer (RIB manquant)',
                (bool) $e->etablissement_id => 'À payer',
                default => 'Établissement à renseigner',
            },
            'reference' => $e->reference,
        ];
    }

    /** RIB d'un établissement payé, « Chèque trésor » s'il est payé ainsi, null s'il manque. */
    private static function ribAffiche(object $e): ?string
    {
        return match (true) {
            ($e->mode_paiement ?? null) === Ecole::PAIEMENT_CHEQUE_TRESOR => Ecole::LIBELLE_CHEQUE_TRESOR,
            $e->rib === null || $e->rib === '' => null,
            default => $e->rib,
        };
    }

    /** Établissements région par région (bandeau, établissements, total de la région), puis le total général. */
    private function avecSousTotaux(Collection $etablissements): array
    {
        $total = fn (string $libelle, Collection $lignes, string $niveau) => [
            'niveau' => $niveau, 'libelle' => $libelle,
            'nombre_oev' => $lignes->sum('nombre_oev'), 'montant' => $lignes->sum('montant'),
        ];
        $lignes = [];
        foreach ($etablissements->groupBy('region') as $region => $parRegion) {
            $lignes[] = ['niveau' => 'groupe', 'libelle' => "Région {$region} — " . self::nombreEtablissements($parRegion) . ', '
                . $parRegion->sum('nombre_oev') . ' OEV, ' . \App\Support\Montant::fcfa($parRegion->sum('montant')) . ' à verser'];
            array_push($lignes, ...$parRegion->all());
            $lignes[] = $total("Total région {$region}", $parRegion, 'sous_total');
        }
        $lignes[] = $total('Total général', $etablissements, 'total');

        return $lignes;
    }

    private static function nombreEtablissements(Collection $etablissements): string
    {
        $n = $etablissements->where('etablissement', '!=', self::SANS_ETABLISSEMENT)->count();

        return $n ? $n . ' établissement' . ($n > 1 ? 's' : '') : 'aucun établissement renseigné';
    }

    private function lignesRegions(Collection $etablissements): array
    {
        $ligne = fn (string $libelle, Collection $e, ?string $niveau) => [
            'niveau' => $niveau,
            'libelle' => $libelle,
            'region' => $libelle,
            'nombre_etablissements' => $e->where('etablissement', '!=', self::SANS_ETABLISSEMENT)->count(),
            'etablissements_payes' => $e->where('paye', true)->count(),
            'nombre_oev' => $e->sum('nombre_oev'),
            'montant' => $e->sum('montant'),
            'montant_paye' => $e->where('paye', true)->sum('montant'),
            'reste' => $e->where('paye', false)->sum('montant'),
        ];
        $lignes = $etablissements->groupBy('region')->map(fn ($e, $region) => $ligne($region, $e, null))->values()->all();
        $lignes[] = $ligne('Total', $etablissements, 'total');

        return $lignes;
    }

    /** OEV retenus, avec leur établissement, rangés par région, province, établissement puis nom. */
    private function nominatif(SessionParrainage $session, Perimetre $zone, array $f, Collection $regions, Collection $provinces): Collection
    {
        $etablissements = $this->paiements->parEtablissement($session, $zone, $f)->get()
            ->mapWithKeys(fn ($e) => [($e->etablissement_id ?? 0) . '-' . $e->region_id => $e]);
        $lignes = BeneficiaireSession::retenus()
            ->where('beneficiaires_session.session_parrainage_id', $session->id)
            ->whereHas('oev', fn ($q) => $zone->appliquer($q))
            ->join('oevs as o', 'o.id', '=', 'beneficiaires_session.oev_id')
            ->leftJoin('ecoles as e', 'e.id', '=', 'beneficiaires_session.etablissement_id')
            ->leftJoin('communes as c', 'c.id', '=', 'e.commune_id')
            ->leftJoin('provinces as pr', 'pr.id', '=', 'c.province_id')
            ->toBase()
            ->selectRaw('beneficiaires_session.etablissement_id, COALESCE(pr.region_id, beneficiaires_session.region_id) as region_id,
                beneficiaires_session.type_appui, beneficiaires_session.frais_reels, beneficiaires_session.montant_retenu,
                o.code, o.nom, o.prenom, o.sexe, o.date_naissance, o.commune_id, o.classe, o.formation_filiere, o.nom_tuteur, o.prenom_tuteur, o.contact_tuteur')
            ->get()
            // Mêmes filtres que les établissements (région, réception des fonds) : on garde les OEV de leurs lignes
            ->filter(fn ($b) => $etablissements->has(($b->etablissement_id ?? 0) . '-' . $b->region_id));
        $communes = Commune::whereIn('id', $lignes->pluck('commune_id')->filter()->unique()->values()->all())->pluck('nom', 'id');

        return $lignes->map(fn ($b) => $this->ligneNominative($b, $etablissements[($b->etablissement_id ?? 0) . '-' . $b->region_id], $regions, $provinces, $communes))
            ->sortBy([['region', 'asc'], ['province', 'asc'], ['etablissement', 'asc'], ['nom', 'asc'], ['prenom', 'asc']])->values();
    }

    /** Ligne d'un OEV retenu ($b), avec son établissement ($e). */
    private function ligneNominative(object $b, object $e, Collection $regions, Collection $provinces, Collection $communes): array
    {
        $rib = self::ribAffiche($e);

        return [
            'niveau' => null,
            'region' => $regions[$b->region_id] ?? 'Région non renseignée',
            'province' => $provinces[$e->province_id] ?? '',
            'etablissement' => $b->etablissement_id ? $e->nom : self::SANS_ETABLISSEMENT,
            'banque' => $e->banque,
            'rib' => $b->etablissement_id ? ($rib ?? 'RIB manquant') : '',
            'code' => $b->code,
            'nom' => $b->nom,
            'prenom' => $b->prenom,
            'sexe' => Oev::SEXES[$b->sexe] ?? $b->sexe,
            'date_naissance' => $b->date_naissance ? Carbon::parse($b->date_naissance)->format('d/m/Y') : null,
            'commune' => $communes[$b->commune_id] ?? null,
            'type_appui' => SessionParrainage::TYPES_APPUI[$b->type_appui] ?? $b->type_appui,
            'classe' => $b->classe ?: ($b->formation_filiere ?: '—'),
            'tuteur' => trim($b->nom_tuteur . ' ' . $b->prenom_tuteur),
            'telephone_tuteur' => $b->contact_tuteur,
            'frais_reels' => $b->frais_reels === null ? null : (int) $b->frais_reels,
            'montant_retenu' => (int) $b->montant_retenu,
        ];
    }

    /**
     * OEV d'une région, établissement par établissement : bandeau (établissement, province, banque, RIB, nombre d'OEV,
     * montant), OEV numérotés, total de l'établissement ; puis le total de la région.
     */
    private function avecSousTotauxNominatif(string $region, Collection $oevs): array
    {
        $lignes = [];
        foreach ($oevs->groupBy(fn ($o) => $o['province'] . '|' . $o['etablissement']) as $parEtablissement) {
            $premier = $parEtablissement->first();
            $lignes[] = ['niveau' => 'groupe', 'libelle' => implode(' · ', array_filter([
                $premier['etablissement'],
                $premier['province'] ? 'province ' . $premier['province'] : null,
                $premier['banque'],
                $premier['rib'] ? 'RIB ' . $premier['rib'] : null,
            ])) . ' — ' . $parEtablissement->count() . ' OEV, ' . \App\Support\Montant::fcfa($parEtablissement->sum('montant_retenu')) . ' à verser'];
            foreach ($parEtablissement->values() as $i => $oev) {
                $lignes[] = ['numero' => $i + 1] + $oev;
            }
            $libelle = 'Total ' . $premier['etablissement'] . ' (' . $parEtablissement->count() . ' OEV)';
            $lignes[] = ['niveau' => 'sous_total', 'libelle' => $libelle,
                'frais_reels' => $parEtablissement->sum('frais_reels'), 'montant_retenu' => $parEtablissement->sum('montant_retenu')];
        }
        $libelle = "Total région {$region} (" . $oevs->count() . ' OEV)';
        $lignes[] = ['niveau' => 'total', 'libelle' => $libelle,
            'frais_reels' => $oevs->sum('frais_reels'), 'montant_retenu' => $oevs->sum('montant_retenu')];

        return $lignes;
    }
}
