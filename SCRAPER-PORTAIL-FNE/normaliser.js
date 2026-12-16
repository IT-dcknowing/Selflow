/**
 * La normalisation par le robot (30/11/2026, propriétaire).
 *
 *   node normaliser.js --reconnaissance <login> [motDePasse]   relève le formulaire, n'envoie rien
 *   node normaliser.js <login>                                 saisit les demandes déposées par Selflow
 *
 * Selflow dépose une demande par facture :
 *     <dossier d'import>/normalisations/demandes/<LOGIN>/<id>.json
 * dans les termes du formulaire « Générer la facture » du portail (type de
 * facture, mode de paiement, type de facturation, RNE, client, articles,
 * remise, taxes). Le robot la saisit, LIT LE TOTAL que le portail affiche et
 * s'arrête si celui-ci diffère de celui de Selflow : une pièce certifiée
 * différente de celle de Selflow est exactement ce que la règle FNE interdit.
 *
 * Deux modes, choisis par Selflow sur chaque demande :
 *   « sauvegarder » (par défaut) : bouton « Sauvegarder la facture », rien
 *                                  n'est certifié — pour vérifier sur le portail ;
 *   « generer »                   : bouton « Générer la facture », la DGI certifie.
 *
 * Le résultat part dans normalisations/resultats/<id>.json ; Selflow le lit
 * (`php artisan portail-fne:normaliser-robot`).
 *
 * Les champs sont trouvés par leur LIBELLÉ, pas par un sélecteur : le portail
 * peut changer son code sans changer ses libellés. Le mode reconnaissance
 * décrit ce que le portail affiche vraiment, pour ajuster si besoin.
 */

'use strict';

const path = require('path');
const fs = require('fs');

const {
  nomDeBase,
  dossierDepot,
  seConnecter,
  lireMagasin,
  motDePassePour,
  journaliser,
  lancerNavigateur,
} = require('./fne.js');

const dire = (niveau, message, details) => journaliser('normalisation', niveau, message, details);

const DOSSIER_ERREURS = path.join(__dirname, 'erreurs');
const DOSSIER_RECONNAISSANCE = path.join(__dirname, 'reconnaissance');
const TOLERANCE_F = 1;

const LIENS_FORMULAIRE = [
  'Générer une facture', 'Générer la facture', 'Nouvelle facture', 'Créer une facture', 'Ajouter une facture',
  'Facturer', 'Émettre une facture', 'Generer une facture', 'Nouvelle',
];
const CHEMINS_FORMULAIRE = ['/invoice-management/create', '/invoice-management/new', '/invoices/create', '/invoice/create', '/facturation'];

/* ------------------------------ Petits outils ----------------------------- */

