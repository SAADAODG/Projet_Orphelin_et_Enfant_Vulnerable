<?php

namespace App\Services\Parrainage;

use App\Models\AppuiPartenaire;
use App\Models\BeneficiaireSession;
use App\Models\JournalActivite;
use App\Models\NatureAppui;
use App\Models\Oev;
use App\Models\Region;
use App\Models\SessionParrainage;
use App\Models\SuiviParrainage;
use App\Models\User;
use App\Support\Montant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Module « Sélection » du parrainage : OEV éligibles à une session, classés du besoin le plus urgent au
 * moins urgent (score calculé, non affiché), ajout à la liste de la session (contrôle de l'enveloppe et
 * des quotas, RG-04), estimation du coût, validation de la liste définitive. Pas de liste d'attente : un ajout
 * qui dépasserait l'enveloppe (ou un quota) est refusé en entier.
 *
 * Appui scolaire : enfants scolarisés (frais de scolarité de la fiche) et enfants d'âge scolaire non
 * scolarisés, à inscrire (montant estimatif de la session). Formation : OEV en formation professionnelle
 * en cours (montant estimatif de la session).
 *
 * Critères d'éligibilité (requêtes) : CriteresSelection. Données fournies aux modules Sessions, Parrains et
 * Pilotage (contrat SourceSelection) : SourceSelectionParrainage.
 */
class SelectionParrainage
{
    /** Âge scolaire (années révolues) : un enfant non scolarisé de cet âge peut être inscrit grâce à l'appui scolaire. */
    public const AGE_SCOLAIRE_MIN = 6;
    public const AGE_SCOLAIRE_MAX = 16;

    /** Situation de l'OEV au regard de l'appui (filtre « scolarite » et estimation du coût). */
    public const SCOLARISE = 'scolarise';
    public const A_SCOLARISER = 'a_scolariser';
    public const EN_FORMATION = 'formation';

    public const SITUATIONS = [
        self::SCOLARISE => 'Scolarisés',
        self::A_SCOLARISER => 'Non scolarisés d’âge scolaire (à inscrire)',
        self::EN_FORMATION => 'En formation professionnelle',
    ];

    public function __construct(private readonly CriteresSelection $criteres)
    {
    }

    /* ---------------------------------------------------------------- Éligibles */

    /**
     * OEV éligibles à la session : bénéficiaires (intégrés, non désactivés), concernés par le type d'appui
     * (scolarisés / en formation), pas déjà choisis pour cette session ni retenus par une autre session de
     * l'année pour la même nature, ni appuyés par un partenaire si la session les exclut (RG-07).
     * Chaque OEV porte une colonne « score » (urgence du besoin), et la requête est triée par score décroissant.
     */
    public function eligibles(SessionParrainage $session, array $f = []): Builder
    {
        return $this->criteres->recherche($session, $f)->whereIn('oevs.id', $this->criteres->baseEligibles($session)->select('oevs.id'));
    }

    /**
     * Tous les bénéficiaires pas encore choisis pour la session, éligibles ou non (voir motifsInegibilite()),
     * réduits par les filtres ; le filtre « eligibilite » (oui / non) les sépare.
     */
    public function candidats(SessionParrainage $session, array $f = []): Builder
    {
        $requete = $this->criteres->recherche($session, $f);

        return match ($f['eligibilite'] ?? null) {
            'oui' => $requete->whereIn('oevs.id', $this->criteres->baseEligibles($session)->select('oevs.id')),
            'non' => $requete->whereNotIn('oevs.id', $this->criteres->baseEligibles($session)->select('oevs.id')),
            default => $requete,
        };
    }

