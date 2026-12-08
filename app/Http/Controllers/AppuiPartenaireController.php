<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CloisonneParZone;
use App\Models\AppuiPartenaire;
use App\Models\JournalActivite;
use App\Models\ListeParrain;
use App\Models\NatureAppui;
use App\Models\Oev;
use App\Models\Parrain;
use App\Services\Parrainage\ParrainageService;
use App\Support\Montant;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Module « Parrains », vue « Appuis enregistrés » : un parrain appuie un OEV pendant une année.
 * Les appuis s'enregistrent depuis la fiche d'un parrain, au téléchargement de sa liste d'OEV, par la DGFE
 * seule (PilotageParrainageController) ; ici, la DGFE les consulte et les corrige (un seul appui de même
 * nature par an, sauf confirmation avec motif). Le DP (sa province) et le DR (sa région) en assurent le suivi :
 * ils constatent que l'enfant a reçu l'appui (reçu, en partie, non reçu).
 */
class AppuiPartenaireController extends Controller
{
    use CloisonneParZone;

    /** Filtre du suivi : appuis sans constat, ou d'un constat donné. */
    public const FILTRES_CONSTAT = ['a_verifier' => 'À vérifier'] + AppuiPartenaire::CONSTATS + ['a_relancer' => 'Non reçus à relancer'];

    public function __construct(private readonly ParrainageService $parrainage)
    {
    }

    /** Constat de remise par le DP ou le DR de la zone : l'enfant a-t-il reçu l'appui du parrain ? */
    public function constat(Request $request, AppuiPartenaire $appui): RedirectResponse
    {
        $this->verifierAcces($appui);
        $donnees = $request->validate([
            'constat' => ['required', Rule::in(array_keys(AppuiPartenaire::CONSTATS))],
            'constate_le' => ['required', 'date', 'before_or_equal:today'],
            'constat_observation' => ['nullable', 'required_unless:constat,' . AppuiPartenaire::RECU, 'string', 'max:2000'],
        ], [
            'constat.required' => 'Indiquez si l’enfant a reçu l’appui.',
            'constate_le.required' => 'Indiquez la date du constat.',
            'constate_le.before_or_equal' => 'La date du constat ne peut pas être dans le futur.',
            'constat_observation.required_unless' => 'Expliquez ce qui n’a pas été reçu.',
        ]);

        // Sans observation, l'ancienne est effacée (elle décrivait le constat précédent) ; un nouveau constat
        // « Non reçu » attend une nouvelle relance de la DGFE
        $appui->update($donnees + ['constat_observation' => null, 'constate_par' => $request->user()->id, 'relance_le' => null, 'relance_par' => null]);
        $this->tracer('appui_partenaire.constat', $appui, 'Constat « ' . AppuiPartenaire::CONSTATS[$donnees['constat']] . ' »', [
            'constat' => $donnees['constat'], 'constate_le' => $donnees['constate_le'],
        ]);

        return back()->with('success', "Constat enregistré pour {$appui->oev->nomComplet()} : " . mb_strtolower(AppuiPartenaire::CONSTATS[$donnees['constat']]) . '.');
    }

    /**
     * Appui constaté « Non reçu » : la DGFE indique qu'elle a relancé le parrain (l'appui quitte la pastille du menu).
     * Tracé dans le journal.
     */
    public function relance(Request $request, AppuiPartenaire $appui): RedirectResponse
    {
        $this->verifierAcces($appui);
        abort_unless($appui->constat === AppuiPartenaire::NON_RECU, 422, 'Seul un appui constaté « Non reçu » se relance.');

        $appui->update(['relance_le' => now()->toDateString(), 'relance_par' => $request->user()->id]);
        $this->tracer('appui_partenaire.relance', $appui, 'Parrain relancé après un constat « Non reçu »');

        return back()->with('success', "Relance de {$appui->parrain->nom} enregistrée pour {$appui->oev->nomComplet()}.");
    }

