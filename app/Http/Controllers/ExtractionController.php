<?php

namespace App\Http\Controllers;

use App\Models\JournalActivite;
use App\Models\Oev;
use App\Models\Region;
use App\Services\Parrainage\FichiersExtraction;
use App\Support\Montant;
use App\Support\Perimetre;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * « Filtrage et extraction » : recherche multicritère dans les dossiers enfants / OEV et export Excel ou PDF
 * des données choisies.
 * Chaque utilisateur ne voit que les dossiers de sa zone, à l'étape où il intervient (Oev::visiblesPar).
 */
class ExtractionController extends Controller
{
    private const PAR_PAGE = 25;

    /** Données cochées par défaut dans la fenêtre d'extraction. */
    public const COLONNES_PAR_DEFAUT = [
        'Code OEV', 'Nom', 'Prénom(s)', 'Sexe', 'Âge', 'Statut OEV', 'Région', 'Province', 'Commune',
        'Parent / tuteur', 'Téléphone du tuteur', 'Situation scolaire',
    ];

    public function __construct(private readonly FichiersExtraction $fichiers)
    {
    }

    /** Filtres à choix multiple (« l'une ou l'autre » des valeurs cochées) : champ => liste des valeurs autorisées. */
    private static function listes(): array
    {
        return [
            'statut_dossier' => Oev::ETATS,
            'statut' => Oev::STATUTS,
            'sexe' => Oev::SEXES,
            'groupe_population' => Oev::groupesPopulation(),
            'lieu_de_vie' => Oev::lieuxDeVie(),
            'mere_vivante' => Oev::PARENT_VIVANT,
            'pere_vivant' => Oev::PARENT_VIVANT,
            'tuteur_lien' => Oev::liensTuteur(),
            'source_revenu' => Oev::SOURCES_REVENU,
            'niveau_revenu' => Oev::NIVEAUX,
            'logement' => Oev::LOGEMENTS,
            'situation_scolaire' => Oev::SITUATIONS_SCOLAIRES,
            'niveau_etude' => Oev::NIVEAUX_ETUDE,
            'classe' => Oev::toutesLesClasses(),
            'systeme_educatif' => Oev::SYSTEMES_EDUCATIFS,
            'type_etablissement' => Oev::TYPES_ETABLISSEMENT,
            'appreciation' => Oev::APPRECIATIONS,
            'performance_scolaire' => Oev::PERFORMANCES_SCOLAIRES,
        ];
    }

    /** Filtres Oui / Non (cases à cocher : Oui et Non cochés ensemble = pas de filtre). */
    private const OUI_NON = ['a_acte_naissance', 'handicap', 'maladie_chronique', 'formation_professionnelle', 'tuteur_a_cnib', 'tuteur_pret_continuer'];

    /** Dates sur lesquelles on peut filtrer une période. */
    public const DATES = [
        'integre_at' => 'Date d’intégration',
        'soumis_at' => 'Date de soumission au DR',
        'created_at' => 'Date de constitution',
    ];

    public const TRIS = [
        'recent' => 'Plus récents d’abord',
        'nom' => 'Nom (A → Z)',
        'age' => 'Âge (plus jeunes d’abord)',
        'localite' => 'Localité',
    ];

    public function index(Request $request): View
    {
        $filtres = $this->lireFiltres($request);
        $requete = $this->requete($request, $filtres);

        $oevs = (clone $requete)->with(['region', 'province', 'commune'])->paginate(self::PAR_PAGE)->withQueryString();

        $synthese = (clone $requete)->reorder()->toBase()->selectRaw(
            "count(*) as total,
             sum(case when sexe = 'F' then 1 else 0 end) as filles,
             sum(case when sexe = 'M' then 1 else 0 end) as garcons,
             sum(case when statut in ('orphelin_pere', 'orphelin_mere', 'orphelin_double') then 1 else 0 end) as orphelins,
             sum(case when situation_scolaire = 'scolarise' then 1 else 0 end) as scolarises,
             sum(case when handicap then 1 else 0 end) as handicap"
        )->first();

        return view('extraction.index', [
            'oevs' => $oevs,
            'synthese' => $synthese,
            'filtres' => $filtres,
            'nbFiltres' => count(array_filter($filtres, fn ($v, $cle) => ! in_array($cle, ['tri', 'date_champ'], true) && $v !== null && $v !== '' && $v !== [], ARRAY_FILTER_USE_BOTH)),
            'listes' => self::listes(),
            'localites' => Perimetre::pour($request->user())->filtrerArborescence(Region::arborescence()),
            'groupesColonnes' => $this->groupesColonnes(),
        ]);
    }

