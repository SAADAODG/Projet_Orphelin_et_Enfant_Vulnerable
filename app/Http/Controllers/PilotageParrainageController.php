<?php

namespace App\Http\Controllers;

use App\Models\Commune;
use App\Models\JournalActivite;
use App\Models\ListeParrain;
use App\Models\NatureAppui;
use App\Models\Oev;
use App\Models\Parrain;
use App\Models\Province;
use App\Models\Region;
use App\Models\SessionParrainage;
use App\Models\User;
use App\Services\Parrainage\ExtractionsParrainage;
use App\Services\Parrainage\FichiersExtraction;
use App\Services\Parrainage\PilotageParrainage;
use App\Services\Parrainage\SourceSelection;
use App\Support\Montant;
use App\Support\Perimetre;
use App\Support\Permissions;
use App\Models\AppuiPartenaire;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Module « Pilotage » du parrainage : tableau de bord, liste pour paiement, et « Liste d'OEV pour un parrain »
 * (affichée dans Parrains), chacun dans sa zone
 * (DP : sa province, DR : sa région, niveau central : tout le pays). Chaque extraction est tracée dans le journal.
 */
class PilotageParrainageController extends Controller
{
    /** États d'une session dont la liste définitive peut être extraite pour paiement. */
    /** Filtres à choix multiple de la liste pour un parrain. */
    private const FILTRES_MULTIPLES = ['regions', 'provinces', 'sexe', 'statut', 'vulnerabilite', 'niveau_etude', 'handicap'];

    private const ETATS_PAIEMENT = [SessionParrainage::ETAT_VALIDEE, SessionParrainage::ETAT_PAIEMENT, SessionParrainage::ETAT_CLOTUREE];

    public function __construct(
        private readonly PilotageParrainage $pilotage,
        private readonly ExtractionsParrainage $extractions,
        private readonly FichiersExtraction $fichiers,
        private readonly SourceSelection $source,
    ) {
    }

    public function tableauDeBord(Request $request): View
    {
        $f = $this->pilotage->filtres($request, $request->user());

        return view('parrainage.pilotage.tableau', [
            'f' => $f,
            // DR, DP : leur zone seulement, sans le budget ni les informations des sessions
            'central' => $request->user()->niveau() === User::NIVEAU_CENTRAL,
            'indicateurs' => $this->pilotage->indicateurs($f),
            'disponible' => $this->source->disponible(),
            'regions' => $f['perimetre']->niveau === User::NIVEAU_CENTRAL ? Region::with(['provinces' => fn ($q) => $q->orderBy('nom')])->orderBy('nom')->get() : collect(),
        ]);
    }

    /** « Liste d'OEV pour ce parrain » : ouverte depuis la fiche d'un parrain (le parrain n'est plus choisi ici). */
    public function extractions(Request $request): View|RedirectResponse
    {
        $utilisateur = $request->user();
        $parrain = Parrain::with('engagements')->find($request->integer('parrain_id'));
        if (! $parrain) {
            return redirect()->route('parrainage.parrains.index')
                ->with('info', 'Ouvrez la fiche d’un parrain, puis « Liste d’OEV pour ce parrain ».');
        }
        $filtresParrain = $parrain ? $this->filtresListeParrain($request, $parrain) : null;
        // Liste comptée par la base ; seuls les 10 premiers OEV sont lus pour l'aperçu
        $liste = $parrain ? $this->extractions->listeParrain($utilisateur, $filtresParrain) : ['nombre' => 0, 'apercu' => fn () => []];

        return view('parrainage.parrains.liste-oev', [
            'central' => $utilisateur->niveau() === User::NIVEAU_CENTRAL,
            'disponible' => $this->source->disponible(),
            'localites' => Perimetre::pour($utilisateur)->filtrerArborescence(Region::arborescence()),
            'parrain' => $parrain,
            'f' => $filtresParrain,
            'natures' => NatureAppui::actives()->get(),
            'nombreListe' => $liste['nombre'],
            'nombreCorrespondants' => $liste['correspondants'] ?? $liste['nombre'],
            'apercu' => ($liste['apercu'])(10),
            'donneesParrain' => ExtractionsParrainage::donneesListeParrain(),
            'donneesParrainChoisies' => (array) $request->input('donnees', ExtractionsParrainage::DONNEES_PARRAIN_PAR_DEFAUT),
        ]);
    }

