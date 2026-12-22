@extends('admin::gabarits.application')
@php
    $estAchat = $nature === 'achat';
    $titre = $estAchat ? "Récurrences d'achat" : 'Récurrences de vente';
    $tiersLibelle = $estAchat ? 'Fournisseur' : 'Client';
    $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' F';
    $tiersDe = fn ($p) => $estAchat ? ($p?->fournisseur?->nom ?? '—') : ($p?->client?->nom ?? 'Client de passage');
    $dateDe = fn ($p) => $estAchat ? $p?->date_achat : $p?->date_vente;
    $frequences = \App\Modules\Admin\Modeles\RecurrenceFacture::FREQUENCES;
@endphp
@section('titre', $titre)
@section('topbar_titre', ($estAchat ? 'Achats' : 'Ventes') . ' · Récurrences')

@section('contenu')
<div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
    <h1 style="font-size:20px; margin:0;"><i class="fas fa-rotate" style="color:var(--primary);"></i> {{ $titre }}</h1>
    <div style="display:flex; gap:6px;">
        <a href="{{ route($prefixe . '.factures') }}" class="btn btn-outline btn-sm"><i class="fas fa-arrow-left"></i> Factures</a>
        <a href="{{ route($prefixe . '.brouillons') }}" class="btn btn-outline btn-sm"><i class="fas fa-file-pen"></i> Brouillons</a>
    </div>