    /**
     * Export Excel ou PDF des dossiers filtrés, avec les colonnes cochées par l'utilisateur.
     * Le PDF est limité (mise en page) : au-delà, l'export Excel est proposé. Chaque export est tracé.
     */
    public function export(Request $request): Response|StreamedResponse|RedirectResponse
    {
        $disponibles = $this->colonnesExport();
        $donnees = $request->validate(
            ['format' => ['required', Rule::in(['xlsx', 'pdf'])], 'colonnes' => ['required', 'array']],
            ['colonnes.required' => 'Cochez au moins une donnée à extraire.'],
        );
        // Ordre de la fiche conservé, quel que soit l'ordre des cases cochées
        $colonnes = array_intersect_key($disponibles, array_flip((array) $donnees['colonnes']));
        if (! $colonnes) {
            return back()->with('error', 'Cochez au moins une donnée à extraire.');
        }

        FichiersExtraction::prevoirGrosFichier();
        $filtres = $this->lireFiltres($request);
        $requete = $this->requete($request, $filtres);
        $relations = ['region', 'province', 'commune', 'village', 'lieuNaissanceCommune', 'lieuProvenanceCommune'];
        $total = (clone $requete)->count();
        if ($refus = $this->refusTaille($donnees['format'], $total, count($colonnes))) {
            return back()->with('error', $refus);
        }

        $utilisateur = $request->user();
        JournalActivite::consigner('extraction.oev', null, "Extraction de {$total} dossier(s) OEV ({$donnees['format']})", [
            'filtres' => array_filter($filtres, fn ($v) => $v !== null && $v !== '' && $v !== []),
            'colonnes' => array_keys($colonnes),
            'lignes' => $total,
            'format' => $donnees['format'],
        ]);

        $entete = [
            'titre' => 'Extraction des dossiers OEV',
            'lignes' => [
                Perimetre::pour($utilisateur)->libelle() . " · {$total} dossier(s)",
                'Extraite le ' . now()->format('d/m/Y à H:i') . " par {$utilisateur->name}",
            ],
        ];
        $nom = 'extraction-oev-' . now()->format('Y-m-d-His') . '.' . $donnees['format'];

        // Excel : dossiers lus par paquets au fil de l'écriture (l'ordre du tri est conservé)
        return $donnees['format'] === 'pdf'
            ? $this->fichiers->listePdf($requete->with($relations)->get(), $colonnes, $entete, $nom)
            : $this->fichiers->listeExcel(FichiersExtraction::dansLOrdre($requete, $relations), $colonnes, $entete, $nom, 'Dossiers OEV');
    }

    /** Limites mesurées (voir FichiersExtraction) : au-delà, le fichier n'est pas produit et le motif est renvoyé. */
    private function refusTaille(string $format, int $total, int $nbColonnes): ?string
    {
        $max = $format === 'pdf' ? FichiersExtraction::PDF_LIGNES_MAX : FichiersExtraction::lignesExcelMax($nbColonnes);
        if ($total <= $max) {
            return null;
        }

        return Montant::nombre($total) . ' dossiers correspondent aux filtres : ' . match ($format) {
            'pdf' => 'le PDF est limité à ' . Montant::nombre($max) . ' lignes. Exportez en Excel ou affinez les filtres.',
            default => "avec {$nbColonnes} donnée(s) cochée(s), l’export Excel est limité à " . Montant::nombre($max) . ' lignes. Affinez les filtres ou cochez moins de données.',
        };
    }

