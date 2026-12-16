@extends('admin::gabarits.application')
@section('titre', 'Brouillons de vente')
@section('topbar_titre', 'Ventes · Brouillons')

@section('contenu')
@php $__prefixe = request()->routeIs('caissier.*') ? 'caissier' : 'admin'; @endphp
<div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
    <h1 style="font-size:20px; margin:0;"><i class="fas fa-file-pen" style="color:#b45309;"></i> Brouillons de vente</h1>
    <div style="display:flex; gap:6px;">
        @if(\App\Modules\Authentification\Regles\Habilitations::ouvre(auth()->user(), $__prefixe . '.ventes.factures'))
        <a href="{{ route($__prefixe . '.ventes.factures') }}" class="btn btn-outline btn-sm"><i class="fas fa-arrow-left"></i> Factures vente</a>
        @endif
        <a href="{{ route($__prefixe . '.ventes.nouvelle') }}" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Nouvelle vente</a>
    </div>
</div>
<p style="font-size:12.5px; color:var(--text-3); margin:-4px 0 12px;">Des ventes préparées, pas encore facturées : aucun stock n'a bougé, aucune écriture n'est passée, rien n'est parti à la DGI. « Passer en facture » établit la facture tout de suite ; « Modifier » rouvre la vente pour la changer.</p>
@if(session('succes'))<div class="alert alert-success" style="margin-bottom:12px;"><i class="fas fa-circle-check"></i> {{ session('succes') }}</div>@endif
@if(session('error'))<div class="alert alert-danger" style="margin-bottom:12px;"><i class="fas fa-triangle-exclamation"></i> {{ session('error') }}</div>@endif

{{-- Passer en facture la sélection, ou tout (30/11/2026) : sans confirmation. --}}
@if($brouillons->isNotEmpty())
<form method="POST" action="{{ route($__prefixe . '.ventes.brouillons.facturer_lot') }}" id="formLotBrouillons" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:10px;">
    @csrf
    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-file-invoice"></i> Passer en facture la sélection (<span id="nbCoches">0</span>)</button>
    <button type="submit" name="tous" value="1" class="btn btn-outline btn-sm"><i class="fas fa-check-double"></i> Tout passer en facture ({{ $brouillons->count() }})</button>
</form>
@endif

<div class="card" style="padding:0; overflow-x:auto;">
    <table class="table" style="width:100%;">
        <thead><tr><th style="width:36px;"><input type="checkbox" title="Tout cocher" onchange="document.querySelectorAll('.coche-brouillon').forEach(c => c.checked = this.checked); compterCoches();"></th><th>Enregistré le</th><th>Client</th><th>Point de vente</th><th style="text-align:right;">Articles</th><th style="text-align:right;">Montant estimé</th><th>Par</th><th></th></tr></thead>
        <tbody>
        @forelse($brouillons as $b)
            <tr>
                <td><input type="checkbox" class="coche-brouillon" name="brouillons[]" value="{{ $b->id }}" form="formLotBrouillons" onchange="compterCoches()"></td>
                <td style="white-space:nowrap;">{{ $b->updated_at->format('d/m/Y H:i') }}</td>
                <td><strong>{{ $b->libelle }}</strong></td>
                <td>{{ $b->pointDeVente?->nom }}</td>
                <td style="text-align:right;">{{ $b->lignes }}</td>
                <td style="text-align:right; font-weight:700;">{{ number_format($b->total, 0, ',', ' ') }} F</td>
                <td>{{ trim(($b->utilisateur?->prenom ?? '') . ' ' . ($b->utilisateur?->nom ?? '')) }}</td>
                <td style="text-align:right; white-space:nowrap;">
                    <a href="{{ route($__prefixe . '.ventes.brouillons.voir', $b) }}" class="btn btn-outline btn-sm"><i class="fas fa-eye"></i> Voir</a>
                    <a href="{{ route($__prefixe . '.ventes.nouvelle', ['brouillon' => $b->id]) }}" class="btn btn-outline btn-sm" title="Rouvrir le brouillon pour le modifier, puis « Enregistrer en brouillon » ou valider"><i class="fas fa-pen"></i> Modifier</a>
                    <form method="POST" action="{{ route($__prefixe . '.ventes.brouillons.facturer', $b) }}" style="display:inline;">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm" title="Établir la facture tout de suite, telle que préparée"><i class="fas fa-file-invoice"></i> Passer en facture</button>
                    </form>
                    <form method="POST" action="{{ route($__prefixe . '.ventes.brouillons.supprimer', $b) }}" style="display:inline;">
                        @csrf @method('DELETE')
                        <button class="btn btn-outline btn-sm" style="color:var(--danger);"><i class="fas fa-trash"></i></button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="8" style="text-align:center; color:var(--text-3); padding:24px;">Aucun brouillon. Dans l'écran de vente, « Enregistrer en brouillon » met une vente de côté sans la facturer.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<script>
function compterCoches() {
    var n = document.querySelectorAll('.coche-brouillon:checked').length;
    var e = document.getElementById('nbCoches'); if (e) e.textContent = n;
}
</script>
@endsection
