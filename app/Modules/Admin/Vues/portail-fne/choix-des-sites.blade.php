{{-- Où vont les factures d'achat sans point de livraison reconnu (22/12/2026,
     propriétaire : « un pop-up où tu donnes le choix à l'utilisateur… on va
     sélectionner des factures par lot »). Toutes les factures concernées sont
     là, et non celles de la page ; un lieu lu, ou un fournisseur, se choisit
     d'un coup. --}}
<style>
    #choix-des-sites .modal { max-width: 860px; padding: 0; display: flex; flex-direction: column; max-height: 90vh; overflow: hidden; }
    #choix-des-sites .cs-haut { padding: 20px 24px 14px; border-bottom: 1px solid var(--border); }
    #choix-des-sites .cs-barre { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 12px; }
    #choix-des-sites .cs-barre .form-control { width: auto; min-width: 190px; }
    #choix-des-sites .cs-liste { overflow-y: auto; padding: 6px 24px 12px; flex: 1 1 auto; min-height: 160px; }
    #choix-des-sites .cs-groupe { border-bottom: 1px solid var(--border); padding: 9px 0; }
    #choix-des-sites .cs-ligne { display: flex; gap: 10px; align-items: center; font-size: 13px; }
    #choix-des-sites .cs-ligne > .cs-nom { flex: 1 1 auto; min-width: 0; }
    #choix-des-sites .cs-factures { margin: 6px 0 2px 26px; }
    #choix-des-sites .cs-factures .cs-ligne { font-size: 12px; padding: 3px 0; }
    #choix-des-sites .cs-site { border-radius: 20px; padding: 2px 9px; font-size: 11.5px; font-weight: 700; white-space: nowrap; }
    #choix-des-sites .cs-pied { padding: 14px 24px; border-top: 1px solid var(--border); display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    #choix-des-sites input[type=checkbox] { width: 16px; height: 16px; flex: 0 0 auto; }
    #choix-des-sites .cs-plier { background: none; border: none; color: var(--primary); cursor: pointer; font-size: 12px; font-weight: 600; white-space: nowrap; }
</style>
<div class="modal-overlay" id="choix-des-sites">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="cs-titre">
        <div class="cs-haut">
            <div class="modal-header" style="margin-bottom:8px;">
                <h3 id="cs-titre"></h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Fermer">✕</button>
            </div>
            <div style="font-size:13px; color:var(--text-2); line-height:1.5;">Ces factures n'indiquent pas de point de livraison reconnu : Selflow ne sait pas quel point de vente les a reçues. Cochez-les, une à une ou par lot, puis choisissez où elles vont.</div>
            <div class="cs-barre">
                <label class="cs-ligne" style="font-weight:700;"><input type="checkbox" id="cs-tout"> Tout cocher</label>
                <input type="search" id="cs-recherche" class="form-control" placeholder="Lieu, fournisseur ou n° de facture" style="flex:1 1 200px;">
                <select id="cs-choix" class="form-control">
                    <option value="">Point de vente</option>
                    @foreach($pointsDeVente as $site)
                        <option value="{{ $site->id }}">{{ $site->nom }}</option>
                    @endforeach
                </select>
                <button type="button" class="btn btn-primary btn-sm" id="cs-affecter" disabled>Affecter</button>
            </div>
        </div>
        <div class="cs-liste" id="cs-liste"></div>
        <div class="cs-pied">
            <span id="cs-bilan" style="font-size:12.5px; color:var(--text-2); flex:1 1 200px;"></span>
            <button type="button" class="btn btn-outline btn-sm" data-modal-close>Annuler</button>
            <button type="button" class="btn btn-primary btn-sm" id="cs-integrer"><i class="fas fa-check-double"></i> <span></span></button>
        </div>
    </div>
</div>
<script>
(function () {
    const fenetre = document.getElementById('choix-des-sites');
    const $ = id => document.getElementById(id);
    const nomDuSite = Object.fromEntries([...$('cs-choix').options].filter(o => o.value).map(o => [o.value, o.textContent]));
    const francs = n => Number(n).toLocaleString('fr-FR', { maximumFractionDigits: 2 }) + ' F';
    let groupes = [], reconnusSeuls = false;

    const toutes = () => groupes.flatMap(g => g.pieces);
    const visibles = g => {
        const q = $('cs-recherche').value.trim().toLowerCase();
        return !q || g.libelle.toLowerCase().includes(q) ? g.pieces
            : g.pieces.filter(p => (p.reference + ' ' + p.fournisseur).toLowerCase().includes(q));
    };

    function element(balise, classe, texte) {
        const e = document.createElement(balise);
        if (classe) e.className = classe;
        if (texte !== undefined) e.textContent = texte;
        return e;
    }
    // Le texte vient des fournisseurs : jamais posé en HTML.
    function pastille(pieces) {
        const choisis = [...new Set(pieces.map(p => p.site || ''))];
        const e = element('span', 'cs-site');
        if (choisis.length === 1 && choisis[0]) {
            e.textContent = nomDuSite[choisis[0]];
            e.style.cssText = 'background:#ecfdf5; color:#047857;';
        } else {
            e.textContent = choisis.length > 1 ? 'Plusieurs' : 'À choisir';
            e.style.cssText = 'background:#fef3c7; color:#92400e;';
        }
        return e;
    }
    function caseACocher(pieces, libelle) {
        const c = element('input');
        c.type = 'checkbox';
        c.setAttribute('aria-label', libelle);
        const n = pieces.filter(p => p.cochee).length;
        c.checked = n > 0 && n === pieces.length;
        c.indeterminate = n > 0 && n < pieces.length;
        c.addEventListener('change', () => { pieces.forEach(p => { p.cochee = c.checked; }); dessiner(); });
        return c;
    }

    function dessiner() {
        const liste = $('cs-liste');
        const haut = liste.scrollTop;
        liste.replaceChildren();
        groupes.forEach(g => {
            const pieces = visibles(g);
            if (!pieces.length) return;
            const bloc = element('div', 'cs-groupe');
            const ligne = element('div', 'cs-ligne');
            const nom = element('div', 'cs-nom');
            nom.append(element('strong', '', g.livraison ? 'Livraison « ' + g.libelle + ' »' : g.libelle));
            nom.append(element('div', '', pieces.length + (pieces.length > 1 ? ' factures' : ' facture') + ' · ' + francs(pieces.reduce((t, p) => t + p.ttc, 0)) + ' TTC' + (g.livraison ? '' : ' · aucun point de livraison')));
            nom.lastChild.style.cssText = 'font-size:12px; color:var(--text-3);';
            const plier = element('button', 'cs-plier', g.ouvert ? 'Masquer' : 'Voir');
            plier.type = 'button';
            plier.setAttribute('aria-expanded', g.ouvert ? 'true' : 'false');
            plier.addEventListener('click', () => { g.ouvert = !g.ouvert; dessiner(); });
            ligne.append(caseACocher(pieces, g.libelle), nom, pastille(pieces), plier);
            bloc.append(ligne);
            if (g.ouvert) {
                const detail = element('div', 'cs-factures');
                pieces.forEach(p => {
                    const l = element('label', 'cs-ligne');
                    l.append(caseACocher([p], p.reference));
                    l.append(element('span', 'cs-nom', p.reference + ' · ' + p.date + (g.livraison ? ' · ' + p.fournisseur : '') + (p.avoir ? ' · avoir' : '')));
                    l.append(element('span', '', francs(p.ttc)), pastille([p]));
                    detail.append(l);
                });
                bloc.append(detail);
            }
            liste.append(bloc);
        });
        if (!liste.children.length) liste.append(element('p', '', 'Aucune facture ne correspond à cette recherche.'));
        liste.scrollTop = haut;

        const vues = groupes.flatMap(visibles), cochees = toutes().filter(p => p.cochee).length;
        const vuesCochees = vues.filter(p => p.cochee).length;
        $('cs-tout').checked = vues.length > 0 && vuesCochees === vues.length;
        $('cs-tout').indeterminate = vuesCochees > 0 && vuesCochees < vues.length;
        $('cs-affecter').textContent = cochees ? 'Affecter ' + cochees + (cochees > 1 ? ' factures' : ' facture') : 'Affecter';
        $('cs-affecter').disabled = !cochees || !$('cs-choix').value;
        const reste = toutes().filter(p => !p.site).length, choisies = toutes().length - reste;
        $('cs-bilan').textContent = reste ? choisies + ' sur ' + toutes().length + ' affectées. Les ' + reste + ' autres resteront en attente.' : 'Toutes les factures ont un point de vente.';
        $('cs-integrer').lastElementChild.textContent = choisies ? 'Enregistrer et intégrer' : 'Intégrer le reste';
    }

    $('cs-tout').addEventListener('change', e => { groupes.flatMap(visibles).forEach(p => { p.cochee = e.target.checked; }); dessiner(); });
    $('cs-recherche').addEventListener('input', dessiner);
    $('cs-choix').addEventListener('change', dessiner);
    $('cs-affecter').addEventListener('click', () => {
        const site = $('cs-choix').value;
        toutes().filter(p => p.cochee).forEach(p => { p.site = site; p.cochee = false; });
        dessiner();
    });
    $('cs-integrer').addEventListener('click', async () => {
        const parSite = {};
        toutes().filter(p => p.site).forEach(p => { (parSite[p.site] ||= []).push(p.id); });
        const affectations = Object.entries(parSite).map(([site, factures]) => ({ point_de_vente_id: Number(site), factures }));
        $('cs-integrer').disabled = true;
        try {
            if (affectations.length) {
                const r = await fetch(@json(route('admin.ventes.portail_fne.affecter_les_sites')), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__csrf || '' },
                    body: JSON.stringify({ affectations })
                });
                if (!r.ok) throw new Error('echec');
            }
            fenetre.classList.remove('open');
            await toutIntegrer(reconnusSeuls);
        } catch (e) {
            if (window.selflowErreurTache) window.selflowErreurTache();
        } finally {
            $('cs-integrer').disabled = false;
        }
    });

    // « Tout intégrer » passe par ici : la fenêtre ne s'ouvre que s'il reste
    // un point de vente à choisir.
    window.choisirPuisIntegrer = async function (reconnus) {
        const boutons = ['btn-reconnus', 'btn-tout-integrer'].map($).filter(Boolean);
        boutons.forEach(b => { b.disabled = true; });
        try {
            const r = await fetch(@json(route('admin.ventes.portail_fne.sites_a_choisir')) + (reconnus ? '?reconnus=1' : ''), { headers: { 'Accept': 'application/json' } });
            if (!r.ok) throw new Error('echec');
            groupes = (await r.json()).groupes || [];
        } catch (e) {
            if (window.selflowErreurTache) window.selflowErreurTache();
            return;
        } finally {
            boutons.forEach(b => { b.disabled = false; });
        }
        if (!groupes.length) return toutIntegrer(reconnus);

        reconnusSeuls = reconnus;
        const n = toutes().length;
        $('cs-titre').textContent = n + (n > 1 ? ' factures d’achat à affecter' : ' facture d’achat à affecter') + ' à un point de vente';
        $('cs-recherche').value = '';
        const propose = groupes.find(g => g.proposition);
        $('cs-choix').value = propose ? String(propose.proposition) : '';
        dessiner();
        fenetre.classList.add('open');
    };
})();
</script>
