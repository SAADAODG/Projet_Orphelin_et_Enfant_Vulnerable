<?php

namespace App\Http\Controllers;

use App\Models\BrouillonOev;
use App\Models\Oev;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Brouillons de « Constituer dossier enfant » (DP) : à chaque « Suivant », le formulaire enregistre la saisie en
 * arrière-plan (sans vérification), pour la reprendre après une coupure depuis la liste des dossiers. Le dossier
 * n'est créé qu'à l'enregistrement final.
 */
class BrouillonOevController extends Controller
{
    /** Champs techniques du formulaire, jamais conservés. */
    private const IGNORES = ['_token', '_method', 'soumettre', 'brouillon_id', 'etape_brouillon'];

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $utilisateur = $request->user();
        $donnees = $this->saisie($request);
        // Étape à laquelle le formulaire se rouvrira à la reprise
        $etape = max(1, min(6, (int) $request->input('etape_brouillon', 1)));
        $libelle = trim(implode(' ', array_filter([$donnees['nom'] ?? null, $donnees['prenom'] ?? null], 'is_string')));

        if (strlen((string) json_encode($donnees)) > BrouillonOev::TAILLE_MAX_OCTETS) {
            $message = 'La saisie est trop volumineuse pour être enregistrée comme brouillon.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->withInput()->withErrors(['brouillon' => $message]);
        }

        $brouillon = BrouillonOev::where('user_id', $utilisateur->id)->find((int) $request->input('brouillon_id')) ?? new BrouillonOev(['user_id' => $utilisateur->id]);
        $brouillon->fill(['libelle' => mb_substr($libelle, 0, 255) ?: null, 'etape' => $etape, 'donnees' => $donnees])->save();

        // Enregistrement en arrière-plan (bouton « Suivant ») : le formulaire garde l'identifiant pour les étapes suivantes
        if ($request->expectsJson()) {
            return response()->json(['id' => $brouillon->id, 'etape' => $etape]);
        }

        return redirect()->route('oevs.create', ['brouillon' => $brouillon->id])
            ->with('success', 'Brouillon enregistré (étape ' . $etape . '). Vous pouvez le reprendre plus tard depuis « Constituer dossier enfant ».'
                . ($request->allFiles() ? ' Les pièces jointes ne sont pas conservées dans un brouillon : sélectionnez-les à l’enregistrement du dossier.' : ''));
    }

    public function destroy(Request $request, BrouillonOev $brouillon): RedirectResponse
    {
        abort_unless($brouillon->appartientA($request->user()), 404);
        $brouillon->delete();

        return redirect()->route('oevs.index')->with('success', 'Brouillon supprimé.');
    }

    /** Saisie du formulaire, sans les fichiers ni les champs techniques. */
    private function saisie(Request $request): array
    {
        $donnees = collect($request->except(self::IGNORES))
            ->reject(fn ($valeur, $champ) => $valeur instanceof UploadedFile || array_key_exists($champ, Oev::DOCUMENTS))
            ->all();

        array_walk_recursive($donnees, function (&$valeur) {
            if ($valeur instanceof UploadedFile) {
                $valeur = null;
            }
        });

        return $donnees;
    }
}
