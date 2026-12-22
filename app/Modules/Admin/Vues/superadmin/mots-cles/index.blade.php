@extends('admin::gabarits.application')
@section('titre', 'Mots-clés des articles')
@section('topbar_titre', 'Superadmin · Mots-clés des articles')

@section('contenu')
@php
    $libType = ['marchandise' => 'Marchandise (stockable)', 'produit_fini' => 'Produit fini (stockable)', 'matiere_premiere' => 'Matière première (stockable)',
        'consommable_stockable' => 'Consommable (stockable)', 'consommable_non_stockable' => 'Non stockable', 'service' => 'Service / prestation'];
    $chemin = fn ($f) => ($f?->profil?->categorie?->nom ?? '?') . ' › ' . ($f?->profil?->nom ?? '?') . ' › ' . ($f?->nom ?? '?');
@endphp

<p style="font-size:13px; color:var(--text-2); margin:0 0 14px; line-height:1.6;">
    Un article créé depuis le portail FNE est reconnu par les mots de son libellé : le mot désigne une famille,
    donc le <strong>domaine</strong>, le <strong>secteur</strong>, la <strong>catégorie</strong> et le <strong>type</strong> (stockable ou service).
    Les mots-clés passent avant la ressemblance avec les articles types. Un article que rien ne reconnaît reste sans catégorie.
</p>

<div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:14px; margin-bottom:14px;">
    <form method="GET" class="card" style="padding:14px 16px;">
        <strong><i class="fas fa-vial" style="color:var(--primary);"></i> Tester un libellé</strong>
        <div style="display:flex; gap:8px; margin-top:8px;">
            <input name="essai" class="form-control" value="{{ $essai }}" placeholder="Ex : Honoraires de conseil, Vente de vêtements…" data-filtre-manuel>
            <button class="btn btn-primary btn-sm">Tester</button>
        </div>
        @if($resultat)
            <div style="margin-top:10px; font-size:13px; line-height:1.7;">
                @if($resultat['famille'])
                    <div><strong>{{ $chemin($resultat['famille']) }}</strong></div>
                    <div>Type : <strong>{{ $libType[$resultat['type']] ?? '?' }}</strong> · reconnu par {{ $resultat['par_mot'] ? 'un mot-clé' : 'ressemblance avec un article type' }}</div>
                @else
                    <div style="color:#b45309;">Non reconnu : l'article restera sans catégorie. Ajoutez un mot-clé ci-contre.</div>
                @endif
            </div>
        @endif
    </form>

    <form method="POST" action="{{ route('superadmin.mots_cles.ajouter') }}" class="card" style="padding:14px 16px;">
        @csrf
        <strong><i class="fas fa-plus" style="color:var(--primary);"></i> Ajouter des mots</strong>
        <input name="mots" class="form-control" style="margin-top:8px;" placeholder="Un ou plusieurs, séparés par des virgules : honoraire, consultation…" required>
        <input type="search" class="form-control" style="margin-top:8px;" placeholder="Rechercher la famille (domaine, secteur, famille)…" data-recherche-famille data-filtre-manuel>
        <select name="famille_id" class="form-control" size="6" required style="height:auto; margin-top:6px;">
            @foreach($familles as $f)
                <option value="{{ $f->id }}" data-texte="{{ mb_strtolower($chemin($f)) }}">{{ $chemin($f) }} · {{ $libType[\App\Modules\Admin\Services\ClassementParReferentielService::typeProduit($f)] ?? '' }}</option>
            @endforeach
        </select>
        <button class="btn btn-primary btn-sm" style="margin-top:8px;"><i class="fas fa-check"></i> Enregistrer</button>
    </form>
</div>

<div class="card" style="padding:0; overflow-x:auto;">
    <form method="GET" style="padding:12px 16px; border-bottom:1px solid var(--border); display:flex; gap:8px; align-items:center;">
        <strong data-tableau="total">{{ $mots->total() }} mot(s)</strong>
        <input name="q" class="form-control" value="{{ $recherche }}" placeholder="Rechercher un mot…" style="max-width:280px;">
    </form>
    <div data-tableau="liste">
    <table class="table" style="width:100%; font-size:13px;">
        <thead><tr><th>Mot ou libellé</th><th>Domaine › secteur › famille</th><th>Type</th><th>Source</th><th></th></tr></thead>
        <tbody>
        @forelse($mots as $m)
            <tr>
                <td style="font-weight:600;">{{ $m->mot }}</td>
                <td>{{ $chemin($m->famille) }}</td>
                <td>{{ $m->famille ? ($libType[\App\Modules\Admin\Services\ClassementParReferentielService::typeProduit($m->famille)] ?? '') : '' }}</td>
                <td style="color:var(--text-3);">{{ $m->source === 'superadmin' ? 'Ajouté' : 'Référentiel' }}</td>
                <td style="text-align:right;">
                    <form method="POST" action="{{ route('superadmin.mots_cles.retirer', $m) }}" style="margin:0;">
                        @csrf @method('DELETE')
                        <button class="btn btn-outline btn-sm" title="Retirer"><i class="fas fa-trash"></i></button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5" style="padding:14px 16px; color:var(--text-3);">Aucun mot. Lancez « php artisan db:seed --class=ReferentielSeeder --force » pour charger ceux du référentiel.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div style="padding:12px 16px;">{{ $mots->links() }}</div>
    </div>
</div>

<script>
document.addEventListener('input', function (e) {
    if (!e.target.matches('[data-recherche-famille]')) return;
    var q = e.target.value.trim().toLowerCase();
    e.target.form.querySelectorAll('select[name=famille_id] option').forEach(function (o) {
        o.hidden = q !== '' && (o.dataset.texte || '').indexOf(q) === -1;
    });
});
</script>
@endsection
