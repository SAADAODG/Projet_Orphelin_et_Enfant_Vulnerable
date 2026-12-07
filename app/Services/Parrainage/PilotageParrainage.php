<?php

namespace App\Services\Parrainage;

use App\Http\Controllers\SessionParrainageController;
use App\Models\AppuiPartenaire;
use App\Models\BeneficiaireSession;
use App\Models\NatureAppui;
use App\Models\Oev;
use App\Models\Parrain;
use App\Models\Region;
use App\Models\SessionParrainage;
use App\Models\User;
use App\Support\Perimetre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs du tableau de bord « Pilotage », dans la zone de l'utilisateur, en quatre blocs :
 *  - parrainage de l'État : enveloppe et montant engagé des mêmes sessions (liste définitive arrêtée), montant versé
 *    aux établissements, reste à verser, OEV payés, à payer, reversés à la clôture ; quotas par région ;
 *  - appuis des parrains (toujours l'année entière : ils ne dépendent pas des sessions), avec les constats de remise ;
 *  - couverture : OEV actifs de la zone, appuyés par l'État, par un parrain (appuis non constatés « Non reçu »),
 *    par les deux ;
 *  - profil des OEV appuyés et résultats de fin d'année des parrainés de l'État.
 *
 * Les chiffres de l'État (liste définitive, résultats) viennent de SourceSelection :
 * tant que les modules de Nakoulma ne sont pas branchés, ils valent null (« données non disponibles »).
 */
class PilotageParrainage
{
    public const TRANCHES_AGE = [
        'moins_6' => 'Moins de 6 ans',
        '6_11' => '6 à 11 ans',
        '12_15' => '12 à 15 ans',
        '16_17' => '16 à 17 ans',
        '18_plus' => '18 ans et plus',
    ];

    public function __construct(private readonly SourceSelection $source)
    {
    }

    /**
     * Filtres communs à tous les écrans : année, session, type d'appui, région / province (niveau
     * central ; le DR et le DP sont limités à leur zone), sexe.
     *
     * @return array{annee: string, session: SessionParrainage|null, sessions: Collection, type_appui: string, sexe: string, perimetre: Perimetre}
     */
    public function filtres(Request $request, User $utilisateur): array
    {
        $annee = (string) $request->query('annee', '');
        if (! preg_match('/^\d{4}-\d{4}$/', $annee)) {
            $annee = SessionParrainage::orderByDesc('annee')->value('annee') ?? SessionParrainageController::anneeScolaireCourante();
        }
        $perimetre = Perimetre::pour($utilisateur, $request);
        // DR, DP : seulement les sessions dont la liste définitive est validée et (liste dans la base) retient des OEV de leur zone
        $local = $utilisateur->niveau() !== User::NIVEAU_CENTRAL;
        $sessions = SessionParrainage::with('quotas')->where('annee', $annee)
            ->when($local, fn ($q) => $q->whereIn('etat', PaiementsParrainage::ETATS_PAIEMENT))
            ->when($local && $this->source instanceof SourceSelectionEnBase, fn ($q) => $q
                ->whereHas('beneficiaires', fn ($q) => $q->retenus()->whereHas('oev', fn ($q) => $perimetre->appliquer($q))))
            ->orderBy('numero')->get();

        return [
            'annee' => $annee,
            'session' => $sessions->firstWhere('id', $request->integer('session_id')),
            'sessions' => $sessions,
            'type_appui' => array_key_exists((string) $request->query('type_appui'), SessionParrainage::TYPES_APPUI) ? (string) $request->query('type_appui') : '',
            'sexe' => array_key_exists((string) $request->query('sexe'), Oev::SEXES) ? (string) $request->query('sexe') : '',
            'perimetre' => $perimetre,
        ];
    }

    /**
     * Les OEV de la zone ne sont jamais chargés : comptages et profil sont calculés par la base.
     * Listes de l'État : lues comme requêtes quand elles sont dans la base (SourceSelectionEnBase), sinon
     * (source externe) en mémoire, leurs identifiants confrontés à la zone par paquets (voir dansLaZone()).
     */
    public function indicateurs(array $f): array
    {
        $sessions = $f['session'] ? collect([$f['session']]) : $f['sessions'];
        $base = $this->oevs($f);
        $appuis = $this->appuis($f, $base);
        // Couverture et profil : les appuis qui ont profité à l'enfant (pas ceux constatés « Non reçu »)
        $effectifs = (clone $appuis)->effectifs();
        $partenaires = (clone $effectifs)->distinct()->count('oev_id');
        $eligibles = (clone $base)->count();

        $etat = match (true) {
            ! $this->source->disponible() => null,
            $this->source instanceof SourceSelectionEnBase => $this->etatEnBase($this->source, $sessions, $f, $base, $effectifs),
            default => $this->etatEnMemoire($sessions, $f, $base, $effectifs),
        };
        $appuyes = $partenaires + ($etat['nombre_seul'] ?? 0);

        return [
            'budget' => $this->budget($sessions, $etat, $f) + $this->paiements($sessions, $f, $base, $etat['engage'] ?? null),
            'couverture' => [
                // OEV actifs de la zone (intégrés, non désactivés), base du taux de couverture
                'eligibles' => $eligibles,
                'etat' => $etat['nombre'] ?? null,
                'partenaires' => $partenaires,
                'les_deux' => $etat === null ? null : $etat['nombre'] - $etat['nombre_seul'],
                'appuyes' => $appuyes,
                'taux' => $eligibles ? round($appuyes / $eligibles * 100, 1) : null,
            ],
            'profil' => $this->profil($effectifs, $etat['profil_seul'] ?? []),
            'partenaires' => $this->partenaires($f, $appuis),
            'resultats' => $etat['resultats'] ?? null,
        ];
    }

    /**
     * Chiffres de l'État calculés par la base (listes de la sélection dans la base).
     *
     * @return array{engage: int, nombre: int, nombre_seul: int, engage_par_region: Collection, profil_seul: array<int, Builder>, resultats: array}
     */
    private function etatEnBase(SourceSelectionEnBase $source, Collection $sessions, array $f, Builder $base, Builder $appuis): array
    {
        $types = self::naturesDuType($f['type_appui']);
        $definitive = fn () => DB::query()->fromSub($source->requeteListeDefinitive($sessions), 'd')
            ->whereExists($this->dansLaZoneSql($base, 'd.oev_id'))
            ->when($types, fn ($q) => $q->where(fn ($q) => $q->whereNull('d.type_appui')->orWhereIn('d.type_appui', $types)));
        $idsEtat = fn () => $definitive()->select('d.oev_id');
        $totaux = $definitive()->selectRaw('COALESCE(SUM(d.montant_retenu), 0) AS engage, COUNT(DISTINCT d.oev_id) AS nombre')->first();
        $seul = fn () => Oev::whereIn('id', $idsEtat())
            ->whereNotExists((clone $appuis)->select(DB::raw(1))->whereColumn('appuis_partenaires.oev_id', 'oevs.id'));
        $parRegion = $definitive()->join('oevs', 'oevs.id', '=', 'd.oev_id')
            ->selectRaw('oevs.region_id, SUM(d.montant_retenu) AS total')->groupBy('oevs.region_id')
            ->pluck('total', 'region_id')->map(fn ($n) => (int) $n);
        // Résultats de fin d'année des parrainés de l'État (les appuis des parrains n'ont pas de suivi)
        $resultats = DB::query()->fromSub($source->requeteResultatsScolaires($f['annee']), 'r')
            ->whereIn('r.oev_id', $idsEtat())
            ->selectRaw('r.resultat, COUNT(*) AS total')->groupBy('r.resultat')
            ->pluck('total', 'resultat')->map(fn ($n) => (int) $n);

        return [
            'engage' => (int) $totaux->engage,
            'nombre' => (int) $totaux->nombre,
            'nombre_seul' => $seul()->count(),
            'engage_par_region' => $parRegion,
            'profil_seul' => [$seul()],
            'resultats' => $this->tauxResultats($resultats),
        ];
    }

    /** Mêmes chiffres, à partir des listes en mémoire (source externe à la base). */
    private function etatEnMemoire(Collection $sessions, array $f, Builder $base, Builder $appuis): array
    {
        $definitive = $sessions->flatMap(fn (SessionParrainage $s) => $this->source->listeDefinitive($s))
            ->filter(fn (array $b) => $this->typeConvient($b['type_appui'] ?? null, $f['type_appui']));
        $regions = $this->dansLaZone($base, $definitive->pluck('oev_id'));
        $definitive = $definitive->filter(fn (array $b) => $regions->has($b['oev_id']));

        $oevEtat = $definitive->pluck('oev_id')->unique()->values();
        // OEV appuyés par l'État sans l'être aussi par un partenaire : disjoints des appuyés par un partenaire
        $etatSeul = $oevEtat->diff($this->parPaquets($oevEtat, fn ($ids) => (clone $appuis)->whereIn('oev_id', $ids)->distinct()->pluck('oev_id')))->values();

        // Résultats de fin d'année des parrainés de l'État (les appuis des parrains n'ont pas de suivi)
        $parEtat = $oevEtat->flip();
        $resultats = $this->source->resultatsScolaires($f['annee'])
            ->filter(fn (array $r) => $parEtat->has($r['oev_id']))
            ->countBy('resultat');

        return [
            'engage' => (int) $definitive->sum('montant_retenu'),
            'nombre' => $oevEtat->count(),
            'nombre_seul' => $etatSeul->count(),
            'engage_par_region' => $definitive->groupBy(fn ($b) => $regions[$b['oev_id']])->map(fn ($l) => (int) $l->sum('montant_retenu')),
            'profil_seul' => $etatSeul->chunk(self::PAQUET)->map(fn (Collection $paquet) => Oev::whereIn('id', $paquet->values()->all()))->all(),
            'resultats' => $this->tauxResultats($resultats),
        ];
    }

    /** Réussite, redoublement, abandon : nombre et taux, à partir des nombres par résultat. */
    private function tauxResultats(Collection $parResultat): array
    {
        $total = $parResultat->sum();

        return collect(['admis' => 'Réussite', 'redouble' => 'Redoublement', 'abandon' => 'Abandon'])
            ->map(fn ($libelle, $code) => [
                'libelle' => $libelle,
                'total' => $n = (int) ($parResultat[$code] ?? 0),
                'taux' => $total ? round($n / $total * 100, 1) : null,
            ])
            ->values()
            ->all();
    }

    /** « L'OEV $colonne est dans la zone » : sous-requête EXISTS corrélée, vérifiée par la clé de l'OEV. */
    private function dansLaZoneSql(Builder $base, string $colonne): Builder
    {
        return (clone $base)->select(DB::raw(1))->whereColumn('oevs.id', $colonne);
    }

    /** Taille des paquets d'identifiants envoyés à la base (bien en dessous de la limite de paramètres de PostgreSQL). */
    private const PAQUET = 5000;

    /** Applique $requete à $ids par paquets et réunit les résultats. */
    private function parPaquets(Collection $ids, callable $requete): Collection
    {
        return $ids->unique()->chunk(self::PAQUET)->flatMap(fn (Collection $paquet) => $requete($paquet->values()->all()))->values();
    }

    /**
     * Parmi $ids, les OEV de la zone (requête $base) : oev_id => region_id.
     *
     * @return Collection<int, int|null>
     */
    private function dansLaZone(Builder $base, Collection $ids): Collection
    {
        $zone = collect();
        foreach ($ids->unique()->chunk(self::PAQUET) as $paquet) {
            foreach ((clone $base)->whereIn('id', $paquet->values()->all())->pluck('region_id', 'id') as $id => $region) {
                $zone[(int) $id] = $region;
            }
        }

        return $zone;
    }

    /** OEV bénéficiaires (intégrés, non désactivés) de la zone, filtrés par sexe. */
    public function oevs(array $f): Builder
    {
        return $f['perimetre']->appliquer(Oev::beneficiaires())
            ->when($f['sexe'] !== '', fn ($q) => $q->where('sexe', $f['sexe']));
    }

    /** Natures d'appui correspondant au type choisi : scolaire, formation professionnelle, ou les deux. */
    public static function naturesDuType(string $type): array
    {
        return match ($type) {
            SessionParrainage::TYPE_SCOLAIRE => [SessionParrainage::TYPE_SCOLAIRE],
            SessionParrainage::TYPE_FORMATION => [SessionParrainage::TYPE_FORMATION],
            SessionParrainage::TYPE_LES_DEUX => [SessionParrainage::TYPE_SCOLAIRE, SessionParrainage::TYPE_FORMATION],
            default => [],
        };
    }

    private function typeConvient(?string $typeBeneficiaire, string $filtre): bool
    {
        return $filtre === '' || $typeBeneficiaire === null || in_array($typeBeneficiaire, self::naturesDuType($filtre), true);
    }

    /** Appuis des partenaires de l'année pour les OEV de la zone (et du type d'appui choisi). */
    private function appuis(array $f, Builder $base): Builder
    {
        $natures = self::naturesDuType($f['type_appui']);

        // Zone : « EXISTS » corrélé (l'OEV de chaque appui est vérifié par sa clé), pas « IN (tous les OEV de la zone) »
        return AppuiPartenaire::where('annee', $f['annee'])
            ->whereExists($this->dansLaZoneSql($base, 'appuis_partenaires.oev_id'))
            ->when($natures, fn ($q) => $q->whereIn('nature_appui_id', NatureAppui::whereIn('code', $natures)->select('id')));
    }

    private function budget(Collection $sessions, ?array $etat, array $f): array
    {
        // Enveloppe des sessions dont la liste définitive est arrêtée : le même périmètre que le montant engagé (les
        // sessions encore en cours sont comptées à part) ; null si aucune n'en a (reste et taux ne se calculent pas)
        $arretees = $sessions->reject(fn (SessionParrainage $s) => $s->etat === SessionParrainage::ETAT_EN_COURS);
        $enveloppe = $arretees->contains(fn (SessionParrainage $s) => $s->aUneEnveloppe()) ? (int) $arretees->sum('enveloppe') : null;
        $engage = $etat['engage'] ?? null;

        // Quotas par région : une session choisie dont les quotas sont actifs ; DR / DP : leur région seulement
        $quotas = null;
        if ($f['session']?->quotas_actifs) {
            $quotas = Region::orderBy('nom')
                ->when($f['perimetre']->region, fn ($q, $region) => $q->whereKey($region->id))
                ->get(['id', 'nom'])
                ->map(function (Region $region) use ($f, $etat) {
                    $quota = (int) ($f['session']->quotas->firstWhere('region_id', $region->id)?->montant ?? 0);
                    $engageRegion = $etat === null ? null : (int) ($etat['engage_par_region'][$region->id] ?? 0);

                    return ['region' => $region->nom, 'quota' => $quota, 'engage' => $engageRegion, 'reste' => $engageRegion === null ? null : $quota - $engageRegion];
                });
        }

        return [
            'sessions' => $arretees->count(),
            'sessions_en_cours' => $sessions->count() - $arretees->count(),
            'enveloppe' => $enveloppe,
            'engage' => $engage,
            'reste' => $engage === null || $enveloppe === null ? null : $enveloppe - $engage,
            'taux' => $engage === null || ! $enveloppe ? null : round($engage / $enveloppe * 100, 1),
            'quotas' => $quotas,
        ];
    }

    /**
     * Paiement des établissements (sessions dont la liste est arrêtée, zone, type d'appui, sexe) : montant versé (fonds
     * reçus par l'établissement), reste à verser, OEV payés, à payer, et reversés à la clôture (non payés).
     */
    private function paiements(Collection $sessions, array $f, Builder $base, ?int $engage): array
    {
        $types = self::naturesDuType($f['type_appui']);
        $lignes = fn () => BeneficiaireSession::whereIn('session_parrainage_id', $sessions->pluck('id'))
            ->whereHas('session', fn ($q) => $q->where('etat', '!=', SessionParrainage::ETAT_EN_COURS))
            ->whereExists($this->dansLaZoneSql($base, 'beneficiaires_session.oev_id'))
            ->when($types, fn ($q) => $q->whereIn('type_appui', $types));
        $verse = (int) $lignes()->retenus()->payes()->sum('montant_retenu');

        return [
            'verse' => $verse,
            'reste_a_verser' => $engage === null ? null : max(0, $engage - $verse),
            'oev_payes' => $lignes()->retenus()->payes()->count(),
            'oev_a_payer' => $lignes()->retenus()->nonPayes()->count(),
            'oev_reverses' => $lignes()->where('statut', BeneficiaireSession::REPORTE)->count(),
        ];
    }

    /**
     * Répartition des OEV appuyés (État et partenaires) par sexe, âge, cycle ou filière, vulnérabilité, handicap.
     * Calculée par la base, une requête par ensemble : les appuyés par un partenaire, puis les appuyés par
     * l'État seul (ensembles disjoints : les comptages s'additionnent).
     */
    /** @param  array<int, Builder>  $etatSeul  requêtes des OEV appuyés par l'État seul (ensembles disjoints) */
    private function profil(Builder $appuis, array $etatSeul): array
    {
        $totaux = $this->compterProfil(Oev::whereIn('id', (clone $appuis)->select('oev_id')));
        foreach ($etatSeul as $requete) {
            foreach ($this->compterProfil($requete) as $cle => $n) {
                $totaux[$cle] = ($totaux[$cle] ?? 0) + $n;
            }
        }
        $total = fn (string $cle) => (int) ($totaux[$cle] ?? 0);
        $repartition = fn (string $prefixe, array $libelles) => collect($libelles)
            ->map(fn ($libelle, $code) => ['libelle' => $libelle, 'total' => $total("{$prefixe}_{$code}")])
            ->values();

        return [
            'total' => $total('total'),
            'sexe' => $repartition('sexe', Oev::SEXES),
            'age' => $repartition('age', self::TRANCHES_AGE),
            'cycle' => $repartition('cycle', Oev::NIVEAUX_ETUDE + ['formation' => 'Formation professionnelle', 'non_precise' => 'Non scolarisé ou non précisé']),
            'vulnerabilites' => collect(Oev::vulnerabilites())
                ->map(fn ($libelle, $code) => ['libelle' => $libelle, 'total' => $total("vulnerabilite_{$code}")])
                ->filter(fn ($ligne) => $ligne['total'] > 0)
                ->sortByDesc('total')
                ->values(),
            'handicap' => $repartition('handicap', ['oui' => 'Avec handicap', 'non' => 'Sans handicap']),
        ];
    }

    /**
     * Comptages du profil en une seule requête (sum(case …)) : clé => nombre.
     *
     * Âge : même règle que Oev::age() (années révolues ; sans date de naissance, 0 an). Un enfant a moins
     * de N ans s'il est né au plus tôt le lendemain de la même date, N ans plus tôt. Comparaison « >= » / « < »
     * avec une date sans heure : juste en PostgreSQL (colonne date) comme en SQLite (texte « Y-m-d H:i:s »).
     */
    private function compterProfil(Builder $oevs): array
    {
        $moinsDe = fn (int $ans) => now()->startOfDay()->subYears($ans)->addDay()->toDateString();
        $colonnes = ['count(*) as total'];
        $liaisons = [];
        $ajouter = function (string $cle, string $condition, array $valeurs = []) use (&$colonnes, &$liaisons) {
            $colonnes[] = "sum(case when {$condition} then 1 else 0 end) as {$cle}";
            array_push($liaisons, ...$valeurs);
        };

        foreach (array_keys(Oev::SEXES) as $code) {
            $ajouter("sexe_{$code}", 'sexe = ?', [$code]);
        }
        $ajouter('age_moins_6', '(date_naissance is null or date_naissance >= ?)', [$moinsDe(6)]);
        foreach (['6_11' => [12, 6], '12_15' => [16, 12], '16_17' => [18, 16]] as $tranche => [$max, $min]) {
            $ajouter("age_{$tranche}", 'date_naissance >= ? and date_naissance < ?', [$moinsDe($max), $moinsDe($min)]);
        }
        $ajouter('age_18_plus', 'date_naissance < ?', [$moinsDe(18)]);
        // Cycle : la formation professionnelle prime ; sinon le niveau d'étude, à défaut « non précisé »
        $horsFormation = '(formation_professionnelle is null or formation_professionnelle = ?)';
        foreach (array_keys(Oev::NIVEAUX_ETUDE) as $code) {
            $ajouter("cycle_{$code}", "{$horsFormation} and niveau_etude = ?", [false, $code]);
        }
        $ajouter('cycle_formation', 'formation_professionnelle = ?', [true]);
        $ajouter('cycle_non_precise', "{$horsFormation} and (niveau_etude is null or niveau_etude = '')", [false]);
        // Vulnérabilités : liste JSON lue comme texte (PostgreSQL et SQLite)
        foreach (array_keys(Oev::vulnerabilites()) as $code) {
            $ajouter("vulnerabilite_{$code}", 'CAST(vulnerabilites AS TEXT) LIKE ?', ['%"' . $code . '"%']);
        }
        $ajouter('handicap_oui', 'handicap = ?', [true]);
        $ajouter('handicap_non', '(handicap is null or handicap = ?)', [false]);

        return (array) $oevs->toBase()->selectRaw(implode(', ', $colonnes), $liaisons)->first();
    }

    private function partenaires(array $f, Builder $appuis): array
    {
        $region = $f['perimetre']->region;
        $parAgregat = fn (string $colonne) => (clone $appuis)
            ->selectRaw("{$colonne} as cle, count(distinct oev_id) as oev, coalesce(sum(montant), 0) as montant")
            ->groupBy($colonne)
            ->orderByDesc('oev')
            ->get();

        $parParrain = $parAgregat('parrain_id');
        $noms = Parrain::whereIn('id', $parParrain->pluck('cle'))->pluck('nom', 'id');
        $parNature = $parAgregat('nature_appui_id');
        $natures = NatureAppui::whereIn('id', $parNature->pluck('cle'))->pluck('libelle', 'id');

        // Constats de remise des DP et DR : reçus, reçus en partie, non reçus, à vérifier
        $parConstat = (clone $appuis)->toBase()->selectRaw('constat, count(*) as total')->groupBy('constat')->pluck('total', 'constat');
        $constats = collect(AppuiPartenaire::CONSTATS)->map(fn ($libelle, $code) => (int) ($parConstat[$code] ?? 0))->all();
        $constats['a_verifier'] = (int) $parConstat->sum() - array_sum($constats);

        return [
            'appuis' => (int) $parConstat->sum(),
            'constats' => $constats,
            // Dans une région : parrains actifs qui y ont appuyé des OEV (la zone d'intervention se choisit à l'extraction)
            'actifs' => Parrain::actifs()->when($region, fn ($q) => $q->whereIn('id', (clone $appuis)->select('parrain_id')))->count(),
            'montant' => (int) (clone $appuis)->sum('montant'),
            'parParrain' => $parParrain->take(10)->map(fn ($l) => ['libelle' => $noms[$l->cle] ?? '—', 'oev' => (int) $l->oev, 'montant' => (int) $l->montant]),
            'parNature' => $parNature->map(fn ($l) => ['libelle' => $natures[$l->cle] ?? '—', 'oev' => (int) $l->oev, 'montant' => (int) $l->montant]),
        ];
    }
}
