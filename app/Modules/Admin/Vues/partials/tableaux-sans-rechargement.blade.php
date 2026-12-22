{{--
    La méthode commune des tableaux paginés (22/12/2026, propriétaire) :
    « quand on filtre, ça doit filtrer sur tous les éléments », et passer à la
    page suivante ne recharge plus l'écran.

    Une vue n'a que deux choses à faire :
    1. filtrer dans le contrôleur, et garder le filtre dans la pagination
       (`->withQueryString()`) ;
    2. entourer ce qui change de `<div data-tableau="nom">` : le tableau, sa
       pagination et les compteurs du résultat. Plusieurs zones par page sont
       permises, chacune avec son nom ; toujours présentes, même vides.

    Le script redemande la même adresse, remplace ces zones et rien d'autre, et
    met l'adresse à jour : le bouton Retour, l'actualisation et un lien partagé
    retrouvent la même page et le même filtre. Au moindre doute (session
    expirée, erreur, zone absente), il laisse le navigateur ouvrir la page
    normalement ; sans JavaScript, liens et formulaires marchent comme avant.

    - `a[data-tableau-lien]` : un lien hors pagination qui ne change que les
      zones (onglet de statut, « Effacer »).
    - `form[data-recharger]` : un filtre qui doit recharger tout l'écran.
    - événement `selflow:tableau` (document) : les zones viennent d'être
      remplacées ; `detail.zones` les donne, pour qui branche un écouteur sur
      chaque ligne.
--}}
<style>
    [data-tableau] { scroll-margin-top: 84px; }
    [data-tableau]:focus { outline: none; }
    [data-tableau].tableau-en-attente { opacity: .55; pointer-events: none; transition: opacity .15s; }