    /** Liste pour paiement (Excel ou PDF) : niveau central et DR (leur région), session au moins « Validée ». */
    public function paiement(Request $request): Response|RedirectResponse
    {
        $utilisateur = $request->user();
        abort_unless($this->peutExtrairePaiement($utilisateur), 403);
        // La liste définitive est lue avant le contrôle de taille : mémoire relevée dès maintenant
        FichiersExtraction::prevoirGrosFichier();

        $donnees = $request->validate([
            'session_id' => ['required', 'integer', Rule::exists('sessions_parrainage', 'id')->whereIn('etat', self::ETATS_PAIEMENT)],
            'format' => ['required', Rule::in(['xlsx', 'pdf'])],
            'region_id' => ['nullable', 'integer'],
            'province_id' => ['nullable', 'integer'],
            'commune_id' => ['nullable', 'integer'],
            'etablissement_id' => ['nullable', 'integer'],
            'type_appui' => ['nullable', Rule::in(array_keys(SessionParrainage::TYPES_APPUI))],
            'colonnes_etablissement' => ['nullable', 'array'],
            'colonnes_nominatif' => ['nullable', 'array'],
        ], ['session_id.exists' => 'Choisissez une session validée : la liste définitive doit être arrêtée.']);
        // Données à faire figurer : celles cochées (nombre d'OEV et montants toujours présents : ils portent les totaux)
        $colonnesEtablissement = ExtractionsParrainage::colonnesChoisies(ExtractionsParrainage::COLONNES_ETABLISSEMENT,
            $donnees['colonnes_etablissement'] ?? null, ExtractionsParrainage::COLONNES_ETABLISSEMENT_OBLIGATOIRES);
        $colonnesNominatif = ExtractionsParrainage::colonnesChoisies(ExtractionsParrainage::COLONNES_NOMINATIF,
            $donnees['colonnes_nominatif'] ?? null, ExtractionsParrainage::COLONNES_NOMINATIF_OBLIGATOIRES, ExtractionsParrainage::NOMINATIF_PAR_DEFAUT);

        $session = SessionParrainage::findOrFail($donnees['session_id']);
        $filtres = collect($donnees)->except(['session_id', 'format', 'colonnes_etablissement', 'colonnes_nominatif'])->filter()->all();
        // Feuille la plus grande : le nominatif (une ligne par bénéficiaire). Compté avant de préparer la liste
        $nombre = $this->extractions->nombrePaiement($session, $utilisateur, $filtres);
        if ($nombre !== null && ($refus = $this->refuserSiTropGrand($nombre, count($colonnesNominatif), $donnees['format']))) {
            return $refus;
        }
        $resultat = $this->extractions->paiement($session, $utilisateur, $filtres);
        if ($refus = $this->refuserSiTropGrand($resultat['total_oev'], count($colonnesNominatif), $donnees['format'])) {
            return $refus;
        }

        JournalActivite::consigner('extraction.paiement', $session, "Liste pour paiement de la session {$session->reference()} ({$donnees['format']})", [
            'filtres' => $filtres,
            'lignes' => $resultat['total_oev'],
            'etablissements' => $resultat['etablissements']->count(),
            'colonnes' => ['par_etablissement' => array_keys($colonnesEtablissement), 'nominatif' => array_keys($colonnesNominatif)],
            'format' => $donnees['format'],
        ]);

        $entete = [
            'titre' => "Liste pour paiement — Session {$session->reference()}",
            'lignes' => array_filter([
                "Session : {$session->description} · {$session->libelleTypeAppui()} · {$session->libelleEtat()}",
                'Extraite le ' . now()->format('d/m/Y à H:i') . " par {$utilisateur->name}",
                $this->libelleFiltres($filtres),
                $resultat['disponible'] ? null : 'Données non disponibles : le module Sélection n’est pas encore branché.',
            ]),
        ];
        $nom = 'paiement-session-' . $session->annee . '-' . $session->numero . '-' . now()->format('Ymd-His') . '.' . $donnees['format'];

        return $donnees['format'] === 'pdf'
            ? $this->fichiers->paiementPdf($resultat, $entete, $nom, $colonnesEtablissement, $colonnesNominatif)
            : $this->fichiers->paiementExcel($resultat, $entete, $nom, $colonnesEtablissement, $colonnesNominatif);
    }

