<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Page d'où l'on vient, pour le lien « Retour » d'une fiche. Retenue par MemoriserPageDOrigine : pour chaque page
 * ouverte, l'adresse de la page précédente de l'application (en-tête Referer, même hôte), sauf si elle en dépend
 * (formulaire de modification, pièce jointe…) ou si c'est la même page (retour après une action).
 */
final class PageDOrigine
{
    private const CLE = 'pages_d_origine';

    /** Nombre de pages retenues (les plus anciennes sont oubliées). */
    private const MAX = 40;

    /** Libellé du lien selon l'écran d'origine (nom de route). */
    private const LIBELLES = [
        'dashboard' => 'Tableau de bord',
        'extraction.index' => 'Filtrage et extraction',
        'oevs.liste' => 'Liste des OEV',
        'oevs.sortants' => 'OEV sortants',
        'oevs.index' => 'Constituer dossier enfant',
        'oevs.validation' => 'Validation des dossiers',
        'oevs.integration' => 'Intégration des OEV',
        'parrainage.sessions.index' => 'Sessions',
        'parrainage.sessions.show' => 'Session',
        'parrainage.sessions.selection' => 'Sélection de la session',
        'parrainage.sessions.paiements' => 'Paiement de la session',
        'parrainage.listes-validees' => 'Listes validées',
        'parrainage.suivis.index' => 'Suivi des parrainés',
        'parrainage.parrains.index' => 'Parrains',
        'parrainage.parrains.show' => 'Fiche du parrain',
        'parrainage.appuis.index' => 'Appuis des parrains',
        'parrainage.liste-parrain' => 'Liste d’OEV pour le parrain',
        'parrainage.pilotage.index' => 'Pilotage',
        'admin.plaintes.index' => 'Gestion de plainte',
        'journal.index' => 'Journal d’audit',
        'users.index' => 'Gestion utilisateur',
    ];

    public static function memoriser(Request $request): void
    {
        $origine = (string) $request->headers->get('referer');
        $hote = parse_url($origine, PHP_URL_HOST);
        if ($origine === '' || $hote !== $request->getHost()) {
            return;
        }
        $ici = '/' . trim($request->path(), '/');
        $chemin = '/' . trim((string) parse_url($origine, PHP_URL_PATH), '/');
        // Même page (retour après une action), ou page qui en dépend (modification, pièce…) : l'origine ne change pas
        if ($chemin === $ici || str_starts_with($chemin, $ici . '/')) {
            return;
        }

        $pages = array_diff_key((array) $request->session()->get(self::CLE, []), [$ici => true]);
        $pages[$ici] = $origine;
        $request->session()->put(self::CLE, array_slice($pages, -self::MAX, null, true));
    }

    /**
     * Lien « Retour » de la page courante : la page d'origine retenue (avec le libellé de son écran), sinon la page
     * par défaut donnée.
     *
     * @return array{url: string, libelle: string}
     */
    public static function pour(Request $request, string $urlParDefaut, string $libelleParDefaut): array
    {
        // Clé avec des « / » : lue directement dans le tableau (pas en notation pointée)
        $origine = ((array) $request->session()->get(self::CLE, []))['/' . trim($request->path(), '/')] ?? null;
        if (! $origine) {
            return ['url' => $urlParDefaut, 'libelle' => $libelleParDefaut];
        }

        return ['url' => $origine, 'libelle' => self::libelle($origine) ?? $libelleParDefaut];
    }

    private static function libelle(string $url): ?string
    {
        try {
            $route = Route::getRoutes()->match(Request::create($url));
        } catch (\Throwable) {
            return null;
        }

        return self::LIBELLES[$route->getName()] ?? null;
    }
}
