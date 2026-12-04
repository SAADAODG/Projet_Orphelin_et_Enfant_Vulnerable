<?php

namespace App\Http\Controllers;

use App\Support\DocumentMarkdown;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Documentation interne de l'espace agents : guides utilisateur par profil, charte d'utilisation,
 * fiche de traitement. Réservée aux utilisateurs connectés ; source : docs/interne/.
 */
class DocumentationController extends Controller
{
    /** Dossier des captures d'écran des guides (servies par une route authentifiée, jamais depuis public/). */
    private const CAPTURES = 'docs/interne/guides/captures';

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

    public function index(Request $request): View
    {
        $roles = $request->user()->getRoleNames()->all();
        // Le guide du profil de l'utilisateur est mis en avant
        $pourMoi = collect(self::DOCUMENTS)->filter(fn ($doc) => array_intersect($doc['roles'] ?? [], $roles) !== [])->keys()->all();

        return view('documentation.index', [
            'documents' => self::DOCUMENTS,
            'pourMoi' => $pourMoi,
        ]);
    }

    public function show(string $document): View
    {
        abort_unless(isset(self::DOCUMENTS[$document]), 404);

        $liens = collect(self::DOCUMENTS)
            ->mapWithKeys(fn ($doc, $cle) => [basename($doc['fichier']) => route('documentation.show', $cle)])
            ->all();

        return view('documentation.show', [
            'cle' => $document,
            'document' => self::DOCUMENTS[$document],
            'contenu' => (new DocumentMarkdown(
                'interne/'.self::DOCUMENTS[$document]['fichier'],
                $liens,
                [],
                url('admin/documentation/captures'),
            ))->html(),
        ]);
    }

    /** Capture d'écran d'un guide : nom contrôlé par la route, fichier lu dans docs/interne/guides/captures. */
    public function capture(string $fichier): BinaryFileResponse
    {
        $chemin = base_path(self::CAPTURES.'/'.$fichier);
        abort_unless(is_file($chemin), 404);

        return response()->file($chemin, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