    /**
     * Liste d'OEV à proposer à un parrain (Excel ou PDF), avec les données cochées ; anonymisée par défaut.
     * La liste remise vaut toujours appui : chaque téléchargement enregistre un appui par OEV et par nature (nature
     * obligatoire) et garde la liste, retéléchargeable à l'identique (retelechargerListe). Données d'identité (nom, code,
     * date de naissance, tuteur…) : niveau central seulement, après confirmation explicite, tracée dans le journal.
     */
    public function listeParrain(Request $request): Response|RedirectResponse
    {
        FichiersExtraction::prevoirGrosFichier();
        $utilisateur = $request->user();
        $request->validate([
            'parrain_id' => ['required', 'integer', Rule::exists('parrains', 'id')],
            'format' => ['required', Rule::in(['xlsx', 'pdf'])],
        ]);

        $donnees = array_values(array_intersect(array_keys(ExtractionsParrainage::donneesListeParrain()),
            array_map('strval', (array) $request->input('donnees', ExtractionsParrainage::DONNEES_PARRAIN_PAR_DEFAUT))));
        if ($erreur = $this->erreurDonneesParrain($request, $donnees)) {
            return back()->withInput()->withErrors($erreur);
        }

        $parrain = Parrain::with('engagements')->findOrFail($request->integer('parrain_id'));
        $f = $this->filtresListeParrain($request, $parrain);
        if ($f['natures']->isEmpty()) {
            return back()->withInput()->withErrors(['nature_id' => 'Choisissez au moins une nature d’appui : la liste remise au parrain est enregistrée comme appuis.']);
        }
        $montant = Montant::normaliserSaisie($request->input('montant_appui'));
        if ($montant !== null && (! is_numeric($montant) || (int) $montant < 0)) {
            return back()->withInput()->withErrors(['montant_appui' => 'Le montant par OEV doit être un nombre entier en FCFA.']);
        }
        $liste = $this->extractions->listeParrain($utilisateur, $f);
        $format = $request->input('format');
        if ($refus = $this->refuserSiTropGrand($liste['nombre'], count(ExtractionsParrainage::colonnesListeParrain($donnees)), $format)) {
            return $refus;
        }

        // La liste remise au parrain vaut appui : les OEV ne sont plus proposés pour ces natures cette année
        $ids = ($liste['ids'])();
        $remise = $this->enregistrerListe($request, $parrain, $f, $ids, $montant === null ? null : (int) $montant, $donnees);
        $nombreAppuis = $ids->count() * $f['natures']->count();
        session()->flash('success', "{$nombreAppuis} appui(s) de {$parrain->nom} enregistré(s) pour les OEV de la liste.");

        $resume = collect([
            'annee' => $f['annee'],
            'natures' => $f['natures']->pluck('code')->all(),
        ] + collect($f)->only(self::FILTRES_MULTIPLES)->all() + collect($f)->only(['age_min', 'age_max', 'limite'])->all())
            ->filter(fn ($v) => $v !== null && $v !== '' && $v !== [])->all();

        // Le fichier reprend exactement ces OEV (désormais appuyés, ils seraient sinon exclus de la liste)
        return $this->fichierListeParrain($utilisateur, $parrain, ['ids' => $ids->all()] + $f, $donnees, $format, $remise, [
            "{$nombreAppuis} appui(s) « " . $f['natures']->pluck('libelle')->implode(' », « ') . " » {$f['annee']} enregistré(s) pour ces OEV.",
        ], ['filtres' => $resume, 'liste_parrain_id' => $remise->id]);
    }