function norm(t) {
  return String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[’ʼ`]/g, "'")
    .toLowerCase().replace(/[^a-z0-9%']+/g, ' ').trim();
}

function montant(texte) {
  const m = String(texte || '').replace(/ | /g, ' ').match(/-?\d[\d ]*(?:[.,]\d+)?/g);
  if (!m) return null;
  const brut = m[m.length - 1].replace(/ /g, '').replace(',', '.');
  const n = parseFloat(brut);
  return Number.isFinite(n) ? n : null;
}

function base() {
  return String(process.env.FNE_URL || '').replace(/\/(fr\/)?login\/?$/, '');
}

/** La langue du portail (`/fr`), que toutes ses pages portent : `/fr/dashboard`, `/fr/invoice-management`. */
function langue() {
  return /\/fr\/login\/?$/.test(String(process.env.FNE_URL || '')) ? '/fr' : '';
}

/** Les pages d'où partir à la recherche d'un bouton : la liste de la pièce, puis le tableau de bord. */
function pagesDeDepart(type) {
  const l = langue();
  return [base() + l + '/invoice-management?type=' + type, base() + l + '/dashboard', base() + '/'];
}

/* ------------------------------- Le formulaire ---------------------------- */

async function estLeFormulaire(page) {
  const texte = norm(await page.evaluate(() => document.body ? document.body.innerText : '').catch(() => ''));
  return texte.includes('type de facture') && (texte.includes('generer la facture') || texte.includes('ajouter un article'));
}

async function allerAuFormulaire(page) {
  const direct = process.env.FNE_URL_NOUVELLE_FACTURE;
  const essais = direct ? [direct] : [...new Set(CHEMINS_FORMULAIRE.flatMap(c => [base() + langue() + c, base() + c]))];
  for (const url of essais) {
    try {
      await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 45000 });
      await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
      if (await estLeFormulaire(page)) return url;
    } catch (_) { /* adresse suivante */ }
  }
  // Par le bouton : le portail met « Générer la facture » sur la page
  // « Reçus et factures émis » (reconnaissance du 02/12/2026), pas sur le
  // tableau de bord.
  for (const depart of pagesDeDepart('issued')) {
    await page.goto(depart, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => {});
    await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
    for (const libelle of LIENS_FORMULAIRE) {
      for (const role of ['button', 'link', 'menuitem']) {
        const cible = page.getByRole(role, { name: libelle, exact: false }).first();
        if ((await cible.count()) === 0) continue;
        await cible.click().catch(() => {});
        await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
        await page.waitForTimeout(800);
        if (await estLeFormulaire(page)) return `${depart} › ${libelle}`;
        await page.goto(depart, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => {});
      }
    }
  }
  throw new Error('Formulaire « Générer la facture » introuvable. Lancer "node normaliser.js --reconnaissance <login>", '
    + 'ou donner son adresse dans FNE_URL_NOUVELLE_FACTURE (.env du scraper).');
}

/**
 * Marque la n-ième commande associée à un libellé (label, aria-label ou
 * placeholder) et rend son sélecteur. Les articles répètent les mêmes
 * libellés : l'article n est la n-ième occurrence, dans l'ordre de la page.
 */
async function champ(page, libelle, rang = 0) {
  const marque = await page.evaluate(({ libelle, rang }) => {
    const n = t => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[’ʼ`]/g, "'")
      .toLowerCase().replace(/[^a-z0-9%']+/g, ' ').trim();
    const voulu = n(libelle);
    const controles = 'input:not([type=hidden]), select, textarea, [role=combobox], [role=checkbox], [role=switch]';
    const trouves = [];
    const ajouter = el => { if (el && !trouves.includes(el)) trouves.push(el); };

    for (const lbl of document.querySelectorAll('label, legend, [class*=label]')) {
      const t = n(lbl.innerText);
      if (!t || !(t === voulu || t.startsWith(voulu + ' ') || t.startsWith(voulu))) continue;
      if (lbl.control) { ajouter(lbl.control); continue; }
      const dedans = lbl.querySelector(controles);
      if (dedans) { ajouter(dedans); continue; }
      let noeud = lbl;
      for (let i = 0; i < 4 && noeud; i++) {
        noeud = noeud.parentElement;
        const c = noeud && noeud.querySelector(controles);
        if (c) { ajouter(c); break; }
      }
    }
    for (const el of document.querySelectorAll(controles)) {
      const t = n(el.getAttribute('aria-label') || el.getAttribute('placeholder') || el.getAttribute('name') || '');
      if (t && (t === voulu || t.startsWith(voulu))) ajouter(el);
    }
    trouves.sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING) ? -1 : 1);
    const el = trouves[rang];
    if (!el) return null;
    const id = 'robot-' + Math.random().toString(36).slice(2, 10);
    el.setAttribute('data-robot', id);
    return { selecteur: `[data-robot="${id}"]`, balise: el.tagName.toLowerCase(), type: (el.type || '').toLowerCase(), role: (el.getAttribute('role') || '').toLowerCase() };
  }, { libelle, rang });
  if (!marque) throw new Error(`Champ « ${libelle} »${rang ? ` (n° ${rang + 1})` : ''} introuvable sur le formulaire.`);
  return marque;
}

async function saisir(page, libelle, valeur, rang = 0) {
  if (valeur === null || valeur === undefined || valeur === '') return;
  const c = await champ(page, libelle, rang);
  const el = page.locator(c.selecteur);
  await el.fill(String(valeur));
  await el.dispatchEvent('change').catch(() => {});
  await el.blur().catch(() => {});
}

/** Choisit dans une liste l'option la plus proche du texte voulu (ou d'une de ses variantes). */
async function choisir(page, libelle, voulus, rang = 0) {
  const c = await champ(page, libelle, rang);
  const el = page.locator(c.selecteur);
  const cibles = (Array.isArray(voulus) ? voulus : [voulus]).map(norm);
  if (c.balise === 'select') {
    const options = await el.evaluate(s => [...s.options].map(o => ({ valeur: o.value, texte: o.textContent })));
    const choix = meilleure(options.map(o => ({ ...o, n: norm(o.texte) })), cibles);
    if (!choix) throw new Error(`« ${libelle} » : aucune option ne correspond à « ${voulus} » (options : ${options.map(o => o.texte.trim()).join(' / ')}).`);
    await el.selectOption(choix.valeur);
    return choix.texte.trim();
  }
  // Une liste maison : on l'ouvre et on clique l'option.
  await el.click();
  await page.waitForTimeout(300);
  const options = await page.evaluate(() => [...document.querySelectorAll('[role=option], li, .option, [class*=option]')]
    .filter(o => o.offsetParent !== null).map((o, i) => { o.setAttribute('data-robot-option', String(i)); return { i, texte: o.innerText }; }));
  const choix = meilleure(options.map(o => ({ ...o, n: norm(o.texte) })), cibles);
  if (!choix) throw new Error(`« ${libelle} » : aucune option ne correspond à « ${voulus} ».`);
  await page.locator(`[data-robot-option="${choix.i}"]`).click();
  return choix.texte.trim();
}

