@extends('admin::gabarits.application')
@section('titre', 'Factures · Ventes')
@section('topbar_titre', $type === 'avoir' ? 'Ventes · Avoirs clients' : 'Ventes · Factures & Commandes')

@section('contenu')
@php
    $isCaissier   = request()->routeIs('caissier.*');
    $routeBase    = $isCaissier ? 'caissier.ventes.factures' : 'admin.ventes.factures';
    $estDevisOuBC = in_array($etapeActive, ['Devis', 'Bon de commande']);
    $estBL        = $etapeActive === 'Bon de livraison';
    $nbBL         = $nbBL ?? 0;
    // Facture en attente de règlement (module sur mesure, 23/11/2026).
    $factureAttente = (bool) \App\Modules\Admin\Modeles\EspaceSurMesure::pourEntreprise((int) auth()->user()->entreprise_id)?->moduleActif('facture_attente');
    $routeReglement = $isCaissier ? 'caissier.comptabilite.enregistrer_reglement' : 'admin.comptabilite.enregistrer_reglement';
@endphp

<div class="page-header">
    <div>
        @if($type === 'avoir')
            <h1><i class="fas fa-file-circle-minus" style="color:#e17055;"></i> Avoirs clients</h1>
            <p data-tableau="total">{{ $ventes->total() }} avoir(s) client(s) au total</p>
        @elseif($voirArchives)
            <h1><i class="fas fa-archive"></i> Archives · {{ $etapeActive === 'Devis' ? 'Devis' : 'Bons de commande' }}</h1>
            <p>Documents traités et archivés</p>
        @else
            <h1><i class="fas fa-file-invoice"></i> Cycles de vente</h1>
            <p>Suivi complet des devis, bons de commande et factures</p>
        @endif
    </div>
    @if($type === 'avoir')
        <button type="button" class="btn" style="background:#e17055; color:#fff;" onclick="ouvrirModalNouveauAvoir()">
            <i class="fas fa-plus"></i> Créer une facture d'avoir
        </button>
    @else
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            @if($etapeActive === 'Facture' && !$voirArchives)
                <button type="button" id="btn-actualiser-fne-ventes" class="btn btn-outline" onclick="actualiserFacturesFneVentes()">
                    <i class="fas fa-rotate"></i> Actualiser les factures FNE
                </button>
                <span id="statut-actualiser-fne-ventes" style="font-size:12px; color:var(--text-2);" aria-live="polite"></span>
            @endif
            @php $routeNouvelle = $isCaissier ? route('caissier.ventes.nouvelle') : route('admin.ventes.nouvelle'); @endphp
            <a href="{{ $routeNouvelle }}" class="btn btn-primary">
                <i class="fas fa-plus"></i> Nouvelle vente
            </a>
        </div>
    @endif
</div>

<div data-tableau="kpi">@include('admin::partials.kpi-factures', ['kpiFactures' => $kpiFactures ?? []])</div>

@if(($aIntegrer ?? 0) > 0)
{{-- Les factures du portail ne sont plus un registre à part (23/11/2026) :
     intégrées, ce sont des ventes de la liste, normalisées. --}}
<div style="margin:16px 0; padding:12px 16px; border:1px solid #bfdbfe; border-radius:10px; background:#eff6ff; display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
    <span style="color:var(--marque-800, #1e40af);"><i class="fas fa-file-import"></i>
        <strong>{{ $aIntegrer }} facture(s) émise(s) sur le portail FNE</strong> attendent d'être intégrées dans Selflow.</span>
    <a href="{{ route('admin.ventes.portail_fne.index', ['nature' => 'vente']) }}" class="btn btn-primary btn-sm">Intégrer les factures de vente</a>
</div>
@endif

{{-- Onglets du workflow vente --}}
@if($type !== 'avoir')
<div style="display:flex; gap:10px; margin-bottom:20px; border-bottom:1.5px solid var(--border); padding-bottom:12px; flex-wrap:wrap; align-items:center;">
    {{-- Les brouillons (24/11/2026). --}}
    @php
        $__nbBrouillons = \App\Support\Structure::aTable('brouillons_vente')
            ? \App\Modules\Admin\Modeles\BrouillonVente::where('entreprise_id', auth()->user()->entreprise_id)->count() : 0;
    @endphp
    <a href="{{ route($isCaissier ? 'caissier.ventes.brouillons' : 'admin.ventes.brouillons') }}"
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; background:#fff; color:var(--text-2); border:0.5px dashed var(--border);">
        <i class="fas fa-file-pen" style="font-size:14px; color:#b45309;"></i> Brouillons
        <span style="background:#fef3c7; color:#92400e; border-radius:10px; padding:1px 8px; font-size:11.5px;">{{ $__nbBrouillons }}</span>
    </a>
    {{-- Les récurrences (30/11/2026). --}}
    @if(!$isCaissier && Route::has('admin.ventes.recurrences'))
    <a href="{{ route('admin.ventes.recurrences') }}"
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; background:#fff; color:var(--text-2); border:0.5px dashed var(--border);">
        <i class="fas fa-rotate" style="font-size:14px; color:var(--primary);"></i> Récurrences
    </a>
    @endif
    @if(!$isCaissier && Route::has('admin.ventes.duplication_lot'))
    <a href="{{ route('admin.ventes.recurrences') }}#lot"
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; background:#fff; color:var(--text-2); border:0.5px dashed var(--border);">
        <i class="fas fa-copy" style="font-size:14px; color:var(--primary);"></i> Dupliquer en lot
    </a>
    @endif
    <a href="{{ route($routeBase, ['etape' => 'Devis']) }}"
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; transition:all 0.2s;
              {{ $etapeActive === 'Devis' && !$voirArchives ? 'background:#0D1B3E; color:#fff;' : 'background:#fff; color:var(--text-2); border:0.5px solid var(--border);' }}">
        <i class="fas fa-file-invoice" style="font-size:14px; {{ $etapeActive === 'Devis' && !$voirArchives ? 'color:#fff;' : 'color:#0D1B3E;' }}"></i>
        Devis
        <span style="font-size:11px; padding:2px 8px; border-radius:20px; font-weight:800;
                     {{ $etapeActive === 'Devis' && !$voirArchives ? 'background:rgba(255,255,255,0.2); color:#fff;' : 'background:var(--bg3); color:var(--primary);' }}">
            {{ $nbDV }}
        </span>
    </a>

    <a href="{{ route($routeBase, ['etape' => 'Bon de commande']) }}"
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; transition:all 0.2s;
              {{ $etapeActive === 'Bon de commande' && !$voirArchives ? 'background:#0D1B3E; color:#fff;' : 'background:#fff; color:var(--text-2); border:0.5px solid var(--border);' }}">
        <i class="fas fa-shopping-basket" style="font-size:14px; {{ $etapeActive === 'Bon de commande' && !$voirArchives ? 'color:#fff;' : 'color:#0D1B3E;' }}"></i>
        Bon de commande
        <span style="font-size:11px; padding:2px 8px; border-radius:20px; font-weight:800;
                     {{ $etapeActive === 'Bon de commande' && !$voirArchives ? 'background:rgba(255,255,255,0.2); color:#fff;' : 'background:var(--bg3); color:var(--primary);' }}">
            {{ $nbBC }}
        </span>
    </a>

    {{-- Onglet Bon de Livraison --}}
    <a href="{{ route($routeBase, ['etape' => 'Bon de livraison']) }}"
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; transition:all 0.2s;
              {{ $estBL && !$voirArchives ? 'background:#0D1B3E; color:#fff;' : 'background:#fff; color:var(--text-2); border:0.5px solid var(--border);' }}">
        <i class="fas fa-truck" style="font-size:14px; {{ $estBL && !$voirArchives ? 'color:#fff;' : 'color:#0D1B3E;' }}"></i>
        Bon de Livraison
        <span style="font-size:11px; padding:2px 8px; border-radius:20px; font-weight:800;
                     {{ $estBL && !$voirArchives ? 'background:rgba(255,255,255,0.2); color:#fff;' : 'background:var(--bg3); color:var(--primary);' }}">
            {{ $nbBL }}
        </span>
    </a>

    <a href="{{ route($routeBase, ['etape' => 'Facture']) }}"
       style="display:flex; align-items:center; gap:8px; padding:10px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13.5px; transition:all 0.2s;
              {{ $etapeActive === 'Facture' && !$voirArchives ? 'background:#0D1B3E; color:#fff;' : 'background:#fff; color:var(--text-2); border:0.5px solid var(--border);' }}">
        <i class="fas fa-check-double" style="font-size:14px; {{ $etapeActive === 'Facture' && !$voirArchives ? 'color:#fff;' : 'color:#0D1B3E;' }}"></i>
        Facture
        <span style="font-size:11px; padding:2px 8px; border-radius:20px; font-weight:800;
                     {{ $etapeActive === 'Facture' && !$voirArchives ? 'background:rgba(255,255,255,0.2); color:#fff;' : 'background:var(--bg3); color:var(--primary);' }}">
            {{ $nbFacture }}
        </span>
    </a>

    {{-- Bouton Archives (visible seulement pour Devis et BC) --}}
    @if($estDevisOuBC)
    <a href="{{ route($routeBase, ['etape' => $etapeActive, 'archives' => '1']) }}"
       style="display:flex; align-items:center; gap:8px; padding:10px 16px; border-radius:8px; text-decoration:none; font-weight:700; font-size:12.5px; margin-left:auto; transition:all 0.2s;
              {{ $voirArchives ? 'background:#7c3aed; color:#fff;' : 'background:#f5f3ff; color:#7c3aed; border:0.5px solid #ddd6fe;' }}">
        <i class="fas fa-box-archive"></i>
        {{ $voirArchives ? 'Voir actifs' : 'Archives' }}
    </a>
    @endif
</div>
@endif

{{-- Bandeau retour si vue archives --}}
@if($voirArchives)
<div style="background:#f5f3ff; border:1px solid #ddd6fe; border-radius:8px; padding:12px 16px; margin-bottom:16px; display:flex; align-items:center; gap:10px; color:#7c3aed;">
    <i class="fas fa-box-archive"></i>
    <span style="font-weight:600;">Archives — {{ $etapeActive === 'Devis' ? 'Devis traités' : 'Bons de commande traités' }}</span>
    <a href="{{ route($routeBase, ['etape' => $etapeActive]) }}" style="margin-left:auto; color:#7c3aed; font-size:12px; font-weight:700;">
        <i class="fas fa-arrow-left"></i> Retour aux actifs
    </a>
</div>
@endif

@if($estBL)
    @php
        $subStatut = request('statut');
        $statutsFiltre = [
            ''               => ['label' => 'Tous',          'icon' => 'fa-list'],
            'en_preparation' => ['label' => 'En cours de livraison','icon' => 'fa-clock'],
            'partiel'        => ['label' => 'Partiel',       'icon' => 'fa-triangle-exclamation'],
            'livre'          => ['label' => 'Livré',         'icon' => 'fa-check-circle'],
            'facture'        => ['label' => 'Facturé',       'icon' => 'fa-file-invoice'],
        ];
    @endphp
    <div data-tableau="statuts" style="display:flex; gap:8px; margin-bottom:15px; flex-wrap:wrap;">
        @foreach($statutsFiltre as $val => $info)
        <a data-tableau-lien href="{{ route($routeBase, ['etape' => 'Bon de livraison'] + ($val ? ['statut' => $val] : [])) }}"
           style="display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border-radius:8px; text-decoration:none; font-weight:600; font-size:13px; transition:all .15s;
                  {{ $subStatut === ($val ?: null) || (!$subStatut && !$val) ? 'background:#0D1B3E; color:#fff;' : 'background:#fff; color:var(--text-2); border:0.5px solid var(--border);' }}">
            <i class="fas {{ $info['icon'] }}"></i> {{ $info['label'] }}
        </a>
        @endforeach
    </div>
@endif

@if(!$estBL)
<form method="GET" action="{{ route($routeBase) }}" id="formFiltreVentes" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; margin-bottom:16px; background:#fff; border:1px solid var(--border); border-radius:12px; padding:14px 16px;">
    <input type="hidden" name="etape" value="{{ $etapeActive }}">
    @if($type) <input type="hidden" name="type" value="{{ $type }}"> @endif
    @if($voirArchives) <input type="hidden" name="archives" value="1"> @endif

    <div class="form-group" style="margin-bottom:0; flex:1; min-width:200px;">
        <label class="form-label" style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); margin-bottom:4px; display:block;">Recherche</label>
        <input type="text" name="recherche" value="{{ request('recherche') }}" class="form-control" placeholder="N° facture, N° FNE, client...">
    </div>
    @if($etapeActive === 'Facture')
    @if($gestionApporteurs ?? false)
    <div class="form-group" style="margin-bottom:0;min-width:190px;">
        <label class="form-label" style="font-size:11px;text-transform:uppercase;font-weight:700;color:var(--text-3);margin-bottom:4px;display:block;">Prestataire externe</label>
        <select name="apporteur_filtre" class="form-control">
            <option value="">Tous les prestataires</option>
            @foreach($apporteurs as $apporteur)
            <option value="{{ $apporteur->id }}" {{ (string)request('apporteur_filtre') === (string)$apporteur->id ? 'selected' : '' }}>{{ $apporteur->nom }}</option>
            @endforeach
        </select>
    </div>
    @endif
    <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); margin-bottom:4px; display:block;">Statut</label>
        <select name="statut_filtre" class="form-control">
            <option value="">Tous</option>
            @foreach(request('type') === 'avoir' ? [\App\Modules\Admin\Modeles\Vente::STATUT_AVOIR] : ['Payé', 'Avance', 'Crédit'] as $s)
                <option value="{{ $s }}" {{ request('statut_filtre') === $s ? 'selected' : '' }}>{{ $s }}</option>
            @endforeach
        </select>
    </div>
    <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); margin-bottom:4px; display:block;">Statut DGI</label>
        <select name="dgi_filtre" class="form-control">
            <option value="">Tous</option>
            <option value="oui" {{ request('dgi_filtre') === 'oui' ? 'selected' : '' }}>Normalisée (DGI)</option>
            <option value="non" {{ request('dgi_filtre') === 'non' ? 'selected' : '' }}>Non normalisée</option>
        </select>
    </div>
    @endif
    <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); margin-bottom:4px; display:block;">Du</label>
        <input type="date" name="date_debut" value="{{ request('date_debut') }}" class="form-control">
    </div>
    <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); margin-bottom:4px; display:block;">Au</label>
        <input type="date" name="date_fin" value="{{ request('date_fin') }}" class="form-control">
    </div>
    <span data-tableau="effacer" style="display:contents;">
    @if(request('recherche') || request('statut_filtre') || request('dgi_filtre') || request('apporteur_filtre') || request('date_debut') || request('date_fin'))
        <a data-tableau-lien href="{{ route($routeBase, array_filter(['etape' => $etapeActive, 'type' => $type, 'archives' => $voirArchives ? '1' : null])) }}" class="btn btn-outline" style="white-space:nowrap;"><i class="fas fa-times"></i> Effacer</a>
    @endif
    </span>
    <noscript><button type="submit" class="btn btn-outline"><i class="fas fa-filter"></i> Filtrer</button></noscript>