    /**
     * Motif d'inéligibilité de chaque OEV non éligible parmi ceux donnés (les éligibles sont absents du tableau).
     *
     * @param  iterable<Oev>  $oevs
     * @return array<int, string>
     */
    public function motifsInegibilite(SessionParrainage $session, iterable $oevs): array
    {
        $ids = collect($oevs)->pluck('id')->all();
        if (! $ids) {
            return [];
        }

        $natures = $session->naturesCouvertes();
        $eligibles = $this->criteres->baseEligibles($session)->whereIn('oevs.id', $ids)->pluck('oevs.id')->flip();
        $autresSessions = BeneficiaireSession::retenus()
            ->whereIn('oev_id', $ids)
            ->whereIn('type_appui', $natures)
            ->whereHas('session', fn ($q) => $q->where('annee', $session->annee)->whereKeyNot($session->id))
            ->with('session')
            ->get()
            ->keyBy('oev_id');
        $appuyes = $session->exclure_deja_appuyes
            ? AppuiPartenaire::effectifs()->where('annee', $session->annee)->whereIn('oev_id', $ids)
                ->whereIn('nature_appui_id', NatureAppui::whereIn('code', $natures)->select('id'))->pluck('oev_id')->flip()
            : collect();
        $ages = self::AGE_SCOLAIRE_MIN . ' à ' . self::AGE_SCOLAIRE_MAX . ' ans';
        $nonConcerne = fn (Oev $oev) => match (true) {
            ! in_array(SessionParrainage::TYPE_SCOLAIRE, $natures, true) => 'Pas en formation professionnelle en cours',
            self::situationDe($oev) === self::EN_FORMATION => 'En formation professionnelle (session scolaire)',
            ! in_array(SessionParrainage::TYPE_FORMATION, $natures, true) => "Non scolarisé et hors de l’âge scolaire ({$ages})",
            default => "Ni scolarisé, ni d’âge scolaire ({$ages}), ni en formation",
        };
        $oevs = collect($oevs)->keyBy('id');

        $motifs = [];
        foreach ($ids as $id) {
            if ($eligibles->has($id)) {
                continue;
            }
            $motifs[$id] = match (true) {
                $autresSessions->has($id) => 'Déjà retenu par la session ' . $autresSessions[$id]->session->reference(),
                $appuyes->has($id) => 'Déjà appuyé par un partenaire (RG-07)',
                default => $nonConcerne($oevs[$id]),
            };
        }

        return $motifs;
    }

