<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Authentification\Modeles\Utilisateur as User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

class CgaController extends Controller
{
    /**
     * Connecter l'utilisateur dont l'id est donné et le rediriger vers son dashboard
     */
    public function connexion(int $userId): RedirectResponse
    {
        $user = User::find($userId);

        if (!$user) {
            self::retourLogin('Utilisateur introuvable.');
        }

        // Mêmes règles que la connexion classique : un compte désactivé ne se connecte pas
        // (Selflow n'a pas de colonne is_active : le compte actif porte statut = 'actif')
        if ($user->statut !== 'actif') {
            self::retourLogin('Votre compte a été désactivé. Contactez l\'administrateur.');
        }

        Auth::login($user);

        // Régénérer l'ID de session après connexion (protection contre la fixation de session)
        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        // Dashboard selon le type d'utilisateur (super_admin, company, hr, employee)
        return LoginController::redirectToDashboard();
    }

    /**
     * Interrompre la connexion : retour sur la page de login, l'erreur affichée en alerte
     */
    public static function retourLogin(string $message): never
    {
        throw new HttpResponseException(
            // La page de connexion de Selflow s'appelle `connexion`.
            redirect()->route('connexion')->with('error', $message)
        );
    }

    /**
     * Lien de connexion CGA signé pour l'utilisateur donné, valable 5 minutes
     */
    public function cgaGenerateLink(int $id): string
    {
        return URL::temporarySignedRoute('cga.connect', now()->addMinutes(60), ['userId' => $id]);
    }
}
