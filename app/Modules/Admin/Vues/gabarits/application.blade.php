<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titre', 'Tableau de bord') · Selflow</title>
    @include('partials.icones-selflow')
    <link rel="stylesheet" href="{{ asset('vendor/inter/inter.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --sidebar-w: 260px;
            --topbar-h: 64px;
            --primary:   #002B5C; /* Bleu royal profond */
            --primary-d: #001F42; /* Bleu plus foncé pour hover/active */
            --success:   #10b981;
            --warning:   #f59e0b;
            --danger:    #ef4444;
            --info:      #3b82f6;
            --bg:        #F4F6F9; /* Fond général gris-bleu très clair */
            --bg2:       #ffffff; /* Fond topbar et cartes */
            --bg3:       #EBF2FC; /* Fond actif/hover, en-têtes de table */
            --surface:   #ffffff; /* Cartes et modaux */
            --border:    #E2E8F0; /* Bordures claires */
            --text:      #1E293B; /* Texte sombre (slate-800) */
            --text-2:    #475569; /* Texte secondaire (slate-600) */
            --text-3:    #94a3b8; /* Texte atténué (slate-400) */
            --radius:    12px;
            --shadow:    0 10px 30px rgba(0, 0, 0, 0.05); /* Ombre douce */
        }

        @php
            $lectureSeule = session()->has('apercu_pdv_id');
        @endphp

        body {
            --banner-h: {{ $lectureSeule ? '40px' : '0px' }};
        }

        html, body { height: 100%; font-family: 'Inter', sans-serif; background: var(--bg); color: var(--text); font-size: 14px; }

        /* ── SIDEBAR ─────────────────────────────── */
        .sidebar {
            position: fixed; top: 0; left: 0; width: var(--sidebar-w); height: 100vh;
            background: var(--sidebar-bg, var(--primary, #002B5C)); border-right: none;
            display: flex; flex-direction: column; z-index: 100;
            overflow-y: auto; overflow-x: hidden;
            transition: transform 0.3s ease, width 0.3s ease;
        }
        .sidebar-logo {
            padding: 24px 20px 20px;
            display: flex; align-items: center; gap: 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        .sidebar-logo .logo-icon {
            width: 40px; height: 40px; border-radius: 10px;
            background: rgba(255, 255, 255, 0.1);
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; font-weight: 800; color: #fff; letter-spacing: -1px;
            flex-shrink: 0;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .sidebar-logo .logo-text { font-size: 18px; font-weight: 700; color: #ffffff; }
        .sidebar-logo .logo-sub  { font-size: 11px; color: rgba(255, 255, 255, 0.6); margin-top: 1px; }

        .sidebar-pdv {
            margin: 14px 12px 0;
            background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.15);
            border-radius: 10px; padding: 10px 14px; font-size: 12px;
        }
        .sidebar-pdv .pdv-label { color: rgba(255, 255, 255, 0.5); margin-bottom: 3px; text-transform: uppercase; letter-spacing:.5px; font-size: 10px; }
        .sidebar-pdv .pdv-name  { color: var(--sidebar-accent, #FFC107); font-weight: 600; }

        .sidebar-nav { flex: 1; padding: 16px 12px; display: flex; flex-direction: column; gap: 2px; }

        .nav-section { margin-top: 16px; margin-bottom: 6px; }
        .nav-section span {
            font-size: 10px; font-weight: 600; letter-spacing: .8px;
            text-transform: uppercase; color: rgba(255, 255, 255, 0.4); padding: 0 10px;
        }

        .nav-item {
            display: flex; align-items: center; gap: 12px;
            padding: 10px 14px; border-radius: 8px; text-decoration: none;
            color: rgba(255, 255, 255, 0.75); font-weight: 500; font-size: 13.5px;
            transition: all .15s; position: relative;
        }
        .nav-item:hover { background: rgba(255, 255, 255, 0.08); color: #ffffff; }
        .nav-item.active {
            background: rgba(255, 255, 255, 0.15);
            color: #ffffff; border: 1px solid rgba(255, 255, 255, 0.25);
        }
        .nav-item.active i { color: var(--sidebar-accent, #FFC107); }
        .nav-item i { width: 18px; text-align: center; font-size: 14px; }

        /* ── Sections dépliables ──────────────────────────────────────
           Les neuf sections et toutes leurs pages s'affichaient d'un bloc :
           la barre faisait trois écrans de haut et on cherchait un lien en
           faisant défiler.

           Tout ce qui suit ne s'applique QUE si la barre porte `js-nav`,
           posée par le script qui groupe les entrées. Sans JavaScript, le
           menu reste la liste complète d'avant — plutôt qu'un menu dont
           aucune section ne s'ouvrirait. */
        .js-nav .nav-section {
            display: flex; align-items: center; gap: 8px;
            margin: 12px 0 2px; padding: 6px 10px;
            border-radius: 8px; cursor: pointer;
            -webkit-user-select: none; user-select: none;
            transition: background .15s;
        }
        .js-nav .nav-section:hover { background: rgba(255, 255, 255, 0.06); }
        .js-nav .nav-section:focus-visible {
            outline: 2px solid rgba(255, 255, 255, 0.5); outline-offset: 1px;
        }
        .js-nav .nav-section span { padding: 0; flex: 1; }
        .js-nav .nav-section .nav-chevron {
            font-size: 10px; color: rgba(255, 255, 255, 0.4);
            transition: transform .18s; flex-shrink: 0;
        }
        /* Le chevron dit seul si la section est ouverte.
           Les titres étaient éclaircis à l'ouverture, et la section dépliée
           paraissait d'une autre famille que celles d'à côté : à l'œil, on
           lisait deux sortes de sections là où il n'y en a qu'une. Taille,
           graisse et couleur sont désormais les mêmes partout. */
        .js-nav .nav-section[aria-expanded="true"] .nav-chevron { transform: rotate(90deg); }

        /* Replier la section où l'on se trouve ferait perdre de vue l'écran
           courant : seul son chevron passe alors en ambre — l'état se marque,
           le titre ne change pas de style. */
        .js-nav .nav-section.contient-actif[aria-expanded="false"] .nav-chevron { color: var(--sidebar-accent, #FFC107); }

        .js-nav .nav-groupe { display: flex; flex-direction: column; gap: 2px; }
        .js-nav .nav-section[aria-expanded="false"] + .nav-groupe { display: none; }

        /* Une section dont toutes les entrées sont retirées par les
           habilitations laissait son titre seul, menant à rien. */
        .js-nav .nav-section.nav-section-vide { display: none; }

        /* ── Modèle A (08/10/2026) : familles, sections à icône, pages en retrait ── */
        .nav-famille {
            font-size: 10px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase;
            color: rgba(255, 255, 255, 0.45); padding: 14px 10px 4px;
        }
        .nav-famille:first-child { padding-top: 2px; }
        .nav-famille-vide { display: none; }
        .js-nav .nav-section { margin: 1px 0; padding: 8px 10px; }
        .js-nav .nav-section span {
            font-size: 13px; font-weight: 600; letter-spacing: 0; text-transform: none;
            color: rgba(255, 255, 255, 0.88);
        }
        .nav-section-icone { width: 18px; text-align: center; font-size: 14px; color: rgba(255, 255, 255, 0.75); }
        .js-nav .nav-section.contient-actif { background: rgba(255, 255, 255, 0.10); }
        .js-nav .nav-section.contient-actif span { color: #ffffff; }
        .js-nav .nav-groupe {
            margin: 2px 0 6px 19px; padding-left: 10px;
            border-left: 1px solid rgba(255, 255, 255, 0.18);
        }
        .js-nav .nav-groupe .nav-item { padding: 7px 10px; font-size: 12.5px; gap: 8px; }
        .js-nav .nav-groupe .nav-item i { width: 14px; font-size: 11.5px; opacity: .7; }
        .js-nav .nav-groupe .nav-item.active {
            background: rgba(255, 193, 7, 0.16); border: 0; color: #ffffff; font-weight: 700;
        }

        /* Un petit rond rouge avec le chiffre (16/12/2026) : dans le titre
           d'une section, la règle des titres (`flex: 1`) l'étirait en longue
           barre rouge. */
        .nav-badge,
        .js-nav .nav-section span.nav-badge {
            flex: 0 0 auto; margin-left: auto; background: var(--danger);
            color: #fff; font-size: 10px; font-weight: 700; letter-spacing: 0; text-transform: none;
            min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px;
            display: inline-flex; align-items: center; justify-content: center; line-height: 1;
        }

        .sidebar-footer {
            padding: 16px 12px; border-top: 1px solid rgba(255, 255, 255, 0.1);
        }
        .sidebar-user {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 12px; border-radius: 10px;
            background: rgba(255, 255, 255, 0.08);
        }
        .sidebar-user .avatar {
            width: 34px; height: 34px; border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 13px; color: #fff; flex-shrink: 0;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .sidebar-user .user-info .name  { font-size: 13px; font-weight: 600; color: #ffffff; }
        .sidebar-user .user-info .role  { font-size: 11px; color: rgba(255, 255, 255, 0.5); text-transform: capitalize; }
        .sidebar-user .logout-btn {
            margin-left: auto; color: rgba(255, 255, 255, 0.6); font-size: 15px;
            transition: color .15s; cursor: pointer; border: none; background: none;
        }
        .sidebar-user .logout-btn:hover { color: #fca5a5; }

        /* ── TOPBAR ──────────────────────────────── */
        .topbar {
            position: fixed; top: var(--banner-h); left: var(--sidebar-w); right: 0;
            height: var(--topbar-h); background: var(--bg2);
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; padding: 0 28px;
            gap: 16px; z-index: 90;
            transition: left 0.3s ease, top 0.3s ease;
        }
        .topbar-title { font-size: 16px; font-weight: 700; flex: 1; color: var(--text); }
        .topbar-title span { color: var(--text-2); font-weight: 400; font-size: 13px; margin-left: 6px; }

        .topbar-badge {
            display: flex; align-items: center; gap: 6px;
            background: rgba(239,68,68,.1); border: 1px solid rgba(239,68,68,.25);
            border-radius: 20px; padding: 5px 12px; font-size: 12px; color: #b91c1c;
        }

        .topbar-clock {
            font-size: 13px; color: var(--text-2);
            background: #F1F5F9; border-radius: 8px; padding: 6px 12px;
        }

        /* ── MAIN CONTENT ────────────────────────── */
        .main-wrap {
            margin-left: var(--sidebar-w);
            padding-top: calc(var(--topbar-h) + var(--banner-h));
            min-height: 100vh;
            transition: margin-left 0.3s ease;
        }

        /* Collapsed / Expanded states for sidebar */
        body.sidebar-collapsed {
            --sidebar-w: 0px;
        }
        body.sidebar-collapsed .sidebar {
            transform: translateX(-100%);
        }

        /* Hamburger button style */
        .toggle-sidebar-btn {
            background: none; border: none; font-size: 18px; color: var(--text);
            cursor: pointer; padding: 8px; display: flex; align-items: center;
            justify-content: center; transition: color .15s; margin-right: 12px;
            border-radius: 6px;
        }
        .toggle-sidebar-btn:hover { background: var(--bg3); color: var(--primary); }

        /* Banner aperçu */
        .banner-apercu {
            background: #FEF3C7; border-bottom: 1px solid #FCD34D; color: #92400E;
            padding: 8px 24px; display: flex; align-items: center; justify-content: space-between;
            position: fixed; top: 0; left: var(--sidebar-w); right: 0; height: 40px; z-index: 105;
            transition: left 0.3s ease; font-size: 13px;
        }
        .banner-content { display: flex; align-items: center; gap: 8px; }
        .banner-content i { font-size: 15px; color: #D97706; }
        .btn-quit-apercu {
            background: #D97706; color: #fff; border: none; padding: 6px 12px;
            border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer;
            display: inline-flex; align-items: center; gap: 6px; transition: background .15s;
        }
        .btn-quit-apercu:hover { background: #B45309; }
        .main-content { padding: 28px 32px; }

        /* ── ALERTS ──────────────────────────────── */
        .alert {
            padding: 14px 18px; border-radius: 10px; margin-bottom: 20px;
            display: flex; align-items: center; gap: 10px; font-size: 13.5px;
        }
        .alert-success { background: #ECFDF5; border: 1px solid #A7F3D0; color: #065F46; }
        .alert-danger  { background: #FEF2F2; border: 1px solid #FEE2E2; color: #991B1B; }
        .alert-warning { background: #FFFBEB; border: 1px solid #FDE68A; color: #92400E; }

        /* ── TOAST (pop-up de notification / rejet FNE) ─────────
           En haut à droite, sous la barre du haut (16/12/2026) : au milieu
           de l'écran, son fond blanc cachait la pièce qu'on était en train
           de traiter, et une erreur y restait tant qu'on ne la fermait pas. */
        .toast-zone {
            position: fixed; top: calc(var(--topbar-h) + var(--banner-h) + 12px); right: 20px; z-index: 4000;
            display: flex; flex-direction: column; align-items: flex-end; gap: 10px;
            width: min(400px, calc(100vw - 32px)); pointer-events: none;
        }
        .toast {
            pointer-events: auto; width: 100%;
            display: flex; align-items: flex-start; gap: 15px;
            background: #fff; border-radius: 12px; padding: 14px 16px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, .22), 0 2px 8px rgba(0, 0, 0, .06);
            border: 1px solid var(--border); border-left: 6px solid #94a3b8;
            animation: toast-in .32s cubic-bezier(.16, 1, .3, 1);
        }
        .toast.sortie { animation: toast-out .25s ease forwards; }
        .toast .ic { font-size: 24px; line-height: 1.2; margin-top: 1px; flex-shrink: 0; color: #94a3b8; }
        .toast .bd { flex: 1; min-width: 0; }
        .toast .ti { font-weight: 800; font-size: 13.5px; text-transform: uppercase; letter-spacing: .4px; margin-bottom: 5px; }
        .toast .ms { font-size: 14px; color: var(--text-2); line-height: 1.6; word-break: break-word; }
        .toast .x  { background: none; border: none; cursor: pointer; color: var(--text-3);
                     font-size: 18px; line-height: 1; padding: 4px 6px; flex-shrink: 0; border-radius: 6px; }
        .toast .x:hover { color: var(--text-1); background: rgba(100, 116, 139, .12); }
        .toast-actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 16px; }
        .toast-action {
            display: inline-block; padding: 9px 18px; border-radius: 10px; cursor: pointer;
            font-size: 13px; font-weight: 700; text-decoration: none; color: #fff;
            background: #64748b; transition: filter .12s ease, transform .12s ease;
        }
        .toast-action:hover { filter: brightness(1.07); transform: translateY(-1px); }
        /* Le bouton principal (POST : lancer la correction) prend la couleur du
           type ; le secondaire (naviguer) reste en contour, plus discret. */
        .toast.t-succes        .toast-action { background: #10b981; }
        .toast.t-avertissement .toast-action { background: #f59e0b; }
        .toast.t-erreur        .toast-action { background: #ef4444; }
        .toast.t-info          .toast-action { background: #3b82f6; }
        .toast-action.secondaire {
            background: transparent; color: var(--text-2);
            border: 1px solid var(--border);
        }
        .toast-action.secondaire:hover { background: rgba(100, 116, 139, .10); color: var(--text-1); }
        .toast.t-succes        { border-left-color: #10b981; } .toast.t-succes .ic        { color: #10b981; } .toast.t-succes .ti        { color: #065f46; }
        .toast.t-avertissement { border-left-color: #f59e0b; } .toast.t-avertissement .ic { color: #f59e0b; } .toast.t-avertissement .ti { color: #92400e; }
        .toast.t-erreur        { border-left-color: #ef4444; } .toast.t-erreur .ic        { color: #ef4444; } .toast.t-erreur .ti        { color: #991b1b; }
        .toast.t-info          { border-left-color: #3b82f6; } .toast.t-info .ic          { color: #3b82f6; } .toast.t-info .ti          { color: var(--marque-900, #1e3a8a); }
        /* ── Liste sélective des points de vente dans le pop-up ── */
        .toast-pdv-list {
            display: flex; flex-direction: column; gap: 8px; margin-top: 14px;
            max-height: 250px; overflow-y: auto; padding-right: 4px; width: 100%;
        }
        .toast-pdv-item {
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;
            padding: 9px 12px; transition: all .15s ease;
        }
        .toast-pdv-item:hover {
            background: #f1f5f9; border-color: #cbd5e1;
        }
        .toast-pdv-name {
            display: flex; align-items: center; gap: 8px; font-weight: 700;
            font-size: 13.5px; color: #1e293b;
        }
        .toast-pdv-name i { color: #f59e0b; font-size: 13px; }
        .toast-pdv-btn {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 6px 14px; border-radius: 8px; cursor: pointer;
            font-size: 12.5px; font-weight: 700; text-decoration: none;
            color: #fff; background: var(--marque-600, #2563eb); border: none;
            box-shadow: 0 2px 6px rgba(37, 99, 235, .25);
            transition: all .15s ease; flex-shrink: 0;
        }
        .toast-pdv-btn:hover {
            background: var(--marque-700, #1d4ed8); transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(37, 99, 235, .35);
        }
        @keyframes toast-in  { from { opacity: 0; transform: scale(.90); } to { opacity: 1; transform: scale(1); } }
        @keyframes toast-out { to  { opacity: 0; transform: scale(.90); } }
        @media (max-width: 560px) { .toast-zone { right: 14px; width: calc(100vw - 28px); } }

        /* ── CARDS ───────────────────────────────── */
        .card {
            background: var(--surface); border: 1px solid var(--border);
            border-radius: var(--radius); box-shadow: var(--shadow);
        }
        .card-header {
            padding: 18px 22px; border-bottom: 1px solid var(--border);
            display: flex; align-items: center; justify-content: space-between;
        }
        .card-header h2 { font-size: 15px; font-weight: 700; color: var(--text); }
        .card-body { padding: 22px; }

        /* ── STAT CARDS ──────────────────────────── */
        .stats-grid { display: grid; grid-template-columns: repeat(4,1fr); gap: 18px; margin-bottom: 24px; }
        .stat-card {
            background: var(--surface); border: 1px solid var(--border);
            border-radius: var(--radius); padding: 20px 22px;
            display: flex; align-items: center; gap: 16px;
            transition: transform .2s, box-shadow .2s;
            box-shadow: var(--shadow);
        }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(0,0,0,.08); }
        .stat-icon {
            width: 48px; height: 48px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 20px; flex-shrink: 0;
        }
        .stat-icon.green  { background: rgba(16,185,129,.1); color: var(--success); }
        .stat-icon.red    { background: rgba(239,68,68,.1);  color: var(--danger);  }
        .stat-icon.blue   { background: rgba(59,130,246,.1); color: var(--info);    }
        .stat-icon.yellow { background: rgba(245,158,11,.1); color: var(--warning); }
        .stat-icon.purple { background: var(--primary-pale, rgba(0,43,92,.1));    color: var(--primary); }
        .stat-value { font-size: 22px; font-weight: 800; line-height: 1.2; color: var(--text); }
        .stat-label { font-size: 12px; color: var(--text-2); margin-top: 3px; }
        .stat-change { font-size: 11px; margin-top: 5px; }
        .stat-change.up   { color: var(--success); }
        .stat-change.down { color: var(--danger); }

        /* ── TABLE ───────────────────────────────── */
        .table-wrap { overflow: auto; max-height: 70vh; border-radius: var(--radius); }
        table { width: 100%; border-collapse: collapse; }
        thead th {
            background: #F8FAFC; padding: 12px 16px; text-align: left;
            font-size: 11px; font-weight: 600; text-transform: uppercase;
            letter-spacing: .5px; color: var(--text-2); border-bottom: 1px solid var(--border);
            position: sticky; top: 0; z-index: 10; white-space: nowrap;
        }
        tbody tr { border-bottom: 1px solid var(--border); transition: background .12s; }
        tbody tr:last-child { border-bottom: none; }
        tbody tr:hover { background: rgba(0,0,0,.02); }
        tbody td { padding: 13px 16px; font-size: 13px; vertical-align: middle; color: var(--text); white-space: nowrap; }

        /* ── BADGES ──────────────────────────────── */
        .badge {
            display: inline-flex; align-items: center; gap: 4px;
            padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 600;
        }
        .badge-success { background: rgba(16,185,129,.1); color: #065f46; }
        .badge-warning { background: rgba(245,158,11,.1);  color: #92400e; }
        .badge-danger  { background: rgba(239,68,68,.1);   color: #991b1b; }
        .badge-info    { background: rgba(59,130,246,.1);  color: var(--marque-900, #1e3a8a); }
        .badge-purple  { background: var(--primary-pale, rgba(0,43,92,.1));     color: var(--primary, #002B5C); }
        .badge-gray    { background: rgba(100,116,139,.1); color: #475569; }

        /* ── BUTTONS ─────────────────────────────── */
        .btn {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 9px 18px; border-radius: 8px; font-size: 13px;
            font-weight: 600; cursor: pointer; border: none; text-decoration: none;
            transition: all .15s; font-family: 'Inter', sans-serif;
        }
        .btn-primary { background: var(--primary); color: #fff; }
        .btn-primary:hover { background: var(--primary-d); transform: translateY(-1px); }
        .btn-success { background: var(--success); color: #fff; }
        .btn-success:hover { background: #059669; }
        .btn-outline {
            background: transparent; color: var(--text-2);
            border: 1px solid var(--border);
        }
        .btn-outline:hover { background: #F1F5F9; color: var(--text); }
        .btn-danger { background: var(--danger); color: #fff; }
        .btn-sm { padding: 6px 12px; font-size: 12px; }

        /* ── FORMS ───────────────────────────────── */
        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-size: 12px; font-weight: 600; color: var(--text-2); margin-bottom: 6px; text-transform: uppercase; letter-spacing: .4px; }
        .form-control {
            width: 100%; background: #ffffff; border: 1px solid var(--border);
            border-radius: 8px; padding: 10px 14px; color: var(--text);
            font-size: 13px; font-family: 'Inter', sans-serif;
            transition: border-color .15s, box-shadow .15s; outline: none;
        }
        .form-control:focus { border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-halo, rgba(0, 43, 92, 0.15)); }
        .form-control::placeholder { color: var(--text-3); }
        .form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .form-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; }
        .is-invalid { border-color: var(--danger) !important; }
        .invalid-feedback { font-size: 12px; color: #dc2626; margin-top: 4px; }

        /* ── PAGINATION ──────────────────────────── */
        .pagination { display: flex; list-style: none; gap: 6px; justify-content: center; padding: 20px 0; margin: 0; }
        .pagination .page-link {
            background: var(--bg3); border: 1px solid var(--border);
            border-radius: 6px; padding: 7px 14px; font-size: 13px; color: var(--text-2);
            text-decoration: none; transition: all .15s;
        }
        .pagination .page-link:hover,
        .pagination .page-item.active .page-link {
            background: var(--primary); color: #fff; border-color: var(--primary);
        }

        /* Compatibilité sans framework CSS pour la pagination Laravel (Bootstrap 5) */
        nav.justify-content-between {
            display: flex !important;
            flex-direction: column !important;
            align-items: center !important;
            width: 100% !important;
        }
        nav.justify-content-between ul.pagination {
            display: flex !important;
            list-style: none !important;
            list-style-type: none !important;
            padding: 0 !important;
            margin: 0 !important;
        }
        nav.justify-content-between ul.pagination li {
            list-style: none !important;
            list-style-type: none !important;
            display: inline-block !important;
        }
        nav.justify-content-between div.d-sm-none {
            display: none !important;
        }
        nav.justify-content-between div.d-none {
            display: flex !important;
            flex-direction: column !important;
            align-items: center !important;
            gap: 8px !important;
        }
        nav.justify-content-between div.d-none > div.small,
        nav.justify-content-between div.d-none > div.text-muted {
            display: none !important;
        }

        /* ── GRID LAYOUTS ────────────────────────── */
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; }
        .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 22px; }
        .grid-3-1 { display: grid; grid-template-columns: 3fr 1fr; gap: 22px; }

        /* ── PAGE HEADER ─────────────────────────── */
        .page-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; }
        .page-header h1 { font-size: 22px; font-weight: 800; }
        .page-header p  { color: var(--text-2); margin-top: 4px; font-size: 13px; }

        /* ── ALERT STOCK ─────────────────────────── */
        .stock-alerte { color: var(--danger); font-weight: 600; }
        .stock-ok     { color: var(--success); }
        .stock-warning{ color: var(--warning); }

        /* ── MODAL ───────────────────────────────── */
        .modal-overlay {
            position: fixed; inset: 0; background: rgba(0,0,0,.6); backdrop-filter: blur(4px);
            z-index: 200; display: none; align-items: center; justify-content: center;
        }
        .modal-overlay.open { display: flex; }
        .modal {
            background: var(--surface); border: 1px solid var(--border);
            border-radius: 16px; padding: 28px; width: 100%; max-width: 540px;
            box-shadow: 0 24px 64px rgba(0,0,0,.5); animation: modalIn .2s ease;
            max-height: 85vh; overflow-y: auto;
        }
        @keyframes modalIn { from { opacity:0; transform: scale(.96) translateY(8px); } to { opacity:1; transform: none; } }
        .modal-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 22px; }
        .modal-header h3 { font-size: 16px; font-weight: 700; }
        .modal-close { background: none; border: none; color: var(--text-3); font-size: 20px; cursor: pointer; }
        .modal-close:hover { color: var(--danger); }

        /* ── SCROLLBAR ───────────────────────────── */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: var(--bg3); border-radius: 6px; }
        ::-webkit-scrollbar-thumb:hover { background: var(--text-3); }

        @media (max-width: 1100px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); width: 260px !important; }
            .main-wrap { margin-left: 0 !important; }
            .topbar { left: 0 !important; }
            .banner-apercu { left: 0 !important; }
            body.sidebar-open .sidebar { transform: translateX(0); }
            .stats-grid { grid-template-columns: 1fr; }
        }

        /* ── Taille d'affichage et écrans de toutes tailles (24/11/2026) ──
           Sur un portable (1280 à 1600 px), les pages se lisaient comme
           zoomées : il fallait réduire le navigateur à 90 %. Le contenu prend
           maintenant cette échelle de lui-même ; le menu ne bouge pas. */
        @media (min-width: 769px) and (max-width: 1600px) {
            .main-content { zoom: .9; padding: 22px 24px; }
        }
        @media (max-width: 1024px) {
            .main-content [style*="grid-template-columns:repeat(4"], .main-content [style*="grid-template-columns: repeat(4"] { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
        }
        @media (max-width: 768px) {
            .main-content { padding: 14px 12px; }
            .page-header { flex-direction: column; align-items: stretch !important; gap: 10px; }
            .page-header h1 { font-size: 20px; }
            .main-content .card { max-width: 100%; overflow-x: auto; }
            .main-content [style*="display:grid"], .main-content [style*="display: grid"] { grid-template-columns: minmax(0, 1fr) !important; }
            .main-content [style*="display:flex"], .main-content [style*="display: flex"] { flex-wrap: wrap; }
            .main-content input, .main-content select, .main-content textarea { max-width: 100%; }
            .main-content img { max-width: 100%; height: auto; }
            .modal { width: calc(100vw - 20px) !important; max-width: calc(100vw - 20px) !important; max-height: 92vh; overflow-y: auto; }
            .topbar-clock { display: none; }
            /* Le titre tient sur une ligne : la barre ne grandit plus et ne
               recouvre plus le haut de la page. */
            .topbar-title { font-size: 14px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
            .topbar-title span { display: none; }
            /* Les grilles de cartes des écrans (déclarées en classe) : 2 colonnes. */
            .main-content .kpi-grid, .main-content .stats-grid, .main-content [class*="grid"]:not(table) { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
        }
        @media (max-width: 480px) {
            .main-content .kpi-grid, .main-content .stats-grid { grid-template-columns: minmax(0, 1fr) !important; }
            .main-content { padding: 12px 8px; }
            .main-content .btn { padding-left: 10px; padding-right: 10px; }
        }

        /* ── Alerte de stickers ──
           Deployable, presente sur toutes les pages tant que le stock est bas.
           Elle n'est pas refermable definitivement : un stock epuise arrete la
           certification, ce n'est pas un detail qu'on ecarte d'un clic. */
        .alerte-stickers {
            margin: 0 0 18px;
            border-radius: 10px;
            border: 1px solid #FDE68A;
            background: #FFFBEB;
            color: #92400E;
            overflow: hidden;
        }
        .alerte-stickers.epuise {
            border-color: #FECACA;
            background: #FEF2F2;
            color: #991B1B;
        }
        .alerte-stickers > summary {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            list-style: none;
        }
        .alerte-stickers > summary::-webkit-details-marker { display: none; }
        .alerte-stickers > summary .chevron { margin-left: auto; transition: transform .15s; }
        .alerte-stickers[open] > summary .chevron { transform: rotate(180deg); }
        .alerte-stickers .detail {
            padding: 0 16px 14px 42px;
            font-size: 12.5px;
            font-weight: 400;
            line-height: 1.7;
        }
        .alerte-stickers .detail strong { font-weight: 700; }
        /* 24/11/2026 : la sensation du clic, partout. */
        .btn { transition: transform .08s ease, opacity .15s ease; }
        .btn:active:not(:disabled) { transform: scale(.96); }
        .btn:disabled, .btn[disabled] { opacity: .6; }
    </style>
    @yield('styles')
</head>
@php
    // Abonnement à terme (15/10/2026) : l'espace reste visible, rien ne se
    // clique. Seule la section Facturation des paramètres reste utilisable.
    $__aTerme = auth()->check() && !auth()->user()->estSuperAdmin()
        && \App\Modules\Admin\Regles\Abonnements::estATerme(auth()->user()->entreprise);
    // Abonnement en attente (22/10/2026) : une offre payée que DC-Knowing n'a
    // pas confirmée, ou dont le paiement a échoué. Même espace inerte.
    $__suspens = auth()->check() && !auth()->user()->estSuperAdmin() && !request()->routeIs('superadmin.*')
        ? \App\Modules\Admin\Regles\Abonnements::paiementEnSuspens(auth()->user()->entreprise)
        : null;
    $__confirme = auth()->check() && !auth()->user()->estSuperAdmin() && !$__suspens && !request()->routeIs('superadmin.*')
        ? \App\Modules\Admin\Regles\Abonnements::confirmationAAnnoncer(auth()->user()->entreprise)
        : null;
    $__bloque = $__aTerme || $__suspens;
    // Le message du superadministrateur à l'entreprise (25/11/2026).
    $__messageAbonnement = auth()->check() && !auth()->user()->estSuperAdmin() && !request()->routeIs('superadmin.*')
        && \App\Support\Structure::aColonne('entreprises', 'message_abonnement')
        ? \App\Modules\Admin\Regles\Abonnements::messageDe(auth()->user()->entreprise)
        : null;
    $__surFacturation = request()->routeIs('admin.entreprise.parametres');
@endphp
<body class="{{ $__bloque ? 'abonnement-a-terme' : '' }} {{ $__bloque && $__surFacturation ? 'sur-facturation' : '' }}{{ request()->boolean('integre') ? ' integre' : '' }}">
{{-- Mode intégré (18/10/2026) : la pièce ouverte dans la fenêtre qui suit
     l'enregistrement d'une vente. Seul le document s'affiche — ni menu, ni
     barre, ni visite guidée, ni lien vers une liste que le vendeur n'a pas. --}}
{{-- Le mode intégré vaut aussi pour toute page qui s'ouvre dans la fenêtre
     de la pièce (23/10/2026) : « Confirmer la commande » ou « Valider &
     Facturer », cliqués dans la fenêtre, y chargeaient la page entière, barre
     latérale comprise. La page se reconnaît à son cadre et prend le mode
     d'elle-même. --}}
<script>
    try {
        if (window.frameElement && window.frameElement.id === 'piece-a-imprimer-cadre') {
            document.body.classList.add('integre');
        }
    } catch (e) {}
</script>
<style>
    body.integre .sidebar, body.integre .topbar, body.integre .alerte-stickers,
    body.integre .banner-apercu, body.integre #visite-guidee,
    body.integre a.print-btn[href*="/ventes/factures"] { display: none !important; }
    body.integre .main-wrap { margin-left: 0 !important; padding-top: 0 !important; }
</style>
@if($__bloque || $__confirme)
<style>
    /* Rien ne se clique dans l'espace… */
    body.abonnement-a-terme .sidebar, body.abonnement-a-terme .main-content { pointer-events: none; user-select: none; }
    /* …sauf la section Facturation, sur la page des paramètres. */
    body.sur-facturation #section-facturation, body.sur-facturation #section-facturation * { pointer-events: auto; }
    #voile-abonnement-a-terme, #voile-abonnement-a-terme * { pointer-events: auto; }
    #voile-abonnement-a-terme { position: fixed; inset: 0; z-index: 100000; background: rgba(15,23,42,.55); backdrop-filter: blur(4px); display: flex; align-items: center; justify-content: center; padding: 20px; }
    #voile-abonnement-a-terme .boite { background: #fff; border-radius: 16px; max-width: 480px; width: 100%; padding: 30px; text-align: center; font-family: 'Inter', sans-serif; box-shadow: 0 25px 50px -12px rgba(0,0,0,.3); }
    #bandeau-a-terme { position: fixed; left: 50%; transform: translateX(-50%); bottom: 18px; z-index: 100000; background: #991B1B; color: #fff; padding: 10px 18px; border-radius: 30px; font-size: 13px; font-weight: 600; pointer-events: auto; }
</style>
@endif


@if(session()->has('apercu_pdv_id'))
<div class="banner-apercu">
    <div class="banner-content">
        <i class="fas fa-eye"></i>
        <span><strong>Mode Aperçu :</strong> Vous consultez l'interface caissier de <strong>{{ session('apercu_pdv_nom') }}</strong> en mode <strong>Lecture Seule</strong>. Les actions d'enregistrement et de modification sont désactivées.</span>
    </div>
    <form method="POST" action="{{ route('admin.pdv.desactiver_apercu') }}">
        @csrf
        <button type="submit" class="btn-quit-apercu">
            <i class="fas fa-right-from-bracket"></i> Quitter l'aperçu
        </button>
    </form>
</div>
@endif

@php
    // Selflow sur mesure (23/11/2026) : une entreprise dont l'espace est actif
    // avec le module « couleurs » voit l'application à ses couleurs, qu'elle
    // arrive par son adresse ou par celle de Selflow. Tout ce qui porte la
    // marque passe par ces variables (voir JOURNAL, lot 151) : menu latéral,
    // boutons, liens, onglets, en-têtes, focus, pastilles, titres des pages.
    $__espaceHabille = \App\Modules\Admin\Modeles\EspaceSurMesure::habillagePour(
        (isset($espaceSurMesure) ? $espaceSurMesure : null),
        auth()->user()
    );
@endphp
@if($__espaceHabille)
@php
    $__p = $__espaceHabille->couleur_principale;
    $__s = $__espaceHabille->couleur_secondaire;
@endphp
<style>
    :root {
        --primary: {{ $__p }};
        --primary-d: {{ $__espaceHabille->ombre($__p, .22) }};
        --primary-pale: {{ $__espaceHabille->teinte($__p, .88) }};
        --primary-halo: {{ $__espaceHabille->teinte($__p, .75) }};
        --bg3: {{ $__espaceHabille->teinte($__p, .92) }};
        --info: {{ $__p }};
        --marque-600: {{ $__p }};
        --marque-700: {{ $__espaceHabille->ombre($__p, .12) }};
        --marque-800: {{ $__espaceHabille->ombre($__p, .25) }};
        --marque-900: {{ $__espaceHabille->ombre($__p, .38) }};
        --sidebar-bg: {{ $__espaceHabille->couleurMenu() }};
        --sidebar-accent: {{ $__espaceHabille->couleurMenuAccent() }};
        --titre-page: {{ $__s }};
    }
    .page-header h1 { color: var(--titre-page); }
    .page-header h1 i { color: var(--primary); }
    .table thead th { background: var(--bg3); }
    .nav-item.active { box-shadow: inset 3px 0 0 var(--sidebar-accent); }
    .pagination .active > *, .page-item.active .page-link { background: var(--primary) !important; border-color: var(--primary) !important; }
    input[type=checkbox], input[type=radio], progress { accent-color: var(--primary); }
</style>
@endif

<!-- ────────────────── SIDEBAR ────────────────── -->
<aside class="sidebar">
    <div class="sidebar-logo">
        @if($__espaceHabille)
            <div class="logo-icon"><img src="{{ $__espaceHabille->media('logo_blanc') ?: ($__espaceHabille->media('icone') ?: asset('images/selflow/logo-blanc.png')) }}" alt="" style="width:30px;height:30px;object-fit:contain;"></div>
            <div style="min-width:0;">
                <div class="logo-text" style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $__espaceHabille->entreprise?->nom }}</div>
                <div class="logo-sub">Propulsé par DC-KNOWING</div>
            </div>
        @else
        <div class="logo-icon"><img src="{{ asset('images/selflow/logo-blanc.png') }}" alt="" style="width:30px;height:30px;object-fit:contain;"></div>
        <div>
            <div class="logo-text">Selflow</div>
            <div class="logo-sub">Gestion commerciale</div>
        </div>
        @endif
    </div>

    @php
        // Le nom affiché est celui du site **actif** — celui que les écrans
        // utilisent —, et non l'affectation de la fiche : l'un et l'autre
        // pouvaient différer, et l'écran disait un site quand les saisies en
        // visaient un autre (19/10/2026). Un membre affecté a toujours le sien
        // en session (`ImposerLeSiteDeTravail`).
        $nomPdvAffichage = session('apercu_pdv_nom') ?? session('point_de_vente_actif_nom');
        $estApercu = session()->has('apercu_pdv_id');
        $entreprise = auth()->user()?->entreprise;
        $modulesActifs = $entreprise?->modules_actifs;
        if (empty($modulesActifs)) {
            $modulesActifs = ['principal', 'ventes', 'achats', 'stock', 'production', 'comptabilite', 'points_de_vente', 'produits', 'tiers', 'rapports', 'b2b', 'fne'];
        }
        $secteurActivite = $entreprise?->secteur_activite ?? [];
        if (is_string($secteurActivite)) {
            $secteurActivite = [$secteurActivite];
        }
        // Le résultat par site n'a de sens qu'à partir de deux sites. Le
        // compte est fait une fois ici plutôt qu'à chaque lien du menu.
        $nombreDeSites = $entreprise
            ? \App\Modules\Admin\Modeles\PointDeVente::where('entreprise_id', $entreprise->id)->count()
            : 0;

        // Selflow est vente, achat, facturation, stock. La comptabilité
        // intervient pour ceux qui la veulent — ceux-là ont Comptaflow, qui
        // tient les livres. L'entreprise l'ouvre depuis ses paramètres, ou le
        // superadministrateur la lui accorde.
        //
        // Le menu dit ce qu'on propose ; c'est le middleware `comptabilite`
        // qui dit ce qu'on autorise. Un lien masqué reste une adresse.
        $comptabiliteOuverte = auth()->user()->estSuperAdmin()
            || (bool) $entreprise?->comptabiliteOuverte();
    @endphp

    @if(!$nomPdvAffichage && auth()->user()->entreprise_id && !request()->routeIs('superadmin.*') && !auth()->user()->estSuperAdmin())
        {{-- Aucun site actif : on le dit, et on mène à la page où l'activer
             — ou le créer s'il n'y en a pas encore (19/10/2026). --}}
        @php
            $__aDesSites = \App\Modules\Admin\Modeles\PointDeVente::where('entreprise_id', auth()->user()->entreprise_id)->exists();
            $__peutGerer = \App\Modules\Authentification\Regles\Habilitations::ouvre(auth()->user(), 'admin.pdv.index');
        @endphp
        @if($__peutGerer)
        <a href="{{ route('admin.pdv.index', $__aDesSites ? [] : ['nouveau' => 1]) }}" class="sidebar-pdv sidebar-pdv-vide" style="display:block; text-decoration:none; border:1px dashed var(--sidebar-accent, #FFC107);">
        @else
        <div class="sidebar-pdv sidebar-pdv-vide" style="border:1px dashed var(--sidebar-accent, #FFC107);">
        @endif
            <div class="pdv-label"><i class="fas fa-store-slash"></i> Aucun point de vente actif</div>
            <div class="pdv-name">
                @if(!$__peutGerer)
                    Demandez à l'administrateur
                @elseif($__aDesSites)
                    <i class="fas fa-circle-play"></i> Activer un point de vente
                @else
                    <i class="fas fa-circle-plus"></i> Créer un point de vente
                @endif
            </div>
        @if($__peutGerer)
        </a>
        @else
        </div>
        @endif
    @endif

    @if($nomPdvAffichage)
    {{-- Cliquable (19/10/2026) : on change de point de vente depuis la page des
         points de vente. Un membre affecté à un site, lui, n'en change pas. --}}
    @php
        $__changerDeSite = !$estApercu && !auth()->user()->estAffecteAUnSite()
            && !request()->routeIs('superadmin.*') && !auth()->user()->estSuperAdmin()
            && \App\Modules\Authentification\Regles\Habilitations::ouvre(auth()->user(), 'admin.pdv.index');
    @endphp
    @if($__changerDeSite)
    <a href="{{ route('admin.pdv.index') }}" class="sidebar-pdv sidebar-pdv-lien" style="display:block; text-decoration:none;" title="Changer de point de vente">
    @else
    <div class="sidebar-pdv">
    @endif
        <div class="pdv-label">
            <i class="fas fa-store"></i> 
            @if($estApercu)
                Aperçu Point de Vente
            @else
                Point de Vente
            @endif
        </div>
        <div class="pdv-name">{{ $nomPdvAffichage }}</div>
        @if($__changerDeSite)
        <div style="font-size:10.5px; color:rgba(255,255,255,.55); margin-top:2px;"><i class="fas fa-right-left"></i> Changer de point de vente</div>
    </a>
        @else
    </div>
        @endif
    @endif

    @if(!request()->routeIs('superadmin.*') && auth()->user()->role !== 'superadmin')
    <!-- Sélecteur d'exercice/période -->
    <div class="sidebar-periode" style="margin: 10px 12px 0; position: relative;">
        <button onclick="togglePeriodeDropdown(event)" style="width: 100%; display: flex; align-items: center; gap: 10px; background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.15); border-radius: 10px; padding: 10px 14px; color: #ffffff; cursor: pointer; text-align: left; transition: all 0.2s; outline: none;">
            <i class="far fa-calendar-alt" style="font-size: 16px; color: var(--sidebar-accent, #FFC107);"></i>
            <div style="flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                <div style="font-size: 10px; color: rgba(255,255,255,0.5); text-transform: uppercase; letter-spacing: 0.5px;">Période en cours</div>
                <div style="font-size: 13px; font-weight: 600;">{{ session('active_periode_nom', 'Non défini') }}</div>
            </div>
            <i class="fas fa-chevron-down" style="font-size: 10px; color: rgba(255,255,255,0.6);"></i>
        </button>

        <div id="periodeDropdownMenu" style="display: none; position: absolute; left: 0; right: 0; top: calc(100% + 6px); background: #ffffff; border: 1px solid var(--border); border-radius: 10px; box-shadow: 0 10px 25px rgba(0,0,0,0.25); z-index: 1000; padding: 6px 0;">
            <div style="padding: 6px 14px 10px; border-bottom: 1px solid var(--border); font-size: 11px; font-weight: 600; color: var(--text-2); text-transform: uppercase; letter-spacing: 0.5px;">
                Changer de période
            </div>
            <div style="max-height: 180px; overflow-y: auto;">
                @if(isset($global_periodes) && $global_periodes->count() > 0)
                    @php
                        $sortedPeriodes = $global_periodes->sortByDesc('date_debut');
                    @endphp
                    @foreach($sortedPeriodes as $p)
                        <form method="POST" action="{{ route('admin.periods.switch') }}" style="margin: 0;">
                            @csrf
                            <input type="hidden" name="periode_id" value="{{ $p->id }}">
                            <button type="submit" style="width: 100%; display: flex; align-items: center; justify-content: space-between; padding: 8px 14px; border: none; background: none; text-align: left; cursor: pointer; color: var(--text); font-family: inherit; font-size: 12.5px; transition: background 0.15s;" onmouseover="this.style.background='#F1F5F9'" onmouseout="this.style.background='none'">
                                <span>{{ $p->nom }}</span>
                                @if(session('active_periode_id') == $p->id)
                                    <span class="badge badge-success" style="padding: 2px 6px; font-size: 9px;">Actif</span>
                                @endif
                            </button>
                        </form>
                    @endforeach
                @else
                    <div style="padding: 10px 14px; font-size: 12px; color: var(--text-3); text-align: center;">Aucun exercice configuré</div>
                @endif
            </div>
            @if(auth()->user()->role === 'admin')
                <div style="border-top: 1px solid var(--border); margin: 6px 0 4px;"></div>
                <a href="{{ route('admin.entreprise.parametres') }}" style="display: flex; align-items: center; gap: 8px; padding: 8px 14px; font-size: 12px; color: var(--primary); font-weight: 600; text-decoration: none; transition: background 0.15s;" onmouseover="this.style.background='#F1F5F9'" onmouseout="this.style.background='none'">
                    <i class="fas fa-sliders" style="font-size: 11px;"></i> Gérer les exercices
                </a>
            @endif
        </div>
    </div>
    @endif

    @php
        // Les trois barres ne portent pas les mêmes sections : chacune garde
        // donc sa propre mémoire de ce qui est déplié. Sans cette portée, un
        // superadministrateur qui replie « Supervision » refermerait aussi
        // « Ventes » dans l'espace d'administration.
        $porteeDuMenu = (request()->routeIs('superadmin.*') || auth()->user()->role === 'superadmin')
            ? 'superadmin'
            : (request()->routeIs('caissier.*') ? 'caissier' : 'admin');
    @endphp
    <nav class="sidebar-nav" data-menu="{{ $porteeDuMenu }}">
        @if(request()->routeIs('superadmin.*') || auth()->user()->role === 'superadmin')
            <!-- ── SUPERADMIN SIDEBAR ── -->
            <div class="nav-section"><span>TABLEAU DE BORD</span></div>
            <a href="{{ route('superadmin.tableau_de_bord') }}" class="nav-item {{ request()->routeIs('superadmin.tableau_de_bord') ? 'active' : '' }}">
                <i class="fas fa-chart-pie"></i> Tableau de bord
            </a>
            
            <div class="nav-section"><span>SUPERVISION</span></div>
            <a href="{{ route('superadmin.entreprises') }}" class="nav-item {{ request()->routeIs('superadmin.entreprises*') ? 'active' : '' }}">
                <i class="fas fa-building"></i> Entreprises
            </a>
            <a href="{{ route('superadmin.switch.index') }}" class="nav-item {{ request()->routeIs('superadmin.switch*') ? 'active' : '' }}">
                <i class="fas fa-right-left"></i> Switch entreprise
            </a>
            <a href="{{ route('superadmin.groupes.index') }}" class="nav-item {{ request()->routeIs('superadmin.groupes*') ? 'active' : '' }}">
                <i class="fas fa-diagram-project"></i> Groupes d'entreprises
            </a>
            @if(in_array('identite_entreprises', (array) (auth()->user()->habilitations ?? []), true))
            <a href="{{ route('superadmin.identites.index') }}" class="nav-item {{ request()->routeIs('superadmin.identites*') ? 'active' : '' }}">
                <i class="fas fa-id-badge"></i> Identité des entreprises
            </a>
            @endif
            <a href="{{ route('superadmin.utilisateurs') }}" class="nav-item {{ request()->routeIs('superadmin.utilisateurs*') ? 'active' : '' }}">
                <i class="fas fa-users-gear"></i> Habilitations &amp; Accès
            </a>
             @if(auth()->user()->aHabilitation('administration_interne'))
            <a href="{{ route('superadmin.admins.index') }}" class="nav-item {{ request()->routeIs('superadmin.admins*') ? 'active' : '' }}">
                <i class="fas fa-user-shield"></i> Admins Internes
            </a>
            @endif

            {{-- Ce que la plateforme ouvre à une entreprise donnée, quel que
                 soit son statut. La comptabilité, fermée par défaut depuis le
                 02/10/2026, en fait partie : c'est la main qu'on garde. --}}
            @if(auth()->user()->aHabilitation('gestion_entreprises'))
            <a href="{{ route('superadmin.attributions.index') }}" class="nav-item {{ request()->routeIs('superadmin.attributions*') ? 'active' : '' }}">
                <i class="fas fa-sliders"></i> Attributions
            </a>
            <a href="{{ route('superadmin.exercices_anterieurs.index') }}" class="nav-item {{ request()->routeIs('superadmin.exercices_anterieurs*') ? 'active' : '' }}">
                <i class="fas fa-clock-rotate-left"></i> Exercices antérieurs
                @php $demandesExercices = \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::where('statut', 'en_attente')->count(); @endphp
                @if($demandesExercices > 0)<span class="badge" style="margin-left:auto;background:#f59e0b;color:#fff;">{{ $demandesExercices }}</span>@endif
            </a>
            @endif

            @if(auth()->user()->aHabilitation('gestion_entreprises'))
            @php $__paiementsOuverts = \App\Modules\Admin\Modeles\PaiementAbonnement::whereIn('statut', \App\Modules\Admin\Modeles\PaiementAbonnement::A_TRAITER)->count(); @endphp
            <a href="{{ route('superadmin.paiements.index') }}" class="nav-item {{ request()->routeIs('superadmin.paiements*') ? 'active' : '' }}">
                <i class="fas fa-money-check-dollar"></i> Abonnement / réabonnement
                @if($__paiementsOuverts)<span style="margin-left:auto; background:#ef4444; color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:700;">{{ $__paiementsOuverts }}</span>@endif
            </a>
            @endif

            {{-- 24/11/2026 : le robot et la maintenance ont chacun leur section. --}}
            <div class="nav-section"><span>ROBOT</span></div>
            @php $__pannesOuvertes = \App\Modules\Admin\Modeles\PanneConsignee::ouvertes()->count(); @endphp
            <a href="{{ route('superadmin.robot.index') }}" class="nav-item {{ request()->routeIs('superadmin.robot.index') ? 'active' : '' }}">
                <i class="fas fa-robot"></i> Robot FNE en direct
            </a>
            @php $__retoursRobot = count(\App\Modules\Admin\Services\ScraperPortailFneService::retoursDuRobot()); @endphp
            <a href="{{ route('superadmin.robot.retours') }}" class="nav-item {{ request()->routeIs('superadmin.robot.retours') ? 'active' : '' }}">
                <i class="fas fa-reply"></i> Retour robot
                @if($__retoursRobot)<span style="margin-left:auto; background:#ef4444; color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:700;">{{ $__retoursRobot }}</span>@endif
            </a>

            <div class="nav-section"><span>MAINTENANCE</span></div>
            <a href="{{ route('superadmin.pannes.index') }}" class="nav-item {{ request()->routeIs('superadmin.pannes*') ? 'active' : '' }}">
                <i class="fas fa-bug"></i> Pannes &amp; assistance
                @if($__pannesOuvertes)<span style="margin-left:auto; background:#ef4444; color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:700;">{{ $__pannesOuvertes }}</span>@endif
            </a>
            @if(auth()->user()->aHabilitation('administration_interne'))
            <a href="{{ route('superadmin.tracabilite.index') }}" class="nav-item {{ request()->routeIs('superadmin.tracabilite*') ? 'active' : '' }}">
                <i class="fas fa-chart-line"></i> Maintenance &amp; traçabilité
            </a>
            @if(\Illuminate\Support\Facades\Route::has('superadmin.temps_affichage'))
            <a href="{{ route('superadmin.temps_affichage') }}" class="nav-item {{ request()->routeIs('superadmin.temps_affichage') ? 'active' : '' }}">
                <i class="fas fa-stopwatch"></i> Temps d'affichage
            </a>
            @endif
            @endif
            @php $__enCorbeille = \App\Modules\Admin\Modeles\Entreprise::enCorbeille()->count(); @endphp
            <a href="{{ route('superadmin.corbeille') }}" class="nav-item {{ request()->routeIs('superadmin.corbeille*') ? 'active' : '' }}">
                <i class="fas fa-trash-can"></i> Corbeille
                @if($__enCorbeille)<span style="margin-left:auto; background:#64748b; color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:700;">{{ $__enCorbeille }}</span>@endif
            </a>
            <a href="{{ route('superadmin.nettoyage.index') }}" class="nav-item {{ request()->routeIs('superadmin.nettoyage*') ? 'active' : '' }}">
                <i class="fas fa-broom"></i> Nettoyage des données
            </a>

            <div class="nav-section"><span>INTÉGRATIONS</span></div>
            <a href="{{ route('superadmin.liaisons.index') }}" class="nav-item {{ request()->routeIs('superadmin.liaisons*') ? 'active' : '' }}">
                <i class="fas fa-link"></i> Liaisons COMPTAFLOW
            </a>
            <a href="{{ route('superadmin.fne.index') }}" class="nav-item {{ request()->routeIs('superadmin.fne*') ? 'active' : '' }}">
                <i class="fas fa-key"></i> Gestion FNE
            </a>
            @if(auth()->user()->aHabilitation('gestion_entreprises'))
            <a href="{{ route('superadmin.integrations.paiements.index') }}" class="nav-item {{ request()->routeIs('superadmin.integrations.paiements*') ? 'active' : '' }}">
                <i class="fas fa-credit-card"></i> API de paiement
            </a>
            @endif
            @php $__stickersOuverts = \App\Modules\Admin\Modeles\DemandeSticker::whereIn('statut', \App\Modules\Admin\Modeles\DemandeSticker::A_TRAITER)->count(); @endphp
            <a href="{{ route('superadmin.stickers.index') }}" class="nav-item {{ request()->routeIs('superadmin.stickers*') ? 'active' : '' }}">
                <i class="fas fa-ticket"></i> Demandes de stickers
                @if($__stickersOuverts)<span style="margin-left:auto; background:#ef4444; color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:700;">{{ $__stickersOuverts }}</span>@endif
            </a>

            @if(auth()->user()->aHabilitation('gestion_secteurs_modules'))
            <div class="nav-section"><span>CONFIGURATION</span></div>
            <a href="{{ route('superadmin.secteurs_modules.index') }}" class="nav-item {{ request()->routeIs('superadmin.secteurs_modules*') ? 'active' : '' }}">
                <i class="fas fa-cubes"></i> Secteurs &amp; Modules
            </a>
            <a href="{{ route('superadmin.referentiel.index') }}" class="nav-item {{ request()->routeIs('superadmin.referentiel*') ? 'active' : '' }}">
                <i class="fas fa-book-open"></i> Référentiel d'activités
            </a>
            @if(\Illuminate\Support\Facades\Route::has('superadmin.mots_cles.index'))
            <a href="{{ route('superadmin.mots_cles.index') }}" class="nav-item {{ request()->routeIs('superadmin.mots_cles*') ? 'active' : '' }}">
                <i class="fas fa-tags"></i> Mots-clés des articles
            </a>
            @endif
            @endif

            @if(auth()->user()->aHabilitation('gestion_vitrine'))
            {{-- La page d'accueil n'est plus composée depuis cet écran (23/11/2026) :
                 elle est fixe. Le superadmin y gère les demandes de démo. --}}
            <a href="{{ route('superadmin.demos.index') }}" class="nav-item {{ request()->routeIs('superadmin.demos*') ? 'active' : '' }}">
                <i class="fas fa-circle-play"></i> Demandes de démo
            </a>
            @endif

            @if(auth()->user()->aHabilitation('gestion_entreprises'))
            {{-- Selflow sur mesure : sa propre section (23/11/2026). --}}
            <div class="nav-section"><span>SUR MESURE</span></div>
            <a href="{{ route('superadmin.sur_mesure.index') }}" class="nav-item {{ request()->routeIs('superadmin.sur_mesure.index', 'superadmin.sur_mesure.modifier', 'superadmin.sur_mesure.apercu') ? 'active' : '' }}">
                <i class="fas fa-wand-magic-sparkles"></i> Espaces sur mesure
            </a>
            <a href="{{ route('superadmin.sur_mesure.procedure') }}" class="nav-item {{ request()->routeIs('superadmin.sur_mesure.procedure') ? 'active' : '' }}">
                <i class="fas fa-list-check"></i> Mise en ligne : procédure
            </a>
            @endif
        @elseif(request()->routeIs('caissier.*'))
            <!-- ── CAISSIER SIDEBAR ── -->
            {{-- Chaque lien suit l'habilitation qu'exige sa route : un lien qui
                 mène à « Accès refusé » n'a rien à faire dans la barre. --}}
            @php $ouvre = fn (string $route) => \App\Modules\Authentification\Regles\Habilitations::ouvre(auth()->user(), $route); @endphp
            @if($ouvre('caissier.ventes.nouvelle') || $ouvre('caissier.ventes.factures'))
            {{-- « Ventes », et non « Caisse » (20/10/2026). --}}
            <div class="nav-section"><span>Ventes</span></div>
            @endif
            @if($ouvre('caissier.ventes.nouvelle') && \App\Modules\Admin\Modeles\Passage::moduleActif(auth()->user()->entreprise) && Route::has('caissier.passages.index'))
            {{-- Les passages en salon, pour le caissier aussi (01/12/2026, FOR MEN). --}}
            <a href="{{ route('caissier.passages.index') }}" class="nav-item {{ request()->routeIs('caissier.passages.index', 'caissier.passages.voir') ? 'active' : '' }}">
                <i class="fas fa-chair"></i> Passages en cours
                @php $__nbPassages = \App\Modules\Admin\Modeles\Passage::where('entreprise_id', auth()->user()->entreprise_id)->where('statut', 'ouvert')->count(); @endphp
                @if($__nbPassages)<span style="margin-left:auto; background:#f59e0b; color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:700;">{{ $__nbPassages }}</span>@endif
            </a>
            <a href="{{ route('caissier.passages.regler') }}" class="nav-item {{ request()->routeIs('caissier.passages.regler') ? 'active' : '' }}">
                <i class="fas fa-hand-holding-dollar"></i> Régler un client
            </a>
            @endif
            @if($ouvre('caissier.ventes.nouvelle'))
            <a href="{{ route('caissier.ventes.nouvelle') }}" class="nav-item {{ request()->routeIs('caissier.ventes.nouvelle') ? 'active' : '' }}">
                <i class="fas fa-cash-register"></i> Nouvelle vente
            </a>
            @endif
            @if($ouvre('caissier.ventes.factures'))
            <a href="{{ route('caissier.ventes.factures') }}" class="nav-item {{ request()->routeIs('caissier.ventes.factures') ? 'active' : '' }}">
                <i class="fas fa-file-invoice"></i> Mes factures
            </a>
            @endif

            @if($ouvre('caissier.stock.index'))
            <div class="nav-section"><span>Stock</span></div>
            <a href="{{ route('caissier.stock.index') }}" class="nav-item {{ request()->routeIs('caissier.stock.index') ? 'active' : '' }}">
                <i class="fas fa-boxes-stacked"></i> Consulter stock
            </a>
            @endif

            @if($ouvre('caissier.tresorerie.encaissements') || $ouvre('caissier.comptabilite.creances'))
            <div class="nav-section"><span>Trésorerie</span></div>
            @endif
            {{-- Créances & règlements, dans l'espace caissier aussi (20/10/2026). --}}
            @if($ouvre('caissier.comptabilite.creances'))
            <a href="{{ route('caissier.comptabilite.creances') }}" class="nav-item {{ request()->routeIs('caissier.comptabilite.creances') ? 'active' : '' }}">
                <i class="fas fa-scale-balanced"></i> Créances &amp; règlements
            </a>
            @endif
            @if($ouvre('caissier.tresorerie.encaissements'))
            <a href="{{ route('caissier.tresorerie.encaissements') }}" class="nav-item {{ request()->routeIs('caissier.tresorerie.encaissements') ? 'active' : '' }}">
                <i class="fas fa-arrow-down" style="color:#10b981;"></i> Mes encaissements
            </a>
            @endif
        @else
            <!-- ── ADMIN SIDEBAR RESTUCTURÉ ── -->
            
            {{-- Barre latérale, modèle A choisi par le propriétaire le 08/10/2026 :
                 les sections se rangent par métier (Pilotage, Commerce,
                 Opérations, Finance & fiscalité, Entreprise), chacune avec
                 son icône ; leurs pages se déplient en retrait. --}}
            <div class="nav-famille" aria-hidden="true">Pilotage</div>

            <!-- 1. Principal & Tableaux de bord -->
            @if(in_array('principal', $modulesActifs) && (auth()->user()->aHabilitation('tableau_de_bord_personnel') || auth()->user()->aHabilitation('tableau_de_bord_general')))
            <div class="nav-section"><i class="fas fa-gauge-high nav-section-icone" aria-hidden="true"></i><span>Tableau de bord</span></div>
            @if(auth()->user()->aHabilitation('tableau_de_bord_personnel'))
            <a href="{{ route('admin.tableau_de_bord') }}" class="nav-item {{ request()->routeIs('admin.tableau_de_bord') ? 'active' : '' }}">
                <i class="fas fa-chart-pie"></i> TDB Personnel
            </a>
            @endif
            @if(auth()->user()->aHabilitation('tableau_de_bord_general'))
            <a href="{{ route('admin.tableau_de_bord_general') }}" class="nav-item {{ request()->routeIs('admin.tableau_de_bord_general') ? 'active' : '' }}">
                <i class="fas fa-chart-line"></i> TDB Général
            </a>
            @endif
            @endif

            <!-- 9. Rapports -->
            @if(in_array('principal', $modulesActifs) && auth()->user()->aHabilitation('rapports_analyse'))
            <div class="nav-section"><i class="fas fa-chart-line nav-section-icone" aria-hidden="true"></i><span>Rapports</span></div>
            <a href="{{ route('admin.rapports.analyse_activite') }}" class="nav-item {{ request()->routeIs('admin.rapports.analyse_activite') ? 'active' : '' }}">
                <i class="fas fa-chart-line"></i> Analyse d'activité
            </a>
            {{-- Venu du menu Comptabilité le 02/10/2026. La condition « plus
                 d'un site » reste : comparer un magasin à lui-même n'apprend
                 rien, et le lien encombrerait le menu d'un commerce qui n'en
                 a qu'un. --}}
            @if(($nombreDeSites ?? 0) > 1)
            <a href="{{ route('admin.comptabilite.analytique') }}" class="nav-item {{ request()->routeIs('admin.comptabilite.analytique') ? 'active' : '' }}">
                <i class="fas fa-store"></i> Résultat par site
            </a>
            @endif
            @endif

            <div class="nav-famille" aria-hidden="true">Commerce</div>

            <!-- 2. Ventes -->
            @php
                // Factures FNE à intégrer (15/12/2026) : la pastille du menu et
                // le bandeau des autres pages. Une erreur ici ne doit jamais
                // empêcher une page de s'afficher.
                $__fneAIntegrer = 0;
                try {
                    if (in_array('ventes', $modulesActifs ?? [], true) && auth()->user()->aHabilitation('factures_vente') && auth()->user()->entreprise) {
                        $__fneAIntegrer = \App\Modules\Admin\Services\IntegrationFacturePortailService::nombreEnAttente(auth()->user()->entreprise);
                    }
                } catch (\Throwable $e) {
                    $__fneAIntegrer = 0;
                }
            @endphp
            @if(in_array('ventes', $modulesActifs) && (auth()->user()->aHabilitation('nouvelle_vente') || auth()->user()->aHabilitation('factures_vente') || auth()->user()->aHabilitation('historique_ventes')))
            <div class="nav-section"><i class="fas fa-cart-shopping nav-section-icone" aria-hidden="true"></i><span>Ventes</span>@if(($__fneAIntegrer ?? 0) > 0)<span class="nav-badge" style="margin-left:6px;" title="{{ $__fneAIntegrer }} facture(s) FNE à intégrer">{{ $__fneAIntegrer > 999 ? '999+' : $__fneAIntegrer }}</span>@endif</div>
            @if(auth()->user()->aHabilitation('nouvelle_vente') && \App\Modules\Admin\Modeles\Passage::moduleActif(auth()->user()->entreprise) && Route::has('admin.passages.index'))
            {{-- Les passages en salon (30/11/2026, module sur mesure). --}}
            <a href="{{ route('admin.passages.index') }}" class="nav-item {{ request()->routeIs('admin.passages.index', 'admin.passages.voir') ? 'active' : '' }}">
                <i class="fas fa-chair"></i> Passages en cours
                @php $__nbPassages = \App\Modules\Admin\Modeles\Passage::where('entreprise_id', auth()->user()->entreprise_id)->where('statut', 'ouvert')->count(); @endphp
                @if($__nbPassages)<span style="margin-left:auto; background:#f59e0b; color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:700;">{{ $__nbPassages }}</span>@endif
            </a>
            <a href="{{ route('admin.passages.regler') }}" class="nav-item {{ request()->routeIs('admin.passages.regler') ? 'active' : '' }}">
                <i class="fas fa-hand-holding-dollar"></i> Régler un client
            </a>
            @endif
            @if(auth()->user()->aHabilitation('nouvelle_vente'))
            <a href="{{ route('admin.ventes.nouvelle') }}" data-visite="nouvelle-vente" class="nav-item {{ request()->routeIs('admin.ventes.nouvelle') ? 'active' : '' }}">
                <i class="fas fa-cash-register"></i> Nouvelle vente
            </a>
            @endif
            @if(auth()->user()->aHabilitation('factures_vente'))
            <a href="{{ route('admin.ventes.factures') }}" class="nav-item {{ request()->routeIs('admin.ventes.factures') && !request()->has('type') ? 'active' : '' }}">
                <i class="fas fa-file-invoice"></i> Factures vente
            </a>
            <a href="{{ route('admin.ventes.factures', ['type' => 'avoir']) }}" class="nav-item {{ request()->routeIs('admin.ventes.factures') && request('type') === 'avoir' ? 'active' : '' }}">
                <i class="fas fa-file-circle-minus" style="color:#e17055;"></i> Avoirs clients
            </a>
            <a href="{{ route('admin.ventes.portail_fne.index') }}" class="nav-item {{ request()->routeIs('admin.ventes.portail_fne.*') ? 'active' : '' }}">
                <i class="fas fa-file-import"></i> Factures FNE à intégrer
                {{-- Le décompte en rouge dès qu'une facture arrive (15/12/2026). --}}
                @if(($__fneAIntegrer ?? 0) > 0)<span class="nav-badge" title="{{ $__fneAIntegrer }} facture(s) reçue(s) à intégrer">{{ $__fneAIntegrer > 999 ? '999+' : $__fneAIntegrer }}</span>@endif
            </a>
            @if(\App\Modules\Admin\Modeles\Intervenant::moduleActif(auth()->user()->entreprise))
            {{-- Les prestataires (« Réalisé par »), module sur mesure (23/11/2026). --}}
            <a href="{{ route('admin.intervenants.index') }}" class="nav-item {{ request()->routeIs('admin.intervenants.*') ? 'active' : '' }}">
                <i class="fas fa-scissors"></i> Prestataires
            </a>
            @endif
            {{-- Les stickers certifient les factures : la demande vit avec elles.
                 DC-Knowing les achète pour l'entreprise (retest d'octobre 2026). --}}
            @endif
            @if(auth()->user()->aHabilitation('stickers_commande'))
            <a href="{{ route('admin.stickers.index') }}" class="nav-item {{ request()->routeIs('admin.stickers.*') ? 'active' : '' }}">
                <i class="fas fa-ticket"></i> Commander des stickers
            </a>
            @endif

            @if(in_array('b2b', $modulesActifs) && auth()->user()->aHabilitation('b2b_negociations'))
            <a href="{{ route('admin.b2b.negociations.fournisseur') }}" class="nav-item {{ request()->routeIs('admin.b2b.negociations.fournisseur*', 'admin.b2b.fournisseur.*') ? 'active' : '' }}">
                <i class="fas fa-handshake"></i> Demandes B2B reçues
                @php $__b2b = \App\Modules\Admin\Modeles\B2bNegotiation::nonLuesPour((int) auth()->user()->entreprise_id, 'fournisseur')->count(); @endphp
                @if($__b2b)<span title="Réponses ou commandes à voir" style="margin-left:auto; background:var(--marque-600, #2563eb); color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:700;">{{ $__b2b }}</span>@endif
            </a>
            @endif
            @endif

            <!-- 3. Achats -->
            @if(in_array('achats', $modulesActifs) && (auth()->user()->aHabilitation('nouvel_achat') || auth()->user()->aHabilitation('factures_achat') || auth()->user()->aHabilitation('historique_achats')))
            <div class="nav-section"><i class="fas fa-bag-shopping nav-section-icone" aria-hidden="true"></i><span>Achats</span></div>
            @if(auth()->user()->aHabilitation('nouvel_achat'))
            <a href="{{ route('admin.achats.nouveau') }}" class="nav-item {{ request()->routeIs('admin.achats.nouveau') ? 'active' : '' }}">
                <i class="fas fa-cart-plus"></i> Nouvel achat
            </a>
            @endif
            @if(auth()->user()->aHabilitation('factures_achat'))
            <a href="{{ route('admin.achats.factures') }}" class="nav-item {{ request()->routeIs('admin.achats.factures') && !request()->has('type') ? 'active' : '' }}">
                <i class="fas fa-file-invoice-dollar"></i> Factures achat
            </a>
            {{-- « Avoirs fournisseurs » a quitté le menu le 25/09/2026 : il
                 n'aurait jamais dû exister, un acheteur n'établit pas l'avoir
                 de son fournisseur.

                 « Factures reçues du portail » est partie du menu le
                 25/09/2026. Elle menait à la section « Factures achat DGI » de
                 l'écran ci-dessus, que ses propres onglets atteignent en un
                 clic : une entrée de menu pour un onglet d'une page déjà au
                 menu, c'est la même page deux fois. --}}
            @endif

            @if(in_array('b2b', $modulesActifs) && auth()->user()->aHabilitation('b2b_negociations'))
            <a href="{{ route('admin.b2b.negociations.client') }}" class="nav-item {{ request()->routeIs('admin.b2b.negociations.client*', 'admin.b2b.client.*') ? 'active' : '' }}">
                <i class="fas fa-comments-dollar"></i> Négociations B2B (Achats)
                @php $__b2b = \App\Modules\Admin\Modeles\B2bNegotiation::nonLuesPour((int) auth()->user()->entreprise_id, 'client')->count(); @endphp
                @if($__b2b)<span title="Réponses ou commandes à voir" style="margin-left:auto; background:var(--marque-600, #2563eb); color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:700;">{{ $__b2b }}</span>@endif
            </a>
            @endif
            @endif

            <!-- 7. Produits (catalogue) -->
            @if((in_array('ventes', $modulesActifs) || in_array('achats', $modulesActifs) || in_array('stock', $modulesActifs)) && auth()->user()->aHabilitation('catalogue_produits'))
            <div class="nav-section"><i class="fas fa-tags nav-section-icone" aria-hidden="true"></i><span>Produits</span></div>
            <a href="{{ route('admin.produits.index') }}" data-visite="catalogue" class="nav-item {{ request()->routeIs('admin.produits.index') ? 'active' : '' }}">
                <i class="fas fa-barcode"></i> Catalogue produits
            </a>
            @endif

            <!-- 8. Tiers (Clients & Fournisseurs) -->
            @if((in_array('ventes', $modulesActifs) || in_array('achats', $modulesActifs)) && (auth()->user()->aHabilitation('tiers_clients') || auth()->user()->aHabilitation('tiers_fournisseurs')))
            <div class="nav-section"><i class="fas fa-users nav-section-icone" aria-hidden="true"></i><span>Tiers</span></div>
            @if(auth()->user()->aHabilitation('tiers_clients'))
            <a href="{{ route('admin.clients.index') }}" data-visite="clients" class="nav-item {{ request()->routeIs('admin.clients.index') ? 'active' : '' }}">
                <i class="fas fa-users"></i> Clients
            </a>
            @endif
            @if(auth()->user()->aHabilitation('tiers_fournisseurs'))
            <a href="{{ route('admin.fournisseurs.index') }}" class="nav-item {{ request()->routeIs('admin.fournisseurs.index') ? 'active' : '' }}">
                <i class="fas fa-handshake"></i> Fournisseurs
            </a>
            @endif
            @endif

            <div class="nav-famille" aria-hidden="true">Opérations</div>

            <!-- 4. Stock -->
            @if(in_array('stock', $modulesActifs) && (auth()->user()->aHabilitation('stock_articles') || auth()->user()->aHabilitation('stock_mouvements')))
            <div class="nav-section"><i class="fas fa-boxes-stacked nav-section-icone" aria-hidden="true"></i><span>Stock</span></div>
            @if(auth()->user()->aHabilitation('stock_articles'))
            <a href="{{ route('admin.stock.index') }}" class="nav-item {{ request()->routeIs('admin.stock.index') ? 'active' : '' }}">
                <i class="fas fa-boxes-stacked"></i> Articles & stock
            </a>
            @endif
            @if(auth()->user()->aHabilitation('stock_mouvements'))
            <a href="{{ route('admin.stock.mouvements') }}" class="nav-item {{ request()->routeIs('admin.stock.mouvements') ? 'active' : '' }}">
                <i class="fas fa-arrows-up-down"></i> Mouvements
            </a>
            <a href="{{ route('admin.stock.propositions') }}" class="nav-item {{ request()->routeIs('admin.stock.propositions*') ? 'active' : '' }}">
                <i class="fas fa-right-left"></i> Proposition entrée/sortie
            </a>
            <a href="{{ route('admin.stock.inventaire') }}" class="nav-item {{ request()->routeIs('admin.stock.inventaire*') ? 'active' : '' }}">
                <i class="fas fa-clipboard-check"></i> Inventaire physique
            </a>
            @endif
            @if(auth()->user()->aHabilitation('stock_articles'))
            <a href="{{ route('admin.stock.entree') }}" class="nav-item {{ request()->routeIs('admin.stock.entree*') ? 'active' : '' }}">
                <i class="fas fa-dolly"></i> Entrée de stock
            </a>
            @endif
            @endif
            <!-- 5. Production -->
            {{-- Le menu gardait la production sur `catalogue_produits` et
                 `stock_articles`, alors que ses routes exigent
                 `production_recettes` et `production_ordres`. Les deux se
                 contredisaient : un employe a qui l'on accordait la production
                 ne voyait pas l'entree, et celui qui la voyait se faisait
                 refuser a la porte. --}}
            @if(in_array('production', $modulesActifs) && (auth()->user()->aHabilitation('production_recettes') || auth()->user()->aHabilitation('production_ordres')))
            <div class="nav-section"><i class="fas fa-industry nav-section-icone" aria-hidden="true"></i><span>Production</span></div>
            @if(auth()->user()->aHabilitation('production_recettes'))
            <a href="{{ route('admin.production.fiches_techniques.index') }}" class="nav-item {{ request()->routeIs('admin.production.fiches_techniques*') ? 'active' : '' }}">
                <i class="fas fa-flask"></i> Fiches techniques
            </a>
            @endif
            @if(auth()->user()->aHabilitation('production_ordres'))
            <a href="{{ route('admin.production.ordres.index') }}" class="nav-item {{ request()->routeIs('admin.production.ordres*') ? 'active' : '' }}">
                <i class="fas fa-industry"></i> Ordres de production
            </a>
            @endif
            @endif

            <!-- 6. Points de vente (Inclus Personnel & Habilitations) -->
            @if(in_array('points_de_vente', $modulesActifs) && (auth()->user()->aHabilitation('gestion_pdv') || auth()->user()->aHabilitation('gestion_personnel')))
            <div class="nav-section"><i class="fas fa-store nav-section-icone" aria-hidden="true"></i><span>Points de vente</span></div>
            @if(auth()->user()->aHabilitation('gestion_pdv'))
            <a href="{{ route('admin.pdv.index') }}" class="nav-item {{ request()->routeIs('admin.pdv.index') ? 'active' : '' }}">
                <i class="fas fa-store"></i> Points de vente
            </a>
            @endif
            @if(auth()->user()->aHabilitation('gestion_personnel'))
            <a href="{{ route('admin.personnel.index') }}" class="nav-item {{ request()->routeIs('admin.personnel.index') && !request('tab') ? 'active' : '' }}">
                <i class="fas fa-users-gear"></i> Personnels &amp; accès
            </a>
            @endif
            @if(auth()->user()->aHabilitation('gestion_personnel'))
            <a href="{{ route('admin.personnel.index') }}?tab=habilitations" class="nav-item {{ request()->routeIs('admin.personnel.index') && request('tab') === 'habilitations' ? 'active' : '' }}">
                <i class="fas fa-shield-halved"></i> Habilitations
            </a>
            @endif
            @endif

            <div class="nav-famille" aria-hidden="true">Finance &amp; FNE</div>

            <!-- 6. Comptabilité (Inclus Trésorerie) -->
            {{-- Le droit aux créances suffit à ouvrir la section (20/10/2026) :
                 des entreprises sans le module « comptabilité » en liste ne
                 voyaient pas la page, droit coché ou non. --}}
            @if((in_array('comptabilite', $modulesActifs) || auth()->user()->aHabilitation('comptabilite_creances')) && (auth()->user()->aHabilitation('tresorerie_encaissements') || auth()->user()->aHabilitation('tresorerie_decaissements') || auth()->user()->aHabilitation('tresorerie_journal') || auth()->user()->aHabilitation('tresorerie_codes_journaux') || auth()->user()->aHabilitation('comptabilite_globale') || auth()->user()->aHabilitation('comptabilite_creances') || auth()->user()->aHabilitation('comptabilite_plan_comptable')))
            {{-- Sans la comptabilité, il ne reste sous ce titre que les
                 encaissements, les décaissements et le solde : des écrans de
                 caisse. Les appeler « Comptabilité » promettrait des livres
                 qu'on ne tient pas. --}}
            <div class="nav-section"><i class="fas fa-wallet nav-section-icone" aria-hidden="true"></i><span>{{ $comptabiliteOuverte ? 'Comptabilité' : 'Trésorerie' }}</span></div>
            {{-- ANO-SF-02 (17/12/2026) : « Solde & journal » et « Moyens de
                 paiement » vivent sous `modules:comptabilite`. La section
                 s'ouvre aussi par le droit aux créances : sans le module, ces
                 deux liens menaient à un 403. Même règle que la route. --}}
            @php $__moduleComptabilite = \App\Modules\Authentification\Middleware\VerifierModulesActifs::ouvre(auth()->user(), 'comptabilite'); @endphp
            @if($__moduleComptabilite && auth()->user()->aHabilitation('tresorerie_journal'))
            <a href="{{ route('admin.tresorerie.journal') }}" class="nav-item {{ request()->routeIs('admin.tresorerie.journal') ? 'active' : '' }}">
                <i class="fas fa-wallet"></i> Solde &amp; journal
            </a>
            @endif

            {{-- Les moyens de paiement : la même table que les codes journaux,
                 vue sans sa colonne de compte. C'est la porte qui reste quand
                 la comptabilité est fermée — sans elle, le lot 39 avait fermé
                 le seul écran où une entreprise pouvait déclarer sa banque ou
                 son mobile money.

                 Quand la comptabilité est ouverte, les codes journaux disent la
                 même chose en plus complet : deux entrées pour une seule liste
                 inviteraient à les comparer, et elles ne peuvent que
                 concorder. --}}
            @if($__moduleComptabilite && !$comptabiliteOuverte && auth()->user()->aHabilitation('tresorerie_codes_journaux'))
            <a href="{{ route('admin.tresorerie.moyens_paiement') }}" class="nav-item {{ request()->routeIs('admin.tresorerie.moyens_paiement') ? 'active' : '' }}">
                <i class="fas fa-credit-card"></i> Moyens de paiement
            </a>
            @endif

            {{-- Créances & règlements : par défaut, avec ou sans comptabilité
                 (20/10/2026). --}}
            @if(auth()->user()->aHabilitation('comptabilite_creances'))
            <a href="{{ route('admin.comptabilite.creances') }}" class="nav-item {{ request()->routeIs('admin.comptabilite.creances') ? 'active' : '' }}">
                <i class="fas fa-scale-balanced"></i> Créances &amp; règlements
            </a>
            @endif

            {{-- ── À partir d'ici, la comptabilité proprement dite ──────────
                 « Solde & journal » reste ouvert à tous : lire ce qu'on a en
                 caisse ne demande pas de tenir de livres.

                 Encaissements et décaissements ont rejoint le masquage le
                 02/10/2026, à la demande du propriétaire : ce sont des écrans
                 de règlement rattachés aux livres, et non la caisse du
                 quotidien — celle-ci passe par la vente et son mode de
                 paiement.

                 Le menu dit ce qu'on propose ; c'est le middleware
                 `comptabilite` qui dit ce qu'on autorise. --}}
            @if($__moduleComptabilite && $comptabiliteOuverte)
            {{-- Encaissements : réservé au superadministrateur --}}
            @if((auth()->user()->estSuperAdmin() || $entreprise?->encaissementsAccordes()) && auth()->user()->aHabilitation('tresorerie_encaissements'))
            <a href="{{ route('admin.tresorerie.encaissements') }}" class="nav-item {{ request()->routeIs('admin.tresorerie.encaissements') ? 'active' : '' }}">
                <i class="fas fa-arrow-down" style="color:#10b981;"></i> Encaissements
            </a>
            @endif

            {{-- Décaissements : réservé au superadministrateur --}}
            @if((auth()->user()->estSuperAdmin() || $entreprise?->decaissementsAccordes()) && auth()->user()->aHabilitation('tresorerie_decaissements'))
            <a href="{{ route('admin.tresorerie.decaissements') }}" class="nav-item {{ request()->routeIs('admin.tresorerie.decaissements') ? 'active' : '' }}">
                <i class="fas fa-arrow-up" style="color:#ef4444;"></i> Décaissements
            </a>
            @endif

            {{-- Codes Journaux : ouvert par défaut si la comptabilité est cochée --}}
            @if(auth()->user()->aHabilitation('tresorerie_codes_journaux'))
            <a href="{{ route('admin.tresorerie.codes_journaux') }}" class="nav-item {{ request()->routeIs('admin.tresorerie.codes_journaux') ? 'active' : '' }}">
                <i class="fas fa-book"></i> Codes Journaux
            </a>
            @endif

            {{-- Opération & écriture globale : réservé au superadministrateur --}}
            @if((auth()->user()->estSuperAdmin() || $entreprise?->ecritureGlobaleAccordee()) && auth()->user()->aHabilitation('comptabilite_globale'))
            <a href="{{ route('admin.comptabilite.globale') }}" class="nav-item {{ request()->routeIs('admin.comptabilite.globale') ? 'active' : '' }}">
                <i class="fas fa-list-check"></i> Opération &amp; écriture globale
            </a>
            @endif


            {{-- Plan Comptable & Configuration des comptes : ouverts par défaut si la comptabilité est cochée --}}
            @if(auth()->user()->aHabilitation('comptabilite_plan_comptable'))
            <a href="{{ route('admin.comptabilite.plan_comptable') }}" class="nav-item {{ request()->routeIs('admin.comptabilite.plan_comptable') ? 'active' : '' }}">
                <i class="fas fa-book-open"></i> Plan Comptable
            </a>
            <a href="{{ route('admin.comptabilite.configuration') }}" class="nav-item {{ request()->routeIs('admin.comptabilite.configuration*') ? 'active' : '' }}">
                <i class="fas fa-sitemap"></i> Configuration des comptes
            </a>
            @endif

            {{-- Balance de contrôle : réservée au superadministrateur --}}
            @if(auth()->user()->estSuperAdmin() || $entreprise?->balanceAccordee())
            <a href="{{ route('admin.comptabilite.balance') }}" class="nav-item {{ request()->routeIs('admin.comptabilite.balance') ? 'active' : '' }}">
                <i class="fas fa-scale-balanced"></i> Balance de contrôle
            </a>
            @endif

            {{-- Grand livre : réservé au superadministrateur --}}
            @if(auth()->user()->estSuperAdmin() || $entreprise?->grandLivreAccorde())
            <a href="{{ route('admin.comptabilite.grand_livre') }}" class="nav-item {{ request()->routeIs('admin.comptabilite.grand_livre') ? 'active' : '' }}">
                <i class="fas fa-book-open"></i> Grand livre
            </a>
            @endif

            {{-- Lettrage : réservé au superadministrateur --}}
            @if(auth()->user()->estSuperAdmin() || $entreprise?->lettrageAccorde())
            <a href="{{ route('admin.comptabilite.lettrage') }}" class="nav-item {{ request()->routeIs('admin.comptabilite.lettrage') ? 'active' : '' }}">
                <i class="fas fa-link"></i> Lettrage
            </a>
            @endif
            @endif
            {{-- « Résultat par site » a quitté ce menu le 02/10/2026 pour la
                 section Rapports. Comparer ce que rapporte chaque magasin est
                 une question d'exploitation, pas de tenue de livres : l'écran
                 doit rester quand la comptabilité est masquée. --}}
            {{-- « Libellés d'écriture » a quitté ce menu le 25/09/2026. Ce
                 n'est pas un écran de comptabilité mais un réglage : il se
                 pose une fois et ne se consulte plus. Il vit désormais dans
                 les paramètres de l'entreprise, avec les autres. --}}
            @endif

            <!-- Fiscalité & DGI (Module FNE) -->
            @if(in_array('comptabilite', $modulesActifs) && auth()->user()->aHabilitation('fne_gestion'))
            <div class="nav-section"><i class="fas fa-receipt nav-section-icone" aria-hidden="true"></i><span>FNE DGI</span></div>
            <a href="{{ route('admin.fne.gestion') }}" data-visite="fne" class="nav-item {{ request()->routeIs('admin.fne.gestion') ? 'active' : '' }}">
                <i class="fas fa-calculator"></i> Gestion FNE
            </a>
            <a href="{{ route('admin.fne.situation') }}" class="nav-item {{ request()->routeIs('admin.fne.situation') ? 'active' : '' }}">
                <i class="fas fa-chart-line"></i> Situation Générale
            </a>
            <a href="{{ route('admin.fne.factures') }}" class="nav-item {{ request()->routeIs('admin.fne.factures') ? 'active' : '' }}">
                <i class="fas fa-receipt"></i> Factures &amp; Reçus émis/reçus
            </a>
            {{-- « Factures reçues du portail » a quitté ce menu le 25/09/2026 :
                 il menait à la section « Factures achat DGI » de l'écran des
                 factures d'achat, que le menu Achats porte déjà. Deux entrées
                 pour une même liste.

                 « Gestion des stickers » aussi : l'écran « Gestion FNE » porte
                 le solde, la provision et les alertes. Un second écran pour les
                 mêmes chiffres invite à les comparer, et ils ne peuvent que
                 concorder. --}}
            {{-- « Pièces refusées » a quitté ce menu : ce n'est pas un écran
                 qu'on visite, c'est une alerte qu'on traite quand elle survient.
                 Elle vit dans les paramètres de l'entreprise, avec la
                 configuration DGI dont elle relève. --}}
            @endif

            <div class="nav-famille" aria-hidden="true">Entreprise</div>

            <!-- 10. Paramètres entreprise (admin uniquement) -->
            @if(auth()->user()->role === 'admin')
            <div class="nav-section"><i class="fas fa-building nav-section-icone" aria-hidden="true"></i><span>Entreprise</span></div>
            <a href="{{ route('admin.entreprise.parametres') }}" data-visite="parametres" class="nav-item {{ request()->routeIs('admin.entreprise.parametres') ? 'active' : '' }}">
                <i class="fas fa-gear"></i> Paramètres &amp; logos
            </a>
            @endif

        @endif
    </nav>

    {{-- ── Le dépliage des sections ──────────────────────────────────────
         Le script est ici, juste après le menu, et non dans un écouteur
         `DOMContentLoaded` : la barre est déjà lue par le navigateur à cet
         endroit, et replier avant le premier affichage évite de montrer la
         liste entière puis de la voir se refermer sous les yeux.

         Le groupement se fait à l'exécution plutôt que dans le gabarit : le
         menu est bâti d'une vingtaine de blocs conditionnels imbriqués, et
         y ouvrir une balise dans une condition pour la refermer dans une
         autre casserait au premier module retiré. Lu à l'exécution, un titre
         dont toutes les entrées ont été retirées par les habilitations se
         reconnaît aussi tout seul. --}}
    <script>
    (function () {
        'use strict';

        var menu = document.querySelector('.sidebar-nav');
        if (!menu || !menu.children.length) { return; }

        var cle = 'selflow.menu.' + (menu.dataset.menu || 'admin');

        // Un navigateur en navigation privée, ou dont les données de site
        // sont bloquées, fait lever `localStorage`. Le menu doit alors
        // fonctionner sans mémoire, et non refuser de s'ouvrir.
        function lireLaMemoire() {
            try {
                var brut = window.localStorage.getItem(cle);
                var lu = brut ? JSON.parse(brut) : null;
                return (lu && typeof lu === 'object') ? lu : {};
            } catch (e) { return {}; }
        }
        function ecrireLaMemoire(etat) {
            try { window.localStorage.setItem(cle, JSON.stringify(etat)); } catch (e) {}
        }

        var memoire = lireLaMemoire();

        // Les entrées suivent leur titre à plat. On prend une copie de la
        // liste avant de déplacer quoi que ce soit : les titres, eux, ne
        // bougent pas, et restent donc retrouvables pendant le parcours.
        var noeuds = Array.prototype.slice.call(menu.children);
        var sections = [];

        noeuds.forEach(function (noeud, rang) {
            if (!noeud.classList || !noeud.classList.contains('nav-section')) { return; }

            var groupe = document.createElement('div');
            groupe.className = 'nav-groupe';
            groupe.id = 'nav-groupe-' + rang;

            var suivant = noeud.nextElementSibling;
            while (suivant && !(suivant.classList && (suivant.classList.contains('nav-section') || suivant.classList.contains('nav-famille')))) {
                var apres = suivant.nextElementSibling;
                groupe.appendChild(suivant);
                suivant = apres;
            }
            menu.insertBefore(groupe, noeud.nextSibling);

            // Le titre seul, sans la pastille d'un décompte : la mémoire des
            // sections ouvertes ne doit pas changer avec le nombre affiché.
            var libelle = noeud.querySelector('span');
            var titre = ((libelle ? libelle.textContent : noeud.textContent) || '').trim();
            var porteLActif = !!groupe.querySelector('.nav-item.active');

            if (!groupe.children.length) {
                noeud.classList.add('nav-section-vide');
                return;
            }

            noeud.setAttribute('role', 'button');
            noeud.setAttribute('tabindex', '0');
            noeud.setAttribute('aria-controls', groupe.id);
            noeud.insertAdjacentHTML('beforeend',
                '<i class="fas fa-chevron-right nav-chevron" aria-hidden="true"></i>');

            if (porteLActif) { noeud.classList.add('contient-actif'); }

            // La section de l'écran courant s'ouvre quoi qu'en dise la
            // mémoire : sans quoi on arrive sur une page sans voir d'où
            // elle vient.
            var ouverte = porteLActif || memoire[titre] === true;
            noeud.setAttribute('aria-expanded', ouverte ? 'true' : 'false');

            sections.push({ titre: titre, entete: noeud });
        });

        function basculer(section) {
            var ouverte = section.entete.getAttribute('aria-expanded') === 'true';
            section.entete.setAttribute('aria-expanded', ouverte ? 'false' : 'true');
            memoire[section.titre] = !ouverte;
            ecrireLaMemoire(memoire);
        }

        sections.forEach(function (section) {
            section.entete.addEventListener('click', function () { basculer(section); });
            section.entete.addEventListener('keydown', function (evenement) {
                if (evenement.key === 'Enter' || evenement.key === ' ' || evenement.key === 'Spacebar') {
                    evenement.preventDefault();
                    basculer(section);
                }
            });
        });

        // Une famille dont aucune section ne reste visible (modules ou
        // habilitations retirés) ne garde pas son titre seul.
        Array.prototype.forEach.call(menu.querySelectorAll('.nav-famille'), function (famille) {
            var suivant = famille.nextElementSibling, visible = false;
            while (suivant && !suivant.classList.contains('nav-famille')) {
                if (suivant.classList.contains('nav-section') && !suivant.classList.contains('nav-section-vide')) { visible = true; }
                suivant = suivant.nextElementSibling;
            }
            if (!visible) { famille.classList.add('nav-famille-vide'); }
        });

        // Posée en dernier : tant qu'elle manque, la feuille de style laisse
        // tout visible. Un script interrompu en chemin rend donc le menu
        // d'avant, et non un menu à moitié replié.
        menu.classList.add('js-nav');
    })();
    </script>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="avatar">{{ strtoupper(substr(auth()->user()->nom, 0, 1)) }}</div>
            <div class="user-info">
                <div class="name">{{ auth()->user()->nom }}</div>
                <div class="role">{{ auth()->user()->role }}</div>
            </div>
            <form method="POST" action="{{ route('deconnexion') }}">
                @csrf
                <button type="submit" class="logout-btn" title="Se déconnecter">
                    <i class="fas fa-right-from-bracket"></i>
                </button>
            </form>
        </div>
    </div>
</aside>

<!-- ────────────────── TOPBAR ────────────────── -->
<header class="topbar">
    <button class="toggle-sidebar-btn" id="toggleSidebar" aria-label="Menu principal">
        <i class="fas fa-bars"></i>
    </button>
    <div class="topbar-title">
        @yield('topbar_titre', 'Tableau de bord')
        <span>/ {{ auth()->user()->entreprise->nom ?? 'Selflow' }} · {{ session('apercu_pdv_nom') ?? session('point_de_vente_actif_nom') ?? (auth()->user()->estSuperAdmin() ? 'Siège' : 'aucun point de vente actif') }}</span>
    </div>

    <div style="display:flex; align-items:center; gap:16px;">
        <div class="topbar-clock" id="horloge">--:--:--</div>

        @php
            $__notificationsFne = auth()->user()->notifications()->latest()->limit(6)->get();
            $__notificationsFneNonLues = auth()->user()->unreadNotifications()->count();
        @endphp
        <details style="position:relative;" id="panneau-notifications">
            <summary style="list-style:none;cursor:pointer;display:flex;align-items:center;gap:6px;padding:8px 10px;border:1px solid var(--border);border-radius:9px;background:#fff;color:var(--text-2);">
                <i class="fas fa-bell"></i>
                @if($__notificationsFneNonLues > 0)
                    <span style="background:#dc2626;color:#fff;border-radius:20px;padding:1px 6px;font-size:10px;font-weight:800;">{{ $__notificationsFneNonLues }}</span>
                @endif
            </summary>
            <div style="position:absolute;right:0;top:calc(100% + 9px);width:min(380px,88vw);max-height:430px;overflow:auto;padding:12px;background:#fff;border:1px solid var(--border);border-radius:12px;box-shadow:0 12px 32px rgba(15,23,42,.16);z-index:1200;">
                {{-- 23/11/2026 : tout marquer comme lu, et fermer. --}}
                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin:2px 4px 10px;">
                    <span style="font-weight:800;color:var(--text);">Notifications</span>
                    <span style="display:flex;align-items:center;gap:6px;">
                        @if($__notificationsFneNonLues > 0)
                            <form method="POST" action="{{ route('notifications.tout_lire') }}" style="margin:0;">
                                @csrf
                                <button type="submit" style="border:1px solid var(--border);background:#fff;color:var(--primary);font-size:11px;font-weight:700;cursor:pointer;border-radius:7px;padding:4px 8px;"><i class="fas fa-check-double"></i> Tout marquer comme lu</button>
                            </form>
                        @endif
                        <button type="button" aria-label="Fermer" onclick="this.closest('details').removeAttribute('open')" style="border:0;background:none;color:var(--text-3);font-size:16px;cursor:pointer;padding:2px 6px;">✕</button>
                    </span>
                </div>
                @forelse($__notificationsFne as $__notification)
                    @php $__donneesNotification = $__notification->data ?? []; @endphp
                    <div style="padding:10px;margin-bottom:7px;border:1px solid var(--border);border-radius:9px;background:{{ $__notification->read_at ? '#fff' : '#eff6ff' }};">
                        <div style="font-size:12px;font-weight:800;color:var(--text);">{{ $__donneesNotification['titre'] ?? 'Information' }}</div>
                        <div style="font-size:11px;color:var(--text-2);margin-top:3px;">{{ $__donneesNotification['entreprise'] ?? '' }} · {{ $__donneesNotification['type_recuperation'] ?? '' }}</div>
                        <div style="font-size:11px;color:var(--text-2);margin-top:5px;">
                            {{ (int)($__donneesNotification['documents'] ?? 0) }} document(s) ·
                            {{ (int)($__donneesNotification['importes'] ?? 0) }} nouveau(x) ·
                            {{ (int)($__donneesNotification['inchanges'] ?? 0) }} mis à jour ·
                            {{ (int)($__donneesNotification['erreurs'] ?? 0) }} erreur(s)
                        </div>
                        @if(isset($__donneesNotification['avoirs_clients']) || isset($__donneesNotification['avoirs_fournisseurs']))
                            <div style="font-size:11px;color:var(--text-2);margin-top:4px;">
                                Avoirs clients : {{ (int)($__donneesNotification['avoirs_clients'] ?? 0) }} ·
                                Avoirs fournisseurs : {{ (int)($__donneesNotification['avoirs_fournisseurs'] ?? 0) }}
                            </div>
                        @endif
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:6px;">
                            <span style="font-size:10px;color:var(--text-3);">{{ $__notification->created_at?->format('d/m/Y à H:i') }}</span>
                            @if(!$__notification->read_at)
                                <form method="POST" action="{{ route('notifications.lire', $__notification->id) }}" style="margin:0;">
                                    @csrf
                                    <button type="submit" style="border:0;background:none;color:var(--primary);font-size:10px;font-weight:700;cursor:pointer;">Marquer lue</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div style="font-size:12px;color:var(--text-3);padding:10px;">Aucune notification pour le moment.</div>
                @endforelse
            </div>
        </details>
        <script>
        // Un clic à côté, ou la touche Échap, referme le panneau (23/11/2026).
        (function () {
            var panneau = document.getElementById('panneau-notifications');
            if (!panneau) return;
            document.addEventListener('click', function (e) { if (panneau.open && !panneau.contains(e.target)) panneau.removeAttribute('open'); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') panneau.removeAttribute('open'); });
        })();
        </script>

        @php
            $__utilisateurAlerteAbonnement = auth()->user();
            $__entrepriseAlerteAbonnement = $__utilisateurAlerteAbonnement?->entreprise;
            $__joursAlerteAbonnement = null;
            if ($__entrepriseAlerteAbonnement
                && in_array($__utilisateurAlerteAbonnement->role, ['admin', 'caissier'], true)
                && in_array($__entrepriseAlerteAbonnement->plan_abonnement, ['SOLO', 'BUSINESS', 'PREMIUM', 'SUR_MESURE'], true)
                && $__entrepriseAlerteAbonnement->abonnement_expire_le) {
                $__joursAlerteAbonnement = \App\Modules\Admin\Regles\Abonnements::joursRestants($__entrepriseAlerteAbonnement);
            }
        @endphp
        @if($__joursAlerteAbonnement !== null && $__joursAlerteAbonnement >= 1 && $__joursAlerteAbonnement <= 10)
            <details style="position:relative;">
                <summary style="list-style:none;display:flex;align-items:center;gap:7px;padding:8px 11px;border:1px solid #fbbf24;background:#fffbeb;color:#92400e;border-radius:10px;cursor:pointer;font-size:12px;font-weight:700;">
                    <i class="fas fa-bell"></i>
                    <span>Abonnement · {{ $__joursAlerteAbonnement }} j</span>
                    <i class="fas fa-chevron-down" style="font-size:9px;"></i>
                </summary>
                <div style="position:absolute;right:0;top:calc(100% + 9px);width:min(340px,85vw);padding:16px;background:#fff;border:1px solid #fcd34d;border-radius:12px;box-shadow:0 12px 32px rgba(15,23,42,.16);z-index:1100;">
                    <div style="font-weight:800;color:#92400e;margin-bottom:7px;"><i class="fas fa-hourglass-half"></i> Votre abonnement arrive à échéance</div>
                    <p style="font-size:13px;line-height:1.6;color:#475569;">
                        Votre abonnement prendra fin le <strong>{{ $__entrepriseAlerteAbonnement->abonnement_expire_le->format('d/m/Y') }}</strong>.
                        Réabonnez-vous pour profiter de votre service sans interruption.
                    </p>
                    <a href="{{ route('admin.abonnement.choisir') }}" class="btn btn-primary btn-sm" style="display:inline-flex;margin-top:12px;">Réabonnez-vous</a>
                </div>
            </details>
        @endif

        {{-- Bouton Profil et Menu Déroulant (Images 2 et 3) --}}
        <div class="user-dropdown" style="position:relative; display:inline-block;">
            <button class="user-dropdown-btn" onclick="toggleUserDropdown()" style="display:flex; align-items:center; gap:8px; background:#ffffff; border:1px solid var(--border); border-radius:30px; padding:4px 14px 4px 4px; cursor:pointer; font-family:inherit; transition: all 0.15s; outline:none;">
                <img src="{{ auth()->user()->avatar_url }}" alt="" onerror="this.onerror=null; this.src='{{ auth()->user()->avatar_repli }}';" style="width:30px; height:30px; border-radius:50%; object-fit:cover; border:1px solid var(--border);">
                <span style="font-size:12.5px; font-weight:600; color:var(--primary); max-width:120px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                    {{ auth()->user()->prenom }} {{ auth()->user()->nom }}
                </span>
                <i class="fas fa-chevron-down" style="font-size:9px; color:var(--text-3);"></i>
            </button>
            
            <div class="user-dropdown-menu" id="userDropdownMenu" style="display:none; position:absolute; right:0; top:calc(100% + 8px); width:230px; background:#ffffff; border:1px solid var(--border); border-radius:12px; box-shadow:0 10px 25px rgba(0,0,0,0.08); z-index:1000; padding:6px 0;">
                <div style="padding:10px 14px; border-bottom:1px solid var(--border); display:flex; align-items:center; gap:10px;">
                    <img src="{{ auth()->user()->avatar_url }}" alt="" onerror="this.onerror=null; this.src='{{ auth()->user()->avatar_repli }}';" style="width:36px; height:36px; border-radius:50%; object-fit:cover; border:1px solid var(--border);">
                    <div style="overflow:hidden;">
                        <div style="font-weight:700; font-size:12.5px; color:var(--text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ auth()->user()->prenom }} {{ auth()->user()->nom }}</div>
                        <div style="font-size:11px; font-weight:600; color:var(--text-2); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; text-transform:capitalize;">
                            {{ auth()->user()->fonction ?: str_replace('_', ' ', auth()->user()->role) }}
                        </div>
                    </div>
                </div>
                {{-- Ces trois liens mènent à des écrans réservés aux
                     administrateurs (`role:admin`) : un caissier n'y trouvait
                     qu'« Accès refusé ». « Facturation » ouvrait d'ailleurs la
                     même page que « Paramètres ». --}}
                @php
                    $espaceAdmin = in_array(auth()->user()->role, array_merge(['admin', 'superadmin'], \App\Modules\Authentification\Modeles\Utilisateur::ROLES_DELEGUES), true);
                @endphp
                @if($espaceAdmin && \App\Modules\Authentification\Regles\Habilitations::ouvre(auth()->user(), 'admin.mon_profil'))
                <a href="{{ route('admin.mon_profil') }}" style="display:flex; align-items:center; gap:8px; padding:8px 14px; font-size:12.5px; color:var(--text); text-decoration:none; transition:background 0.15s;" onmouseover="this.style.background='#F1F5F9'" onmouseout="this.style.background='none'">
                    <i class="far fa-user" style="width:14px; color:var(--text-2);"></i> Mon profil
                </a>
                @endif
                @if($espaceAdmin && \App\Modules\Authentification\Regles\Habilitations::ouvre(auth()->user(), 'admin.entreprise.parametres'))
                <a href="{{ route('admin.entreprise.parametres') }}" style="display:flex; align-items:center; gap:8px; padding:8px 14px; font-size:12.5px; color:var(--text); text-decoration:none; transition:background 0.15s;" onmouseover="this.style.background='#F1F5F9'" onmouseout="this.style.background='none'">
                    <i class="fas fa-gear" style="width:14px; color:var(--text-2);"></i> Paramètres
                </a>
                @endif
                {{-- Changer d'entreprise : groupes activés par le superadmin (23/11/2026). --}}
                @php
                    $__autres = \App\Modules\Admin\Modeles\GroupeEntreprises::entreprisesAccessibles(auth()->user())
                        ->where('id', '!=', auth()->user()->entreprise_id);
                @endphp
                @if(empty($__espaceHabille) && !(isset($espaceSurMesure) && $espaceSurMesure) && $__autres->isNotEmpty() && \Illuminate\Support\Facades\Route::has('admin.entreprise.changer'))
                    <div style="padding:6px 14px 2px; font-size:11px; font-weight:700; color:var(--text-3); text-transform:uppercase; letter-spacing:.4px;">Changer d'entreprise</div>
                    @foreach($__autres as $__e)
                        <form method="POST" action="{{ route('admin.entreprise.changer', $__e) }}" style="margin:0;">
                            @csrf
                            <button type="submit" style="width:100%; display:flex; align-items:center; gap:8px; padding:7px 14px; font-size:12.5px; color:var(--text); border:none; background:none; cursor:pointer; text-align:left; font-family:inherit;" onmouseover="this.style.background='#F1F5F9'" onmouseout="this.style.background='none'">
                                <i class="fas fa-building" style="width:14px; color:var(--text-2);"></i> {{ $__e->nom }}
                            </button>
                        </form>
                    @endforeach
                    <div style="border-top:1px solid var(--border); margin:4px 0;"></div>
                @endif
                <a href="{{ route('vitrine.guide') }}" target="_blank" rel="noopener" style="display:flex; align-items:center; gap:8px; padding:8px 14px; font-size:12.5px; color:var(--text); text-decoration:none;" onmouseover="this.style.background='#F1F5F9'" onmouseout="this.style.background='none'">
                    <i class="fas fa-book-open" style="width:14px; color:var(--text-2);"></i> Guide d'utilisation
                </a>
                {{-- Revoir la visite guidée : un formulaire, pas un script, pour
                     qu'elle se relance même quand le JavaScript a échoué. --}}
                <form method="POST" action="{{ route('admin.visite.rejouer') }}" style="margin:0;">
                    @csrf
                    <button type="submit" style="width:100%; display:flex; align-items:center; gap:8px; padding:8px 14px; font-size:12.5px; color:var(--text); border:none; background:none; cursor:pointer; text-align:left; font-family:inherit; transition:background 0.15s;" onmouseover="this.style.background='#F1F5F9'" onmouseout="this.style.background='none'">
                        <i class="far fa-circle-question" style="width:14px; color:var(--text-2);"></i> Revoir la visite guidée
                    </button>
                </form>
                <div style="border-top:1px solid var(--border); margin:4px 0;"></div>
                <form method="POST" action="{{ route('deconnexion') }}" id="formDeconnexionDropdown" style="margin:0;">
                    @csrf
                    <button type="submit" style="width:100%; display:flex; align-items:center; gap:8px; padding:8px 14px; font-size:12.5px; color:var(--danger); border:none; background:none; cursor:pointer; text-align:left; font-family:inherit; transition:background 0.15s;" onmouseover="this.style.background='#FEF2F2'" onmouseout="this.style.background='none'">
                        <i class="fas fa-right-from-bracket" style="width:14px;"></i> Se déconnecter
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>

<!-- ────────────────── CONTENU PRINCIPAL ────────────────── -->
<div class="main-wrap">
    <main class="main-content">
        {{-- Choisir son point de vente (20/10/2026) : plusieurs sites et aucun
             actif, les saisies ne sauraient où aller. On ne bloque rien — on
             demande. Un seul site est activé d'office (`ImposerLeSiteDeTravail`). --}}
        @if(!session('point_de_vente_actif_id') && auth()->user()->entreprise_id && !auth()->user()->estSuperAdmin()
            && !auth()->user()->estAffecteAUnSite() && !request()->routeIs('superadmin.*', 'admin.pdv.*', 'admin.souscription.*'))
            @php $__sitesAChoisir = \App\Modules\Admin\Modeles\PointDeVente::where('entreprise_id', auth()->user()->entreprise_id)->orderBy('nom')->get(); @endphp
            @if($__sitesAChoisir->count() > 1)
            <div id="choix-du-site" role="dialog" aria-modal="true" aria-labelledby="choix-du-site-titre"
                 style="position:fixed; inset:0; background:rgba(15,23,42,.55); z-index:10040; display:flex; align-items:center; justify-content:center; padding:16px;">
                <div style="background:var(--bg2, #fff); border-radius:14px; width:min(520px, 100%); max-height:90vh; overflow:auto; padding:22px 24px; box-shadow:0 20px 50px rgba(0,0,0,.3);">
                    <h3 id="choix-du-site-titre" style="font-size:17px; font-weight:800; margin-bottom:6px;"><i class="fas fa-store" style="color:var(--primary);"></i> Sélectionnez un point de vente</h3>
                    <p style="font-size:13px; color:var(--text-2); margin-bottom:14px;">Vos ventes, achats, entrées de stock et articles seront enregistrés sur le point de vente choisi. Vous pourrez en changer à tout moment depuis la barre latérale.</p>
                    <div style="display:flex; flex-direction:column; gap:8px;">
                        @foreach($__sitesAChoisir as $__s)
                        <form method="POST" action="{{ route('admin.pdv.activer', $__s) }}" style="margin:0;">
                            @csrf
                            <button type="submit" class="btn btn-outline" style="width:100%; justify-content:space-between; display:flex; align-items:center; text-align:left;">
                                <span><strong>{{ $__s->nom }}</strong> <span style="color:var(--text-3); font-size:12px;">{{ trim(($__s->commune ?? '') . ', ' . ($__s->ville ?? ''), ', ') }}</span></span>
                                <i class="fas fa-arrow-right"></i>
                            </button>
                        </form>
                        @endforeach
                    </div>
                    <div style="text-align:right; margin-top:12px;">
                        <button type="button" class="btn btn-sm" style="background:none; border:none; color:var(--text-3);" onclick="document.getElementById('choix-du-site').remove(); try { sessionStorage.setItem('selflow_choix_site_reporte', '1'); } catch (e) {}">Plus tard</button>
                    </div>
                </div>
            </div>
            <script>try { if (sessionStorage.getItem('selflow_choix_site_reporte') === '1' && !/\/(nouvelle|nouvel|creer|entree|consignations)/.test(location.pathname)) { document.getElementById('choix-du-site')?.remove(); } } catch (e) {}</script>
            @endif
        @endif

        {{-- Assistance (19/10/2026) : le superadministrateur travaille dans
             l'espace d'un client. Le bandeau ne se cache pas. --}}
        @if(is_array(session('incarnation')))
        <div id="bandeau-assistance" style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; background:#7c3aed; color:#fff; border-radius:10px; padding:10px 16px; margin-bottom:14px; font-size:13px;">
            <span><i class="fas fa-user-secret"></i>
                Assistance — vous êtes dans l'espace de <strong>{{ session('incarnation.entreprise') }}</strong>
                en tant que <strong>{{ session('incarnation.utilisateur') }}</strong>. Vos actions sont tracées à votre nom.</span>
            <form method="POST" action="{{ route('assistance.quitter') }}" style="margin:0;">
                @csrf
                <button type="submit" class="btn btn-sm" style="background:#fff; color:#5b21b6; border:none; font-weight:700;"><i class="fas fa-arrow-right-from-bracket"></i> Revenir au superadmin</button>
            </form>
        </div>
        @endif

        {{-- Les messages flash apparaissent en toast — un pop-up en surimpression,
             coin haut-droit —, non plus en bandeau : un bandeau en haut d'un écran
             chargé passe inaperçu. La collecte est ici, l'affichage en fin de page.
             Le message est posé par `textContent` côté JS, jamais interprété comme
             du HTML. --}}
        @php
            $__flashs = [];
            foreach ([
                'succes'        => 'Succès',
                'avertissement' => 'Attention',
                'erreur'        => 'Erreur',
                // Treize contrôleurs posent `error` (dont les refus de la
                // vente : stock insuffisant, lot périmé) : la page se
                // rechargeait sans rien dire. Lu ici comme une erreur.
                'error'         => 'Erreur',
                'info'          => 'Information',
            ] as $__cle => $__titre) {
                if (session()->has($__cle)) {
                    $__f = ['type' => $__cle === 'error' ? 'erreur' : $__cle, 'titre' => $__titre, 'message' => (string) session($__cle)];

                    // Durée d'affichage choisie par le contrôleur, en
                    // millisecondes (« {cle}_duree ») : la facture enregistrée
                    // s'annonce trois secondes, puis laisse la place.
                    if (is_numeric(session($__cle . '_duree'))) {
                        $__f['duree'] = (int) session($__cle . '_duree');
                    }

                    // Une ou plusieurs actions facultatives — des boutons qui
                    // mènent où agir —, posées par le contrôleur sous
                    // « {cle}_action ». On accepte une action seule ou une liste.
                    $__brut = session($__cle . '_action');
                    if (is_array($__brut) && $__brut !== []) {
                        $__liste = array_key_exists('url', $__brut) ? [$__brut] : $__brut;
                        $__actions = [];
                        foreach ($__liste as $__a) {
                            if (is_array($__a) && !empty($__a['url']) && !empty($__a['label'])) {
                                $__actions[] = [
                                    'url'          => (string) $__a['url'],
                                    'label'        => (string) $__a['label'],
                                    'nom'          => (string) ($__a['nom'] ?? ''),
                                    'action_label' => (string) ($__a['action_label'] ?? ''),
                                    'method'       => strtolower((string) ($__a['method'] ?? 'get')),
                                ];
                            }
                        }
                        if ($__actions !== []) {
                            $__f['actions'] = $__actions;
                        }
                    }

                    $__flashs[] = $__f;
                }
            }
            if ($errors->any()) {
                $__flashs[] = ['type' => 'erreur', 'titre' => 'Erreur', 'message' => implode(' ', $errors->all())];
            }
        @endphp
        @if($__flashs)
        <script>window.__flashs = (window.__flashs || []).concat(@json($__flashs));</script>
        @endif
        {{-- Le panier de la caisse vit dans le navigateur : sans ceci, la vente
             enregistrée revenait au panier de la vente suivante. --}}
        @if(session('vente_enregistree'))
        <script>try { localStorage.removeItem('selflow_vente_panier'); } catch (e) {}</script>
        @endif

        {{-- La pièce qu'on vient d'établir, affichée aussitôt et prête à
             imprimer (retour du 18/10/2026) — y compris pour qui n'a pas
             l'écran des factures. --}}
        @if(is_array(session('piece_a_imprimer')))
            @php $__piece = session('piece_a_imprimer'); @endphp
            <div id="piece-a-imprimer" role="dialog" aria-modal="true" aria-labelledby="piece-a-imprimer-titre"
                 style="position:fixed; inset:0; background:rgba(15,23,42,.55); z-index:10050; display:flex; align-items:center; justify-content:center; padding:16px;">
                <div style="background:var(--bg, #fff); border-radius:14px; width:min(920px, 100%); height:min(92vh, 1100px); display:flex; flex-direction:column; overflow:hidden; box-shadow:0 20px 50px rgba(0,0,0,.3);">
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; padding:12px 16px; border-bottom:1px solid var(--border, #e5e7eb);">
                        <strong id="piece-a-imprimer-titre" style="font-size:15px;">
                            <i class="fas fa-file-invoice" style="color:var(--primary);"></i>
                            {{ $__piece['libelle'] }} {{ $__piece['numero'] }}
                        </strong>
                        {{-- Ticket et Imprimer faisaient doublon avec « Aperçu reçu »
                             et « Imprimer / PDF » de la pièce elle-même (23/10/2026). --}}
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <button type="button" class="btn btn-outline btn-sm" id="piece-a-imprimer-fermer"><i class="fas fa-xmark"></i> Fermer</button>
                        </div>
                    </div>
                    <iframe id="piece-a-imprimer-cadre" src="{{ $__piece['facture'] }}" title="{{ $__piece['libelle'] }} {{ $__piece['numero'] }}"
                            style="flex:1; width:100%; border:0; background:#fff;"></iframe>
                </div>
            </div>
            <script>
            (function () {
                var boite = document.getElementById('piece-a-imprimer');
                var cadre = document.getElementById('piece-a-imprimer-cadre');
                var titre = document.getElementById('piece-a-imprimer-titre');

                // Déjà dans la fenêtre (une action de la pièce en a établi une
                // autre) : pas de fenêtre dans la fenêtre, la nouvelle pièce
                // prend simplement la place.
                try {
                    if (window.frameElement && window.frameElement.id === 'piece-a-imprimer-cadre') {
                        boite.remove();
                        window.location.replace(cadre.getAttribute('src'));
                        return;
                    }
                } catch (e) {}

                // Une action dans la fenêtre (commande confirmée, facture
                // établie) y ouvre la pièce suivante : le titre suit, et la
                // liste derrière se recharge à la fermeture.
                var chargements = 0;
                cadre.addEventListener('load', function () {
                    chargements++;
                    try {
                        var t = (cadre.contentDocument.title || '').replace(/\s+—\s+Selflow$/, '');
                        if (t) { titre.lastChild.textContent = ' ' + t; }
                    } catch (e) {}
                });
                function fermer() {
                    boite.remove();
                    if (chargements > 1) { window.location.reload(); }
                }
                document.getElementById('piece-a-imprimer-fermer').addEventListener('click', fermer);
                boite.addEventListener('click', function (e) { if (e.target === boite) fermer(); });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.getElementById('piece-a-imprimer')) fermer(); });
            })();
            </script>
        @endif

        {{-- Alerte de stickers. Placee ici plutot que dans chaque vue : le
             stock peut tomber a zero pendant n'importe quelle action, et
             l'utilisateur doit le voir ou qu'il se trouve. --}}
        @php
            $alerteStickers = \App\Modules\Admin\Services\AlerteStickersService::pour(
                Auth::user()?->entreprise
            );
        @endphp
        @if($alerteStickers)
            <details class="alerte-stickers {{ $alerteStickers['niveau'] === 'epuise' ? 'epuise' : '' }}" open>
                <summary>
                    <i class="fas {{ $alerteStickers['niveau'] === 'epuise' ? 'fa-circle-exclamation' : 'fa-triangle-exclamation' }}"></i>
                    @if($alerteStickers['niveau'] === 'epuise')
                        Stickers épuisés — plus aucune facture ne peut être normalisée
                    @else
                        Solde de stickers bas : {{ $alerteStickers['solde'] }} restant(s)
                        (seuil d'alerte : {{ $alerteStickers['seuil'] }})
                    @endif
                    <i class="fas fa-chevron-down chevron"></i>
                </summary>
                <div class="detail">
                    @if($alerteStickers['niveau'] === 'epuise')
                        La plateforme FNE refuse de certifier sans sticker. Vos ventes
                        continuent d'être enregistrées dans Selflow, mais elles
                        <strong>ne sont plus normalisées</strong> : elles ne portent ni numéro
                        FNE, ni code de vérification, et ne sont donc pas conformes
                        tant que le stock n'est pas reconstitué.
                    @else
                        Il vous reste de quoi certifier
                        <strong>{{ $alerteStickers['pieces_restantes'] }} pièce(s)</strong>,
                        soit une valeur de
                        <strong>{{ number_format($alerteStickers['valeur'], 0, ',', ' ') }} FCFA</strong>
                        (une vignette par facture, avoir ou bordereau, à
                        {{ number_format((float) config('selflow.sticker_prix_unitaire', 20), 0, ',', ' ') }} F l'unité).
                        <br>
                        Une fois à zéro, la plateforme refusera de certifier : vos ventes
                        resteront enregistrées mais <strong>ne seront plus normalisées</strong>,
                        sans numéro FNE ni code de vérification.
                    @endif
                    <br>
                    Rechargez votre solde depuis votre espace FNE
                    (<em>Gestion des stickers</em>), ou
                    <a href="{{ route('admin.stickers.index') }}" style="color:inherit; font-weight:700;">confiez l'achat à DC-Knowing</a>.
                    Le solde affiché ici est celui
                    renvoyé lors de la dernière certification : il se met à jour à la
                    suivante.
                </div>
            </details>
        @endif

        {{-- Une entreprise qui n'a pas fait sa configuration part d'une page
             blanche : ni catalogue, ni comptes de metier. Le dire ici, une
             fois pour toutes, evite qu'elle s'en apercoive a sa premiere
             facture. --}}
        @if(auth()->check() && auth()->user()->entreprise
            && !auth()->user()->entreprise->souscription_terminee_le
            && auth()->user()->role === 'admin'
            && !request()->routeIs('admin.souscription.*')
            && !auth()->user()->entreprise->dejaEnActivite())
            {{-- 24/11/2026 : une ligne, et masquable (le choix est retenu par le navigateur). --}}
            <div data-visite-banniere id="banniere-configurer-metier"
                 style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;
                        background:var(--bg3, #EFF6FF); border:1px solid var(--primary-halo, #BFDBFE); border-radius:10px;
                        padding:8px 12px; margin-bottom:14px; font-size:13px;">
                <i class="fas fa-wand-magic-sparkles" style="color:var(--marque-700, #1d4ed8);"></i>
                <span style="flex:1; min-width:200px; color:var(--marque-900, #1e3a8a);">
                    <strong>Configurez votre métier en cinq minutes</strong>
                    <span style="color:var(--marque-700, #1d4ed8);"> · catalogue, plan comptable et journaux remplis d'après votre activité ; il vous restera à saisir vos prix.</span>
                </span>
                <a href="{{ route('admin.souscription.index') }}"
                   style="white-space:nowrap; background:var(--marque-700, #1d4ed8); color:#fff; padding:6px 12px;
                          border-radius:7px; font-weight:600; font-size:12.5px; text-decoration:none;">
                    Commencer
                </a>
                <button type="button" aria-label="Masquer" title="Masquer" onclick="try{localStorage.setItem('selflow_banniere_metier','0')}catch(e){} this.parentElement.remove();"
                        style="border:0; background:none; color:var(--text-3); cursor:pointer; font-size:15px; padding:0 4px;">✕</button>
            </div>
            <script>try { if (localStorage.getItem('selflow_banniere_metier') === '0') { var __b = document.getElementById('banniere-configurer-metier'); if (__b) __b.remove(); } } catch (e) {}</script>
        @endif

        {{-- Des factures FNE attendent (15/12/2026) : un bandeau sur toutes
             les pages, sauf la leur, avec un bouton qui y mène. --}}
        @if(($__fneAIntegrer ?? 0) > 0 && !request()->routeIs('admin.ventes.portail_fne.*') && !request()->routeIs('superadmin.*'))
            <div id="bandeau-fne-a-integrer" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; background:#fef2f2; border:1px solid #fecaca; border-radius:10px; padding:8px 12px; margin-bottom:14px; font-size:13px;">
                <span style="background:#dc2626; color:#fff; border-radius:20px; padding:1px 8px; font-weight:800; font-size:12px;">{{ $__fneAIntegrer }}</span>
                <span style="flex:1; min-width:200px; color:#991b1b;">
                    <strong>{{ $__fneAIntegrer > 1 ? 'Des factures FNE ont été reçues' : 'Une facture FNE a été reçue' }}</strong> et {{ $__fneAIntegrer > 1 ? 'attendent' : 'attend' }} d'être intégrée{{ $__fneAIntegrer > 1 ? 's' : '' }} dans Selflow.
                </span>
                <a href="{{ route('admin.ventes.portail_fne.index') }}" style="white-space:nowrap; background:#dc2626; color:#fff; padding:6px 14px; border-radius:7px; font-weight:700; font-size:12.5px; text-decoration:none;">
                    <i class="fas fa-file-import"></i> Intégrer
                </a>
            </div>
        @endif

        @unless(request()->routeIs('superadmin.*'))
            @include('admin::partials.message-abonnement', ['texte' => $__messageAbonnement])
            @include('admin::partials.avis-stickers')
            @include('admin::partials.avis-activation')
        @endunless
        @yield('contenu')

        @if($__suspens && !$__surFacturation)
            @include('admin::partials.abonnement-en-attente', ['paiement' => $__suspens])
        @elseif($__suspens)
            <div id="bandeau-a-terme" style="{{ $__suspens->statut === 'echec' ? '' : 'background:var(--marque-800, #1e40af);' }}">
                <i class="fas {{ $__suspens->statut === 'echec' ? 'fa-circle-exclamation' : 'fa-hourglass-half' }}"></i>
                {{ $__suspens->statut === 'echec' ? 'Paiement non confirmé — saisissez une nouvelle référence dans la section Facturation.' : 'En attente de confirmation de l\'abonnement — seule la section Facturation est disponible.' }}
            </div>
        @elseif($__confirme)
            @include('admin::partials.abonnement-confirme', ['paiement' => $__confirme])
        @elseif($__aTerme && !$__surFacturation)
            {{-- La fenêtre ne se ferme pas : seul « Continuer » mène quelque part. --}}
            <div id="voile-abonnement-a-terme" role="alertdialog" aria-modal="true" aria-labelledby="titre-a-terme">
                <div class="boite">
                    <div style="width:58px; height:58px; border-radius:14px; background:#FEE2E2; color:#DC2626; display:inline-flex; align-items:center; justify-content:center; font-size:24px; margin-bottom:16px;">
                        <i class="fas fa-hourglass-end"></i>
                    </div>
                    <h2 id="titre-a-terme" style="font-size:20px; font-weight:800; color:#1E293B; margin-bottom:8px;">Abonnement à terme</h2>
                    @include('admin::partials.message-abonnement', ['texte' => $__messageAbonnement, 'dansLaFenetre' => true])
                    <p style="color:#64748B; font-size:14px; line-height:1.6; margin-bottom:22px;">
                        Votre abonnement est arrivé à échéance le {{ auth()->user()->entreprise->abonnement_expire_le->format('d/m/Y') }}.
                        Renouvelez-le, ou passez à une offre supérieure, pour continuer à travailler.
                        Vos données sont conservées.
                    </p>
                    @if(auth()->user()->role === 'admin')
                        <a href="{{ route('admin.entreprise.parametres') }}#facturation" id="btn-continuer-a-terme"
                           style="display:flex; justify-content:center; align-items:center; gap:8px; padding:13px; background:var(--primary, #002B5C); color:#fff; border-radius:10px; font-weight:700; text-decoration:none;">
                            Continuer <i class="fas fa-arrow-right"></i>
                        </a>
                    @else
                        <p style="font-size:13px; color:#991B1B; font-weight:600;">Prévenez l'administrateur de votre entreprise.</p>
                        <form method="POST" action="{{ route('deconnexion') }}" style="margin-top:12px;">@csrf
                            <button type="submit" style="width:100%; padding:12px; border:1px solid #E2E8F0; background:#fff; border-radius:10px; font-weight:600; cursor:pointer;">Se déconnecter</button>
                        </form>
                    @endif
                </div>
            </div>
        @elseif($__aTerme)
            <div id="bandeau-a-terme"><i class="fas fa-hourglass-end"></i> Abonnement à terme — seule la section Facturation est disponible.</div>
        @endif
    </main>
</div>

<script>
    /**
     * Lit une quantité physique saisie par l'utilisateur.
     *
     * Les écrans lisaient `parseInt` : une réception de 12,5 kg de cacao
     * devenait 12 avant même de quitter le navigateur, et le serveur n'avait
     * plus rien à corriger. On lit désormais un décimal, arrondi au millième —
     * la précision de la colonne en base, et celle d'une balance commerciale.
     *
     * Une saisie vide, nulle ou négative vaut le plus petit pas : le sens d'un
     * mouvement de stock est porté par son type, jamais par le signe de sa
     * quantité.
     */
    const PAS_QUANTITE = 0.001;

    function quantiteSaisie(valeur) {
        const q = Math.round(parseFloat(valeur) * 1000) / 1000;

        return (isNaN(q) || q <= 0) ? PAS_QUANTITE : q;
    }

    /** Affichage court : « 12,5 » plutôt que « 12,500 », « 3 » plutôt que « 3,000 ». */
    function quantiteAffichee(valeur) {
        const q = parseFloat(valeur);

        return isNaN(q) ? '0' : String(Math.round(q * 1000) / 1000).replace('.', ',');
    }

    // Horloge en temps réel
    function majHorloge() {
        const el = document.getElementById('horloge');
        if (el) {
            const now = new Date();
            el.textContent = now.toLocaleTimeString('fr-FR');
        }
    }
    majHorloge();
    setInterval(majHorloge, 1000);

    // Toggle Sidebar
    document.getElementById('toggleSidebar')?.addEventListener('click', () => {
        if (window.innerWidth <= 768) {
            document.body.classList.toggle('sidebar-open');
        } else {
            document.body.classList.toggle('sidebar-collapsed');
        }
    });

    // Menu déroulant Profil utilisateur
    function toggleUserDropdown() {
        const menu = document.getElementById('userDropdownMenu');
        if (menu) {
            menu.style.display = menu.style.display === 'block' ? 'none' : 'block';
        }
    }

    // Menu déroulant Période
    function togglePeriodeDropdown(e) {
        e.stopPropagation();
        const menu = document.getElementById('periodeDropdownMenu');
        if (menu) {
            menu.style.display = menu.style.display === 'block' ? 'none' : 'block';
        }
    }

    // Fermeture automatique au clic extérieur
    document.addEventListener('click', (e) => {
        // Profil
        const btn = document.querySelector('.user-dropdown-btn');
        const menu = document.getElementById('userDropdownMenu');
        if (btn && menu && !btn.contains(e.target) && !menu.contains(e.target)) {
            menu.style.display = 'none';
        }

        // Période
        const pBtn = document.querySelector('.sidebar-periode button');
        const pMenu = document.getElementById('periodeDropdownMenu');
        if (pBtn && pMenu && !pBtn.contains(e.target) && !pMenu.contains(e.target)) {
            pMenu.style.display = 'none';
        }
    });

    // Fermeture auto des alertes
    setTimeout(() => {
        document.querySelectorAll('.alert').forEach(a => {
            a.style.transition = 'opacity .4s';
            a.style.opacity = '0';
            setTimeout(() => a.remove(), 400);
        });
    }, 5000);

    // Modals
    document.querySelectorAll('[data-modal-open]').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById(btn.dataset.modalOpen)?.classList.add('open');
        });
    });
    document.querySelectorAll('[data-modal-close]').forEach(btn => {
        btn.addEventListener('click', () => {
            btn.closest('.modal-overlay')?.classList.remove('open');
        });
    });
    document.querySelectorAll('.modal-overlay').forEach(overlay => {
        overlay.addEventListener('click', e => {
            if (e.target === overlay) overlay.classList.remove('open');
        });
    });

    // Lecture seule globale si en mode aperçu
    @if($lectureSeule)
    document.addEventListener('DOMContentLoaded', () => {
        const elementsToDisable = document.querySelectorAll(
            'input:not(#toggleSidebar *), select:not(#toggleSidebar *), textarea:not(#toggleSidebar *), button:not(#toggleSidebar):not(.btn-quit-apercu):not(.btn-quit-apercu *):not(.logout-btn):not(.logout-btn *), a.btn:not(.nav-item)'
        );
        elementsToDisable.forEach(el => {
            if (el.closest('.sidebar')) return;
            el.disabled = true;
            el.style.pointerEvents = 'none';
            el.style.opacity = '0.65';
            if (el.tagName === 'A') {
                el.addEventListener('click', e => e.preventDefault());
            }
        });
    });
    @endif
</script>

{{-- ── MODAL 1 : ONBOARDING NOM DE L'ENTREPRISE (Google OAuth) ── --}}
@if(Auth::check() && Auth::user()->entreprise && Auth::user()->entreprise->nom === '[PENDING_ONBOARDING]')
<div id="onboarding-nom-modal" style="position:fixed; top:0; left:0; width:100vw; height:100vh; background:rgba(0,0,0,0.5); backdrop-filter:blur(10px); z-index:99999; display:flex; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#ffffff; border-radius:16px; width:100%; max-width:480px; box-shadow:0 25px 50px -12px rgba(0,0,0,0.25); padding:36px; border:1px solid rgba(226,232,240,0.8); text-align:center; animation: onboardingScaleUp 0.3s ease-out;">
        <div style="width:60px; height:60px; border-radius:14px; background:#EFF6FF; color:var(--marque-700, #1d4ed8); display:inline-flex; align-items:center; justify-content:center; font-size:26px; margin-bottom:20px; box-shadow:0 4px 10px rgba(29,78,216,0.15);">
            <i class="fas fa-building"></i>
        </div>
        <h2 style="font-size:22px; font-weight:800; color:#1E293B; margin-bottom:8px; font-family:'Inter', sans-serif;">Bienvenue sur Selflow 👋</h2>
        <p style="color:#64748B; font-size:14px; line-height:1.5; margin-bottom:26px; font-family:'Inter', sans-serif;">Pour commencer à explorer votre espace et visualiser l'application, veuillez renseigner le nom de votre entreprise.</p>
        
        <form action="{{ route('admin.onboarding.entreprise_nom') }}" method="POST" style="text-align:left;">
            @csrf
            <div style="margin-bottom:24px;">
                <label style="display:block; font-size:11px; font-weight:700; color:#64748B; text-transform:uppercase; margin-bottom:8px; letter-spacing:0.8px; font-family:'Inter', sans-serif;">Nom de votre entreprise</label>
                <input type="text" name="nom_entreprise" value="{{ old('nom_entreprise') }}" required placeholder="Ex: Commerce Général Ivoirien SARL" style="width:100%; padding:12px 16px; border:1.5px solid #E2E8F0; border-radius:10px; font-size:14px; font-family:inherit; color:#1E293B; outline:none; transition:all 0.2s;" onfocus="this.style.borderColor='#1D4ED8'; this.style.boxShadow='0 0 0 3px rgba(29,78,216,0.1)'" onblur="this.style.borderColor='#E2E8F0'; this.style.boxShadow='none'">
                @error('nom_entreprise')
                    <p style="color:#B91C1C; font-size:12px; margin-top:6px; font-family:'Inter', sans-serif;">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" style="width:100%; padding:13px; background:var(--primary, #002B5C); color:#ffffff; font-weight:600; border:none; border-radius:10px; font-size:14px; cursor:pointer; transition:all 0.2s; font-family:'Inter', sans-serif; display:flex; align-items:center; justify-content:center; gap:8px;" onmouseover="this.style.background='#001F42'" onmouseout="this.style.background='#002B5C'">
                Accéder à l'application <i class="fas fa-arrow-right"></i>
            </button>
        </form>
    </div>
</div>
<style>
@keyframes onboardingScaleUp {
    from { transform: scale(0.95); opacity: 0; }
    to { transform: scale(1); opacity: 1; }
}
</style>
@endif

{{-- ── MODAL 2 : INSCRIPTION INCOMPLÈTE (Bloquant Ventes/Achats/Devis) ── --}}
<div id="incomplete-registration-modal" style="position:fixed; top:0; left:0; width:100vw; height:100vh; background:rgba(0,0,0,0.5); backdrop-filter:blur(6px); z-index:99998; display:none; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#ffffff; border-radius:16px; width:100%; max-width:480px; box-shadow:0 25px 50px -12px rgba(0,0,0,0.25); padding:36px; border:1px solid rgba(226,232,240,0.8); text-align:center; animation: onboardingScaleUp 0.25s ease-out;">
        <div style="width:60px; height:60px; border-radius:14px; background:#FEF3C7; color:#D97706; display:inline-flex; align-items:center; justify-content:center; font-size:26px; margin-bottom:20px;">
            <i class="fas fa-triangle-exclamation"></i>
        </div>
        <h2 style="font-size:20px; font-weight:800; color:#1E293B; margin-bottom:10px; font-family:'Inter', sans-serif;">Il manque encore quelque chose</h2>

        {{-- L'écran disait « renseigner toutes les informations réglementaires »
             sans jamais dire **lesquelles** : l'utilisateur arrivait sur une
             page de paramètres de trois écrans de haut et cherchait. --}}
        @php
            $manquants = Auth::check() && Auth::user()->entreprise
                ? Auth::user()->entreprise->elementsBloquantsLaSaisie()
                : [];
        @endphp

        {{-- Seul le point de vente retient la saisie : la situation fiscale
             n'est réclamée qu'à la normalisation (modale suivante). --}}
        <p style="color:#64748B; font-size:14px; line-height:1.6; margin-bottom:18px; font-family:'Inter', sans-serif;">
            Chaque vente et chaque achat se rattache à un point de vente. Créez-en un pour commencer.
        </p>

        @if($manquants)
            <ul style="text-align:left; margin:0 0 26px; padding:14px 16px 14px 34px; background:#FEF3C7; border:1px solid #FCD34D; border-radius:10px; color:#92400E; font-size:13.5px; line-height:1.8; font-family:'Inter', sans-serif;">
                @foreach($manquants as $manquant)
                    <li>{{ $manquant['libelle'] }}</li>
                @endforeach
            </ul>
        @endif

        <div style="display:flex; gap:12px; justify-content:center;">
            <button onclick="fermerModalIncomplet()" style="flex:1; padding:12px; background:#F1F5F9; color:#475569; font-weight:600; border:none; border-radius:10px; font-size:14px; cursor:pointer; transition:all 0.15s; font-family:'Inter', sans-serif;" onmouseover="this.style.background='#E2E8F0'" onmouseout="this.style.background='#F1F5F9'">
                Annuler
            </button>
            {{-- Le bouton menait toujours aux paramètres, même quand ce qui
                 manquait se réglait ailleurs : un point de vente se crée sur
                 son propre écran, un domaine d'activité au parcours. On envoie
                 là où se règle le premier manque. --}}
            @php
                $premier = $manquants[0]['ou'] ?? 'identite';
                $destination = match ($premier) {
                    'points_de_vente' => route('admin.pdv.index'),
                    'parcours'        => route('admin.souscription.index'),
                    default           => route('admin.entreprise.parametres') . '#' . $premier,
                };
            @endphp
            <a href="{{ $destination }}" style="flex:1; padding:12px; background:var(--primary, #002B5C); color:#ffffff; font-weight:600; border:none; border-radius:10px; font-size:14px; cursor:pointer; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; transition:all 0.15s; font-family:'Inter', sans-serif;" onmouseover="this.style.background='#001F42'" onmouseout="this.style.background='#002B5C'">
                {{ ($manquants[0]['ou'] ?? '') === 'points_de_vente' ? 'Créer mon point de vente' : 'Compléter' }}
            </a>
        </div>
    </div>
</div>

{{-- ── MODALE : NORMALISATION IMPOSSIBLE, INFORMATIONS FISCALES MANQUANTES ──
     Ventes, achats et factures s'enregistrent sans situation fiscale ; c'est
     la normalisation qui la réclame, et elle dit précisément quoi
     (retour de production du 15/10/2026). --}}
<script>
/**
 * « Informations fiscales non renseignées » — Remplir / Fermer.
 * Appelée au retour d'une normalisation refusée (session) comme par les
 * normalisations par lot (réponse JSON `manquants`).
 */
window.afficherNormalisationImpossible = function (manquants, piece) {
    var ancienne = document.getElementById('modale-normalisation-impossible');
    if (ancienne) ancienne.remove();
    manquants = manquants || [];
    var premier = (manquants[0] && manquants[0].ou) || 'fiscal';
    var lien = premier === 'points_de_vente'
        ? @json(route('admin.pdv.index'))
        : @json(route('admin.entreprise.parametres')) + '#' + premier;
    var echapper = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
    var liste = manquants.map(function (m) { return '<li>' + echapper(m.libelle) + '</li>'; }).join('');
    var intro = piece
        ? 'La pièce ' + echapper(piece) + ' est bien enregistrée, mais elle ne peut pas être normalisée auprès de la DGI tant que manquent :'
        : 'La normalisation auprès de la DGI attend :';
    var fond = document.createElement('div');
    fond.id = 'modale-normalisation-impossible';
    fond.setAttribute('role', 'dialog');
    fond.setAttribute('aria-modal', 'true');
    fond.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);backdrop-filter:blur(6px);z-index:99998;display:flex;align-items:center;justify-content:center;padding:20px;';
    fond.innerHTML =
        '<div style="background:#fff;border-radius:16px;width:100%;max-width:480px;box-shadow:0 25px 50px -12px rgba(0,0,0,.25);padding:32px;text-align:center;font-family:Inter,sans-serif;">'
      + '<div style="width:56px;height:56px;border-radius:14px;background:#FEF3C7;color:#D97706;display:inline-flex;align-items:center;justify-content:center;font-size:24px;margin-bottom:16px;"><i class="fas fa-file-shield"></i></div>'
      + '<h2 style="font-size:19px;font-weight:800;color:#1E293B;margin-bottom:8px;">Informations fiscales non renseignées</h2>'
      + '<p style="color:#64748B;font-size:14px;line-height:1.6;margin-bottom:16px;">' + intro + '</p>'
      + '<ul style="text-align:left;margin:0 0 22px;padding:12px 16px 12px 34px;background:#FEF3C7;border:1px solid #FCD34D;border-radius:10px;color:#92400E;font-size:13.5px;line-height:1.8;">' + liste + '</ul>'
      + '<div style="display:flex;gap:12px;">'
      + '<button type="button" id="btn-fermer-normalisation-impossible" style="flex:1;padding:12px;background:#F1F5F9;color:#475569;font-weight:600;border:none;border-radius:10px;font-size:14px;cursor:pointer;">Fermer</button>'
      + '<a href="' + lien + '" id="btn-remplir-normalisation-impossible" style="flex:1;padding:12px;background:var(--primary, #002B5C);color:#fff;font-weight:600;border-radius:10px;font-size:14px;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:8px;"><i class="fas fa-pen"></i> Remplir</a>'
      + '</div></div>';
    document.body.appendChild(fond);
    fond.querySelector('#btn-fermer-normalisation-impossible').onclick = function () { fond.remove(); };
    fond.addEventListener('click', function (e) { if (e.target === fond) fond.remove(); });
};
@if(session('normalisation_impossible'))
document.addEventListener('DOMContentLoaded', function () {
    window.afficherNormalisationImpossible(@json(array_values((array) session('normalisation_impossible'))), @json(session('normalisation_impossible_piece')));
});
@endif
</script>

<script>
function fermerModalIncomplet() {
    document.getElementById('incomplete-registration-modal').style.display = 'none';
}

// Retenir la position du scroll de la sidebar
document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.querySelector('.sidebar');
    if (sidebar) {
        const savedScroll = localStorage.getItem('selflow_sidebar_scroll');
        if (savedScroll) {
            sidebar.scrollTop = parseInt(savedScroll);
        }
        sidebar.addEventListener('scroll', () => {
            localStorage.setItem('selflow_sidebar_scroll', sidebar.scrollTop);
        });
        window.addEventListener('beforeunload', () => {
            localStorage.setItem('selflow_sidebar_scroll', sidebar.scrollTop);
        });
    }
});

function ouvrirModalIncomplet() {
    document.getElementById('incomplete-registration-modal').style.display = 'flex';
}

// Ouvrir automatiquement si la session le demande
@if(session('ouvrir_modale_incomplet'))
document.addEventListener('DOMContentLoaded', () => {
    ouvrirModalIncomplet();
});
@endif

// Intercepter également au clic côté client si l'inscription est incomplète
@if(Auth::check() && Auth::user()->entreprise && Auth::user()->entreprise->elementsBloquantsLaSaisie() !== [])
document.addEventListener('DOMContentLoaded', () => {
    // Cibler tous les liens ou boutons pointant vers les ventes ou achats
    document.querySelectorAll('a, button').forEach(el => {
        const href = el.getAttribute('href');
        const onclick = el.getAttribute('onclick');
        
        if (href && (href.includes('/ventes') || href.includes('/achats') || href.includes('ventes.') || href.includes('achats.'))) {
            // Ignorer les boutons de la barre latérale si l'utilisateur veut juste naviguer
            // Mais bloquer la création/édition active (ex: /nouvelle, /nouveau)
            if (href.includes('/nouvelle') || href.includes('/nouveau') || href.includes('/creer') || href.includes('/enregistrer')) {
                el.addEventListener('click', (e) => {
                    e.preventDefault();
                    ouvrirModalIncomplet();
                });
            }
        }
    });
});
@endif
</script>

@auth
{{-- Route::has : un cache de routes antérieur à la mise à jour ne doit pas
     faire tomber toutes les pages (SF-261125-3EF038). --}}
@if(!auth()->user()->estSuperAdmin() && \Illuminate\Support\Facades\Route::has('mesure.affichage'))
<script>
// Temps d'affichage de la page (24/11/2026, Maintenance › Temps d'affichage) :
// mesuré par le navigateur, envoyé une fois, sans rien retarder.
(function () {
    var route = @json(\Illuminate\Support\Facades\Route::currentRouteName());
    if (!route || !window.performance || !navigator.sendBeacon) return;
    window.addEventListener('load', function () {
        setTimeout(function () {
            var nav = (performance.getEntriesByType && performance.getEntriesByType('navigation')[0]) || null;
            var ms = nav ? Math.round(nav.loadEventEnd || nav.domContentLoadedEventEnd) : Math.round(performance.now());
            if (!ms || ms < 0) return;
            var d = new FormData();
            d.append('_token', document.querySelector('meta[name=csrf-token]').content);
            d.append('route', route);
            d.append('ms', Math.min(ms, 120000));
            navigator.sendBeacon(@json(route('mesure.affichage')), d);
        }, 0);
    });
})();
</script>
@endif
@endauth
@yield('scripts')

@unless(request()->boolean('integre'))
@include('admin::partials.visite-guidee')
@endunless

{{-- Zone des toasts (pop-up de notification), alimentée par window.__flashs.
     Succès et information disparaissent seuls ; avertissement et erreur
     restent jusqu'à ce qu'on les ferme — on ne rate pas un refus. --}}
<div class="toast-zone" id="toastZone" aria-live="polite" aria-atomic="true"></div>
<script>
window.__csrf = '{{ csrf_token() }}';
(function () {
    var zone = document.getElementById('toastZone');
    if (!zone) return;
    var flashs = window.__flashs || [];
    var icones = { succes:'fa-circle-check', avertissement:'fa-triangle-exclamation', erreur:'fa-circle-exclamation', info:'fa-circle-info' };
    var persistants = { avertissement:true, erreur:true };

    flashs.forEach(function (f, i) { setTimeout(function () { afficher(f); }, i * 160); });

    // Pour les écrans qui ont besoin d'un pop-up sans recharger la page.
    window.selflowToast = afficher;

    /*
     * L'échec d'une tâche de fond — relevé du portail FNE… — ne montre jamais
     * son détail technique à l'utilisateur (23/11/2026, propriétaire du
     * projet) : un message, le numéro de l'assistance, et le pop-up s'efface
     * seul. Le détail est au journal du serveur.
     */
    /*
     * Cinq minutes entre deux actualisations du portail FNE (23/11/2026) : un
     * second clic trop tôt affiche le temps qui reste, décompté seconde par
     * seconde, et le message s'efface seul après 3 s.
     */
    window.selflowPatienter = function (secondes) {
        var reste = Math.max(1, parseInt(secondes, 10) || 1);
        var texte = function () {
            var m = Math.floor(reste / 60), s = reste % 60;
            return 'Une actualisation vient d’être lancée. Nouvel essai possible dans '
                + (m > 0 ? m + ' min ' : '') + s + ' s.';
        };
        afficher({ type: 'avertissement', titre: 'Veuillez patienter', message: texte(), duree: 3000 });
        var toasts = zone.querySelectorAll('.toast');
        var dernier = toasts[toasts.length - 1];
        var ms = dernier ? dernier.querySelector('.ms') : null;
        var minuterie = setInterval(function () {
            reste = Math.max(0, reste - 1);
            if (!ms || !document.body.contains(ms) || reste <= 0) { clearInterval(minuterie); return; }
            ms.textContent = texte();
        }, 1000);
    };

    window.selflowErreurTache = function () {
        afficher({
            type: 'erreur',
            titre: 'Une erreur s’est produite',
            message: @json('Veuillez réessayer plus tard ou contacter le service assistance au ' . config('selflow.assistance_telephone') . '.'),
            duree: 3000
        });
    };

    function afficher(f) {
        var el = document.createElement('div');
        el.className = 'toast t-' + (f.type || 'info');

        var ic = document.createElement('i');
        ic.className = 'fas ' + (icones[f.type] || 'fa-circle-info') + ' ic';

        var bd = document.createElement('div'); bd.className = 'bd';
        var ti = document.createElement('div'); ti.className = 'ti'; ti.textContent = f.titre || '';
        var ms = document.createElement('div'); ms.className = 'ms'; ms.textContent = f.message || '';
        bd.appendChild(ti); bd.appendChild(ms);

        // Actions ou liste sélective des points de vente
        if (Array.isArray(f.actions) && f.actions.length) {
            var estListePdv = f.actions.some(function (ac) { return ac.action_label || ac.nom; });

            if (estListePdv) {
                var listeDiv = document.createElement('div');
                listeDiv.className = 'toast-pdv-list';

                f.actions.forEach(function (ac) {
                    if (!ac || !ac.url || !ac.label) return;
                    var item = document.createElement('div');
                    item.className = 'toast-pdv-item';

                    var nomDiv = document.createElement('div');
                    nomDiv.className = 'toast-pdv-name';
                    nomDiv.innerHTML = '<i class="fas fa-store"></i> <span>' + (ac.nom || ac.label) + '</span>';

                    var btnActiver = document.createElement('button');
                    btnActiver.className = 'toast-pdv-btn';
                    btnActiver.innerHTML = '<i class="fas fa-bolt"></i> ' + (ac.action_label || 'Activer');
                    btnActiver.addEventListener('click', function (e) {
                        e.preventDefault();
                        btnActiver.disabled = true;
                        btnActiver.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Activation...';
                        var form = document.createElement('form');
                        form.method = 'POST';
                        form.action = ac.url;
                        var t = document.createElement('input');
                        t.type = 'hidden'; t.name = '_token';
                        t.value = (window.__csrf || '');
                        form.appendChild(t);
                        document.body.appendChild(form);
                        form.submit();
                    });

                    item.appendChild(nomDiv);
                    item.appendChild(btnActiver);
                    listeDiv.appendChild(item);
                });

                bd.appendChild(listeDiv);
            } else {
                var barre = document.createElement('div');
                barre.className = 'toast-actions';
                f.actions.forEach(function (ac) {
                    if (!ac || !ac.url || !ac.label) return;
                    var btn = document.createElement('a');
                    btn.className = 'toast-action' + (ac.method === 'post' ? '' : ' secondaire');
                    btn.href = ac.url;
                    btn.textContent = ac.label;
                    if (ac.method === 'post') {
                        btn.setAttribute('role', 'button');
                        btn.addEventListener('click', function (e) {
                            e.preventDefault();
                            var form = document.createElement('form');
                            form.method = 'POST';
                            form.action = ac.url;
                            var t = document.createElement('input');
                            t.type = 'hidden'; t.name = '_token';
                            t.value = (window.__csrf || '');
                            form.appendChild(t);
                            document.body.appendChild(form);
                            form.submit();
                        });
                    }
                    barre.appendChild(btn);
                });
                bd.appendChild(barre);
            }
        }

        var x = document.createElement('button');
        x.className = 'x'; x.setAttribute('aria-label', 'Fermer');
        x.innerHTML = '<i class="fas fa-xmark"></i>';

        el.appendChild(ic); el.appendChild(bd); el.appendChild(x);

        function fermer() { el.classList.add('sortie'); setTimeout(function () { el.remove(); }, 300); }
        x.addEventListener('click', fermer);
        zone.appendChild(el);

        if (f.duree > 0) { setTimeout(fermer, f.duree); }
        else if (!persistants[f.type]) { setTimeout(fermer, 6000); }
    }
})();
</script>

<script>
/*
 * Les filtres s'appliquent d'eux-mêmes (24/11/2026) : dans un formulaire de
 * recherche (méthode GET) de la page, taper filtre après une courte pause,
 * changer une liste ou une date filtre aussitôt. Les boutons « Filtrer »,
 * « Chercher » deviennent inutiles et sont retirés. La saisie garde le
 * curseur après le rechargement. Un formulaire marqué data-filtre-manuel
 * garde son bouton.
 */
(function () {
    var CLE = 'selflow_filtre_focus';
    function brancher() {
        document.querySelectorAll('.main-content form').forEach(function (f) {
            if ((f.getAttribute('method') || 'get').toLowerCase() !== 'get' || f.hasAttribute('data-filtre-manuel')) return;
            var champsTexte = f.querySelectorAll('input[type="search"], input[type="text"], input:not([type])');
            var listes = f.querySelectorAll('select, input[type="date"], input[type="month"]');
            if (!champsTexte.length && !listes.length) return;
            var minuterie = null;
            var envoyer = function (champ) {
                try { if (champ && champ.name) sessionStorage.setItem(CLE, JSON.stringify({ chemin: location.pathname, nom: champ.name, pos: (champ.value || '').length })); } catch (e) {}
                if (typeof f.requestSubmit === 'function') f.requestSubmit(); else f.submit();
            };
            champsTexte.forEach(function (c) {
                if (!c.name) return;
                c.addEventListener('input', function () { clearTimeout(minuterie); minuterie = setTimeout(function () { envoyer(c); }, 600); });
            });
            listes.forEach(function (c) { if (c.name && !c.hasAttribute('onchange')) c.addEventListener('change', function () { envoyer(c); }); });
            f.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(function (b) {
                var t = (b.textContent || b.value || '').trim().toLowerCase();
                var loupe = b.querySelector('.fa-magnifying-glass, .fa-search, .fa-filter');
                if (/^(filtrer|chercher|rechercher|appliquer|afficher)$/.test(t) || (!t && loupe)) b.style.display = 'none';
            });
        });
        try {
            var v = JSON.parse(sessionStorage.getItem(CLE) || 'null');
            sessionStorage.removeItem(CLE);
            if (v && v.chemin === location.pathname) {
                var champ = document.querySelector('.main-content form [name="' + v.nom + '"]');
                if (champ && champ.focus) { champ.focus(); try { champ.setSelectionRange(v.pos, v.pos); } catch (e) {} }
            }
        } catch (e) {}
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', brancher); else brancher();
})();

/*
 * Après un enregistrement, la page revient là où l'on était (24/11/2026).
 * Chaque envoi de formulaire note la position ; la page qui suit, si c'est la
 * même adresse et dans les 30 secondes, y retourne sans saut vers le haut.
 */
(function () {
    var CLE = 'selflow_position_apres_envoi';
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (!f || (f.method || '').toLowerCase() !== 'post' || f.target === '_blank') return;
        try { sessionStorage.setItem(CLE, JSON.stringify({ chemin: location.pathname, y: window.scrollY, t: Date.now() })); } catch (err) {}
    }, true);
    try {
        var v = JSON.parse(sessionStorage.getItem(CLE) || 'null');
        sessionStorage.removeItem(CLE);
        if (v && v.chemin === location.pathname && (Date.now() - v.t) < 30000 && !location.hash) {
            if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
            var aller = function () { window.scrollTo(0, v.y); };
            document.addEventListener('DOMContentLoaded', aller);
            window.addEventListener('load', aller);
        }
    } catch (err) {}
})();
</script>

@if(\Illuminate\Support\Facades\Route::has('admin.fne.actualiser_tout'))
<script>
/*
 * « Actualiser » des écrans FNE : relève tout le portail — ventes, achats,
 * avoirs —, attend la fin, range, puis rafraîchit l'écran (23/11/2026).
 */
// 24/11/2026 : le suivi survit au changement de page. Le départ est noté
// dans le navigateur ; chaque page reprend le suivi et affiche un badge
// flottant avec le temps écoulé, jusqu'au résultat.
var CLE_RELEVE_FNE = 'selflow_releve_fne_' + @json((string) (auth()->user()?->entreprise_id ?? ''));
function lireReleveFne() { try { var v = JSON.parse(localStorage.getItem(CLE_RELEVE_FNE) || 'null'); return v && (Date.now() - v.debut) < 40 * 60000 ? v : null; } catch (e) { return null; } }
function noterReleveFne(v) { try { v ? localStorage.setItem(CLE_RELEVE_FNE, JSON.stringify(v)) : localStorage.removeItem(CLE_RELEVE_FNE); } catch (e) {} }

function badgeReleveFne() {
    var b = document.getElementById('badge-releve-fne');
    if (!b) {
        b = document.createElement('div');
        b.id = 'badge-releve-fne';
        b.style.cssText = 'position:fixed;right:18px;bottom:18px;z-index:99990;background:#0f172a;color:#fff;border-radius:12px;padding:10px 14px;font:600 12.5px Inter,sans-serif;box-shadow:0 12px 30px rgba(2,6,23,.35);display:flex;gap:10px;align-items:center;font-variant-numeric:tabular-nums;';
        document.body.appendChild(b);
    }
    return b;
}
var __tickReleveFne = null;
function afficherBadgeReleveFne(debut) {
    var b = badgeReleveFne();
    var dessiner = function () {
        var s = Math.max(0, Math.round((Date.now() - debut) / 1000));
        b.innerHTML = '<i class="fas fa-rotate fa-spin"></i> Relevé du portail FNE en cours · ' + String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0')
            + '<span style="font-weight:500;opacity:.7;">(ventes, achats, avoirs)</span>';
    };
    dessiner();
    clearInterval(__tickReleveFne);
    __tickReleveFne = setInterval(dessiner, 1000);
}
function fermerBadgeReleveFne() { clearInterval(__tickReleveFne); var b = document.getElementById('badge-releve-fne'); if (b) b.remove(); }

function suivreReleveFne(finir) {
    var v = lireReleveFne();
    if (!v) { if (finir) finir(); return; }
    afficherBadgeReleveFne(v.debut);
    fetch(@json(route('admin.fne.actualiser_tout.statut')), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
        .then(function (x) {
            if (!x.ok || x.d.status !== 'success') throw new Error('echec');
            if (!x.d.termine) { setTimeout(function () { suivreReleveFne(finir); }, 5000); return; }
            noterReleveFne(null);
            fermerBadgeReleveFne();
            var n = x.d.import || {};
            var total = ['ventes', 'achats', 'avoirs'].reduce(function (t, k) { return t + ((n[k] || {}).importes || 0); }, 0);
            var duree = Math.round((Date.now() - v.debut) / 1000);
            if (window.selflowToast) {
                window.selflowToast({
                    type: 'succes', titre: 'Portail FNE actualisé en ' + Math.floor(duree / 60) + ' min ' + (duree % 60) + ' s',
                    message: total + ' relevé(s) nouveau(x).' + (x.d.a_integrer ? ' ' + x.d.a_integrer + ' facture(s) du portail attendent dans « Factures FNE à intégrer ».' : ''),
                    actions: x.d.a_integrer && x.d.lien_integration ? [{ url: x.d.lien_integration, label: 'Voir les factures à intégrer' }] : undefined,
                    duree: 8000
                });
            }
            if (finir) finir();
        })
        .catch(function () { noterReleveFne(null); fermerBadgeReleveFne(); if (window.selflowErreurTache) window.selflowErreurTache(); if (finir) finir(); });
}

window.actualiserToutFne = function (bouton, apres) {
    if (bouton && bouton.disabled) return;
    var libelle = bouton ? bouton.innerHTML : '';
    var finir = function () {
        if (bouton) { bouton.disabled = false; bouton.innerHTML = libelle; }
        if (typeof apres === 'function') apres();
    };
    if (bouton) { bouton.disabled = true; bouton.innerHTML = '<i class="fas fa-rotate fa-spin"></i> Relevé du portail…'; }

    fetch(@json(route('admin.fne.actualiser_tout')), {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': window.__csrf || '' }
    })
        .then(function (r) { return r.json().then(function (d) { return { statut: r.status, ok: r.ok, d: d }; }); })
        .then(function (x) {
            if (x.statut === 429) { if (window.selflowPatienter) window.selflowPatienter(x.d.attendre_secondes); finir(); return; }
            if (!x.ok || x.d.status !== 'success') throw new Error('echec');
            noterReleveFne({ debut: Date.now() });
            setTimeout(function () { suivreReleveFne(finir); }, 3000);
            afficherBadgeReleveFne(Date.now());
        })
        .catch(function () { if (window.selflowErreurTache) window.selflowErreurTache(); finir(); });
};

// Une page ouverte pendant un relevé reprend son suivi.
document.addEventListener('DOMContentLoaded', function () { if (lireReleveFne()) suivreReleveFne(null); });
</script>
@endif

{{-- Polling automatique : quand le scraper est lancé après un échec de normalisation,
     le pop-up interroge le serveur et se met à jour automatiquement avec les points
     de vente récupérés du portail FNE. --}}
@if(session('rejet_en_cours_id'))
<script>
(function () {
    var rejetId = @json(session('rejet_en_cours_id'));
    var url = '/admin/fne/rejets/' + rejetId + '/statut-scraping';
    var tentatives = 0;
    var maxTentatives = 15;
    var intervalle = 8000;
    var zone = document.getElementById('toastZone');

    function interroger() {
        tentatives++;
        fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.pret) {
                if (tentatives < maxTentatives) { setTimeout(interroger, intervalle); } else { abandonner(); }
                return;
            }

            // Vider les toasts existants
            if (zone) { zone.innerHTML = ''; }

            if (data.resolu) {
                // Succès automatique : le point a été créé et la pièce normalisée
                afficherToast('succes', 'Succès', data.message);
                setTimeout(function () { location.reload(); }, 3000);
            } else if (data.choix && data.choix.length) {
                // Plusieurs points au choix sous forme de liste sélective
                afficherToastAvecBoutons('avertissement', 'Attention', data.message, data.choix);
            } else {
                afficherToast('info', 'Information', data.message);
            }
        })
        .catch(function () {
            if (tentatives < maxTentatives) { setTimeout(interroger, intervalle); } else { abandonner(); }
        });
    }

    // Deux minutes sans relevé : le pop-up ne doit plus afficher « en cours ».
    // En ligne, le 15/09/2026, il le disait pour toujours d'un scraper qui ne
    // tournait pas.
    function abandonner() {
        if (zone) { zone.innerHTML = ''; }
        if (window.selflowErreurTache) { window.selflowErreurTache(); }
    }

    function afficherToast(type, titre, message) {
        if (!zone) return;
        var icones = { succes:'fa-circle-check', avertissement:'fa-triangle-exclamation', erreur:'fa-circle-exclamation', info:'fa-circle-info' };
        var el = document.createElement('div');
        el.className = 'toast t-' + type;
        el.innerHTML = '<i class="fas ' + (icones[type] || 'fa-circle-info') + ' ic"></i>'
            + '<div class="bd"><div class="ti">' + titre + '</div><div class="ms">' + message + '</div></div>'
            + '<button class="x" aria-label="Fermer"><i class="fas fa-xmark"></i></button>';
        el.querySelector('.x').addEventListener('click', function () {
            el.classList.add('sortie'); setTimeout(function () { el.remove(); }, 300);
        });
        zone.appendChild(el);
    }

    function afficherToastAvecBoutons(type, titre, message, boutons) {
        if (!zone) return;
        var icones = { succes:'fa-circle-check', avertissement:'fa-triangle-exclamation', erreur:'fa-circle-exclamation', info:'fa-circle-info' };
        var el = document.createElement('div');
        el.className = 'toast t-' + type;

        var ic = document.createElement('i');
        ic.className = 'fas ' + (icones[type] || 'fa-circle-info') + ' ic';

        var bd = document.createElement('div'); bd.className = 'bd';
        var ti = document.createElement('div'); ti.className = 'ti'; ti.textContent = titre;
        var ms = document.createElement('div'); ms.className = 'ms'; ms.textContent = message;
        bd.appendChild(ti); bd.appendChild(ms);

        var estListePdv = boutons.some(function (ac) { return ac.action_label || ac.nom; });

        if (estListePdv) {
            var listeDiv = document.createElement('div');
            listeDiv.className = 'toast-pdv-list';

            boutons.forEach(function (ac) {
                if (!ac || !ac.url || !ac.label) return;
                var item = document.createElement('div');
                item.className = 'toast-pdv-item';

                var nomDiv = document.createElement('div');
                nomDiv.className = 'toast-pdv-name';
                nomDiv.innerHTML = '<i class="fas fa-store"></i> <span>' + (ac.nom || ac.label) + '</span>';

                var btnActiver = document.createElement('button');
                btnActiver.className = 'toast-pdv-btn';
                btnActiver.innerHTML = '<i class="fas fa-bolt"></i> ' + (ac.action_label || 'Activer');
                btnActiver.addEventListener('click', function (e) {
                    e.preventDefault();
                    btnActiver.disabled = true;
                    btnActiver.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Activation...';
                    var form = document.createElement('form');
                    form.method = 'POST';
                    form.action = ac.url;
                    var t = document.createElement('input');
                    t.type = 'hidden'; t.name = '_token';
                    t.value = (window.__csrf || '');
                    form.appendChild(t);
                    document.body.appendChild(form);
                    form.submit();
                });

                item.appendChild(nomDiv);
                item.appendChild(btnActiver);
                listeDiv.appendChild(item);
            });

            bd.appendChild(listeDiv);
        } else {
            var barre = document.createElement('div');
            barre.className = 'toast-actions';
            boutons.forEach(function (ac) {
                var btn = document.createElement('a');
                btn.className = 'toast-action' + (ac.method === 'post' ? '' : ' secondaire');
                btn.href = ac.url;
                btn.textContent = ac.label;
                if (ac.method === 'post') {
                    btn.setAttribute('role', 'button');
                    btn.addEventListener('click', function (e) {
                        e.preventDefault();
                        var form = document.createElement('form');
                        form.method = 'POST'; form.action = ac.url;
                        var t = document.createElement('input');
                        t.type = 'hidden'; t.name = '_token'; t.value = (window.__csrf || '');
                        form.appendChild(t);
                        document.body.appendChild(form); form.submit();
                    });
                }
                barre.appendChild(btn);
            });
            bd.appendChild(barre);
        }

        var x = document.createElement('button');
        x.className = 'x'; x.setAttribute('aria-label', 'Fermer');
        x.innerHTML = '<i class="fas fa-xmark"></i>';

        el.appendChild(ic); el.appendChild(bd); el.appendChild(x);
        x.addEventListener('click', function () {
            el.classList.add('sortie'); setTimeout(function () { el.remove(); }, 300);
        });
        zone.appendChild(el);
    }

    // Démarrer le polling après un court délai pour laisser le scraper partir
    setTimeout(interroger, 5000);
})();
</script>
@endif
<script>
/*
 * Le second clic n'envoie plus rien (26/10/2026). Sur tout formulaire qui
 * écrit (POST), le premier envoi désactive ses boutons : « Valider &
 * Facturer », « → Commande », « Annuler »… cliqués deux fois établissaient
 * deux pièces. Le serveur refuse aussi le second envoi ; ceci évite de le
 * lui demander. Les boutons se réarment au retour arrière, et après 15 s si
 * la page n'a pas changé (téléchargement d'un fichier).
 */
(function () {
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || !(form instanceof HTMLFormElement)) return;
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
        if (form.target && form.target !== '_self') return;
        if (form.hasAttribute('data-envoi-libre')) return;
        if (form.dataset.verrouEnvoi === '1') { e.preventDefault(); return; }
        form.dataset.verrouEnvoi = '1';
        var boutons = Array.prototype.slice.call(form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]'));
        setTimeout(function () { boutons.forEach(function (b) { b.disabled = true; }); }, 0);
        setTimeout(function () {
            form.dataset.verrouEnvoi = '';
            boutons.forEach(function (b) { b.disabled = false; });
        }, 15000);
    });
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        document.querySelectorAll('form[data-verrou-envoi="1"]').forEach(function (form) {
            form.dataset.verrouEnvoi = '';
            form.querySelectorAll('button, input[type="submit"]').forEach(function (b) { b.disabled = false; });
        });
    });
})();
</script>
{{-- Les conditions d'utilisation mises à jour (30/11/2026, propriétaire) :
     un message à chaque utilisateur, dans l'application, au lieu d'une page à
     part. Il confirme en avoir pris connaissance ; « Plus tard » le masque
     jusqu'à la prochaine session. --}}
@php
    $__u = auth()->user();
    $__conditions = $__u && $__u->role !== 'superadmin' && !session()->has('incarnation')
        && \App\Support\Conditions::obligatoires() && !\App\Support\Conditions::acceptees($__u);
@endphp
@if($__conditions)
<div id="voile-conditions" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,.55); z-index:9999; align-items:center; justify-content:center; padding:16px;">
    <div role="dialog" aria-modal="true" aria-labelledby="titre-conditions" style="background:#fff; border-radius:16px; max-width:520px; width:100%; padding:24px; box-shadow:0 30px 60px -20px rgba(0,0,0,.45);">
        <div style="font-size:12px; font-weight:800; color:#1d4ed8; text-transform:uppercase; letter-spacing:.04em;"><i class="fas fa-bell"></i> Mise à jour</div>
        <h3 id="titre-conditions" style="margin:6px 0 10px; font-size:19px;">Nos conditions d'utilisation ont été mises à jour</h3>
        <p style="font-size:14px; color:#334155; line-height:1.6; margin:0 0 10px;">
            Les conditions d'utilisation et la politique de confidentialité de Selflow ont été revues le
            {{ \Illuminate\Support\Carbon::parse(\App\Support\Conditions::VERSION)->translatedFormat('j F Y') }}. Elles précisent notamment :
        </p>
        <ul style="font-size:13.5px; color:#334155; line-height:1.6; margin:0 0 14px; padding-left:18px;">
            <li>le timbre de quittance, appliqué aux factures lorsque la normalisation FNE est activée, et sa transmission à la DGI ;</li>
            <li>la traçabilité des créations, modifications et suppressions faites dans votre espace.</li>
        </ul>
        <form method="POST" action="{{ route('conditions.accepter') }}" data-envoi-libre>
            @csrf
            <input type="hidden" name="accepte" value="1">
            <div style="display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap;">
                <a href="{{ route('vitrine.politique') }}" target="_blank" class="btn btn-outline btn-sm">Lire les conditions</a>
                <button type="button" class="btn btn-outline btn-sm" onclick="plusTardConditions()">Plus tard</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-check"></i> J'ai pris connaissance</button>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    var cle = 'selflow_conditions_plus_tard_{{ \App\Support\Conditions::VERSION }}';
    var masque = false;
    try { masque = sessionStorage.getItem(cle) === '1'; } catch (e) {}
    if (!masque) document.getElementById('voile-conditions').style.display = 'flex';
    window.plusTardConditions = function () {
        try { sessionStorage.setItem(cle, '1'); } catch (e) {}
        document.getElementById('voile-conditions').style.display = 'none';
    };
})();
</script>
@endif
</body>
</html>

