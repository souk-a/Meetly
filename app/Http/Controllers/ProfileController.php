<?php

namespace App\Http\Controllers;

use App\Models\Interet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * Gère le profil de l'utilisateur connecté :
 * affichage du formulaire et mise à jour des informations.
 */
class ProfileController extends Controller
{
    // Séquence "Compléter son profil" : affiche le formulaire de modification
    public function edit()
    {
        $user = Auth::user();
        $user->load('interets'); // charge les intérêts déjà choisis par l'utilisateur

        // Liste de tous les intérêts, triés et regroupés par catégorie
        $interetsParCategorie = Interet::query()
            ->orderBy('categorie')
            ->orderBy('nom')
            ->get()
            ->groupBy('categorie');

        return view('profile.edit', compact('user', 'interetsParCategorie'));
    }

    // Séquence "Compléter son profil" : valide et enregistre les modifications
    public function update(Request $request)
    {
        $user = Auth::user();

        // 1. Valider les champs du formulaire
        $validated = $request->validate([
            'nom'              => 'required|string|max:255',
            'prenom'           => 'required|string|max:255',
            'numero_programme' => 'nullable|string|max:255',
            'bio'              => 'nullable|string|max:200',
            'visibilite'       => 'required|in:public,prive',
            'avatar'           => 'nullable|image|max:2048', // photo de profil, 2 Mo max
            'type_connexion'   => 'nullable|array',
            'type_connexion.*' => 'in:amitie,activites,etudes,sorties,gaming',
            'dark_mode'        => 'nullable|boolean',
            'langue'           => 'nullable|in:fr,en',
            // Changement de mot de passe : l'ancien est exigé si on en met un nouveau
            'current_password' => 'nullable|required_with:password,password_confirmation|current_password',
            'password'         => ['nullable', 'required_with:current_password,password_confirmation', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()],
            'password_confirmation' => 'nullable|required_with:current_password,password',
        ]);

        // 2. Préparer les préférences (mode sombre et langue)
        $validated['dark_mode'] = $request->boolean('dark_mode');
        $validated['langue']    = $request->input('langue', 'fr'); // français par défaut

        // 3. Si une nouvelle photo est envoyée, remplacer l'ancienne
        if ($request->hasFile('avatar')) {
            if ($user->avatar_url) {
                Storage::disk('public')->delete($user->avatar_url); // supprime l'ancienne photo
            }

            $validated['avatar_url'] = $request->file('avatar')->store('avatars', 'public');
        }

        // 4. Retirer les champs qui ne vont pas dans la base de données
        unset($validated['avatar']);
        unset($validated['current_password'], $validated['password_confirmation']);

        // 5. Mot de passe : si changé, invalider les anciennes connexions, sinon ne pas y toucher
        if (! empty($validated['password'])) {
            $user->setRememberToken(Str::random(60));
        } else {
            unset($validated['password']);
        }

        // 6. Enregistrer les modifications dans la base de données
        $user->update($validated);
        $user->save();

        return redirect()->route('profile.edit')->with('success', 'Profil mis à jour avec succès.');
    }
}