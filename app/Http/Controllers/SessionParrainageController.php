<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CloisonneParZone;
use App\Models\JournalActivite;
use App\Models\Region;
use App\Models\SessionParrainage;
use App\Services\Parrainage\ParrainageService;
use App\Services\Parrainage\SourceSelection;
use App\Services\Parrainage\TransitionSessionInvalide;
use App\Support\Montant;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Module « Sessions » du parrainage : le niveau central ouvre une session (enveloppe, plafond,
 * financement, options de sélection), répartit les quotas régionaux et la fait avancer jusqu'à
 * la clôture. Les DR et DP consultent.
 */
class SessionParrainageController extends Controller
{
    private const RETENUS_PAR_PAGE = 50;

    use CloisonneParZone;

    public function __construct(
        private readonly ParrainageService $parrainage,
        private readonly SourceSelection $sourceSelection,
    ) {
    }

    public function index(Request $request): View
    {
        $filtres = [
            'annee' => (string) $request->query('annee', ''),
            'type_appui' => (string) $request->query('type_appui', ''),
            'etat' => (string) $request->query('etat', ''),
        ];

        $sessions = SessionParrainage::query()
            ->withCount(['beneficiaires', 'beneficiaires as nb_retenus' => fn ($q) => $q->retenus()])
            ->when($filtres['annee'] !== '', fn ($q) => $q->where('annee', $filtres['annee']))
            ->when(array_key_exists($filtres['type_appui'], SessionParrainage::TYPES_APPUI), fn ($q) => $q->where('type_appui', $filtres['type_appui']))
            ->when(array_key_exists($filtres['etat'], SessionParrainage::ETATS), fn ($q) => $q->where('etat', $filtres['etat']))
            ->orderByDesc('annee')
            ->orderBy('numero')
            ->paginate(15)
            ->withQueryString();

        return view('parrainage.sessions.index', [
            'sessions' => $sessions,
            'filtres' => $filtres,
            'annees' => SessionParrainage::distinct()->orderByDesc('annee')->pluck('annee'),
            // Fenêtre « Nouvelle session »
            'formulaire' => $request->user()->can(Permissions::GERER_SESSIONS_PARRAINAGE) ? $this->donneesFormulaire($this->nouvelleSession()) : null,
        ]);
    }

    /** La création se fait dans une fenêtre de la liste des sessions. */
    public function create(): RedirectResponse
    {
        return redirect()->route('parrainage.sessions.index', ['nouveau' => 1]);
    }

