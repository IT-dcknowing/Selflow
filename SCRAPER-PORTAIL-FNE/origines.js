/**
 * Les factures d'origine des avoirs, cherchees sur le portail FNE (16/12/2026).
 *
 *   node origines.js 2197588Q --depuis=2025-01-01 --jusqua=2026-12-16 \
 *        --emises=REF1,REF2 --recues=REF3 [--status-file=...]
 *
 * ## Pourquoi
 *
 * Un avoir s'ecrit sur sa facture d'origine. Le releve des ventes et des
 * achats ne remonte que l'annee en cours : l'avoir de 2026 d'une facture de
 * 2025 ne la trouvait pas. Selflow donne ici les seuls numeros qui manquent ;
 * le script parcourt le portail sur les annees anterieures (jamais l'annee en
 * cours, qui arrive par le releve) et ne garde qu'eux. Il s'arrete des qu'il
 * les a tous. Selflow les garde pour la reference seule : ni vente, ni achat,
 * ni ecriture.
 *
 * ## Le contrat de depot
 *
 *     storage/app/portail-fne/origines/<login>_<AAAAMMJJ>.json
 *
 *     {
 *       login, periode: { du, au },
 *       references_demandees: { issued: [...], received: [...] },
 *       factures: [ { ...piece du portail, listing_source } ]
 *     }
 *
 * `references_demandees` est la reponse : un numero demande et absent de
 * `factures` n'est pas sur le portail, et l'avoir s'integre seul.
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
const { allerAuxFacturesEmises, capterLAutorisation } = require('./ventes.js');

const dire = (niveau, message, details) => journaliser('origines', niveau, message, details);

const PAGES_MAX = 300;
const PAR_PAGE = 100;
const CHEMIN_API = '/ws/invoices';

function option(nom) {
  const donnee = process.argv.slice(2).find(a => a.startsWith(`--${nom}=`));
  return donnee ? donnee.slice(nom.length + 3) : null;
}

function date(nom, defaut) {
  const valeur = option(nom) || defaut;
  if (!/^\d{4}-\d{2}-\d{2}$/.test(valeur)) {
    throw new Error(`--${nom} attend une date AAAA-MM-JJ, recu "${valeur}".`);
  }
  return valeur;
}

function references(nom) {
  return [...new Set(String(option(nom) || '').split(',').map(r => r.trim()).filter(Boolean))];
}

function aujourdHui() {
  const d = new Date();
  const pad = n => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

/** Parcourt un listing du portail et ne garde que les numeros voulus. */
async function chercher(page, autorisation, listing, voulues, depuis, jusquA) {
  const base = String(process.env.FNE_URL || '').replace(/\/fr\/login\/?$/, '').replace(/\/$/, '');
  const restantes = new Set(voulues);
  const trouvees = [];
  let total = null;

  for (let numero = 1; numero <= PAGES_MAX && restantes.size > 0; numero++) {
    const url = `${base}${CHEMIN_API}?page=${numero}&perPage=${PAR_PAGE}`
      + `&fromDate=${depuis}&toDate=${jusquA}&sortBy=-date&listing=${listing}&complete=true`;
    const reponse = await page.request.get(url, {
      timeout: 60000,
      headers: autorisation.valeur ? { Authorization: autorisation.valeur } : {},
    });
    if (!reponse.ok()) {
      throw new Error(`L'API des factures a repondu ${reponse.status()} (${listing}, page ${numero}).`);
    }
    const corps = await reponse.json();
    if (!corps || !Array.isArray(corps.data)) {
      throw new Error("L'API des factures ne rend plus { data: [...] }. Rien n'est depose.");
    }
    if (total === null) total = Number(corps.total ?? corps.data.length);

    for (const f of corps.data) {
      const reference = String(f?.reference || '').trim();
      if (f && f.subtype === 'normal' && restantes.has(reference)) {
        trouvees.push({ ...f, listing_source: listing });
        restantes.delete(reference);
      }
    }
    if (corps.data.length === 0 || numero * PAR_PAGE >= total) break;
  }

  dire('INFO', `   ${listing} : ${trouvees.length}/${voulues.length} facture(s) d'origine trouvee(s)`);
  return trouvees;
}

async function passage() {
  if (!process.env.FNE_URL) throw new Error('FNE_URL manquant dans le .env du scraper.');

  const login = process.argv.slice(2).find(a => !a.startsWith('--'));
  if (!login) throw new Error('Login manquant : node origines.js <login> --emises=... --recues=...');

  const demandees = { issued: references('emises'), received: references('recues') };
  if (!demandees.issued.length && !demandees.received.length) {
    dire('INFO', 'Aucune facture d\'origine a chercher.');
    return;
  }
  const depuis = date('depuis', '2025-01-01');
  const jusquA = date('jusqua', aujourdHui());

  const motDePasse = motDePassePour(login, lireMagasin());
  if (!motDePasse) throw new Error(`Aucun mot de passe pour "${login}" dans identifiants.json.`);

  const navigateur = await lancerNavigateur('origines', {
    headless: process.env.FNE_HEADLESS !== 'false',
    args: ['--no-sandbox', '--single-process', '--no-zygote'],
  });
  try {
    const contexte = await navigateur.newContext();
    const page = await contexte.newPage();
    const autorisation = capterLAutorisation(page);
    try {
      dire('INFO', `-- ${login} : ${demandees.issued.length} emise(s), ${demandees.received.length} recue(s), ${depuis} -> ${jusquA}`);
      await seConnecter(page, login, motDePasse);
      await allerAuxFacturesEmises(page);

      const factures = [];
      for (const listing of ['issued', 'received']) {
        if (demandees[listing].length) {
          factures.push(...await chercher(page, autorisation, listing, demandees[listing], depuis, jusquA));
        }
      }

      const dossier = path.join(dossierDepot(), 'origines');
      if (!fs.existsSync(dossier)) fs.mkdirSync(dossier, { recursive: true });
      const chemin = path.join(dossier, `${nomDeBase(login)}.json`);
      fs.writeFileSync(chemin, JSON.stringify({
        login,
        source: `${CHEMIN_API}?subtype=normal (factures d'origine des avoirs)`,
        periode: { du: depuis, au: jusquA },
        references_demandees: demandees,
        factures,
      }, null, 2), 'utf-8');
      dire('INFO', `   ${factures.length} facture(s) d'origine -> ${path.basename(chemin)}`);
    } finally {
      await contexte.close();
    }
  } finally {
    await navigateur.close();
  }
}

function ecrireEtatProcessus() {
  const opt = process.argv.find(a => a.startsWith('--status-file='));
  if (!opt) return;
  try {
    fs.writeFileSync(opt.slice('--status-file='.length), JSON.stringify({
      exit_code: Number(process.exitCode || 0),
      termine_at: new Date().toISOString(),
    }), 'utf-8');
  } catch (erreur) {
    dire('ERREUR', `Impossible d'ecrire le marqueur de fin : ${erreur.message}`);
  }
}

if (require.main === module) {
  passage()
    .catch(erreur => {
      dire('ERREUR', erreur.message);
      process.exitCode = 1;
    })
    .finally(ecrireEtatProcessus);
}

module.exports = { chercher };