    public function index(Request $request): View
    {
        $filtres = [
            'q' => trim((string) $request->query('q', '')),
            'annee' => (string) $request->query('annee', ''),
            'nature' => $request->integer('nature') ?: null,
            'parrain' => $request->integer('parrain') ?: null,
            // Suivi : à vérifier (pas encore de constat), ou un constat donné
            'constat' => array_key_exists((string) $request->query('constat'), self::FILTRES_CONSTAT) ? (string) $request->query('constat') : null,
        ];

        $base = fn () => AppuiPartenaire::query()
            ->tap(fn ($q) => $this->cloisonner($q, 'oev'))
            ->when($filtres['q'] !== '', fn ($q) => $q->whereHas('oev', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('code', "%{$filtres['q']}%")
                ->orWhereLike('nom', "%{$filtres['q']}%")
                ->orWhereLike('prenom', "%{$filtres['q']}%"))))
            ->when($filtres['annee'] !== '', fn ($q) => $q->where('annee', $filtres['annee']))
            ->when($filtres['nature'], fn ($q) => $q->where('nature_appui_id', $filtres['nature']))
            ->when($filtres['parrain'], fn ($q) => $q->where('parrain_id', $filtres['parrain']));
        $parConstat = $base()->toBase()->selectRaw('constat, count(*) as total')->groupBy('constat')->pluck('total', 'constat');