    /** Session proposée par défaut à l'ouverture : année scolaire en cours (le numéro est attribué à l'enregistrement). */
    private function nouvelleSession(): SessionParrainage
    {
        return new SessionParrainage([
            'annee' => self::anneeScolaireCourante(),
            'type_appui' => SessionParrainage::TYPE_SCOLAIRE,
            'date_ouverture' => now(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $donnees = $this->valider($request);

        $session = DB::transaction(function () use ($request, $donnees) {
            // Numéro attribué automatiquement : le suivant pour l'année scolaire
            $session = SessionParrainage::create($donnees['session'] + [
                'numero' => SessionParrainage::prochainNumero($donnees['session']['annee']),
                'etat' => SessionParrainage::ETAT_EN_COURS,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            JournalActivite::consigner('session_parrainage.creation', $session, "Création de la session {$session->reference()}", [
                'enveloppe' => $session->enveloppe,
                'plafond_beneficiaire' => $session->plafond_beneficiaire,
            ]);

            return $session;
        });

        // Session ouverte : on enchaîne sur son peuplement (recherche et ajout des OEV)
        return redirect()->route('parrainage.sessions.selection', $session)
            ->with('success', "Session {$session->reference()} ouverte : ajoutez maintenant les OEV à la session.");
    }

    /** Suppression d'une session avec sa sélection et ses quotas (journal conservé). */
    public function destroy(Request $request, SessionParrainage $session): RedirectResponse
    {
        if (! $session->peutEtreSupprimeePar($request->user())) {
            return back()->with('error', "La session est « {$session->libelleEtat()} » : seul un administrateur peut la supprimer.");
        }

        $reference = $session->reference();
        DB::transaction(function () use ($session, $reference, $request) {
            JournalActivite::consigner('session_parrainage.suppression', $session, "Suppression de la session {$reference}", [
                'etat' => $session->etat,
                'enveloppe' => $session->enveloppe,
                'beneficiaires' => $session->beneficiaires()->count(),
            ], $request->user());
            $session->delete();
        });

        return redirect()->route('parrainage.sessions.index')->with('success', "Session {$reference} supprimée.");
    }

    public function show(Request $request, SessionParrainage $session): View
    {
        $session->load(['quotas', 'sessionOrigine', 'createur']);
        $vue = $request->query('vue') === 'quotas' && $session->quotas_actifs ? 'quotas' : 'informations';
        $gere = $request->user()->can(Permissions::GERER_SESSIONS_PARRAINAGE);

        // « Répartir au prorata » : proposition affichée dans le formulaire, enregistrée seulement si l'agent valide
        $prorata = $vue === 'quotas' && $request->boolean('prorata') && $gere && $session->parametresModifiables();

        $origine = $session->sessionOrigine;
        $retenus = fn () => $session->beneficiaires()->retenus()->tap(fn ($q) => $this->cloisonner($q, 'oev'));
        $engageOrigine = $origine ? $this->sourceSelection->montantEngage($origine) : null;

        return view('parrainage.sessions.show', [
            'session' => $session,
            'vue' => $vue,
            'gere' => $gere,
            'regions' => Region::orderBy('nom')->get(['id', 'nom']),
            'quotas' => $prorata
                ? $this->parrainage->proposerQuotasAuProrata($session)
                : $session->quotas->pluck('montant', 'region_id')->all(),
            'prorata' => $prorata,
            'eligibles' => $vue === 'quotas' ? $this->sourceSelection->eligiblesParRegion($session) : [],
            'resteOrigine' => $engageOrigine === null || ! $origine->aUneEnveloppe() ? null : $origine->enveloppe - $engageOrigine,
            // OEV retenus sur la liste de la session (dans la zone de l'utilisateur), page par page ; nombre et
            // montant total calculés par la base
            'retenus' => $vue === 'informations'
                ? $retenus()->with(['oev.province', 'oev.commune', 'region', 'suivi'])
                    ->orderBy('id')
                    ->paginate(self::RETENUS_PAR_PAGE)
                    ->withQueryString()
                : null,
            'totalRetenus' => $vue === 'informations'
                ? $retenus()->toBase()->selectRaw('count(*) as nombre, coalesce(sum(montant_retenu), 0) as montant')->first()
                : null,
        ]);
    }

    public function edit(SessionParrainage $session): View|RedirectResponse
    {
        if (! $session->estModifiable()) {
            return redirect()->route('parrainage.sessions.show', $session)
                ->with('error', 'Cette session est clôturée : elle ne peut plus être modifiée.');
        }

        return view('parrainage.sessions.edit', $this->donneesFormulaire($session));
    }

    public function update(Request $request, SessionParrainage $session): RedirectResponse
    {
        if (! $session->estModifiable()) {
            return redirect()->route('parrainage.sessions.show', $session)
                ->with('error', 'Cette session est clôturée : elle ne peut plus être modifiée.');
        }

        // Session validée : plafond et options sont figés ; la description change, et l'enveloppe peut être
        // renseignée (ou corrigée) plus tard, sans descendre sous le montant déjà engagé
        if (! $session->parametresModifiables()) {
            $request->merge(['enveloppe' => Montant::normaliserSaisie($request->input('enveloppe'))]);
            $engage = $this->sourceSelection->montantEngage($session) ?? 0;
            $donnees = $request->validate([
                'description' => ['required', 'string', 'max:255'],
                'enveloppe' => ['nullable', 'integer', 'min:1', function (string $attribut, $valeur, \Closure $echec) use ($engage, $session) { // NOSONAR : $attribut imposé par Laravel (règle de validation appelée avec ses 3 paramètres par position)
                    if ($valeur !== null && (int) $valeur < $engage) {
                        $echec('L’enveloppe ne peut pas être inférieure au montant déjà engagé (' . Montant::fcfa($engage) . ').');
                    }
                    if ($valeur === null && $session->quotas_actifs) {
                        $echec('Les quotas par région sont actifs : l’enveloppe est obligatoire.');
                    }
                }],
            ], ['enveloppe.min' => 'L’enveloppe doit être strictement positive.']);
            $session->update($donnees + ['updated_by' => $request->user()->id]);
            JournalActivite::consigner('session_parrainage.modification', $session, "Modification de la session {$session->reference()}", [
                'champs' => array_keys($session->getChanges()),
            ]);

            return redirect()->route('parrainage.sessions.show', $session)->with('success', 'Session mise à jour.');
        }

        $donnees = $this->valider($request, $session);

        DB::transaction(function () use ($request, $session, $donnees) {
            // Changement d'année scolaire : la session prend le numéro suivant de sa nouvelle année
            $numero = $donnees['session']['annee'] === $session->annee ? [] : ['numero' => SessionParrainage::prochainNumero($donnees['session']['annee'])];
            $session->update($donnees['session'] + $numero + ['updated_by' => $request->user()->id]);

            JournalActivite::consigner('session_parrainage.modification', $session, "Modification de la session {$session->reference()}", [
                'champs' => array_values(array_diff(array_keys($session->getChanges()), ['updated_at', 'updated_by'])),
            ]);
        });

        return redirect()->route('parrainage.sessions.show', $session)->with('success', 'Session mise à jour.');
    }

    /** Vue « Quotas » : un montant par région, total ≤ enveloppe. Les régions à 0 n'ont pas de quota. */
    public function updateQuotas(Request $request, SessionParrainage $session): RedirectResponse
    {
        $retour = redirect()->route('parrainage.sessions.show', ['session' => $session, 'vue' => 'quotas']);
        if ($figes = $this->quotasFiges($session)) {
            return $retour->with('error', $figes);
        }

        $request->merge(['quotas' => array_map(Montant::normaliserSaisie(...), (array) $request->input('quotas', []))]);
        $regions = Region::pluck('id')->all();
        $validated = $request->validate([
            'quotas' => ['required', 'array'],
            'quotas.*' => ['nullable', 'integer', 'min:0'],
        ], [
            'quotas.*.integer' => 'Chaque quota doit être un montant entier en FCFA.',
            'quotas.*.min' => 'Un quota ne peut pas être négatif.',
        ]);

        $quotas = collect($validated['quotas'])->only($regions)->map(fn ($m) => (int) $m);
        if ($refus = $this->refuserQuotas($session, $quotas, $retour)) {
            return $refus;
        }

        DB::transaction(function () use ($session, $quotas) {
            $session->quotas()->whereNotIn('region_id', $quotas->filter()->keys())->delete();
            foreach ($quotas->filter() as $regionId => $montant) {
                $session->quotas()->updateOrCreate(['region_id' => $regionId], ['montant' => $montant]);
            }

            JournalActivite::consigner('session_parrainage.quotas', $session, 'Mise à jour des quotas par région', [
                'total' => $quotas->sum(),
                'quotas' => $quotas->filter()->all(),
            ]);
        });

        return $retour->with('success', 'Quotas enregistrés.');
    }

    /** Quotas non modifiables (non activés, ou session figée) : motif, sinon null. */
    private function quotasFiges(SessionParrainage $session): ?string
    {
        return match (true) {
            ! $session->quotas_actifs => 'Les quotas par région ne sont pas activés pour cette session.',
            ! $session->parametresModifiables() => "La session est « {$session->libelleEtat()} » : les quotas sont figés.",
            default => null,
        };
    }

    /** Quotas refusés : pas d'enveloppe à répartir, ou total supérieur à l'enveloppe. */
    private function refuserQuotas(SessionParrainage $session, Collection $quotas, RedirectResponse $retour): ?RedirectResponse
    {
        if (! $session->aUneEnveloppe()) {
            return $retour->with('error', 'Renseignez d’abord l’enveloppe de la session : les quotas la répartissent entre les régions.');
        }
        if ($quotas->sum() <= $session->enveloppe) {
            return null;
        }

        return back()->withInput()->withErrors(['quotas' => sprintf(
            'Le total des quotas (%s) dépasse l’enveloppe de la session (%s).',
            Montant::fcfa($quotas->sum()),
            Montant::fcfa($session->enveloppe),
        )]);
    }

    public function changerEtat(Request $request, SessionParrainage $session): RedirectResponse
    {
        $donnees = $request->validate([
            'etat' => ['required', Rule::in(array_keys(SessionParrainage::ETATS))],
            'motif' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $session = $this->parrainage->changerEtatSession($session->id, $donnees['etat'], $request->user(), $donnees['motif'] ?? null);
        } catch (TransitionSessionInvalide $e) {
            return back()->withInput()->withErrors(['etat' => $e->getMessage()]);
        }

        return redirect()->route('parrainage.sessions.show', $session)
            ->with('success', "La session est maintenant « {$session->libelleEtat()} ».");
    }

    private function donneesFormulaire(SessionParrainage $session): array
    {
        return [
            'session' => $session,
            'sessionsOrigine' => SessionParrainage::whereKeyNot($session->id)->orderByDesc('annee')->orderBy('numero')->get(),
        ];
    }

    /**
     * Champs de la session. Enveloppe facultative (renseignable plus tard) ; obligatoire pour répartir des
     * quotas par région.
     *
     * @return array{session: array}
     */
    private function valider(Request $request, ?SessionParrainage $session = null): array
    {
        $request->merge([
            'enveloppe' => Montant::normaliserSaisie($request->input('enveloppe')),
            'plafond_beneficiaire' => Montant::normaliserSaisie($request->input('plafond_beneficiaire')),
        ]);

        $annee = (string) $request->input('annee');
        $avecEnveloppe = $request->filled('enveloppe');

        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'annee' => ['required', 'regex:/^\d{4}-\d{4}$/', function (string $attribut, $valeur, \Closure $echec) use ($session) { // NOSONAR : $attribut imposé par Laravel (règle de validation appelée avec ses 3 paramètres par position)
                [$debut, $fin] = array_map('intval', explode('-', (string) $valeur) + [1 => 0]);
                if ($fin !== $debut + 1) {
                    $echec('L’année scolaire doit couvrir deux années consécutives (ex : 2026-2027).');
                }
                // Pas de session pour une année scolaire passée : l'année en cours ou la suivante (une session
                // existante d'une année passée garde la sienne)
                $debutCourant = (int) substr(self::anneeScolaireCourante(), 0, 4);
                if ($debut < $debutCourant && $session?->annee !== $valeur) {
                    $echec('Une session ne peut pas être enregistrée pour une année scolaire passée : choisissez l’année en cours ou la suivante.');
                }
            }],
            'type_appui' => ['required', Rule::in(array_keys(SessionParrainage::TYPES_APPUI))],
            'enveloppe' => [Rule::requiredIf($request->boolean('quotas_actifs')), 'nullable', 'integer', 'min:1',
                function (string $attribut, $valeur, \Closure $echec) use ($session, $request) { // NOSONAR : $attribut imposé par Laravel (règle de validation appelée avec ses 3 paramètres par position)
                    if ($session && $request->boolean('quotas_actifs') && (int) $valeur < $session->quotas()->sum('montant')) {
                        $echec('L’enveloppe ne peut pas être inférieure au total des quotas déjà répartis (' . Montant::fcfa($session->quotas()->sum('montant')) . ').');
                    }
                    $engage = $session ? $session->beneficiaires()->retenus()->sum('montant_retenu') : 0;
                    if ($valeur !== null && (int) $valeur < $engage) {
                        $echec('L’enveloppe ne peut pas être inférieure au montant des OEV déjà retenus (' . Montant::fcfa($engage) . ').');
                    }
                }],
            'plafond_beneficiaire' => ['nullable', 'integer', 'min:1', ...($avecEnveloppe ? ['lte:enveloppe'] : [])],
            'date_ouverture' => ['required', 'date'],
            'session_origine_id' => ['nullable', 'integer', Rule::exists('sessions_parrainage', 'id')->where('annee', $annee),
                Rule::notIn(array_filter([$session?->id]))],
        ], [
            'annee.regex' => 'L’année scolaire s’écrit sous la forme 2026-2027.',
            'enveloppe.required' => 'Les quotas par région répartissent l’enveloppe : renseignez-la, ou décochez les quotas.',
            'enveloppe.min' => 'L’enveloppe doit être strictement positive.',
            'plafond_beneficiaire.lte' => 'Le plafond par bénéficiaire ne peut pas dépasser l’enveloppe.',
            'session_origine_id.exists' => 'La session d’origine doit appartenir à la même année scolaire.',
            'session_origine_id.not_in' => 'Une session ne peut pas être sa propre session d’origine.',
        ]);

        return [
            'session' => $validated + [
                'quotas_actifs' => $request->boolean('quotas_actifs'),
                'exclure_deja_appuyes' => $request->boolean('exclure_deja_appuyes'),
            ],
        ];
    }

    /** Année scolaire en cours : à partir de septembre, celle qui commence. */
    public static function anneeScolaireCourante(): string
    {
        $debut = now()->month >= 9 ? now()->year : now()->year - 1;

        return $debut . '-' . ($debut + 1);
    }
}
