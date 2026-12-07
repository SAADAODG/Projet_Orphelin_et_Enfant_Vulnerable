<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CloisonneParZone;
use App\Models\BeneficiaireSession;
use App\Models\Oev;
use App\Models\Region;
use App\Models\SessionParrainage;
use App\Services\Parrainage\ParrainageService;
use App\Services\Parrainage\SelectionParrainage;
use App\Services\Parrainage\TransitionSessionInvalide;
use App\Support\Montant;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Module « Sélection » d'une session de parrainage : le niveau central filtre les OEV éligibles
 * (vulnérabilité, âge, urgence du besoin…), les ajoute à la liste de la session puis valide la liste
 * définitive. Les DR et DP consultent la sélection de leur zone.
 */
class SelectionParrainageController extends Controller
{
    use CloisonneParZone;

    private const PAR_PAGE = 50;

    /** Au-delà, « tout ajouter » demande d'affiner les filtres. */
    private const AJOUT_MAX = 2000;

    public function __construct(
        private readonly SelectionParrainage $selection,
        private readonly ParrainageService $parrainage,
    ) {
    }

    public function index(Request $request, SessionParrainage $session): View
    {
        $session->load('quotas');
        $utilisateur = $request->user();
        $perimetre = $this->zone();
        $gere = $utilisateur->can(Permissions::GERER_SESSIONS_PARRAINAGE);
        $modifiable = $gere && $session->parametresModifiables();
        // Tant que la liste est modifiable, on arrive sur tous les éligibles : les filtres ne font que réduire la liste
        $onglet = match ($request->query('onglet')) {
            'liste' => 'liste',
            'eligibles' => $session->parametresModifiables() ? 'eligibles' : 'liste',
            default => $modifiable ? 'eligibles' : 'liste',
        };
        $filtres = $this->lireFiltres($request);

        // Liste de la session : comptée par la base, affichée page par page
        // (seules PAR_PAGE lignes sont chargées, quelle que soit la taille de la liste)
        $rechercheListe = trim((string) $request->query('recherche')) ?: null;
        $lignes = fn () => $session->beneficiaires()
            ->whereHas('oev', fn ($q) => $perimetre->appliquer($q)->when($rechercheListe, fn ($q, $terme) => $q->where(fn ($q) => $q
                ->whereLike('code', "%{$terme}%")->orWhereLike('nom', "%{$terme}%")->orWhereLike('prenom', "%{$terme}%"))));
        // Nombre et montant total de chaque liste (zone de l'utilisateur), en une requête
        $totaux = $session->beneficiaires()->whereHas('oev', fn ($q) => $perimetre->appliquer($q))
            ->selectRaw('statut, count(*) as nombre, coalesce(sum(montant_retenu), 0) as montant')
            ->groupBy('statut')
            ->get()
            ->keyBy('statut');
        $nbRetenus = (int) ($totaux[BeneficiaireSession::RETENU]->nombre ?? 0);
        $retenus = $onglet === 'liste'
            ? $lignes()->retenus()->with(['oev.region', 'oev.province', 'oev.commune', 'oev.village', 'region'])
                ->orderByDesc('score')->orderBy('id')
                ->paginate(self::PAR_PAGE, ['*'], 'page_retenus')->withQueryString()
            : null;
        // Par défaut, seuls les éligibles sont listés ; le filtre « Éligibilité » affiche aussi (ou seulement) les non
        // éligibles, avec leur motif, sans pouvoir les ajouter
        $eligibles = $onglet === 'eligibles'
            ? $this->selection->candidats($session, array_merge($filtres, ['eligibilite' => $filtres['eligibilite'] ?? 'oui']))
                ->where(fn ($q) => $perimetre->appliquer($q))
                ->with(['region', 'province', 'commune', 'village'])
                ->paginate(self::PAR_PAGE)
                ->withQueryString()
            : null;
        $motifs = $eligibles ? $this->selection->motifsInegibilite($session, $eligibles->items()) : [];
        // Non éligibles retenables par dérogation (pas concernés par l'appui : âge, scolarité), avec un motif
        $derogeables = $modifiable && $motifs ? $this->selection->derogeables($session, array_keys($motifs)) : [];
        // Compléments : montant déjà versé par l'État cette année (autres sessions), pour les OEV de la page
        $dejaFinance = $eligibles ? $this->selection->dejaFinance($session, collect($eligibles->items())->pluck('id')->all()) : [];
        // Résultat du dernier parrainage, pour décider d'un nouveau
        $suivis = $eligibles ? $this->selection->derniersSuivis($eligibles->items()) : collect();
        // Coût estimé des éligibles correspondant aux filtres (ceux que « Tout ajouter » ajouterait)
        $estimation = $eligibles && ($filtres['eligibilite'] ?? null) !== 'non'
            ? $this->selection->estimationCout($session, $this->selection->eligibles($session, $filtres)->where(fn ($q) => $perimetre->appliquer($q)))
            : null;
        $nbAjoutables = $estimation['nombre'] ?? 0;

        $budget = $this->selection->budget($session);

        return view('parrainage.selection.index', [
            'session' => $session,
            'onglet' => $onglet,
            'gere' => $gere,
            'modifiable' => $modifiable,
            'retenus' => $retenus,
            'nbRetenus' => $nbRetenus,
            'montantRetenus' => (int) ($totaux[BeneficiaireSession::RETENU]->montant ?? 0),
            'rechercheListe' => $rechercheListe,
            'eligibles' => $eligibles,
            'motifs' => $motifs,
            'derogeables' => $derogeables,
            'dejaFinance' => $dejaFinance,
            'suivis' => $suivis,
            'nbAjoutables' => $nbAjoutables,
            'estimation' => $estimation,
            'filtres' => $filtres,
            'nbFiltres' => count(array_filter($filtres, fn ($v) => $v !== null && $v !== '' && $v !== [])),
            'budget' => $budget,
            'regions' => Region::orderBy('nom')->get(['id', 'nom']),
            'localites' => $perimetre->filtrerArborescence(Region::arborescence()),
        ]);
    }