</form>
@endif

@php
    $activerSelectionGroup = (!$estDevisOuBC && !$estBL);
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

<style>
    /* Plein écran (02/12/2026) : le tableau ne change pas, il prend la fenêtre. */
    .liste-pleine { position:fixed !important; inset:0; z-index:9000; margin:0 !important; border-radius:0 !important; overflow:auto; background:var(--bg, #fff); }
    .liste-pleine .table-wrap { overflow:visible; }
</style>
<div style="display:flex; justify-content:flex-end; margin-bottom:8px;">
    <button type="button" class="btn btn-outline btn-sm" id="btn-liste-pleine" onclick="basculerListePleine()" style="padding:6px 12px; font-size:12px; font-weight:600;">
        <i class="fas fa-expand"></i> <span>Plein écran</span>
    </button>
</div>
<div class="card" id="carte-liste-ventes">
    <div id="sortie-plein-ecran" style="display:none; justify-content:flex-end; padding:8px 12px;">
        <button type="button" class="btn btn-outline btn-sm" onclick="basculerListePleine(false)" style="padding:6px 12px; font-size:12px; font-weight:600;">
            <i class="fas fa-compress"></i> Quitter le plein écran
        </button>
    </div>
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
    <div class="table-wrap" data-tableau="liste">
        @if($estBL)
        {{-- =========== TABLE BONS DE LIVRAISON =========== --}}
        @if($ventes->isEmpty())
        <div style="padding:48px; text-align:center; color:var(--text-3);">
            <i class="fas fa-truck" style="font-size:48px; display:block; margin-bottom:12px; opacity:.2;"></i>
            Aucun bon de livraison actif.
        </div>
        @else
        <table>
            <thead>
                <tr>
                    <th style="white-space:nowrap;">N° BL</th>
                    <th style="white-space:nowrap;">Date livraison</th>
                    <th style="white-space:nowrap;">Client</th>
                    <th style="white-space:nowrap;">Réf. BC</th>
                    <th style="white-space:nowrap;">Statut</th>
                    <th style="white-space:nowrap; text-align:center;">Partiel</th>
                    <th style="white-space:nowrap;">Facture liée</th>
                    <th style="white-space:nowrap;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($ventes as $bl)
                @php
                    $routeVoirBL   = $isCaissier ? route('caissier.ventes.livraison.voir', $bl) : route('admin.ventes.livraison.voir', $bl);
                    $blBadgeStyle  = match($bl->statut) {
                        'en_preparation' => 'background:#f3f4f6; color:#374151;',
                        'partiel'        => 'background:#fffbeb; color:#b45309;',
                        'livre'          => 'background:#e0f2fe; color:#0369a1;',
                        'facture'        => 'background:#e6fdf5; color:#047857;',
                        default          => 'background:#f3f4f6; color:#374151;',
                    };
                @endphp
                <tr>
                    <td style="font-weight:700; color:var(--primary); white-space:nowrap;">{{ $bl->numero_bl }}</td>
                    <td style="white-space:nowrap;">{{ $bl->date_livraison->format('d/m/Y') }}</td>
                    <td style="white-space:nowrap;">{{ $bl->client?->nom ?? '— Passage —' }}</td>
                    <td style="white-space:nowrap; font-weight:600; color:var(--text-2);">{{ $bl->bonDeCommande->numero_facture }}</td>
                    <td style="white-space:nowrap;">
                        <span style="padding:4px 10px; border-radius:20px; font-weight:700; font-size:12px; {{ $blBadgeStyle }}">
                            {{ $bl->statut_label }}
                        </span>
                    </td>
                    <td style="text-align:center;">
                        @if($bl->livraison_partielle)
                            <span style="color:#d97706;"><i class="fas fa-triangle-exclamation"></i></span>
                        @else
                            <span style="color:#059669;"><i class="fas fa-check-circle"></i></span>
                        @endif
                    </td>
                    <td style="white-space:nowrap;">
                        @if($bl->facture)
                            <span style="color:#047857; font-weight:600;">{{ $bl->facture->numero_facture }}</span>
                        @else
                            <span style="color:var(--text-3); font-size:12px;">—</span>
                        @endif
                    </td>
                    <td style="white-space:nowrap;">
                        <div style="display:flex; gap:6px;">
                            <a href="{{ $routeVoirBL }}" class="btn btn-primary btn-sm">
                                <i class="fas fa-eye"></i> Voir
                            </a>
                            @if($bl->statut !== 'facture')
                            @php
                                $actionUrl = $isCaissier ? route('caissier.ventes.livraison.facturer', $bl) : route('admin.ventes.livraison.facturer', $bl);
                                // Ce que la facture de ce bon demandera — ses
                                // quantités livrées —, et non le TTC de toute
                                // la commande.
                                $totalTtc  = \App\Modules\Admin\Services\FacturationCommandeService::netHorsTimbre(
                                    $bl->bonDeCommande,
                                    \App\Modules\Admin\Services\FacturationCommandeService::quantitesDuBon($bl, $bl->bonDeCommande)
                                );
                                $dejaLivre = $bl->statut === 'livre' ? 1 : 0;
                            @endphp
                            <button type="button" class="btn btn-success btn-sm btn-facturer-bl" style="font-weight:700; font-size:11px; padding:4px 8px; color: #fff;" data-action="{{ $actionUrl }}" data-total="{{ $totalTtc }}" data-deja-livre="{{ $dejaLivre }}">
                                <i class="fas fa-file-invoice-dollar"></i> Facturer
                            </button>
                            @endif
                            {{-- L'arrivée se confirme avec l'heure, le
                                 réceptionnaire et sa signature : le bouton
                                 postait un formulaire vide, toujours refusé.
                                 Il mène à la page du bon, modale ouverte. --}}
                            @if(!in_array($bl->statut, ['livre', 'facture']))
                            <a href="{{ $routeVoirBL }}?arrivee=1" class="btn btn-sm" style="background:#e0f2fe; color:#0369a1; border:0.5px solid #7dd3fc; font-weight:700; font-size:11px; padding:4px 8px;">
                                <i class="fas fa-check"></i> Livré
                            </a>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @if($ventes->hasPages())
        <div style="padding:16px;">{{ $ventes->appends(request()->query())->links() }}</div>
        @endif
        @endif
        {{-- ================================================ --}}

        @else
        {{-- =========== TABLE VENTES (Devis / BC / Facture) =========== --}}
        @if($ventes->isEmpty())
        <div style="padding: 48px; text-align:center; color:var(--text-3);">
            <i class="fas {{ $voirArchives ? 'fa-box-archive' : 'fa-file-invoice' }}" style="font-size:48px; display:block; margin-bottom:12px; opacity:.2;"></i>
            {{ $voirArchives ? 'Aucun document archivé pour cette étape.' : 'Aucun élément disponible pour cette étape.' }}
        </div>
        @else
        <table>
            <thead>
                <tr>
                    @if($activerSelectionGroup)
                    <th style="width: 40px; text-align: center; white-space: nowrap;">
                        <input type="checkbox" id="check-all-sales" onclick="toggleAllSales(this)">
                    </th>
                    @endif
                    <th style="white-space: nowrap;">
                        @if($type === 'avoir') N° Avoir
                        @elseif($etapeActive === 'Devis') N° Devis
                        @elseif($etapeActive === 'Bon de commande') N° Bon
                        @else N° Facture
                        @endif
                    </th>
                    <th style="white-space: nowrap;">Date facture</th>
                    <th style="white-space: nowrap;">Date d’enregistrement</th>
                    <th style="white-space: nowrap;">Client</th>
                    <th style="white-space: nowrap;">Point de vente</th>
                    <th style="white-space: nowrap;" title="HT après remise, comme la TVA et le TTC">HT</th>
                    <th style="white-space: nowrap;">TVA</th>
                    <th style="white-space: nowrap;" title="Timbre de quittance (règlement en espèces), retenu par la DGI">Timbre</th>
                    <th style="white-space: nowrap;" title="HT + TVA. Le net à payer (timbre et taxes compris) est indiqué dessous.">TTC</th>
                    {{-- Mode paiement seulement pour les factures --}}
                    @if(!$estDevisOuBC)
                    <th style="white-space: nowrap;">Mode paiement</th>
                    @endif
                    <th style="white-space: nowrap;">Statut</th>
                    {{-- Normalisé seulement pour les factures --}}
                    @if(!$estDevisOuBC)
                    <th style="white-space: nowrap; text-align: center;">Normalisée (DGI)</th>
                    @endif
                    {{-- Ce que la DGI a certifié : la facture rendue par la
                         plateforme, et le reçu qui en reprend les informations.
                         La colonne « Reçu lié » a disparu avec la pièce liée —
                         le reçu n'est plus une seconde pièce. --}}
                    <th style="white-space: nowrap;">Fichier DGI</th>
                    {{-- Ce que Selflow a établi, avant la DGI. --}}
                    <th style="white-space: nowrap;">Originale</th>
                    <th style="white-space: nowrap;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $entrepriseNormalisation = Auth::user()->entreprise;
                    // Une seule route de normalisation à l'écran (02/12/2026,
                    // propriétaire) : celle que le superadmin a choisie. Route
                    // robot → le seul bouton « Normaliser » passe par le robot.
                    $routeRobotEntreprise = !$isCaissier && \App\Modules\Admin\Services\NormalisationParRobotService::accesPour($entrepriseNormalisation) !== null;
                    // Les pièces que le robot du portail a fait normaliser : leur
                    // « Oui » porte un petit R (02/12/2026) ; l'API, rien.
                    $normaliseesParLeRobot = \App\Support\Structure::aTable('normalisations_robot')
                        ? \App\Modules\Admin\Modeles\NormalisationRobot::whereIn('vente_id', $ventes->pluck('id'))
                            ->where('statut', 'generee')->pluck('vente_id')->flip()
                        : collect();
                @endphp
                @foreach($ventes as $vente)
                @php
                    $routeImprimer = $isCaissier ? route('caissier.ventes.imprimer', $vente) : route('admin.ventes.imprimer', $vente);
                    $routeModifier = $isCaissier ? route('caissier.ventes.modifier', $vente) : route('admin.ventes.modifier', $vente);
                    $routeEnvoyer  = $isCaissier ? route('caissier.ventes.envoyer', $vente) : route('admin.ventes.envoyer', $vente);
                    $routeConvertirCommande = $isCaissier ? route('caissier.ventes.convertir.commande', $vente) : route('admin.ventes.convertir.commande', $vente);
                    $routeConvertirFacture  = $isCaissier ? route('caissier.ventes.convertir.facture', $vente) : route('admin.ventes.convertir.facture', $vente);
                    $routeSupprimer = $isCaissier ? route('caissier.ventes.supprimer', $vente) : route('admin.ventes.supprimer', $vente);
                @endphp
                @php
                    // Une pièce non normalisée n'est pas forcément en route :
                    // c'est le réglage de l'entreprise qui le dit.
                    $normalisationAutomatique = $entrepriseNormalisation?->normaliseAutomatiquement($vente) ?? true;
                @endphp
                <tr @if($vente->estAnnulee()) style="background:#fef2f2; border-left:4px solid #dc2626;" @elseif($vente->normalise) style="background:#ecfdf5; border-left:4px solid #10b981;" @else style="background:#fffbeb; border-left:4px solid #f59e0b;" @endif>
                    @if($activerSelectionGroup)
                    <td style="text-align: center; white-space: nowrap;">
                        @if($vente->estAnnulee() || ($vente->type_facture === 'avoir' && $vente->estAnnulationInterne()))
                            <i class="fas fa-ban" style="color:#dc2626;" title="Pièce annulée"></i>
                        @elseif(!$vente->normalise)
                            <input type="checkbox" class="sale-checkbox" value="{{ $vente->id }}" onchange="onSaleCheckboxChange(this)">
                        @else
                            <i class="fas fa-check-circle" style="color: #10b981;" title="Facture déjà normalisée"></i>
                        @endif
                    </td>
                    @endif
                    <td style="font-weight:700; color:var(--primary); white-space: nowrap;">{{ $vente->numero_facture }}
                        @if(filled($vente->numero_fne))
                            <div style="font-size:10.5px; font-weight:600; color:var(--text-3);" title="Numéro FNE (sans le NCC) : {{ $vente->numero_fne }}">{{ \App\Modules\Admin\Controleurs\FneDashboardControleur::numeroFneCourt($vente->numero_fne) }}</div>
                        @endif
                    </td>
                    <td style="white-space: nowrap;">{{ $vente->date_vente?->format('d/m/Y') ?? '—' }}</td>
                    <td style="white-space: nowrap;" title="Date et heure de création dans Selflow">{{ $vente->created_at?->format('d/m/Y H:i') ?? '—' }}</td>
                    <td style="white-space: nowrap;">{{ $vente->client?->nom ?? 'Passage' }}
                        @if(filled($vente->nom_client_origine ?? null) && $vente->nom_client_origine !== $vente->client?->nom)
                            <div style="font-size:11px; color:var(--text-3);">{{ $vente->nom_client_origine }}</div>
                        @endif</td>
                    <td style="font-weight:500; color:var(--text-2); white-space: nowrap;"><i class="fas fa-store" style="font-size:11px; margin-right:4px;"></i>{{ $vente->pointDeVente->nom }}</td>
                    @php
                        // La colonne HT : le HT net de la remise globale
                        // (ANO-SF-05, 17/12/2026). `montant_ht` est enregistré
                        // avant elle, quand la TVA et le TTC de la ligne sont
                        // déjà nets : la colonne ne se recoupait pas avec ses
                        // voisines. La base ne change pas.
                        $montantHtLigne = $vente->montant_ht !== null
                            ? max(0, (float) $vente->montant_ht - (float) ($vente->remise ?? 0))
                            : (float) $vente->montant_ttc - (float) ($vente->montant_tva ?? 0);
                        // La colonne TTC doit afficher le NET À PAYER réel :
                        // TTC + timbre de quittance. Sans le timbre, la liste
                        // annonce 6 000 F là où le client paie 6 100 F.
                        $timbreLigne = \App\Modules\Admin\Services\TimbreQuittanceService::pourVente($vente);
                        $netAPayerLigne = $vente->montant_ttc + ($vente->montant_autres_taxes ?? 0) + $timbreLigne;
                    @endphp
                    <td style="font-weight:500; color:var(--text-2); white-space: nowrap;">
                        @montant($montantHtLigne) F
                    </td>
                    {{-- 02/12/2026 : chaque montant à sa place. La TVA vient des
                         lignes (0 quand il n'y en a pas) ; le timbre a sa colonne
                         au lieu de gonfler le TTC. --}}
                    @php $tvaLigne = \App\Modules\Admin\Controleurs\FneDashboardControleur::tvaDeLaVente($vente); @endphp
                    <td style="white-space: nowrap; color:var(--text-2);">@montant($tvaLigne) F</td>
                    <td style="white-space: nowrap; color:var(--text-2);">@montant($timbreLigne) F</td>
                    <td style="font-weight:700; color:var(--text); white-space: nowrap;">
                        @montant((float) $vente->montant_ttc) F
                        @if(abs($netAPayerLigne - (float) $vente->montant_ttc) >= 0.01)
                            <div style="font-size:10px; color:var(--text-3); font-weight:500;" title="TTC + timbre + taxes parafiscales">net @montant($netAPayerLigne) F</div>
                        @endif
                    </td>

                    {{-- Mode paiement : seulement pour les factures --}}
                    @if(!$estDevisOuBC)
                    <td style="white-space: nowrap;">{{ $vente->mode_paiement }}</td>
                    @endif

                    {{-- Statut : workflow pour Devis/BC, paiement pour Facture --}}
                    <td style="white-space: nowrap;">
                        @if($estDevisOuBC)
                            {{-- Le vrai sort de la pièce : une commande livrée
                                 s'affichait « Brouillon ». --}}
                            @php $etatPiece = $vente->etatDeLOffre(); @endphp
                            @if($etatPiece === 'En attente')
                                <span style="background:#e0f2fe; color:#0369a1; padding:4px 10px; border-radius:20px; font-weight:700; font-size:12px; display:inline-flex; align-items:center; gap:4px;">
                                    <i class="fas fa-paper-plane" style="font-size:10px;"></i> Envoyé
                                </span>
                            @elseif($etatPiece === 'Brouillon')
                                <span style="background:#f3f4f6; color:#374151; padding:4px 10px; border-radius:20px; font-weight:700; font-size:12px; display:inline-flex; align-items:center; gap:4px;">
                                    <i class="fas fa-pencil" style="font-size:10px;"></i> Brouillon
                                </span>
                            @else
                                <span style="background:#ecfdf5; color:#047857; padding:4px 10px; border-radius:20px; font-weight:700; font-size:12px; display:inline-flex; align-items:center; gap:4px;">
                                    <i class="fas fa-circle-check" style="font-size:10px;"></i> {{ $etatPiece }}
                                </span>
                            @endif
                        @else
                            @if($vente->estAnnulee())
                                <span style="background:#dc2626; color:#fff; padding:4px 10px; border-radius:20px; font-weight:700;">Annulée</span>
                            @elseif($vente->type_facture === 'avoir')
                                {{-- Un avoir ne s'encaisse pas : il est « Confirmé »,
                                     même enregistré « Payé » avant le 17/12/2026. --}}
                                <span style="background:#eff6ff; color:#1d4ed8; padding:4px 10px; border-radius:20px; font-weight:700;">{{ $vente->libelleStatut() }}</span>
                            @elseif($vente->statut === 'Payé')
                                <span style="background:#e6fdf5; color:#0f766e; padding:4px 10px; border-radius:20px; font-weight:700;">Payé</span>
                            @elseif($vente->statut === 'Crédit')
                                <span style="background:#fef2f2; color:#991b1b; padding:4px 10px; border-radius:20px; font-weight:700;">{{ $factureAttente ? 'En attente de règlement' : 'Crédit' }}</span>
                            @else
                                <span style="background:#fffbeb; color:#92400e; padding:4px 10px; border-radius:20px; font-weight:700;">Avance</span>
                            @endif
                            @php
                                // Le reste à payer, avoirs déduits (ANO-SF-07) : le
                                // même que l'écran des créances et le contrôle du
                                // règlement, au centime.
                                $resteLigne = $vente->type_facture !== 'avoir' && in_array($vente->statut, ['Crédit', 'Avance', 'Partiel'], true)
                                    ? $vente->resteAPayer() : null;
                            @endphp
                            @if($resteLigne !== null)
                                <div style="font-size:10.5px; color:var(--text-3); margin-top:3px;" title="Net à payer, moins les avoirs et les règlements">reste @montant($resteLigne) F</div>
                            @endif
                            @if($factureAttente && in_array($vente->statut, ['Crédit', 'Avance', 'Partiel'], true) && $vente->client_id && $vente->etape === 'Facture' && ($resteLigne ?? 0) >= 0.01 && \Illuminate\Support\Facades\Route::has($routeReglement))
                                <button type="button" class="btn btn-sm btn-encaisser" style="margin-top:6px; background:#16a34a; color:#fff; border:none; padding:4px 10px; font-size:11px;"
                                        data-client="{{ $vente->client_id }}" data-numero="{{ $vente->numero_facture }}" data-nom="{{ $vente->client?->nom }}"
                                        data-montant="{{ number_format((float) $resteLigne, 2, '.', '') }}">
                                    <i class="fas fa-hand-holding-dollar"></i> Encaisser
                                </button>
                            @endif
                        @endif
                    </td>

                    {{-- Normalisé : seulement pour les factures --}}
                    @if(!$estDevisOuBC)
                    <td style="text-align: center; white-space: nowrap;">
                        @if($vente->normalise)
                            <span style="background:#dcfce7; color:#15803d; border:1px solid #86efac; padding:4px 10px; border-radius:20px; font-weight:800; font-size:12px; display:inline-flex; align-items:center; gap:5px;" title="Facture normalisée avec succès par la DGI">
                                <i class="fas fa-check-circle" style="color:#16a34a;"></i> Oui
                                @if(isset($normaliseesParLeRobot[$vente->id]))
                                    <sup style="font-size:9px; font-weight:900; background:#15803d; color:#fff; border-radius:4px; padding:0 3px; margin-left:1px;" title="Normalisée par le robot du portail FNE">R</sup>
                                @endif
                            </span>
                        @elseif($vente->estAnnulee() || ($vente->type_facture === 'avoir' && $vente->estAnnulationInterne()))
                            {{-- 30/11/2026 : une pièce annulée ne part plus à la DGI ; elle
                                 n'est pas « en attente ». --}}
                            <span style="background:#fef2f2; color:#991b1b; border:1px solid #fca5a5; padding:4px 10px; border-radius:20px; font-weight:800; font-size:12px; display:inline-flex; align-items:center; gap:5px;" title="Pièce annulée : elle ne sera pas normalisée.">
                                <i class="fas fa-ban" style="font-size:11px;"></i> Annulé
                            </span>
                        @elseif($vente->aRejetEnCours())
                            {{-- La plateforme a examiné la pièce et l'a refusée.
                                 Ce n'est pas « en cours » : plus rien ne part
                                 tant que la cause n'est pas levée. --}}
                            <span style="background:#fef2f2; color:#991b1b; border:1px solid #fca5a5; padding:4px 10px; border-radius:20px; font-weight:800; font-size:12px; display:inline-flex; align-items:center; gap:5px;" title="La DGI a refusé cette pièce. Voyez l'écran des rejets FNE.">
                                <i class="fas fa-triangle-exclamation" style="font-size:11px;"></i> Rejetée
                            </span>
                        @elseif($normalisationAutomatique)
                            {{-- Déposée dans la file : elle part au prochain
                                 passage du planificateur, dans la minute. --}}
                            <span style="background:#fff7ed; color:#c2410c; border:1px solid #fed7aa; padding:4px 10px; border-radius:20px; font-weight:700; font-size:12px; display:inline-flex; align-items:center; gap:5px;" title="Déposée pour certification : elle part au prochain passage.">
                                <i class="fas fa-spinner fa-spin" style="font-size:11px; color:#ea580c;"></i> En cours
                            </span>
                        @else
                            {{-- La normalisation automatique est décochée : rien
                                 ne partira tant que personne n'aura cliqué. La
                                 roue qui tournait ici annonçait un travail qui
                                 n'avait pas commencé et ne commencerait pas. --}}
                            <span style="background:#f8fafc; color:#475569; border:1px solid #cbd5e1; padding:4px 10px; border-radius:20px; font-weight:700; font-size:12px; display:inline-flex; align-items:center; gap:5px;" title="La normalisation automatique est décochée dans vos paramètres : normalisez cette pièce vous-même.">
                                <i class="fas fa-hourglass-half" style="font-size:11px;"></i> En attente
                            </span>
                        @endif
                    </td>
                    @endif

                    {{-- Les deux documents certifiés. La facture est celle que
                         la plateforme rend ; le reçu est le ticket de Selflow,
                         qui ne porte le code QR, le visuel FNE et la
                         numérotation qu'une fois la pièce normalisée — d'où
                         sa place ici, et non sous « Originale ». --}}
                    <td>
                        @php
                            $dgiVoirUrl = $vente->fichier_fne_pdf_url;
                            $ticketUrl = $vente->type_facture === 'avoir'
                                ? null
                                : ($isCaissier ? route('caissier.ventes.ticket', $vente) : route('admin.ventes.ticket', $vente));
                        @endphp
                        <div style="display:flex; flex-direction:column; gap:4px;">
                            <div style="display:flex; gap:6px; align-items:center;">
                                <span style="font-size:10px; color:var(--text-3); width:52px;">Facture</span>
                                @if($dgiVoirUrl)
                                    <a href="{{ $dgiVoirUrl }}" target="_blank" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Voir la facture rendue par la DGI">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ $dgiVoirUrl }}" target="_blank" download class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Télécharger la facture DGI">
                                        <i class="fas fa-download"></i>
                                    </a>
                                @else
                                    <span style="color:var(--text-3); font-size:11px;" title="La plateforme n'a rendu aucun fichier">—</span>
                                @endif
                            </div>
                            <div style="display:flex; gap:6px; align-items:center;">
                                <span style="font-size:10px; color:var(--text-3); width:52px;">Reçu</span>
                                @if($ticketUrl && $vente->normalise)
                                    <a href="{{ $ticketUrl }}" target="_blank" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Voir le reçu normalisé">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ $isCaissier ? route('caissier.ventes.ticket.pdf', $vente) : route('admin.ventes.ticket.pdf', $vente) }}"
                                       class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Télécharger le reçu normalisé en PDF">
                                        <i class="fas fa-download"></i>
                                    </a>
                                @else
                                    <span style="color:var(--text-3); font-size:11px;" title="Le reçu ne porte le visuel FNE qu'une fois la pièce normalisée">—</span>
                                @endif
                            </div>
                        </div>
                    </td>

                    {{-- « Originale » : les documents que Selflow établit,
                         avant tout passage par la plateforme. Les deux boutons
                         étaient dans « Actions », où ils se mêlaient aux
                         commandes ; ce ne sont pas des actions, ce sont des
                         documents. --}}
                    <td style="white-space: nowrap;">
                        {{-- 02/12/2026 : disposée comme « Fichier DGI » — une ligne
                             Facture, une ligne Reçu, chacune avec voir et
                             télécharger ; l'e-mail reste à côté. --}}
                        @php $routePdfOriginale = $isCaissier ? route('caissier.ventes.pdf', $vente) : route('admin.ventes.pdf', $vente); @endphp
                        <div style="display:flex; flex-direction:column; gap:4px;">
                            <div style="display:flex; gap:6px; align-items:center;">
                                <span style="font-size:10px; color:var(--text-3); width:52px;">{{ $estDevisOuBC ? 'Document' : 'Facture' }}</span>
                                <a href="{{ $routeImprimer }}" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;"
                                   title="{{ $estDevisOuBC ? 'Voir le document' : 'Voir la facture établie par Selflow' }}">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="{{ $routePdfOriginale }}?modele=1" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Télécharger le document établi par Selflow (PDF)">
                                    <i class="fas fa-download"></i>
                                </a>
                                {{-- La facture au client par e-mail (23/11/2026). --}}
                                @if(!$estDevisOuBC && !$isCaissier && $vente->etape === 'Facture' && $vente->client?->email)
                                    <form method="POST" action="{{ route('admin.ventes.envoyer_email', $vente) }}" style="margin:0;">
                                        @csrf
                                        <button class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;"
                                                title="{{ $vente->envoyee_au_client_le ? 'Déjà envoyée le ' . \Illuminate\Support\Carbon::parse($vente->envoyee_au_client_le)->format('d/m/Y à H:i') . '. Renvoyer ?' : 'Envoyer la facture au client par e-mail' }}">
                                            <i class="fas {{ $vente->envoyee_au_client_le ? 'fa-envelope-circle-check' : 'fa-envelope' }}"></i> E-mail
                                        </button>
                                    </form>
                                @endif
                            </div>
                            @if(!$estDevisOuBC)
                            <div style="display:flex; gap:6px; align-items:center;">
                                <span style="font-size:10px; color:var(--text-3); width:52px;">Reçu</span>
                                @if($ticketUrl)
                                    <a href="{{ $ticketUrl }}" target="_blank" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Voir le reçu, établi à partir de cette facture">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ $isCaissier ? route('caissier.ventes.ticket.pdf', $vente) : route('admin.ventes.ticket.pdf', $vente) }}"
                                       class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Télécharger le reçu (PDF)">
                                        <i class="fas fa-download"></i>
                                    </a>
                                @else
                                    <span style="color:var(--text-3); font-size:11px;">—</span>
                                @endif
                            </div>
                            @endif
                        </div>
                    </td>

                    {{-- Colonne Actions --}}
                    <td style="white-space: nowrap;">
                        <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                            {{-- « Voir » est passé sous « Originale » : ce n'est
                                 pas une action, c'est un document. --}}
                            @if($voirArchives)
                                {{-- Mode archives : seul bouton Supprimer --}}
                                <form method="POST" action="{{ $routeSupprimer }}" style="display:inline; margin:0;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm" style="background:#fef2f2; color:#dc2626; border:0.5px solid #fca5a5; font-weight:700; font-size:11px; padding:4px 8px;">
                                        <i class="fas fa-trash"></i> Supprimer
                                    </button>
                                </form>
                            @elseif($estDevisOuBC && $vente->estAnnulee())
                                {{-- Devis ou commande annulé(e) (26/10/2026) : plus rien à faire. --}}
                                <div style="white-space:normal; max-width:220px;">
                                    <span class="badge" style="background:#dc2626; color:#fff; font-weight:700; font-size:11px; padding:4px 8px; border-radius:6px;">
                                        <i class="fas fa-ban"></i> Annulé(e)
                                    </span>
                                    @if($motifAnnulation = $vente->motifAnnulation())
                                        <div style="font-size:11px; color:#b91c1c; margin-top:4px;">Motif : {{ $motifAnnulation }}</div>
                                    @endif
                                </div>
                            @elseif($estDevisOuBC)
                                {{-- Mode Devis / Bon de commande : actions de workflow --}}

                                {{-- Modifier : seulement ce qui se modifie encore.
                                     Un devis accepté ou converti, une commande
                                     livrée répondaient 403. --}}
                                @if(!$vente->estFige())
                                <a href="{{ $routeModifier }}" class="btn btn-outline btn-sm" style="padding:4px 8px; font-size:11px;" title="Modifier">
                                    <i class="fas fa-edit"></i> Modifier
                                </a>
                                @endif

                                {{-- Envoyer (si statut Brouillon) --}}
                                @if($vente->statut !== 'Envoyé')
                                <form method="POST" action="{{ $routeEnvoyer }}" style="display:inline; margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-sm" style="background:#e0f2fe; color:#0369a1; border:0.5px solid #7dd3fc; font-weight:700; font-size:11px; padding:4px 8px;" title="Marquer comme envoyé">
                                        <i class="fas fa-paper-plane"></i> Envoyer
                                    </button>
                                </form>
                                @endif

                                {{-- Passer en commande (Devis → BC) --}}
                                @if($etapeActive === 'Devis')
                                <form method="POST" action="{{ $routeConvertirCommande }}" style="display:inline; margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-sm" style="background:#fefce8; color:#854d0e; border:0.5px solid #fde68a; font-weight:700; font-size:11px; padding:4px 8px;" title="Convertir en bon de commande">
                                        <i class="fas fa-arrow-right"></i> &rarr; Commande
                                    </button>
                                </form>
                                @endif

                                {{-- Passer en BL (BC → BL) --}}
                                @if($etapeActive === 'Bon de commande')
                                    {{-- Une commande se livre en autant de bons
                                         qu'il le faut, chacun plafonné au reste. --}}
                                    @foreach($vente->bonsLivraison as $blCommande)
                                    <a href="{{ $isCaissier ? route('caissier.ventes.livraison.voir', $blCommande) : route('admin.ventes.livraison.voir', $blCommande) }}"
                                       class="btn btn-sm" style="background:#e0f2fe; color:#0369a1; border:0.5px solid #7dd3fc; font-weight:700; font-size:11px; padding:4px 8px;" title="Voir le bon de livraison">
                                        <i class="fas fa-truck"></i> {{ $blCommande->numero_bl }}
                                    </a>
                                    @endforeach
                                    @if(!$vente->estConverti() && !$vente->estEntierementLivree())
                                    <a href="{{ $isCaissier ? route('caissier.ventes.livraison.creer', $vente) : route('admin.ventes.livraison.creer', $vente) }}"
                                       class="btn btn-sm" style="background:#e0f2fe; color:#0369a1; border:0.5px solid #7dd3fc; font-weight:700; font-size:11px; padding:4px 8px;" title="Créer un bon de livraison pour le reste à livrer">
                                        <i class="fas fa-truck"></i> &rarr; BL
                                    </a>
                                    @endif
                                @endif

                                {{-- Annuler un devis ou une commande ni livré(e) ni
                                     transformé(e) (26/10/2026). L'administrateur l'a
                                     d'office, les autres sur habilitation. --}}
                                @if(!$vente->estConverti() && !$vente->aDesLivraisons()
                                    && ($peutAnnulerCommande ??= \App\Modules\Authentification\Regles\Habilitations::ouvre(Auth::user(), 'admin.ventes.annuler_commande')))
                                <form method="POST" action="{{ $isCaissier ? route('caissier.ventes.annuler_commande', $vente) : route('admin.ventes.annuler_commande', $vente) }}"
                                      class="form-annuler-commande" style="display:inline; margin:0;"
                                      data-numero="{{ $vente->numero_facture }}"
                                      onsubmit="return demanderMotifAnnulation(this);">
                                    @csrf
                                    <input type="hidden" name="motif" value="">
                                    <button type="submit" class="btn btn-sm" style="background:#fef2f2; color:#dc2626; border:0.5px solid #fca5a5; font-weight:700; font-size:11px; padding:4px 8px;" title="Annuler ce document">
                                        <i class="fas fa-ban"></i> Annuler
                                    </button>
                                </form>
                                @endif

                            @else
                                {{-- Mode Facture : une seule action. Le
                                     téléchargement et le reçu sont passés dans
                                     leurs colonnes ; « Modifier » a été retiré —
                                     une facture établie ne se reprend pas, et le
                                     bouton l'offrait dès qu'elle n'était pas
                                     encore normalisée, c'est-à-dire après
                                     qu'elle avait pu être remise au client. --}}
                                @if($vente->estAnnulee())
                                {{-- Annulée avant normalisation : plus rien à faire. --}}
                                <div style="white-space:normal; max-width:220px;">
                                    <span class="badge" style="background:#dc2626; color:#fff; font-weight:700; font-size:11px; padding:4px 8px; border-radius:6px;">
                                        <i class="fas fa-ban"></i> Annulée
                                    </span>
                                    @if($motifAnnulation = $vente->motifAnnulation())
                                        <div style="font-size:11px; color:#b91c1c; margin-top:4px;">Motif : {{ $motifAnnulation }}</div>
                                    @endif
                                </div>
                                @elseif($vente->type_facture === 'avoir' && $vente->estAnnulationInterne())
                                <span style="color:var(--text-3); font-size:11px;" title="Avoir interne d'une annulation : il ne part pas à la DGI">Annulation interne</span>
                                @elseif(!$vente->normalise)
                                @unless($routeRobotEntreprise)
                                <form method="POST" action="{{ $isCaissier ? route('caissier.ventes.normaliser', $vente) : route('admin.ventes.normaliser', $vente) }}" style="display:inline; margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-success btn-sm" style="font-weight:700; font-size:11px; padding:4px 8px;" title="Envoyer cette pièce à la DGI : la facture et le reçu sont certifiés ensemble.">
                                        <i class="fas fa-share-nodes"></i> Normaliser
                                    </button>
                                </form>
                                @endunless
                                {{-- Annuler : seulement avant normalisation. Une
                                     facture certifiée ne s'annule pas, elle se
                                     corrige par un avoir (16/10/2026). --}}
                                {{-- Droit « Annuler une facture vente » (18/10/2026). --}}
                                @if($vente->type_facture !== 'avoir' && ($peutAnnuler ??= \App\Modules\Authentification\Regles\Habilitations::ouvre(Auth::user(), 'admin.ventes.annuler')))
                                <form method="POST" action="{{ $isCaissier ? route('caissier.ventes.annuler', $vente) : route('admin.ventes.annuler', $vente) }}"
                                      class="form-annuler-facture" style="display:inline; margin:0;"
                                      data-numero="{{ $vente->numero_facture }}"
                                      onsubmit="return demanderMotifAnnulation(this);">
                                    @csrf
                                    <input type="hidden" name="motif" value="">
                                    <button type="submit" class="btn btn-sm" style="background:#fef2f2; color:#dc2626; border:0.5px solid #fca5a5; font-weight:700; font-size:11px; padding:4px 8px;" title="Annuler cette facture non normalisée">
                                        <i class="fas fa-ban"></i> Annuler
                                    </button>
                                </form>
                                @endif
                                @else
                                <span style="color:var(--text-3); font-size:11px;">—</span>
                                @endif
                            @endif
                            {{-- La normalisation par le robot du portail (30/11/2026) : une
                                 entreprise sans clé d'API, dont les accès au portail sont confiés. --}}
                            @php
                                $__robot = !$isCaissier && $vente->etape === 'Facture' && !$vente->normalise
                                    ? \App\Modules\Admin\Services\NormalisationParRobotService::accesPour($entrepriseNormalisation) : null;
                                $__suivi = $__robot ? \App\Modules\Admin\Modeles\NormalisationRobot::where('vente_id', $vente->id)->latest('id')->first() : null;
                            @endphp
                            @if($__robot)
                                @if($__suivi && in_array($__suivi->statut, ['en_attente', 'generee'], true))
                                    <span style="font-size:11px; font-weight:700; color:{{ $__suivi->statut === 'en_attente' ? '#b45309' : '#047857' }};" title="{{ $__suivi->message }}">
                                        <i class="fas fa-robot"></i> {{ \App\Modules\Admin\Modeles\NormalisationRobot::STATUTS[$__suivi->statut] ?? $__suivi->statut }}
                                        @if(($__suivi->portail ?? 'test') !== 'production') <span style="color:#7c3aed;">(portail de test)</span> @endif
                                        @if($__suivi->statut === 'en_attente') <span style="font-weight:500; color:var(--text-3);">· depuis {{ (int) $__suivi->created_at?->diffInMinutes(now()) }} min</span> @endif
                                    </span>
                                @else
                                    <form method="POST" action="{{ route('admin.ventes.normaliser_robot', $vente) }}" style="display:inline; margin:0;">
                                        @csrf
                                        <button type="submit" class="btn btn-success btn-sm" style="font-weight:700; font-size:11px; padding:4px 8px;"
                                                title="{{ $__suivi ? 'Dernier essai : ' . $__suivi->message : 'Normalisation par le robot du portail FNE (route choisie pour l\'entreprise)' }}">
                                            <i class="fas fa-share-nodes"></i> {{ $__suivi ? ($__suivi->statut === 'sauvegardee' ? 'Enregistrée sur la FNE · relancer' : 'Relancer') : 'Normaliser' }}
                                        </button>
                                    </form>
                                    @if($__suivi && $__suivi->statut === 'echec' && filled($__suivi->message))
                                        <div style="font-size:10.5px; color:#b91c1c; max-width:260px; white-space:normal; margin-top:3px;" title="{{ $__suivi->message }}">
                                            <i class="fas fa-triangle-exclamation"></i> {{ \Illuminate\Support\Str::limit($__suivi->message, 140) }}
                                        </div>
                                    @endif
                                @endif
                            @endif
                            {{-- Dupliquer (30/11/2026) : la nouvelle vente s'ouvre avec tout repris. --}}
                            @if($vente->type_facture !== 'avoir' && !$voirArchives)
                                <form method="POST" action="{{ route($isCaissier ? 'caissier.ventes.dupliquer' : 'admin.ventes.dupliquer', $vente) }}" style="display:inline; margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-sm" style="background:#fff; color:#0D1B3E; border:0.5px solid var(--border); font-size:11px; padding:4px 8px;" title="Ouvrir une nouvelle vente avec les mêmes éléments">
                                        <i class="fas fa-copy"></i> Dupliquer
                                    </button>
                                </form>
                            @endif
                            {{-- Supprimer une facture saisie par erreur : l'administrateur seulement,
                                 jamais une pièce certifiée (30/11/2026). --}}
                            @if(!$isCaissier && Auth::user()->role === 'admin' && $vente->etape === 'Facture' && !$vente->normalise && blank($vente->numero_fne))
                                <form method="POST" action="{{ route('admin.ventes.supprimer_facture', $vente) }}" style="display:inline; margin:0;">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm" style="background:#fff; color:#991b1b; border:0.5px solid #fca5a5; font-size:11px; padding:4px 8px;" title="Supprimer cette facture (erreur de saisie)">
                                        <i class="fas fa-trash"></i> Supprimer
                                    </button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @if($ventes->hasPages())
        <div style="padding: 16px;">{{ $ventes->appends(request()->query())->links() }}</div>
        @endif
        @endif
        {{-- Fin de @else : section Ventes (Devis / BC / Facture) --}}
        @endif
        @if(!$estBL && $ventes->isNotEmpty() && \App\Support\Structure::aTable('normalisations_robot') && \App\Modules\Admin\Modeles\NormalisationRobot::whereIn('vente_id', $ventes->pluck('id'))->where('statut', 'en_attente')->exists())
        <span id="robot-en-attente" hidden></span>
        @endif
    </div>
</div>

<script>
// Une pièce est chez le robot : la liste se relit toute seule jusqu'à sa
// réponse (02/12/2026 — il fallait recharger à la main, parfois longtemps).
// Depuis le 22/12/2026, seul le tableau se relit, et jamais pendant qu'une
// fenêtre est ouverte ou que des factures sont cochées.
let relectureRobot = null;
function relireSiLeRobotTravaille() {
    clearTimeout(relectureRobot);
    if (!document.getElementById('robot-en-attente')) return;
    relectureRobot = setTimeout(() => {
        const occupe = document.querySelector('.modal.open, .modal-overlay.open, .modal-overlay[style*="flex"], .modal-backdrop[style*="flex"], #modal-annulation[style*="flex"], #carte-liste-ventes .sale-checkbox:checked');
        if (occupe) { relireSiLeRobotTravaille(); return; }
        window.selflowTableaux.aller(location.href, { historique: 'replace' });
    }, 15000);
}
document.addEventListener('DOMContentLoaded', relireSiLeRobotTravaille);
document.addEventListener('selflow:tableau', relireSiLeRobotTravaille);
</script>
<script>
function basculerListePleine(forcer) {
    const carte = document.getElementById('carte-liste-ventes');
    const plein = forcer !== undefined ? forcer : !carte.classList.contains('liste-pleine');
    carte.classList.toggle('liste-pleine', plein);
    document.getElementById('sortie-plein-ecran').style.display = plein ? 'flex' : 'none';
    document.body.style.overflow = plein ? 'hidden' : '';
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && document.getElementById('carte-liste-ventes')?.classList.contains('liste-pleine')) basculerListePleine(false);
});

function telechargerDirectement(url) {
    const iframe = document.createElement('iframe');
    iframe.style.position = 'absolute';
    iframe.style.width = '1024px';
    iframe.style.height = '768px';
    iframe.style.top = '-9999px';
    iframe.style.left = '-9999px';
    iframe.style.border = 'none';
    iframe.src = url;
    document.body.appendChild(iframe);
    setTimeout(() => { iframe.remove(); }, 15000);
}
</script>

@if($type === 'avoir')
<div class="modal-overlay" id="modalNouveauAvoir" style="display:none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); z-index: 9999; align-items: center; justify-content: center; overflow-y: auto; padding: 20px;">
    <div style="background: #fff; border-radius: 16px; max-width: 800px; width: 100%; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); overflow: hidden; display: flex; flex-direction: column; max-height: 90vh;">
        <div style="padding: 20px 24px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; background: #f8fafc;">
            <h3 style="font-size: 18px; font-weight: 800; color: #0f172a; margin: 0; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-file-circle-minus" style="color:#e17055;"></i> Nouvelle Facture d'Avoir
            </h3>
            <button type="button" onclick="fermerModalNouveauAvoir()" style="background:none; border:none; font-size:20px; color:#64748b; cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route($isCaissier ? 'caissier.ventes.avoir.creer_nouveau' : 'admin.ventes.avoir.creer_nouveau') }}" style="margin:0; display:flex; flex-direction:column; overflow:hidden;">
            @csrf
            <div style="padding: 24px; overflow-y: auto; flex-grow: 1; max-height: 60vh;">
                <!-- Choix de la facture d'origine -->
                <div style="margin-bottom: 20px;">
                    <label style="font-weight: 700; font-size: 13px; display: block; margin-bottom: 6px; color: #334155;">Choisir la facture de doit d'origine *</label>
                    <select id="selectFactureAvoir" onchange="if(this.value) { selectionnerFacturePourAvoir(this.value); } else { masquerDetailsFactureAvoir(); }" class="form-control" style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-weight: 600; color: #0f172a; background: #fff;">
                        <option value="">-- Sélectionner une facture --</option>
                        {{-- L'`uuid`, et non le numéro de ligne : c'est lui que
                             portent les adresses de l'application. La liste
                             déroulante rendait `$f->id`, le script le remettait
                             dans `…/facture-details/169`, et la route — qui
                             résout par `uuid` — répondait 404 (Not Found —
                             introuvable). Le script lisait cette réponse en
                             JSON et recevait la page d'erreur en HTML, d'où
                             « Unexpected token '<' » : **choisir une facture
                             d'origine ne faisait rien**, et la console seule le
                             disait.

                             Le champ de recherche voisin, lui, était déjà
                             corrigé — c'est ce qui a laissé le défaut ici. --}}
                        @foreach($facturesDispo as $f)
                            <option value="{{ $f->uuid }}">{{ $f->libellePourAvoir() }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="factureDetailsAvoir" style="display: none;">
                    <input type="hidden" name="parent_id" id="avoir_parent_id">
                    
                    <div style="background: #f1f5f9; padding: 14px 18px; border-radius: 10px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; border-left: 4px solid #e17055;">
                        <div>
                            <div style="font-size: 12px; color: #64748b; font-weight: 600; text-transform: uppercase;">Facture Sélectionnée</div>
                            <div id="avoir_facture_ref" style="font-size: 16px; font-weight: 800; color: #0f172a;">FAC-0000</div>
                        </div>
                        <div style="text-align: right;">
                            <div style="font-size: 12px; color: #64748b; font-weight: 600; text-transform: uppercase;">Client d'origine</div>
                            <div id="avoir_client_nom" style="font-size: 15px; font-weight: 700; color: #0f172a;">—</div>
                        </div>
                    </div>

                    <!-- Raison / Motif -->
                    <div class="form-group" style="margin-bottom: 20px;">
                        <label style="font-weight: 700; font-size: 13px; display: block; margin-bottom: 6px; color: #334155;">Motif / Raison de l'avoir *</label>
                        <input type="text" name="raison" class="form-control" required placeholder="Ex: Retour produit défectueux, remise commerciale..." style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px;">
                    </div>

                    {{-- Le rattachement à un reçu déjà émis ne se saisit plus :
                         Selflow émet la pièce, il n'existe aucun reçu antérieur à
                         confirmer. --}}

                    <!-- Articles -->
                    <label style="font-weight: 700; font-size: 13px; display: block; margin-bottom: 10px; color: #334155;">Sélectionner les articles et ajuster les quantités à créditer</label>
                    <table class="table" style="width: 100%; border-collapse: collapse; font-size: 13px;">
                        <thead>
                            <tr style="background:#f8fafc; border-bottom: 1.5px solid #cbd5e1; text-align: left;">
                                <th style="padding: 10px;">Désignation</th>
                                <th style="padding: 10px; text-align: center; width: 100px;">Qté Initiale</th>
                                <th style="padding: 10px; text-align: center; width: 120px;">Qté Avoir</th>
                                <th style="padding: 10px; text-align: right; width: 120px;">Prix Unit.</th>
                                <th style="padding: 10px; width: 180px;">Action sur Stock</th>
                            </tr>
                        </thead>
                        <tbody id="avoirItemsTableBody">
                            <!-- Rempli dynamiquement -->
                        </tbody>
                    </table>

                    <!-- Ajout d'autres articles / Saisies libres -->
                    <div style="margin-top: 24px; border-top: 1.5px solid #cbd5e1; padding-top: 16px;">
                        <h4 style="font-size: 14px; font-weight: 700; color: #0f172a; margin-bottom: 12px; display: flex; align-items: center; gap: 6px; text-align: left;">
                            <i class="fas fa-plus-circle" style="color:#e17055;"></i> Ajouter d'autres articles
                        </h4>
                        
                        <div style="display: flex; gap: 8px; margin-bottom: 14px; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px;">
                            <button type="button" id="tab_catalog_btn" onclick="switchAddMode('catalog')" style="padding: 6px 12px; font-size: 11px; font-weight:700; border-radius: 6px; border: none; cursor: pointer; background: #e17055; color: #fff;">Catalogue Produits</button>
                            <button type="button" id="tab_free_btn" onclick="switchAddMode('free')" style="padding: 6px 12px; font-size: 11px; font-weight:700; border-radius: 6px; border: 1px solid #cbd5e1; cursor: pointer; background: #fff; color: #475569;">Saisie Libre (Hors Catalogue)</button>
                        </div>

                        <!-- Panel Catalogue -->
                        <div id="panel_catalog" style="display: block; background: #f8fafc; padding: 14px; border-radius: 8px; border: 1px solid #e2e8f0;">
                            <div style="display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 10px; align-items: end;">
                                <div style="text-align: left;">
                                    <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Sélectionner le produit *</label>
                                    <select id="catalog_product_id" onchange="onCatalogProductChange()" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; background:#fff; font-size: 12px;">
                                        <option value="">-- Choisir un produit --</option>
                                    </select>
                                </div>
                                <div style="text-align: left;">
                                    <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Quantité *</label>
                                    <input type="number" id="catalog_qty" value="1" min="1" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; text-align: center;">
                                </div>
                                <div style="text-align: left;">
                                    <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Prix U. Avoir *</label>
                                    <input type="number" id="catalog_price" value="0" min="0" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; text-align: right;">
                                </div>
                                <div>
                                    <button type="button" onclick="ajouterArticleDuCatalogue()" style="width: 100%; padding: 8px 12px; background: #e17055; color: #fff; border: none; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 4px; height: 35px;">
                                        <i class="fas fa-plus"></i> Ajouter
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Panel Saisie Libre -->
                        <div id="panel_free" style="display: none; background: #f8fafc; padding: 14px; border-radius: 8px; border: 1px solid #e2e8f0;">
                            <div style="display: grid; grid-template-columns: 2fr 1fr 1fr 1fr 1fr; gap: 10px; align-items: end;">
                                <div style="text-align: left;">
                                    <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Description / Libellé *</label>
                                    <input type="text" id="free_label" placeholder="Ex: Remise ou correction" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px;">
                                </div>
                                <div style="text-align: left;">
                                    <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Quantité *</label>
                                    <input type="number" id="free_qty" value="1" min="1" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; text-align: center;">
                                </div>
                                <div style="text-align: left;">
                                    <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Prix U. Avoir *</label>
                                    <input type="number" id="free_price" value="0" min="0" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; text-align: right;">
                                </div>
                                <div style="text-align: left;">
                                    <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Taux TVA</label>
                                    <select id="free_tva_rate" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; background:#fff; font-size: 12px;">
                                        <option value="18">TVA 18%</option>
                                        <option value="0">TVA 0%</option>
                                    </select>
                                </div>
                                <div>
                                    <button type="button" onclick="ajouterSaisieLibre()" style="width: 100%; padding: 8px 12px; background: #e17055; color: #fff; border: none; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 4px; height: 35px;">
                                        <i class="fas fa-plus"></i> Ajouter
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div style="padding: 16px 24px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px; background: #f8fafc;">
                <button type="button" class="btn btn-outline" onclick="fermerModalNouveauAvoir()">Annuler</button>
                <button type="submit" id="btnValiderAvoir" class="btn" style="background:#e17055; color:#fff;" disabled>Créer la Facture d'Avoir</button>
            </div>
        </form>
    </div>
</div>


<script>
let searchTimeout = null;
let catalogProducts = {};
let customItemCounter = 0;

function switchAddMode(mode) {
    const tabCatalog = document.getElementById('tab_catalog_btn');
    const tabFree = document.getElementById('tab_free_btn');
    const panelCatalog = document.getElementById('panel_catalog');
    const panelFree = document.getElementById('panel_free');
    
    if (mode === 'catalog') {
        tabCatalog.style.background = '#e17055';
        tabCatalog.style.color = '#fff';
        tabCatalog.style.border = 'none';
        
        tabFree.style.background = '#fff';
        tabFree.style.color = '#475569';
        tabFree.style.border = '1px solid #cbd5e1';
        
        panelCatalog.style.display = 'block';
        panelFree.style.display = 'none';
    } else {
        tabFree.style.background = '#e17055';
        tabFree.style.color = '#fff';
        tabFree.style.border = 'none';
        
        tabCatalog.style.background = '#fff';
        tabCatalog.style.color = '#475569';
        tabCatalog.style.border = '1px solid #cbd5e1';
        
        panelCatalog.style.display = 'none';
        panelFree.style.display = 'block';
    }
}

function chargerProduitsParCategorie() {
    const select = document.getElementById('catalog_product_id');
    const url = "{{ route($isCaissier ? 'caissier.ventes.factures.produits_categories' : 'admin.ventes.factures.produits_categories') }}";
    
    fetch(url)
        .then(res => res.json())
        .then(data => {
            catalogProducts = data;
            select.innerHTML = '<option value="">-- Choisir un produit --</option>';
            
            for (const [catName, list] of Object.entries(data)) {
                const group = document.createElement('optgroup');
                group.label = catName;
                
                list.forEach(p => {
                    const opt = document.createElement('option');
                    opt.value = p.id;
                    opt.dataset.price = p.prix_vente;
                    opt.dataset.unit = p.unite;
                    opt.dataset.stockable = p.est_stockable ? 1 : 0;
                    opt.dataset.tva = p.taux_tva;
                    opt.dataset.name = p.nom;
                    opt.textContent = `${p.nom} (${p.prix_vente} F CFA / ${p.unite})`;
                    group.appendChild(opt);
                });
                
                select.appendChild(group);
            }
        });
}

function onCatalogProductChange() {
    const select = document.getElementById('catalog_product_id');
    const selectedOpt = select.options[select.selectedIndex];
    if (!selectedOpt || selectedOpt.value === "") {
        document.getElementById('catalog_price').value = 0;
        return;
    }
    document.getElementById('catalog_price').value = selectedOpt.dataset.price;
}

function ajouterArticleDuCatalogue() {
    const select = document.getElementById('catalog_product_id');
    const selectedOpt = select.options[select.selectedIndex];
    if (!selectedOpt || selectedOpt.value === "") {
        alert("Veuillez sélectionner un produit du catalogue.");
        return;
    }
    
    const productId = selectedOpt.value;
    const price = parseFloat(document.getElementById('catalog_price').value) || 0;
    const qty = parseFloat(document.getElementById('catalog_qty').value) || 1;
    const isStockable = parseInt(selectedOpt.dataset.stockable);
    const tva = selectedOpt.dataset.tva;
    const name = selectedOpt.dataset.name;
    
    customItemCounter++;
    const rowId = `new_catalog_${customItemCounter}`;
    
    const tbody = document.getElementById('avoirItemsTableBody');
    const tr = document.createElement('tr');
    tr.style.borderBottom = '0.5px solid #e2e8f0';
    
    // Designation
    const tdNom = document.createElement('td');
    tdNom.style.padding = '10px';
    tdNom.innerHTML = `
        <strong>${name}</strong> <span style="font-size: 10px; background:#dcfce7; color:#15803d; padding:2px 6px; border-radius:4px; margin-left:4px;">Catalogue</span>
        <input type="hidden" name="items[${rowId}][est_nouveau]" value="1">
        <input type="hidden" name="items[${rowId}][produit_id]" value="${productId}">
        <input type="hidden" name="items[${rowId}][libelle_virtuel]" value="${name}">
        <input type="hidden" name="items[${rowId}][taux_tva]" value="${tva}">
    `;
    tr.appendChild(tdNom);
    
    // Original Qty
    const tdOriginalQty = document.createElement('td');
    tdOriginalQty.style.padding = '10px';
    tdOriginalQty.style.textAlign = 'center';
    tdOriginalQty.style.fontWeight = '600';
    tdOriginalQty.textContent = `—`;
    tr.appendChild(tdOriginalQty);
    
    // Return Qty
    const tdReturnQty = document.createElement('td');
    tdReturnQty.style.padding = '10px';
    tdReturnQty.innerHTML = `<input type="number" name="items[${rowId}][quantite]" class="form-control" value="${qty}" min="0.001" step="0.001" required style="width: 100%; padding: 6px; border: 1px solid #cbd5e1; border-radius: 6px; text-align: center;">`;
    tr.appendChild(tdReturnQty);
    
    // Price
    const tdPrice = document.createElement('td');
    tdPrice.style.padding = '10px';
    tdPrice.style.textAlign = 'right';
    tdPrice.innerHTML = `<input type="number" name="items[${rowId}][prix_unitaire]" class="form-control" value="${price}" min="0" step="0.01" required style="width: 100%; padding: 6px; border: 1px solid #cbd5e1; border-radius: 6px; text-align: right;">`;
    tr.appendChild(tdPrice);
    
    // Stock Action
    const tdStockAction = document.createElement('td');
    tdStockAction.style.padding = '10px';
    if (isStockable) {
        tdStockAction.innerHTML = `
            <select name="items[${rowId}][stock_action]" style="width:100%; padding:6px; border:1px solid #cbd5e1; border-radius:6px; background:#fff;">
                <option value="reinject">Réinjecter en stock (Bon état)</option>
                <option value="scrap">Mettre au rebut (Défectueux)</option>
                <option value="none">Aucun retour physique</option>
            </select>
        `;
    } else {
        tdStockAction.innerHTML = `<span style="color:#64748b; font-style:italic;">Non stockable</span><input type="hidden" name="items[${rowId}][stock_action]" value="none">`;
    }
    tr.appendChild(tdStockAction);
    
    tbody.appendChild(tr);
    
    // Reset selections
    select.value = "";
    document.getElementById('catalog_price').value = 0;
    document.getElementById('catalog_qty').value = 1;
}

function ajouterSaisieLibre() {
    const labelInput = document.getElementById('free_label');
    const label = labelInput.value.trim();
    if (label === "") {
        alert("Veuillez saisir un libellé pour la ligne libre.");
        return;
    }
    
    const price = parseFloat(document.getElementById('free_price').value) || 0;
    const qty = parseFloat(document.getElementById('free_qty').value) || 1;
    const tva = document.getElementById('free_tva_rate').value;
    
    customItemCounter++;
    const rowId = `new_free_${customItemCounter}`;
    
    const tbody = document.getElementById('avoirItemsTableBody');
    const tr = document.createElement('tr');
    tr.style.borderBottom = '0.5px solid #e2e8f0';
    
    // Designation
    const tdNom = document.createElement('td');
    tdNom.style.padding = '10px';
    tdNom.innerHTML = `
        <strong>${label}</strong> <span style="font-size: 10px; background:#e0f2fe; color:#0369a1; padding:2px 6px; border-radius:4px; margin-left:4px;">Saisie libre</span>
        <input type="hidden" name="items[${rowId}][est_nouveau]" value="1">
        <input type="hidden" name="items[${rowId}][libelle_virtuel]" value="${label}">
        <input type="hidden" name="items[${rowId}][taux_tva]" value="${tva}">
    `;
    tr.appendChild(tdNom);
    
    // Original Qty
    const tdOriginalQty = document.createElement('td');
    tdOriginalQty.style.padding = '10px';
    tdOriginalQty.style.textAlign = 'center';
    tdOriginalQty.style.fontWeight = '600';
    tdOriginalQty.textContent = `—`;
    tr.appendChild(tdOriginalQty);
    
    // Return Qty
    const tdReturnQty = document.createElement('td');
    tdReturnQty.style.padding = '10px';
    tdReturnQty.innerHTML = `<input type="number" name="items[${rowId}][quantite]" class="form-control" value="${qty}" min="0.001" step="0.001" required style="width: 100%; padding: 6px; border: 1px solid #cbd5e1; border-radius: 6px; text-align: center;">`;
    tr.appendChild(tdReturnQty);
    
    // Price
    const tdPrice = document.createElement('td');
    tdPrice.style.padding = '10px';
    tdPrice.style.textAlign = 'right';
    tdPrice.innerHTML = `<input type="number" name="items[${rowId}][prix_unitaire]" class="form-control" value="${price}" min="0" step="0.01" required style="width: 100%; padding: 6px; border: 1px solid #cbd5e1; border-radius: 6px; text-align: right;">`;
    tr.appendChild(tdPrice);
    
    // Stock Action
    const tdStockAction = document.createElement('td');
    tdStockAction.style.padding = '10px';
    tdStockAction.innerHTML = `<span style="color:#64748b; font-style:italic;">Non stockable</span><input type="hidden" name="items[${rowId}][stock_action]" value="none">`;
    tr.appendChild(tdStockAction);
    
    tbody.appendChild(tr);
    
    // Reset selections
    labelInput.value = "";
    document.getElementById('free_price').value = 0;
    document.getElementById('free_qty').value = 1;
}

function ouvrirModalNouveauAvoir() {
    document.getElementById('modalNouveauAvoir').style.display = 'flex';
    chargerProduitsParCategorie();
}

function fermerModalNouveauAvoir() {
    document.getElementById('modalNouveauAvoir').style.display = 'none';
    const selectEl = document.getElementById('selectFactureAvoir');
    if (selectEl) selectEl.value = '';
    document.getElementById('factureDetailsAvoir').style.display = 'none';
    document.getElementById('btnValiderAvoir').disabled = true;
}

function masquerDetailsFactureAvoir() {
    document.getElementById('factureDetailsAvoir').style.display = 'none';
    document.getElementById('btnValiderAvoir').disabled = true;
}

function chercherFactures(query) {
    clearTimeout(searchTimeout);
    if (query.length < 2) {
        document.getElementById('autocompleteResults').style.display = 'none';
        return;
    }

    searchTimeout = setTimeout(() => {
        const url = "{{ route($isCaissier ? 'caissier.ventes.factures.rechercher' : 'admin.ventes.factures.rechercher') }}?q=" + encodeURIComponent(query);
        fetch(url)
            .then(res => res.json())
            .then(data => {
                const container = document.getElementById('autocompleteResults');
                container.innerHTML = '';
                if (data.length === 0) {
                    container.innerHTML = '<div style="padding: 10px; color: #64748b; font-style: italic;">Aucune facture trouvée</div>';
                } else {
                    data.forEach(item => {
                        const div = document.createElement('div');
                        div.style.padding = '10px 14px';
                        div.style.cursor = 'pointer';
                        div.style.borderBottom = '0.5px solid #f1f5f9';
                        div.style.fontSize = '13px';
                        div.style.fontWeight = '600';
                        div.style.color = '#0f172a';
                        div.innerHTML = item.text;
                        div.onclick = () => selectionnerFacturePourAvoir(item.id);
                        div.onmouseover = () => div.style.background = '#f1f5f9';
                        div.onmouseout = () => div.style.background = '#fff';
                        container.appendChild(div);
                    });
                }
                container.style.display = 'block';
            });
    }, 300);
}

function selectionnerFacturePourAvoir(id) {
    const baseUrl = "{{ route($isCaissier ? 'caissier.ventes.factures.details' : 'admin.ventes.factures.details', ':id') }}";
    const url = baseUrl.replace(':id', id);

    fetch(url)
        .then(res => res.json())
        .then(data => {
            document.getElementById('avoir_parent_id').value = data.id;
            document.getElementById('avoir_facture_ref').textContent = data.numero_facture;
            document.getElementById('avoir_client_nom').textContent = data.client_nom;

            const tbody = document.getElementById('avoirItemsTableBody');
            tbody.innerHTML = '';
            
            data.details.forEach(item => {
                const tr = document.createElement('tr');
                tr.style.borderBottom = '0.5px solid #e2e8f0';
                
                // Designation
                const tdNom = document.createElement('td');
                tdNom.style.padding = '10px';
                tdNom.innerHTML = `<strong>${item.libelle}</strong><input type="hidden" name="items[${item.id}][id]" value="${item.id}">`;
                tr.appendChild(tdNom);
                
                // Original Qty
                const tdOriginalQty = document.createElement('td');
                tdOriginalQty.style.padding = '10px';
                tdOriginalQty.style.textAlign = 'center';
                tdOriginalQty.style.fontWeight = '600';
                // Une facture peut avoir deja fait l'objet d'un avoir partiel :
                // on montre alors ce qui reste reellement a crediter.
                const restante = item.quantite_restante !== undefined
                    ? item.quantite_restante
                    : item.quantite;
                const dejaCredite = item.quantite_creditee || 0;

                tdOriginalQty.innerHTML = `${item.quantite} ${item.unite}`
                    + (dejaCredite > 0
                        ? `<div style="font-size:10px;font-weight:500;color:#b45309;margin-top:2px;">deja credite : ${dejaCredite} — reste ${restante}</div>`
                        : '');
                tr.appendChild(tdOriginalQty);
                
                // Return Qty
                const tdReturnQty = document.createElement('td');
                tdReturnQty.style.padding = '10px';
                tdReturnQty.innerHTML = `<input type="number" name="items[${item.id}][quantite]" class="form-control" value="${restante}" min="0" step="0.001" max="${restante}" ${restante <= 0 ? 'disabled' : 'required'} style="width: 100%; padding: 6px; border: 1px solid #cbd5e1; border-radius: 6px; text-align: center;">`;
                tr.appendChild(tdReturnQty);
                
                // Price
                const tdPrice = document.createElement('td');
                tdPrice.style.padding = '10px';
                tdPrice.style.textAlign = 'right';
                tdPrice.innerHTML = `<input type="number" name="items[${item.id}][prix_unitaire]" class="form-control" value="${item.prix_unitaire}" min="0" step="0.01" required style="width: 100%; padding: 6px; border: 1px solid #cbd5e1; border-radius: 6px; text-align: right;">`;
                tr.appendChild(tdPrice);
                
                // Stock Action
                const tdStockAction = document.createElement('td');
                tdStockAction.style.padding = '10px';
                if (item.est_stockable) {
                    tdStockAction.innerHTML = `
                        <select name="items[${item.id}][stock_action]" style="width:100%; padding:6px; border:1px solid #cbd5e1; border-radius:6px; background:#fff;">
                            <option value="reinject">Réinjecter en stock (Bon état)</option>
                            <option value="scrap">Mettre au rebut (Défectueux)</option>
                            <option value="none">Aucun retour physique</option>
                        </select>
                    `;
                } else {
                    tdStockAction.innerHTML = `<span style="color:#64748b; font-style:italic;">Non stockable</span><input type="hidden" name="items[${item.id}][stock_action]" value="none">`;
                }
                tr.appendChild(tdStockAction);
                
                tbody.appendChild(tr);
            });
            
            document.getElementById('factureDetailsAvoir').style.display = 'block';
            document.getElementById('btnValiderAvoir').disabled = false;
        });
}

</script>
@endif

{{-- Modal choix facturation & règlement pour les BL depuis la liste --}}
<div class="modal-overlay" id="modal-facturer-bl" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.6); backdrop-filter:blur(4px); z-index:9999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#fff; border-radius:14px; max-width:480px; width:100%; padding:28px; box-shadow:0 20px 60px rgba(0,0,0,.2); margin:auto; display:flex; flex-direction:column;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <h3 style="font-size:18px; font-weight:800; margin:0; display:flex; align-items:center; gap:8px;">
                <i class="fas fa-file-invoice-dollar" style="color:#047857;"></i> Valider & Facturer
            </h3>
            <button type="button" onclick="document.getElementById('modal-facturer-bl').style.display='none'" style="background:none; border:none; font-size:20px; color:#64748b; cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
        <p style="font-size:13px; color:#6b7280; margin-bottom:20px;">Veuillez configurer les options de facturation et de règlement :</p>

        <form method="POST" action="" id="form-convert-bl-facture-list" style="margin:0;">
            @csrf

            {{-- 1. Base de facturation --}}
            <div style="margin-bottom:18px;">
                <label style="font-weight:700; font-size:12px; text-transform:uppercase; color:#475569; display:block; margin-bottom:6px;">Base de facturation</label>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <label style="border:1px solid #047857; background:#f0fdf4; border-radius:8px; padding:10px; cursor:pointer; display:flex; gap:8px; align-items:center;" id="label-livree-list">
                        <input type="radio" name="base_facturation" id="r-livree-list" value="livree" checked onchange="majBaseFacturationList()">
                        <span style="font-size:12.5px; font-weight:600;">Qtés livrées (BL)</span>
                    </label>
                    <label style="border:1px solid #e2e5ec; border-radius:8px; padding:10px; cursor:pointer; display:flex; gap:8px; align-items:center;" id="label-commandee-list">
                        <input type="radio" name="base_facturation" id="r-commandee-list" value="commandee" onchange="majBaseFacturationList()">
                        <span style="font-size:12.5px; font-weight:600;">Qtés BC d'origine</span>
                    </label>
                </div>
            </div>

            {{-- 2. Mode de paiement --}}
            <div style="margin-bottom:18px;">
                <label style="font-weight:700; font-size:12px; text-transform:uppercase; color:#475569; display:block; margin-bottom:6px;">Mode de paiement <span style="color:#dc2626">*</span></label>
                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px;">
                    <label style="border:1px solid #047857; background:#f0fdf4; border-radius:8px; padding:10px; cursor:pointer; text-align:center;" id="label-mode-caisse-list">
                        <input type="radio" name="mode_paiement" value="Caisse" checked style="display:none;" onchange="selectionnerModeList('Caisse')">
                        <span style="font-size:12.5px; font-weight:700; color:#166534;">Caisse</span>
                    </label>
                    <label style="border:1px solid #e2e5ec; border-radius:8px; padding:10px; cursor:pointer; text-align:center;" id="label-mode-banque-list">
                        <input type="radio" name="mode_paiement" value="Banque" style="display:none;" onchange="selectionnerModeList('Banque')">
                        <span style="font-size:12.5px; font-weight:700; color:#475569;">Banque</span>
                    </label>
                    <label style="border:1px solid #e2e5ec; border-radius:8px; padding:10px; cursor:pointer; text-align:center;" id="label-mode-credit-list">
                        <input type="radio" name="mode_paiement" value="Crédit" style="display:none;" onchange="selectionnerModeList('Crédit')">
                        <span style="font-size:12.5px; font-weight:700; color:#475569;">Crédit</span>
                    </label>
                </div>
            </div>

            {{-- Bloc Banque (caché par défaut) --}}
            <div id="selection-banque-bl-list" style="display:none; background:#f8fafc; border:1px solid #e2e5ec; border-radius:10px; padding:16px; margin-bottom:18px;">
                <div style="margin-bottom:12px;">
                    <label style="font-weight:600; font-size:12px; display:block; margin-bottom:4px;">Sélectionner la banque *</label>
                    <select name="banque_id" id="bl-banque-select-list" style="width:100%; padding:8px; border:1px solid #cbd5e1; border-radius:6px; background:#fff;">
                        <option value="">Choisir la banque</option>
                        @if(isset($banques))
                        @foreach($banques as $b)
                            <option value="{{ $b->id }}">{{ $b->intitule }} ({{ $b->code }})</option>
                        @endforeach
                        @endif
                    </select>
                </div>
                <div style="margin-bottom:12px;">
                    <label style="font-weight:600; font-size:12px; display:block; margin-bottom:4px;">Moyen de paiement bancaire *</label>
                    <select name="moyen_bancaire" id="bl-moyen-select-list" style="width:100%; padding:8px; border:1px solid #cbd5e1; border-radius:6px; background:#fff;">
                        <option value="">Choisir le moyen</option>
                        <option value="carte">Carte bancaire</option>
                        <option value="virement">Virement</option>
                        <option value="cheque">Chèque</option>
                    </select>
                </div>
                <div>
                    <label style="font-weight:600; font-size:12px; display:block; margin-bottom:4px;">Référence *</label>
                    <input type="text" name="reference_paiement" id="bl-ref-input-list" placeholder="Numéro..." style="width:100%; padding:8px; border:1px solid #cbd5e1; border-radius:6px;">
                </div>
            </div>

            {{-- 3. Montant payé --}}
            <div style="margin-bottom:18px;" id="bloc-montant-paye-list">
                <label style="font-weight:700; font-size:12px; text-transform:uppercase; color:#475569; display:block; margin-bottom:6px;" id="label-montant-paye-list">Montant reçu / réglé *</label>
                <input type="number" name="montant_paye" id="bl-montant-input-list" value="0" min="0" step="0.01" style="width:100%; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; font-size:14px; font-weight:700;">
            </div>

            {{-- 4. Case à cocher Livraison Immédiate --}}
            <div id="container-livraison-immediate-list" style="margin-bottom:20px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:12px 14px; display:none;">
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-weight:600; font-size:13px; color:#166534;">
                    <input type="checkbox" name="livraison_immediate" value="1" checked style="width:16px; height:16px; cursor:pointer;">
                    Marquer la livraison comme immédiate et finale ?
                </label>
            </div>

            <div style="display:flex; gap:10px; justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modal-facturer-bl').style.display='none'" style="padding:9px 18px; border-radius:8px; border:1px solid #cbd5e1; background:#fff; font-weight:600; cursor:pointer;">
                    Annuler
                </button>
                <button type="submit" style="padding:9px 18px; border-radius:8px; background:#047857; color:#fff; border:none; font-weight:700; cursor:pointer;">
                    <i class="fas fa-check"></i> Créer la Facture
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function selectionnerModeList(mode) {
    const modes = {
        'Caisse': { label: 'label-mode-caisse-list', border: '#047857', bg: '#f0fdf4', tx: '#166534' },
        'Banque': { label: 'label-mode-banque-list', border: '#0284c7', bg: '#f0f9ff', tx: '#0369a1' },
        'Crédit': { label: 'label-mode-credit-list', border: '#dc2626', bg: '#fef2f2', tx: '#991b1b' }
    };

    // Reset all labels
    Object.keys(modes).forEach(m => {
        const el = document.getElementById(modes[m].label);
        if (el) {
            el.style.border = '1px solid #e2e5ec';
            el.style.background = '#fff';
            el.querySelector('span').style.color = '#475569';
            el.querySelector('input').checked = (m === mode);
        }
    });

    // Style the active label
    const active = modes[mode];
    const activeEl = document.getElementById(active.label);
    if (activeEl) {
        activeEl.style.border = '1px solid ' + active.border;
        activeEl.style.background = active.bg;
        activeEl.querySelector('span').style.color = active.tx;
    }

    // Toggle blocks
    const banqueBlock = document.getElementById('selection-banque-bl-list');
    const montantBlock = document.getElementById('bloc-montant-paye-list');
    const banqueSelect = document.getElementById('bl-banque-select-list');
    const moyenSelect = document.getElementById('bl-moyen-select-list');
    const refInput = document.getElementById('bl-ref-input-list');
    const montantInput = document.getElementById('bl-montant-input-list');

    if (mode === 'Banque') {
        banqueBlock.style.display = 'block';
        montantBlock.style.display = 'block';
        if (banqueSelect) banqueSelect.required = true;
        if (moyenSelect) moyenSelect.required = true;
        if (refInput) refInput.required = true;
        if (montantInput) montantInput.disabled = false;
    } else if (mode === 'Caisse') {
        banqueBlock.style.display = 'none';
        montantBlock.style.display = 'block';
        if (banqueSelect) banqueSelect.required = false;
        if (moyenSelect) moyenSelect.required = false;
        if (refInput) refInput.required = false;
        if (montantInput) montantInput.disabled = false;
    } else { // Crédit
        banqueBlock.style.display = 'none';
        montantBlock.style.display = 'none';
        if (banqueSelect) banqueSelect.required = false;
        if (moyenSelect) moyenSelect.required = false;
        if (refInput) refInput.required = false;
        if (montantInput) {
            montantInput.value = 0;
            montantInput.disabled = true;
        }
    }
}

function majBaseFacturationList() {
    const isLivree = document.getElementById('r-livree-list').checked;
    const labelLivree = document.getElementById('label-livree-list');
    const labelCommandee = document.getElementById('label-commandee-list');

    if (isLivree) {
        labelLivree.style.border = '1px solid #047857';
        labelLivree.style.background = '#f0fdf4';
        labelCommandee.style.border = '1px solid #e2e5ec';
        labelCommandee.style.background = '#fff';
    } else {
        labelCommandee.style.border = '1px solid #047857';
        labelCommandee.style.background = '#f0fdf4';
        labelLivree.style.border = '1px solid #e2e5ec';
        labelLivree.style.background = '#fff';
    }
}

function ouvrirModalFacturerBL(actionUrl, totalTtc, dejaLivre) {
    const modal = document.getElementById('modal-facturer-bl');
    const form = document.getElementById('form-convert-bl-facture-list');
    
    form.action = actionUrl;
    
    const montantInput = document.getElementById('bl-montant-input-list');
    // Au centime : le montant proposé est le total exact (ANO-SF-06).
    montantInput.value = Math.round(totalTtc * 100) / 100;
    
    const checkContainer = document.getElementById('container-livraison-immediate-list');
    if (dejaLivre) {
        checkContainer.style.display = 'none';
    } else {
        checkContainer.style.display = 'block';
    }
    
    selectionnerModeList('Caisse');
    document.getElementById('r-livree-list').checked = true;
    majBaseFacturationList();
    
    modal.style.display = 'flex';
}

document.addEventListener('DOMContentLoaded', () => {
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-facturer-bl');
        if (btn) {
            e.preventDefault();
            const actionUrl = btn.getAttribute('data-action');
            const totalTtc  = parseFloat(btn.getAttribute('data-total')) || 0;
            const dejaLivre = parseInt(btn.getAttribute('data-deja-livre')) || 0;
            ouvrirModalFacturerBL(actionUrl, totalTtc, dejaLivre);
        }
    });
});

@if($activerSelectionGroup)
let selectedSalesIds = [];

function toggleAllSales(master) {
    const checkboxes = document.querySelectorAll('.sale-checkbox');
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
    
    updateSelectedSalesCount();
}

function onSaleCheckboxChange(cb) {
    const checked = document.querySelectorAll('.sale-checkbox:checked');
    if (checked.length > 15) {
        alert("Vous ne pouvez pas sélectionner plus de 15 factures pour la normalisation par lot.");
        cb.checked = false;
    }
    updateSelectedSalesCount();
}

function updateSelectedSalesCount() {
    const checked = document.querySelectorAll('.sale-checkbox:checked');
    selectedSalesIds = Array.from(checked).map(cb => cb.value);
    
    document.getElementById('batch-selected-count').textContent = selectedSalesIds.length;
    const btn = document.getElementById('btn-batch-normalise');
    btn.disabled = selectedSalesIds.length === 0;
}

// Un tableau remplacé (page, filtre) repart sans aucune facture cochée.
document.addEventListener('selflow:tableau', updateSelectedSalesCount);

function selectFirst15NonNormalized() {
    document.querySelectorAll('.sale-checkbox').forEach(cb => cb.checked = false);
    
    const checkboxes = document.querySelectorAll('.sale-checkbox');
    let count = 0;
    for (let i = 0; i < checkboxes.length; i++) {
        if (count < 15) {
            checkboxes[i].checked = true;
            count++;
        } else {
            break;
        }
    }
    
    updateSelectedSalesCount();
}

function lancerBatchNormalisation() {
    if (selectedSalesIds.length === 0) return;
    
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
            ids: selectedSalesIds,
            flux: 'ventes'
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
            alert(`Succès ! ${data.success_count} facture(s) normalisée(s) avec succès.`);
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
    submitBtn.textContent = 'Préparation...';

    fetch("{{ route('admin.fne.schedule_batch') }}", {
        method: "POST",
        headers: { "X-CSRF-TOKEN": "{{ csrf_token() }}" },
        body: formData
    })
    .then(r => r.json().then(data => ({ ok: r.ok, data })))
    .then(({ ok, data }) => {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Lancer le traitement';

        if (!ok || !data.success) {
            errorDiv.textContent = data.message ?? 'Erreur lors du lancement.';
            errorDiv.style.display = 'block';
            return;
        }

        fermerModalPlanification();
        traiterParTranches(data.ids, data.flux);
    })
    .catch(err => {
        errorDiv.textContent = "Erreur de connexion : " + err.message;
        errorDiv.style.display = 'block';
        submitBtn.disabled = false;
        submitBtn.textContent = 'Lancer le traitement';
    });
}

/**
 * Normalisation d'une periode, traitee par tranches successives.
 *
 * Le traitement passait auparavant par une file d'attente : sans worker, rien
 * ne se produisait. Chaque tranche est desormais un appel HTTP synchrone, le
 * meme que celui de la selection manuelle.
 */
const TAILLE_TRANCHE = 5;
let annulationDemandee = false;

function traiterParTranches(ids, flux) {
    annulationDemandee = false;

    const tracker = document.getElementById('background-job-tracker');
    tracker.style.display = 'block';

    const total = ids.length;
    let traites = 0;
    const erreurs = [];

    function majProgression(enCours) {
        const pourcent = total > 0 ? Math.round((traites / total) * 100) : 0;
        document.getElementById('job-progress-bar').style.width = pourcent + '%';
        document.getElementById('job-progress-text').textContent =
            `${traites} / ${total} document(s) normalisé(s) (${pourcent}%)`;
        document.getElementById('job-current-invoice').textContent = enCours || '';
    }

    majProgression('Démarrage…');

    function tranche(depart) {
        if (annulationDemandee) {
            terminer('Traitement annulé.');
            return;
        }

        if (depart >= total) {
            terminer(null);
            return;
        }

        const lot = ids.slice(depart, depart + TAILLE_TRANCHE);
        majProgression(`Traitement de ${lot.length} document(s)…`);

        const corps = new FormData();
        corps.append('flux', flux);
        lot.forEach(id => corps.append('ids[]', id));

        fetch("{{ route('admin.fne.batch_normaliser') }}", {
            method: "POST",
            headers: { "X-CSRF-TOKEN": "{{ csrf_token() }}" },
            body: corps
        })
        .then(r => r.json())
        .then(data => {
            if (data.manquants && window.afficherNormalisationImpossible) {
                window.afficherNormalisationImpossible(data.manquants);
                terminer(null);
                return;
            }
            traites += data.success_count ?? lot.length;
            if (data.errors && data.errors.length) erreurs.push(...data.errors);
            majProgression(null);
            tranche(depart + TAILLE_TRANCHE);
        })
        .catch(err => {
            erreurs.push(err.message);
            terminer(null);
        });
    }

    function terminer(messageAnnulation) {
        majProgression(null);
        setTimeout(() => {
            if (messageAnnulation) {
                alert(messageAnnulation + ` ${traites} document(s) traité(s).`);
            } else if (erreurs.length) {
                alert(`Normalisation terminée : ${traites} document(s) sur ${total}.\n\nErreurs :\n` + erreurs.join('\n'));
            } else {
                alert(`Normalisation terminée : ${traites} document(s) normalisé(s).`);
            }
            window.location.reload();
        }, 400);
    }

    tranche(0);
}

function annulerJobArrierePlan() {
    annulationDemandee = true;
}

@endif
</script>

@if($activerSelectionGroup)
<div id="modal-planifier-fne" class="modal-backdrop" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center; backdrop-filter: blur(4px);">
    <div style="background: #fff; border-radius: 12px; width: 100%; max-width: 450px; box-shadow: 0 10px 25px rgba(0,0,0,0.15); overflow: hidden; animation: modalFadeIn 0.3s;">
        <div style="padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; background: var(--bg2);">
            <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: var(--text);"><i class="fas fa-clock" style="margin-right: 6px; color: var(--primary);"></i> Planifier la normalisation</h3>
            <button type="button" onclick="fermerModalPlanification()" style="background: none; border: none; font-size: 20px; color: var(--text-3); cursor: pointer;"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-planifier-fne" onsubmit="soumettrePlanification(event)">
            @csrf
            <input type="hidden" name="flux" value="ventes">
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
                    <input type="number" name="batch_size" class="form-control" required min="1" max="15" step="1" value="15"
                           oninput="if (this.value > 15) this.value = 15; if (this.value < 1 && this.value !== '') this.value = 1;">
                    <span style="font-size: 11px; color: var(--text-3);">Entre 1 et 15 documents par lancement.</span>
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

{{-- Le motif de l'annulation, dans une vraie fenêtre (16/10/2026) : la boîte
     du navigateur ne se mettait pas en forme et disait « écritures » à une
     entreprise qui n'a pas de comptabilité. --}}
@php $__comptaOuverte = auth()->user()->entreprise?->comptabiliteOuverte(); @endphp
<div id="modal-annulation" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,.5); z-index:10000; align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; border-radius:14px; width:100%; max-width:460px; box-shadow:0 24px 60px rgba(0,0,0,.25); overflow:hidden;">
        <div style="padding:18px 22px; border-bottom:1px solid var(--border); display:flex; gap:12px; align-items:center;">
            <span style="width:38px; height:38px; border-radius:10px; background:#fee2e2; color:#dc2626; display:flex; align-items:center; justify-content:center;"><i class="fas fa-ban"></i></span>
            <div>
                <div style="font-weight:800; font-size:15px;"><span id="annulation-titre">Annuler la facture</span> <span id="annulation-numero"></span></div>
                <div style="font-size:12.5px; color:var(--text-3);" id="annulation-effet"
                     data-facture="Le stock sera réinjecté{{ $__comptaOuverte ? ' et les écritures contre-passées' : '' }}."
                     data-commande="Rien n'a été livré ni facturé : le document reste visible, marqué « Annulé ».">
                    Le stock sera réinjecté{{ $__comptaOuverte ? ' et les écritures contre-passées' : '' }}.
                </div>
            </div>
        </div>
        <div style="padding:18px 22px;">
            <label class="form-label" for="annulation-motif">Motif de l'annulation <span style="color:var(--danger);">*</span></label>
            <textarea id="annulation-motif" class="form-control" rows="3" maxlength="200" placeholder="Ex. : erreur de saisie sur la quantité"></textarea>
            <div id="annulation-erreur" style="display:none; color:#dc2626; font-size:12px; margin-top:6px;">Indiquez le motif de l'annulation.</div>
        </div>
        <div style="padding:14px 22px; border-top:1px solid var(--border); display:flex; justify-content:flex-end; gap:10px;">
            <button type="button" class="btn btn-outline" onclick="fermerAnnulation()">Retour</button>
            <button type="button" class="btn" style="background:#dc2626; color:#fff; border:none;" onclick="confirmerAnnulation()"><i class="fas fa-ban"></i> <span id="annulation-bouton">Annuler la facture</span></button>
        </div>
    </div>
</div>
<script>
var formulaireAnnulation = null;
function demanderMotifAnnulation(form) {
    if (form.dataset.confirme === '1') return true;
    formulaireAnnulation = form;
    document.getElementById('annulation-numero').textContent = form.dataset.numero || '';
    // La même fenêtre sert au devis et à la commande (26/10/2026).
    var commande = form.classList.contains('form-annuler-commande');
    var effet = document.getElementById('annulation-effet');
    document.getElementById('annulation-titre').textContent = commande ? 'Annuler le document' : 'Annuler la facture';
    document.getElementById('annulation-bouton').textContent = commande ? 'Annuler le document' : 'Annuler la facture';
    effet.textContent = commande ? effet.dataset.commande : effet.dataset.facture;
    document.getElementById('annulation-motif').value = '';
    document.getElementById('annulation-erreur').style.display = 'none';
    document.getElementById('modal-annulation').style.display = 'flex';
    setTimeout(function () { document.getElementById('annulation-motif').focus(); }, 50);
    return false;
}
function fermerAnnulation() {
    document.getElementById('modal-annulation').style.display = 'none';
    formulaireAnnulation = null;
}
function confirmerAnnulation() {
    var motif = document.getElementById('annulation-motif').value.trim();
    if (!motif) { document.getElementById('annulation-erreur').style.display = 'block'; return; }
    if (!formulaireAnnulation) return;
    formulaireAnnulation.motif.value = motif;
    formulaireAnnulation.dataset.confirme = '1';
    formulaireAnnulation.submit();
}
document.getElementById('modal-annulation').addEventListener('click', function (e) { if (e.target === this) fermerAnnulation(); });
</script>

<script>
const cleSuiviFneVentes = 'selflow:fne:actualisation:ventes';
async function suivreActualisationFneVentes() {
    const bouton = document.getElementById('btn-actualiser-fne-ventes');
    const statut = document.getElementById('statut-actualiser-fne-ventes');
    if (!statut) return;
    if (bouton) bouton.disabled = true;
    statut.textContent = 'Le relevé des ventes continue en arrière-plan…';
    try {
        const reponse = await fetch(@json(route('admin.ventes.factures.fne.actualiser.statut')), { headers: { 'Accept': 'application/json' } });
        const etat = await reponse.json();
        if (etat.termine) {
            const n = etat.import || {};
            statut.textContent = 'Terminé : ' + (n.importes || 0) + ' nouvelle(s) facture(s), '
                + (n.modifies || 0) + ' relevé(s) identique(s), '
                + (n.ignores || 0) + ' déjà lu(s), ' + (n.erreurs || 0) + ' erreur(s).';
            statut.style.color = n.erreurs ? '#b45309' : '#047857';
            localStorage.removeItem(cleSuiviFneVentes);
            if (bouton) bouton.disabled = false;
            setTimeout(() => window.location.reload(), 2500);
            return;
        }
        if (!reponse.ok || etat.status !== 'success') throw new Error(etat.message || 'Le relevé des ventes a échoué.');
        statut.textContent = 'Récupération des factures de vente FNE en cours… La tâche continue même si vous quittez cette page.';
        setTimeout(suivreActualisationFneVentes, 3000);
    } catch (erreur) {
        // Le détail reste au journal du serveur : l'utilisateur reçoit le pop-up de l'assistance.
        statut.textContent = '';
        if (window.selflowErreurTache) window.selflowErreurTache();
        localStorage.removeItem(cleSuiviFneVentes);
        if (bouton) bouton.disabled = false;
    }
}
async function actualiserFacturesFneVentes() {
    const bouton = document.getElementById('btn-actualiser-fne-ventes');
    const statut = document.getElementById('statut-actualiser-fne-ventes');
    if (!bouton || bouton.disabled) return;
    bouton.disabled = true;
    statut.textContent = 'Demande envoyée : connexion au portail FNE et lancement du relevé…';
    try {
        const lancement = await fetch(@json(route('admin.ventes.factures.fne.actualiser')), {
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
        localStorage.setItem(cleSuiviFneVentes, '1');
        statut.textContent = resultat.message || 'Relevé lancé en arrière-plan.';
        setTimeout(suivreActualisationFneVentes, 1000);
    } catch (erreur) {
        // Le détail reste au journal du serveur : l'utilisateur reçoit le pop-up de l'assistance.
        statut.textContent = '';
        if (window.selflowErreurTache) window.selflowErreurTache();
        bouton.disabled = false;
    }
}
document.addEventListener('DOMContentLoaded', () => {
    if (localStorage.getItem(cleSuiviFneVentes) === '1') suivreActualisationFneVentes();
});
</script>


@if($factureAttente && \Illuminate\Support\Facades\Route::has($routeReglement))
{{-- Encaisser une facture en attente, sans quitter la liste (23/11/2026). --}}
<div class="modal-overlay" id="modalEncaisser">
    <div class="modal" style="max-width:440px;">
        <div class="modal-header"><h3 style="margin:0;"><i class="fas fa-hand-holding-dollar"></i> Encaisser la facture</h3><button class="modal-close" data-modal-close>✕</button></div>
        <form method="POST" action="{{ route($routeReglement) }}">
            @csrf
            <input type="hidden" name="type" value="client">
            <input type="hidden" name="tier_id" id="encaisserClient">
            <input type="hidden" name="numero_facture" id="encaisserNumero">
            <div class="modal-body" style="display:grid; gap:12px;">
                <div id="encaisserLibelle" style="font-size:13px; color:var(--text-2);"></div>
                <label class="form-label" style="margin:0;">Montant reçu (F)<input type="number" name="montant" id="encaisserMontant" class="form-control" min="0.01" step="0.01" required></label>
                <label class="form-label" style="margin:0;">Mode de paiement
                    <select name="mode_paiement" class="form-control" required>
                        <option value="Caisse">Espèces (caisse)</option>
                        <option value="Mobile Money">Mobile Money</option>
                    </select>
                </label>
                <label class="form-label" style="margin:0;">Date<input type="date" name="date_operation" class="form-control" value="{{ date('Y-m-d') }}" required></label>
                <small style="color:var(--text-3);">Pour un paiement par banque (carte, virement, chèque), passez par « Créances &amp; règlements ».</small>
            </div>
            <div class="modal-footer" style="display:flex; justify-content:flex-end; gap:8px;">
                <button type="button" class="btn btn-outline" data-modal-close>Annuler</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> Enregistrer le règlement</button>
            </div>
        </form>
    </div>
</div>
<script>
// Un seul écouteur pour la page : les lignes changent sans rechargement.
document.addEventListener('click', function (e) {
        var b = e.target.closest('.btn-encaisser');
        if (!b) return;
        document.getElementById('encaisserClient').value = b.dataset.client;
        document.getElementById('encaisserNumero').value = b.dataset.numero;
        document.getElementById('encaisserMontant').value = b.dataset.montant || '';
        document.getElementById('encaisserLibelle').textContent = 'Facture ' + b.dataset.numero + (b.dataset.nom ? ' · ' + b.dataset.nom : '');
        document.getElementById('modalEncaisser').classList.add('open');
});
</script>
@endif
@endsection
