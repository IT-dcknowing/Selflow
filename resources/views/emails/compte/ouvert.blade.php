@extends('emails.compte.gabarit')

{{--
    Deux chemins (propriétaire, 18/12/2026) :
    - inscription validée : le mot de passe est celui choisi à l'inscription
      (ou la connexion Google) ;
    - compte ouvert par un tiers (superadministrateur, responsable) : un
      bouton pour définir son mot de passe, sans parler de la personne qui a
      créé le compte.
    Le nom de l'entreprise ne figure qu'une fois, dans le récapitulatif.
--}}

@section('badge')
    @if($creeParUnTiers)
        @include('emails.compte.badge', ['ton' => 'attente', 'texte' => 'Mot de passe à définir'])
    @else
        @include('emails.compte.badge', ['ton' => 'ok', 'texte' => 'Accès ouvert'])
    @endif
@endsection

@section('titre', $creeParUnTiers ? 'Votre accès à Selflow est prêt' : 'Votre espace Selflow est ouvert')

@section('corps')
    <p style="margin:0 0 14px;font-size:15px;color:#1e293b;line-height:1.6;">Bonjour{{ $prenom ? ' ' . $prenom : '' }},</p>

    @if($creeParUnTiers)
        <p style="margin:0 0 22px;font-size:15px;color:#334155;line-height:1.7;">
            @if($administrateur)
                Un espace Selflow a été créé pour votre entreprise, et vous en êtes l'administrateur.
            @else
                Un accès à l'espace Selflow de votre entreprise a été créé pour vous.
            @endif
            Pour l'activer, choisissez votre mot de passe en cliquant sur le bouton ci-dessous.
        </p>

        @include('emails.compte.recap', [
            'titre' => 'Votre accès',
            'rangees' => array_values(array_filter([
                $nomEntreprise ? ['libelle' => 'Entreprise', 'valeur' => $nomEntreprise] : null,
                ['libelle' => 'Identifiant', 'valeur' => $identifiant],
                ['libelle' => 'Statut', 'valeur' => 'Mot de passe à définir', 'ton' => 'attente'],
            ])),
        ])

        @include('emails.compte.bouton', ['adresse' => $lienMotDePasse, 'libelle' => 'Définir mon mot de passe'])

        <p style="margin:0 0 8px;font-size:13.5px;color:#64748b;line-height:1.7;">
            Ce lien vous est personnel et reste valable {{ $joursLien }} jours. Passé ce délai, utilisez
            «&nbsp;Mot de passe oublié&nbsp;» sur la page de connexion pour en recevoir un nouveau.
        </p>
    @else
        <p style="margin:0 0 22px;font-size:15px;color:#334155;line-height:1.7;">
            Votre inscription a été validée par notre équipe. Votre espace est désormais actif&nbsp;:
            vous pouvez vous connecter dès maintenant.
        </p>

        @include('emails.compte.recap', [
            'titre' => 'Vos informations de connexion',
            'rangees' => array_values(array_filter([
                $nomEntreprise ? ['libelle' => 'Entreprise', 'valeur' => $nomEntreprise] : null,
                ['libelle' => 'Identifiant', 'valeur' => $identifiant],
                $viaGoogle
                    ? ['libelle' => 'Connexion', 'valeur' => 'Avec Google, sans mot de passe']
                    : ['libelle' => 'Mot de passe', 'valeur' => 'Celui choisi lors de votre inscription'],
                ['libelle' => 'Statut', 'valeur' => 'Actif', 'ton' => 'ok'],
            ])),
        ])

        @include('emails.compte.bouton', ['adresse' => $adresseConnexion, 'libelle' => 'Accéder à mon espace'])

        <p style="margin:0 0 8px;font-size:13.5px;color:#64748b;line-height:1.7;">
            @if($viaGoogle)
                Sur la page de connexion, choisissez «&nbsp;Se connecter avec Google&nbsp;» avec le compte {{ $identifiant }}.
            @else
                Mot de passe oublié&nbsp;? Le lien «&nbsp;Mot de passe oublié&nbsp;» de la page de connexion vous permet d'en choisir un nouveau.
            @endif
        </p>
    @endif

    <p style="margin:0 0 4px;font-size:13.5px;color:#64748b;line-height:1.7;">
        Notre équipe reste à votre disposition&nbsp;: il suffit de répondre à ce courriel.
    </p>
@endsection
