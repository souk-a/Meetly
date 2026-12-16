<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * Gère l'authentification : inscription, connexion, déconnexion
 * et réinitialisation du mot de passe.
 */
class AuthController extends Controller
{
    // Format exigé du courriel : numéro étudiant suivi de @collegelacite.ca
    private const STUDENT_EMAIL_PATTERN = '/^[0-9]+@collegelacite\.ca$/iD';

    // Message d'erreur affiché si le courriel n'a pas le bon format
    private const STUDENT_EMAIL_MESSAGE = 'Le courriel doit avoir la forme numeroetudiant@collegelacite.ca (ex. : 1234567@collegelacite.ca).';

    // Affiche la page de connexion
    public function showLogin()
    {
        return view('auth.login');
    }

    // Séquence "Se connecter" : vérifie les identifiants et ouvre la session
    public function login(Request $request)
    {
        // 1. Valider le courriel (format étudiant) et le mot de passe
        $request->validate([
            'email' => ['required', 'email', function ($attribute, $value, $fail) {
                if (! $this->isStudentEmail($value)) {
                    $fail(self::STUDENT_EMAIL_MESSAGE);
                }
            }],
            'password' => 'required|string',
        ]);

        $credentials = $request->only('email', 'password');
        $remember = $request->boolean('remember'); // case "Se souvenir de moi"

        // 2. Tenter la connexion avec les identifiants fournis
        if (Auth::attempt($credentials, $remember)) {
            $user = Auth::user();

            // 3. Refuser l'accès si le compte est suspendu (liste noire)
            if ($user->blacklisted) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Votre compte a ete suspendu. Contactez l\'administration.',
                ])->withInput($request->only('email'));
            }

            // 4. Connexion réussie : nouvelle session (sécurité) et redirection
            $request->session()->regenerate();

            return redirect()->intended('/home');
        }

        // Identifiants incorrects : retour au formulaire avec une erreur
        return back()->withErrors([
            'email' => 'Les identifiants fournis sont incorrects.',
        ])->withInput($request->only('email'));
    }

    // Affiche la page d'inscription
    public function showRegister()
    {
        return view('auth.register');
    }

    // Séquence "S'inscrire" : valide les données et crée le compte
    public function register(Request $request)
    {
        // 1. Valider tous les champs du formulaire
        $request->validate([
            'nom' => 'required|string|max:255',
            'prenom' => 'required|string|max:255',
            // Le courriel doit être unique et avoir le format étudiant
            'email' => ['required', 'email', 'unique:users,email', function ($attribute, $value, $fail) {
                if (! $this->isStudentEmail($value)) {
                    $fail(self::STUDENT_EMAIL_MESSAGE);
                }
            }],
            // Mot de passe : 8 caractères min., majuscule, minuscule, chiffre
            'password' => ['required', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()],
            'position' => 'required|in:etudiant,personnel',
        ]);

        // 2. Créer l'utilisateur dans la base de données
        $user = User::create([
            'nom' => $request->nom,
            'prenom' => $request->prenom,
            'email' => $request->email,
            'password' => $request->password,
            'position' => $request->position,
        ]);

        // 3. Connecter l'utilisateur directement après l'inscription
        Auth::login($user);

        // 4. Rediriger vers le choix des intérêts
        return redirect()->route('interets.index');
    }

    // Déconnecte l'utilisateur et ferme sa session
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();       // détruit la session
        $request->session()->regenerateToken();  // nouveau jeton CSRF

        return redirect()->route('login');
    }

    // Affiche la page "Mot de passe oublié"
    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    // Change le mot de passe d'un compte à partir de son courriel
    public function sendResetLink(Request $request)
    {
        // 1. Valider le courriel et le nouveau mot de passe
        $request->validate([
            'email' => ['required', 'email', function ($attribute, $value, $fail) {
                if (! $this->isStudentEmail($value)) {
                    $fail(self::STUDENT_EMAIL_MESSAGE);
                }
            }],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()],
        ]);

        // 2. Chercher le compte correspondant au courriel
        $user = User::where('email', $request->email)->first();

        if (! $user) {
            return back()->withErrors([
                'email' => 'Aucun compte n\'est associe a cette adresse courriel.',
            ])->withInput($request->only('email'));
        }

        // 3. Enregistrer le nouveau mot de passe
        $user->password = $request->password;
        $user->setRememberToken(Str::random(60)); // invalide les anciennes connexions
        $user->save();

        return redirect()->route('login')->with('status', 'Mot de passe mis a jour avec succes.');
    }

    // Ancien lien de réinitialisation : redirige vers la page "Mot de passe oublié"
    public function showResetPassword(string $token)
    {
        return redirect()->route('password.request');
    }

    // Réutilise la même logique que sendResetLink()
    public function resetPassword(Request $request)
    {
        return $this->sendResetLink($request);
    }

    // Vérifie que le courriel respecte le format numeroetudiant@collegelacite.ca
    private function isStudentEmail(string $email): bool
    {
        return preg_match(self::STUDENT_EMAIL_PATTERN, $email) === 1;
    }
}