        $appuis = $base()
            ->with(['oev.commune', 'parrain', 'nature', 'constatePar', 'relancePar'])
            ->when($filtres['constat'] === 'a_verifier', fn ($q) => $q->whereNull('constat'))
            ->when($filtres['constat'] === 'a_relancer', fn ($q) => $q->aRelancer())
            ->when($filtres['constat'] && ! in_array($filtres['constat'], ['a_verifier', 'a_relancer'], true), fn ($q) => $q->where('constat', $filtres['constat']))
            // Les appuis à vérifier d'abord
            ->orderByRaw('case when constat is null then 0 else 1 end')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('parrainage.appuis.index', [
            'appuis' => $appuis,
            'filtres' => $filtres,
            'compteurs' => collect(AppuiPartenaire::CONSTATS)->map(fn ($libelle, $code) => (int) ($parConstat[$code] ?? 0))->all() + [
                'total' => (int) $parConstat->sum(),
                // Sans constat : le reste
                'a_verifier' => (int) $parConstat->sum() - (int) $parConstat->only(array_keys(AppuiPartenaire::CONSTATS))->sum(),
            ],
            'annees' => AppuiPartenaire::distinct()->orderByDesc('annee')->pluck('annee'),
            'natures' => NatureAppui::actives()->get(),
            'parrains' => Parrain::orderBy('nom')->pluck('nom', 'id'),
            // Fenêtre « Corriger l'appui » (DGFE) : parrains actifs, et les inactifs signalés comme tels
            'parrainsCorrection' => Parrain::orderBy('nom')->get(['id', 'nom', 'actif']),
            // « Ses appuis » d'un parrain : listes déjà remises, retéléchargeables (DGFE, administrateurs)
            'listesRemises' => $filtres['parrain'] && $request->user()->can(Permissions::ENREGISTRER_APPUIS) && $request->user()->can(Permissions::GERER_PARRAINS)
                ? ListeParrain::where('parrain_id', $filtres['parrain'])->with('auteur')->latest()->get()
                : collect(),
        ]);
    }

    public function edit(AppuiPartenaire $appui): View
    {
        $this->verifierAcces($appui);

        return view('parrainage.appuis.edit', $this->donneesFormulaire($appui->load('oev')));
    }

    public function update(Request $request, AppuiPartenaire $appui): RedirectResponse
    {
        $this->verifierAcces($appui);
        $donnees = $this->valider($request, $appui);
        if ($donnees instanceof RedirectResponse) {
            return $donnees;
        }

        DB::transaction(function () use ($request, $appui, $donnees) {
            $appui->update($donnees + ['updated_by' => $request->user()->id]);
            $this->tracer('appui_partenaire.modification', $appui, 'Modification', [
                'champs' => array_values(array_diff(array_keys($appui->getChanges()), ['updated_at', 'updated_by'])),
            ]);
        });

        return redirect()->route('parrainage.appuis.index')->with('success', 'Appui mis à jour.');
    }

    /**
     * Validation d'une correction. Si l'OEV a déjà un autre appui de même nature cette année,
     * le formulaire revient avec un avertissement : l'agent confirme en indiquant un motif.
     *
     * @return array|RedirectResponse données à enregistrer, ou retour au formulaire pour confirmation
     */
    private function valider(Request $request, AppuiPartenaire $appui): array|RedirectResponse
    {
        $request->merge(['montant' => Montant::normaliserSaisie($request->input('montant'))]);
        $nature = NatureAppui::find($request->integer('nature_appui_id'));

        $regles = $this->regles($appui);
        // L'OEV doit être intégré, actif et dans la zone de l'utilisateur
        $regles['oev_id'][] = Rule::in($this->oevsSaisissables()->whereKey($request->integer('oev_id'))->pluck('id'));
        $regles['motif_doublon'] = ['nullable', 'string', 'max:2000'];

        $donnees = $request->validate($regles, $this->messages());

        $doublons = $this->parrainage->doublonsAppui($donnees['oev_id'], $donnees['annee'], $nature, $appui->id);
        $motif = trim((string) ($donnees['motif_doublon'] ?? ''));

        if ($doublons && (! $request->boolean('confirmer_doublon') || $motif === '')) {
            return back()->withInput()->with('doublons', $doublons)->withErrors(
                $request->boolean('confirmer_doublon') ? ['motif_doublon' => 'Indiquez le motif de ce deuxième appui de même nature.'] : [],
            );
        }

        return collect($donnees)->except('motif_doublon')->all() + [
            'motif_doublon' => $doublons ? $motif : null,
        ];
    }

    private function regles(AppuiPartenaire $appui): array
    {
        return [
            'oev_id' => ['required', 'integer'],
            // Un parrain désactivé ne reçoit plus d'appui (sauf celui de l'appui qu'on corrige)
            'parrain_id' => ['required', 'integer', Rule::exists('parrains', 'id')->where(fn ($q) => $q
                ->where('actif', true)
                ->orWhere('id', $appui->parrain_id))],
            'annee' => ['required', 'regex:/^\d{4}-\d{4}$/', function (string $attribut, $valeur, \Closure $echec) { // NOSONAR : $attribut imposé par Laravel (règle de validation appelée avec ses 3 paramètres par position)
                [$debut, $fin] = array_map('intval', explode('-', (string) $valeur) + [1 => 0]);
                if ($fin !== $debut + 1) {
                    $echec('L’année scolaire doit couvrir deux années consécutives (ex : 2026-2027).');
                }
            }],
            'nature_appui_id' => ['required', 'integer', Rule::exists('natures_appui', 'id')->where('actif', true)],
            'montant' => ['nullable', 'integer', 'min:0'],
            // Années sur 4 chiffres (un champ date accepte sinon jusqu'à 6 chiffres)
            'date_debut' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:2100-12-31'],
            'date_fin' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date', 'after_or_equal:date_debut', 'before_or_equal:2100-12-31'],
            'observations' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function messages(): array
    {
        return [
            'oev_id.required' => 'Choisissez l’OEV appuyé.',
            'oev_id.in' => 'Cet OEV n’est pas intégré, a été désactivé ou n’est pas dans votre zone.',
            'parrain_id.required' => 'Choisissez le parrain.',
            'parrain_id.exists' => 'Parrain inconnu ou désactivé.',
            'annee.regex' => 'L’année scolaire s’écrit sous la forme 2026-2027.',
            'nature_appui_id.required' => 'Choisissez la nature de l’appui.',
            'montant.integer' => 'Le montant doit être un nombre entier de FCFA.',
            'date_fin.after_or_equal' => 'La date de fin ne peut pas précéder la date de début.',
        ];
    }

    /** OEV pouvant recevoir un appui de l'utilisateur connecté : intégrés, non désactivés, dans sa zone. */
    private function oevsSaisissables()
    {
        return $this->cloisonner(Oev::beneficiaires());
    }

    private function verifierAcces(AppuiPartenaire $appui): void
    {
        $this->verifierZone($appui, 'oev', 'Cet appui concerne un OEV hors de votre zone.');
    }

    private function donneesFormulaire(AppuiPartenaire $appui): array
    {
        return [
            'appui' => $appui,
            'parrains' => Parrain::query()
                ->where(fn ($q) => $q->where('actif', true)->orWhere('id', $appui->parrain_id))
                ->orderBy('nom')
                ->get(),
            'natures' => NatureAppui::actives()->get(),
        ];
    }

    private function tracer(string $action, AppuiPartenaire $appui, string $origine, array $details = []): void
    {
        $appui->loadMissing(['oev', 'parrain', 'nature']);
        JournalActivite::consigner($action, $appui, sprintf(
            '%s — appui « %s » de %s à %s (%s), %s',
            $origine,
            $appui->libelleNature(),
            $appui->parrain->nom,
            $appui->oev->nomComplet(),
            $appui->oev->reference(),
            $appui->annee,
        ), $details + array_filter(['motif_doublon' => $appui->motif_doublon]));
    }
}
