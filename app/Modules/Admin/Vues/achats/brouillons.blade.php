@extends('admin::gabarits.application')
@section('titre', "Brouillons d'achat")
@section('topbar_titre', 'Achats · Brouillons')

@section('contenu')
@php $__prefixe = request()->routeIs('caissier.*') ? 'caissier' : 'admin'; @endphp
<div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
    <h1 style="font-size:20px; margin:0;"><i class="fas fa-file-pen" style="color:#b45309;"></i> Brouillons d'achat</h1>
    <div style="display:flex; gap:6px;">
        <a href="{{ route('admin.achats.factures') }}" class="btn btn-outline btn-sm"><i class="fas fa-arrow-left"></i> Factures d'achat</a>
        <a href="{{ route('admin.achats.nouveau') }}" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Nouvel achat</a>
    </div>
</div>
<p style="font-size:12.5px; color:var(--text-3); margin:-4px 0 12px;">Des achats préparés, pas encore enregistrés : aucun stock n'a bougé, aucune écriture n'est passée. « Passer en facture » rouvre l'achat pour le vérifier et l'enregistrer.</p>
@if(session('succes'))<div class="alert alert-success" style="margin-bottom:12px;"><i class="fas fa-circle-check"></i> {{ session('succes') }}</div>@endif

<div class="card" style="padding:0; overflow-x:auto;">
    <table class="table" style="width:100%;">
        <thead><tr><th>Enregistré le</th><th>Fournisseur</th><th>Point de vente</th><th style="text-align:right;">Articles</th><th style="text-align:right;">Montant estimé</th><th>Par</th><th></th></tr></thead>
        <tbody>
        @forelse($brouillons as $b)
            <tr>
                <td style="white-space:nowrap;">{{ $b->updated_at->format('d/m/Y H:i') }}</td>
                <td><strong>{{ $b->libelle }}</strong></td>
                <td>{{ $b->pointDeVente?->nom }}</td>
                <td style="text-align:right;">{{ $b->lignes }}</td>
                <td style="text-align:right; font-weight:700;">{{ number_format($b->total, 0, ',', ' ') }} F</td>
                <td>{{ trim(($b->utilisateur?->prenom ?? '') . ' ' . ($b->utilisateur?->nom ?? '')) }}</td>
                <td style="text-align:right; white-space:nowrap;">
                    <a href="{{ route('admin.achats.brouillons.voir', $b) }}" class="btn btn-outline btn-sm"><i class="fas fa-eye"></i> Voir</a>
                    <a href="{{ route('admin.achats.nouveau', ['brouillon' => $b->id]) }}" class="btn btn-outline btn-sm" title="Rouvrir le brouillon pour le modifier, puis « Enregistrer en brouillon » ou valider"><i class="fas fa-pen"></i> Modifier</a>
                    <a href="{{ route('admin.achats.nouveau', ['brouillon' => $b->id]) }}" class="btn btn-primary btn-sm"><i class="fas fa-file-invoice"></i> Passer en facture</a>
                    <form method="POST" action="{{ route('admin.achats.brouillons.supprimer', $b) }}" style="display:inline;" onsubmit="return confirm('Supprimer ce brouillon ?');">
                        @csrf @method('DELETE')
                        <button class="btn btn-outline btn-sm" style="color:var(--danger);"><i class="fas fa-trash"></i></button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" style="text-align:center; color:var(--text-3); padding:24px;">Aucun brouillon. Dans l'écran d'achat, « Enregistrer en brouillon » met un achat de côté sans l'enregistrer.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