    /**
     * Copie d'une liste déjà remise à un parrain (perdue, à renvoyer) : mêmes OEV, mêmes données, sans nouvel appui.
     * Tracée dans le journal comme une extraction.
     */
    public function retelechargerListe(Request $request, Parrain $parrain, ListeParrain $liste, string $format): Response|RedirectResponse
    {
        abort_unless($liste->parrain_id === $parrain->id && in_array($format, ['xlsx', 'pdf'], true), 404);
        FichiersExtraction::prevoirGrosFichier();
        $donnees = $liste->donnees ?: ExtractionsParrainage::DONNEES_PARRAIN_PAR_DEFAUT;
        if (ExtractionsParrainage::comporteIdentite($donnees) && $request->user()->niveau() !== User::NIVEAU_CENTRAL) {
            abort(403);
        }
        $natures = $liste->naturesAppui();
        $f = [
            'annee' => $liste->annee, 'natures' => $natures, 'copie' => true,
            'ids' => $liste->appuis()->distinct()->pluck('oev_id')->all(),
        ];
        $nombre = count($f['ids']);
        if ($refus = $this->refuserSiTropGrand($nombre, count(ExtractionsParrainage::colonnesListeParrain($donnees)), $format)) {
            return $refus;
        }

        return $this->fichierListeParrain($request->user(), $parrain, $f, $donnees, $format, $liste, [
            'Copie de la liste remise le ' . $liste->created_at->format('d/m/Y à H:i') . ' (aucun nouvel appui enregistré).',
        ], ['copie_de' => $liste->id]);
    }

    /**
     * Fichier de la liste d'un parrain (Excel ou PDF), tracé dans le journal.
     *
     * @param  list<string>  $mentions  lignes ajoutées à l'en-tête du fichier
     */
    private function fichierListeParrain(User $utilisateur, Parrain $parrain, array $f, array $donnees, string $format, ListeParrain $remise, array $mentions, array $details): Response
    {
        $identiteComplete = ExtractionsParrainage::comporteIdentite($donnees);
        $liste = $this->extractions->listeParrain($utilisateur, $f);
        $colonnes = ExtractionsParrainage::colonnesListeParrain($donnees);

        JournalActivite::consigner(
            $identiteComplete ? 'extraction.liste_parrain_identite' : 'extraction.liste_parrain',
            $parrain,
            "Liste d’OEV pour {$parrain->nom} (" . ($identiteComplete ? 'identité complète' : 'anonymisée') . ", {$format})" . (isset($details['copie_de']) ? ' — copie d’une liste remise' : ''),
            $details + ['donnees' => $donnees, 'lignes' => $liste['nombre'], 'identite_complete' => $identiteComplete, 'format' => $format],
        );

        $entete = [
            'titre' => "OEV proposés à {$parrain->nom}",
            'lignes' => array_merge(array_filter([
                "Appui « " . $f['natures']->pluck('libelle')->implode(' », « ') . " » pour {$f['annee']}",
                'Extraite le ' . now()->format('d/m/Y à H:i') . " par {$utilisateur->name}",
                $identiteComplete ? 'Document confidentiel : identité complète des enfants.' : 'Liste anonymisée.',
            ]), $mentions),
        ];
        $nom = 'oev-' . Str::slug($parrain->nom) . '-' . $remise->created_at->format('Ymd-His') . '.' . $format;

        return $format === 'pdf'
            ? $this->fichiers->listePdf($liste['oevs']->collect(), $colonnes, $entete, $nom)
            : $this->fichiers->listeExcel($liste['oevs'], $colonnes, $entete, $nom);
    }