</style>
<script>
(function () {
    var ENTETE = @json(\App\Http\Middleware\EntetesDesTableaux::ENTETE);
    var possible = !!(window.fetch && window.DOMParser && window.AbortController && window.URLSearchParams && history.pushState);
    var enCours = null, numero = 0, derniere = sansAncre(location.href);

    function sansAncre(adresse) { return String(adresse).split('#')[0]; }
    function zones(doc) { return Array.prototype.slice.call(doc.querySelectorAll('[data-tableau]')); }
    function memePage(u) { return u.origin === location.origin && u.pathname === location.pathname; }
    function actif() { return possible && zones(document).length > 0; }

    function patienter(oui) {
        zones(document).forEach(function (z) {
            z.classList.toggle('tableau-en-attente', oui);
            if (oui) z.setAttribute('aria-busy', 'true'); else z.removeAttribute('aria-busy');
        });
    }

    // Les formulaires de filtre de l'écran : méthode GET, vers la même page.
    function estFiltre(f) {
        if ((f.getAttribute('method') || 'get').toLowerCase() !== 'get') return false;
        if (f.hasAttribute('data-recharger') || (f.target && f.target !== '_self')) return false;
        return memePage(new URL(f.getAttribute('action') || location.href, location.href));
    }
    function filtres(doc) { return Array.prototype.slice.call((doc.querySelector('.main-content') || doc).querySelectorAll('form')).filter(estFiltre); }

    /*
     * Les champs suivent l'adresse : « Effacer » les vide, Retour les remet.
     * Le champ en cours de saisie n'est pas touché, sauf au Retour.
     */
    function accorderLesFiltres(doc, retour) {
        var ici = filtres(document), la = filtres(doc);
        if (ici.length !== la.length) return;
        ici.forEach(function (f, i) {
            var neuf = la[i];
            Array.prototype.slice.call(f.querySelectorAll('input[type="hidden"]')).forEach(function (c) { c.remove(); });
            Array.prototype.slice.call(neuf.querySelectorAll('input[type="hidden"]')).reverse().forEach(function (c) {
                f.insertBefore(document.importNode(c, true), f.firstChild);
            });
            Array.prototype.forEach.call(f.elements, function (c) {
                if (!c.name || c.type === 'hidden' || c.tagName === 'BUTTON' || c.type === 'submit') return;
                if (!retour && c === document.activeElement && /^(text|search|number)$/.test(c.type)) return;
                var jumeau = Array.prototype.filter.call(neuf.elements, function (n) {
                    return n.name === c.name && n.tagName === c.tagName && (!/^(radio|checkbox)$/.test(c.type) || n.value === c.value);
                })[0];
                if (!jumeau) return;
                c.disabled = jumeau.disabled;
                if (c.tagName === 'SELECT') {
                    if (c.innerHTML !== jumeau.innerHTML) c.innerHTML = jumeau.innerHTML;
                    c.value = jumeau.value;
                } else if (/^(radio|checkbox)$/.test(c.type)) {
                    c.checked = jumeau.checked;
                } else if (c.value !== jumeau.value) {
                    c.value = jumeau.value;
                }
            });
        });
    }

    /**
     * Montre `adresse` dans les zones de l'écran.
     * options.historique : 'push', 'replace' ou null (Retour du navigateur).
     * options.saisie     : le nom du champ en train d'être tapé.
     * options.defiler    : remonter en haut du tableau (changement de page).
     */
    function aller(adresse, options) {
        options = options || {};
        var u = new URL(adresse, location.href);
        if (!actif() || !memePage(u)) { location.assign(u.href); return; }
        if (enCours) enCours.abort();
        var controle = enCours = new AbortController(), moi = ++numero, entetes = { 'Accept': 'text/html' };
        entetes[ENTETE] = '1';
        patienter(true);

        fetch(sansAncre(u.href), { headers: entetes, credentials: 'same-origin', cache: 'no-store', signal: controle.signal })
            .then(function (r) {
                var arrivee = new URL(r.url || u.href, location.href);
                if (!r.ok || !memePage(arrivee)) throw new Error('page');
                return r.text().then(function (html) { return { html: html, adresse: arrivee.href }; });
            })
            .then(function (d) {
                if (moi !== numero) return;
                var doc = new DOMParser().parseFromString(d.html, 'text/html'), neuves = {}, remplacees = [];
                zones(doc).forEach(function (z) { neuves[z.getAttribute('data-tableau')] = z; });
                var anciennes = zones(document);
                if (anciennes.some(function (z) { return !neuves[z.getAttribute('data-tableau')]; })) throw new Error('zone');

                if (options.historique) {
                    var etat = { selflowTableau: true, saisie: options.saisie || null };
                    // Une recherche tapée lettre à lettre ne fait qu'un pas de Retour.
                    var suite = options.historique === 'replace'
                        || (options.saisie && history.state && history.state.saisie === options.saisie)
                        || sansAncre(d.adresse) === sansAncre(location.href);
                    history[suite ? 'replaceState' : 'pushState'](etat, '', d.adresse);
                }
                derniere = sansAncre(location.href);

                var focusDedans = null;
                anciennes.forEach(function (z) {
                    var neuve = document.importNode(neuves[z.getAttribute('data-tableau')], true);
                    if (z.contains(document.activeElement)) focusDedans = neuve;
                    z.replaceWith(neuve);
                    remplacees.push(neuve);
                });
                // Un script écrit dans une ligne (les taxes d'un article…) ne
                // s'exécute pas de lui-même quand on l'insère : on le rejoue.
                remplacees.forEach(function (z) {
                    Array.prototype.forEach.call(z.querySelectorAll('script'), function (ancien) {
                        var s = document.createElement('script');
                        s.textContent = ancien.textContent;
                        ancien.replaceWith(s);
                    });
                });
                accorderLesFiltres(doc, options.historique === null);
                enCours = null;
                document.dispatchEvent(new CustomEvent('selflow:tableau', { detail: { zones: remplacees } }));

                if (focusDedans) { focusDedans.setAttribute('tabindex', '-1'); focusDedans.focus({ preventScroll: true }); }
                if (options.defiler) {
                    var cible = focusDedans || remplacees[0];
                    if (cible && cible.getBoundingClientRect().top < 0) cible.scrollIntoView({ block: 'start' });
                }
            })
            .catch(function (e) {
                if (e && e.name === 'AbortError') return;
                if (moi !== numero) return;
                enCours = null;
                if (navigator.onLine === false && window.selflowToast) {
                    patienter(false);
                    window.selflowToast({ type: 'erreur', titre: 'Pas de connexion', message: 'Le tableau n’a pas pu être mis à jour. Vérifiez votre connexion, puis réessayez.', duree: 5000 });
                    return;
                }
                location.assign(u.href);
            });
    }
    window.selflowTableaux = { aller: aller, actif: actif };

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest ? e.target.closest('a[href]') : null;
        if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download')) return;
        var page = !!a.closest('[data-tableau] .pagination');
        if (!page && !a.hasAttribute('data-tableau-lien')) return;
        if (!actif() || !memePage(new URL(a.href, location.href))) return;
        e.preventDefault();
        aller(a.href, { historique: 'push', defiler: page });
    });

    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (e.defaultPrevented || !(f instanceof HTMLFormElement) || !actif() || !estFiltre(f)) return;
        var bouton = e.submitter;
        if (bouton && (bouton.hasAttribute('formaction') || bouton.hasAttribute('formtarget') || bouton.hasAttribute('formmethod'))) return;
        e.preventDefault();
        var u = new URL(f.getAttribute('action') || location.href, location.href);
        var p = new URLSearchParams();
        new FormData(f).forEach(function (v, k) { if (typeof v === 'string') p.append(k, v); });
        if (bouton && bouton.name) p.append(bouton.name, bouton.value);
        u.search = p.toString();
        u.hash = '';
        aller(u.href, { historique: 'push', saisie: f.dataset.champSaisi || null });
        delete f.dataset.champSaisi;
    });

    window.addEventListener('popstate', function () {
        if (sansAncre(location.href) === derniere) return;
        aller(location.href, { historique: null });
    });

    /*
     * Les filtres s'appliquent d'eux-mêmes (24/11/2026) : dans un formulaire de
     * recherche (méthode GET) de la page, taper filtre après une courte pause,
     * changer une liste ou une date filtre aussitôt. Les boutons « Filtrer »,
     * « Chercher » deviennent inutiles et sont retirés. Sur un écran sans zone
     * `data-tableau`, la page se recharge et la saisie garde le curseur. Un
     * formulaire marqué data-filtre-manuel garde son bouton.
     */
    var CLE = 'selflow_filtre_focus';
    function brancherLesFiltres() {
        document.querySelectorAll('.main-content form').forEach(function (f) {
            if ((f.getAttribute('method') || 'get').toLowerCase() !== 'get' || f.hasAttribute('data-filtre-manuel')) return;
            var champsTexte = f.querySelectorAll('input[type="search"], input[type="text"], input:not([type])');
            var listes = f.querySelectorAll('select, input[type="date"], input[type="month"]');
            if (!champsTexte.length && !listes.length) return;
            var minuterie = null;
            var envoyer = function (champ, tape) {
                clearTimeout(minuterie);
                if (actif() && estFiltre(f)) {
                    if (tape && champ) f.dataset.champSaisi = champ.name; else delete f.dataset.champSaisi;
                } else {
                    try { if (champ && champ.name) sessionStorage.setItem(CLE, JSON.stringify({ chemin: location.pathname, nom: champ.name, pos: (champ.value || '').length })); } catch (e) {}
                }
                if (typeof f.requestSubmit === 'function') f.requestSubmit(); else f.submit();
            };
            champsTexte.forEach(function (c) {
                if (!c.name || c.hasAttribute('data-filtre-manuel')) return;
                c.addEventListener('input', function () { clearTimeout(minuterie); minuterie = setTimeout(function () { envoyer(c, true); }, 450); });
                // Entrée n'attend pas, même dans un formulaire sans bouton.
                c.addEventListener('keydown', function (event) { if (event.key === 'Enter' && !event.isComposing) { event.preventDefault(); envoyer(c, true); } });
            });
            listes.forEach(function (c) { if (c.name && !c.hasAttribute('onchange')) c.addEventListener('change', function () { envoyer(c, false); }); });
            f.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(function (b) {
                var t = (b.textContent || b.value || '').trim().toLowerCase();
                var loupe = b.querySelector('.fa-magnifying-glass, .fa-search, .fa-filter');
                if (/^(filtrer|chercher|rechercher|appliquer|afficher)$/.test(t) || (!t && loupe)) b.style.display = 'none';
            });
        });
        try {
            var v = JSON.parse(sessionStorage.getItem(CLE) || 'null');
            sessionStorage.removeItem(CLE);
            if (v && v.chemin === location.pathname) {
                var champ = document.querySelector('.main-content form [name="' + v.nom + '"]');
                if (champ && champ.focus) { champ.focus(); try { champ.setSelectionRange(v.pos, v.pos); } catch (e) {} }
            }
        } catch (e) {}
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', brancherLesFiltres); else brancherLesFiltres();
})();
</script>
