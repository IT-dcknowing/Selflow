@extends('admin::gabarits.application')
@section('titre', 'Gestion du stock')
@section('topbar_titre', 'Stock · Inventaire')

@section('contenu')
<div class="page-header">
    <div>
        <h1><i class="fas fa-boxes-stacked"></i> Inventaire du stock</h1>
        <p>{{ $produits->count() }} produit(s) au catalogue</p>
    </div>
    <div style="display:flex; gap:10px;">
        <a href="{{ route('admin.stock.entree') }}" class="btn btn-primary">
            <i class="fas fa-dolly"></i> Entrée de stock
        </a>
        <a href="{{ route('admin.stock.rebut') }}" class="btn btn-outline" style="color:var(--danger); border-color:var(--danger);">
            <i class="fas fa-trash-can"></i> Page Rebut
        </a>
        <a href="{{ route('admin.stock.mouvements') }}" class="btn btn-outline">
            <i class="fas fa-arrows-up-down"></i> Mouvements
        </a>
    </div>
</div>

<div data-tableau="stock">
{{-- Mini-cartes d'activités de stock (Style Odoo) --}}
<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:16px; margin-bottom:20px;">
    {{-- Réception --}}
    <a href="{{ route('admin.stock.receptions') }}" style="text-decoration:none; color:inherit;">
        <div class="card" style="padding:18px 24px; position:relative; overflow:hidden; border-radius:12px; transition:all .2s; margin-bottom:0;"
            onmouseenter="this.style.transform='translateY(-2px)';" onmouseleave="this.style.transform='none';">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <div>
                    <h3 style="font-size:14px; font-weight:700; color:var(--text-3); text-transform:uppercase; margin:0 0 6px 0;">Réceptions</h3>
                    <div style="font-size:24px; font-weight:800; color:var(--primary);">
                        {{ $receptionsATraiter }} à traiter
                    </div>
                </div>
                <div style="width:46px; height:46px; border-radius:50%; background:#e0f2fe; color:#0369a1; display:flex; align-items:center; justify-content:center; font-size:20px;">
                    <i class="fas fa-truck-loading"></i>
                </div>
            </div>
            <div style="position:absolute; bottom:0; left:0; right:0; height:4px; background:#0284c7;"></div>
        </div>
    </a>

    {{-- Transfert Interne --}}
    <a href="{{ route('admin.stock.transferts.index') }}" style="text-decoration:none; color:inherit;">
        <div class="card" style="padding:18px 24px; position:relative; overflow:hidden; border-radius:12px; transition:all .2s; margin-bottom:0;"
            onmouseenter="this.style.transform='translateY(-2px)';" onmouseleave="this.style.transform='none';">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <div>
                    <h3 style="font-size:14px; font-weight:700; color:var(--text-3); text-transform:uppercase; margin:0 0 6px 0;">Transferts internes</h3>
                    <div style="font-size:24px; font-weight:800; color:#d97706;">
                        {{ $transfertsATraiter }} en attente
                    </div>
                </div>
                <div style="width:46px; height:46px; border-radius:50%; background:#fef3c7; color:#d97706; display:flex; align-items:center; justify-content:center; font-size:20px;">
                    <i class="fas fa-exchange-alt"></i>
                </div>
            </div>
            <div style="position:absolute; bottom:0; left:0; right:0; height:4px; background:#d97706;"></div>
        </div>
    </a>

    {{-- Livraison --}}
    <a href="{{ route('admin.stock.livraisons') }}" style="text-decoration:none; color:inherit;">
        <div class="card" style="padding:18px 24px; position:relative; overflow:hidden; border-radius:12px; transition:all .2s; margin-bottom:0;"
            onmouseenter="this.style.transform='translateY(-2px)';" onmouseleave="this.style.transform='none';">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <div>
                    <h3 style="font-size:14px; font-weight:700; color:var(--text-3); text-transform:uppercase; margin:0 0 6px 0;">Livraisons</h3>
                    <div style="font-size:24px; font-weight:800; color:var(--success);">
                        {{ $livraisonsATraiter }} à livrer
                    </div>
                </div>
                <div style="width:46px; height:46px; border-radius:50%; background:#dcfce7; color:#15803d; display:flex; align-items:center; justify-content:center; font-size:20px;">
                    <i class="fas fa-dolly"></i>
                </div>
            </div>
            <div style="position:absolute; bottom:0; left:0; right:0; height:4px; background:#16a34a;"></div>
        </div>
    </a>
</div>

{{-- Sélecteur Multi-sites (Point de Vente). Un membre affecté à un site ne
     voit que le sien (20/10/2026) : pas de filtre à lui proposer. --}}
@unless(auth()->user()->estAffecteAUnSite())
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-bottom:20px; padding: 12px; background: var(--bg2); border: 1px solid var(--border); border-radius: 12px;">
    <div style="display:flex; align-items:center; gap:8px; font-size:13px; font-weight:600; color:var(--text-2);">
        <i class="fas fa-map-location-dot" style="color:var(--primary);"></i>
        Filtrer par site :
    </div>
    <form method="GET" action="{{ route('admin.stock.index') }}" style="display:flex; gap:6px; flex-wrap:wrap; margin:0;">
        <button type="submit" name="point_de_vente_id" value="tout" class="btn btn-sm {{ $pointDeVenteId === 'tout' ? 'btn-primary' : 'btn-outline' }}" style="padding: 6px 12px; font-weight:600; border-radius:8px; cursor:pointer;">
            <i class="fas fa-globe"></i> Tous les sites
        </button>
        @foreach($pointsDeVente as $pdv)
        <button type="submit" name="point_de_vente_id" value="{{ $pdv->id }}" class="btn btn-sm {{ $pointDeVenteId == $pdv->id ? 'btn-primary' : 'btn-outline' }}" style="padding: 6px 12px; font-weight:600; border-radius:8px; cursor:pointer;">
            <i class="fas fa-store"></i> {{ $pdv->nom }}
        </button>
        @endforeach
    </form>
</div>
@endunless

{{-- Filtres catégorie --}}
<div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:18px;">
    <button class="cat-btn active" data-cat="all" onclick="filtrerCat(this)" style="padding:6px 16px; border-radius:20px; border:1px solid var(--border); background:var(--primary); color:#fff; font-size:12px; font-weight:600; cursor:pointer;">Tous</button>
    @foreach($categories as $cat)
    <button class="cat-btn" data-cat="{{ $cat }}" onclick="filtrerCat(this)" style="padding:6px 16px; border-radius:20px; border:1px solid var(--border); background:var(--bg3); color:var(--text-2); font-size:12px; font-weight:600; cursor:pointer;">{{ $cat }}</button>
    @endforeach
</div>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-list"></i> Catalogue complet</h2>
        <input type="text" id="searchStock" placeholder="🔍 Rechercher…" class="form-control" style="width:220px;" oninput="filtrerRecherche(this.value)">
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Référence</th>
                    <th>Produit</th>
                    <th>Catégorie</th>
                    <th>Prix achat</th>
                    <th>Prix vente</th>
                    <th>Stock actuel</th>
                    <th>Commandé</th>
                    <th>À réceptionner</th>
                    <th>Prévision</th>
                    <th>Stock min.</th>
                    <th>État</th>
                    <th>Valeur stock</th>
                </tr>
            </thead>
            <tbody id="tableauStock">
                @foreach($produits as $p)
                @php $numSite = $pointDeVenteId !== 'tout' ? $p->numeroAuSite((int) $pointDeVenteId) : null; @endphp
                <tr data-cat="{{ $p->categorie }}" data-valeur="{{ $p->stock_actuel * $p->prix_achat }}" data-etat="{{ $p->stock_actuel == 0 ? 'rupture' : ($p->stock_actuel <= $p->stock_minimum ? 'faible' : 'ok') }}" data-nom="{{ strtolower($p->nom) }} {{ strtolower($p->reference) }}">
                    <td style="font-family:monospace; color:var(--text-3); font-size:12px;">
                        {{ $p->reference }}
                        @if($numSite)
                            <span style="display:inline-block; margin-left:6px; background:var(--bg3); color:var(--primary); font-weight:700; font-size:10.5px; padding:1px 6px; border-radius:6px;">N° {{ $numSite }}</span>
                        @endif
                    </td>
                    <td style="font-weight:600;">{{ $p->nom }}</td>
                    <td><span class="badge badge-purple">{{ $p->categorie ?? '—' }}</span></td>
                    <td>{{ number_format($p->prix_achat, 0, ',', ' ') }} F</td>
                    <td style="font-weight:600; color:var(--success);">{{ number_format($p->prix_vente, 0, ',', ' ') }} F</td>
                    <td>
                        <span style="font-weight:600; font-size:14px; {{ $p->stock_actuel == 0 ? 'color:var(--danger)' : ($p->stock_actuel <= $p->stock_minimum ? 'color:var(--warning)' : 'color:var(--success)') }}">
                            {{ $p->stock_actuel }}
                        </span>
                        <span style="color:var(--text-3); font-size:11px;"> {{ $p->unite }}</span>
                    </td>
                    <td style="color:var(--text-2); font-size:13px; font-weight: 500;">
                        {{ $p->quantite_commandee }}
                    </td>
                    <td style="color:var(--text-2); font-size:13px; font-weight: 500;">
                        {{ $p->quantite_a_receptionner }}
                    </td>
                    <td>
                        <span style="font-weight:800; font-size:16px; color: var(--primary);">
                            {{ $p->prevision }}
                        </span>
                        <span style="color:var(--text-3); font-size:11px;"> {{ $p->unite }}</span>
                    </td>
                    <td style="color:var(--text-3);">{{ $p->minimum_affiche ?? $p->stock_minimum }}@if($p->site_en_alerte_nom ?? null)<br><small style="color:var(--warning); font-weight:600;">alerte à {{ $p->site_en_alerte_nom }}</small>@endif</td>
                    <td>
                        @if($p->stock_actuel == 0)
                            <span class="badge badge-danger"><i class="fas fa-circle-xmark"></i> Rupture</span>
                        @elseif($p->stock_actuel <= $p->stock_minimum)
                            <span class="badge badge-warning"><i class="fas fa-triangle-exclamation"></i> Faible</span>
                        @else
                            <span class="badge badge-success"><i class="fas fa-check"></i> OK</span>
                        @endif
                    </td>
                    <td style="font-weight:600;">{{ number_format($p->stock_actuel * $p->prix_achat, 0, ',', ' ') }} F</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="padding:16px 22px; border-top:1px solid var(--border); display:flex; gap:24px;">
        <div style="font-size:13px; color:var(--text-2);">
            Valeur totale du stock<span id="stockPortee"></span> :
            <strong style="color:var(--primary); font-size:15px;"><span id="stockValeur">@montant($produits->sum(fn($p) => $p->stock_actuel * $p->prix_achat))</span> FCFA</strong>
        </div>
        <div style="font-size:13px; color:var(--text-2);">
            Alertes : <strong id="stockRuptures" style="color:var(--danger);">{{ $produits->where('stock_actuel', 0)->count() }} rupture(s)</strong>
            / <strong id="stockFaibles" style="color:var(--warning);">{{ $produits->filter(fn($p) => $p->stock_actuel > 0 && $p->stock_actuel <= $p->stock_minimum)->count() }} faible(s)</strong>
        </div>
    </div>
</div>
</div>

<script>
/*
 * La liste porte tous les articles du site : le tri par catégorie et la
 * recherche se font ici, ensemble (22/12/2026 : l'un annulait l'autre), et les
 * totaux suivent ce qui est affiché.
 */
let categorieStock = 'all', rechercheStock = '';
function filtrerCat(btn) { categorieStock = btn.dataset.cat; appliquerFiltresStock(); }
function filtrerRecherche(q) { rechercheStock = q.toLowerCase().trim(); appliquerFiltresStock(); }
function appliquerFiltresStock() {
    document.querySelectorAll('.cat-btn').forEach(b => {
        const actif = b.dataset.cat === categorieStock;
        b.style.background = actif ? 'var(--primary)' : 'var(--bg3)';
        b.style.color = actif ? '#fff' : 'var(--text-2)';
        b.style.borderColor = actif ? 'var(--primary)' : 'var(--border)';
    });
    let valeur = 0, ruptures = 0, faibles = 0;
    document.querySelectorAll('#tableauStock tr').forEach(tr => {
        const visible = (categorieStock === 'all' || tr.dataset.cat === categorieStock) && tr.dataset.nom.includes(rechercheStock);
        tr.style.display = visible ? '' : 'none';
        if (!visible) return;
        valeur += parseFloat(tr.dataset.valeur) || 0;
        if (tr.dataset.etat === 'rupture') ruptures++;
        if (tr.dataset.etat === 'faible') faibles++;
    });
    const centimes = Math.abs(valeur - Math.round(valeur)) >= 0.005;
    document.getElementById('stockValeur').textContent = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: centimes ? 2 : 0, maximumFractionDigits: 2 }).format(valeur);
    document.getElementById('stockRuptures').textContent = ruptures + ' rupture(s)';
    document.getElementById('stockFaibles').textContent = faibles + ' faible(s)';
    document.getElementById('stockPortee').textContent = categorieStock === 'all' && !rechercheStock ? '' : ' affiché';
}
// Un autre site : le tableau est remplacé, la recherche reste.
document.addEventListener('selflow:tableau', () => {
    if (!Array.from(document.querySelectorAll('.cat-btn')).some(b => b.dataset.cat === categorieStock)) categorieStock = 'all';
    document.getElementById('searchStock').value = rechercheStock;
    appliquerFiltresStock();
});
</script>
@endsection