</div>
<p style="font-size:12.5px; color:var(--text-3); margin:-4px 0 14px;">
    À la date prévue, la facture est dupliquée <strong>en brouillon</strong> (rien n'est facturé ni envoyé à la DGI sans votre validation),
    puis la date suivante se calcule toute seule. Une même facture peut avoir plusieurs programmations.
</p>
@if(session('succes'))<div class="alert alert-success" style="margin-bottom:12px;"><i class="fas fa-circle-check"></i> {{ session('succes') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" style="margin-bottom:12px;"><i class="fas fa-triangle-exclamation"></i> {{ $errors->first() }}</div>@endif

{{-- Dupliquer en lot (30/11/2026) --}}
<div class="card" style="padding:16px; margin-bottom:16px;" id="lot">
    <h3 style="margin:0 0 4px; font-size:15px;"><i class="fas fa-copy"></i> Dupliquer toutes les factures d'une période</h3>
    <p style="font-size:12.5px; color:var(--text-3); margin:0 0 10px;">Par exemple toutes les factures de novembre : chacune devient un brouillon, modifiable avant validation. Exécutée tout de suite si la date est aujourd'hui, sinon à la date choisie.</p>
    <form method="POST" action="{{ route($prefixe . '.duplication_lot') }}" style="display:grid; gap:10px; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); align-items:end;">
        @csrf
        <div>
            <label class="form-label">Mois (raccourci)</label>
            <input type="month" class="form-control" value="{{ now()->subMonthNoOverflow()->format('Y-m') }}" onchange="moisDuLot(this.value)">
        </div>
        <div><label class="form-label">Du</label><input type="date" name="du" id="lotDu" class="form-control" required value="{{ old('du', now()->subMonthNoOverflow()->startOfMonth()->toDateString()) }}"></div>
        <div><label class="form-label">Au</label><input type="date" name="au" id="lotAu" class="form-control" required value="{{ old('au', now()->subMonthNoOverflow()->endOfMonth()->toDateString()) }}"></div>
        <div>
            <label class="form-label">{{ $tiersLibelle }} (facultatif)</label>
            <select name="tiers_id" class="form-control"><option value="">Tous</option>@foreach($tiers as $t)<option value="{{ $t->id }}">{{ $t->nom }}</option>@endforeach</select>
        </div>
        <div><label class="form-label">Exécuter le</label><input type="date" name="executer_le" class="form-control" required min="{{ now()->toDateString() }}" value="{{ old('executer_le', now()->toDateString()) }}"></div>
        <div><label class="form-label">Date des brouillons</label><input type="date" name="date_brouillons" class="form-control" value="{{ old('date_brouillons') }}" title="Par défaut : la date d'exécution"></div>
        <div><label class="form-label">Libellé (facultatif)</label><input type="text" name="libelle" class="form-control" maxlength="190" placeholder="Factures de décembre…"></div>
        <div><button class="btn btn-primary"><i class="fas fa-copy"></i> Dupliquer en brouillon</button></div>
    </form>
    @if($lots->isNotEmpty())
    <table class="table" style="width:100%; font-size:12.5px; margin-top:12px;">
        <thead><tr><th>Période</th><th>Libellé</th><th>Exécution</th><th>Statut</th><th></th></tr></thead>
        <tbody>
        @foreach($lots as $lot)
            <tr>
                <td>{{ $lot->du->format('d/m/Y') }} → {{ $lot->au->format('d/m/Y') }}</td>
                <td>{{ $lot->libelle ?: '—' }}</td>
                <td>{{ $lot->executer_le->format('d/m/Y') }}</td>
                <td>@if($lot->statut === 'faite')<span style="color:#047857; font-weight:700;">{{ $lot->crees }} brouillon(s) créé(s)</span>@else<span style="color:#b45309; font-weight:700;">Programmée</span>@endif</td>
                <td style="text-align:right; white-space:nowrap;">
                    @if($lot->statut === 'programmee')
                    <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('lot-{{ $lot->id }}').toggleAttribute('hidden')"><i class="fas fa-pen"></i></button>
                    @endif
                    <form method="POST" action="{{ route($prefixe . '.duplication_lot.supprimer', $lot) }}" style="display:inline;">@csrf @method('DELETE')<button class="btn btn-outline btn-sm" style="color:var(--danger);"><i class="fas fa-trash"></i></button></form>
                </td>
            </tr>
            @if($lot->statut === 'programmee')
            <tr id="lot-{{ $lot->id }}" hidden><td colspan="5" style="background:var(--bg3);">
                <form method="POST" action="{{ route($prefixe . '.duplication_lot.modifier', $lot) }}" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end;">
                    @csrf @method('PUT')
                    <label style="font-size:12px;">Du <input type="date" name="du" value="{{ $lot->du->toDateString() }}" class="form-control form-control-sm" required></label>
                    <label style="font-size:12px;">Au <input type="date" name="au" value="{{ $lot->au->toDateString() }}" class="form-control form-control-sm" required></label>
                    <label style="font-size:12px;">Exécuter le <input type="date" name="executer_le" min="{{ now()->toDateString() }}" value="{{ $lot->executer_le->toDateString() }}" class="form-control form-control-sm" required></label>
                    <label style="font-size:12px;">Date des brouillons <input type="date" name="date_brouillons" value="{{ $lot->date_brouillons?->toDateString() }}" class="form-control form-control-sm"></label>
                    <label style="font-size:12px;">Libellé <input type="text" name="libelle" value="{{ $lot->libelle }}" class="form-control form-control-sm"></label>
                    <button class="btn btn-primary btn-sm">Enregistrer</button>
                </form>
            </td></tr>
            @endif
        @endforeach
        </tbody>
    </table>
    @endif
</div>
<script>
function moisDuLot(v) {
    if (!v) return;
    var p = v.split('-'), a = parseInt(p[0], 10), m = parseInt(p[1], 10);
    var fin = new Date(a, m, 0).getDate();
    document.getElementById('lotDu').value = v + '-01';
    document.getElementById('lotAu').value = v + '-' + String(fin).padStart(2, '0');
}
</script>

{{-- Programmer --}}
<div class="card" style="padding:16px; margin-bottom:16px;" id="programmer">
    <h3 style="margin:0 0 10px; font-size:15px;"><i class="fas fa-calendar-plus"></i> Programmer une facture</h3>
    <form method="POST" action="{{ route($prefixe . '.recurrences.enregistrer') }}">
        @csrf
        <div style="display:grid; gap:12px; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); align-items:end;">
            <div style="grid-column:span 2; min-width:0;">
                <label class="form-label" for="filtrePiece">Facture</label>
                <input type="search" id="filtrePiece" class="form-control" placeholder="Rechercher : n°, {{ mb_strtolower($tiersLibelle) }}, montant…" style="margin-bottom:6px;"
                       oninput="filtrerPieces(this.value)">
                <select name="piece_id" id="choixPiece" class="form-control" required size="1">
                    <option value="">Choisir une facture</option>
                    @foreach($factures as $f)
                        <option value="{{ $f->id }}" @selected((int) old('piece_id', $pieceChoisie) === $f->id)>
                            {{ $f->numero_facture }} · {{ $tiersDe($f) }} · {{ $fmt($f->montant_ttc) }} · {{ optional($dateDe($f))->format('d/m/Y') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label">Fréquence</label>
                <select name="frequence" class="form-control">
                    @foreach($frequences as $cle => $lib)<option value="{{ $cle }}" @selected(old('frequence', 'mensuelle') === $cle)>{{ $lib }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="form-label">Première date</label>
                <input type="date" name="prochaine_le" class="form-control" required min="{{ now()->toDateString() }}" value="{{ old('prochaine_le', now()->addMonthNoOverflow()->toDateString()) }}">
            </div>
            <div>
                <label class="form-label">Jusqu'au (facultatif)</label>
                <input type="date" name="fin_le" class="form-control" value="{{ old('fin_le') }}">
            </div>
            <div>
                <label class="form-label">Libellé (facultatif)</label>
                <input type="text" name="libelle" class="form-control" maxlength="190" value="{{ old('libelle') }}" placeholder="Loyer, abonnement…">
            </div>
        </div>
        <div style="margin-top:12px;"><button class="btn btn-primary btn-sm"><i class="fas fa-floppy-disk"></i> Programmer</button></div>
    </form>
</div>

{{-- Les programmations --}}
<div class="card" id="programmations" style="padding:0; margin-bottom:16px; overflow-x:auto;">
    <div style="padding:12px 16px; border-bottom:1px solid var(--border);">
        <form method="GET" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end;">
            <strong data-tableau="nombre" style="align-self:center; margin-right:6px;">Programmations ({{ $programmations->count() }})</strong>
            <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="N°, {{ mb_strtolower($tiersLibelle) }}, libellé" style="width:200px;">
            <select name="frequence" class="form-control form-control-sm" style="width:160px;">
                <option value="">Toutes fréquences</option>
                @foreach($frequences as $cle => $lib)<option value="{{ $cle }}" @selected(request('frequence') === $cle)>{{ $lib }}</option>@endforeach
            </select>
            <select name="statut" class="form-control form-control-sm" style="width:140px;">
                <option value="">Tous statuts</option>
                <option value="active" @selected(request('statut') === 'active')>Active</option>
                <option value="arretee" @selected(request('statut') === 'arretee')>Arrêtée / terminée</option>
            </select>
            <label style="font-size:12px;">Prochaine du <input type="date" name="du" value="{{ request('du') }}" class="form-control form-control-sm" style="width:140px;"></label>
            <label style="font-size:12px;">au <input type="date" name="au" value="{{ request('au') }}" class="form-control form-control-sm" style="width:140px;"></label>
            <button class="btn btn-outline btn-sm"><i class="fas fa-magnifying-glass"></i> Filtrer</button>
            <span data-tableau="effacer" style="display:contents;">@if(request()->hasAny(['q', 'frequence', 'statut', 'du', 'au']))<a data-tableau-lien href="{{ route($prefixe . '.recurrences') }}" class="btn btn-outline btn-sm">Effacer</a>@endif</span>
        </form>
    </div>
    <table data-tableau="programmations" class="table" style="width:100%; font-size:13px;">
        <thead><tr>
            <th>Facture</th><th>{{ $tiersLibelle }}</th><th>Libellé</th><th>Fréquence</th><th>Prochaine</th><th>Dernière</th>
            <th style="text-align:right;">Créées</th><th>Statut</th><th></th>
        </tr></thead>
        <tbody>
        @forelse($programmations as $r)
            @php $p = $r->piece(); @endphp
            <tr>
                <td><strong>{{ $p?->numero_facture ?? 'Facture supprimée' }}</strong><div style="font-size:11px; color:var(--text-3);">{{ $p ? $fmt($p->montant_ttc) : '' }}</div></td>
                <td>{{ $tiersDe($p) }}</td>
                <td>{{ $r->libelle ?: '—' }}</td>
                <td>{{ $frequences[$r->frequence] ?? $r->frequence }}@if($r->fin_le)<div style="font-size:11px; color:var(--text-3);">jusqu'au {{ $r->fin_le->format('d/m/Y') }}</div>@endif</td>
                <td style="white-space:nowrap; font-weight:700;">{{ $r->active ? $r->prochaine_le->format('d/m/Y') : '—' }}</td>
                <td style="white-space:nowrap;">{{ $r->derniere_le?->format('d/m/Y') ?? '—' }}</td>
                <td style="text-align:right;">{{ $r->generations }}</td>
                <td>@if($r->active)<span style="color:#047857; font-weight:700;">Active</span>@else<span style="color:var(--text-3); font-weight:700;">Arrêtée</span>@endif</td>
                <td style="white-space:nowrap; text-align:right;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modifier-{{ $r->id }}').toggleAttribute('hidden')"><i class="fas fa-pen"></i> Modifier</button>
                    <form method="POST" action="{{ route($prefixe . '.recurrences.supprimer', $r) }}" style="display:inline;">
                        @csrf @method('DELETE')
                        <button class="btn btn-outline btn-sm" style="color:var(--danger);"><i class="fas fa-trash"></i></button>
                    </form>
                </td>
            </tr>
            <tr id="modifier-{{ $r->id }}" hidden>
                <td colspan="9" style="background:var(--bg3);">
                    <form method="POST" action="{{ route($prefixe . '.recurrences.modifier', $r) }}" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end;">
                        @csrf @method('PUT')
                        <label style="font-size:12px;">Fréquence
                            <select name="frequence" class="form-control form-control-sm">@foreach($frequences as $cle => $lib)<option value="{{ $cle }}" @selected($r->frequence === $cle)>{{ $lib }}</option>@endforeach</select></label>
                        <label style="font-size:12px;">Prochaine date <input type="date" name="prochaine_le" class="form-control form-control-sm" min="{{ now()->toDateString() }}" value="{{ max($r->prochaine_le->toDateString(), now()->toDateString()) }}" required></label>
                        <label style="font-size:12px;">Jusqu'au <input type="date" name="fin_le" class="form-control form-control-sm" value="{{ $r->fin_le?->toDateString() }}"></label>
                        <label style="font-size:12px;">Libellé <input type="text" name="libelle" class="form-control form-control-sm" value="{{ $r->libelle }}" maxlength="190"></label>
                        <label style="font-size:12px;">Statut
                            <select name="active" class="form-control form-control-sm"><option value="1" @selected($r->active)>Active</option><option value="0" @selected(!$r->active)>Arrêtée</option></select></label>
                        <button class="btn btn-primary btn-sm"><i class="fas fa-floppy-disk"></i> Enregistrer</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="9" style="text-align:center; color:var(--text-3); padding:20px;">Aucune programmation{{ request()->hasAny(['q', 'frequence', 'statut', 'du', 'au']) ? ' pour ces critères' : '' }}.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

{{-- Les plus récurrentes --}}
<div class="card" style="padding:0; overflow-x:auto;">
    <div style="padding:12px 16px; border-bottom:1px solid var(--border);">
        <strong>Les factures les plus récurrentes</strong>
        <span style="font-size:12px; color:var(--text-3);"> · même {{ mb_strtolower($tiersLibelle) }} et mêmes articles, sur les douze derniers mois</span>
    </div>
    <table class="table" style="width:100%; font-size:13px;">
        <thead><tr><th>{{ $tiersLibelle }}</th><th>Dernière facture</th><th style="text-align:right;">Nombre</th><th style="text-align:right;">Montant moyen</th><th>Période</th><th></th></tr></thead>
        <tbody>
        @forelse($recurrentes as $g)
            <tr>
                <td><strong>{{ $g->tiers }}</strong></td>
                <td>{{ $g->derniere->numero_facture }}</td>
                <td style="text-align:right; font-weight:800;">{{ $g->nombre }}×</td>
                <td style="text-align:right;">{{ $fmt($g->moyenne) }}</td>
                <td style="white-space:nowrap;">{{ optional($g->premiere_le)->format('d/m/Y') }} → {{ optional($g->derniere_le)->format('d/m/Y') }}</td>
                <td style="text-align:right;"><a href="{{ route($prefixe . '.recurrences', ['piece' => $g->derniere->id]) }}#programmer" class="btn btn-primary btn-sm"><i class="fas fa-calendar-plus"></i> Programmer</a></td>
            </tr>
        @empty
            <tr><td colspan="6" style="text-align:center; color:var(--text-3); padding:20px;">Aucune facture répétée sur les douze derniers mois.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<script>
/*
 * La liste ne porte que les trois cents dernières factures. Quand aucune ne
 * correspond, la recherche se poursuit sur toutes les factures de l'entreprise
 * (22/12/2026) ; effacer le mot rend la liste de départ.
 */
var piecesRecentes = null, minuteriePieces = null, demandePieces = 0;
function filtrerPieces(texte) {
    clearTimeout(minuteriePieces);
    var moi = ++demandePieces, select = document.getElementById('choixPiece');
    if (piecesRecentes === null) piecesRecentes = select.innerHTML;
    else if (select.dataset.trouvees) { select.innerHTML = piecesRecentes; delete select.dataset.trouvees; }
    var mot = (texte || '').trim();
    if (montrerPieces(mot) || mot.length < 2 || !window.fetch) return;
    minuteriePieces = setTimeout(function () {
        var u = new URL(location.pathname, location.href);
        u.searchParams.set('chercher_piece', mot);
        fetch(u.href, { headers: { 'Accept': 'text/html', @json(\App\Http\Middleware\EntetesDesTableaux::ENTETE): '1' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error('pieces'); return r.text(); })
            .then(function (html) {
                var neuf = new DOMParser().parseFromString(html, 'text/html').getElementById('choixPiece');
                if (moi !== demandePieces || !neuf) return;
                select.innerHTML = neuf.innerHTML;
                select.dataset.trouvees = '1';
                if (select.options.length > 1) select.selectedIndex = 1;
            })
            .catch(function () {});
    }, 400);
}
function montrerPieces(texte) {
    var t = (texte || '').toLowerCase().trim();
    var select = document.getElementById('choixPiece');
    var premier = null;
    Array.prototype.forEach.call(select.options, function (o) {
        if (!o.value) return;
        var visible = !t || o.textContent.toLowerCase().indexOf(t) !== -1;
        o.hidden = !visible;
        if (visible && !premier) premier = o;
    });
    if (t && premier && (select.selectedOptions[0] || {}).hidden !== false) select.value = premier.value;
    return !t || premier !== null;
}
</script>
@endsection
