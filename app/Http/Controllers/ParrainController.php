<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CloisonneParZone;
use App\Models\AppuiPartenaire;
use App\Models\EngagementParrain;
use App\Models\JournalActivite;
use App\Models\Parrain;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module « Parrains », vue « Répertoire des parrains » : le niveau central gère le répertoire
 * (identité, engagements d'un particulier, protocoles ou conventions d'une organisation) ; les autres le consultent.
 * L'État y figure comme parrain unique, sans accord signé (Parrain::etat()). La zone d'intervention se choisit à l'extraction
 * de la liste d'OEV proposée au parrain (Pilotage > Extractions).
 */
class ParrainController extends Controller
{
    use CloisonneParZone;

    public function index(Request $request): View
    {
        // L'État parrain existe toujours (créé par migration ; recréé s'il a été retiré de la base)
        Parrain::etat();

        $filtres = [
            'q' => trim((string) $request->query('q', '')),
            'type' => (string) $request->query('type', ''),
            'actif' => (string) $request->query('actif', ''),
        ];

        $parrains = Parrain::withCount(['appuis as oev_appuyes_count' => fn ($q) => $q->select(DB::raw('count(distinct oev_id)'))])
            ->when($filtres['q'] !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('nom', "%{$filtres['q']}%")
                ->orWhereLike('contact_nom', "%{$filtres['q']}%")))
            ->when(array_key_exists($filtres['type'], Parrain::TYPES), fn ($q) => $q->where('type', $filtres['type']))
            ->when(in_array($filtres['actif'], ['1', '0'], true), fn ($q) => $q->where('actif', $filtres['actif'] === '1'))
            ->orderByDesc('actif')
            ->orderBy('nom')
            ->paginate(15)
            ->withQueryString();