    /**
     * Données proposées à l'extraction, regroupées comme la fiche de l'enfant.
     * Les colonnes non classées ici apparaissent dans « Autres ».
     *
     * @return array<string, array<int, string>> groupe => libellés de colonnes
     */
    public function groupesColonnes(): array
    {
        $groupes = [
            'Dossier' => ['Code OEV', 'N° de dossier', 'État du dossier', 'Constitué le', 'Soumis au DR le', 'Intégré le'],
            'Identité' => ['Nom', 'Prénom(s)', 'Sexe', 'Date de naissance', 'Âge', 'Lieu de naissance', 'Nationalité', 'Acte de naissance', 'N° acte de naissance', 'Statut OEV', 'Groupe de population'],
            'Localité' => ['Région', 'Province', 'Commune', 'Village / ville', 'Quartier', 'Lieu de provenance'],
            'Parents et tuteur' => ['Mère', 'Mère vivante', 'Décès de la mère', 'Père', 'Père vivant', 'Décès du père', 'Qui s’occupe de l’enfant', 'Parent / tuteur', 'Téléphone du tuteur', 'CNIB du tuteur', 'Prêt à continuer', 'Lieu de vie'],
            'Situation et santé' => ['Vulnérabilités', 'Handicap', 'Type de handicap', 'Maladie', 'Source de revenu', 'Revenu annuel du ménage (FCFA)', 'Personnes du ménage', 'Niveau de revenu', 'Logement'],
            'Scolarité et formation' => ['Situation scolaire', 'Niveau d’étude', 'Classe précédente', 'Moyenne annuelle', 'Appréciation', 'Établissement actuel', 'Public / privé', 'Classe actuelle', 'Frais de scolarité (FCFA)', 'Performances', 'Formation professionnelle'],
        ];
        $disponibles = array_keys($this->colonnesExport());
        $groupes = array_map(fn (array $libelles) => array_values(array_intersect($libelles, $disponibles)), $groupes);
        $autres = array_values(array_diff($disponibles, array_merge(...array_values($groupes))));

        return array_filter($groupes + ['Autres' => $autres]);
    }

    /**
     * Filtres de la requête, limités aux valeurs connues (toute autre valeur est ignorée).
     * Les filtres à liste acceptent plusieurs valeurs (champ[]) ; une valeur seule (champ=…) reste acceptée.
     */
    private function lireFiltres(Request $request): array
    {
        $filtres = ['q' => trim((string) $request->query('q')) ?: null];
        foreach (['region_id', 'province_id', 'commune_id'] as $cle) {
            $filtres[$cle] = self::entier($request, $cle) ?: null;
        }
        $listes = self::listes() + ['vulnerabilite' => Oev::vulnerabilites(), 'type_handicap' => Oev::TYPES_HANDICAP];
        foreach ($listes as $cle => $liste) {
            $filtres[$cle] = self::valeursConnues($request, $cle, $liste);
        }
        foreach (self::OUI_NON as $cle) {
            $filtres[$cle] = self::valeursConnues($request, $cle, ['1' => 'Oui', '0' => 'Non']);
        }
        $filtres['age_min'] = self::entier($request, 'age_min');
        $filtres['age_max'] = self::entier($request, 'age_max');
        $filtres['date_champ'] = self::valeurConnue($request, 'date_champ', self::DATES, 'integre_at');
        $filtres['date_du'] = self::date($request, 'date_du');
        $filtres['date_au'] = self::date($request, 'date_au');
        $filtres['tri'] = self::valeurConnue($request, 'tri', self::TRIS, 'recent');

        return $filtres;
    }

    /** Valeur du paramètre si elle fait partie de la liste, sinon $defaut. */
    private static function valeurConnue(Request $request, string $cle, array $liste, ?string $defaut = null): ?string
    {
        $valeur = (string) $request->query($cle);

        return array_key_exists($valeur, $liste) ? $valeur : $defaut;
    }

    /** Valeurs cochées qui font partie de la liste (les autres sont ignorées), sans doublon. */
    private static function valeursConnues(Request $request, string $cle, array $liste): array
    {
        return array_values(array_unique(array_filter(
            array_map('strval', array_filter((array) $request->query($cle), 'is_scalar')),
            fn (string $valeur) => array_key_exists($valeur, $liste),
        )));
    }

    private static function entier(Request $request, string $cle): ?int
    {
        return is_numeric($request->query($cle)) ? max(0, (int) $request->query($cle)) : null;
    }

