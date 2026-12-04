<?php

namespace App\Http\Controllers;

use App\Models\ParametreOev;
use App\Support\DocumentMarkdown;
use Illuminate\Contracts\View\View;

/**
 * Pages d'information du portail public : FAQ, confidentialité, CGU, mentions légales.
 * Source unique : les fichiers Markdown de docs/public/.
 */
class PageLegaleController extends Controller
{
    /** @var array<string, array{fichier: string, titre: string, resume: string}> */
    public const PAGES = [
        'public.faq' => [
            'fichier' => 'faq.md',
            'titre' => 'Questions fréquentes',
            'resume' => 'Le parcours d’un dossier, les bénéficiaires, les appuis et les démarches du programme OEV.',
        ],
        'public.confidentialite' => [
            'fichier' => 'politique-confidentialite.md',
            'titre' => 'Politique de confidentialité et de protection des données personnelles',
            'resume' => 'Comment les données personnelles sont collectées, protégées et conservées, et comment exercer vos droits.',
        ],
        'public.cgu' => [
            'fichier' => 'conditions-generales-utilisation.md',
            'titre' => 'Conditions générales d’utilisation',
            'resume' => 'Règles d’utilisation du site du programme OEV.',
        ],
        'public.mentions-legales' => [
            'fichier' => 'mentions-legales.md',
            'titre' => 'Mentions légales',
            'resume' => 'Éditeur, hébergeur et informations légales du site.',
        ],
    ];

    /** Pages légales affichées en pied de page (la FAQ est dans le menu). */
    public const PAGES_LEGALES = ['public.mentions-legales', 'public.confidentialite', 'public.cgu'];

    public function faq(): View
    {
        return view('public.faq', [
            'page' => self::PAGES['public.faq'],
            'sections' => $this->document('public.faq')->sections(),
        ]);
    }

    public function confidentialite(): View
    {
        return $this->pageLegale('public.confidentialite');
    }

    public function cgu(): View
    {
        return $this->pageLegale('public.cgu');
    }

    public function mentionsLegales(): View
    {
        return $this->pageLegale('public.mentions-legales');
    }

    private function pageLegale(string $route): View
    {
        return view('public.page-legale', [
            'page' => self::PAGES[$route],
            'contenu' => $this->document($route)->html(),
        ]);
    }

    private function document(string $route): DocumentMarkdown
    {
        return new DocumentMarkdown(
            'public/'.self::PAGES[$route]['fichier'],
            // Les liens entre fichiers .md pointent vers les pages du site.
            collect(self::PAGES)->mapWithKeys(fn ($page, $nom) => [$page['fichier'] => route($nom)])->all(),
            // Âges limites (Paramètres > Âge des OEV) : seule la FAQ les cite ; les pages légales
            // ne dépendent ainsi d'aucune table métier.
            $route === 'public.faq' ? [
                'age_limite' => ParametreOev::ageLimite(),
                'age_limite_handicap' => ParametreOev::ageLimite(true),
            ] : [],
        );
    }
}
