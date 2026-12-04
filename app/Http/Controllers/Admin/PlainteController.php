<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JournalActivite;
use App\Models\Plainte;
use App\Services\Parrainage\FichiersExtraction;
use App\Support\Montant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Plaintes des usagers. Une plainte n'est pas traitée : elle est reçue, puis lue à sa première ouverture.
 * La liste se filtre par nature, lecture et mot-clé ; l'extraction (Excel ou PDF) reprend les mêmes filtres.
 */
class PlainteController extends Controller
{
    public function __construct(private readonly FichiersExtraction $fichiers)
    {
    }

    public function index(Request $request): View
    {
        $filtres = $this->lireFiltres($request);

        $plaintes = $this->requete($filtres)
            ->with(['province', 'commune'])
            ->paginate(15)
            ->withQueryString();

        // Compteurs de lecture : ils suivent la nature et la recherche, pas l'onglet choisi
        $base = $this->requete(['lecture' => null] + $filtres);
        $compteurs = [
            Plainte::NON_LUE => (clone $base)->nonLues()->count(),
            Plainte::LUE => (clone $base)->lues()->count(),
        ];

        return view('admin.plaintes.index', [
            'plaintes' => $plaintes,
            'lecture' => $filtres['lecture'],
            'objet' => $filtres['objet'],
            'compteurs' => $compteurs,
            'total' => array_sum($compteurs),
        ]);
    }

    /**
     * Détail d'une plainte. La première ouverture la marque comme lue.
     */
    public function show(Plainte $plainte): View
    {
        if (! $plainte->lu_at) {
            $plainte->forceFill(['lu_at' => now()])->save();
        }

        return view('admin.plaintes.show', ['plainte' => $plainte]);
    }

    /**
     * Extraction des plaintes de la liste (mêmes filtres), en Excel ou en PDF.
     */
    public function export(Request $request): Response|StreamedResponse|RedirectResponse
    {
        $format = $request->validate(['format' => ['required', Rule::in(['xlsx', 'pdf'])]])['format'];
        $filtres = $this->lireFiltres($request);
        $requete = $this->requete($filtres);
        $total = (clone $requete)->count();

        $retour = redirect()->route('admin.plaintes.index', array_filter($filtres));
        if ($total === 0) {
            return $retour->with('error', 'Aucune plainte ne correspond à ces critères : rien à extraire.');
        }
        $colonnes = $this->colonnes();
        $max = $format === 'pdf' ? FichiersExtraction::PDF_LIGNES_MAX : FichiersExtraction::lignesExcelMax(count($colonnes));
        if ($total > $max) {
            return $retour->with('error', Montant::nombre($total).' plaintes correspondent aux critères : '
                .($format === 'pdf' ? 'le PDF est limité à '.Montant::nombre($max).' lignes. Exportez en Excel ou affinez les filtres.'
                    : "l’export Excel est limité à ".Montant::nombre($max).' lignes. Affinez les filtres.'));
        }

        $utilisateur = $request->user();
        JournalActivite::consigner('extraction.plaintes', null, "Extraction de {$total} plainte(s) ({$format})", [
            'filtres' => array_filter($filtres),
            'lignes' => $total,
            'format' => $format,
        ]);

        $entete = [
            'titre' => 'Extraction des plaintes',
            'lignes' => array_values(array_filter([
                'Nature : '.($filtres['objet'] ? Plainte::OBJETS[$filtres['objet']] : 'toutes'),
                $filtres['lecture'] ? 'Lecture : '.Str::lower(Plainte::LECTURES[$filtres['lecture']]) : null,
                $filtres['q'] ? "Recherche : « {$filtres['q']} »" : null,
                "{$total} plainte(s) · extraite(s) le ".now()->format('d/m/Y à H:i')." par {$utilisateur->name}",
            ])),
        ];
        $nom = 'plaintes-'.now()->format('Y-m-d-His').'.'.$format;

        return $format === 'pdf'
            ? $this->fichiers->listePdf($requete->with(['province', 'commune'])->get(), $colonnes, $entete, $nom)
            : $this->fichiers->listeExcel(FichiersExtraction::dansLOrdre($requete, ['province', 'commune']), $colonnes, $entete, $nom, 'Plaintes');
    }

    /** Filtres de la liste, lus dans l'adresse ; une valeur inconnue est refusée. */
    private function lireFiltres(Request $request): array
    {
        $request->validate([
            'objet' => ['nullable', Rule::in(array_keys(Plainte::OBJETS))],
            'lecture' => ['nullable', Rule::in(array_keys(Plainte::LECTURES))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return [
            'objet' => $request->query('objet') ?: null,
            'lecture' => $request->query('lecture') ?: null,
            'q' => trim((string) $request->query('q')) ?: null,
        ];
    }

    private function requete(array $f): Builder
    {
        return Plainte::query()
            ->when($f['objet'], fn ($query, $objet) => $query->where('objet', $objet))
            ->when($f['lecture'] === Plainte::NON_LUE, fn ($query) => $query->nonLues())
            ->when($f['lecture'] === Plainte::LUE, fn ($query) => $query->lues())
            ->when($f['q'], function ($query, $terme) {
                $q = '%'.$terme.'%';
                $query->where(fn ($sub) => $sub
                    ->whereLike('reference', $q)
                    ->orWhereLike('description', $q)
                    ->orWhereLike('localite', $q)
                    ->ouLocaliteContient($q));
            })
            ->latest()
            ->orderByDesc('id');
    }

    /** Colonnes de l'extraction : libellé => valeur. */
    private function colonnes(): array
    {
        return [
            'Référence' => fn (Plainte $p) => $p->reference,
            'Reçue le' => fn (Plainte $p) => $p->created_at?->format('d/m/Y H:i'),
            'Nature' => fn (Plainte $p) => $p->objet_libelle,
            'Description' => fn (Plainte $p) => $p->description,
            'Lieu' => fn (Plainte $p) => collect([$p->province?->nom, $p->commune?->nom, $p->localite])->filter()->implode(' — ') ?: null,
            'Plaignant' => fn (Plainte $p) => $p->anonyme || ! $p->nom ? 'Anonyme' : $p->nom,
            'Téléphone' => fn (Plainte $p) => $p->telephone,
            'E-mail' => fn (Plainte $p) => $p->email,
            'Lue le' => fn (Plainte $p) => $p->lu_at?->format('d/m/Y H:i') ?? 'Non lue',
        ];
    }
}
