@extends('admin::gabarits.application')
@section('titre', 'Passages en cours')
@section('topbar_titre', 'Ventes · Passages en cours')

@section('contenu')
@php $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' F'; @endphp
<div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
    <h1 style="font-size:20px; margin:0;"><i class="fas fa-chair" style="color:var(--primary);"></i> {{ $statut === 'regle' ? 'Passages réglés' : 'Passages en cours' }}</h1>
    <div style="display:flex; gap:6px; flex-wrap:wrap;">
        <a href="{{ route($p . '.passages.index', $statut === 'regle' ? [] : ['statut' => 'regle']) }}" class="btn btn-outline btn-sm">{{ $statut === 'regle' ? 'Passages en cours' : 'Passages réglés' }}</a>
        <a href="{{ route($p . '.passages.regler') }}" class="btn btn-primary btn-sm"><i class="fas fa-hand-holding-dollar"></i> Régler un client</a>
    </div>
</div>
@if(session('succes'))<div class="alert alert-success" style="margin-bottom:12px;"><i class="fas fa-circle-check"></i> {{ session('succes') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" style="margin-bottom:12px;">{{ $errors->first() }}</div>@endif

@if($statut !== 'regle')
<div class="card" style="padding:16px; margin-bottom:16px;">
    <h3 style="margin:0 0 10px; font-size:15px;"><i class="fas fa-user-plus"></i> Nouveau passage</h3>
    <form method="POST" action="{{ route($p . '.passages.creer') }}" style="display:grid; gap:10px; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); align-items:end;">
        @csrf
        <div>
            <label class="form-label" for="choixClient">Client existant</label>
            <input type="search" class="form-control" placeholder="Rechercher un client…" oninput="filtrerClients(this.value)" style="margin-bottom:6px;">
            <select name="client_id" id="choixClient" class="form-control">
                <option value="">— Nouveau client —</option>
                @foreach($clients as $c)<option value="{{ $c->id }}">{{ $c->nom }}@if($c->telephone) · {{ $c->telephone }}@endif</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label">Ou nouveau client : nom</label>
            <input type="text" name="client_nom" class="form-control" maxlength="190" value="{{ old('client_nom') }}" placeholder="Nom du client">
        </div>
        <div>
            <label class="form-label">Téléphone</label>
            <input type="tel" name="telephone" class="form-control" maxlength="40" value="{{ old('telephone') }}">
        </div>
        <div><button class="btn btn-primary"><i class="fas fa-plus"></i> Ouvrir le passage</button></div>
    </form>
</div>
@endif

<form method="GET" style="margin-bottom:10px; display:flex; gap:8px;">
    @if($statut === 'regle')<input type="hidden" name="statut" value="regle">@endif
    <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Client ou téléphone" style="max-width:280px;">
    <button class="btn btn-outline btn-sm">Rechercher</button>
</form>

<div data-tableau="liste">
<div style="display:grid; gap:12px; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr));">
@forelse($passages as $passage)
    <a href="{{ route($p . '.passages.voir', $passage) }}" class="card" style="padding:14px; text-decoration:none; color:inherit; display:block; border-left:4px solid {{ $passage->statut === 'regle' ? '#10b981' : '#f59e0b' }};">
        <div style="display:flex; justify-content:space-between; gap:8px;">
            <strong>{{ $passage->client?->nom ?? 'Client' }}</strong>
            <span style="font-size:11px; color:var(--text-3);">{{ $passage->numero() }}</span>
        </div>
        <div style="font-size:12px; color:var(--text-3); margin:2px 0 8px;">Ouvert {{ $passage->created_at->diffForHumans() }} · {{ $passage->pointDeVente?->nom }}</div>
        @foreach($passage->lignes->take(4) as $l)
            <div style="font-size:12.5px; display:flex; justify-content:space-between; gap:6px;"><span>{{ $l->libelle }}@if($l->intervenant) <span style="color:var(--text-3);">· {{ $l->intervenant->nom }}</span>@endif</span><span>{{ $fmt($l->montant()) }}</span></div>
        @endforeach
        @if($passage->lignes->count() > 4)<div style="font-size:11px; color:var(--text-3);">+ {{ $passage->lignes->count() - 4 }} autre(s)</div>@endif
        <div style="margin-top:8px; font-weight:800; text-align:right;">{{ $fmt($passage->total()) }}</div>
    </a>
@empty
    <div class="card" style="padding:24px; text-align:center; color:var(--text-3); grid-column:1 / -1;">{{ $statut === 'regle' ? 'Aucun passage réglé.' : 'Aucun passage en cours. Ouvrez-en un pour le client qui arrive.' }}</div>
@endforelse
</div>
</div>

<script>
function filtrerClients(t) {
    t = (t || '').toLowerCase().trim();
    var s = document.getElementById('choixClient'), premier = null;
    Array.prototype.forEach.call(s.options, function (o) {
        if (!o.value) return;
        var v = !t || o.textContent.toLowerCase().indexOf(t) !== -1;
        o.hidden = !v; if (v && !premier) premier = o;
    });
    if (t && premier) s.value = premier.value;
}
</script>
@endsection
