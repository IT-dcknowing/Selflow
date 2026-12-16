@extends('admin::gabarits.application')
@section('titre', 'Brouillon · ' . ($tiers ?? $brouillon->libelle))
@section('topbar_titre', ($nature === 'achat' ? 'Achats' : 'Ventes') . ' · Brouillon')

@section('contenu')
@php
    $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' F';
    $ht = 0; $tva = 0;
    foreach ($lignes as $l) { $base = $l['quantite'] * $l['prix'] * (1 - $l['remise'] / 100); $ht += $base; $tva += $base * $l['tva'] / 100; }
    $remiseGlobale = (float) ($donnees['remise_taux'] ?? 0);
    $htNet = $ht * (1 - $remiseGlobale / 100);
    $tvaNet = $tva * (1 - $remiseGlobale / 100);
    $taxes = collect(is_array($donnees['taxes_ttc'] ?? null) ? $donnees['taxes_ttc'] : [])->filter(fn ($t) => is_array($t) && filled($t['nom'] ?? null));
    $autres = $taxes->sum(fn ($t) => ($htNet + $tvaNet) * (float) ($t['taux'] ?? 0) / 100);
@endphp
<div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
    <div>
        <h1 style="font-size:20px; margin:0;"><i class="fas fa-file-pen" style="color:#b45309;"></i> Brouillon {{ $nature === 'achat' ? "d'achat" : 'de vente' }}</h1>
        <div style="font-size:12.5px; color:var(--text-3);">Enregistré le {{ $brouillon->updated_at->format('d/m/Y H:i') }} · rien n'est facturé ni enregistré tant qu'il n'est pas validé</div>
    </div>
    <div style="display:flex; gap:6px;">
        <a href="{{ $lienListe }}" class="btn btn-outline btn-sm"><i class="fas fa-arrow-left"></i> Brouillons</a>
        <a href="{{ $lienFacture }}" class="btn btn-outline btn-sm"><i class="fas fa-pen"></i> Modifier</a>
        @if($nature === 'vente')
        <form method="POST" action="{{ route((request()->routeIs('caissier.*') ? 'caissier' : 'admin') . '.ventes.brouillons.facturer', $brouillon) }}" style="display:inline;">
            @csrf <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-file-invoice"></i> Passer en facture</button>
        </form>
        @else
        <a href="{{ $lienFacture }}" class="btn btn-primary btn-sm"><i class="fas fa-file-invoice"></i> Passer en facture</a>
        @endif
    </div>
</div>

<div class="card" style="padding:16px; margin-bottom:14px; display:grid; gap:10px; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); font-size:13.5px;">
    <div><div style="color:var(--text-3); font-size:11px; text-transform:uppercase; font-weight:700;">{{ $nature === 'achat' ? 'Fournisseur' : 'Client' }}</div><strong>{{ $tiers ?? ($nature === 'achat' ? 'À choisir' : 'Client de passage') }}</strong></div>
    <div><div style="color:var(--text-3); font-size:11px; text-transform:uppercase; font-weight:700;">Date</div><strong>{{ $date ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') : '—' }}</strong></div>
    <div><div style="color:var(--text-3); font-size:11px; text-transform:uppercase; font-weight:700;">Document</div><strong>{{ $donnees['etape'] ?? 'Facture' }}</strong></div>
    @if(($donnees['etape'] ?? 'Facture') === 'Facture')
    <div><div style="color:var(--text-3); font-size:11px; text-transform:uppercase; font-weight:700;">Paiement prévu</div><strong>{{ $donnees['mode_paiement'] ?? '—' }}</strong></div>
    @endif
    <div><div style="color:var(--text-3); font-size:11px; text-transform:uppercase; font-weight:700;">Par</div><strong>{{ trim(($brouillon->utilisateur?->prenom ?? '') . ' ' . ($brouillon->utilisateur?->nom ?? '')) ?: '—' }}</strong></div>
</div>

<div class="card" style="padding:0; overflow-x:auto;">
    <table class="table" style="width:100%; font-size:13px;">
        <thead><tr><th>Libellé</th><th style="text-align:right;">Quantité</th><th>Unité</th><th style="text-align:right;">Prix unitaire</th><th style="text-align:right;">Remise</th>@if($nature === 'vente')<th style="text-align:right;">TVA</th>@endif<th style="text-align:right;">Total HT</th></tr></thead>
        <tbody>
        @forelse($lignes as $l)
            <tr>
                <td>{{ $l['libelle'] }}@if($l['libre']) <span style="font-size:10.5px; color:var(--text-3);">· ligne libre</span>@endif</td>
                <td style="text-align:right;">{{ $l['quantite'] + 0 }}</td>
                <td>{{ $l['unite'] }}</td>
                <td style="text-align:right;">{{ $fmt($l['prix']) }}</td>
                <td style="text-align:right;">{{ $l['remise'] > 0 ? ($l['remise'] + 0) . ' %' : '—' }}</td>
                @if($nature === 'vente')<td style="text-align:right;">{{ $l['tva'] + 0 }} %</td>@endif
                <td style="text-align:right; font-weight:700;">{{ $fmt($l['quantite'] * $l['prix'] * (1 - $l['remise'] / 100)) }}</td>
            </tr>
        @empty
            <tr><td colspan="7" style="text-align:center; color:var(--text-3); padding:20px;">Aucune ligne.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div style="padding:12px 16px; border-top:1px solid var(--border); display:flex; flex-direction:column; align-items:flex-end; gap:4px; font-size:13.5px;">
        <div>Total HT : <strong>{{ $fmt($ht) }}</strong></div>
        @if($remiseGlobale > 0)<div style="color:#dc2626;">Remise globale ({{ $remiseGlobale + 0 }} %) : − {{ $fmt($ht - $htNet) }}</div>@endif
        @if($nature === 'vente')<div>TVA : <strong>{{ $fmt($tvaNet) }}</strong></div>@endif
        @foreach($taxes as $t)<div>{{ $t['nom'] }} ({{ $t['taux'] }} %) : {{ $fmt(($htNet + $tvaNet) * (float) $t['taux'] / 100) }}</div>@endforeach
        <div style="font-size:16px;">Total estimé : <strong>{{ $fmt($htNet + $tvaNet + $autres) }}</strong></div>
        <div style="font-size:11.5px; color:var(--text-3);">Estimation : le montant exact (timbre compris) se calcule à la validation.</div>
    </div>
</div>
@endsection
