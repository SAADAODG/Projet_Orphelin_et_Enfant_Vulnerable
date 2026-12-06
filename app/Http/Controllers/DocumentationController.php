<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\DocumentMarkdown;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Documentation interne de l'espace agents : guides utilisateur par profil, charte d'utilisation,
 * fiche de traitement. Réservée aux utilisateurs connectés ; chacun ne voit que le guide de son profil
 * (voir accessible()). Source : docs/interne/.
 */
class DocumentationController extends Controller
{
    /** Dossier des captures d'écran des guides (servies par une route authentifiée, jamais depuis public/). */
    private const CAPTURES = 'docs/interne/guides/captures';

    /** Dossier des PDF des documents (un par clé de DOCUMENTS). */
    private const PDF = 'docs/interne/guides/pdf';

    /**
     * @var array<string, array{fichier: string, titre: string, resume: string, icone: string, groupe: string, roles?: list<string>}>
     */
    public const DOCUMENTS = [
        'guide-prise-en-main' => [
            'fichier' => 'guides/00-prise-en-main.md',
            'titre' => 'Prise en main de la plateforme',
            'resume' => 'Connexion, mot de passe, tableau de bord, menus, recherche : les bases communes à tous les profils.',
            'icone' => 'bi-rocket-takeoff',
            'groupe' => 'guides',
        ],
        'guide-dp' => [
            'fichier' => 'guides/01-guide-dp.md',
            'titre' => 'Guide du directeur provincial (DP)',
            'resume' => 'Constituer et soumettre un dossier, corriger un dossier non conforme, appuis, suivi de fin d’année, désactivation.',
            'icone' => 'bi-folder-plus',
            'groupe' => 'guides',
            'roles' => ['DP'],
        ],
        'guide-dr' => [
            'fichier' => 'guides/02-guide-dr.md',
            'titre' => 'Guide du directeur régional (DR)',
            'resume' => 'Vérifier la conformité des dossiers, traiter les compléments demandés, consulter les paiements de la région.',
            'icone' => 'bi-patch-check',
            'groupe' => 'guides',
            'roles' => ['DR'],
        ],
        'guide-dgfe' => [
            'fichier' => 'guides/03-guide-dgfe.md',
            'titre' => 'Guide du niveau central (agents et responsables DGFE)',
            'resume' => 'Intégrer les OEV, gérer les parrains et les sessions de parrainage, les paiements, les plaintes et les désactivations.',
            'icone' => 'bi-building',
            'groupe' => 'guides',
            'roles' => ['agent DGFE', 'responsable DGFE'],
        ],
        'guide-administrateur' => [
            'fichier' => 'guides/04-guide-administrateur.md',
            'titre' => 'Guide de l’administrateur',
            'resume' => 'Comptes utilisateurs, rôles et permissions, paramètres, référentiels et journal d’audit.',
            'icone' => 'bi-gear',
            'groupe' => 'guides',
            'roles' => ['superAdmin', 'administrateur'],
        ],
        'charte' => [
            'fichier' => 'charte-utilisation.md',
            'titre' => 'Charte d’utilisation de la plateforme',
            'resume' => 'Règles que chaque utilisateur s’engage à respecter : identifiants, confidentialité, extractions, incidents.',
            'icone' => 'bi-person-check',
            'groupe' => 'reference',
        ],
        'fiche-traitement' => [
            'fichier' => 'fiche-traitement-donnees.md',
            'titre' => 'Fiche de traitement des données personnelles',
            'resume' => 'Finalités, données, destinataires, durées de conservation et mesures de sécurité.',
            'icone' => 'bi-clipboard-data',
            'groupe' => 'reference',
        ],
    ];

    /** Captures d'écran propres à un guide (préfixe du nom de fichier => document) ; les autres (commun-…) sont ouvertes à tous. */
    private const CAPTURES_PAR_GUIDE = [
        'dp-' => 'guide-dp',
        'dr-' => 'guide-dr',
        'dgfe-' => 'guide-dgfe',
        'resp-' => 'guide-dgfe',
        'admin-' => 'guide-administrateur',
    ];