    /** Date au format AAAA-MM-JJ, sinon null. */
    private static function date(Request $request, string $cle): ?string
    {
        $valeur = (string) $request->query($cle);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur) ? $valeur : null;
    }

    private function requete(Request $request, array $f): Builder
    {
        $requete = Oev::visiblesPar($request->user());

        foreach (['region_id', 'province_id', 'commune_id'] as $cle) {
            $requete->when($f[$cle], fn ($q, $id) => $q->where($cle, $id));
        }
        foreach (array_keys(self::listes()) as $cle) {
            $requete->when($f[$cle], fn ($q, $valeurs) => $q->whereIn($cle, $valeurs));
        }
        // Oui / Non : un seul coché filtre ; les deux cochés = tous
        foreach (self::OUI_NON as $cle) {
            $requete->when(count($f[$cle]) === 1, fn ($q) => $q->where($cle, $f[$cle][0] === '1'));
        }
        // Listes enregistrées en JSON (["orphelin","precarite"]) : on cherche chaque valeur entre guillemets,
        // dans la colonne lue comme texte (PostgreSQL refuse LIKE sur une colonne json) ; l'une ou l'autre suffit
        foreach (['vulnerabilite' => 'vulnerabilites', 'type_handicap' => 'types_handicap'] as $cle => $colonne) {
            $requete->when($f[$cle], fn ($q, $valeurs) => $q->where(function ($q) use ($valeurs, $colonne) {
                foreach ($valeurs as $valeur) {
                    $q->orWhereRaw("CAST({$colonne} AS TEXT) LIKE ?", ['%"' . $valeur . '"%']);
                }
            }));
        }

        // Âge en années révolues
        $requete->when($f['age_min'] !== null, fn ($q) => $q->whereDate('date_naissance', '<=', now()->subYears($f['age_min'])));
        $requete->when($f['age_max'] !== null, fn ($q) => $q->whereDate('date_naissance', '>', now()->subYears($f['age_max'] + 1)));

        $requete->when($f['date_du'], fn ($q, $d) => $q->whereDate($f['date_champ'], '>=', $d));
        $requete->when($f['date_au'], fn ($q, $d) => $q->whereDate($f['date_champ'], '<=', $d));

        $requete->when($f['q'], function ($q, $terme) {
            $q->where(function ($q) use ($terme) {
                foreach (['code', 'numero_dossier', 'nom', 'prenom', 'nom_tuteur', 'prenom_tuteur', 'mere_nom', 'pere_nom', 'etablissement_actuel', 'quartier'] as $champ) {
                    $q->orWhereLike($champ, "%{$terme}%");
                }
                $q->ouLocaliteContient("%{$terme}%");
            });
        });

        return match ($f['tri']) {
            'nom' => $requete->orderBy('nom')->orderBy('prenom'),
            'age' => $requete->orderByDesc('date_naissance'),
            'localite' => $requete->orderBy('region_id')->orderBy('province_id')->orderBy('commune_id')->orderBy('nom'),
            default => $requete->orderByDesc('created_at')->orderByDesc('id'),
        };
    }

    /** Colonnes du fichier exporté : libellé => valeur pour un dossier. */
    private function colonnesExport(): array
    {
        $date = self::jour(...);
        $ouiNon = self::ouiNon(...);
        $lib = self::libelle(...);
        $multi = fn (string $champ, array $liste) => fn (Oev $o) => implode(', ', $o->libelles($champ, $liste));

        return [
            'Code OEV' => fn (Oev $o) => $o->code ?? '',
            'N° de dossier' => fn (Oev $o) => $o->numero_dossier,
            'État du dossier' => fn (Oev $o) => $o->libelleEtat(),
            'Nom' => fn (Oev $o) => $o->nom,
            'Prénom(s)' => fn (Oev $o) => $o->prenom,
            'Sexe' => $lib('sexe', Oev::SEXES),
            'Date de naissance' => fn (Oev $o) => self::dateDeNaissance($o),
            'Âge' => fn (Oev $o) => $o->age(),
            'Lieu de naissance' => fn (Oev $o) => $o->lieuDeNaissance() ?? '',
            'Nationalité' => fn (Oev $o) => $o->nationalite ?? '',
            'Acte de naissance' => fn (Oev $o) => $ouiNon($o->a_acte_naissance),
            'N° acte de naissance' => fn (Oev $o) => $o->numero_acte_naissance ?? '',
            'Statut OEV' => $lib('statut', Oev::STATUTS),
            'Groupe de population' => $lib('groupe_population', Oev::groupesPopulation()),
            'Région' => fn (Oev $o) => $o->region?->nom ?? '',
            'Province' => fn (Oev $o) => $o->province?->nom ?? '',
            'Commune' => fn (Oev $o) => $o->commune?->nom ?? '',
            'Village / ville' => fn (Oev $o) => $o->village?->nom ?? '',
            'Quartier' => fn (Oev $o) => $o->quartier ?? '',
            'Lieu de provenance' => fn (Oev $o) => $o->lieuDeProvenance() ?? '',
            'Mère' => fn (Oev $o) => trim($o->mere_nom . ' ' . $o->mere_prenoms),
            'Mère vivante' => $lib('mere_vivante', Oev::PARENT_VIVANT),
            'Décès de la mère' => fn (Oev $o) => $date($o->mere_date_deces),
            'Père' => fn (Oev $o) => trim($o->pere_nom . ' ' . $o->pere_prenoms),
            'Père vivant' => $lib('pere_vivant', Oev::PARENT_VIVANT),
            'Décès du père' => fn (Oev $o) => $date($o->pere_date_deces),
            'Qui s’occupe de l’enfant' => $lib('tuteur_lien', Oev::liensTuteur()),
            'Parent / tuteur' => fn (Oev $o) => trim($o->nom_tuteur . ' ' . $o->prenom_tuteur),
            'Téléphone du tuteur' => fn (Oev $o) => $o->contact_tuteur ?? '',
            'CNIB du tuteur' => fn (Oev $o) => $o->tuteur_cnib ?? '',
            'Prêt à continuer' => fn (Oev $o) => $ouiNon($o->tuteur_pret_continuer),
            'Lieu de vie' => $lib('lieu_de_vie', Oev::lieuxDeVie()),
            'Vulnérabilités' => $multi('vulnerabilites', Oev::vulnerabilites()),
            'Handicap' => fn (Oev $o) => $ouiNon($o->handicap),
            'Type de handicap' => $multi('types_handicap', Oev::TYPES_HANDICAP),
            'Maladie' => self::maladie(...),
            'Source de revenu' => $lib('source_revenu', Oev::SOURCES_REVENU),
            'Revenu annuel du ménage (FCFA)' => fn (Oev $o) => $o->revenu_menage_annuel ?? '',
            'Personnes du ménage' => fn (Oev $o) => $o->taille_menage ?? '',
            'Niveau de revenu' => $lib('niveau_revenu', Oev::NIVEAUX),
            'Logement' => $lib('logement', Oev::LOGEMENTS),
            'Situation scolaire' => $lib('situation_scolaire', Oev::SITUATIONS_SCOLAIRES),
            'Niveau d’étude' => $lib('niveau_etude', Oev::NIVEAUX_ETUDE),
            'Classe précédente' => $lib('classe_precedente', Oev::toutesLesClasses()),
            'Moyenne annuelle' => self::moyenne(...),
            'Appréciation' => $lib('appreciation', Oev::APPRECIATIONS),
            'Établissement actuel' => fn (Oev $o) => $o->etablissement_actuel ?? '',
            'Public / privé' => $lib('type_etablissement', Oev::TYPES_ETABLISSEMENT),
            'Classe actuelle' => $lib('classe', Oev::toutesLesClasses()),
            'Frais de scolarité (FCFA)' => fn (Oev $o) => $o->frais_scolarite ?? '',
            'Performances' => $lib('performance_scolaire', Oev::PERFORMANCES_SCOLAIRES),
            'Formation professionnelle' => self::formation(...),
            'Constitué le' => fn (Oev $o) => $date($o->created_at),
            'Soumis au DR le' => fn (Oev $o) => $date($o->soumis_at),
            'Intégré le' => fn (Oev $o) => $date($o->integre_at),
        ];
    }

    private static function jour(?CarbonInterface $d): string
    {
        return $d?->format('d/m/Y') ?? '';
    }

    private static function ouiNon(mixed $v): string
    {
        return match (true) {
            $v === null => '',
            (bool) $v => 'Oui',
            default => 'Non',
        };
    }

    /** Colonne affichant le libellé du code enregistré dans $champ (le code lui-même s'il n'est pas dans la liste). */
    private static function libelle(string $champ, array $liste): Closure
    {
        return fn (Oev $o) => $o->{$champ} === null ? '' : ($liste[$o->{$champ}] ?? $o->{$champ});
    }

    private static function dateDeNaissance(Oev $o): string
    {
        return self::jour($o->date_naissance) . ($o->date_naissance_estimee ? ' (estimée)' : '');
    }

    /** Nom de la maladie s'il est connu, sinon Oui / Non. */
    private static function maladie(Oev $o): string
    {
        return $o->maladie_chronique && $o->maladie_nom ? $o->maladie_nom : self::ouiNon($o->maladie_chronique);
    }

    /** « 12,5 / 20 » : barème selon la classe de l'année précédente. */
    private static function moyenne(Oev $o): string
    {
        return $o->moyenne_annuelle !== null ? str_replace('.', ',', (string) $o->moyenne_annuelle) . ' / ' . Oev::baremeMoyenne($o->classe_precedente) : '';
    }

    /** Filière suivie si elle est connue, sinon Oui / Non. */
    private static function formation(Oev $o): string
    {
        return $o->formation_professionnelle && $o->formation_filiere ? $o->formation_filiere : self::ouiNon($o->formation_professionnelle);
    }
}
