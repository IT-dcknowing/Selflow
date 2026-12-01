@extends('admin::gabarits.application')
@section('titre', 'Régler un client')
@section('topbar_titre', 'Ventes · Régler un client')

@section('contenu')
@php $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' F'; @endphp
<div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
    <h1 style="font-size:20px; margin:0;"><i class="fas fa-hand-holding-dollar" style="color:var(--primary);"></i> Régler un client</h1>
    <a href="{{ route($p . '.passages.index') }}" class="btn btn-outline btn-sm"><i class="fas fa-arrow-left"></i> Passages en cours</a>
</div>
@if(session('error'))<div class="alert alert-danger" style="margin-bottom:12px;">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" style="margin-bottom:12px;">{{ $errors->first() }}</div>@endif

<form method="GET" class="card" style="padding:14px; margin-bottom:14px; display:flex; gap:8px; flex-wrap:wrap; align-items:end;">
    <div style="flex:1; min-width:240px;">
        <label class="form-label">Client</label>
        <select name="client_id" class="form-control" onchange="this.form.submit()">
            <option value="">Choisir le client…</option>
            @foreach($parClient as $cid => $ps)
                <option value="{{ $cid }}" @selected($clientId === (int) $cid)>{{ $ps->first()->client?->nom ?? 'Client' }} · {{ $ps->count() }} passage(s) · {{ $fmt($ps->sum(fn ($p) => $p->total())) }}</option>
            @endforeach
        </select>
    </div>
</form>

@if($clientId && $passages->isNotEmpty())
<form method="POST" action="{{ route($p . '.passages.encaisser') }}" class="card" style="padding:16px;" id="formRegler">
    @csrf
    <input type="hidden" name="client_id" value="{{ $clientId }}">
    <h3 style="margin:0 0 10px; font-size:15px;">Ce que le client doit</h3>
    @foreach($passages as $p)
        <label style="display:block; border:1px solid var(--border); border-radius:10px; padding:10px 12px; margin-bottom:8px; cursor:pointer;">
            <div style="display:flex; justify-content:space-between; gap:8px; align-items:center;">
                <span><input type="checkbox" name="passages[]" value="{{ $p->id }}" data-total="{{ $p->total() }}" onchange="recalculerDu()" @checked($cocher === [] || in_array($p->id, $cocher, true))>
                    <strong>{{ $p->numero() }}</strong> · {{ $p->created_at->format('d/m/Y H:i') }}</span>
                <strong>{{ $fmt($p->total()) }}</strong>
            </div>
            <div style="font-size:12px; color:var(--text-3); margin-top:4px;">{{ $p->lignes->pluck('libelle')->implode(', ') }}</div>
        </label>
    @endforeach

    <div style="display:grid; gap:10px; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); margin-top:12px; align-items:end;">
        <div>
            <label class="form-label">Mode de paiement</label>
            <select name="mode_paiement" id="modeRegler" class="form-control" onchange="afficherBanque()">
                <option value="Caisse">Caisse (espèces)</option>
                <option value="Mobile Money">Mobile Money</option>
                <option value="Banque">Banque</option>
                <option value="Crédit">À crédit</option>
            </select>
        </div>
        <div id="blocMontant">
            <label class="form-label">Montant reçu (F)</label>
            <input type="number" name="montant_paye" id="montantPaye" class="form-control" min="0" step="1">
        </div>
        <div class="bloc-banque" style="display:none;">
            <label class="form-label">Banque</label>
            <select name="banque_id" class="form-control">@foreach($banques as $b)<option value="{{ $b->id }}">{{ $b->intitule }}</option>@endforeach</select>
        </div>
        <div class="bloc-banque" style="display:none;">
            <label class="form-label">Moyen</label>
            <select name="moyen_bancaire" class="form-control"><option value="carte">Carte</option><option value="virement">Virement</option><option value="cheque">Chèque</option></select>
        </div>
        <div class="bloc-banque" style="display:none;">
            <label class="form-label">Référence</label>
            <input type="text" name="reference_paiement" class="form-control" maxlength="255">
        </div>
        <div class="bloc-mobile" style="display:none;">
            @if($mobiles->isNotEmpty())
                <label class="form-label">Compte Mobile Money</label>
                <select name="mobile_money_journal_id" class="form-control">@foreach($mobiles as $m)<option value="{{ $m->id }}">{{ $m->intitule }}</option>@endforeach</select>
            @else
                <label class="form-label">Opérateur</label>
                <input type="text" name="mobile_money_operateur" class="form-control" maxlength="60" placeholder="Wave, Orange, MTN, Moov…">
            @endif
        </div>
    </div>
    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:14px; gap:10px; flex-wrap:wrap;">
        <div style="font-size:16px;">À régler : <strong id="totalDu">0 F</strong></div>
        <button class="btn btn-primary"><i class="fas fa-check"></i> Régler et établir la facture</button>
    </div>
</form>
@elseif($clientId)
    <div class="card" style="padding:20px; color:var(--text-3);">Rien à régler pour ce client.</div>
@elseif($parClient->isEmpty())
    <div class="card" style="padding:20px; color:var(--text-3);">Aucun passage en attente de règlement.</div>
@endif

<script>
function recalculerDu() {
    var t = 0;
    document.querySelectorAll('#formRegler input[name="passages[]"]:checked').forEach(function (c) { t += parseFloat(c.dataset.total) || 0; });
    var e = document.getElementById('totalDu'); if (e) e.textContent = Math.round(t).toLocaleString('fr-FR') + ' F';
    var m = document.getElementById('montantPaye'); if (m) m.placeholder = Math.round(t);
}
function afficherBanque() {
    var mode = document.getElementById('modeRegler').value;
    document.querySelectorAll('.bloc-banque').forEach(function (b) { b.style.display = mode === 'Banque' ? '' : 'none'; });
    document.querySelectorAll('.bloc-mobile').forEach(function (b) { b.style.display = mode === 'Mobile Money' ? '' : 'none'; });
    document.getElementById('blocMontant').style.display = mode === 'Crédit' ? 'none' : '';
}
document.addEventListener('DOMContentLoaded', function () { if (document.getElementById('formRegler')) { recalculerDu(); afficherBanque(); } });
</script>
@endsection