    /**
     * Liste remise et ses appuis : un appui par OEV et par nature, montant par OEV facultatif. La liste exclut déjà les
     * OEV appuyés pour l'une de ces natures cette année : pas de double appui. Tracé dans le journal.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $ids
     */
    private function enregistrerListe(Request $request, Parrain $parrain, array $f, $ids, ?int $montant, array $donnees): ListeParrain
    {
        $observation = 'Liste d’OEV remise au parrain le ' . now()->format('d/m/Y');

        $liste = DB::transaction(function () use ($ids, $parrain, $f, $montant, $observation, $request, $donnees) {
            $liste = ListeParrain::create([
                'parrain_id' => $parrain->id, 'annee' => $f['annee'], 'natures' => $f['natures']->pluck('id')->all(),
                'montant' => $montant, 'donnees' => $donnees, 'nombre_oev' => $ids->count(), 'created_by' => $request->user()->id,
            ]);
            foreach ($ids as $oevId) {
                foreach ($f['natures'] as $nature) {
                    AppuiPartenaire::create([
                        'oev_id' => $oevId, 'parrain_id' => $parrain->id, 'liste_parrain_id' => $liste->id, 'annee' => $f['annee'],
                        'nature_appui_id' => $nature->id, 'montant' => $montant, 'observations' => $observation, 'created_by' => $request->user()->id,
                    ]);
                }
            }

            return $liste;
        });
        JournalActivite::consigner('appui_partenaire.liste', $parrain, "Appuis de {$parrain->nom} enregistrés pour la liste d’OEV téléchargée",
            ['nombre' => $ids->count() * $f['natures']->count(), 'oev' => $ids->count(), 'natures' => $f['natures']->pluck('code')->all(),
                'annee' => $f['annee'], 'montant' => $montant, 'liste_parrain_id' => $liste->id]);

        return $liste;
    }

    /**
     * Données cochées refusées : aucune donnée, données d'identité hors niveau central, ou sans confirmation.
     *
     * @return array<string, string>|null champ => message d'erreur
     */
    private function erreurDonneesParrain(Request $request, array $donnees): ?array
    {
        $identiteComplete = ExtractionsParrainage::comporteIdentite($donnees);

        return match (true) {
            ! $donnees => ['donnees' => 'Cochez au moins une donnée à extraire.'],
            $identiteComplete && $request->user()->niveau() !== User::NIVEAU_CENTRAL
                => ['donnees' => 'Les données d’identité des enfants (nom, code, date de naissance, tuteur) sont réservées au niveau central.'],
            $identiteComplete && ! $request->boolean('confirmation_identite')
                => ['confirmation_identite' => 'Confirmez l’extraction des données d’identité des enfants.'],
            default => null,
        };
    }

    /** Nombre d'OEV proposé au premier affichage de la liste pour un parrain (les plus urgents), modifiable. */
    public const NOMBRE_OEV_PAR_DEFAUT = 10;

