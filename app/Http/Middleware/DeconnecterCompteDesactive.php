<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte désactivé (ou supprimé) par un administrateur est déconnecté à sa requête suivante,
 * même si sa session était déjà ouverte : la connexion seule ne suffit pas (fiche sécurité ANSSI).
 */
class DeconnecterCompteDesactive
{
    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = $request->user();

        if ($utilisateur !== null && ($utilisateur->active === false || $utilisateur->trashed())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->with('error', 'Votre compte a été désactivé. Contactez l’administrateur de la plateforme.');
        }

        return $next($request);
    }
}
