<?php

namespace App\Http\Middleware;

use App\Support\PageDOrigine;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lien « Retour » des fiches (dossier d'un enfant, parrain, session…) : à chaque page de l'espace agents ouverte
 * depuis une autre page de l'application, la page d'origine est retenue en session (voir PageDOrigine). Une fiche
 * ouverte depuis « Filtrage et extraction » ramène ainsi à la liste filtrée, sans le bouton du navigateur.
 */
class MemoriserPageDOrigine
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && ! $request->ajax() && $request->hasSession() && $request->user()) {
            PageDOrigine::memoriser($request);
        }

        return $next($request);
    }
}
