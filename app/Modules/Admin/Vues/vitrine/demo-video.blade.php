<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Démo vidéo · Selflow</title>
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/selflow/favicon-32.png') }}">
<link rel="stylesheet" href="{{ asset('vendor/inter/inter.css') }}">
<style>
    body { margin: 0; font-family: 'Inter', system-ui, sans-serif; background: #050b1f; color: #fff; min-height: 100vh; }
    header { padding: 18px 0; }
    .conteneur { width: min(1000px, 100% - 32px); margin: 0 auto; }
    header .conteneur { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
    header img { height: 30px; }
    header a { color: #93c5fd; text-decoration: none; font-weight: 700; font-size: 14px; }
    .encours { background: #ecfdf5; color: #065f46; border-radius: 12px; padding: 12px 16px; font-weight: 700; font-size: 15px; margin: 10px 0 18px; display: flex; gap: 10px; align-items: center; }
    .point { width: 10px; height: 10px; border-radius: 50%; background: #10b981; animation: pulse 1.4s infinite; }
    @keyframes pulse { 50% { opacity: .3; } }
    .cadre { position: relative; width: 100%; aspect-ratio: 16 / 9; background: #000; border-radius: 16px; overflow: hidden; box-shadow: 0 30px 60px -20px rgba(0,0,0,.7); }
    .cadre video, .cadre iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
    .aide { color: #94a3b8; font-size: 13px; margin-top: 12px; }
    .vide { padding: 40px; text-align: center; color: #cbd5e1; }
    .suite { margin: 24px 0 40px; display: flex; gap: 12px; flex-wrap: wrap; }
    .suite a { background: #1d4ed8; color: #fff; text-decoration: none; padding: 11px 18px; border-radius: 10px; font-weight: 700; font-size: 14px; }
    .suite a.secondaire { background: rgba(255,255,255,.1); }
</style>
</head>
<body>
<header>
    <div class="conteneur">
        <a href="{{ url('/') }}"><img src="{{ asset('images/selflow/logo-blanc.png') }}" alt="Selflow"></a>
        <a href="{{ url('/') }}">Retour à l'accueil</a>
    </div>
</header>
<main class="conteneur">
    <div class="encours" role="status"><span class="point"></span> Visualisation de la vidéo en cours</div>
    <div class="cadre">
        @if($source)
            <video id="video-demo" src="{{ $source }}" autoplay muted playsinline controls></video>
        @elseif($integration)
            <iframe src="{{ $integration }}" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen title="Démo Selflow"></iframe>
        @else
            <div class="vide">La vidéo de démonstration sera bientôt disponible. Notre équipe vous la transmettra par courriel et sur WhatsApp.</div>
        @endif
    </div>
    @if($source || $integration)
        <div class="aide">La vidéo démarre sans le son : touchez l'icône du haut-parleur pour l'activer.</div>
    @endif
    <div class="suite">
        <a href="{{ route('inscription') }}">Créer mon compte</a>
        <a class="secondaire" href="{{ url('/') }}">Revenir à la présentation</a>
    </div>
</main>
@if($source)
<script>
    // Le navigateur peut refuser le lancement : on réessaie, toujours sans le son.
    (function () { var v = document.getElementById('video-demo'); var p = v.play(); if (p && p.catch) p.catch(function () { v.muted = true; v.play(); }); })();
</script>
@endif
</body>
</html>
