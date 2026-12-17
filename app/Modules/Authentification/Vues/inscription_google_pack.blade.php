<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Choix du pack — Selflow</title>
    @include('partials.icones-selflow')
    {{-- Étape 2 de l'inscription par Google (17/12/2026) : le choix du pack,
         comme dans le formulaire d'inscription. L'espace est créé et les
         courriels partent à l'envoi de cette page, pas avant. --}}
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
            select {
            width: 100%; height: 48px; padding: 0 12px; border: 1.5px solid #CBD5E1; border-radius: 10px;
            font: inherit; font-size: 15px; color: #0F172A; background: #ffffff; outline: none;
        }
        select:focus { border-color: #0B49B0; box-shadow: 0 0 0 3px rgba(11, 73, 176, .12); }
        .resume { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
        .resume a { font-size: 12.5px; color: #0A3D8F; font-weight: 700; text-decoration: none; white-space: nowrap; }
        .total {
            margin-top: 8px; padding: 10px 12px; border-radius: 10px; background: #F0FDF4; border: 1px solid #BBF7D0;
            font-size: 13px; color: #166534; line-height: 1.6;
        }
        .bloc { margin-top: 16px; }
        button { margin-top: 22px; }
</style>
</head>

<body>
<main class="carte">
    <div class="marque">
        <img src="{{ asset('images/selflow/logo-bleu.png') }}" alt="">
        <span>SELFLOW</span>
    </div>

    <p class="etape">Étape 2 sur 2 · Votre pack</p>
    <h1>Choisissez le pack de {{ $nomEntreprise }}</h1>
    <p class="sous-titre">Votre pack et ses quotas seront transmis à notre équipe avec votre demande. Votre inscription sera ensuite validée.</p>

    <div class="compte resume">
        <span><i class="fas fa-building"></i> <strong>{{ $nomEntreprise }}</strong> · {{ $email }}</span>
        <a href="{{ route('inscription.google.entreprise') }}">Modifier</a>
    </div>

    @error('inscription_erreur')
        <div class="alerte" role="alert">{{ $message }}</div>
    @enderror

    <form action="{{ route('inscription.google.pack.enregistrer') }}" method="POST">
        @csrf
        <label class="champ" for="offre">Pack souhaité</label>
        <select id="offre" name="offre" required>
            <option value="">Choisissez votre pack</option>
            @foreach($offres as $code => $offre)
                <option value="{{ $code }}" @selected($offreChoisie === $code)>
                    {{ $offre['nom'] }}{{ $offre['prix'] === null ? ' — Sur devis' : ($offre['prix'] === 0 ? ' — Gratuit ' . \App\Modules\Admin\Regles\Abonnements::DUREE_PASS_CADEAU_JOURS . ' jours' : ' — ' . number_format($offre['prix'], 0, ',', ' ') . ' F/mois') }}
                </option>
            @endforeach
        </select>
        @error('offre')
            <p class="erreur">{{ $message }}</p>
        @enderror

        <div class="bloc" id="bloc-duree" style="display:none;">
            <label class="champ" for="mois">Durée de l'abonnement</label>
            <select id="mois" name="mois">
                @foreach(\App\Modules\Admin\Regles\Abonnements::DUREES_MOIS as $m)
                    <option value="{{ $m }}" @selected((int) old('mois', 1) === $m)>{{ $m }} mois</option>
                @endforeach
            </select>
            <div class="total" id="total-abonnement"></div>
        </div>

        <button type="submit">Envoyer ma demande d'inscription <i class="fas fa-arrow-right"></i></button>
    </form>

    <p class="bas"><a href="{{ route('offres') }}" target="_blank">Comparer les offres</a></p>
</main>
<script>
(function () {
    var prix = @json(collect($offres)->map(fn ($o) => $o['prix']));
    var offre = document.getElementById('offre'), mois = document.getElementById('mois');
    var bloc = document.getElementById('bloc-duree'), total = document.getElementById('total-abonnement');
    function f(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }
    function maj() {
        var p = prix[offre.value];
        if (!p) { bloc.style.display = 'none'; return; }
        bloc.style.display = 'block';
        var m = parseInt(mois.value, 10) || 1, fin = new Date();
        fin.setMonth(fin.getMonth() + m);
        total.innerHTML = '<strong>' + f(p * m) + ' F</strong> (' + f(p) + ' F × ' + m + ' mois)<br>'
            + 'Échéance prévue : <strong>' + fin.toLocaleDateString('fr-FR') + '</strong>, comptée à partir de la validation de votre inscription.';
    }
    offre.addEventListener('change', maj); mois.addEventListener('change', maj); maj();
})();
</script>
</body>
</html>