    /**
     * Le document est-il ouvert à l'utilisateur ? Chaque profil ne voit que son guide, plus les documents
     * communs (prise en main, charte, fiche de traitement) ; les administrateurs voient tout.
     */
    public static function accessible(string $document, ?User $utilisateur): bool
    {
        $roles = self::DOCUMENTS[$document]['roles'] ?? [];

        return $roles === []
            || ($utilisateur !== null && ($utilisateur->supervise() || $utilisateur->hasAnyRole($roles)));
    }

    /**
     * Guides du profil de l'utilisateur (selon ses rôles), dans l'ordre de DOCUMENTS.
     *
     * @return list<string>
     */
    public static function guidesPour(?User $utilisateur): array
    {
        $roles = $utilisateur?->getRoleNames()->all() ?? [];

        return collect(self::DOCUMENTS)
            ->filter(fn ($doc) => array_intersect($doc['roles'] ?? [], $roles) !== [])
            ->keys()->values()->all();
    }

    /** « Mon guide utilisateur » (menu du compte) : le guide du profil, sinon la prise en main. */
    public function monGuide(Request $request): RedirectResponse
    {
        $guide = self::guidesPour($request->user())[0] ?? 'guide-prise-en-main';

        // ?format=pdf : téléchargement direct (menu du compte), si le PDF a été généré
        if ($request->query('format') === 'pdf' && self::cheminPdf($guide) !== null) {
            return redirect()->route('documentation.pdf', $guide);
        }

        return redirect()->route('documentation.show', $guide);
    }

    public function index(Request $request): View
    {
        // Le guide du profil de l'utilisateur est mis en avant
        $pourMoi = self::guidesPour($request->user());

        return view('documentation.index', [
            // Seulement les documents de son profil
            'documents' => array_filter(self::DOCUMENTS, fn ($cle) => self::accessible($cle, $request->user()), ARRAY_FILTER_USE_KEY),
            'pourMoi' => $pourMoi,
        ]);
    }

    public function show(Request $request, string $document): View
    {
        abort_unless(isset(self::DOCUMENTS[$document]), 404);
        abort_unless(self::accessible($document, $request->user()), 403);

        // Renvoi vers le guide d'un autre profil : texte simple, sans lien
        $liens = collect(self::DOCUMENTS)
            ->mapWithKeys(fn ($doc, $cle) => [basename($doc['fichier']) => self::accessible($cle, $request->user()) ? route('documentation.show', $cle) : null])
            ->all();

        return view('documentation.show', [
            'cle' => $document,
            'document' => self::DOCUMENTS[$document],
            'pdfDisponible' => self::cheminPdf($document) !== null,
            'contenu' => (new DocumentMarkdown(
                'interne/'.self::DOCUMENTS[$document]['fichier'],
                $liens,
                [],
                url('admin/documentation/captures'),
            ))->html(),
        ]);
    }

    /** PDF d'un document (généré par scripts/guides/pdf.js), ou null s'il n'existe pas. */
    public static function cheminPdf(string $document): ?string
    {
        $chemin = base_path(self::PDF.'/'.$document.'.pdf');

        return isset(self::DOCUMENTS[$document]) && is_file($chemin) ? $chemin : null;
    }

    /** Téléchargement du PDF d'un guide ou d'un document de référence. */
    public function pdf(Request $request, string $document): BinaryFileResponse
    {
        $chemin = self::cheminPdf($document);
        abort_unless($chemin !== null, 404);
        abort_unless(self::accessible($document, $request->user()), 403);

        $nom = 'OEV - '.str_replace(['’', '/'], ["'", '-'], self::DOCUMENTS[$document]['titre']).'.pdf';

        return response()->download($chemin, $nom, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Capture d'écran d'un guide : nom contrôlé par la route, fichier lu dans docs/interne/guides/captures. */
    public function capture(Request $request, string $fichier): BinaryFileResponse
    {
        $chemin = base_path(self::CAPTURES.'/'.$fichier);
        abort_unless(is_file($chemin), 404);
        // Capture du guide d'un autre profil : refusée comme le guide
        foreach (self::CAPTURES_PAR_GUIDE as $prefixe => $document) {
            abort_if(str_starts_with($fichier, $prefixe) && ! self::accessible($document, $request->user()), 403);
        }

        return response()->file($chemin, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