/**
 * La TVA de l'article. Sur le portail (reconnaissance du 02/12/2026), c'est
 * une liste « react-select » sans libellé attaché : à défaut du libellé, la
 * n-ième liste de ce genre est celle du n-ième article.
 */
async function choisirLaTaxe(page, voulus, rang) {
  for (const libelle of ["Taux d'imposition", 'Taxes', 'Taxe']) {
    try { return await choisir(page, libelle, voulus, rang); } catch (_) { /* libellé suivant */ }
  }
  const liste = page.locator('input[role=combobox]').nth(rang);
  if ((await liste.count()) === 0) throw new Error(`TVA de l'article ${rang + 1} : liste des taxes introuvable.`);
  await liste.click();
  await page.waitForTimeout(400);
  const cibles = voulus.map(norm);
  const options = await page.evaluate(() => {
    document.querySelectorAll('[data-robot-taxe]').forEach(o => o.removeAttribute('data-robot-taxe'));
    return 0;
  }).then(() => page.evaluate(() => [...document.querySelectorAll('[role=option], [class*=option]')]
    .filter(o => o.offsetParent !== null && o.innerText.trim() !== '')
    .map((o, i) => { o.setAttribute('data-robot-taxe', String(i)); return { i, texte: o.innerText }; })));
  const choix = meilleure(options.map(o => ({ ...o, n: norm(o.texte) })), cibles);
  if (!choix) throw new Error(`TVA de l'article ${rang + 1} : aucune option ne correspond à « ${voulus[0]} » (options : ${options.map(o => o.texte.trim()).join(' / ')}).`);
  await page.locator(`[data-robot-taxe="${choix.i}"]`).first().click();
  await page.keyboard.press('Escape').catch(() => {});
  return choix.texte.trim();
}

function meilleure(options, cibles) {
  let mieux = null; let score = 0;
  // La première cible (le code TVA, le libellé exact) passe avant les
  // suivantes (le taux, qu'une exonération légale et une conventionnelle
  // partagent : « 0 % »).
  for (const o of options) {
    cibles.forEach((c, rang) => {
      if (!c || !o.n) return;
      let s = 0;
      if (o.n === c) s = 100;
      else if (o.n.startsWith(c + ' ') || o.n.endsWith(' ' + c) || o.n.includes('(' + c + ')') || o.n.includes(' ' + c + ' ')) s = 60;
      else if (o.n.includes(c)) s = 20;
      s = s ? s * 10 - rang : 0;
      if (s > score) { score = s; mieux = o; }
    });
  }
  return mieux;
}

async function cocher(page, libelle, oui) {
  const c = await champ(page, libelle).catch(() => null);
  if (!c) { if (oui) throw new Error(`Case « ${libelle} » introuvable.`); return; }
  const el = page.locator(c.selecteur);
  const coche = c.balise === 'input' ? await el.isChecked() : (await el.getAttribute('aria-checked')) === 'true';
  if (coche !== !!oui) await el.click();
}

async function cliquerBouton(page, libelles) {
  for (const libelle of libelles) {
    const b = page.getByRole('button', { name: libelle, exact: false }).first();
    if ((await b.count()) > 0) { await b.click(); return libelle; }
  }
  throw new Error(`Bouton introuvable : ${libelles.join(' / ')}.`);
}

/** Le montant affiché à côté d'un libellé du résumé (« Total TTC », « Net à payer »…). */
async function lireTotal(page, libelle) {
  // Le montant suit son libellé, dans le même bloc ou dans un bloc voisin :
  // on remonte jusqu'à trois parents pour trouver le premier nombre qui suit
  // le libellé (02/12/2026 : « Total TTC » illisible sur le vrai portail).
  const texte = await page.evaluate((voulu) => {
    const n = t => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();
    const cible = n(voulu);
    const candidats = [...document.querySelectorAll('body *')]
      .filter(e => e.offsetParent !== null && e.children.length <= 3 && n(e.innerText).startsWith(cible));
    for (const e of candidats) {
      let noeud = e;
      for (let niveau = 0; niveau < 4 && noeud; niveau++, noeud = noeud.parentElement) {
        const t = n(noeud.innerText);
        const i = t.indexOf(cible);
        if (i < 0) continue;
        const suite = t.slice(i + cible.length);
        const m = suite.match(/^[^0-9a-z]*([0-9][0-9 .,]*)/);
        if (m) return m[1];
      }
    }
    return null;
  }, libelle);
  return texte ? montant(texte) : null;
}

/* ------------------------- Avoir client et bordereau ------------------------ */