        return view('parrainage.parrains.index', [
            'parrains' => $parrains,
            'filtres' => $filtres,
            // Fenêtre « Nouveau parrain »
            'formulaire' => $request->user()->can(Permissions::GERER_PARRAINS) ? $this->donneesFormulaire(new Parrain(['actif' => true])) : null,
        ]);
    }

    /** La création se fait dans une fenêtre du répertoire. */
    public function create(): RedirectResponse
    {
        return redirect()->route('parrainage.parrains.index', ['nouveau' => 1]);
    }

    public function store(Request $request): RedirectResponse
    {
        $donnees = $this->valider($request);

        $parrain = DB::transaction(function () use ($request, $donnees) {
            $parrain = Parrain::create($donnees + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
            JournalActivite::consigner('parrain.creation', $parrain, "Création du parrain {$parrain->nom}");

            return $parrain;
        });

        return redirect()->route('parrainage.parrains.show', $parrain)->with('success', "Parrain « {$parrain->nom} » enregistré.");
    }

    public function show(Parrain $parrain): View
    {
        $parrain->load('engagements');
        // Statistiques limitées aux OEV de la zone de l'utilisateur
        $appuis = $this->cloisonner(AppuiPartenaire::where('parrain_id', $parrain->id), 'oev');

        return view('parrainage.parrains.show', [
            'parrain' => $parrain,
            'oevAppuyes' => (clone $appuis)->distinct()->count('oev_id'),
            'parAnnee' => (clone $appuis)
                ->selectRaw('annee, count(distinct oev_id) as oev, count(*) as appuis, coalesce(sum(montant), 0) as montant')
                ->groupBy('annee')
                ->orderByDesc('annee')
                ->get(),
        ]);
    }

    public function edit(Parrain $parrain): View
    {
        return view('parrainage.parrains.edit', $this->donneesFormulaire($parrain));
    }

    public function update(Request $request, Parrain $parrain): RedirectResponse
    {
        $donnees = $this->valider($request, $parrain);

        DB::transaction(function () use ($request, $parrain, $donnees) {
            $etaitActif = $parrain->actif;
            $parrain->update($donnees + ['updated_by' => $request->user()->id]);

            $description = match (true) {
                $etaitActif && ! $parrain->actif => "Désactivation du parrain {$parrain->nom}",
                ! $etaitActif && $parrain->actif => "Réactivation du parrain {$parrain->nom}",
                default => "Modification du parrain {$parrain->nom}",
            };
            JournalActivite::consigner('parrain.modification', $parrain, $description, [
                'champs' => array_values(array_diff(array_keys($parrain->getChanges()), ['updated_at', 'updated_by'])),
            ]);
        });

        return redirect()->route('parrainage.parrains.show', $parrain)->with('success', 'Parrain mis à jour.');
    }

    public function destroy(Parrain $parrain): RedirectResponse
    {
        if (! $parrain->estSupprimable()) {
            return back()->with('error', "« {$parrain->nom} » a des appuis ou des contributions : désactivez-le au lieu de le supprimer.");
        }

        DB::transaction(function () use ($parrain) {
            foreach ($parrain->engagements as $engagement) {
                $this->supprimerConvention($engagement);
            }
            JournalActivite::consigner('parrain.suppression', null, "Suppression du parrain {$parrain->nom}", ['parrain_id' => $parrain->id]);
            $parrain->delete();
        });

        return redirect()->route('parrainage.parrains.index')->with('success', 'Parrain supprimé.');
    }

    /**
     * Accord signé avec le parrain : engagement (particulier), protocole d'entente ou convention de partenariat
     * (organisation) ; document obligatoire, date de signature, durée. L'État n'en a pas. Le nombre d'OEV, la nature
     * et les critères se choisissent à chaque appui (liste d'OEV pour ce parrain).
     */
    public function storeEngagement(Request $request, Parrain $parrain): RedirectResponse
    {
        abort_unless($parrain->aDesAccords(), 404);
        $accord = $parrain->accord();

        $donnees = $request->validateWithBag('engagement', [
            // Année sur 4 chiffres (un champ date accepte sinon jusqu'à 6 chiffres)
            'date_engagement' => ['required', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:2100-12-31'],
            'duree_mois' => ['nullable', 'integer', 'min:1', 'max:600'],
            'convention' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
        ], [
            'date_engagement.required' => 'Indiquez la date de signature.',
            'date_engagement.regex' => 'La date de signature n’est pas valide (année sur 4 chiffres).',
            'date_engagement.after_or_equal' => 'La date de signature n’est pas valide (année sur 4 chiffres).',
            'date_engagement.before_or_equal' => 'La date de signature n’est pas valide (année sur 4 chiffres).',
            'convention.required' => 'Chargez le document signé.',
            'convention.mimes' => 'Le document doit être un fichier PDF, Word ou une image.',
            'convention.max' => 'Le document ne doit pas dépasser 5 Mo.',
        ]);

        $fichier = $request->file('convention');
        $engagement = $parrain->engagements()->create(collect($donnees)->except('convention')->all() + [
            'natures_appui' => [],
            'convention_chemin' => $fichier->store("parrains/{$parrain->id}", 'local'),
            'convention_nom' => $fichier->getClientOriginalName(),
            'created_by' => $request->user()->id,
        ]);

        JournalActivite::consigner('parrain.engagement', $parrain, "{$accord['titre']} du {$engagement->date_engagement->format('d/m/Y')} chargé");

        return redirect()->route('parrainage.parrains.show', $parrain)->with('success', ucfirst($accord['court']) . ' enregistré.');
    }

    public function destroyEngagement(Parrain $parrain, EngagementParrain $engagement): RedirectResponse
    {
        abort_unless($engagement->parrain_id === $parrain->id, 404);

        $this->supprimerConvention($engagement);
        $engagement->delete();
        $accord = $parrain->accord();
        JournalActivite::consigner('parrain.engagement_suppression', $parrain, "{$accord['titre']} du {$engagement->date_engagement->format('d/m/Y')} supprimé");

        return redirect()->route('parrainage.parrains.show', $parrain)->with('success', ucfirst($accord['court']) . ' supprimé.');
    }

    public function convention(Parrain $parrain, EngagementParrain $engagement): StreamedResponse
    {
        /** @var \Illuminate\Filesystem\FilesystemAdapter $disque */
        $disque = Storage::disk('local');
        abort_unless($engagement->parrain_id === $parrain->id && $engagement->convention_chemin && $disque->exists($engagement->convention_chemin), 404);

        return $disque->response($engagement->convention_chemin, $engagement->convention_nom);
    }

    private function donneesFormulaire(Parrain $parrain): array
    {
        return ['parrain' => $parrain];
    }

    /** Champs d'un parrain ; l'État garde son type (il n'en change pas, et aucun autre ne le devient). */
    private function valider(Request $request, ?Parrain $parrain = null): array
    {
        if ($parrain?->estEtat()) {
            $request->merge(['type' => Parrain::TYPE_ETAT]);
        }
        $donnees = $request->validate([
            'type' => ['required', Rule::in($parrain?->estEtat() ? [Parrain::TYPE_ETAT] : array_keys(Parrain::TYPES_SAISIE))],
            'nom' => ['required', 'string', 'max:200'],
            'contact_nom' => ['nullable', 'string', 'max:150'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'adresse' => ['nullable', 'string', 'max:255'],
        ], [
            'nom.required' => 'Indiquez le nom ou la raison sociale du parrain.',
        ]);

        return $donnees + ['actif' => $request->boolean('actif')];
    }

    private function supprimerConvention(EngagementParrain $engagement): void
    {
        if ($engagement->convention_chemin) {
            Storage::disk('local')->delete($engagement->convention_chemin);
        }
    }
}