    /** Ajout des OEV cochés, ou de tous les éligibles correspondant aux filtres (« tout ajouter »). */
    public function ajouter(Request $request, SessionParrainage $session): RedirectResponse
    {
        if ($refus = $this->refuserSiFigee($session)) {
            return $refus;
        }

        // Dérogation : OEV non concernés par l'appui (âge, scolarité) retenus quand même, avec un motif obligatoire
        $derogations = array_values(array_unique(array_map('intval', (array) $request->input('derogations', []))));
        $motif = trim((string) $request->input('motif_derogation'));
        if ($derogations && mb_strlen($motif) < 5) {
            return back()->withInput()->with('error', 'Indiquez le motif de la dérogation pour les OEV non éligibles cochés (au moins 5 caractères).');
        }

        [$ids, $erreur] = $this->oevsAAjouter($request, $session, (bool) $derogations);
        if ($erreur === null) {
            // Tout ou rien : un ajout qui dépasserait l'enveloppe ou un quota est refusé en entier
            $compte = $this->selection->ajouter($session, $ids, $request->user(), $derogations, $derogations ? mb_substr($motif, 0, 1000) : null);
            $erreur = $compte['refus'] ? 'Aucun OEV ajouté : ' . $compte['refus'] : null;
        }
        if ($erreur !== null) {
            return back()->with('error', $erreur);
        }

        return redirect()->route('parrainage.sessions.selection', $session)->with('success', $compte['retenus'] === 0
            ? 'Aucun OEV ajouté : ils ne sont plus éligibles à cette session.'
            : "{$compte['retenus']} OEV retenu(s) sur la liste de la session.");
    }

