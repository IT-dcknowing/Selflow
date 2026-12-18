<?php

namespace App\Modules\Authentification\Controleurs;

use App\Http\Controllers\Controller;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * Premier mot de passe d'un compte ouvert par un tiers (18/12/2026).
 *
 * Quand le superadministrateur crée une entreprise, ou un responsable un
 * membre du personnel, le courriel d'ouverture ne parle plus d'un mot de
 * passe « remis par la personne qui a créé votre compte » (propriétaire,
 * 18/12/2026) : il porte un bouton « Définir mon mot de passe ».
 *
 * Le lien est signé (adresse relative : le domaine vient de `APP_URL`,
 * jamais de l'en-tête Host), valable {@see self::VALIDITE_JOURS} jours, et
 * ne sert qu'une fois : il porte une empreinte du mot de passe en place,
 * qui change dès que le titulaire enregistre le sien. Aucune migration.
 */
class DefinitionMotDePasseControleur extends Controller
{
    public const VALIDITE_JOURS = 7;

    public static function lien(Utilisateur $utilisateur): string
    {
        return rtrim((string) config('app.url'), '/') . URL::temporarySignedRoute(
            'compte.mot-de-passe.definir',
            now()->addDays(self::VALIDITE_JOURS),
            ['utilisateur' => $utilisateur->getRouteKey(), 'v' => self::empreinte($utilisateur)],
            false,
        );
    }

    private static function empreinte(Utilisateur $utilisateur): string
    {
        return substr(hash_hmac('sha256', (string) $utilisateur->getAuthPassword(), (string) config('app.key')), 0, 24);
    }

    private function lienRecevable(Request $request, Utilisateur $utilisateur): ?string
    {
        if (! $request->hasValidRelativeSignature()) {
            return 'Ce lien n\'est plus valable. Demandez un nouveau lien ci-dessous pour choisir votre mot de passe.';
        }
        if (! hash_equals(self::empreinte($utilisateur), (string) $request->query('v'))) {
            return 'Ce lien a déjà servi. Si vous ne connaissez pas votre mot de passe, demandez un nouveau lien ci-dessous.';
        }

        return null;
    }

    public function afficher(Request $request, Utilisateur $utilisateur): View|RedirectResponse
    {
        if ($erreur = $this->lienRecevable($request, $utilisateur)) {
            return redirect()->route('password.request')->withErrors(['email' => $erreur]);
        }

        return view('authentification::reinitialiser_mot_de_passe', [
            'action'      => $request->getRequestUri(),
            'titrePage'   => 'Définir votre mot de passe',
            'sousTitre'   => 'Choisissez le mot de passe de ' . $utilisateur->email,
            'slogan'      => 'Bienvenue sur Selflow',
            'sloganSous'  => 'Choisissez un mot de passe d\'au moins 8 caractères. Vous l\'utiliserez avec votre adresse pour vous connecter.',
        ]);
    }

    public function enregistrer(Request $request, Utilisateur $utilisateur): RedirectResponse
    {
        if ($erreur = $this->lienRecevable($request, $utilisateur)) {
            return redirect()->route('password.request')->withErrors(['email' => $erreur]);
        }

        $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.required'  => 'Le mot de passe est obligatoire.',
            'password.min'       => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.confirmed' => 'Les deux mots de passe ne correspondent pas.',
        ]);

        $utilisateur->forceFill([
            'password'              => Hash::make($request->password),
            'doit_changer_password' => false,
        ])->save();
        $utilisateur->revoquerLesAccesOuverts();

        return redirect()->route('connexion')
            ->with('status', 'Votre mot de passe est enregistré. Vous pouvez vous connecter avec votre adresse et ce mot de passe.');
    }
}
