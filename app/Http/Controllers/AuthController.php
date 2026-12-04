<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Anti force brute (fiche sécurité ANSSI) : 5 essais par minute pour un même couple e-mail + IP,
     * et un plafond par IP. Une limite par IP seule bloquerait tous les agents si, derrière le proxy
     * de l'ANPTIC, TRUSTED_PROXIES manquait (toutes les requêtes viendraient alors de la même IP).
     */
    public const ESSAIS_PAR_COMPTE = 5;

    public const ESSAIS_PAR_IP = 20;

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        $cleCompte = 'connexion:'.Str::lower($credentials['email']).'|'.$request->ip();
        $cleIp = 'connexion-ip:'.$request->ip();

        foreach ([$cleCompte => self::ESSAIS_PAR_COMPTE, $cleIp => self::ESSAIS_PAR_IP] as $cle => $maximum) {
            if (RateLimiter::tooManyAttempts($cle, $maximum)) {
                $secondes = RateLimiter::availableIn($cle);

                return back()->withErrors([
                    'email' => "Trop de tentatives de connexion. Réessayez dans {$secondes} seconde(s).",
                ])->onlyInput('email');
            }
        }

        $credentials['active'] = true;

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::clear($cleCompte);
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        RateLimiter::hit($cleCompte, 60);
        RateLimiter::hit($cleIp, 60);

        return back()->withErrors(['email' => 'Les informations de connexion sont incorrectes.'])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
