<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Nom de votre entreprise — Selflow</title>
    @include('partials.icones-selflow')
    {{-- Étape 1 de l'inscription par Google (17/12/2026) : le nom de
         l'entreprise est demandé avant de créer l'espace et avant tout
         courriel. Mêmes polices et couleurs que la page de connexion. --}}
    <link rel="stylesheet" href="{{ asset('vendor/inter/inter.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Inter', system-ui, sans-serif; min-height: 100vh; color: #1E293B;
            background: linear-gradient(160deg, #0B49B0 0%, #062C73 48%, #011236 100%);
            display: flex; align-items: center; justify-content: center; padding: 32px 16px;
        }
        .carte {
            width: 100%; max-width: 460px; background: #ffffff; border-radius: 18px;
            padding: 36px 32px 30px; box-shadow: 0 24px 60px rgba(1, 18, 54, 0.35);
        }
        .marque { display: flex; align-items: center; gap: 10px; margin-bottom: 24px; }
        .marque img { height: 34px; }
        .marque span { font-weight: 800; letter-spacing: 1px; color: #002B5C; }
        .etape { font-size: 12px; font-weight: 700; color: #0B49B0; text-transform: uppercase; letter-spacing: .8px; margin-bottom: 8px; }
        h1 { font-size: 24px; line-height: 1.25; font-weight: 800; color: #0F172A; margin-bottom: 10px; }
        .sous-titre { font-size: 14px; color: #64748B; line-height: 1.6; margin-bottom: 22px; }
        .compte {
            display: flex; align-items: center; gap: 10px; padding: 11px 14px; margin-bottom: 22px;
            background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px; font-size: 13px; color: #334155;
        }
        .compte i { color: #0B49B0; }
        label.champ { display: block; font-size: 12px; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: .6px; margin-bottom: 8px; }
        input[type=text] {
            width: 100%; height: 48px; padding: 0 14px; border: 1.5px solid #CBD5E1; border-radius: 10px;
            font: inherit; font-size: 15px; color: #0F172A; outline: none;
        }
        input[type=text]:focus { border-color: #0B49B0; box-shadow: 0 0 0 3px rgba(11, 73, 176, .12); }
        .aide { font-size: 12px; color: #94A3B8; margin-top: 6px; }
        .erreur { font-size: 12.5px; color: #B91C1C; margin-top: 6px; }
        .alerte {
            padding: 12px 14px; margin-bottom: 18px; border-radius: 10px; font-size: 13px; line-height: 1.5;
            background: #FEF2F2; border: 1px solid #FECACA; color: #991B1B;
        }
        .conditions { display: flex; align-items: flex-start; gap: 10px; margin: 18px 0 20px; cursor: pointer; }
        .conditions input { width: 17px; height: 17px; accent-color: #002B5C; flex-shrink: 0; margin-top: 2px; }
        .conditions span { font-size: 12.5px; color: #64748B; line-height: 1.5; }
        .conditions a { color: #002B5C; font-weight: 600; text-decoration: none; }
        button {
            width: 100%; height: 50px; border: 0; border-radius: 10px; cursor: pointer;
            background: linear-gradient(90deg, #0B49B0 0%, #031A47 100%);
            color: #ffffff; font: inherit; font-size: 15px; font-weight: 700;
        }
        button:hover { box-shadow: 0 10px 22px rgba(11, 73, 176, .3); }
        .bas { text-align: center; font-size: 13px; color: #64748B; margin-top: 18px; }
        .bas a { color: #0A3D8F; font-weight: 700; text-decoration: none; }
    </style>
</head>

<body>
<main class="carte">
    <div class="marque">
        <img src="{{ asset('images/selflow/logo-bleu.png') }}" alt="">
        <span>SELFLOW</span>
    </div>

    <p class="etape">Étape 1 sur 2 · Votre entreprise</p>
    <h1>Bienvenue{{ $prenom ? ' ' . $prenom : '' }} ! Quel est le nom de votre entreprise ?</h1>
    <p class="sous-titre">Il identifie votre espace sur Selflow et figurera sur vos factures. Vous choisirez ensuite votre pack.</p>

    <div class="compte"><i class="fab fa-google"></i> Compte Google : <strong>{{ $email }}</strong></div>

    @error('inscription_erreur')
        <div class="alerte" role="alert">{{ $message }}</div>
    @enderror

    <form action="{{ route('inscription.google.entreprise.enregistrer') }}" method="POST">
        @csrf
        <label class="champ" for="nom_entreprise">Nom de votre entreprise</label>
        <input type="text" id="nom_entreprise" name="nom_entreprise" value="{{ old('nom_entreprise', $nomEntreprise) }}"
            maxlength="150" required autofocus placeholder="Ex. : Commerce Général Ivoirien SARL">
        @error('nom_entreprise')
            <p class="erreur">{{ $message }}</p>
        @else
            <p class="aide">Tel qu'il figure sur vos documents officiels.</p>
        @enderror

        <label class="conditions">
            <input type="checkbox" name="conditions" value="1" {{ old('conditions', $nomEntreprise !== '' ? '1' : null) ? 'checked' : '' }} required>
            <span>J'accepte les <a href="{{ route('contact.info') }}#conditions" target="_blank">Conditions d'utilisation</a> et la <a href="{{ route('contact.info') }}#politique" target="_blank">Politique de confidentialité</a> de Selflow.</span>
        </label>
        @error('conditions')
            <p class="erreur" style="margin:-10px 0 14px;">{{ $message }}</p>
        @enderror

        <button type="submit">Continuer vers le choix du pack <i class="fas fa-arrow-right"></i></button>
    </form>

    <p class="bas">Ce n'est pas le bon compte Google ? <a href="{{ route('inscription') }}">Recommencer</a></p>
</main>
</body>
</html>
