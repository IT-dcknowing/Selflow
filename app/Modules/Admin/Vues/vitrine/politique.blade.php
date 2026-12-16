<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Politique d'utilisation · Selflow</title>
@include('admin::vitrine._seo', ['titre' => "Politique d'utilisation · Selflow", 'description' => "Politique d'utilisation de Selflow, logiciel de facturation FNE de DC-Knowing : compte, données, facture normalisée, conservation des pièces et abonnement.", 'chemin' => '/politique-utilisation'])
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/selflow/favicon-32.png') }}">
<link rel="stylesheet" href="{{ asset('vendor/inter/inter.css') }}">
<style>
    body { margin: 0; font-family: 'Inter', system-ui, sans-serif; background: #f6f8fc; color: #0f172a; line-height: 1.7; }
    header { background: #050b1f; color: #fff; padding: 22px 0; }
    .conteneur { width: min(860px, 100% - 32px); margin: 0 auto; }
    header .conteneur { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
    header img { height: 32px; }
    header a { color: #93c5fd; text-decoration: none; font-weight: 700; font-size: 14px; }
    main { padding: 48px 0 80px; }
    h1 { font-size: clamp(28px, 4vw, 40px); margin: 0 0 6px; }
    .maj { color: #64748b; font-size: 14px; margin-bottom: 34px; }
    h2 { font-size: 20px; margin: 36px 0 10px; color: #1e3a8a; }
    p, li { font-size: 15.5px; color: #334155; }
    ul { padding-left: 20px; }
    .encadre { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 14px; padding: 16px 18px; }
    footer { padding: 30px 0; color: #64748b; font-size: 14px; border-top: 1px solid #e2e8f0; }
</style>
</head>
<body>
<header>
    <div class="conteneur">
        <a href="{{ url('/') }}"><img src="{{ asset('images/selflow/logo-blanc.png') }}" alt="Selflow"></a>
        <a href="{{ url('/') }}">Retour à l'accueil</a>
    </div>
</header>
<main>
    <div class="conteneur">
        <h1>Politique d'utilisation de Selflow</h1>
        <div class="maj">Dernière mise à jour : {{ \Illuminate\Support\Carbon::parse(\App\Support\Conditions::VERSION)->translatedFormat('j F Y') }}</div>

        @include('admin::vitrine.partials.politique-contenu')
    </div>
</main>
<footer>
    <div class="conteneur">&copy; {{ date('Y') }} DC-Knowing · <a href="{{ route('contact.info') }}" style="color:inherit;">Contact</a></div>
</footer>
</body>
</html>