const LIENS_BAPA = ["Bordereau d'achat", 'Bordereau d’achat', 'Nouveau bordereau', 'BAPA', "Bordereau d'achat de produits agricoles"];
const LIENS_AVOIR = ['Avoir', 'Créer un avoir', 'Faire un avoir', 'Générer un avoir', 'Generer un avoir', 'Remboursement'];

/** Le formulaire du bordereau d'achat : adresse donnée, ou par le menu. */
async function allerAuBordereau(page) {
  const direct = process.env.FNE_URL_NOUVEAU_BORDEREAU;
  if (direct) {
    await page.goto(direct, { waitUntil: 'domcontentloaded', timeout: 45000 });
    await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
    return direct;
  }
  // Le bordereau naît des pièces : la liste des factures émises (où le
  // portail met ses boutons de création), celle des reçues, puis le tableau
  // de bord.
  const departs = [...new Set([...pagesDeDepart('issued'), ...pagesDeDepart('received')])];
  for (const depart of departs) {
    await page.goto(depart, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => {});
    await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
    for (const libelle of LIENS_BAPA) {
      for (const role of ['button', 'link', 'menuitem', 'tab']) {
        const cible = page.getByRole(role, { name: libelle, exact: false }).first();
        if ((await cible.count()) === 0) continue;
        await cible.click().catch(() => {});
        await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
        await page.waitForTimeout(800);
        const texte = norm(await page.evaluate(() => document.body.innerText).catch(() => ''));
        if (texte.includes('ajouter un article') || texte.includes('designation')) return `${depart} › ${libelle}`;
        await page.goto(depart, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => {});
      }
    }
  }
  throw new Error('Formulaire du bordereau d\'achat introuvable. Lancer la reconnaissance, ou donner son adresse dans FNE_URL_NOUVEAU_BORDEREAU.');
}

/**
 * L'avoir client : sur le portail, il s'établit depuis la facture certifiée
 * qu'il corrige. Le robot la cherche dans les factures émises, ouvre l'avoir,
 * et met chaque quantité à rendre.
 */
async function allerALAvoir(page, referenceOrigine) {
  if (!referenceOrigine) throw new Error('Facture d\'origine inconnue : l\'avoir ne peut pas être établi.');
  const liste = process.env.FNE_URL_FACTURES_EMISES || (base() + langue() + '/invoice-management?type=issued');
  await page.goto(liste, { waitUntil: 'domcontentloaded', timeout: 45000 });
  await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
  const recherche = page.locator('input[type=search], input[placeholder*="echerch"], input[placeholder*="earch"]').first();
  if ((await recherche.count()) > 0) {
    await recherche.fill(referenceOrigine);
    await page.keyboard.press('Enter').catch(() => {});
    await page.waitForTimeout(1500);
  }
  const ligne = page.locator('tr, [role=row], li, .card').filter({ hasText: referenceOrigine }).first();
  if ((await ligne.count()) === 0) throw new Error(`Facture d'origine ${referenceOrigine} introuvable dans les factures émises du portail.`);
  for (const libelle of LIENS_AVOIR) {
    for (const cible of [ligne.getByRole('button', { name: libelle, exact: false }), ligne.getByRole('link', { name: libelle, exact: false })]) {
      if ((await cible.count()) > 0) {
        await cible.first().click();
        await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
        return libelle;
      }
    }
  }
  // Un menu d'actions (« ⋮ », « Actions ») sur la ligne.
  const menu = ligne.locator('button').last();
  if ((await menu.count()) > 0) {
    await menu.click().catch(() => {});
    await page.waitForTimeout(400);
    for (const libelle of LIENS_AVOIR) {
      const item = page.getByRole('menuitem', { name: libelle, exact: false }).or(page.getByText(libelle, { exact: false })).first();
      if ((await item.count()) > 0) { await item.click(); await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {}); return libelle; }
    }
  }
  throw new Error(`Bouton « Avoir » introuvable sur la facture ${referenceOrigine}. Lancer la reconnaissance.`);
}

async function saisirLAvoir(page, d) {
  // Les quantités à rendre, ligne à ligne, dans l'ordre de la facture.
  for (let i = 0; i < d.articles.length; i++) {
    await saisir(page, 'Quantité', d.articles[i].quantite, i).catch(async () => saisir(page, 'Quantité à rembourser', d.articles[i].quantite, i));
  }
  if (d.raison) {
    await saisir(page, 'Motif', d.raison).catch(() => saisir(page, 'Raison', d.raison).catch(() => {}));
  }
  await page.waitForTimeout(800);
}

/* --------------------------------- Saisie ---------------------------------- */