    /**
     * Filtres de la liste pour un parrain. Au premier affichage (pas de « filtre » dans la requête),
     * la liste est préfiltrée sur les natures de ses engagements, dans toutes les régions, et limitée
     * aux NOMBRE_OEV_PAR_DEFAUT plus urgents.
     * Natures d'appui : plusieurs possibles (natures[]) ; nature_id (une seule) reste accepté.
     */
    private function filtresListeParrain(Request $request, Parrain $parrain): array
    {
        $naturesParrain = $this->extractions->naturesParrain($parrain);
        $premierAffichage = ! $request->has('filtre');
        $naturesIds = $premierAffichage
            ? $naturesParrain
            : array_values(array_unique(array_filter(array_map('intval', (array) $request->input('natures', $request->filled('nature_id') ? [$request->input('nature_id')] : [])))));
        $nombre = $request->input('nombre_oev', $premierAffichage ? self::NOMBRE_OEV_PAR_DEFAUT : null);
        $annee = (string) $request->input('annee', '');
        $plusieurs = fn (string $cle, array $liste) => array_values(array_unique(array_filter(
            array_map('strval', (array) $request->input($cle, [])),
            fn ($v) => array_key_exists($v, $liste),
        )));

        return [
            'annee' => preg_match('/^\d{4}-\d{4}$/', $annee) ? $annee : SessionParrainageController::anneeScolaireCourante(),
            // OEV sans appui de l'une de ces natures pour l'année ; aucune = aucun OEV exclu
            'natures' => $naturesIds ? NatureAppui::whereIn('id', $naturesIds)->orderBy('ordre')->get() : collect(),
            // Zone d'intervention : régions et provinces cochées ; aucune = toutes les régions
            'regions' => array_values(array_filter(array_map('intval', (array) $request->input('regions', [])))),
            'provinces' => array_values(array_filter(array_map('intval', (array) $request->input('provinces', [])))),
            'sexe' => $plusieurs('sexe', Oev::SEXES),
            'statut' => $plusieurs('statut', Oev::STATUTS),
            'vulnerabilite' => $plusieurs('vulnerabilite', Oev::vulnerabilites()),
            'niveau_etude' => $plusieurs('niveau_etude', Oev::NIVEAUX_ETUDE),
            'handicap' => $plusieurs('handicap', ['1' => 1, '0' => 1]),
            'age_min' => is_numeric($request->input('age_min')) ? max(0, min(25, (int) $request->input('age_min'))) : null,
            'age_max' => is_numeric($request->input('age_max')) ? max(0, min(25, (int) $request->input('age_max'))) : null,
            // Nombre d'OEV demandé pour cet appui : les plus urgents (vide = tous ceux qui correspondent)
            'limite' => is_numeric($nombre) && (int) $nombre > 0 ? min(100000, (int) $nombre) : null,
            'natures_parrain' => $naturesParrain,
        ];
    }

    /** Export trop volumineux pour être produit sans risque (voir FichiersExtraction) : message, à la place du fichier. */
    private function refuserSiTropGrand(int $lignes, int $colonnes, string $format): ?RedirectResponse
    {
        $max = $format === 'pdf' ? FichiersExtraction::PDF_LIGNES_MAX : FichiersExtraction::lignesExcelMax($colonnes);
        if ($lignes <= $max) {
            return null;
        }

        return back()->withInput()->with('error', Montant::nombre($lignes) . ' lignes correspondent aux filtres : '
            . ($format === 'pdf'
                ? 'le PDF est limité à ' . Montant::nombre($max) . ' lignes. Exportez en Excel ou affinez les filtres.'
                : 'avec ' . $colonnes . ' donnée(s) cochée(s), l’export Excel est limité à ' . Montant::nombre($max) . ' lignes. Affinez les filtres ou cochez moins de données.'));
    }

    private function peutExtrairePaiement(User $utilisateur): bool
    {
        return in_array($utilisateur->niveau(), [User::NIVEAU_CENTRAL, User::NIVEAU_REGION], true);
    }

    private function libelleFiltres(array $filtres): ?string
    {
        $libelles = array_filter([
            isset($filtres['region_id']) ? 'Région : ' . Region::whereKey($filtres['region_id'])->value('nom') : null,
            isset($filtres['province_id']) ? 'Province : ' . Province::whereKey($filtres['province_id'])->value('nom') : null,
            isset($filtres['commune_id']) ? 'Commune : ' . Commune::whereKey($filtres['commune_id'])->value('nom') : null,
            isset($filtres['etablissement_id']) ? 'Établissement n° ' . $filtres['etablissement_id'] : null,
            isset($filtres['type_appui']) ? 'Type d’appui : ' . SessionParrainage::TYPES_APPUI[$filtres['type_appui']] : null,
        ]);

        return $libelles ? 'Filtres : ' . implode(' · ', $libelles) : null;
    }
}
