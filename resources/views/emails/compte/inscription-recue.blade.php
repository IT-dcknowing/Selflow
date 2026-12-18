@extends('emails.compte.gabarit')

@section('badge')
    @include('emails.compte.badge', ['ton' => 'attente', 'texte' => 'En cours de validation'])
@endsection

@section('titre', 'Votre inscription est bien prise en compte')

@section('corps')
    <p style="margin:0 0 14px;font-size:15px;color:#1e293b;line-height:1.6;">Bonjour{{ $prenom ? ' ' . $prenom : '' }},</p>
    <p style="margin:0 0 22px;font-size:15px;color:#334155;line-height:1.7;">
        Merci d'avoir choisi Selflow. Nous avons bien reçu la demande d'inscription
        @if($nomEntreprise)
            de <strong style="color:#002B5C;">{{ $nomEntreprise }}</strong>.
        @else
            de votre entreprise.
        @endif
        Notre équipe la vérifie en ce moment&nbsp;: vous recevrez un courriel dès que votre espace sera ouvert.
    </p>

    @include('emails.compte.recap', [
        'titre' => 'Récapitulatif de votre demande',
        'rangees' => array_values(array_filter([
            $nomEntreprise ? ['libelle' => 'Entreprise', 'valeur' => $nomEntreprise] : null,
            $pack ? ['libelle' => 'Pack demandé', 'valeur' => $pack] : null,
            ['libelle' => 'Connexion', 'valeur' => ($viaGoogle ? 'Google · ' : '') . $adresse],
            ['libelle' => 'Statut', 'valeur' => 'En cours de validation', 'ton' => 'attente'],
        ])),
    ])

    @include('emails.compte.etapes', [
        'titre' => 'Et ensuite ?',
        'etapes' => [
            'Notre équipe vérifie votre demande.',
            'Vous recevez un courriel dès que votre espace est ouvert.',
            $viaGoogle
                ? 'Vous vous connectez avec le bouton « Se connecter avec Google », avec ce même compte Google.'
                : 'Vous vous connectez avec votre adresse et le mot de passe choisi à l\'inscription.',
        ],
    ])

    <p style="margin:0 0 8px;font-size:13.5px;color:#64748b;line-height:1.7;">
        Une question en attendant&nbsp;? Répondez simplement à ce courriel.
    </p>
    <p style="margin:0 0 4px;font-size:13px;color:#94a3b8;line-height:1.7;">
        Vous n'êtes pas à l'origine de cette demande&nbsp;? Répondez à ce message&nbsp;: nous l'annulerons.
    </p>
@endsection