async function saisirLaFacture(page, d) {
  if (d.type_facture !== null) await choisir(page, 'Type de facture', d.type_facture || 'Vente');
  await choisir(page, 'Mode de paiement', d.mode_paiement);
  if (d.type_facturation) await choisir(page, 'Type de facturation', d.type_facturation);
  await cocher(page, 'RNE', d.rne);

  await saisir(page, 'Nom de la société', d.client.nom).catch(() => saisir(page, 'Nom du client', d.client.nom))
    .catch(() => saisir(page, 'Nom du producteur', d.client.nom)).catch(() => saisir(page, 'Nom du vendeur', d.client.nom));
  await saisir(page, 'Téléphone du client', d.client.telephone).catch(() => {});
  await saisir(page, 'Email du client', d.client.email).catch(() => {});
  if (d.client.ncc) await saisir(page, 'NCC', d.client.ncc).catch(() => {});
  await saisir(page, 'Autres Mentions', d.autres_mentions).catch(() => {});
  await saisir(page, 'Pied de page', d.pied_de_page).catch(() => {});

  if ((d.taxes_ttc || []).length || d.articles.some(a => (a.autres_taxes || []).length)) {
    throw new Error('Cette facture porte d\'autres taxes : leur saisie sur le portail n\'est pas encore reconnue. Normaliser à la main, ou envoyer la reconnaissance.');
  }

  for (let i = 0; i < d.articles.length; i++) {
    const a = d.articles[i];
    if (i > 0) {
      await cliquerBouton(page, ['Ajouter un article']);
      await page.waitForTimeout(400);
    }
    // Le portail nomme les champs de chaque article (`items.<n>.quantity`…,
    // reconnaissance du 02/12/2026) : le nom d'abord, le libellé à défaut.
    // La ligne ajoutée apparaît après le clic : on l'attend.
    await page.locator(`[name="items.${i}.quantity"]`).first().waitFor({ state: 'visible', timeout: 8000 }).catch(() => {});
    await saisirArticle(page, i, 'quantity', 'Quantité', a.quantite);
    await saisir(page, 'Référence', a.reference, i).catch(() => {});
    await saisirArticle(page, i, 'description', 'Désignation', a.designation);
    await saisirArticle(page, i, 'measurementUnit', 'Unité de mesure', a.unite).catch(() => {});
    await saisirArticle(page, i, 'amount', 'PU HT', a.pu_ht);
    await saisirArticle(page, i, 'discount', 'Remise', a.remise || 0).catch(() => {});
    await choisirLaTaxe(page, [a.code_tva, `${a.taux_tva}%`, `${a.taux_tva} %`], i);
  }

  if (d.remise) {
    // La remise globale : le dernier champ « Remise (%) », après ceux des articles.
    await saisir(page, 'Remise', d.remise, d.articles.length).catch(() => saisir(page, 'Remise (%)', d.remise, d.articles.length));
  }
  await page.waitForTimeout(800);
}

/** Un champ d'article : par son nom sur le portail (`items.<n>.<cle>`), sinon par son libellé. */
async function saisirArticle(page, rang, cle, libelle, valeur) {
  const parNom = page.locator(`[name="items.${rang}.${cle}"]`).first();
  if ((await parNom.count()) > 0) {
    await parNom.fill(String(valeur ?? ''));
    await parNom.dispatchEvent('change').catch(() => {});
    await parNom.blur().catch(() => {});
    return;
  }
  await saisir(page, libelle, valeur, rang);
}

/** Le portail affiche-t-il les mêmes totaux que Selflow ? */
async function comparerLesTotaux(page, d) {
  const lus = {
    total_ht: await lireTotal(page, 'Total HT après remise') ?? await lireTotal(page, 'Total HT'),
    total_tva: await lireTotal(page, 'Total TVA'),
    total_ttc: await lireTotal(page, 'Total TTC') ?? await lireTotal(page, 'Montant TTC') ?? await lireTotal(page, 'Total à payer'),
  };
  // TTC illisible mais HT et TVA lus : le TTC en découle.
  if (lus.total_ttc === null && lus.total_ht !== null && lus.total_tva !== null) lus.total_ttc = Math.round((lus.total_ht + lus.total_tva) * 100) / 100;
  const ecarts = {};
  const attendus = { total_ht: d.attendu.total_ht * (1 - (d.remise || 0) / 100), total_tva: d.attendu.total_tva, total_ttc: d.attendu.total_ttc };
  for (const cle of Object.keys(lus)) {
    if (lus[cle] === null) { ecarts[cle] = { portail: null, selflow: attendus[cle] }; continue; }
    if (Math.abs(lus[cle] - attendus[cle]) > TOLERANCE_F) ecarts[cle] = { portail: lus[cle], selflow: Math.round(attendus[cle] * 100) / 100 };
  }
  return { lus, ecarts };
}

