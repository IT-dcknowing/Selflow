@extends('admin::gabarits.application')
@section('titre', 'Passage ' . $passage->numero())
@section('topbar_titre', 'Ventes · Passage ' . $passage->numero())

@section('contenu')
@php $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' F'; $ouvert = $passage->statut === 'ouvert'; @endphp
<div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
    <div>
        <h1 style="font-size:20px; margin:0;">{{ $passage->client?->nom ?? 'Client' }} <span style="font-size:13px; color:var(--text-3); font-weight:600;">{{ $passage->numero() }}</span></h1>
        <div style="font-size:12.5px; color:var(--text-3);">
            @if($ouvert) Ouvert {{ $passage->created_at->diffForHumans() }} @elseif($passage->statut === 'regle') Réglé le {{ $passage->regle_le?->format('d/m/Y H:i') }}@if($passage->vente) · facture {{ $passage->vente->numero_facture }}@endif @else Annulé @endif
            @if($autres > 0) · <strong>{{ $autres }}</strong> autre(s) passage(s) ouvert(s) pour ce client @endif
        </div>
    </div>
    <div style="display:flex; gap:6px; flex-wrap:wrap;">
        <a href="{{ route('admin.passages.index') }}" class="btn btn-outline btn-sm"><i class="fas fa-arrow-left"></i> Passages</a>
        @if($ouvert && $passage->lignes->isNotEmpty())
            <a href="{{ route('admin.passages.regler', ['client_id' => $passage->client_id, 'passages' => [$passage->id]]) }}" class="btn btn-primary btn-sm"><i class="fas fa-hand-holding-dollar"></i> Régler</a>
        @endif
        @if($passage->vente)
            <a href="{{ route('admin.ventes.imprimer', $passage->vente) }}" class="btn btn-outline btn-sm"><i class="fas fa-file-invoice"></i> Facture</a>
        @endif
    </div>