    /** Proposition automatique : les OEV les plus urgents de chaque région, dans la limite de son quota. */
    public function proposer(Request $request, SessionParrainage $session): RedirectResponse
    {
        if ($refus = $this->refuserSiFigee($session)) {
            return $refus;
        }
        if (! $session->quotas_actifs || $session->quotas()->doesntExist()) {
            return redirect()->route('parrainage.sessions.show', ['session' => $session, 'vue' => 'quotas'])
                ->with('error', 'Enregistrez d’abord les quotas par région.');
        }

        $resultat = $this->selection->proposerSelonQuotas($session, $request->user());
        if ($resultat['refus']) {
            return back()->with('error', 'Aucun OEV ajouté : ' . $resultat['refus']);
        }

        $detail = collect($resultat['regions'])->map(fn ($n, $region) => "{$region} : {$n}")->implode(', ');

        return redirect()->route('parrainage.sessions.selection', ['session' => $session, 'onglet' => 'liste'])->with('success', $resultat['retenus']
            ? "{$resultat['retenus']} OEV proposé(s) selon les quotas ({$detail}). Vérifiez la liste, puis validez-la."
            : 'Aucun OEV à proposer : les quotas sont déjà utilisés ou aucun OEV éligible ne tient dans le reste.');
    }

    /**
     * OEV cochés, ou tous les éligibles correspondant aux filtres (« tout ajouter »).
     *
     * @return array{0: array<int, int>, 1: ?string} identifiants, message d'erreur éventuel
     */
    private function oevsAAjouter(Request $request, SessionParrainage $session, bool $avecDerogations = false): array
    {
        if ($request->boolean('tous')) {
            $requete = $this->selection->eligibles($session, $this->lireFiltres($request));
            if ((clone $requete)->count() > self::AJOUT_MAX) {
                return [[], 'Trop d’OEV correspondent à ces filtres (plus de ' . self::AJOUT_MAX . ') : affinez la recherche avant de tout ajouter.'];
            }
            // Le tri par score (colonne calculée) est retiré : seuls les identifiants sont lus
            $ids = $requete->reorder()->pluck('oevs.id')->all();
        } else {
            $ids = array_map('intval', (array) $request->input('oev_ids', []));
        }

        return [$ids, $ids || $avecDerogations ? null : 'Cochez au moins un OEV à ajouter.'];
    }

    /** Correction des frais réels d'un OEV de la liste. */
    public function modifier(Request $request, SessionParrainage $session, BeneficiaireSession $ligne): RedirectResponse
    {
        abort_unless((int) $ligne->session_parrainage_id === (int) $session->id, 404);
        if ($refus = $this->refuserSiFigee($session)) {
            return $refus;
        }

        $request->merge(['frais_reels' => Montant::normaliserSaisie($request->input('frais_reels'))]);
        $donnees = $request->validate(['frais_reels' => ['nullable', 'integer', 'min:0']], [
            'frais_reels.integer' => 'Les frais réels doivent être un montant entier en FCFA.',
        ]);
        $frais = isset($donnees['frais_reels']) ? (int) $donnees['frais_reels'] : null;
        $erreur = $this->selection->modifierFrais($session, $ligne, $frais, $request->user());

        return back()->with($erreur ? 'error' : 'success', $erreur ? 'Impossible : ' . $erreur : 'Frais réels mis à jour.');
    }

    /** Montants estimatifs : enfant d'âge scolaire à inscrire, OEV en formation professionnelle. */
    public function estimations(Request $request, SessionParrainage $session): RedirectResponse
    {
        if ($refus = $this->refuserSiFigee($session)) {
            return $refus;
        }

        $request->merge([
            'estimation_scolarisation' => Montant::normaliserSaisie($request->input('estimation_scolarisation')),
            'estimation_formation' => Montant::normaliserSaisie($request->input('estimation_formation')),
        ]);
        $donnees = $request->validate([
            'estimation_scolarisation' => ['nullable', 'integer', 'min:0'],
            'estimation_formation' => ['nullable', 'integer', 'min:0'],
        ], [
            'integer' => 'Le montant estimatif doit être un montant entier en FCFA.',
            'min' => 'Le montant estimatif ne peut pas être négatif.',
        ]);
        $montant = fn (string $cle) => isset($donnees[$cle]) ? (int) $donnees[$cle] : null;

        $recalculees = $this->selection->modifierEstimations($session, $montant('estimation_scolarisation'), $montant('estimation_formation'), $request->user());

        return back()->with('success', 'Montants estimatifs enregistrés' . ($recalculees ? " ; {$recalculees} OEV déjà ajouté(s) recalculé(s)." : '.'));
    }