function chercherReference(valeur, profondeur = 0) {
  if (profondeur > 6 || valeur === null || valeur === undefined) return null;
  if (typeof valeur === 'string') {
    const m = valeur.match(/\b\d{7}[A-Z]\d{11}\b/);
    return m ? m[0] : null;
  }
  if (typeof valeur === 'object') {
    for (const cle of ['reference', 'invoiceNumber', 'numero']) {
      if (typeof valeur[cle] === 'string' && /\d{7}[A-Z]\d{11}/.test(valeur[cle])) return valeur[cle].match(/\d{7}[A-Z]\d{11}/)[0];
    }
    for (const v of Object.values(valeur)) {
      const r = chercherReference(v, profondeur + 1);
      if (r) return r;
    }
  }
  return null;
}

async function traiterUneDemande(navigateur, login, motDePasse, d) {
  const contexte = await navigateur.newContext();
  const page = await contexte.newPage();
  page.on('dialog', boite => boite.accept().catch(() => {}));
  const reponses = [];
  page.on('response', async r => {
    try {
      if ((r.headers()['content-type'] || '').includes('json')) reponses.push(await r.json());
    } catch (_) { /* corps illisible */ }
  });

  const resultat = { demande_id: d.demande_id, vente_id: d.vente_id, achat_id: d.achat_id || null, document: d.document || 'facture', statut: 'echec', message: null, reference: null, ecarts: null, capture: null };
  try {
    await seConnecter(page, login, motDePasse);
    if (d.document === 'avoir') {
      await allerALAvoir(page, d.facture_origine);
      await saisirLAvoir(page, d);
    } else if (d.document === 'bapa') {
      await allerAuBordereau(page);
      await saisirLaFacture(page, { ...d, type_facture: null, type_facturation: null });
    } else {
      await allerAuFormulaire(page);
      await saisirLaFacture(page, d);
    }

    const { lus, ecarts } = await comparerLesTotaux(page, d);
    resultat.ecarts = Object.keys(ecarts).length ? ecarts : null;
    // Un total différent bloque toujours. Un total illisible ne bloque que la
    // certification : une facture sauvegardée n'engage rien et se vérifie
    // sur le portail.
    if (ecarts.total_ttc && (ecarts.total_ttc.portail !== null || d.mode === 'generer')) {
      throw new Error(`Le portail affiche un total TTC de ${ecarts.total_ttc.portail ?? 'illisible'} F, Selflow ${ecarts.total_ttc.selflow} F : rien n'est envoyé.`);
    }

    const avant = reponses.length;
    if (d.mode === 'generer') {
      await cliquerBouton(page, ['Générer la facture', 'Generer la facture', "Générer l'avoir", 'Générer le bordereau', 'Générer', 'Valider']);
    } else {
      await cliquerBouton(page, ['Sauvegarder la facture', "Sauvegarder l'avoir", 'Sauvegarder le bordereau', 'Sauvegarder', 'Enregistrer']);
    }
    // Une confirmation éventuelle (« Confirmer », « Oui »).
    await page.waitForTimeout(800);
    for (const libelle of ['Confirmer', 'Oui', 'Valider', 'OK']) {
      const b = page.getByRole('button', { name: libelle, exact: true }).first();
      if ((await b.count()) > 0 && await b.isVisible().catch(() => false)) { await b.click().catch(() => {}); break; }
    }
    await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
    await page.waitForTimeout(1500);

    const texte = await page.evaluate(() => document.body.innerText).catch(() => '');
    resultat.reference = chercherReference(reponses.slice(avant)) || chercherReference(texte);
    resultat.statut = d.mode === 'generer' ? 'generee' : 'sauvegardee';
    resultat.message = d.mode === 'generer'
      ? (resultat.reference ? `Certifiée : ${resultat.reference}.` : 'Validée sur le portail, mais aucune référence lue.')
      : (lus.total_ttc === null
        ? `Enregistrée sur la FNE, mais le total n'a pas pu être relu : vérifiez-la sur le portail avant de la générer. Rien n'est certifié.`
        : `Enregistrée sur la FNE (total TTC lu : ${lus.total_ttc} F). Rien n'est certifié.`);
  } catch (erreur) {
    resultat.message = erreur.message;
    try {
      if (!fs.existsSync(DOSSIER_ERREURS)) fs.mkdirSync(DOSSIER_ERREURS, { recursive: true });
      resultat.capture = path.join(DOSSIER_ERREURS, `normalisation_${nomDeBase(login)}_${d.demande_id}.png`);
      await page.screenshot({ path: resultat.capture, fullPage: true });
    } catch (_) {
      resultat.capture = null;
    }
  } finally {
    await contexte.close();
  }
  return resultat;
}

/* ------------------------------ Reconnaissance ----------------------------- */

