<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Conditions d'utilisation · Selflow</title>
@include('partials.icones-selflow')
<link rel="stylesheet" href="{{ asset('vendor/inter/inter.css') }}">
<style>
    body { margin: 0; font-family: 'Inter', system-ui, sans-serif; background: #f6f8fc; color: #0f172a; line-height: 1.7; }
    header { background: #050b1f; color: #fff; padding: 18px 0; }
    .conteneur { width: min(860px, 100% - 32px); margin: 0 auto; }
    header .conteneur { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
    header img { height: 30px; }
    header button { background: none; border: 0; color: #93c5fd; font-weight: 700; font-size: 14px; cursor: pointer; }
    main { padding: 32px 0 140px; }
    h1 { font-size: clamp(24px, 4vw, 34px); margin: 0 0 6px; }
    .maj { color: #64748b; font-size: 14px; margin-bottom: 24px; }
    h2 { font-size: 18px; margin: 28px 0 8px; color: #1e3a8a; }
    p, li { font-size: 15px; color: #334155; }
    ul { padding-left: 20px; }
    .encadre { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 14px; padding: 14px 16px; }
    .accord { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; border-top: 1px solid #e2e8f0; box-shadow: 0 -6px 20px rgba(15,23,42,.08); padding: 14px 0; }
    .accord form { display: flex; gap: 14px; align-items: center; justify-content: space-between; flex-wrap: wrap; }
    .accord label { display: flex; gap: 10px; align-items: flex-start; font-size: 14px; font-weight: 600; cursor: pointer; max-width: 600px; }
    .accord input[type=checkbox] { width: 18px; height: 18px; margin-top: 2px; }
    .accord button { background: #1d4ed8; color: #fff; border: 0; border-radius: 10px; padding: 11px 20px; font-weight: 700; font-size: 14px; cursor: pointer; }
    .erreur { color: #b91c1c; font-size: 13px; width: 100%; }
</style>
</head>
<body>
<header>
    <div class="conteneur">
        <img src="{{ asset('images/selflow/logo-blanc.png') }}" alt="Selflow">
        <form method="POST" action="{{ route('deconnexion') }}">@csrf<button type="submit">Se déconnecter</button></form>
    </div>
</header>
<main>
    <div class="conteneur">
        <h1>Conditions d'utilisation de Selflow</h1>
        <div class="maj">Version du {{ \Illuminate\Support\Carbon::parse($version)->translatedFormat('j F Y') }} · à accepter avant d'accéder à Selflow</div>
        @include('admin::vitrine.partials.politique-contenu')
    </div>
</main>
<div class="accord">
    <div class="conteneur">
        <form method="POST" action="{{ route('conditions.accepter') }}">
            @csrf
            <label><input type="checkbox" name="accepte" value="1" required>
                <span>J'ai lu et j'accepte les conditions d'utilisation de Selflow, y compris l'application du timbre de quittance
                et sa transmission à la DGI.</span></label>
            <button type="submit">Accepter et continuer</button>
            @error('accepte')<div class="erreur">{{ $message }}</div>@enderror
        </form>
    </div>
</div>
</body>
</html>