</div>
@if(session('succes'))<div class="alert alert-success" style="margin-bottom:12px;"><i class="fas fa-circle-check"></i> {{ session('succes') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" style="margin-bottom:12px;">{{ $errors->first() }}</div>@endif

@if($ouvert)
<div class="card" style="padding:16px; margin-bottom:16px;">
    <h3 style="margin:0 0 10px; font-size:15px;"><i class="fas fa-plus"></i> Ajouter une prestation ou un produit</h3>
    <form method="POST" action="{{ route('admin.passages.lignes.ajouter', $passage) }}" style="display:grid; gap:10px; grid-template-columns:repeat(auto-fit, minmax(160px, 1fr)); align-items:end;">
        @csrf
        <div style="grid-column:span 2; min-width:0;">
            <label class="form-label">Prestation ou produit</label>
            <input type="search" class="form-control" placeholder="Rechercher…" oninput="filtrerProduits(this.value)" style="margin-bottom:6px;">
            <select name="produit_id" id="choixProduit" class="form-control" onchange="prixDuProduit(this)">
                <option value="">— Ligne libre (libellé ci-contre) —</option>
                @foreach($produits as $pr)<option value="{{ $pr->id }}" data-prix="{{ (float) $pr->prix_vente }}">{{ $pr->nom }} · {{ $fmt($pr->prix_vente) }}</option>@endforeach
            </select>
        </div>
        <div><label class="form-label">Libellé (facultatif)</label><input type="text" name="libelle" class="form-control" maxlength="255" placeholder="Sinon, le nom de l'article"></div>
        <div><label class="form-label">Quantité</label><input type="number" name="quantite" class="form-control" value="1" min="0.001" step="0.001" required></div>
        <div><label class="form-label">Prix unitaire (F)</label><input type="number" name="prix_unitaire" id="prixLigne" class="form-control" min="0" step="1" placeholder="Prix de la fiche"></div>
        <div><label class="form-label">Remise (%)</label><input type="number" name="remise_taux" class="form-control" value="0" min="0" max="100" step="0.01"></div>
        <div>
            <label class="form-label">Exécuté par</label>
            <select name="intervenant_id" class="form-control">
                <option value="">—</option>
                @foreach($intervenants as $i)<option value="{{ $i->id }}">{{ $i->nom }}@if($i->specialite) · {{ $i->specialite }}@endif</option>@endforeach
            </select>
            @if($intervenants->isEmpty())<small style="color:var(--text-3);">Ajoutez les employés dans « Prestataires ».</small>@endif
        </div>
        <div><button class="btn btn-primary"><i class="fas fa-plus"></i> Ajouter</button></div>
    </form>
</div>
@endif

<div class="card" style="padding:0; overflow-x:auto;">
    <table class="table" style="width:100%; font-size:13px;">
        <thead><tr><th>Libellé</th><th>Exécuté par</th><th style="text-align:right;">Qté</th><th style="text-align:right;">P.U.</th><th style="text-align:right;">Remise</th><th style="text-align:right;">Montant</th>@if($ouvert)<th></th>@endif</tr></thead>
        <tbody>
        @forelse($passage->lignes as $l)
            @if($ouvert)
            <tr>
                <td colspan="7" style="padding:6px 10px;">
                    <form method="POST" action="{{ route('admin.passages.lignes.modifier', [$passage, $l]) }}" style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                        @csrf @method('PUT')
                        <input type="text" name="libelle" value="{{ $l->libelle }}" class="form-control form-control-sm" style="flex:2; min-width:160px;" maxlength="255" required>
                        <select name="intervenant_id" class="form-control form-control-sm" style="flex:1; min-width:120px;">
                            <option value="">—</option>
                            @foreach($intervenants as $i)<option value="{{ $i->id }}" @selected($l->intervenant_id === $i->id)>{{ $i->nom }}</option>@endforeach
                        </select>
                        <input type="number" name="quantite" value="{{ $l->quantite + 0 }}" class="form-control form-control-sm" style="width:70px;" min="0.001" step="0.001" required>
                        <input type="number" name="prix_unitaire" value="{{ $l->prix_unitaire + 0 }}" class="form-control form-control-sm" style="width:100px;" min="0" step="1" required>
                        <input type="number" name="remise_taux" value="{{ $l->remise_taux + 0 }}" class="form-control form-control-sm" style="width:70px;" min="0" max="100" step="0.01">
                        <strong style="min-width:90px; text-align:right;">{{ $fmt($l->montant()) }}</strong>
                        <button class="btn btn-outline btn-sm" title="Enregistrer la ligne"><i class="fas fa-check"></i></button>
                    </form>
                    <form method="POST" action="{{ route('admin.passages.lignes.supprimer', [$passage, $l]) }}" style="display:inline;" onsubmit="return confirm('Retirer cette ligne ?');">
                        @csrf @method('DELETE')
                        <button class="btn btn-outline btn-sm" style="color:var(--danger); margin-top:4px;"><i class="fas fa-trash"></i> Retirer</button>
                    </form>
                </td>
            </tr>
            @else
            <tr>
                <td>{{ $l->libelle }}</td><td>{{ $l->intervenant?->nom ?? '—' }}</td>
                <td style="text-align:right;">{{ $l->quantite + 0 }}</td><td style="text-align:right;">{{ $fmt($l->prix_unitaire) }}</td>
                <td style="text-align:right;">{{ $l->remise_taux > 0 ? ($l->remise_taux + 0) . ' %' : '—' }}</td><td style="text-align:right; font-weight:700;">{{ $fmt($l->montant()) }}</td>
            </tr>
            @endif
        @empty
            <tr><td colspan="7" style="text-align:center; color:var(--text-3); padding:20px;">Aucune prestation pour l'instant.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div style="padding:12px 16px; border-top:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
        @if($ouvert)
        <form method="POST" action="{{ route('admin.passages.annuler', $passage) }}" onsubmit="return confirm('Annuler ce passage ?');">
            @csrf <button class="btn btn-outline btn-sm" style="color:var(--danger);">Annuler le passage</button>
        </form>
        @else <span></span> @endif
        <div style="font-size:16px;">Total : <strong>{{ $fmt($passage->total()) }}</strong></div>
    </div>
</div>

<script>
function filtrerProduits(t) {
    t = (t || '').toLowerCase().trim();
    var s = document.getElementById('choixProduit'), premier = null;
    Array.prototype.forEach.call(s.options, function (o) {
        if (!o.value) return;
        var v = !t || o.textContent.toLowerCase().indexOf(t) !== -1;
        o.hidden = !v; if (v && !premier) premier = o;
    });
    if (t && premier) { s.value = premier.value; prixDuProduit(s); }
}
function prixDuProduit(s) {
    var o = s.options[s.selectedIndex];
    document.getElementById('prixLigne').placeholder = o && o.dataset.prix ? o.dataset.prix : 'Prix de la fiche';
}
</script>
@endsection