async function reconnaitre(navigateur, login, motDePasse) {
  const contexte = await navigateur.newContext();
  const page = await contexte.newPage();
  try {
    await seConnecter(page, login, motDePasse);
    const ou = await allerAuFormulaire(page).catch(e => `introuvable : ${e.message}`);
    const formulaire = await page.evaluate(() => {
      const t = e => (e ? e.innerText || e.textContent || '' : '').replace(/\s+/g, ' ').trim();
      const champs = [...document.querySelectorAll('input:not([type=hidden]), select, textarea, [role=combobox], [role=checkbox], [role=switch]')].map(el => {
        let lbl = el.id ? document.querySelector(`label[for="${CSS.escape(el.id)}"]`) : null;
        lbl = lbl || el.closest('label');
        let noeud = el; let proche = '';
        for (let i = 0; i < 4 && noeud && !proche; i++) { noeud = noeud.parentElement; const l = noeud && noeud.querySelector('label, [class*=label]'); proche = l ? t(l) : ''; }
        return {
          balise: el.tagName.toLowerCase(), type: el.type || null, role: el.getAttribute('role'), name: el.getAttribute('name'), id: el.id || null,
          libelle: t(lbl) || proche || el.getAttribute('aria-label') || el.getAttribute('placeholder'),
          options: el.tagName === 'SELECT' ? [...el.options].map(o => t(o)) : undefined,
        };
      });
      const boutons = [...document.querySelectorAll('button, [role=button], a.btn')].map(t).filter(x => x && x.length < 60);
      // Les lignes de totaux, pour régler la relecture (02/12/2026).
      const totaux = (document.body.innerText || '').split('\n').map(l => l.trim()).filter(l => /total|ttc|tva|remise|timbre/i.test(l) && l.length < 80);
      return { url: location.href, titre: document.title, champs, boutons, totaux };
    });
    if (!fs.existsSync(DOSSIER_RECONNAISSANCE)) fs.mkdirSync(DOSSIER_RECONNAISSANCE, { recursive: true });
    const chemin = path.join(DOSSIER_RECONNAISSANCE, `normalisation_${nomDeBase(login)}.json`);
    await page.screenshot({ path: chemin.replace(/\.json$/, '.png'), fullPage: true }).catch(() => {});

    // Le bordereau d'achat et la liste des factures émises (pour l'avoir).
    const autres = {};
    for (const [nom, aller] of [['bordereau', () => allerAuBordereau(page)], ['factures_emises', async () => { await page.goto(process.env.FNE_URL_FACTURES_EMISES || (base() + langue() + '/invoice-management?type=issued'), { waitUntil: 'domcontentloaded', timeout: 45000 }); return page.url(); }], ['factures_recues', async () => { await page.goto(base() + langue() + '/invoice-management?type=received', { waitUntil: 'domcontentloaded', timeout: 45000 }); return page.url(); }]]) {
      try {
        const trouve = await aller();
        await page.waitForTimeout(1200);
        autres[nom] = { trouve_par: trouve, url: page.url(), boutons: await page.evaluate(() => [...document.querySelectorAll('button, [role=button], a')].map(e => (e.innerText || '').replace(/\s+/g, ' ').trim()).filter(t => t && t.length < 60)) };
        await page.screenshot({ path: chemin.replace(/\.json$/, `_${nom}.png`), fullPage: true }).catch(() => {});
      } catch (e) {
        autres[nom] = { erreur: e.message };
      }
    }
    fs.writeFileSync(chemin, JSON.stringify({ trouve_par: ou, ...formulaire, autres_pages: autres }, null, 2), 'utf-8');
    dire('INFO', `   Formulaire relevé : ${chemin} (${formulaire.champs.length} champ(s), rien n'a été envoyé).`);
  } finally {
    await contexte.close();
  }
}

/* -------------------------------- Le passage ------------------------------- */

