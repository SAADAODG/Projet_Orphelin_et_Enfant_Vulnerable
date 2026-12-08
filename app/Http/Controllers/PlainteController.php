<?php

namespace App\Http\Controllers;

use App\Models\Plainte;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlainteController extends Controller
{
    /**
     * Formulaire public « Plainte ».
     */
    public function create(): View
    {
        return view('public.plainte', [
            'objets' => Plainte::OBJETS,
            'descriptions' => Plainte::OBJETS_DESCRIPTIONS,
            'icones' => Plainte::OBJETS_ICONES,
        ]);
    }

    /**
     * Enregistre le message de l'usager. Le nom et le téléphone sont obligatoires (l'e-mail est facultatif) :
     * la plainte n'est plus anonyme, l'usager peut être recontacté.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'objet' => ['required', Rule::in(array_keys(Plainte::OBJETS))],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'nom' => ['required', 'string', 'max:150'],
            'telephone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\s().-]{8,}$/'],
            'email' => ['nullable', 'email', 'max:150'],
        ], [
            'required' => 'Ce champ est obligatoire.',
            'in' => 'Veuillez choisir une option valide.',
            'objet.required' => 'Choisissez la nature de la plainte.',
            'nom.required' => 'Indiquez votre nom pour que nous puissions vous recontacter.',
            'telephone.required' => 'Indiquez un numéro de téléphone pour que nous puissions vous recontacter.',
            'description.min' => 'Merci de vous exprimer en quelques mots (10 caractères minimum).',
            'telephone.regex' => 'Numéro de téléphone invalide.',
            'email' => 'Adresse e-mail invalide.',
            'max' => 'Ce champ est trop long.',
        ]);

        // Coordonnées obligatoires : la plainte n'est plus anonyme
        $data['anonyme'] = false;

        Plainte::create($data + ['reference' => Plainte::genererReference()]);

        return redirect()->route('public.plainte.merci')->with('plainte_envoyee', true);
    }

    /**
     * Confirmation d'envoi.
     */
    public function merci(): View|RedirectResponse
    {
        if (! session('plainte_envoyee')) {
            return redirect()->route('public.plainte');
        }

        return view('public.plainte-merci');
    }
}
