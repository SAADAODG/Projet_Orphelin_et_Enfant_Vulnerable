<?php

namespace App\Http\Controllers;

use App\Models\Commune;
use App\Models\Ecole;
use App\Models\JournalActivite;
use App\Support\Perimetre;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Établissements (écoles et centres de formation) depuis le formulaire du dossier enfant : le DP (ou le DR
 * pour un complément) ajoute au référentiel un établissement absent de la liste, avec sa banque et son RIB,
 * ou complète le RIB d'un établissement de sa zone qui n'en a pas. Le RIB sert au paiement des parrainages.
 *
 * Un RIB déjà enregistré ne se modifie que dans Paramètres > Écoles et centres (administrateur).
 * Réponses JSON (fenêtre du formulaire). Chaque ajout est tracé dans le journal.
 */
class EtablissementDossierController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->autoriser($request);
        $donnees = $request->validate([
            'nature' => ['required', Rule::in(array_keys(Ecole::NATURES))],
            'commune_id' => ['required', 'integer', Rule::exists('communes', 'id')],
            'nom' => ['required', 'string', 'max:255',
                Rule::unique('ecoles', 'nom')->where(fn ($q) => $q->where('commune_id', $request->input('commune_id'))->whereNull('ceb'))],
            'statut' => ['required', Rule::in(['public', 'prive'])],
            'banque' => ['nullable', 'string', 'max:120'],
            'rib' => ['nullable', 'string', 'max:60'],
        ], [
            'nom.required' => 'Saisissez le nom de l’établissement.',
            'nom.unique' => 'Cet établissement existe déjà dans cette commune : choisissez-le dans la liste.',
            'statut.required' => 'Indiquez si l’établissement est public ou privé.',
            'commune_id.required' => 'Choisissez d’abord la commune de l’enfant (étape 1).',
        ]);
        $this->verifierZone($request, Commune::findOrFail($donnees['commune_id']));

        $ecole = Ecole::create([
            'nature' => $donnees['nature'],
            'commune_id' => $donnees['commune_id'],
            'nom' => trim($donnees['nom']),
            'statut' => $donnees['statut'],
            'banque' => self::texte($donnees['banque'] ?? null),
            'rib' => self::texte($donnees['rib'] ?? null),
        ]);
        JournalActivite::consigner('etablissement.ajout', $ecole, "{$ecole->libelleNature()} « {$ecole->nom} » ajouté(e) depuis un dossier enfant", array_filter(['rib' => $ecole->rib !== null]));

        return response()->json(self::json($ecole), 201);
    }

    /** RIB (et banque) d'un établissement qui n'en a pas encore. */
    public function rib(Request $request, Ecole $ecole): JsonResponse
    {
        $this->autoriser($request);
        $this->verifierZone($request, $ecole->commune);
        abort_if(filled($ecole->rib), 422, 'Cet établissement a déjà un RIB : il se modifie dans Paramètres > Écoles et centres.');

        $donnees = $request->validate(
            ['banque' => ['nullable', 'string', 'max:120'], 'rib' => ['required', 'string', 'max:60']],
            ['rib.required' => 'Saisissez le RIB de l’établissement.'],
        );
        $ecole->update(['banque' => self::texte($donnees['banque'] ?? null) ?? $ecole->banque, 'rib' => trim($donnees['rib'])]);
        JournalActivite::consigner('etablissement.rib', $ecole, "RIB de « {$ecole->nom} » renseigné depuis un dossier enfant");

        return response()->json(self::json($ecole));
    }

    private function autoriser(Request $request): void
    {
        abort_unless($request->user()->canAny([Permissions::CONSTITUER_DOSSIERS, Permissions::VALIDER_DOSSIERS]), 403);
    }

    /** Le DP n'agit que dans sa province, le DR que dans sa région. */
    private function verifierZone(Request $request, Commune $commune): void
    {
        $perimetre = Perimetre::pour($request->user());
        $commune->loadMissing('province');

        abort_unless($perimetre->defini && match (true) {
            $perimetre->province !== null => $commune->province_id === $perimetre->province->id,
            $perimetre->region !== null => $commune->province->region_id === $perimetre->region->id,
            default => true,
        }, 403, 'Cet établissement n’est pas dans votre zone.');
    }

    private static function texte(?string $valeur): ?string
    {
        return ($valeur = trim((string) $valeur)) === '' ? null : $valeur;
    }

    /** Même forme que la liste des établissements d'une commune (EcoleController::parCommune). */
    public static function json(Ecole $ecole): array
    {
        return $ecole->only(['id', 'nom', 'ceb', 'statut', 'type', 'commune_id']) + ['a_rib' => filled($ecole->rib)];
    }
}