    /**
     * Montant déjà versé par l'État cette année (autres sessions, mêmes natures) aux OEV financés en partie.
     * Une session de rattrapage ne finance que le reste : frais − déjà versé, dans la limite de son plafond.
     *
     * @param  array<int>|null  $oevIds  OEV concernés (null : tous)
     * @return array<int, int> oev_id => FCFA déjà versés
     */
    public function dejaFinance(SessionParrainage $session, ?array $oevIds = null): array
    {
        return $this->criteres->financementsAnterieurs($session)
            ->when($oevIds !== null, fn ($q) => $q->whereIn('oev_id', $oevIds))
            ->selectRaw('oev_id, sum(montant_retenu) as total')
            ->groupBy('oev_id')
            ->pluck('total', 'oev_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /** Frais restant à financer après ce que l'État a déjà versé (null si les frais sont inconnus). */
    public static function fraisRestants(?int $frais, int $dejaVerse): ?int
    {
        return $frais === null ? null : max(0, $frais - $dejaVerse);
    }

    /** Situation de l'OEV au regard de l'appui : scolarisé, à scolariser, en formation, ou null (aucune). */
    public static function situationDe(Oev $oev): ?string
    {
        $enFormation = $oev->formation_professionnelle && $oev->formation_etat === 'en_cours';

        return match (true) {
            $oev->situation_scolaire === 'scolarise' => self::SCOLARISE,
            $enFormation => self::EN_FORMATION,
            $oev->age() >= self::AGE_SCOLAIRE_MIN && $oev->age() <= self::AGE_SCOLAIRE_MAX => self::A_SCOLARISER,
            default => null,
        };
    }

    /** Nature d'appui d'un OEV dans la session : formation s'il est en formation (et que la session la couvre), sinon scolaire. */
    public static function typePour(Oev $oev, SessionParrainage $session): string
    {
        $natures = $session->naturesCouvertes();

        if (! in_array(SessionParrainage::TYPE_SCOLAIRE, $natures, true)) {
            return SessionParrainage::TYPE_FORMATION;
        }

        return in_array(SessionParrainage::TYPE_FORMATION, $natures, true) && self::situationDe($oev) === self::EN_FORMATION
            ? SessionParrainage::TYPE_FORMATION
            : SessionParrainage::TYPE_SCOLAIRE;
    }

    /**
     * Frais de l'OEV pour la session : frais de scolarité de la fiche pour un enfant scolarisé ; montant
     * estimatif de la session pour un enfant à inscrire ou en formation (null s'il n'est pas encore saisi :
     * le plafond est alors retenu).
     *
     * @return array{frais: ?int, estime: bool}
     */
    public static function fraisPour(Oev $oev, SessionParrainage $session, ?string $type = null): array
    {
        $type ??= self::typePour($oev, $session);

        return match (true) {
            // Frais de formation connus (saisis au suivi), sinon le montant estimatif de la session
            $type === SessionParrainage::TYPE_FORMATION => $oev->frais_formation !== null
                ? ['frais' => $oev->frais_formation, 'estime' => false]
                : ['frais' => $session->estimation_formation, 'estime' => true],
            $oev->situation_scolaire === 'scolarise' => ['frais' => $oev->frais_scolarite, 'estime' => false],
            default => ['frais' => $session->estimation_scolarisation, 'estime' => true],
        };
    }

    /**
     * Coût estimé des OEV éligibles correspondant aux filtres, par situation : nombre d'OEV, cumul des frais
     * (scolarité de la fiche ou montants estimatifs) et montant pris en charge (frais plafonnés ; plafond
     * quand les frais manquent).
     *
     * @return array{groupes: array<string, array{nombre: int, frais: int, sans_frais: int, pris_en_charge: int}>, nombre: int, frais: int, pris_en_charge: int}
     */
    public function estimationCout(SessionParrainage $session, Builder $eligibles): array
    {
        $natures = $session->naturesCouvertes();
        $couvreScolaire = in_array(SessionParrainage::TYPE_SCOLAIRE, $natures, true);
        $couvreFormation = in_array(SessionParrainage::TYPE_FORMATION, $natures, true);

        // Mêmes règles que typePour(), fraisPour(), fraisRestants() et BeneficiaireSession::montantPour(),
        // calculées par la base en une requête (une ligne par situation) au lieu d'un parcours de tous les éligibles
        $scolarise = "oevs.situation_scolaire = 'scolarise'";
        $enFormation = "COALESCE(oevs.situation_scolaire, '') <> 'scolarise' AND oevs.formation_professionnelle = ? AND oevs.formation_etat = 'en_cours'";
        [$typeFormation, $liaisonsType] = match (true) {
            ! $couvreScolaire => ['1 = 1', []],
            $couvreFormation => [$enFormation, [true]],
            default => ['1 = 0', []],
        };
        $situations = (clone $eligibles)->reorder()
            ->select('oevs.id')
            ->selectRaw("CASE WHEN {$typeFormation} THEN ? WHEN {$scolarise} THEN ? ELSE ? END AS groupe",
                [...$liaisonsType, self::EN_FORMATION, self::SCOLARISE, self::A_SCOLARISER])
            ->selectRaw("CASE WHEN {$typeFormation} THEN COALESCE(oevs.frais_formation, ?) WHEN {$scolarise} THEN oevs.frais_scolarite ELSE ? END AS frais",
                [...$liaisonsType, $session->estimation_formation, $session->estimation_scolarisation]);
        $dejaVerse = $this->criteres->financementsAnterieurs($session)->toBase()
            ->selectRaw('oev_id, SUM(montant_retenu) AS total')->groupBy('oev_id');
        // Frais restant à financer après ce que l'État a déjà versé (null si inconnus)
        $restants = DB::query()->fromSub($situations->toBase(), 'e')
            ->leftJoinSub($dejaVerse, 'd', 'd.oev_id', '=', 'e.id')
            ->selectRaw('e.groupe, CASE WHEN e.frais IS NULL THEN NULL WHEN e.frais - COALESCE(d.total, 0) < 0 THEN 0 ELSE e.frais - COALESCE(d.total, 0) END AS frais');
        $plafond = $session->plafond_beneficiaire;
        [$prisEnCharge, $liaisonsPlafond] = $plafond === null
            ? ['COALESCE(r.frais, 0)', []]
            : ['CASE WHEN r.frais IS NULL OR r.frais > ? THEN ? ELSE r.frais END', [$plafond, $plafond]];
        $totaux = DB::query()->fromSub($restants, 'r')
            ->selectRaw("r.groupe, COUNT(*) AS nombre, COALESCE(SUM(r.frais), 0) AS frais,
                SUM(CASE WHEN r.frais IS NULL THEN 1 ELSE 0 END) AS sans_frais, COALESCE(SUM({$prisEnCharge}), 0) AS pris_en_charge", $liaisonsPlafond)
            ->groupBy('r.groupe')
            ->get()
            ->keyBy('groupe');

        $groupes = [];
        foreach (array_keys(self::SITUATIONS) as $groupe) {
            $ligne = $totaux[$groupe] ?? null;
            $groupes[$groupe] = [
                'nombre' => (int) ($ligne->nombre ?? 0),
                'frais' => (int) ($ligne->frais ?? 0),
                'sans_frais' => (int) ($ligne->sans_frais ?? 0),
                'pris_en_charge' => (int) ($ligne->pris_en_charge ?? 0),
            ];
        }

        return [
            'groupes' => $groupes,
            'nombre' => array_sum(array_column($groupes, 'nombre')),
            'frais' => array_sum(array_column($groupes, 'frais')),
            'pris_en_charge' => array_sum(array_column($groupes, 'pris_en_charge')),
        ];
    }

    /**
     * Montants estimatifs de la session ; les lignes déjà ajoutées dont les frais viennent de l'estimation
     * (non corrigés à la main) sont recalculées.
     *
     * @return int nombre de lignes recalculées
     */
    public function modifierEstimations(SessionParrainage $session, ?int $scolarisation, ?int $formation, User $utilisateur): int
    {
        return DB::transaction(function () use ($session, $scolarisation, $formation, $utilisateur) {
            $session->update(['estimation_scolarisation' => $scolarisation, 'estimation_formation' => $formation, 'updated_by' => $utilisateur->id]);

            $lignes = $session->beneficiaires()->where('frais_estimes', true)->get();
            foreach ($lignes as $ligne) {
                $frais = $ligne->type_appui === SessionParrainage::TYPE_FORMATION ? $formation : $scolarisation;
                $ligne->update(['frais_reels' => $frais, 'montant_retenu' => BeneficiaireSession::montantPour($frais, $session->plafond_beneficiaire)]);
            }

            JournalActivite::consigner('session_parrainage.estimations', $session, sprintf(
                'Montants estimatifs : scolarisation %s, formation %s',
                $scolarisation === null ? 'non renseigné' : Montant::fcfa($scolarisation),
                $formation === null ? 'non renseigné' : Montant::fcfa($formation),
            ), ['lignes_recalculees' => $lignes->count()], $utilisateur);

            return $lignes->count();
        });
    }

    /* ---------------------------------------------------------------- Liste de la session */

    /**
     * OEV non éligibles parmi ceux donnés qui peuvent être retenus par dérogation (pas concernés par l'appui :
     * âge, scolarité), à l'exclusion des OEV déjà financés par une autre session ou appuyés par un partenaire.
     *
     * @return array<int, true> oev_id => true
     */
    public function derogeables(SessionParrainage $session, array $oevIds): array
    {
        if (! $oevIds) {
            return [];
        }

        return $this->criteres->baseDerogeables($session)->whereIn('oevs.id', $oevIds)
            ->whereNotIn('oevs.id', $this->criteres->baseEligibles($session)->select('oevs.id'))
            ->pluck('oevs.id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /**
     * Ajoute des OEV éligibles à la session : tous retenus, ou aucun. Avec une enveloppe (ou des quotas par
     * région), l'ajout est refusé en entier s'il la dépasserait (il n'y a pas de liste d'attente). Les OEV
     * non éligibles sont ignorés, sauf ceux retenus par dérogation ($derogations), avec le motif donné.
     *
     * @param  array<int, int>  $oevIds
     * @param  array<int, int>  $derogations  OEV non concernés par l'appui (âge, scolarité) retenus quand même
     * @return array{retenus: int, refus: string|null} refus : raison du refus (rien n'est ajouté)
     */
    public function ajouter(SessionParrainage $session, array $oevIds, User $utilisateur, array $derogations = [], ?string $motifDerogation = null): array
    {
        $derogations = $motifDerogation ? array_keys($this->derogeables($session, $derogations)) : [];
        if (! $oevIds && ! $derogations) {
            return ['retenus' => 0, 'refus' => null];
        }

        return DB::transaction(function () use ($session, $oevIds, $utilisateur, $derogations, $motifDerogation) {
            $budget = $this->budget($session);
            $dejaFinance = $this->dejaFinance($session, array_merge($oevIds, $derogations));
            $lignes = [];
            $ajout = ['engage' => 0, 'regions' => []];
            $oevs = $this->eligibles($session)->whereIn('oevs.id', $oevIds)->get()
                ->concat($derogations ? Oev::beneficiaires()->whereIn('id', $derogations)->get() : []);

            foreach ($oevs as $oev) {
                $derogee = in_array($oev->id, $derogations, true);
                $type = self::typePour($oev, $session);
                ['frais' => $frais, 'estime' => $estime] = self::fraisPour($oev, $session, $type);
                // Complément : seul le reste à payer est financé
                $frais = self::fraisRestants($frais, $dejaFinance[$oev->id] ?? 0);
                $montant = BeneficiaireSession::montantPour($frais, $session->plafond_beneficiaire);
                $lignes[] = [
                    'oev_id' => $oev->id,
                    'type_appui' => $type,
                    'statut' => BeneficiaireSession::RETENU,
                    'score' => (int) ($oev->score ?? $oev->score_besoin),
                    'region_id' => $oev->region_id,
                    // École ou centre à payer (suit la fiche jusqu'au paiement)
                    'etablissement_id' => PaiementsParrainage::etablissementDe($oev, $type),
                    'frais_reels' => $frais,
                    'frais_estimes' => $estime,
                    'montant_retenu' => $montant,
                    'derogation' => $derogee ? $motifDerogation : null,
                    'created_by' => $utilisateur->id,
                ];
                $ajout['engage'] += $montant;
                $ajout['regions'][$oev->region_id] = ($ajout['regions'][$oev->region_id] ?? 0) + $montant;
            }

            if ($refus = $this->depassement($session, $budget, $ajout)) {
                return ['retenus' => 0, 'refus' => $refus];
            }
            foreach ($lignes as $ligne) {
                $session->beneficiaires()->create($ligne);
            }
            if ($lignes) {
                JournalActivite::consigner('session_parrainage.selection', $session,
                    'Sélection : ' . count($lignes) . ' OEV retenu(s) pour ' . Montant::fcfa($ajout['engage'])
                    . ($derogations ? ', dont ' . count($derogations) . ' par dérogation' : ''),
                    array_filter(['retenus' => count($lignes), 'derogations' => $derogations ?: null, 'motif_derogation' => $derogations ? $motifDerogation : null]), $utilisateur);
            }

            return ['retenus' => count($lignes), 'refus' => null];
        });
    }

    /**
     * Proposition automatique selon les quotas : pour chaque région dotée d'un quota, les OEV éligibles sont
     * retenus du besoin le plus urgent au moins urgent tant que le reste du quota (et de l'enveloppe) le permet ;
     * un OEV trop coûteux pour le reste est passé au profit des suivants. Les OEV sans montant à payer (frais
     * nuls ou inconnus sans plafond) ne sont pas proposés. L'ajout repasse par ajouter() (contrôle du budget).
     *
     * @return array{retenus: int, refus: string|null, regions: array<string, int>} regions : nom => OEV retenus
     */
    public function proposerSelonQuotas(SessionParrainage $session, User $utilisateur): array
    {
        $session->loadMissing('quotas.region');
        $budget = $this->budget($session);
        $resteEnveloppe = $session->aUneEnveloppe() ? $session->enveloppe - $budget['engage'] : PHP_INT_MAX;
        $ids = [];
        $parRegion = [];

        foreach ($session->quotas->sortBy(fn ($q) => $q->region?->nom) as $quota) {
            $reste = (int) $quota->montant - ($budget['regions'][$quota->region_id] ?? 0);
            if ($reste <= 0) {
                continue;
            }
            // Éligibles de la région, triés par score décroissant
            $oevs = $this->eligibles($session)->where('oevs.region_id', $quota->region_id)->get();
            $dejaFinance = $this->dejaFinance($session, $oevs->pluck('id')->all());
            foreach ($oevs as $oev) {
                $type = self::typePour($oev, $session);
                $frais = self::fraisRestants(self::fraisPour($oev, $session, $type)['frais'], $dejaFinance[$oev->id] ?? 0);
                $montant = BeneficiaireSession::montantPour($frais, $session->plafond_beneficiaire);
                if ($montant <= 0 || $montant > $reste || $montant > $resteEnveloppe) {
                    continue;
                }
                $ids[] = $oev->id;
                $reste -= $montant;
                $resteEnveloppe -= $montant;
                $nom = $quota->region?->nom ?? 'Sans région';
                $parRegion[$nom] = ($parRegion[$nom] ?? 0) + 1;
            }
        }

        return $this->ajouter($session, $ids, $utilisateur) + ['regions' => $parRegion];
    }

    /**
     * Raison pour laquelle l'ajout $ajout (montant total et par région) dépasserait l'enveloppe ou un quota ;
     * null s'il tient dans le budget.
     *
     * @param  array{engage: int, regions: array<int, int>}  $budget  montants déjà engagés
     * @param  array{engage: int, regions: array<int, int>}  $ajout  montants à ajouter
     */
    public function depassement(SessionParrainage $session, array $budget, array $ajout): ?string
    {
        if ($session->aUneEnveloppe() && $budget['engage'] + $ajout['engage'] > $session->enveloppe) {
            $reste = $session->enveloppe - $budget['engage'];

            return 'ces OEV coûtent ' . Montant::fcfa($ajout['engage']) . ' et il reste ' . Montant::fcfa(max(0, $reste))
                . ' sur l’enveloppe (dépassement de ' . Montant::fcfa($ajout['engage'] - $reste) . '). Retirez des OEV ou affinez les filtres.';
        }
        if ($session->quotas_actifs) {
            foreach ($ajout['regions'] as $regionId => $montant) {
                $quota = (int) ($session->quotas->firstWhere('region_id', $regionId)?->montant ?? 0);
                $reste = $quota - ($budget['regions'][$regionId] ?? 0);
                if ($montant > $reste) {
                    $nom = Region::whereKey($regionId)->value('nom') ?? 'sans région';

                    return "les OEV de la région {$nom} coûtent " . Montant::fcfa($montant) . ' et il reste ' . Montant::fcfa(max(0, $reste))
                        . ' sur son quota. Retirez des OEV de cette région ou affinez les filtres.';
                }
            }
        }

        return null;
    }

    /** Frais réels corrigés : le montant retenu est recalculé (min(frais, plafond)). */
    public function modifierFrais(SessionParrainage $session, BeneficiaireSession $ligne, ?int $frais, User $utilisateur): ?string
    {
        $montant = BeneficiaireSession::montantPour($frais, $session->plafond_beneficiaire);

        if ($montant > $ligne->montant_retenu) {
            $budget = $this->budget($session);
            $budget['engage'] -= $ligne->montant_retenu;
            $budget['regions'][$ligne->region_id] = ($budget['regions'][$ligne->region_id] ?? 0) - $ligne->montant_retenu;
            if (! $this->tientDansLeBudget($session, $budget, $ligne->region_id, $montant)) {
                return 'Avec ces frais, ' . $this->messageHorsBudget($session, $ligne, $montant);
            }
        }

        // Frais saisis pour cet OEV : ils ne suivent plus les montants estimatifs de la session
        $ligne->update(['frais_reels' => $frais, 'frais_estimes' => false, 'montant_retenu' => $montant]);
        JournalActivite::consigner('session_parrainage.selection', $session,
            "Frais de l’OEV {$ligne->oev->reference()} : " . ($frais === null ? 'non renseignés' : Montant::fcfa($frais)), [], $utilisateur);

        return null;
    }

    public function retirer(SessionParrainage $session, BeneficiaireSession $ligne, User $utilisateur): void
    {
        $reference = $ligne->oev->reference();
        $ligne->delete();
        JournalActivite::consigner('session_parrainage.selection', $session, "OEV {$reference} retiré de la sélection", [], $utilisateur);
    }

    /**
     * Montants engagés (retenus) au total et par région, avec l'enveloppe et les quotas de la session.
     *
     * @return array{engage: int, regions: array<int, int>}
     */
    public function budget(SessionParrainage $session): array
    {
        // Sommes calculées par la base : rien n'est chargé ligne à ligne, quelle que soit la taille de la liste
        $parRegion = $session->beneficiaires()->retenus()
            ->selectRaw('region_id, sum(montant_retenu) as total')
            ->groupBy('region_id')
            ->pluck('total', 'region_id')
            ->map(fn ($total) => (int) $total);

        return [
            'engage' => (int) $parRegion->sum(),
            'regions' => $parRegion->all(),
        ];
    }

    private function tientDansLeBudget(SessionParrainage $session, array $budget, ?int $regionId, int $montant): bool
    {
        // Enveloppe renseignée : jamais dépassée (sans enveloppe, aucune limite globale)
        if ($session->aUneEnveloppe() && $budget['engage'] + $montant > $session->enveloppe) {
            return false;
        }
        if ($session->quotas_actifs) {
            // Quotas actifs : une région sans quota ne reçoit rien
            $quota = (int) ($session->quotas->firstWhere('region_id', $regionId)?->montant ?? 0);

            return ($budget['regions'][$regionId] ?? 0) + $montant <= $quota;
        }

        return true;
    }

    private function messageHorsBudget(SessionParrainage $session, BeneficiaireSession $ligne, ?int $montant = null): string
    {
        $montant ??= $ligne->montant_retenu;

        return $session->quotas_actifs
            ? 'le quota de la région ' . ($ligne->region?->nom ?? '') . ' ne permet pas de retenir ' . Montant::fcfa($montant) . ' de plus.'
            : 'l’enveloppe de la session ne permet pas de retenir ' . Montant::fcfa($montant) . ' de plus.';
    }

    /**
     * Dernier suivi de chacun des OEV donnés (pour éclairer un nouveau parrainage).
     *
     * @param  iterable<Oev>  $oevs
     * @return Collection<int, SuiviParrainage> indexés par oev_id
     */
    public function derniersSuivis(iterable $oevs): Collection
    {
        $ids = collect($oevs)->pluck('id')->all();

        return $ids === [] ? collect() : SuiviParrainage::whereIn('oev_id', $ids)
            ->orderBy('annee')->orderBy('id')
            ->get()
            ->keyBy('oev_id');
    }
}