    public function retirer(Request $request, SessionParrainage $session, BeneficiaireSession $ligne): RedirectResponse
    {
        abort_unless((int) $ligne->session_parrainage_id === (int) $session->id, 404);
        if ($refus = $this->refuserSiFigee($session)) {
            return $refus;
        }

        $this->selection->retirer($session, $ligne, $request->user());

        return back()->with('success', 'OEV retiré de la sélection.');
    }

    /** Validation de la liste définitive : la session passe à « Validée » (liste et budget figés). */
    public function valider(Request $request, SessionParrainage $session): RedirectResponse
    {
        try {
            $this->parrainage->changerEtatSession($session->id, SessionParrainage::ETAT_VALIDEE, $request->user());
        } catch (TransitionSessionInvalide $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('parrainage.sessions.selection', $session)
            ->with('success', 'Liste définitive validée : la session est maintenant « Validée ».');
    }

    private function refuserSiFigee(SessionParrainage $session): ?RedirectResponse
    {
        return $session->parametresModifiables() ? null : redirect()->route('parrainage.sessions.selection', $session)
            ->with('error', "La session est « {$session->libelleEtat()} » : sa liste est figée.");
    }

    /**
     * Filtres de recherche des éligibles, limités aux valeurs connues. Sauf la recherche, l'âge et
     * l'éligibilité, chaque filtre accepte plusieurs valeurs (ex : plusieurs régions ou vulnérabilités).
     */
    private function lireFiltres(Request $request): array
    {
        $choix = fn (string $cle, array $liste) => array_key_exists((string) $request->input($cle), $liste) ? (string) $request->input($cle) : null;
        $plusieurs = fn (string $cle, array $liste) => array_values(array_unique(array_filter(
            array_map('strval', (array) $request->input($cle, [])),
            fn ($v) => array_key_exists($v, $liste),
        )));
        $identifiants = fn (string $cle) => array_values(array_unique(array_filter(array_map('intval', (array) $request->input($cle, [])))));
        $entier = fn (string $cle, int $max) => is_numeric($request->input($cle)) ? min($max, max(0, (int) $request->input($cle))) : null;

        return [
            'q' => trim((string) $request->input('q')) ?: null,
            'type' => $plusieurs('type', [SessionParrainage::TYPE_SCOLAIRE => 1, SessionParrainage::TYPE_FORMATION => 1]),
            // Régions entières, ou seulement certaines provinces de ces régions
            'regions' => $identifiants('regions'),
            'provinces' => $identifiants('provinces'),
            'sexe' => $plusieurs('sexe', Oev::SEXES),
            'age_min' => $entier('age_min', 25),
            'age_max' => $entier('age_max', 25),
            'statut' => $plusieurs('statut', Oev::STATUTS),
            'vulnerabilite' => $plusieurs('vulnerabilite', Oev::vulnerabilites()),
            'handicap' => $plusieurs('handicap', ['1' => 1, '0' => 1]),
            'scolarite' => $plusieurs('scolarite', SelectionParrainage::SITUATIONS),
            'niveau_etude' => $plusieurs('niveau_etude', Oev::NIVEAUX_ETUDE),
            'groupe_population' => $plusieurs('groupe_population', Oev::groupesPopulation()),
            // Vide : éligibles seulement ; « non » : non éligibles seulement ; « tous » : les deux
            'eligibilite' => $choix('eligibilite', ['oui' => 1, 'non' => 1, 'tous' => 1]),
        ];
    }
}
