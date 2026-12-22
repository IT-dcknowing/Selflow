@extends('admin::gabarits.application')
@section('titre', 'Factures & Reçus')
@section('topbar_titre', 'Factures & Reçus émis / reçus')

@section('styles')
<style>
    .fne-filtres { display:flex; gap:12px; align-items:end; flex-wrap:wrap; background:#fff; border:1px solid var(--border); border-radius:14px; padding:16px 20px; margin-bottom:18px; }
    .fne-filtres .form-group { margin-bottom:0; }
    .fne-filtres label { font-size:11px; text-transform:uppercase; font-weight:700; color:var(--text-3); display:block; margin-bottom:4px; }

    .flux-toggle { display:flex; background:var(--bg3); border-radius:10px; padding:4px; gap:4px; margin-bottom:14px; width:fit-content; }
    .flux-toggle button { border:none; background:transparent; padding:8px 20px; border-radius:8px; font-weight:700; font-size:13px; cursor:pointer; color:var(--text-2); }
    .flux-toggle button.active { background:#fff; color:var(--primary); box-shadow:0 1px 3px rgba(0,0,0,.08); }

    .categorie-tabs { display:flex; gap:8px; margin-bottom:18px; flex-wrap:wrap; }
    .categorie-tabs button { border:1px solid var(--border); background:#fff; padding:7px 16px; border-radius:20px; font-size:12px; font-weight:600; cursor:pointer; color:var(--text-2); }
    .categorie-tabs button.active { background:var(--primary); color:#fff; border-color:var(--primary); }

    .doc-table { width:100%; border-collapse:collapse; background:#fff; border:1px solid var(--border); border-radius:14px; overflow:hidden; }
    .doc-table th { text-align:left; padding:10px 14px; font-size:11px; text-transform:uppercase; color:var(--text-3); background:#f8fafc; border-bottom:1px solid var(--border); white-space:nowrap; }
    .doc-table td { padding:11px 14px; border-bottom:1px solid var(--border); font-size:13px; white-space:nowrap; }
    .doc-table tr:last-child td { border-bottom:none; }
    .doc-table tr:hover td { background:#fafbfc; }
    /* Plein écran : le tableau garde ses colonnes, il prend toute la fenêtre. */
    .registre-defile { overflow-x:auto; }
    .registre-plein { position:fixed; inset:0; z-index:9000; background:var(--bg, #fff); padding:14px 18px; overflow:auto; }
    .registre-plein .registre-defile { overflow:visible; }
    .btn-plein-ecran { display:inline-flex; align-items:center; gap:6px; padding:6px 12px; font-size:12px; font-weight:600; border:1px solid var(--border); border-radius:8px; background:#fff; cursor:pointer; color:var(--text-2); }

    .statut-fne { display:inline-flex; align-items:center; gap:5px; padding:3px 10px; border-radius:20px; font-size:11px; font-weight:700; }
    .statut-oui { background:#ecfdf5; color:#065f46; }
    .statut-non { background:#fef2f2; color:#991b1b; }

    .pagination-bar { display:flex; justify-content:space-between; align-items:center; padding:14px 4px; font-size:13px; color:var(--text-3); }
    .pagination-bar button { border:1px solid var(--border); background:#fff; padding:6px 14px; border-radius:8px; cursor:pointer; font-weight:600; }
    .pagination-bar button:disabled { opacity:.4; cursor:not-allowed; }
</style>
@endsection

@section('contenu')

@include('admin::fne.partials.filtre-periode', [
    'onChange' => 'page=1;rafraichirFactures();',
    'avant'    => 'admin::fne.partials.champ-recherche',
])

<div class="flux-toggle">
    <button id="btn-flux-ventes" class="active" onclick="changerFlux('ventes')"><i class="fas fa-arrow-down" style="color:#10b981;"></i> Ventes</button>
    <button id="btn-flux-achats" onclick="changerFlux('achats')"><i class="fas fa-arrow-up" style="color:#ef4444;"></i> Achats</button>
</div>

{{-- L'onglet « Reçus (comptant) » est parti le 25/09/2026 : le reçu n'est
     plus une pièce distincte depuis le lot 30, c'est la facture mise en page
     pour le ticket. Un onglet pour lui aurait montré la même pièce deux fois.
     « Factures émises » les porte donc toutes. --}}
<div class="categorie-tabs" id="onglets-ventes">
    <button class="active" data-cat="emis" onclick="changerCategorie('emis')">Factures émises</button>
    <button data-cat="avoir_client" onclick="changerCategorie('avoir_client')">Avoirs clients</button>
</div>
<div class="categorie-tabs" id="onglets-achats" style="display:none;">
    <button class="active" data-cat="recu" onclick="changerCategorie('recu')">Factures reçues</button>
    @if(auth()->user()->entreprise?->bapa)
    <button data-cat="emis" onclick="changerCategorie('emis')">BAPA (émis par nous)</button>
    @endif
    <button data-cat="avoir_fournisseur" onclick="changerCategorie('avoir_fournisseur')">Avoirs fournisseurs</button>
</div>

<div style="display:flex; align-items:center; gap:12px; margin:0 0 14px;">
    <button type="button" id="btn-actualiser-avoirs" class="btn btn-primary" onclick="actualiserAvoirsFne()">
        <i class="fas fa-rotate"></i> Actualiser les avoirs FNE
    </button>
    <span id="statut-actualiser-avoirs" role="status" aria-live="polite" style="font-size:12px; color:var(--text-2);"></span>
</div>

<div style="margin-bottom:16px; padding:10px 14px; border-radius:8px; background:var(--bg3);
            border:1px solid var(--border); font-size:12px; line-height:1.6; color:var(--text-2);">
    <i class="fas fa-circle-info" style="color:var(--primary);"></i>
    <strong>Ce registre ne porte que ce que la DGI a certifié.</strong>
    Une pièce qui n'est pas encore normalisée n'y figure pas — elle se normalise
    depuis l'écran des ventes ou des achats, là où on la travaille.
</div>

<div id="bloc-registre">
<div style="display:flex; justify-content:flex-end; margin-bottom:8px;">
    <button type="button" class="btn-plein-ecran" id="btn-plein-ecran" onclick="basculerPleinEcran()">
        <i class="fas fa-expand"></i> <span>Plein écran</span>
    </button>
</div>
<div class="registre-defile">
<table class="doc-table">
    <thead>
        <tr>
            <th>Date</th>
            <th>Type</th>
            <th>N° Pièce</th>
            <th>N° FNE (DGI)</th>
            <th id="th-tiers">Client</th>
            <th style="text-align:right;">HT</th>
            <th style="text-align:right;">TVA</th>
            <th style="text-align:right;">Timbre</th>
            <th style="text-align:right;">TTC</th>
            <th>Statut DGI</th>
            <th>Site</th>
            {{-- « Reçu lié » et « Fichier reçu » sont partis avec la pièce
                 liée : la facture et son reçu sont une seule pièce. --}}
            <th>Originale</th>
            <th style="text-align:center;">Document DGI</th>
        </tr>
    </thead>
    <tbody id="corps-table">
        <tr><td colspan="15" style="text-align:center; padding:30px; color:var(--text-3);">Chargement...</td></tr>
    </tbody>
</table>
</div>

<div class="pagination-bar">
    <div id="pagination-info">—</div>
    <div style="display:flex; gap:8px;">
        <button id="btn-precedent" onclick="pagePrecedente()"><i class="fas fa-chevron-left"></i> Précédent</button>
        <button id="btn-suivant" onclick="pageSuivante()">Suivant <i class="fas fa-chevron-right"></i></button>
    </div>
</div>
</div>

<script>
function basculerPleinEcran(forcer) {
    const bloc = document.getElementById('bloc-registre');
    const plein = forcer !== undefined ? forcer : !bloc.classList.contains('registre-plein');
    bloc.classList.toggle('registre-plein', plein);
    const btn = document.getElementById('btn-plein-ecran');
    btn.querySelector('i').className = plein ? 'fas fa-compress' : 'fas fa-expand';
    btn.querySelector('span').textContent = plein ? 'Quitter le plein écran' : 'Plein écran';
    document.body.style.overflow = plein ? 'hidden' : '';
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && document.getElementById('bloc-registre')?.classList.contains('registre-plein')) basculerPleinEcran(false);
});

/**
 * D'où vient la ligne : de la saisie Selflow, du portail de la DGI, ou des deux.
 *
 * Sans ce repère, une facture relevée au portail et une facture saisie ici se
 * ressemblaient trait pour trait, alors qu'on ne peut pas en faire la même
 * chose : la première n'est pas notre pièce, elle ne s'imprime ni ne se
 * normalise — elle se rapproche d'un achat.
 */
function badgeOrigine(origine) {
    if (origine === 'portail') {
        return '<span title="Relevée au portail de la DGI, pas encore rattachée à un achat de Selflow" style="background:#eff6ff; color:var(--marque-700, #1d4ed8); border:1px solid #bfdbfe; padding:2px 7px; border-radius:12px; font-size:10px; font-weight:700; margin-left:6px; white-space:nowrap;"><i class="fas fa-cloud-arrow-down"></i> Portail DGI</span>';
    }
    if (origine === 'selflow_dgi') {
        return '<span title="Saisie dans Selflow et retrouvée au portail de la DGI" style="background:#ecfdf5; color:#047857; border:1px solid #a7f3d0; padding:2px 7px; border-radius:12px; font-size:10px; font-weight:700; margin-left:6px; white-space:nowrap;"><i class="fas fa-link"></i> Rapprochée</span>';
    }
    return '';
}

function telechargerDirectement(url) {
    const iframe = document.createElement('iframe');
    iframe.style.position = 'absolute';
    iframe.style.width = '1024px';
    iframe.style.height = '768px';
    iframe.style.top = '-9999px';
    iframe.style.left = '-9999px';
    iframe.style.border = 'none';
    iframe.src = url;
    document.body.appendChild(iframe);
    setTimeout(() => { iframe.remove(); }, 15000);
}

let flux = 'ventes';
let categorie = 'emis';
let page = 1;
let dernierePagination = { derniere_page: 1 };
let debounceTimer = null;

function formatF(n) {
    // Aucun arrondi au franc : les centimes s'affichent quand il y en a.
    const v = Number(n) || 0;
    const centimes = Math.abs(v - Math.trunc(v)) >= 0.005;
    return new Intl.NumberFormat('fr-FR', { minimumFractionDigits: centimes ? 2 : 0, maximumFractionDigits: 2 }).format(v) + ' F';
}

function debouncedRafraichir() {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(rafraichirFactures, 400);
}

function montrerFlux(f) {
    flux = f;
    document.getElementById('btn-flux-ventes').classList.toggle('active', f === 'ventes');
    document.getElementById('btn-flux-achats').classList.toggle('active', f === 'achats');
    document.getElementById('onglets-ventes').style.display = f === 'ventes' ? 'flex' : 'none';
    document.getElementById('onglets-achats').style.display = f === 'achats' ? 'flex' : 'none';
    document.getElementById('th-tiers').textContent = f === 'ventes' ? 'Client' : 'Fournisseur';
}

function montrerCategorie(cat) {
    categorie = cat;
    document.querySelectorAll(`#onglets-${flux} button`).forEach(b => b.classList.toggle('active', b.dataset.cat === cat));
}

/*
 * L'adresse porte le flux, l'onglet, la page et les filtres (22/12/2026) :
 * actualiser la page, revenir en arrière ou partager le lien retrouve le même
 * registre au même endroit.
 */
const CHAMPS_ADRESSE = { filtre_mois: 'f-mois', filtre_semaine: 'f-semaine', filtre_jour: 'f-jour', pdv_id: 'f-pdv', recherche: 'f-recherche' };

function lireAdresse() {
    const p = new URLSearchParams(location.search);
    montrerFlux(p.get('flux') === 'achats' ? 'achats' : 'ventes');
    const cats = Array.from(document.querySelectorAll(`#onglets-${flux} button`)).map(b => b.dataset.cat);
    montrerCategorie(cats.includes(p.get('categorie')) ? p.get('categorie') : cats[0]);
    Object.entries(CHAMPS_ADRESSE).forEach(([nom, id]) => {
        const champ = document.getElementById(id);
        const vide = champ.tagName === 'SELECT' ? 'tous' : '';
        champ.value = p.get(nom) ?? vide;
        if (champ.tagName === 'SELECT' && champ.selectedIndex < 0) champ.value = vide;
        if (nom === 'filtre_mois') rafraichirSemainesFne();
    });
    page = Math.max(1, parseInt(p.get('page'), 10) || 1);
}

function ecrireAdresse(params) {
    const p = new URLSearchParams();
    params.forEach((v, k) => {
        const defaut = v === '' || v === 'tous' || (k === 'page' && v === '1') || (k === 'flux' && v === 'ventes') || (k === 'categorie' && v === (flux === 'ventes' ? 'emis' : 'recu'));
        if (!defaut) p.set(k, v);
    });
    const suite = p.toString();
    const adresse = location.pathname + (suite ? '?' + suite : '');
    if (adresse === location.pathname + location.search) return;
    // Une recherche tapée lettre à lettre ne fait qu'un pas de Retour.
    const saisie = document.activeElement && document.activeElement.id === 'f-recherche';
    history[saisie && history.state && history.state.saisie ? 'replaceState' : 'pushState']({ registreFne: true, saisie: !!saisie }, '', adresse);
}

window.addEventListener('popstate', () => { lireAdresse(); rafraichirFactures(false); });

function changerFlux(f) {
    montrerFlux(f);
    categorie = f === 'ventes' ? 'emis' : 'recu';
    document.querySelectorAll(`#onglets-${f} button`).forEach((b, i) => b.classList.toggle('active', i === 0));
    page = 1;
    rafraichirFactures();
}

function changerCategorie(cat) {
    montrerCategorie(cat);
    page = 1;
    rafraichirFactures();
}

function pagePrecedente() { if (page > 1) { page--; rafraichirFactures(); } }
function pageSuivante() { if (page < dernierePagination.derniere_page) { page++; rafraichirFactures(); } }

let actualisationAvoirsEnCours = false;

function attendreFinActualisationAvoirs() {
    fetch("{{ route('admin.fne.avoirs.actualiser.statut') }}", { headers: { 'Accept': 'application/json' } })
        .then(r => r.json().then(d => ({ ok: r.ok, data: d })))
        .then(({ok, data}) => {
            if (!ok || data.status !== 'success') throw new Error(data.message || 'Échec du suivi du relevé.');
            if (!data.termine) {
                document.getElementById('statut-actualiser-avoirs').textContent = 'Relevé du portail en cours…';
                setTimeout(attendreFinActualisationAvoirs, 4000);
                return;
            }
            actualisationAvoirsEnCours = false;
            document.getElementById('btn-actualiser-avoirs').disabled = false;
            const bilan = data.import || {};
            document.getElementById('statut-actualiser-avoirs').textContent =
                'Relevé terminé. ' + (bilan.importes || 0) + ' import(s), ' +
                (bilan.erreurs || 0) + ' erreur(s).';
            rafraichirFactures();
        })
        .catch(e => {
            actualisationAvoirsEnCours = false;
            document.getElementById('btn-actualiser-avoirs').disabled = false;
            document.getElementById('statut-actualiser-avoirs').textContent = '';
            if (window.selflowErreurTache) window.selflowErreurTache();
        });
}

function actualiserAvoirsFne() {
    if (actualisationAvoirsEnCours) return;
    const bouton = document.getElementById('btn-actualiser-avoirs');
    const statut = document.getElementById('statut-actualiser-avoirs');
    actualisationAvoirsEnCours = true;
    bouton.disabled = true;
    statut.textContent = 'Démarrage du relevé…';
    fetch("{{ route('admin.fne.avoirs.actualiser') }}", {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        }
    })
    .then(r => r.json().then(d => ({ ok: r.ok, code: r.status, data: d })))
    .then(({ok, code, data}) => {
        if (code === 429) {
            actualisationAvoirsEnCours = false;
            bouton.disabled = false;
            statut.textContent = '';
            if (window.selflowPatienter) window.selflowPatienter(data.attendre_secondes);
            return;
        }
        if (!ok || data.status !== 'success') throw new Error(data.message || 'Impossible de lancer le relevé.');
        statut.textContent = data.message || 'Relevé lancé…';
        setTimeout(attendreFinActualisationAvoirs, 3000);
    })
    .catch(e => {
        actualisationAvoirsEnCours = false;
        bouton.disabled = false;
        statut.textContent = '';
        if (window.selflowErreurTache) window.selflowErreurTache();
    });
}

let demandeEnCours = 0;

function rafraichirFactures(noterAdresse = true) {
    const params = parametresFiltreFne();
    params.set('flux', flux);
    params.set('categorie', categorie);
    params.set('recherche', document.getElementById('f-recherche').value);
    params.set('page', page);

    if (noterAdresse) ecrireAdresse(params);

    // Les lignes restent en place, pâlies, jusqu'à l'arrivée des nouvelles :
    // le tableau ne se vide plus à chaque page.
    const moi = ++demandeEnCours;
    document.getElementById('corps-table').style.opacity = '.5';

    fetch("{{ route('admin.fne.factures.donnees') }}?" + params.toString())
        .then(r => { if (!r.ok) throw new Error('registre'); return r.json(); })
        .then(d => {
            if (moi !== demandeEnCours) return;
            dernierePagination = d.pagination;
            const corps = document.getElementById('corps-table');
            corps.style.opacity = '';

            if (d.documents.length === 0) {
                corps.innerHTML = '<tr><td colspan="15" style="text-align:center; padding:30px; color:var(--text-3);">Aucun document pour cette période/catégorie.</td></tr>';
            } else {
                corps.innerHTML = d.documents.map(doc => `
                    <tr>
                        <td>${doc.date ? new Date(doc.date).toLocaleDateString('fr-FR') : '—'}</td>
                        <td style="white-space:nowrap;">${doc.type_doc}${badgeOrigine(doc.origine)}</td>
                        <td style="font-weight:700; color:var(--primary);">${doc.num_piece}${doc.num_fne_court && doc.num_piece !== '—' ? `<div style="font-size:10.5px; font-weight:600; color:var(--text-3);" title="Numéro FNE sans le NCC">${doc.num_fne_court}</div>` : ''}</td>
                        <td>${doc.num_fne ?? '<span style="color:var(--text-3);">—</span>'}</td>
                        <td>${doc.tiers}</td>
                        <td style="text-align:right;">${formatF(doc.ht)}</td>
                        <td style="text-align:right;">${formatF(doc.tva || 0)}</td>
                        <td style="text-align:right;">${formatF(doc.timbre || 0)}</td>
                        <td style="text-align:right; font-weight:700;">${formatF(doc.ttc)}</td>
                        <td>
                            <span class="statut-fne ${doc.normalise ? 'statut-oui' : 'statut-non'}">
                                <i class="fas ${doc.normalise ? 'fa-circle-check' : 'fa-circle-xmark'}"></i>
                                ${doc.normalise ? 'Normalisée' : 'Non normalisée'}
                            </span>
                        </td>
                        <td>${doc.pdv ?? (doc.origine === 'portail'
                            ? '<span style="color:var(--text-3); font-style:italic;" title="Le portail ne dit pas à quel site de l\'entreprise cette facture se rattache. Le site vient de l\'achat auquel on la rapproche.">non affecté</span>'
                            : '—')}</td>
                        <td>${doc.local_url ? `
                            <div style="display:flex; gap:6px; align-items:center; justify-content:center;">
                                <span style="font-weight:600; margin-right:4px;">${doc.facture_origine ? doc.facture_origine : doc.num_piece}</span>
                                <a href="${doc.local_url}" class="btn btn-outline" style="padding:4px 8px; font-size:11px;" title="Voir la facture d'origine (4 modèles)">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <button type="button" onclick="telechargerDirectement('${doc.local_url}?download=1')" class="btn btn-outline" style="padding:4px 8px; font-size:11px; cursor:pointer; height:auto; display:inline-flex; align-items:center; justify-content:center;" title="Télécharger la facture d'origine (4 modèles)">
                                    <i class="fas fa-download"></i>
                                </button>
                            </div>
                        ` : '<span style="color:var(--text-3);">—</span>'}</td>
                        <td style="text-align:center;">
                            {{-- Le bouton « Normaliser » est parti de cet écran.
                                 C'est un registre : il dit ce que la DGI
                                 détient. Normaliser est un geste de travail, et
                                 il a sa place là où l'on travaille la pièce —
                                 l'écran des ventes, celui des achats. --}}
                            <div style="display:flex; gap:6px; justify-content:center; align-items:center;">
                                ${doc.voir_url ? `
                                    <a href="${doc.voir_url}" target="_blank" class="btn btn-outline" style="padding:5px 10px; font-size:12px;" title="${doc.origine === 'portail' ? 'Voir la pièce chez la DGI, qui la détient' : 'Voir le document rendu par la DGI'}">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="${doc.telechargement_url}" target="_blank" download class="btn btn-outline" style="padding:5px 10px; font-size:12px;" title="Télécharger le document DGI">
                                        <i class="fas fa-download"></i>
                                    </a>
                                ` : '<span style="color:var(--text-3);" title="La plateforme n\'a rendu aucun fichier">—</span>'}
                            </div>
                        </td>
                    </tr>
                `).join('');
            }

            document.getElementById('pagination-info').textContent =
                d.pagination.total > 0 ? `${d.pagination.de}–${d.pagination.a} sur ${d.pagination.total} document(s) — Total TTC de tout le résultat : ${formatF(d.totaux.ttc)}` : 'Aucun résultat';
            document.getElementById('btn-precedent').disabled = d.pagination.page_courante <= 1;
            document.getElementById('btn-suivant').disabled = d.pagination.page_courante >= d.pagination.derniere_page;
        })
        .catch(() => {
            if (moi !== demandeEnCours) return;
            document.getElementById('corps-table').style.opacity = '';
            document.getElementById('corps-table').innerHTML = '<tr><td colspan="15" style="text-align:center; padding:30px; color:#991b1b;">Erreur de chargement. Réessayez.</td></tr>';
        });
}

document.addEventListener('DOMContentLoaded', () => { lireAdresse(); rafraichirFactures(false); });
</script>
@endsection
