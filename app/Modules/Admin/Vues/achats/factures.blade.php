@extends('admin::gabarits.application')
@section('titre', 'Factures · Achats')
@section('topbar_titre', 'Achats · Factures & Commandes')

@section('contenu')
<div class="page-header">
    <div>
        <h1><i class="fas fa-file-invoice-dollar"></i> Cycles d'achat</h1>
        <p>Suivi complet des demandes de prix, bons de commande et factures</p>
    </div>
    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
        @if($etapeActive === 'Facture')
            <button type="button" id="btn-actualiser-fne-achats" class="btn btn-outline" onclick="actualiserFacturesFneAchats()">
                <i class="fas fa-rotate"></i> Actualiser les factures FNE
            </button>
            <span id="statut-actualiser-fne-achats" style="font-size:12px; color:var(--text-2);" aria-live="polite"></span>
        @endif
        <a href="{{ route('admin.achats.nouveau') }}" class="btn btn-primary">
            <i class="fas fa-plus"></i> Nouvel achat
        </a>
    </div>
</div>

@include('admin::partials.kpi-factures', ['kpiFactures' => $kpiFactures ?? []])

{{-- Les onglets du cycle d'achat --}}
<div style="display:flex; gap:10px; margin-bottom:20px; border-bottom:1.5px solid var(--border); padding-bottom:12px; flex-wrap:wrap;">
    {{-- Les brouillons d'achat (30/11/2026), comme ceux des ventes. --}}
    @php
        $__nbBrouillonsAchat = \App\Support\Structure::aTable('brouillons_achat')
            ? \App\Modules\Admin\Modeles\BrouillonAchat::where('entreprise_id', auth()->user()->entreprise_id)->count() : 0;
    @endphp
    @if(Route::has('admin.achats.brouillons'))
    <a href="{{ route('admin.achats.brouillons') }}"
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; background:#fff; color:var(--text-2); border:0.5px dashed var(--border);">
        <i class="fas fa-file-pen" style="font-size:14px; color:#b45309;"></i> Brouillons
        <span style="background:#fef3c7; color:#92400e; border-radius:10px; padding:1px 8px; font-size:11.5px;">{{ $__nbBrouillonsAchat }}</span>
    </a>
    @endif
    @if(Route::has('admin.achats.recurrences'))
    <a href="{{ route('admin.achats.recurrences') }}"
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; background:#fff; color:var(--text-2); border:0.5px dashed var(--border);">
        <i class="fas fa-rotate" style="font-size:14px; color:var(--primary);"></i> Récurrences
    </a>
    @endif
    @if(Route::has('admin.achats.duplication_lot'))
    <a href="{{ route('admin.achats.recurrences') }}#lot"
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; background:#fff; color:var(--text-2); border:0.5px dashed var(--border);">
        <i class="fas fa-copy" style="font-size:14px; color:var(--primary);"></i> Dupliquer en lot
    </a>
    @endif
    <a href="{{ route('admin.achats.factures', ['etape' => 'Demande de prix']) }}" 
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; transition:all 0.2s; 
              {{ $etapeActive === 'Demande de prix' ? 'background:#0D1B3E; color:#fff;' : 'background:#fff; color:var(--text-2); border:0.5px solid var(--border);' }}">
        <i class="fas fa-file-invoice" style="font-size:14px; {{ $etapeActive === 'Demande de prix' ? 'color:#fff;' : 'color:#0D1B3E;' }}"></i>
        Demande de prix
        <span style="font-size:11px; padding:2px 8px; border-radius:20px; font-weight:800;
                     {{ $etapeActive === 'Demande de prix' ? 'background:rgba(255,255,255,0.2); color:#fff;' : 'background:var(--bg3); color:var(--primary);' }}">
            {{ $nbDP }}
        </span>
    </a>

    <a href="{{ route('admin.achats.factures', ['etape' => 'Bon de commande']) }}" 
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; transition:all 0.2s; 
              {{ $etapeActive === 'Bon de commande' ? 'background:#0D1B3E; color:#fff;' : 'background:#fff; color:var(--text-2); border:0.5px solid var(--border);' }}">
        <i class="fas fa-shopping-basket" style="font-size:14px; {{ $etapeActive === 'Bon de commande' ? 'color:#fff;' : 'color:#0D1B3E;' }}"></i>
        Bon de commande
        <span style="font-size:11px; padding:2px 8px; border-radius:20px; font-weight:800;
                     {{ $etapeActive === 'Bon de commande' ? 'background:rgba(255,255,255,0.2); color:#fff;' : 'background:var(--bg3); color:var(--primary);' }}">
            {{ $nbBC }}
        </span>
    </a>

    <a href="{{ route('admin.achats.factures', ['etape' => 'Facture']) }}" 
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; transition:all 0.2s; 
              {{ $etapeActive === 'Facture' ? 'background:#0D1B3E; color:#fff;' : 'background:#fff; color:var(--text-2); border:0.5px solid var(--border);' }}">
        <i class="fas fa-check-double" style="font-size:14px; {{ $etapeActive === 'Facture' ? 'color:#fff;' : 'color:#0D1B3E;' }}"></i>
        Facture
        <span style="font-size:11px; padding:2px 8px; border-radius:20px; font-weight:800;
                     {{ $etapeActive === 'Facture' ? 'background:rgba(255,255,255,0.2); color:#fff;' : 'background:var(--bg3); color:var(--primary);' }}">
            {{ $nbFacture }}
        </span>
    </a>
</div>

@php
    /*
     * Trois natures d'achat, trois sections. Elles ne se ressemblent pas :
     * l'une n'est jamais normalisée, l'autre est la seule que nous
     * normalisions, la troisième arrive déjà certifiée par le fournisseur.
     * Les mêler obligeait chaque ligne à expliquer ce qu'elle était.
     *
     * L'onglet BAPA n'apparaît que si l'option est cochée sur la FNE.
     */
    $sections = ['enregistrees' => ['Factures enregistrées', 'fa-file-invoice', $nbEnregistrees]];
    if ($entreprise->bapa) {
        $sections['bapa'] = ['Factures BAPA', 'fa-file-signature', $nbBapa];
    } elseif ($nbBapa > 0) {
        // L'option est décochée, mais des bordereaux existent : ils restent
        // consultables, comme des archives.
        $sections['bapa'] = ['BAPA (archives)', 'fa-box-archive', $nbBapa];
    }
    $sections['dgi'] = ['Factures achat DGI', 'fa-cloud-arrow-down', $nbDgi];
    $sections['avoirs_fournisseur'] = ['Avoirs fournisseurs FNE', 'fa-file-circle-minus', $nbAvoirsFournisseurs];
@endphp


@if($etapeActive === 'Facture')
<div style="display:flex; gap:8px; margin-bottom:18px; flex-wrap:wrap;">
    @foreach($sections as $cle => [$libelle, $icone, $compte])
    <a href="{{ route('admin.achats.factures', ['etape' => 'Facture', 'section' => $cle]) }}"
       style="display:flex; align-items:center; gap:8px; padding:8px 16px; border-radius:8px; text-decoration:none; font-weight:700; font-size:12.5px;
              {{ $section === $cle ? 'background:var(--bg3); color:var(--primary); border:1.5px solid var(--primary);' : 'background:#fff; color:var(--text-2); border:1px solid var(--border);' }}">
        <i class="fas {{ $icone }}" style="font-size:13px;"></i>
        {{ $libelle }}
        <span style="font-size:11px; padding:2px 8px; border-radius:20px; font-weight:800; background:{{ $section === $cle ? '#fff' : 'var(--bg3)' }}; color:var(--primary);">{{ $compte }}</span>
    </a>
    @endforeach
</div>

<div style="margin-bottom:16px; padding:10px 14px; border-radius:8px; font-size:12px; line-height:1.5;
            background:{{ $section === 'bapa' ? '#fff7ed' : (in_array($section, ['dgi', 'avoirs_fournisseur'], true) ? '#eff6ff' : '#f8fafc') }};
            border:1px solid {{ $section === 'bapa' ? '#fed7aa' : (in_array($section, ['dgi', 'avoirs_fournisseur'], true) ? '#bfdbfe' : 'var(--border)') }};
            color:var(--text-2);">
    @if($section === 'bapa')
        <i class="fas fa-circle-info" style="color:#c2410c;"></i>
        <strong>Le bordereau d'achat est la seule pièce d'achat que vous normalisez.</strong>
        Vous l'établissez auprès d'un producteur qui n'émet rien : c'est vous qui
        le déclarez à la DGI. Vérifiez que l'option BAPA est cochée sur votre
        espace FNE, sans quoi la plateforme le refusera.
    @elseif($section === 'dgi')
        <i class="fas fa-circle-info" style="color:var(--marque-700, #1d4ed8);"></i>
        <strong>Ces factures viennent du portail de la DGI.</strong>
        Vos fournisseurs les ont établies et certifiées ; le relevé les rapporte.
        Elles s'intègrent comme les ventes, par « Factures FNE à intégrer » : une fois
        intégrées, ce sont des achats comme les autres (stock, comptabilité, totaux des achats).
        @if(Route::has('admin.ventes.portail_fne.index'))
        <div style="margin-top:8px;">
            <a href="{{ route('admin.ventes.portail_fne.index', ['nature' => 'achat']) }}" class="btn btn-primary btn-sm"><i class="fas fa-file-import"></i> Intégrer les factures d'achat FNE</a>
        </div>
        @endif
        {{-- Écarter n'est pas supprimer : la pièce reste, et le portail la
             redéposera. Ce qu'on a mis de côté doit pouvoir revenir, sinon
             l'écartement serait une suppression déguisée. --}}
        @if(($section === 'avoirs_fournisseur' ? $nbAvoirsFournisseursEcartees : $nbEcartees) > 0 || request('statut') === 'ecartees')
            <div style="margin-top:6px;">
                @if(request('statut') === 'ecartees')
                    <a href="{{ route('admin.achats.factures', ['etape' => 'Facture', 'section' => $section]) }}" style="font-weight:700;">
                        &larr; Revenir aux factures à rapprocher
                    </a>
                @else
                    <a href="{{ route('admin.achats.factures', ['etape' => 'Facture', 'section' => $section, 'statut' => 'ecartees']) }}" style="font-weight:700;">
                        Voir les {{ $section === 'avoirs_fournisseur' ? $nbAvoirsFournisseursEcartees : $nbEcartees }} pièce(s) écartée(s)
                    </a>
                @endif
            </div>
        @endif
    @elseif($section === 'avoirs_fournisseur')
        <i class="fas fa-circle-info" style="color:var(--marque-700, #1d4ed8);"></i>
        <strong>Ces avoirs ont été émis et certifiés par vos fournisseurs sur la FNE.</strong>
        Ils sont déjà normalisés par la DGI : Selflow les récupère, les affiche et permet de les rapprocher de la facture d'achat d'origine. Aucun avoir n'est normalisé ni aucune écriture créée par ce relevé.
        <div style="margin-top:10px; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <button type="button" id="btn-actualiser-fne-avoirs-fournisseurs" class="btn btn-primary btn-sm" onclick="actualiserAvoirsFournisseursFne()">
                <i class="fas fa-rotate"></i> Actualiser les avoirs fournisseurs
            </button>
            <span id="statut-actualiser-fne-avoirs-fournisseurs" style="font-size:12px; color:var(--text-2);" aria-live="polite"></span>
        </div>
        @if($nbAvoirsFournisseursEcartees > 0 || request('statut') === 'ecartees')
            <div style="margin-top:6px;">
                @if(request('statut') === 'ecartees')
                    <a href="{{ route('admin.achats.factures', ['etape' => 'Facture', 'section' => $section]) }}" style="font-weight:700;">&larr; Revenir aux avoirs fournisseurs à rapprocher</a>
                @else
                    <a href="{{ route('admin.achats.factures', ['etape' => 'Facture', 'section' => $section, 'statut' => 'ecartees']) }}" style="font-weight:700;">Voir les {{ $nbAvoirsFournisseursEcartees }} avoir(s) fournisseur écarté(s)</a>
                @endif
            </div>
        @endif
    @else
        <i class="fas fa-circle-info" style="color:var(--text-3);"></i>
        <strong>Ces factures ne partent pas à la DGI.</strong>
        Vous les enregistrez pour suivre vos dépenses ; c'est le fournisseur qui
        certifie la sienne, pas vous. Les colonnes DGI restent donc vides : plus
        tard, elles porteront le rapprochement avec les factures relevées au portail.
    @endif
</div>
@endif

<form method="GET" action="{{ route('admin.achats.factures') }}" id="formFiltreAchats" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; margin-bottom:16px; background:#fff; border:1px solid var(--border); border-radius:12px; padding:14px 16px;">
    <input type="hidden" name="etape" value="{{ $etapeActive }}">
    <input type="hidden" name="section" value="{{ $section }}">

    <div class="form-group" style="margin-bottom:0; flex:1; min-width:200px;">
        <label class="form-label" style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); margin-bottom:4px; display:block;">Recherche</label>
        <input type="text" name="recherche" value="{{ request('recherche') }}" class="form-control" placeholder="N° facture, N° FNE, fournisseur..."
               title="Appuyez sur Entrée pour lancer la recherche" onkeydown="if (event.key === 'Enter') { event.preventDefault(); document.getElementById('formFiltreAchats').submit(); }">
    </div>
    @if($etapeActive === 'Facture')
    <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); margin-bottom:4px; display:block;">Statut</label>
        <select name="statut_filtre" class="form-control" onchange="document.getElementById('formFiltreAchats').submit();">
            <option value="">Tous</option>
            @foreach(['Payé', 'Avance', 'Crédit'] as $s)
                <option value="{{ $s }}" {{ request('statut_filtre') === $s ? 'selected' : '' }}>{{ $s }}</option>
            @endforeach
        </select>
    </div>
    {{-- Le filtre DGI n'a de sens que sur les bordereaux : eux seuls
         peuvent être normalisés ou ne pas l'être encore. --}}
    @if($section === 'bapa')
    <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); margin-bottom:4px; display:block;">Statut DGI</label>
        <select name="dgi_filtre" class="form-control" onchange="document.getElementById('formFiltreAchats').submit();">
            <option value="">Tous</option>
            <option value="oui" {{ request('dgi_filtre') === 'oui' ? 'selected' : '' }}>Normalisé (DGI)</option>
            <option value="non" {{ request('dgi_filtre') === 'non' ? 'selected' : '' }}>Non normalisé</option>
        </select>
    </div>
    @endif
    @endif
    <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); margin-bottom:4px; display:block;">Du</label>
        <input type="date" name="date_debut" value="{{ request('date_debut') }}" class="form-control" onchange="document.getElementById('formFiltreAchats').submit();">
    </div>
    <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); margin-bottom:4px; display:block;">Au</label>
        <input type="date" name="date_fin" value="{{ request('date_fin') }}" class="form-control" onchange="document.getElementById('formFiltreAchats').submit();">
    </div>
    @if(request('recherche') || request('statut_filtre') || request('dgi_filtre') || request('date_debut') || request('date_fin'))
        <a href="{{ route('admin.achats.factures', ['etape' => $etapeActive, 'section' => $section]) }}" class="btn btn-outline" style="white-space:nowrap;"><i class="fas fa-times"></i> Effacer</a>
    @endif
</form>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const champ = document.querySelector('#formFiltreAchats input[name="recherche"]');
        if (champ && champ.value) { champ.focus(); champ.setSelectionRange(champ.value.length, champ.value.length); }
    });
</script>

@php
    // La normalisation par lot n'a d'objet que sur les bordereaux : ce sont les
    // seules pièces d'achat qui partent à la plateforme. Elle s'affichait sur
    // toutes les factures, et proposait d'envoyer des pièces que la DGI n'aurait
    // pas acceptées.
    $activerSelectionGroup = ($etapeActive === 'Facture' && $section === 'bapa');

    /*
     * La colonne « Action » ne subsiste que là où il y a quelque chose à faire.
     *
     *  - sur une facture enregistrée : rien. Elle ne part pas à la DGI, et elle
     *    ne se reprend pas — le bouton n'aurait rien à commander ;
     *  - sur une facture relevée au portail : pas de normalisation — elle est
     *    déjà certifiée par son émetteur —, mais le rapprochement, lui, est un
     *    geste : rattacher, écarter, remettre. C'est pour lui que l'écran
     *    séparé des factures reçues peut disparaître ;
     *  - sur un bordereau, et aux étapes de commande : oui.
     */
    $afficherActions = ($etapeActive !== 'Facture') || $section !== 'enregistrees';
    $sectionSansDgi = ($etapeActive === 'Facture' && $section === 'enregistrees');
@endphp

@if($activerSelectionGroup)
    <div id="background-job-tracker" style="display: none; background: #fff; border: 1px solid var(--border); border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); padding: 16px; margin-bottom: 16px; position: relative;">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
            <h4 style="margin: 0; font-size: 14px; font-weight: 700; color: var(--text);">
                <i class="fas fa-rotate fa-spin" style="color: var(--primary); margin-right: 6px;"></i>
                Normalisation en cours en arrière-plan...
            </h4>
            <button type="button" onclick="annulerJobArrierePlan()" class="btn btn-sm" style="background: #fef2f2; color: #dc2626; border: 0.5px solid #fca5a5; font-size: 11px; padding: 2px 8px;">
                Annuler
            </button>
        </div>
        <div style="background: #e2e8f0; height: 8px; border-radius: 4px; overflow: hidden; margin-bottom: 6px;">
            <div id="job-progress-bar" style="background: var(--primary); width: 0%; height: 100%; transition: width 0.3s;"></div>
        </div>
        <div style="display: flex; justify-content: space-between; font-size: 11px; color: var(--text-3);">
            <span id="job-progress-text">0 / 0 factures</span>
            <span id="job-current-invoice"></span>
        </div>
    </div>
@endif

<div class="card">
    @if($activerSelectionGroup)
        <div id="batch-actions-panel" style="background: #f8fafc; border-bottom: 1px solid var(--border); padding: 12px 16px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
            <span style="font-weight: 700; color: var(--text-2); font-size: 13px;">
                <i class="fas fa-list-check" style="color: var(--primary); margin-right: 6px;"></i> 
                Actions par lot : <span id="batch-selected-count" style="color: var(--primary);">0</span> sélectionné(s) (max 15)
            </span>
            <button type="button" class="btn btn-outline btn-sm" onclick="selectFirst15NonNormalized()" style="padding: 6px 12px; font-size: 12px; font-weight: 700;">
                Sélectionner les 15 premiers
            </button>
            <button type="button" id="btn-batch-normalise" class="btn btn-success btn-sm" onclick="lancerBatchNormalisation()" style="padding: 6px 12px; font-size: 12px; font-weight: 700; color: #fff;" disabled>
                <i class="fas fa-share-nodes"></i> Normaliser la sélection
            </button>
            <button type="button" class="btn btn-sm" onclick="ouvrirModalPlanification()" style="background: var(--bg3); color: var(--primary); border: 0.5px solid var(--border); padding: 6px 12px; font-size: 12px; font-weight: 700; margin-left: auto;">
                <i class="fas fa-clock"></i> Planifier une normalisation automatique
            </button>
        </div>
    @endif
    <div class="table-wrap">
        {{-- Une facture relevée au portail suffit à faire exister le tableau :
             sans cela, une entreprise dont la DGI détient des factures mais qui
             n'a encore rien saisi lisait « aucun élément » alors qu'il y avait
             justement quelque chose à rapprocher. --}}
        @if($achats->isEmpty() && $facturesPortail->isEmpty())
        <div style="padding:48px; text-align:center; color:var(--text-3);">
            <i class="fas fa-file" style="font-size:48px; display:block; margin-bottom:12px; opacity:.2;"></i>
            @if($etapeActive !== 'Facture')
                Aucun élément disponible pour cette étape.
            @elseif($section === 'bapa')
                Aucun bordereau d'achat. Vous en établirez un depuis
                « Nouvel achat », en choisissant <strong>BAPA (DGI)</strong>.
            @elseif($section === 'avoirs_fournisseur')
                Aucun avoir fournisseur FNE récupéré pour le moment.
            @elseif($section === 'dgi')
                {{-- Le message disait « lancer node achats.js <NCC> ». C'est la
                     commande du relevé, qui n'a rien à faire sous les yeux d'un
                     commerçant : il n'a pas de terminal, et ce n'est pas à lui
                     de lancer le scraper. Ce qu'il doit savoir, c'est que la
                     DGI ne détient encore aucune facture à son nom, ou que le
                     relevé n'est pas encore passé. --}}
                Aucune facture d'achat relevée au portail de la DGI.
                Elles y apparaîtront d'elles-mêmes dès qu'un fournisseur aura
                certifié une pièce à votre nom et que le relevé sera passé.
            @else
                Aucune facture enregistrée. Saisissez-en une depuis
                « Nouvel achat », en choisissant
                <strong>Facture physique fournisseur</strong>.
            @endif
        </div>
        @else
        <table>
            <thead>
                <tr>
                    @if($activerSelectionGroup)
                    <th style="width: 40px; text-align: center; white-space: nowrap;">
                        <input type="checkbox" id="check-all-achats" onclick="toggleAllAchats(this)">
                    </th>
                    @endif
                    {{-- Colonne dynamique en fonction de l'étape active --}}
                    <th>
                        @if($etapeActive === 'Demande de prix')
                            N° Demande
                        @elseif($etapeActive === 'Bon de commande')
                            N° Bon
                        @else
                            N° Facture
                        @endif
                    </th>
                    <th>Date</th>
                    <th>Fournisseur</th>
                    <th>Point de vente</th> {{-- Tâche 1 : Ajout de la colonne Point de vente --}}
                    <th>Articles</th>
                    <th>HT</th>
                    <th>TVA</th>
                    <th>TTC</th>
                    <th>Mode</th>
                    <th>Étape</th>
                    <th style="text-align: center;">Normalisé (DGI)</th>
                    <th>Fichier DGI</th>
                    {{-- Ce que Selflow établit, avant tout passage par la
                         plateforme : le même partage que sur les ventes. --}}
                    <th>Originale</th>
                    @if($afficherActions)
                    <th>Action</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                {{-- Les factures que la DGI détient et que Selflow n'a pas encore
                     rattachées à un achat. En tête du tableau parce qu'elles
                     appellent un geste : tant qu'elles ne sont pas rapprochées,
                     la comptabilité ignore une charge que le fisc, lui, connaît.
                     Bleues, et non vertes ni oranges : ni normalisées par nous,
                     ni en attente de l'être — elles ne sont pas notre pièce. --}}
                @foreach($facturesPortail as $recue)
                @php
                    $propose = $recue->rapprochementPropose();
                @endphp
                {{-- Le style des ventes (30/11/2026) : une pièce certifiée est
                     verte, avec la pastille « Oui ». Les colonnes restent
                     celles des achats. --}}
                <tr style="background:#ecfdf5; border-left:4px solid #10b981;">
                    @if($activerSelectionGroup)
                    <td style="text-align: center; white-space: nowrap;">
                        <i class="fas fa-check-circle" style="color: #10b981;" title="Facture déjà certifiée par le fournisseur"></i>
                    </td>
                    @endif
                    <td style="font-weight:700; color:var(--primary); white-space: nowrap;">
                        {{ $recue->reference }}
                        <span style="display:block; font-size:10px; font-weight:700; color:var(--text-3); text-transform:uppercase; letter-spacing:.03em;">Portail DGI</span>
                    </td>
                    <td style="white-space: nowrap;">{{ $recue->date_facture?->format('d/m/Y') ?? '—' }}</td>
                    <td style="white-space: nowrap;">
                        {{ $recue->emetteur_nom ?: '—' }}
                        @if($recue->emetteur_ncc)
                            <span style="display:block; font-size:11px; color:var(--text-3);">NCC {{ $recue->emetteur_ncc }}</span>
                        @endif
                    </td>
                    <td>
                        @if($recue->pointDeVente)
                            <span style="font-weight:500; color:var(--text-2);"><i class="fas fa-store" style="font-size:11px; margin-right:4px;"></i>{{ $recue->pointDeVente->nom }}</span>
                        @else
                            {{-- Le portail ne dit pas de quel site relève une
                                 facture reçue — son `clientPointOfSale` décrit
                                 l'émetteur. C'est donc une décision, et on la
                                 demande plutôt que de la deviner. --}}
                            <form method="POST" action="{{ route('admin.achats.factures_recues.affecter', $recue) }}" style="margin:0;">
                                @csrf
                                <select name="point_de_vente_id" onchange="this.form.submit()"
                                        style="font-size:11px; padding:3px 6px; border:1px solid #bfdbfe; border-radius:6px; background:#fff; color:var(--marque-700, #1d4ed8); font-weight:600; max-width:160px;"
                                        title="Ranger cette facture sous un site : le portail ne le dit pas.">
                                    <option value="">à affecter…</option>
                                    @foreach($sitesDisponibles as $site)
                                        <option value="{{ $site->id }}">{{ $site->nom }}</option>
                                    @endforeach
                                </select>
                            </form>
                        @endif
                    </td>
                    <td style="color:var(--text-2); white-space: nowrap;">{{ $recue->lignes->count() }}</td>
                    @php
                        $__t = $recue->totaux();
                        $__modes = ['cash' => 'Espèces', 'mobile-money' => 'Mobile Money', 'mobilemoney' => 'Mobile Money', 'card' => 'Carte', 'transfer' => 'Virement', 'check' => 'Chèque', 'deferred' => 'Crédit'];
                    @endphp
                    <td style="font-weight:500; color:var(--text-2); white-space: nowrap;">{{ number_format($__t['ht'], 0, ',', ' ') }} F</td>
                    <td style="font-weight:500; color:var(--text-2); white-space: nowrap;">{{ number_format($__t['tva'], 0, ',', ' ') }} F</td>
                    <td style="font-weight:700; color:var(--text); white-space: nowrap;">{{ number_format($__t['ttc'], 0, ',', ' ') }} F</td>
                    <td style="white-space: nowrap;">{{ $__modes[strtolower(trim((string) $recue->moyen_paiement))] ?? ($recue->moyen_paiement ?: '—') }}</td>
                    <td style="white-space: nowrap;">
                        @if($recue->achat_id)
                            <span style="background:#e6fdf5; color:#0f766e; padding:4px 10px; border-radius:20px; font-weight:700;">Intégrée</span>
                        @else
                            <span style="background:#fffbeb; color:#92400e; padding:4px 10px; border-radius:20px; font-weight:700;">À intégrer</span>
                        @endif
                        <div style="font-size:11px; color:var(--text-3); margin-top:3px;">{{ $recue->libelleDuSousType() }}</div>
                    </td>
                    <td style="text-align: center; white-space: nowrap;">
                        {{-- Certifiée, par le fournisseur : « Oui », comme une vente
                             normalisée ; le titre dit qui l'a certifiée. --}}
                        <span style="background:#dcfce7; color:#15803d; border:1px solid #86efac; padding:4px 10px; border-radius:20px; font-weight:800; font-size:12px; display:inline-flex; align-items:center; gap:5px;" title="Pièce certifiée par le fournisseur et détenue par la DGI">
                            <i class="fas fa-check-circle" style="color:#16a34a;"></i> Oui
                        </span>
                    </td>
                    <td>
                        @php
                            // Le relevé ne rend pas d'adresse toute faite,
                            // contrairement à la réponse de certification de nos
                            // propres pièces : elle se reconstruit à partir du
                            // code de vérification. Sans cela, ces deux boutons
                            // restaient vides sur une pièce pourtant consultable.
                            $verifUrl = $recue->urlDeVerification();
                        @endphp
                        <div style="display:flex; gap:6px; align-items:center;">
                            @if($verifUrl)
                                <a href="{{ $verifUrl }}" target="_blank" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Voir la pièce chez la DGI, qui la détient">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="{{ $verifUrl }}" target="_blank" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Ouvrir la page de vérification DGI de cette pièce">
                                    <i class="fas fa-download"></i>
                                </a>
                            @else
                                <button type="button" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px; opacity:.5; cursor:not-allowed;" title="Le relevé ne porte aucun code de vérification pour cette pièce" disabled>
                                    <i class="fas fa-eye"></i>
                                </button>
                                <button type="button" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px; opacity:.5; cursor:not-allowed;" title="Le relevé ne porte aucun code de vérification pour cette pièce" disabled>
                                    <i class="fas fa-download"></i>
                                </button>
                            @endif
                        </div>
                    </td>
                    <td>
                        <div style="display:flex; gap:6px; align-items:center;">
                            {{-- La pièce se lit comme n'importe quelle autre, au
                                 lieu de n'être qu'une ligne de tableau.

                                 Le document de la DGI quand le scraper l'a
                                 rapporté, la reconstruction de Selflow sinon :
                                 lire une facture reçue ne doit plus demander
                                 d'aller l'exporter du portail à la main. --}}
                            @if($recue->pdfDisponible())
                                <a href="{{ route('admin.achats.factures_recues.pdf', $recue) }}" target="_blank" class="btn btn-primary btn-sm"
                                   title="Le document de la DGI, tel que le fournisseur l'a établi">
                                    <i class="fas fa-file-pdf"></i> Voir
                                </a>
                            @else
                                <a href="{{ route('admin.achats.factures_recues.imprimer', $recue) }}" class="btn btn-primary btn-sm"
                                   title="Reconstitué du relevé : le document de la DGI n'a pas encore été rapporté">
                                    <i class="fas fa-eye"></i> Voir
                                </a>
                            @endif

                            @if($recue->achat_id)
                                <span style="display:inline-flex; align-items:center; gap:5px; color:#047857; font-size:11px; font-weight:800;">
                                    <i class="fas fa-link"></i> Intégrée : achat
                                    {{ $recue->achat?->numero_facture ?? 'associé' }}
                                </span>
                                <form method="POST" action="{{ route('admin.achats.factures_recues.detacher', $recue) }}" style="display:inline; margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-outline btn-sm" style="font-size:11px; padding:4px 8px;"
                                            onclick="return confirm('Détacher cette pièce de son achat ?');">
                                        <i class="fas fa-link-slash"></i> Détacher
                                    </button>
                                </form>
                            @elseif($recue->subtype === 'refund' && $propose['fournisseur'])
                                @php
                                    $candidatsAvoir = $achatsCandidatsParFournisseur->get($propose['fournisseur']->id, collect());
                                @endphp
                                @if($candidatsAvoir->isNotEmpty())
                                    <form method="POST" action="{{ route('admin.achats.factures_recues.rattacher', $recue) }}" style="display:flex; gap:5px; align-items:center; margin:0;">
                                        @csrf
                                        <select name="achat_id" required style="max-width:260px; font-size:11px; padding:5px; border:1px solid #bfdbfe; border-radius:6px; background:#fff;">
                                            <option value="">Choisir la facture d'achat d'origine…</option>
                                            @foreach($candidatsAvoir as $candidatAvoir)
                                                <option value="{{ $candidatAvoir->id }}" @selected($propose['achat']?->id === $candidatAvoir->id)>
                                                    {{ $candidatAvoir->numero_facture }} · {{ $candidatAvoir->date_achat?->format('d/m/Y') ?? 'Date inconnue' }} · {{ number_format((float) $candidatAvoir->montant_ttc, 0, ',', ' ') }} F
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm" style="font-size:11px; padding:4px 8px;">
                                            <i class="fas fa-link"></i> Rapprocher
                                        </button>
                                    </form>
                                @else
                                    <a href="{{ route('admin.ventes.portail_fne.index', ['facture' => $recue->id]) }}" class="btn btn-primary btn-sm" style="font-size:11px; padding:4px 8px;"
                                       title="Intégrer cet avoir par « Factures FNE à intégrer », comme les ventes">
                                        <i class="fas fa-file-import"></i> Intégrer
                                    </a>
                                @endif
                            @elseif($propose['achat'])
                                <form method="POST" action="{{ route('admin.achats.factures_recues.rattacher', $recue) }}" style="display:inline; margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-sm" style="font-size:11px; padding:4px 8px;"
                                            title="Rattacher à l'achat {{ $propose['achat']->numero_facture }}@if($propose['ecart_ttc']) — écart de {{ number_format((float) $propose['ecart_ttc'], 0, ',', ' ') }} F sur le TTC @endif">
                                        <i class="fas fa-link"></i> Rattacher
                                    </button>
                                </form>
                                @if($propose['ecart_ttc'])
                                    <span style="font-size:11px; color:var(--danger); font-weight:700;" title="Le montant de l'achat saisi diffère de celui que la DGI détient">
                                        écart {{ number_format((float) $propose['ecart_ttc'], 0, ',', ' ') }} F
                                    </span>
                                @endif
                            @elseif(!$propose['fournisseur'])
                                <a href="{{ route('admin.ventes.portail_fne.index', ['facture' => $recue->id]) }}" class="btn btn-primary btn-sm" style="font-size:11px; padding:4px 8px;"
                                   title="Le fournisseur sera créé avec son NCC à l'intégration.">
                                    <i class="fas fa-file-import"></i> Intégrer
                                </a>
                            @else
                                {{-- Le même parcours que les ventes (30/11/2026) : l'achat
                                     naît de l'intégration, pas d'une saisie à côté. --}}
                                <a href="{{ route('admin.ventes.portail_fne.index', ['facture' => $recue->id]) }}" class="btn btn-primary btn-sm" style="font-size:11px; padding:4px 8px;"
                                   title="Intégrer cette facture par « Factures FNE à intégrer » : elle devient un achat (stock, comptabilité, totaux).">
                                    <i class="fas fa-file-import"></i> Intégrer
                                </a>
                            @endif
                            @if($recue->statut_rapprochement === \App\Modules\Admin\Modeles\PortailFneFactureRecue::ECARTEE)
                            {{-- La remettre. C'est le seul geste qui compte sur
                                 une pièce écartée, et il n'existait que sur
                                 l'écran séparé. --}}
                            <form method="POST" action="{{ route('admin.achats.factures_recues.reintegrer', $recue) }}" style="display:inline; margin:0;">
                                @csrf
                                <button type="submit" class="btn btn-outline btn-sm" style="font-size:11px; padding:4px 8px;"
                                        title="Remettre cette pièce parmi les factures à rapprocher">
                                    <i class="fas fa-rotate-left"></i> Remettre
                                </button>
                            </form>
                            @else
                            {{-- Confirmation, parce que le geste était à sens
                                 unique et tenait à une icône : le 07/09/2026 la
                                 seule facture réelle du dossier a disparu de
                                 tous les écrans d'un clic, et il a fallu la base
                                 pour comprendre pourquoi. --}}
                            <form method="POST" action="{{ route('admin.achats.factures_recues.ecarter', $recue) }}" style="display:inline; margin:0;"
                                  onsubmit="return confirm('Écarter {{ $recue->reference }} ?\n\nElle disparaîtra de cet écran et du registre FNE. Vous pourrez la remettre depuis cette même section.');">
                                @csrf
                                <button type="submit" class="btn btn-outline btn-sm" style="font-size:11px; padding:4px 8px; color:var(--text-3);"
                                        title="Écarter cette pièce : elle ne remontera plus ici, sans être supprimée">
                                    <i class="fas fa-eye-slash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach

                @foreach($achats as $achat)
                <tr @if($achat->normalise) style="background:#ecfdf5; border-left:4px solid #10b981;" @else style="background:#fffbeb; border-left:4px solid #f59e0b;" @endif>
                    @if($activerSelectionGroup)
                    <td style="text-align: center; white-space: nowrap;">
                        @if(!$achat->normalise)
                            <input type="checkbox" class="achat-checkbox" value="{{ $achat->id }}" onchange="onAchatCheckboxChange(this)">
                        @else
                            <i class="fas fa-check-circle" style="color: #10b981;" title="Facture déjà normalisée"></i>
                        @endif
                    </td>
                    @endif
                    <td style="font-weight:700; color:var(--info);">{{ $achat->numero_facture }}</td>
                    <td>{{ \Carbon\Carbon::parse($achat->date_achat)->format('d/m/Y') }}</td>
                    <td style="font-weight:600;">{{ $achat->fournisseur->nom }}</td>
                    <td style="font-weight:500; color:var(--text-2);"><i class="fas fa-store" style="font-size:11px; margin-right:4px;"></i>{{ $achat->pointDeVente->nom }}</td>
                    <td style="color:var(--text-2);">{{ $achat->details->count() }}</td>
                    <td>{{ number_format($achat->montant_ht, 0, ',', ' ') }} F</td>
                    <td>{{ number_format($achat->montant_tva, 0, ',', ' ') }} F</td>
                    <td style="font-weight:700; color:var(--danger);">{{ number_format($achat->montant_ttc, 0, ',', ' ') }} F</td>
                    <td>{{ $achat->mode_paiement }}</td>
                    <td>
                        @if($achat->statut === 'En attente B2B')
                            <span class="badge" style="background:#fff7ed; color:#ea580c; padding:4px 10px; border-radius:20px; font-weight:700; border:1px solid rgba(234,88,12,0.2);">Attente B2B</span>
                        @elseif($achat->etape === 'Demande de prix')
                            <span class="badge" style="background:#fffbeb; color:#d97706; padding:4px 10px; border-radius:20px; font-weight:700;">Demande de prix</span>
                        @elseif($achat->etape === 'Bon de commande')
                            <span class="badge" style="background:#eff6ff; color:var(--marque-600, #2563eb); padding:4px 10px; border-radius:20px; font-weight:700;">Bon de commande</span>
                        @else
                            <span class="badge" style="background:#e6fdf5; color:#059669; padding:4px 10px; border-radius:20px; font-weight:700;">Facture</span>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        @if($sectionSansDgi)
                            {{-- Rien à dire, et le dire ainsi. Cette facture
                                 n'est pas la nôtre : c'est le fournisseur qui
                                 la certifie. Le rapprochement avec les pièces
                                 relevées au portail viendra plus tard, et c'est
                                 lui qui remplira cette colonne. --}}
                            <span style="color:var(--text-3); font-size:12px;" title="Cette facture ne part pas à la DGI : c'est votre fournisseur qui certifie la sienne.">Aucune donnée</span>
                        @elseif($achat->normalise)
                            <span style="background:#dcfce7; color:#15803d; border:1px solid #86efac; padding:4px 10px; border-radius:20px; font-weight:800; font-size:12px; display:inline-flex; align-items:center; gap:5px;" title="Facture normalisée avec succès par la DGI">
                                <i class="fas fa-check-circle" style="color:#16a34a;"></i> Oui
                            </span>
                        @elseif($achat->estBapa() && $achat->etape === 'Facture')
                            {{-- Le bordereau attend la main qui le normalisera :
                                 il n'y a pas d'envoi automatique à l'achat. --}}
                            <span style="background:#f8fafc; color:#475569; border:1px solid #cbd5e1; padding:4px 10px; border-radius:20px; font-weight:700; font-size:12px; display:inline-flex; align-items:center; gap:5px;" title="Le bordereau se normalise par le bouton « Normaliser ».">
                                <i class="fas fa-hourglass-half" style="font-size:11px;"></i> En attente
                            </span>
                        @else
                            {{-- Une facture d'achat ordinaire ne part jamais à la
                                 DGI : c'est le fournisseur qui l'a certifiée. La
                                 roue qui tournait ici annonçait indéfiniment un
                                 envoi qui n'existait pas. --}}
                            <span style="color:var(--text-3); font-size:12px;" title="Seul le bordereau d'achat (BAPA) se normalise à l'achat : la facture du fournisseur est certifiée par lui.">—</span>
                        @endif
                    </td>
                    <td>
                        @php
                            $dgiVoirUrl = $achat->fichier_fne_pdf_url;
                        @endphp
                        @if($sectionSansDgi)
                            <span style="color:var(--text-3); font-size:12px;">Aucune donnée</span>
                        @else
                        {{-- Le même partage qu'aux ventes : le document rendu
                             par la plateforme, à voir et à emporter. --}}
                        <div style="display:flex; gap:6px; align-items:center;">
                            <span style="font-size:10px; color:var(--text-3); width:62px;">Bordereau</span>
                            @if($dgiVoirUrl)
                                <a href="{{ $dgiVoirUrl }}" target="_blank" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Voir le document DGI">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="{{ $dgiVoirUrl }}" target="_blank" download class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Télécharger le fichier DGI">
                                    <i class="fas fa-download"></i>
                                </a>
                            @else
                                <span style="color:var(--text-3); font-size:11px;" title="La plateforme n'a rendu aucun fichier">—</span>
                            @endif
                        </div>
                        @endif
                    </td>
                    {{-- « Originale » : les documents établis par Selflow. Ce
                         ne sont pas des actions, et ils encombraient la colonne
                         qui en porte. --}}
                    <td>
                        <div style="display:flex; gap:6px; align-items:center;">
                            <a href="{{ route('admin.achats.imprimer', $achat) }}" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Voir la facture d'achat établie par Selflow">
                                <i class="fas fa-file-invoice"></i> Facture
                            </a>
                            @if($achat->estBapa() && $achat->etape === 'Facture')
                                <a href="{{ route('admin.achats.bapa', $achat) }}" class="btn btn-outline btn-sm" style="color:var(--danger); border-color:var(--danger); font-size:11px; padding:4px 8px;" title="Bordereau d'achat de produits agricoles">
                                    <i class="fas fa-file-lines"></i> BAPA
                                </a>
                            @endif
                        </div>
                    </td>

                    @if($afficherActions)
                    <td>
                        <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                            {{-- Le geste suivant de la pièce, dans l'ordre de l'achat
                                 (retest d'octobre 2026 : la colonne était vide pour
                                 les demandes de prix et les commandes). --}}
                            {{-- Une pièce née d'une négociation B2B suit le parcours B2B :
                                 c'est le fournisseur qui confirme, livre et facture. --}}
                            @if($achat->estAnnulee())
                                {{-- Demande de prix ou commande annulée (26/10/2026). --}}
                                <div style="white-space:normal; max-width:220px;">
                                    <span class="badge" style="background:#dc2626; color:#fff; font-weight:700; font-size:11px; padding:4px 8px; border-radius:6px;">
                                        <i class="fas fa-ban"></i> Annulée
                                    </span>
                                    @if($achat->motif_annulation ?? null)
                                        <div style="font-size:11px; color:#b91c1c; margin-top:4px;">Motif : {{ $achat->motif_annulation }}</div>
                                    @endif
                                </div>
                            @elseif($achat->b2b_negotiation_id && $achat->etape !== 'Facture' && $achat->statut !== 'En attente B2B')
                                <a href="{{ route('admin.b2b.client.voir', \App\Modules\Admin\Modeles\B2bNegotiation::find($achat->b2b_negotiation_id)) }}" class="btn btn-sm btn-outline" style="font-weight:700; font-size:11px; padding:4px 8px; text-decoration:none;">
                                    <i class="fas fa-comments-dollar"></i> Suivre en B2B
                                </a>
                            @elseif($achat->etape === 'Demande de prix' && $achat->statut !== 'En attente B2B')
                                <form method="POST" action="{{ route('admin.achats.confirmer', $achat) }}" style="display:inline; margin:0;"
                                      onsubmit="return confirm('Confirmer la commande {{ $achat->numero_facture }} ? La demande de prix devient un bon de commande.');">
                                    @csrf
                                    <button type="submit" class="btn btn-sm" style="font-weight:700; font-size:11px; padding:4px 8px; background:var(--warning); color:#fff; border:none;" title="La demande de prix est acceptée : elle devient un bon de commande">
                                        <i class="fas fa-check-circle"></i> Confirmer la commande
                                    </button>
                                </form>
                            @elseif($achat->etape === 'Bon de commande' && $achat->statut !== 'En attente B2B')
                                <a href="{{ route('admin.achats.imprimer', $achat) }}?facturer=1" class="btn btn-sm" style="font-weight:700; font-size:11px; padding:4px 8px; background:#10b981; color:#fff; border:none; text-decoration:none;" title="La livraison est reçue : établir la facture">
                                    <i class="fas fa-file-invoice-dollar"></i> Facturer
                                </a>
                            @endif

                            {{-- Annuler une demande de prix ou une commande dont rien
                                 n'est reçu (26/10/2026) : l'administrateur d'office,
                                 les autres sur habilitation. --}}
                            @if(!$achat->estAnnulee() && in_array($achat->etape, ['Demande de prix', 'Bon de commande'], true)
                                && $achat->statut !== 'En attente B2B' && !$achat->b2b_negotiation_id && $achat->rienNEstRecu()
                                && ($peutAnnulerAchat ??= \App\Modules\Authentification\Regles\Habilitations::ouvre(Auth::user(), 'admin.achats.annuler_commande')))
                                <form method="POST" action="{{ route('admin.achats.annuler_commande', $achat) }}" style="display:inline; margin:0;"
                                      class="form-annuler-achat"
                                      onsubmit="var m = prompt('Motif de l\'annulation de {{ $achat->numero_facture }} ?'); if (!m || !m.trim()) return false; this.motif.value = m.trim(); return true;">
                                    @csrf
                                    <input type="hidden" name="motif" value="">
                                    <button type="submit" class="btn btn-sm" style="background:#fef2f2; color:#dc2626; border:0.5px solid #fca5a5; font-weight:700; font-size:11px; padding:4px 8px;" title="Annuler ce document">
                                        <i class="fas fa-ban"></i> Annuler
                                    </button>
                                </form>
                            @endif

                            {{-- Dupliquer (30/11/2026) : le nouvel achat s'ouvre avec tout repris. --}}
                            @if($achat->details->isNotEmpty())
                                <form method="POST" action="{{ route('admin.achats.dupliquer', $achat) }}" style="display:inline; margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-sm" style="background:#fff; color:#0D1B3E; border:0.5px solid var(--border); font-size:11px; padding:4px 8px;" title="Ouvrir un nouvel achat avec les mêmes éléments">
                                        <i class="fas fa-copy"></i> Dupliquer
                                    </button>
                                </form>
                            @endif

                            {{-- Supprimer une facture d'achat saisie par erreur : l'administrateur
                                 seulement, jamais une pièce certifiée (30/11/2026). --}}
                            @if(Auth::user()->role === 'admin' && $achat->etape === 'Facture' && !$achat->normalise)
                                <form method="POST" action="{{ route('admin.achats.supprimer_facture', $achat) }}" style="display:inline; margin:0;"
                                      onsubmit="return confirm('Supprimer définitivement la facture {{ $achat->numero_facture }} ? Le stock sera remis en place, les écritures et les règlements supprimés. L\'action est tracée.');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm" style="background:#fff; color:#991b1b; border:0.5px solid #fca5a5; font-size:11px; padding:4px 8px;" title="Supprimer cette facture (erreur de saisie)">
                                        <i class="fas fa-trash"></i> Supprimer
                                    </button>
                                </form>
                            @endif

                            @if($achat->etape === 'Facture' && $achat->estInformative())
                                <span style="font-size:11px; color:var(--marque-700, #1d4ed8); font-weight:700;" title="Facture déclarée par le fournisseur : l'écriture vient de la facture certifiée récupérée de la FNE.">
                                    <i class="fas fa-circle-info"></i> Informative
                                </span>
                            @endif

                            {{-- Normalisation manuelle (BAPA uniquement) --}}
                            @if(!$achat->normalise && $achat->etape === 'Facture' && $achat->estBapa())
                                <form method="POST" action="{{ route('admin.achats.normaliser', $achat) }}" style="display:inline; margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-success btn-sm" style="font-weight:700; font-size:11px; padding:4px 8px;" title="Normaliser manuellement auprès de la DGI BAPA">
                                        <i class="fas fa-share-nodes"></i> Normaliser
                                    </button>
                                </form>
                            @endif

                            @if($achat->statut === 'En attente B2B')
                                <form method="POST" action="{{ route('admin.b2b.achat.accepter', $achat) }}" style="display:inline; margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-success btn-sm" style="font-weight:700; font-size:11px; padding:4px 8px;" title="Accepter la livraison et comptabiliser l'achat">
                                        <i class="fas fa-check-double"></i> Réceptionner B2B
                                    </button>
                                </form>
                            @endif

                            @if(in_array($achat->etape, ['Demande de prix', 'Bon de commande']) && !empty($achat->fournisseur?->ncc))
                                @php
                                    $dejaEnvoyeB2b = \App\Modules\Admin\Modeles\B2bNegotiation::where('reference_commande', $achat->numero_facture)->exists();
                                @endphp
                                @if(!$dejaEnvoyeB2b)
                                    <form method="POST" action="{{ route('admin.achats.transmettre_b2b', $achat) }}" style="display:inline; margin:0;">
                                        @csrf
                                        <button type="submit" class="btn btn-outline btn-sm" style="font-size:11px; padding:4px 8px; border-color:var(--primary); color:var(--primary);" title="Transmettre cette demande en B2B (Inter-Entreprise)">
                                            <i class="fas fa-paper-plane"></i> Transmettre B2B
                                        </button>
                                    </form>
                                @else
                                    <span style="font-size:11px; color:var(--success); font-weight:700;"><i class="fas fa-check-circle"></i> B2B Envoyé</span>
                                @endif
                            @endif
                        </div>
                    </td>
                    @endif
                </tr>
                @endforeach
            </tbody>
        </table>
        <div style="padding: 0 16px;">{{ $achats->appends(request()->query())->links() }}</div>
        @endif
    </div>
</div>
{{-- Le modal « Créer une facture d'avoir » vivait ici, avec ses quatre cents
     lignes de script. Retiré le 25/09/2026 à la demande du propriétaire :
     **un acheteur n'établit pas l'avoir de son fournisseur.** La DGI ne le
     prévoit pas — la plateforme ne certifie l'avoir que du côté de celui qui a
     émis la facture —, et Selflow offrait donc un document que rien ne rendait
     opposable. Les avoirs déjà enregistrés restent en base : ils sortent des
     listes, ils ne sont pas détruits. --}}

@if($activerSelectionGroup)
<script>
let selectedAchatIds = [];

function toggleAllAchats(master) {
    const checkboxes = document.querySelectorAll('.achat-checkbox');
    let count = 0;
    checkboxes.forEach(cb => {
        if (master.checked) {
            if (count < 15) {
                cb.checked = true;
                count++;
            } else {
                cb.checked = false;
            }
        } else {
            cb.checked = false;
        }
    });
    
    if (master.checked && checkboxes.length > 15) {
        alert("La normalisation par lot est limitée à 15 factures maximum. Seules les 15 premières ont été sélectionnées.");
    }
    
    updateSelectedAchatsCount();
}

function onAchatCheckboxChange(cb) {
    const checked = document.querySelectorAll('.achat-checkbox:checked');
    if (checked.length > 15) {
        alert("Vous ne pouvez pas sélectionner plus de 15 factures pour la normalisation par lot.");
        cb.checked = false;
    }
    updateSelectedAchatsCount();
}

function updateSelectedAchatsCount() {
    const checked = document.querySelectorAll('.achat-checkbox:checked');
    selectedAchatIds = Array.from(checked).map(cb => cb.value);
    
    document.getElementById('batch-selected-count').textContent = selectedAchatIds.length;
    const btn = document.getElementById('btn-batch-normalise');
    btn.disabled = selectedAchatIds.length === 0;
}

function selectFirst15NonNormalized() {
    document.querySelectorAll('.achat-checkbox').forEach(cb => cb.checked = false);
    
    const checkboxes = document.querySelectorAll('.achat-checkbox');
    let count = 0;
    for (let i = 0; i < checkboxes.length; i++) {
        if (count < 15) {
            checkboxes[i].checked = true;
            count++;
        } else {
            break;
        }
    }
    
    updateSelectedAchatsCount();
}

function lancerBatchNormalisation() {
    if (selectedAchatIds.length === 0) return;
    
    const btn = document.getElementById('btn-batch-normalise');
    const oldHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Traitement...';
    
    fetch("{{ route('admin.fne.batch_normaliser') }}", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": "{{ csrf_token() }}"
        },
        body: JSON.stringify({
            ids: selectedAchatIds,
            flux: 'achats'
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.manquants && window.afficherNormalisationImpossible) {
            window.afficherNormalisationImpossible(data.manquants);
            btn.disabled = false;
            btn.innerHTML = oldHtml;
            return;
        }
        if (data.success) {
            alert(`Succès ! ${data.success_count} facture(s) d'achat normalisée(s) avec succès.`);
            window.location.reload();
        } else {
            const errorMsg = data.errors && data.errors.length > 0 ? data.errors.join('\n') : (data.message ?? 'Une erreur est survenue.');
            alert(`Traitement arrêté. ${data.success_count} facture(s) traitée(s) avant l'erreur suivante :\n\n${errorMsg}`);
            window.location.reload();
        }
    })
    .catch(err => {
        alert("Erreur de connexion lors du traitement par lot : " + err.message);
        btn.disabled = false;
        btn.innerHTML = oldHtml;
    });
}

function ouvrirModalPlanification() {
    document.getElementById('modal-planifier-fne').style.display = 'flex';
}

function fermerModalPlanification() {
    document.getElementById('modal-planifier-fne').style.display = 'none';
    document.getElementById('modal-error-msg').style.display = 'none';
}

function soumettrePlanification(e) {
    e.preventDefault();
    const form = e.target;
    const formData = new FormData(form);
    
    const errorDiv = document.getElementById('modal-error-msg');
    errorDiv.style.display = 'none';
    
    const submitBtn = form.querySelector('button[type="submit"]');
    submitBtn.disabled = true;
    submitBtn.textContent = 'Lancement...';
    
    fetch("{{ route('admin.fne.schedule_batch') }}", {
        method: "POST",
        headers: {
            "X-CSRF-TOKEN": "{{ csrf_token() }}"
        },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            fermerModalPlanification();
            startPollingJobStatus();
        } else {
            errorDiv.textContent = data.message ?? 'Erreur lors du lancement.';
            errorDiv.style.display = 'block';
            submitBtn.disabled = false;
            submitBtn.textContent = 'Lancer le traitement';
        }
    })
    .catch(err => {
        errorDiv.textContent = "Erreur de connexion : " + err.message;
        errorDiv.style.display = 'block';
        submitBtn.disabled = false;
        submitBtn.textContent = 'Lancer le traitement';
    });
}

let jobPollInterval = null;

function startPollingJobStatus() {
    const tracker = document.getElementById('background-job-tracker');
    tracker.style.display = 'block';
    
    if (jobPollInterval) clearInterval(jobPollInterval);
    jobPollInterval = setInterval(pollJobStatus, 2000);
    pollJobStatus();
}

function pollJobStatus() {
    fetch("{{ route('admin.fne.batch_status') }}")
    .then(r => r.json())
    .then(data => {
        const tracker = document.getElementById('background-job-tracker');
        
        if (data.status === 'idle') {
            tracker.style.display = 'none';
            clearInterval(jobPollInterval);
            return;
        }
        
        tracker.style.display = 'block';
        
        const total = data.total_to_process ?? 0;
        const processed = data.processed_count ?? 0;
        const percent = total > 0 ? Math.round((processed / total) * 100) : 0;
        
        document.getElementById('job-progress-bar').style.width = percent + '%';
        document.getElementById('job-progress-text').textContent = `${processed} / ${total} facture(s) normalisée(s) (${percent}%)`;
        document.getElementById('job-current-invoice').textContent = data.current_invoice ? `En cours : ${data.current_invoice}` : '';
        
        if (data.status === 'completed') {
            clearInterval(jobPollInterval);
            setTimeout(() => {
                alert("Normalisation en arrière-plan terminée avec succès !");
                window.location.reload();
            }, 1000);
        } else if (data.status === 'failed') {
            clearInterval(jobPollInterval);
            setTimeout(() => {
                alert(`Normalisation en arrière-plan arrêtée en raison de l'erreur suivante :\n\n${data.error}`);
                window.location.reload();
            }, 1000);
        } else if (data.status === 'cancelled') {
            clearInterval(jobPollInterval);
            setTimeout(() => {
                alert("Normalisation en arrière-plan annulée par l'utilisateur.");
                window.location.reload();
            }, 1000);
        }
    })
    .catch(err => {
        console.error("Erreur lors de la récupération du statut :", err);
    });
}

function annulerJobArrierePlan() {
    if (!confirm("Annuler le traitement en cours ? La normalisation s'arrêtera après la facture en cours de traitement.")) return;
    
    fetch("{{ route('admin.fne.batch_status') }}?cancel=1")
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            pollJobStatus();
        }
    });
}

document.addEventListener('DOMContentLoaded', () => {
    fetch("{{ route('admin.fne.batch_status') }}")
    .then(r => r.json())
    .then(data => {
        if (data && data.status === 'running') {
            startPollingJobStatus();
        }
    });
});
</script>

<div id="modal-planifier-fne" class="modal-backdrop" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center; backdrop-filter: blur(4px);">
    <div style="background: #fff; border-radius: 12px; width: 100%; max-width: 450px; box-shadow: 0 10px 25px rgba(0,0,0,0.15); overflow: hidden; animation: modalFadeIn 0.3s;">
        <div style="padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; background: var(--bg2);">
            <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: var(--text);"><i class="fas fa-clock" style="margin-right: 6px; color: var(--primary);"></i> Planifier la normalisation</h3>
            <button type="button" onclick="fermerModalPlanification()" style="background: none; border: none; font-size: 20px; color: var(--text-3); cursor: pointer;"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-planifier-fne" onsubmit="soumettrePlanification(event)">
            @csrf
            <input type="hidden" name="flux" value="achats">
            <div style="padding: 20px;">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 700; margin-bottom: 6px;">Date de début</label>
                    <input type="date" name="date_debut" class="form-control" required value="{{ date('Y-m-01') }}">
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 700; margin-bottom: 6px;">Date de fin</label>
                    <input type="date" name="date_fin" class="form-control" required value="{{ date('Y-m-d') }}">
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 700; margin-bottom: 6px;">Nombre maximum à normaliser</label>
                    <input type="number" name="batch_size" class="form-control" required min="1" max="100" value="15">
                    <span style="font-size: 11px; color: var(--text-3);">Taille maximale du lot à traiter en arrière-plan.</span>
                </div>
                <div id="modal-error-msg" style="display: none; background: #fef2f2; color: #dc2626; padding: 10px; border-radius: 6px; font-size: 12px; margin-top: 10px;"></div>
            </div>
            <div style="padding: 14px 20px; border-top: 1px solid var(--border); display: flex; gap: 10px; justify-content: flex-end; background: var(--bg2);">
                <button type="button" class="btn btn-outline" onclick="fermerModalPlanification()">Annuler</button>
                <button type="submit" class="btn btn-primary">Lancer le traitement</button>
            </div>
        </form>
    </div>
</div>

<style>
@keyframes modalFadeIn {
    from { opacity: 0; transform: translateY(-20px); }
    to { opacity: 1; transform: translateY(0); }
}
</style>
@endif

<script>
const cleSuiviFneAchats = 'selflow:fne:actualisation:achats';
async function suivreActualisationFneAchats() {
    const bouton = document.getElementById('btn-actualiser-fne-achats');
    const statut = document.getElementById('statut-actualiser-fne-achats');
    if (!statut) return;
    if (bouton) bouton.disabled = true;
    statut.textContent = 'Le relevé FNE continue en arrière-plan. Vérification du résultat…';
    try {
        const reponse = await fetch(@json(route('admin.achats.factures.fne.actualiser.statut')), { headers: { 'Accept': 'application/json' } });
        const etat = await reponse.json();
        if (etat.termine) {
            const n = etat.import || {};
            const texte = 'Terminé : ' + (n.importes || 0) + ' nouvelle(s) facture(s), '
                + (n.modifies || 0) + ' relevé(s) identique(s), '
                + (n.ignores || 0) + ' déjà lu(s), ' + (n.erreurs || 0) + ' erreur(s).';
            statut.textContent = texte;
            statut.style.color = n.erreurs ? '#b45309' : '#047857';
            localStorage.removeItem(cleSuiviFneAchats);
            if (bouton) bouton.disabled = false;
            setTimeout(() => window.location.reload(), 2500);
            return;
        }
        if (!reponse.ok || etat.status !== 'success') {
            throw new Error(etat.message || 'Le relevé FNE a échoué.');
        }
        statut.textContent = 'Récupération des factures FNE en cours… La tâche continue même si vous quittez cette page.';
        setTimeout(suivreActualisationFneAchats, 3000);
    } catch (erreur) {
        // Le détail reste au journal du serveur : l'utilisateur reçoit le pop-up de l'assistance.
        statut.textContent = '';
        if (window.selflowErreurTache) window.selflowErreurTache();
        localStorage.removeItem(cleSuiviFneAchats);
        if (bouton) bouton.disabled = false;
    }
}
async function actualiserFacturesFneAchats() {
    const bouton = document.getElementById('btn-actualiser-fne-achats');
    const statut = document.getElementById('statut-actualiser-fne-achats');
    if (!bouton || bouton.disabled) return;
    bouton.disabled = true;
    statut.textContent = 'Demande envoyée : connexion au portail FNE et lancement du relevé…';
    statut.style.color = 'var(--text-2)';
    try {
        const lancement = await fetch(@json(route('admin.achats.factures.fne.actualiser')), {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }
        });
        const resultat = await lancement.json();
        if (lancement.status === 429) {
            statut.textContent = '';
            bouton.disabled = false;
            if (window.selflowPatienter) window.selflowPatienter(resultat.attendre_secondes);
            return;
        }
        if (!lancement.ok || resultat.status !== 'success') throw new Error(resultat.message || 'Le relevé FNE n’a pas pu démarrer.');
        localStorage.setItem(cleSuiviFneAchats, '1');
        statut.textContent = resultat.message || 'Relevé lancé en arrière-plan.';
        setTimeout(suivreActualisationFneAchats, 1000);
    } catch (erreur) {
        // Le détail reste au journal du serveur : l'utilisateur reçoit le pop-up de l'assistance.
        statut.textContent = '';
        if (window.selflowErreurTache) window.selflowErreurTache();
        bouton.disabled = false;
    }
}
document.addEventListener('DOMContentLoaded', () => {
    if (localStorage.getItem(cleSuiviFneAchats) === '1') suivreActualisationFneAchats();
});
</script>


<script>
const cleSuiviFneAvoirsFournisseurs = 'selflow:fne:actualisation:avoirs-fournisseurs';
async function suivreActualisationAvoirsFournisseursFne() {
    const bouton = document.getElementById('btn-actualiser-fne-avoirs-fournisseurs');
    const statut = document.getElementById('statut-actualiser-fne-avoirs-fournisseurs');
    if (!statut) return;
    if (bouton) bouton.disabled = true;
    statut.textContent = 'Le relevé des avoirs continue en arrière-plan…';
    try {
        const reponse = await fetch(@json(route('admin.achats.avoirs_fournisseurs.fne.actualiser.statut')), { headers: { 'Accept': 'application/json' } });
        const etat = await reponse.json();
        if (etat.termine) {
            const n = etat.import || {};
            statut.textContent = 'Terminé : ' + (n.importes || 0) + ' nouvel(aux) avoir(s), '
                + (n.modifies || 0) + ' relevé(s) identique(s), '
                + (n.ignores || 0) + ' déjà lu(s), ' + (n.erreurs || 0) + ' erreur(s).';
            statut.style.color = n.erreurs ? '#b45309' : '#047857';
            localStorage.removeItem(cleSuiviFneAvoirsFournisseurs);
            if (bouton) bouton.disabled = false;
            setTimeout(() => window.location.reload(), 2500);
            return;
        }
        if (!reponse.ok || etat.status !== 'success') throw new Error(etat.message || 'Le relevé des avoirs a échoué.');
        statut.textContent = 'Récupération des avoirs fournisseurs en cours… La tâche continue même si vous quittez cette page.';
        setTimeout(suivreActualisationAvoirsFournisseursFne, 3000);
    } catch (erreur) {
        // Le détail reste au journal du serveur : l'utilisateur reçoit le pop-up de l'assistance.
        statut.textContent = '';
        if (window.selflowErreurTache) window.selflowErreurTache();
        localStorage.removeItem(cleSuiviFneAvoirsFournisseurs);
        if (bouton) bouton.disabled = false;
    }
}
async function actualiserAvoirsFournisseursFne() {
    const bouton = document.getElementById('btn-actualiser-fne-avoirs-fournisseurs');
    const statut = document.getElementById('statut-actualiser-fne-avoirs-fournisseurs');
    if (!bouton || bouton.disabled) return;
    bouton.disabled = true;
    statut.textContent = 'Demande envoyée : connexion au portail FNE et lancement du relevé…';
    try {
        const lancement = await fetch(@json(route('admin.achats.avoirs_fournisseurs.fne.actualiser')), {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }
        });
        const resultat = await lancement.json();
        if (lancement.status === 429) {
            statut.textContent = '';
            bouton.disabled = false;
            if (window.selflowPatienter) window.selflowPatienter(resultat.attendre_secondes);
            return;
        }
        if (!lancement.ok || resultat.status !== 'success') throw new Error(resultat.message || 'Le relevé des avoirs n’a pas pu démarrer.');
        localStorage.setItem(cleSuiviFneAvoirsFournisseurs, '1');
        statut.textContent = resultat.message || 'Relevé lancé en arrière-plan.';
        setTimeout(suivreActualisationAvoirsFournisseursFne, 1000);
    } catch (erreur) {
        // Le détail reste au journal du serveur : l'utilisateur reçoit le pop-up de l'assistance.
        statut.textContent = '';
        if (window.selflowErreurTache) window.selflowErreurTache();
        bouton.disabled = false;
    }
}
document.addEventListener('DOMContentLoaded', () => {
    if (localStorage.getItem(cleSuiviFneAvoirsFournisseurs) === '1') suivreActualisationAvoirsFournisseursFne();
});
</script>

@endsection
