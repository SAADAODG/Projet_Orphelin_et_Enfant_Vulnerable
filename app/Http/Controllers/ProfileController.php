<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Profil de l'utilisateur connecté : informations personnelles et mot de passe, sur une seule page.
 */
class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return view('profile', ['user' => $request->user()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,' . $user->id],
        ]);

        $user->update($validated);

        return back()->with('success', 'Profil mis à jour avec succès.');
    }

    /** Ancienne page « Paramètres du compte » : réunie au profil. */
    public function settings()
    {
        return redirect()->route('profile');
    }

    /**
     * Nouveau mot de passe, puis déconnexion : l'utilisateur se reconnecte avec le nouveau mot de passe.
     * Ses autres sessions (autres navigateurs, « Se souvenir de moi ») sont fermées aussi.
     */
    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)->delete();
        }

        return redirect()->route('login')
            ->with('success', 'Mot de passe modifié. Reconnectez-vous avec votre nouveau mot de passe.');
    }
}
