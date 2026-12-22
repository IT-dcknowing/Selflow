@extends('admin::gabarits.application')
@section('titre', 'Noms des clients divers')
@section('topbar_titre', 'Tiers · Noms des clients divers')

@section('contenu')
{{-- Les clients sans NCC sont rangés sous « Client divers » ; leur nom reste
     sur chaque facture. Cette page les montre tous (15/12/2026). --}}
<div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
    <div>
        <h1 style="font-size:20px; margin:0;"><i class="fas fa-users" style="color:var(--primary);"></i> Noms facturés sous « Client divers »</h1>
        <p style="margin:4px 0 0; color:var(--text-3); font-size:13px;">Les clients sans NCC (B2C) sont regroupés sous « Client divers ». Leur nom reste sur chaque facture : le voici.</p>
    </div>
    <a href="{{ route('admin.clients.index') }}" class="btn btn-outline btn-sm"><i class="fas fa-arrow-left"></i> Clients</a>
</div>

<form method="GET" action="{{ route('admin.clients.noms_divers') }}" class="card" style="padding:12px 14px; margin-bottom:12px; display:flex; gap:8px;">
    <input type="search" name="q" value="{{ $recherche }}" class="form-control" placeholder="Rechercher un nom…" autofocus>
    <button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-search"></i> Rechercher</button>
</form>

<div data-tableau="liste">
<div class="card">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Nom sur la facture</th>
                    <th style="text-align:right;">Factures</th>
                    <th style="text-align:right;">Total TTC</th>
                    <th>Dernière facture</th>
                </tr>
            </thead>
            <tbody>
                @forelse($noms as $n)
                <tr>
                    <td style="font-weight:600;">{{ $n->nom }}</td>
                    <td style="text-align:right;">{{ $n->factures }}</td>
                    <td style="text-align:right;">{{ number_format((float) $n->total, 0, ',', ' ') }} F</td>
                    <td>{{ $n->derniere ? \Illuminate\Support\Carbon::parse($n->derniere)->format('d/m/Y') : '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="4" style="text-align:center; padding:30px; color:var(--text-3);">
                    {{ $recherche !== '' ? 'Aucun nom ne correspond à « ' . $recherche . ' ».' : 'Aucun nom n\'est encore enregistré sous « Client divers ».' }}
                </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<p style="color:var(--text-3); font-size:12px; margin-top:8px;">{{ $noms->count() }} nom(s).</p>
</div>
@endsection