async function passage() {
  if (!process.env.FNE_URL) throw new Error('FNE_URL manquant dans le .env du scraper.');
  const args = process.argv.slice(2).filter(a => !a.startsWith('--status-file='));
  const reconnaissance = args.includes('--reconnaissance');
  const positions = args.filter(a => !a.startsWith('--'));
  const login = String(positions[0] || '').toUpperCase();
  if (!login) throw new Error('Login (NCC) manquant.');
  const motDePasse = positions[1] || motDePassePour(login, lireMagasin());

  // La file du portail visé (02/12/2026) : `<NCC>` pour la production,
  // `<NCC>_TEST` pour le test — Selflow la désigne par FNE_DOSSIER_DEMANDES.
  const file = String(process.env.FNE_DOSSIER_DEMANDES || login).replace(/[^0-9A-Za-z_]/g, '');
  const dossierDemandes = path.join(dossierDepot(), 'normalisations', 'demandes', file || login);
  const dossierResultats = path.join(dossierDepot(), 'normalisations', 'resultats');
  const fichiers = reconnaissance ? [] : (fs.existsSync(dossierDemandes) ? fs.readdirSync(dossierDemandes).filter(f => f.endsWith('.json')).sort() : []);
  // Une erreur avant ou pendant le passage (navigateur, connexion) laissait
  // les pièces « En attente du robot » sans fin (02/12/2026) : chacune
  // reçoit désormais un résultat d'échec qui dit pourquoi.
  const echouerLeReste = (raison) => {
    try {
      fs.mkdirSync(dossierResultats, { recursive: true });
      fs.mkdirSync(path.join(dossierDemandes, 'traitees'), { recursive: true });
      for (const fichier of fs.readdirSync(dossierDemandes).filter(f => f.endsWith('.json'))) {
        let d = {};
        try { d = JSON.parse(fs.readFileSync(path.join(dossierDemandes, fichier), 'utf-8')); } catch (_) { /* illisible */ }
        fs.renameSync(path.join(dossierDemandes, fichier), path.join(dossierDemandes, 'traitees', fichier));
        const id = d.demande_id || fichier.replace(/\.json$/, '');
        fs.writeFileSync(path.join(dossierResultats, `${id}.json`), JSON.stringify({
          demande_id: id, vente_id: d.vente_id || null, achat_id: d.achat_id || null, document: d.document || 'facture',
          statut: 'echec', message: `Robot arrêté : ${raison}`, reference: null, ecarts: null, capture: null,
        }, null, 2), 'utf-8');
      }
    } catch (e) { dire('ERREUR', `résultats d'échec non écrits : ${e.message}`); }
  };

  if (!reconnaissance && !fichiers.length) { dire('INFO', `${login} : aucune facture à normaliser.`); return; }
  if (!motDePasse) {
    const raison = `aucun mot de passe pour ${login} dans identifiants.json`;
    if (!reconnaissance) echouerLeReste(raison);
    throw new Error(raison);
  }

  let navigateur;
  try {
    navigateur = await lancerNavigateur('normalisation', {
      headless: process.env.FNE_HEADLESS !== 'false',
      args: ['--no-sandbox', '--single-process', '--no-zygote'],
    });
  } catch (e) {
    if (!reconnaissance) echouerLeReste(`le navigateur n'a pas démarré (${e.message})`);
    throw e;
  }
  try {
    if (reconnaissance) { await reconnaitre(navigateur, login, motDePasse); return; }
    fs.mkdirSync(dossierResultats, { recursive: true });
    fs.mkdirSync(path.join(dossierDemandes, 'traitees'), { recursive: true });
    for (const fichier of fichiers) {
      const chemin = path.join(dossierDemandes, fichier);
      let demande;
      try { demande = JSON.parse(fs.readFileSync(chemin, 'utf-8')); } catch (e) { dire('ERREUR', `${fichier} illisible : ${e.message}`); continue; }
      // Retirée de la file AVANT l'envoi : une demande ne part jamais deux fois.
      fs.renameSync(chemin, path.join(dossierDemandes, 'traitees', fichier));
      dire('INFO', `-- ${login} : facture ${demande.numero_selflow} (${demande.mode}) --`);
      // Cinq minutes au plus par pièce : au-delà, le portail ne répond plus.
      const delai = Number(process.env.FNE_DELAI_PIECE_MS || 300000);
      const resultat = await Promise.race([
        traiterUneDemande(navigateur, login, motDePasse, demande),
        new Promise(r => setTimeout(() => r({
          demande_id: demande.demande_id, vente_id: demande.vente_id, achat_id: demande.achat_id || null, document: demande.document || 'facture',
          statut: 'echec', message: `Le portail n'a pas répondu en ${Math.round(delai / 60000)} min : rien n'est confirmé. Vérifiez sur le portail avant de relancer.`,
          reference: null, ecarts: null, capture: null, expire: true,
        }), delai)),
      ]);
      fs.writeFileSync(path.join(dossierResultats, `${demande.demande_id}.json`), JSON.stringify(resultat, null, 2), 'utf-8');
      dire(resultat.statut === 'echec' ? 'ERREUR' : 'INFO', `   ${resultat.statut} : ${resultat.message}`);
      // La saisie expirée tourne peut-être encore : on arrête tout plutôt que
      // d'enchaîner une autre pièce dans le même navigateur.
      if (resultat.expire) { echouerLeReste(`la pièce ${demande.numero_selflow} n'a pas abouti à temps ; relancez`); break; }
    }
  } catch (e) {
    if (!reconnaissance) echouerLeReste(e.message);
    throw e;
  } finally {
    await navigateur.close().catch(() => {});
  }
}

if (require.main === module) {
  passage().catch(erreur => { dire('ERREUR', erreur.message); process.exitCode = 1; });
}

module.exports = { norm, montant, meilleure, chercherReference, saisirLaFacture, comparerLesTotaux, cliquerBouton, allerAuFormulaire, choisirLaTaxe };
