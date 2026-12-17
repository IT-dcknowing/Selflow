@extends('emails.compte.gabarit')

@section('badge')
    @include('emails.compte.badge', ['ton' => 'ok', 'texte' => 'Accès ouvert'])
@endsection

@section('titre', 'Votre accès à Selflow est ouvert')

@section('corps')
    <p style="margin:0 0 14px;font-size:15px;color:#1e293b;line-height:1.6;">Bonjour{{ $prenom ? ' ' . $prenom : '' }},</p>
    <p style="margin:0 0 22px;font-size:15px;color:#334155;line-height:1.7;">
        @if($nomEntreprise)
            Bonne nouvelle&nbsp;: l'espace Selflow de <strong style="color:#002B5C;">{{ $nomEntreprise }}</strong> est ouvert. Vous pouvez vous connecter dès maintenant.
        @else
            Bonne nouvelle&nbsp;: votre compte Selflow est ouvert. Vous pouvez vous connecter dès maintenant.
        @endif
    </p>

    @include('emails.compte.recap', [
        'titre' => 'Vos accès',
        'rangees' => array_values(array_filter([
            $nomEntreprise ? ['libelle' => 'Entreprise', 'valeur' => $nomEntreprise] : null,
            ['libelle' => 'Identifiant', 'valeur' => $identifiant],
            $creeParUnTiers
                ? ['libelle' => 'Mot de passe', 'valeur' => 'Remis par la personne qui a créé votre compte']
                : ['libelle' => 'Connexion', 'valeur' => 'Avec Google ou votre mot de passe'],
            ['libelle' => 'Statut', 'valeur' => 'Accès ouvert', 'ton' => 'ok'],
        ])),
    ])

    @include('emails.compte.bouton', ['adresse' => $adresseConnexion, 'libelle' => 'Me connecter'])

    @include('emails.compte.etapes', [
        'titre' => 'Pour vous connecter',
        'etapes' => $creeParUnTiers
            ? [
                'Cliquez sur « Me connecter ».',
                'Saisissez votre identifiant et le mot de passe qui vous a été remis.',
                'Choisissez votre propre mot de passe : il vous est demandé à la première connexion.',
            ]
            : [
                'Cliquez sur « Me connecter ».',
                'Inscrit avec Google ? Utilisez le bouton « Se connecter avec Google », sans mot de passe.',
                'Sinon, saisissez votre adresse et le mot de passe choisi à l\'inscription.',
            ],
    ])

    <p style="margin:0 0 8px;font-size:13.5px;color:#64748b;line-height:1.7;">
        Mot de passe inconnu ou égaré&nbsp;? Utilisez «&nbsp;Mot de passe oublié&nbsp;» sur la page de connexion&nbsp;:
        un lien vous sera envoyé à cette adresse.
    </p>
    <p style="margin:0 0 4px;font-size:13px;color:#94a3b8;line-height:1.7;">
        Vous n'attendiez pas ce message&nbsp;? Répondez-y&nbsp;: nous fermerons ce compte.
    </p>
@endsection
