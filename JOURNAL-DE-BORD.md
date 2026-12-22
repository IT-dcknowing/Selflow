# Selflow — journal de bord

**Ce fichier est la mémoire du projet.** Une session d'assistant qui démarre à
froid n'a pas l'historique de nos conversations : elle a ce dépôt, `CLAUDE.md`,
et ce fichier. Tout ce qui a été décidé, tout ce qui a été écarté et pourquoi,
tout ce qui reste à faire doit donc figurer ici — et y être tenu à jour à chaque
lot terminé.

Dernière mise à jour : 17 décembre 2026 — contrôle avant la présentation (voir « Contrôle du 17 décembre 2026 » en fin de section 5) : cinq branches ramenées dans `main`. **Au déploiement : `php artisan migrate --force`** (migration `2026_12_17_000001_le_jeton_api_expire`). Avant : 16 décembre 2026 — `application-sur-mesure` (lots 150 à
218 et retour du 15/12 au soir) ramenée dans `main` ; désormais une branche par
groupe de travaux, partie de `main`. Avant : 23 novembre 2026 — lots 138 à 141 (factures du
portail intégrées en ventes, trois passages par jour, test/production) ; lots 138 et 139 : relevé des
ventes FNE (Node 22, verrou rendu, un seul Chromium à la fois, message
d'assistance à l'écran) ; tableau de bord du Hub repris du serveur ; et sur `main`, 10 décembre 2026 — numérotation des produits par point de
vente (`stocks.numero_produit` démarrant à 1 par site tout en gardant la
référence continue d'entreprise sur `produits.reference`, migration
`2026_12_10_000001_numero_produit_par_point_de_vente`) ; commande
`selflow:rereferencer-produits` (constat par entreprise ou sur toutes les
entreprises, puis `--appliquer`) pour les articles disparus d'un point de vente
(ex. entreprise 28 GLOIRE DISTRIBUSTION SARL 2 / MBATTO), et initialisation
des fiches de stock alignée aussi sur la création API de point de vente ;
avant : tableau de bord général : le filtre
de point de vente mémorisé (localStorage) est désormais appliqué par le serveur
(la liste affichait un site alors que les chiffres portaient sur tous), le
tableau « Points de vente » et les alertes de stock suivent le site choisi. Avant : 26 octobre 2026 — lot 134 (URGENT) : plus de
factures en double (double envoi, numérotation) ; `selflow:doublons-factures`
pour recenser l'existant. Lot 133 : exports de l'inventaire
mis en forme, filigrane SELFLOW sur le PDF et l'Excel. Lots 128 à 132 : configuration des
comptes en un tableau (proposé / personnalisé, variation de stock), solde du
client sur la facture, annulation des devis, commandes et commandes d'achat,
ruptures masquées à la vente, export de l'inventaire en PDF et Excel. Avant :
lot 127 (test des nouvelles fonctionnalités), lots 124 à 126 (abonnement en
attente, panne 1054, auteur des pannes), lots 116 à 123 (points de vente).
Plan : `PLAN-RETOURS-PRODUCTION-14-10-2026.md`. **Au déploiement : `php artisan
migrate --force`** (migrations `2026_10_26_000001` à `000004`).

---

## 1. Les deux applications

| | Rôle | Dépôt |
|---|---|---|
| **Selflow** | Gestion commerciale : ventes, achats, stocks, points de vente, certification FNE auprès de la DGI. Produit les écritures comptables. | `meledjeabrahamagnimel-lgtm/Selflow` |
| **Comptaflow** | Application comptable complète : balance, grand livre, états SYSCOHADA, analytique. Reçoit les écritures de Selflow. | `guysergekouassi/COMPTAFLOW` |

Selflow écrit, Comptaflow exploite. Un client sans abonnement Comptaflow dispose
malgré tout d’une balance de contrôle dans Selflow — faite au lot 4.5.

---

## 2. La règle d'or : la conformité FNE est gelée

Voir `CLAUDE.md`, qui fait foi. En résumé : ne plus toucher aux payloads, aux
champs `fne_*`, au barème du timbre, au code QR, aux blocs de certification des
documents imprimés ni à `FnePayloadTest`. Trois exceptions seulement — nouvelle
version du référentiel DGI, rejet prouvé par le journal, demande explicite du
propriétaire.

Seul point de contact autorisé : l'écriture comptable du BAPA, en lecture seule
de ce que la plateforme a déjà retourné.

### La seule modification autorisée à ce jour — quantités décimales

**Exception 3 : demande explicite du propriétaire, le 8 août 2026**, après
vérification du référentiel technique.

`FneService` transmettait les quantités par `intval($detail->quantite)`, à six
endroits. Depuis le lot 3.1 les lignes portent des décimales : une vente de
12,5 kg de cacao partait certifiée pour **12 kg**, et la pièce certifiée
divergeait de la pièce établie dans Selflow, sans que rien ne le signale.

`CONFIGURATION FNE/Procedure_technique_integration_API.txt` est formel — le
champ est un **`number`**, dans les trois tableaux de champs :

| Endpoint | Ligne | Déclaration |
|---|---|---|
| Certification de facture | 272 | `quantity \| number \| Quantité \| O` |
| Reçu normalisé | 508 | `quantity \| number \| Quantité \| O` |
| Avoir / remboursement | 684 | `quantity \| number \| La quantité de l'article à retourner \| Y` |

Un `number` JSON n'est pas un entier. `FneService::quantiteFne()` arrondit
désormais au millième — la précision de la colonne `decimal(15,3)`, car
transmettre plus de décimales que la base n'en garde rendrait la pièce certifiée
irreproductible depuis nos données.

**La forme sur le fil ne change pas pour ce qui passait déjà** : `json_encode`
écrit `30` et non `30.0` pour un flottant sans partie décimale. Les pièces déjà
certifiées partent à l'identique ; seul ce qui était tronqué change.

Trois tests le verrouillent dans `FnePayloadTest` — une quantité fractionnée,
une quantité entière (dont la forme ne doit pas bouger), et l'alignement sur les
trois décimales.

---

## 3. Décisions arrêtées

Elles ne se rediscutent pas sans raison neuve.

| Sujet | Décision |
|---|---|
| Inventaire | **Permanent**, valorisé au **CUMP** (Coût Unitaire Moyen Pondéré) |
| Sortie de stock | **À la livraison**. La vente au comptant émet une livraison implicite immédiate |
| Données existantes | **Supprimées** — le développement repart de zéro, aucune donnée réelle |
| Numérotation des comptes | **Six chiffres** pour toute la partie locale (`7011` → `701100`) |
| Rôle du superadmin | **Active tout par défaut**, quel que soit l'abonnement. L'utilisateur choisit ensuite ce qu'il veut voir |
| Comptes, produits, journaux | **Livrés par défaut** avec l'application, indépendamment de Comptaflow, tous archivables |
| Journaux de trésorerie | Nommés librement : MTN, Orange, Caisse, ou le nom de la banque |
| Identifiants dans l'URL | **Masqués** par un identifiant public opaque — après les contrôles d'appartenance, jamais avant |
| États comptables | Comptaflow. Selflow garde une balance de contrôle |
| Souscription | Parcours qui se déplie étape par étape, **sans intervention du superadmin** |
| Choix hors référentiel | Un champ **« Autre »** à saisie libre partout où l'utilisateur choisit dans une liste fermée |
| Sigle CUMP | Toujours écrit **CUMP (Coût Unitaire Moyen Pondéré)**, définition entre parenthèses, à chaque occurrence — code, commentaires, journal, échanges |
| Secrets | Aucun mot de passe ni clé dans le code versionné. Ils viennent de l'environnement, ou sont tirés au hasard et affichés une seule fois |
| Impression du reçu | **Par le navigateur** (`window.print()`, format 80 mm) pendant les tests, boîte de dialogue comprise, pour voir le rendu. **À retirer sur ordre du propriétaire**, pas avant |
| TERNE | **Pas de terminal fiscal.** Selflow passe par l'API de la DGI, qui renvoie les trois éléments du sticker. L'imprimante de caisse est un périphérique ordinaire |
| Achats et DGI | **Le BAPA est le seul achat transmis à la plateforme**, et il ne collecte aucune TVA — ce que le payload d'achat traduit déjà, et qui reste **gelé**. Les autres achats ne sont enregistrés **que pour la comptabilité** : c'est la finalité visée, et elle confirme le sens du lot 11.3 — 24/08/2026, propriétaire du projet |
| Factures d'achat reçues de la DGI | **Elles passent en écriture**, avec les comptes paramétrés — c'est la priorité, la plupart des factures fournisseur arrivent par la DGI. Une seule écriture par pièce : rattachée à un achat, c'est l'achat qui porte ; le BAPA ramené par le relevé est ignoré ; les achats saisis passent aussi, et l'écran prévient qu'une facture normalisée ne se saisit pas — 06/10/2026, propriétaire du projet |
| Taxes supportées à l'achat | **La colonne est retirée**, pas ouverte. À l'achat, une taxe supportée est une charge dont le compte dépend de sa nature ; le deviner reviendrait à en choisir un au hasard — 24/08/2026, propriétaire du projet |
| Libellés d'écriture | **Paramétrables par entreprise**, deux gabarits par type d'opération. Les défauts reproduisent l'ancien texte au caractère près, et **les écritures passées ne sont jamais réécrites** — 24/08/2026 |
| Ventilation analytique | **Un seul axe : le point de vente**, celui que l'application renseigne réellement. Aucune clé de répartition : une charge de siège reste au site où elle a été saisie, et l'écran le dit — 24/08/2026 |
| Secteur d'activité | **Ne se saisit plus à la main.** Il se déduit du parcours de configuration — domaine à l'étape 1, réaligné sur les métiers souscrits à l'étape 4. Deux écrans posaient la même question sans se parler — 24/08/2026, propriétaire du projet |
| Configuration acquise | **Additive.** Ajouter un domaine, un métier ou un rayon est toujours possible ; ce qui est souscrit ne se retire pas. **Un module qui porte des données ne se referme plus** — le fermer ne supprimerait rien mais ferait disparaître les écrans où ces données se lisent. Le verrou ne s'applique qu'à ce qui est vérifiable par un comptage — 24/08/2026, propriétaire du projet |
| Photos d'articles | Servies par le lien `public/storage` quand il existe, **par une route de l'application sinon**. Sans ce repli, une installation où `php artisan storage:link` n'a pas été lancé rendait des adresses en 404 (Not Found — introuvable) que seul le fond de carte laissait voir — 24/08/2026 |
| Article archivé | **Il disparaît des écrans de saisie** : vente, achat, production, consignation, alertes de rupture, ouverture d'un point de vente. Il **reste** visible au stock tant qu'il porte une quantité : la marchandise est là, et les écritures la portent — 25/08/2026, propriétaire du projet |
| Formulaire d'inscription | **L'étape 1 ne demande que le nom de l'entreprise.** Trois étapes, dont la dernière est facultative ; l'adresse électronique, qui est l'identifiant de connexion, est demandée avec le responsable. La forme juridique et le domaine d'activité se renseignent depuis l'application — 25/08/2026, propriétaire du projet |
| Illustration d'article | **Vingt-deux dessins au trait tenus dans le dépôt**, choisis d'après le nom de l'article. Ce ne sont pas des photos et cela ne prétend pas l'être : aller chercher une image du commerce montrerait une marchandise que l'entreprise ne vend pas. La vraie photo passe toujours devant — 25/08/2026 |
| Clé de liaison Comptaflow | **Délivrée, jamais saisie.** L'entreprise demande, le superadministrateur valide, **Comptaflow génère la clé** et la renvoie. Elle est chiffrée en base, retirée de `$fillable`, et n'apparaît jamais entière à l'écran. C'est elle — et non le secret partagé, qui ne dit pas qui appelle — qui authentifie chaque déversement — 26/08/2026, propriétaire du projet |
| Accès Selflow et Comptaflow | **Un seul compte pour les deux** : même adresse, même mot de passe, dans les deux sens. Ce qui voyage est l'**empreinte** `bcrypt`, jamais le mot de passe — personne ne le lit, et le superadministrateur n'en choisit aucun. **Pas de lien d'activation** dans le cas normal : il ferait choisir un second mot de passe à qui n'a rien demandé. Il reste le repli quand l'empreinte manque — 26/08/2026, propriétaire du projet |
| Avis d'ouverture d'un dossier | **Un courriel prévient le titulaire**, avec en-tête, corps et pied. Un compte ne s'ouvre pas au nom de quelqu'un sans qu'il l'apprenne. Il ne porte **ni mot de passe ni clé de liaison** : on dit lequel est le mot de passe, jamais quel il est — 26/08/2026, propriétaire du projet |
| Divergence des deux mots de passe | **Acceptée et dite**, plutôt que corrigée. Le courriel écrit « au jour de l'ouverture » : changer son mot de passe Selflow ne change pas celui de Comptaflow, et promettre « c'est le même » deviendrait faux sans que rien ne le signale. La propagation par la passerelle reste possible, elle n'est pas retenue — 26/08/2026, propriétaire du projet |
| Point de vente | **Il ne se crée jamais tout seul, et il en faut au moins un.** Son nom part tel quel à la DGI, qui refuse la pièce s'il ne correspond à aucun site déclaré sur l'espace FNE : en inventer un décidait à la place de l'entreprise du nom sous lequel ses factures seraient certifiées. Il figure désormais parmi les éléments réclamés avant toute vente — 26/08/2026, propriétaire du projet |
| Point de vente actif | **Retenu au-delà de la session**, sur une colonne à part de l'affectation du caissier. Il mourait avec la déconnexion, et un responsable de trois magasins repartait chaque matin sur le premier venu — 26/08/2026, propriétaire du projet |
| Durée de vie d'une clé de liaison | **Trente jours.** Rotation à la main par le superadministrateur, et automatique le 1ᵉʳ de chaque mois. Rien n'est écrit tant que la nouvelle clé n'est pas en main, et Comptaflow tient une période de grâce pour les requêtes déjà parties — 26/08/2026, propriétaire du projet |
| Adresse publique de Comptaflow | **`https://comptaflow.dc-knowing.com/`**, réglable par `COMPTAFLOW_APP_URL`. En `https` et non `http` : l'adresse part dans un courriel, vers une page où l'utilisateur saisira son mot de passe — 26/08/2026, propriétaire du projet |
| Plan comptable par défaut | **Le plan de l'acte uniforme en entier**, et non les 41 comptes usuels. Un compte manquant se créait à la main, son numéro deviné, et l'imputation fausse traversait la balance, le grand livre et la liasse. Deux boutons rejouent la dotation à tout moment — 26/08/2026, propriétaire du projet |
| Compte d'un journal | **Seuls les journaux de trésorerie en portent un** — le `521` de la banque, le `571` de la caisse. La contrepartie d'une vente ou d'un achat est le tiers de la pièce, et elle change à chaque écriture — 26/08/2026 |
| Identifiants fiscaux d'un client | **Retirés pour un B2C.** Un particulier n'a ni NCC, ni RCCM, ni régime d'imposition ; les lui demander en les grisant laissait trois champs vides à jamais — 26/08/2026, propriétaire du projet |


---

## 4. Le référentiel de préparamétrage

Source : `sellflow_parametrage_activites_1.xlsx` (version 1.2, 31/07/2026).

Cinq niveaux, du plus large au plus fin :

| Niveau | Nombre | Rôle |
|---|---|---|
| **Catégorie** | 12 | Regroupement d'affichage. C'est l'équivalent de l'ancien « secteur d'activité ». Ne décide de rien |
| **Profil** | 71 | Le métier réel. Ce que l'utilisateur choisit ; décide des modules à ouvrir. **Niveau neuf** |
| **Famille** | 197 | Le rayon. **Porte les quatre comptes** : vente, achat, stock, variation |
| **Article** | 616 | Le produit. Hérite des comptes de sa famille |
| **Type d'article** | 10 | Transversal. **Détermine les comptes** ; la famille subdivise la racine qu'il impose |

Les 71 profils ne produisent que **cinq combinaisons de modules** :

| Combinaison | Profils |
|---|---|
| Stock seul | 31 |
| Stock + Production | 15 |
| Aucun module | 10 |
| Stock + Cycles agricoles | 8 |
| Stock + Chantiers | 7 |

---

## 5. État des lots

### Lot 0 — Fermer les portes ouvertes — **TERMINÉ**

Poussé sur **Selflow**, fusionné dans `main`.

- Contrôle du propriétaire sur `VenteControleur::normaliser()` — c'était la seule
  action du projet qui chargeait une pièce sans vérifier à qui elle appartient.
- **34 règles `exists:` cloisonnées** par `App\Modules\Admin\Regles\Appartenance`,
  dans 12 contrôleurs. Une table dont le rattachement n'est pas déclaré lève une
  exception plutôt que de laisser passer.
- Secret de synchronisation : plus de valeur de repli dans le code,
  comparaison par `hash_equals`. **`EXTERNAL_SYNC_SECRET` doit être posé dans
  `.env`**, sinon la synchronisation refuse tout appel.
- Neuf `addslashes` remplacés par `@js()`.
- `php artisan verifier:variables` — détecte les variables lues sans avoir été
  écrites, la faute que PHP ne révèle qu'au clic de l'utilisateur.
- `tests/Feature/CloisonnementTest.php` — 7 tests.

### Lot 1 — Le référentiel en base — **TERMINÉ**

Poussé sur **Selflow**. Ce qui est fait :

- Six tables `referentiel_*` : catégories, profils, types d'article, familles,
  articles, comptes. Elles portent le catalogue livré avec l'application et ne
  contiennent aucune donnée client.
- Le classeur converti en JSON versionné dans `database/data/referentiel/`. Le
  JSON est au dépôt, pas le tableur : un fichier de tableur ne se relit pas dans
  une revue de code et ne se compare pas d'une version à l'autre.
- `ReferentielSeeder`, idempotent — il peut tourner à chaque déploiement et à
  chaque nouvelle version du classeur sans rien dupliquer.
- Conversion des racines SYSCOHADA vers six chiffres : `701` → `701000`,
  `7011` → `701100`, `60311` → `603110`. Elle colle à la convention déjà en
  place dans `config/selflow.php` (`411000`, `601000`).
- `tests/Feature/ReferentielTest.php` — 10 tests, dont la vérification que les
  cinq combinaisons de modules couvrent bien les 71 profils.

- Le **plan comptable OHADA complet** — 1 256 comptes, 9 classes — chargé comme
  dictionnaire depuis l'acte uniforme. Il ne remplit pas le plan des
  entreprises : il sert à nommer. Sans lui, la famille « Vivres » imputait en
  `701100` sans que rien ne nomme ce compte, et la balance à venir aurait été
  illisible. `Compte::nommer()` résout un numéro absent par sa racine la plus
  longue.

- La numérotation des comptes du référentiel **corrigée et alignée sur l'acte
  uniforme** — voir la section 5 bis.

- Le **trousseau de départ** d'une entreprise : `TrousseauEntrepriseService`
  pose les 34 comptes communs et 9 journaux dès la création, sur les quatre
  chemins qui créent une entreprise — inscription, Google, superadmin,
  synchronisation Comptaflow. Sans lui, la première vente s'imputait sur des
  comptes inventés à la volée.

  **Les dix journaux livrés :**

  | Code | Type | Compte | Intitulé | |
  |---|---|---|---|---|
  | `VTE` | Vente | — | Journal des ventes | |
  | `ACH` | Achat | — | Journal des achats | |
  | `OD` | OD | — | Opérations diverses | |
  | `RAN` | RAN | — | Report à nouveau | *système* |
  | `CAI` | Caisse | `571000` | Caisse | |
  | `BQE` | Banque | `521000` | Banque | |
  | `MTN` | Banque | `521500` | MTN Mobile Money | |
  | `OMY` | Banque | `521600` | Orange Money | |
  | `MOOV` | Banque | `521700` | Moov Money | |
  | `WAVE` | Banque | `521800` | Wave | |

  Seuls les journaux de trésorerie portent un compte général : `VTE`, `ACH`,
  `OD` et `RAN` n'en ont aucun, et la colonne est devenue facultative pour
  cela. La caisse pointe sur `571000` et la banque sur `521000` — deux racines
  de même rang ; `521100` aurait désigné « Banque X », une des places que
  l'acte uniforme réserve aux banques de l'entreprise.

  Le report à nouveau est marqué **`systeme`** : la clôture l'écrit, personne
  ne le saisit. Il disparaît des listes de saisie — portée `saisissables()` —
  et reste visible en consultation, le grand livre devant afficher les
  écritures de clôture.

  Le mobile money est rangé en subdivision de `521` « Banques locales », à
  partir de `521500` : c'est un avoir détenu chez un établissement agréé, pas
  de l'espèce en caisse. L'acte uniforme est antérieur à ces moyens de paiement
  et n'en prévoit aucun compte ; `5211` à `5214` restent libres pour les
  banques de l'entreprise.

  Rien n'écrase ce que l'utilisateur a modifié, et **ce qui ne sert pas
  s'archive** — `archive_le` sur `plan_comptable` et `codes_journaux`, avec les
  portées `actifs()` et `archives()`. Un compte supprimé après avoir servi
  laisserait des écritures orphelines.

- `tests/Feature/TrousseauEntrepriseTest.php` — 10 tests.

- L'**écran superadmin de consultation** : `/superadmin/referentiel`. Il montre
  les types d'article et leurs comptes, les dix journaux livrés, et les profils
  filtrables par catégorie ; le détail d'un profil liste ses familles avec leurs
  quatre comptes et ses articles types. Consultation seule — le référentiel se
  modifie dans le classeur puis se recharge par le seeder.

**Lot 1 terminé.** Les produits par défaut viendront avec la souscription d'un
profil (lot 2), puisqu'ils en dépendent.

### Lot 2 — Le parcours de souscription — **TERMINÉ**

Poussé sur **Selflow**.

- Table `entreprise_profils` : une entreprise souscrit à un ou plusieurs
  profils, et l'on garde trace de ce que chaque souscription a créé.
- **Droits et préférences séparés** : `modules_autorises` (superadmin, tout
  ouvert par défaut) et `modules_actifs` (choix de l'utilisateur). Un module
  n'est actif que s'il est aussi autorisé. Personne ne savait jusqu'ici si un
  module absent venait d'un abonnement restreint ou d'une préférence.
- `souscription_etape` et `souscription_terminee_le` : le parcours se quitte
  et se reprend.
- `activite_autre` : ce que l'utilisateur saisit quand aucun profil ne lui
  convient, plutôt que d'être forcé dans une case. Alimentera les versions
  suivantes du classeur.
- `SouscriptionProfilService::souscrire()` copie chez l'entreprise les familles
  (en `categories`), les articles (en `produits`) et les quatre comptes de
  chaque famille (au `plan_comptable`), puis ouvre les modules du profil dans
  la limite des droits. Le trousseau est posé au passage s'il ne l'était pas.
- `TypeArticle::typeProduit()` traduit les dix natures comptables du référentiel
  vers les six types du catalogue. Travaux, services, sous-traitance et
  financements se rejoignent sous « service » : aucun ne se stocke.
- `tests/Feature/SouscriptionProfilTest.php` — 12 tests.

Trois garanties tenues par des tests : une activité mixte cumule sans doubler
(ni catégorie, ni préfixe en collision), ce que l'utilisateur a modifié survit
à une nouvelle souscription, et un code de profil inconnu est refusé sans rien
créer — les codes viennent d'un formulaire.

- **Le parcours de configuration** : `/admin/souscription`, cinq étapes qui se
  déplient — domaine, métier, modules, rayons, prix. Chacune fait quelque chose ;
  je n'en ai pas gardé sept, trois se réduisaient à de la consultation que les
  écrans ordinaires assurent déjà.

  | Étape | Ce qu'elle fait |
  |---|---|
  | 1 · Domaine | Restreint la liste suivante |
  | 2 · Métier | Choix multiple — activité mixte — ou champ **« Autre »** |
  | 3 · Modules | Ce que les métiers ouvrent, décochable |
  | 4 · Rayons | Tous cochés ; décocher retire les articles et les comptes |
  | 5 · Prix et stock | Renommer, fixer les montants que le classeur laisse vides, et compter l'inventaire d'ouverture |

  La souscription s'effectue à l'étape 4 : tout ce qui précède n'est qu'un choix.
  L'étape atteinte est retenue sur l'entreprise, pas en session — un changement
  de poste ne fait pas tout recommencer. Le parcours vit hors du groupe
  « modules » : une entreprise qui n'a rien configuré n'a aucun module actif, et
  le middleware la rejetterait de son propre écran de configuration.

- **Le stock d'ouverture, à l'étape 5** : une colonne de plus, qui reçoit les
  quantités comptées le jour du démarrage sur le site actif. Elle n'apparaît que
  si les trois conditions sont réunies — module `stock` ouvert, un point de vente
  existant, et au moins un article qui se compte. Sans site, le champ n'aurait
  nulle part où écrire et avalerait la saisie en silence ; pour un cabinet
  comptable, dont tous les articles sont des missions, ce serait une colonne de
  tirets. Le formulaire et l'enregistrement lisent la même méthode
  (`siteDuStock()`) : la colonne affichée est exactement celle qui sera écrite.
  Un identifiant de site resté en session après un changement de compte est
  vérifié contre l'entreprise avant d'être retenu.

- `tests/Feature/ParcoursSouscriptionTest.php` — 16 tests.

**Sécurité du parcours**, chaque point tenu par un test :

- une étape non atteinte est refusée — sans quoi un formulaire forgé sauterait
  le choix des métiers et souscrirait à des familles qui n'appartiennent à
  aucun d'eux ;
- un module non autorisé ne s'active pas en l'ajoutant à la requête ;
- fixer le prix d'un produit d'une autre entreprise est refusé par
  `Appartenance`, avec la vérification de propriétaire en second rideau.

- **La bannière de configuration** : une entreprise qui n'a pas fait son
  parcours part d'une page blanche. Le tableau de bord le dit, et annonce le
  point que l'utilisateur doit connaître avant sa première facture — le
  catalogue arrive rempli, mais **sans prix**, eux seuls variant selon la zone
  et la période. Elle disparaît une fois la configuration faite, et ne
  s'affiche pas pendant le parcours lui-même.

- **La visite guidée de première utilisation** : une main désigne l'élément,
  une bulle explique à quoi il sert. Six étapes — configuration, catalogue,
  vente, clients, FNE, paramètres. Elle se retient **par utilisateur et en
  base** : un vendeur qui rejoint une entreprise déjà configurée la voit à son
  tour, et changer de poste ne la fait pas recommencer.

  Les cibles sont des attributs `data-visite` posés exprès dans le gabarit :
  une classe CSS change au gré des retouches, un repère posé pour cela ne bouge
  pas. Une étape dont la cible est absente — un module fermé — est sautée.
  `Échap` ferme, et `prefers-reduced-motion` coupe les animations.

  Elle se relance depuis le menu du profil — **« Revoir la visite guidée »** —
  par un formulaire ordinaire et non par un appel JavaScript : une visite doit
  pouvoir se rouvrir même quand un script a échoué, ce qui est précisément le
  moment où l'utilisateur en a besoin. La route répond en JSON à un appel de
  script, et par un retour au tableau de bord sinon.

- `tests/Feature/VisiteGuideeTest.php` — 11 tests.

- **Les unités restent à saisie libre**, avec des suggestions. Un `datalist`
  (`admin::partials.unites-suggerees`) et non une liste fermée : le tâcheron
  facture au « voyage », le vétérinaire à la « tête », l'école à l'« élève », et
  le premier conditionnement absent d'une liste fermée bloquerait la fiche. Les
  unités déjà employées par l'entreprise passent en tête, suivies de
  `Produit::UNITES_COURANTES` ; la comparaison ignore la casse, ce qui évite
  d'avoir « pièce », « piece » et « Pièce » comme trois unités distinctes.

**Deux défauts trouvés et corrigés en cours de lot :**

- une ligne de l'étape 5 sans clé `nom` — corps de requête partiel, et non le
  formulaire — produisait un 500 sur `$ligne['nom']`. Chaque clé est désormais
  facultative, une valeur absente laissant l'existante en place ;
- `Produit::stockSur()` lit la relation déjà chargée quand elle l'est : sans
  cela, un catalogue de deux cents lignes déclenchait deux cents requêtes à
  l'affichage de l'étape 5.

### Lot 3 — Le stock suit l'événement — **TERMINÉ**

| Étape | État |
|---|---|
| 3.1 · Quantités décimales de bout en bout | **TERMINÉ** |
| 3.2 · `StockService` unique, journal en écriture seule | **TERMINÉ** |
| 3.3 · Rebrancher les appelants, fermer la double porte d'achat | **TERMINÉ** |
| 3.4 · Sort de la marchandise sur les avoirs | **TERMINÉ** |
| 3.5 · Module d'inventaire physique | **TERMINÉ** |
| 3.6 · Engagements calculés, plus stockés | **TERMINÉ** |

#### 3.1 — Les quantités cessent d'être entières

`quantite_disponible` était un `integer`. Le référentiel livre pourtant des
kilos, des litres et des mètres carrés : 12,5 kg de cacao entraient en stock
pour 12, sans erreur ni trace. Au bout d'un an de réceptions, l'écart entre le
stock théorique et le comptage physique n'avait plus d'explication.

La correction porte sur **toute la chaîne**, pas seulement sur la fiche de
stock — une quantité tronquée sur la ligne de vente l'est déjà avant d'atteindre
le stock :

| Niveau | Ce qui a changé |
|---|---|
| Base | Six tables passées en `decimal(15,3)` : `stocks`, `mouvements_stock`, `vente_details`, `achat_details`, `produits`, `transferts_stock` |
| Modèles | Casts en `float`, `Produit::stockActuel()` et ses voisines retypées `int` → `float` |
| Contrôleurs | Quatre `intval` / `(int)` qui tronquaient à la lecture ou à l'écriture |
| Validation | `App\Modules\Admin\Regles\Quantite`, énoncée une fois pour onze contrôleurs |
| Navigateur | `parseInt` → `quantiteSaisie()`, et `step="0.001"` sur onze champs |

**Trois décimales**, et pas davantage : le gramme sur le kilo, le millilitre sur
le litre. Deux colonnes gardent leurs quatre décimales,
`fiche_technique_details.quantite` et `ordres_production.quantite_cible` : la
première n'est pas une quantité mais un coefficient de nomenclature — 0,0125 kg
de colorant par unité produite — et arrondir un coefficient fausse toute la
série qu'il multiplie.

`Quantite::physique()` refuse le zéro, le négatif et la quatrième décimale.
Refuser plutôt qu'arrondir : la colonne n'en garde que trois, et un arrondi
silencieux est précisément ce que ce lot corrige. Le sens d'un mouvement est
porté par son type — jamais par le signe de sa quantité.

**Un défaut de saisie trouvé au passage** : les champs de quantité des avoirs
portaient `min="0.01"` sans `step`. En HTML, la base du pas est `min` : les
seules valeurs acceptées étaient 0,01 / 1,01 / 2,01… et « 12 » était refusé par
le navigateur, sans message compréhensible.

**Un point signalé et laissé au propriétaire** : `FneService` transmet
`intval($detail->quantite)`. Voir la section 2 — code gelé.

- `tests/Feature/QuantitesDecimalesTest.php` — 15 tests.

#### 3.2 — Une seule porte, un journal qui ne s'efface pas

Le couple « modifier la fiche, puis écrire le mouvement » était recopié dans
plus de douze endroits, sur sept contrôleurs et deux contrôleurs d'API. Trois
conséquences, toutes constatées dans le dépôt :

- **rien ne garantissait la paire.** Une exception entre les deux gestes
  laissait un stock modifié sans trace, ou une trace sans stock ; plusieurs de
  ces blocs n'étaient même pas dans une transaction ;
- **`stock_avant` était lu sans verrou.** Deux ventes simultanées sur le même
  article lisaient la même valeur, écrivaient chacune leur `stock_apres`, et le
  journal annonçait un stock que la fiche démentait ;
- **les libellés divergeaient.** Six formes différentes pour quatre notions.

`App\Modules\Admin\Services\StockService` rend les trois gestes indissociables —
verrouiller sous `lockForUpdate`, modifier la fiche, journaliser — et les motifs
deviennent des constantes de `MouvementStock`.

| Méthode | Ce qu'elle fait |
|---|---|
| `entree` / `sortie` | Le geste unique, avec son motif |
| `transferer` | Les deux jambes, verrous pris dans un ordre stable pour éviter l'interblocage |
| `inventorier` | L'écart d'un comptage physique, dans le sens qu'il faut ; rien si le comptage est conforme |
| `contrePasser` | L'écriture de sens inverse, qui désigne celle qu'elle annule |
| `contrePasserLaPiece` | Toutes celles d'une vente ou d'un achat |
| `disponible` | La quantité lue **sous le verrou** qui servira à l'écriture |

**Le journal ne s'efface pas.** `MouvementStock` refuse la suppression et la
modification des colonnes qui font foi ; `reference_document` reste modifiable,
c'est un libellé d'affichage. Contre-passer deux fois le même mouvement est
refusé : cela fabriquerait de la marchandise qui n'a jamais existé.

Une pièce se rattache désormais vraiment à ses mouvements
(`piece_type` / `piece_id`). `reference_document` est une chaîne libre :
renuméroter une facture rompait le lien sans que rien ne le signale.

- `tests/Feature/StockServiceTest.php` — 20 tests.

#### 3.3 — Les douze copies disparaissent

Sept contrôleurs et deux contrôleurs d'API passent par le service. Il ne reste
aucun `MouvementStock::create` hors du service, et `Produit::incrementStock()` /
`decrementStock()` sont marquées `@deprecated` — elles ne subsistent que pour le
jeu de données de démonstration.

**La double porte de l'achat est fermée.** `AchatControleur` incrémentait le
stock à la facture mais ne marquait pas la ligne reçue : la commande restait
dans la file « Réceptions à traiter », et valider la réception incrémentait
**une seconde fois**. Rien ne l'interdisait. La facture vaut désormais réception
immédiate — `quantite_receptionnee` est posée — exactement comme la vente au
comptant vaut livraison immédiate.

**La modification d'une vente contre-passe au lieu d'effacer.**
`VenteControleur` faisait
`MouvementStock::where('reference_document', ...)->delete()` : le stock revenait
juste, mais la sortie de dix sacs disparaissait du journal, et avec elle toute
chance d'expliquer un écart d'inventaire six mois plus tard.

**Quatre motifs inventés ne s'affichaient nulle part.** `B2bControleur`
écrivait `vente` et `achat`, `BonLivraisonControleur` n'écrivait aucun
sous-type, `ProductionControleur` écrivait `Entree` sans accent. L'écran des
mouvements compare la chaîne exacte : ces lignes existaient, tombaient dans le
défaut, s'affichaient en gris — et une entrée de production apparaissait en
rouge, précédée d'un signe moins.

#### 3.4 — Le sort de la marchandise rendue

Le choix existait déjà à l'écran (`reinject` / `scrap` / `none`), mais il était
consigné dans une clé **`notes` que `mouvements_stock` n'a pas** : Eloquent la
laissait tomber sans rien dire. Et le rebut écrivait une entrée fantôme —
quantité N, `stock_avant` 0, `stock_apres` 0 — qui ne changeait rien mais se
lisait comme une entrée. Un retour vendable et un retour défectueux étaient donc
**indiscernables**, et le rebut invisible.

| Choix | Ce qui s'écrit |
|---|---|
| Revient vendable | Une entrée, motif `retour_client` |
| Revient inutilisable | Une entrée `retour_client`, **puis** une sortie `rebut` |
| N'est pas revenue | Rien : geste commercial, la marchandise est restée chez le client |

Deux écritures pour le rebut plutôt qu'une seule : le stock ne bouge pas au
total, mais les deux faits sont vrais, et le rebut apparaît là où on le cherche.
C'est aussi ce qui permettra de l'imputer en perte au lot 4.

Côté achat, `rendreAuFournisseur()` fait le symétrique. Le mot `reinject` y
désigne l'inverse de ce qu'il désigne côté vente — une **sortie** de stock ; le
nom vient de l'écran des avoirs de vente et prête à confusion, il est documenté
là où il est lu.

- `tests/Feature/CycleStockTest.php` — 9 tests, qui passent par les routes et
  non par le service : les défauts corrigés ici n'étaient pas dans le service,
  ils étaient dans la façon dont douze endroits l'imitaient chacun à sa manière.

#### 3.5 — L'inventaire physique

Le stock théorique est ce que l'application croit ; l'inventaire est ce que l'on
trouve dans le magasin. L'écart existe toujours — casse non déclarée, erreur de
saisie, vol — et il n'avait aucun moyen d'entrer dans Selflow : la seule
correction possible était de passer un rebut, ce qui ne sait pas dire « il y en
a **plus** que prévu ».

`/admin/stock/inventaire` : un site, la liste des articles qui se comptent, le
théorique en regard, un champ de saisie, et l'écart affiché à la frappe — c'est
le moment où l'on peut encore recompter.

Deux règles portées par le code, pas par la consigne :

- **un champ vide veut dire « pas compté », pas « zéro »**. Confondre les deux
  viderait le magasin de tout ce que l'inventaire n'a pas parcouru ;
- **un comptage à zéro reste légitime** : un rayon vide se compte. C'est pour
  cela que le calcul d'écart n'emploie pas `quantiteSaisie()`, qui ramène toute
  valeur nulle au plus petit pas.

#### 3.6 — Les engagements cessent d'être des compteurs

`produits.quantite_commandee` et `quantite_a_receptionner` existaient depuis
l'origine, s'affichaient sur trois écrans, entraient dans le prévisionnel — et
**rien ne les écrivait jamais**. Seul le jeu de démonstration les posait, à
zéro. Le prévisionnel valait donc toujours le stock disponible, et la colonne
« Commandé » d'un magasin qui attend trente sacs affichait 0.

Deux défauts, pas un : personne ne les alimentait, et **elles étaient sur
`produits`, donc globales** — trente sacs commandés à Abidjan seraient apparus
comme engagés à Bouaké.

La correction n'est pas de les écrire partout où il aurait fallu : un compteur
dénormalisé doit être incrémenté à la commande, décrémenté à la livraison,
corrigé à l'annulation, à la modification et à l'avoir — cinq occasions de
dériver. Les colonnes sont supprimées ; l'engagement se déduit des lignes qui
l'ont créé, par site. Une valeur déduite ne dérive pas.

Un devis n'engage rien : c'est une proposition. Seul le bon de commande engage.

#### Simulation d'attaques — `tests/Feature/AttaquesStockTest.php`

16 tentatives, du point de vue d'un utilisateur **légitime** d'une entreprise A
qui forge des requêtes contre l'entreprise B. C'est la surface réelle : un
formulaire ne protège rien, il ne fait que suggérer.

| Tentative | Résultat |
|---|---|
| Inventorier le dépôt du voisin (`point_de_vente_id` forgé) | refusé par `Appartenance` |
| Compter un article du voisin sur son propre site | ignoré, aucun mouvement |
| Lire le stock du voisin par `?point_de_vente_id=` | site non retenu, page vide |
| Mettre au rebut l'article du voisin | refusé |
| Rebut de quantité négative — une entrée déguisée | refusé |
| Quantité à seize chiffres — erreur SQL et page 500 | refusé avant la base |
| `1' OR '1'='1` dans une quantité | refusé |
| Supprimer une ligne du journal | refusé par le modèle |
| Réécrire la quantité d'un mouvement | refusé par le modèle |
| Écrans de stock sans connexion / module fermé | redirection / 403 |
| Nom d'article contenant `<script>` | échappé |
| Ranger son article dans le rayon du voisin | **faille trouvée et corrigée** |

**La faille trouvée** : `ProduitApiControleur` validait `categorie_id` et
`sous_categorie_id` par un `exists:` **sans cloisonnement**. Un appelant de
l'API pouvait rattacher son article à un rayon du concurrent, dont le nom
ressortait ensuite dans ses propres écrans. `Appartenance` reçoit un troisième
mode, `RATTACHEMENT_PAR_CATEGORIE` : `sous_categories` ne porte pas
`entreprise_id`, elle pend à une catégorie qui en porte un.

#### Simulation d'attaques — élévation de privilèges et vol d'accès

`tests/Feature/AttaquesElevationTest.php` — 25 tentatives. C'est l'attaque qui
compte le plus : les autres sont bornées, elles atteignent une donnée. Un compte
`superadmin` volé atteint **toutes les entreprises de la plateforme** — leurs
chiffres d'affaires, leurs clients, leurs clés FNE.

Le principe éprouvé : **rien de ce qui décide des droits ne vient de la
requête.** Le rôle, l'entreprise d'appartenance, les habilitations et le jeton
d'API sont décidés par le serveur.

| Tentative | Résultat |
|---|---|
| Poster `role: superadmin` sur « Mon profil » | ignoré — le contrôleur construit un tableau explicite |
| Poster `entreprise_id` sur « Mon profil » | ignoré |
| Se poser un `jeton_api` choisi | ignoré |
| Créer un compte `superadmin` depuis la gestion du personnel | refusé par `Rule::in` |
| Promouvoir un employé en `superadmin` | refusé |
| Créer un employé chez le voisin (`entreprise_id` forgé) | le serveur impose l'entreprise |
| Modifier l'employé d'une autre entreprise | 403 |
| Atteindre les 4 écrans de la plateforme en tant qu'admin | 302 / 403 |
| Idem sans être connecté | redirection |
| Gestion du personnel en tant que caissier | 302 / 403 |
| Jeton d'API affiché dans une liste | absent |
| Mot de passe haché affiché | absent |
| Jeton inventé sur l'API | 401 |
| Jeton d'autrui : voir au-delà de son entreprise | cloisonné |
| `' OR '1'='1`, `admin@…' --`, `' OR 1=1 #` à la connexion | aucune session |
| Poser `role` en session | sans effet — le rôle se lit en base |
| L'adresse en dur `superadmin@gmail.com` avec un rôle d'admin | refusée |

**La faille la plus grave du dépôt, trouvée et corrigée.** Trois seeders
créaient le compte de la plateforme avec un **mot de passe en clair dans le code
versionné** — `[retiré le 17/12/2026]` — et `doit_changer_password => false` : rien
n'obligeait jamais à le changer. `SeedMassiveCommand` allait jusqu'à afficher un
avertissement disant que le mot de passe était public, sans rien y changer.

Quiconque avait lu le dépôt disposait d'un accès superadmin sur tout
déploiement ayant exécuté un seeder. Les comptes de démonstration
(`[retiré le 17/12/2026]`, `[retiré le 17/12/2026]`) avaient le même défaut.

Désormais : les mots de passe viennent de l'environnement, ou sont **tirés au
hasard et affichés une seule fois**, à l'exécution. Tous partent avec
`doit_changer_password => true`.

| Variable | Rôle | Défaut si absente |
|---|---|---|
| `SUPERADMIN_EMAIL` | Adresse du compte de la plateforme | `superadmin@gmail.com` |
| `SUPERADMIN_PASSWORD` | Son mot de passe | tiré au hasard, affiché une fois |
| `DEMO_PASSWORD` | Comptes de démonstration | tiré au hasard, affiché une fois |
| `EXTERNAL_SYNC_SECRET` | Passerelle Comptaflow | **aucun** — la synchronisation refuse tout |

**Un point noté, non corrigé** : `VerifierHabilitationRoute` court-circuite tout
contrôle d'habilitation pour l'adresse `superadmin@gmail.com`, écrite en dur.
Ce n'est pas exploitable — le middleware `role:superadmin` passe avant, et un
test le vérifie — mais une identité en dur reste une clé publiée. À remplacer
par un drapeau sur le compte quand l'occasion se présentera.

**Une limite documentée plutôt que tue** : `MouvementStock::where(...)->delete()`
court-circuite les événements Eloquent — le garde-fou du modèle ne s'y applique
pas. Aucun code du dépôt ne le fait plus, et le seul appelant qui le faisait a
été corrigé. Une contrainte de base de données serait le cran suivant, si le
besoin s'en fait sentir. Le test le constate au lieu de le passer sous silence.

### Lot 4 — Les imputations — **TERMINÉ**

| Étape | État |
|---|---|
| 4.1 · Chaîne d'imputation article → rayon → défaut | **TERMINÉ** |
| 4.2 · CUMP (Coût Unitaire Moyen Pondéré) et inventaire permanent | **TERMINÉ** |
| 4.3 · Lettrage | **TERMINÉ** |
| 4.6 · Grand livre | **TERMINÉ** |
| 4.4 · BAPA sans TVA déductible | **TERMINÉ** |
| 4.5 · Balance de contrôle dans Selflow | **TERMINÉ** |

#### 4.1 — L'imputation se lit sur le rayon

La question « sur quel compte s'impute cet article » se résolvait par une paire,
recopiée à chaque endroit :

    $detail->produit?->compte_vente ?? config('…vente_defaut')

Deux niveaux là où le référentiel en prévoit trois, et le plus utile — **le
rayon** — sautait. `SouscriptionProfilService` copiait en effet les comptes de
la famille **sur chaque produit**, et la catégorie de l'entreprise n'en gardait
aucun. Trois conséquences :

- un article créé à la main après la souscription n'héritait de rien et tombait
  sur le compte générique `701000` : la balance d'un magasin qui a soigneusement
  réparti ses rayons n'avait **qu'une seule ligne de ventes** ;
- changer le compte d'un rayon obligeait à rouvrir chacun de ses articles ;
- le lien entre le rayon et son imputation — la règle métier — ne figurait plus
  nulle part une fois la copie faite.

Les quatre comptes rejoignent `categories`, et `ImputationService` résout la
chaîne :

| Rang | Source | Ce que cela veut dire |
|---|---|---|
| 1 | `produits.compte_*` | L'exception que l'utilisateur assume, article par article |
| 2 | `categories.compte_*` | Le rayon — la règle métier, celle du référentiel |
| 3 | `config('selflow.plan_comptable_defaut')` | Le filet, quand rien n'est renseigné |

**Le stock n'a pas de filet** : il n'existe pas de « compte de stock générique »
qui voudrait dire quelque chose. Les marchandises vont en 31, les matières en
32, les produits finis en 36 ; les confondre rendrait le bilan **faux** plutôt
qu'imprécis. Un article sans compte de stock ne produit donc pas d'écriture
d'inventaire, et `manqueUnCompte()` permet aux écrans de le dire — un article
mal imputé ne se voit pas avant la balance, et à ce moment-là le mois est passé.

- `tests/Feature/ImputationTest.php` — 12 tests.

#### 4.2 — Le stock prend une valeur

`produits.prix_achat` tenait lieu de coût : un prix de catalogue, figé, saisi
une fois. **La marge affichée était fausse** dès que le fournisseur changeait
ses prix — un sac acheté 12 000 puis 15 000 restait valorisé au prix de la
fiche, et la vente à 17 000 annonçait une marge qu'on n'avait pas faite. Et le
bilan ne pouvait pas être établi : valoriser un stock demande un coût, pas un
prix indicatif.

Le **CUMP** (Coût Unitaire Moyen Pondéré) se recalcule à chaque entrée :

    CUMP = (Q_ancienne × CUMP_ancien + Q_entrée × coût_entrée) ÷ (Q_ancienne + Q_entrée)

À la sortie, rien ne bouge : une sortie **consomme** le coût moyen, elle ne le
déplace pas. C'est la définition du procédé, et ce qui le rend indépendant de
l'ordre des ventes.

Il est porté par la **fiche de stock** — le couple article / site — et non par
l'article : le même sac de riz arrive à des coûts différents à Abidjan et à
Bouaké, transport compris. Un CUMP (Coût Unitaire Moyen Pondéré) global
mélangerait les deux et fausserait les deux. Quatre décimales, une de plus que
les quantités : le coût unitaire d'un article vendu au gramme se joue au centime
du millier.

Le coût d'entrée est le **prix réellement payé**, remise de ligne déduite, et
non le prix de catalogue. Trois situations demandent une décision :

| Situation | Décision | Pourquoi |
|---|---|---|
| Entrée sans coût connu — transfert, retour, écart d'inventaire | On reprend le CUMP en place | La marchandise n'a pas changé de valeur en changeant de main |
| Première entrée sur une fiche vide, sans coût | Repli sur `prix_achat` | Faute de mieux, mais mieux que zéro |
| Stock nul ou négatif après l'entrée | Le coût de l'entrée devient le CUMP | La moyenne pondérée n'a plus de sens sur une quantité qui ne peut pas la porter |

**Les écritures d'inventaire permanent.** Aucun compte de classe 3 n'était
mouvementé — ni 31, ni 32, ni 36, ni les variations 603 et 736. Le stock
existait en quantité, pas en valeur.

| Mouvement | Débit | Crédit |
|---|---|---|
| **Entrée** — le stock grossit | Compte de stock (3x) | Compte de variation (603x, 736) |
| **Sortie** — le stock diminue | Compte de variation | Compte de stock |

L'écriture n'est pas une *conséquence* du mouvement : en inventaire permanent,
elle en **fait partie**. Elle se déclenche donc depuis `StockService`, la porte
unique du lot 3, et non depuis les huit endroits qui déplacent de la
marchandise. Le libellé porte le motif — « Mise au rebut — Riz sac 25 kg » —
pour qu'on retrouve au grand livre la raison du mouvement sans revenir au
journal de stock.

Un ajustement d'inventaire n'a pas d'autre pièce que lui-même : il porte alors
sa propre référence, `MVT-{id}`. La colonne n'accepte pas le vide, et une
écriture sans référence serait introuvable au grand livre.

- `tests/Feature/InventairePermanentTest.php` — 16 tests.

#### 4.4 — Le bordereau d'achat ne déduit plus de TVA

Un **BAPA** constate un achat auprès d'un tiers **non immatriculé** : il ne
facture aucune TVA, et il n'y a donc rien à déduire. `ventilationAchat`
recalculait pourtant la TVA depuis `produits.taux_tva`, le taux du catalogue.

L'écriture débitait donc un compte `445` de TVA déductible **sur une taxe que
personne n'avait payée**. Ce n'est pas une imprécision comptable : c'est une
déduction indue, et c'est l'entreprise qui en répond devant l'administration.

C'est le même défaut que celui corrigé au lot 1 sur le document imprimé et sur
le payload FNE — il subsistait dans la troisième sortie, l'écriture comptable.
Le repli sur `achats.montant_tva` est écarté lui aussi : un bordereau dont la
pièce porterait une TVA, saisie à tort ou héritée d'une conversion, la verrait
sinon revenir par la fenêtre.

Deux tests, et le second compte autant que le premier : écarter la TVA partout
serait aussi faux que la déduire partout, donc un achat ordinaire doit continuer
de déduire la sienne.

#### 4.5 — La balance de contrôle

Selflow écrit les écritures, Comptaflow les exploite. Mais **un client sans
abonnement Comptaflow n'avait aucun moyen de vérifier ce que Selflow avait
écrit** : les écritures existaient en base, et nulle part un écran ne les
totalisait. Une erreur d'imputation ne se voyait donc jamais.

`/admin/comptabilite/balance` répond à trois questions, et à trois seulement :

1. **Les débits égalent-ils les crédits ?** Si non, une écriture est incomplète,
   et tout ce qui en découle — résultat, bilan — est faux. C'est le contrôle qui
   prime sur les autres, et il s'affiche en tête.
2. **Quels comptes ont bougé, et de combien ?**
3. **Quelque chose est-il tombé sur un compte générique ?** Une ligne en
   `701000` alors que les rayons portent leurs comptes signale un article créé à
   la main, sans rayon — exactement ce que le lot 4.1 corrige, et ce contrôle
   dit s'il en reste.

Chaque écriture porte **un compte au débit et un compte au crédit**, sur la même
ligne : ce n'est pas une ligne par compte. La balance agrège donc les deux
colonnes séparément avant de les réunir par numéro.

Le solde est **une seule colonne signée** — positif débiteur, négatif créditeur.
L'écran présente ce qu'il veut ; le calcul n'a pas à choisir pour lui.

Ce n'est **pas un état comptable au sens légal**, et l'écran le dit : les états
SYSCOHADA — grand livre, bilan, compte de résultat — restent produits par
Comptaflow.

- `tests/Feature/BalanceTest.php` — 15 tests, dont le filtre de site confronté à
  l'identifiant d'une autre entreprise : sans ce contrôle, `?pdv_id=`
  afficherait le chiffre d'affaires du concurrent.

#### 4.3 et 4.6 — Lettrage et grand livre, d'après Comptaflow

Le dépôt `guysergekouassi/comptaflow` a servi de référence, sur demande du
propriétaire. Ce que j'y ai lu et repris :

| Chez Comptaflow | Dans Selflow |
|---|---|
| `lettrages` : `code`, `date_lettrage`, `user_id`, `company_id` | idem, avec `entreprise_id` et `utilisateur_id` |
| `ecriture_comptables.lettrage_id` | `ecritures_comptables.lettrage_id` |
| Grand livre sur une **plage de comptes**, du compte A au compte B | idem |
| `fetchSoldesInitiaux()` : cumul de tout ce qui précède `date_debut` | `GrandLivreService::soldesInitiaux()` |
| Colonne de lettrage au grand livre (`leftJoin lettrages`) | idem, par relation Eloquent |

**Une différence de structure, et elle décide de tout le reste.** Chez
Comptaflow, une écriture porte **un** compte — `plan_comptable_id`, avec son
débit et son crédit ; une opération compte donc plusieurs écritures. Dans
Selflow, une écriture porte **les deux** comptes sur la même ligne.

Conséquence directe : **une écriture de Selflow produit deux lignes de grand
livre**, une sur le compte débité, une sur le compte crédité, chacune portant
l'autre compte en contrepartie. C'est aussi la traduction que le déversement du
lot 5 devra faire — et c'est ici qu'elle se lit le plus clairement.

**Le défaut que cette différence a failli me faire écrire.** J'avais d'abord
contrôlé l'équilibre d'un lettrage par `SUM(debit) − SUM(credit)`, comme le
ferait Comptaflow. Dans Selflow, chaque écriture porte un débit et un crédit
**égaux** sur la même ligne : cette somme vaut donc toujours zéro, et
**n'importe quel ensemble aurait passé pour équilibré** — une facture de 100 000
se serait lettrée avec un acompte de 40 000, déclarant éteinte une créance dont
il restait 60 000 dus. Le test l'a montré avant le premier utilisateur.

L'équilibre se juge donc **du point de vue du compte lettré** : la facture le
débite, le règlement le crédite, et l'écart est ce qui reste dû. C'est pourquoi
`LettrageService::lettrer()` prend le compte en paramètre — ce n'est pas un
détail de signature.

Deux règles portées par le code :

- **un lettrage équilibre** — un règlement partiel se lettre quand le solde est
  atteint, pas avant ;
- **un lettrage ne se réécrit pas** — on le défait et on recommence. Un code
  n'est jamais recyclé : il désignerait deux rapprochements différents dans
  l'histoire du compte, et le grand livre d'un exercice clos deviendrait faux.

Les codes suivent la convention comptable — `A`, `B`, … `Z`, puis `AA` — et non
un identifiant numérique : c'est ce qu'un comptable s'attend à lire.

**La balance gagne son solde initial** au passage, de la même source. Sans lui,
la balance d'un mois de mars donnerait le solde *de mars* et non le solde du
compte. Le premier jour de la période n'entre pas dans le report : il serait
compté deux fois.

**Le lettrage se pose de lui-même au règlement.** Demander le rapprochement en
seconde manipulation reviendrait à ne jamais l'obtenir, et le compte client
redeviendrait illisible en trois mois. `LettrageService::lettrerLaPiece()` est
appelé après chaque règlement, client comme fournisseur : si l'encaissement
éteint la créance, il lettre ; sinon il **ne fait rien** plutôt que de mal faire.
Un règlement partiel reste ouvert, et c'est le bon résultat — il reste dû.

- `tests/Feature/GrandLivreLettrageTest.php` — 25 tests.

### Lot 5 — La passerelle Comptaflow — **CÔTÉ SELFLOW TERMINÉ**

Le dépôt `guysergekouassi/comptaflow` a servi de référence **et** de cible. Le
côté Selflow est poussé ; **le côté Comptaflow est écrit, vérifié, et attend
d'être appliqué** — la session de développement n'autorise pas l'écriture sur un
dépôt d'un autre propriétaire. Le correctif est versionné dans
`PASSERELLE-COMPTAFLOW/`, avec son mode d'emploi.

#### Un défaut que le lot 4.2 avait introduit, trouvé en lisant le déversement

`ComptabiliteService` écrit **un compte par ligne** depuis l'origine — comme
Comptaflow. Mon `InventairePermanentService` en écrivait **deux sur la même
ligne**. Cela fonctionnait pour la balance et le grand livre de Selflow, qui
gèrent les deux formes, mais le point d'entrée de Comptaflow retient
`compte_debit` s'il est présent et **ignore `compte_credit`** : les deux montants
se seraient imputés sur le seul compte de stock, le compte de variation serait
resté vide, et les deux balances auraient divergé sans que rien ne le signale.

Corrigé : deux lignes, comme partout ailleurs.

#### Le secret partagé, des deux côtés

`config/selflow.php` ne portait plus de valeur de repli depuis le lot 0 — mais
**six sites passaient leur propre repli à l'appel**, ce qui annulait la
correction. `config('selflow.comptaflow_api_secret', 'selflow-comptaflow-secret-2026')`
rend la chaîne en dur quand la variable manque.

Même défaut chez Comptaflow, à sept endroits, et une comparaison par `!==` qui
révèle le secret caractère par caractère au chronomètre.

#### Ce que Selflow envoie désormais

| Champ | Pourquoi il manquait |
|---|---|
| `compte_tiers` | Comptaflow le cherchait dans son plan de tiers depuis le compte général, ne le trouvait pas, et rattachait tout au compte collectif. **Le relevé d'un client était impossible à établir** |
| `cle_selflow` | `n_saisie` recevait la référence de pièce : rejouer une synchronisation dupliquait tout, et la balance doublait |
| `point_de_vente` | Les points de vente sont les axes analytiques, leurs noms les sections. Sans lui, aucune ventilation par magasin |
| `exercice_debut` / `exercice_fin` | Comptaflow prenait le sien sans comparer : une pièce d'un exercice clos se rangeait dans l'exercice courant |

- `tests/Feature/PasserelleComptaflowTest.php` — 9 tests.

#### Ce que le correctif Comptaflow corrige

Secret sans repli et `hash_equals` ; idempotence par `cle_selflow` avec
contrainte d'unicité ; compte de tiers retenu sans jamais créer de fiche ;
exercices comparés, refus en 409 s'ils sont disjoints ; journal inconnu signalé
au lieu de retomber sur le premier de la liste ; `type_de_compte` déduit de la
classe SYSCOHADA au lieu d'`actif` en dur ; compte rendu portant `count`,
`ignorees` et `refus`.

**Le principe posé par le propriétaire est respecté** : code journal, plan
comptable et plan de tiers déjà en place ne sont jamais réécrits par Selflow. Ce
qui manque est créé en dessous, en respectant la configuration initiale de
Comptaflow.

#### Ce qui reste

Pousser le correctif — voir `PASSERELLE-COMPTAFLOW/LISEZ-MOI.md` — et poser
`EXTERNAL_SYNC_SECRET` des deux côtés. Sans elle, la synchronisation refuse
désormais tout appel, ce qui est le comportement voulu.

Reste aussi, côté Selflow : le déversement se fait dans un `created()` de modèle,
par un appel HTTP synchrone de trois secondes. Chaque vente attend donc la
réponse de Comptaflow. À passer en file d'attente.

### Lot 6 — Les manques métier

Devis B2B opposable, nomenclature de production, lots et péremption,
immobilisations, emballages consignés, modèles d'importation complets.

#### Lot 6.1 — La fabrication ne compte plus double — **TERMINÉ**

Le lot 4.2 a fait écrire l'inventaire permanent à la porte unique du stock.
`ProductionControleur::validerOrdre()` appelait **en plus**
`ComptabiliteService::genererEcritureProduction()`, qui écrivait les deux mêmes
paires. Trois conséquences, toutes silencieuses :

| Défaut | Effet |
|---|---|
| **Double écriture** | Le coût de production ressortait au double. Les matières deux fois en charge, le compte de stock crédité deux fois pour une seule sortie physique. Sur un atelier qui produit tous les jours, le stock de matières partait en négatif au bilan |
| **Comptes en dur** | `311000` et `351100` quelle que soit la famille. Une boulangerie et une quincaillerie imputaient au même compte, et `351100` n'existe dans aucun plan — le stock de produits finis est en 36 |
| **Produit fini valorisé à `prix_achat`** | Le prix d'achat d'une chose qu'on ne rachète pas : presque toujours nul. Les matières partaient en charge, rien n'entrait en face, et la fabrication apparaissait en **perte sèche** |

**Corrigé.** `genererEcritureProduction()` est retirée — le commentaire qui prend
sa place dans `ComptabiliteService` dit pourquoi, pour qu'elle ne renaisse pas.
Le produit fini entre au coût de ce qui l'a fabriqué : la somme des sorties
valorisées au CUMP (Coût Unitaire Moyen Pondéré), divisée par la quantité
produite. Les comptes viennent de la chaîne article → rayon → défaut.

**Un garde-fou nouveau.** Chaque mouvement écrit sa paire équilibrée ou n'écrit
rien : une fabrication dont les matières s'imputent mais dont le produit fini ne
s'impute pas reste équilibrée au bilan et **fausse au compte de résultat**. Ce
cas précis — et lui seul — arrête désormais la validation avec le nom du compte
manquant. Un atelier qui n'a rien paramétré du tout fabrique sans écriture, ce
que rien ne lui interdit.

Les deux générateurs de données de démonstration — `SeedMassiveCommand` et
`seed_mega.php` — passaient par `decrementStock()` et par des écritures directes
dans `mouvements_stock`, hors de la porte unique. Leur bloc de production passe
par `StockService` : la balance de démonstration cesse d'être fausse.

Corrigé au passage : `ProductionControleur` initialisait les fiches de stock
d'un produit fini créé à la volée avec une colonne `quantite` qui n'existe pas
et n'est pas dans `$fillable` — la valeur passait à la trappe sans rien signaler.

- `tests/Feature/ProductionTest.php` — 16 tests.

#### Lot 6.2 — Le devis opposable — **TERMINÉ**

Le devis existait déjà comme étape de la vente — Devis → Bon de commande →
Facture — et ne touchait ni le stock, ni la comptabilité, ni la plateforme. Tout
cela était juste. **Mais il n'engageait personne**, et quatre manques
l'expliquaient :

| Manque | Ce qu'il produisait |
|---|---|
| **Aucune date de validité** | Un devis de janvier restait présentable en décembre, aux prix de janvier. Le client qui l'accepte a raison de le faire : rien n'y dit le contraire |
| **Aucune trace de l'acceptation** | Ni la date, ni le nom de qui a accepté. En cas de contestation, rien à opposer |
| **La conversion se rejouait** | `archived` disait qu'elle avait eu lieu sans dire en quoi, et n'empêchait pas la seconde : **le même devis produisait deux bons de commande**, donc deux livraisons et deux factures |
| **La pièce née héritait de la date de son aînée** | `replicate()` recopiait `date_vente` : une facture de juin issue d'un devis de janvier était **datée de janvier**, se rangeait dans la période de janvier et entrait dans la déclaration de TVA du mauvais mois |

**Ce que le lot pose.** Trois colonnes — `date_validite`, `date_acceptation`,
`accepte_par` — et une quatrième, `converti_en_id`, qui dit ce qu'une offre est
devenue. Trente jours de validité par défaut : l'usage commercial courant, et le
délai que retiennent les tribunaux quand l'offre est muette. Le jour du terme
est compris.

Une offre acceptée ou convertie **se relit, elle ne se réécrit pas** : c'est ce
qui fait la différence entre un document opposable et une note. La correction
passe par un nouveau devis, ce qui laisse les deux versions lisibles. Une offre
convertie ne se supprime pas non plus — elle fonde la pièce qui en découle.

Prolonger reste possible tant que l'offre n'a rien produit : c'est refaire
l'offre, donc un geste explicite et tracé. Une offre expirée ne s'accepte plus —
l'accepter après coup ferait croire à un engagement qui n'existe pas.

**Le terme figure sur le document remis**, non seulement dans la base : un bloc
de validité s'affiche sur les quatre modèles d'impression, et porte l'accord du
client dès qu'il est enregistré. Rien de tout cela ne touche à la certification :
un devis n'est ni normalisé, ni transmis, ni certifié, et le lot ne lit ni
n'écrit aucune colonne `fne_*`.

- `2026_08_12_000001_devis_opposable.php`
- `tests/Feature/DevisOpposableTest.php` — 36 tests, dont quatre sur ce que le
  client lit et deux sur le cloisonnement entre entreprises.

#### Lot 6.3 — Les lots et la péremption — **TERMINÉ**

`produits.date_peremption` porte **une seule date par article**. Une pharmacie
qui reçoit trois arrivages de paracétamol — mars, juin, novembre — n'en
enregistre qu'un : la saisie du troisième écrase les deux premiers, et les
boîtes de mars restent en rayon sans que rien ne les signale. Le même défaut
vaut pour un dépôt de boissons, une boulangerie, un magasin de cosmétiques.

| Manque | Ce qu'il produisait |
|---|---|
| **Une date par article** | Le troisième arrivage écrase les deux premiers |
| **Aucune traçabilité** | Un rappel de lot du fabricant est impossible à honorer : rien ne dit quel arrivage est parti chez quel client |
| **Aucun ordre de sortie** | Rien n'impose de servir d'abord ce qui périme le plus tôt ; la marchandise la plus ancienne reste au fond du rayon |
| **`bientotPerime()` était faux** | `diffInDays()` rend une différence **signée** : `-200 <= 30` est vrai, donc l'écran des rebuts annonçait **le catalogue entier** comme proche de la péremption. Une alerte qui crie tout le temps ne se lit plus |
| **Le formulaire ne sauvait pas** | `date_arrivee` et `date_peremption` figuraient sur la fiche article et **n'étaient jamais enregistrées** : l'écran les reprenait vides à la visite suivante |

**La structure.** Un lot est un arrivage : un numéro, une date, une quantité, sur
un site. `mouvement_lots` dit quels lots un mouvement a consommés — **le
mouvement reste un seul mouvement**, la comptabilité, le CUMP (Coût Unitaire
Moyen Pondéré) et le journal ne changent pas. Faire des lots une seconde
valorisation donnerait deux vérités sur la valeur du stock, qui divergeraient au
premier arrondi, et la balance ne saurait plus laquelle croire.

**FEFO, et non FIFO** — *First Expired, First Out*. Les deux règles coïncident
souvent, jamais toujours : un arrivage récent à date courte doit partir avant un
arrivage ancien à date longue, et le FIFO laisserait périmer le premier.

**Le refus de servir du périmé.** Vendre un produit périmé engage la
responsabilité du commerçant, et aucun écran ne rattrape cela après coup. La
marchandise périmée quitte le stock par le rebut, le retour fournisseur, la
contre-passation ou l'inventaire — jamais par la livraison. La vente le dit
**avant** d'écrire quoi que ce soit.

Le suivi s'active article par article : un sac de ciment n'a pas de date, et
imposer un numéro de lot à sa réception ferait perdre du temps sans rien
apporter. Le préavis suit l'article — trente jours conviennent à l'alimentaire ;
un médicament se retire des rayons bien plus tôt, un cosmétique bien plus tard.

Ce qui n'a pas de lot n'est pas bloqué : le stock a pu être posé avant
l'activation du suivi. La ventilation est alors partielle, et l'écart entre le
stock et la somme des lots dit ce qui reste à régulariser.

- `2026_08_13_000001_lots_et_peremption.php`
- `Lot`, `MouvementLot`, `LotService`
- `tests/Feature/LotsEtPeremptionTest.php` — 35 tests, dont cinq de simulation
  d'attaque : vente de périmé par la route, préavis démesuré tronqué en base,
  lecture des lots d'une autre entreprise.

#### Lot 6.4 — Les immobilisations et leur amortissement — **TERMINÉ**

**Rien n'existait.** Un camion, un four, un ordinateur achetés par l'entreprise
passaient en charge de l'exercice, ou ne passaient nulle part. Trois
conséquences, et la troisième coûte de l'argent :

- **le bilan était faux** — l'actif immobilisé, la classe 2, restait vide. Une
  entreprise qui possède un camion de dix millions présentait un bilan qui n'en
  portait pas trace ;
- **le résultat était faux** — un investissement passé en charge écrase le
  résultat de l'année où il est fait, et l'allège indûment les suivantes ;
- **la charge d'amortissement, déductible, n'était pas prise.** Une entreprise
  qui n'amortit pas **paie l'impôt sur un bénéfice qu'elle n'a pas.**

**Le plan se calcule d'avance**, à la mise en service — c'est lui que le
comptable présente au contrôle. C'est la **mise en service** qui déclenche
l'amortissement, non l'acquisition : un matériel acheté en novembre et installé
en janvier ne s'amortit pas sur novembre et décembre. La dernière annuité solde
le plan, sinon les arrondis laisseraient quelques francs non amortis et le bien
resterait indéfiniment au bilan pour ce reliquat.

Les écritures, en SYSCOHADA révisé — les numéros viennent du relevé OHADA du
dépôt, non d'une mémoire :

| Écriture | Débit | Crédit |
|---|---|---|
| **Dotation** | 681x | 28x |
| **Cession** — solde de l'amortissement | 28x | — |
| **Cession** — valeur comptable nette | 810000 | — |
| **Cession** — sortie du bien | — | 2x |
| **Cession** — le prix | 485000 | 820000 |

**La plus-value ne s'écrit pas** : elle apparaît d'elle-même comme différence
entre le 82 et le 81 au compte de résultat. L'inscrire doublerait le résultat de
cession — erreur qu'on retrouve dans beaucoup de logiciels.

**La dotation de l'exercice de sortie est due jusqu'au jour de la sortie.** Le
bien a servi ; l'omettre gonflerait la valeur nette, donc minorerait la charge
et **majorerait la plus-value, sur laquelle l'entreprise serait imposée**.

Une dotation ne se passe qu'une fois — `comptabilise_at` le garantit. La
repasser doublerait la charge et amortirait le bien au double de sa valeur, et
l'erreur ne se verrait qu'au bilan de l'année suivante. Une fiche dont une
dotation est passée ne se retouche plus.

**La seule convention d'usage du lot est isolée et nommée.** Le prorata temporis
se compte en jours sur une année commerciale de 360 jours, chaque mois valant 30
jours — usage OHADA courant. C'est le seul point qui ne vient pas d'un texte du
dépôt : il tient dans `AmortissementService::JOURS_PAR_AN`, pour qu'un cabinet
qui compte en mois entiers change une constante et non le service.
**Confirmé par le propriétaire du projet.**

**Le dégressif n'est pas calculé.** Ses coefficients relèvent d'un texte que le
dépôt ne contient pas, et les supposer donnerait un plan faux que rien ne
signalerait — c'est exactement l'écart qui a produit un timbre de quittance à
1,5 %, taux qui ne figure dans aucun texte.

- `2026_08_14_000001_immobilisations_et_amortissements.php`
- `Immobilisation`, `DotationAmortissement`, `AmortissementService`,
  `ImmobilisationControleur`, trois vues
- `tests/Feature/AmortissementTest.php` — 37 tests, dont dix par les écrans :
  code déjà pris, mise en service antérieure à l'acquisition, valeur résiduelle
  supérieure à la valeur d'acquisition, fiche engagée, sortie antérieure à la
  mise en service, et la fiche d'un bien d'une autre entreprise.

#### Lot 6.5 — Les emballages consignés — **TERMINÉ**

**Rien n'existait**, et c'est le quotidien d'un dépôt de boissons, d'un
distributeur de gaz, d'un grossiste en eau minérale — c'est-à-dire d'une part
considérable du commerce ivoirien.

| Manque | Ce qu'il produisait |
|---|---|
| **La consignation passait en vente, ou nulle part** | Une caisse consignée 2 000 francs gonflait le chiffre d'affaires de 2 000 francs que l'entreprise devra rendre. Ce n'est pas un produit, c'est **une dette** |
| **Rien ne disait ce qui est dehors** | Un dépôt ne savait pas combien de casiers dorment chez ses clients, ni depuis quand, ni chez qui |
| **Le non-retour ne se constatait pas** | La consignation gardée restait indéfiniment en dette au bilan alors qu'elle était devenue un produit |

Les comptes viennent du relevé OHADA du dépôt :

| Sens | Compte | Intitulé |
|---|---|---|
| Consigné **au client** | `419400` | Clients, dettes pour emballages et matériels consignés |
| Consigné **par un fournisseur** | `409400` | Fournisseurs, créances pour emballages et matériels à rendre |
| Gain à la reprise ou au non-retour | `707400` | Bonis sur reprises et cessions d'emballages |
| Perte sur ce qu'on ne rend pas | `622400` | Malis sur emballages |

**Une dette d'un côté, une créance de l'autre** : les confondre met le bilan à
l'envers. Chez le fournisseur, tout s'inverse — ce qu'on ne rend pas devient un
*mali*, une charge, et non un boni.

Les retours partiels sont la règle : un client rend huit casiers sur dix et
garde les deux autres. La reprise à prix réduit laisse un boni — c'est ce qui se
pratique quand l'emballage revient abîmé. Rembourser **plus** que le prix
consigné est refusé : l'entreprise rendrait plus qu'elle n'a reçu, et perdrait
de l'argent sans qu'aucune ligne ne le dise.

**Le service n'établit aucune facture, et c'est délibéré.** Le non-retour est
une vente, soumise à la TVA et à la certification de la plateforme : elle passe
par l'écran de vente ordinaire, dont la conformité est acquise et **gelée**.
Fabriquer ici une seconde route vers la FNE remettrait cette conformité en jeu
pour un gain nul. Le service constate le boni en comptabilité, et l'écran
renvoie l'utilisateur vers la facture pour la part fiscale.

- `2026_08_15_000001_emballages_consignes.php`
- `Consignation`, `ConsignationService`, `ConsignationControleur`, une vue
- `tests/Feature/ConsignationTest.php` — 35 tests, dont sept par les écrans :
  remboursement supérieur au prix consigné tenté par la route, reprise de plus
  que ce qui est dehors, consignation sans tiers, et la consignation d'une autre
  entreprise.

#### Lot 6.6 — Les modèles d'importation — **TERMINÉ**

L'import existait pour cinq modules. Quatre défauts, dont deux arrêtaient net
une migration :

| Défaut | Ce qu'il produisait |
|---|---|
| **Une ligne plus longue que l'en-tête tuait tout le fichier** | `array_combine` lève une erreur dès que les deux tableaux n'ont pas la même taille. **Un simple point-virgule en fin de ligne suffisait** — et Excel comme LibreOffice en produisent. Le fichier entier partait en « Erreur critique », sans dire quelle ligne |
| **`firstOrCreate(['email' => …])` cherchait sur l'adresse seule** | L'adresse est unique sur toute la plateforme : celle d'un autre inscrit faisait que rien n'était créé, et **la ligne comptait pour un succès**. L'administrateur annonçait un accès à un salarié qui ne pourrait jamais se connecter. C'était aussi un **oracle d'existence** silencieux et gratuit : importer une liste d'adresses et lire le compteur suffisait à savoir lesquelles sont inscrites |
| **Un service ne pouvait pas s'importer** | `prix_achat > 0` était exigé de tous. Un cabinet comptable, dont tous les articles sont des missions, ne passait aucune ligne |
| **Le modèle des articles portait douze colonnes** | La fiche en compte deux fois plus. Stock d'ouverture, comptes de stock, suivi par lot, consignation : tout se ressaisissait fiche par fiche après l'import |

**Deux modèles nouveaux.** `stock-initial` alimente un catalogue déjà en place,
site par site et lot par lot ; `immobilisations` reprend un parc avec son
antériorité et établit chaque plan. Le stock passe par `StockService`, la porte
unique — un stock posé à côté n'aurait ni trace au journal, ni valeur au bilan —
et le motif retenu est l'**inventaire** : une ouverture est un comptage, pas une
réception, il n'y a pas de fournisseur derrière.

**L'import des immobilisations ne passe aucune dotation en comptabilité.** Il
établit le plan ; c'est la clôture qui écrit. Passer ici des dotations
antérieures produirait des charges sur des exercices déjà arrêtés.

Corrigé aussi : les en-têtes se lisent quels que soient la casse, les accents et
les doublons ; les nombres à la française — « 12 000,50 », dont `(float)`
rendait **12** — se lisent ; les dates acceptent jj/mm/aaaa comme aaaa-mm-jj ; et
**le taux de TVA ne se rattrape plus en silence.** Une liste `[0, 9, 18]`
recopiée dans l'import aurait dérivé de la source ; c'est `Produit::TAUX_TVA_DGI`
qui fait foi, et un taux hors barème est refusé plutôt que ramené à 18 %.

#### Le défaut du lot 6.4 que ce lot a mis au jour

Un test d'import a fait tomber `AmortissementService::etablirLePlan()`. Pour un
bien dont la durée vaut zéro — un terrain, un fonds de commerce —, la règle « la
dernière annuité solde le plan » s'appliquait à l'unique exercice du parcours et
écrivait une dotation **égale à la valeur entière du bien** : un terrain de 25
millions passait 25 millions en charge.

**Le défaut ne se voyait pas sur une mise en service au 1er janvier** — ce
jour-là, la borne de fin tombe l'année précédente et la boucle ne s'exécute pas
du tout, ce qui est exactement le cas que le test du lot 6.4 couvrait. Un plan
vide est désormais rendu dès que la durée ou la base amortissable est nulle, et
deux tests verrouillent les deux situations.

- `tests/Feature/ImportTest.php` — 36 tests, dont sept de simulation d'attaque :
  adresse d'une autre entreprise, rôle `superadmin` glissé dans le fichier,
  `entreprise_id` injecté dans une colonne, et stock d'ouverture posé sur
  l'article d'un concurrent.

### Lot 7 — La vitrine — **INFRASTRUCTURE TERMINÉE, CONTENU EN ATTENTE**

Landing page, documentation, politique, présentation de DC-Knowing et de ses
produits, écran superadmin de gestion de la vitrine.

Le contenant est livré ; **le contenu ne l'est pas, et ne peut pas l'être
d'ici.** Le texte d'une vitrine engage l'entreprise qu'elle présente : il vient
de son propriétaire, jamais d'un exemple laissé là. Une vitrine vide affiche
une page d'attente honnête plutôt que du faux texte qui finirait en production
le jour où personne ne penserait à le remplacer.

Ce qui existe :

| Élément | Détail |
|---|---|
| Deux tables | `vitrine_sections` et `vitrine_cartes`, cartes en cascade |
| Cinq gabarits | bandeau, colonnes, liste, tarifs, texte — un gabarit inconnu est refusé |
| Page publique | `/presentation`, route `vitrine`, **hors du groupe `guest`** : un connecté la lit aussi |
| Écran superadmin | création, modification, ordre, publication réversible, cartes avec image |
| Publication | une section **naît hors ligne** : publier est un geste délibéré |
| Habilitation | `gestion_vitrine`, accordée aux superadministrateurs en place par migration — le contrôle ferme par défaut, sans elle l'écran serait refusé à tout le monde le jour de sa mise en ligne |
| Liens | `http(s)://` ou chemin interne `/…` seulement : un `javascript:` déposé là s'exécuterait chez chaque visiteur |
| Épreuves | `tests/Feature/VitrineTest.php` — 19, dont 3 simulations d'attaque |

**La vitrine est branchée — 15/08/2026.** Elle existait à `/presentation`,
mais **rien n'y menait** : la racine conduisait le visiteur droit au
formulaire de connexion, et il fallait connaître l'adresse pour lire la
présentation — le contraire d'une vitrine. `/` la sert désormais à qui n'est
pas connecté ; `/presentation` reste valable.

L'état d'attente porte les deux liens qui manquaient — se connecter, créer un
compte. Sans eux, un visiteur arrivé avant la publication n'avait nulle part
où aller.

**La vraie page d'accueil — 15/08/2026.** La première version savait afficher
des cartes en colonnes ; ce n'était pas une page de présentation. Elle a été
refaite :

| Élément | Détail |
|---|---|
| Neuf dispositions | bandeau, colonnes, liste, **produits**, **équipe**, **chiffres**, **média**, tarifs, texte |
| Entrée au défilement | `IntersectionObserver`, une observation par élément, décalage progressif entre les cartes |
| Mouvement réduit | `prefers-reduced-motion` respecté en CSS **et** en JavaScript — tout s'affiche d'emblée |
| La facture qui part à la DGI | entièrement dessinée en CSS : ondes, flottement, piste de transmission, code QR, pastille « Normalisée ». Aucune image à charger |
| Médias | une image ou une vidéo par section, fichier déposé (20 Mo) ou adresse. La vidéo est `muted`, sans quoi le navigateur refuse la lecture automatique |
| Fonds | clair, blanc, sombre — c'est l'alternance qui découpe la page à l'œil |
| Menu | ancres vers les sections, repliable sous 700 px, se referme derrière soi |
| Responsive | trois paliers ; les grilles passent de 4 à 2 à 1 colonne |

**Le semeur `VitrineSeeder` pose la charpente et les textes dictés par le
propriétaire** : les six applications — Selflow, Comptaflow, RHFlow, LegalFlow,
Agent-AI, CGA-Connect —, la fiche du développeur, celle du cabinet, et les
deux entrées documentation et politique. Il passe par `firstOrCreate` sur
chaque clé : le relancer après une saisie n'efface rien, ce qui permet de le
laisser dans `DatabaseSeeder`.

**Ce qui reste vide, et pourquoi.** Photos, vidéos, noms des autres membres :
aucun n'a été donné. Et trois descriptions se réduisent à leur domaine —
RHFlow, LegalFlow, Agent-AI — parce que c'est tout ce que leur nom permet
d'affirmer. **Elles sont à relire.**

La présentation de DC-Knowing ne porte que ce que le propriétaire a dit :
cabinet comptable, et M. Keyman Constant directeur général. Une recherche
publique ne trouve la maison que dans la liste 2023 des Centres de Gestion
Agréés de la DGI, sous un autre nom de responsable — rien qui permette
d'écrire son histoire sans l'inventer.

### Les accès délégués — **TRANCHÉ ET LIVRÉ**

`admin_secondaire` et `responsable_pdv` n'étaient rattachés à aucun espace :
`role:admin` compare à l'identique, et la racine les renvoyait dans la boucle
de redirection. La question restait ouverte de savoir s'il fallait les garder.

**Décision du propriétaire du projet, 15/08/2026 :** ce sont des **accès
délégués**. « C'est comme si je veux déléguer mon travail, donc je crée un
accès pour une autre personne pour avoir accès à mon espace. » Le même espace
que le propriétaire, avec les habilitations qu'il accorde.

Deux corrections, et la seconde est la plus importante :

- **`role:admin` accepte désormais les rôles délégués.** Le middleware dit
  dans quel espace on travaille ; `habilitation`, qui s'exécute juste après et
  ferme par défaut, dit ce qu'on y fait. La racine les conduit au tableau de
  bord d'administration ;
- **`aHabilitation()` rendait `true` pour tout à `admin_secondaire`**, au même
  titre que le propriétaire. Déléguer revenait donc à **céder l'entreprise
  entière** : le compte créé « pour aider aux ventes » atteignait la
  comptabilité, les paramètres fiscaux, et l'écran qui distribue les droits —
  d'où il pouvait s'en accorder d'autres, ou en retirer au propriétaire. Seuls
  le superadministrateur et le propriétaire ont tout.

**Conséquence à connaître :** un compte délégué sans habilitation ne voit
rien, et reçoit un 403 (Forbidden — accès interdit) explicite. C'est le sens
d'un contrôle qui ferme par défaut ; les droits se cochent depuis l'onglet des
habilitations, écran du personnel. Les comptes `admin_secondaire` existants
perdent leur accès total : il faut leur accorder ce qu'ils doivent avoir.

Neuf épreuves dans `AiguillageRacineTest`.

### Lot 8 — Stabilisation

Identifiants opaques dans les URL, habilitations, limitation de débit, un
scénario de bout en bout par combinaison de modules.

#### Lot 8.1 — Les habilitations ferment par défaut — **TERMINÉ**

Le dictionnaire vivait dans le middleware, et la vérification s'écrivait :

```php
if (isset($correspondances[$route])) { … }
```

**Une route absente du dictionnaire passait donc sans contrôle.** Ce n'était pas
une décision, c'était un oubli qui s'aggravait à chaque lot : au moment de
l'audit, **quatre-vingt-huit routes** n'y figuraient pas.

**Ce qui était réellement atteignable, et ce qui ne l'était pas.** L'espace du
caissier compte vingt-six routes ; **neuf d'entre elles** étaient dans les
quatre-vingt-huit, et un caissier n'ayant que `nouvelle_vente` pouvait donc les
emprunter : transformer une commande en facture, enregistrer l'acceptation d'un
client, prolonger une offre, et surtout **créer puis valider des bons de
livraison — qui font sortir la marchandise du stock**. Le reste des
quatre-vingt-huit vit sous `admin.`, derrière `role:admin`, et n'était pas
atteignable ; ce qui les rendait dangereuses n'est pas ce qu'elles ouvraient
hier, mais qu'elles se seraient ouvertes sans bruit le jour où l'espace du
caissier se serait élargi.

**Le sens est inversé : ce qui n'est pas classé est refusé.** Le classement vit
désormais dans `App\Modules\Authentification\Regles\Habilitations`, en deux
tableaux — `PAR_ROUTE` et `OUVERTES`, chaque route ouverte portant sa raison
écrite. Et **le test qui compte échoue tant qu'une route nouvelle n'a pas été
rangée** : la dérive devient impossible au lieu d'être corrigée une fois de plus
dans six mois. Il a d'ailleurs immédiatement trouvé deux routes
`superadmin.referentiel.*` que le dictionnaire d'administration ignorait aussi.

#### L'adresse écrite en dur

```php
if ($utilisateur->email === 'superadmin@gmail.com') return $next($request);
```

Elle n'était pas exploitable — `role:superadmin` s'exécute avant — mais elle
publiait dans le dépôt **l'identité du compte le plus puissant de la
plateforme**, ce qui suffit à en faire la cible de toute tentative. Elle est
retirée.

Le privilège devient une **donnée** : `Habilitations::PLATEFORME` porte les six
habilitations d'administration, les semeurs les attribuent au compte principal,
et une migration les donne aux superadministrateurs déjà en place — sans quoi ils
se retrouveraient enfermés dehors au premier déploiement, personne ne pouvant
leur rendre leurs droits puisque ce sont ces écrans-là qui les distribuent. La
migration ne touche que les comptes dont la colonne est vide : un
superadministrateur volontairement restreint garde sa restriction.

- `App\Modules\Authentification\Regles\Habilitations`
- `2026_08_16_000001_habilitations_des_superadministrateurs.php`
- `tests/Feature/HabilitationsTest.php` — 17 tests.

#### Lot 8.2 — Les limites de débit — **TERMINÉ**

La connexion comptait ses échecs — cinq essais par couple adresse/adresse IP, et
c'était juste. **Tout le reste était libre.**

| Porte | Ce qui n'était borné nulle part |
|---|---|
| **Les 51 routes d'API** | **Le groupe `api` n'existait pas.** Les modules posent leurs routes avec `Route::middleware('api')`, mais `withRouting()` n'ayant pas de volet `api`, le groupe n'était jamais défini : l'authentification par jeton — une chaîne dans une colonne — pouvait être éprouvée sans compter |
| **`api/external/*`** | **La porte la plus précieuse de l'application** : aucune authentification, un secret partagé, et `list-companies` qui rend **toutes les entreprises de la plateforme avec leur administrateur**. Le secret est bien comparé en temps constant depuis le lot 5 — mais un secret se devine, et rien ne comptait les essais |
| **La réinitialisation de mot de passe** | Demander un lien envoie un courriel : on inonde une boîte, on épuise le quota d'envoi, et l'on apprend au passage quelles adresses existent |
| **L'import** | Un fichier de cinq mégaoctets, lu ligne à ligne, qui écrit articles, stock, immobilisations et comptes |
| **La normalisation par lot, les stickers, les tests de connexion** | Ils appellent la plateforme de la DGI et Comptaflow. Les marteler expose l'entreprise à voir **sa propre clé** ralentie ou coupée : la conséquence est chez elle, pas chez nous |

**Le principe des clés.** Une limite se compte par **acteur** — l'utilisateur
authentifié, l'adresse IP sinon — et non par route : compter par route
laisserait un même acteur épuiser trente portes voisines l'une après l'autre
sans jamais franchir une limite. La réinitialisation porte deux bornes : l'une
par acteur, l'autre par adresse IP, qui seule arrête le balayage d'adresses
électroniques.

Les limiteurs sont déclarés dans un fournisseur dédié, chargé **avant** celui
des modules : `throttle:api` sur une route dont le limiteur n'est pas déclaré
lève une erreur au premier appel, non au démarrage — le défaut ne se verrait
qu'en production, sur la première requête. Un test le vérifie pour chacun.

Les épreuves les plus importantes sont **de comportement, non de
configuration** : c'est la réponse du serveur qui fait foi. Soixante-dix appels
à une route d'API finissent bornés ; vingt-cinq tentatives de secret sur la
synchronisation externe aussi ; et un caissier qui enchaîne quarante ventes
n'est pas arrêté.

- `App\Providers\LimitesDeDebit`
- `tests/Feature/LimitesDeDebitTest.php` — 15 tests.

#### Lot 8.3 — L'oracle de volume, et les identifiants opaques — **TERMINÉ**

**Le cloisonnement tenait.** Les soixante-cinq gardes d'appartenance faisaient
leur travail, et aucune donnée d'autrui n'était rendue — l'audit statique n'a
relevé que des faux positifs, `AchatControleur` passant par un helper partagé
que la recherche ne reconnaissait pas, et les routes `superadmin.` agissant sur
toutes les entreprises par construction.

**Mais ces gardes répondaient 403 là où une pièce inexistante répond 404**, et
la différence se lit. Les identifiants étant séquentiels, il suffisait de
demander `/admin/ventes/facture/1`, `/2`, `/3` … et de compter les 403 pour
connaître **le nombre de factures de toute la plateforme** — puis, en
recommençant une semaine plus tard, son rythme de croissance. Ce n'était pas une
faille d'autorisation, c'était une **fuite de volume** ; et pour une plateforme
vendue à des entreprises concurrentes, le volume est une information
commerciale.

Soixante-cinq gardes converties, dans dix-huit contrôleurs. Une pièce qui n'est
pas la vôtre répond désormais comme tout ce qui n'existe pas.

**Le 404 vaut pour l'appartenance, non pour le droit.** Dire à un caissier
« introuvable » sur un écran qui existe et que son administrateur peut lui
ouvrir le laisserait chercher une panne là où il n'y a qu'un droit manquant :
les refus d'habilitation restent des 403, et un test le vérifie.

Un second test empêche la dérive : il relit les contrôleurs et échoue si une
garde d'appartenance neuve est écrite avec un 403.

##### Les identifiants opaques — faits

Le 404 supprimait l'oracle, non le besoin d'identifiants opaques : une adresse
qui porte `4213` dit encore quelque chose à qui la voit passer — dans un courriel
transféré, une capture d'écran, un billet d'assistance, l'historique d'un
navigateur partagé.

**Le propriétaire a tranché pour l'identité unique**, et signalé que le projet
est encore en développement : aucune donnée réelle, donc aucune période de
compatibilité à ménager. Le changement est donc net.

| Décision | Raison |
|---|---|
| **La clé primaire ne change pas** | L'entier reste ce qui porte les jointures, les index et les clés étrangères, où il est plus rapide et plus compact |
| **`getRouteKeyName()` vaut pour le web et l'API** | Deux identités — le numéro sur le mobile, l'`uuid` sur le web — auraient rendu impossible de rapprocher un journal du serveur, un billet d'assistance et une capture d'écran. Et la moitié du problème serait restée entière pour toujours |
| **L'identifiant n'est pas `fillable`** | Le trait le pose lui-même à la création : une requête ne peut donc pas choisir l'identifiant d'une ressource, ni le connaître avant de la créer |
| **L'API publie l'`uuid` à côté de l'`id`** | L'application mobile construit ses adresses depuis ce que l'API rend : sans l'identifiant dans la charge utile, elle n'a rien pour désigner une ressource |

Dix-neuf modèles, dix-neuf tables. Neuf adresses construites dans les vues avec
`$piece->id` et trois construites en JavaScript ont été reprises : elles
généraient l'entier là où la route attend l'identifiant, et **le défaut ne se
serait vu qu'au clic**.

**Un défaut trouvé en chemin.** `replicate()` recopiait l'`uuid` : la contrainte
d'unicité refusait l'enregistrement — un bon de commande ne pouvait plus naître
d'un devis — et si elle ne l'avait pas refusé, **l'adresse du devis aurait
désigné sa commande**, ce qui est exactement ce que l'identifiant sert à
empêcher. L'exclusion est posée dans le trait, non dans les appelants : un
`replicate()` écrit demain ailleurs hériterait sinon du même défaut.

Un test relit les vues et échoue si une adresse est construite avec un numéro de
ligne ; un autre vérifie que chaque modèle désigné dans une adresse porte bien
son identifiant et sa colonne.

- `App\Modules\Admin\Regles\Cloisonnement`,
  `App\Modules\Admin\Modeles\Concerns\IdentifiantOpaque`
- `2026_08_17_000001_identifiants_opaques.php`
- `tests/Feature/CloisonnementTest.php` — 11 tests ;
  `tests/Feature/IdentifiantOpaqueTest.php` — 31 tests.

#### Lot 8.3 bis — La page de panne — **TERMINÉ**

Laravel affichait sa propre page de trace. Sur un écran de caisse, un
utilisateur voyait le nom des fichiers du serveur, les versions des
bibliothèques et le contenu des variables : **illisible pour lui, et trop
lisible pour qui passait par là** — un chemin absolu dit le système
d'exploitation et l'arborescence du déploiement, une version de bibliothèque dit
quelles failles connues essayer.

La page porte désormais le message d'attente demandé, une **référence** à donner
au service informatique, et le détail technique **replié**, qu'on ouvre d'un
clic. Le repli est un `<details>` : il s'ouvre sans une ligne de script et
fonctionne même si le navigateur en refuse.

**La référence se calcule depuis l'endroit exact où la panne s'est produite** —
type, fichier, ligne. Deux occurrences du même défaut portent donc le même
numéro, ce qui permet de les regrouper, et un défaut nouveau se distingue tout
de suite d'un défaut connu. Elle tient en trois groupes courts (`SF-260816-A3F9C1`),
dictables au téléphone, et figure aussi dans le courriel d'alerte : c'est par
elle que les deux bouts se rejoignent.

**Le fond est dessiné dans la page**, en SVG et en dégradés, à la palette de
l'application — le bleu royal `#002B5C`, le gris-bleu `#F4F6F9`, la police
Inter. Aucun fichier à déployer, aucune requête à faire : le jour où le serveur
va mal est le pire moment pour dépendre d'une image qui doit se charger.

**La suite des appels est visible de tous** — décision du propriétaire. Les
chemins sont ramenés à la racine du projet : la pile dit quel fichier a appelé
quel autre, sans dire sous quel compte le serveur tourne ni où le projet est
installé. Un bouton copie tout le détail avec sa référence, puisque le recopier
à la main depuis un écran de caisse n'arrive jamais.

- `resources/views/errors/500.blade.php`, `App\Exceptions\Panne::reference()`
- `tests/Feature/PageDePanneTest.php` — 12 tests.

#### Le tableau de bord général — variable manquante, corrigé

`AdminControleur::tableauDeBordGeneral()` calculait `$totalVentesHTPeriode`
pour en tirer la marge brute et le taux de marge, mais oubliait de la
transmettre à la vue dans le `compact(...)` final. La carte « CA HT » de
`/admin/general` levait donc une erreur 500 (*Internal Server Error* —
erreur interne du serveur) dès le premier chargement, sur toute entreprise —
et rien ne l'avait couvert : aucun test ne touchait cet écran.

- `app/Modules/Admin/Controleurs/AdminControleur.php`
- `tests/Feature/TableauDeBordGeneralTest.php` — 1 test (nouveau : l'écran
  n'était couvert par rien avant).

#### Le déversement Comptaflow — du hook synchrone à la file d'attente

`EcritureComptable::booted()` appelait Comptaflow en HTTP direct dans son
hook `created()` : chaque vente, achat ou mouvement de stock qui produit une
écriture attendait la réponse de Comptaflow — jusqu'à 3 secondes de délai
réseau — avant de rendre la main à l'utilisateur. Un Comptaflow lent ou
indisponible ralentissait donc la caisse elle-même, sur toute entreprise
liée.

L'appel part désormais par `App\Jobs\DeverserEcritureComptaflow`
(`ShouldQueue`, 3 tentatives, 10 secondes de délai entre chacune) — la
clé d'idempotence `cle_selflow` rend le renvoi automatique sans risque de
doublon. Le rattrapage par lot (`php artisan selflow:sync-ecritures`) reste
le filet de sécurité pour ce qui échouerait encore après ces tentatives.
Format du payload et clé d'idempotence inchangés.

- `app/Jobs/DeverserEcritureComptaflow.php`
- `app/Modules/Admin/Modeles/EcritureComptable.php`
- `tests/Feature/PasserelleComptaflowTest.php` — 2 tests ajoutés (11 au
  total) : le déversement part en file, une entreprise non liée n'y met
  rien.

#### Lot 8.4 — Un scénario de bout en bout par combinaison de modules — **TERMINÉ pour les combinaisons atteignables**

`VerifierModulesActifs` ferme les écrans d'un module que l'entreprise n'a pas
souscrit — mais n'était couvert par **aucun test**, dans un sens comme dans
l'autre. Rien ne garantissait que le blindage marchait vraiment, ni qu'une
entreprise à modules réduits pouvait mener un cycle complet avec ce qu'elle
a réellement activé.

Deux choses désormais vérifiées :

- **le blindage** : un module absent de `modules_actifs` ferme ses écrans
  (403 — *Forbidden*, accès interdit), un module présent les ouvre, et le
  superadmin traverse le contrôle lui-même (c'est `role:admin`, en amont,
  qui lui ferme `/admin/*` — pas ce middleware) ;
- **la combinaison « Services »** — une entreprise sans module `stock` ni
  `achats`, qui vend une prestation de type `service`. `estStockable()`
  renvoie faux pour ce type : la vente ne crée aucun mouvement de stock,
  quel que soit l'état du module, et pose tout de même son écriture
  comptable puisque `comptabilite` reste actif.

La combinaison « Commerce » (vente + stock + achats + comptabilité
ensemble) était déjà couverte par `CycleStockTest` et `BalanceTest` — elle
n'est pas dupliquée ici.

**La combinaison « Production »** (production + stock + ventes, sans
achats) est vérifiée de bout en bout : un atelier reçoit sa matière première
sans passer par un achat (le module est éteint), la fabrication consomme la
matière et pose son écriture, le produit fini entre en stock, la vente le
sort et pose la sienne — et l'écran `achats` reste fermé pendant tout le
cycle.

**Une anomalie trouvée en écrivant le scénario B2B.** Contrairement à
`ventes`, `achats`, `stock`, `production` et `comptabilite`, le groupe de
routes `admin.b2b.*` ne porte **aucun** middleware `modules:b2b` : une
entreprise dont `modules_actifs` ne contient pas `b2b` atteint quand même
ces écrans, du moment qu'elle a `ventes` ou `achats`. Le menu fait la même
chose — les liens B2B sont rangés sous les sections Ventes et Achats, pas
sous un module propre. `b2b` figure pourtant dans
`Entreprise::TOUS_LES_MODULES`, comme s'il s'agissait d'un module
souscriptible à part. Non corrigé : c'est une décision de produit (le B2B
est-il un module à part, ou une fonctionnalité incluse dans ventes/achats ?),
pas un bogue technique évident. Un test verrouille le comportement actuel
pour qu'un futur changement soit délibéré — voir section 6, sous-section
B2B.

**Hors de portée pour l'instant** : la combinaison « BTP/chantiers ». Les
modules `chantiers` et `cycles` figurent dans `Entreprise::TOUS_LES_MODULES`
mais **aucune route, aucun contrôleur ne les implémente** — il n'y a rien à
scénariser tant que ces modules ne sortent pas du référentiel.

- `tests/Feature/ModulesActifsTest.php` — 6 tests.

### Lot 9 — Ce que le propriétaire a relevé — **TERMINÉ**

Quatre points signalés dans un même message, le 21 août. Aucun n'était couvert
par une épreuve : c'est pour cela qu'ils vivaient là depuis le début.

#### Lot 9.1 — Les écritures de vente — **TERMINÉ**

Le propriétaire écrit : « les écritures sont mal passées, prenons le cas d'une
écriture de vente avec TVA, normalement on doit avoir 3 lignes — 706/701 crédit,
4432 TVA crédit, 4478 timbre quittance crédit, 411 débit, et si c'est réglé
directement on fait le règlement. Ou bien je me trompe ? »

**Il ne se trompait pas, et le défaut était plus large que ce qu'il décrivait.**

| Défaut | Ce qu'il produisait |
|---|---|
| **La vente comptant ne passait pas par le 411** | Une seule opération « caisse contre produits ». Le compte du client ne bougeait jamais sur ses achats comptant, **le numéro de tiers n'était transmis à Comptaflow sur aucune de ces ventes** — l'écriture y retombait sur le seul compte collectif — et le journal des ventes, celui qui justifie le chiffre d'affaires en cas de contrôle, ne les contenait pas |
| **Le droit de timbre n'entrait dans aucune écriture** | Le client le payait, `net_a_payer` le comptait, la facture l'imprimait, la plateforme le certifiait — mais **la caisse était débitée de moins que ce qui y était réellement entré**, et la dette envers l'État n'apparaissait nulle part |
| **Toute la TVA collectée partait en 4431** | SYSCOHADA distingue la marchandise (4431), la prestation de services (4432) et les travaux (4433). Pour un garage qui vend des pièces et facture de la main-d'œuvre, la déclaration était fausse |

La facturation passe désormais **toujours** par le compte client, pour le net à
payer — TTC fiscal, taxes parafiscales et timbre compris — et le règlement fait
l'objet d'une opération distincte. La TVA se ventile ligne à ligne d'après la
racine du compte de produit ; l'écart d'arrondi est reporté sur le compte le
plus chargé, parce que **c'est le montant de la pièce qui fait foi** — c'est lui
que la plateforme certifie.

**Quatre comptes manquaient au plan des entreprises**, dont le `447000` que le
service imputait déjà sans qu'il figure nulle part : la balance affichait un
numéro sans intitulé. Ils entrent au référentiel (38 comptes communs au lieu de
34) et une migration les pose aux entreprises existantes.

Le timbre reste lu depuis `TimbreQuittanceService`, qui n'est pas touché : le
barème de l'article 873 est gelé.

- `ComptabiliteService::genererEcrituresVente()`, `compteTvaCollectee()`, `accorderTva()`
- `2026_08_23_000001_comptes_de_taxes_collectees.php`
- `tests/Feature/EcrituresVenteTest.php` — 14 tests, dont **six échouent contre
  l'ancien code**, exactement sur les trois défauts.

#### Lot 9.2 — Le domaine d'activité — **TERMINÉ**

« Mets à jour la page `/inscription` car elle affiche l'ancien choix de saisie. »

**Trois listes écrites en dur cohabitaient**, et aucune ne correspondait aux
douze catégories du référentiel :

| Écran | Ce qu'il proposait |
|---|---|
| `/inscription` | dix valeurs — Commercial, Industriel, Agro-industrie, Finance… |
| Paramètres de l'entreprise | douze autres — Agricole, Artisanat, BTP / Construction… |
| Superadministrateur (création, modification, validation) | les mêmes douze |
| **Souscription, étape 1** | **les vraies** — Commerce, E-commerce, Production… |

Une entreprise cochait donc « Commercial » à l'inscription pour choisir
« Commerce » à l'écran suivant. Et l'écran « secteurs ↔ modules » du
superadministrateur rangeait sa configuration sous des clés qu'aucune entreprise
ne portait : **elle ne servait jamais**.

Les cinq écrans et les validations lisent désormais `Categorie::domaines()`. La
sortie libre « Autre » reste offerte — le référentiel couvre douze domaines, il
n'en couvrira jamais treize.

- `Referentiel\Categorie::domaines()`, `Categorie::AUTRE`
- `tests/Feature/DomainesActiviteTest.php` — 7 tests.

#### Lot 9.3 — Le bouton « Configuration » — **TERMINÉ**

« Ajoute un bouton *configuration* dans les paramètres pour pouvoir revenir au
niveau de la configuration, compléter son domaine et autre, **sans changer ce
qui a été coché**. »

Le bouton seul aurait été pire que rien. **Le parcours ne lisait que la
session** : y revenir après une reconnexion — donc toujours — affichait tout
décoché. Le domaine à rechoisir, les métiers oubliés, et surtout **les modules
tous cochés**, si bien que valider l'étape 3 rouvrait ce que l'utilisateur avait
volontairement fermé.

Les choix se relisent en base — métiers souscrits, domaine du premier d'entre
eux, modules actifs — et la session ne fait que les compléter pendant le
parcours. Souscrire deux fois ne double ni les rayons ni les articles : le
service l'écartait déjà.

- `SouscriptionControleur::choix()`, `choixDejaRetenus()`
- Bouton « Configuration » dans les paramètres, bouton « Quitter » dans le parcours
- `tests/Feature/ParcoursSouscriptionTest.php` — 8 tests de plus, dont trois
  échouent contre l'ancien code.

#### Lot 9.4 — Le sens de la passerelle — **CÔTÉ SELFLOW TERMINÉ**

« Selflow ne fait que déverser ses données dans Comptaflow et non construire sur
Comptaflow. Chaque entreprise Selflow avec ses données se déverse dans Comptaflow
comme une importation ; Comptaflow ne fait que recevoir si la liaison existe.
Selflow doit avoir par défaut ses comptes, ses codes journaux et les tiers
divers. »

**Le code faisait exactement l'inverse.** `synchroniserDepuisComptaflow()`
appelait Comptaflow, **recevait** son plan comptable, ses codes journaux et ses
tiers, les recopiait dans Selflow — puis **supprimait** toute ligne Selflow
marquée `source = comptaflow` absente de la réponse. Une entreprise dont le
comptable n'avait pas encore rempli son plan **se retrouvait dépouillée du
sien**, sans que rien ne le lui dise.

Ce que le propriétaire demande par ailleurs est déjà vrai : le trousseau donne à
chaque entreprise, dès sa création, ses 38 comptes, ses 10 journaux et ses deux
tiers de passage — `410000` client divers, `400000` fournisseur divers — sans
rien demander à personne.

La méthode est retirée. `DeversementReferentielService` envoie le référentiel
**sous les colonnes exactes des modèles d'import de Comptaflow**, pour que le
déversement emprunte la logique d'import déjà écrite plutôt qu'une seconde voie
à maintenir. Ce que ces colonnes ne portent pas — téléphone, adresse, NCC —
voyage à côté, sans contrôle, puisque rien de comptable n'en dépend.

Ne partent pas : les comptes et journaux **archivés**, qui réapparaîtraient dans
les listes de Comptaflow sans que personne sache pourquoi ; et les tiers **sans
numéro**, qui s'y rangeraient sous une chaîne vide.

**Ce qui reste chez Comptaflow**, hors de portée depuis ce dépôt : écrire
`POST /api/external/referentiel/deverser`, qui crée le plan comptable, les codes
journaux et les tiers **à partir de ceux de Selflow quand Comptaflow est vide**,
et qui n'écrase ni ne supprime rien quand il ne l'est pas. La consigne complète —
charge utile, ordre de traitement, contrôle du secret, amorçage — est dans
`PASSERELLE-COMPTAFLOW/RECEVOIR-LE-REFERENTIEL.md`. En attendant, le déversement
échoue proprement et le dit à l'utilisateur.

- `DeversementReferentielService`
- `tests/Feature/DeversementReferentielTest.php` — 13 tests.

#### Lot 9.5 — Qui configure la FNE — **TERMINÉ**

Le propriétaire tranche : « **seul le superadmin gère les clés API, seul le
superadmin gère tout ce qui concerne la configuration de la FNE**, et non les
entreprises ; les entreprises offrent uniquement certaines informations. »

L'essentiel était déjà en place — l'entreprise ne voit jamais sa clé, seulement
un statut — mais **un réglage échappait à la règle**, et pas le moins cher.

**Le timbre de quittance.** Il vivait dans les paramètres de l'entreprise, sous
une étiquette « Informatif » qui promettait que « cocher ou décocher ici ne
change aucun montant ». C'était faux, et de plus en plus faux :

- `TimbreQuittanceService::estApplicable()` lit cette colonne pour décider si le
  droit est dû ;
- `net_a_payer` l'ajoute au TTC, et c'est ce total que la facture imprime ;
- depuis le lot 9.1, il commande aussi le débit du compte client et le crédit du
  `447800`.

Coché à tort, il faisait **payer au client un droit que la plateforme ne
retenait pas** ; décoché à tort, l'entreprise le payait de sa poche. Et la case
était à la portée de n'importe quel administrateur d'entreprise.

Le réglage rejoint le tableau FNE du superadministrateur, avec les clés.
L'entreprise continue de **voir** son état — le retirer sans rien dire serait
pire : elle doit pouvoir constater un désaccord avec son espace FNE et le
signaler — mais ne peut plus le poser.

**Ce que l'entreprise fournit, le superadministrateur le voit.** Le tableau FNE
gagne deux colonnes : l'entreprise a-t-elle déclaré un compte FNE, et combien
d'informations lui manquent encore pour en ouvrir un. Sans elles, il fallait
ouvrir les paramètres de chaque entreprise une par une. La liste des dix
informations exigées vit désormais sur le modèle, `Entreprise::informationsFne()`,
parce que **deux écrans la lisent** — écrite deux fois, elle aurait divergé au
premier champ ajouté.

**Un manque du lot 9.2, refermé au passage.** La validation des secteurs dans
les paramètres de l'entreprise acceptait encore n'importe quelle chaîne de
soixante caractères, alors que l'écran proposait déjà le référentiel. Elle
accepte maintenant `Categorie::domainesAcceptesPour($entreprise)` — le
référentiel **plus ce que l'entreprise porte déjà** : sans ce second terme, une
entreprise enregistrée sous l'ancien vocabulaire n'aurait plus pu enregistrer
aucune modification, même sans toucher à son domaine.

Rien de ce qui est gelé n'est touché : le barème de l'article 873 reste dans
`TimbreQuittanceService`, et le payload ne change pas. Seul change **qui a le
droit de poser la colonne**.

- `SuperadminFneControleur::basculerTimbre()`, route `superadmin.fne.timbre`
- `Entreprise::informationsFne()`, `informationsFneManquantes()`
- `Categorie::domainesAcceptesPour()`
- `tests/Feature/ConfigurationFneTest.php` — 9 tests, dont deux échouent contre
  l'ancien code.

### Lot 10 — Le plan complet du propriétaire — **TERMINÉ**

Le message du 21 août avait été envoyé inachevé ; sa version complète ajoute
quatre points, tous vérifiés dans le code avant correction.

#### Lot 10.1 — Le bouton « créer un avoir » — **TERMINÉ**

Signalé tel quel :

```
:8003/admin/ventes/facture-details/169  →  404 (Not Found)
factures?type=avoir:1  Uncaught SyntaxError: Unexpected token '<',
"<!DOCTYPE "... is not valid JSON
```

**Le bouton ne fonctionnait pas du tout**, ni pour les ventes ni pour les
achats. La recherche de factures rendait l'identifiant **numérique**, l'écran le
remettait dans une adresse qui attend un `uuid` depuis le lot 8.3, et la requête
tombait sur un 404 — que le script, lisant la réponse en JSON, recevait sous
forme de page HTML.

La recherche et le détail rendent désormais l'identifiant public, et le
formulaire d'avoir l'attend. Au passage, cela cesse de publier dans une page
l'identifiant séquentiel que le lot 8.3 avait précisément retiré des adresses.

- `VenteControleur::rechercherFactures()`, `detailsFacturePourAvoir()`, `creerAvoirNouveau()`
- `AchatControleur` — le même code y vivait
- `tests/Feature/IdentifiantOpaqueTest.php` — 5 tests de plus, dont trois
  échouent contre l'ancien code.

#### Lot 10.2 — La page d'accueil, visible chez l'un et pas chez l'autre — **TERMINÉ**

Le propriétaire ouvrait `127.0.0.1:8003` et voyait « Cette page est en
préparation » ; un collaborateur, à la même adresse, voyait la page complète.

**Le contenu n'arrivait que par `VitrineSeeder`**, appelé depuis `db:seed` — que
personne ne relance sur une base en service, puisqu'il repose des données de
démonstration par-dessus les vraies. Les installations antérieures à l'écriture
de la vitrine restaient donc vides, sans qu'aucune erreur ne soit levée.

`migrate`, lui, se lance sur une base en service : c'est fait pour ça. Le
contenu suit désormais le même chemin que le schéma, et n'écrase rien — le
semeur crée par clé, et une vitrine déjà remplie n'est pas retouchée. Si aucune
section n'est publiée, le superadministrateur connecté voit désormais pourquoi
et où aller.

- `2026_08_23_000002_poser_le_contenu_de_la_vitrine.php`

#### Lot 10.3 — La création d'un compte, des deux côtés — **TERMINÉ**

« Au niveau du superadmin, lors de la création d'une entreprise et de son
gérant, on a oublié de mettre le mot de passe du gérant. »

**C'était pire que cela.** L'écran créait une entreprise **et personne pour s'y
connecter** : aucun `Utilisateur` n'était enregistré, et le formulaire ne
demandait pas même un mot de passe. Toute entreprise créée par cette voie était
inutilisable, sans qu'aucune erreur ne le signale — il fallait s'en apercevoir,
puis lui fabriquer un compte à la main.

Le compte est désormais créé avec l'entreprise. `doit_changer_password` est posé :
le mot de passe vient d'un tiers, non de son propriétaire.

**Les deux écrans exigeaient par ailleurs des choses différentes** pour créer la
même chose — le domaine était obligatoire chez le superadministrateur et
facultatif à l'inscription. Les étapes vivent maintenant dans
`EtapesCreation`, et les deux écrans les suivent.

| Étape | Bloque la création ? |
|---|---|
| L'entreprise — nom, forme, régime | **oui** |
| Le responsable — identité, mot de passe | **oui** |
| La facture normalisée | non |
| Le domaine d'activité | non |

Le formulaire d'inscription faisait vingt champs d'un seul tenant : on le
remplit mal, ou pas. Il se parcourt pas à pas, avec un bouton « Suivant ». Ce
qui n'est pas rempli ne se perd pas pour autant : `estInscriptionComplete()` le
signale dans les paramètres, et le garde `inscription.complete` retient ventes
et achats tant que la situation fiscale manque.

#### Lot 10.4 — Le compte FNE à la création — **TERMINÉ**

« Pour tous les formulaires lors de la création, fais un bouton à cocher pour
demander s'il a un compte FNE ; si oui, faire afficher deux champs qui demandent
le NCC et le mot de passe FNE ; si non, on va demander les informations fiscales
de l'entreprise. »

Une seule question décide de la suite, et le même bloc sert aux deux écrans
(`admin::partiels.compte-fne`) :

- **elle a un compte** — son NCC et le mot de passe de son espace suffisent.
  Tout le reste est déjà chez la DGI ; le lui faire ressaisir n'introduirait que
  des écarts entre les deux ;
- **elle n'en a pas** — on relève ce que la DGI exige pour lui en ouvrir un.

**Le mot de passe est traité comme une clé d'API**, parce que c'en est une :
c'est un accès à un service de l'État, pas un réglage. Il rejoint
`fne_credentials`, chiffré au repos par `APP_KEY` ; **aucun écran ne le rend**,
pas même au superadministrateur — seulement la date à laquelle il a été fourni ;
et `AccesFneService::oublier()` l'efface une fois le paramétrage relevé.

L'entreprise ne configure toujours rien : elle fournit une information.

- `2026_08_23_000003_acces_fne_de_l_entreprise.php`, `AccesFneService`
- `app/Modules/Admin/Regles/EtapesCreation.php`
- `app/Modules/Admin/Vues/partiels/compte-fne.blade.php`
- `tests/Feature/CreationDeCompteTest.php` — 14 tests, dont cinq échouent contre
  l'ancien code.

### Lot 11 — Ce que l'usage a montré — **TERMINÉ**

Quatre points signalés le 21 août, dont un que le propriétaire ne pouvait pas
voir depuis l'application.

#### Lot 11.1 — Le `.gitignore` avalait la passation — **TERMINÉ**

GitHub répondait `404 (Not Found — introuvable)` sur
`PASSERELLE-COMPTAFLOW/RECEVOIR-LE-REFERENTIEL.md`, alors que le dossier
figurait bien dans l'arbre.

`*.md` et `*xlsx` ignorent tout le dépôt ; la ligne `!PASSERELLE-COMPTAFLOW/`
ne rétablissait que **le répertoire**. En git, la négation d'un répertoire ne
réinclut pas les fichiers qu'il contient. Le dépôt affichait donc un dossier
sans ce qu'on venait y chercher.

N'avaient jamais quitté le poste où ils ont été écrits :

- `RECEVOIR-LE-REFERENTIEL.md`, la consigne du point d'entrée que Comptaflow
  doit écrire — **le seul point bloquant du déversement** ;
- `CONSIGNES-POUR-COMPTAFLOW.md` ;
- les quatre classeurs d'import refaits, dans `modeles-import/`.

`!PASSERELLE-COMPTAFLOW/**` réinclut le contenu. Rien d'autre n'était perdu :
la vérification a passé en revue tous les fichiers ignorés du dépôt.

#### Lot 11.2 — Un service n'est pas en rupture de stock — **TERMINÉ**

Sur l'écran de vente d'un cabinet comptable, **chaque prestation s'affichait
« Rupture de stock » en rouge**.

L'application le savait pourtant là où cela comptait : `estStockable()` existe,
et aucun contrôleur ne décrémente le stock d'une prestation. **Mais aucun écran
ne le lisait.**

| Écran | Ce qu'il faisait |
|---|---|
| Vente (nouvelle et modification) | « Rupture de stock » sous chaque prestation, **et une modale d'alerte à chaque ligne ajoutée**, puis à chaque incrément de quantité |
| Stock, et l'API mobile | tout le catalogue listé, services compris ; le compteur d'alertes comptait chaque prestation pour une rupture |
| Rebut | les prestations y figuraient, avec un bouton de retrait |
| Liste des articles | sa propre copie, écrite en dur, des types sans stock — **à trois endroits dans le même fichier** |

Rien n'était jamais bloqué — le serveur écartait déjà ces articles — mais rien
ne le disait, et l'écran affirmait le contraire. Un cabinet, qui ne vend que des
services, voyait son catalogue entier en rouge et une modale par article.

`etatStock()` rend désormais `Sans stock`, un scope `stockables()` borne les
requêtes, et les cartes portent `data-stockable`.

- `Produit::ETAT_SANS_STOCK`, `getEstStockableAttribute()`, `scopeStockables()`
- `tests/Feature/ArticlesSansStockTest.php` — 11 tests, dont **huit échouent
  contre l'ancien code**.

#### Lot 11.3 — Les achats et le 401 — **TERMINÉ**

« J'espère que les achats aussi sont pris en compte 401 lors des écritures. »
**Ils ne l'étaient pas.** L'achat portait, à l'identique, le défaut que le lot
9.1 avait corrigé sur la vente — et personne ne l'avait regardé.

L'achat comptant écrivait une seule opération, « caisse contre charges », sans
aucune ligne 401 :

- le compte du fournisseur ne bougeait jamais sur ce qu'on lui payait comptant ;
- **son numéro de tiers n'était transmis à Comptaflow sur aucun de ces achats** —
  l'écriture y retombait sur le seul compte collectif, et le relevé d'un
  fournisseur donné devenait impossible à établir ;
- le journal des achats ne les contenait pas.

La facturation passe désormais **toujours** par le compte du fournisseur, et le
règlement fait l'objet d'une opération distincte. Le moyen bancaire et la
référence de paiement, jusqu'ici perdus à la facturation comptant, lui sont
transmis.

**Second défaut, symétrique de celui de la TVA collectée.** Toute la TVA
déductible partait en `445200`, « TVA récupérable sur achats », y compris celle
d'un loyer, d'honoraires ou d'un billet de transport. SYSCOHADA distingue :

| Compte | Nature | Racine de charge |
|---|---|---|
| `445100` | sur immobilisations | `2x` |
| `445200` | sur achats | `60x` |
| `445300` | sur transports | `61x` |
| `445400` | sur services extérieurs et autres charges | `62x`, `63x`… |

Une entreprise qui n'achète que des marchandises ne voyait pas la différence ;
un cabinet, dont l'essentiel des charges est en 62 et 63, la voyait entièrement.
La ventilation s'applique à la facturation comme à l'avoir — sans quoi une
charge de service verrait sa TVA débitée en 4454 et recréditée en 4452, et les
deux comptes dériveraient.

Trois comptes entrent au référentiel (**41 comptes communs au lieu de 38**) et
une migration les pose aux entreprises existantes.

**Ce qui ne bouge pas :** le bordereau d'achat ne déduit toujours aucune TVA,
puisque le tiers n'en facture aucune, et rien de ce qui est gelé n'est touché.

- `ComptabiliteService::genererEcrituresAchat()`, `compteTvaDeductible()`
- `2026_08_24_000001_comptes_de_tva_deductible.php`
- `tests/Feature/EcrituresAchatTest.php` — 14 tests, dont six échouent contre
  l'ancien code.

**Signalé, non corrigé :** `Achat` déclare une colonne `montant_autres_taxes`
qu'**aucun écran n'alimente et qu'aucune écriture ne lit**. Sur la vente, elle
porte les taxes parafiscales collectées pour l'État. À l'achat, une taxe
supportée est une charge, pas une dette : le compte à retenir dépend de sa
nature, et le deviner serait pire que l'omettre. À trancher.

#### Lot 11.4 — Aucune information fiscale avant la question FNE — **TERMINÉ**

« Avant toute information fiscale, demander au client, lors de la création, s'il
a déjà un compte FNE. »

Le bloc du lot 10.4 posait bien la question — mais **le régime d'imposition
était réclamé à la première étape des deux écrans**, obligatoire à
l'inscription, avant même qu'on la pose. C'est une information fiscale : elle
rejoint l'étape de la facture normalisée, et le volet de celles qui n'ont pas
encore de compte. Le faire ressaisir à une entreprise dont l'espace FNE le porte
déjà, c'est ouvrir un écart entre les deux.

**En le déplaçant, quatre listes de régimes écrites en dur sont apparues, avec
quatre contenus différents :**

| Écran | Ce qu'il proposait |
|---|---|
| Superadministrateur | « Réel Normal », « Réel Simplifié », « Bénéfice Forfaitaire », « Micro-Entreprise », « Exonéré » |
| Inscription | TEE, RNE, RSI, RNI — TCE et RME manquaient |
| Paramètres | les six, seule liste juste, en dur |
| Clients / fournisseurs | « TEE (Taxe sur l'Entreprise Employeuse) » |

**Le régime n'est pas une étiquette :** `deduireCodeTva()` le compare aux
régimes d'exonération légale pour choisir entre TVAC et TVAD. Une entreprise
créée par le superadministrateur et enregistrée « Exonéré » voyait ses lignes à
0 % partir en exonération conventionnelle, quel que soit son régime réel — et sa
validation acceptait n'importe quelle chaîne de quatre-vingts caractères.

Une seule source désormais : `Entreprise::REGIMES_IMPOSITION`, avec les
définitions que l'inscription gardait dans son JavaScript pour quatre régimes
sur six. `regimesAcceptesPour()` tolère ce que l'entreprise porte déjà — même
raisonnement que `Categorie::domainesAcceptesPour()`.

**Troisième écart, celui-là avec le périmètre gelé.** Trois vues portaient leur
propre copie des régimes d'exonération légale — `['TEE', 'RNE']` — quand la
constante gelée `Produit::REGIMES_EXONERATION_LEGALE` retient `TEE`, `TCE` et
`RME`. **L'écran annonçait donc un code TVA que le payload ne transmettait
pas** : une entreprise en RME voyait TVAC là où la pièce partait en TVAD, et
l'inverse pour une entreprise en RNE. Les copies sont remplacées par une lecture
de la constante ; **celle-ci n'est pas touchée** — c'est l'écran qu'on remet
d'accord avec elle, non l'inverse.

- `Entreprise::REGIMES_IMPOSITION`, `REGIMES_NOTICES`, `regimesAcceptesPour()`
- `tests/Feature/CreationDeCompteTest.php` — 6 tests de plus, dont trois
  échouent contre l'ancien code.

### Lot 12 — Ce qui dormait — **TERMINÉ**

Trois chantiers, tous autorisés le 24 août : la colonne à trancher, et les deux
chantiers proposés que le propriétaire a débloqués d'un coup.

#### Lot 12.1 — Les taxes supportées à l'achat — **RETIRÉ**

`achats.montant_autres_taxes` était déclarée en `fillable` et en `casts`, et
**rien ne l'écrivait ni ne la lisait** : ni formulaire, ni `ventilationAchat()`,
ni `montant_ttc`. Le propriétaire a tranché : elle est retirée.

La symétrie avec la vente ne tenait pas. À la vente, une taxe additionnelle est
collectée pour le compte de l'État — une **dette**, créditée au `447000`, et
reversée. À l'achat, une taxe supportée est une **charge**, et le compte dépend
de sa nature : droit d'enregistrement, taxe non récupérable, redevance. Il n'y a
pas de compte unique à deviner, et en choisir un au hasard dans la classe 6
aurait été pire que l'omission.

`ventes.montant_autres_taxes` **n'est pas touchée**.

**Trouvé en chemin, non corrigé :** les tables `achat_taxes` et
`achat_detail_taxes` existent, les relations sont déclarées sur `Achat` et
`AchatDetail`, et **aucun écran ne les alimente non plus**. C'est la même
plomberie dormante, posée par symétrie avec la vente. Les retirer suppose de
supprimer deux tables — geste plus lourd qu'une colonne jamais remplie, et que
le propriétaire n'a pas demandé. À décider.

- `2026_08_24_000002_retirer_autres_taxes_de_l_achat.php`
- `tests/Feature/EcrituresAchatTest.php` — 3 tests de plus (17 au total).

#### Lot 12.2 — Les libellés d'écriture — **TERMINÉ**

**Le libellé était l'intitulé du compte.** L'opération d'une facture de vente
portait « Vente de marchandises » — le nom SYSCOHADA du compte mouvementé. Or
le compte porte déjà ce nom : le répéter dépense la **seule colonne de texte
libre du journal**. Un grand livre du `701` dont chaque ligne redit l'en-tête de
la page n'apprend rien à qui le relit ; ce qu'on veut y trouver, c'est quelle
pièce, quel client, quels articles, quel site.

Chaque entreprise pose ses gabarits, deux par type d'opération — celui de
l'opération, celui de ses lignes — pour les six types que `ComptabiliteService`
écrit depuis une pièce commerciale. Neuf jetons : `{piece}`, `{tiers}`,
`{produits}`, `{point_de_vente}`, `{date}`, `{nature}`, `{journal}`,
`{reference}`, `{role}`.

| Décision | Raison |
|---|---|
| **Les défauts reproduisent l'ancien texte au caractère près** | Une entreprise qui ne touche à rien ne doit voir aucun changement dans son journal. Les épreuves comparent aux chaînes exactes d'avant |
| **Les écritures passées ne sont pas réécrites** | Un journal se lit tel qu'il a été tenu ; le regraver effacerait ce que le comptable a relu |
| **Un jeton vide emporte son séparateur** | `Rglt/{piece}/{reference}/Vente {produits}` sur un règlement sans référence donnerait `Rglt/FV-1//Vente…`. Le premier séparateur d'une suite est conservé **avec ses espaces** : c'est ce qui laisse `Rglt/FV-1/Vente` collé et `FV-1 / Facturation` espacé |
| **Un gabarit qui ne produit rien retombe sur le défaut** | Une écriture sans libellé rendrait le journal illisible |
| **Vider les deux champs supprime la ligne** | Enregistrer deux chaînes vides empêcherait une évolution future du défaut de rattraper cette entreprise |
| **`{role}` ne rend rien sur l'opération** | Seule une ligne porte un rôle. L'aperçu promettrait un texte que l'écriture ne produira jamais |
| **`$contexte` prime sur le gabarit au règlement** | « Acompte à la facturation » dit que le règlement ne solde pas la pièce — aucun jeton ne saurait le produire |

**Un défaut trouvé en écrivant les épreuves.** Le règlement construisait ses
jetons avec `$base + ['reference' => $ref]`. L'union de tableaux **garde la
valeur de gauche** sur une clé déjà présente, et `reference` y valait `null` :
le numéro de chèque n'atteignait jamais le libellé. `array_merge` a remplacé le
`+`. Le défaut ne se voyait qu'à la lecture du journal, sur les seuls règlements
par chèque ou virement.

- `2026_08_24_000003_modeles_de_libelle.php`, `ModeleLibelle`,
  `LibelleEcritureService`, `ModeleLibelleControleur`, une vue
- `tests/Feature/LibellesEcritureTest.php` — 22 tests, dont deux simulations
  d'attaque : type d'opération inventé, `entreprise_id` injecté.

#### Lot 12.3 — Le résultat par site — **TERMINÉ**

**La donnée était là depuis toujours, et personne ne la lisait.**
`point_de_vente_id` est porté par chaque écriture — la vente, l'achat, le
règlement, le mouvement de stock, la dotation d'amortissement, la consignation,
et jusqu'à l'écriture manuelle. Il partait vers Comptaflow, qui l'ignore ; la
balance et le grand livre savaient s'y restreindre. Mais **aucun écran ne
mettait les sites côte à côte**, ce qui est la seule question qui compte quand
on en tient plusieurs : lequel gagne de l'argent, lequel en perd.

| Décision | Raison |
|---|---|
| **Classes 6 et 7 seulement** | Le résultat ne se lit pas sur le bilan. Une ligne de trésorerie, de tiers ou de TVA n'y a pas sa place |
| **Les deux sens sont pris** | Un produit vit au crédit, une charge au débit — mais l'avoir et la contre-passation écrivent dans l'autre sens. Ne retenir que la colonne naturelle ferait apparaître un avoir comme une charge, et gonflerait les deux totaux d'un même montant |
| **Aucune clé de répartition** | Une charge de siège reste au site où elle a été saisie. La clé n'existe nulle part dans l'application, et l'inventer donnerait un résultat faux que rien ne signalerait. **L'écran le dit**, et une épreuve vérifie qu'il le dit |
| **Les écritures sans site sont montrées** | Les taire ferait que la somme des sites ne vaudrait pas le résultat de l'entreprise, sans que rien ne l'explique. Elles figurent sous « Sans site », et un bandeau les compte |
| **Le lien n'apparaît qu'à partir de deux sites** | Comparer un magasin à lui-même n'apprend rien |
| **Le comptage des écritures est une requête à part** | Une ligne qui porte une charge au débit et un produit au crédit serait comptée deux fois par les deux passes d'agrégation, et le total annoncé dépasserait le journal |

Ce n'est **pas** une comptabilité analytique complète : pas de sections, pas de
clés, pas de charges indirectes réparties au prorata. C'est la ventilation par
le seul axe que l'application renseigne réellement — le lieu où la pièce a été
établie. Prétendre davantage supposerait des clés que personne n'a données.

- `AnalytiqueService`, `ComptabiliteControleur::analytique()`, une vue
- `tests/Feature/AnalytiqueParSiteTest.php` — 12 tests, dont un de
  cloisonnement et un de simulation d'attaque (caissier sans habilitation).

#### Lot 12.4 — La photo de l'article en fond de carte — **TERMINÉ**

Demandé par le propriétaire le 24/08. Sur un écran de caisse, on reconnaît un
article à son image avant de lire son nom. La photo existait déjà sur la fiche,
et **l'écran de vente ne l'utilisait nulle part** : les cartes se ressemblaient
toutes.

| Décision | Raison |
|---|---|
| **L'image d'attente n'est pas une photo** | `photo_url` rend toujours quelque chose — c'est ce qu'il faut pour une vignette. En arrière-plan, ce serait le même placeholder gris sous toutes les cartes : cela n'apprendrait rien et brouillerait le texte. `photoReelle()` rend `null` quand il n'y a pas de fichier |
| **Un fichier absent du disque ne compte pas** | La colonne peut survivre à la suppression du fichier. Rendre son adresse afficherait une image cassée |
| **Le voile est pris sur le fond de la carte** | `var(--bg3)`, non une couleur écrite en dur : le texte reste lisible quel que soit le thème. Le dégradé s'épaissit vers le bas, où sont le nom, le prix et le stock ; le haut de la photo reste dégagé, c'est là qu'on reconnaît l'article |
| **L'image s'éclaircit au survol** | 45 % au repos, 62 % au survol : la carte visée se distingue sans que la grille devienne illisible |

**Simulation d'attaque.** Le chemin de la photo entre dans un attribut `style`,
entre apostrophes : `style="--fond-produit: url('…')"`. Une apostrophe dans le
nom du fichier refermerait l'attribut et laisserait écrire du HTML dans la page
— une porte ouverte à qui peut téléverser une image. Blade échappe l'apostrophe
en `&#039;` ; **une épreuve le vérifie** plutôt que de le supposer.

- `Produit::photoReelle()`, `ventes/nouvelle.blade.php`, `ventes/modifier.blade.php`
- `tests/Feature/PhotoDeLArticleTest.php` — 9 tests, dont trois échouent contre
  l'ancien code.

#### Lot 12.6 — Les taxes de l'achat — **RETIRÉES**

Le propriétaire a tranché : les tables `achat_taxes` et `achat_detail_taxes`
sont supprimées.

**Le constat du lot 12.1 était incomplet, et je le corrige ici.** J'avais
signalé « la même plomberie dormante ». C'était vrai de
`achat_detail_taxes` — `enregistrerTaxesDeLigne()` n'est appelée que depuis la
vente. Ce ne l'était **pas** de `achat_taxes` : le formulaire d'achat proposait
bien un bloc « Taxes sur total TTC », et `AchatControleur:219` l'enregistrait.

Ce qui est pire que dormant :

| Ce qui se passait | Effet |
|---|---|
| La taxe était **saisie et enregistrée** | L'utilisateur avait toute raison de la croire prise en compte |
| **Rien ne la relisait** | Ni le payload du bordereau d'achat — qui ne transmet aucune taxe, l'un des six écarts corrigés au moment de la conformité, **gelé** —, ni `ventilationAchat()`, ni `montant_ttc`, ni le document imprimé |
| L'écran **l'ajoutait au total affiché** | `const total = htNet + totalAutresTaxes`. Le total montait sous les yeux de l'utilisateur, et la pièce enregistrée l'ignorait, avec sa comptabilité |

Le commentaire de la relation annonçait « → `customTaxes` à la racine du
payload FNE ». C'était faux depuis le lot 3.

**Le bloc de saisie part avec la table.** Garder un champ qui n'écrit plus
nulle part serait pire que le défaut d'origine.

##### Le défaut que ce retrait a mis au jour — la TVA manquait au pavé

En retirant la ligne « Autres taxes » du pavé de totaux, il est apparu que
**l'écran d'achat n'affichait aucune ligne de TVA**, et que son total valait le
seul HT net. Sur un achat de marchandises à 18 %, **l'écran annonçait 18 % de
moins que la pièce enregistrée** — le serveur, lui, calcule bien
`montant_ttc = HT net + TVA`.

La ligne « TVA » prend la place de « Autres taxes », et le calcul de l'écran
suit celui du serveur au même endroit : taux du catalogue par ligne, aucune TVA
sur un bordereau d'achat ni sur une ligne libre, puis réduction au prorata de
la remise globale. Le taux atteint l'écran par un `data-tva` sur chaque option
du sélecteur d'article ; `bapaActive` est déclaré en tête de script, `recalculer()`
le lisant depuis sa zone morte sinon, et la bascule BAPA rafraîchit le pavé.

- `2026_08_24_000004_retirer_les_taxes_de_l_achat.php`
- Modèles `AchatTaxe` et `AchatDetailTaxe` supprimés, relations retirées de
  `Achat` et `AchatDetail`
- `AchatControleur` — l'appel et le chargement anticipé retirés
- `achats/nouveau.blade.php` — bloc, JS et ligne de total
- `tests/Feature/EcrituresAchatTest.php` — 4 tests de plus (21 au total)

#### Lot 12.5 — La passation Comptaflow, prête à ouvrir — **TERMINÉ**

`PASSERELLE-COMPTAFLOW/COMMENCER-ICI.md` : une page d'entrée pour une session
qui reçoit le dossier **sans aucun autre contexte**. Elle porte le principe de
la passerelle, les quatre travaux par ordre d'urgence, ce qu'il ne faut pas
faire, et le rôle de chaque fichier du dossier.

Les six documents précédents disaient chacun une partie ; aucun ne disait par
où commencer.

---

### Lot 13 — Le paramétrage ne se saisit plus deux fois — **TERMINÉ**

Trois demandes du propriétaire, faites le même jour : le fond de carte des
articles ne se voyait toujours pas ; l'ancien choix des secteurs d'activité
était toujours là ; et ce qui est déjà configuré ne devait plus pouvoir se
défaire dès lors que l'entreprise porte des données.

#### 13.1 — La photo de fond ne s'affichait pas — le vrai motif

Le lot 12.4 avait posé la photo en arrière-plan de la carte, et le code était
bien en place. Il ne s'affichait pas pour deux raisons, et la première n'a rien
à voir avec le style.

**L'adresse tombait en 404 (Not Found — introuvable).** `photoReelle()` rendait
`asset('storage/…')`, qui ne vaut que si `public/storage` existe — le lien que
pose `php artisan storage:link`. Sans ce lien, le fichier est bien sur le
disque, `Storage::exists()` répond oui, et l'adresse rendue ne désigne rien.

Le défaut ne se voyait nulle part ailleurs : la vignette d'un article a un
`onerror` qui bascule sur l'image d'attente, et l'écran des articles paraissait
donc normal. **Un fond de carte n'a pas d'`onerror`** — une image introuvable
ne laisse rien, sans un mot.

Correction : quand le lien manque, l'image est servie par une route de
l'application (`GET /admin/produits/{produit}/photo`), qui vérifie
l'appartenance à l'entreprise avant de rendre le fichier. Le chemin rapide
reste le lien de stockage, servi sans passer par PHP.

**Et le voile mangeait ce qui restait.** La photo était posée à `opacity: .45`
sous un dégradé à `.88` : il n'en restait presque rien. La photo est passée à
pleine opacité, le voile ne s'épaissit qu'à partir de 64 % de la hauteur — là
où se trouvent le nom, le prix et le stock —, et la carte a désormais une
hauteur minimale qui laisse voir l'image.

Les deux écrans — nouvelle vente et modification — portent le même bloc.

#### 13.2 — Le secteur d'activité ne se coche plus dans les paramètres

Deux écrans posaient la même question sans se parler : les paramètres de
l'entreprise proposaient de cocher un « secteur d'activité » dans une liste,
pendant que le parcours de configuration demandait un domaine à sa première
étape puis des métiers à la deuxième. **On pouvait déclarer « Santé » d'un côté
et souscrire au métier « Boulangerie » de l'autre** ; les deux réponses
cohabitaient, et rien ne le signalait.

Le bloc de cases est retiré. À sa place, un panneau « Votre configuration » en
lecture seule — domaine, métiers, modules ouverts — et un bouton qui rouvre le
parcours. La colonne `secteur_activite` se déduit désormais du parcours : le
domaine choisi à l'étape 1 la remplit aussitôt, et l'étape 4 la réaligne sur
les métiers réellement souscrits.

Deux pièges évités, chacun gardé par une épreuve :

- **la ligne qui l'enregistrait valait `$request->secteurs_activite ?? []`.**
  Retirer le champ de l'écran sans retirer cette ligne aurait **vidé** la
  colonne à chaque enregistrement — et une entreprise sans secteur retombe en
  « inscription incomplète », bannière comprise. La ligne est supprimée, pas
  neutralisée ;
- **la bannière d'inscription incomplète ne disait plus où aller.** Le secteur
  conditionne la complétude, et l'écran où on le cochait n'existe plus. Elle
  renvoie maintenant au parcours quand c'est lui qui manque.

#### 13.3 — Ce qui porte des données ne se défait plus

Le parcours est **additif presque partout** : rechoisir un domaine ou cocher un
métier de plus n'enlève rien — `souscrire()` passe sur ce qui existe déjà sans
y toucher. Un utilisateur qui vient ajouter une activité la trouve ajoutée.

Deux points demandaient tout de même correction.

**Les métiers déjà souscrits paraissaient décochables.** Décocher n'a jamais
rien retiré, mais l'utilisateur croyait avoir fermé un métier qui restait
ouvert, avec ses rayons et ses articles. Ils reviennent désormais cochés,
désactivés, marqués « déjà en place » — et le contrôleur les remet dans le
choix retenu, pour que l'écran et la base racontent la même chose. La règle
`required_without` ne s'applique plus qu'à la première fois : sans cela, une
entreprise déjà souscrite ne pouvait plus traverser l'étape 2 sans recocher un
métier.

**L'étape des modules, elle, défait réellement.** Elle écrit `modules_actifs`
par intersection : refermer « Comptabilité » sur six mois d'écritures ne
supprime rien, mais fait disparaître de la barre latérale l'écran où ces
écritures se lisent. `VerrouConfigurationService` compte ce que chaque module
porte, et un module qui porte des données ne se referme plus — case désactivée,
compte affiché (« 142 ventes enregistrées »), et le contrôleur le rétablit
quand la liste postée l'omet.

Le comptage a demandé de l'attention : **une vente n'appartient pas à une
entreprise mais à un point de vente.** Un verrou posé sur `entreprise_id`
partout aurait laissé trois modules sur cinq — ventes, achats, stock — sans
protection, sans rien dire. Le service passe par `points_de_vente` pour
ceux-là.

Le verrou ne s'applique qu'à ce qui est vérifiable. Ce qu'on ne sait pas
compter reste libre, plutôt que verrouillé « au cas où » : un verrou sans motif
se contourne, et le suivant ne serait plus cru.

#### Ce que les épreuves gardent

`ConfigurationVerrouilleeTest` — 14 épreuves : la déduction du secteur, son
réalignement, le fait qu'un parcours sans souscription ne le vide pas, les
métiers acquis, le verrou par point de vente, l'isolement entre entreprises, et
deux simulations d'attaque — un module posté sans sa case verrouillée, un
secteur posté à la main dans un formulaire qui ne le propose plus.

`PhotoDeLArticleTest` passe de 9 à 12 épreuves, dont les deux branches de
l'adresse — avec et sans lien de stockage — et le refus de la photo d'une
autre entreprise.

#### 13.4 — Trois reprises, le même jour

**Les modules ouverts n'étaient pas à jour.** Le panneau annonçait « Stock
porte vos données » juste au-dessus d'une liste de modules ouverts où Stock ne
figurait pas — et la barre latérale n'avait pas de section Stock. Le module
avait été fermé avant que le verrou existe : la marchandise était comptée,
valorisée, reprise dans les écritures, et l'écran où elle se lit avait disparu.

Le verrou empêche d'en refermer un ; il ne répare pas ceux qui l'ont été avant.
`VerrouConfigurationService::reconcilier()` rouvre un module fermé qui porte
des données, à l'affichage des écrans de configuration, et le dit. L'opération
est idempotente et n'ouvre **que** ce dont elle a compté les lignes ; une
épreuve le vérifie. Réparer sur une lecture est inhabituel — l'alternative
était de laisser des données hors d'atteinte jusqu'à ce que quelqu'un pense à
rouvrir la bonne case.

**Les noms des modules étaient fabriqués à partir du code.**
`ucfirst(str_replace('_', ' ', $module))` donnait « Comptabilite » sans accent
et « Fne » pour la section que le menu appelle « Fiscalité & DGI ».
L'utilisateur devait deviner quelle case commandait quelle section.
`Entreprise::LIBELLES_MODULES` porte la liste de la barre latérale, et une
épreuve vérifie qu'aucun module n'y manque.

**Le bouton menait à la fin du parcours.** `route('admin.souscription.index')`
ouvre la dernière étape atteinte — la cinquième pour une entreprise déjà
configurée, c'est-à-dire l'écran des prix. Le bouton servait donc à tout sauf à
ce qu'on lui demandait. Il repart de l'étape 1, s'appelle « Ajouter une
configuration », et la première étape dit maintenant, quand un domaine est déjà
souscrit, qu'en choisir un autre **n'enlève rien**.

#### 13.5 — Pourquoi une photo ne s'affiche pas : `selflow:photos`

Trois causes possibles, et **aucune ne se distingue à l'écran** : l'article n'a
pas de photo, le fichier n'est plus sur le disque, ou le lien `public/storage`
manque. Dans les trois cas la vignette montre l'image d'attente — qui ressemble
à une photo — et le fond de carte reste vide.

`php artisan selflow:photos` dit laquelle des trois s'applique, entreprise par
entreprise, avec les noms des articles concernés.

**885 épreuves, 885 vertes, 3 767 vérifications.**

---

### Lot 14 — Ce que six écrans disaient encore de travers — **TERMINÉ**

Six remarques du propriétaire, faites d'un coup. Cinq portaient sur un défaut
réel ; la sixième — les images de cartes — a ouvert une question qui n'avait
jamais été posée.

#### 14.1 — Archiver un article ne le retirait de rien

**Le mot n'avait d'effet que sur un écran.** Le catalogue rangeait les archivés
dans un second onglet ; partout ailleurs, l'article continuait de se proposer
comme avant. La caisse l'affichait en carte, prix compris, et on pouvait le
vendre. Le formulaire d'achat le proposait au réapprovisionnement. La fiche
technique l'acceptait en ingrédient. L'écran des consignations le comptait
parmi les emballages. Le tableau de bord le portait en rupture — **poussant à
commander ce qu'on avait décidé de ne plus vendre**. L'ouverture d'un point de
vente lui créait une fiche de stock neuve.

Le filtre était pourtant écrit : `scopeActifs()` existait, et un seul écran
l'appelait.

| Décision | Raison |
|---|---|
| **Un nom pour la règle, `selectionnables()`** | Et non `actifs()` répété à dix endroits. Quand une raison de plus d'écarter un article apparaîtra — périmé, suspendu —, elle se posera à un seul endroit |
| **Le stock garde l'archivé qui porte une quantité** | La marchandise est là, et les écritures la portent. La taire ferait tomber la valeur de l'inventaire sans que rien ne l'explique, et l'écart resterait sans moyen de le solder. `visiblesEnStock()` le retient tant qu'il n'est pas à zéro |
| **La modification d'une pièce garde ce qu'elle porte déjà** | Un devis établi avant l'archivage porte peut-être l'article rangé depuis. Le taire retirerait la ligne du formulaire, donc de la pièce, à la première modification |
| **Les alertes de rupture l'écartent** | Il ne se réapprovisionne pas |

- `Produit::scopeSelectionnables()`, `Produit::scopeVisiblesEnStock()`
- Vente, achat, production, consignation, points de vente, tableau de bord
- `tests/Feature/ArticleArchiveTest.php` — 8 épreuves, dont 7 tombent contre
  l'ancien code.

#### 14.2 — L'inscription demandait quatre choses pour une

**L'étape 1 réclamait le nom, la forme juridique, l'adresse électronique et le
téléphone.** Une seule est indispensable — et l'adresse électronique, qui est
l'**identifiant de connexion**, était demandée une étape avant qu'on sache qui
se connecte.

Elle rejoint le responsable, avec le téléphone. La forme juridique quitte le
formulaire : elle se renseigne désormais depuis les paramètres, où elle
manquait (voir 14.6).

**Un champ était demandé puis jeté.** `telephone_gerant` — « Téléphone
personnel » — était validé et **jamais enregistré**, ni sur l'entreprise ni sur
l'utilisateur. Retiré plutôt que branché : un seul numéro suffit à joindre le
responsable.

**Le bouton de sortie ne se voyait pas.** « Terminer sans remplir la suite »
était un lien souligné, gris clair, de douze pixels, sous le bouton principal.
C'est pourtant la sortie de l'inscription — les étapes qui suivent sont
facultatives. Il devient un vrai bouton, avec la phrase qui dit ce qu'il fait.

**Le bloc Google se referme après le responsable.** S'inscrire par Google
remplace le formulaire ; passé cette étape, il n'y a plus rien à remplacer, et
la bascule perdrait la saisie.

#### 14.3 — L'étape 4 était l'ancien mécanisme

Elle posait le domaine d'activité par une grille de cases à cocher — celle-là
même qui a été retirée des paramètres au lot 13.2. Deux écrans posaient la même
question sans se parler : **on pouvait déclarer « Santé » à l'inscription et
souscrire « Boulangerie » au parcours**, et les deux réponses cohabitaient.

L'étape part, la règle `secteurs_activite` avec elle, et l'inscription se
parcourt en trois étapes. Une épreuve vérifie qu'un domaine posté à la main ne
s'écrit pas — le champ n'est plus proposé, rien n'empêche de le poster.

**L'écran du superadministrateur garde le sien.** Il crée une entreprise pour
elle et n'a pas le parcours sous la main ; c'était déjà la décision du lot 13.

#### 14.4 — Le reçu s'annonçait non certifié alors qu'il l'était

L'écran de vente affichait, sous le bouton « Reçu » : « Normalisation RNE en
attente. Sa certification auprès de la DGI reste suspendue tant que la FNE n'a
pas fourni les champs de mappage du reçu normalisé électronique. »

C'était vrai avant la refonte du reçu. **Depuis, le reçu emprunte la porte de
la facture** — mêmes champs, même envoi, même sticker consommé —, et rien ne le
retient. Le texte est resté : il disait à l'utilisateur que ses reçus
n'étaient pas certifiés alors qu'ils l'étaient. Le commentaire du code juste
au-dessus disait déjà le contraire.

L'encadré dit maintenant ce qui se passe, et lit le réglage de normalisation
automatique des reçus pour annoncer si la pièce part tout de suite ou attend.

**Rien de la FNE n'a été touché** : ni payload, ni champ, ni colonne. Seul le
texte d'un formulaire.

#### 14.5 — Un seul sac gris pour tout le catalogue

L'image d'attente était la même sous chaque article : trente cartes identiques
où **seul le texte distinguait un sac de riz d'une prestation de conseil**. Sur
un écran de caisse, on cherche l'article à sa forme avant de lire son nom.

| Décision | Raison |
|---|---|
| **Des dessins au trait, tenus dans le dépôt** | Vingt-deux illustrations. Aller chercher sur internet « une bouteille qui ressemble à la vôtre » montrerait une marchandise que l'entreprise ne vend pas — c'est la règle des contenus inventés, appliquée au catalogue |
| **Le choix se fait par mots, du plus précis au plus large** | Le nom de l'article, puis sa famille, puis sa catégorie. L'ordre fait la règle : « eau de javel » doit rencontrer « javel » avant « eau », sans quoi le produit d'entretien s'illustrerait d'une goutte d'eau minérale |
| **Rien n'est deviné au-delà** | Un article dont aucun mot ne parle reçoit le dessin de son type — marchandise ou prestation — plutôt qu'une image prise au hasard qui raconterait autre chose |
| **Les relations ne sont pas chargées à la volée** | La méthode est appelée une fois par carte ; trente cartes feraient soixante requêtes de plus à chaque ouverture de la caisse. Ce qui a été chargé sert, le reste est absent du texte examiné |
| **La photo passe toujours devant** | Elle tient tout le fond de la carte ; le dessin, à défaut, se pose en filigrane au coin. Les deux ne cohabitent pas |

**Simulation d'attaque.** Le nom de l'article traverse le service et revient
dans un attribut `style` entre apostrophes. Un nom bien choisi refermerait
l'attribut. L'adresse ne porte rien du nom — elle vient d'une liste fermée de
vingt-deux dessins — et le nom, qui voyage bien dans la carte, y est échappé.
Une épreuve le vérifie sur les deux points.

Une épreuve relit aussi les dix-sept articles du catalogue réel du propriétaire,
et une autre vérifie que **chaque dessin annoncé existe sur le disque** : un nom
sans fichier rendrait une adresse en 404 (Not Found — introuvable) et la carte
resterait vide sans un mot, exactement le défaut du lot 13.

#### 14.6 — Les paramètres ne disaient pas l'état réel

Le propriétaire a demandé de relire chaque carte à partir de « DGI & Local
professionnel ». Quatre écarts, dont deux qui empêchaient de travailler.

**Le régime d'imposition se refusait à l'enregistrement.** L'écran proposait les
six régimes du modèle ; la règle de validation en portait **quatre, écrits en
dur**, dont `RNE` — qui n'est pas un régime mais le sigle du reçu normalisé, la
confusion déjà corrigée au lot 3. Une entreprise au **TCE** ou au **régime des
microentreprises** choisissait son régime, enregistrait, et se voyait refuser
sans comprendre — les deux régimes que la DGI cite pourtant pour l'exonération
légale. La règle lit désormais `Entreprise::regimesAcceptesPour()`, comme les
quatre autres écrans.

**La forme juridique ne se corrigeait nulle part.** Demandée au seul formulaire
d'inscription, elle n'était plus modifiable ensuite, et la passerelle Comptaflow
retombait sur « SARL » pour tout le monde. Elle rejoint le RCCM.

**Une carte s'annonçait « Lecture seule »** au-dessus de cinq champs qui se
saisissent tous, dont le NCC et le régime — ceux-là mêmes qui décident du code
TVA transmis à la DGI. Annoncer qu'on ne peut rien changer là où tout se change
est la pire des indications. Elle s'appelle « Identité fiscale ».

**La procédure de conformité ne vérifiait rien.** Six points, dont **cinq
portaient `fait => null`** : autant de pastilles grises numérotées,
indiscernables d'un travail non fait. Et sa phrase d'introduction — « Selflow
établit vos factures et les certifient directement aupres de la DGI . Les deux
doivent dire la même chose. » — restait d'une version où Selflow et la
plateforme étaient deux systèmes à tenir d'accord.

| Décision | Raison |
|---|---|
| **Trois états, et non deux** | Vérifié, à corriger, et « nous ne pouvons pas le vérifier d'ici ». Les confondre faisait passer six points pour autant de travaux en retard |
| **Ce qui se compte porte son constat** | Les articles dont le taux de TVA sort du barème DGI, les clients qui portent un NCC, les points de vente déclarés, le seuil d'alerte de stickers. Un nombre vaut mieux qu'une consigne |
| **Ce qui ne se vérifie pas d'ici le dit** | L'API ne communique ni les noms de points de vente déclarés chez la DGI, ni les options cochées sur l'espace. Le point porte « à vérifier sur votre espace FNE » plutôt qu'une pastille qui ressemble à un manquement |
| **L'article archivé ne compte pas dans les taux hors barème** | Il ne part sur aucune facture : le signaler enverrait corriger ce qui n'a plus d'effet |

**La page se parcourt.** Onze cartes sur deux colonnes et trois écrans de haut :
on y cherchait un réglage en faisant défiler. Une barre d'ancres dit d'un coup
d'œil ce que la page contient, et y mène.

- `tests/Feature/ParametresEntrepriseTest.php` — 14 épreuves
- `tests/Feature/IllustrationArticleTest.php` — 27 épreuves
- `tests/Feature/ArticleArchiveTest.php` — 8 épreuves

**942 épreuves, 942 vertes, 3 921 vérifications.**

---

### Lot 15 — La page des paramètres occupe sa largeur — **15.1 TERMINÉ**

#### 15.1 — Huit cartes sur dix tenaient dans la colonne de gauche

Le propriétaire : « à partir de *DGI & Local professionnel* jusqu'à *Impression
des factures*, tout est aligné sur la ligne gauche, ça fait long, l'espace de
droite n'est pas occupé. »

La grille avait bien deux colonnes. Seules **les logos et le récapitulatif**
étaient à droite ; les huit autres cartes s'empilaient à gauche. La moitié
droite de la page restait blanche sur quatre écrans de défilement.

| Colonne | Cartes |
|---|---|
| Gauche | Identité, Identité fiscale (avec la liaison Comptaflow), DGI & local, Numérotation des tiers |
| Droite | Logos, Compte FNE, Options fiscales, Impression des factures, Récapitulatif |
| Pleine largeur | Procédure de conformité FNE |

La conformité est la plus longue des cartes : sur une demi-largeur, ses six
points formaient une colonne de texte de deux écrans de haut. Elle passe sous
les deux colonnes, en pleine largeur, ses points sur deux colonnes internes et
le barème du timbre de quittance à droite — la place qui restait vide.

**Ce que le déplacement a mis au jour : la grille ne se repliait pas.** Elle
portait son `grid-template-columns` en style écrit dans la balise, et un style
de balise l'emporte sur la feuille, media query comprise. Aucune règle de
largeur n'était donc possible : sur un portable, les deux colonnes restaient
côte à côte et les champs devenaient illisibles. Les quatre classes vivent
maintenant dans `@section('styles')`, et la page se replie à 1 024 px.

L'ordre de la barre d'ancres suit celui des cartes à l'écran — sans quoi un
raccourci renvoyait plus haut que le précédent.

- `app/Modules/Admin/Vues/entreprise/parametres.blade.php`
- `tests/Feature/ParametresEntrepriseTest.php` — 4 épreuves ajoutées (18 au total)

Les quatre tombent sans le correctif. **946 épreuves, 946 vertes,
3 945 vérifications.**

#### 15.2 — Une clé de liaison par entreprise — **CÔTÉ SELFLOW TERMINÉ**

Demande du propriétaire : au lieu d'un secret unique partagé, une clé par
entreprise, délivrée quand le superadministrateur valide la demande de dossier
comptable, la liaison s'établissant sans que l'entreprise manipule quoi que ce
soit.

L'état de départ, à ne pas confondre avec ce qui était demandé :

| Élément | Avant ce lot |
|---|---|
| `EXTERNAL_SYNC_SECRET` | **Un seul secret**, la même valeur dans les deux `.env`. Il authentifie Selflow auprès de Comptaflow, et réciproquement |
| `entreprises.comptaflow_sync_key` | Déjà **une valeur par entreprise** — mais **saisie à la main** : champ libre dans les paramètres, avec la consigne « obtenir depuis Comptaflow → Configuration → Liaison Selflow » |

##### Le défaut, et il n'était pas d'ergonomie

`EntrepriseControleur::enregistrerParametres()` acceptait
`comptaflow_sync_key` comme un champ de formulaire ordinaire et déclenchait le
déversement dès qu'il changeait. **Une entreprise qui obtenait la clé d'une
autre la collait dans ses propres paramètres : la liaison s'ouvrait, et son
référentiel puis toutes ses écritures partaient dans les livres de l'autre.**
Le secret partagé n'y changeait rien — il est détenu par le serveur, part sur
tous les appels, et ne dit pas qui appelle.

Quatre autres écrans mentaient sur le même sujet :

| Écran | Ce qu'il faisait |
|---|---|
| « Lancer la synchronisation test » | Annonçait « Synchronisation bidirectionnelle réussie ! Les écritures comptables et les statuts des factures ont été synchronisés » **sans qu'aucun appel ne parte** — et écrivait `comptaflow_sync_status = 'Actif'`, valeur qu'aucun autre code ne reconnaît : le déversement, qui attend `active`, s'arrêtait net après cette « réussite » |
| « Lier manuellement » (superadmin) | Sa route pointait sur une méthode absente du contrôleur : **500 (Internal Server Error) depuis un renommage** que personne n'avait remarqué |
| « Créer compte COMPTAFLOW » | Demandait au superadministrateur de **choisir le mot de passe** du compte d'un client, transmis en clair, et tirait `Str::random(40)` en le déclarant « clé de synchronisation » — Selflow inventait une clé que Comptaflow devait accepter sur parole |
| « Délier » | Effaçait la clé chez Selflow **sans rien dire à Comptaflow**, où elle continuait d'ouvrir le dossier |

Un cinquième, trouvé en chemin : le statut de liaison se déduisait de la
présence du champ dans la requête, si bien qu'enregistrer les paramètres sans y
toucher pouvait faire passer une liaison active à `inactive` — les écritures
cessaient de partir sans que rien ne le dise.

##### La procédure retenue

1. L'entreprise demande. Un bouton, aucun champ.
2. Le superadministrateur voit la file, avec ce qui manque à l'identité fiscale
   signalé — un livre va s'ouvrir au nom de quelqu'un. Il valide, ou refuse
   avec un motif que l'entreprise lit.
3. Selflow appelle `POST /api/external/companies/provision` avec le secret
   **serveur**.
4. **Comptaflow crée le dossier, génère la clé, la renvoie.**
5. Selflow la range chiffrée et déverse le référentiel dans la foulée.
6. L'entreprise lit « Liaison active ». Elle n'a rien manipulé.

C'est Comptaflow qui génère : la clé désigne un dossier chez lui, c'est lui qui
doit la reconnaître. Selflow ne fait que la conserver.

##### Ce que la clé change au modèle d'authentification

Une fois délivrée, **c'est elle qui authentifie chaque déversement**, en
en-tête `X-Company-Key`, et Comptaflow vérifie que la clé et l'entreprise
annoncée dans le corps désignent le même dossier. Le secret partagé se rétracte
alors sur le seul provisionnement. **Un secret volé ne suffit plus à écrire
dans les livres de n'importe qui.**

##### Les garde-fous posés

| Décision | Raison |
|---|---|
| **La clé n'est pas `$fillable`** | Aucune requête ne peut l'y glisser. `LiaisonComptaflowService` est le seul endroit qui la pose, hors affectation en masse |
| **Chiffrée en base** (cast `encrypted`) | Une sauvegarde égarée livrait toutes les clés en clair, donc l'écriture dans les livres de chaque entreprise. La migration chiffre l'existant, et sait reconnaître ce qui l'est déjà pour ne pas chiffrer deux fois |
| **Jamais affichée entière** | Quatre derniers caractères, précédés de points. De quoi reconnaître une clé, pas de quoi s'en servir |
| **Un provisionnement en échec ne lie rien** | La demande reste en attente et se rejoue. Une liaison à moitié ouverte enverrait des écritures qui n'arrivent nulle part, en les disant déversées |
| **404 et 405 sont reconnus comme « point d'entrée absent »** | Le message envoie au déploiement en retard, pas à chercher une clé perdue |
| **Délier révoque des deux côtés** | Une clé oubliée chez l'autre est une clé qui marche |

##### Fichiers

- `app/Modules/Admin/Migrations/2026_08_26_000001_liaison_comptaflow_delivree_et_non_saisie.php`
- `app/Modules/Admin/Services/LiaisonComptaflowService.php` — demander, valider, refuser, révoquer, en-tête
- `EntrepriseControleur`, `SuperadminLiaisonControleur`, `SuperadminControleur`,
  `ExternalSyncControleur`, `DeversementReferentielService`,
  `DeverserEcritureComptaflow`, `Entreprise`
- `Vues/entreprise/parametres.blade.php`, `Vues/superadmin/liaisons/index.blade.php`,
  `Vues/superadmin/entreprises/creer.blade.php`
- `tests/Feature/LiaisonComptaflowTest.php` — 21 épreuves, **20 tombent sans le
  correctif**

**967 épreuves, 967 vertes, 4 007 vérifications.**

##### La moitié Comptaflow — livrée en fichiers, non appliquée

Ce dépôt n'a pas accès à `guysergekouassi/COMPTAFLOW` : une session Claude Code
ne peut pas ajouter un dépôt d'un autre propriétaire que celui avec lequel elle
a démarré. Le travail est donc écrit et rangé dans `docs/passerelle-comptaflow/`,
à remettre à la session Comptaflow :

| Fichier | Contenu |
|---|---|
| `README.md` | Le défaut, le modèle d'authentification visé, la procédure |
| `01-migration-cles-de-liaison.php` | Clé, révocation, index, unicité |
| `02-VerifieCleEntreprise.php` | Middleware `X-Company-Key`, avec la distinction 401 / 403 |
| `03-ExternalCompanyController.php` | `provision`, `revoke`, `verify` |
| `04-routes-api.php` | Les routes et leurs limitations de débit |
| `05-modifications-des-points-existants.md` | Les retouches sur les deux déversements |
| `06-tests-attendus.md` | Ce que les épreuves doivent établir |

Les noms de table et de modèle y sont ceux que la passerelle laisse deviner ;
chaque endroit à contrôler porte un `// À VÉRIFIER`.

**Tant que le middleware n'est pas en place chez Comptaflow, le secret partagé
suffit toujours à écrire dans n'importe quel dossier.** La moitié Selflow ferme
le chemin par le formulaire ; elle ne peut pas fermer celui par l'API.

---

### Lot 16 — Neuf écrans relus par le propriétaire — **TERMINÉ**

#### 16.1 — Trois adresses portaient le numéro de ligne

Deux erreurs 404 (Not Found — introuvable) signalées :
`POST /admin/produits/156/photo` et `POST /admin/clients/52`.

Même cause, et une troisième occurrence trouvée en cherchant. Trois écrans
construisaient une adresse en collant `$modele->id` à un chemin. Or les
adresses de l'application portent l'`uuid` depuis le lot 8.3 — précisément pour
ne pas publier le nombre de pièces de la plateforme. Le lien de route ne
résolvait donc aucun modèle :

| Écran | Ce qui tombait |
|---|---|
| Fiche article et catalogue | **Changer la photo d'un article** |
| Liste des clients | **Modifier un client** |
| Liste des fournisseurs | **Modifier un fournisseur** — personne ne l'avait signalé |

Les trois construisent maintenant leur adresse par le routeur, qui ne peut pas
se tromper de clé.

#### 16.2 — Le compte comptable était exigé sur les cinq types de journal

Il n'a de sens que sur un journal de **trésorerie** : le `521` de la banque, le
`571` de la caisse — celui que chaque écriture du journal mouvemente. Un
journal de ventes ou d'achats n'en a pas : sa contrepartie est le tiers de la
pièce, et elle change à chaque écriture. **Pour créer un journal de ventes, il
fallait inventer une valeur.**

Le champ n'apparaît plus que pour Banque et Caisse. Le propriétaire avait
demandé « uniquement pour Banque » ; la caisse pose le même besoin, et
l'exemple affiché sous le champ le disait déjà — « Ex: 571000, 521000 ». Un
journal de caisse sans compte laisserait la contrepartie de chaque
encaissement indéterminée.

Trouvé en chemin : **la liste des types n'était vérifiée nulle part.** Elle
vivait en dur dans le `<select>`, et la règle de validation acceptait
`string|max:255` — n'importe quelle chaîne entrait en base. Elle vit désormais
sur le modèle, que l'écran et la règle lisent tous deux.

#### 16.3 — On demandait ses identifiants fiscaux à un particulier

NCC, RCCM et régime d'imposition étaient seulement **grisés à 45 % d'opacité**
pour un B2C : trois champs lisibles, cliquables, saisissables — et vides à
jamais, puisqu'un particulier n'en a aucun. Sur la fiche la plus souvent
ouverte de la caisse.

Ils disparaissent pour un B2C, et reviennent pour B2B, B2G et B2F, qui
désignent tous une personne morale. Le compte comptable, lui, reste : il vaut
pour tout le monde. Ce qui n'est pas demandé n'est plus envoyé — un NCC saisi
puis le type basculé sur B2C partait avec le formulaire, et la pièce suivante
était établie en B2B chez la DGI.

#### 16.4 — Le tableau des clés FNE était coupé, sans barre de défilement

La carte portait `overflow:hidden`. Sur sept colonnes, la fin du tableau — les
clés, et la colonne qui permet de les poser — **n'était atteignable par aucun
moyen**, et c'est justement la partie qui sert. La carte laisse défiler, et la
colonne Actions reste collée à droite.

#### 16.5 — Le plan comptable livré n'était pas un plan

L'entreprise recevait les **41 comptes** marqués « communs ». Les **1 256
comptes** de l'acte uniforme restaient un dictionnaire du référentiel, servant
à nommer une subdivision sans jamais entrer dans le plan de personne.

Le compte manquait donc dès qu'on sortait de l'ordinaire — une immobilisation,
un emprunt, une charge de personnel, un impôt autre que la TVA. Il fallait le
créer à la main, en devinant son numéro. **Une imputation sur un compte
inventé ne se rattrape pas** : elle traverse la balance, le grand livre et la
liasse fiscale.

L'entreprise reçoit maintenant le plan **en entier**, posé par lots de 200
lignes. L'intitulé contextuel prime toujours : « État, TVA facturée (18 % —
régime réel) » dit plus que « État, TVA facturée ».

**Ce que ce changement a mis au jour :** la souscription d'un métier inscrivait
ses comptes de famille *s'ils n'existaient pas*. Le plan complet les posant
désormais d'avance, `311100` serait resté « Marchandises A » au lieu de
« Vivres et alimentation ». Le nom du métier prime, et il est maintenant posé
même sur une ligne existante — mais seulement si elle porte encore l'intitulé
générique du référentiel : ce que l'entreprise a renommé à la main n'est jamais
touché.

#### 16.6 — Le trousseau ne se posait qu'une fois

À la création de l'entreprise, et jamais plus. Une entreprise créée avant qu'un
compte ou un journal entre au référentiel — le mobile money, par exemple — ne
l'obtenait plus par aucun chemin.

Deux boutons, l'un sur le plan comptable et l'autre sur les codes journaux,
rejouent la dotation. Rien n'est écrasé : seul ce qui manque est ajouté.

#### 16.7 — Les accès Comptaflow sont les accès Selflow

Décision du propriétaire : **un seul compte pour les deux applications** —
même adresse, même mot de passe. Dans les deux sens : une entreprise qui a
Comptaflow et veut Selflow retrouve les siens.

Ce qui voyage n'est pourtant **jamais le mot de passe** : c'est son empreinte
`bcrypt`, telle qu'elle est en base. Comptaflow la range comme elle arrive, et
le même mot de passe y ouvre le compte — sans que personne, ni le
superadministrateur, ni le réseau, ni le journal d'application, ne l'ait jamais
lu. La route `register-enterprise` de Selflow accepte l'empreinte de la même
façon, pour le sens inverse.

C'est ce qui distingue cette version de celle d'avant, retirée au lot 15 : la
route faisait **choisir par le superadministrateur le mot de passe du compte
d'un client**, et le transportait en clair.

#### 16.8 — Le superadministrateur lie sans attendre de demande

Un client qui souscrit Comptaflow par téléphone n'a pas à cliquer dans un écran
pour que son dossier s'ouvre. Le bouton « Lier maintenant » provisionne
directement.

Ce n'est **pas** le retour de l'ancien « Lier manuellement » : la clé continue
d'être délivrée par Comptaflow, et personne ne la saisit. Seul le déclencheur
change.

#### 16.9 — L'adresse de Comptaflow, et les identifiants, à l'écran

L'entreprise apprenait qu'elle avait un dossier comptable **sans savoir où le
consulter, ni avec quels identifiants**. Les deux manquaient. La carte de
liaison porte maintenant l'adresse — `http://comptaflow.dc-knowing.com/`,
réglable par `COMPTAFLOW_APP_URL` — son adresse de connexion, et la mention que
le mot de passe est celui de Selflow.

- `tests/Feature/EcransDuLotSeizeTest.php` — 15 épreuves
- `tests/Feature/TrousseauALaDemandeTest.php` — 8 épreuves
- `tests/Feature/LiaisonComptaflowTest.php` — 6 épreuves ajoutées (27 au total)

19 des 23 épreuves nouvelles tombent sans le correctif.
**996 épreuves, 996 vertes, 4 068 vérifications.**

---

### Lot 17 — La clé borne aussi ce que l'API rend — **TERMINÉ**

La session Comptaflow a livré sa moitié du lot 15 et signalé, dans son
rapport, que trois de ses points d'entrée restaient sur le seul secret
partagé. **C'était vrai chez nous aussi**, et personne ne l'avait relevé : le
lot 15 avait fermé le chemin par le formulaire, pas celui par l'API.

#### Ce qu'un seul secret volé ouvrait

Le secret est le même pour toutes les entreprises, détenu par le serveur, et
il **ne dit pas qui appelle**. Simulation d'attaque — il fuit par un ancien
salarié, un journal de requêtes, un `.env` recopié sur un poste de
développement :

| Point d'entrée | Ce qu'il rendait |
|---|---|
| `list-companies` | **Toutes les entreprises de la plateforme**, avec adresse, NCC, RCCM, nom du gérant et **adresse électronique de l'administrateur**. L'annuaire complet des clients, et de quoi monter un hameçonnage crédible contre le compte le plus puissant de chaque entreprise |
| `company-info` | La fiche de n'importe laquelle |
| `tier-info` | Le téléphone, l'adresse et le NCC de n'importe quel client de n'importe quelle entreprise — son carnet d'adresses commercial |

#### Ce qui le ferme

La clé du dossier désigne une entreprise et une seule. Présentée en en-tête
`X-Company-Key`, elle borne la réponse à cette entreprise. Une clé qui en
désigne une autre reçoit **403 (Forbidden — accès interdit)** ; une clé
inconnue ou révoquée, **401 (Unauthorized — non authentifié)**. Les confondre
rendrait le journal illisible — on ne distinguerait plus un déploiement mal
configuré d'une tentative de lecture croisée.

`list-companies` ne rend plus que ce qui sert à **rapprocher** un dossier —
identifiant, nom, date, état de liaison. Le détail se demande par
`company-info`, clé en main.

#### Ce qui reste ouvert, et il faut le dire

**La tolérance de transition est encore en place, des deux côtés.** Un appel
sans en-tête passe toujours sur le seul secret. Trois blocs, marqués en
majuscules, à retirer **ensemble** le jour du déploiement conjoint :

| Où | Quoi |
|---|---|
| Selflow | `ExternalSyncControleur::entrepriseDeLaCle()` |
| Comptaflow | `VerifieCleEntreprise::handle()` |
| Comptaflow | le `??` de `ExternalSyncController::entrepriseDeLaRequete()` |

En retirer un ou deux laisse la porte ouverte du côté qu'on n'a pas fermé.
`PasserelleEntranteTest::test_la_tolerance_de_transition_est_encore_ouverte`
documente la porte et **tombera** le jour où elle sera fermée : c'est ce qui
forcera à activer l'épreuve qui la remplace, écrite juste en dessous et
commentée.

#### Ce que la session Comptaflow a rapporté

| Point | Ce qui a été trouvé chez elle |
|---|---|
| Stockage de la clé | Haché pour la recherche, **plus une copie chiffrée** — le haché seul interdisait l'idempotence de `provision`, qui suppose de pouvoir retourner la clé. Elle n'est en clair nulle part |
| `referentiel/deverser` | **N'existait pas dans `main`** : il vivait sur une branche non fusionnée, reprise telle quelle plutôt que réécrite |
| `tier_digits` | **Valait 8, et non 6.** Deux migrations se contredisaient — celle qui posait 6 ne s'exécutait que si la colonne n'existait pas, donc jamais. Corrigé, et nos 6 caractères de `NumerotationTiersService::LONGUEUR` sont bien la référence |
| Lien d'activation | Aucune infrastructure de réinitialisation n'existait ; elle a été construite. Elle sert de repli — le cas normal est l'empreinte du mot de passe Selflow, transmise au lot 16 |

- `tests/Feature/PasserelleEntranteTest.php` — 10 épreuves, **6 tombent** sans
  le correctif (les 4 autres décrivent un comportement déjà juste)

**1 006 épreuves, 1 006 vertes, 4 086 vérifications.**

---

### Lot 18 — L'avis d'ouverture du dossier comptable — **TERMINÉ**

Question du propriétaire : lien d'activation où le client choisit un mot de
passe, ou mot de passe identique à celui de Selflow ?

**Tranché : le mot de passe reste celui de Selflow, et un courriel prévient.**

Le lien d'activation fait choisir un second mot de passe à quelqu'un qui n'a
rien demandé, il expire, il se perd, et il produit exactement ce qu'on voulait
éviter — deux mots de passe pour la même personne. Il reste le **repli** quand
l'empreinte manque.

Mais l'avis, lui, n'est pas du confort. **Un compte s'ouvrait au nom du client,
chez une autre application, sans qu'il en soit informé.** Le
superadministrateur le voyait, l'écran des paramètres le disait à qui allait le
lire ; le titulaire ne savait rien.

#### Ce que le message ne contient pas, et ne contiendra jamais

| Ce qui n'y est pas | Pourquoi |
|---|---|
| **Le mot de passe** | On dit *lequel* c'est, jamais *quel* il est. Un courriel traverse des serveurs qu'on ne choisit pas, se range dans une boîte parfois partagée, et dort des années dans une sauvegarde |
| **La clé de liaison** | Elle ne concerne pas le client : la lui montrer ferait d'un secret d'infrastructure une donnée qui traîne |

Le message porte en revanche **« Vous n'attendiez pas ce message ? »** — une
personne qui reçoit l'avis d'un dossier ouvert à son nom sans l'avoir demandé
doit savoir à qui s'adresser.

#### La réserve, écrite dans le message

Les deux mots de passe sont identiques **au jour de l'ouverture**, et le
courriel le dit ainsi. Si le client change celui de Selflow ensuite, celui de
Comptaflow ne suit pas : **ils divergent en silence**, et le client à qui on a
dit « c'est le même » ne comprendra pas. Trois issues, à trancher plus tard :
l'accepter et le dire (fait), propager le changement par la passerelle
(recommandé, petit lot), ou une connexion unique (chantier).

#### Ce qui a été soigné en chemin

- **Une messagerie en panne ne défait pas la liaison.** L'envoi est enveloppé :
  le contraire laisserait la demande en attente alors que le dossier existe
  déjà chez Comptaflow, et le rejeu en ouvrirait un second ;
- la mise en page tient sur des **tableaux imbriqués et des styles écrits dans
  les balises** — Outlook rend le HTML avec le moteur de Word, Gmail retire les
  feuilles de style. Ce qui serait une faute sur une page l'est ici l'inverse.

- `app/Mail/CompteComptaflowOuvert.php`
- `resources/views/emails/comptaflow/compte-ouvert.blade.php`
- `tests/Feature/LiaisonComptaflowTest.php` — 4 épreuves ajoutées (31 au total)

**1 010 épreuves, 1 010 vertes, 4 091 vérifications.**

---

### Lot 19 — Le point de vente, et la clé qui tourne — **TERMINÉ**

#### 19.1 — Le point de vente ne s'invente plus

**Le nom du point de vente part tel quel à la plateforme de la DGI**, avec
chaque facture, et elle refuse la pièce s'il ne correspond à aucun site
déclaré sur l'espace FNE. Ce n'est pas une commodité d'organisation : c'est
une donnée fiscale, et elle appartient à l'entreprise.

**Quatre endroits en créaient un d'office** — la création par le
superadministrateur, la passerelle entrante, et la caisse **deux fois**, dans
`nouvelle()` et dans `enregistrer()` :

```
nom : « Siège » · ville : l'adresse coupée à la première virgule
commune : « Cocody » ou « Plateau » · responsable : « Superviseur »
```

Trois informations inventées, sous un nom qui n'a aucune raison d'être celui
de l'espace FNE. **La première facture partait à ce nom-là.** L'entreprise
crée le sien ; les quatre créations d'office sont retirées.

#### 19.2 — Le point de vente entre dans les blocages

Il n'y figurait pas, et c'est le plus déterminant de tous : une entreprise
sans point de vente ne peut rien certifier, et le découvrait au premier
encaissement — ou ne le découvrait pas, puisque la caisse en fabriquait un.

`estInscriptionComplete()` devient un comptage :
`elementsInscriptionManquants()` rend la liste, avec pour chaque manque **son
libellé et l'écran où il se règle**.

**Ce que le changement a mis au jour :** l'écran de blocage disait « Terminer
votre inscription… renseigner toutes les informations réglementaires » sans
jamais dire **lesquelles**, et son bouton menait toujours aux paramètres —
même quand ce qui manquait se réglait ailleurs. Il liste maintenant les
manques et mène au premier : les paramètres, le parcours, ou l'écran des
points de vente.

#### 19.3 — Le point de vente actif survit à la déconnexion

Il ne vivait que dans `session('point_de_vente_actif_id')`, et
`deconnecter()` appelle `session()->invalidate()` — ce qui est juste. Le choix
partait avec.

Un responsable de trois magasins **repartait donc chaque matin sur le premier
venu**, sans que rien ne le dise, et pouvait encaisser au nom d'un magasin où
il n'était pas. Une pièce certifiée sous le mauvais site ne se corrige pas :
elle s'annule par un avoir.

Une colonne à part, `utilisateurs.point_de_vente_actif_id`, et non
`point_de_vente_id` : pour un caissier, celui-ci est son **affectation**,
décidée par son responsable. Y écrire le dernier choix ferait qu'un caissier
qui bascule d'écran changerait son affectation. Deux idées, deux colonnes — et
l'affectation prime toujours pour un caissier.

Le point de vente retenu est **revérifié à chaque reprise** : il peut avoir
été supprimé, ou appartenir à une autre entreprise si la valeur a été écrite à
la main.

#### 19.4 — La clé de liaison tourne

Décision du propriétaire : le superadministrateur renouvelle quand il veut, et
une rotation automatique passe chaque mois.

Une clé posée une fois et jamais changée ouvre le dossier comptable aussi
longtemps que l'entreprise existe. La rotation ne rend pas une fuite
impossible : **elle borne sa durée de vie à un mois.**

| Ce qui garantit que rien ne casse | Comment |
|---|---|
| Un appel qui échoue ne coupe rien | **Rien n'est écrit tant que la nouvelle clé n'est pas en main.** L'ancienne reste active, et la rotation se rejoue |
| Les écritures en file repartent bien | `DeverserEcritureComptaflow` relit le modèle en base au moment de s'exécuter : elle lira la nouvelle clé |
| Une requête déjà en vol est acceptée | **Période de grâce tenue par Comptaflow** — l'ancienne clé vaut encore quelques minutes. Sans elle, un déversement parti à l'instant du renouvellement échouerait, rarement et sans qu'on comprenne |
| Comptaflow pas encore déployé | 404 et 405 sont reconnus comme « ce point d'entrée n'existe pas », le message le dit, la clé en place continue de servir |
| Une panne ne déclenche pas une boucle | Un échec est **daté** et met le dossier **au repos douze heures** |
| Un dossier en échec n'arrête pas les autres | Chaque renouvellement dans son propre `try`, et la commande rend toujours la main |

`php artisan selflow:renouveler-cles-comptaflow`, avec `--a-blanc` pour voir
sans appeler. Planifiée le 1ᵉʳ du mois à 3 h — heure où aucune caisse
n'encaisse, donc où une clé qui change ne croise aucun déversement.

L'écran du superadministrateur montre la date de la dernière rotation, signale
celles qui ont dépassé leur durée, et affiche le dernier échec s'il y en a un.

**Ce qui reste dû chez Comptaflow :** le point d'entrée
`POST /api/external/companies/rotate-key` et sa période de grâce. Spécifiés
dans `docs/passerelle-comptaflow/05-…`. Tant qu'il n'existe pas, la rotation
le dit et ne casse rien.

- `tests/Feature/PointDeVenteObligatoireTest.php` — 13 épreuves, **11 tombent**
  sans le correctif
- `tests/Feature/LiaisonComptaflowTest.php` — 11 épreuves ajoutées (42 au total)

**1 034 épreuves, 1 034 vertes, 4 141 vérifications.**

---

### Lot 20 — Choisir la facture d'origine d'un avoir — **TERMINÉ**

Signalé par le propriétaire, console du navigateur à l'appui :

```
GET /admin/ventes/facture-details/169  →  404 (Not Found — introuvable)
SyntaxError: Unexpected token '<', "<!DOCTYPE "... is not valid JSON
```

Le second message découle du premier : le script lisait la réponse en JSON et
recevait la page d'erreur en HTML. **Choisir une facture d'origine ne faisait
rien** — aucun message à l'écran, la modale restait vide, et seule la console
en disait quelque chose.

La liste déroulante rendait `$f->id`, le numéro de ligne, quand les adresses
de l'application portent l'`uuid` depuis le lot 8.3. Et si la requête avait
abouti, l'envoi du formulaire aurait échoué au coup d'après : `parent_id` est
validé `['required', 'uuid', …]`.

**Pourquoi le défaut avait survécu.** Le même écran porte **deux** façons de
choisir la pièce — une liste déroulante et un champ de recherche. Le champ de
recherche avait été corrigé, et le commentaire de son contrôleur décrit
exactement ce défaut ; la liste était restée au numéro de ligne. **Une moitié
réparée cachait l'autre.**

**Le même défaut existait sur l'avoir d'achat**, où personne ne l'avait
rencontré. Corrigé aussi.

C'est la troisième occurrence de la même famille — après la photo d'article,
la fiche client et la fiche fournisseur au lot 16. L'épreuve
`test_le_numero_de_ligne_ne_resout_aucune_facture` fixe la raison plutôt que
le symptôme : ce n'est pas la route qu'il faut assouplir, c'est l'écran qui
doit donner l'identifiant public.

- `tests/Feature/AvoirChoixDeLaPieceTest.php` — 6 épreuves, **2 tombent** sans
  le correctif (les 4 autres décrivent un comportement déjà juste, dont le
  refus de traverser les entreprises)

**1 040 épreuves, 1 040 vertes, 4 152 vérifications.**

---

### Lot 21 — Le déploiement s'arrêtait sur une colonne absente — **TERMINÉ**

Signalé par le propriétaire, depuis le serveur :

```
php artisan migrate
2026_08_09_000003_engagements_calcules ......................... FAIL
SQLSTATE[42000] 1091 Can't DROP COLUMN `quantite_commandee`;
check that it exists
```

**« Tout passe en local, pourquoi ça bloque en ligne ? »** — la question était
la bonne, et la réponse ne se lit pas dans le message d'erreur.

#### La cause, et elle n'est pas dans le fichier qui échoue

`produits.quantite_commandee` et `quantite_a_receptionner` **n'ont jamais
existé sur ce serveur**. Elles ont été ajoutées à
`2026_06_05_000004_creer_table_produits` le **20 juillet** — commit `d6a2227`,
deux lignes —, soit **quarante-cinq jours après la date de cette migration**,
donc longtemps après qu'elle eut été appliquée en production.

**Une migration déjà jouée ne se rejoue pas.** Retoucher son fichier ne change
rien à la base qui l'a passée. Le serveur a gardé un `produits` sans ces
colonnes, pendant qu'en local chaque `migrate:fresh` les recréait. D'où l'écart
exact que le propriétaire décrit :

| | Ce qui se passe |
|---|---|
| **En local** | `migrate:fresh` rejoue tout dans l'ordre, avec les fichiers d'aujourd'hui. Les colonnes sont créées, puis supprimées. Suite verte |
| **En production** | La base porte l'histoire réelle des migrations **telles qu'elles étaient le jour où elles sont passées**. Les colonnes n'ont jamais été là, et le retrait échoue |

Une suite verte ne dit rien de ce second cas. C'est ce que le lot ajoute.

#### Le même écart s'était déjà produit, et avait été traité

Le **même commit du même jour** ajoutait `secteur_activite` et `modules_actifs`
à `2026_06_05_000001_creer_table_entreprises`. Là, quelqu'un avait vu le
problème et écrit
`2026_07_20_133019_add_missing_columns_to_entreprises` — une migration de
rattrapage, datée du jour, qui pose les colonnes sur les bases qui ne les ont
pas.

**`produits` a reçu la retouche, jamais le rattrapage.** Le défaut a dormi
trente-huit jours, jusqu'à ce qu'une migration du 9 août veuille supprimer ce
qui n'existait pas.

#### Ce qui a été corrigé

Pas de migration de rattrapage ici : **ces colonnes doivent disparaître, pas
revenir**. C'est le retrait qui devait tenir compte de leur absence.

Une migration décrit **un état**, non un geste : « ces colonnes ne doivent plus
être là ». Là où elles n'ont jamais été, il n'y a rien à faire.

Quatre autres migrations portaient le même défaut latent, trouvées en
cherchant :

| Migration | Ce qu'elle retirait sans vérifier |
|---|---|
| `2026_06_29_000001_creer_table_stocks` | `produits.stock_actuel`, `stock_minimum` |
| `2026_06_29_000002_creer_categories…` | `produits.categorie` et son index |
| `2026_06_19_000001_ajouter_entreprise_id…` | l'unicité globale de `plan_comptable.numero` |
| `2026_07_24_000002_corriger_unicite_code_ordre…` | l'unicité globale de `ordres_production.code_ordre` |

Toutes ont déjà passé en production ; la correction est préventive. La
migration sœur `2026_07_24_000001` était, elle, déjà gardée — par `try/catch`
et un `indexExists()`.

#### Ce que les épreuves établissent

- **La reproduction** : `up()` de `2026_08_09_000003` est appelée sur une base
  qui n'a jamais eu les colonnes. Sans le correctif, elle échoue avec l'erreur
  de production transposée à SQLite — `no such column: "quantite_commandee"` ;
- **le rejeu** : les colonnes remises, `up()` passe deux fois de suite — ce que
  fait un déploiement relancé après interruption, MySQL n'annulant pas ses
  ordres de structure ;
- **la famille** : aucune migration ne retire une colonne ou un index dans son
  `up()` sans vérifier qu'il est là. Le message d'échec dit pourquoi.

- `tests/Feature/MigrationsRejouablesTest.php` — 5 épreuves, **4 tombent** sans
  le correctif

**1 045 épreuves, 1 045 vertes, 4 166 vérifications.**

---

### Lot 22 — Les deux applications côte à côte — **TERMINÉ**

Premier lot mené avec **les deux dépôts sur la même machine**, et les deux
applications servies en même temps. Ce qui se vérifiait jusqu'ici par des
épreuves et par le rapport d'une autre session s'est vérifié pour de bon. Trois
choses tenues pour acquises se sont révélées fausses.

#### 22.1 — Le travail de Comptaflow n'était pas à faire : il était égaré

Le rapport du 27 août annonçait le point d'entrée de rotation des clés comme
**le** point bloquant. Il existe. Il est écrit, avec sa période de grâce, dans
`993ba92` — « La clé de liaison se renouvelle, et l'ancienne vit cinq minutes
de plus ».

Neuf commits vivaient sur `claude/liaison-cle-par-entreprise`, **jamais
fusionnés**, pendant que `main` avançait de treize commits de son côté —
packs, gouvernance, habilitations, exercice comptable.

**Une fusion de branche aurait écrasé ce travail.** C'est la deuxième fois que
cette passerelle manque de disparaître : la première, un `git push --force` du
12 août l'avait effacée de l'historique.

Les neuf commits ont donc été **reportés un par un** sur le `main` courant,
sans un seul conflit. Le résultat se lit au chiffre : 36 fichiers, 4 215
ajouts, **305 retraits — dont la seule suppression de fichier est
`.env.example2`**. Une fusion à l'aveugle en annonçait 119 et 6 421.

| Ce qui est arrivé dans le `main` de Comptaflow | |
|---|---|
| Réception du référentiel Selflow | le point bloquant des six éditions précédentes |
| Clé par dossier, hachée **et** copie chiffrée | le haché seul interdisait l'idempotence du provisionnement |
| Filtre `X-Company-Key` | 401 si l'on ne sait pas qui appelle, 403 si l'on écrit chez un autre |
| `provision`, `revoke`, `verify`, **`rotate-key`** | et la grâce de cinq minutes |
| L'empreinte du mot de passe | un seul compte pour les deux applications |
| `tier_digits` à 6 | deux migrations se contredisaient ; celle qui posait 6 ne s'exécutait jamais |

#### 22.2 — La suite de Comptaflow était rouge avant de commencer

Et depuis assez longtemps pour qu'on ne sache plus distinguer une régression
d'une panne installée. Quatre causes, aucune liée à la passerelle.

**Trois migrations écrivaient du SQL propre à MySQL** — `UPDATE ... JOIN` et
`ALTER TABLE ... MODIFY`. La suite tourne sur SQLite : elle s'arrêtait sur
« syntax error near "ec" », puis « near "MODIFY" », et rien ne s'exécutait
derrière. La voie MySQL est conservée pour la production ; les autres moteurs
passent par le Blueprint, qui sait changer une colonne sans doctrine/dbal
depuis Laravel 11.

**`UserFactory` était restée le modèle livré par Laravel.** Elle posait
`email`, `email_verified_at` et `remember_token`, que la table `users` n'a pas,
et taisait `last_name`, `role`, `pack`, `is_online`, `is_active` et
`is_blocked`, qui sont obligatoires. `User::factory()` échouait donc à la
première insertion — **et c'est le point de départ de presque toute épreuve à
écrire**.

**`SyscohadaTftDemoTest` avait été écrit contre un schéma antérieur** : `name`
et `email` pour une fiche qui porte `company_name` et `email_adresse`, pas de
`user_id` sur l'exercice ni sur l'écriture, `journal_id` là où la colonne
s'appelle `code_journal_id`, et 1 en « dummy » pour deux clés étrangères qui
sont tenues. Le rapport TFT qu'il vérifie rend désormais les bons montants.

**57 épreuves vertes, 200 vérifications.** La seule ignorée l'est
volontairement : elle attend la chute de la tolérance de transition.

#### 22.3 — La clé chiffrée ne tenait pas dans sa colonne

Première liaison lancée pour de vrai, les deux applications côte à côte :

```
SQLSTATE[22001] 1406 Data too long for column 'comptaflow_sync_key'
```

Comptaflow avait créé le dossier et rendu la clé. **Selflow n'a pas pu la
ranger.** La colonne est un `varchar(255)`, posée en juin quand la clé s'y
écrivait **en clair**. Le lot 15 a posé le chiffrement — cast `encrypted` —
sans toucher à la colonne. Or une clé chiffrée pèse **288 caractères** : elle
n'y est jamais entrée, et n'y serait jamais entrée.

**Pourquoi quarante-deux épreuves vertes ne disaient rien.** SQLite **ignore
la longueur déclarée d'un `varchar`** : il range la chaîne entière sans un mot.
MySQL refuse. La liaison passait au vert sur un chemin que la production ne
pouvait pas emprunter.

C'est la famille du lot 21 prise par l'autre bout : là une colonne absente,
ici une colonne trop étroite. Dans les deux cas, **la base des épreuves ne
ressemble pas à celle de la production**.

`text`, et non `varchar(1024)` : la taille d'un chiffré dépend de la clé, du
vecteur d'initialisation et de l'empreinte. On ne repose pas un plafond qu'il
faudra relever. Les trois colonnes chiffrées de `fne_credentials` étaient déjà
en `text` ; celle-ci était la seule restée en arrière.

**L'épreuve ne tente pas d'écrire** — SQLite accepterait. Elle lit **le type
déclaré** du schéma, que SQLite conserve fidèlement même s'il ne l'applique
pas. Et elle découvre les colonnes chiffrées à la lecture des modèles : une
colonne chiffrée ajoutée demain est couverte sans que personne y pense.

#### 22.4 — La liaison, éprouvée de bout en bout

| Étape | Constat |
|---|---|
| Provisionnement | Comptaflow crée le dossier, génère la clé, la rend |
| **Rejeu après l'échec** | **le même dossier est rendu, pas un second** — l'idempotence tient |
| Rangement chez Selflow | clé chiffrée en base, 50 caractères en clair après déchiffrement |
| Déversement du référentiel | 45 comptes, 10 journaux, arrivés et comptés chez Comptaflow |
| `tier_digits` | vaut bien **6** |
| Rotation | la clé change, l'indice passe de `WOVc` à `Noco` |
| Période de grâce | l'ancienne clé vit encore **289 secondes** sur les 300 annoncées |

#### 22.5 — Deux épreuves qui ne tenaient qu'à la machine

**`PhotoDeLArticleTest` ne passait que sur une machine mal installée.** Pour
éprouver le chemin sans `public/storage`, elle supprimait le dossier — mais
seulement si elle l'avait elle-même créé, précaution juste. Sur tout poste où
`php artisan storage:link` a été lancé, c'est-à-dire l'installation normale,
« retirer » ne retirait rien et l'épreuve tombait. Elle déplace désormais le
dossier public au lieu de toucher au vrai.

**Le tableau de bord général répondait 500 (Internal Server Error — erreur
interne du serveur) selon la machine.** Il appelait `CONCAT()`, que **SQLite ne
connaît qu'à partir de la 3.44**. Le nom d'un employé se compose maintenant en
PHP, comme `RapportControleur` le faisait déjà.

**Quatre autres emplois trouvés en cherchant** — `DATE_FORMAT()`, `YEAR()` et
`MONTH()`, propres à MySQL. Ceux-là marchent en production. Leur coût est
ailleurs : **aucune épreuve ne pouvait couvrir les deux rapports qui les
portent**, l'épreuve tombant avant d'avoir rien vérifié.
`ExpressionSqlPortable` ne garde que ce que la base doit calculer, parce qu'il
sert à regrouper ; le reste se compose en PHP.

- `tests/Feature/ColonnesChiffreesTest.php` — 3 épreuves
- `tests/Feature/SqlPortableTest.php` — 2 épreuves
- Chez Comptaflow : `tests/Feature/AucunSecretVersionneTest.php` — 2 épreuves

---

### Lot 23 — Un déversement est un import — **TERMINÉ**

Trois demandes du propriétaire, le 11 septembre, et une décision qui défait
celle de la veille.

#### 23.1 — L'exercice à l'ouverture, et le refus qui se taisait

Le provisionnement créait le dossier, l'administrateur et la clé, **mais aucun
exercice comptable**. Comptaflow refusait alors chaque écriture en 422
(Unprocessable Content — contenu non traitable), et côté Selflow la tâche de
déversement marquait l'écriture en échec **sans écrire nulle part pourquoi**.
Six écritures « parties », zéro arrivée. Selflow annonce désormais son
exercice ouvert, Comptaflow l'ouvre à la création comme au rejeu, et le refus
se journalise avec son motif (`d5b29c5`).

#### 23.2 — La convention du dossier appartient à Comptaflow

Le soir du 11, le dossier 101 recevait des comptes à six chiffres dans une
configuration à huit, et des journaux de deux à quatre caractères dans une
configuration à quatre. `342d776` avait réglé l'écart **en alignant le
dossier sur Selflow**.

Le propriétaire a tranché dans l'autre sens, et c'est la bonne lecture :
**un déversement est un import.** Tout ce qui entre dans Comptaflow passe par
sa machine d'uniformisation, prend la convention du dossier, et garde le
numéro d'origine rangé dessous. Selflow ne change rien chez lui.

| | Selflow envoie | Le dossier range | Dessous |
|---|---|---|---|
| Compte, dossier à 8 chiffres | `411100` | `41110000` | `411100` |
| Journal, dossier à 4 caractères | `VTE`, `OD` | `VTE1`, `OD01` — voir 24.1 | `VTE`, `OD` |
| Tiers | `410001` | un numéro **régénéré** par Comptaflow | `410001` |

Les écritures désignent toujours les comptes à la manière de Selflow : elles
retrouvent leurs lignes par ce numéro d'origine. C'est le principe de
fixation que l'écran d'importation applique déjà.

La règle vit dans `UniformisationImport`, chez Comptaflow. Elle était écrite
quatre fois dans ses classes d'import, **et les copies avaient divergé** :
l'une complétait un code journal court, l'autre non. Le déversement n'en
avait aucune. Les quatre copies n'ont pas été rebranchées : elles servent
l'écran d'importation, qui marche.

**Le défaut trouvé en éprouvant.** Chercher sur le numéro à la convention,
puis sur `numero_original`, ne retrouvait plus **les dossiers liés avant la
règle** : le déversement y avait rangé `VTE` et `411000` bruts, sans numéro
d'origine. Chaque écriture de ces dossiers serait tombée en « journal
inconnu », et chaque compte se serait créé une seconde fois. La recherche
essaie maintenant trois clés, **une à une et dans l'ordre** — la convention,
l'origine, le brut. Un seul `OR` aurait rendu la ligne que la base voulait
bien rendre.

Le provisionnement cesse d'aligner quoi que ce soit, et un rejeu ne défait
plus le réglage du comptable. Le dossier 101 reste à six chiffres : c'est
désormais son réglage, et seul le comptable le change.

#### 23.3 — Les quatre portes sont fermées

Le propriétaire a demandé pourquoi on ne faisait pas simplement ce qui est
juste. Il n'y avait pas de raison technique de plus : le journal de
Comptaflow ne montrait **aucun appel réel** passé par une tolérance, et
Comptaflow présentait déjà la clé à `company-info` et `tier-info`.

Les quatre sont tombées ensemble. Un appel sans `X-Company-Key` reçoit 401
(Unauthorized — non authentifié), des deux côtés.

**Une exception, voulue** : `list-companies`, chez Selflow, reste accessible
sans clé. Il sert à rapprocher un dossier qui n'est pas encore lié, donc qui
n'a pas de clé à présenter, et ne rend qu'un nom et un identifiant.

**L'ordre de déploiement n'est pas indifférent : Selflow d'abord, Comptaflow
ensuite.** Un Comptaflow ancien ignore l'en-tête que Selflow envoie ; un
Comptaflow à jour refuserait un Selflow qui ne l'envoie pas.

#### 23.4 — L'avoir d'un BAPA est fermé

**La DGI ne normalise pas l'avoir d'un bordereau d'achat aux producteurs
agricoles.** Selflow le proposait : la pièce se serait établie dans les
livres, avec écritures et mouvement de stock, et rien ne serait parti à la
plateforme.

**Deux chemins mènent au bordereau, et un seul se lit dans `type_facture`.**
Une facture d'achat ordinaire dont le fournisseur n'a pas de NCC part aussi
en normalisation BAPA. Fermer sur le seul type aurait laissé passer le cas le
plus courant. `Achat::estBapa()` tient les deux.

La fermeture est posée **au contrôleur**, sur les trois routes de l'avoir
d'achat, et pas seulement à l'écran : masquer un bouton ne ferme pas une
route. Les deux listes de choix écartent les bordereaux, le préfixe `BA-`
compris, et l'écran le dit en une ligne.

**Le périmètre FNE n'est pas touché.** Rien dans `FneService` ni dans les
blocs de certification : on empêche de créer une pièce, on ne change pas ce
qui part à la DGI.

#### 23.5 — Ce qui reste

| Point | Chez qui |
|---|---|
| ~~Les codes journaux s'affichent `VTE0`, `OD00`~~ — faux, corrigé au lot 24 : `VTE1`, `OD01` | — |
| ~~Comptaflow appelle `link-company` chez Selflow, route qui n'existe pas~~ | fait au lot 24 |
| Les quatre copies de la règle dans les imports de Comptaflow | à rebrancher sur `UniformisationImport` |
| ~~Les deux PDF, dont les scripts sont perdus~~ | refaits au lot 24, en HTML imprimé par Chrome |

**Selflow : 1 063 épreuves, 4 197 vérifications, toutes vertes.**

- `tests/Feature/AvoirDeBapaTest.php` — 11 épreuves
- `tests/Feature/PasserelleEntranteTest.php` — la tolérance remplacée par trois refus
- Chez Comptaflow : `DeversementReferentielTest` gagne la convention du dossier
  et les dossiers d'avant la règle ; le refus 401 n'est plus ignoré. **69
  épreuves, 242 vérifications, aucune ignorée.**

---

### Lot 24 — Laisser Comptaflow faire son import — **TERMINÉ**

Le propriétaire a relu le lot 23 et l'a corrigé sur le point qui comptait :
**Comptaflow ne complète pas `VTE` en `VTE0`, il le complète en `VTE1`**, et
`OD` en `OD01`. La normalisation du lot 23 était une copie, et une copie
fausse. « Ne change pas la logique, laisse Comptaflow faire son import. »

Quatre demandes : les deux PDF à jour, la liaison lancée depuis Comptaflow à
réparer, les lignes déjà reçues à renuméroter, et la configuration du dossier
qui suit celle de Comptaflow pour tout — comptes, codes journaux, tiers.

#### 24.1 — Le déversement passe par l'import réel

La règle de Comptaflow vit dans `AdminConfigController::importStaging()` —
deux mille lignes — et ce qu'il y a de décisif n'est pas dans la
normalisation seule :

| Étape de l'import | Ce qu'elle fait d'un code journal |
|---|---|
| `standardizeJournalCode()` | `VTE` sur quatre caractères devient `VTE1`, `OD` devient `OD01`, `BQ1` devient `BQ01` |
| Code déjà valide | gardé tel quel — `MOOV` reste `MOOV` |
| Code invalide | séquence par type, via `CodeJournalController::getNextSequentialCode()` |
| Collision | renuméroté : si le comptable a déjà `VTE1`, celui de Selflow devient `VTE2` |

Et pour un tiers : un numéro déjà conforme — six caractères, bon préfixe,
numérique — est **gardé**, sinon régénéré. Le lot 23 régénérait tout.

Aucune copie ne pouvait tenir cela. Le référentiel de Selflow est donc
**déposé comme l'écran d'import le dépose** : une ligne `ImportStaging`, la
correspondance de colonnes que l'écran ferait choisir — elle ne change jamais,
Selflow envoie toujours les mêmes champs —, puis `ImportCommitJob`, lancé de
façon synchrone. La préparation est lue une fois de plus pour rapporter ce
que l'import écarte et pourquoi : le job ne le dit pas ligne à ligne.

Pour les écritures, `UniformisationImport` ne normalise plus rien : il appelle
`standardizeAccountNumber()` et `standardizeJournalCode()`, rendues publiques.
Le journal se cherche **par le code d'origine d'abord** : chercher `VTE1` en
premier rattacherait les ventes de Selflow au journal du comptable.

La configuration : le provisionnement ne pose plus `tier_digits` ni
`tier_id_type` depuis Selflow. Un dossier neuf prend les défauts de
Comptaflow, que le comptable règle ensuite.

#### 24.2 — Les lignes déjà reçues

`php artisan selflow:aligner-sur-import`, chez Comptaflow, avec `--simuler`
et `--dossier=`. Elle fait tourner **la préparation de l'import** sur les
lignes sans numéro d'origine des dossiers liés.

Le piège : soumise telle quelle, une ligne existante est reconnue par
l'import et déclarée « déjà présente », sans rien générer. Son numéro est
donc remplacé, le temps de la préparation et dans une transaction, par
`~` suivi de l'identifiant — qu'aucune règle ne produit et qu'aucune
recherche par préfixe ne rencontre.

Sur la machine de développement, dossier 101 : `ACH`, `BQE`, `CAI`, `MTN`,
`OMY`, `RAN`, `VTE` deviennent `ACH1` … `VTE1`, `OD` devient `OD01`, `MOOV`
et `WAVE` restent, le tiers `410001` reste. Les écritures ne bougent pas.
La trésorerie, qui recopie le code du journal au lieu de le désigner, suit.

Deux comptes qui tomberaient sur le même numéro **ne sont pas fusionnés** :
des tables renvoient à un compte en cascade, et supprimer l'un peut effacer
des données. La commande le signale.

#### 24.3 — La liaison lancée depuis Comptaflow

Comptaflow appelait `POST /api/external/link-company` chez Selflow depuis ses
deux écrans de liaison. **La route n'existait pas** : 404 (Not Found —
introuvable). L'écran de création ne lisait pas la réponse et annonçait
« créé et lié avec succès ».

`ExternalSyncControleur::lierDossier()` range la clé comme la validation
d'une demande la range — écriture directe, hors `$fillable`, chiffrée — et
envoie le référentiel par `DeverserReferentielComptaflow`, **hors de la
requête** : Comptaflow attend encore la réponse, et le rappeler dans la même
requête bloque un serveur à un seul processus.

Simulation d'attaque : le secret seul autorise l'appel. Il ne doit pas
suffire à envoyer les livres d'une entreprise liée vers un autre dossier.
Une entreprise déjà liée à un **autre** dossier est refusée en 409
(Conflict — conflit) ; le même dossier peut reposer sa clé.

Chez Comptaflow, l'écran de création lit la réponse et dit quand la clé n'a
pas été rangée.

#### 24.4 — Les deux PDF

Les scripts `plan.py` et `etat.py` vivaient dans une session distante et sont
perdus, et reportlab n'est pas sur cette machine. Les deux documents sont
refaits en HTML, imprimés par Chrome sans affichage, à partir de leur texte
extrait et de ce journal. Les sources restent dans le répertoire de travail,
non versionnées : c'est le PDF qui fait foi.

#### 24.5 — Les épreuves

- Selflow : `LiaisonOuverteParComptaflowTest` — 5 épreuves ; la suite entière, 1068 épreuves et 4216 vérifications, toutes vertes.
- Comptaflow : les schémas d'épreuve gagnent les tables que l'import lit —
  `import_stagings`, `sections_analytiques`, `tresorerie`, et ce que les
  modèles filtrent en silence. Les assertions suivent la règle de l'import :
  `VTE1`, `MTN1`, un tiers conforme gardé. 69 épreuves, 239 vérifications.

---

### Lot 25 — Tout sur `main`, et les comptes qui passent en ligne — **TERMINÉ**

Deux demandes du propriétaire : fusionner sur `main` tout ce qui vivait dans
d'autres branches — dont le travail de son collaborateur —, et pouvoir poser
en ligne **le même compte superadmin, avec le même mot de passe**, et le même
compte d'entreprise avec sa configuration, sans ses données.

#### 25.1 — Les branches

| Dépôt | Branche | Contenu | Suite |
|---|---|---|---|
| Selflow | `ServiceScrapping` (Guysergekouassi) | 22 commits : le portail FNE — relevés, rejets, correction, points de vente, factures reçues | fusionnée |
| Selflow | `fix/comptabilite-imputations`, `nouveau-repo/main` | déjà contenues dans `main` | rien à faire |
| Comptaflow | `claude/app-audit-corrections-u2d5x5` | 1 commit : contrôle d'accès côté serveur (`admin`, `superadmin`, `permission`) | fusionnée, `f8a4923` |
| Comptaflow | trois autres branches `claude/*` | leurs commits sont déjà dans `main` sous d'autres empreintes | rien à faire |

**La règle d'or FNE, vérifiée avant la fusion.** La branche du collaborateur
ne touche ni `FneService.php`, ni le timbre, ni le QR, ni les codes TVA, ni
les blocs de certification, ni `FnePayloadTest`. Les jobs de normalisation
gagnent la consignation des refus (`FneRejet::consigner` / `resoudre`) et une
relance quand la plateforme est injoignable : **ce qui part à la DGI ne change
pas**. Deux migrations déjà appliquées sont retouchées, mais sur une seule
comparaison (`(string) $numero`) : sans effet sur une base déjà migrée.

Conflits Selflow : `Achat.php` garde `estBapa()` et `rejets()` ; `api.php`
garde `link-company` et `fne/load-file` ; `AdminControleur` garde la version
de `main`, identique sur le fond. Le journal de la branche est repris sous
« 5 ter » : **sa numérotation de lots lui est propre**, et son titre
« tolérance OUVERTE » était périmé depuis le lot 23.

**Ce que la branche portait de cassé, et que la fusion a réparé.** Sa propre
suite ne passait pas : douze épreuves rouges une fois fusionnée, aucune due à
la résolution des conflits.

| Constat | Correction |
|---|---|
| La route `admin.pdv.load_file_fne` visait `chargerFichierFne`, méthode qui n'existe pas : le chargement à la main d'un relevé rendait 500 (Internal Server Error — erreur interne du serveur) | elle vise `LoadFileFne`, la méthode réelle |
| **Deux routes d'API hors de toute authentification** : `/charger-fichier-fne` vers une méthode inexistante, `/external/fne/load-file` vers une méthode **vide** qui ne vérifiait aucun secret | retirées, avec la méthode vide. Remplie un jour, elle aurait écrit des données fiscales pour qui l'appelle. Le chargement reste possible par l'écran, derrière la connexion |
| Le dernier commit du collaborateur (`2e50585`) pose la règle « un point de vente existant n'est jamais renommé : le point du portail est créé, la pièce lui est rattachée ». Il avait aligné `BoutonCorrigerMaintenantTest`, pas cinq autres épreuves qui attendaient encore le renommage | alignées sur sa règle, comme il l'avait fait : l'ancien point garde son nom, la pièce part sous celui du portail |

Conflits Comptaflow : `main` avait retiré la création de sous-entreprise ; la
branche d'audit la ramenait. Le retrait est gardé. L'archive des suppressions
passe sous l'habilitation de la traçabilité.

#### 25.2 — Le superadmin qui ne passait pas en ligne

Les seeders tirent son mot de passe au hasard quand `SUPERADMIN_PASSWORD`
manque. En ligne, le compte existait, et personne n'en connaissait le secret.
Écrire le mot de passe dans un seeder l'aurait mis dans le dépôt — ce que le
lot de sécurité avait justement retiré.

Deux commandes :

| Où | Commande | Ce qu'elle fait |
|---|---|---|
| Poste local | `php artisan selflow:exporter-comptes --entreprise=<id ou NCC>` | écrit `storage/app/transfert/comptes-selflow.json` |
| Serveur | `php artisan selflow:importer-comptes <fichier> --simuler` puis sans `--simuler`, avec `--effacer` | pose les comptes, dans une transaction |

Ce qui voyage : **l'empreinte bcrypt**, jamais le mot de passe — le même mot
de passe ouvre donc le compte des deux côtés. L'identité fiscale et les
réglages de l'entreprise, son administrateur (`--equipe` pour toute l'équipe),
ses points de vente, ses taxes. Le plan et les journaux se posent par
`TrousseauEntrepriseService::doter()`, comme à toute inscription. L'adresse
FNE de test, qui vit dans l'environnement, est comparée à celle du serveur et
la commande dit quoi poser dans le `.env` si elles diffèrent.

**Le NCC n'est pas unique.** Sur le poste de développement, trois entreprises
portent le même NCC : `DC-KNOWING CGA` (n° 9), `ENTREPRISE TEST 4` (n° 8), et
`DC-KNOWING` sous `1864699 A`. Désignée par son NCC, l'export prenait la
première venue — l'entreprise d'essai. Il refuse désormais un NCC partagé et
demande l'identifiant : `--entreprise=9`. L'import, en ligne, départage par le
nom ; s'il en reste plusieurs, il s'arrête, les nomme, et `--vers=<identifiant>`
tranche. Trois épreuves de plus.

Ce qui ne voyage pas : la clé FNE — **le superadmin la tape en ligne** —, la
liaison Comptaflow, chiffrée avec l'`APP_KEY` du poste, les soldes constatés
par la DGI, les logos, les jetons de session, et toutes les données.

**Simulation d'attaque.** Le fichier est intercepté et le rôle d'un gérant
passe à `superadmin`. Une empreinte SHA-256 du contenu est vérifiée avant
toute écriture : l'import refuse, rien n'entre. Le fichier est écrit sous
`storage/app`, que git ignore ; il ne se joint à aucun courriel.

#### 25.2 bis — Ce que la première mise en ligne a montré

Le propriétaire a importé les comptes en ligne. Trois choses ne tenaient pas.

| Constat | Cause | Correction |
|---|---|---|
| Le modal des clés FNE répondait « Erreur réseau », en ligne comme en local : aucune clé ne pouvait être saisie | le bouton « Gérer » passait le **numéro de ligne** de l'entreprise, là où ses routes se lient par l'identifiant public (`IdentifiantOpaque`) : 404 (Not Found — introuvable) sur chaque appel. La page 404 n'étant pas du JSON, `res.json()` levait, et le `catch` parlait de réseau | le bouton passe `getRouteKey()`. Une réponse illisible est dite telle quelle, avec son code, et la session expirée — 419 — l'est en clair |
| **La production contenait des données de démonstration** — DC-KNOWING, B-HOME, leurs articles et leurs ventes | `deploy-production.sh` lançait `SelflowCompleteSeeder` **à chaque déploiement**. Ce jeu commence par **vider** les entreprises, les utilisateurs, les clés FNE, les ventes et les écritures, puis recrée deux entreprises fictives et un superadmin au mot de passe tiré au hasard. C'est la vraie raison du « superadmin qui ne passe pas en ligne » | la ligne est retirée du script. Le jeu refuse une base qui porte des entreprises, et toujours un serveur de production ; `selflow:seed-massif` refuse la production, `--force` compris. `deploy-seed.sh` refuse `APP_ENV=production` |
| Les scripts de déploiement **imprimaient des mots de passe en clair** : `[retiré le 17/12/2026]`, `[retiré le 17/12/2026]`, `[retiré le 17/12/2026]` | versionnés depuis juillet, sur un dépôt distant | retirés. Si l'un d'eux sert encore quelque part, il est à changer |

Chez Comptaflow, le tableau de bord superadmin tombait en 500 (Internal Server
Error — erreur interne du serveur) : la fusion de l'audit avait apporté un
commentaire CSS qui disait « après @vite », et Blade compile une directive
partout, commentaires compris. `ccf4f6d`.

- `GestionDesClesFneTest` — 8 épreuves.

**La suite qui ne finissait pas.** Deux passages de la suite se sont figés —
dix heures pour le premier —, toujours sur `ReleveDesQuUnePieceEstRefuseeTest`.
L'épreuve pointe exprès le scraper vers `node-qui-n-existe-pas`. Sous Windows,
`start /B` sur un programme introuvable ouvre **une fenêtre d'erreur système
qui attend un clic**, et `pclose()` attend avec elle. La suite fusionnée la
veille n'était passée que parce que quelqu'un avait fermé la fenêtre. Un
Selflow servi sous Windows sans Node aurait figé la normalisation de la même
façon. `ScraperPortailFneService::detacher()` vérifie désormais que le
programme existe avant de le lancer ; sinon il lève, `lancerPourLogin()`
journalise, et la demande reste en file.

Le déploiement charge désormais le référentiel (`ReferentielSeeder`, qui ne
supprime rien) : en ligne, « Configurer mon entreprise » s'arrêtait sur
« le catalogue des domaines d'activité n'est pas chargé ».

#### 25.2 ter — La suite du collaborateur (`suite-scrapping`)

Guysergekouassi avait continué après le 01/09 sans pousser. Sa première
tentative a échoué en 403 (Forbidden — accès interdit) : son `origin` visait
IT-dcknowing/Selflow, où il n'écrit pas. **Le dépôt de base est
meledjeabrahamagnimel-lgtm/Selflow** ; IT-dcknowing/Selflow est un miroir,
alimenté à chaque poussée.

Deux commits (08/09 et 15/09), 28 fichiers : les factures reçues du portail
entrent dans l'écran des factures d'achat et portent un site, leur document
DGI s'affiche, le relevé des achats passe toutes les cinq minutes, un canal de
journal `portail_fne` distinct, deux routes d'API sous `hub.token`.

| Vérifié | Constat |
|---|---|
| Règle d'or FNE | aucun fichier gelé ; les deux migrations ne touchent que `portail_fne_factures_recues` (`point_de_vente_id`, `fichier_pdf`) et vérifient ce qu'elles posent |
| Avoir de BAPA | toujours fermé à ses trois points dans le résultat fusionné |
| Routes d'API | `POST /api/portail-fne/achats/relever` et `GET /api/portail-fne/achats` sous `hub.token`, qui refuse en 401 (Unauthorized — non authentifié) sans jeton **et** sans jeton configuré |
| Conflit | `ScraperPortailFneService::detacher()` : la vérification du programme (15/09) et la fermeture du journal avant l'enfant (08/09) se complètent — gardées toutes deux |

Six de ses épreuves attendaient qu'un lancement vers un Node introuvable
« réussisse » (202, verrou posé) : elles ne passaient que parce que `start /B`
ne signale pas l'échec, au prix de la fenêtre qui figeait la suite. Elles
lancent désormais `php`, qui existe partout où la suite tourne et s'arrête
aussitôt sur un script absent.

#### 25.3 — Les épreuves

- `TransfertDesComptesTest` — 8 épreuves : même mot de passe en ligne, rien
  de ce qui ne doit pas voyager, relance sans doublon, mot de passe réaligné,
  simulation, fichier retouché refusé, export sans entreprise, effacement.
- Selflow, suite entière après fusion : **1221 épreuves, 4836
  vérifications**, toutes vertes.
- Comptaflow après fusion : 69 épreuves, 239 vérifications.

---

### Contrôle du 17 décembre 2026 — avant la présentation — **TERMINÉ**

Corrections validées par le propriétaire le 17/12 (cahier de tests
`Tests_SellFlow_maj.xlsx` et audit de sécurité). Une branche par groupe, toutes
fusionnées dans `main`. Rien de ce qui part à la DGI n'a changé
(`FnePayloadTest` vert). La CGA n'a pas été touchée, sur consigne.

- `securite-habilitations-et-api-mobile` : un délégué ne peut plus se
  promouvoir ni toucher l'administrateur principal (`Regles/GestionDuPersonnel`) ;
  middleware `habilitation` sur l'API mobile admin ; jeton API qui expire après
  30 jours (colonne `jeton_api_expire_le`, lue seulement si la migration est
  jouée) ; superadmin refusé à la connexion Google ; SVG refusé partout ; pages
  d'abonnement réservées au titulaire (`admin.titulaire`) ; lien de
  réinitialisation construit sur `APP_URL` ; route de devis morte retirée.
- `avoir-confirme-chiffre-affaires-et-decimales` : l'avoir de vente porte le
  statut **« Confirmé »** au lieu de « Payé » (`Vente::STATUT_AVOIR`, un seul
  mot à changer pour le renommer) ; reste à payer = dû moins les avoirs ; CA net
  des avoirs, marge sur le HT net ; comparaison au centime ; vues de facture :
  centimes affichés (directive `@montant`) et noms échappés, sans rien changer
  à l'envoi FNE.
- `pages-mortes-et-messages-selflow` : redirection vers `/login`, page 403 pour
  un module inactif, `PagesMortesTest` (aucune route GET en 500).
- `retrait-mots-de-passe-et-factures-du-depot` : anciens mots de passe retirés
  du journal, de la passation, des semeurs et d'un test (l'historique Git n'est
  pas réécrit : comptes à changer s'ils servent encore) ; huit factures FNE
  réelles retirées de `CONFIGURATION FNE/`.
- `tests-de-securite-selflow` : 71 épreuves d'attaque dans
  `tests/Feature/Securite/` (sans connexion, entre entreprises, élévation de
  droits, attribution en masse, fichiers piégés, XSS, redirections, SQL, CSRF,
  connexion, jetons, chaque écran de chaque profil). Corrigé : site non affecté
  activé par l'API, empreintes de mot de passe dans le journal d'audit, jetons
  gardés après un mot de passe repris, limite par poste à la connexion, XSS sur
  la saisie d'un achat et la fenêtre entreprise du superadmin, clé ComptaFlow
  affichée, et cinq écrans en erreur 500.

Reste ouvert : la route `api/cga_connect/link/{userId}` signe une connexion
sans authentification (CGA gelée sur consigne, à corriger dès qu'elle rouvre) ;
quelques `innerHTML` côté JS ; `SoldeClientService` et le reste à payer des
documents imprimés ne déduisent pas encore les avoirs.

## 5 ter. Le chantier du portail FNE — branche `ServiceScrapping`

Mené en parallèle par Guysergekouassi, du 24/08 au 01/09/2026, et fusionné
dans `main` le 14/09/2026. **Sa numérotation de lots lui est propre** : son
« lot 22 » n'est pas le lot 22 ci-dessus. Les lots sont repris tels qu'il les
a écrits. Ce chantier n'a touché ni `FneService.php` ni le payload : il
consigne les refus, relève le portail et corrige les points de vente.

### Lot 9 — Les relevés du portail FNE — **TERMINÉ (import), RAPPROCHEMENT EN ATTENTE**

Le portail de la DGI porte, par entreprise, des informations qu'aucune API ne
rend : l'adresse déclarée, la commune, le quartier, le solde d'alerte des
stickers, l'activation du timbre de quittance et du bordereau d'achat agricole,
et la liste des points de facturation ouverts. Elles se relèvent à l'écran. Le
relevé arrive sous forme de **deux fichiers par entreprise**, nommés
`<login>_<date>.json` (la fiche) et `<login>_<date>.xlsx` (les points de
facturation). Le login est le NCC.

| Élément | Détail |
|---|---|
| Migration | `2026_08_23_000001_portail_fne_scraping` — trois tables |
| `portail_fne_imports` | un fichier lu, une ligne : nom, date, empreinte SHA-256, contenu brut, statut |
| `portail_fne_fiches` | le JSON interprété, quatorze champs, plus un fourre-tout `champs_inconnus` |
| `portail_fne_points_facturation` | une ligne par point : nom, outil, terminal, statut, établissement, dates DGI |
| Service | `ImportPortailFneService` — `importerDossier()`, `importerFichier()` |
| Commande | `php artisan portail-fne:importer [--dossier=] [--fichier=]` |
| Dossier | `config('selflow.portail_fne.dossier_import')`, variable `PORTAIL_FNE_DOSSIER_IMPORT` |
| Tests | `tests/Feature/ImportPortailFneTest.php` — 7 tests |

**Ce que l'import ne fait pas, et c'est le point important.** Il n'écrit rien
dans `entreprises`. Trois des champs relevés — `timbre_quittance`, `bapa`,
`sticker_solde_alerte` — commandent le comportement fiscal de l'application :
les recopier automatiquement ferait changer une facture parce qu'un fichier a
été déposé dans un dossier, sans que personne ne l'ait décidé, et sur la foi
d'un relevé dont rien ne garantit la fraîcheur.
`PortailFneFiche::ecartsAvecEntreprise()` montre les différences ; **les
appliquer reste à faire, et doit se voir avant de s'appliquer.**

Trois décisions de lecture, prises contre des façons de faire plus simples :

- **le nom du fichier fait foi pour le rattachement.** Un fichier hors
  nomenclature est refusé et signalé plutôt que rattaché au hasard : ranger le
  relevé fiscal d'un client chez un autre ne se répare pas ;
- **l'empreinte du contenu tient lieu de marque de traitement**, pas le
  déplacement du fichier. Le dossier d'origine reste intact et la commande se
  relance sans précaution ;
- **la lecture du tableur suit les en-têtes, jamais les positions.** Le portail
  peut réordonner ses colonnes ; un import qui compte les colonnes rangerait
  alors un statut dans un identifiant d'établissement.

**Le ramassage est planifié**, dans `routes/console.php` :
`portail-fne:importer` toutes les heures, sans chevauchement, sortie dans
`storage/logs/portail-fne.log`. Toutes les heures et non toutes les minutes :
un relevé se produit au mieux une fois par jour. Le passage est sans effet
quand rien n'a changé, l'empreinte reconnaissant un fichier déjà lu — il n'y a
donc rien à préparer avant le premier passage, et rien à déplacer après.

Le scraper, lui, reste extérieur à Selflow : l'application ne va chercher les
relevés nulle part, elle lit un dossier. Ce qui dépose les fichiers dans ce
dossier — un script lancé à la main, une tâche planifiée, un dossier
synchronisé — ne la regarde pas.

Le premier relevé réel (`1864699A`, DC-KNOWING CGA, 21/08/2026) est en base. Le
rapprochement montre déjà sept écarts, dont le timbre de quittance et le
bordereau d'achat actifs au portail et inactifs dans Selflow, et un solde
d'alerte de 5 000 stickers contre 5. **À arbitrer avec le propriétaire** : c'est
Selflow qui a tort, ou c'est le portail qui porte une valeur par défaut.

---

### Lot 10 — Du rejet de la DGI au relèvement du portail — **POSÉ, MIGRATION À APPLIQUER**

Le lot 9 rangeait des relevés que rien ne consultait. Celui-ci relie les deux
bouts : une pièce refusée par la plateforme déclenche un relèvement, et le
relevé qui arrive sert à expliquer le refus.

**Le point de départ était un trou.** `FneService::messageRejet()` assemblait
déjà un message précis — champ fautif, valeur envoyée, raison de la DGI — et ce
message finissait dans un `Log::warning` (`NormaliserFactureFne.php:107`). Un
rejet survenu la nuit ne laissait, au matin, qu'une ligne dans un fichier que
personne ne relit. **On ne diagnostique pas ce qu'on n'a pas gardé.**

| Élément | Détail |
|---|---|
| Migration | `2026_08_24_000001_fne_rejets_et_demandes_releve` — deux tables |
| `fne_rejets` | une pièce refusée : pièce, login, message, champs mis en cause, statut, diagnostic |
| `portail_fne_demandes` | la file des relevés attendus : login, motif, statut, import qui l'a servie |
| Service | `DiagnosticFneService::diagnostiquer()` — lit, compare, n'écrit rien |
| Commandes | `portail-fne:demandes [--json]`, `fne:diagnostiquer-rejets [--rejet=] [--tous]` |
| Planification | `fne:diagnostiquer-rejets` à la 10e minute, juste après le ramassage |
| Tests | `tests/Feature/DiagnosticRejetFneTest.php` — 10 tests |

**Ce que le rapprochement produit.** À la place de la piste générique écrite en
dur dans `pisteDeCorrection()` :

> « Le nom du point de vente doit être déclaré à l'identique sur votre espace FNE. »

il rend un constat :

> « Vous avez envoyé « FACTURATION SIEGE ». Le portail, relevé le 21/08/2026,
> déclare « FACTURATION SIÈGE ». Le plus proche est « FACTURATION SIÈGE ». »

**Rien ne se corrige tout seul, et c'est le point du lot.** Le service lit et
compare ; il n'écrit ni dans la pièce, ni dans l'entreprise, ni dans le
paramétrage. Trois raisons, dont la première est bloquante :

1. la règle d'or l'interdit — `timbre_quittance`, `bapa` et
   `sticker_solde_alerte` commandent le comportement fiscal ;
2. **on ne sait pas qui a raison.** Les sept écarts de DC-KNOWING le montrent :
   un solde d'alerte à 5 000 au portail contre 5 dans Selflow, où 5 000
   ressemble fort à une valeur par défaut jamais touchée ;
3. **une facture certifiée à tort est pire qu'un rejet.** Un rejet se voit et se
   répare ; une correction automatique qui « fait passer » la pièce produit un
   document opposable, transmis à la DGI, différent de ce que l'entreprise croit
   avoir émis. C'est exactement ce que les six écarts de la règle d'or décrivent.

Quatre décisions de conception, prises contre des façons de faire plus simples :

- **`FneService` n'est pas touché.** Les champs rejetés se relisent dans le
  corps brut de la réponse, que le service conserve déjà sous `errors.api_error`
  — plutôt que de découper le message français, qui est fait pour être lu. Les
  quatre points de rejet (`NormaliserFactureFne`, `NormaliserAchatBapaJob`,
  `BatchNormalisationJob`, `FneDashboardControleur`) reçoivent une ligne chacun ;
- **la demande de relevé s'ouvre dans `FneRejet::consigner()`**, pas chez
  l'appelant. Confier cette ouverture aux quatre endroits qui normalisent une
  pièce, c'est s'assurer qu'un cinquième l'oubliera ;
- **une demande n'est fermée que par l'arrivée d'un fichier**, jamais par la
  parole du scraper. Un scraper qui échoue en silence laisse sa demande ouverte,
  et c'est le seul endroit où l'on verra qu'il ne fonctionne plus ;
- **un champ que le portail n'affiche pas est dit hors de portée**, pas passé
  sous silence : `clientNcc` met en cause le NCC du *client*, absent du portail
  de l'entreprise. Un diagnostic muet se lit comme un diagnostic favorable.

**Le contrat avec le scraper tient en une commande.**
`php artisan portail-fne:demandes --json` rend la liste des logins attendus, et
rien d'autre :

    ["1864699A", "2201455B"]

Selflow ne sait pas comment le portail est consulté — script lancé à la main,
tâche planifiée, navigateur piloté — et n'a pas à le savoir. Il dit ce qu'il
attend ; le scraper vient le lui demander et dépose ses fichiers dans le
dossier d'import. Le scraper lui-même reste à écrire, et arrive prochainement.

**Migration appliquée** le 24/08/2026 : `fne_rejets` et `portail_fne_demandes`
sont en base réelle, et les deux commandes répondent.

#### L'environnement du scraper — posé le 24/08/2026

- **`SCRAPER-PORTAIL-FNE/`** accueillera le script, sur le modèle de
  `PASSERELLE-COMPTAFLOW/`. Il porte déjà `CONSIGNES-POUR-LE-SCRAPER.md` : la
  file à lire, la nomenclature des fichiers, les quatorze clés du JSON avec un
  exemple réel, les en-têtes du tableur, et ce que le scraper n'a **pas** à
  faire — ne rien déplacer, ne fermer aucune demande, ne toucher à aucune table.
  Une exception `.gitignore` a été ajoutée : la règle `*.md` masquait le fichier,
  comme elle avait masqué `CLAUDE.md` en son temps.
- **Le dossier d'import a déménagé** de `Pictures/k` vers
  `storage/app/portail-fne/`, l'endroit que `config/selflow.php` désignait déjà
  par défaut. Les deux relevés réels de DC-KNOWING l'ont suivi ; l'import les a
  reconnus à leur empreinte et n'a rien redoublé — la preuve, au passage, que le
  mécanisme tient même quand les fichiers changent de place. `.env` pointe
  désormais dessus.
- **`deploy-production.sh` dit enfin les deux choses qui manquaient** : créer
  `storage/app/portail-fne` (son contenu n'est pas versionné, donc le dossier
  n'arrive pas avec le dépôt), et poser la ligne cron du planificateur. Sans
  elle, ni la reprise des écritures Comptaflow, ni le ramassage des relevés, ni
  le rapprochement des rejets ne tournent — et rien ne le signale.

**Reste à recevoir :** le script du scraper lui-même. Il n'a qu'à lire
`portail-fne:demandes --json` et déposer ses fichiers ; tout le reste est
branché. — **Reçu le 26/08/2026, voir le lot 12.**

### Lot 11 — L'écran des pièces refusées — **TERMINÉ**

Le rapprochement du lot 10 écrivait son constat chaque heure. **Personne ne
pouvait le lire.** Une facture refusée la nuit, un diagnostic posé à 1 h 10, et
rien à l'écran : tout le mécanisme était aveugle.

| Élément | Détail |
|---|---|
| Contrôleur | `RejetFneControleur` — `index`, `diagnostiquer`, `appliquer`, `resoudre` |
| Vue | `Vues/fne/rejets.blade.php` |
| Routes | `admin.fne.rejets*`, dans le groupe `modules:comptabilite` |
| Barre latérale | « Pièces refusées », avec le compte des rejets ouverts en pastille |
| Tests | `tests/Feature/EcranRejetsFneTest.php` — 8 tests |

**Le rejet se referme enfin tout seul.** `STATUT_RESOLU` était déclaré et rien ne
le posait : une facture qui repartait et passait laissait son refus ouvert pour
toujours. `FneRejet::resoudre()` est appelée aux six points de succès. Une file
qui ne se vide jamais cesse d'être lue, et c'est ainsi qu'on rate le rejet
suivant.

**Un seul geste de correction est offert, et il est descriptif.** Renommer un
point de vente pour l'aligner sur ce que le portail déclare — le même geste que
depuis l'écran des points de vente, à ceci près que la valeur du portail est
affichée en face. Il ne s'offre **que** si le portail ne déclare qu'un seul nom :
avec deux, la machine ne choisit pas à la place de qui a établi la pièce.

Appliquer la correction **rouvre le rejet et efface son diagnostic** : celui-ci
décrivait un écart qui n'existe plus, et un constat périmé affiché comme actuel
est pire que pas de constat.

**Les écarts de fiche restent montrés et non appliqués.** Ils ont leur tableau en
bas d'écran, avec la raison écrite en clair et un lien vers les paramètres de
l'entreprise. Aucune route ne permet de les recopier ; une épreuve le vérifie.

Deux prises au vol par des épreuves déjà en place, et c'est ce qu'elles valent :

- **`HabilitationsTest`** a refusé les quatre routes neuves, non classées. En les
  rangeant, un choix s'est imposé : `appliquer` va sous **`gestion_pdv`** et non
  `factures_vente` comme ses trois voisines. La ranger avec les factures
  ouvrirait à qui saisit des ventes une porte latérale vers le renommage des
  points de vente de l'entreprise.
- **`FIELD()` n'existe que chez MySQL.** L'ordre d'affichage — ouverts d'abord,
  classés en dernier — passe par un `CASE`. C'est le piège qui fait déjà tomber
  `TableauDeBordGeneralTest` avec `CONCAT` : une requète qui ne passe pas sur
  SQLite n'est jamais éprouvée.

Le cloisonnement répond **404 et non 403**, comme le lot 8.3 l'a établi : un 403
confirmerait que la pièce existe, et les identifiants sont séquentiels. Vérifié
par mutation — la garde retirée, l'épreuve tombe.

**Ce que les épreuves ne couvrent pas, et il faut le savoir :** `resoudre()` est
éprouvée comme méthode, pas comme branchement. Les six appels aux points de
succès ont été posés à la lecture ; les éprouver demanderait de simuler la
plateforme à chacun d'eux.

#### Deux fins de course — 24/08/2026

**Un diagnostic ne vieillit plus en silence.** Un rejet passé à `diagnostique`
n'était plus jamais repris : si le relevé du jour était périmé, le constat
restait périmé avec lui, et l'écran affichait comme actuel un rapprochement fait
sur des données mortes. Le diagnostic porte désormais **l'identité du relevé**
(`releve.fiche_id`) et non sa seule date — deux relevés du même jour existent, et
une date formatée se compare mal. La commande horaire reprend les rejets
diagnostiqués et écarte ceux qui décrivent déjà le dernier état connu, pour ne
pas réécrire la même chose toutes les heures. `--tous` force la réécriture.

Un diagnostic sans identité de relevé — ceux écrits avant que le champ n'existe —
est tenu pour dépassé et rejoué une fois.

**Une demande qui traîne se voit.** Une demande ouverte est un signal voulu :
c'est ainsi qu'on voit qu'un scraper ne répond plus. Encore fallait-il que
quelqu'un le voie — sans l'âge, une demande de mars ressemble à une demande de
ce matin, et la seule façon de s'en apercevoir était de remarquer un chiffre qui
ne bouge pas, ce qui suppose de l'avoir remarqué la veille.

| Où | Quoi |
|---|---|
| `config('selflow.portail_fne.delai_alerte_heures')` | 24 h par défaut — un relevé se produit au mieux une fois par jour |
| Écran des rejets | bandeau rouge, login par login, avec l'âge et les trois causes possibles |
| `portail-fne:demandes` | colonne « Attend depuis » et avertissement |
| `fne:diagnostiquer-rejets` | avertissement à l'écran **et** `Log::warning` dans `portail-fne.log` |

Les trois causes sont nommées à l'écran parce qu'aucune ne se corrige toute
seule : le relevé n'est pas lancé, il dépose ailleurs que dans le dossier
d'import, ou le NCC de l'entreprise ne correspond pas au login du portail.

**`STATUT_ABANDONNEE` a enfin un sens.** Une demande est ouverte par un rejet ;
quand tous les rejets de ce login sont refermés — les pièces sont passées — le
relevé n'a plus d'objet. La laisser ouverte ferait passer pour une panne du
scraper ce qui n'est qu'une demande devenue sans cause. L'abandon est
conditionnel : dix rejets ne partagent qu'une demande, et en refermer un seul ne
l'éteint pas.

Le signalement passe aussi quand il n'y a **aucun** rejet à rapprocher : une
demande peut traîner seule, le rejet qui l'avait ouverte ayant été classé
entre-temps. C'est même le cas où personne ne regarde.

Trois épreuves de plus, vérifiées par mutation : l'ancien comportement rétabli,
le rafraîchissement tombe.

### Lot 12 — Le scraper du portail — **TERMINÉ, ÉPROUVÉ SUR LE PORTAIL LE 27/08/2026**

Le script qui manquait depuis le lot 10 est arrivé. Il vient d'un script
d'automatisation écrit à part (`Documents/scraping/fne.js`), qui faisait déjà
l'essentiel : Playwright, connexion, page Paramétrage, export Excel, et la
bonne nomenclature `<login>_<AAAAMMJJ>`. Il vit désormais dans
`SCRAPER-PORTAIL-FNE/`, branché sur la file et sur le dossier d'import.

| Périmètre | Fichier |
|---|---|
| Le scraper | `SCRAPER-PORTAIL-FNE/fne.js` |
| Vérification hors portail | `SCRAPER-PORTAIL-FNE/verifier-extraction.js` — 18 contrôles |
| Accès aux portails | `SCRAPER-PORTAIL-FNE/identifiants.json` — **ignoré par git** |
| Configuration | `SCRAPER-PORTAIL-FNE/.env`, modèle dans `.env.exemple` |
| Mode d'emploi | `CONSIGNES-POUR-LE-SCRAPER.md`, section « Le scraper livré » |

**Six écarts corrigés entre le script d'origine et le contrat.**

- **Il ne lisait pas la file.** Il prenait un login en argument. Il appelle
  maintenant `php artisan portail-fne:demandes --json` depuis la racine du
  projet, et boucle. Une file vide n'ouvre même pas le navigateur.
- **Il déposait par HTTP vers `URL_SERVER`, qui n'existe pas.** Selflow n'a
  aucune route d'upload : il lit un dossier. Le dépôt local est devenu le mode
  normal, `PORTAIL_FNE_DOSSIER_IMPORT` étant lu dans le `.env` du projet —
  rien à recopier. L'envoi HTTP reste possible pour le jour où le scraper
  tournera ailleurs que sur le poste de Selflow.
- **La clé d'API partait dans le fichier.** Son en-tête promettait qu'elle
  n'était « jamais consignée », mais le filtre n'écartait que les champs de
  type `password` — or le portail la rend dans un champ texte ordinaire. Le
  fichier déposé est lu, archivé en `contenu_brut` et conservé : ce qui y entre
  y reste. Elle est désormais écartée par son libellé.
- **Les interrupteurs et les listes déroulantes n'étaient pas lus** :
  l'extraction ne regardait que `input` et `textarea`. « Timbre de quittance »
  et « Bordereau d'achat de produits agricoles » commandent le comportement
  fiscal ; les manquer revenait à relever une fiche muette sur l'essentiel.
  Piège rencontré à la vérification : un `<button role="switch">` porte
  `type="submit"` par défaut et se faisait écarter comme un bouton ordinaire.
  **Le rôle prime maintenant sur le type.**
- **Les libellés tombent sur les clés du référentiel.** Le portail écrit ce
  qu'il veut ; la comparaison se fait sans accents, sans casse et sans
  ponctuation, puis la clé canonique est réécrite au caractère près. Vérifié :
  les quatorze clés produites correspondent exactement, ordre compris, à
  `ImportPortailFneService::CHAMPS_FICHE`. Un libellé inconnu n'est pas perdu —
  il part tel quel et Selflow le range dans `champs_inconnus`.
- **Un échec ne se lit plus comme un succès.** En dessous de quatre champs
  reconnus, rien n'est déposé et la demande reste ouverte : sans ce garde-fou,
  une page changée aurait produit une fiche de quatorze `null`, servi la
  demande, et affiché quatorze écarts au rapprochement. Un login qui échoue
  n'arrête pas les autres et laisse une capture dans `erreurs/`. Une file
  illisible remonte sa cause — « base injoignable » — au lieu de passer pour
  une file vide.

**Un contexte de navigateur neuf par login.** Deux entreprises ne partagent
jamais une session : ranger le relevé de l'une chez l'autre ne se répare pas.

**Ce que le scraper ne fait toujours pas**, et c'est le contrat : il ne ferme
aucune demande, ne déplace rien, ne touche à aucune table. Une demande n'est
servie que lorsque `portail-fne:importer` range réellement un fichier portant
ce login.

**Les mots de passe vivent dans `identifiants.json`, côté scraper.** Selflow ne
transmet que des logins — c'est écrit dans les consignes et ce n'est pas une
commodité : mettre des mots de passe de portail en clair dans la base, ou les
faire sortir d'une commande artisan, aurait étendu la surface d'un cran pour
rien. Le fichier est ignoré par git, comme le `.env` du scraper.

#### Le lancement automatique — posé le 26/08/2026

Accroché au planificateur déjà en place (`routes/console.php`), et non à une
seconde tâche Windows que personne ne penserait à surveiller. Tout finit dans
`storage/logs/portail-fne.log`, avec le ramassage et le rapprochement.

| Quand | Quoi |
|---|---|
| Toutes les heures, minute 40 | `node fne.js` — sert la file |
| 02:30 chaque nuit | `node fne.js --tous` — tient les fiches à jour |

Le cycle : un rejet à 15:05 ouvre une demande, le scraper la sert à 15:40,
`portail-fne:importer` range à 16:00, `fne:diagnostiquer-rejets` rapproche à
16:10.

- **Toutes les heures et non toutes les dix minutes.** File vide — le cas
  ordinaire — le passage s'arrête sans ouvrir le navigateur et ne coûte rien.
  File pleine, il ouvre une session sur le portail de la DGI : y retourner six
  fois par heure avec un mot de passe éventuellement faux ferait bloquer le
  compte.
- **`runInBackground`**, sans quoi la minute du planificateur reste occupée
  pendant les dizaines de secondes d'un relevé. Verrou expirant à 30 min (2 h la
  nuit) : un navigateur planté ne doit pas condamner tous les passages suivants.
- **Allumé sur ce poste** (`PORTAIL_FNE_SCRAPER_ACTIF=true`), après vérification
  que le drapeau était trop prudent : sans `identifiants.json`, les deux
  passages sortent en code 0 sur une seule ligne — « rien à relever » — et non
  en erreur. Le journal ne se remplit donc pas pour rien, et le mot de passe
  manquant n'est signalé qu'au moment où une demande le réclame vraiment. Le
  drapeau reste à `false` dans la configuration par défaut, pour un poste où le
  scraper n'existe pas.
- **Deux chemins absolus, en barres obliques.** Le lanceur VBS de la tâche
  Windows portait déjà le chemin absolu de PHP : son environnement n'a pas le
  PATH d'un terminal. `PORTAIL_FNE_NODE` et `PHP_BINAIRE` suivent la même
  logique — `node` ou `php` tout court marche à l'essai et échoue une fois
  planifié, le pire des deux mondes. Barres obliques parce que phpdotenv
  interprète les échappements entre guillemets : `"C:\Program Files\nodejs\…"`
  y perdrait son `n`.

**Vérifié de bout en bout**, et pas seulement listé :

- avec un environnement entièrement vide (`env -i`), le scraper trouve PHP, lit
  la file et rend « rien à relever » — c'est exactement la commande que le
  planificateur exécute ;
- `schedule:list` montre les deux lignes quand le drapeau est levé, rien quand
  il ne l'est pas ;
- `schedule:test` a lancé la tâche **par le planificateur**, en arrière-plan, et
  sa sortie est arrivée dans `storage/logs/portail-fne.log`, à la suite du
  ramassage et du rapprochement. La chaîne entière tourne.

**Il n'est pas figé sur une entreprise.** `portail-fne:demandes` n'est filtré par
aucune entreprise : le NCC de n'importe laquelle entre dans la file dès qu'une
de ses pièces est refusée. Éprouvé sur quatre logins d'un coup — chacun avec son
contexte de navigateur, son échec propre et sa capture nommée à son login,
aucun n'ayant bloqué les autres.

**Une entreprise sans NCC ne peut pas être relevée — tranché, sans suite.**
`FneRejet::consigner()` pose `login = entreprise->ncc`, et
`PortailFneDemande::pour()` rend `null` sur un login vide : un rejet d'une
entreprise sans NCC n'ouvre aucune demande, et rien ne le signale. Six des douze
entreprises en base sont dans ce cas. **Le propriétaire a répondu le 26/08/2026 :
toutes les entreprises actuellement en base sont des jeux d'essai, supprimés
après le développement.** Le trou est donc sans objet sur les données réelles —
en production, une entreprise sans NCC ne peut de toute façon rien normaliser.
Aucune correction n'est faite. Si le cas devait se présenter un jour, deux
issues : signaler à l'écran des rejets, ou refuser la normalisation en amont
avec `CAUSE_LOCALE`.

**Conséquence pour `identifiants.json` :** il ne porte que `1864699A`, le seul
compte dont un relevé réel existe. Y inscrire les NCC d'essai aurait fait ouvrir
chaque nuit des sessions vouées à échouer sur des comptes qui n'existent pas au
portail — et disparaîtront de la base.

**Ce qui reste ouvert :** le scraper reste extérieur à Selflow. Ces deux lignes
de planification sont une commodité, pas une dépendance — les débrancher ne
casse rien, les fichiers arriveront autrement ou n'arriveront pas, et une
demande qui traîne le dira.

**Reste à faire :** un premier passage réel sur le portail. Playwright et
Chromium sont installés, `verifier-extraction.js` passe, les clés correspondent,
la file répond et la commande planifiée fonctionne à vide. Ce qui n'est pas
prouvé, c'est la navigation dans le portail lui-même depuis ce dossier — il y
faut `identifiants.json` et le mot de passe de `1864699A`.

### Lot 13 — Distinguer un refus de la DGI d'une coupure réseau — **POSÉ, MIGRATION À APPLIQUER**

Le propriétaire a décrit le parcours attendu : on lance la normalisation ; si
elle passe, la facture est normalisée ; sinon le scraper va vérifier au portail
— **mais avant cela, on regarde si ce n'est pas simplement un souci réseau.**
Cette dernière étape n'existait pas.

`FneRejet::consigner()` traitait **tout** `success: false` comme un refus de la
DGI et ouvrait une demande de relevé. Or `FneService` rend `success: false`
pour cinq causes sans rapport :

| Message rendu | La DGI a-t-elle examiné la pièce ? |
|---|---|
| `Exception lors de l'appel API FNE : …` (`FneService.php:276`, BAPA `:414`) | non — transport |
| `… a échoué (HTTP 5xx) : …` | non — panne de leur côté |
| `… la réponse de l'API est incomplète` (`:257`) | non — répondu sans verdict |
| `aucune clé API FNE active`, `Normalisation refusée`, `Impossible de normaliser` (`:50, :79, :630`) | non — rien n'est parti |
| `… a échoué (HTTP 4xx) : …` avec `errors` | **oui** |

Une coupure de trente secondes ouvrait donc une demande : le scraper partait
sur le portail, relevait quatorze champs, et le rapprochement comparait ce
qu'aucune DGI n'avait mis en cause. Une file d'alertes sans objet cesse d'être
lue — et c'est ainsi qu'on rate le vrai rejet.

**Second défaut, dans le même endroit.** Les jobs déclarent `tries = 3` et
`backoff = 30`, mais `FneService` attrape lui-même l'exception réseau et rend
`success: false` au lieu de la relancer. Le job n'y voyait qu'un refus métier,
ne relançait pas, et **la mécanique de réessai ne servait jamais** — précisément
dans le seul cas où elle aurait servi.

| Périmètre | Fichier |
|---|---|
| Classification | `FneRejet::classer()`, constantes `CAUSE_DGI` / `CAUSE_RESEAU` / `CAUSE_LOCALE` |
| Colonne | `2026_08_26_000001_cause_des_rejets_fne` — `fne_rejets.cause`, indexée |
| Réessai | `NormaliserFactureFne`, `NormaliserAchatBapaJob` |
| Tests | `tests/Unit/FneRejetCauseTest.php` — 10 tests, **sans base de données** |

**`FneService` n'est pas touché** — la règle d'or tient. La classification lit
ce que le service rend, elle ne change pas ce qu'il envoie. Le prix de ce choix
est qu'elle s'appuie sur le texte des messages : le test fige donc les six
formulations réelles, copiées depuis le service. Si l'une change, le test tombe
au lieu que la classification retombe en silence sur « la DGI a refusé ».

**En cas de doute, c'est `CAUSE_DGI`.** Un relevé de trop fait travailler le
scraper pour rien ; un relevé manquant laisse une facture refusée sans
explication, et c'est le plus cher des deux.

**Le réessai ne consigne rien tant qu'il reste des tentatives.** Trois rejets
pour une seule coupure rempliraient l'écran de trois refus qui n'en font qu'un ;
seule la dernière tentative laisse une trace, avec `cause = 'reseau'` et sans
demande de relevé.

**Les lignes déjà en base restent à `cause = NULL`.** Elles ont été consignées
avant que la distinction existe ; leur prêter une cause après coup serait
inventer un constat.

#### Le filtre par cause, à l'écran — ajouté le 26/08/2026

Un rejet réseau et un refus de la DGI se ressemblaient à l'écran : même
étiquette « À traiter », même bouton « Rapprocher ». On cherchait un écart de
paramétrage là où il n'y avait eu qu'une connexion perdue.

| Ce qui change | Où |
|---|---|
| Quatre onglets — Toutes, Refus DGI, Réseau, Bloqué ici, Cause inconnue | `RejetFneControleur::index()` |
| Une pastille de cause sur chaque rejet, avec son explication en infobulle | `Vues/fne/rejets.blade.php` |
| Un bandeau qui dit quoi faire, par cause | idem |
| Tests | `tests/Feature/FiltreCauseRejetsFneTest.php` — 9 tests |

Cinq choix qui viennent d'un défaut réel, et non d'un goût :

- **une cause inventée dans l'URL ne filtre rien**, au lieu de rendre une liste
  vide. Un écran vide se lit « aucun rejet », soit exactement le contraire de
  ce qu'il faut comprendre ;
- **le vide filtré et le vide réel ne disent pas la même chose.** « Aucun rejet
  pour cette cause — 12 au total » n'est pas « aucune pièce refusée » ;
- **la pagination emporte le filtre** (`withQueryString`), sans quoi la page 2
  revient sur la liste entière et l'on croit que le filtre a lâché ;
- **les rejets sans cause restent atteignables** par un onglet dédié. Les
  lignes d'avant la migration ont `cause = NULL` ; sans entrée qui les désigne,
  elles disparaissaient dès qu'on filtrait ;
- **le bouton « Rapprocher » est retiré des rejets réseau**, et la route les
  refuse aussi — un navigateur poste ce qu'il veut. Rapprocher une pièce que la
  DGI n'a jamais lue déguiserait un incident de transport en écart de données.

**Un mensonge d'interface corrigé au passage.** Quand aucun relevé n'était
disponible, l'écran répondait « Une demande a été déposée ; le rapprochement se
fera dès son arrivée ». **Rien ne la déposait sur ce chemin** : la demande naît
à la consignation du rejet, dans `FneRejet::consigner()`, et elle existe déjà ou
n'existera pas. Vrai par accident pour un refus DGI, faux pour tout le reste.
Une interface qui annonce un geste qu'elle n'a pas fait se paie au moment où
l'on attend le résultat.

**Épreuves :** 9 tests neufs, et les 115 tests du périmètre FNE — `FnePayloadTest`
compris — repassent. Sur le lot complet : 757 tests verts sur 758. L'échec
restant, `TableauDeBordGeneralTest`, est **antérieur et sans rapport** :
`AdminControleur.php:266` emploie `CONCAT`, que SQLite ne connaît pas, alors que
les épreuves tournent sur SQLite en mémoire. À corriger un jour, dans un autre
lot. Le lot complet demande aussi `-d memory_limit=512M` : à 128 Mo,
`ImportPortailFneTest` épuise la mémoire en écrivant son tableur.

**Migration appliquée** le 26/08/2026 : `fne_rejets.cause` est en base réelle.

Deux points laissés en l'état
et à trancher : `BatchNormalisationJob` consigne toujours sans classer (un
`throw` avorterait le lot entier), et le chemin synchrone de
`FneDashboardControleur` rend déjà l'erreur à l'écran. Ni l'un ni l'autre
n'ouvre de fausse demande — `consigner()` classe désormais dans tous les cas —
mais ni l'un ni l'autre ne réessaie.

### Lot 14 — Surveiller le portail, et non plus seulement le lire — **TERMINÉ**

Deux comparaisons existaient. `PortailFneFiche::ecartsAvecEntreprise()` répond à
« le portail et Selflow disent-ils la même chose ? ».
`fne:diagnostiquer-rejets` répond à « pourquoi cette pièce a-t-elle été
refusée ? ». **Aucune ne répondait à « quelqu'un a-t-il touché au portail depuis
hier ? »** — un timbre de quittance désactivé un mardi soir n'apparaissait donc
nulle part, jusqu'au jour où une facture était refusée, et l'on cherchait alors
ce qui avait bougé sans savoir quand.

| Périmètre | Fichier |
|---|---|
| Écarts d'un relevé au précédent | `PortailFneFiche::precedente()`, `::ecartsAvecPrecedente()`, `CHAMPS_SUIVIS` |
| Points apparus, disparus, modifiés | `PortailFnePointFacturation::changementsDepuisLePrecedent()` |
| Commande | `portail-fne:changements [--login=] [--silencieux]` |
| Planification | toutes les heures, minute 15, `--silencieux` |
| Tests | `tests/Feature/ChangementsPortailFneTest.php` — 11 tests |

**La comparaison porte sur le contenu, jamais sur l'empreinte du fichier.**
Le tableur du portail embarque un horodatage de génération — vérifié dans le
relevé réel : `dcterms:created` vaut `2026-08-20T09:26:26Z` pour un fichier
téléchargé le 21/08. Deux exports identiques peuvent donc différer octet pour
octet, et se fier aux octets annoncerait un changement chaque nuit. Un test
fige ce point : les empreintes des deux relevés y sont volontairement
différentes, et rien n'est signalé quand le contenu est le même.

Cinq décisions, chacune contre un faux signal :

- **un premier relevé n'annonce rien.** Sinon chaque entreprise afficherait
  quatorze changements le jour de son arrivée, et le signal deviendrait bruit ;
- **`null` et `''` ne se signalent pas l'un l'autre** — le portail dit « rien »
  de deux façons ;
- **un champ qui passe à vide compte pourtant comme un changement**, à la
  différence du rapprochement avec l'entreprise : ici les deux valeurs viennent
  du même portail lu par le même scraper, et une valeur qui disparaît est soit
  un changement réel, soit un défaut d'extraction — les deux méritent d'être
  vus ;
- **l'identité d'un point est son `etablissement_id`**, pas son nom : un point
  renommé reste le même point. Le voir comme une disparition suivie d'une
  apparition noierait le renommage — or c'est la cause du rejet le plus
  fréquent, « le nom du point de vente doit être déclaré à l'identique » ;
- **`--silencieux` au passage planifié.** Un journal qui répète chaque heure
  « aucun changement » cesse d'être lu, et c'est le jour où il dit quelque chose
  qu'on ne le lira pas.

**Les trois champs fiscaux sont nommés à part.** Quand `timbre_quittance`,
`bapa` ou `sticker_solde_alerte` bougent au portail, le rapport le dit
explicitement — et ne recopie rien. Un test vérifie que l'entreprise ressort
inchangée, octet pour octet, après le passage. C'est la règle d'or : **un
constat, pas une décision.**

Éprouvé sur un cas réel simulé — déménagement de commune, timbre de quittance
désactivé, point de facturation renommé — puis la base rendue à son état
d'origine (2 imports, 1 fiche, 1 point).

**Le cycle horaire complet :**

| Minute | Quoi |
|---|---|
| :00 | `portail-fne:importer` — range les fichiers déposés |
| :10 | `fne:diagnostiquer-rejets` — rapproche les pièces refusées |
| :15 | `portail-fne:changements --silencieux` — dit ce que le portail a changé |
| :40 | le scraper — sert la file |
| 02:30 | le scraper, passage complet |

### Lot 15 — Le relevé ne s'enregistre plus quand il ne dit rien — **TERMINÉ**

**Le premier relevé réel a eu lieu le 27/08/2026**, et il est passé du premier
coup : connexion, navigation, 14/14 champs reconnus, export du tableur. Le JSON
déposé est **identique octet pour octet** à celui posé à la main le 21/08 —
le scraper reproduit exactement le fichier de référence. Le lot 12 passe donc
de « premier relevé réel à faire » à éprouvé.

Ce relevé a mis en évidence ce que ce lot corrige.

#### Ce qui n'allait pas

Chaque passage écrivait une fiche et un jeu de points, **que le portail ait
bougé ou non**. L'empreinte SHA-256 du fichier ne pouvait rien y faire : le
tableur du portail embarque un horodatage de génération (`dcterms:created`), et
deux exports identiques diffèrent donc octet pour octet. Vérifié en
décompressant les deux : seul `docProps/core.xml` change, toutes les feuilles
de données sont identiques.

La conséquence coûteuse n'était pas la taille de la table. C'est que
`DiagnosticFneService::diagnosticEstAJour()` compare l'identifiant de la
dernière fiche : **une fiche neuve, fût-elle identique au mot près, périmait
chaque nuit tous les diagnostics de rejets**, rejoués pour aboutir au même
constat.

#### Ce qui a été fait

La comparaison porte sur le **contenu lu**, jamais sur les octets — le même
principe que `changementsDepuisLePrecedent()`, qui l'avait déjà tranché pour
les points.

Un relevé qui redit ce que la base sait déjà **ne crée plus aucune ligne, nulle
part** — pas même une ligne d'import. La ligne existante est *confirmée* :
`dernier_releve_le` avance, `releves` monte d'une unité.

| Table | Règle |
|---|---|
| `portail_fne_imports` | une ligne par **contenu**, pas par passage. Un relevé identique confirme la ligne existante |
| `portail_fne_fiches` | écrite seulement quand le contenu change |
| `portail_fne_points_facturation` | **tout le jeu ou rien**. N'écrire que le point modifié ferait répondre « le portail ne déclare qu'un point de vente » là où il y en a cinq |

**Trois dates à ne pas confondre** sur une ligne d'import :

| Colonne | Ce qu'elle dit |
|---|---|
| `date_scraping` | depuis quel relevé le portail affiche **ce** contenu |
| `dernier_releve_le` | quand on l'a vu pour la dernière fois |
| `created_at` | quand Selflow l'a rangé |

Qui veut savoir si le scraper tourne encore lit `dernier_releve_le`. Qui veut
savoir depuis quand un paramétrage est en place lit `date_scraping`. Écraser la
seconde effacerait l'ancienneté du paramétrage, qui est justement ce qu'on
cherche quand une pièce est refusée.

`releves` ne monte **qu'au changement de date de relevé** : le dossier d'import
est relu toutes les heures, et compter chaque relecture ferait dire à ce
compteur le nombre de passages du planificateur plutôt que le nombre de relevés.

La comparaison se fait sur l'empreinte du contenu **canonicalisé**
(`empreinteDuContenu()`), pas sur les octets : `"5000"` ou `5000`, `"*"` ou
`null`, `true` ou `"true"`, colonnes du tableur réordonnées, ligne vide en fin
de feuille — autant de libertés que le portail s'autorise et qui ne sont pas
des changements. Un champ **inédit**, lui, en est un.

Elle porte sur le **dernier** relevé du login, jamais sur n'importe lequel : un
portail qui passe de A à B puis revient à A a changé deux fois, et rattacher ce
troisième relevé à la ligne A d'origine laisserait B comme état le plus récent
en base — c'est-à-dire un état que le portail n'affiche plus.

Trois conséquences traitées avec :

- **La date d'une fiche n'est plus celle du dernier passage**, mais celle du
  dernier *changement*. L'écran des rejets lit désormais `portail_fne_imports`
  pour dater le relevé, sinon il afficherait « relevé du 15/08 » un 27/08 sur
  un scraper qui tourne parfaitement.
- **`portail-fne:changements --silencieux`** ne rapporte que si le dernier
  changement est celui du dernier passage. Sans ce filtre, le passage planifié
  annoncerait chaque heure une nouvelle vieille de trois semaines — et le
  drapeau, qui existe pour qu'un journal reste lisible, ne servirait plus à
  rien. Lancée à la main, la commande continue de montrer le dernier changement
  connu quelle que soit sa date.
- **Une fiche orpheline se rattache après coup.** Un relevé arrivé avant que
  l'entreprise n'existe portait un `entreprise_id` nul, et le rattachement se
  faisait tout seul au relevé suivant. Ne plus rien écrire l'aurait laissée
  orpheline pour toujours.

| Périmètre | Fichier |
|---|---|
| L'empreinte du contenu | `ImportPortailFneService::empreinteDuContenu()`, `ficheCanonique()`, `pointsCanoniques()` |
| La confirmation sans écriture | `ImportPortailFneService::dernierReleveDeMemeContenu()`, `confirmerLeReleve()` |
| Les colonnes et la reprise | `2026_08_27_000001_relever_sans_redire` — reprise des lignes déjà en base et repli des doublons |
| Les deux dates | `RejetFneControleur`, `Vues/fne/rejets.blade.php` |
| Le silence du planificateur | `ChangementsPortailFne::changementDuDernierPassage()` |
| Tests | `ImportPortailFneTest` — 6 nouveaux, 13 au total |

**Éprouvé sur le portail réel le 27/08.** Trois relevés d'affilée : la base
n'a pas gagné une ligne, et `releves` est passé à 3 sur la ligne du 21/08. La
migration a replié les doublons laissés par la version précédente — 4 lignes
d'import ramenées à 2, un seul jeu de points.

#### Ce que seul l'essai réel a trouvé

La première version comparait les points stockés via `attributesToArray()`, qui
rend les dates sous leur forme sérialisée (« 2026-07-30T10:38:40.000000Z ») là
où un relevé frais porte des objets `Carbon`. Les deux ne pouvaient jamais être
égaux : **un tableur identique revenait indéfiniment comme un changement.**

Les tests ne l'ont pas vu, parce que leurs tableurs n'avaient aucune colonne de
date — les deux côtés valaient `null`, et la comparaison croyait tout comparer.
C'est le relevé du 27/08 sur le vrai portail qui l'a montré, en ressortant
« importé » là où « inchangé » était attendu.

Les valeurs sont désormais relues par accesseur, et `Créé à` / `Mise à jour à`
figurent dans les tableurs de test — vérifié en réintroduisant le défaut : le
test échoue.

#### Trois constats à part, non corrigés

- **`php artisan test` s'arrête à 423 tests sur 775** — mémoire épuisée dans
  `zipstream-php` pendant `ImportPortailFneTest`, et le rapport annonce
  « passed » quand même. Reproduit avant comme après ce lot, donc antérieur.
  Contournement : `php -d memory_limit=1G vendor/bin/phpunit` passe la suite
  entière — 775 tests, 774 verts.
- **`TableauDeBordGeneralTest` échoue** : `CONCAT` n'existe pas en SQLite. Le
  tableau de bord marche sous MySQL, le test ne peut pas le vérifier. Sans
  rapport avec ce lot.
- **Les noms des points de vente s'affichent en double** dans le diagnostic
  quand deux relevés tombent le même jour : `DiagnosticFneService` déduplique
  les identifiants d'établissement (`array_unique`) mais pas les noms.
  Cosmétique.

### Lot 16 — Le relevé des factures reçues — **CHAÎNE COMPLÈTE, EN ATTENTE DE DONNÉES**

`SCRAPER-PORTAIL-FNE/achats.js`. `fne.js` n'a pas été touché : seule sa liste
d'exports a été complétée, pour que la connexion — qui porte l'attente
d'hydratation Next.js — ne soit pas recopiée. `verifier-extraction.js` continue
de passer ses 17 contrôles, ce qui le prouve.

#### Ce que la reconnaissance a trouvé, le 27/08/2026

Un mode `--reconnaissance` explore le portail et écrit un rapport, au lieu
d'exiger un aller-retour à la main dans les outils de développement. Il a rendu
tout ce qui manquait :

| | |
|---|---|
| Page | `/fr/invoice-management?type=received` (et `?type=issued` pour les pièces émises) |
| Liste | `GET /ws/invoices?page=&perPage=&fromDate=&toDate=&sortBy=-date&listing=received&complete=true` |
| Enveloppe | `{ data: [...], page, perPage, total }` |
| Totaux | `GET /ws/invoices/details?…&listing=received` — les KPI du tableau de bord, pas la liste |

**L'API est celle que Selflow connaît déjà** : `http://54.247.95.108/ws`, la
même base que `FNE_API_URL_SANDBOX`. À vérifier un jour : la clé d'API de
l'entreprise ouvre-t-elle `/ws/invoices` ? Si oui, le navigateur devient inutile
pour ce relevé.

#### Le moule d'un enregistrement

Relevé sur les pièces **émises** (112 en base) faute de pièce reçue :

| Champ | Ce qu'il porte |
|---|---|
| `reference` | le numéro FNE — `B1864699A26000000016` |
| `token` | le code de vérification, celui du QR |
| `type` / `subtype` | `invoice` / `purchase_slip`, `normal`, `refund`, `proforma` |
| `isRne`, `rne` | la distinction reçu / facture, que Selflow connaît déjà |
| `date` | ISO |
| `amount`, `vatAmount`, `fiscalStamp`, `discount`, `totalBeforeTaxes`, `totalTaxes`, `totalAfterTaxes`, `totalCustomTaxes`, `totalDue` | des **nombres**, pas des libellés formatés |
| `items[]` | **le détail des lignes** — un achat pourra donc mouvementer un stock |
| `company{}` | l'entreprise émettrice, avec son `declarantNumber` |
| `clientNcc`, `clientCompanyName` | la contrepartie |
| `customTaxes[]` | les taxes personnalisées |

#### Ce qui a été appris en chemin

- **Le clic sur un menu Next.js rend la main avant la navigation.** Le premier
  essai a relevé le tableau de bord en croyant relever les factures. La
  navigation se fait désormais par URL, le menu ne servant que de repli.
- **`page.request` ne porte pas le jeton.** Le portail l'envoie en en-tête
  `Authorization`, posé par son JavaScript ; rejouer un appel sans lui rend 401.
  Il est capté au vol sur un appel que la page fait elle-même, **vit en mémoire
  et n'est écrit nulle part** — ni journal, ni fichier déposé, ni rapport.

#### Le dépôt

`storage/app/portail-fne/achats/<login>_<AAAAMMJJ>.json` — un **sous-dossier**,
et non un suffixe : la découpe du nom se fait au dernier `_`, qu'un login peut
contenir. L'import actuel ne lit que la racine du dossier : il ignore ces
fichiers, et la chaîne éprouvée n'est pas perturbée.

Aucun horodatage de génération dans le fichier, conformément à la leçon du lot 15.

#### Où ça en est

**Le relevé fonctionne.** Mais `DC-KNOWING CGA` n'a **aucune facture reçue** —
`total: 0` sur toute la fenêtre 2024-2026. Le fichier déposé porte donc
`factures: []`. Ce n'est pas une panne : l'API répond 200 avec un total franc.

#### Le côté Selflow

| Périmètre | Fichier |
|---|---|
| Les tables | `2026_08_27_000002_factures_recues_du_portail` — `portail_fne_factures_recues` et ses lignes |
| Les modèles | `PortailFneFactureRecue`, `PortailFneFactureRecueLigne` |
| L'import | `ImportFacturesRecuesService` — à côté de `ImportPortailFneService`, jamais dedans |
| La commande | `portail-fne:importer-achats`, planifiée à la minute **05** |
| Tests | `ImportFacturesRecuesTest` — 10 cas, bâtis sur la forme **réelle** de l'API |

**Une facture est un fait, pas un état.** C'est la différence de fond avec les
fiches d'entreprise, que le même dossier historise à chaque relevé. Une fiche est
une photographie qu'on reprend pour voir ce qui a bougé ; une facture est émise,
certifiée, et ne change plus. L'unicité porte donc sur `(login, reference)` — le
numéro FNE — et un second relevé **met à jour** au lieu de dupliquer. La ligne
d'import, elle, suit la même règle qu'au lot 15 : contenu identique, aucune
ligne créée, la précédente est confirmée.

**Table à part, jamais les colonnes d'`achats`.** `achats.numero_fne`,
`achats.normalise`, `achats.fne_*` veulent dire « Selflow a émis cette pièce et
la DGI l'a certifiée » — le cas du bordereau agricole. Une facture reçue a été
certifiée par le fournisseur. Y écrire ferait mentir Selflow sur ce qu'il a émis,
devant un contrôle.

**Aucun achat n'est créé, aucune écriture produite, aucun fournisseur inventé.**
Le rapprochement se propose (`rapprochementPropose()`), il ne s'applique pas :
il rend le fournisseur probable — retrouvé par **NCC**, jamais par le nom —,
l'achat candidat, et l'**écart TTC** s'il y en a un. Cet écart est ce qui vaut
de l'argent. Un test le verrouille : `test_le_releve_ne_cree_aucun_achat`.

Trois précautions qui viennent de fautes déjà commises ailleurs dans le projet :

- `tvaDeductible()` rend **faux** pour un `purchase_slip` et pour un RNE. Un
  bordereau constate un achat auprès d'un non-assujetti : il ne facture aucune
  TVA, et la déduire serait l'erreur que `ventilationAchat` a déjà corrigée.
- Les taxes d'une ligne sont conservées **brutes**. Rien ne garantit que le
  portail parle le langage de `Produit::CODES_TVA` ; deviner un code à partir
  d'un montant reviendrait à inventer une information fiscale.
- Une pièce **sans numéro FNE** est écartée et journalisée : sans identité, elle
  ne pourrait ni être reconnue au relevé suivant, ni détecter un doublon.

#### Ce qu'il manque encore

- **Des données.** `DC-KNOWING CGA` n'a aucune facture reçue. La chaîne tourne
  à vide et le dit : `0 facture(s)`, aucune erreur.
- **Le scraper n'est pas planifié.** `achats.js` se lance à la main. L'accrocher
  au planificateur avant d'avoir vu une seule facture réelle ferait tourner un
  navigateur chaque heure pour rien.
#### L'écran

`admin/fne/factures-recues`, sixième onglet de la barre FNE et entrée du menu
latéral. Quatre filtres — **à rapprocher**, **rapprochées**, **fournisseur
inconnu**, **écartées** — et par pièce : l'émetteur avec son NCC, les montants,
la mention **déductible / non déductible**, et le détail des lignes.

Le rapprochement est **calculé à l'affichage**, jamais stocké : un fournisseur
créé ce matin doit être vu ce matin, sans attendre le relevé de la nuit.

Trois gestes, et aucun ne crée quoi que ce soit :

| Geste | Ce qu'il fait |
|---|---|
| **Rattacher** | pose `portail_fne_factures_recues.achat_id` vers un achat **déjà saisi**. Sans achat en face, il refuse et le dit — il n'en fabrique pas |
| **Détacher** | défait le lien, la pièce retourne à rapprocher |
| **Écarter** | range la pièce sans la supprimer : le portail la redéposera au prochain relevé, et une pièce écartée qui revient chaque jour finirait par masquer celles qui comptent |

**L'écart de montant est ce qui vaut de l'argent.** L'achat saisi dit 11 000, la
DGI détient 11 800 : l'écran le montre et le conserve dans
`note_rapprochement`. Personne ne le voyait avant.

Rien n'est écrit dans les colonnes gelées d'`achats` — un test le vérifie
explicitement (`assertNull($achat->numero_fne)`).

`EcranFacturesRecuesTest` — 7 cas, dont l'isolation entre entreprises : une
pièce fiscale lue par le mauvais client ne se répare pas.

#### Ce qu'il manque encore

- **Des données.** `DC-KNOWING CGA` n'a aucune facture reçue. La chaîne tourne
  à vide et le dit : `0 facture(s)`, aucune erreur.
- **Le scraper n'est pas planifié.** `achats.js` se lance à la main. L'accrocher
  au planificateur avant d'avoir vu une seule facture réelle ferait tourner un
  navigateur chaque heure pour rien.

#### Une trouvaille, laissée telle quelle

`FneControleur` existe depuis le lot I et porte exactement cette intention —
*« Recherche de documents fiscaux ENTRANTS »*. **Aucun écran ne l'appelle** :
`fne.rechercher` et `fne.attacher` sont des routes orphelines. Et son code porte
trois défauts, non corrigés parce qu'ils traversent le périmètre gelé :

1. l'URL `GET /api/v1/documents/{ref}` est **inventée** — le docblock l'avoue
   (« une supposition raisonnable »). La vraie est `/ws/invoices` ;
2. le repli d'URL en dur porte encore `https://fne-sandbox.dgi.gouv.ci`, l'hôte
   inexistant que le lot 9 avait corrigé dans `config/selflow.php` ;
3. `attacherFneAchat` écrit dans `achats.numero_fne` — colonne gelée signifiant
   « Selflow a émis et la DGI a certifié ». Y mettre la référence d'un
   fournisseur ferait mentir Selflow devant un contrôle.

Le nouvel écran ne passe par aucun de ces chemins.

### Lot 17 — Le cycle FNE joué sur ses trois cas — **TERMINÉ**

Demandé par le propriétaire du projet le 29/08/2026 : vérifier que la chaîne
réagit bien aux trois situations qu'une facture rencontre, et non seulement que
chaque maillon fonctionne isolément.

`tests/Feature/CycleFneTroisCasTest.php` les enchaîne comme la production les
enchaîne — envoi réel par `FneService`, seul le réseau est simulé, et le portail
dépose ses deux fichiers dans le dossier convenu comme le scraper le fait.

| Cas | Ce que la DGI fait | Ce qui se produit | Vérifié |
|---|---|---|---|
| 1 | elle certifie | pièce normalisée, aucun rejet, file du scraper vide | oui |
| 2 | elle refuse la pièce | demande ouverte, relevé rangé, écart nommé, reprise certifiée | oui |
| 3 | elle ne répond pas | le job rejoue ; épuisé, il consigne un rejet `reseau` **sans** ouvrir de relevé | oui |

**Le cas 2 se corrige tout seul depuis le lot 18** — voir plus bas. La première
version de ce lot s'arrêtait à l'écart montré, et le propriétaire du projet a
demandé, le même jour, qu'il se referme sans intervention.

#### Ce que la simulation a trouvé — la fiche et les points ne se retrouvaient plus

`DiagnosticFneService::pointsDuReleve()` appariait les points de facturation à
la fiche **par égalité de `date_scraping`**. Or ce sont deux fichiers, donc deux
relevés indépendants, et depuis le lot 15 l'import **ne réécrit pas un contenu
inchangé** : leurs dates divergent dès le deuxième passage. C'est le cas
ordinaire, pas le cas rare.

Les deux constats faux qui en sortaient ont été reproduits, l'un et l'autre :

| Ce qui bouge au portail | Ce que le rapprochement disait |
|---|---|
| les points seuls (un point renommé) | il lisait ceux de la veille et **maintenait un écart déjà corrigé** — pour toujours, car `diagnosticEstAJour()` ne comparait que la fiche, inchangée, et la commande horaire sautait le rejet |
| la fiche seule (un solde d'alerte) | aucun point ne portait la date de la fiche : « **le relevé ne déclare aucun point de facturation actif** », à une entreprise qui en déclare un |

Le second est le plus courant — le tableur des points ne bouge presque jamais —
et le plus trompeur : il envoie chercher une déclaration manquante là où il n'en
manque aucune.

**Trois corrections, toutes dans `DiagnosticFneService`, hors périmètre gelé :**

1. les points retenus sont le **dernier jeu connu** du login, quelle que soit sa
   date. Un jeu est complet à sa date — `rangerPoints()` les écrit tous ou aucun
   — donc le plus récent décrit ce que le portail déclare. C'est déjà la règle
   que suit `PortailFnePointFacturation::changementsDepuisLePrecedent()` ;
2. le diagnostic porte `releve.points_le` en plus de `releve.fiche_id`, et
   `diagnosticEstAJour()` compare les deux : des points neufs sous une fiche
   inchangée refont désormais le constat ;
3. la phrase cite la date **des points**, non celle de la fiche : celui qui va
   vérifier au portail doit savoir de quand date ce qu'on lui montre.

Les deux épreuves qui tiennent ces cas tombent si l'on retire le correctif —
vérifié, pas supposé.

#### Au passage : la suite mourait de faim

`php artisan test` s'arrêtait sur `Allowed memory size of 134217728 bytes
exhausted` dès qu'une épreuve écrivait un classeur — ce que font celles qui
simulent le dépôt du scraper : le compresseur réclame 16 Mo d'un coup, et la
suite était déjà à plus de 110 Mo après quelques centaines d'épreuves. Le
processus de PHPUnit n'hérite pas du `-d memory_limit` de la ligne de commande :
la limite se pose dans `phpunit.xml`, désormais à 512 Mo.

#### Deux échecs qui ne venaient pas d'ici — **CORRIGÉS au lot 18**

Constatés en passant la suite entière, tous deux hors du cycle FNE :

- `HabilitationsTest` — les quatre routes `admin.achats.factures_recues*` du lot
  16 n'exigeaient aucune habilitation et n'étaient pas déclarées ouvertes. Elles
  sont rangées sous **`factures_achat`** : une facture relevée sur le portail est
  une facture fournisseur, et le rattachement n'écrit que dans
  `portail_fne_factures_recues.achat_id` — il ne crée aucun achat et ne touche à
  aucune colonne gelée ;
- `TableauDeBordGeneralTest` — `AdminControleur.php:280` appelait **`CONCAT`, que
  SQLite n'a pas**. Le palmarès des vendeurs faisait rendre 500 à tout le tableau
  de bord partout où la base n'est pas MySQL — à commencer par la suite
  d'épreuves, qui ne l'a donc jamais vu passer. Le nom complet s'assemble
  désormais en PHP, à partir de deux colonnes.

### Lot 18 — Le cas 2 se referme tout seul — **TERMINÉ**

Demandé par le propriétaire du projet le 29/08/2026, après la démonstration du
lot 17 : *« rendre le cas 2 automatique »*.

**Ce que Selflow fait désormais sans qu'on le lui demande.** Quand la DGI refuse
une pièce sur `pointOfSale` et que le relevé du portail ne déclare **qu'un seul**
point de facturation actif, le passage horaire renomme le point de vente comme le
portail l'écrit, puis renvoie à la DGI **toutes** les pièces que ce nom faisait
refuser. Le cycle complet — refus, demande, relevé, rapprochement, correction,
renvoi, certification — se déroule sans personne.

C'est `CorrectionFneService`, et l'interrupteur est
`selflow.portail_fne.correction_auto` (`PORTAIL_FNE_CORRECTION_AUTO`), allumé par
défaut. L'écran des rejets garde son bouton : la correction peut être éteinte, et
un rejet arrivé entre deux passages n'attend pas l'heure ronde. **Les deux lisent
la même règle**, dans le même service — le journal garde le précédent de la liste
des modules socle qui vivait en double et avait perdu `points_de_vente` des deux
côtés.

**Ce qui borne l'automatisme, et pourquoi :**

| Garde-fou | Raison |
|---|---|
| Un seul champ : le nom du point de vente | c'est un libellé descriptif, dont le portail est la source de vérité. `establishment` ne s'y ajoutera pas : le portail n'en publie que l'identifiant, et corriger sur un identifiant reviendrait à deviner |
| **Jamais** `timbre_quittance`, `bapa`, `sticker_solde_alerte` | ils commandent ce que la facture contient. La règle d'or ne bouge pas : l'automatisation porte sur un **nom**, jamais sur un **montant** |
| Un seul point déclaré au portail | à plusieurs, la machine ne sait pas dans lequel la pièce a été établie ; choisir renommerait un site sur une supposition |
| Rien si le nom est déjà celui du portail | c'est ce qui empêche la boucle : après un renommage, le rapprochement conclut « concordant » et ne propose plus rien. Pas de compteur à tenir |
| Une entreprise en certification manuelle est corrigée, pas renvoyée | elle vérifie ses pièces avant de les certifier, et **une pièce certifiée ne se reprend pas**. Corriger pour elle est un service ; envoyer à sa place passerait outre un choix explicite |
| Le renommage part au journal en `warning` | il touche toutes les pièces à venir de ce point de vente, et personne n'est devant l'écran quand la tâche planifiée passe |

**Toutes les pièces, et non la seule du rejet traité.** Un nom mal orthographié
fait refuser tout ce qui part de ce point de vente : une soirée de saisie laisse
dix pièces refusées pour une seule cause. Ne renvoyer que la première les
laisserait refusées — et le rapprochement suivant les dirait *concordantes*,
puisque la valeur envoyée se relit sur le point de vente, qui vient d'être
corrigé. Elles seraient restées en plan sans que rien ne le rappelle.

**Un défaut de plus, mis au jour par ce lot.** `fne:diagnostiquer-rejets`
écrivait `statut = diagnostique` sans regarder l'état courant. Sans conséquence
tant que rien ne résolvait un rejet pendant le passage ; depuis que la correction
renvoie les pièces, la commande **rétrogradait de « résolu » à « diagnostiqué »**
les rejets refermés une seconde plus tôt, et l'écran affichait en souffrance des
pièces certifiées. Elle applique désormais la règle que l'écran suivait déjà : un
rejet résolu reste résolu.

Sept épreuves de plus dans `CycleFneTroisCasTest` — quatorze en tout. Suite
entière : **1 141 épreuves, 1 141 passantes, 4 564 vérifications.**

### Lot 19 — Les trois cas joués sur la vraie plateforme — **FAIT le 29/08/2026**

Les lots 17 et 18 étaient éprouvés en simulation. Le propriétaire du projet a
demandé la répétition en réel. Elle a eu lieu sur l'environnement de test de la
DGI (`54.247.95.108` — le `.env` y pointe pour le bac à sable **comme** pour la
production), avec l'entreprise **DC-KNOWING CGA** (NCC `1864699A`).

Préalable : `fne_credentials` était **vide**, aucune clé API n'existait en base.
La clé de test a été relevée sur la page Paramétrage du portail — où elle
s'affiche en clair — et posée chiffrée dans `fne_credentials`. Elle n'est jamais
passée par un fichier déposé : `fne.js` l'écarte par son libellé, et c'est bien.

**Les trois cas, et ce que la DGI a réellement répondu :**

| Cas | Ce qui a été fait | Ce que la plateforme a rendu |
|---|---|---|
| **2** | `VTE-290826-001` émise avec le point de vente nommé `Siège` | **HTTP 400 sur `pointOfSale`** — « Point of sale is invalid ». Rejet classé `dgi`, demande ouverte |
| | `node fne.js` sans argument | il a lu la file de Selflow, s'est connecté au portail, relevé 14/14 champs, déposé |
| | `fne:diagnostiquer-rejets` | « Vous avez envoyé *Siège*. Le portail déclare *FACTURATION SIEGE*. » puis **renommage automatique** et renvoi |
| | le renvoi | **certifiée : `1864699A26000000079`**, signature, UUID, PDF. Rejet refermé seul |
| **1** | `VTE-290826-002`, nom désormais aligné | **certifiée du premier coup : `1864699A26000000080`**. Aucun rejet, file du scraper vide |
| **3** | `VTE-290826-003`, envoi dirigé vers `10.255.255.1` (coupure **induite**, réglage changé dans le seul processus) | vrai délai de **10,1 s**, `cURL error 28`. 1<sup>re</sup> tentative : relance demandée, **rien consigné**. Dernière : rejet `reseau`, **zéro demande** — le scraper est resté au repos |
| | reprise sur la vraie adresse | **certifiée : `1864699A26000000081`** |

État final : trois pièces certifiées, deux rejets refermés, aucune demande en
attente, point de vente `FACTURATION SIEGE`. Aucun client ni produit n'a été
créé — les pièces sont parties en B2C avec une ligne libre à 0 %, cohérente avec
le régime TEE que la FNE code `TVAD`.

#### Ce que le réel a confirmé du lot 17

L'import de la fiche porte `dernier relevé = 21/08`, celui des points `29/08` :
**les deux dates ont bel et bien divergé dans les données réelles.** Avant le
correctif, le rapprochement aurait cherché des points datés du 21 alors que les
derniers portaient le 29. Le défaut n'était pas théorique.

#### Ce que le réel a trouvé — **la file n'est traitée par personne**

C'est le constat le plus grave de la journée, et seule une répétition réelle
pouvait le donner.

`QUEUE_CONNECTION=database`, et **aucun `queue:work` ne tourne** : ni tâche
Windows, ni entrée au planificateur — les huit lignes de `schedule:list` n'en
portent aucune. La table `jobs` contenait **deux jobs en souffrance depuis le
22 et le 24 juillet**.

Or **sept endroits** normalisent par `dispatch()` — `VenteControleur`,
`AchatControleur`, `B2bControleur`, `BonLivraisonControleur`,
`VenteApiControleur`, et désormais `CorrectionFneService`. Conséquence : **une
facture émise depuis l'application ne part jamais à la DGI**. Elle reste
`normalise = false`, aucun rejet n'est consigné, et rien ne le signale — le job
attend dans une table que personne ne lit.

Seuls deux appels échappent au piège, en `dispatchSync()` : les boutons
« normaliser » manuels. C'est ce qui a masqué la panne — à la main, tout marche.

**Ce qui reste à poser**, et qui n'a pas été fait ici parce que cela engage
l'exploitation : un `queue:work` permanent. Deux formes possibles — une entrée
au planificateur (`php artisan queue:work --stop-when-empty` chaque minute, dans
l'esprit des tâches déjà en place) ou un service permanent. Les deux jobs de
juillet ont été **laissés intacts** : les traiter enverrait à la DGI des pièces
vieilles d'un mois, et c'est une décision du propriétaire.

### Lot 20 — Le refus se voit, se corrige d'un bouton, et ne duplique plus — **TERMINÉ le 30/08/2026**

Demandé par le propriétaire du projet le 30/08/2026, à partir de son écran :
*« quand je normalise avec un point de vente qui n'existe pas côté DGI, le pop-up
doit m'informer d'abord, puis lancer le scraping »*, puis *« un vrai pop-up, pas
un bandeau »*, *« un bouton pour lancer la correction »*, et enfin *« ne plus
créer le même point de vente — basculer sur celui qui existe »*.

**Le refus parle, à l'instant du clic.** `VenteControleur::normaliser()` rendait
un flash **« succès »** même quand la DGI refusait : un message vert rassurant sur
une pièce non normalisée. Il lit désormais l'état réel après le job et distingue
trois issues — certifiée (vert), refusée par la DGI (avertissement), plateforme
injoignable (erreur). Sur un refus `pointOfSale`, il **lance le scraper dans la
foulée** (`ScraperPortailFneService`, `node fne.js <login>` détaché en arrière-
plan) : la relève ne dépend plus du seul passage horaire. Le lancement est borné
par `selflow.portail_fne.scraper.actif`, ne lève jamais d'exception — un échec
laisse la demande en file, l'ordonnanceur prend le relais.

**Le flash devient un pop-up.** La gabarit rendait les messages en bandeau, en
tête d'un écran chargé, où ils passaient inaperçus — et deux clés, `erreur` et
`info`, n'étaient même **pas rendues** : le message se perdait en silence. À la
place, un **toast** en surimpression, coin haut-droit : succès et information
s'effacent seuls, avertissement et erreur restent jusqu'à ce qu'on les ferme —
on ne rate pas un refus. Le message est posé en `textContent`, jamais interprété
comme du HTML. Un toast peut porter des **boutons d'action**, colorés selon le
type ; le refus DGI en porte deux : *« Lancer la correction »* et *« Voir les
rejets FNE »*.

**Le bouton fait tout, en un clic.** `RejetFneControleur::corrigerMaintenant()`
enchaîne ce que l'utilisateur ferait à la main : ranger le relevé
(`portail-fne:importer`), rapprocher le rejet, puis appliquer la correction. Si
le relevé n'est pas encore arrivé — le scraper tourne encore —, il le dit et ne
fait rien de faux.

**La correction ne duplique plus un point de vente.** C'était un défaut réel,
constaté à l'écran : **trois** « FACTURATION SIEGE » dans trois villes, parce que
la correction *renommait* à chaque fois un point de test différent vers le même
nom. Désormais, si un point de vente porte **déjà** le nom déclaré au portail, on
ne renomme pas — on **rattache la pièce au point existant** (`basculerSurExistant`)
et le point mal nommé reste tel quel. Un seul point par nom, comme le portail n'en
déclare qu'un. Le renommage ne subsiste que pour le premier alignement, quand
aucun homonyme n'existe. Les trois doublons déjà en base ont été fusionnés sur le
plus ancien (ventes certifiées et écritures rattachées, stocks de test retirés,
références redirigées, le tout en transaction) — un seul « FACTURATION SIEGE »
subsiste.

**Le bouton certifie tout de suite.** Rappel du lot 19 : `QUEUE_CONNECTION=database`
et aucun `queue:work` ne tourne, donc un `dispatch()` reste en souffrance.
`CorrectionFneService::corriger()` prend un paramètre `synchrone` : les **deux
boutons** (`appliquer`, `corrigerMaintenant`) passent `true` et renvoient en
`dispatchSync()` — la certification a eu lieu quand le message s'affiche.
L'ordonnanceur nocturne, lui, garde la file (`false` par défaut) : il ne doit pas
bloquer sur des dizaines d'appels réseau. Cela ne referme pas la question du
`queue:work` permanent (lot 19), mais les gestes déclenchés par un humain ne
tombent plus dans le trou.

**Deux migrations réparées au passage.** `comptes_de_taxes_collectees` et
`comptes_de_tva_deductible` avaient une garde d'idempotence cassée : les clés
numériques de leur table de comptes (`'443200'`) sont transtypées en entier par
PHP, quand `pluck('numero')` rend des chaînes ; la comparaison stricte échouait
toujours, la garde ne sautait jamais un compte présent, et la migration se
brisait sur l'index unique du plan comptable dès la deuxième entreprise. Comparées
en chaîne, elles sont de nouveau idempotentes.

Un test permanent de plus, `CorrectionSansDoublonPdvTest` — la pièce est rattachée
au point existant sans le dupliquer. `phpunit.xml` épingle deux valeurs pour que la
suite ne dépende plus du `.env` du poste : `PORTAIL_FNE_CORRECTION_AUTO=true` (le
défaut que supposent les épreuves du cas 2) et `PORTAIL_FNE_SCRAPER_ACTIF=false`
(aucune épreuve ne lance Node).

### Lot 21 — Une plateforme injoignable rendait une erreur 500 — **TERMINÉ le 31/08/2026**

Demandé par le propriétaire du projet le 31/08/2026, après avoir cherché comment
rejouer le **cas 3** en réel : le bouton « Normaliser » ne montrait pas ce que le
lot 17 avait éprouvé.

**Le défaut.** Le job décidait de relancer sur `attempts() < $tries`. Or les deux
boutons travaillent en synchrone (`dispatchSync`, depuis le lot 20), et
`SyncJob::attempts()` rend **toujours 1** : la condition était vraie pour
toujours. Sur une plateforme injoignable, le job levait donc son exception,
`SyncQueue::handleException` la relançait telle quelle, et l'écran rendait une
**erreur 500** — aucun rejet consigné, et le message « la plateforme FNE est
injoignable » que `VenteControleur` tenait prêt depuis le lot 20 était
**inatteignable**. Reproduit avant correction : `RuntimeException`, HTTP 500.

Les quatorze épreuves du cycle ne le voyaient pas : elles jouent `handle()` à la
main ou avec un message de file simulé, jamais le chemin du bouton.

**La correction, dans les deux jobs** (`NormaliserFactureFne`,
`NormaliserAchatBapaJob`) : la relance est décidée par `uneAutreTentativeViendra()`,
qui rend `false` dès que le job tourne en `SyncJob`. En synchrone personne ne
rejouera : c'est là, et à cet instant, qu'il faut consigner. Hors file — `handle()`
appelé directement — la règle ne change pas. **Rien du périmètre gelé n'est
touché** : ni payload, ni champ, ni colonne `fne_*`.

**Ce que l'écran dit maintenant.** Le message promettait une reprise automatique
qui n'existe pas — aucune tâche planifiée ne rejoue un rejet `reseau`, et l'écran
des rejets le dit déjà lui-même (« la pièce est à renvoyer »). Il annonce
désormais que la pièce **n'a pas été envoyée**, que la DGI n'a rien refusé, et
porte un bouton **« Réessayer »** (`erreur_action`, le mécanisme du pop-up du lot
20), dirigé vers la route du parcours en cours — admin ou caissier.

**Le bouton des achats portait en plus le défaut corrigé au lot 20 côté ventes** :
il rendait « succès » en vert quoi qu'il arrive, y compris sur un bordereau resté
non normalisé. Sans cela, la correction ci-dessus l'aurait rendu franchement
faux — un rejet consigné sous un message vert. Il distingue à son tour trois
issues : certifié, plateforme injoignable (avec « Réessayer »), refus de la DGI
(renvoi vers l'écran des rejets).

Deux épreuves de plus dans `CycleFneTroisCasTest` — **seize en tout** —, qui
passent par la route, pas par le job : elles tombent toutes deux si l'on retire
le correctif (vérifié : HTTP 500). Suite entière : **1 144 épreuves, 1 144
passantes, 4 585 vérifications.**

**Ce qui reste, et n'a pas bougé** : le `queue:work` permanent du lot 19. Ce lot
répare le geste humain, pas la file — une facture émise depuis l'application part
toujours en `dispatch()` dans une table que personne ne lit.

### Lot 22 — Le relevé des factures reçues entre au planificateur — **TERMINÉ le 31/08/2026**

Demandé par le propriétaire du projet le 31/08/2026. Le lot 16 avait laissé
`achats.js` hors du planificateur, faute d'avoir vu une seule facture réelle.

**Le rendez-vous : une fois par jour, à 04:15** (`PORTAIL_FNE_SCRAPER_HEURE_ACHATS`),
`--tous`, en arrière-plan, verrou de deux heures — comme le passage nocturne de
`fne.js`. Le chemin du script est `selflow.portail_fne.scraper.script_achats`.

**Pourquoi pas toutes les heures, comme `fne.js`.** `fne.js` consulte d'abord la
file de Selflow et s'arrête **sans ouvrir de navigateur** quand elle est vide —
le cas ordinaire. `achats.js` n'a rien qui le retienne : chaque passage ouvre une
session sur le portail de la DGI. Toutes les heures, ce serait vingt-quatre
connexions par jour pour une liste qui bouge au rythme des fournisseurs. Et une
facture reçue est un **fait acquis** — certifiée par son émetteur, elle ne
changera plus : la relever une heure plus tôt ne change rien à ce qu'elle dit.

**L'heure choisie** tient dans la journée déjà remplie : après le passage
nocturne de `fne.js` (02:30) et la rotation des clés Comptaflow (03:00), et
cinquante minutes avant le ramassage de `portail-fne:importer-achats` (05:05),
ce qui laisse au navigateur le temps de finir.

**Vérifié en réel le jour même**, sans attendre le rendez-vous :

| Geste | Résultat |
|---|---|
| `schedule:list` | la ligne `15 4 * * * node achats.js --tous` y figure |
| `node achats.js --tous` | connexion au portail, `0 facture(s) reçue(s) du 2024-01-01 au 2026-08-31`, dépôt de `1864699A_20260831.json` |
| `portail-fne:importer-achats` | « inchangé — identique au relevé du 27/08/2026 » : la règle du lot 15 tient, un contenu identique ne recrée aucune ligne |

**La chaîne est donc complète et éprouvée de bout en bout ; ce qui manque reste
la matière.** `DC-KNOWING CGA` n'a toujours aucune facture reçue au portail — le
`total: 0` est celui de la DGI, pas un défaut de Selflow. L'écran
`admin/fne/factures-recues` affiche `0 facture(s)` sans erreur, et se remplira au
premier fournisseur qui certifiera une pièce à son NCC.

Le planificateur de Windows, lui, tourne bien : la tâche « Selflow —
planificateur » appelle `schedule:run` chaque minute par
`storage/app/planificateur-selflow.vbs` (dernier résultat 0). Le trou du lot 19
porte sur la **file** (`queue:work`), pas sur l'ordonnanceur.

#### Un relevé d'exemple, à retirer — **DONNÉES DE DÉMONSTRATION EN BASE**

À la demande du propriétaire du projet, pour voir l'écran avant qu'un
fournisseur ait certifié quoi que ce soit, un relevé d'exemple a été déposé à la
main le 31/08/2026 dans `achats/1864699A_20260831.json` — **il a écrasé le
relevé réel du jour, qui était vide** ; `node achats.js 1864699A` le rétablit en
une minute.

Quatre pièces, choisies pour montrer chacun des états de l'écran :

| Référence | Émetteur | Ce qu'elle montre |
|---|---|---|
| `B0000001X26000000042` | FOURNITURES DEMO SARL | fournisseur retrouvé par NCC, achat candidat, **écart de 800 F** (Selflow dit 11 000, la DGI détient 11 800) |
| `B0000002Y26000000018` | GRANDS MOULINS DEMO | aucun fournisseur ne porte ce NCC — pièce orpheline |
| `B0000003Z26000000007` | COOPERATIVE AGRICOLE DEMO | bordereau d'achat agricole : **TVA non déductible** |
| `B0000001X26000000043` | FOURNITURES DEMO SARL | un avoir |

S'y ajoutent, créés pour que le rapprochement ait de quoi se proposer : le
fournisseur **FOURNITURES DEMO SARL** (NCC `0000001X`) et l'achat
**`AC-DEMO-0001`** (28/08/2026, TTC 11 000). Aucune écriture comptable, aucun
mouvement de stock — les deux lignes ont été posées directement.

**Tout se retire d'une commande** — les lignes suivent par cascade :

```
php artisan tinker --execute="use App\Modules\Admin\Modeles\PortailFneFactureRecue as F; use App\Modules\Admin\Modeles\Achat; use App\Modules\Admin\Modeles\Fournisseur; F::where('reference','like','B00000%')->get()->each->delete(); Achat::where('numero_facture','AC-DEMO-0001')->delete(); Fournisseur::where('ncc','0000001X')->delete();"
```

### Lot 23 — Les points du portail repris dans Selflow — **TERMINÉ le 31/08/2026**

Demandé par le propriétaire du projet le 31/08/2026 : *« si dans Selflow je n'ai
pas encore un point de vente et que le scraper fait un relevé, peut-il créer le
même point de vente dans Selflow ? normalement c'est ce qui devrait se faire »*.

**Le sens, et un seul : du portail vers Selflow.** L'inverse reste exclu —
déclarer un point de facturation à la DGI est un acte du contribuable, pas une
écriture technique, et le scraper ne fait que lire. Ce qui est repris est **le
nom que le portail écrit**, celui-là même que `pointOfSale` doit porter pour
qu'une facture soit certifiée : le reprendre plutôt que le ressaisir retire
l'accent et la casse du chemin d'une certification. C'est le refus du lot 19,
pris à sa racine.

**Un geste, pas un automatisme.** Un point de vente porte des utilisateurs, du
stock, des ventes, un site comptable : il ne doit pas naître à 4 h 15 parce
qu'un fichier est arrivé. L'écran des points de vente montre donc ce que le
portail déclare — relevé daté, un badge *Dans Selflow* ou *À créer* par point —
et un bouton **« Reprendre N point(s) manquant(s) »**. La comparaison se calcule
à l'affichage et ne se range nulle part : un point créé ce matin se voit ce
matin.

**L'appariement porte sur l'identifiant, pas sur le nom.** Nouvelle colonne
`points_de_vente.etablissement_fne_id`, migration `2026_08_31_000001`. Le lot 18
renomme les points d'après le portail et le lot 20 a dû fusionner à la main
trois « FACTURATION SIEGE » nés d'un appariement par nom : un point repris se
reconnaît désormais même renommé des deux côtés. Le nom ne sert qu'au **premier**
appariement — c'est lui qui fait *adopter* un point déjà saisi à la main, au lieu
d'en créer un second à côté. **Cette colonne ne part pas à la DGI** : `FneService`
n'est pas touché, le périmètre gelé non plus.

**Ce que la reprise ne fait pas** :

| Garde-fou | Raison |
|---|---|
| Ni ville, ni commune inventées | le portail n'en publie aucune ; les deux restent vides, à compléter — comme à l'import CSV |
| Le nom d'un point déjà saisi n'est pas récrit | aligner un nom est le geste du rapprochement des rejets, qui sait de quelle pièce il parle |
| Le quota d'abonnement borne la reprise | un relevé du portail n'ouvre pas l'abonnement |
| Rien pour une autre entreprise | le relevé est retenu par `entreprise_id`, celui que l'import a résolu depuis le NCC |

**Une duplication supprimée au passage.** L'ouverture des fiches de stock d'un
site neuf vivait dans `PointDeVenteControleur::creer()`. Un second endroit crée
désormais des points de vente ; la règle est passée sur le modèle
(`PointDeVente::initialiserLesFichesDeStock()`), et les deux chemins l'appellent.
Le journal garde le précédent de la liste des modules socle qui vivait en double
et avait perdu `points_de_vente` des deux côtés.

`PointsDeVenteDuPortailTest` — 8 épreuves : création, adoption sans doublon,
second passage après renommage, absence de relevé, cloisonnement entre
entreprises, quota, fiches de stock, et l'écran. Suite entière : **1 152
épreuves, 1 152 passantes, 4 611 vérifications.**

**Sur les données réelles**, l'écran dit aujourd'hui : relevé du 21/08,
`FACTURATION SIEGE` **dans Selflow** (#12), rien à créer — et, en dessous,
`hgf` (#18) **inconnu du portail**, avec la phrase qui explique qu'une facture
émise depuis ce point sera refusée tant qu'il n'aura pas été déclaré sur
l'espace FNE.

#### Ce que le premier vrai point de facturation créé a trouvé — **un relevé qui se disait « inchangé »**

Le propriétaire du projet a créé un point au portail dans la foulée, à 12 h 27,
et le relevé l'a bien rapporté : le tableur déposé porte deux lignes,
`FACTURATION TEST 2` et `FACTURATION SIEGE`. **L'import a pourtant répondu
« identique au relevé du 21/08/2026 »**, et le point n'est jamais entré en base.

La cause tient en une clé. `ImportPortailFneService::pointsCanoniques()` — et,
sous la même convention, `PortailFnePointFacturation::changementsDepuisLePrecedent()`
— indexaient les points sur `etablissement_id`. Or **le portail donne le même
identifiant d'établissement à tous les points d'un même établissement** : les
deux lignes portent `42200613-f402-40a8-bd4d-a778bb5b96f0`. Elles s'écrasaient
donc l'une l'autre, le relevé se réduisait à la dernière lue, l'empreinte de
contenu ne bougeait pas, et le portail pouvait déclarer un point de plus sans
que Selflow s'en aperçoive. Aucune épreuve ne le voyait : toutes donnaient un
identifiant **par point** — une forme inventée, qui cachait le défaut au lieu
de le montrer.

**Ce qui identifie un point de facturation est la paire établissement + date de
création.** La date de création est propre à chaque point et ne bouge pas quand
l'intitulé change : l'intention d'origine — « un point renommé reste le même
point » — est conservée. La règle vit désormais en un seul endroit,
`PortailFnePointFacturation::identite()`, que l'import et la détection de
changements appellent tous les deux.

Côté points de vente, l'appariement suit la même paire : migration
`2026_08_31_000002`, colonne `points_de_vente.point_fne_cree_a`. La migration du
matin n'a pas été retouchée — elle est appliquée, et une migration appliquée ne
se rejoue pas ; son en-tête porte la correction, la colonne manquante est posée
par une migration nouvelle.

Deux épreuves de plus dans `ImportPortailFneTest`, bâties sur le relevé réel :
deux points d'un même établissement ne s'écrasent pas, et un point créé au
portail ne passe pas pour un relevé inchangé. Elles tombent l'une et l'autre si
l'on remet la clé d'avant. Suite entière : **1 154 épreuves, 1 154 passantes,
4 617 vérifications.**

**Après correction, sur les données réelles** : relevé du 31/08,
`FACTURATION SIEGE` dans Selflow (#12), **`FACTURATION TEST 2` à créer**, et
`hgf` toujours inconnu du portail.

### Lot 24 — Une session ouverte, un relevé complet — **TERMINÉ le 31/08/2026**

Demandé par le propriétaire du projet le 31/08/2026, après avoir constaté qu'un
point de facturation déclaré au portail à 12 h 27 n'était pas visible de
Selflow : *« ce que le scraper doit faire : à chaque fois que la plateforme
s'ouvre, il fait un relevé »*. Retenu : **A + B, avec le bouton**.

#### A — tant qu'on est dedans, on relève tout

Ce qui coûte n'est pas le relevé, c'est **la connexion** : une session sur le
portail de la DGI se paie d'une authentification avec le mot de passe du client,
et y retourner souvent est le meilleur moyen de faire bloquer un compte. Le
relevé des factures reçues rouvrait pourtant une seconde session pour la même
entreprise, quelques heures après celle de `fne.js`.

`achats.js` expose désormais `releverDansLaSession()` — le corps de son relevé,
sans la connexion — et `fne.js` l'appelle **dans la session qu'il vient
d'ouvrir**, juste après les points de facturation. Un passage rapporte donc la
fiche, les points **et** les factures reçues. L'échec des factures reçues ne
perd rien : la fiche et les points sont déjà déposés, et c'est eux que la
certification attend ; le passage le dit et rend la main.

Le rendez-vous de 04:15 **disparaît, absorbé** — il avait vécu une matinée. Ses
deux réglages partent avec lui. `achats.js` reste lançable seul, pour un relevé
ciblé ou une reconnaissance. Le jeton `/ws/` continue de se capter au vol, et
l'écoute est posée sur la page **avant** toute navigation ; il ne vit qu'en
mémoire.

Vérifié en réel, en un seul passage :

```
-- 1864699A --
   Connexion...
   Parametrage...
   Fiche : 14/14 champs reconnus -> 1864699A_20260831.json
   Points de facturation -> 1864699A_20260831.xlsx
   Factures reçues...
   0 facture(s) reçue(s) du 2024-01-01 au 2026-08-31 -> 1864699A_20260831.json
```

`verifier-extraction.js` passe toujours ses 17 contrôles.

#### B — un relevé à l'ouverture de Selflow

Le passage horaire de :40 ne va au portail **que si la file des demandes n'est
pas vide** — c'est-à-dire que si une pièce a été refusée. Le journal le disait à
chaque heure : *« Rien à relever (la file de Selflow est vide) »*. Le passage
complet, lui, attend 02:30. Une modification faite au portail dans la journée
n'était donc visible que le lendemain matin.

`ScraperPortailFneService::relancerSiLeReleveEstVieux()` est appelé à la
connexion (`ConnexionControleur`), et lance le relevé en arrière-plan si le
portail n'a pas été lu depuis plus de `PORTAIL_FNE_FRAICHEUR_HEURES` (12 par
défaut). Trois garde-fous, dans cet ordre :

| Garde-fou | Raison |
|---|---|
| `PORTAIL_FNE_RELEVE_A_LA_CONNEXION` | l'interrupteur, qui éteint tout — et n'écrit pas le verrou, sans quoi rallumer ne servirait à rien pendant douze heures |
| Un verrou de cache posé **avant** d'aller voir | dix employés qui se connectent à huit heures ne lancent qu'un seul navigateur ; un relevé qui échoue ne se rejoue pas en boucle. `Cache::add()`, pas `put` : c'est l'écriture atomique qui décide |
| La fraîcheur | lu il y a moins de douze heures, on n'y retourne pas |

Le lancement est détaché : l'ouverture de session n'attend pas le navigateur, et
le service ne lève jamais.

#### Le bouton

**« Relever le portail maintenant »**, sur l'écran des points de vente, à côté
de « Reprendre les points manquants ». C'est le seul moyen d'avoir le portail
sous les yeux à la seconde où l'on vient d'y déclarer quelque chose. Éteint, le
scraper le dit plutôt que de laisser croire qu'un relevé part.

Et « Reprendre » **range d'abord** (`portail-fne:importer`) : un relevé lancé
trente secondes plus tôt ne doit pas attendre l'heure ronde. Même geste que le
« corriger maintenant » des rejets.

#### Une épreuve qui lisait les vrais relevés du poste

Ajouter ce rangement a fait tomber six épreuves : `portail-fne:importer` lisait
le dossier de dépôt **réel**, et rangeait dans la base de test le relevé du
portail — un point de facturation apparaissait que personne n'avait écrit.
`phpunit.xml` épingle désormais `PORTAIL_FNE_DOSSIER_IMPORT` sur un dossier de
test, comme il épingle déjà l'interrupteur du scraper et la correction
automatique. L'épreuve concernée se donne en plus son propre dossier.

Quatre épreuves de plus dans `PointsDeVenteDuPortailTest` — **douze en tout** :
le bouton quand le scraper est éteint, un relevé frais qui ne renvoie personne
au portail, le verrou, et l'interrupteur. Suite entière : **1 158 épreuves,
1 158 passantes, 4 623 vérifications.**

#### L'écran s'enfermait — trois défauts pris au vol

Le propriétaire du projet crée un troisième point au portail, « teste », à
13 h 00, clique, et rien n'entre. Trois causes, dans l'ordre où elles se sont
montrées :

1. **Le rangement était accroché au mauvais bouton.** « Reprendre les points
   manquants » rangeait le dépôt — mais il **n'apparaît que s'il y a un point à
   créer**, et il n'y en avait aucun *parce que* le dépôt n'était pas rangé.
   Celui qui venait de lancer un relevé n'avait donc aucun bouton pour le faire
   entrer, jusqu'au ramassage de l'heure ronde. `portail-fne:importer` est
   remonté dans `index()` : l'écran range avant de comparer, et le passage reste
   sans effet quand rien n'a changé — un fichier déjà lu est reconnu à son
   empreinte, sans être ouvert.

2. **Deux relevés du même jour s'empilaient.** Le passage nocturne, puis un clic
   sur « Relever maintenant » : deux jeux, une seule date. Retenus par leur
   date, ils se cumulaient et l'écran montrait chaque point **deux fois**. Le
   jeu est identifié par son **import**, désormais —
   `PortailFnePointFacturation::dernierJeu()` —, et les trois lecteurs le
   suivent : l'écran des points de vente, le rapprochement des rejets
   (`DiagnosticFneService`, qui citait deux fois le même nom au responsable venu
   comprendre un refus) et `changementsDepuisLePrecedent()`, qui comparait des
   points n'ayant jamais coexisté.

3. **Un dossier d'import absent faisait tomber la commande.** La ligne d'erreur
   « Le dossier d'import n'existe pas » était bâtie à la main, sans `lignes` ni
   `import_id` : la commande qui met le rapport en tableau rendait *Undefined
   array key « lignes »*. Sans conséquence tant que le dossier existait ; une
   erreur 500 sur l'écran des points de vente dès que l'écran s'est mis à
   ranger. Elle passe par `resultat()`, comme toutes les autres.

Deux épreuves de plus — deux relevés du même jour ne montrent pas les points en
double, et l'écran range le dépôt avant de comparer. **Quatorze en tout** dans
`PointsDeVenteDuPortailTest`. Suite entière : **1 160 épreuves, 1 160 passantes,
4 628 vérifications.**

**Sur les données réelles** : relevé du 31/08, `FACTURATION SIEGE` (#12) et
`FACTURATION TEST 2` (#19) dans Selflow, **`teste` à créer**, `hgf` toujours
inconnu du portail.

#### « Rechargez dans une minute » — ce qu'il ne fallait pas dire

Le propriétaire du projet, devant le message du bouton : *« normalement cela
doit se faire rapidement, pas de temps d'attente, voilà ce que je veux
éviter »*. Il a raison : demander à quelqu'un de guetter puis de recharger, ce
n'est pas une fonctionnalité, c'est une corvée déguisée.

Le relevé ne peut pas être plus rapide — il ouvre un vrai navigateur sur le
portail de la DGI, et cela dure des dizaines de secondes. Ce qui peut
disparaître, c'est **l'attente à tenir**. Le bouton lance désormais le relevé en
arrière-plan puis **surveille** : toutes les trois secondes, l'écran redemande
`admin.pdv.etat_du_portail`, qui range le dépôt et rend une **empreinte** — la
date du relevé, et pour chaque point déclaré son nom et le point de vente qui
lui correspond. Dès qu'elle change, la page se recharge d'elle-même, et les
points manquants apparaissent avec leur bouton.

| Détail | Raison |
|---|---|
| Une empreinte, et non un simple compteur | un relevé qui rapporte un point de plus, comme une reprise qui vient d'en créer un, changent l'écran ; un relevé identique ne le fait pas clignoter pour rien |
| Trois secondes, quarante essais | deux minutes au plus : un relevé qui n'arrive pas rend la main plutôt que d'interroger le serveur sans fin |
| Le lancement répond en JSON | le bouton attend une réponse qu'il peut lire, pas une page entière. Éteint, le scraper le dit en 409 |
| Le formulaire reste un vrai formulaire | sans JavaScript, il part normalement, le relevé tourne quand même, et le prochain affichage le rangera |

Deux épreuves de plus — l'empreinte change quand le dépôt apporte un point, et
le lancement répond au bouton sans page à recharger. **Seize en tout.** Suite
entière : **1 162 épreuves, 1 162 passantes, 4 636 vérifications.**

**Et le sablier ne s'affichait pas.** Une apostrophe : `'… mise à jour de
l'écran…'`, en guillemets simples, fermait la chaîne au milieu du mot. Le
navigateur rejetait **tout le pilote** sur une erreur de syntaxe, le clic
repartait donc en formulaire classique — et rendait le message d'attente qu'on
venait justement de retirer. Rien ne le signalait : une épreuve qui vérifie que
le script est *dans la page* ne dit pas qu'il *s'exécute*.

Le script est désormais relu mécaniquement : on l'extrait de la vue, on
remplace les expressions Blade par des valeurs plausibles, et `node --check` le
lit. C'est la seule façon de tenir un script inline sans navigateur sous la
main, et cela prend dix secondes.

### Lot 25 — Le relevé se charge à la main — **TERMINÉ le 31/08/2026**

#### Ce qui a été cherché d'abord

Le propriétaire du projet a signalé une erreur au bouton *« Lancer la
correction »*. Recherche faite, **le bouton n'a pas de défaut** : le portail de
l'entreprise déclare deux points de facturation — `FACTURATION SIEGE` et
`FACTURATION TEST 2` —, et le garde-fou d'ambiguïté de `CorrectionFneService`
(`count($declares) === 1`) rend la main sans rien toucher. C'est voulu : la
machine ne choisit pas le point de vente à la place de qui a établi la pièce.

Ce qui trompait était ailleurs. **Les deux points d'entrée du même bouton ne
portaient pas le même garde-fou** : l'écran des rejets masque le bouton quand le
portail déclare plusieurs points (`rejets.blade.php`), le pop-up de refus le
proposait toujours (`VenteControleur`). Le pop-up promettait donc un geste que
le service refusait, et l'utilisateur restait devant « aucune correction
automatique applicable », sans rien à faire de cette phrase.

#### S'abstenir n'est pas se taire

Trois issues ont été proposées au propriétaire du projet : corriger d'office
sur le nom le plus proche, masquer le bouton, ou **laisser choisir**. Il a
retenu la troisième le 31/08/2026 : *« le pop-up liste les noms déclarés et
l'utilisateur clique celui qui convient »*.

C'est la seule des trois qui ne déplace pas la frontière. La règle n'est pas
« il n'y a rien à faire quand le portail déclare deux points », elle est **la
machine ne choisit pas le point de vente à la place de qui a établi la
pièce**. Un humain qui clique un nom ne l'enfreint pas : il l'applique.

| Décision | Raison |
|---|---|
| Le pop-up sert la liste, il n'ouvre pas d'écran | le mécanisme des boutons de toast existait déjà (`{cle}_action`) ; un écran de plus à tenir pour trois boutons n'en valait pas le prix |
| Ce qui revient du navigateur est un **rang**, jamais un nom | le clic **désigne** une valeur que le rapprochement a écrite ; il ne peut pas en introduire une. Un formulaire forgé renomme au pire avec un nom que le portail déclare déjà |
| `CorrectionFneService` reverifie le nom de son côté | le contrôleur n'est pas le dernier point avant le renommage ; le service l'est |
| Cinq noms au plus dans le pop-up | un toast qui en aligne quinze ne se lit plus ; au-delà, le bouton renvoie à l'écran des rejets, qui porte le détail |
| Un rang périmé ne renomme rien | le rapprochement a pu être refait depuis que le pop-up s'est affiché ; appliquer d'après une liste ancienne renommerait sur un constat qui n'a plus cours |

`corriger()` prend désormais un troisième paramètre, `$choisi`, **que la machine
ne remplit jamais** : l'automatisme horaire continue de s'abstenir exactement
comme avant. Le renommage, la bascule sur un point existant et le renvoi des
pièces restent un seul chemin de code, quel que soit celui qui a décidé du nom.

*L'écran des rejets, lui, masque toujours la correction quand le portail
déclare plusieurs points. Le choix ne lui a pas été porté — il n'a pas été
demandé.*

`corrigerMaintenant` n'était couvert par **aucune épreuve** — seul `appliquer`,
le geste unitaire de l'écran, l'était. `BoutonCorrigerMaintenantTest` couvre
désormais neuf issues : un seul nom déclaré (renommé, pièce repartie), plusieurs
noms (la liste proposée, rien touché), chacun des deux noms cliqué, un rang qui
ne désigne rien, aucun relevé, rejet réseau, et deux fois le rejet d'autrui.

#### `LoadFileFne` — charger un relevé sans le scraper

Le scraper dépose ses relevés sur le serveur et le passage horaire les range.
Là où il ne tourne pas — poste sans Node, second facteur au portail —, **rien
ne pouvait entrer**, alors que l'entreprise a le fichier sous les yeux, exporté
depuis son espace FNE. `PointDeVenteControleur::LoadFileFne()` comble ce trou.

Elle **ne fait que cela** : lire le fichier déposé et écrire ses lignes. Aucune
entreprise n'est résolue, aucun login n'est vérifié, rien n'est comparé au
paramétrage — le rapprochement et la correction sont ailleurs et le restent.
Elle n'appelle pas `ImportPortailFneService`, qui garde son propre chemin pour
le scraper : les deux voies ne se gênent pas.

| Extension | Ce que le portail exporte | Modèle écrit |
|---|---|---|
| `.json` | la fiche de l'entreprise | `PortailFneFiche` |
| `.xlsx`, `.xls` | les points de facturation | `PortailFnePointFacturation` |

| Décision | Raison |
|---|---|
| Nomenclature **exigée** : `NCC_AAAAMMJJ.<ext>` | le NCC vient du nom du fichier, et de lui seul ; un nom hors nomenclature est refusé plutôt que deviné |
| Le NCC est écrit dans chaque ligne, colonne `login` | la migration la décrit déjà comme « le login tel qu'il figure dans le nom du fichier — en pratique le NCC ». Aucune colonne nouvelle : le NCC a déjà la sienne |
| Mise à jour si la ligne existe, création sinon | demandé par le propriétaire du projet. La fiche n'existe qu'une fois par NCC |
| Les points se distinguent par **NCC + nom** | le NCC seul ne peut pas être la clé d'un classeur qui déclare plusieurs points : chaque ligne écraserait la précédente, et seul le dernier point du fichier subsisterait. Arbitré par le propriétaire du projet le 31/08/2026 |
| Le dossier de dépôt porte le **NCC** | les relevés d'une entreprise se retrouvent d'un coup d'œil ; le passage horaire n'y descend pas et ne relit pas ce qui est déjà enregistré |
| Une ligne `portail_fne_imports` est écrite | la clé étrangère `import_id` des deux tables n'est pas nulle. Retrouvée à l'empreinte du fichier, qui est unique : recharger le même fichier réutilise sa ligne au lieu d'échouer |

**Ce qui n'est pas fait, et qui se verra** : `entreprise_id` reste nul sur les
lignes chargées à la main — aucun login n'étant vérifié, rien ne rattache le
relevé à une entreprise. Les écrans qui filtrent par entreprise (points de
vente, rejets) ne montrent donc pas ces lignes. C'est la fonctionnalité
demandée, sans un pas de plus ; le rattachement est à demander s'il est voulu.

`LoadFileFneTest` suit le trajet complet — du dépôt par le navigateur à la
ligne en base — sur l'export réel `FNE.xlsx` versé au dépôt, plus le JSON, le
`.xls`, la mise à jour sans doublon des deux côtés, deux NCC qui ne se mêlent
pas, le dossier au nom du NCC, un nom hors nomenclature, une date impossible,
un PDF et un JSON illisible.

**Une épreuve de garde a mordu** : `HabilitationsTest` exige que toute route des
espaces admin et caissier soit classée. `admin.pdv.load_file_fne` ne l'était
pas — rangée sous `gestion_pdv`, comme les trois autres routes du portail.

Vingt épreuves de plus (9 + 11). Suite entière : **1 183 épreuves, 1 183
passantes, 4 729 vérifications.**

### Lot 26 — Le scraper part au refus, et le constat cesse de mentir — **TERMINÉ le 31/08/2026**

Le propriétaire du projet renomme un point au portail à 20 h 44, relance sa
facture, et l'écran répond : *« le portail confirme les valeurs envoyées : la
cause du refus est ailleurs »*. Trois défauts distincts étaient derrière cette
seule phrase.

#### 1. Deux relevés du même jour étaient invisibles

`diagnosticEstAJour()` jugeait la fraîcheur des points sur leur **date**. Le
relevé de 20 h 45 portait la même date que celui du matin : le rapprochement
s'est cru à jour et **n'a jamais refait le constat**. Il aurait continué
d'affirmer « le portail confirme » indéfiniment.

Le fichier portait pourtant déjà la remarque, appliquée à la fiche et pas aux
points : *« deux relevés du même jour existent »*. Les points comparent
désormais l'identité du jeu (`points_id`, l'import qui l'a écrit), pas sa date.
Un diagnostic antérieur à ce champ est tenu pour dépassé et refait une fois.

**L'épreuve a été vérifiée à l'envers** : correctif retiré, elle rend
`'concordant'` là où on attend `'ecart'` — mot pour mot ce que l'écran
affichait. Une première version passait des deux côtés : elle créait une fiche
neuve à chaque relevé et empruntait donc l'autre chemin. Le second relevé doit
être **sans fiche** — c'est le cas réel, le tableur bouge et la fiche non.

#### 2. Le bouton rangeait le dépôt sans jamais aller le chercher

Quand le rapprochement dit « concordant » sur un champ que la DGI vient de
refuser, les deux ne peuvent pas avoir raison — **et le message de la plateforme
fait foi**. Il ne reste qu'une explication : le relevé décrit le portail d'avant.
« Lancer la correction » lance désormais une relève dans ce cas précis, et ne
le promet que s'il a pu la lancer.

#### 3. Un seul écran sur six réveillait le scraper

*« Dès qu'il y a une erreur le scraper se met en action »*, demandé le
31/08/2026. Le geste vivait dans `VenteControleur` : une facture normalisée
depuis cet écran-là déclenchait un relevé, **et rien d'autre**. Ni un bordereau
d'achat, ni une normalisation par lot, ni le tableau de bord FNE, ni le job en
file. Six chemins mènent à un refus, un seul agissait.

Le lancement est descendu dans `FneRejet::consigner()`, le point par lequel ils
passent tous — ce qui s'y trouve est vrai partout et n'est à maintenir qu'une
fois.

| Décision | Raison |
|---|---|
| Cause DGI seulement | une coupure réseau veut dire que la DGI n'a pas vu la pièce : le portail n'a rien à en dire, et une session sur l'espace FNE se paie d'une connexion avec le mot de passe du client |
| Un verrou de cache par login, deux minutes | une normalisation par lot consigne vingt refus en dix secondes ; sans lui, vingt navigateurs s'ouvriraient pour lire vingt fois la même chose |
| Court, deux minutes | qui corrige son portail puis relance doit obtenir un relevé neuf, pas celui d'avant |
| La demande en file reste ouverte | elle est la trace, et le filet si le lancement échoue |
| Ne lève jamais | consigner un rejet ne doit pas échouer parce que le scraper est mal armé. Le rejet compte, le relevé est un confort |

`ReleveDesQuUnePieceEstRefuseeTest` : refus sur une vente, refus sur un achat,
vingt refus qui n'ouvrent qu'un relevé, coupure réseau qui n'ouvre rien, scraper
éteint qui consigne quand même.

#### Ce que la soirée a prouvé en production

Le pop-up de choix livré à 20 h 30 a servi à 20 h 50 : deux points déclarés,
l'automatisme s'abstient, l'utilisateur clique « FACTURATION SIEGES », le point
est renommé et la facture VTE-310826-005 repart — **certifiée
`1864699A26000000088`**.

Sept épreuves de plus (2 + 5). Suite entière : **1 190 épreuves, 1 190
passantes, 4 748 vérifications.**

### Lot 27 — Les factures reçues sortent de leur écran — **TERMINÉ le 07/09/2026**

#### La première facture réelle

`achats.js` lancé à la main sur le login `1864699A` a rapporté la **première
facture reçue réelle** — les relevés précédents ne portaient que des jeux de
démonstration :

| | |
|---|---|
| Référence FNE | `1431650A26000000588` |
| Émetteur | CENTRE IVOIRIEN D'ARCHIVAGE NUMERIQUE, NCC `1431650A` |
| Date | 04/09/2026, `invoice` / `normal`, payée en espèces |
| Montant | 244 000 F HT = 244 000 F TTC, **TVA nulle** — exonération conventionnelle (`TVAC`) |
| Lignes | Tilapia 500/800 20KG ×4 @ 11 000 · Poisson Thon 30 KG ×10 @ 20 000 |

La forme correspond trait pour trait à ce que `ImportFacturesRecuesService`
attend. La chaîne complète — relevé, dépôt, import, écran — a donc été éprouvée
de bout en bout sur une pièce que la DGI détient réellement.

#### La clé d'API d'un tiers voyageait avec la facture

Le portail joint à chaque facture reçue la **fiche entière de l'entreprise qui
l'a émise** : sa clé d'API en clair (`apiKey`, avec `isApiKeyEnabled: true`), sa
référence bancaire, son solde de compte, ses soldes de stickers. Rien n'a été
demandé, rien ne s'en sert, et `contenu_brut` les conservait indéfiniment — de
quoi facturer à la place du fournisseur.

`SECRETS_DE_L_EMETTEUR` écarte ces dix champs du bloc `company` avant l'écriture.
Le fourre-tout garde sa raison d'être — un champ nouveau du portail ne doit pas
être perdu en silence — mais pas de quoi usurper un tiers. Le NCC, le nom et le
RCCM, qui servent au rapprochement, restent intacts. La ligne déjà écrite le
07/09 à 11 h 05, avant le correctif, a été nettoyée en base. **Rien n'était parti
au dépôt** : `storage/app/.gitignore` ignore tout, `identifiants.json` aussi.

#### Ce que le portail ne dit pas, et qu'on a failli croire

Le relevé porte `clientEstablishment: "CIAN SIEGE"` et `clientPointOfSale:
"FACTURATION SIEGE"` — et « FACTURATION SIEGE » **figure dans nos propres points
de facturation**. La tentation était de lire là le point de vente de la facture.

`FneService.php:193-194` tranche : quand c'est **nous** qui émettons, Selflow
envoie `pointOfSale` = le nom de *notre* point de vente et `establishment` = *notre*
raison sociale. Le portail les restitue préfixés `client*` dans la liste des
pièces reçues. Ces deux champs décrivent donc **l'émetteur**, et la ressemblance
est fortuite : « FACTURATION SIEGE » est un nom que deux entreprises emploient.

**Le portail ne dit pas à quel site de chez nous une facture reçue se rattache.**
La seule source honnête est l'achat auquel on la rapproche.

#### Les deux écrans

Les factures relevées n'étaient visibles que sur `/admin/achats/factures-recues`,
un écran séparé que rien n'obligeait à ouvrir. Elles entrent désormais là où l'on
regarde ses achats tous les jours :

| Écran | Ce qui change | Le filtre par site |
|---|---|---|
| `/admin/achats/factures` | les pièces non rattachées ouvrent le tableau, en bleu, avec « Rattacher » (quand un achat correspond) ou « Rapprocher », « Écarter », et le sélecteur de site | **ne s'applique pas** — l'écran ne totalise rien, et les masquer les rendrait invisibles partout |
| `/admin/fne/factures`, onglet Achats → « Factures Reçues » | mêmes pièces, badgées « Portail DGI » ; un achat retrouvé au portail est badgé « Rapprochée » et porte le numéro FNE du fournisseur | **s'applique au site affecté** — l'écran somme le HT et le TTC, et y verser des montants sans site fausserait le total de ce site |

Deux règles différentes, et voulues : c'est la présence d'un total qui les
sépare.

**Aucun doublon.** Une facture du portail rattachée à un achat n'est pas rendue :
c'est le même document, et le compter deux fois gonflerait le total TTC. C'est la
ligne de l'achat qui le porte.

**Aucune colonne gelée touchée.** `achats.numero_fne` et `achats.normalise`
veulent dire « Selflow a émis cette pièce et la DGI l'a certifiée ». Une facture
reçue a été certifiée par le fournisseur : le numéro FNE affiché vient de
`portail_fne_factures_recues.reference`, lu à l'affichage, jamais écrit dans
`achats`. Une épreuve le vérifie.

#### Le site d'une facture reçue — demandé le même jour

« Le point de vente Selflow est aligné sur la DGI, maintenant la facture achat
doit être associée au PDV dans Selflow. » L'alignement des noms règle nos
**émissions** ; il ne donne pas de site à une pièce **reçue**, pour la raison
dite plus haut. La colonne porte donc **notre** décision, jamais le relevé —
`2026_09_07_000001`, `portail_fne_factures_recues.point_de_vente_id`, nullable.

Trois façons de la remplir, toutes sûres :

| Quand | Qui décide | Où |
|---|---|---|
| l'entreprise n'a qu'un site | rien à trancher | `ImportFacturesRecuesService` |
| la facture rejoint un achat | l'achat, c'est la même pièce | `FactureRecueControleur::rattacher()` |
| plusieurs sites, pas d'achat | l'utilisateur, par un sélecteur | `::affecter()` |

Nulle est une réponse : « personne n'a encore décidé ». Le site actif de celui
qui regarde l'écran a été écarté comme source — la même facture serait rangée
ailleurs selon qui la consulte, et une charge sous le mauvais établissement
fausse le résultat par site sans que rien ne le signale.

Un relevé ne défait pas une affectation faite à la main. Le rattachement, lui,
l'écrase : il sait de quel achat il s'agit, ce que le choix antérieur ignorait.

Conséquence sur l'écran FNE : un site précis rend maintenant **ce qui lui est
affecté**, au lieu de ne rien rendre. Les pièces sans site restent sur « Tous ».

DC-KNOWING CGA ayant cinq points de vente, ses cinq factures relevées affichent
le sélecteur — c'est le comportement voulu, non un défaut.

#### « Écarter » était une porte à sens unique

Le 07/09/2026 à 12 h 35, la seule facture réelle du dossier a disparu de tous les
écrans. Cause : le bouton « Écarter », une icône œil-barré sans confirmation,
cliqué pour supprimer la pièce. Écarter la masque partout — c'est voulu — mais
**rien ne permettait de revenir** : « Détacher » ne s'affiche que pour une pièce
rattachée à un achat, et l'écran ne proposait rien d'autre. Il a fallu interroger
la base pour comprendre pourquoi la facture n'apparaissait plus.

Une charge que la DGI détient ne doit pas pouvoir quitter les écrans d'un clic
sans recours. Deux correctifs :

- `::reintegrer()` et son bouton « Remettre dans la liste », sur le filtre
  « Écartées ». Le statut rendu est celui d'origine — `orpheline` sans NCC
  d'émetteur, `a_rapprocher` sinon : présenter comme rapprochable une pièce dont
  aucun fournisseur ne peut être retrouvé serait mentir ;
- une confirmation sur les deux boutons « Écarter », qui dit ce que le geste
  fait et où le défaire.

#### « Voir » et « Télécharger » restaient vides

Nos pièces certifiées reçoivent une adresse toute faite : la réponse de
certification met dans `token` l'URL entière, que `fichier_fne_pdf_url` et
`qr_code_data` recopient — `…/fr/verification/01a05e78-…`.

`/ws/invoices?listing=received` n'en donne pas : il rend le `token` nu,
`01a06bf8-8e1a-7000-8650-7ae311524dfc`, la même clé sans le chemin. Les deux
boutons restaient donc inertes sur une pièce pourtant consultable.

`PortailFneFactureRecue::urlDeVerification()` reconstruit l'adresse — hôte de la
configuration API, moins `/ws`, plus `/fr/verification/<token>`. Un token déjà
complet n'est pas préfixé deux fois ; sans token, aucun lien n'est inventé.

**Rien ne part à la DGI** : c'est un lien d'affichage bâti sur ce que la
plateforme a déjà rendu. `FneService`, `QrCodeFneService` et `qr_code_data` ne
sont ni lus ni écrits.

**Ce qui n'a pas pu être prouvé.** La page de vérification est une application
cliente : les trois adresses essayées — celle de la facture reçue, celle d'une de
nos ventes certifiées, et un identifiant nul de contrôle — rendent toutes 200 sur
63 051 octets identiques. Le code HTTP ne dit donc rien de la validité du token,
et le contenu n'arrive qu'après exécution du script. Le motif d'URL est celui que
la DGI a elle-même produit pour nos pièces, et le token vient de son propre
relevé : **un clic sur le bouton le confirmera, une requête depuis le serveur
non.**

#### La facture reçue se lit comme un document

Les boutons ne menaient qu'à la page de vérification de la DGI : bon pour
authentifier, inutile pour lire — une application cliente, hors de Selflow, dont
rien ne reste au dossier. Demandé le 07/09/2026, après téléchargement du PDF
`1431650A26000000588_2026-09-04.pdf` depuis le portail.

`FactureRecueControleur::imprimer()` et
`Vues/fne/facture-recue-impression.blade.php` rendent la pièce : émetteur et
destinataire, lignes, totaux, TVA déductible ou non, et un bloc de vérification
portant le code QR de l'adresse DGI.

**Hors de `Vues/factures/`, et c'est le point.** Ce dossier est gelé et porte les
documents que **Selflow émet** ; ses blocs de certification attestent que
l'application a établi la pièce. Une facture reçue a été établie par le
fournisseur et certifiée par la DGI. Sous le même gabarit, la copie se donnerait
pour l'original — un fac-similé de pièce fiscale. D'où une vue à part, un bandeau
qui dit ce que le document est, et un code QR dont la légende précise qu'il mène
à la pièce de la DGI et **n'atteste rien de ce document-ci**. Deux épreuves le
vérifient.

`QrCodeFneService` est appelé, jamais modifié : encoder un jeton en image est son
usage prévu.

#### Les quatre pièces de démonstration retirées

`portail_fne_factures_recues` portait quatre factures de jeu — FOURNITURES DEMO
SARL (×2), GRANDS MOULINS DEMO, COOPERATIVE AGRICOLE DEMO — entrées par l'import
du 31/08. Supprimées sur demande du propriétaire, avec leurs quatre lignes.
Aucune n'était rattachée à un achat, et **aucun relevé sur disque ne les
contient** — vérifié avant la suppression : les trois fichiers antérieurs au
07/09 portent `factures: []`. Elles ne reviendront pas.

Reste en base la seule pièce réelle, `1431650A26000000588`, affectée à
**FACTURATION SIEGE**.

#### Épreuves

Vingt-huit de plus — vingt-trois dans `FacturesDuPortailAuxEcransAchatsTest`, quatre
dans `ImportFacturesRecuesTest` (secrets de l'émetteur, affectation du site,
choix laissé à l'utilisateur, affectation manuelle préservée), plus la route
`factures_recues.affecter` et `factures_recues.reintegrer` classées dans
`Habilitations` — que `HabilitationsTest` a réclamées aussitôt, comme prévu.
Suite entière : **1 218 épreuves, 1 202 passantes, 4 788 vérifications.**

Les **16 échecs sont antérieurs à ce lot** — vérifié en rejouant la suite sur
`HEAD` sans les modifications : compte et tests identiques. Ils se répartissent en
deux familles, toutes deux à traiter :

| Famille | Tests | Symptôme |
|---|---|---|
| Accent perdu | `CycleFneTroisCasTest` (4), `EcranRejetsFneTest` (1) | attendu `FACTURATION SIÈGE`, obtenu `FACTURATION SIEGE` |
| Chargement à la main | `LoadFileFneTest` (11) | 500 sur l'envoi, ou clé `succes` absente en session |

Elles sont portées en section 6.

### Lot 28 — Le relevé des achats toutes les cinq minutes, et par l'API — **TERMINÉ le 08/09/2026**

Demandé par le propriétaire du projet le 08/09/2026 : *« pour le scrapping achat
mettre une logique que le scrapping se lance CHAQUE 5min et ajoute la route dans
route /api »*.

#### Ce qui a été dit avant de le faire

Le lot 22 avait **retiré** le rendez-vous quotidien d'`achats.js` (04:15) pour
une raison précise : il rouvrait une seconde session sur le portail de la DGI
pour une entreprise que `fne.js` venait de relever, et c'est la connexion qui
coûte — répétée, elle fait bloquer un compte. À cinq minutes, ce sont **288
connexions par jour** avec le mot de passe du client, là où une facture reçue est
un fait acquis qui ne changera plus.

La demande a été maintenue, elle est donc appliquée. Ce qui a changé par rapport
au lot 22, c'est l'attente : un fournisseur qui certifie une facture à 9 h
n'apparaissait pas avant le lendemain, puisque `fne.js` ne va au portail que sur
un refus ou à 02:30.

**Le rythme n'est pas écrit en dur.** Deux réglages le commandent, pour ralentir
ou éteindre sans livrer une version le jour où un compte se bloque :

| Variable | Défaut | Ce qu'elle fait |
|---|---|---|
| `PORTAIL_FNE_SCRAPER_ACHATS_ACTIF` | `true` | éteint la tâche **sans toucher** au reste du scraper |
| `PORTAIL_FNE_SCRAPER_ACHATS_MINUTES` | `5` | le pas, borné à 60 — au-delà, la minute d'une expression cron ne veut plus rien dire |
| `PORTAIL_FNE_SCRAPER_SCRIPT_ACHATS` | `SCRAPER-PORTAIL-FNE/achats.js` | le chemin du script |

#### Les deux tâches vont ensemble

Une seule aurait été inutile : relever toutes les cinq minutes en rangeant toutes
les heures aurait interrogé le portail 288 fois pour un écran qui ne bouge qu'au
ramassage. `portail-fne:importer-achats` passe donc au même pas.

**Décalé de deux minutes**, et c'est tout l'intérêt : le scraper ouvre un
navigateur et met des dizaines de secondes à déposer son fichier. Ramasser à la
même minute lirait toujours celui du passage précédent, et l'écran aurait un tour
de retard en permanence.

```
*/5   * * * *   node achats.js --tous
2-59/5 * * * *  php artisan portail-fne:importer-achats
```

Vérifié sur ce poste par `schedule:list` : les deux lignes y figurent.

#### Les deux routes d'API

`routes/api.php`, derrière `hub.token` comme le reste — ces routes ouvrent une
session sur le portail de la DGI avec le mot de passe d'un client et rendent des
données fiscales nominatives.

| Route | Ce qu'elle fait |
|---|---|
| `POST /api/portail-fne/achats/relever` | lance un relevé détaché ; `company_id`, `X-Company-Id` ou `login` pour une entreprise, rien pour toutes |
| `GET /api/portail-fne/achats` | l'état de la chaîne : interrupteurs, pas, relevé en cours, vingt derniers relevés, compte des pièces par état |

`POST` et non `GET` pour le lancement : un `GET` serait rejoué par un cache, un
préchargement de navigateur ou un lien visité deux fois — et chaque rejeu est une
session chez la DGI.

**La réponse dit que le relevé est parti, pas qu'il a réussi** — d'où `202`. Une
requête HTTP qui attendrait le navigateur tiendrait la connexion des dizaines de
secondes, et un client qui renonce ne l'arrêterait pas pour autant.

Quatre codes, et chacun répond à une question différente :

| Code | Ce qu'il veut dire |
|---|---|
| `202` | parti en arrière-plan |
| `429` | un relevé est déjà en route ; il ne sera pas doublé |
| `503` | la chaîne est **éteinte** — et non en panne, ce qu'un 500 ferait croire |
| `404` / `422` | entreprise introuvable, ou sans NCC — et surtout **pas** un passage complet sur tout le parc |

Ce dernier point est le piège évité : rendre « tous les logins » quand un
identifiant est faux aurait ouvert des sessions que personne n'a demandées.

#### Le verrou

`ScraperPortailFneService::lancerAchats()` pose un verrou de cache pour la durée
du pas, par login — le passage complet et une entreprise nommée ont des clés
distinctes. Il sert à l'appel à la demande : une route appelée en boucle
ouvrirait autant de navigateurs. Le passage planifié n'en a pas besoin,
`withoutOverlapping()` le garde déjà, et les deux ne se gênent pas puisque le
planificateur ne passe pas par le service.

`verrouAchats()` est public pour que le contrôleur distingue les deux « faux »
que `lancerAchats()` rend indifféremment : « déjà en route », qui est une
réponse, et « lancement impossible », qui est une panne. Répondre la même chose
aux deux ferait chercher un défaut là où un verrou fait son travail.

#### Ce qui n'a pas bougé

Le périmètre gelé n'est pas traversé : ni `FneService`, ni les colonnes `fne_*`,
ni les vues de certification. Le relevé reste un **constat** — aucun achat créé,
aucune écriture, aucun fournisseur inventé —, et l'appeler par HTTP ne change
rien à cette règle du lot 16.

`fne.js` continue de relever les factures reçues dans la session qu'il ouvre :
c'est gratuit, on y est déjà. La nouvelle tâche s'ajoute, elle ne remplace pas.

#### Épreuves

`ReleveDesAchatsChaqueCinqMinutesTest` — **17 cas**, tous passants : le pas du
planificateur et son réglage, le décalage du ramassage, l'interrupteur qui
n'éteint que cette ligne, le verrou et ses clés distinctes, et les huit réponses
de l'API dont l'isolation entre entreprises.

Les quatre épreuves du planificateur ont demandé un détour : `routes/console.php`
est lu au démarrage, quand le scraper est encore éteint dans `phpunit.xml`. Elles
reposent un ordonnanceur neuf, **oublient l'instance retenue par la façade** —
sans quoi `Schedule::command()` écrit toujours dans celui d'origine — et relisent
le fichier.

Suite entière : **1 235 épreuves, 1 219 passantes, 4 836 vérifications**. Les
**16 échecs sont les mêmes qu'au lot 27**, aux mêmes tests — accent perdu (5) et
chargement à la main (11). Ce lot n'en ajoute aucun et n'en corrige aucun : ils
restent portés en section 6.

#### Le journal de la chaîne — demandé le même jour

*« Ajoute des logs pour chaque fois, voir les infos en cas d'erreur. »* À un
passage toutes les cinq minutes, c'est ce qui manquait le plus : le journal
existant empilait 288 blocs par jour sans qu'aucun repère ne les sépare.

**Ce qui n'allait pas, relevé dans le fichier réel :**

| Constat | Conséquence |
|---|---|
| aucune ligne de `fne.js` / `achats.js` n'était horodatée | `Le système ne peut trouver le fichier node-qui-n-existe-pas`, treize fois, sans dire quand ni pour quel login |
| les journaux PHP partaient dans `laravel.log` (30 Mo, tout mélangé) | une panne se lisait à moitié dans un fichier, à moitié dans l'autre |
| le service se taisait quand il renonçait | « rien ne s'est passé » — la panne la plus difficile à diagnostiquer, puisqu'on cherche un défaut là où un interrupteur est à zéro |
| l'import ne disait rien quand tout allait bien | donc rien non plus sur ce qu'il avait vu juste avant une erreur |
| le contrôleur d'API ne traçait rien | impossible de savoir qui avait déclenché un relevé, ni pourquoi il avait été refusé |

**Ce qui a été posé :**

- un canal `portail_fne` dans `config/logging.php`, où écrivent le service,
  l'import et le contrôleur d'API ;
- `journaliser()` dans `fne.js`, exporté et employé par les deux scripts —
  **une seule implémentation**, la règle du projet : deux copies, et c'est
  l'une des deux qui gardera le défaut. 50 appels à `console.*` convertis ;
- le format de Laravel repris à l'identique — `[date] canal.NIVEAU: message` —,
  de sorte qu'un `grep ERREUR` rende les deux moitiés de l'histoire ;
- les renoncements journalisés au même titre que les lancements, en nommant
  l'interrupteur en cause ;
- les chemins de Node et du script dans la ligne de lancement : le processus
  est détaché, son échec n'arrive jamais jusqu'à PHP, et sans eux la ligne
  suivante est un « fichier introuvable » qui ne dit pas lequel ;
- `resultat()` de l'import journalise **tous** les verdicts — c'est le goulot
  par lequel passent tous les chemins, donc une sortie ajoutée demain sera
  tracée sans que personne y pense. Niveau `error` pour un fichier illisible,
  `info` pour un import, `debug` pour l'ordinaire, qui revient 288 fois par jour.

#### Deux fautes commises en chemin, et corrigées

**Un seul fichier pour tout : essayé, cassé.** Verser les journaux PHP dans
`portail-fne.log`, là où `appendOutputTo` verse déjà la sortie des tâches,
paraissait évidemment mieux. Sous Windows, la redirection `>>` verrouille le
fichier : Monolog ne peut plus l'ouvrir et lève « Resource temporarily
unavailable » — **au moment précis où la commande journalisait**.
`portail-fne:importer-achats` se cassait ainsi lui-même. Un journal qui casse ce
qu'il observe est pire que deux journaux : la sortie des tâches va désormais dans
`portail-fne-sorties.log`, le canal PHP dans `portail-fne.log`, et les deux
portent le même format — un `sort` les remet dans l'ordre.

**Deux horloges.** Le premier essai a daté le même passage `12:55` côté Node et
`11:56` côté PHP : Laravel journalise sous `config('app.timezone')`, qui vaut
`UTC`, quand le poste est à l'heure locale. Fusionner les deux fichiers faisait
paraître le ramassage antérieur au relevé qui l'avait nourri. `instant()` rend
désormais de l'UTC, par `toISOString()`.

**Et le journal du poste était pollué par les épreuves.** Treize lignes de
« node-qui-n-existe-pas » y ont été retrouvées, au milieu des passages réels :
une épreuve qui allume le scraper pour observer sa décision lance un vrai
processus. `PORTAIL_FNE_JOURNAL` et `PORTAIL_FNE_SORTIES` sont épinglés dans
`phpunit.xml`, comme `PORTAIL_FNE_DOSSIER_IMPORT` l'avait été le 31/08 pour la
même raison.

**Et une troisième, la vraie racine, trouvée en jouant la suite entière.** Neuf
appels d'API rendaient 500 sur « Permission denied », alors qu'isolés ils
passaient. Un processus lancé par `popen` **hérite des descripteurs ouverts du
parent** ; sous Windows, celui que Monolog tient sur le journal part avec lui et
reste verrouillé tant que l'enfant vit. Un scraper qui tourne trois minutes rend
donc le journal de toute l'application inouvrable pendant trois minutes, par un
processus qui n'écrit même pas dedans.

`detacher()` referme le canal — `Log::forgetChannel('portail_fne')` — juste avant
d'engendrer l'enfant : il n'hérite plus de rien, et le prochain appel rouvre.

S'y ajoute une ceinture, qui ne remplace pas la correction : les trois `tracer()`
— service, import, contrôleur d'API — avalent leur propre échec. On perd une
ligne, jamais l'opération. **Posée seule, elle avait masqué le problème** : les
500 devenaient des lignes manquantes, plus discrètes et pas plus saines. Elle
reste juste parce qu'un journal ne doit pas casser ce qu'il observe.

Sept épreuves de plus — **24 dans `ReleveDesAchatsChaqueCinqMinutesTest`**, qui
écrit dans **son propre fichier** : celui de la suite est ouvert par d'autres
épreuves et par les processus qu'elles détachent.

### Lot 29 — La facture reçue s'affiche sans passer par le portail — **CHAÎNE D'AFFICHAGE PRÊTE, TÉLÉCHARGEMENT EN ATTENTE**

Demandé par le propriétaire du projet le 08/09/2026, PDF réel à l'appui —
`1431650A26000000588_2026-09-04.pdf`, qu'il avait dû exporter à la main du
portail : *« comment faire pour que cette facture s'affiche aussi directement
sans passer par le bouton exporter »*.

#### Ce qui existait, et pourquoi ça ne suffisait pas

| Bouton | Ce qu'il ouvrait |
|---|---|
| 👁 / ⬇ | la page de vérification de la DGI — une application cliente, bonne pour authentifier, pas pour lire |
| **Voir** | la pièce **reconstruite** par Selflow depuis le relevé |

Aucun des deux ne rendait **le** document : celui que le fournisseur a établi et
que la plateforme a certifié.

#### Ce qui est livré

| Pièce | Rôle |
|---|---|
| Migration `2026_09_08_000001` | `portail_fne_factures_recues.fichier_pdf` — un **nom**, pas un chemin absolu : le dossier d'import se déplace d'un poste à l'autre |
| `cheminDuPdf()` / `pdfDisponible()` | résolvent le fichier, `basename` compris, et rendent `null` s'il a disparu |
| `FactureRecueControleur::pdf()` | sert le PDF `inline`, derrière `siennes()` et le droit `factures_achat` |
| Les deux écrans | **Voir** ouvre le document quand il est là, la reconstruction sinon — le libellé le dit |

Le fichier passe par le contrôleur et non par une URL publique : le dossier
d'import est hors de `public/`, et ces pièces portent des données fiscales
nominatives. `inline` et non `attachment` : la demande est de **voir**.

#### Le défaut trouvé avant qu'il ne morde

**Le document arrive après le relevé, sans le changer.** L'import répondait donc
« inchangé », court-circuitait le rangement, et la colonne ne se serait *jamais*
remplie pour une pièce déjà connue — c'est-à-dire pour toutes celles d'avant ce
lot. `rattacherLesPdf()` rattrape ce cas sur le chemin « inchangé », et ne
regarde que les pièces sans document.

Éprouvé en réel sur la seule facture du dossier :

```
1864699A_20260908.json | inchangé | Identique au relevé du 07/09/2026 :
                                    1 facture(s) déjà connues.
                                    1 document(s) de la DGI rattaché(s).
```

#### Ce qui manque

**L'adresse que le portail appelle quand on clique « Exporter ».** La
reconnaissance du 27/08 n'a capté que `/ws/auth/me`, `/ws/bootstrap`,
`/ws/invoices` et `/ws/invoices/details` : elle a été faite quand l'entreprise
n'avait aucune facture reçue, donc rien à exporter. Le propriétaire du projet la
relèvera dans l'onglet Réseau de son navigateur.

Une fois connue, `achats.js` téléchargera le document dans la session qu'il ouvre
déjà, **une seule fois par pièce** — une facture certifiée ne change plus —, sous
`storage/app/portail-fne/achats/pdf/<reference>.pdf`. Le reste de la chaîne est
posé et éprouvé.

En attendant, un PDF déposé à la main dans ce dossier est rattaché au ramassage
suivant : c'est ainsi que la pièce `1431650A26000000588` s'affiche aujourd'hui.

#### Épreuves

`LeDocumentDeLaDgiSAfficheTest` — **9 cas** : le document servi, le repli sur la
reconstruction quand il manque, le fichier disparu du disque, le `../` dans le
nom de fichier, la facture d'une autre entreprise (404), les deux écrans, et le
rattachement d'un PDF arrivé après le relevé.

Suite entière : **1 251 épreuves, 1 235 passantes, 4 871 vérifications**. Les
**16 échecs restent ceux du lot 27**, aux mêmes tests.

### Lot 30 — Les écrans de vente cessent de mentir — **TERMINÉ le 25/09/2026**

Six constats du propriétaire, relevés le même jour sur la démonstration en
ligne et sur le poste local, et l'état des lieux qui les accompagne :
`ETATS DES LIEUX.txt`, à la racine du dépôt.

#### 30.1 Treize adresses construites avec le numéro de ligne

« Imprimer le reçu » et « Créer la facture » ouvraient une page **404 (Not
Found — introuvable)**. La cause est celle du modal des clés FNE du lot 25, au
même endroit du raisonnement : `Vente`, `Achat` et `BonLivraison` portent
`IdentifiantOpaque`, et leurs adresses se lient par `uuid`. Treize appels les
construisaient avec `->id`.

Le défaut n'était pas propre à la mise en ligne — il était identique en local,
et il touchait bien plus que les deux boutons signalés :

| Fichier | Ce qui répondait 404 |
|---|---|
| `Vues/factures/vente.blade.php` ×3 | le reçu, la pièce liée, la conversion |
| `VenteControleur` ×2 | les redirections après conversion |
| `BonLivraisonControleur` | la redirection après création du BL |
| `FneDashboardControleur` ×6 | **tout** le tableau de bord FNE : « voir » et « normaliser » sur chaque ligne |

`FneDashboardControleur:764` n'est pas en cause : `PortailFneFactureRecue` ne
porte pas le trait et se lie bien par son numéro.

#### 30.2 Une file que personne ne servait

`QUEUE_CONNECTION=database`. La normalisation automatique appelle
`NormaliserFactureFne::dispatch()`, qui **dépose** le travail dans la table
`jobs` et rend la main. Sans `queue:work`, il y restait — indéfiniment. La case
« normaliser automatiquement » était cochée, l'écran affichait « En cours », et
rien n'était jamais parti à la DGI. La normalisation manuelle, elle,
fonctionnait : elle appelle `dispatchSync()`.

Pas de service permanent — l'hébergement mutualisé n'en admet pas. Le
planificateur vide la file chaque minute :

```php
Schedule::command('queue:work --stop-when-empty --max-time=50')
    ->everyMinute()->withoutOverlapping();
```

Le délai de certification devient donc d'une minute au pire. Les tentatives
restent celles que le travail déclare — trois, à trente secondes — et non
celles qu'on écrirait ici.

#### 30.3 « En cours » sur une pièce que personne n'envoyait

La colonne « Normalisée (DGI) » affichait une roue animée sur **toute** pièce
non certifiée. Trois états la remplacent :

| État | Quand |
|---|---|
| **Oui** | la plateforme a certifié |
| **Rejetée** | un `FneRejet` est ouvert : plus rien ne part tant que la cause n'est pas levée |
| **En cours** | la normalisation automatique est cochée : la pièce part au prochain passage |
| **En attente** | elle est décochée : rien ne partira tant que personne n'aura cliqué |

Même correction au tableau des achats, où le mensonge était plus grand encore :
une facture fournisseur ordinaire **ne part jamais** à la DGI — c'est le
fournisseur qui l'a certifiée. Elle affichait pourtant « En cours » pour
toujours. Seul le bordereau (BAPA) s'y normalise, et il attend la main.

#### 30.4 Une seule case, et une case qui ne commandait rien

Les deux réglages — factures, reçus — n'en font plus qu'un. Le reçu emprunte la
porte de la facture ; deux réglages pour une seule décision ne disaient pas
lequel commandait la pièce qu'on avait sous les yeux. **Les deux colonnes
restent en base** et restent lues séparément : une base peuplée avant ce jour
peut porter deux valeurs différentes, et elles doivent être respectées.

Le **BAPA** était une case à cocher. Vérification faite, `entreprises.bapa`
n'était lue **nulle part** ailleurs que dans le résumé de la page des
paramètres : le bordereau se choisit à la saisie de l'achat, par `type_facture`,
et c'est l'espace FNE de l'entreprise qui l'autorise. Décocher n'empêchait
aucun bordereau. Elle devient une information, qui dit où le réglage se trouve
vraiment. La colonne reste en base, et l'enregistrement n'y touche plus.

#### 30.5 Facture et reçu : une pièce, deux documents

**Ce lot traverse le périmètre gelé de la FNE**, et il faut le dire :
`type_piece` figure nommément parmi les colonnes gelées par `CLAUDE.md`. La
troisième exception s'applique — le propriétaire l'a demandé explicitement le
25/09/2026 — et la règle exige que la traversée soit signalée. Elle l'est ici,
et dans `ETATS DES LIEUX.txt`.

Ce qui change est ce que Selflow **établit** et **imprime**, jamais ce qu'il
**déclare** : la saisie ne propose plus « Facture » puis « Reçu » mais un seul
choix **« Facture + Reçu »**, et `type_piece` part à `facture` — la valeur que
la plateforme reçoit déjà. Un envoi, un code QR, un sticker, deux mises en
page. `FnePayloadTest` reste vert **sans avoir été retouché** : c'est le juge de
cette correction, et s'il avait fallu le modifier, la correction aurait été
mauvaise.

Une caisse qui choisissait « Reçu » se retrouvait sans facture. Le sens
reçu → facture reste en place pour les pièces déjà établies.

#### 30.6 Le tableau des factures

| Colonne | Avant | Après |
|---|---|---|
| Fichier DGI | un bouton « télécharger » | **deux documents** : la facture rendue par la plateforme, et le reçu normalisé |
| Reçu lié | le numéro de la pièce liée | *retirée* — le reçu n'est plus une seconde pièce |
| Fichier reçu | le ticket | *absorbée* par « Fichier DGI » |
| **Originale** | — | **nouvelle** : la facture et le reçu établis par Selflow |
| Actions | Voir, Reçu, pièce liée, télécharger, **modifier**, normaliser | **Normaliser, et rien d'autre** |

« Modifier » est retiré des factures. Il s'affichait tant que la pièce n'était
pas normalisée, c'est-à-dire **après** qu'elle avait pu être remise au client.
Les devis et bons de commande le gardent : ce sont des offres, elles se
reprennent.

Même partage au tableau des achats : « Voir » et le bordereau passent sous
« Originale ».

#### 30.7 Télécharger, et non imprimer

Un bouton **Télécharger** entre sur la page de la pièce, sur le bordereau
d'achat et sur le reçu. Il enregistre un fichier, sans qu'aucune boîte ne
s'ouvre — l'impression par le navigateur reste à côté, inchangée.

**Le format est HTML et non PDF**, et il faut le dire franchement :
l'application n'embarque aucun moteur PDF — ni `dompdf`, ni `wkhtmltopdf`. Le
fichier rendu porte ses styles, s'ouvre dans n'importe quel navigateur et
s'imprime à l'identique. Un vrai `.pdf` demande une dépendance nouvelle et une
remise en page complète des documents : à décider, pas à improviser.

#### 30.8 Le filigrane des cartes d'article

Retiré de l'écran de caisse et de l'écran de modification : la même silhouette
revenait sur des articles sans rapport, et la grille en paraissait salie. Un
article sans photo garde une carte nette. **La vraie photo n'a pas bougé** —
elle porte une information que le texte ne porte pas. Le catalogue garde le
dessin, où les cartes sont grandes et où il se lit.

Et les deux émojis des tableaux de bord — 👋 et 🏢 — sont partis.

#### 30.9 Les épreuves

`StabilisationDesEcransDeVenteTest` — **10 cas** : l'adresse publique sur la
page de la pièce, le numéro de ligne qui ne désigne rien, le tableau de bord
FNE qui ne distribue plus d'adresses mortes, les deux états du libellé DGI, la
file servie par le planificateur, les nouvelles colonnes, la facture qui ne se
modifie plus, les boutons de téléchargement, et les émojis.

`IllustrationArticleTest` et `NormalisationAutomatiqueTest` sont **repris, non
supprimés** : ils portaient la mémoire des décisions d'hier, ils portent celle
d'aujourd'hui. Six de leurs cas ont changé de sens, quatre sont nés.

Suite entière : **1 306 épreuves, 1 302 passantes, 4 sautées, 5 090
vérifications**. `php artisan verifier:variables` : aucune variable lue sans
avoir été écrite.


### Lot 31 — Le PDF véritable, la monnaie rendue, et les trois natures d'achat — **TERMINÉ le 25/09/2026**

#### 31.1 Un vrai PDF, et pourquoi il a fallu un second rendu

Le lot 30 rendait une page HTML autonome, faute de moteur PDF. Le propriétaire
a tranché : « oui vas-y fais le, je veux un bon pdf ». `dompdf/dompdf` v3.1 est
installé.

Il ne pouvait pas venir du même rendu que l'écran. **Les écrans dessinent la
pièce en JavaScript**, en quatre modèles : le document n'existe que dans le
navigateur, et il repose sur `flex`, que dompdf n'implémente pas. Convertir ce
HTML aurait donné une mise en page effondrée.

`DocumentPdfService` établit donc la pièce **côté serveur**, en tableaux, dans
une mise en page faite pour le papier — `factures/pdf/document.blade.php` en A4,
`factures/pdf/ticket.blade.php` en 80 mm.

Ce qui garantit que les deux disent la même chose : **les montants ne sont pas
recalculés**. Ils sont lus tels qu'ils ont été enregistrés, et le timbre vient
de `TimbreQuittanceService`. C'est plus sûr que le rendu de l'écran, qui refait
l'addition en JavaScript.

| Point | Décision |
|---|---|
| Bloc de certification | reproduit à l'identique, et **absent** tant que la pièce n'est pas certifiée |
| Code QR | dessiné en PNG depuis `QrCodeFneService::matrice()`, **lu sans être modifié** — le SVG de l'écran traverse mal un PDF |
| Chargement distant | **éteint**. Un champ portant `<img src="http://…">` ferait sinon partir une requête depuis le serveur, à une adresse choisie par qui a saisi la pièce |
| Logo, visuel FNE | entrent par des `data:` fabriqués par le service, jamais par une adresse |
| Nom du fichier | le numéro FNE d'abord ; filtré sur `[A-Za-z0-9._-]`, sans quoi un `"` dans un numéro refermerait l'en-tête `Content-Disposition` |

L'impression par le navigateur reste en place : elle n'a pas été retirée.

**Au passage, l'audit des dépendances.** `composer audit` remontait 21 avis de
sécurité sur trois paquets — dont un de gravité haute sur `guzzlehttp/guzzle`,
le client HTTP par lequel passe `FneService`. Ils étaient antérieurs à ce lot.
Guzzle 7.13.2 → 7.15.5, `psr7` et `league/commonmark` à jour : **plus aucun
avis**.

#### 31.2 La monnaie rendue, et ce qu'elle a révélé

Demandée par le propriétaire : un champ non saisissable, toujours calculé, à la
vente comme à l'achat, qui figure sur la facture et sur le reçu.

En l'écrivant, un défaut est apparu. **La somme tendue partait telle quelle en
trésorerie et en comptabilité.** Une caisse qui recevait 10 000 F pour une pièce
de 6 500 F enregistrait 10 000 F d'encaissement : la caisse était gonflée de la
monnaie qu'on venait de rendre, et rien nulle part ne disait qu'on l'avait
rendue.

Deux montants distincts désormais :

- `montant_recu` — ce que le client a tendu. Nouvelle colonne sur `ventes` et
  `achats`. Elle ne sert qu'à établir la monnaie et à l'imprimer ;
- l'encaissement, **borné au net à payer** : `min($tendu, $piece->netAPayer())`.

La monnaie rendue n'est **pas** une colonne : `Vente::monnaieRendue()` et
`Achat::monnaieRendue()` la calculent. Une valeur calculée qu'on enregistre finit
par contredire ses termes le jour où l'un d'eux change.

Trois règles qui tiennent aux documents :

- jamais négative — une somme insuffisante est une avance, pas une dette de la
  caisse ;
- `null` quand rien n'a été tendu : on ne rend pas zéro, on ne rend rien, et le
  document ne porte pas une ligne qui n'a pas eu lieu ;
- `netAPayer()` porte le timbre. Sans lui, le plafonnement aurait **retiré** le
  timbre de l'encaissement, là où la somme tendue le couvrait.

Rien ne touche à la FNE : aucun champ du payload ne porte la somme tendue, et la
plateforme reçoit le même net qu'avant.

#### 31.3 Trois natures d'achat, et une seule se normalise

Le propriétaire les a énoncées :

| Nature | Qui certifie | Ce que Selflow en fait |
|---|---|---|
| **Facture enregistrée** | le fournisseur, si tant est qu'il l'ait fait | on la saisit pour suivre la dépense |
| **Bordereau (BAPA)** | **nous** | la seule pièce d'achat qu'un client de Selflow ait le droit de normaliser |
| **Facture d'achat DGI** | le fournisseur | relevée au portail ; il n'y a qu'à la rapprocher |

Les trois vivaient dans un seul tableau, où la colonne « Normalisé (DGI) »
mentait pour les deux tiers des lignes : une facture fournisseur ordinaire y
affichait « En cours » pour toujours, alors qu'elle ne part **jamais**. Trois
sections les séparent, chacune avec son bandeau qui dit pourquoi elle existe.

- « Factures enregistrées » : colonnes DGI conservées mais **« Aucune donnée »**,
  et plus de colonne « Action » — il n'y a rien à faire. Le rapprochement avec
  les pièces relevées viendra les remplir ;
- « Factures BAPA » : le fichier DGI comme aux ventes, et le bouton
  « Normaliser ». **La normalisation par lot ne vise plus qu'elles** : elle
  proposait d'envoyer des pièces que la plateforme aurait refusées ;
- « Factures achat DGI » : ce que le portail a rapporté, avec les gestes du
  rapprochement.

#### 31.4 Deux écrans retirés

**L'avoir fournisseur.** Un acheteur n'établit pas l'avoir de son fournisseur :
la DGI ne le prévoit pas, la plateforme ne certifie l'avoir que du côté de celui
qui a émis la facture. Selflow offrait un document que rien ne rendait
opposable, et qui décrémentait pourtant les stocks. Quatre méthodes et
344 lignes de contrôleur, un modal de 400 lignes, deux entrées de menu et quatre
routes sont partis. **Les avoirs déjà enregistrés restent en base et restent
lisibles** : ils sortent des listes, ils ne sont pas détruits.

**L'écran séparé des factures reçues** (`/admin/achats/factures-recues`). Il
montrait ce que la section « Factures achat DGI » porte désormais — toutes les
pièces relevées, rattachées, à rapprocher ou écartées —, avec les mêmes gestes.
Deux écrans pour une même liste laissaient des factures certifiées non
rapprochées pendant des semaines : personne n'ouvrait le second. Les adresses
des gestes, elles, restent : ce sont elles que la section appelle.

Le message du vide disait « lancer `node achats.js <NCC>` ». Il s'affichait à un
commerçant qui n'a pas de terminal et à qui il n'appartient pas de lancer le
scraper. Il dit maintenant ce qu'il faut comprendre : la DGI ne détient encore
aucune facture à son nom, ou le relevé n'est pas passé.

#### 31.5 L'écran de saisie d'un achat

- **La nature de l'achat se choisit en tête**, sur une ligne, comme les étapes.
  Les deux boutons étaient en bas de la colonne, sous les totaux, dans un
  encadré pointillé : on découvrait après avoir tout saisi qu'on n'avait pas dit
  de quelle pièce il s'agissait. Ils ne se cachent plus l'un l'autre — celui qui
  est choisi porte `active` ;
- **le type de document s'efface devant le bordereau** : un BAPA n'est ni une
  demande de prix ni un bon de commande ;
- **la mention RNE est retirée.** Un bordereau constate un achat auprès d'un
  producteur qui n'émet rien : il n'existe aucun reçu normalisé auquel le
  rattacher, et la case invitait à en déclarer un qui n'a jamais été délivré.
  **Les colonnes `est_rne` et `numero_rne` restent en base et dans le payload** :
  la conformité FNE ne bouge pas, c'est l'écran qui cesse de demander ce qui n'a
  pas lieu d'être ;
- **le B2B n'apparaît qu'avec un fournisseur choisi.** Il s'affichait toujours,
  bordereau compris — où le vendeur n'est justement pas immatriculé : on pouvait
  cocher un envoi qui n'aurait atteint personne.

#### 31.5 bis Deux chemins mènent au bordereau

Écrit en rangeant les trois sections, et il aurait été facile de le manquer :
**un seul des deux chemins vers le bordereau se lit dans `type_facture`.**
`validerFacture()` envoie à `NormaliserAchatBapaJob` toute facture d'un
fournisseur **sans NCC**, quel que soit son type.

Filtrer la section BAPA sur `type_facture = 'bapa'` aurait donc rangé les
achats auprès d'un vendeur non immatriculé — le cas le plus courant — sous
« Factures enregistrées », où les colonnes DGI annoncent « Aucune donnée ».
Elles sont pourtant normalisées. C'est exactement le mensonge que ce lot
retirait.

`Achat::estBapa()` portait déjà la règle pour une pièce chargée ; elle ne
servait plus qu'à interdire l'avoir, et se serait retrouvée sans emploi. Elle
gagne `scopeBordereaux()` et `scopeHorsBordereaux()`, qui disent la même chose
en SQL — parce que l'écran range en base, et qu'écrire la règle deux fois,
c'est la voir diverger. Une épreuve vérifie que les deux portées se partagent
**toutes** les pièces, sans recouvrement ni oubli.

**Un message repêché au passage.** L'écran retiré disait « Aucun fournisseur ne
porte ce NCC » sur une facture orpheline. La section ne le disait pas et
proposait un rapprochement qui ne menait nulle part. Il est revenu.

#### 31.5 ter Le barème du timbre n'existe plus qu'à un endroit

Trouvé en posant la monnaie rendue : **l'écran des achats n'affichait aucun
timbre**. Le pavé des totaux y annonçait donc un net inférieur à ce qu'on remet
vraiment au vendeur sur un bordereau réglé en espèces — et la monnaie rendue
était fausse d'autant, puisqu'elle se déduit de ce net.

L'écran de vente, lui, avait le barème **recopié à la main en JavaScript**. Deux
copies auraient été pires qu'une : le journal garde la trace de ce que coûte une
seconde écriture du barème — le timbre estimé à 1,5 %, taux qui ne figure dans
aucun texte, là où l'article 873 du CGI fixe un forfait par tranche.

`factures/partials/script-timbre.blade.php` remplace les deux : **il tire ses
valeurs de `TimbreQuittanceService::BAREME`**, périmètre gelé de la conformité
FNE. Le service n'est pas modifié ; il est lu. Le jour où la DGI publie un
nouveau barème, il change à un seul endroit et les deux écrans suivent. Une
épreuve compare l'un à l'autre, pour que la copie ne puisse pas renaître.

#### 31.5 quater Ce qu'on écarte doit pouvoir revenir

L'écran séparé des factures reçues portait un filtre par statut, et **lui seul
permettait de revenir sur un écartement**. Le retirer sans reprendre le filtre
aurait fait de l'écartement une suppression déguisée : la pièce reste en base, le
portail la redépose, et plus personne n'aurait pu la rappeler.

La section « Factures achat DGI » montre donc par défaut ce qui vit — à
rapprocher et rattachées — et `?statut=ecartees` rend ce qu'on a mis de côté,
avec le bouton **Remettre**. Le compteur de l'onglet exclut les écartées : les
compter ferait un nombre qui ne baisse jamais.

**Un message repêché au passage** : « Aucun fournisseur ne porte ce NCC ». La
section ne le disait pas et proposait un rapprochement qui ne menait nulle part.

#### 31.6 Les épreuves

| Fichier | Cas |
|---|---|
| `LeDocumentSortEnPdfTest` | 9 — le PDF rendu, la pièce jointe, `%PDF`, la certification absente puis présente, les montants enregistrés, la pièce d'autrui (404), le nom du fichier, et **l'injection d'en-tête par le numéro de pièce** |
| `LaMonnaieRendueTest` | 10 — le calcul, l'appoint, la somme insuffisante, l'absence de ligne, **la caisse qui n'encaisse pas ce qu'elle rend**, les deux écrans, les deux documents |
| `TroisNaturesDAchatTest` | 17 — les trois sections, la section inventée, **l'achat à un vendeur sans NCC rangé en bordereau**, « Aucune donnée », le bouton et le lot réservés au bordereau, les quatre routes d'avoir disparues, l'avoir conservé en base, l'écran retiré et ses gestes conservés, le message du vide, la nature en tête, le RNE retiré, le B2B conditionnel, les colonnes gelées intactes |

**Trois fichiers ont été repris plutôt que supprimés**, parce qu'ils portaient la
mémoire d'une décision et qu'ils portent maintenant la suivante :

- `AvoirDeBapaTest` fermait l'avoir d'un bordereau. La fermeture s'étant
  élargie à tous les avoirs fournisseurs, ses cas visaient des routes qui
  n'existent plus. Il garde ce qui porte désormais davantage : **le critère des
  deux chemins**, qui sert maintenant à ranger et non plus seulement à
  interdire ;
- `AvoirChoixDeLaPieceTest` perd son cas d'achat et garde ses cas de vente :
  l'avoir **client** reste, c'est le vendeur qui l'établit ;
- `EcranFacturesRecuesTest` suit la liste là où elle vit désormais. Ses gestes
  — rattacher, écarter, l'étanchéité entre entreprises — n'ont pas bougé.

Suite entière : **1 339 épreuves, 1 335 passantes, 4 sautées, 5 219
vérifications**. `php artisan verifier:variables` : aucune variable lue sans
avoir été écrite. `composer audit` : aucun avis de sécurité.


### Lot 32 — Le stock par la porte, et le couple qui arrive entier — **TERMINÉ le 25/09/2026**

#### 32.1 Deux écrans qui refusaient ce qu'ils avaient eux-mêmes proposé

**« Le champ reception est obligatoire », sans aucun champ à remplir.** Une
commande d'achat de **services** figurait dans la file des réceptions : sa
`quantite_receptionnee` reste à zéro pour toujours, puisque rien n'entre en
stock. La fiche n'offrait donc aucun champ — l'article n'étant pas stockable —
et le formulaire exigeait quand même `reception`.

Le filtre porte désormais sur l'article autant que sur la quantité, à la
réception **comme à la livraison** : le second avait le même défaut, qu'aucune
capture n'avait encore montré. Et la fiche le dit avant qu'on clique.

**Et une page 500 (Internal Server Error) sur toute vente de passage** :
`livraison_fiche.blade.php` lisait `$vente->client->nom` sans détour, alors que
`client_id` est nul sur une vente au comptoir.

#### 32.2 Le stock n'entre plus que par la porte

**C'était la vraie question du module.** Modifier un article réécrivait
`quantite_disponible` **directement** dans `stocks`, sans passer par
`StockService` :

- aucun `MouvementStock` n'était écrit — le journal ne montrait rien ;
- **le CUMP (Coût Unitaire Moyen Pondéré) n'était pas recalculé** ;
- la quantité montait ou descendait sans trace de qui l'avait fait, ni pourquoi.

C'est une correction d'inventaire déguisée, et l'inventaire a son écran — qui,
lui, écrit l'écart, le date et le signe. Le catalogue n'y touche plus ; le champ
est en lecture seule et renvoie à l'inventaire. Le seuil d'alerte reste, lui :
c'est un réglage, pas une quantité.

**La quantité de départ, elle, entre par la porte** : un motif
`stock_initial` est né, et le prix d'achat saisi devient le premier CUMP. Elle
était écrite directement elle aussi, si bien que la première sortie valorisait
la marchandise **à rien**.

#### 32.3 Un journal de vente ne porte pas de compte

Le compte de contrepartie ne concerne que la trésorerie : c'est le 521 de la
banque ou le 571 de la caisse. Un journal de ventes n'en a pas — sa contrepartie
est le tiers de la pièce, qui change à chaque écriture.

Le référentiel le dit depuis le lot 20 (`"compte": null`), mais les entreprises
créées **avant** gardaient le leur. Une migration l'efface ; rien ne le lisait.

**Et les journaux se modifient.** Le trousseau pose des intitulés génériques, et
une entreprise doit pouvoir les faire siens sans supprimer puis recréer — ce qui
détacherait ses écritures. Le code et le type, eux, ne changent pas : le code est
la clé sous laquelle les écritures sont rangées.

#### 32.4 « Libellés d'écriture » quitte le menu Comptabilité

Ce n'est pas un écran de comptabilité mais un réglage : on ne le consulte pas,
on le pose une fois. Il vit dans les paramètres de l'entreprise. Il était bien
propre à l'entreprise — vérifié.

#### 32.5 Le couple qui n'arrivait pas — le défaut le plus grave de la passerelle

Un fichier entier lui est consacré : `ETAT-LIAISON-ET-DEVERSEMENT-COMPTAFLOW.txt`,
écrit par lecture des **deux** dépôts. Ce qu'il établit :

| Chemin | État |
|---|---|
| **Le référentiel** (plan, journaux, tiers) | **bon** — il passe par le module d'import de Comptaflow, donc sa configuration, ses numérotations et ses règles s'appliquent |
| **Les écritures** | **défaillant** — il écrit en base sans passer par l'import, et crée les comptes manquants à la volée |

Et le défaut central : `EcritureComptable::created` déversait **ligne par
ligne**. Une facture de vente en produit quatre ou cinq, et chacune partait dans
son propre appel. Si le débit du client passait et que le crédit de la vente
était refusé — journal inconnu, exercice en désaccord (409, Conflict), coupure
réseau —, Comptaflow gardait **un débit sans son crédit**. Sa balance ne
balançait plus, et rien ne recollait les morceaux.

Pire : `created` se déclenche **avant** `cloturerEquilibre()` et avant la fin de
la transaction. Une transaction annulée ensuite laissait chez Comptaflow une
écriture que Selflow n'avait pas.

Corrigé : l'opération part **d'un bloc**, à sa clôture, en `afterCommit()`, et
seulement si elle est équilibrée. Côté Comptaflow, un refus partiel annule tout
(rollback) et répond 422 en disant combien de lignes n'ont pas pu être rangées.

**Et la reprise mutilait les écritures.** `selflow:sync-ecritures` bâtissait sa
propre charge utile, où manquaient `cle_selflow` — donc **aucune idempotence**,
un second passage pouvait dupliquer —, `compte_tiers` et l'exercice. Une écriture
partie par le chemin ordinaire arrivait complète ; la même, reprise, arrivait
amputée. Elle passe par le même travail que les autres.

**Le bouton « Lancer le déversement »** entre dans les paramètres de
l'entreprise : référentiel d'abord, opérations ensuite, avec la confirmation qui
avertit de vérifier la configuration de Comptaflow — la changer après coup ne
renumérote pas ce qui est déjà déposé.

#### 32.6 Les épreuves

`PasserelleComptaflowTest` est **repris** : ses cas écrivaient une ligne seule et
attendaient un départ immédiat. Ils écrivent maintenant une opération entière —
son débit, son crédit, sa clôture — et vérifient quatre choses de plus : que
l'opération part d'un bloc et se dit `atomique`, qu'une opération
**déséquilibrée** ne part pas, qu'une **ligne seule** ne déclenche rien, et que
les deux lignes d'une même pièce portent des clés d'idempotence distinctes.

Suite entière : **1 342 épreuves, 1 338 passantes, 4 sautées, 5 224
vérifications**. `php artisan verifier:variables` : aucune variable lue sans
avoir été écrite.


### Lot 33 — Le rapprochement sans geste, et le ménage des écrans — **TERMINÉ le 25/09/2026**

#### 33.1 Plus personne ne clique « Rattacher »

Le relevé rapportait les factures que les fournisseurs ont certifiées au NCC de
l'entreprise, et `rapprochementPropose()` cherchait déjà l'achat correspondant.
Mais il **proposait** : il fallait cliquer, facture par facture.

Le propriétaire l'a tranché : *« en réalité je veux aucune intervention
manuelle de l'utilisateur si possible »*. `RapprochementAutomatiqueService`
applique la proposition au lieu de l'afficher.

| Ce qu'on trouve | Ce qu'on fait |
|---|---|
| Un achat, même fournisseur, même date, **même TTC** | rattaché, sans un mot |
| Un achat, mais le TTC diffère | rattaché **et l'écart est écrit** — ce n'est pas une décision à prendre, c'est une anomalie à regarder |
| Aucun achat en face | on ne touche à rien |

**Le troisième cas ne crée pas l'achat**, et c'est une consigne explicite : faire
du portail la source ne vaut *« que dans le cas où on n'enregistre pas »*. Tant
qu'une entreprise saisit ses achats, en fabriquer un second depuis le relevé
ferait le doublon que le rapprochement cherche justement à éviter.

**Et le rapprochement joue dans les deux sens.** Le relevé arrive souvent avant
la saisie — le fournisseur certifie le jour même, le client enregistre le
lendemain — mais pas toujours : `Achat::booted()` rapproche aussi quand c'est
l'achat qui arrive en second. L'appel est synchrone et dans la même
transaction : l'achat qu'on vient d'écrire y est visible, et si la transaction
est annulée le rattachement l'est avec elle.

Ce qui reste intouchable : une facture **écartée** ne se rerange pas. C'est une
décision humaine, et elle prime.

#### 33.2 Deux droits que personne ne pouvait accorder

`historique_ventes` et `historique_achats` étaient **exigés par leurs routes** et
proposés par **aucune case** de l'écran des habilitations. Aucune entreprise ne
pouvait les accorder à son personnel : les deux adresses restaient fermées à
tous sauf à l'administrateur — alors que le superadmin, lui, les offrait depuis
son propre écran.

Une épreuve compare désormais `Habilitations::PAR_ROUTE` aux cases des deux
écrans : un droit exigé et non proposé fait échouer la suite.

#### 33.3 Le badge qui réclamait une configuration inexistante

« Config. fiscale non définie », en orange, sur une entreprise au régime **TEE**.
Or en CAS B — non-assujetti (TEE, TCE, RME) —, la TVA et la TSE sont grisées par
la réglementation elle-même, et le timbre est décidé par la DGI à la
normalisation. **Il ne reste aucun réglage à poser.** L'écran demandait
d'enregistrer un formulaire où tout était déjà décidé.

La catégorie se déduit du régime, qui est renseigné dans les paramètres : elle
est donc toujours connue. Ce qui peut manquer, c'est un *choix*, et il n'y en a
qu'en CAS A.

#### 33.4 Le ménage des écrans

- **« Factures reçues du portail » ne figure plus qu'une fois.** Elle était au
  menu Fiscalité & DGI *et* aux Achats, pour le même endroit. Sa place est avec
  les achats ;
- **« Gestion des stickers » quitte le menu** : les mêmes chiffres que
  « Gestion FNE ». *Réserve signalée au propriétaire* : la page porte aussi
  l'achat de stickers et son historique, que « Gestion FNE » n'a pas. Elle est
  retirée du menu, pas supprimée ;
- **« Pièces refusées » passe dans les paramètres**, avec son compteur : ce
  n'est pas un écran qu'on visite, c'est une alerte qu'on traite ;
- **le dessin de remplacement quitte le catalogue**, comme il avait quitté
  l'écran de caisse au lot 30. Le propriétaire l'a relevé : *« si c'est retiré
  là-bas, ici doit s'appliquer »* ;
- **le beignet des modes de paiement écrasait sa page.** Le `height` du canvas
  ne vaut rien sans `maintainAspectRatio: false` : Chart.js recalculait la
  hauteur sur la largeur du parent. Les quatre autres graphiques de l'écran
  l'avaient ; celui-là était le seul à l'oublier.

#### 33.5 Les images absentes en ligne — ce n'est pas un défaut

Constaté par le propriétaire : les photos d'articles s'affichent en local et pas
en ligne. Le code n'y est pour rien. `storage/app/public` est **ignoré par
git** : les photos déposées n'ont jamais été transférées, et `git pull` ne les
apportera pas. Elles se copient une fois, à la main, et `php artisan
storage:link` doit avoir été passé sur le serveur.

#### 33.6 Les épreuves

| Fichier | Cas |
|---|---|
| `RapprochementSansGesteTest` | 7 — les trois règles, l'écartée qui reste écartée, la rattachée qui ne change pas d'achat, l'achat saisi après le relevé, et l'étanchéité entre entreprises |
| `MenagesDesEcransTest` | 7 — l'entrée unique du portail, les stickers hors menu, les pièces refusées dans les paramètres, **tout droit exigé se propose**, les deux états du badge fiscal, et le catalogue sans dessin |

`IllustrationArticleTest` et `ParametresEntrepriseTest` sont **repris** : le
premier gardait la mémoire d'un dessin que le catalogue ne montre plus, le
second veille à l'équilibre des deux colonnes — et les deux cartes ajoutées
étaient tombées du même côté.

Suite entière : **1 356 épreuves, 1 352 passantes, 4 sautées, 5 255
vérifications**. `php artisan verifier:variables` : aucune variable lue sans
avoir été écrite.


### Lot 34 — Les habilitations disent enfin ce que l'entreprise possède — **TERMINÉ le 25/09/2026**

#### 34.1 L'analytique ne se fait pas chez Comptaflow — réponse à une question

Question posée par le propriétaire : *« je veux savoir si l'analytique se fait
dans Comptaflow lors du déversement »*.

**Non.** Selflow envoie bien `point_de_vente` avec chaque écriture, et le
commentaire du code le présente comme « un axe analytique et sa section ». Mais
`ExternalSyncController::deverserEcritures` **ne lit ce champ nulle part** : il
arrive et il tombe. Comptaflow possède pourtant `AxeAnalytique`,
`SectionAnalytique` et `VentilationAnalytique` — remplis par son écran de saisie
et par son import, jamais par le déversement.

Les ventilations par magasin n'existent donc pas côté Comptaflow. C'est à
traiter avec le passage des écritures par le module d'import, où la ventilation
se pose naturellement.

#### 34.2 Le catalogue des habilitations

Les cases étaient écrites en dur **deux fois** — dans l'écran de création et
dans la fiche —, et sans lien avec les modules du dossier. Trois conséquences :

- une entreprise se voyait proposer des droits sur des modules qu'elle n'a pas.
  Accorder « Ordres de production » à l'employé d'un commerce sans atelier ne
  lui ouvrait rien : la route refuse d'abord sur le module ;
- **la production, qui est un module à part entière, était rangée sous Ventes
  et sous Achats** — ses fiches techniques d'un côté, ses ordres de l'autre, et
  le module lui-même nulle part ;
- un droit ajouté d'un côté manquait de l'autre.

`Habilitations::CATALOGUE` porte la liste, une fois, groupée **par module**.
`pourLEntreprise()` la réduit à ce que le dossier possède, et les deux écrans
parcourent un partiel commun.

#### 34.3 Le menu de la production se contredisait avec ses propres routes

Trouvé en vérifiant le module : le menu gardait la production sur
`catalogue_produits` et `stock_articles`, **alors que ses routes exigent**
`production_recettes` et `production_ordres`.

Les deux ne pouvaient pas coïncider : un employé à qui l'on accordait la
production ne voyait pas l'entrée du menu, et celui qui la voyait se faisait
refuser à la porte. Le module était donc inutilisable par tout autre qu'un
administrateur — ce qui explique qu'il n'ait jamais été éprouvé.

Ses 16 épreuves passent ; le menu suit désormais ses routes, et une épreuve
compare les deux.

#### 34.4 Deux écrans retirés

**`ventes/historique` et `achats/historique`** : elles doublaient `/factures`
sans rien apporter, aucun écran ne les appelait, et leurs droits n'étaient
proposés nulle part — l'adresse restait donc fermée à tous sauf à
l'administrateur.

**L'écran des stickers**, à la demande du propriétaire. « Gestion FNE » porte le
solde, la provision et les alertes ; « Factures & Reçus émis/reçus » porte le
reste. L'achat par Mobile Money part avec lui — *« plus pris en compte »* : ce
n'était de toute façon pas Selflow qui vendait les vignettes, il n'en tenait
qu'un journal parallèle.

#### 34.5 Les images en production — la vraie cause, et ce n'est pas celle que j'avais dite

J'avais répondu que les photos n'étaient pas sur le serveur. **C'était à côté.**
Le propriétaire a précisé : la photo est déposée **depuis la production**, et
elle ne s'affiche pas là où la même s'affiche en local.

La cause est dans `config/filesystems.php` :

```php
'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
```

**Toutes** les images de l'application — photos d'articles, logos, vitrine —
passent par cette adresse, et donc par `APP_URL`. Une `APP_URL` restée sur
l'adresse de développement, ou en `http` quand le site est servi en `https`,
fait pointer **chaque image** vers une machine qui n'existe pas pour le
visiteur. La page se charge normalement : seules les images manquent, parce
qu'elles sont les seules à porter une adresse absolue.

`'/storage'` remplace la construction : le navigateur résout une adresse
relative sur l'hôte qu'il consulte, quel qu'il soit. Même chose pour
`Produit::photoReelle()`, qui passait par `asset()`.

**Corriger `APP_URL` sur le serveur reste nécessaire** — les courriels et les
adresses rendues par l'API mobile en dépendent — mais les images ne lui sont
plus suspendues.

Suite entière : **1 362 épreuves, 1 358 passantes, 4 sautées, 5 275
vérifications**. `php artisan verifier:variables` : aucune variable lue sans
avoir été écrite.


### Lot 35 — Les tableaux de bord additionnaient les avoirs — **TERMINÉ le 25/09/2026**

Demandé par le propriétaire : *« vérifie chaque tableau, chaque élément… les
alertes stock, les KPI »*. Aucun des défauts trouvés ne se voyait à l'œil.

#### 35.1 Cinq endroits, une seule faute

**Un avoir annule une facture : il se retranche du chiffre d'affaires.** Les
cartes du haut le faisaient depuis un lot précédent. Cinq autres calculs, sur le
même écran, faisaient encore l'inverse — ils additionnaient l'avoir et le
comptaient pour une vente de plus :

| Où | Ce que ça donnait |
|---|---|
| La courbe des 7 jours | annuler une facture faisait **monter** la courbe du jour |
| Le classement des vendeurs | celui qui annulait montait au classement |
| Le chiffre d'affaires par site | le site voyait son total gonfler |
| Le tableau des points de vente (jour) | même chose, et une vente de plus |
| *(les cartes, déjà corrigées)* | — |

Les cartes disaient donc une chose et la courbe juste en dessous le contraire,
sur le même écran. Sur l'épreuve écrite : 118 000 F de facture et 47 200 F
d'avoir donnaient **165 200 F** au lieu de 70 800 F.

#### 35.2 Un compteur qui plafonnait à huit

La liste des alertes stock est limitée à huit — c'est un tableau de bord, pas un
inventaire — mais le compteur lisait `count()` **sur cette liste tronquée**.
Trente articles en rupture s'annonçaient « 8 alertes stock », et le chiffre ne
montait jamais au-delà.

**Un indicateur qui plafonne est pire que pas d'indicateur : il rassure.** Le
compte se fait désormais sur la requête entière, et le tableau dit quand il ne
montre pas tout.

#### 35.3 La marge comparait du HT à du TTC

`margeBrute = ventes HT − achats TTC`. La TVA supportée à l'achat venait donc en
diminution de la marge, alors qu'elle est **récupérable** et n'est pas une
charge. Sur des achats à 18 %, la marge était sous-estimée de 18 % du montant
acheté : un commerce qui gagne de l'argent pouvait s'afficher à perte.

Les deux côtés se comptent maintenant hors taxes, et l'écran le dit —
« ventes HT − achats HT ».

#### 35.4 Les paramètres, rangés par sujet

Les raccourcis de la page étaient **une seule rangée de onze pastilles**, toutes
pareilles, et rien ne disait laquelle regardait quoi. Une liste de onze choses
indifférenciées ne se lit pas : elle se parcourt, ce qui est exactement ce
qu'elle devait éviter.

Elles sont rangées en quatre familles — l'entreprise, Fiscalité & DGI,
Comptabilité, Documents. **Et deux cartes ajoutées depuis n'y figuraient pas du
tout** : les libellés d'écriture et les pièces refusées. Une barre de raccourcis
incomplète est pire qu'aucune — on la croit exhaustive, et l'on conclut que le
réglage n'existe pas. Une épreuve compare désormais les ancres posées dans la
page aux raccourcis qui y mènent.

Le bloc « Votre configuration » passe en grille : ses trois lignes n'avaient pas
de largeur commune, et les pastilles ne s'alignaient pas.

#### 35.5 Les épreuves

`TableauxDeBordDisentLeVraiTest` — **6 cas** : le compteur qui ne plafonne plus,
la mention de troncature, l'absence de mention quand tout tient, le service hors
alertes, la marge hors taxes des deux côtés, et l'avoir qui fait baisser le
chiffre d'affaires.

`ParametresEntrepriseTest` gagne deux cas : tout ancre a son raccourci, et les
raccourcis sont rangés.

Suite entière : **1 370 épreuves, 1 366 passantes, 4 sautées, 5 303
vérifications**. `php artisan verifier:variables` : aucune variable lue sans
avoir été écrite.


### Lot 36 — Le registre FNE ne porte que ce que la DGI détient — **TERMINÉ le 25/09/2026**

Premier des trois chantiers arrêtés avec le propriétaire, dans l'ordre convenu.

#### 36.1 Un écran qui faisait deux métiers

« Factures & Reçus émis/reçus » listait **tout** — normalisé ou non — et
proposait un bouton « Normaliser » sur ce qui ne l'était pas. Il était à la fois
un registre fiscal et un poste de travail.

Les écrans des ventes et des achats font le second, avec leurs filtres et leurs
états. Celui-ci répond à une seule question : **qu'est-ce que la plateforme
détient à mon nom ?** Il ne porte donc plus que le certifié, et le bouton
« Normaliser » l'a quitté — normaliser est un geste, et sa place est là où l'on
travaille la pièce.

| Onglet | Ce qui s'y range désormais |
|---|---|
| Factures émises | les ventes **normalisées**, reçus compris |
| Avoirs clients | les avoirs **normalisés** |
| Factures reçues | **uniquement ce que le relèvement rapporte** |
| BAPA | nos bordereaux, **normalisés seulement** |
| Avoirs fournisseurs | les avoirs **normalisés**, sans bouton |

**« Reçus (comptant) » est parti.** Le reçu n'est plus une pièce distincte
depuis le lot 30 : c'est la facture mise en page pour le ticket. Un onglet pour
lui aurait montré la même pièce une seconde fois. Les colonnes « Reçu lié » et
« Fichier reçu » l'ont suivi.

**« Factures reçues » listait aussi les factures d'achat saisies dans Selflow**,
qui ne partent jamais à la DGI : elles s'y affichaient « non normalisées » pour
toujours, à côté de pièces que la plateforme détient. Deux natures dans une même
liste, dont une qui n'avait rien à y faire.

#### 36.1 bis Un trou creusé, et refermé aussitôt

En restreignant « Factures reçues » au seul relevé, j'ai fait disparaître du
registre les factures **rapprochées**.

Une facture reçue qu'on range sous un achat porte un `achat_id` et quitte la
liste des pièces non rattachées — c'est ce que le lot 33 fait tout seul, à
chaque relevé. Sans reprise des achats que le portail certifie, elle sortait
donc du registre **le jour où on la rangeait**, alors que la DGI la détient
toujours.

L'onglet reprend maintenant les deux : les pièces du portail non rattachées, et
les achats de Selflow que le portail certifie. Une épreuve le garde.

C'est la suite d'épreuves existante qui l'a trouvé, sur un cas écrit pour une
autre raison — exactement ce qu'on lui demande.

#### 36.2 Le PDF rendait un autre modèle que celui qu'on regardait

Constaté par le propriétaire : *« les modèles pris ne sont pas ceux
téléchargés »*. C'était exact — `DocumentPdfService` rendait **toujours le
premier**, quel que soit l'onglet actif.

Le numéro du modèle suit maintenant la pièce jusqu'au PDF, et le lien de
téléchargement se réécrit à chaque changement d'onglet. Les quatre ne diffèrent
pas de structure — ce serait quatre documents à vérifier au lieu d'un — mais de
teinte et de trait, ce qui est exactement ce que l'écran en montre. **Les
couleurs sont lues sur la même liste que l'écran** : deux listes pour un même
choix finiraient par diverger, et une épreuve les compare.

#### 36.3 « Erreur upload photo. » et rien d'autre

En production, déposer une photo répondait ce message, quelle que soit la
cause : fichier refusé, session expirée, répertoire non inscriptible. **Un
défaut qu'on ne peut pas nommer ne se corrige pas** — il se contourne, ou on
l'abandonne.

Le serveur attrape l'échec d'écriture et dit lequel ; l'écran répète ce que le
serveur a dit, au lieu de tout réduire à une phrase. Sur l'hébergement mutualisé,
la cause la plus probable est `storage/app/public/produits` non inscriptible.

#### 36.4 Une entrée de menu pour un onglet

« Factures reçues (portail FNE) » menait à la section « Factures achat DGI » de
l'écran des factures d'achat, que ses propres onglets atteignent en un clic. Une
entrée de menu pour un onglet d'une page déjà au menu, c'est la même page deux
fois. Elle est partie.

#### 36.5 Les épreuves

`RegistreFneNePorteQueLeCertifieTest` — **9 cas** : le certifié seul, les reçus
rangés avec les factures, l'onglet disparu, les avoirs séparés, les factures
reçues qui ne viennent que du relevé, les BAPA et avoirs normalisés seulement,
l'absence du bouton, et les colonnes retirées.

`LeDocumentSortEnPdfTest` gagne trois cas : le modèle suivi, le modèle inconnu
qui retombe sur le premier, et les couleurs comparées à celles de l'écran.

`RegistreFneNePorteQueLeCertifieTest` en porte un dixième : la facture
rapprochée qui reste au registre.

Suite entière : **1 383 épreuves, 1 379 passantes, 4 sautées, 5 346
vérifications**. `php artisan verifier:variables` : aucune variable lue sans
avoir été écrite.

---

### Lot 37 — La barre latérale se déplie — **TERMINÉ le 02/10/2026**

Premier lot du plan de correction du 2 octobre
(`PLAN-CORRECTION-SELFLOW.xlsx`, section 1). Le propriétaire a fixé l'ordre :
la navigation d'abord, la comptabilité ensuite.

#### 37.1 — Neuf sections affichées d'un bloc

« Au lieu d'afficher les sections avec leurs pages comme ça maintenant, ce sera
de les déplier au clic. » La barre faisait **trois écrans de haut** et on
cherchait un lien en faisant défiler.

| Décision | Raison |
|---|---|
| **Le groupement se fait à l'exécution, pas dans le gabarit** | Le menu est bâti d'une vingtaine de blocs conditionnels imbriqués. Y ouvrir une balise dans une condition pour la refermer dans une autre casserait au premier module retiré — et c'est précisément ce que le lot suivant va faire, en masquant la comptabilité |
| **Le script est posé juste après le menu, pas dans un `DOMContentLoaded`** | La barre est déjà lue par le navigateur à cet endroit. Replier après le premier affichage montrerait la liste entière, puis la ferait se refermer sous les yeux |
| **La classe `js-nav` est posée en dernier** | Toute la règle de repli en dépend. Un script interrompu en chemin rend donc le menu d'avant, entier, plutôt qu'un menu à moitié replié dont rien ne s'ouvrirait |
| **La section de l'écran courant s'ouvre quoi qu'en dise la mémoire** | Sans quoi on arrive sur une page sans voir d'où elle vient |
| **Une mémoire par rôle** (`selflow.menu.admin`, `.caissier`, `.superadmin`) | Les trois barres ne portent pas les mêmes sections. Une mémoire commune ferait qu'un superadministrateur repliant « Supervision » refermerait « Ventes » dans l'espace d'administration |
| **Les deux accès à `localStorage` sont enveloppés** | En navigation privée, ou données de site bloquées, l'accès lève. Le menu doit alors fonctionner sans mémoire, et non refuser de s'ouvrir |

**Trouvé en chemin :** un titre de section dont toutes les entrées sont
retirées par les habilitations restait affiché, seul, et ne menait à rien. Lu à
l'exécution, le cas se reconnaît tout seul — le titre se retire.

Le titre devenu commande porte `role="button"`, `tabindex="0"`,
`aria-expanded` et `aria-controls`, et s'actionne à l'Entrée comme à l'Espace.

#### 37.2 — « Résultat par site » passe aux Rapports

Comparer ce que rapporte chaque magasin est une question d'exploitation, pas de
tenue de livres. La condition « plus d'un site » est conservée : comparer un
magasin à lui-même n'apprend rien.

**Ce que l'énoncé ne disait pas, et qui comptait :** l'écran était gardé par
`comptabilite_globale`. Déplacer le lien sans déplacer l'habilitation aurait mis
dans la section Rapports un lien répondant **403 (Forbidden — accès interdit)**
à qui n'a que les rapports — et qui disparaîtrait au lot suivant, quand la
comptabilité se masque. La route est rangée sous `rapports_analyse`.

- `tests/Feature/BarreLateraleDepliableTest.php` — 13 épreuves, **11 tombent**
  sans le correctif

#### 37.3 — Trois épreuves étaient déjà rouges avant ce lot

Relevées en prenant la suite de référence, et venues des deux derniers commits
du 25/09 sur les images (`0ff7558`, `030ae34`). Corrigées ici, sans quoi la
règle « la suite passe avant chaque envoi » n'avait plus de sens.

**`admin.media` n'était classée nulle part.** Le contrôle des habilitations
refuse ce qui n'est pas classé, et une épreuve le vérifie. La route est déclarée
**ouverte** : elle sert les logos, les photos d'articles, les avatars et les
visuels de la vitrine, qui s'affichent sur presque tous les écrans, y compris
ceux d'un caissier qui ne tient ni le catalogue ni les paramètres. Exiger une
habilitation rendrait 403 sur chaque image de chaque page.

> **Réserve signalée au propriétaire.** Contrairement à
> `admin.produits.photo.voir`, ce point d'entrée **ne vérifie l'appartenance à
> aucune entreprise**. Le nom du fichier est tiré au hasard, ce qui le rend
> difficile à deviner — mais un nom difficile à deviner n'est pas un contrôle
> d'accès. À traiter.

**La fixture des deux épreuves de photo était devenue fausse.** Elle annonçait
« avec le lien de stockage » en posant un simple `mkdir` — c'est-à-dire
exactement le cas que le correctif du 25/09 rejette, puisqu'il est passé de
`file_exists()` à `is_link()`. Elle pose désormais un vrai lien.

#### 37.4 — Et ce que cette fixture a mis au jour

En lui faisant poser un vrai lien, le constat est tombé : **`is_link()` répond
`false` pour une jonction Windows**, celle que `php artisan storage:link` pose
sur un poste Windows. Le commentaire du correctif du 25/09 affirmait le
contraire.

Vérifié sur ce dépôt le 02/10/2026 : `public/storage` **est** une jonction,
`readlink()` la résout, et `is_link()` rendait pourtant `false`. Conséquence :
**toutes les images de toutes les pages passaient par PHP** au lieu d'être
servies en fichier statique. Trente cartes sur un écran de caisse faisaient
trente démarrages de Laravel — à verser au dossier « l'application est lente »
(section 12 du plan).

`FichierPublic::lienPose()` retient désormais `is_link()` **ou** un
`readlink()` qui aboutit. Un dossier physique ne passe toujours pas : c'est la
distinction que le correctif du 25/09 cherchait, et le mutualisé qui répondait
403 continue d'être traité comme avant.

---

### Lot 38 — Les images servies appartiennent à quelqu'un — **TERMINÉ le 02/10/2026**

Réserve signalée au lot 37, corrigée sur demande du propriétaire le même jour.
Chantiers 14.2 et 14.4 du plan.

#### 38.1 — `admin.media` ne regardait pas à qui le fichier appartient

La route sert les logos, les photos d'articles, les avatars et les visuels de
la vitrine quand `public/storage` n'est pas utilisable. Elle servait **tout
fichier de ses quatre dossiers à tout utilisateur connecté** — contrairement à
`admin.produits.photo.voir`, juste à côté, qui vérifie l'entreprise.

**Simulation d'attaque.** Le nom du fichier est tiré au hasard : il ne
s'énumère pas. Mais un nom difficile à deviner n'est pas un contrôle d'accès.
Il suffit qu'une adresse ait été partagée dans un message, recopiée dans un
journal de serveur, ou lue dans l'historique d'un navigateur partagé — et le
fichier d'une autre entreprise se sert, indéfiniment.

`FichierPublic::lisiblePar()` compare le chemin à la colonne qui le porte :

| Dossier | Ce qui le réclame |
|---|---|
| `produits/` | `produits.photo`, pour l'entreprise de l'utilisateur |
| `logos/` | `entreprises.logo_path` ou `logo_fne_path` — le second vit dans une colonne à part, l'oublier aurait fait disparaître le visuel de certification des documents imprimés |
| `avatars/` | `utilisateurs.avatar_path`, **à l'échelle de l'entreprise et non de la personne** : les portraits des collègues s'affichent sur l'écran du personnel |
| `vitrine/` | personne — voir 38.2 |

**Un fichier que plus aucune ligne ne réclame n'est à personne** et ne se sert
pas : un dépôt abandonné ou une ligne supprimée laisse le fichier sur le
disque, et il cesse d'être atteignable.

Le refus est un **404 (Not Found — introuvable)**, non un **403 (Forbidden —
accès interdit)** : répondre « interdit » confirmerait que le fichier existe, et
rendrait les noms énumérables un par un — l'oracle de volume déjà fermé au
lot 8.

Le superadministrateur passe : les écrans de supervision montrent les
entreprises, logo compris.

#### 38.2 — Et la vitrine s'affichait sans ses images

Mis au jour en posant la règle : il a fallu décider de qui est propriétaire des
fichiers de la vitrine. Personne — c'est le superadministrateur qui les dépose,
et elles s'adressent à qui n'a pas de compte.

Or elles passaient par `admin.media`, **qui vit derrière `auth` et
`role:admin`**. Sur l'hébergement mutualisé — le seul où cette route sert,
puisque c'est là que `public/storage` n'est pas utilisable — **la page de
présentation s'affichait sans aucune de ses images pour un visiteur anonyme.**
C'est-à-dire pour exactement le public auquel elle s'adresse.

Elles ont leur propre porte, `/presentation/media/…`, publique. **Le dossier y
est imposé par le contrôleur et non lu dans l'adresse** : une route publique qui
accepterait un nom de dossier laisserait demander `logos/…` ou `avatars/…` sans
même être connecté.

- `tests/Feature/MediaAppartenanceTest.php` — 14 épreuves, **8 tombent** sans le
  correctif

---

### Lot 39 — La comptabilité cesse d'être offerte à tout le monde — **TERMINÉ le 02/10/2026**

Section 2 du plan de correction. Décision du propriétaire : « Selflow c'est
vente, achat, facturation, stock — maintenant la comptabilité intervient pour
ceux qui le veulent. » Ceux-là ont Comptaflow, qui tient les livres ; garder
toute la comptabilité dans Selflow ôtait l'envie d'y aller.

#### 39.0 — Ce qui a été tranché avant de coder : API, et non base directe

La question du propriétaire : passer les écritures en Comptaflow par API, en
écrivant dans sa base, ou en masquant simplement les pages ?

**Retenu : l'API, plus le masquage. Écarté : l'écriture directe en base.**

| Pourquoi pas la base | |
|---|---|
| La logique de Comptaflow vit dans son **code PHP**, pas dans ses contraintes SQL | Exercices, périodes closes, séquences de numérotation, lettrage, contrôles de journal. Y écrire directement contourne exactement ce qu'on veut lui laisser décider — « Comptaflow suit sa logique » |
| Selflow détiendrait le mot de passe de la base comptable de **tous** les clients | Bien pire qu'une clé d'API bornée à un dossier |
| Aucune transaction n'est atomique entre deux bases | |
| Une migration d'un côté casse l'autre **en silence** | |

#### 39.1 — Deux réglages, et un seul suffit

Les confondre en une seule colonne aurait fait qu'une entreprise décochant son
réglage annulerait ce que le superadministrateur lui a accordé — ou l'inverse,
qu'elle s'accorderait elle-même ce qui ne lui revient pas.

| Colonne | Qui la pose | Ce qu'elle dit |
|---|---|---|
| `comptabilite_activee` | L'entreprise, dans ses paramètres | « Je veux voir mes écrans comptables » |
| `attributions` | Le superadministrateur, écran Attributions | « Cette entreprise y a droit, quel que soit son statut » |

`attributions` **n'est pas assignable en masse** — même discipline que la clé
de liaison Comptaflow au lot 15, où une entreprise qui postait la clé d'une
autre déversait ses écritures dans ses livres. Une épreuve le vérifie en
postant le champ au formulaire des paramètres.

**Le défaut est FAUX, y compris pour les entreprises existantes.** C'est le
point à connaître avant de déployer : une entreprise qui consultait hier son
grand livre ne le verra plus. Rien n'est supprimé, et l'écran revient entier
d'une case à cocher. L'inverse — ouvrir par défaut ce qui existe — aurait
laissé le masquage sans effet sur la seule population qui compte aujourd'hui,
celle déjà en service.

#### 39.2 — Masquer le menu ne ferme rien

Un lien masqué reste une adresse qu'on peut taper, ou qui dort dans un signet.
Le menu dit ce qu'on propose ; `VerifierComptabiliteOuverte` dit ce qu'on
autorise.

**Il répond 404 (Not Found — introuvable), et non 403 (Forbidden — accès
interdit).** `modules:comptabilite`, juste à côté, répond 403 avec « le module
n'est pas activé » — juste pour un module qu'on a fermé soi-même et qu'on peut
rouvrir. Ici l'entreprise n'a rien fermé : elle n'a jamais eu ces écrans. Lui
dire « interdit » la ferait chercher un droit manquant, fouiller ses
habilitations, appeler le support. C'est la distinction du lot 8 : un refus
d'appartenance rend 404, un refus d'habilitation rend 403.

| Se masquent | Restent |
|---|---|
| Opération & écriture globale, Créances & règlements, Plan Comptable, Codes Journaux, Balance de contrôle, Grand livre, Lettrage, Libellés d'écriture | Encaissements, Décaissements, Solde & journal — **ce sont des écrans de caisse**, et une entreprise encaisse sans tenir de livres |

**Deux écrans restent délibérément hors du garde-fou :**

- **Résultat par site** — c'est un rapport d'exploitation, passé au menu
  Rapports au lot 37. Quel magasin gagne de l'argent n'est pas une question de
  tenue de livres ;
- **la liaison Comptaflow** et la numérotation des tiers, dans les paramètres :
  c'est par elles que les écritures partent, et elles servent précisément
  **quand** la comptabilité locale est masquée.

**Trouvé en chemin :** le titre de la section s'appelait encore
« Comptabilité » alors qu'il ne portait plus que des écrans de caisse. Il
devient « Trésorerie » — promettre des livres qu'on ne tient pas est le défaut
que ce chantier corrige.

#### 39.3 — Les écritures tournent quand même

Rien dans le masquage ne touche à leur production. Vente, achat, avoir,
règlement : chaque événement produit son écriture et la range, comptabilité
ouverte ou non. C'est ce qui permet d'ouvrir la comptabilité six mois plus tard
et d'avoir les livres complets — et c'est ce que Comptaflow reçoit. Une épreuve
relit le middleware pour vérifier qu'il ne connaît ni les écritures ni le
service qui les pose.

#### 39.4 — L'écran Attributions

Une attribution ouvre des écrans qui ne sont pas compris dans l'offre de base :
**qui l'a accordée, à qui, et quand** part au journal d'application. Sans
trace, un écran ouvert « on ne sait plus par qui » ne se referme jamais, de
peur de casser quelque chose.

La liste des attributions est **fermée** (`Entreprise::ATTRIBUTIONS`) : sans
cela, n'importe quelle chaîne entrerait en base et ouvrirait quelque chose
qu'on ne saurait plus nommer. Les routes sont rangées sous
`gestion_entreprises` — c'est la même main que la gestion des dossiers.

- `tests/Feature/ComptabiliteFacultativeTest.php` — 17 épreuves, **13 tombent**
  sans le correctif

---

### Lot 40 — Les moyens de paiement, et quatre classes jamais importées — **TERMINÉ le 05/10/2026**

Quatre remarques du propriétaire, et ce que la troisième a mis au jour.

#### 40.1 — Les sections dépliées paraissaient d'une autre famille

« Les sections doivent être pareilles que les autres, même taille et même
style. » Les titres étaient **éclaircis à l'ouverture** : à l'œil, on lisait
deux sortes de sections là où il n'y en a qu'une. Taille, graisse et couleur
sont désormais identiques partout. **Seul le chevron dit l'état** — et il passe
en ambre quand une section repliée porte l'écran courant.

#### 40.2 — Le lot 39 avait fermé le seul écran où déclarer sa banque

La question du propriétaire — « où se trouve la page de création du moyen de
paiement ? » — n'avait pas de réponse : **il n'y en avait pas**.

En masquant les Codes Journaux aux entreprises sans comptabilité, le lot 39
leur avait retiré le seul endroit où déclarer une banque ou un compte de
monnaie électronique. Elles pouvaient encaisser ; plus en ajouter un moyen.
C'est une régression que le lot 39 a introduite, et le chantier 4 du plan la
referme.

| Décision | Raison |
|---|---|
| **Une seule table, deux lectures** | Un moyen de paiement et un journal de trésorerie sont la même ligne vue de deux côtés : l'un montre Type, Intitulé et Code, l'autre y ajoute le compte. Deux tables à tenir d'accord divergent, et la comptabilité se réveillerait avec des encaissements rattachés à aucun journal |
| **Les deux entrées ne coexistent jamais au menu** | Comptabilité ouverte, ce sont les Codes Journaux ; fermée, les Moyens de paiement. Deux entrées pour une même liste invitent à les comparer, et elles ne peuvent que concorder |
| **Aucun compte demandé, mais un compte posé** | 521000 pour une banque, 571000 pour une caisse. Le laisser vide ferait un journal de trésorerie **sans contrepartie** : le jour où l'entreprise ouvrirait sa comptabilité, elle trouverait ses encaissements en l'air |
| **La caisse ne se supprime pas** | Tout encaissement en espèces s'y range, et les règlements déjà passés la portent |
| **Seuls Banque et Caisse** | On ne règle pas une facture « au journal des ventes » |
| **Le code ne se change plus après coup** | Il est la clé sous laquelle les règlements déjà passés sont rangés |

#### 40.3 — Encaissements et décaissements rejoignent le masquage

« Retire les encaissements et décaissements, ils doivent être masqués comme la
comptabilité, mets-les ensemble. » Ce sont des écrans de **règlement rattachés
aux livres**, et non la caisse du quotidien — celle-ci passe par la vente et son
mode de paiement. Révision du chantier 2.3, qui les laissait ouverts.

**« Solde & journal » reste ouvert à tous :** lire ce qu'on a en caisse ne
demande pas de tenir de livres.

#### 40.4 — Quatre classes employées sans jamais être importées

Signalé console à l'appui :

```
POST /admin/stock/livraisons/{uuid}/valider
Class "App\Modules\Admin\Controleurs\VenteDetail" not found   — 500
```

`VenteDetail::findOrFail()` était appelé dans `validerLivraison()` sans que la
classe soit importée. PHP la cherchait dans l'espace de noms du contrôleur.

**Ce défaut ne se voit pas à l'affichage.** La page s'ouvre, le formulaire se
remplit, le stock s'affiche : c'est le bouton qui casse, et seulement lui.
Aucune épreuve d'écran ne l'aurait pris.

**Trois autres trouvés en cherchant :**

| Où | Quoi | Ce qui tombait |
|---|---|---|
| `StockControleur` | `AchatDetail` | La validation d'une **réception** — même écran, autre moitié, exactement la leçon du lot 20 |
| `B2bControleur` | `PointDeVente`, trois fois | Le parcours B2B dès la première négociation |
| `TransfertStock` | `Utilisateur`, deux relations | **Plus sournois** : `::class` ne déclenche aucun chargement, il fabrique seulement une chaîne. Les relations pointaient en silence sur `App\Modules\Admin\Modeles\Utilisateur`, qui n'existe pas — jusqu'à ce qu'on lise le demandeur ou l'approbateur d'un transfert |

`ClassesImporteesTest` parcourt désormais tout `app/`. **Au tokeniseur PHP, et
non à l'expression régulière** : ce dépôt commente beaucoup, et ses commentaires
citent des classes — « voir `Produit::CODES_TVA` » — qu'une expression
régulière prend pour du code. La première version rendait vingt-huit faux
positifs. L'épreuve tient aussi compte de l'espace de noms du fichier : un nom
qui y vit n'a pas besoin d'import.

#### 40.5 — Les trois écrans de stock, relus

Vérifiés à la demande du propriétaire — Articles & stock, Mouvements,
Inventaire physique. **Rien d'anormal au cloisonnement :** les trois bornent
leurs requêtes à l'entreprise *avant* d'appliquer le filtre de site. Un
identifiant de site d'une autre entreprise passé à la main ne rend rien et ne
fuit rien. Les compteurs de réceptions, livraisons et transferts en attente sont
bornés de la même façon. Les seuls défauts de ce périmètre sont les imports
manquants du 40.4.

- `tests/Feature/ClassesImporteesTest.php` — 1 épreuve qui relit tout `app/`
- `tests/Feature/ComptabiliteFacultativeTest.php` — 4 épreuves ajoutées (21 au total)

---

### Lot 41 — Les polices et les icônes servies par l'application — **TERMINÉ le 06/10/2026**

Point de départ : « l'application est très très lente, une simple page peut
mettre une trentaine de secondes ». Premier constat, avant toute mesure côté
serveur : **toutes les pages attendaient trois CDN** — Inter chez Google Fonts,
Font Awesome chez cdnjs, Tabler (en `@latest`) et Chart.js chez jsdelivr —
chargés en feuilles bloquantes. Tant qu'ils ne répondent pas, la page reste
blanche ; une liaison lente suffit à faire attendre chaque écran.

**Et la cause du chantier 9.1 était là :** la politique de sécurité (CSP)
autorisait `fonts.gstatic.com` et `cdnjs` dans `font-src`, **pas jsdelivr**. La
police Tabler des pages d'entrée était refusée par notre propre en-tête — d'où
les carrés vides de l'inscription.

| Décision | Raison |
|---|---|
| Tout dans `public/vendor` (Font Awesome 6.5.0, Inter 5.1.0 latin, Chart.js 4.4.0), CSP refermée sur `'self'` | Plus aucune page n'attend un tiers ; les versions sont figées |
| **Tabler remplacé par Font Awesome** | 820 Ko de police pour 27 icônes, et ses classes ne s'affichaient pas dans les paramètres, où seule Font Awesome était chargée (`partiels/compte-fne`) |

- `tests/Feature/RessourcesServiesParLApplicationTest.php` — 4 épreuves, **3 tombent** sans le correctif

---

### Lot 42 — La facture reçue de la DGI passe en écriture — **TERMINÉ le 06/10/2026**

**La règle du 05/10 est renversée par le propriétaire le 06/10 :** « une facture
achat reçue de la DGI doit passer en écritures comptables avec les numéros de
compte paramétrés — ce sera la priorité, cela concerne les factures
fournisseur ». Les achats saisis à la main sont surtout les charges qu'on ne
normalise pas. Trois règles :

1. les achats récupérés du portail passent en écriture, comme les ventes ;
2. les BAPA passent en écriture — attention à ne pas les passer deux fois si le
   relevé va les chercher ;
3. les achats saisis passent en écriture — l'écran prévient qu'une facture
   fournisseur normalisée ne se saisit pas.

`EcritureFactureRecueService` :

| Ligne | Compte |
|---|---|
| Charges | compte d'achat de l'article reconnu (référence ou désignation), sinon la configuration globale, sinon `601000` — la chaîne d'`ImputationService` |
| TVA déductible | ventilée comme les achats saisis (4452 / 4453 / 4454 / 4451) |
| Droit de timbre | `646200` Droits de timbre |
| Autres taxes | `648000` Autres impôts et taxes — **et non 647, qui porte les amendes** (relevé dans le plan OHADA du dépôt) |
| Fournisseur | `401000` au crédit du **net à payer**, avec son numéro de tiers ; la fiche est créée d'après le NCC, le nom et le RCCM certifiés si elle manque |

La charge est le reste — net à payer moins TVA, timbre et taxes : l'opération
tombe juste par construction. Un avoir reçu inverse les sens ; une proforma ne
passe pas.

**Une seule écriture par pièce.** `portail_fne_factures_recues.operation_id`
dit qu'elle est passée : le relevé horaire ne la repasse pas. Rattachée à un
achat — c'est alors l'achat qui porte —, écartée, ou reconnue comme **notre
propre BAPA** (émetteur à notre NCC, ou référence égale au `numero_fne` d'un de
nos achats), elle est **contre-passée** plutôt qu'effacée : elle a pu partir
chez Comptaflow, et supprimer ici ne supprimerait pas là-bas.

**Trouvé en chemin :** chaque relevé remettait « à rapprocher » une facture
écartée — elle revenait dans la liste, et serait désormais repassée en écriture
contre la décision de l'utilisateur. Le statut ne se pose plus qu'à l'arrivée.

Commande de rattrapage, sans danger à relancer :
`php artisan selflow:ecritures-factures-recues`.

- `tests/Feature/FactureRecuePasseEnEcritureTest.php` — 12 épreuves

---

### Lot 43 — La lenteur mesurée, et l'écran de stock qui écrivait — **TERMINÉ le 06/10/2026**

Mesuré sur une copie du projet, **MariaDB** et le jeu de démonstration
(10 000 articles), chaque écran GET de l'administration, requêtes comptées :

| Écran | Avant | Après |
|---|---|---|
| Articles & stock | **51 517 ms, 66 146 requêtes** | ~2 700 ms, 28 requêtes |
| Nouvelle vente (caisse) | **13 949 ms, 20 020 requêtes** | ~3 600 ms, ~30 requêtes |
| Création d'un point de vente | **11 449 ms, 17 103 requêtes** | 361 ms, 20 requêtes |

Sur un hébergement où chaque requête SQL coûte 1 à 2 ms, 20 000 requêtes font
la « trentaine de secondes » du propriétaire. Le reste des écrans est sous
1,3 s.

**L'écran de stock ÉCRIVAIT en base.** `setAttribute('stock_actuel', …)` —
posé pour l'affichage — passait par un **mutateur** qui faisait
`Stock::updateOrCreate` sur le site actif. En vue « Tous les sites », la somme
des sites s'écrivait dans la fiche du site actif, **à chaque affichage, sans
mouvement au journal**. Les mutateurs ne posent plus qu'une valeur d'affichage.
Voir le lot 52 pour retrouver les fiches faussées.

| Correctif | Effet |
|---|---|
| `Model::automaticallyEagerLoadRelationships()` | une relation lue sur un modèle d'une collection se charge pour toute la collection |
| `Produit::prechargerEngagements()` | commandé / à réceptionner / prévisionnel : deux requêtes pour le tableau, au lieu de quatre par article |
| fiches de stock indexées par site | la carte de caisse lisait six fois le stock en refiltrant la collection |
| `PointDeVente::initialiserLesFichesDeStock()` par paquets | chantier 9.3 |
| `portail-fne:importer` à l'ouverture des points de vente : au plus une fois par minute | il relisait et hachait **tout** le dossier d'import, toutes entreprises confondues, à chaque ouverture ; l'interrogation pendant un relevé reste immédiate (une épreuve l'exige) |

- `tests/Feature/LenteurDesEcransTest.php` — 4 épreuves, **4 tombent** sans le correctif

---

### Lot 44 — Le déversement porte l'opération entière — **TERMINÉ le 06/10/2026**

Le diagnostic de la passation du 05/10 était à moitié juste. **Chaque ligne
Selflow porte déjà un seul mouvement** (l'un des deux comptes est nul). Le
défaut était **chez Comptaflow** : `ExternalSyncController::deverserEcritures`
rangeait `cle_selflow` — l'identité d'**une ligne** — dans `n_saisie`. Chaque
ligne devenait sa propre pièce, aucune équilibrée.

| Côté | Correctif |
|---|---|
| Selflow | chaque ligne porte `operation_selflow` = `SELFLOW-{entreprise}-OP{n° de saisie}` ; l'équilibre se recompte au départ (7.3) |
| Comptaflow (guysergekouassi/COMPTAFLOW, branche `claude/exciting-keller-9d5tdz`) | colonne `operation_selflow` (migration additive) ; toutes les lignes d'une opération reçoivent **un** `n_saisie`, attribué par `NumerotationSaisie::global` — la convention du dossier |
| Rejeu (7.4) | rejouer le déversement ne changerait rien (chaque ligne est reconnue à sa clé) : `selflow:regrouper-comptaflow` envoie la liste des clés par opération à `POST /api/external/ecritures/regrouper`, qui donne un numéro commun — seulement si l'opération est complète et équilibrée ; idempotent ; borné au dossier de la clé |

Suite Comptaflow : **19 épreuves rouges avant ce lot**, identiques après. Une
vingtième tombait avec l'index ajouté — l'épreuve de recopie au 28 février
prenait sa ligne sans ordre — et a été rendue explicite.

- Selflow : 3 épreuves dans `PasserelleComptaflowTest`, **3 tombent** sans le correctif
- Comptaflow : 5 épreuves dans `LiaisonCleParEntrepriseTest`, **5 tombent** sans le correctif

---

### Lot 45 — Un avoir ne dépasse plus la facture — **TERMINÉ le 06/10/2026**

Le plafond ne tenait qu'**en quantité** : le prix unitaire de la modale restait
libre, et une ligne ajoutée n'avait aucun plafond. Le TTC de l'avoir est
confronté au reste à avoirer, au serveur, dans la transaction
(`App\Exceptions\AvoirExcessif` l'annule entière). L'avoir total est refusé sur
une facture déjà entamée. `Vente::avoirables()` remplace les deux copies de la
requête (liste et recherche) : une facture entièrement avoirée en sort, une
facture entamée annonce « reste X F sur Y F ».

**Trouvé :** SQLite compare un nombre à un paramètre lié comme **texte**
(`7080 > '1'` est faux) ; la requête écrit `(? + 0)`.

**8.4 reste à trancher** : l'avoir de BAPA est interdit parce que la DGI ne le
normalise pas, et le rétablir toucherait `FneService` (gelé).

- `tests/Feature/AvoirPlafonneTest.php` — 5 épreuves, **5 tombent** sans le correctif

---

### Lot 46 — Comptabilité éteinte, aucun compte à l'écran — **TERMINÉ le 06/10/2026**

Section 3 du plan, et les tiers du chantier 5.2. `ImputationService::compteDeTiers()`
pose 411000 / 401000 et ignore un compte posté quand la comptabilité est
éteinte. Les comptes de vente/achat disparaissent du catalogue ; un article neuf
prend le compte de sa famille, sinon le défaut ; un article existant garde les
siens. Le parcours ne montre plus de numéro de compte ; un module déjà ouvert se
montre « déjà ouvert ».

**Incident de session, rattrapé avant commit :** une vérification au retrait
sauvegardait par nom de base, et `clients/index`, `fournisseurs/index` et
`produits/index` s'appellent tous `index.blade.php`. Restaurés depuis la
révision et réappliqués ; contrôle des fins de ligne et du BOM sur tous les
fichiers touchés.

- `tests/Feature/ComptabiliteEteinteEcransTest.php` — 5 épreuves, **4 tombent** sans le correctif

---

### Lot 47 — Écrans d'entrée et compte FNE dans les paramètres — **TERMINÉ le 06/10/2026**

9.2 un œil sur les deux mots de passe, liés. 10.1 la carte FNE en tête. 10.2
seules les informations manquantes. 10.3 NCC et mot de passe de l'espace FNE
seulement s'ils ne sont pas connus, enregistrés par `AccesFneService`. 10.5 le
logo FNE posé par le système. 10.4 : relevé fait, **rien retiré** (voir le
plan). Une épreuve existante fixait l'ancienne place de la carte ; elle garde
la nouvelle.

- `tests/Feature/ParametresCompteFneTest.php` — 3 épreuves, **3 tombent** ; `EcransDEntreeTest` — 2

---

### Lot 48 — Les modèles d'import ne promettent plus que ce qui se saisit — **TERMINÉ le 06/10/2026**

Clients/fournisseurs : ni compte collectif ni numéro de tiers. Articles : plus
aucun des quatre comptes. L'import suit les mêmes règles que l'écran. Trois
épreuves du lot 6.6 fixaient l'ancienne règle ; elles gardent la nouvelle.

- `tests/Feature/ModelesImportRefletentLesFormulairesTest.php`

---

### Lot 49 — La configuration globale des comptes — **TERMINÉ le 06/10/2026**

L'ordre (5.2), écrit une fois dans `ImputationService` :

| Rang | Source |
|---|---|
| 1 | l'exception de l'article — un compte propre qui diffère **du défaut et de sa famille** |
| 2 | la configuration globale — type, puis catégorie, puis générale (`configurations_comptes`) |
| 3 | le compte de l'article, sinon de sa famille |
| 4 | 701000 / 601000 |

**Sans configuration, le résultat est exactement celui d'avant.** La reprise de
l'existant (6.5) découle de la règle, appliquée à chaque lecture — comparer à la
famille en plus du défaut évite qu'un service sur 706000 passe pour une
exception. Page « Configuration des comptes » (comptabilité ouverte), section
des variations de stock corrigeable, fiche produit « hérite de… » avec la case
qui ouvre deux champs ; décochée, l'article reprend l'hérité.

- `tests/Feature/ConfigurationGlobaleDesComptesTest.php` — 8 épreuves

---

### Lot 50 — La visite désigne ce qu'on voit, et la caisse ne charge plus toutes ses photos — **TERMINÉ le 06/10/2026**

9.4 : la cible était là, mais dans une section repliée (lot 37). La visite
ouvre la section qui la porte. **Vérifié au navigateur** (Chromium) sur la copie
de mesure.

12.4 : au navigateur, la caisse finissait de charger en **19,6 s** — chaque
carte demandait sa photo d'un coup ; sur le mutualisé, autant de démarrages de
PHP. `content-visibility: auto` sur les cartes : **4,2 s, 15 photos**.

---

### Lot 51 — Les index des filtres courants — **TERMINÉ le 06/10/2026**

`ecritures_comptables (entreprise_id, comptaflow_sync_status)`,
`ventes (point_de_vente_id, etape)`. `achats.numero_fne` en manque aussi et
reste sans : périmètre FNE gelé.

---

### Lot 52 — Retrouver les fiches de stock que l'ancien écran a faussées — **TERMINÉ le 06/10/2026**

`php artisan selflow:verifier-stocks` confronte chaque fiche au `stock_apres` de
son dernier mouvement, **en lecture seule** : la correction passe par
l'inventaire physique. Sur la base de mesure, il a retrouvé les 46 fiches que
l'ancien code y avait gonflées. **À lancer en production après déploiement.**

- `tests/Feature/VerifierFichesDeStockTest.php`

---

### Lot 53 — Le transport d'une livraison — **TERMINÉ le 07/10/2026**

Chantier 15.3. **Tranché par le propriétaire le 07/10/2026 : tout est
obligatoire, et le bon imprimé le porte.**

#### 53.1 — Deux temps, parce que deux informations n'existent qu'après coup

| Au départ (création du bon) | À l'arrivée (« marquer livré ») |
|---|---|
| adresse de livraison, livreur (personnel ou prestataire), véhicule / immatriculation, heure de départ | heure d'arrivée, nom du réceptionnaire, **sa signature**, observations |

`TransportLivraisonService` porte les deux jeux de règles, et les deux chemins
qui expédient y passent : le bon de livraison des ventes et la file
« Livraisons » du stock. Une règle écrite deux fois finit par dire deux
choses.

- Un livreur du personnel est **choisi** dans l'entreprise, jamais saisi ; un
  identifiant d'une autre entreprise posté à la main est refusé. Son nom est
  **figé** sur le bon : un collaborateur renommé ne change pas un document
  déjà remis.
- La signature se trace au doigt ou à la souris ; elle part en PNG, et seul
  un `data:image/png;base64` est accepté — une chaîne arbitraire n'entre pas
  dans une page imprimée.
- L'arrivée ne peut pas précéder le départ. Les observations sont exigées :
  « RAS » quand il n'y a rien à signaler.

#### 53.2 — La file du stock n'établissait aucun bon

**TROUVÉ :** « Livraisons » sortait la marchandise du stock sans créer de bon
de livraison — rien à remettre au client, rien à faire signer. Elle établit
désormais son bon (numéro, lignes réellement expédiées, transport), à
confirmer à l'arrivée comme l'autre.

**Et ses quantités étaient des entiers :** `bon_livraison_details` tenait
`qte_commandee` et `qte_livree` en `integer`, alors que la file livre au
gramme près — 12,5 sacs seraient devenus 12. Une nouvelle migration les passe
en `decimal(15,3)`, la précision des stocks (l'ancienne n'est pas retouchée).

#### 53.3 — Le bon imprimé

Les quatre modèles du document (`factures/vente.blade.php`, mode bon de
livraison seulement) portent un bloc « Transport » ; ce qui n'est pas encore
connu s'imprime en pointillés, à remplir à la main. **Le bloc de
certification FNE n'est pas touché** : le transport ne s'affiche jamais sur
une facture.

- `tests/Feature/TransportLivraisonTest.php` — 9 épreuves, **toutes tombent** sans le correctif

---

### Lot 54 — L'avoir de BAPA : aucun — **TRANCHÉ ET RETIRÉ le 07/10/2026**

Chantier 8.4. Un avoir **interne, non certifié** avait été établi (révision
`0b4b976`) sur une réponse tronquée. **Le propriétaire l'a refusé le même
jour : « pas d'avoir interne, pas d'avoir tout court ».** Le lot est annulé
entièrement — tables, écrans, routes, écriture, épreuve —, avant tout
déploiement : la migration n'a jamais tourné en production.

**La règle est donc :** aucun avoir sur un achat, BAPA compris. La DGI ne
normalise pas l'avoir d'un BAPA, et un achat ordinaire est une pièce du
fournisseur, à lui d'émettre son avoir. C'est l'état fixé au lot 23 (avoir de
BAPA fermé) et le 25/09 (avoir fournisseur retiré) : aucun écran d'achat n'en
propose, et `AvoirDeBapaTest` le garde.

---

### Lot 55 — Ce que la session parallèle avait trouvé — **TERMINÉ le 07/10/2026**

**Deux sessions ont travaillé en même temps sur le même plan**, toutes deux
parties de `9c2edeb` : celle des lots 41 à 52 (branche
`claude/exciting-keller-9d5tdz`, meledjeabrahamagnimel-lgtm/Selflow), et une
seconde qui a refait les sections 3 à 12 de son côté (branche
`claude/tender-keller-o95s21`, IT-dcknowing/Selflow, lots 41 à 47 de sa
numérotation, plus un commit chez Comptaflow sur la même branche de
guysergekouassi/COMPTAFLOW).

**La branche des lots 41 à 52 fait foi** : c'est elle que décrivent le plan
à 81 chantiers et la passation du 06/10, et elle porte la règle des achats
DGI, la lenteur mesurée sur MariaDB et les polices servies localement. La
seconde branche **n'est pas à fusionner** ; ce qu'elle avait trouvé et que la
première ne couvrait pas est reporté ici, section 19 du plan :

| | Défaut |
|---|---|
| 19.1 | `Vente::resteAAvoirer()` et le compteur des quantités créditées passaient par le **filtre de période** : un avoir d'une autre période échappait au plafond |
| 19.2 | L'API mobile, le B2B et le tiers d'un BAPA créaient des fiches **sans numéro de tiers** ni compte collectif |
| 19.3 | Les **immobilisations** restaient ouvertes, comptabilité fermée |
| 19.4 | Une ligne à **deux comptes** partait chez Comptaflow, qui n'en lit qu'un |
| 19.5 | Prix de consignation et délai de retour **ne se saisissaient nulle part** |
| 19.6 | La visite guidée ne savait pas ouvrir la **barre d'un téléphone** |

Une proposition de la seconde branche **n'est pas reportée**, faute de
réponse du propriétaire (10.4 suite) : masquer, compte FNE coché, les champs
que le portail détient **et** que Selflow porte à l'identique, avec un bouton
« Reprendre les valeurs du portail » journalisé — l'import du relevé n'écrit
rien dans `entreprises`, si bien que masquer sans reprendre ferait perdre
l'information. Elle reste disponible sur l'autre branche.

- `tests/Feature/CorrectifsReportesTest.php` — 6 épreuves, **toutes tombent** sans le correctif
- `AmortissementTest` ouvre désormais la comptabilité de son entreprise

### Lot 56 — La suite Comptaflow au vert (chantier 18.3) — **TERMINÉ le 07/10/2026**

### Lot 56 bis — En ligne, le pop-up du refus attendait pour toujours — **CORRIGÉ CÔTÉ CODE le 15/09/2026, SERVEUR À ARMER**

*Numéroté 30 sur la branche `suite-scrapping`, puis 41 le 06/10/2026 ; renuméroté 56 le 07/10/2026 à l'intégration de `main`, qui portait déjà les lots 41 à 55.*

Signalé par le propriétaire du projet le 15/09/2026, capture à l'appui : *« en
ligne le scraping ne se comporte pas comme celui du local où il se connecte et
renvoie la liste des PDV »*. Le pop-up restait sur « Récupération des points de
vente sur le portail en cours... », bouton « Voir les rejets FNE ».

Ce pop-up est la branche de repli de `VenteControleur::normaliser()` : la DGI a
refusé `pointOfSale` **et aucun relevé du portail n'est encore rangé**. En local
le relevé existe déjà — la liste sort directement de la redirection. En ligne,
tout reposait sur le polling, et il ne pouvait pas aboutir, pour deux raisons
indépendantes.

#### 1. La route interrogée par le pop-up rendait 500 — depuis `6ee578f`

`RejetFneControleur::statutScraping()` réclame `PointsDeVentePortailService`
en paramètre **sans l'importer** : Laravel cherchait
`App\Modules\Admin\Controleurs\PointsDeVentePortailService`, qui n'existe pas.
Chaque appel rendait 500, le `catch` du JavaScript réessayait en silence quinze
fois, puis s'arrêtait — le pop-up gardait « en cours ». **Aucune épreuve ne
couvrait la route** ; trouvé en écrivant la première.

La liste des points n'est donc jamais arrivée par le polling, nulle part. Ce qui
marchait en local, c'est la redirection, parce que le relevé y était déjà.

#### 2. Le scraper ne tourne pas sur le serveur

Constat par le code, **le serveur n'a pas été vu** : le lancement est détaché et
son échec n'arrive jamais à l'écran. Tout ce qui suit manque à un serveur
déployé par `deploy-production.sh`, et un seul suffit à ne rien relever :

| Condition | Pourquoi elle manque en ligne |
|---|---|
| `PORTAIL_FNE_SCRAPER_ACTIF=true` | faux par défaut, et le déploiement **recopie `.env.production` sur `.env`** : posé à la main dans `.env`, il disparaît à la livraison suivante |
| `PORTAIL_FNE_NODE` absolu | PHP-FPM n'a pas le PATH d'un terminal |
| `SCRAPER-PORTAIL-FNE/node_modules` | le `npm ci` du déploiement tourne à la racine ; le scraper a son propre `package.json` |
| Chromium et ses bibliothèques | installé par utilisateur — il faut celui de **www-data** |
| `SCRAPER-PORTAIL-FNE/.env` (`FNE_URL`) et `identifiants.json` | ignorés par git, jamais déployés |

#### Ce qui est livré

| Pièce | Rôle |
|---|---|
| `use PointsDeVentePortailService` | la route répond |
| `statutScraping()` | scraper éteint et aucun relevé : le dit **aussitôt** au lieu de faire attendre deux minutes |
| Polling du gabarit | au bout des quinze essais, remplace « en cours » par « relevé non reçu » |
| `php artisan portail-fne:verifier-scraper` | passe chaque condition en revue sur le serveur, dit le remède, affiche les dernières sorties de Node. `--lancer=<NCC>` fait un vrai relevé au premier plan. Ne montre jamais un mot de passe |
| `deploy-production.sh`, point 5 ter | `npm ci` du scraper, `install-deps` en root, Chromium sous www-data |

Éprouvée sur ce poste, la commande rend tout vert — hors six NCC de test sans
mot de passe, signalés « à voir ».

**Reste à faire sur le serveur**, dans l'ordre : poser l'interrupteur et
`PORTAIL_FNE_NODE` dans `.env.production` ; recopier `.env` et
`identifiants.json` du scraper hors git ; redéployer ; lancer
`sudo -u www-data php artisan portail-fne:verifier-scraper` jusqu'à ce qu'il ne
reste rien de bloquant, puis `--lancer=1864699A`.

### Lot 57 — La caisse en un geste — **TERMINÉ le 06/10/2026 (5 chantiers sur 11)**

Les 19 épreuves rouges de Comptaflow, relevées le 06/10 et laissées au
mainteneur, avaient toutes la même cause : réponse 500 sur
`ViteManifestNotFoundException`. Les pages chargent leurs feuilles par
`@vite`, et `public/build/manifest.json` n'existe qu'après `npm run build`,
que l'environnement d'épreuve ne lance pas. Aucune n'échouait sur ce qu'elle
vérifiait.

Correctif, côté Comptaflow seulement : `$this->withoutVite()` dans le
`setUp()` de `tests/TestCase.php`, la façon prévue par Laravel. Suite :
**301 passantes sur 301** (au lieu de 282). Vérification au retrait : sans la
ligne, les 19 retombent. Branche `epreuves-sans-compilation-vite`, fusionnée
dans `main` sur guysergekouassi/COMPTAFLOW et IT-dcknowing/COMPTAFLOW
(f776d31). Rien ne change en production.

Plan : 18.3 terminé — 87 chantiers, 76 terminés. Restent 7.5, 17.5 et 18.2,
qui se font au déploiement, et la suite du 10.4, qui attend le propriétaire.

---

### Lot 57 — Migration du transport : les lignes orphelines — **TERMINÉ le 07/10/2026**

Sur la base du propriétaire (MySQL de Laragon), la migration du 07/10 tombait
en 1452 : changer le type des quantités fait reconstruire la table, et MySQL
revérifie alors toutes les clés — une ligne de bon pointait vers un produit
disparu. Le changement de type se fait clés suspendues ; les lignes ne sont
pas touchées. Vérifié sur MariaDB et MySQL 8.0 (premier passage, relance après
échec, retour arrière).

---

### Lot 58 — Retours du propriétaire du 08/10/2026 — **TERMINÉ le 08/10/2026**

| Demande | Ce qui est fait |
|---|---|
| Note de l'écran « Nouvel achat » | ne paraît que comptabilité ouverte |
| « Je tiens ma comptabilité dans Selflow… Refermer ne supprime rien » | « Je tiens ma comptabilité » ; le texte dit que la comptabilité se tient dans Comptaflow |
| Le mot API dans les textes fiscaux | remplacé par clé de connexion / système de la DGI |
| Numérotation des tiers | masquée comptabilité fermée (numéro par défaut) ; le texte ne prétend plus dicter un réglage à Comptaflow |
| Configuration des comptes | déjà masquée comptabilité fermée (route sous `comptabilite`, lien et champs du produit sous condition) |
| Logo | logo officiel partout (barre, pages d'entrée, vitrine) et icône du navigateur |

**Compte FNE** — `Entreprise::etatConnexionFne()` : établie (clé de production),
en test (clé de test), en cours (accès reçus), création du compte en cours
(informations fiscales complètes), ou ce qui reste à saisir. Une question réglée
à l'inscription ne se repose plus dans les paramètres : la carte n'affiche que
l'état. « J'ai déjà un compte » grise les onze champs que le relevé du portail
ramène ; `SynchronisationPortailFneService` les reprend après chaque relevé et
chaque enregistrement (timbre, BAPA, seuil des stickers exclus : ils restent au
superadmin). Superadmin : colonne « Compte FNE » et bouton « Voir les accès FNE »
derrière son mot de passe. **Défaut évité** : la page des entreprises encode
chaque entreprise en JSON ; le mot de passe FNE est désormais caché à toute
sérialisation (épreuve vérifiée au retrait).

**Exercices antérieurs** — l'entreprise demande, exercice par exercice ; le
superadmin accorde une sélection parmi les années demandées, ou refuse. Le
déversement de l'historique n'envoie que l'exercice en cours et les exercices
accordés. **Défaut corrigé en chemin** : les écritures portent un filtre par
période, et « Déverser tout l'historique » ne voyait que la période affichée.

- `ConnexionFneEtatTest` (11), `ExercicesAnterieursTest` (5), `LogoSelflowTest` (3)
- Suite : 1 529 épreuves, 1 524 passantes, 5 sautées ; `verifier:variables` propre.

---

### Recette du 08/10/2026 — constats, rien corrigé

Demandée par le propriétaire : « fais des tests et reviens-moi ». Les épreuves
écrites décrivent le comportement attendu ; elles ne sont pas versées dans la
suite (elles échouent par construction tant que le défaut vit).

**Cycle vente / achat** — 32 épreuves, 7 passent. Les plus graves :
« Valider & Facturer » sur un BC déjà livré ressort tout le stock ; un BC
facturé par son BL se refacture (3 factures possibles) ; la file du stock passe
un BC en « Facture / Payé » sans facture ni écriture ; un avoir s'établit sur un
devis ou un BC ; facturer après une réception partielle fait entrer le stock
deux fois ; la facture d'un BL ignore la remise globale ; facturer un BL
partiel encaisse le TTC du BC entier ; le ticket lit un BL d'une autre
entreprise. Le chemin nominal liste → BL → facture est juste.

**Production** — 32 épreuves, 17 passent. Le cas nominal (recette, ordre,
stock, coût de revient, écritures) est juste. Les plus graves : l'unité de la
recette n'est jamais convertie (200 g lus 200 kg) ; un ordre « Annulé » se
valide et l'annulation n'existe pas ; deux erreurs 500 (besoin sous la
précision du stock, ingrédient en double) ; un stock exactement suffisant est
refusé par un arrondi flottant.

Les rapports complets sont dans la réponse du 08/10 ; les corrections attendent
l'accord du propriétaire (certaines changent ce qui part à la DGI).

**Production — corrigé au lot 59** (« corrige tout ce qui est anomalie
révélée », propriétaire, 08/10/2026). Aucun de ces défauts ne touchait le
périmètre FNE.

### Lot 59 — Le module Production après la recette — **TERMINÉ le 08/10/2026**

Branche `correction-module-production`. Les 32 épreuves de la recette passent
et restent dans `tests/Feature/ProductionRecetteTest.php`, avec quinze de plus
pour ce que la correction a posé.

| Défaut | Correction |
|---|---|
| Unité de la recette jamais convertie | `ConversionUnitesService` : g ↔ kg, ml ↔ l (et cl, mg, tonne) vers l'unité de stock ; « Unité » vaut l'unité d'un article compté ; tout le reste est refusé. Le formulaire ne propose que les unités compatibles avec l'ingrédient choisi. |
| Un ordre « Annulé » se valide ; pas d'annulation | Seul un brouillon se valide. Route `ordres.annuler` : brouillon → Annulé sans mouvement ; terminé → chaque mouvement contre-passé **à son coût d'origine** (stock et écritures reviennent au centime), refusé si le produit fini a quitté le stock. |
| 500 sous la précision du stock | Besoin arrondi à `Stock::DECIMALES` ; un besoin nul est refusé par un message (et signalé dès la création de l'ordre). `quantite_cible` : trois décimales. La recette garde ses quatre décimales : elle se rédige pour **une** unité, et 0,4 g de levure par pain est légitime. |
| 500 sur un ingrédient en double | Règle `distinct`. |
| Stock exact refusé par l'arrondi flottant | Comparaison en millièmes entiers, sur des besoins arrondis. |
| Types non contrôlés | Ingrédients `matiere_premiere` ; produit fabriqué `produit_fini` actif ; il n'entre pas dans sa propre recette ; un ordre exige une recette. |
| La saisie libre reprend n'importe quel article | Elle ne reprend qu'un produit fini (casse ignorée), sinon crée l'article : rayon choisi ou rayon habituel des produits finis (d'où la référence), fiche de stock par site, et `361000` / `736100` si les matières s'imputent — sans quoi le garde-fou d'imputation bloquait sa première fabrication. |
| Double validation simultanée | `lockForUpdate` sur l'ordre dans la transaction, statut relu, stock relu sous le verrou de chaque fiche. |
| Ni détail ni document | Routes `ordres.voir` et `ordres.imprimer` (bon de fabrication) ; colonne Coût ; le coût est posé sur l'ordre (`cout_total`, `cout_unitaire`). |
| La liste arrondit les quantités | `OrdreProduction::quantiteLisible()` : trois décimales au plus, sans zéros inutiles. |
| L'ordre d'un autre site disparaît | La liste montre tous les sites, avec un filtre par site ; le caissier ne voit — et ne lance — que le sien. Le formulaire présélectionne le site actif sans le verrouiller : l'épreuve « le stock d'un autre site ne sert pas » exige qu'un ordre pour un autre site puisse se créer. |
| Vignette par `asset('storage/…')` | `photo_url`. |
| Points mineurs | L'ordre fige la recette à sa création (`ordre_production_lignes`, migration `2026_10_08_000002`, additive ; un ordre antérieur se valide sur la recette en place, convertie de même) ; une recette attendue par un brouillon ne se supprime pas ; filtre « Annulé » ; « Nouvel ordre », confirmation avant « Produire & Valider », « Aucun ordre de production » ; besoins à trois décimales, dans l'unité de stock. |

Habilitation `production_ordres` pour les trois routes nouvelles. Une seule
assertion existante a changé : le libellé « Lancer une Production ».

**À savoir pour les copies isolées.** Le `vendor` d'une copie isolée est un
lien vers celui du dépôt principal : son chargeur résout `App\` **et la racine
du projet** (`Application::inferBasePath()`) vers `/home/user/Selflow`. Une
suite lancée telle quelle dans la copie éprouve donc le code du dépôt
principal, pas celui de la copie. Pour ce lot, la suite a été lancée avec un
`auto_prepend_file` qui pose `APP_BASE_PATH` et réoriente le chargeur vers la
copie.


### Lot 60 — Le cycle vente / achat corrigé — **TERMINÉ le 08/10/2026**

Accord du propriétaire le 08/10 : « corrige tout ce qui est anomalie
révélée ». Les 32 épreuves de la recette sont devenues l'épreuve permanente
`tests/Feature/CycleVenteAchatRecetteTest.php` (36 épreuves, toutes vertes).
Le propriétaire a autorisé le changement de numérotation de ce qui part à la
DGI ; aucun fichier gelé n'a été touché (FneService, timbre, QR, stickers,
codes TVA, colonnes fne_*, blocs de certification, FnePayloadTest).

**Ce qui est arrêté :**

- **Une seule porte du BC à la facture** : `FacturationCommandeService`.
  « Valider & Facturer », « → Facture » et la facturation d'un BL y passent.
  Montants calculés comme à la caisse (remise de ligne, remise globale au
  prorata, TVA de ligne, taxes de ligne et taxes sur TTC), aux prix de la
  commande ; facture nouvelle `VTE-`, écritures, trésorerie plafonnée à
  `netAPayer()`, certification selon `normaliseAutomatiquement()`. Les
  acomptes reçus sur le BC ou son devis sont rattachés à la facture.
- **Le BC n'est jamais transformé sur place** : « Confirmer la commande »
  copie le devis en `BC-` (comme « → Commande ») ; la facture est une copie
  `VTE-`. Le BC se clôt (`archived`, `converti_en_id`) quand il est facturé
  en bloc, ou quand il est entièrement livré et que tous ses BL sont facturés.
- **Plusieurs BL par BC** (`Vente::bonsLivraison()`, hasMany), chacun
  reconstruit depuis les lignes du BC et plafonné au reste à livrer ;
  quantités décimales. Migration `2026_10_08_000002` : `vente_detail_id` sur
  les lignes de BL, `qte_*` en décimal.
- **Facturer en bloc ne sort que le reste** (`quantite - quantite_livree`) et
  rattache les BL existants à la facture. Un BC dont un BL est facturé se
  facture par ses BL (refus en bloc). Base « Qtés BC d'origine » d'un BL =
  toute la commande, reste expédié. Case « livraison immédiate » retirée.
- **Un BC livré est figé** (`estFige()` regarde les livraisons) ; la liste
  affiche son vrai état et ne propose plus « Modifier » sur une pièce figée.
- **La file du stock ne facture plus** : elle ne change que le statut
  logistique (vente : Partiel / En livraison ; achat : Reçu en partie / Reçu).
- **Achat** : numéro qui suit l'étape (DP- → BC- → ACH-/BA-, négociation B2B
  suivie) ; facturer n'entre que le reste à recevoir ; règlement demandé par
  une modale, crédit par défaut ; BAPA seulement pour `type_facture = bapa`
  établi (404 sinon), certification BAPA idem.
- Avoir refusé hors facture avoirable ; ticket borné au BL de la vente et de
  l'entreprise ; modale d'avoir retirée des pages imprimées ; pas de PDF du BC
  sur la page d'un BL ; « Livré » de la liste → page du BL, modale d'arrivée ;
  titre d'onglet selon l'étape ; envoi B2B du BC réparé ; routes caissier
  `confirmer` / `facturer` ; un seul bouton d'impression à l'achat ; vues
  `ventes/livraisons` et `ventes/livraison_fiche` (jamais rendues) supprimées.

**Épreuves existantes retouchées** : `DevisOpposableTest` (deux épreuves
reçoivent du stock : la facture d'un BC fait désormais sortir la
marchandise). Dans la recette, deux attentes étaient fausses et ont été
réécrites : la modale du BL partiel doit proposer 57 820 et non 88 500 ; le
bouton « Livré » mène à la modale signée au lieu de poster un formulaire vide
(qui contredisait `TransportLivraisonTest`).

**Note d'outillage** : dans une copie git dont `vendor` pointe vers celui de
`/home/user/Selflow`, `php artisan test` charge le code de Selflow ; lancer
`php vendor/bin/phpunit`.

---

### Lot 61 — Recette « nouvelle entreprise de zéro » — **TERMINÉ le 08/10/2026**

Parcours par l'interface sur une base neuve : inscription (les deux branches
du compte FNE), souscription du métier, paramètres, points de vente,
personnel, catalogue et import, stock, ventes / achats / production (refaits
sur le code des lots 59-60), comptabilité, demandes Comptaflow et exercices
antérieurs, écrans du superadministrateur. Corrigé :

| Défaut | Correction |
|---|---|
| NCC tapé en minuscules refusé à l'inscription (affiché en majuscules) | mis en majuscules avant la règle |
| « Comptaflow@if(…)…@endif » affiché en clair dans les paramètres | expression au lieu d'une directive collée |
| `title=\"…\"` : HTML cassé sur les onze champs du portail ; adresse exigée sans astérisque | attribut réparé, astérisque |
| Comptabilité accordée par la plateforme : case grisée mais **décochée** | cochée et verrouillée, comme l'annonce l'écran Attributions |
| Caissier : « Mes factures », « Consulter stock », « Mes encaissements », « Mon profil », « Paramètres », « Facturation » menaient à « Accès refusé » | liens selon l'habilitation (`Habilitations::ouvre`) |
| Bannière du tableau de bord : « Compléter l'inscription complète », sans dire quoi | liste ce qui manque |
| Bannière de souscription et dialogue de déversement sans accents | accentués |
| Visite d'une seule étape (caissier, superadmin) annonçant « les quatre endroits qui comptent » | texte adapté |
| « Voir les accès FNE » : 404 (le numéro au lieu de l'uuid) | uuid |
| Tableau de bord superadmin : « Comptabilite », « Points_de_vente » | libellés des modules |
| Import xlsx : aperçu « [object Object] » (texte enrichi) | texte brut |
| Import : produit fini sans prix d'achat, matière première sans prix de vente refusés (acceptés à l'écran) | acceptés ; la marchandise garde son prix d'achat obligatoire |
| **Deux factures d'achat au même numéro** (`ACH-081026-002`) : le comptage subissait le filtre de période | comptage hors filtre de période |
| Exercice antérieur accordé : rien ne partait quand la tâche tourne dans la requête, et une ligne partie restait « à déverser » | tâche et mises à jour hors filtre de période ; borne du 31 décembre |
| Points de vente « inconnus du portail » sans aucun relevé ; « scraper » à l'écran | rien n'est affirmé sans relevé ; libellé |

Laissé au propriétaire, faute d'être simple ou parce que d'autres y
travaillent : **« J'ai déjà un compte FNE » grise l'adresse vide, que
l'inscription exige — sans relevé du portail (scraper éteint par défaut),
l'entreprise ne peut ni vendre ni acheter** (`ConnexionFneEtatTest` fixe le
grisage) ; catégorie créée depuis la fiche article sans compte → aucune
écriture de stock pour ses articles ; NCC d'un client B2G effacé sans mot ;
listes de régimes des tiers fausses ; devis converti gardant « Payé » ; achat
antidaté dont l'entrée en stock est datée du jour ; déversement d'un exercice
antérieur annoncé avec les bornes de l'exercice actif ; `db:seed` qui tombe sur
`DonneesInitialesSeeder` (comptes en double) après avoir tout vidé.

- `tests/Feature/RecetteNouvelleEntrepriseTest.php` — 13 épreuves
- Suite : 1 625 épreuves, 1 620 passantes, 5 sautées ; `verifier:variables` propre.


---

### Lot 62 — Connexion, socle comptable, avoirs relevés, timbre et BAPA, lenteur — **TERMINÉ le 08/10/2026**

Reprise après la session parallèle qui avait poussé sur `main` le socle
comptable (5689476) et le relevé des avoirs du collaborateur (c2bc0aa), et
laissé une branche `connexion` jugée ratée par le propriétaire (non fusionnée).

| Point | Fait |
|---|---|
| Page de connexion | refaite fidèlement à la proposition 1 (tuile 3D, fond quadrillé), toute la logique gardée ; polices locales |
| Socle comptable | case cochée = solde & journal, codes journaux, créances & règlements, plan comptable, configuration des comptes ; le reste accordé par le superadmin. **Corrigé** : le caissier perdait « Mes encaissements » (404) ; la carte du superadmin ne retirait rien quand tout était décoché et effaçait l'attribution « comptabilite » |
| Avoirs relevés | **défaut corrigé** : un avoir ÉMIS à un client était rangé avec le client comme émetteur et partait au journal des achats. Colonne `liste_portail` (issued / received), avoir émis écarté de l'écriture, de la liste des achats DGI et du rapprochement |
| Timbre / BAPA | un décochage n'était jamais repris (`(string) false` = ''). Coché → coché, décoché → décoché. Timbre décoché : pas de barème, message « il est nécessaire de garder cette case cochée ». BAPA décoché : rien du bordereau (archives consultables), refus côté serveur |
| Lenteur | écrans mesurés contre le code du 07/10 (300 articles, 200 ventes) : mêmes requêtes, mêmes temps. Cause trouvée en arrière-plan : relevés achats et avoirs ouvraient deux navigateurs à la même minute toutes les 5 min. Le relevé des avoirs est décalé d'une demi-période |
| Colonne HT | vérifiée : TTC = net à payer (timbre compris), le calcul de la facture |

- `tests/Feature/SocleComptableTest.php` (3), épreuves ajoutées à `ReleveDesAvoirsTest` et `ConnexionFneEtatTest`
- Vérification au retrait : avoir émis, timbre décoché.

Restent (plan, section 20) : page « Entrée de stock » à trancher ; liaison
Comptaflow réelle à vérifier (7.5) ; résumé de la logique de Selflow ;
défauts restants de la recette de zéro (20.17).


---

### Lot 63 — Entrée de stock, et les défauts laissés par la recette de zéro — **TERMINÉ le 09/10/2026**

Branche `entree-de-stock-et-defauts-recette` (qui fusionne `corrections-recette-de-zero`). Aucun fichier du périmètre gelé touché.

**Entrée de stock (plan 20.14, accordée par le propriétaire le 09/10).** Page `Stock › Entrée de stock` : site, raison (`achat sans facture`, `retour de marchandise`, `don reçu`, `autre` — commentaire alors exigé), lignes article / quantité / coût unitaire. Motif `MouvementStock::ENTREE_DIVERSE`, colonnes `raison_entree` et `commentaire` (migration `2026_10_09_000001_l_entree_de_stock_dit_sa_raison`). La marchandise entre au coût saisi par `StockService::entree`, le CUMP se recalcule ; l'écriture 3x / 603x porte la raison au libellé. Coût nul refusé (il ferait chuter le coût moyen du stock en place). Onglet « Entrées de stock » aux mouvements, bouton sur l'écran du stock, habilitation `stock_articles`. `EntreeDeStockTest` (7) ; vérification au retrait du coût nul.

**Achat antidaté (20.17).** L'écriture de stock prend la date de la pièce (achat, vente) quand le stock bouge au moment où la pièce est saisie ; une commande réceptionnée plus tard garde le jour de la réception (`InventairePermanentService::dateComptable`). Deux épreuves dans `InventairePermanentTest`, vérification au retrait.

**Les quatre défauts suivants** ont été corrigés par un agent sur `corrections-recette-de-zero`, relus puis fusionnés.

| Défaut | Cause | Correction |
|---|---|---|
| Catégorie créée depuis la fiche article : aucune écriture de stock pour ses articles | `ProduitControleur` créait le rayon avec son nom et son préfixe seulement (deux copies, création et modification) ; `ImputationService` ne trouvait ni compte de stock ni de variation | une seule méthode `categorieDeLaFiche()` ; le rayon reçoit les comptes du type d'article du référentiel (`Categorie::comptesDeStockPourType()` : 31/6031, 32/6032, 33/6033, 36/736, repli codé si le référentiel n'est pas chargé). Comptabilité ouverte, un article stockable qui ne peut toujours pas écrire le dit (toast « Attention » avec lien vers la configuration des comptes) |
| Régimes des tiers faux | les formulaires clients / fournisseurs gardaient leur propre liste (« TEE — Taxe sur l'Entreprise Employeuse », « RS », « Exonéré ») et la validation acceptait toute chaîne | les quatre listes lisent `Entreprise::REGIMES_IMPOSITION` ; validation `Rule::in` (écrans, API mobile, import), avec lecture tolérante (`normaliserRegime()` : « RS » → RSI, minuscules, libellé complet) et l'ancienne valeur d'une fiche acceptée (`regimesAcceptesPourTiers()`). Migration `2026_10_09_000001` : RS → RSI, réel normal → RNI, micro-entreprise → RME ; « Exonéré », sans équivalent, est gardé |
| NCC d'un client B2G effacé | `ClientControleur` (trois endroits) et l'import ne gardaient le NCC qu'en B2B | `Client::nccRetenu()` : B2B et B2G le gardent, B2C et B2F non |
| Même numéro de BC en vente et en achat | les deux côtés numérotaient `BC-jj-mm-aaaa-nnnn`, chacun dans sa table | le BC fournisseur passe en `BCF-` (`NumerotationService::PREFIXE_BC_ACHAT`) ; `BC-` reste à la vente, que la trésorerie, l'API et la reprise rattachent aux ventes. Les numéros attribués ne changent pas |

- `RecetteNouvelleEntrepriseTest` : 7 épreuves de plus ; `CycleVenteAchatRecetteTest` attend `BCF-`.
- Vérification au retrait : comptes du rayon, avertissement, liste et validation des régimes, NCC B2G, préfixe BCF.

Points ouverts : le régime `RNE — Régime du Négoce et de l'Exportation` —
**tranché le 09/10 : il reste** (voir plus bas) ; le NCC
d'un **fournisseur** B2G reste effacé, car le garder ferait sortir ses achats
du bordereau (BAPA), ce qui touche à ce que la FNE reçoit ; un client B2G
transmet désormais son NCC dans `clientNcc` (facultatif hors B2B dans le
référentiel, `FneService` inchangé).

Réponses du propriétaire, 09/10/2026 :

- **RNE reste.** Le régime « RNE — Régime du Négoce et de l'Exportation » et
  le reçu normalisé RNE (`isRne` / `numero_rne` de la FNE) sont deux choses
  distinctes ; le propriétaire garde le régime. Rappel : un article à 0 % d'une
  entreprise RNE part en TVAC, seuls TEE, TCE et RME donnent TVAD.
- **NCC du client B2G** : il figure désormais sur la facture certifiée
  (`clientNcc`), là où il partait vide parce que Selflow l'effaçait. Expliqué ;
  à surveiller sur la première facture B2G certifiée.
- **NCC du fournisseur B2G** (plan 20.19) : effacé par la règle recopiée des
  clients. Sans NCC, un achat part en bordereau BAPA. Recommandé de le garder ;
  attend l'accord du propriétaire.
- **Taux du portail** (plan 20.18) : le menu du portail montre « TVA exo
  export », la Taxe sur les Opérations Bancaires 5 % et 10 %, la Taxe pour le
  Développement Touristique. Selflow a les codes A (TVA 18), B (TVAB 9),
  C (TVAC 0, exonération conventionnelle), D (TVAD 0, exonération légale) ;
  TOB et Taxe touristique se saisissent en « autres taxes » (`customTaxes`,
  nom et taux libres). L'export n'a aucun code dans la procédure
  d'interfaçage : rien n'est ajouté sans la nouvelle version du référentiel ou
  une pièce certifiée qui le porte (périmètre gelé).

Reste de 20.17 : libellés FNE incohérents (non repris : ils touchent les écrans du périmètre gelé, à lister avant toute retouche).

- Suite : 1 665 épreuves, 1 660 passantes, 5 sautées ; `verifier:variables` propre.


### Retours de la mise en production — 14/10/2026

Plan : `PLAN-RETOURS-PRODUCTION-14-10-2026.md` (lots 64 à 70). Le second
document du propriétaire (« des corrections à revoir ») n'est pas parvenu.

### Lot 64 — Le lien de réinitialisation ne s'affiche plus, les courriels partent — **TERMINÉ le 14/10/2026**

Branche `correctifs-mot-de-passe-et-courriels`. Aucun fichier gelé touché.

| Défaut | Correction |
|---|---|
| **Faille** : « Mot de passe oublié » affichait le lien de réinitialisation à l'écran, en production, à quiconque tapait une adresse — prise de n'importe quel compte | lien affiché en environnement `local` seulement (contrôleur et vue) |
| Aucun courriel reçu : `MAIL_MAILER` absent → transport `log`, et l'écran disait « envoyé » ; l'échec SMTP était avalé | `App\Mail\EnvoiCourriel` : envoi immédiat (sans file), un échec ou un transport `log` hors local rend faux et l'écran le dit |
| La page disait quelles adresses ont un compte (`exists`) | même réponse que l'adresse existe ou non |
| Le formulaire s'ouvrait pour n'importe quel jeton | jeton vérifié avant l'affichage, sinon retour à la demande |
| Aucun courriel à la création d'un compte | `CompteSelflowOuvert` : inscription, employé (écran et API mobile), responsable créé par le superadmin, admin interne. Ni mot de passe ni clé ; l'écran du créateur dit si l'avis n'est pas parti |

`php artisan selflow:verifier-courriel [adresse]` affiche la configuration
(MAIL_*, adresse d'expédition, APP_URL), signale ce qui empêche l'envoi et
envoie un message d'essai. **Au déploiement** : renseigner dans le `.env`
`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`,
`MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, et
`APP_URL=https://selflow.dc-knowing.com`, puis lancer la commande.

- `CourrielsDeCompteTest` (9)
- Suite : 1 674 épreuves, 1 669 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 65 — Les écrans du retest — **TERMINÉ le 14/10/2026**

Branche `correctifs-ecrans-retest`. Aucun fichier gelé touché.

| Retour | Cause | Correction |
|---|---|---|
| « L'enregistrement de la facture ne passe pas, sans message » | les refus « stock insuffisant » et « lot périmé » partaient sous la clé `error`, que le gabarit n'affiche pas (treize contrôleurs l'emploient) : la page se rechargeait muette. Le second contrôle de stock, sous verrou, tombait en page « Panne » | le gabarit lit `error` ; les refus levés dans la transaction reviennent en message |
| Message de confirmation qui disparaît en 3 s | — | « Facture VTE-… enregistrée » ; durée réglable par le contrôleur (`succes_duree`) |
| (trouvé) | le panier de la caisse, gardé dans le navigateur, n'était jamais vidé | vidé après une vente enregistrée |
| Recherche du catalogue limitée à la page | filtre côté navigateur sur les 24 articles affichés | recherche, catégorie et type envoyés au serveur (nom ou référence), pagination qui garde les filtres |
| Domaine : cliquer puis « Continuer » | — | le clic sur la tuile mène à l'étape suivante |
| Image cassée sans photo de profil | photo Google refusée par la politique de sécurité (`img-src 'self'`), fichier effacé en 404, initiale accentuée coupée par `substr` | initiales si la photo n'est pas affichable, repli `onerror`, `mb_substr` et échappement |
| Fusée de la bannière | — | retirée |

- `RetestEcransTest` (9)
- Suite : 1 683 épreuves, 1 678 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 67 — L'avoir est l'écriture d'origine en négatif — **TERMINÉ le 14/10/2026**

Branche `ecritures-avoir`. Question de la réunion : « les factures d'avoir
passent-elles bien en écriture, en négatif de l'écriture d'origine ? »

**Réponse : oui pour l'essentiel, avec trois trous, bouchés.** L'avoir
contre-passe la facture sur les mêmes comptes — client au crédit, produits
(70x) et TVA (443x) au débit — en montants positifs changés de colonne :
c'est la contre-passation du SYSCOHADA, identique sur chaque compte à une
écriture négative, et ce que Comptaflow accepte. Ce qui manquait :

| Défaut | Correction |
|---|---|
| Seul le TTC était recrédité : les taxes parafiscales d'une vente annulée restaient au débit du client et au crédit du 447 | `ComptabiliteService::montantsDeLAvoirVente()` : taxes de la facture d'origine à proportion de ce que l'avoir reprend, contre-passées au 447 |
| Le remboursement en espèces n'était écrit qu'au journal de trésorerie : la caisse comptable ne bougeait pas, le client restait créditeur | `genererEcritureRemboursementAvoirVente()` : débit 411 / crédit caisse, lettré avec l'avoir ; la sortie de caisse rend aussi les taxes |
| La marchandise revenait au CUMP (Coût Unitaire Moyen Pondéré) du jour : un arrivage entre la vente et l'avoir empêchait le 603 de se solder | le retour entre au coût de la sortie d'origine (repli : CUMP du jour) |

**Le timbre de quittance ne revient pas, et c'est voulu** : il frappe la
quittance délivrée, `TimbreQuittanceService` (gelé) l'exclut de tout avoir, et
l'avoir certifié n'en porte pas. Après un avoir total sur une facture
comptant, tout est à zéro sauf le 447800, créditeur du timbre, et la caisse
qui garde ce montant. **À confirmer par le propriétaire** si l'entreprise
rembourse aussi le timbre au client (ce serait alors une charge, 646).

L'avoir fournisseur n'a plus d'écran depuis le lot 54 (la plateforme ne
certifie que l'avoir du vendeur) ; sa méthode n'est pas changée.

- `EcrituresAvoirTest` (4), les quatre tombent sur l'ancien code (vérifié au retrait).
- Suite : 1 687 épreuves, 1 682 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 66 — Le cycle d'achat avance d'un geste, et la facture déclarée ne s'écrit qu'une fois — **TERMINÉ le 14/10/2026**

Branche `cycle-achat-actions`. Aucun fichier gelé touché (dans
`factures/achat.blade.php`, seule la barre d'actions bouge).

| Retour | Correction |
|---|---|
| Demande de prix : « Passer en bon de réception » **et** « Confirmer la commande » | un geste par étape : DP → Confirmer la commande ; BC → Bon de réception et Valider & Facturer |
| Liste : colonne Action vide pour les DP et les BC | DP : « Confirmer la commande » ; BC : « Facturer » (ouvre la page avec la modale de règlement) ; facture informative signalée |
| À la facturation, demander si le fournisseur déclarera la facture | question obligatoire à l'écran (modale du BC et saisie directe d'une facture), colonne `achats.declaree_par_fournisseur` (migration `2026_10_14_000001`, additive). **Oui** → la saisie est informative : pas d'écriture de facture, seul le règlement s'écrit ; la facture reçue de la DGI rattachée à l'achat passe en écriture (`EcritureFactureRecueService` ne l'écarte plus). **Non** → écriture comme avant. Un BAPA n'est jamais « déclaré par le fournisseur » |
| (trouvé) l'achat créé par la négociation B2B s'écrivait « Bon de Commande » (C majuscule) et échappait aux contrôles | écrit « Bon de commande » ; la migration corrige les lignes existantes |

**Nuance de la règle du lot 42** : « rattachée à un achat, c'est l'achat qui
porte » reste vrai pour un achat non déclaré (ou antérieur : colonne nulle).
Pour un achat déclaré, c'est la facture certifiée qui porte. Si le relevé du
portail ne tourne pas, l'achat déclaré reste sans écriture de facture : l'écran
le dit (« saisie informative »).

Non repris : l'API mobile (`AchatApiControleur`) ne pose pas la question — sans
réponse, l'achat s'écrit comme avant ; l'achat B2B non plus (lot 70).

- `AchatDeclareParLeFournisseurTest` (9)
- Suite : 1 696 épreuves, 1 691 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 68 — Les stickers, achetés par DC-Knowing — **TERMINÉ le 14/10/2026**

Branche `demande-de-stickers`. `AlerteStickersService` (gelé) n'est pas touché :
seul le texte de l'alerte, dans le gabarit, gagne un lien.

L'écran retiré au lot 40 laissait croire que Selflow vendait les vignettes.
Il revient sous la forme demandée : **l'entreprise choisit, DC-Knowing achète
pour elle** sur la plateforme FNE.

| Où | Quoi |
|---|---|
| Ventes › Commander des stickers (`admin.stickers.*`, habilitation `factures_vente`, hors module comptable) | quantité (au moins 50, raccourcis 100 / 500 / 1 000 / 5 000), site, urgence, téléphone, commentaire ; montant estimé au tarif de `selflow.sticker_prix_unitaire` ; historique et statut ; annulation tant que DC-Knowing n'a pas commencé |
| Courriel | à DC-Knowing (`SELFLOW_ADRESSE_STICKERS`, plusieurs adresses séparées par des virgules ; défaut : les deux adresses des alertes de production), et accusé de réception au demandeur |
| Superadmin › Demandes de stickers (`superadmin.stickers.*`, habilitation `gestion_fne`) | toutes les demandes, ouvertes et urgentes d'abord, compteur au menu ; statut (reçue, achat en cours, achetée, livrée, annulée) et note visibles par l'entreprise |
| Liens | l'alerte de solde bas et la page « Gestion FNE » mènent à l'écran |

Table `demandes_stickers` (migration `2026_10_14_000002`).

- `DemandeStickersTest` (6)
- Suite : 1 702 épreuves, 1 697 passantes, 5 sautées ; `verifier:variables` propre.

**Au déploiement** : renseigner `SELFLOW_ADRESSE_STICKERS` si les demandes
doivent partir ailleurs que vers les deux adresses par défaut.

---

### Lot 69 — La vente pas à pas — **TERMINÉ le 14/10/2026**

Branche `vente-pas-a-pas`. Rien ne change côté serveur ni FNE : c'est le même
formulaire, découpé.

Une bascule **« Caisse / Pas à pas »** en tête de « Nouvelle vente » (retenue
par le navigateur, comme celle du catalogue) ouvre une présentation en quatre
étapes : **1 Articles** (catalogue et panier) → **2 Client et document** →
**3 Règlement** (mode, montant, taxes sur TTC) → **4 Valider et facturer**
(panier, totaux, récapitulatif avec « modifier » par ligne, bouton
d'envoi). Chaque bloc porte l'étape où il paraît (`data-pas`), le
formulaire porte l'étape courante ; « Suivant » refuse en le disant (panier
vide, montant manquant, champ obligatoire), Entrée n'envoie qu'à la
dernière étape, et un champ invalide resté sur une étape masquée y ramène au
lieu de bloquer l'envoi en silence. Le caissier a la même page.

**Vérifié dans Chromium** (parcours complet jusqu'à la facture, refus de
chaque étape, message de 3 s, panier vidé, aucune erreur JavaScript), ainsi
que le domaine en un clic (lot 65) et la demande de stickers (lot 68).

- `VentePasAPasTest` (3)
- Suite : 1 705 épreuves, 1 700 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 71 — L'erreur 500 de la fiche article, et le second retest — **TERMINÉ le 14/10/2026**

Branche `correctifs-retest-2`. Source : la capture d'erreur en ligne et
`des correction a revoir pour selflow.docx` (dix images). Réponses du
propriétaire le 14/10 : **le timbre d'une facture annulée n'est pas
remboursé** (règle du lot 67 confirmée) ; **un client B2B peut commander
directement**, sans demande de prix (lot 70).

| Retour | Cause | Correction |
|---|---|---|
| **Erreur 500 en ligne** à la création d'un article : `Incorrect integer value` sur `produits.categorie_id` | « Nouvelle catégorie » choisie sans nom : la chaîne `nouvelle` partait en base. MySQL la refuse, SQLite (épreuves) l'acceptait — d'où l'absence d'alerte. L'identifiant d'une catégorie d'une autre entreprise passait aussi | `categorieDeLaFiche()` rend un entier de l'entreprise, ou refuse par un message ; `sousCategorieDeLaFiche()` idem (création et modification) |
| « 429 Too Many Requests » sur le mot de passe oublié | borne de 3 demandes par quart d'heure **par IP**, partagée avec l'envoi du nouveau mot de passe : derrière la box d'un bureau, trois essais de l'équipe suffisaient | 3 par **adresse saisie**, 10 par IP ; l'envoi du nouveau mot de passe a sa borne (`reinitialisation`) ; au-delà, la page revient avec un message (statut 429). `HttpResponseException` n'est plus prise pour une panne (elle tournait en 500) |
| Préciser les caractères du mot de passe | — | liste cochée en direct sous le champ (inscription, changement, réinitialisation) : 8 caractères (obligatoire), majuscule, minuscule, chiffre, caractère spécial (conseillés) |
| La recherche recharge la page à chaque caractère | neuf écrans relançaient la recherche 0,5 s après la dernière frappe (le catalogue du lot 65 aussi) | Entrée ou bouton ; plus de rechargement pendant la saisie |
| Inventaire : « aucun article ne porte la référence » | le modèle portait des références d'exemple (STYL-BLU-001…) | modèle **rempli des articles de l'entreprise**, site par site, coût compris ; référence sans casse ni espaces, repli sur la désignation ; ligne sans quantité laissée de côté ; « 0 ligne importée » n'est plus affiché en vert |

- `Retest2Test` (10) ; `LimitesDeDebitTest` connaît la borne `reinitialisation`.
- Suite : 1 716 épreuves, 1 711 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 72 — Plan comptable modifiable, et « Gestion FNE » qui dit d'où viennent ses chiffres — **TERMINÉ le 14/10/2026**

Branche `fiscalite-et-plan-comptable`. Aucun fichier gelé touché.

| Retour | Correction |
|---|---|
| Plan comptable : modifier et supprimer les comptes créés | `PlanComptable::estCreeParLEntreprise()` (ni référentiel SYSCOHADA livré, ni Comptaflow) : boutons Modifier / Supprimer sur ces comptes seulement, marqués « Créé par vous ». Le libellé change toujours ; **le numéro ne change pas et le compte ne se supprime pas s'il est employé** (`usages()` : écritures, journal, catégorie, article, configuration des comptes, tiers, immobilisation) — le message dit où |
| « Vérifie si les données du timbre sont récupérées » | elles le sont, mais **seulement par les réponses de la DGI à chaque certification** : timbre, solde et stickers restent vides tant qu'aucune pièce n'est certifiée — c'était le cas de l'entreprise de la capture (0 facture normalisée). La page le dit désormais, avec le nombre de factures de la période non encore normalisées |
| Affichage de « Fiscalité & DGI » | les proformas (devis et commandes, jamais transmis) paraissaient sous « Ventes normalisées » : la carte dit « non transmis ». **Le reste de la demande est à préciser** (quels sous-modules, quel défaut d'affichage) |

- `FiscaliteEtPlanComptableTest` (5)
- Suite : 1 721 épreuves, 1 716 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 73 — La page d'accueil — **TERMINÉ le 14/10/2026 (en partie)**

Branche `vitrine-retest`. Le contenu de la vitrine vit en base et se saisit
depuis l'écran superadmin ; ce lot touche la mise en page et deux liens.

| Retour | Correction |
|---|---|
| « Le menu n'est pas bon » | il reprenait le titre entier de chaque section et s'empilait sur trois lignes : entrées courtes (Conformité FNE, Comptabilité, Applications, Équipe, DC-Knowing, Documentation), sans retour à la ligne ; le menu passe derrière le bouton « burger » sous 1 100 px |
| Liens vers les applications | Selflow et Comptaflow mènent à leur site (migration `2026_10_14_000003`, qui n'écrase pas un lien saisi ; semeur aligné) |
| (trouvé) | la pastille « Conforme à la FNE » et le bouton « Créer un compte » du haut de page étaient bleu sur bleu nuit : contrastés |

**Attend le propriétaire** : la description nette et l'adresse de RHFlow,
LegalFlow, Agent-AI et CGA-Connect (rien n'est inventé : ces textes engagent
DC-Knowing) ; et la section « Le cabinet » — elle n'a qu'une ligne et une
fiche : à compléter (présentation, photo) ou à masquer, d'un clic, depuis
Superadmin › Vitrine. Vérifié dans Chromium à 1 600 et 1 024 px.

- `Retest2Test` : une épreuve de plus.
- Suite : 1 722 épreuves, 1 717 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 74 — L'étape 1 du pas à pas refaite, le retour arrière du parcours, un plan à part — **TERMINÉ le 14/10/2026**

Branche `retouches-pas-a-pas-et-plan`. **Courriel vérifié en production** le
14/10 par le propriétaire : `selflow:verifier-courriel` → SMTP
`mail.dc-knowing.com:465`, expéditeur `infos@dc-knowing.com`, message d'essai
remis.

| Retour | Correction |
|---|---|
| Revenu de l'étape 2 à l'étape 1 du parcours par le bouton « Retour » du navigateur, le clic sur le domaine ne menait plus nulle part | la page restaurée par le navigateur gardait le drapeau « déjà envoyé » posé au départ : il est effacé à chaque affichage (`pageshow`) |
| « Le pas à pas, j'aime bien, mais l'étape 1 ne doit pas rester comme l'autre » | étape 1 refaite en **liste pleine largeur** : une ligne par article (vignette, nom, catégorie, stock, prix, compteur − / +, « Ajouter »), ligne surlignée quand elle est au panier ; **plus de panier latéral** à cette étape, remplacé par une **barre fixe en bas** (nombre d'articles, net à payer, saisie libre, « Client et document »). La présentation « Caisse » ne change pas. Vérifié dans Chromium |
| (trouvé) une pastille de catégorie vide | « Sans catégorie » |
| « Le plan ne doit pas être mélangé aux autres » | la section 21 quitte `PLAN-CORRECTION-SELFLOW.xlsx` (rendu à son état du 09/10) ; **`PLAN-RETOURS-PRODUCTION.xlsx`**, même modèle et mêmes couleurs : 9 sections, 34 chantiers, 27 terminés, 4 à faire (B2B), 3 à trancher ou attendus |

- `VentePasAPasTest` : deux épreuves de plus.
- Suite : 1 724 épreuves, 1 719 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 75 — Le B2B approfondi (70a à 70d) — **TERMINÉ le 14/10/2026**

Branche `b2b-approfondi`. Demandé par le propriétaire le 14/10 ; commande
directe autorisée. **Aucun fichier gelé touché** : la facture du fournisseur
passe par `FacturationCommandeService`, comme toute facture de commande.

**Le parcours** (`B2bService`, une seule porte pour toutes les transitions) :

| Étape | Qui | Ce qui se passe |
|---|---|---|
| Demande de prix | client | depuis « Négociations B2B › Nouvelle demande » (ou un nouvel achat, ou « Transmettre B2B ») ; le fournisseur la reçoit |
| Proposition / contre-proposition | l'un et l'autre | prix ligne à ligne (et quantités côté client), avec message ; autant d'allers-retours que nécessaire |
| Commande | client | « Commander aux prix affichés », ou **commande directe** ; refusée tant qu'un prix manque. Le **bon de commande du client** (BCF-) naît, ou la demande de prix d'origine le devient |
| Confirmation | fournisseur | il rattache chaque ligne à un article de son catalogue (référence, sinon désignation, sinon à choisir), voit son stock, dit la quantité livrée ; son **bon de commande de vente** (BC-) naît ; statut « Confirmée — en attente de livraison » des deux côtés ; le BCF- du client suit les quantités confirmées |
| Livraison | fournisseur | « Livrer et facturer » : facture par la porte habituelle (stock, écritures, FNE selon la normalisation automatique) ; le BCF- du client passe « En attente B2B » avec les montants de la facture. Facturer le BC depuis l'écran des ventes produit le même effet |
| Réception | client | « J'ai reçu la livraison » (ou « Réceptionner B2B » dans la liste des achats) : stock entré au prix convenu, facture d'achat ; **déclarée par le fournisseur si sa facture est déjà certifiée** (lot 66 : l'écriture viendra de la facture reçue de la DGI), sinon écrite tout de suite |
| Refus | l'un ou l'autre, jusqu'à la confirmation | avec motif ; les bons de commande nés de la négociation sont clos |

**70a, le fil** : une page par négociation (`/admin/b2b/achats/{id}` côté
client, `/admin/b2b/ventes/{id}` côté fournisseur, sous les habilitations
`nouvel_achat` et `nouvelle_vente`) : étapes, lignes, actions possibles,
pièces liées, et les échanges en bulles. **70d** : courriel aux
administrateurs de l'autre partie à chaque événement (`B2bEvenement`) ;
pastille « non lu » au menu et point bleu dans les listes (colonnes
`derniere_activite_*`, `lu_*_le`, migration `2026_10_14_000004`).

**Défauts corrigés en chemin :**

- `b2b_negotiation_id` n'était pas dans les champs remplissables d'`Achat`
  ni de `Vente` : Laravel l'ignorait, **aucune pièce n'a jamais été rattachée
  à sa négociation**, ancien parcours compris.
- Le BC d'un vendeur pour un client inscrit inversait client et fournisseur ;
  ses lignes n'avaient pas de référence. Il arrive désormais chez le client
  comme une commande confirmée, avec son BCF-. `CycleVenteAchatRecetteTest`
  vérifiait l'inversion : l'épreuve est redressée.
- Un incident B2B (client sans point de vente) ne fait plus échouer la vente
  du fournisseur.

L'ancien geste « finaliser » (facture directe sans commande) reste en place
pour les négociations déjà ouvertes, mais n'est plus proposé à l'écran.

- `B2bApprofondiTest` (8). Parcours complet vérifié dans Chromium entre deux
  entreprises.
- Suite : 1 732 épreuves, 1 727 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 76 — Inscription sans blocage, la fiscalité réclamée à la normalisation — **TERMINÉ le 15/10/2026**

Branche `inscription-sans-blocage-fiscal`. Retour **urgent** du propriétaire le
15/10 : à l'inscription, l'étape 3 « facultative » refusait de créer
l'entreprise (« Le NCC doit comporter exactement 8 caractères ») dès qu'on
avait coché « J'ai déjà un compte FNE » sans finir. **Aucun fichier gelé
touché** : le contrôle vit dans les contrôleurs, avant l'appel des tâches.

**Décision du propriétaire** : on doit pouvoir tenir son stock, acheter,
vendre et facturer sans aucune information fiscale ; le blocage est à la
normalisation, avec un message qui dit ce qui manque et deux boutons,
« Remplir » et « Fermer ».

- **Inscription** : une donnée fiscale mal formée (NCC, régime, champ trop
  long) est écartée, l'entreprise créée, et un avertissement le dit. Seul
  compte le NCC du bloc choisi (« j'ai un compte » ou « je n'en ai pas »).
- **Saisie** : le garde `inscription.complete` ne retient plus ventes et
  achats que faute de **point de vente** (`Entreprise::elementsBloquantsLaSaisie`) ;
  NCC, RCCM, régime, adresse, domaine n'y sont plus. Bannières et modale reformulées.
- **Normalisation** : `Entreprise::elementsNormalisationManquants()` — NCC,
  régime, point de vente, accès FNE actif. Normalisation manuelle (vente,
  achat), par lot (JSON `manquants`, 422) : modale « Informations fiscales non
  renseignées » (`window.afficherNormalisationImpossible`) avec Remplir →
  Paramètres › Fiscalité. Normalisation automatique (caisse, facturation
  d'une commande, B2B, API, bordereau d'achat) : la pièce s'enregistre et
  reste à normaliser, sans empiler de rejet ; la caisse le dit dans son message.
- **NCC posé plus tard** : les impressions lisent le NCC de l'entreprise au
  moment de l'impression ; les factures déjà faites le portent dès qu'il est
  renseigné (épreuve ajoutée, rien à changer).

Épreuves redressées : `CreationDeCompteTest` (un NCC mal formé **ne refuse
plus** l'inscription), `NormalisationAutomatiqueTest` (l'entreprise reçoit un
accès FNE, désormais exigé avant l'envoi).

- `SaisieSansSituationFiscaleTest` (7).
- Suite : 1 740 épreuves, 1 735 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 77 — Achat : aucun règlement pour une demande de prix ni un bon de commande — **TERMINÉ le 15/10/2026**

Branche `achat-sans-reglement-dp-bc`. Retour du propriétaire le 15/10 (image 2).

**Ce qui a été trouvé.** Le bloc de règlement (mode, banque, devise, montant)
n'apparaît qu'avec « Facture physique fournisseur » ou « BAPA ». Mais la
facture physique laissait les boutons « Demande de prix / Bon de commande »
visibles : cliquer l'un d'eux changeait le type de document **sans fermer le
règlement**. Côté serveur, le formulaire postait toujours `mode_paiement =
Caisse` (champ caché) : une demande de prix s'enregistrait « payée en caisse »
sur le papier, avec le montant saisi avant de changer de type.

**Correctif.** Choisir DP ou BC quitte la facture physique (ou le bordereau)
et masque le règlement ; pendant la saisie d'une facture, aucun des deux
boutons ne reste allumé ; une note dit que le règlement se saisit à la
facturation. Le serveur ignore tout règlement posté sur une DP ou un BC
(mode « Crédit », aucun montant reçu, rien en trésorerie).

**Refonte de la page** : non indispensable — l'écran est cohérent une fois ce
défaut levé. Une version « pas à pas » comme la vente reste possible ; elle
est proposée au plan, non engagée.

- `AchatDeclareParLeFournisseurTest` +2. Vérifié dans Chromium.
- Suite : 1 742 épreuves, 1 737 passantes, 5 sautées.

---

### Lot 78 — Pas à pas, étape 1 : chaque ligne en boîte réglable — **TERMINÉ le 15/10/2026**

Branche `pas-a-pas-lignes-en-boites`. Retour du propriétaire le 15/10 (image 1) :
la liste de l'étape 1 ne montrait plus la TVA ni la remise, que le panier de
la caisse permettait de régler ; inspiration demandée : Odoo.

- Chaque ligne du catalogue affiche ce que porte la fiche (TVA, remise,
  autres taxes) avant d'être ajoutée.
- Ajoutée, elle s'ouvre en **boîte** : quantité, unité, prix unitaire,
  remise (%), code TVA DGI (même liste que la caisse, mêmes alertes hors
  barème), total HT de la ligne, retrait. La boîte appelle les fonctions du
  panier de la caisse (`saisirQte`, `saisirUnite`, `saisirRemiseLigne`,
  `saisirCodeTvaLigne`, `supprimerItem`) : un seul calcul, un seul envoi ;
  elle n'est jamais reconstruite sous le champ en cours de saisie.
- Les **lignes libres** (service, article hors catalogue) étaient invisibles à
  l'étape 1, le panier latéral y étant masqué : elles ont désormais leur boîte
  au-dessus du catalogue.

Rien ne change côté serveur ni FNE (la liste des codes TVA est lue, pas
modifiée).

- `VentePasAPasTest` +1. Vérifié dans Chromium (quantité 3, remise 10 %, TVAB :
  panier, champs envoyés et net à payer suivent).
- Suite : 1 743 épreuves, 1 738 passantes, 5 sautées ; `verifier:variables` propre.

---

### Lot 79 — Page de maintenance et registre des pannes — **TERMINÉ le 15/10/2026**

Branche `registre-des-pannes`. Demande du propriétaire le 15/10.

- **L'utilisateur ne voit plus l'erreur** : page « en maintenance », « résolu
  dans un instant », la référence, et les **contacts de l'assistance** saisis
  par le superadministrateur (courriel, téléphone). Le détail technique et la
  suite des appels quittent la page (la décision « visible de tous » est
  remplacée). Si le débogage est allumé en production, seul le
  superadministrateur voit encore la trace de Laravel.
- **Registre des pannes** (`superadmin.pannes.index`, menu « Pannes &
  assistance », pastille du nombre ouvert) : une ligne par défaut (classe,
  fichier, ligne), avec le code et l'adresse ; un clic sur le code déplie
  l'erreur, le fichier, l'entreprise, l'utilisateur et la trace. Bouton
  « Corrigée » ; une panne se ferme aussi d'elle-même quand le fichier fautif a
  changé depuis (correctif déployé) ; si elle revient, elle se rouvre.
- Tables `pannes` et `parametres_plateforme` (migration `2026_10_15_000001`,
  rejouable). Habilitation : `tableau_de_bord_superadmin`.

- `RegistreDesPannesTest` (4), `PageDePanneTest` redressé (+2).
- Suite : 1 747 épreuves, 1 742 passantes, 5 sautées.

---

### Lot 80 — Création d'entreprise par le superadmin, alignée sur les décisions — **TERMINÉ le 15/10/2026**

Branche `superadmin-creer-entreprise`. Retour du propriétaire le 15/10 (images 1 à 4).

- **Domaine d'activité** : la grille de cases et le tableau des modules sont
  retirés. Un bouton « Suivant — choisir le domaine » crée l'entreprise puis
  déroule pour elle **le même parcours** que dans son espace
  (`superadmin.entreprises.parcours`, cinq étapes, mêmes règles —
  `SouscriptionControleur::indexPour / enregistrerPour`). Un bouton
  « Parcours » dans la liste le reprend tant qu'il n'est pas terminé. Les
  modules s'ouvrent par défaut, puis selon le domaine.
- **Quota par défaut : 3** points de vente pour les entreprises créées
  désormais ; celles qui existent gardent le leur.
- **Mot de passe** : bouton « Voir » qui ouvre les deux champs ensemble,
  règles cochées en direct, jauge de solidité, accord des deux saisies
  (`regles_mot_de_passe` prend `champMdp` et `avecJauge`).
- **Bloc « facture normalisée »** : il portait ses champs sans leur mise en
  forme hors de l'inscription, et sa note se cassait autour du mot en gras ;
  il est désormais présentable partout. **Un choix se retire** par un second
  clic (les champs du volet sont vidés).
- **Alignement** : forme juridique et compte contribuable retirés (comme à
  l'inscription) ; adresse, RCCM et NCC n'existent plus qu'une fois (ils
  étaient en double, le second écrasant le premier) ; une donnée fiscale mal
  formée est écartée et signalée au lieu de refuser la création
  (`DonneesFiscalesFacultatives`, partagé avec l'inscription) ; le message de
  réussite ne parle plus d'un point de vente « Siège » qui n'est plus créé.

- `SuperadminCreationAligneeTest` (4) ; `CreationDeCompteTest` redressé (un
  régime inconnu est écarté, non refusé). Vérifié dans Chromium.
- Suite : 1 751 épreuves, 1 746 passantes, 5 sautées.

---

### Lot 81 — Les offres d'abonnement — **TERMINÉ le 15/10/2026**

Branche `abonnements`. Décision du propriétaire le 15/10 :

| Offre | Points de vente | Utilisateurs | Prix |
|---|---|---|---|
| SOLO | 1 | 1 (le gérant) | 10 000 F / mois |
| BUSINESS | 3 | 3 | 25 000 F / mois |
| PREMIUM | illimité | illimité | 45 000 F / mois |
| SUR MESURE | sur devis | sur devis | contact du service commercial |
| PASS CADEAU | 5 | 5, tout activé | gratuit 7 jours, une seule fois |

- `App\Modules\Admin\Regles\Abonnements` : le catalogue, l'application d'une
  offre, les places restantes. « Illimité » = 9 999 ; `quota_utilisateurs`
  vide = sans limite (entreprises d'avant les offres, qui gardent ce qu'elles
  ont). Migration `2026_10_15_000002` (rejouable).
- **Page en cartes** : `/offres` pour le visiteur (lien depuis l'inscription),
  `/admin/abonnement` pour l'entreprise, ouverte **juste après l'inscription**
  — complète ou « terminer sans remplir » (et Google). D'ici le choix : offre
  « à choisir », 3 points de vente, 3 utilisateurs.
- **Contraintes appliquées** : points de vente (contrôle existant) et désormais
  utilisateurs (écran du personnel et API). Le superadministrateur choisit
  l'offre, et peut **relever les limites sans changer d'offre** (création et
  modification), avec une échéance.
- Bandeau du tableau de bord : offre à choisir, jours restants du pass, pass
  terminé, règlement en attente. Contacts du service commercial saisis au
  superadmin (« Pannes & assistance »), à défaut ceux de l'assistance.
- **Non fait, à trancher** : aucun paiement en ligne (une offre payante reste
  « à régler » jusqu'à confirmation par DC-Knowing) ; à la fin du pass, rien
  n'est bloqué — un bandeau invite à choisir.

- `AbonnementsTest` (6) ; épreuves de création redressées (offres nouvelles,
  redirection vers les offres). Vérifié dans Chromium.
- Suite : 1 757 épreuves, 1 752 passantes, 5 sautées.

---

### Lot 82 — Les habilitations mises à jour — **TERMINÉ le 15/10/2026** (urgent)

Branche `habilitations-a-jour`. Retour urgent du propriétaire (fenêtre de
création d'un personnel).

**Ce qui a été trouvé.** La liste des cases ne suivait plus le menu :
- les groupes **Produits** et **Tiers** n'apparaissaient pas : le catalogue
  cherchait les modules `produits` et `tiers`, que l'inscription n'enregistre
  jamais (le menu, lui, les montre dès que les ventes ou les achats sont
  ouverts) ;
- sept écrans n'avaient pas de droit à eux et se cachaient derrière un voisin :
  Fiscalité & DGI et stickers derrière « Factures vente », B2B derrière
  « Nouvelle vente / Nouvel achat », bons de livraison et consignations
  derrière « Articles & stock », immobilisations derrière « Opération
  globale », paramètres et parcours derrière « Points de vente » ;
- « Habilitations » n'ouvrait rien (l'onglet est gardé par `gestion_personnel`),
  et le menu Fiscalité & DGI s'affichait sans aucun contrôle de droit.

**Correctif.** Nouveaux droits : `ventes_livraisons`, `b2b_negociations`,
`stock_consignations`, `immobilisations`, `fne_gestion`, `stickers_commande`,
`parametres_entreprise` ; 61 routes reclassées ; menu aligné. La migration
`2026_10_15_000003` les accorde à qui avait l'ancien droit
(`Habilitations::HERITES_DE`) : **personne ne perd un écran**.

- `HabilitationsAJourTest` (4). Suite : 1 761 épreuves, 1 756 passantes, 5 sautées.

---

### Lot 83 — Facturation, échéance de l'abonnement, métier « Poissonnerie » — **TERMINÉ le 15/10/2026**

Branche `facturation-et-echeance`. Demande du propriétaire le 15/10.

- **Section « Facturation » des paramètres** (raccourci en tête, hors du
  formulaire) : offre actuelle, échéance et jours restants, points de vente et
  utilisateurs utilisés, demande en cours ; des **cartes** avec les avantages
  de chaque offre (`Abonnements::avantages`) — « Renouveler » sur la sienne,
  « Passer à … » sur les offres supérieures, les inférieures grisées.
- **Paiement** : l'API n'est pas encore branchée. Renouveler ou monter en
  gamme note la demande (`abonnement_demande`, migration `2026_10_15_000004`)
  et met l'offre « à régler » ; **seul le règlement repousse l'échéance**
  (DC-Knowing aujourd'hui, depuis la fiche de l'entreprise ; l'API demain).
- **Abonnement à terme** (échéance dépassée, pass compris) : l'espace reste
  visible mais **rien ne se clique** (menu et contenu inertes) ; une fenêtre
  « Abonnement à terme — renouvelez ou passez à une offre supérieure » avec
  **Continuer** vers la Facturation, seule section utilisable. Côté serveur,
  `abonnement.actif` refuse toute action (sauf choisir ou renouveler l'offre,
  se déconnecter) et renvoie vers la Facturation. Un caissier voit la fenêtre
  sans le bouton : il est invité à prévenir l'administrateur.
- **Poissonnerie** : nouveau métier du parcours (Commerce) — poisson frais,
  congelé, fumé et séché, fruits de mer, glace et emballages, préparation ;
  22 articles. Ajouté aux fichiers du référentiel (`ReferentielTest` passe de
  71 à 72 profils).

- `FacturationEtEcheanceTest` (7). Vérifié dans Chromium.
- Suite : 1 768 épreuves, 1 763 passantes, 5 sautées.

---

### Lot 84 — Supprimer une entreprise : erreur 500 en production — **TERMINÉ le 15/10/2026**

Branche `suppression-entreprise`. Erreur relevée en production par le
propriétaire (`superadmin.entreprises.supprimer`, entreprise « eve disagn ») :
`SQLSTATE[23000] 1451 … ventes_parent_id_foreign`.

**Cause.** La suppression effaçait les utilisateurs, puis les points de vente,
puis l'entreprise — **sans transaction**. Effacer les points de vente faisait
effacer leurs ventes en cascade, et MySQL refusait : un avoir pointe vers sa
facture (`ventes.parent_id`). Les utilisateurs, eux, étaient déjà partis :
**l'entreprise est restée en base sans aucun utilisateur.**

**Correctif.** `SuppressionEntrepriseService` relève tout ce qui dépend de
l'entreprise en suivant les clés étrangères du schéma (et les colonnes
`entreprise_id` / `point_de_vente_id` sans contrainte), puis efface le tout
dans **une seule transaction**. Seul un `ON DELETE CASCADE` déclaré fait suivre
une ligne ; tout autre lien venant d'ailleurs (l'achat d'une autre entreprise
vers une négociation B2B commune) est remis à vide, la ligne restant. Un échec
n'efface rien et le dit.

**À faire en production** une fois déployé : relancer la suppression de
« eve disagn » (elle n'a plus d'utilisateurs, le reste est intact).

- `SuppressionEntrepriseTest` (2) : une entreprise avec facture et avoir est
  supprimée, sa voisine n'a rien perdu, aucune clé ne pointe dans le vide
  (`PRAGMA foreign_key_check`) ; un échec n'efface rien.
- Suite : 1 770 épreuves, 1 765 passantes, 5 sautées.

---

### Lot 85 — Le parcours se déroule dans sa section ; fin du pass cadeau — **TERMINÉ le 15/10/2026**

Branche `parcours-dans-la-section`. Retour du propriétaire le 15/10.

- **« Suivant » ne soumet plus la page.** Il soumettait tout le formulaire de
  création et s'arrêtait sur les champs obligatoires laissés vides. Le
  parcours se déroule désormais **dans la section « Domaine d'activité »**,
  sans requête ni validation du reste : Domaine (choisir, c'est avancer) →
  Métiers → Modules (décochables, les structurels figés) → Rayons (tous
  retenus au départ), avec Retour et un fil d'étapes. Le référentiel voyage
  avec la page.
- Les choix partent avec « Créer la structure » et sont appliqués comme les
  étapes 1 à 4 du parcours de l'entreprise
  (`SouscriptionProfilService::appliquerLeParcoursDeCreation`) ; le
  superadministrateur arrive ensuite à l'étape 5 (prix et stock) des articles
  créés. Sans domaine choisi, rien ne change.
- **Fin du pass cadeau : tranché, l'accès est bloqué** — c'est l'échéance du
  lot 83, qui couvre le pass ; épreuve dédiée.

- `SuperadminCreationAligneeTest` +2, `FacturationEtEcheanceTest` +1. Vérifié
  dans Chromium (la page ne bouge pas, seule la section change).
- Suite : 1 773 épreuves, 1 768 passantes, 5 sautées.

---

### Lot 86 — Les habilitations proposées suivent ce que l'entreprise dispose — **TERMINÉ le 15/10/2026**

Branche `habilitations-selon-l-entreprise`. Retour du propriétaire : la
fenêtre du personnel proposait toute la comptabilité alors qu'elle n'était
pas activée dans les paramètres.

**Cause.** Le module `comptabilite` fait partie du socle (il porte la
trésorerie de caisse) : le groupe entier était donc proposé, quel que soit
l'état de la comptabilité.

**Correctif.** `Habilitations::pourLEntreprise` applique les conditions du
menu, à l'instant : comptabilité fermée, le groupe s'appelle « Trésorerie » et
ne propose que « Solde & journal » et « Moyens de paiement » ; ouverte,
créances, plan comptable, codes journaux et immobilisations s'ajoutent, et
encaissements, décaissements, écriture globale seulement s'ils sont attribués
par le superadministrateur. Un droit déjà accordé n'est pas retiré : il
réapparaît dès que l'écran revient.

- `HabilitationsAJourTest` +2. Suite : 1 775 épreuves, 1 770 passantes, 5 sautées.

---

### Lot 87 — Immobilisations sur attribution ; annuler une facture non normalisée — **TERMINÉ le 16/10/2026**

Branche `immobilisations-et-annulation`. Retours du propriétaire le 16/10.

- **Immobilisations** : comme les encaissements, elles s'accordent désormais
  par le superadministrateur (attribution `immobilisations`) — la comptabilité
  ouverte ne suffit plus, ni pour l'écran (404 sinon), ni pour la case du
  personnel.
- **Annuler une facture** (cas courant : saisie en double, client qui se
  rétracte) : bouton « Annuler » dans la colonne Actions, avec motif, **pour
  une facture non normalisée seulement**. La marchandise revient en stock au
  coût de sa sortie, comme si elle n'avait pas quitté l'entrepôt ; les
  écritures sont contre-passées (le timbre reste dû, décision du 14/10) ; un
  paiement en espèces est rendu. Mécanique : un **avoir total interne**
  (`VenteControleur::etablirUnAvoirTotal`, partagé avec l'avoir), si bien que
  chaque total — chiffre d'affaires, caisse, Comptaflow — le retranche de
  lui-même. La facture passe « Annulée » (badge rouge).
- **Une facture normalisée ne s'annule pas** : le bouton n'apparaît pas, la
  route refuse et renvoie vers l'avoir. Une facture annulée, et l'avoir
  interne qui l'annule, ne partent jamais à la DGI (normalisation unitaire et
  par lot).

- `AnnulationFactureTest` (5) ; `AmortissementTest`, `HabilitationsTest`,
  `HabilitationsAJourTest` redressés (attribution des immobilisations).
- Suite : 1 780 épreuves, 1 775 passantes, 5 sautées.

---

### Lot 88 — Moyens de paiement : comptes masqués, mobile money à sa place — **TERMINÉ le 16/10/2026**

Branche `moyens-de-paiement`. Retour du propriétaire (image 1 : la liste des
banques montrait les comptes et contenait MTN, Moov, Orange, Wave).

**Vérifié.** Moyens de paiement (comptabilité fermée) et codes journaux
(comptabilité ouverte) sont **la même table** (`codes_journaux`), vue de deux
côtés : supprimer l'un supprime l'autre, et ce qui est créé d'un côté paraît
de l'autre avec son compte.

**Trouvé.** Le mobile money est un journal « Banque » sur 5215… à 5219… : il
s'affichait parmi les banques, tandis que le mode « Mobile Money » proposait
quatre opérateurs écrits en dur — et **l'encaissement partait en caisse
(571)**, `compteEtJournalFinancier` ne reconnaissant que « Banque … ».

**Correctif.**
- `CodeJournal::banques()` / `mobileMoney()` / `estMobileMoney()` : les listes
  de banques (caisse, modification, achats, créances, bons de livraison) ne
  contiennent plus le mobile money, et **n'affichent plus de numéro de compte**.
- Le mode « Mobile Money » propose les comptes déclarés dans les moyens de
  paiement ; la pièce porte « Mobile Money : <compte> », et l'écriture de
  règlement va sur le compte et le journal de l'opérateur.
- Ajout rapide d'une banque (+) : le compte n'est demandé que si la
  comptabilité est ouverte (521000 sinon). Les moyens de paiement gagnent le
  type « Mobile Money » (compte libre posé à partir de 521500).

- `MoyensDePaiementMobileMoneyTest` (4). Suite verte.

---

### Lot 89 — Paiement par référence : stickers et abonnements — **TERMINÉ le 16/10/2026**

Branche `paiement-par-reference`. En attendant l'API de paiement : l'entreprise
dépose le montant sur un numéro du cabinet DC-Knowing et saisit l'opérateur et
la référence de la transaction ; le superadministrateur vérifie et confirme.
Les numéros du cabinet se saisissent dans Superadmin › Pannes & assistance.
Migration `2026_10_16_000001` (rejouable).

**Stickers** (`admin.stickers.index`) : choix de l'opérateur, quantité saisie
librement (ou d'un clic), **montant estimé dans un champ non modifiable**,
référence de la transaction exigée. Superadmin : colonnes **Priorité** et
**Paiement**, trois boutons — **En cours** (reçu), **Terminé** (acheté ; le
stock et le solde relevés sur l'espace FNE du client se saisissent en même
temps), **Échec** (motif obligatoire, visible par l'entreprise). Badges :
vert terminé, rouge échec/annulé, jaune en cours. « Livrée sur l'espace FNE »
est retirée (les demandes livrées passent « achetées »). **Chaque étape garde
son heure**, affichée de la première à la dernière des deux côtés. Le compteur
du menu ne compte plus que « Reçue » et « En cours ».

**Avis « stock renouvelé »** chez l'entreprise (bandeau jusqu'à « J'ai
compris ») : avec le stock et le solde s'ils ont été saisis, sinon « vous
pouvez normaliser ; le stock et le solde seront à jour après la première
normalisation ». Saisir le stock et le solde écrit `fne_sticker_balance` et
`fne_solde_provision` de l'entreprise : **donnée FNE touchée à la demande
expresse du propriétaire** (exception 3 de CLAUDE.md) ; la prochaine
normalisation les remet à la valeur de la plateforme.

**Abonnements** : choisir une offre payante (Solo, Business, Premium) — sur la
page des offres après l'inscription comme dans la section Facturation —,
renouveler ou monter en gamme ouvre le paiement par référence
(`PaiementAbonnement`). Superadmin › **Paiements d'abonnement** : En cours,
**Confirmer / Activer** (l'échéance avance d'un mois depuis la plus tardive de
« maintenant » et de l'échéance en cours ; une entreprise à terme est
débloquée), Échec avec motif. La section Facturation montre le dernier
paiement et ses étapes. Le pass cadeau et le sur-mesure ne demandent rien.

- `DemandeStickersTest` (9, réécrit), `PaiementAbonnementParReferenceTest` (4),
  épreuves d'abonnement redressées. Suite : 1 791 épreuves, 1 786 passantes.

---

### Lot 90 — Échec de normalisation : un point de vente non activé est dit tel quel — **TERMINÉ le 16/10/2026**

Retour du 16/10/2026 : un refus de la DGI pour **établissement non activé**
sur l'espace FNE tombait dans le message « point de vente non reconnu »,
qui invite à corriger une orthographe alors qu'il n'y a rien à corriger dans
Selflow.

`FneRejet::messageDitPointDeVenteInactif()` reconnaît le cas sur le message de
la plateforme (point de vente / établissement + inactif, désactivé, non
activé, disabled, suspendu…). Le bouton Normaliser (factures et bordereaux)
le teste **avant** la relève et la correction de nom, et rend : « le point de
vente « X » n'est pas activé sur votre espace FNE. Activez-le sur le portail
FNE, puis relancez la normalisation. Rien n'est à corriger dans Selflow. »
`FneRejet::motifLisible()` donne la même phrase dans la normalisation par lot
(écran et job). Le message de repli des factures cite désormais le motif
rendu par la plateforme. **Aucun fichier gelé touché** : la lecture se fait
sur le message consigné.

- 3 épreuves ajoutées à `CycleFneTroisCasTest`. Suite : 1 794 épreuves,
  1 789 passantes, 5 ignorées.

---

### Lot 91 — Configuration des comptes : onglet « Par article » — **TERMINÉ le 16/10/2026**

Comptabilité › Configuration des comptes : à côté de « Par type », un onglet
**Par article** dans les sections vente et achat. Chaque article montre le
compte qu'il **hérite** (type, catégorie, général, famille, défaut) et un
champ « Compte de l'article » : saisi, il devient l'exception de l'article
(rang 1 de `ImputationService`) ; vidé, l'article retourne à l'héritage
(`compte_*` à `null`). Recherche par nom ou référence. Seuls les champs
**modifiés** partent (les autres sont désactivés à l'envoi) : un catalogue de
mille articles dépasserait sinon `max_input_vars`. Classe 7 / classe 6
contrôlées ; un article d'une autre entreprise est ignoré.

Limite connue, héritée de la règle d'exception : un compte saisi qui vaut le
défaut ou celui de la famille n'est pas une exception (il ne passe pas devant
une configuration par type).

- 1 épreuve ajoutée à `ConfigurationGlobaleDesComptesTest`. Vérifié au
  navigateur (saisie, enregistrement, relecture).

---

### Lot 92 — Liaison Comptaflow : créer ou lier, exercices, déverser maintenant ou plus tard — **TERMINÉ le 16/10/2026**

Superadmin › Liaisons : « Valider » et « Lier maintenant » ouvrent une fenêtre
de liaison :

- **Créer un nouveau dossier** (comme avant : les accès Selflow ouvrent le
  compte comptable) ou **Lier à un dossier existant**, choisi dans la liste
  que Comptaflow rend (`list-companies`, « #id — nom » ; les dossiers déjà
  liés sont grisés). En liaison sur dossier existant, le provisionnement
  porte `comptaflow_company_id`, `mode: lier`, `conserver_acces: true` et
  **n'envoie ni l'adresse ni l'empreinte du mot de passe** : chaque côté garde
  ses accès d'origine, rien n'est écrasé. Si Comptaflow rattache un autre
  dossier que celui demandé, le message le dit.
- **Exercices Selflow à déverser** : années où l'entreprise a des opérations ;
  l'exercice en cours part toujours, les antérieurs cochés sont **accordés**
  (registre `DemandeExercicesAnterieurs`, le même qui commande
  `DeversementHistoriqueService`). Une demande de l'entreprise en attente est
  tranchée par ce choix ; ses années sont surlignées en jaune.
- **Déverser les écritures maintenant** (case) : coché, l'historique part
  derrière le référentiel (`DeversementHistoriqueService::lancer`) ; décoché,
  seul le référentiel part, l'historique attend le bouton des paramètres.
- La colonne « ID Comptaflow » montre le **nom** du dossier sous l'identifiant.
- La liste de Comptaflow est gardée deux minutes en cache (les échecs ne le
  sont pas) : l'écran attendait jusqu'à 5 s à chaque affichage.

Côté entreprise, **Demander la liaison** montre, s'il y a plus d'un exercice,
des cases pour cocher les exercices antérieurs à déverser ; ils deviennent une
demande d'exercices en attente.

**À faire côté Comptaflow** (hors de ce dépôt) : honorer
`comptaflow_company_id` + `conserver_acces` dans
`/api/external/companies/provision` (rattacher au dossier existant, rendre sa
clé, ne pas toucher aux utilisateurs).

- `LiaisonComptaflowChoixTest` (5). Suite : 1 800 épreuves, 1 795 passantes.

---

### Lot 93 — Mise hors ligne de la plateforme depuis le superadmin — **TERMINÉ le 16/10/2026**

Superadmin › Pannes & assistance : une carte **Selflow est en ligne / hors
ligne** avec le bouton **Mettre hors ligne** (message facultatif, ex. « retour
vers 14 h ») et **Remettre en ligne**. Réservé à l'habilitation
`administration_interne`.

Hors ligne, `BloquerSiHorsLigne` (groupes `web` et `api`) renvoie à tous —
sauf aux superadministrateurs — la page `errors/hors-ligne` en **503**
(`Retry-After: 600`) : « Maintenance évolutive en cours — ne vous inquiétez
pas », vos données sont intactes, vos pièces normalisées restent valables,
le message du superadmin, le **téléphone et le courriel de l'assistance**, un
bouton Réessayer et un rechargement automatique toutes les 2 minutes. L'API
répond 503 en JSON. La **connexion** reste ouverte, sans quoi personne ne
pourrait rallumer.

L'état est un fichier (`storage/framework/selflow-hors-ligne.json`), pas une
ligne en base : lu à chaque requête pour le prix d'un `is_file`, et
disponible même si la base tombe. En urgence sans écran :
`rm storage/framework/selflow-hors-ligne.json` rallume.

- `MiseHorsLigneTest` (2). Suite : 1 802 épreuves, 1 797 passantes.

---

### Lot 94 — Performance et sécurité (audits du 16/10/2026) — **TERMINÉ le 16/10/2026**

Deux audits menés le 16/10/2026 : performance (pages mesurées, requêtes
comptées) et sécurité (code relu, requêtes d'attaque jouées en local avec
`APP_ENV=production`, `APP_DEBUG=false`). **Aucune faille critique**. La
production n'a pas pu être sondée depuis le conteneur (proxy).

**Sécurité, corrigé :**
- **HSTS** (`Strict-Transport-Security: max-age=31536000; includeSubDomains`)
  sur toute réponse HTTPS (`AjouterEntetesSecurite`).
- **Cookie de session `Secure` par défaut** dès que `APP_URL` est en https
  (`config/session.php`) ; `SESSION_SECURE_COOKIE` reste prioritaire.
- **Jeton d'API mobile** : seule son **empreinte SHA-256** est gardée en base ;
  un ancien jeton en clair est reconnu puis remplacé par son empreinte (pas de
  reconnexion forcée) ; une empreinte présentée comme jeton est refusée.
  `jeton_api` ajouté à `Utilisateur::$hidden`.
- **OAuth Google** : `stateless()` retiré — le paramètre `state` est vérifié
  (plus de connexion forcée par CSRF).
- **Scripts de débogage retirés de la racine** (`check_*.php`, `scratch_*.php`,
  `seed_mega.php`, `seed_tiers_data.php`, `temp_inspect_fne.php`,
  `update_fiscal.php`).
- `public/.htaccess` refuse `.env`, `.git`, `*.sqlite`, `*.log`, `*.bak`,
  `*.sql` même si la racine web était mal posée.

**Sécurité, constaté sûr** : `/.env`, `/.git/config`, journaux, `vendor`,
base SQLite, traversées `../` et `%2f` → 404/403 ; IDOR inter-entreprises →
404 ; admin vers `/superadmin` → 403 ; API sans jeton et `external/*` sans
secret → 401 ; pas d'injection SQL pilotée par l'utilisateur ; CSRF partout ;
connexion limitée à 5/min ; aucune trace technique affichée en production.

**Sécurité, reste à faire (moyen terme)** : CSP à nonces (aujourd'hui
`unsafe-inline`/`unsafe-eval`, imposé par le JS en ligne des vues) ; secret
`external/*` par entreprise.

**Performance, corrigé :**
- `public/.htaccess` : **gzip** (`mod_deflate`) et **durées de cache**
  (`mod_expires`) — une page de 100-190 Ko passe à 20-40 Ko, la caisse de
  ~1,9 Mo à ~70 Ko pour 800 articles.
- `FournisseurDeServicesModules` ne recharge plus les 396 routes quand elles
  sont en cache : `php artisan optimize` sert enfin.
- Le **nombre de points de vente** n'est plus compté 3 à 9 fois par page
  (`Entreprise::nombreDePointsDeVente()`, mémoire de requête oubliée à la
  création/suppression d'un point de vente).
- `VerrouConfigurationService` n'interroge plus `information_schema` à chaque
  affichage (mémoire par processus).
- **Enregistrement d'une vente** : les articles sont lus une fois au lieu de
  trois fois par ligne.
- Courriels : délai SMTP borné à 5 s (`MAIL_TIMEOUT`), au lieu d'attendre
  jusqu'à 60 s un serveur muet.
- Liste des dossiers Comptaflow en cache 2 min (lot 92).

**Performance, à faire sur le serveur** (aucun code ne le remplace) :
`.env` : `CACHE_STORE=file`, `SESSION_DRIVER=file` (la limitation de débit et
la session écrivaient en base à chaque clic), `QUEUE_CONNECTION=database`,
`LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true` ; puis `composer install
--no-dev -o --classmap-authoritative`, `php artisan optimize`,
`php artisan storage:link` ; vérifier OPcache ; espacer le scraper FNE (15-30
min) s'il est actif.

**Différé** : caisse paginée (n'afficher que 60 articles et chercher le reste)
— le gzip règle le transfert, le rendu reste proportionnel au catalogue ;
courriels B2B et stickers en file d'attente.

- `DurcissementSecuriteTest` (4). Suite : 1 806 épreuves, 1 801 passantes.

---

### Lot 95 — Montants Selflow / Comptaflow : analyse et correctifs — **TERMINÉ le 16/10/2026**

Signalement : des montants de centaines de milliards dans Comptaflow après la
liaison. **Analyse** : la liaison ne multiplie rien. Elle envoie
`(float) $ecriture->debit` et `credit` tels quels, avec une clé d'idempotence
(`cle_selflow`) qui empêche le doublon. Les montants sont déjà énormes **dans
Selflow** : 167 090 052 100 F de chiffre d'affaires pour 32 factures, soit un
panier moyen de 5,2 milliards, et une facture du 24/09 à environ 39,3
milliards TTC (33,27 milliards HT × 1,18). Comptaflow affiche 211,6 milliards
au débit, soit la facturation plus les règlements, ce qui reste du même ordre.

Deux défauts réels de Selflow ont été trouvés :

1. **Modifier une facture ne corrigeait pas sa comptabilité.** Les lignes, le
   stock et la trésorerie étaient refaits, mais pas les écritures : une facture
   saisie trop haut puis corrigée restait trop haute dans les livres et dans
   Comptaflow. Corrigé : `ComptabiliteService::contrePasserLaVente()`
   contre-passe les opérations de facturation et de règlement de la pièce
   (type `ContrePassationVente`, jamais deux fois), puis les écritures sont
   repassées sur les montants corrigés, à la date de la facture. Les
   contre-passations partent chez Comptaflow comme le reste.
2. **La trésorerie ne s'accorde pas avec les ventes** : 555 milliards
   encaissés pour 167 milliards facturés. Les mouvements orphelins ou
   encaissés deux fois sont à identifier sur les données de production.
   Nouvelle commande, en lecture seule :
   `php artisan selflow:diagnostic-montants "DC-KNOWING CGA"`. Elle donne :
   - les 10 plus grosses factures, avec la quantité et le prix maximum ;
   - les mouvements de trésorerie sans pièce ;
   - les factures encaissées au-delà de leur montant ;
   - les factures dont la classe 7 comptabilisée diffère du HT ;
   - le débit par statut Comptaflow.

**Valeurs d'origine** : chaque ligne déversée porte maintenant
`numero_saisie_original`, `compte_tiers_original`, `compte_debit_original` et
`compte_credit_original`. Comptaflow peut ainsi afficher les valeurs Selflow
sous les siennes. Aujourd'hui, seuls les comptes généraux le sont.

**Reste à faire** : les factures déjà corrigées avant ce lot gardent leurs
anciennes écritures. On les repère avec le diagnostic (section 3) ; les
reprendre se fait par une modification sans changement, qui contre-passe et
repasse.

- `ModificationFactureEcrituresTest` (1). Suite : 1 807 épreuves, 1 802 passantes.

---

### Lot 96 — Trésorerie plafonnée au dû — **TERMINÉ le 16/10/2026**

Le diagnostic lancé en production sur DC-KNOWING CGA a donné ceci.

- **La liaison est juste** : le débit déversé (`synced`) vaut
  211 642 049 049 F, soit exactement le « Total débit » de Comptaflow.
- **95 % du chiffre d'affaires vient de 4 factures d'essai** du 24/09
  (VTE-240926-001 à 004) : prix unitaire de 7 milliards, ≈ 158,5 milliards
  TTC à elles quatre. Il n'y a que des données de test.
- **La trésorerie (555 milliards) dépassait les factures (167 milliards)**
  parce que le **montant tendu par le client** entrait tel quel en caisse.
  VTE-240926-012 : 59 millions dus, 500 milliards « encaissés » ; 004 :
  39,3 milliards dus, 50 milliards. Le même défaut, à petite échelle (la
  monnaie rendue), touche 10 factures. La comptabilité, elle, retenait le dû :
  trésorerie et compta ne s'accordaient plus.

**Corrigé** : `TresorerieJournal::plafonnerALaPiece()`, à la création de
tout mouvement. Un encaissement rattaché à une pièce de vente ne dépasse pas
ce qui reste dû sur elle ; la différence est la monnaie rendue. Le solde
cumulé suit. Un seul endroit couvre la caisse, la modification, l'API
mobile, les créances, les commandes et le B2B.

**Reprise des données** : `php artisan selflow:corriger-tresorerie
"<entreprise>"` montre les encaissements à ramener au dû ; avec
`--appliquer`, elle les corrige et recalcule le solde cumulé de chaque point
de vente. Le diagnostic liste aussi les opérations déséquilibrées.

- 2 épreuves ajoutées. Suite : 1 809 épreuves, 1 804 passantes.

---

### Lot 97 — Annulation en fenêtre, facture annulée en rouge, reprise des écritures — **TERMINÉ le 16/10/2026**

- **Fenêtre d'annulation** centrée dans la page, au lieu de la boîte du
  navigateur, avec un motif obligatoire. Comptabilité fermée : « Le stock sera
  réinjecté. » seulement, sans parler d'écritures ; même règle pour le message
  de confirmation.
- **Facture annulée en rouge** : ligne rouge, statut « Annulée » en rouge (il
  s'affichait « Avance »), et sous l'action « Annulée », le **motif**. Le
  document affiche un bandeau « FACTURE ANNULÉE — Motif : … » ; le statut est
  en rouge (`Vente::motifAnnulation()`, lu sur l'avoir interne). Le bloc de
  certification n'est pas touché.
- **Les deux opérations déséquilibrées de la production** (VTE-250926-003,
  4 000 F d'écart ; ACH-240926-005, 1 180 F) viennent d'écritures passées par
  une version antérieure. Nouvelle commande
  `php artisan selflow:recomptabiliser "<entreprise>" <pièce> [--appliquer]`.
  - Une opération déséquilibrée, jamais partie chez Comptaflow, est supprimée.
  - Les autres sont contre-passées (`ComptabiliteService::contrePasserLaPiece`,
    généralisée aux achats).
  - Les écritures sont ensuite repassées sur la pièce et sur ce que la
    trésorerie a réellement encaissé ou décaissé.
  - Une pièce normalisée n'est pas modifiée.
- La trésorerie de production a été reprise par `selflow:corriger-tresorerie`
  (510,7 milliards ramenés au dû).

- 3 épreuves ajoutées. Suite : 1 812 épreuves, 1 807 passantes.

---

### Lot 98 — Remise globale des achats, rayons des seuls métiers ajoutés, sur mesure payé par référence — **TERMINÉ le 16/10/2026**

- **ACH-240926-005 restait déséquilibrée après reprise** (59 000 au débit,
  57 820 au crédit). Cause : `ventilationAchat()` ignorait la **remise
  globale**. La charge et la TVA déductible restaient au brut, le
  fournisseur était crédité au net. Corrigé : même rapport qu'à la vente,
  et la TVA retenue est celle de la pièce. Toute facture d'achat avec une
  remise globale était touchée. En production, relancer
  `selflow:recomptabiliser "DC-KNOWING CGA" ACH-240926-005 --appliquer`
  après le déploiement.
- **Configuration › rayons** : quand on ajoute un métier, l'étape 4 ne
  propose que les rayons des métiers **nouveaux** ; ceux déjà en place sont
  au catalogue. L'étape 5 (prix, stock) ne montre que les articles qui
  viennent d'arriver. Les numéros de compte suivent la case
  « Comptabilité » cochée à l'étape 3.
- **Facturation › Sur mesure › Renouveler** ouvre aussi le paiement par
  référence : opérateur, référence, et **montant convenu dans le devis**
  saisi par le client. Le paiement arrive au superadmin (Paiements
  d'abonnement), qui le confirme. Solo, Business et Premium l'avaient
  déjà (lot 89).

- 3 épreuves ajoutées. Suite : 1 815 épreuves, 1 810 passantes.

---

### Lot 99 — URGENT : erreur 1062 sur le code de lettrage à l'encaissement — **TERMINÉ le 16/10/2026**

En production, chez « poissonnerie entente », une vente comptant tombait en
erreur : `Duplicate entry '21-S' for key 'lettrages_entreprise_id_code_unique'`.
`LettrageService::prochainCode()` calculait le code suivant à partir du
**nombre** de lettrages (+1). Dès qu'un lettrage avait été défait, ce nombre
baissait et le code retombait sur un code existant. Le lettrage d'office qui
suit chaque règlement (`lettrerLaPiece`) faisait alors échouer **toute la
vente**.

Corrigé :
- le code suit désormais le **plus grand code posé** (A=1 … Z=26, AA=27…),
  puis avance jusqu'à un code libre ;
- `lettrerLaPiece` attrape aussi une erreur de base : le lettrage d'office
  ne fait plus jamais échouer un encaissement, le lettrage manuel reste
  possible.

- 1 épreuve. Aucune migration.

---

### Lot 100 — Corbeille des entreprises + suppression instantanée — **TERMINÉ le 16/10/2026**

En production, supprimer une entreprise dépassait cinq minutes et le navigateur
rendait la main avant la fin : l'effacement suivait toutes les dépendances du
schéma **dans la requête**, et l'introspection d'`information_schema` (lente sur
le MySQL mutualisé) se refaisait à chaque fois.

- **Supprimer = mettre en corbeille**, instantané : `corbeille_le` est daté,
  l'entreprise quitte les listes, ses utilisateurs passent « inactif » et
  n'entrent plus (`VerifierEntrepriseActive`).
- **Corbeille** (Superadmin › Corbeille, paginée) : chaque entreprise avec les
  jours restants avant effacement, **Restaurer** (rouvre l'entreprise et ses
  utilisateurs) et **Effacer** ; **Vider la corbeille** en haut.
- **Effacement réel en arrière-plan** (`EffacerEntreprise`, file) : retiré de
  la requête, atomique, rejouable. Le graphe des dépendances est mis en
  cache par processus (fin des cinq minutes).
- **Purge planifiée** : `selflow:purger-corbeille` chaque jour à 3 h 30 efface
  les entreprises en corbeille depuis plus de 30 jours.

Migration `2026_10_16_000002` (colonnes `corbeille_le`, `corbeille_par`).

- `CorbeilleEntreprisesTest` (5) ; `SuppressionEntrepriseTest` mis à jour.
  Suite : 1 821 épreuves, 1 816 passantes.

---

### Lot 101 — Pannes : deux onglets (ouvertes / corrigées), paginées — **TERMINÉ le 16/10/2026**

Superadmin › Pannes & assistance : une panne corrigée ne disparaît plus, elle
passe dans l'onglet **Corrigées** (date et auteur de la correction). Deux
onglets avec compteurs, **Ouvertes** et **Corrigées**, chacun paginé (20 par
page). Si une panne corrigée se reproduit, elle revient dans Ouvertes.

Mise hors ligne : le **message affiché aux utilisateurs** est maintenant visible
et modifiable pendant la coupure (« Mettre à jour le message »), sans rallumer.

- `RegistreDesPannesTest` (+1). Suite : 1 822 épreuves, 1 817 passantes.

---

### Lot 102 — Accès immédiat à l'inscription, avis « compte en cours d'activation » — **TERMINÉ le 16/10/2026**

Dès qu'une entreprise saisit la référence de son paiement (à l'inscription
comme dans Facturation), elle entre dans la plateforme — rien n'est bloqué,
`estATerme` ne ferme qu'à l'échéance passée. Un bandeau la rassure sur chaque
écran (`partials/avis-activation`) : « Votre compte est en cours d'activation.
Vous pouvez déjà travailler. Votre paiement (réf. …) est en cours de
vérification — l'activation complète intervient dès que DC-Knowing le confirme,
en général sous 5 minutes. » Il disparaît de lui-même une fois le paiement
confirmé (Superadmin › Paiements d'abonnement).

- `PaiementAbonnementParReferenceTest` (+1). Suite : 1 823 épreuves, 1 818 passantes.

---

### Lot 103 — Alertes superadmin : courriel multi-destinataires + WhatsApp — **TERMINÉ le 16/10/2026**

`AlerteSuperadminService::alerter($type, $sujet, $corps)` : un seul point
d'envoi pour ce que DC-Knowing doit savoir sans ouvrir l'application —
**création d'entreprise, demande de stickers, paiement reçu, panne, attaque**.
Ne lève jamais : une alerte qui échoue ne fait pas échouer l'action.

- **Destinataires réglables** dans Pannes & assistance (plus en dur) :
  courriels des alertes (un par ligne), numéros WhatsApp, et l'URL d'un relais
  WhatsApp. À défaut de courriels configurés, les adresses du cabinet
  (`it.dcknowing@gmail.com` corrigée) restent destinataires.
- **Courriel** : à tous les destinataires.
- **WhatsApp** : POST au relais configuré (API Meta, Twilio ou pont
  auto-hébergé) avec le message et les numéros ; sans relais, l'alerte est
  journalisée — WhatsApp n'a pas d'envoi direct depuis un serveur.
- Événements branchés : l'alerte de panne (remplace les adresses en dur du
  gestionnaire d'erreurs), l'inscription, la demande de stickers, le paiement
  d'abonnement.

- `AlerteSuperadminTest` (5). Suite : 1 828 épreuves, 1 823 passantes.

**À faire côté exploitation** : pour WhatsApp, renseigner l'URL d'un relais
(Meta WhatsApp Cloud API, Twilio, ou un pont). Les numéros fournis
(+225 07 67 13 19 93, +225 01 70 51 89 67) sont enregistrés comme destinataires.

---

### Lot 104 — Maintenance & traçabilité : trafic, KPI, graphe, blocage d'IP — **TERMINÉ le 16/10/2026**

Nouvelle section Superadmin › **Maintenance & traçabilité** (habilitation
`administration_interne`).

- **Journal du trafic** : `JournaliserVisite` enregistre chaque requête web
  (IP, page, statut, durée, compte, entreprise, session) après la réponse,
  sans ralentir la page, sauf celles du superadministrateur. Désactivable
  (« Mettre en pause »). Table `visites`, purgée au-delà de 30 jours
  (`selflow:purger-visites`, planifiée).
- **KPI (24 h)** : requêtes, visiteurs (IP), comptes connectés, entreprises
  actives, temps moyen, erreurs 5xx, refus (401/403/429).
- **Graphe** des requêtes par heure (24 h), en direct (actualisation auto 20 s).
- **Pages les plus consultées** (7 j) avec le temps moyen.
- **Activité par adresse IP** (24 h) : requêtes, pages distinctes, erreurs,
  dernière vue ; la fiche d'une IP donne ses pages, le **temps estimé par
  page** (écart entre requêtes, approximation des journaux serveur) et le
  journal détaillé.
- **Blocage d'IP** : `BloquerIpInterdite` (en tête des deux groupes) répond
  **403** à une IP bloquée, avant toute route — elle ne voit plus rien, ni
  l'URL. Bloquer / débloquer depuis la page ; une alerte part au blocage.
  Table `ip_bloquees`, liste en cache, lecture jamais bloquante.

Migration `2026_10_16_000003`.

- `TracabiliteTest` (5). Suite : 1 833 épreuves, 1 828 passantes.

**Note défense (demande du 16/10)** : pas de « contre-attaque ». Riposter
contre une IP est illégal et frappe souvent des tiers dont l'adresse est
usurpée. La défense tient en : page de maintenance (hors ligne), blocage d'IP,
limitation de débit déjà en place, alertes, et signalement à l'hébergeur et au
CERT national. C'est ce qui est outillé ici.

---

### Lot 105 — Traçabilité par entreprise (audit : qui, quoi, quand, d'où) — **TERMINÉ le 16/10/2026**

Deuxième onglet de Maintenance & traçabilité : **Traçabilité par entreprise**.
Le journal d'audit (`journal_audit`, déjà alimenté par le trait
`JournaliseActions` dans onze modules) gagne une colonne `entreprise_id`,
renseignée à l'écriture et rétro-remplie depuis l'utilisateur de chaque ligne.

L'écran liste chaque action — création, modification, suppression,
normalisation, annulation… — avec **qui** (nom, courriel, rôle), **quand**
(à la seconde), **d'où** (adresse IP), l'entreprise et la pièce concernée.
Filtres : entreprise, action, période ; paginé (40 par page). Libellés
humanisés (`creation_vente` → « Création — Vente »).

Migration `2026_10_16_000004`.

- `AuditParEntrepriseTest` (2). Suite : 1 835 épreuves, 1 830 passantes.

---

### Lot 106 — Annulation de facture : deadlock 1213 en production — **TERMINÉ le 16/10/2026**

**Constat (poissonnerie EDEN, caisse).** `POST caissier/ventes/{uuid}/annuler`
tombait en `SQLSTATE[40001] 1213 Deadlock` sur
`select * from stocks where produit_id = 20265 and point_de_vente_id = 38 … for update`,
dans `etablirUnAvoirTotal()` appelée par `annuler()`.

**Cause.** L'annulation numérote l'avoir, insère la pièce et ses lignes, puis
verrouille les fiches de stock une à une. Une vente encaissée au même instant
sur le même site tient ces verrous dans un autre ordre : MySQL sacrifie l'une
des deux transactions. C'est un incident de concurrence normal en InnoDB ;
l'anomalie était de ne pas le rejouer — `DB::transaction()` ne retente que si
on lui donne un nombre de tentatives, et seulement au niveau le plus haut.

**Correctif.** Trois tentatives sur la transaction d'`annuler()` et sur celle
d'`etablirUnAvoirTotal()` (qui est de premier niveau quand l'avoir total est
établi directement). Rejouer est sans risque : rien ne sort de la base dans
ces transactions — aucun appel à la DGI, la normalisation est hors du
périmètre de l'annulation (une facture normalisée ne s'annule pas). La
création de vente, qui peut appeler la FNE, n'a **pas** reçu de rejeu.

- `AnnulationFactureTest` et suites voisines : vertes.

---

### Lot 107 — Normalisation automatique décochée par défaut ; audit paginé par 20 — **TERMINÉ le 16/10/2026**

**Normalisation.** Une entreprise qui naît — inscription, connexion Google,
création par le superadmin, synchronisation externe — reçoit
`Entreprise::REGLAGES_DE_DEPART` : `normalisation_auto_factures` et
`normalisation_auto_recus` à **faux**. La case des paramètres s'affiche
décochée quand la colonne est vide. Les entreprises déjà en service gardent
leur réglage, et la colonne garde son défaut en base : les changer d'office
aurait suspendu la certification de caisses qui tournent.

Hors périmètre gelé : c'est un réglage de l'entreprise qui décide *quand*
envoyer, ni le payload ni les colonnes `fne_*` ne bougent.

**Audit.** La traçabilité par entreprise passe à 20 lignes par page, avec un
bandeau « Actions x à y sur N — page p / P » et la pagination en haut comme
en bas.

- `NormalisationAutomatiqueTest` (+1), `TracabiliteTest` (+1). Suite :
  1 837 épreuves, 1 832 passantes, 5 ignorées.

---

### Lot 108 — La facture s'ouvre dès la vente ; « Annuler » devient une habilitation — **TERMINÉ le 18/10/2026**

**Constat.** Après l'enregistrement, la vente renvoyait à la liste des
factures. Le vendeur qui n'avait que « Nouvelle vente » tombait sur un refus
et ne pouvait pas imprimer la pièce du client devant lui. Le bouton
« Annuler » suivait « Factures vente » : tenir la liste suffisait pour
réinjecter du stock et contre-passer.

**La facture à l'écran.** L'enregistrement dépose `piece_a_imprimer` en
session ; le gabarit ouvre alors une fenêtre au centre avec la pièce dans un
cadre et quatre boutons : Facture, Ticket, Imprimer et Fermer. Le cadre charge la pièce en
mode `?integre=1` : sans menu, sans barre, sans visite guidée, sans lien
« Retour aux factures ». Qui tient la liste y revient avec la fenêtre
ouverte, et qui ne la tient pas revient à l'écran de vente.

**Le droit d'imprimer.** `Habilitations::AUSSI_OUVERTES_PAR` ouvre
`imprimer`, `ticket`, `pdf` et `ticket.pdf` à « Nouvelle vente » ; le
middleware et les menus passent par `Habilitations::autorise()`. Le
contrôleur (`verifierLAccesALaPiece`) limite alors l'accès **aux ventes de
l'utilisateur** : 404 sur celles d'un collègue.

**Annuler.** Nouvelle case `ventes_annuler` (« Annuler une facture vente »)
au catalogue : elle s'affiche d'elle-même dans l'onglet des habilitations.
La route `ventes.annuler` l'exige, et le bouton ne s'affiche qu'à qui l'a.
**Elle n'est accordée à personne d'office** : seul l'administrateur
d'entreprise, qui a tout, annule encore. Il coche la case pour les autres.

Hors périmètre gelé : les blocs de certification des vues de facture ne
bougent pas (seul le bouton « Retour » du ticket se masque en mode intégré).

- `ImpressionDepuisLaVenteTest` (5). Suite : 1 842 épreuves, 1 837
  passantes, 5 ignorées.

---

### Lot 109 — Supprimer un administrateur interne : « Class Auth not found » — **TERMINÉ le 19/10/2026**

**Constat (production).** `DELETE superadmin/admins/{uuid}` : `Class
"App\Modules\Admin\Controleurs\Auth" not found` à `SuperadminControleur:711`.
La façade n'était pas importée. Un balayage de `app/` sur vingt façades n'a
trouvé aucun autre cas : les autres occurrences sont des commentaires.

**Correctif.** L'import est ajouté. L'écran refuse aussi désormais (404) de
supprimer un compte qui n'est pas superadministrateur : il ne gère que
l'administration interne.

- `SuppressionAdminInterneTest` (3).

---

### Lot 110 — Reçu lisible ; « le volet Stock ne s'affiche pas » — **TERMINÉ le 19/10/2026**

**Reçu.** Le client trouvait la police trop petite. Elle passe de 12 à 14 px
à l'écran, de 7,5 à 9 pt dans le PDF, et les autres tailles suivent. La
hauteur du ticket PDF est recalculée en conséquence. Le bloc de
certification n'a pas bougé.

**Volet Stock.** Le menu montre « Stock » si le module est ouvert pour
l'entreprise **et** si l'utilisateur en a le droit. La matrice du personnel
était écrite en dur : elle affichait une colonne « Stock » cochée même quand
le module était fermé, et la case n'ouvrait rien. Elle suit maintenant le
catalogue réduit aux modules ouverts (`Habilitations::pourLEntreprise`). Un
encadré (`partials/modules-fermes`) nomme les modules fermés et dit où les
ouvrir. Il s'affiche aussi au-dessus des cases d'habilitation.

**Diagnostic en production.** `php artisan selflow:diagnostic-acces
<courriel>` dit, volet par volet, si le module est ouvert, si le droit est
coché, et ce qui manque. La commande travaille en lecture seule.

- `VoletStockEtRecuTest` (3).

---

### Lot 111 — Soldes de départ des clients et des fournisseurs — **TERMINÉ le 19/10/2026**

**Demande client.** Saisir ce que les clients devaient, et ce qu'on devait
aux fournisseurs, avant l'arrivée sur Selflow. Le solde doit se déduire au
fil des règlements.

**Modèle.** Une table `soldes_initiaux` (migration `2026_10_19_000001`)
contient un solde par tiers et par sens, et une référence `SD-C-000012` ou
`SD-F-000007`. Le réglé se lit dans la trésorerie sous cette référence, et le
reste par différence.

**Écran.** La page Créances gagne, dans chaque onglet, une section
« Soldes de départ » avec :

- trois KPI : solde initial, réglé, reste ;
- un formulaire : choisir le tiers d'abord, puis le montant, la date et un
  libellé ;
- la liste des soldes.

Le solde entre aussi dans les pièces du tiers : le bouton « Enregistrer
Règlement » le propose sous le nom « Solde de départ ».

**Règlement.** Il passe en trésorerie (encaissement ou décaissement), sous
verrou, sans dépasser le reste. Quand la comptabilité est ouverte, il
produit l'écriture caisse ou banque contre le compte du tiers
(`ComptabiliteService::genererEcritureReglementSoldeInitial`). Le solde
lui-même ne s'écrit pas : c'est un à-nouveau, que le cabinet porte dans
Comptaflow.

**Règles.**

- Un solde corrigé ne descend pas sous ce qui est réglé.
- Un solde déjà réglé, même en partie, ne se supprime plus.
- Un tiers d'une autre entreprise est refusé.

- `SoldesDeDepartTest` (5).

---

### Lot 112 — KPI des factures vente et achat — **TERMINÉ le 19/10/2026**

Au-dessus des listes de factures, quatre cartes donnent le nombre et le
montant TTC, sur la période, le site et les dates affichés :

- **Ventes** : vendues, hors annulées ;
- **Annulées** ;
- **Normalisées** ;
- **Non normalisées**.

Les avoirs, les devis et les bons de commande n'ont pas de KPI. Côté achats,
seul le bordereau se normalise : « Non normalisés » compte les bordereaux en
attente. Le partial est `partials/kpi-factures`.

- `KpiDesFacturesTest` (3).

---

### Lot 113 — Superadmin : Switch entreprise (assistance) — **TERMINÉ le 19/10/2026**

**Page `superadmin/switch`** (droit `gestion_entreprises`, lien
« Switch entreprise » sous Supervision). Elle comprend :

- quatre KPI : entreprises hors corbeille, actives, bloquées, utilisateurs ;
- une recherche par entreprise, nom ou courriel, et un filtre de statut ;
- le tableau paginé des entreprises.

« Accéder » ouvre le compte de l'administrateur principal. Le bouton
« utilisateurs » déplie les membres, chacun avec « Se connecter ».

**Incarnation.** Le compte est ouvert avec `Auth::login`, et la session
garde `incarnation` : le superadmin d'origine, l'entreprise, le membre. Un
bandeau violet reste affiché sur toutes les pages, avec « Revenir au
superadmin ». La route de retour est `assistance.quitter`, hors du groupe
superadmin ; elle refuse quiconque n'a pas d'incarnation ouverte.

**Garde-fous.**

- On n'incarne pas un superadministrateur, ni une entreprise en corbeille.
- L'entrée et la sortie s'écrivent au journal d'audit de l'entreprise, au
  nom du superadmin.
- Chaque action faite pendant l'assistance porte `_assistance_par` dans le
  journal.
- Le changement de mot de passe forcé du client n'est pas imposé au
  superadmin.

- `SwitchEntrepriseTest` (6). Suite : 1 862 épreuves, 1 857 passantes,
  5 ignorées.

---

### Lot 114 — Le point de vente actif commande ce qu'on saisit — **TERMINÉ le 19/10/2026**

**Constat.** « Le point de vente activé ne doit pas servir qu'à
normaliser. » Les écrans lisaient le site de trois façons :

- la session ;
- l'affectation de la fiche ;
- à défaut, le premier site de l'entreprise.

Un membre affecté au dépôt pouvait viser un autre site par le formulaire
(`point_de_vente_id`) ou en en activant un autre. La barre latérale
affichait l'affectation de la fiche, même quand ce n'était pas le site que
les écrans utilisaient.

**Règle.** Un nouveau middleware, `ImposerLeSiteDeTravail` (groupe web),
s'applique à tous les écrans.

- **Membre affecté** : `Utilisateur::estAffecteAUnSite()` couvre le
  caissier et le responsable de point de vente qui ont un site.
  - La session porte toujours son site.
  - Un `point_de_vente_id` ou un `site_id` qui en désigne un autre est
    ramené au sien. Les entrées en stock, l'inventaire, les ventes et les
    encaissements restent donc sur son dépôt.
  - Activer un autre site lui est refusé.
  - Les administrateurs principal et secondaire choisissent le site qu'ils
    activent.
- **Site actif hors entreprise** : il est oublié. C'est le cas après un
  changement de compte.

**Affichage.** La barre latérale et le titre montrent le site **actif**,
non l'affectation de la fiche. Sans site actif, un bloc cliquable
s'affiche :

- « Activer un point de vente » mène à la page des points de vente ;
- « Créer un point de vente », s'il n'y en a aucun, ouvre directement la
  fenêtre de création ;
- sans le droit de gérer les points de vente, le bloc dit « Demandez à
  l'administrateur ».

- `SiteDeTravailTest` (6). Suite : 1 868 épreuves, 1 863 passantes,
  5 ignorées.

---

### Lot 115 — Point de vente cliquable ; sites au Switch ; fiche d'entreprise ; diagnostic du stock par site — **TERMINÉ le 19/10/2026**

**Barre latérale.** Le bloc du point de vente actif devient un lien vers la
page des points de vente, avec la mention « Changer de point de vente ». Il
reste figé pour un membre affecté à un site, pour l'aperçu et pour qui n'a
pas le droit de gérer les points de vente.

**Switch.** Une colonne « Points de vente » s'ajoute au tableau. Elle donne
le nombre de sites et trois noms au plus ; au-delà, « … » ouvre la fiche.
Le volet des utilisateurs indique le point de vente de chacun.

**Fiche d'entreprise** (`superadmin.switch.entreprise`). Elle réunit :

- le dossier : NCC, régime, RCCM, adresse, offre, comptabilité, modules ;
- chaque point de vente : lieu, membres affectés, articles en stock,
  entrées de stock, factures, chiffre ;
- les utilisateurs, chacun avec « Se connecter » ;
- le bouton « Accéder à son espace ».

**Les entrées passées sont-elles restées sur leur site ?** Avant le
lot 114, une saisie allait au site activé en session. Elle n'allait
ailleurs que dans deux cas :

- un administrateur sans site actif : l'entrée allait au site de sa fiche,
  ou au premier site de l'entreprise ;
- un membre affecté qui choisissait un autre site dans le formulaire, ou en
  activait un autre.

Le lot 114 ferme le second cas. Il ne déplace rien de l'historique.
`php artisan selflow:diagnostic-stock-sites <entreprise>` (lecture seule)
fait deux choses :

- il donne, site par site, les entrées et leurs auteurs ;
- il nomme les mouvements passés par un membre affecté hors de son site,
  transferts exclus.

Un écart se corrige par un transfert, décidé par le gérant.

- `SwitchEntrepriseTest` (+2), `SiteDeTravailTest` (+3). Suite :
  1 873 épreuves, 1 868 passantes, 5 ignorées.

---

### Lot 116 — Qui est connecté ; chaque point de vente voit ses articles — **TERMINÉ le 20/10/2026**

**Présence (fiche d'entreprise du Switch).** Deux colonnes s'ajoutent :

- **Connecté** : pastille verte « En ligne » si une requête est passée
  dans les 5 dernières minutes, rouge « Hors ligne » sinon ;
- **Dernière connexion** : la durée de la dernière session, de la première
  à la dernière requête, et « vu il y a… ».

La source est le journal du trafic (lot 104). À défaut, c'est la dernière
ouverture de session du journal d'audit. Les requêtes faites en assistance
ne s'y écrivent plus : elles feraient paraître le client « en ligne » à la
place du superadmin.

**Articles par site — constat.** Le catalogue est celui de l'entreprise,
mais la création d'un article ouvrait une fiche de stock à zéro sur
**tous** les sites. Aucun écran ne filtrait par site :

- la caisse, l'écran Stock et le catalogue de chaque magasin montraient les
  articles des autres ;
- les alertes de rupture d'un site comptaient des articles qu'il n'avait
  jamais tenus.

**Correctif.**

- **Le modèle.** La colonne `stocks.reference` (migration
  `2026_10_20_000001`) dit si l'article est référencé sur le site. Le scope
  `Produit::visiblesAuSite($site)` retient les articles référencés sur ce
  site, les services, et les articles qui n'ont de fiche nulle part (imports
  anciens).
- **Où il s'applique.** Caisse et modification de vente, grille par
  catégorie, Stock, inventaire, péremptions, alertes du tableau de bord,
  catalogue.
- **Le catalogue entier.** L'administrateur peut l'afficher (« voir tout le
  catalogue de l'entreprise ») ; un membre affecté à un site, non.
- **Comment un article arrive sur un site.**
  - Un article créé n'est référencé que sur le site actif.
  - Un mouvement sur un site (entrée, transfert, inventaire) l'y référence.
  - L'écran d'entrée de stock reste ouvert à tout le catalogue : c'est par
    là qu'un article arrive sur un nouveau site.
- **La fiche article.** Le bloc « Stock par site » montre tous les sites,
  avec « Proposer sur ce site » ou « Retirer de ce site ». On ne retire pas
  un article qui a encore du stock sur le site.
- **Reprise de l'existant.** Une fiche reste référencée si elle porte une
  quantité ou si un mouvement y est passé. Un article qui n'a encore servi
  nulle part reste référencé partout.

- `ArticlesParSiteTest` (7), `SwitchEntrepriseTest` (+1). Suite :
  1 881 épreuves, 1 876 passantes, 5 ignorées.

---

### Lot 117 — « Voir la dernière facture » ; page d'accès refusé ; stock par site revérifié — **TERMINÉ le 20/10/2026**

**Constat.** Sur `caissier/ventes/nouvelle`, « Voir les ventes » menait le
caissier sans « Factures vente » à la page brute « 403 Accès refusé ».

**Correctif.**

- **Le bouton.** Qui n'a pas la liste voit « Voir la dernière facture »
  (`ventes.derniere`, droit `nouvelle_vente`). Le lien ouvre sa dernière
  pièce dans la fenêtre d'impression du lot 108. S'il n'en a aucune, un
  message le dit.
- **La page d'accès refusé.** `errors/403` remplace la page brute : un
  message clair, « Revenir en arrière » et « Retour à l'accueil ». L'accueil
  suit le rôle ; sans tableau de bord, c'est le profil.
- **La barre du caissier.** La section s'appelle « Ventes », et non plus
  « Caisse ».

**Stock par site, revérifié.** Les écrans et les API ont été repassés un à
un :

- Caisse, Stock (admin et caissier), mouvements, inventaire, péremptions et
  catalogue ne montrent que le site, même quand on force
  `point_de_vente_id=tout` ou l'identifiant d'un autre site dans l'adresse.
- Deux trous sont fermés :
  - l'écran Stock montrait aux membres affectés le filtre « Tous les sites »
    et les autres magasins. Pour un caissier, ce filtre menait en plus à une
    route d'administration refusée. Il est masqué ;
  - l'API de vente listait tout le catalogue, et l'API du tableau de bord
    comptait les alertes de tous les sites. Les deux suivent maintenant le
    référencement par site.

- `ArticlesParSiteTest` (+3). Suite : 1 884 épreuves, 1 879 passantes,
  5 ignorées.

---

### Lot 118 — Prix et numéros par point de vente ; corbeille immédiate ; adresse libérée — **TERMINÉ le 20/10/2026**

**Prix par site.** « Quand je modifie les prix à Bondoukou, ça modifie
Bongouanou aussi » : le prix vivait sur l'article, commun à l'entreprise.

- La fiche de stock du site peut maintenant porter son prix
  (`stocks.prix_vente`, migration `2026_10_20_000003`).
- L'accesseur `Produit::prix_vente` rend le prix du site actif quand
  l'entreprise a plusieurs sites, sinon celui de l'article. La caisse, la
  vente et l'API le lisent donc sans changement.
- Modifier un article sur un site n'écrit que le prix de ce site. La case
  « Appliquer ce prix à tous les points de vente » réécrit le prix de
  l'article et efface les prix propres aux sites.
- Une entreprise d'un seul site n'est pas touchée.

**Numéros par site.** Quand l'entreprise a plusieurs sites, le code court du
site entre dans le numéro, et chaque site compte à partir de 1 :

- `VTE-BON-201026-001` à Bondoukou, `VTE-BNG-201026-001` à Bongouanou ;
- le code est `points_de_vente.code_piece` (migration `2026_10_20_000002`),
  tiré du nom et unique dans l'entreprise : BON, puis BNG ;
- la règle couvre aussi les avoirs, devis, bons de commande, bons de
  livraison et pièces d'achat, chacun numéroté sous le site de sa pièce ;
- une entreprise d'un seul site garde ses numéros d'aujourd'hui ;
- le numéro reste unique dans l'entreprise, donc les règlements et la
  trésorerie, qui s'y rattachent, ne changent pas ;
- la FNE ne transmet pas `numero_facture` (vérifié dans `FneService`) : hors
  du périmètre gelé.

**Corbeille.** « Effacer » et « Vider la corbeille » annonçaient un
effacement « en arrière-plan », qui n'arrivait jamais faute de file
d'attente sur l'hébergement. L'effacement se fait maintenant dans la
requête, qui va au bout même si le navigateur se ferme. Une entreprise qui
résiste est laissée à la purge de la nuit, et c'est consigné au journal.

**Adresse libérée.** Une entreprise en corbeille gardait ses comptes 30 jours,
et la même adresse ne pouvait ni se réinscrire ni passer par Google
(« Votre compte est désactivé »).

- Dès la mise en corbeille, l'adresse est mise de côté
  (`utilisateurs.email_avant_corbeille`) et remplacée par un alias
  `@selflow.invalid`.
- La restauration la rend, sauf si un autre compte l'a reprise entre-temps.
- La migration `2026_10_20_000004` libère les adresses des entreprises déjà
  en corbeille, dont celle du retour client.

- `PrixEtNumerosParSiteTest` (5), `CorbeilleEntreprisesTest` (+3). Suite :
  1 892 épreuves, 1 887 passantes, 5 ignorées.

---

### Lot 119 — Corbeille rapide ; créances sans comptabilité ; volet Stock ouvert à qui stocke — **TERMINÉ le 20/10/2026**

**Corbeille : plus de cinq minutes, et rien d'effacé.** Le temps ne partait
pas dans les effacements, mais dans le relevé du schéma.
`SuppressionEntrepriseService::liens()` faisait quatre requêtes à
`information_schema` par table, à chaque effacement : la mémoire du
processus ne survit pas d'une requête web à l'autre. La requête mourait
avant la fin, et la transaction annulait tout.

- Sur MySQL, le graphe se lit maintenant en trois requêtes
  (`TABLES`, `COLUMNS`, `KEY_COLUMN_USAGE` jointe à
  `REFERENTIAL_CONSTRAINTS`). Si elles échouent, on revient au relevé par
  table.
- Le graphe est gardé en cache (`Cache`, un jour, clé liée au nombre de
  migrations).
- La nullabilité des colonnes est lue dans le même graphe : plus une requête
  par colonne à vider.
- Nouvelle commande `php artisan selflow:vider-corbeille [entreprise]` :
  elle efface depuis le terminal, sans limite de temps, et met le graphe en
  cache pour les effacements faits ensuite depuis l'écran.
- Pas de MySQL dans l'environnement de travail : le chemin MySQL n'a pas
  été exécuté ici, d'où le repli.

**Créances & règlements, par défaut dans la Trésorerie.** La page, le relevé
du tiers, le règlement et les soldes de départ sortent du middleware
`comptabilite`. Le lien s'affiche sous « Trésorerie », et le droit est
proposé même comptabilité fermée. Comme pour une facture, le règlement d'un
solde de départ écrit son écriture même comptabilité fermée. Les tests
`ComptabiliteFacultativeTest` et `HabilitationsAJourTest` sont alignés sur
cette décision.

**Volet Stock.** « Poissonnerie LA GRACE » avait des alertes de stock au
tableau de bord, et aucun volet Stock : le module n'était pas ouvert.

- Créer un article stockable, ou passer un article à un type stockable,
  ouvre le module (`Entreprise::ouvrirLeStockSiBesoin`), s'il est autorisé
  à l'entreprise.
- La migration `2026_10_20_000005` ouvre le module aux entreprises qui ont
  déjà des articles stockables.

- `CreancesEtStockOuvertsTest` (5). Suite : 1 897 épreuves, 1 892
  passantes, 5 ignorées.

---

### Lot 120 — BAPA sur choix explicite seulement ; créances et tiers par point de vente ; accès aux créances — **TERMINÉ le 20/10/2026**

**BAPA.** Constat chez « poissonnerie LA GRACE » : trois factures `ACH-…`
de « Fournisseur divers » étaient rangées en BAPA. Le bouton « Normaliser »
les aurait envoyées à la DGI comme bordereaux.

- **Cause.** `Achat::estBapa()` et `scopeBordereaux()` tenaient pour
  bordereau toute pièce dont le fournisseur n'avait pas de NCC. La
  normalisation manuelle (`AchatControleur::normaliser`) et la normalisation
  par lot (`FneDashboardControleur::batchNormaliser`) ne vérifiaient pas le
  type.
- **Décision du propriétaire.** Seul `type_facture = 'bapa'`, le choix
  explicite, fait un bordereau. Les deux chemins de normalisation refusent
  désormais toute autre pièce d'achat.
- **Périmètre gelé.** `FneService` n'a pas bougé. La règle de classement,
  elle, décide de ce qui part à la DGI : on la change ici sur la demande
  expresse du propriétaire (exception 3 de la règle d'or).
- **Tests alignés.** `AvoirDeBapaTest` et `TroisNaturesDAchatTest`
  encodaient l'ancienne règle.
- **Données.** Avec le nouveau classement, les trois pièces passent d'elles-mêmes
  en « Factures enregistrées ». Pour une pièce typée `bapa` à tort,
  `php artisan selflow:requalifier-achats <entreprise> <numéros…>|--tous
  [--appliquer]` la ramène en facture enregistrée ; une pièce normalisée ne
  bouge pas.

**Créances par point de vente.** Le service `SiteConsulte` et le partial
`filtre-site` proposent « Tous les points de vente » ou un seul ; par
défaut, c'est le site actif. Un membre affecté ne voit que son site. Le
filtre vaut pour :

- les créances clients et les dettes fournisseurs ;
- les soldes de départ (colonne `point_de_vente_id`, unicité par tiers et
  par site). Les soldes antérieurs, sans site, restent visibles partout.

Deux corrections au passage :

- le dû d'une facture de vente comprend taxes parafiscales et timbre, sur
  la page comme au règlement. Une facture soldée ne s'affiche plus avec un
  « reste » négatif ;
- les avoirs sortent des créances.

**Tiers par point de vente.** `clients` et `fournisseurs` gagnent
`point_de_vente_id`, renseigné à la création depuis le site actif
(migration `2026_10_20_000006`). Le scope `duSite` retient les tiers nés sur
le site ou qui y ont des pièces ; un tiers sans site ni pièce reste commun.
Les listes Clients et Fournisseurs reçoivent le même filtre de site.

**« Des personnes ont l'habilitation mais pas la page. »** Il y avait trois
causes :

- le menu exigeait le module « comptabilité » dans la liste des modules
  actifs ;
- la route passait par `modules:comptabilite` ;
- l'espace caissier n'avait ni la route ni le lien.

Les routes des créances forment désormais leur propre groupe, sans module,
dans l'espace admin et dans l'espace caissier. Le menu s'ouvre sur le seul
droit, et le caissier a son lien. Le groupe Trésorerie des habilitations
est toujours proposé.

- `CreancesEtTiersParSiteTest` (7). Suite : 1 904 épreuves, 1 899
  passantes, 5 ignorées.

---

### Lot 121 — Choisir son point de vente ; les clients de la caisse par site — **TERMINÉ le 20/10/2026**

Décisions du propriétaire, du 20/10/2026.

**Point de vente non activé : ne pas refuser, demander.**

- **Un seul site.** `ImposerLeSiteDeTravail` l'active d'office, sans rien
  demander.
- **Plusieurs sites, aucun actif.** Une fenêtre « Sélectionnez un point de
  vente » s'ouvre au centre, avec un bouton par site.
  - « Plus tard » la ferme pour la session, sauf sur les écrans de saisie
    (vente, achat, création, entrée de stock, consignations), où elle
    revient.
  - Elle ne s'affiche ni sur la page des points de vente, ni sur la
    souscription, ni au superadmin.
- **Droit d'activer.** `admin.pdv.activer` passe dans les routes ouvertes :
  choisir son site de travail ne demande pas de gérer les points de vente.
  Le contrôleur vérifie l'entreprise, et un membre affecté ne quitte pas son
  site.

**Les clients de la caisse.** Deux magasins peuvent avoir chacun leur
« Kouassi ». `Client::obtenirClientsPrioritaires()` applique `duSite` au site
actif ; la modification d'une vente prend le site de la pièce, et l'API de
vente suit la même règle.

**Normalisation automatique des entreprises en service :** inchangée,
décision du propriétaire.

- `ChoixDuSiteEtClientsTest` (4). Suite : 1 908 épreuves, 1 903 passantes,
  5 ignorées.

---

### Lot 122 — Points de vente en double : clé d'identité, noms proches, fusion — **TERMINÉ le 20/10/2026**

**Constat.** Chez « poissonnerie LA GRACE », deux sites existent :
« GEUDE AYA JAQUELINE », saisi à la main, et « GUEDE AYA JACQUELINE »,
déclaré au portail. La reprise du portail ne reconnaissait un site qu'au nom
identique à la lettre près, et la saisie à la main ne vérifiait rien.

**Clé d'identité.** `points_de_vente.cle_nom` (migration
`2026_10_20_000007`), avec un index unique par entreprise.

- C'est l'empreinte (sha1) du nom ramené à l'essentiel : majuscules,
  lettres et chiffres seuls, sans « PDV » ni « point de vente ».
- **Les accents restent.** Pour la DGI, « FACTURATION SIEGE » et
  « FACTURATION SIÈGE » sont deux noms, et la correction d'un rejet crée à
  dessein le point au nom exact du portail (`EcranRejetsFneTest`).
- L'empreinte, et non la clé lisible : la collation de MySQL confondrait
  les accents dans l'index.
- Reprise : un doublon exact déjà en base reçoit une clé suffixée de son
  identifiant, pour que la migration passe.

**Noms proches.** `PointDeVente::procheDe()` compare les clés sans accents,
à une distance de Levenshtein d'au plus un cinquième de la longueur. Les
noms aux numéros différents (« Boutique 1 » / « Boutique 2 ») restent
distincts, comme Bondoukou et Bongouanou.

- **Création et modification.** Un nom identique est refusé. Un nom proche
  l'est tant qu'on n'a pas coché « Ce n'est pas le même point de vente ».
- **Reprise du portail.** Le rapprochement reste à la lettre près. Un nom
  seulement proche d'un site saisi à la main n'est plus créé : il est
  signalé « à vérifier », sans renommer l'existant.

**Bug corrigé au passage.** Créer un point de vente sans commune tombait en
erreur 500 : la commune est facultative au formulaire, mais obligatoire en
base.

**Commande** `php artisan selflow:doublons-points-de-vente [entreprise]`.

- Sans option, elle liste les paires avec, pour chacun, la déclaration au
  portail, les ventes (dont normalisées), les achats et le stock.
- `--fusionner=<doublon> --vers=<cible> [--appliquer]` fait passer tout ce
  que porte le doublon sur la cible, par le graphe des clés vers
  `points_de_vente`. Les fiches de stock s'additionnent, avec un CUMP
  pondéré, puis le doublon est supprimé.
- La fusion est refusée si le doublon porte une pièce normalisée : elle a
  été certifiée sous son nom.

- `DoublonsPointsDeVenteTest` (5). Suite : 1 913 épreuves, 1 908
  passantes, 5 ignorées.

**En production, le 20/10/2026 :** chez LA GRACE, le site 32 (« GEUDE AYA
JAQUELINE ») ne porte rien, et tout est sur le 31. Commande à passer :
`--fusionner=32 --vers=31 --appliquer`.

---

### Lot 123 — Le code du point de vente en chiffres — **TERMINÉ le 20/10/2026**

Décision du propriétaire : le code des sites dans les numéros de pièce se
compose de chiffres, plus de lettres tirées du nom.

- Le code est un numéro d'ordre dans l'entreprise : 01, 02, 03… On obtient
  par exemple `VTE-01-201026-001`.
- Un code n'est jamais réattribué : le suivant est le plus grand plus un,
  même après une suppression.
- La migration `2026_10_20_000008` renumérote les sites dans leur ordre de
  création.
- Les numéros déjà émis (`VTE-BON-…`) ne changent pas. Les suivants
  repartent à 001 sous le nouveau préfixe, sans croiser les anciens.
- Le code s'affiche sur la carte de chaque point de vente, dès qu'il y en a
  plusieurs.

- `PrixEtNumerosParSiteTest` aligné. Suite : 1 913 épreuves, 1 908
  passantes, 5 ignorées.

---

### Lot 124 — Abonnement payé : bloqué jusqu'à la confirmation — **TERMINÉ le 22/10/2026**

**Constat du propriétaire.** Une entreprise inscrite par la voie normale
choisit l'offre Business et saisit la référence de son paiement : elle entre
aussitôt dans son espace et y travaille, même quand le superadministrateur
met le paiement en « Échec ». C'était l'accès immédiat du lot 102.

**Décision du 22/10/2026, qui remplace le lot 102.**

- **En attente.** L'espace reste visible, mais rien ne s'y clique. Une
  fenêtre dit « En attente de confirmation de l'abonnement », avec l'offre,
  le montant et la référence. Elle demande toutes les dix secondes où en est
  le paiement (`admin.abonnement.etat`) et recharge la page dès que le statut
  change.
- **Échec.** L'espace reste bloqué. La fenêtre « Paiement non confirmé »
  donne le motif, et le bouton « Saisir une nouvelle référence » mène à la
  Facturation, seule section utilisable.
- **Confirmé.** « Abonnement confirmé » s'affiche une fois, avec l'offre et
  l'échéance, jusqu'à « Commencer » (`paiements_abonnements.confirmation_vue_le`).
  L'espace est alors ouvert.
- **Côté serveur.** `abonnement.actif` refuse toute action tant que dure
  l'attente ou l'échec, comme pour l'abonnement à terme (lot 83). Il renvoie
  vers la Facturation, ou répond 423 en JSON (`abonnement_en_attente`,
  `abonnement_paiement_echec`).
- **Superadmin.** Sur un paiement en « Échec », le bouton « Renouveler /
  Confirmer » le passe à « Confirmé — abonnement activé ». L'échéance part
  du jour de la confirmation et avance d'un mois calendaire, 30 ou 31 jours
  selon le mois (`addMonthsNoOverflow`). L'historique garde l'échec puis la
  confirmation, dans l'ordre du temps.

**Qui est bloqué.** On le décide quand le paiement est déclaré, et c'est
noté sur le paiement (`paiements_abonnements.bloquant`). Le paiement bloque
si aucune période payée ne court à ce moment-là : offre « à choisir », pass
cadeau, ou échéance passée. L'entreprise qui renouvelle avant son échéance
continue de travailler, avec le bandeau « Renouvellement en cours de
vérification ». Confirmé, son mois s'ajoute à l'échéance en cours. Quitter le
pass cadeau pour une offre payante bloque aussi, et les jours du pass ne
s'ajoutent pas.

**Reprise** (migration `2026_10_22_000001`). Une souscription non confirmée
(reçue, en cours ou en échec) d'une entreprise qui n'a jamais eu de paiement
confirmé devient bloquante : c'est le cas relevé. Les paiements déjà
confirmés sont tenus pour annoncés.

- `AbonnementEnAttenteTest` (7). L'épreuve d'avis du lot 102, dans
  `PaiementAbonnementParReferenceTest`, est réécrite sur la nouvelle règle ;
  `AbonnementsTest` confirme le paiement avant d'éprouver la limite Solo.
  Les deux routes nouvelles sont classées dans `Habilitations`. Suite :
  1 920 épreuves, 1 915 passantes, 5 ignorées.

---

### Lot 125 — Le lot 124 déployé sans sa migration : chaque page tombait — **TERMINÉ le 22/10/2026**

**Constat, en production, chez « poissonnerie EDEN ».**

```
SQLSTATE[42S22] 1054 Unknown column 'confirmation_vue_le' in 'WHERE'
(View: gabarits/application.blade.php)
```

**Cause.** Le code du lot 124 est en ligne, mais la migration
`2026_10_22_000001` n'a pas été jouée. Le gabarit lit
`paiements_abonnements.confirmation_vue_le` à chaque page, d'où une erreur 500
partout.

**Correctif.** `PaiementAbonnement::colonnesEnPlace()` vérifie la présence des
deux colonnes du lot (`bloquant`, `confirmation_vue_le`), une fois par
requête. Si elles manquent, l'application fait comme avant le lot 124 :

- rien ne bloque, et « Abonnement confirmé » ne s'annonce pas ;
- un paiement se déclare encore, sans `bloquant` ;
- « J'ai lu » ne fait rien.

Le blocage voulu au lot 124 ne s'applique qu'une fois la migration jouée.

**Sur le serveur :** `php artisan migrate`.

- `AbonnementEnAttenteTest` (+1) : colonnes retirées, le tableau de bord, la
  souscription et les deux routes répondent.

---

### Lot 126 — Pannes : qui l'a rencontrée, son poste, son entreprise — **TERMINÉ le 22/10/2026**

Demande du propriétaire : sur la page des pannes, voir qui a rencontré le
défaut sans déplier le détail.

- **Colonne « Rencontrée par ».** Elle affiche le nom, le poste et
  l'entreprise. Une panne vue hors connexion affiche « Visiteur non
  connecté ».
- **Le poste.** `Utilisateur::poste()` rend la fonction saisie au personnel,
  suivie du rôle (« Vendeur (Caissier) »), ou le rôle seul s'il n'y a pas de
  fonction. Les libellés des rôles vivent dans
  `Utilisateur::LIBELLES_ROLES`.

- `RegistreDesPannesTest` (+1). Suite, lots 125 et 126 compris :
  1 922 épreuves, 1 917 passantes, 5 ignorées.

---

### Lot 127 — Test des nouvelles fonctionnalités (23/10/2026) — **TERMINÉ le 23/10/2026**

Source : `test des nouveau fonctionnalité de selflow.docx`, sept captures.

**1. Vente pas à pas : « articles.0.produit_id est invalide » à la validation.**

- **Cause.** Le panier de la vente vit dans le navigateur
  (`localStorage`, clé `selflow_vente_panier`), commune à toutes les
  entreprises. Le compte de test passait de « eve service » à « eve disagn »
  : le panier ramenait les articles de l'autre entreprise, et la validation
  les refusait, à bon droit.
- **Correctif.** Le panier porte sa portée (entreprise, point de vente,
  utilisateur). Un panier commencé ailleurs ne revient pas, pas plus qu'un
  article qui n'est plus proposé sur le site. La saisie libre revient. La
  clé ne change pas, si bien que la remise à zéro après une vente, faite
  dans `factures/vente.blade.php` (périmètre gelé), vaut toujours.

**2. Fiche technique : le nom du produit fabriqué ne se corrigeait pas.**

- En modification, le nom devient un champ (`produit_fini_nom`). Le corriger
  renomme l'article au catalogue, comme le fait déjà la fiche article ; sa
  référence et son stock ne changent pas.
- Un nom déjà porté par un autre article de l'entreprise est refusé.

**3. Doublons « Ticket » et « Imprimer » dans la fenêtre de la pièce.**

L'en-tête de la fenêtre ouverte après l'enregistrement (lot 108) répétait
« Aperçu reçu » et « Imprimer / PDF », que la pièce porte déjà. Il ne garde
que « Fermer ».

**4. « Confirmer la commande » et « Valider & Facturer » ouvraient la page entière dans la fenêtre.**

- Une page chargée dans le cadre de la fenêtre (`piece-a-imprimer-cadre`)
  prend d'elle-même le mode intégré : ni menu, ni barre. On n'a pas touché
  aux documents imprimés.
- Le titre de la fenêtre suit la pièce affichée (Bon de commande, Facture).
- À la fermeture, la liste derrière se recharge si une action a eu lieu.
- Une pièce établie depuis la fenêtre y prend la place de l'autre, sans
  ouvrir une fenêtre dans la fenêtre.

- `ProductionRecetteTest` (+1), `ImpressionDepuisLaVenteTest` (+1). Suite :
  1 924 épreuves, 1 919 passantes, 5 ignorées. Le comportement dans le
  navigateur (cadre, titre, rechargement) n'a pas été éprouvé dans Chromium.

---

### Plan du 26/10/2026 — lots 128 à 132

Cinq demandes du propriétaire, détaillées dans
`PLAN-RETOURS-PRODUCTION-14-10-2026.md` (« Retours du 26/10/2026 ») :

1. lot 128 : configuration des comptes en un tableau par niveau ;
2. lot 129 : solde cumulé du client sur la facture, sur option ;
3. lot 130 : annulation des devis, bons de commande et commandes d'achat ;
4. lot 131 : masquer les articles en rupture à la vente, sur option, sauf
   pour l'administrateur ;
5. lot 132 : export de l'inventaire en PDF et en Excel.

Méthode, rappelée par le propriétaire le 22/10/2026 : **une branche par
section de travaux**, nommée en français d'après la section, fusionnée dans
`main` une fois terminée, puis poussée sur les deux dépôts.

---

### Lot 132 — Export de l'inventaire en PDF et en Excel — **TERMINÉ le 26/10/2026**

Demande du propriétaire : pouvoir exporter l'inventaire de stock.

- **Deux boutons sur l'écran d'inventaire**, « PDF » et « Excel », pour le
  site affiché (`admin.stock.inventaire.exporter`, droit `stock_articles`).
- **Contenu.** Les articles qui se comptent sur ce site (pas les
  prestations) : référence, article, catégorie, unité, stock théorique, CUMP
  (Coût Unitaire Moyen Pondéré), valeur. S'y ajoute une colonne « Compté »
  vide, pour le comptage sur papier.
- **Le classeur Excel.** La valeur et le total sont des formules ; l'écart
  se calcule dès qu'une quantité comptée est saisie.
- **Le PDF.** Format A4, rendu par dompdf, avec la valeur totale et deux
  lignes de signature (« Compté par », « Vérifié par »).
- **Contrôle.** Un site d'une autre entreprise est refusé.

- `ExportInventaireTest` (4). Suite : 1 928 épreuves, 1 923 passantes,
  5 ignorées.

---

### Lot 131 — Masquer les articles en rupture à la vente — **TERMINÉ le 26/10/2026**

Demande du propriétaire : un réglage, et non un comportement imposé à tous,
pour ne plus proposer à la vente ce qui est en rupture. L'administrateur de
l'entreprise voit tout.

- **Le réglage.** Carte « Ventes » des paramètres, case « Masquer les
  articles en rupture à la vente » (`entreprises.masquer_ruptures_vente`,
  migration `2026_10_26_000001`). Elle est éteinte par défaut.
- **L'effet.** Coché, un article stockable sans stock sur le point de vente
  disparaît de la caisse et du pas à pas (`ventes.nouvelle`), de la grille
  par catégorie et de l'API de vente (`donnees-formulaire`). Les
  prestations restent. Le filtre est porté par le scope
  `Produit::sansRuptureAuSite()`.
- **Qui voit tout.** Un utilisateur au rôle `admin`
  (`Entreprise::masqueLesRupturesPour()`).
- **Sans la migration**, rien n'est masqué et l'enregistrement des
  paramètres n'écrit pas la colonne.
- La modification d'une vente existante n'est pas filtrée : ses lignes
  restent modifiables.

- `MasquerRupturesALaVenteTest` (4). Le raccourci « Ventes » est ajouté aux
  paramètres. `api_mobille_selflow.md` est mis à jour. Suite : 1 932
  épreuves, 1 927 passantes, 5 ignorées.

---

### Lot 130 — Annuler les devis, bons de commande et commandes d'achat — **TERMINÉ le 26/10/2026**

Demande du propriétaire : un bouton d'annulation sur les bons de commande et
sur les achats, toujours disponible pour l'administrateur et sur habilitation
pour les autres.

**Ventes.** « Annuler » sur un devis ou un bon de commande
(`admin.ventes.annuler_commande`, et son pendant caissier).

- **Motif obligatoire**, saisi dans la fenêtre d'annulation des factures,
  dont le texte s'adapte.
- **Refusé** si la pièce est déjà transformée (devis passé en commande,
  commande facturée) ou si la commande a été livrée, même en partie : ce qui
  est parti se règle par la facture et l'avoir.
- **Ce que l'annulation fait.** La pièce reste dans la liste, marquée
  « Annulé(e) » avec son motif (`ventes.motif_annulation`). Plus rien ne s'y
  fait : modifier, envoyer, convertir, accepter, prolonger, livrer, facturer
  (`refusSiAnnulee`, et `estFige()` vaut vrai).

**Achats.** « Annuler » sur une demande de prix ou un bon de commande
fournisseur dont rien n'est reçu (`admin.achats.annuler_commande`).

- **Motif obligatoire**, gardé dans `achats.motif_annulation`.
- **Plus de suite possible** : ni confirmation ni facturation.
- **Pièces B2B exclues** : une pièce née d'une négociation B2B suit son
  propre parcours et ne porte pas le bouton.

**Ce qui n'engage plus.** Une commande annulée sort des engagements
(« commandé », « à réceptionner ») et des files de livraison et de
réception. Une facture annulée (lot 87) sort aussi de ces files.

**Droits.**

- « Annuler un devis ou un bon de commande vente »
  (`ventes_annuler_commande`).
- « Annuler une demande de prix ou une commande d'achat »
  (`achats_annuler_commande`).
- L'administrateur les a d'office.

**Reste à décider.** L'annulation d'une facture d'achat : le stock est entré
et les écritures sont passées, il faudrait les défaire.

Migration `2026_10_26_000002` (colonnes `motif_annulation`). Sans elle,
l'annulation se fait quand même ; seul le motif n'est pas gardé.

- `CycleVenteAchatRecetteTest` (+6). Suite : 1 938 épreuves, 1 933
  passantes, 5 ignorées.

---

### Lot 129 — Le solde du client sur la facture, sur option — **TERMINÉ le 26/10/2026**

Demande du propriétaire : imprimer sur la facture d'un client connu qui a des
restes à payer son solde cumulé. C'est une option, parce que tout le monde ne
veut pas de ces montants sur ses factures.

- **L'option.** Carte « Impression » des paramètres, case « Afficher le solde
  du client sur les factures » (`entreprises.afficher_solde_client_facture`,
  migration `2026_10_26_000003`). Elle est éteinte par défaut.
- **Le calcul** (`SoldeClientService::pourFacture`) est celui de l'écran des
  créances :
  - **solde antérieur** : le reste dû sur les factures précédentes du client
    (à crédit ou avec avance, taxes parafiscales et timbre compris, moins
    les encaissements), plus le reste de son solde de départ ;
  - **reste de cette facture** ;
  - **solde cumulé** : la somme des deux.
- **Quand rien n'est imprimé** : pour un client de passage, pour un client à
  jour, pour un avoir, une facture annulée, un devis ou une commande.
- **Où il s'imprime.** Un encadré « Situation du compte client » sous les
  totaux, dans les quatre modèles de l'écran et dans le PDF.
- **Périmètre gelé.** L'encadré est placé avant le bloc de certification,
  qui n'a pas bougé. Rien de ce que la DGI reçoit ne change.
- **Sans la migration**, rien n'est imprimé.

- `SoldeClientSurFactureTest` (4). Le JavaScript de la facture est vérifié
  par `node --check`. Le rendu dans un navigateur n'a pas été éprouvé dans
  Chromium. Suite : 1 942 épreuves, 1 937 passantes, 5 ignorées.

---

### Lot 128 — La configuration des comptes en un tableau par niveau — **TERMINÉ le 26/10/2026**

Demande du propriétaire. La page était découpée en trois sections (vente,
achat, variations de stock), chacune avec ses onglets. Pour un article, il
fallait passer de l'une à l'autre. Désormais :

- **Les quatre onglets** restent (configuration générale, par catégorie, par
  type, par article). Chacun est **un seul tableau** : vente, achat et
  variation de stock côte à côte.
- **Chaque compte en deux cases.**
  - **Proposé** : ce que Selflow donne de lui-même, en lecture seule. C'est
    le défaut 701000 / 601000 en général, le compte de la famille par
    catégorie, le compte habituel du type par type, ce dont l'article hérite
    par article.
  - **Personnalisé** : le compte imposé, **prioritaire** sur le proposé.
  - Les anciens libellés (« Compte de la famille », « Compte imposé »,
    « Compte hérité ») sont remplacés.
- **Le type a son compte proposé**, tiré du référentiel
  (`ConfigurationCompte::PROPOSES_PAR_TYPE`, d'après `types_articles.json`).
  Exemples : marchandise 701 / 601 / 6031, produit fini 702 / — / 736,
  service 706. Il ne s'impose que s'il est repris en personnalisé.
- **La variation de stock se personnalise** par catégorie, par type et par
  article (`configurations_comptes.compte_variation`, migration
  `2026_10_26_000004`). Elle n'est proposée que là où il y a du stock : les
  catégories qui ont des articles stockés, les types et articles stockables.
  La configuration générale n'en porte pas, car un 603 commun fausserait les
  produits finis (736).
- **Ordre de priorité de la variation** (`ImputationService::compteVariation`) :
  l'article, puis le type, puis la catégorie, puis la famille. C'est le même
  ordre que la vente et l'achat. Le compte de stock reste porté par la
  catégorie et se corrige dans l'onglet « Par catégorie ».
- **Un onglet n'efface pas les autres.** Enregistrer la vente d'une ligne
  garde sa variation personnalisée. Une ligne entièrement vidée est
  supprimée.
- **Sans la migration**, les colonnes de variation n'apparaissent pas et
  rien ne change à l'ancienne résolution.

- `ConfigurationGlobaleDesComptesTest` (+3). Rendu vérifié dans Chromium
  (onglets catégorie, type, article). Suite : 1 945 épreuves, 1 940
  passantes, 5 ignorées.

---

### Lot 133 — Exports de l'inventaire mis en forme, filigrane sur les deux — **TERMINÉ le 26/10/2026**

Demande du propriétaire : des exports PDF et Excel propres, bien présentés,
avec un filigrane sur l'un comme sur l'autre.

**Le filigrane** (`FiligraneService`). Une image PNG transparente, dessinée
par GD avec la police DejaVu du dépôt, sans rien chercher sur le réseau :
**SELFLOW** en grand et en diagonale, en bleu très pâle. Le propriétaire a
précisé le jour même que le filigrane est la marque de l'application, et non
le nom de l'entreprise (`FiligraneService::MARQUE`).

- **PDF.** L'image est posée sur chaque page, au-dessus du contenu mais
  transparente : sous les lignes grisées, elle ne se voyait plus.
- **Excel.** Image de fond de la feuille à l'écran, et image d'en-tête
  (`&G`) à l'impression. LibreOffice n'affiche ni l'une ni l'autre ; Excel
  les affiche.

**Le PDF** (`stock/inventaire_pdf`).

- En-tête : logo et coordonnées de l'entreprise à gauche, « INVENTAIRE DE
  STOCK », site et date à droite, sur un filet bleu.
- Quatre tuiles : articles, quantité totale, ruptures, valeur du stock.
- Tableau à en-tête bleu et lignes alternées ; stock nul en rouge ; colonne
  « Compté » sur fond crème.
- Ligne de total, cadres de signature (« Compté par », « Vérifié par »).
- Pied de page numéroté « Page x / y » : nouveau paramètre de
  `DocumentPdfService::rendre`.

**Le classeur Excel.**

- Bandeau de titre bleu et ligne d'informations.
- Quatre chiffres clés en formules (`COUNTA`, `COUNTIF`, total).
- Tableau à en-tête bleu, bordures fines, lignes alternées, colonne
  « Compté » à remplir sur fond crème.
- L'écart est une formule, colorée par mise en forme conditionnelle : rouge
  s'il manque, vert s'il y a plus.
- Ligne de total, filtre automatique, volets figés.
- Impression en paysage sur une page de large, en-tête de tableau répété,
  pied de page numéroté.
- Défaut corrigé au passage : un stock à zéro s'écrivait vide (comparaison
  non stricte de `fromArray`), et les ruptures n'étaient pas comptées.

- `ExportInventaireTest` (6). Rendu vérifié en image : le PDF par
  `pdftoppm`, le classeur converti par LibreOffice. Suite : 1 947 épreuves,
  1 942 passantes, 5 ignorées.

---

### Lot 134 — URGENT : des factures en double — **TERMINÉ le 26/10/2026**

Demande du propriétaire : vérifier, au plus vite, s'il y a des doublons de
factures. Le code en permettait de deux sortes.

**1. La même vente enregistrée deux fois.**

- **Cause.** Un double clic sur « Valider », ou une page renvoyée par un
  réseau lent : le bouton ne se désactivait pas, et le serveur
  n'identifiait pas un formulaire déjà reçu.
- **Correctif dans le navigateur.** Le formulaire parti, ses boutons se
  désactivent (« Enregistrement… »). Ils se réarment si l'on revient par le
  bouton « Précédent ».
- **Correctif sur le serveur** (`EnvoiUniqueService`). Chaque formulaire de
  vente et d'achat porte un jeton tiré à l'affichage (`jeton_envoi`). Le
  premier envoi le réserve, pour 30 minutes ; le second est ignoré, avec le
  message « déjà enregistrée, aucun doublon n'a été créé ». Si
  l'enregistrement échoue, le jeton est rendu. Un envoi sans jeton (API)
  passe comme avant.

**2. Deux pièces sous le même numéro.**

- **Cause.** Le numéro valait « nombre de pièces + 1 », compté sans verrou
  ni contrainte d'unicité. Deux ventes au même instant comptaient pareil.
  Une pièce supprimée (archive effacée) faisait baisser le compte, et la
  suivante reprenait le numéro de la dernière encore en base.
- **Correctif** (`NumerotationService::prochainNumero`).
  - La ligne de l'entreprise est verrouillée jusqu'à la fin de la
    transaction.
  - La séquence part du plus grand numéro attribué, et non du compte.
  - Un numéro déjà pris est sauté.
  - Le format ne change pas. C'est valable pour toutes les pièces : ventes,
    achats, devis, commandes, avoirs, bons de livraison.

**Recenser l'existant** : `php artisan selflow:doublons-factures
[entreprise] [--secondes=120]`. La commande ne modifie rien. Elle liste,
pour les ventes et pour les achats :

- les numéros portés par plusieurs pièces ;
- les pièces identiques (même site, même tiers, même montant, même nombre de
  lignes) enregistrées à moins de 120 secondes d'intervalle ;

et elle dit lesquelles sont normalisées. Une pièce normalisée ne se supprime
pas, elle se corrige par un avoir ; les autres s'annulent depuis la liste.

**À faire sur le serveur** : lancer la commande. La base de production n'est
pas accessible d'ici : l'existant n'a pas encore été vérifié.

- `FacturesSansDoublonsTest` (6). Suite : 1 953 épreuves, 1 948 passantes,
  5 ignorées.

---

### Lot 134 bis — Doublons : la détection resserrée, les numéros qui sautent — **TERMINÉ le 26/10/2026**

**Première exécution en ligne** de `selflow:doublons-factures` : 495 lignes.
Le propriétaire le relève à juste titre : deux ventes de montants
différents, ou séparées d'un long délai, ne sont pas des doublons.

**Lecture du résultat.**

- **Les vrais doublons** sont les pièces au même numéro, à 0 s d'écart
  (#908/#909, #3020-#3022, #5005-#5007…). Ce sont des doubles clics : deux
  envois simultanés comptaient pareil. Le lot 134 a fermé les deux portes.
- **Les numéros qui sautent** viennent du même défaut. Après deux pièces
  sous « 028 », le compte avait une unité d'avance, et la pièce suivante
  recevait « 030 ». Depuis le lot 134, la séquence part du plus grand
  numéro attribué : plus de saut.
- **Les avoirs** AVO-VTE-01-261026-001 à 004 (38 000 F) suivent quatre ventes
  identiques de 38 000 F : ce sont, selon toute vraisemblance, les
  annulations des doubles déjà faites par l'entreprise.

**La commande, resserrée.**

- **Double envoi** : même utilisateur, même site, même tiers, même étape,
  même montant, **mêmes lignes** (article, libellé, quantité, prix), à
  **10 s** au plus (`--secondes`). La première version comparait le seul
  montant sur 120 s, et une poissonnerie vend dix fois l'heure le même
  article au même prix.
- **Numéros manquants** : nouvelle liste, par séquence. Une séquence va par
  préfixe, site et jour (VTE, ACH, AVO), ou par préfixe et année (DV, BC,
  BCF, DP, BL). Option `--sans-trous` pour s'en passer.
- **Ce qui reste un trou normal** : une pièce effacée depuis les archives.
  Si c'est la dernière de la séquence, son numéro est réattribué, puisque
  la séquence part du plus grand numéro encore en base.

**Numérotation par point de vente, vérifiée.** Chaque site d'une entreprise
qui en a plusieurs a sa séquence (VTE-01-…, VTE-02-…), qui commence à 001
et ne saute pas. Une entreprise d'un seul site garde VTE-jjmmaa-xxx.

- `FacturesSansDoublonsTest` (+3 : même montant n'est pas un doublon, trous
  listés, séquences par site sans saut). Suite : 1 956 épreuves, 1 951
  passantes, 5 ignorées.

**Ensuite, le même jour : les annulées ne se mélangent plus.** Certains
doublons ont déjà été annulés par les entreprises.

- Les pièces annulées et les avoirs sont écartés des doublons : un doublon
  annulé est réglé, et l'avoir d'une annulation ressemble à la facture qu'il
  annule.
- Un **bilan par entreprise** termine la sortie : doublons à traiter (même
  numéro, double envoi) et doublons déjà réglés par annulation.
- Les trous se lisent toujours sur toutes les pièces : une pièce annulée
  garde son numéro.
- Entreprises concernées d'après la première exécution : poissonnerie
  entente (#21), poissonnerie EDEN (#22), eve disagn (#25), HEIBN (#28).
  Les doublons de numéro touchent les trois premières. HEIBN n'avait que des
  ventes de même montant, sans doublon de numéro.
- `FacturesSansDoublonsTest` (+1). Suite : 1 957 épreuves, 1 952 passantes.

---

### Lot 135 — Les transformations de pièces et l'API, sans doublons — **TERMINÉ le 26/10/2026**

Suite du lot 134, à la demande du propriétaire : protéger aussi pour
l'avenir ce qu'il ne couvrait pas.

- **Les gestes sur une pièce existante** : « → Commande », « Valider &
  Facturer », facturer un bon de livraison, annuler, avoir… Chacun
  vérifiait que la pièce n'était pas déjà transformée, mais deux clics
  simultanés passaient ensemble.
  - Le middleware `piece.unique` (`UnTraitementParPiece`) est posé sur les
    espaces admin et caissier.
  - Toute requête qui modifie une vente, un achat ou un bon de livraison de
    l'adresse prend un verrou sur la pièce (`Cache::lock`, 120 s) et la
    relit une fois le verrou pris.
  - Le second clic reçoit « déjà en cours de traitement », ou 409 en JSON,
    sans rien écrire.
  - L'avoir partiel (`avoir.creer_nouveau`), dont la facture vient du
    formulaire et non de l'adresse, prend le même verrou.
- **Dans le navigateur.** Tout formulaire POST désactive ses boutons au
  premier envoi. Ils se réarment au retour arrière, ou après 15 s.
  `data-envoi-libre` permet d'en exclure un.
- **L'API mobile.** `ventes/enregistrer` et `achats/enregistrer` acceptent
  le jeton `Idempotency-Key` (en-tête) ou `jeton_envoi`. Le même jeton
  renvoyé reçoit 409 `deja_enregistre`. `api_mobille_selflow.md` est à
  jour ; **l'application mobile doit envoyer ce jeton**.
- **Cache.** Les verrous passent par le cache (`CACHE_STORE`, `database`
  par défaut, table `cache`), déjà employé au lot 119.

- `FacturesSansDoublonsTest` (+3). Suite : 1 960 épreuves, 1 955
  passantes, 5 ignorées.

---

### Panne du 26/10/2026 — « Route [admin.ventes.annuler_commande] not defined » — **CAUSE : DÉPLOIEMENT**

Signalée sur `ventes/factures?etape=Bon de commande` (DC-KNOWING CGA), à
partir du 26/10 à 22:00.

- **Ce n'est pas un défaut du code.** La route est déclarée (lot 130) ;
  `route:list` la montre, et les épreuves passent.
- **Cause.** Le serveur tourne avec les routes en cache (`php artisan
  optimize`, recommandé au lot 94). Le code du lot 130 a été déployé sans
  régénérer ce cache : la vue appelle une route que le cache ignore.
- **Correctif, sur le serveur** : `php artisan optimize:clear` puis `php
  artisan optimize`, après chaque mise en ligne. C'est désormais écrit dans
  le README, avec `migrate --force`.
- **Le registre affichait « Corrigée »** parce que le fichier fautif avait
  changé depuis (règle du lot 79). Ici, le fichier n'était pas en cause : la
  panne revient tant que le cache n'est pas régénéré.

---

## 5 bis. La numérotation des comptes — tranché

Le classeur subdivisait certaines racines sur des positions que l'acte uniforme
réserve à un autre usage. Le relevé du plan OHADA a permis de distinguer trois
situations, et deux seulement demandaient correction.

**Ce qui était juste et n'a pas bougé — les stocks.** Sur `31`, `32`, `33` et
`36`, l'acte uniforme prescrit lui-même une ventilation par famille : `311`
« Marchandises A », `312` « Marchandises B ». Le classeur y range Vivres,
Boissons, Hygiène : c'est exactement l'usage prévu. Les comptes de variation
`6031x` suivent les stocks, et `6031` n'a aucune subdivision prescrite.

**Ce qui était faux — les ventes et les achats.** Sur `701`, `702`, `705`, `706`,
`601` et `602`, la quatrième position porte la ventilation *géographique* :

| Compte | Acte uniforme | Le classeur y mettait |
|---|---|---|
| `7011` | Dans la Région | Vivres et alimentation |
| `7012` | Hors Région | Boissons |
| `7013` | Aux entreprises du groupe dans la Région | Hygiène et entretien |
| `6011` | Achats dans la Région | Vivres et alimentation |

Une entreprise ainsi paramétrée n'aurait plus pu produire la ventilation
attendue par la liasse fiscale — celle que Comptaflow établit. **Décision : les
ventes et les achats sont ramenés sur leur racine** (`701000`, `601000`,
`706000`). Le grand livre porte la nature de l'opération ; le détail par famille
reste dans Selflow, et l'analytique le portera jusqu'à Comptaflow. C'est aussi
ce que font en pratique les entreprises ivoiriennes, qui imputent à plat sur
`701`.

**Ce qui était inversé — les produits accessoires.** Sur `707`, l'acte uniforme
prescrit des natures, et le classeur les avait interverties :

| Famille | Le classeur | Corrigé en | Acte uniforme |
|---|---|---|---|
| Livraison facturée | `7072` | `707100` | Ports, emballages perdus et autres frais facturés |
| Commissions dépôt-vente | `7071` | `707200` | Commissions et courtages |

276 imputations corrigées au total, dans le JSON du référentiel. Trois tests
verrouillent les trois situations.

---

## 6. Anomalies constatées et non encore corrigées

Elles sont documentées pour ne pas être redécouvertes.

### Seize épreuves tombent, en deux familles — **constaté le 07/09/2026**

Relevées au lot 27, et **antérieures à lui** : la suite rejouée sur `HEAD` sans
les modifications du lot rend le même compte et les mêmes tests. Aucune ne touche
le périmètre gelé.

**Cinq perdent un accent.** `CycleFneTroisCasTest` (4 cas) et `EcranRejetsFneTest`
(1) attendent `FACTURATION SIÈGE` et obtiennent `FACTURATION SIEGE`. Le point de
vente est renommé d'après le portail : reste à savoir qui perd le `È` — le relevé,
la comparaison de noms, ou l'encodage du poste. Tant que ce n'est pas tranché, on
ignore si le défaut est dans l'épreuve ou dans la correction automatique des noms,
et c'est cette dernière qui part à la DGI.

**Onze portent sur le chargement à la main.** `LoadFileFneTest` : sept envois
rendent 500 au lieu d'une redirection, quatre ne trouvent pas la clé `succes` en
session. C'est l'écran qui permet de déposer un relevé quand le scraper ne peut
pas tourner — le filet de sécurité, donc, et il est déchiré.

Aucune des deux familles n'a été diagnostiquée : le lot 27 s'est arrêté au constat
et à la preuve d'antériorité.

### Le planificateur n'était déclenché par rien — **corrigé en développement**

`routes/console.php` planifie deux tâches — `selflow:sync-ecritures` toutes les
cinq minutes depuis le lot 5, `portail-fne:importer` toutes les heures depuis
le lot 9. **Aucune des deux ne tournait.** Un planificateur Laravel ne
s'auto-déclenche pas : il lui faut `php artisan schedule:run` appelé chaque
minute, par le cron du serveur ou par le planificateur de tâches de Windows.
Vérifié le 21/08/2026 : aucune tâche de ce nom n'existait sur le poste.

La conséquence dépassait l'import du portail : **la reprise des écritures
Comptaflow en échec n'avait jamais eu lieu**, et rien ne le signalait, puisqu'une
tâche jamais lancée ne produit ni journal ni erreur.

Posé sur le poste de développement le 21/08/2026 :

- tâche Windows « Selflow - planificateur », toutes les minutes, sans fin ;
- elle appelle `storage/app/planificateur-selflow.vbs`, qui lance
  `php artisan schedule:run` **fenêtre masquée**. Sans ce lanceur, une console
  noire s'ouvrirait soixante fois par heure sur l'écran de qui travaille. Le
  script porte les chemins de ce poste et vit dans `storage/app`, que git
  ignore : il n'est ni versionné ni déployé.

**Reste à poser en production** (Linux) :
`* * * * * cd /chemin/selflow && php artisan schedule:run >> /dev/null 2>&1`.
À ajouter à `deploy-production.sh`, qui n'en dit rien aujourd'hui.

### La tolérance de transition de la passerelle — **FERMÉE AU LOT 23**

Un appel entrant sans en-tête `X-Company-Key` passait sur le seul secret
partagé, des deux côtés : un secret volé écrivait et lisait dans n'importe
quel dossier. Les quatre blocs sont tombés ensemble — voir 23.3 —, et les
épreuves qui documentaient la porte ouverte ont cédé la place à celles du
refus 401 (Unauthorized — non authentifié).

`list-companies` reste accessible sans clé, par choix : il rapproche un
dossier qui n'est pas encore lié.

### Le secret partagé et les clés versionnées — **À RÉVOQUER**

`selflow-comptaflow-secret-2026` a circulé en clair et doit être changé dans
les deux `.env` avant toute mise en service.

Le dépôt **Comptaflow** versionne par ailleurs deux secrets en clair : une clé
d'API Gemini dans `.env.example`, et un `APP_KEY` réel dans `.env.example2`.

Le propriétaire précise que la production tourne sur `.env`, **pas** sur
`.env.example2` — la clé versionnée n'est donc pas, en principe, celle qui
chiffre les données. Deux vérifications restent dues avant de s'en satisfaire :

1. **comparer** l'`APP_KEY` du `.env` de production à celle du fichier
   versionné. Si elles coïncident, elle chiffre la copie de sauvegarde de la
   clé de liaison, et quiconque a lu le dépôt la déchiffre ;
2. **retirer les deux fichiers du dépôt** et révoquer la clé Gemini chez le
   fournisseur. Ce qui est entré dans l'historique d'un dépôt y reste : le
   retrait du fichier ne retire pas le secret.

Rien d'équivalent côté Selflow : aucun fichier d'environnement n'est versionné,
et la recherche de secrets écrits en dur ne remonte rien.

### ~~Taxes supportées à l'achat~~ — **TRANCHÉ ET RETIRÉ au lot 12.1**

Le propriétaire a choisi le retrait, le 24/08/2026. Voir le lot 12.1.

### ~~Taxes personnalisées à l'achat~~ — **TRANCHÉ ET RETIRÉ au lot 12.6**

Le propriétaire a choisi le retrait, le 24/08/2026. Et le constat qui figurait
ici était **incomplet** : `achat_taxes` n'était pas dormante, elle était
**remplie par le formulaire et relue par personne**. Voir le lot 12.6.

### Stock

- ~~`quantite_disponible` est un `integer` — le référentiel livre des kg,
  litres, sacs. 12,5 kg de cacao deviennent 12.~~ **CORRIGÉ au lot 3.1** — voir
  le lot 3 pour le détail de la chaîne.
- ~~Deux portes pour la même entrée : `AchatControleur` incrémente à
  l'enregistrement de la facture, `StockControleur` incrémente à la réception.
  Rien n'interdit les deux.~~ **CORRIGÉ au lot 3.3** : la facture pose
  `quantite_receptionnee`, la ligne quitte la file des réceptions.
- ~~`VenteControleur:698` **supprime** les mouvements de stock à la
  modification d'une vente. Un journal se contre-passe, il ne s'efface pas.~~
  **CORRIGÉ au lot 3.3** : `StockService::contrePasserLaPiece()`, et le modèle
  refuse désormais toute suppression.
- ~~Le couple « décrémenter puis écrire le mouvement » est recopié dans plus
  de douze endroits, sur sept contrôleurs et deux contrôleurs d'API.~~
  **CORRIGÉ au lot 3.2/3.3** : `StockService` est la seule porte.
- ~~`reference_document` est une chaîne libre, pas une relation.~~
  **CORRIGÉ au lot 3.2** : couple `piece_type` / `piece_id`, la chaîne restant
  pour l'affichage.
- ~~Une **fiche de stock est créée pour tous les types de produits**, y compris
  les services, avec un minimum de 5 : un service apparaît en permanence dans
  les alertes de rupture.~~ **CORRIGÉ au lot 2** : `ProduitControleur` sort
  avant la boucle et `PointDeVenteControleur` saute l'article si
  `estStockable()` est faux. Même règle dans `poserStockInitial()`. Pour un
  cabinet comptable, dont tous les articles sont des missions, le tableau de
  bord n'annonçait jusqu'ici que des ruptures sur des choses qui ne s'épuisent
  pas.
- ~~Les avoirs réinjectent le stock automatiquement, sans jamais demander si
  la marchandise revient vendable, en rebut, ou pas du tout.~~ **CORRIGÉ au
  lot 3.4** — le choix existait à l'écran mais s'écrivait dans une colonne
  inexistante ; voir le lot 3.4.

### Comptabilité

- ~~Aucun compte de stock (31, 32, 33, 36) ni de variation (6031, 6032, 6033,
  736) n'est mouvementé.~~ **CORRIGÉ au lot 4.2** : `InventairePermanentService`,
  appelé depuis la porte unique du stock.
- ~~Pas de coût de revient : `produits.prix_achat` est un prix catalogue
  figé.~~ **CORRIGÉ au lot 4.2** : CUMP (Coût Unitaire Moyen Pondéré) par fiche
  de stock, alimenté par le prix réellement payé.

### Passerelle Comptaflow — **LE CORRECTIF A ÉTÉ PERDU**

Le correctif du lot 5 avait bien été appliqué côté Comptaflow, commit
`b3bd59b` du 9 août 2026 (« Déversement Selflow : idempotence, tiers, exercice
comparé, et un secret qui n'est plus public »).

**Un `git push --force` sur `main` le 12 août l'a effacé de l'historique.**
Le commit existe encore dans le dépôt — `git cat-file -t b3bd59b` répond —
mais il n'est plus atteignable depuis `main` :
`git merge-base --is-ancestor b3bd59b HEAD` échoue. `ExternalSyncController`
est revenu à sa version d'avant, vérifié ligne à ligne :

| Vérification | État au 14/08/2026 |
|---|---|
| `cle_selflow` (idempotence) | absent de tout `app/` |
| `compte_tiers` | absent du contrôleur de synchronisation |
| `exercice_debut` / `exercice_fin` | absents |
| `n_saisie` | de nouveau `$refPiece ?: 'SELF_' . time() . '_' . $count` (ligne 486) |
| Exercice | de nouveau celui **actif** chez Comptaflow, sans comparaison (ligne 411) |

Or **Selflow envoie désormais ces cinq champs** : le `DeverserEcritureComptaflow`
les met dans chaque payload. Comptaflow les reçoit et les ignore. Conséquences
en l'état :

- rejouer une synchronisation **duplique tout**, et la balance double ;
- le relevé d'un client particulier reste impossible : tout retombe sur le
  compte collectif `411000` ;
- une pièce d'un exercice clos se range dans l'exercice courant.

**Le correctif a été refait — 15/08/2026.** `git cherry-pick b3bd59b` échoue
sur un poste de travail ordinaire (`fatal: bad revision`) : l'objet n'a jamais
été récupéré localement. Il a donc été reporté sur `a5da35d`, conflit résolu,
et livré sous deux formes dans `PASSERELLE-COMPTAFLOW/` :

| Fichier | Rôle |
|---|---|
| `0002-deversement-selflow-sur-a5da35d.patch` | le correctif, vérifié : `git apply --check` passe sur `a5da35d` |
| `CONSIGNES-POUR-COMPTAFLOW.md` | le dossier complet, autoportant : contexte, raison de chaque changement, application, vérification au `curl`, plan comptable |

Le conflit portait sur la résolution du compte : `main` avait retouché le bloc
en ligne là où le correctif le déplace dans `compteGeneral()` / `tiers()`.
**La version du correctif l'emporte** — sa logique remplace l'ancienne, elle
ne s'y ajoute pas.

Ces deux fichiers se donnent tels quels à une session Comptaflow, qui n'a
besoin de rien d'autre. Cette session-ci lit le dépôt Comptaflow mais ne peut
pas y pousser : `add_repo` refuse les ajouts entre propriétaires différents.

**Le correctif est poussé — vérifié le 15/08/2026.** Il vit sur la branche
`claude/passerelle-selflow-deversement` du dépôt Comptaflow, commit `0407335`.
**`main` est resté sur `a5da35d` : la fusion n'est pas faite.**

Contrôlé sur la branche, pas supposé : `cle_selflow`, `compte_tiers`,
`exercice_debut`, `hash_equals`, `desaccordDExercice()` et `compteGeneral()`
sont là ; `n_saisie` prend la clé ; la migration d'idempotence est présente.
Il ne reste aucune valeur de secret en dur — les douze appelants lisent la
même clé de configuration, sans repli, et les seules occurrences des anciennes
chaînes sont les commentaires qui expliquent leur retrait.

Un second commit y ajoute deux choses que je n'avais pas vues :

- **un septième point d'entrée restait ouvert.** `syncStatus` lisait
  `config('app.external_sync_secret', 'selflow-local-secret')` — une **autre**
  clé, absente de `config/app.php`, et une **autre** valeur de repli en clair.
  C'était donc toujours la chaîne publique qui faisait foi, quoi qu'on mette
  au `.env`, pendant que les six autres étaient refermés ;
- la route morte `POST /load-syscohada` vers une méthode `private` est
  supprimée, et aucune vue ne la référençait.

**À faire en même temps que la fusion :** poser `EXTERNAL_SYNC_SECRET`
dans les deux `.env`, même valeur. Sans elle la synchronisation refuse tout —
c'est le comportement voulu, mais il faut le savoir avant de conclure à une
régression. Et considérer `selflow-comptaflow-secret-2026` comme compromis :
il est dans l'historique public.

### Plan comptable de Comptaflow — le référentiel existe bien

Correction du constat précédent, qui portait sur le mauvais chemin.

Comptaflow **possède** son référentiel SYSCOHADA : `config/syscohada_complet.php`,
**1 259 comptes**, chargeable par entreprise depuis l'écran de configuration
(`AdminConfigController::loadSyscohadaPlan`), en trois formats — SYSCOHADA
(2-4), **COMPTES SAGE (6)**, DC-KNOWING (8). La table `plan_comptables` est
`company_id`, donc chaque entreprise en a sa copie et la modifie sans gêner
les autres.

Le chargement est **à la demande, jamais automatique** : une entreprise neuve
part d'un plan vide tant que personne n'a cliqué.

**Selflow émet des numéros à 6 chiffres** (`411000`, `701000`, `443100`,
`521000`…). Le format à charger est donc **« COMPTES SAGE (6) »** : c'est le
seul des trois où les comptes de Selflow tombent sur des comptes existants du
référentiel. En 2-4, `701000` ne correspond à rien — le déversement le crée à
la volée avec le libellé de l'écriture pour intitulé, et le plan se remplit de
comptes bâtards à côté des vrais.

Le classeur `modele_plan_comptable.xlsx` est un **modèle d'import** pour un
plan déjà existant venu d'ailleurs, pas la source du référentiel. Son contenu
d'exemple (« ELIKET MARKET ») ne dit rien de l'état réel des plans en base.

**Bug repéré au passage, hors passerelle :** `routes/web.php:510` route
`POST /load-syscohada` vers `loadSyscohadaPlan`, **déclarée `private`** →
500 (Internal Server Error — erreur interne du serveur). Les trois routes
`-4`, `-6`, `-8` passent par des méthodes publiques et fonctionnent.

### Passerelle Comptaflow — anomalies d'origine

- `deverserEcritures` prend l'exercice **actif** de Comptaflow sans jamais le
  comparer à la date de l'écriture.
- `linkCompany` ne vérifie aucune concordance d'exercice à la liaison.
- L'analytique n'est **jamais** alimentée : zéro occurrence d'`AxeAnalytique` ou
  de `SectionAnalytique` dans le contrôleur de synchronisation, alors que
  Comptaflow possède tout le module.
- **Quatre champs manquent au déversement**, alors que Selflow les possède :

  | Colonne Comptaflow | Reçoit aujourd'hui | Devrait recevoir |
  |---|---|---|
  | `n_saisie` | la référence de pièce, sinon `'SELF_' . time()` | `operations.numero_saisie`, unique par entreprise |
  | `plan_tiers_id` | deviné en cherchant le compte dans le plan tiers | `ecritures_comptables.compte_tiers` |
  | `plan_analytique` | jamais renseigné (booléen) | le drapeau, avec le point de vente |
  | *(analytique)* | rien | `ecritures_comptables.point_de_vente_id` |

  Le repli `'SELF_' . time()` est aussi ce qui interdit toute idempotence : deux
  déversements de la même écriture produisent deux numéros de saisie différents.
- Un journal inconnu se replie sur le premier de la liste : une vente peut
  atterrir dans le journal des achats, silencieusement.
- Un compte absent est créé avec `type_de_compte => 'actif'` en dur et le libellé
  de l'écriture pour intitulé — cela pollue le plan comptable de Comptaflow.
- Aucune idempotence : rejouer une synchronisation redéverse les mêmes écritures.

### Gestionnaire d'exceptions — **CORRIGÉ**

Le gestionnaire interceptait **toutes** les exceptions et renvoyait la page
« 500 — panne détectée » pour chacune. En production, cela voulait dire qu'une
adresse mal tapée, un accès refusé, une session expirée — et surtout **un
formulaire mal rempli, dont la saisie était perdue** — affichaient une panne.
Chacune déclenchait en prime un courriel d'alerte à deux adresses : un robot
cherchant `/wp-admin` inondait la boîte aux lettres.

`App\Exceptions\Panne::estUne()` fait le tri : seules les erreurs serveur
méritent la page de panne. Découvert en écrivant les tests de l'écran
superadmin, qui recevaient 500 là où ils attendaient 403 et 404.

### Comptes de produit — **CORRIGÉ**

`produits.compte_vente` et `compte_achat` étaient obligatoires, avec pour
valeurs par défaut `701100` et `601100` — précisément les positions que l'acte
uniforme réserve à la ventilation géographique. Tout produit créé sans compte
explicite atterrissait donc en « Dans la Région ». Et l'obligation forçait à
inventer un compte pour une matière première, qui ne se vend pas.

Les deux colonnes sont devenues facultatives, sans valeur par défaut.

Au passage : `Produit` n'avait aucune relation vers sa catégorie, et une
colonne `categorie` — l'ancien libellé libre — masquait toute relation
homonyme. D'où `categorieRelation()`.

### Importations — **CORRIGÉ**

Le constat d'origine — « cinq types seulement, colonnes incomplètes » — est
levé. Le lot 6.6 a porté l'import à **sept modules** : points de vente,
clients, fournisseurs, utilisateurs, produits (24 colonnes), stock
d'ouverture, immobilisations. Les sept sont branchés à un écran.

**Dernier manque, corrigé le 15/08/2026 :** la colonne `sous_categorie`
figurait au modèle des articles et **n'était jamais lue**. Un catalogue
arrivait rangé par famille seulement, et la sous-famille se ressaisissait
fiche par fiche. Elle est désormais résolue par son nom.

Un nom qui ne désigne rien — famille comme sous-famille — **refuse la ligne
avec son motif** au lieu de la ranger « sans famille » en la comptant pour un
succès. Ce silence-là faisait croire l'import complet, et l'administrateur ne
s'en apercevait qu'à la première recherche au catalogue.

La borne d'entreprise passe par la famille : `sous_categories` ne porte pas
d'`entreprise_id`, elle ne tient à son entreprise que par sa `categorie_id`.
Une recherche sur le seul nom aurait rattaché un article à la sous-famille
d'un concurrent — cinq épreuves couvrent le point, dont la simulation
d'attaque.

Restent hors import, par choix : le plan comptable et les codes journaux, que
Selflow livre par son propre référentiel, et les soldes d'ouverture
comptables, qui appartiennent à Comptaflow.

### Numéro de tiers et compte général — **CORRIGÉ**

Relevé par le propriétaire du projet le 15/08/2026. **Ce sont deux choses
différentes**, et il ne faut pas les confondre :

| Notion | Colonne | Exemple |
|---|---|---|
| Compte général de rattachement | `compte_comptable` | `411000`, `401000` |
| Numéro de tiers | `numero_tiers` | `411001`, `411KONE` |

La distinction existait déjà en base, et l'écriture les range dans deux
colonnes séparées — `compte_debit` / `compte_credit` pour le général,
`compte_tiers` pour le tiers, jamais l'un à la place de l'autre. Un seul
endroit du code écrit dans `ecritures_comptables`, précisément pour ça.

**Cinq défauts autour, tous corrigés :**

1. **La numérotation automatique démarrait à `411000`** — le compte collectif
   lui-même. Le premier client de chaque entreprise portait donc, comme numéro
   de tiers, le numéro du collectif : son relevé remontait le solde de tous les
   autres. La séquence part de `001`, et la migration renumérote les fiches
   déjà fautives sur la première place libre ;
2. **le numéro n'acceptait que des chiffres** (`^411[0-9]*$`). `411KONE` est
   une convention répandue, elle était refusée ;
3. **aucune cohérence n'était vérifiée** : rien n'empêchait de donner `411002`
   à un client et de le rattacher à `401000`. L'écriture partait alors sur le
   collectif fournisseurs avec un tiers client ;
4. **rien n'interdisait de saisir le collectif lui-même** comme numéro de
   tiers ;
5. **la vente de passage ne portait aucun tiers.** Sans client nommé,
   `compte_tiers` restait vide et tout retombait sur `411000` : le grand livre
   ne distinguait plus les ventes de comptoir des créances d'un client
   identifié.

**La règle vient de Comptaflow, et ce n'est pas un détail de forme.**
`ExternalSyncController::tiers()` retrouve un tiers **par égalité de chaîne**
sur `numero_de_tiers`. Une convention différente d'un côté et de l'autre, et
plus aucun tiers n'est reconnu : chaque écriture déversée retombe sur son
compte collectif, sans que rien ne le signale.
`NumerotationTiersService` reproduit donc
`AdminConfigController::getNextTierNumber()` à l'identique :

| Élément | Règle |
|---|---|
| Préfixe | **Deux** caractères — les deux premiers chiffres du collectif : `41`, `40` |
| Longueur totale | **Six**, séquence comprise. Doit valoir `companies.tier_digits` chez Comptaflow |
| `numeric` *(défaut)* | préfixe + séquence → `410001`, `400001` |
| `alphanumeric` | préfixe + **trois lettres** du nom + séquence → `41KON1`, `40KOF1` |

Le réglage vit sur l'entreprise, comme les comptes par défaut, et se change
depuis les paramètres — où l'écran rappelle qu'il doit être le même que dans
Comptaflow. Les deux conventions **cohabitent** : une entreprise qui change
d'avis ne voit pas sa séquence repartir de `0001` sur un numéro déjà pris. Un
nom sans lettre — « 123 » — retombe sur la base numérique ; Comptaflow y met
« XXX », ce qui créerait une famille de tiers tous nommés pareil.

**Le numéro ne se saisit plus, ni à la création ni à la modification.** Le
système le fabrique. Changer le numéro d'un tiers déjà déversé le rendrait
introuvable chez Comptaflow : ses écritures futures retomberaient sur le
collectif pendant que les anciennes resteraient sur l'ancien numéro.

**L'import filtre, comme Comptaflow le fait au déversement.** Un fichier vient
de partout — d'un autre logiciel, d'un tableur retouché à la main — et rien n'y
garantit la convention. Trois motifs de rejet, et dans les trois cas le système
renumérote : le numéro vaut le compte collectif ; son préfixe ne correspond pas
au rattachement ; sa longueur n'est pas la bonne. Un numéro déjà pris est
également écarté.

**Le client de passage** est une fiche unique par entreprise — `410000`
rattaché à `411000` — posée à la souscription, et créée à la demande pour les
entreprises déjà en service. `400000` en pendant pour les fournisseurs. C'est
la place zéro : elle précède la séquence, qui démarre à 1, et ne la fera donc
jamais avancer — au contraire d'un numéro haut comme `419999`, qui pousserait
le suivant hors de la longueur permise.

Vingt-deux épreuves dans `NumerotationTiersTest`.

### Libellés d'écriture — l'intitulé du compte tient lieu de libellé — **CORRIGÉ au lot 12.2**

Relevé par le propriétaire du projet le 15/08/2026, et vérifié dans le code.
**Livré le 24/08/2026** — voir le lot 12.2. Le constat ci-dessous est conservé :
c'est lui qui dit pourquoi le chantier existait.

Une seule chose diffère de ce qui était proposé ici : **le défaut n'est pas
`{piece} — {tiers}` mais l'ancien texte, à l'identique.** Changer le libellé de
toutes les entreprises d'office aurait modifié leur journal sans qu'elles
l'aient demandé ; le nouveau gabarit est proposé à l'écran, il ne s'impose pas.

**Ce sont deux choses différentes.** L'intitulé du compte appartient au plan
comptable : 701000 s'appelle « Ventes de marchandises », et cela ne change
jamais. Le libellé de l'écriture dit ce qui s'est passé — quelle pièce, avec
qui. Selflow met aujourd'hui le premier à la place du second.

Pour une facture FA-0042 de ciment et fer à béton, vendue à ABC SARL :

| Ligne | Ce qui s'écrit | Verdict |
|---|---|---|
| En-tête de l'opération | `Vente de marchandises` | **intitulé du compte**, déduit de la racine 701 |
| Client 411000 | `FA-0042 / Facturation Vente` | le tiers manque |
| Produit 701000, ≤ 3 articles | `FA-0042 / Ciment, Fer à béton` | correct |
| Produit 701000, > 3 articles | `FA-0042 / Vente de marchandises…` | **intitulé du compte** |
| TVA 443100 | `FA-0042 / TVA Collectée Vente` | correct |
| Règlement | `Rglt/FA-0042/Vente Ciment, Fer à béton` | le tiers manque |

Deux fois sur six, c'est l'intitulé du compte qui sert de libellé, et **le nom
du tiers n'apparaît jamais**. Or `grand_livre.blade.php:21` affiche déjà
« 701000 — Ventes de marchandises » en tête de colonne : le répéter dans
chaque ligne n'apprend rien et occupe la place de ce qui manque.

Le mécanisme n'est pas mauvais partout : la référence de pièce est là, les
articles remontent quand ils tiennent, et au-delà de trois la liste complète
part dans la colonne `description` que la vue déplie au clic — un libellé de
cinq cents caractères serait illisible. C'est déjà mieux que le texte fixe
d'origine, « Vente — Facture X » répété à l'identique partout.

**Deux manques, donc, et non un seul :**

1. l'intitulé du compte sert de libellé d'opération, et le tiers est absent ;
2. rien n'est paramétrable — l'assemblage est écrit dans
   `ComptabiliteService`.

Le correctif proposé traite les deux : une table `modeles_libelles` portée par
`entreprise_id`, six gabarits, des jetons `{piece}` `{tiers}` `{produits}`
`{point_de_vente}` `{date}`, et **`{piece} — {tiers}` par défaut**. Les
écritures déjà passées ne sont jamais réécrites : un libellé est ce qu'il
était au jour de la pièce.

### Souscription — les points de vente disparaissaient — **CORRIGÉ**

Signalé le 15/08/2026 : la section « Points de vente » de la barre latérale
s'évanouissait au cours du paramétrage, sans message.

La liste des modules livrés à tout le monde vivait **en double** —
`SouscriptionControleur::modulesProposes()` pour afficher les cases à cocher,
`SouscriptionProfilService::ouvrirLesModules()` pour écrire `modules_actifs`.
Les deux copies avaient dérivé de la même façon : `points_de_vente` manquait
aux deux. Tant que `modules_actifs` restait vide, la barre latérale affichait
tout par défaut ; l'étape 4 l'écrivait enfin, et la section disparaissait.

Aucune route ne porte `modules:points_de_vente` — les écrans restaient
joignables, seul le menu s'était fermé. C'est ce qui a rendu la panne muette.

Trois corrections :

- **une seule liste**, `Entreprise::MODULES_SOCLE`, lue aux deux endroits ;
  une épreuve refuse qu'on en recrée une copie ;
- **`Entreprise::MODULES_STRUCTURELS`** — `principal` et `points_de_vente` ne
  se décochent pas. Ce dernier ne porte pas que les sites : **le personnel et
  les habilitations vivent derrière lui**, et le retirer priverait
  l'administrateur de l'écran où il gère ses propres utilisateurs et leurs
  droits. Personne ne fait ce choix en connaissance de cause ;
- une case désactivée **n'est pas transmise** par le navigateur : le rattrapage
  se fait côté serveur, où un formulaire forgé le rencontre aussi.

Structurel ne veut pas dire hors de contrôle : **un superadmin qui ferme le
module le garde fermé.** Le parcours ne peut pas ouvrir ce que les droits
refusent — une épreuve le vérifie.

Six épreuves dans `ParcoursSouscriptionTest`. Trois d'entre elles échouent si
l'on retire la correction ; c'est vérifié, pas supposé.

### Modèles d'import de Comptaflow — les quatre fichiers ne s'importent pas

Vérifié fichier par fichier le 15/08/2026, en rejouant la logique des trois
importeurs (`MasterPlanImport`, `MasterTiersImport`, `MasterJournalImport`,
qui lisent par indice : `row[0]` numéro, `row[1]` intitulé, `row[2]` type).

Les quatre classeurs de `public/templates/import/` **ne sont pas des
modèles** : ce sont des exports Sage bruts d'ELIKET MARKET, tirage du
22/01/2026, bandeau de titre et cellules fusionnées compris.

| Fichier | Contient | Ce que l'import en tire |
|---|---|---|
| `modele_plan_comptable.xlsx` | 26 comptes | **0** — `row[0]` vaut « Détail », aucun chiffre |
| `modele_plan_tiers.xlsx` | 2 tiers | **2 lignes inversées** — un tiers numéroté « FOURNISSEUR », intitulé « 401000 » |
| `modele_codes_journaux.xlsx` | 1 journal | 1 ligne sans son type |
| `modele_ecritures.xlsx` | 6 feuilles d'impression | rien — **aucune route ne l'importe** |

S'y ajoutent deux défauts de code : `plan_tiers.compte_general` est `NOT NULL`
et l'importeur ne le renseigne pas (violation d'intégrité même avec un bon
fichier) ; et `AdminConfigController:520` construit `MasterPlanImport` sans le
chemin du fichier, donc `detectDelimiter()` retombe toujours sur `;`.

Et le dépôt **publie la comptabilité réelle d'un client**.

**Les quatre classeurs refaits sont dans
`PASSERELLE-COMPTAFLOW/modeles-import/`** — une feuille, une en-tête,
l'ordre que les importeurs lisent, exemples SYSCOHADA neutres. Vérifiés :
7 comptes, 4 tiers, 5 journaux retenus, seule l'en-tête écartée. La marche à
suivre est en section 7 de `CONSIGNES-POUR-COMPTAFLOW.md`.

### B2B

Le flux va de la demande de prix à la proposition, puis crée directement une
vente et un achat. **L'étape du devis n'existe pas** : ni pièce opposable, ni
validité, ni acceptation, ni renégociation.

- **Le B2B est une fonctionnalité incluse, non un module — tranché par le
  propriétaire du projet.** Le groupe de routes `admin.b2b.*` ne porte donc
  aucun `modules:b2b`, contrairement à `ventes`, `achats`, `stock`,
  `production` et `comptabilite` : une entreprise qui a `ventes` ou `achats`
  a le B2B avec. Ce n'est pas un oubli — le menu le disait déjà, en rangeant
  les liens B2B sous ces deux sections plutôt que sous une section propre.
  `b2b` figure encore dans `Entreprise::TOUS_LES_MODULES` : la valeur reste
  acceptée pour ne pas casser les entreprises qui la portent déjà, mais elle
  ne commande rien. Un test verrouille le comportement.

---

## 7. Ce qui est sain, vérifié

Pour ne pas re-auditer inutilement :

- Aucune interpolation de variable dans du SQL brut.
- Aucun modèle avec `$guarded = []`.
- `$request->all()` n'apparaît qu'à l'intérieur d'un validateur.
- Les routes superadmin sont derrière `role:superadmin`.
- Le B2B vérifie systématiquement que la négociation concerne l'entreprise.
- La connexion est limitée en tentatives, sur le web comme sur l'API.
- La normalisation n'apparaît que sur les écrans de factures ; devis, commandes
  et bons de livraison n'en portent pas, et le serveur refuse toute pièce dont
  l'étape n'est pas « Facture ».
- La double normalisation est bloquée des deux côtés.
- L'état `normalise` est porté par la pièce : l'admin voit partout ce qu'un
  responsable a certifié dans son point de vente.

---

## 8. Conventions de travail

- Développement sur `claude/selflow-remises-taxes-dgi-a5je2b`, puis fusion dans
  `main` à chaque lot.
- Toujours préciser **sur quel dépôt** un envoi a été fait — Selflow ou
  Comptaflow.
- `php artisan test` et `php artisan verifier:variables` avant chaque envoi.
- Les commentaires de code expliquent **pourquoi**, en rapportant ce qui avait
  échoué — pas ce que le code fait, qui se lit.
- **Ne jamais retoucher une migration déjà appliquée en production.** Elle ne
  se rejouera pas : le fichier changera, la base non. Ce qui manque se pose par
  une migration nouvelle, datée du jour. Deux incidents en sont venus — les
  colonnes de `entreprises` le 20 juillet, celles de `produits` le même jour,
  qui ont bloqué le déploiement du 27 août (lot 21).
- **Un déversement est un import.** Ce qui entre chez Comptaflow prend la
  convention du dossier et garde son numéro d'origine dessous ; Selflow ne
  dicte jamais la configuration d'un dossier (lot 23).
- **Une migration décrit un état, pas un geste.** Ce qu'elle retire, elle
  vérifie d'abord que c'est là ; ce qu'elle pose, elle vérifie d'abord que ce
  ne l'est pas. `MigrationsRejouablesTest` le tient.

### Le plan de travail en PDF

`Plan-de-travail-Selflow.pdf`, à la racine, est la version lisible hors dépôt
de ce journal : l'état des lots, ce qui reste chez le propriétaire, ce qui
reste chez le mainteneur de Comptaflow, la règle d'or FNE, le choix
d'imprimante, la comptabilité. **Le mettre à jour fait partie du lot**, comme
ce journal — le propriétaire le demande à chaque fois.

Il était fabriqué par un script reportlab, `plan.py`, perdu avec la session
qui le tenait. Depuis la 9ᵉ édition, il est écrit en HTML et imprimé par
Chrome sans affichage ; la source reste hors dépôt, et c'est le PDF qui fait
foi.

| Édition | Date | Pages | Ce qu'elle ajoute |
|---|---|---|---|
| 1<sup>re</sup> | 15/08/2026 | 8 | l'état initial, TERNE, l'imprimante, la comptabilité |
| 2<sup>e</sup> | 15/08/2026 | 10 | la passerelle fusionnée, les modèles d'import, les libellés (section 7) |
| 3<sup>e</sup> | 16/08/2026 | 14 | la numérotation des tiers (section 8), la page d'accueil (section 9), le filtrage à l'import, `tier_digits` à vérifier chez Comptaflow |
| 4<sup>e</sup> | 21/08/2026 | 16 | les lots 9 et 10 au tableau, les écritures de vente (section 10), la création d'un compte (section 11), le point d'entrée à écrire chez Comptaflow porté en tête des points bloquants, trois décisions arrêtées de plus |
| 5<sup>e</sup> | 24/08/2026 | 17 | le lot 11 (section 12), le volet achat des écritures — le 401 et la TVA déductible par nature —, le régime d'imposition au volet FNE, deux décisions arrêtées de plus, et le point de la colonne `montant_autres_taxes` à trancher |
| 6<sup>e</sup> | 24/08/2026 | 18 | le lot 12 (section 13) : la colonne de taxes retirée, le résultat par site, et ses cinq décisions. La section 7 passe de « ce que je propose » à « ce qui a été livré » ; les deux chantiers de confort quittent la liste de ce qui reste, où il ne demeure que le point d'entrée de Comptaflow |
| 7<sup>e</sup> | 25/08/2026 | 20 | le lot 13 (section 14) : la photo de fond et son vrai motif, le secteur déduit du parcours, le verrou sur ce qui porte des données, les modules rouverts, `selflow:photos`. Les lots 12 et 13 entrent au tableau des lots livrés ; la section 13 dit désormais que les deux tables de taxes de l'achat sont parties, et que ce retrait a mis au jour l'absence de ligne de TVA au pavé de l'achat. Trois coupures de page forcées sont remplacées par des espaces : elles laissaient trois feuillets à trois ou cinq lignes |
| 8<sup>e</sup> | 27/08/2026 | 32 | les lots 14 à 20 (sections 15 à 21), et les sept lignes correspondantes au tableau des lots livrés. La section 2.2 change de nature : le point d'entrée qui reçoit le référentiel **n'est plus le point bloquant** — la session Comptaflow l'a livré —, remplacé par la rotation des clés et sa période de grâce, le retrait conjoint des tolérances de transition, la fenêtre de liaison qui demande encore le mot de passe d'un client, l'`APP_URL` erronée et les fichiers d'exemple qui portent une clé. Un tableau nouveau dit ce que la session Comptaflow a livré et trouvé — dont `tier_digits` qui valait 8 et non 6. `EXTERNAL_SYNC_SECRET` passe de « à poser » à **« à changer »** et rejoint ce qui revient au propriétaire : la valeur en place est publiée dans l'historique |
| 9<sup>e</sup> | 14/09/2026 | 13 | les lots 21 à 24 (sections 22 à 25). La section 2 change de nature : ce qui reste n'est plus du code mais un ordre de déploiement — Selflow, Comptaflow, puis l'alignement des lignes déjà reçues. Les tolérances, la rotation et la liaison depuis Comptaflow passent de « à faire » à « livré ». La section 8 dit que la convention des tiers ne commande plus la passerelle. Refait en HTML imprimé par Chrome : `plan.py` est perdu |
| 10<sup>e</sup> | 14/09/2026 | 14 | le lot 25 (section 26) : les branches fusionnées sur `main`, dont le portail FNE du collaborateur, et les comptes transportés en ligne par leur empreinte. Le déploiement gagne deux étapes : les comptes, et le planificateur |

### L'état de l'application en PDF

`Etat-de-Selflow.pdf`, à la racine, répond à une autre question que le plan de
travail. Le plan regarde **devant** — ce qui reste à faire, dans quel ordre,
et chez qui. L'état regarde **ce qui est** : ce que l'application sait faire
aujourd'hui domaine par domaine, la conformité fiscale acquise, la passerelle,
les portes qui ont été fermées, les épreuves qui gardent l'ensemble, et les
trois choses qui séparent encore le projet d'une exploitation réelle.

Il se donne à lire par quelqu'un qui ne connaît pas le dépôt — un associé, un
cabinet, un client. Les deux documents ne se remplacent pas : ils se lisent
ensemble.

| Édition | Date | Pages | Chiffres arrêtés |
|---|---|---|---|
| 1<sup>re</sup> | 21/08/2026 | 7 | 711 épreuves / 3 331 vérifications, 262 classes PHP, 317 routes, 94 migrations, 171 révisions, révision `6bb1b16` |
| 2<sup>e</sup> | 21/08/2026 | 7 | le lot 9 : 752 épreuves / 3 441 vérifications, 264 classes, 95 migrations, 176 révisions, révision `5113e9d`. La passerelle n'est plus décrite comme bidirectionnelle — elle ne l'était pas |
| 3<sup>e</sup> | 21/08/2026 | 7 | le lot 10 : 779 épreuves / 3 514 vérifications, 268 classes, 97 migrations, 180 révisions, révision `af62a53`. La création d'un compte entre au tableau des domaines |
| 4<sup>e</sup> | 24/08/2026 | 8 | le lot 11 : 810 épreuves / 3 612 vérifications, 269 classes, 111 migrations, 187 révisions, révision `9d819c1`. Le 401 et la TVA déductible par nature à la ligne « Achats », les articles sans gestion de stock à la ligne « Stock », la question FNE avant toute information fiscale à la ligne « Création d'un compte » ; le point d'entrée à écrire chez Comptaflow porté en tête des points bloquants, et la colonne `montant_autres_taxes` au tableau de ce qui reste à trancher |
| 5<sup>e</sup> | 24/08/2026 | 7 | le lot 12 : 847 épreuves / 3 684 vérifications, 275 classes, 113 migrations, 190 révisions, révision `a3d9630`. Les libellés et le résultat par site entrent à la ligne « Comptabilité » ; la table des chantiers proposés disparaît — il n'en reste aucun |
| 6<sup>e</sup> | 25/08/2026 | 8 | le lot 13 : 885 épreuves / 3 767 vérifications, 276 classes, 319 routes, 116 migrations, 195 révisions, révision `8d7d6ad`. Une ligne « Paramétrage » entre au tableau des domaines ; la photo de fond rejoint la ligne « Ventes ». La ligne « Taxes personnalisées à l'achat » quitte ce qui reste — les deux tables sont supprimées — et cède la place au diagnostic des photos |
| 7<sup>e</sup> | 27/08/2026 | 10 | les lots 14 à 20 : 1 040 épreuves / 4 152 vérifications, 283 classes, 322 routes, 119 migrations, 205 révisions, révision `0b329c4`. Une ligne **« Points de vente »** entre au tableau des domaines — le nom du site part à la DGI, l'application n'en invente plus aucun, et le site actif survit à la déconnexion ; la ligne « Comptabilité » dit que le plan OHADA est livré **en entier** et non plus par ses 41 comptes communs. La section 3 gagne « Une clé par dossier, et non un secret pour tous » ; la section 4 gagne cinq portes fermées de plus, dont la clé qui se collait dans un formulaire et l'annuaire des clients qu'un secret volé ouvrait. Le tableau des épreuves gagne un domaine « Passerelle et liaison » et dit combien d'épreuves tombent sans leur correctif. Une section 7 nouvelle résume les sept lots ; la section 8 est l'état du dépôt |
| 8<sup>e</sup> | 14/09/2026 | 5 | les lots 21 à 24 : 1068 épreuves / 4216 vérifications, 323 routes, 120 migrations, 218 révisions. La section 3 devient « un déversement est un import » ; la section 4 gagne les tolérances fermées, la liaison qui ne se détourne pas et l'avoir de BAPA ; la section 6 porte l'ordre de déploiement. Refait en HTML imprimé par Chrome : `etat.py` est perdu |
| 9<sup>e</sup> | 14/09/2026 | 5 | le lot 25 : 1221 épreuves / 4836 vérifications, 243 révisions. Le portail FNE entre au tableau des domaines ; la sécurité gagne le fichier de comptes retouché ; le déploiement, les comptes et le planificateur |

Fabriqué par `etat.py`, dans le répertoire de travail de la session, non
versionné — comme `plan.py`, c'est le PDF qui fait foi.


---

### Lot 136 — Entrées de stock isolées par point de vente — **EN COURS**

Demande du propriétaire, le 04/11/2026 : les listes de produits et les
informations affichées après sélection d'un point de vente ne doivent pas
mélanger les dépôts.

**Constat dans StockControleur::entree().**

- Le formulaire chargeait tout le catalogue stockable de l'entreprise, sans
  appliquer Produit::visiblesAuSite(). Un article référencé sur EDEN 1
  pouvait donc être proposé lors d'une entrée destinée à EDEN 2.
- Le tableau « Dernières entrées » ne filtrait que par entreprise : il
  mélangeait les mouvements de tous les sites.
- enregistrerEntree() vérifiait l'appartenance de l'article à l'entreprise,
  mais pas son référencement sur le site destinataire. Un POST forgé pouvait
  donc enregistrer un article d'un autre dépôt.

**Correctif préparé sur entrees-stock-par-point-de-vente.**

- La liste d'articles applique visiblesAuSite($pointDeVenteId) et ne charge
  que la fiche de stock du site choisi.
- L'historique est limité au site destinataire ; sans site choisi, il reste
  vide.
- Le serveur recontrôle le référencement de chaque article sur le site
  destinataire avant d'écrire le moindre mouvement.
- L'écran nomme explicitement le site dont les articles et l'historique sont
  affichés.
- Deux épreuves sont ajoutées à ArticlesParSiteTest : liste/historique
  séparés par site, et refus d'un POST contenant un article d'un autre site.

**Données historiques et migrations.**

- Aucune migration de données n'est ajoutée à ce lot : le correctif porte sur
  le filtrage et la validation, pas sur les quantités déjà enregistrées.
- La migration existante 2026_10_20_000001 a déjà renseigné stocks.reference :
  les fiches à zéro sans mouvement ont été décochées sur les sites où l'article
  n'avait pas servi. Un article jamais servi nulle part est resté référencé
  partout, faute de site d'origine démontrable ; ce cas historique reste commun
  jusqu'à ce que le gérant décide de son affectation.
- Le lot 115 précise que le lot 114 a fermé les saisies hors site mais n'a
  déplacé aucun mouvement ancien. Le diagnostic existant
  php artisan selflow:diagnostic-stock-sites "poissonnerie EDEN" est en
  lecture seule : il liste les entrées par site et les mouvements saisis par
  un membre affecté hors de son site.
- Aucun résultat de ce diagnostic n'a encore été exécuté sur la base de
  production d'EDEN dans cette session. Ne pas prétendre que les données
  historiques sont propres avant d'avoir lancé la commande sur le serveur.
  Un écart avéré se corrige par un transfert de stock validé par le gérant ;
  on ne réécrit pas l'historique en masse.

**État.** Modifications et épreuves ajoutées sur la branche. php artisan test
et php artisan verifier:variables restent à exécuter avant fusion dans
main, puis synchronisation des deux dépôts.


### Lot 138 — Relevé des ventes FNE : le verrou qui ne se rendait pas — **TERMINÉ le 23/11/2026**

Branche `releve-ventes-fne-verrou`. Signalé en production le 23/11/2026,
toutes les cinq minutes, à l'actualisation des ventes FNE :

    ventes : dossier absent, rien à ramasser — …/storage/app/portail-fne/ventes
    ventes[1864699A] : rien lancé — un relevé est déjà en route.

**Lecture.**

- « Dossier absent » : `ventes.js` n'a **jamais** déposé de relevé. Le
  sous-dossier `ventes/` ne se crée qu'à l'écriture du premier fichier. Le
  scraper échoue donc avant, ou ne démarre pas.
- « Déjà en route » : le verrou (`portail_fne_releve_ventes_<NCC>`, vingt
  minutes) n'était rendu **que** par l'écran qui interroge le statut. Lancé
  par le planificateur, un relevé gardait son verrou vingt minutes, qu'il soit
  fini ou mort, et trois passages sur quatre se taisaient.
- Un scraper qui meurt avant d'écrire son marqueur de fin (`--status-file`)
  restait « en cours » : module Node manquant, Chromium tué par
  l'hébergeur. La cause réelle n'était écrite que dans
  `storage/logs/portail-fne-vente.log`, que rien ne signalait.

**Correctif** (`ScraperPortailFneService`, pour les ventes, les achats et
les avoirs).

- Le numéro du processus détaché est retenu (`nohup … & echo $!`). Un
  processus mort sans marqueur se lit `interrompu` (`exit_code` -1).
- Avant chaque lancement, le relevé précédent est examiné :
  - **réussi** : verrou rendu, marqueur rangé, le relevé suivant part au pas
    prévu ;
  - **échoué ou interrompu** : une ligne `error` **une seule fois**, avec le
    fichier où lire la sortie du scraper. Le verrou est gardé jusqu'à son
    terme : relancer toutes les cinq minutes un relevé qui échoue
    présenterait le mot de passe du client au portail de la DGI douze fois
    par heure.
- « Déjà en route » dit depuis combien de minutes, ou « pause jusqu'à
  HH:MM » après un échec.
- L'écran d'actualisation renvoyait vers `portail-fne-sorties.log`, qui
  n'est pas le bon fichier. Il nomme désormais `portail-fne-vente.log` (achat,
  avoir), et distingue un arrêt sans marqueur d'une erreur.

**Hors périmètre gelé** : ni `FneService`, ni payload, ni colonnes `fne_*`.

**À faire sur le serveur**, après déploiement :
`php artisan optimize:clear && php artisan optimize`, puis lire
`storage/logs/portail-fne-vente.log`. Au prochain passage, `laravel.log` (ou
`portail-fne-vente.log`) dira « relevé échoué — … » avec la cause. **La cause
première n'est pas encore établie** : la sortie de Node sur le serveur n'a pas
été lue d'ici. L'hébergement est un cPanel mutualisé
(`/home/cp2255957p00/public_html`), où Chromium peut être refusé ou tué.

**Cause établie le 23/11/2026, et corrigée sur le serveur.** La sortie de
Node dans `portail-fne-vente.log` disait : *« You are running Node.js 18.20.8.
Playwright requires Node.js 20 or higher. »* Le lanceur
`~/node-fne-wrapper.sh` pointait sur l'environnement Node 18 de cPanel
(`~/nodevenv/…/18/bin/node`), et Playwright 1.55.1 exige Node 20. Le
scraper s'arrêtait au chargement de Playwright, avant d'écrire son
marqueur de fin : c'est exactement le cas « mort sans marqueur » que ce lot
rend visible.

- Le lanceur pointe désormais sur `/opt/alt/alt-nodejs22/root/usr/bin/node`
  (v22.23.5). La copie d'avant est `~/node-fne-wrapper.sh.node18`. La ligne
  `LD_LIBRARY_PATH` vers `~/local-libs` (bibliothèques de Chromium) est
  gardée.
- Relevé manuel : 29 factures de vente sur 36 pièces (01/01 → 23/11/2026),
  `1864699A_20261123.json`, importées par `portail-fne:importer-ventes`
  (29 nouvelles, rattachées à DC-KNOWING CGA).
- Les relevés des achats et des avoirs passent par le même lanceur : ils
  échouaient de la même façon, et sont réparés du même coup.
- **Ne pas revenir à Node 18**, et vérifier la version de Node avant toute
  montée de version de Playwright.

**Ensuite, le même jour : deux retours du propriétaire.**

1. *« L'utilisateur ne doit pas voir cette erreur. »* L'écran affichait « le
   scraper s'est arrêté sans terminer… consultez storage/logs/… ».
   - Tout échec d'un relevé (ventes, achats, avoirs fournisseurs, avoirs) ne
     rend plus à l'écran qu'un pop-up : *« Une erreur s'est produite. Veuillez
     réessayer plus tard ou contacter le service assistance au 07 67 13 19
     93. »* Il s'efface après **10 s**. La demande disait « qui disparaît
     en… » sans la durée : 10 s est un choix, à corriger s'il le faut
     (`duree` dans `window.selflowErreurTache`, gabarit `application`).
   - Le numéro vient de `SELFLOW_ASSISTANCE_TELEPHONE` (défaut ci-dessus).
   - Le détail part au journal (`[relevé FNE] …`, avec l'utilisateur et
     l'entreprise) par `FneDashboardControleur::erreurReleve()`.
   - Le pop-up « Relevé non reçu » du rejet de normalisation, qui parlait du
     scraper, prend le même message.
2. *Chromium avorte au démarrage* (« Received signal 6 », 02:05, alors que
   02:00 était passé). Les relevés des achats et des ventes partent tous deux
   à `*/5`, **à la même minute** : deux Chromium ensemble sur un compte
   plafonné en processus (constat du 15/09/2026).
   - `fne.js` exporte `lancerNavigateur()` : un verrou de fichier
     (`storage/app/portail-fne/navigateur.lock`, pid dedans) fait passer les
     scrapers **l'un après l'autre**. Le suivant attend jusqu'à 4 min
     (`FNE_ATTENTE_NAVIGATEUR_MS`). Un verrou laissé par un processus mort est
     repris.
   - Un lancement qui avorte est retenté : 3 essais à 15 s d'écart
     (`FNE_ESSAIS_LANCEMENT`, `FNE_PAUSE_ENTRE_ESSAIS_MS`).
   - Éprouvé ici avec un vrai Chromium : deux scrapers lancés ensemble passent
     à 6 s d'écart, le verrou est rendu, un verrou orphelin est repris.

- `ReleveDesVentesVerrouTest` (+1 : l'écran ne montre que le message de
  l'assistance). Suite : 1 975 épreuves, 1 757 passantes, mêmes 175 échecs
  qu'avant le lot.

### Lot 139 — Le tableau de bord du Hub, repris du serveur — **TERMINÉ le 23/11/2026**

Branche `tableau-de-bord-api-mobile`. Le serveur de production avait 54
commits que GitHub n'avait pas : des fusions de `git pull`, les 19 anciens
commits de mel (déjà dans IT), une migration pivot en double sans effet
(`2026_11_11_000004`, la table est posée par `2026_11_10_000002`), et deux
commits faits sur place :

- `9fe7a41` (22/10/2026) : `DashboardApiController`, l'API que lit le
  FlowHub. **Repris** (auteur d'origine conservé). Le chiffre d'affaires
  écarte devis et bons de commande, déduit les avoirs, ne compte pas deux
  fois un reçu remplacé ; « payée » suit les statuts Crédit / Avance ; blocs
  fiscalité, trésorerie, créances, dettes, stock, CA par site, vendeurs ; un
  bloc qui échoue est signalé dans `avertissements` sans faire tomber les
  autres. Les clés lues par l'ancien Hub sont gardées.
- `48f90d9` (27/10/2026) : « sauvegarde locale » — `comptes-selflow.json`
  (**empreintes bcrypt des comptes**), `error_log`, un `.php.old`. **Non
  repris** ; ces fichiers sont désormais dans `.gitignore`. **Ne jamais faire
  `git push` depuis le `main` du serveur.**
- Non repris : `Operation.php` (une requête ajoutée et jamais lue, reste de
  fusion) et `LiaisonComptaflowService.php` (remise en forme seule).

Le serveur reçoit le code par `git fetch` / `git merge` ; le compte GitHub
du serveur (`bleibaulouh`) n'a pas l'écriture sur IT, et il est recommandé de
lui donner une clé de déploiement **en lecture seule**. Une fois ces deux
branches dans `main`, réaligner le serveur sur `origin/main` (avec une
branche de sauvegarde).

- `TableauDeBordApiHubTest` (5). Suite sur la branche : 1 974 épreuves,
  1 756 passantes, mêmes 175 échecs qu'avant.

- `ReleveDesVentesVerrouTest` (5). Suite : 1 974 épreuves, 1 756 passantes,
  175 en échec, 5 ignorées. **Les 175 échecs existaient avant ce lot**
  (1 969 / 1 751 / 175 sur `main`, mêmes épreuves) : la suite n'est pas verte
  sur `main` depuis les commits des 19-20/11 ; `FnePayloadTest` passe.

### Lot 140 — Portail FNE : trois passages par jour, 5 min entre deux actualisations — **TERMINÉ le 23/11/2026**

Branche `releve-ventes-fne-verrou`. Demandes du propriétaire, le 23/11/2026.

- **Trois passages automatiques par jour** (`PORTAIL_FNE_PASSAGES`, défaut
  `01:00,13:00,20:00`). À chacun : la fiche, les ventes, les achats, les
  avoirs, à 5 min d'écart. Plus de relevé toutes les 5 min, plus de fiche
  chaque heure, plus de relevé à la connexion
  (`PORTAIL_FNE_RELEVE_A_LA_CONNEXION` passe à `false`). Raison : un seul
  Chromium suffit à saturer le compte mutualisé (« fork: Resource
  temporarily unavailable »). Les imports (PHP seul) gardent leur pas.
- **Cinq minutes entre deux actualisations**, par entreprise, tous boutons
  confondus : le serveur répond 429 et l'écran affiche le temps restant,
  décompté à la seconde, pendant 3 s.
- **« Actualiser » des écrans Gestion FNE, Situation générale et Factures &
  Reçus** relève tout le portail (ventes, achats, avoirs), range, puis
  rafraîchit (`fne.actualiser_tout`). Il ne faisait que relire la base.
- **Test ou production selon l'accès de l'entreprise**
  (`AdressePortailFne`) : la règle de `FneService` — relue, pas modifiée —
  vaut désormais pour le scraper (`FNE_URL` passé au processus) et pour les
  liens « Consulter FNE ». **`FNE_API_URL_PRODUCTION` doit être posée** dans
  le `.env` du serveur ; `FNE_PORTAIL_URL_PRODUCTION` si l'hôte du portail
  diffère de celui de l'API. Sans elle, tout reste sur le test, comme la
  certification.
- **Une seule entreprise par relevé** (`EntreprisePortailFne`) : celle dont
  les accès FNE sont autorisés au téléchargement, et non la première qui
  porte le NCC. Deux « DC-KNOWING CGA » (n° 10 et 29) partageaient
  `1864699A` ; la n° 10 est devenue « DC-KNOWING TEST », et les 29 factures
  ont été déplacées vers la n° 29 à la main.
- Message d'assistance : **3 s**. La section « Fiscalité & DGI » devient
  **« FNE DGI »** (menu, paramètres, habilitations, modules).
- Scrapers : un relevé figé est arrêté au bout de 8 min
  (`FNE_DUREE_MAX_RELEVE_MS`), le suivant attend jusqu'à 12 min
  (`FNE_ATTENTE_NAVIGATEUR_MS`), les profils Chromium abandonnés sont
  nettoyés, les options se règlent par `FNE_CHROMIUM_ARGS`.

### Lot 141 — Les factures émises sur le portail FNE deviennent des ventes — **TERMINÉ le 23/11/2026**

Branche `integration-factures-fne-portail`. **Exception n° 3 de `CLAUDE.md`,
sur demande explicite du propriétaire** : « faire comme si on avait
normalisé depuis Selflow ». Rien ne part à la DGI ; `FneService`, les
payloads, le QR et le timbre ne sont ni appelés ni modifiés. On écrit sur la
vente ce que la plateforme a déjà certifié : `normalise`, `numero_fne`,
`fne_invoice_id`, lien de vérification, montants et timbre de la DGI.

- **Page « Factures FNE à intégrer »** (Ventes). Pour chaque facture relevée :
  - point de vente : `clientPointOfSale` de la facture (« PDV-marcory »),
    rapproché par le nom ; à choisir sinon ;
  - client : `clientNcc` / `clientCompanyName`, retrouvé ou créé ; un
    « Client de passage » reste sans fiche ;
  - chaque ligne : article par code (`reference`) puis par libellé ;
  - « Intégrer comme vente normalisée », « Écarter », et « Intégrer celles
    qui sont prêtes ».
- **Jamais de doublon** : une facture dont le numéro FNE existe sur une vente
  d'une entreprise du même NCC est rapprochée, jamais reprise. Le 23/11, 12
  des 29 factures avaient été normalisées depuis Selflow sous la n° 10.
- **L'encadré documentaire disparaît** de « Factures vente » : un bandeau
  renvoie à la page d'intégration tant qu'il en reste.
- **Comptes** : article reconnu → la chaîne habituelle (exception, config
  globale, famille, défaut). Ligne hors catalogue → compte saisissable sur
  la page, proposé ainsi : configuration globale générale, sinon
  **706000** pour une entreprise de services (secteur de sa fiche DGI),
  **701000** sinon. Il est gardé sur la ligne (`vente_details.compte_vente`).
  Par la même occasion, une ligne libre d'une vente ordinaire suit désormais
  la configuration globale de l'entreprise au lieu de tomber en 701000.
- **Règlement** : `paymentMethod` `deferred` → Crédit (créance) ; les autres
  → Payé, avec écriture de règlement et trésorerie, comme une vente saisie.
- **Page « Proposition entrée/sortie »** (Stock) : chaque ligne stockable
  d'une facture intégrée y devient une sortie proposée, **Valider** (sortie
  au CUMP — Coût Unitaire Moyen Pondéré —, refusée si le stock manque) ou
  **Refuser** (rien ne bouge). Table `propositions_stock`.
- **Au déploiement : `php artisan migrate --force`**
  (`2026_11_23_000001`). Avant la migration, les pages ne tombent pas : la
  proposition de stock est simplement sautée, et la colonne de compte
  ignorée.

- `IntegrationFacturesPortailFneTest` (5), `EntreprisePortailFneTest` (3),
  `AdressePortailFneTest` (4), `ReleveDesVentesVerrouTest` (8). Suite :
  1 989 épreuves, 1 771 passantes, mêmes 175 échecs qu'avant ces lots.

### Lot 142 — Page d'accueil 3D, « Voir une démo », politique d'utilisation — **TERMINÉ le 23/11/2026**

Branche `integration-factures-fne-portail`. Demandes du propriétaire.

- **La page d'accueil est refaite, fixe** (`vitrine/accueil3d.blade.php`) et
  centrée sur la normalisation. La scène 3D (three.js r128, **servi par le
  domaine** dans `public/vendor/three` : la CSP refuse tout CDN) montre des
  factures qui partent des points de vente, traversent l'anneau de la DGI et
  en ressortent certifiées (code QR, « CERTIFIÉE FNE ») vers la pile
  comptable. Sections : parcours d'une facture, conformité, gestion,
  points de vente, applications DC-Knowing. Mouvement réduit respecté.
- **Retirés** : « Voir la documentation » (il n'y en a pas), la section de
  l'équipe et celle du directeur. Plus de tiret long ni de souligné dans le
  texte visible (une épreuve le tient).
- **« Voir une démo »** : adresse, numéro WhatsApp, deux cases (chef
  d'entreprise, employé). Table `demandes_demo` (migration
  `2026_11_23_000002`). Le superadmin a une page **« Demandes de démo »**
  (à la place de « Vitrine publique », même habilitation `gestion_vitrine`) :
  les demandes rangées par client, la démo à déposer (fichier ou lien, avec
  son message), et « Transmettre la démo » qui l'envoie **par courriel** et
  **sur WhatsApp** (par le relais des alertes s'il est configuré, sinon
  `wa.me` ouvre la conversation avec le message déjà écrit). Le fichier est
  servi par un lien signé de 30 jours.
- **Politique d'utilisation** publique (`/politique-utilisation`), écrite
  d'après l'application : compte et accès, FNE (pièce certifiée non
  modifiable, avoir, nom du point de vente, accès FNE chiffrés), données et
  cloisonnement, loi n° 2013-450, conservation, abonnement, bon usage,
  assistance. **À faire relire par un juriste.**
- L'écran superadmin de composition de la vitrine n'est plus au menu ; son
  code et ses épreuves de gestion restent, les épreuves de rendu public des
  sections sont retirées avec la page qu'elles décrivaient.

### Lot 143 — Cloisonnement du stock entre sites — **TERMINÉ le 23/11/2026**

Audit du 23/11/2026 (lecture du code et preuve par épreuves). **Fermé** :

- l'API prenait le site dans `X-Point-De-Vente-Id` sans le vérifier : un
  responsable écrivait un mouvement sur le site **d'une autre entreprise**.
  `SiteAutorise::pourRequete()` (entreprise + affectation) dans les API
  vente, achat, admin et stock ; `StockService::mouvementer` refuse un site
  qui n'est pas de l'entreprise de l'article ;
- l'API des mouvements et du stock montrait tous les sites à un membre
  affecté ;
- « Proposition entrée/sortie » : liste et validation limitées au site ;
- le middleware du site ramène aussi `pdv_id`, `site`,
  `point_de_vente_source_id`.

**Fermé ensuite, le même jour** : middleware `piece.du_site`
(`PieceDuSiteAffecte`) sur admin, caissier et API, qui refuse à un membre
affecté toute pièce de l'adresse portant un autre site (un transfert passe
s'il part de son site ou y arrive) ; listes limitées au site du membre
(réceptions, livraisons, transferts, ordres de production, consignations,
analyse d'activité, tableau de bord général) ; fiche article d'un seul site,
sans repli sur la fiche d'un autre ; source d'un transfert imposée ; produit
fini d'une fiche technique référencé sur le seul site actif ; vue « tous les
sites » qui ne masque plus une rupture par la somme des seuils ; alertes au
stock du site concerné ; `ProduitApi::creer` référencé sur un site, quantité
de départ par mouvement. `CloisonnementStockEntreSitesTest` : 7 épreuves.

**Restait ouvert au premier passage** (désormais fermé, voir ci-dessus) :
réceptions et livraisons (listes et validation sans filtre de site),
`BonLivraisonControleur`, `facturerLaCommande` / `annuler`, transferts (liste
et source libres, quantité d'un autre site révélée), fiche article (stock de
tous les sites, repli `stocks->first()`), production (ordres d'autres sites,
fiche technique référencée partout), tableau de bord général (`pdv_id`),
agrégat « Tous » de l'écran Stock (seuils additionnés), consignations,
`analyseActivite`, `ProduitApi::creer`. Règle à suivre : `SiteAutorise::verifier()`
sur toute action par identifiant de pièce.

- `CloisonnementStockEntreSitesTest` (4), `AccueilEtDemoTest` (5),
  `IntegrationFacturesPortailFneTest` (+1 : un client avec NCC est créé même
  « de passage »). Suite : 1 989 épreuves, 1 771 passantes, mêmes 175 échecs.

### Lot 144 — Panne des factures de vente, accueil clair, rapport PDF, guide — **TERMINÉ le 23/11/2026**

- **Panne** « Undefined variable $statutsFiltre » (factures de vente, 04:43) :
  la forme courte de `@php`, sur une ligne, avalait le bloc `@php` suivant de
  la vue (lot 141). Forme bloc, et `VuesSansPhpCourtMelangeTest` interdit le
  mélange dans toutes les vues.
- **Accueil** : les couleurs de l'application (bleu marine et blanc, comme
  la page des offres) au lieu du fond sombre ; la facture de la scène 3D
  reprend la mise en page d'une vraie pièce certifiée (encadré de l'émetteur,
  numéro, code QR, logo FNE, tableau, totaux) ; l'anneau prend l'orange du
  logo FNE.
- **Rapport d'activité en PDF** : bouton « Exporter en PDF » sur l'analyse
  d'activité, A4 avec logo et filigrane, chiffres clés, graphique des ventes
  et achats sur douze mois, points de vente, articles, vendeurs, modes de
  paiement, dépenses. Rendu à partir des données mêmes de l'écran.
- **Guide d'utilisation** public (`/guide`), lié depuis l'accueil et le menu
  du profil. Points à confirmer relevés en le rédigeant : la saisie d'un
  acompte sur devis (le bloc de paiement est masqué à la saisie), l'écran
  d'arrivée d'un responsable de point de vente à la connexion, et la page
  des points de vente qui parle encore d'un « relevé chaque nuit ».

- `RapportActivitePdfTest` (1). Suite : 1 994 épreuves, 1 776 passantes,
  mêmes 175 échecs qu'avant.

### Lot 145 — Tous les types de pièces du portail intégrés ; Chromium sobre — **TERMINÉ le 23/11/2026**

**Chromium (07:07 et 07:18 en production).** `FNE_CHROMIUM_ARGS="--no-sandbox
--no-zygote"` avait été posé dans le `.env` : sans `--single-process`,
l'hébergement refuse les fils (`pthread_create: Resource temporarily
unavailable`). **`--single-process` reste obligatoire sur ce serveur ;
retirer `FNE_CHROMIUM_ARGS` du `.env`.** Par défaut, `fne.js` lance
désormais Chromium avec le moins de fils possible (V8 sur un fil, une
rastérisation, ni GPU ni audio séparé), et attend 8 s quand il prend un
navigateur que le précédent vient de rendre (« Target crashed » de 07:18).
Éprouvé ici : **en `--single-process`, Chromium n'accepte qu'un seul
contexte sur toute sa vie** ; un script qui en ouvrirait un second (plusieurs
logins dans un même processus) tomberait. Selflow lance un processus par
login, ce qui convient.

**Les quatre natures de pièces** passent par « Factures FNE à intégrer »,
rangées par nature :

| Pièce du portail | Devient |
|---|---|
| facture émise | vente normalisée (lot 141) |
| avoir émis (`refund`) | avoir de vente rattaché à sa facture (`parentReference`), normalisé, proposition d'**entrée** |
| facture reçue | achat (fournisseur par son NCC), numéro du fournisseur gardé, proposition d'**entrée** (réception au prix d'achat) |
| avoir reçu | avoir d'achat rattaché à son achat, proposition de **sortie** (retour fournisseur) |

- Un avoir dont la facture d'origine n'est pas dans Selflow attend :
  « intégrez-la d'abord ».
- Une facture reçue déjà passée en écriture au relevé est **contre-passée**
  à l'intégration : l'achat porte la charge, une seule fois.
- Une pièce reçue déjà saisie comme achat (même numéro fournisseur) est
  rapprochée, jamais reprise. Notre propre BAPA n'est jamais proposé.
- Ligne d'achat hors catalogue : compte saisissable, proposé par la
  configuration globale, sinon 601000 (`achat_details.compte_achat`,
  migration `2026_11_23_000003`).
- La famille de menu « Finance & fiscalité » devient **« Finance & FNE »**.

- `IntegrationFacturesPortailFneTest` (+4). Suite : 1 998 épreuves, 1 780
  passantes, mêmes 175 échecs qu'avant.

### Lot 146 — Page d'intégration vide ; rapport PDF complet, par site — **TERMINÉ le 23/11/2026**

- **Page « Factures FNE à intégrer » vide** alors que le bandeau annonçait
  158 factures : le filtre « notre propre BAPA » (lot 145) reconnaissait un
  BAPA à l'émetteur portant notre NCC, ce qui est le cas de toute facture
  émise. Il ne s'applique plus qu'aux pièces reçues. Page paginée par 25 ;
  « Intégrer celles qui sont prêtes » traite 40 pièces par clic (le
  serveur coupe une requête trop longue).
- **Rapport d'activité PDF complet** : en plus de l'écran, créances
  clients, dettes fournisseurs, TVA collectée, déductible et nette,
  factures normalisées et non normalisées, valeur du stock au CUMP, résultat
  comptable par site (celui de « Résultat par site »), stock par site
  (articles, valeur, alertes, ruptures).
- **Rapport d'un seul site** : choix « Toute l'entreprise » ou un site à
  côté du bouton d'export ; l'écran accepte aussi `?site=`. Un membre
  affecté n'a que le sien.
- **Proposition du propriétaire, non retenue pour l'instant** : un seul
  passage automatique qui relève tous les types puis les répartit. Les
  relevés fonctionnent ; on n'y touche pas tant que ce n'est pas nécessaire.

### Lot 147 — « Tout intégrer », groupes d'entreprises — **TERMINÉ le 23/11/2026**

- **Factures FNE à intégrer** : plus de boîte de confirmation ; « Tout
  intégrer » enchaîne les lots de 20 côté serveur jusqu'au bout, montre la
  progression, et s'arrête sur ce qui reste à compléter à la main. Le bouton
  « Factures » devient « Retour aux factures de vente ». La liste défile
  dans un panneau.
- **Groupes d'entreprises** (`superadmin/groupes`, habilitation
  `gestion_entreprises`) : le superadmin lie des entreprises, coche les
  **administrateurs** autorisés (d'une entreprise du groupe), et active le
  groupe. L'administrateur autorisé voit « Changer d'entreprise » dans son
  menu de profil ; changer bascule son compte (`entreprise_id`), son site
  (le seul de l'entreprise, sinon à choisir) et vide la période et le site
  de la session. Un compte = une adresse : c'est le compte qui change
  d'entreprise, pas un second compte. Migration `2026_11_23_000004`.
- Accueil : la pastille « Conforme à la FNE de la DGI Côte d'Ivoire » est
  retirée.

- `GroupesEntreprisesTest` (4).

### Lot 148 — « À valider », robot FNE en direct, champs de la démo — **TERMINÉ le 23/11/2026**

- **Superadmin, Entreprises : carte « À valider »** : inscriptions en
  attente (cochées puis « Valider la sélection », sauf celles dont le pack
  reste à choisir), paiements d'abonnement à confirmer (« Confirmer » sur
  la ligne), et les compteurs des stickers, liaisons Comptaflow et
  exercices antérieurs, qui mènent à leur écran.
- **Superadmin : « Robot FNE en direct »** (`superadmin/robot`, habilitation
  `tableau_de_bord_superadmin`) : par entreprise autorisée, l'état des trois
  relevés (en cours depuis, terminé, en pause après échec avec l'heure du
  nouvel essai, libre) et le dernier import ; qui tient le navigateur ; les
  trois prochains passages ; les 80 dernières lignes des journaux, en
  couleur. Rafraîchi toutes les 3 s (pas quand l'onglet est caché).
- **Demandes de démo** : le champ de fichier, celui du lien et le message
  sont alignés, à la même hauteur.

- `SuperadminAValiderEtRobotTest` (2).

### Lot 149 — Tiers reconnus par NCC, notification à chaque dépôt — **TERMINÉ le 23/11/2026**

- **Factures FNE à intégrer, choix B du propriétaire** : une pièce dont le
  client (ventes, avoirs émis) ou le fournisseur (achats, avoirs reçus) existe
  déjà dans Selflow sous le même NCC porte la pastille « Client reconnu par
  NCC » / « Fournisseur reconnu par NCC ». Elle reste sur la page, rien ne
  s'intègre seul. Nouveau bouton « Intégrer les reconnus par NCC » : même
  boucle par lots de 20 que « Tout intégrer », limitée aux reconnues.
  (`IntegrationFacturePortailService::tiersReconnuParNcc`, paramètre
  `reconnus` de `integrerPretes`.)
- **La notification ne partait presque jamais** : dans
  `PortailFneNotificationService`, `groupBy('entreprise_id')` renumérotait les
  clés, si bien que les identifiants d'import lus par `keys()` valaient 0, 1…
  et ne correspondaient à aucun détail. Corrigé (`pluck('id')`).
- **Une notification par dépôt du robot**, même quand le fichier est identique
  à la veille (« déjà lu ») : les imports rendent `chemin` et `depose_le`
  (date d'écriture du fichier) ; un dépôt se notifie une fois, retenu en cache
  (`fne_depot_notifie_*`), le rangement toutes les 5 minutes ne renotifie pas.
- Tests : 2 ajoutés à `IntegrationFacturesPortailFneTest`. Suite : 213
  échecs/erreurs, exactement ceux de `main` (la référence comptait jusqu'ici
  les seuls « failures », 175 ; les 38 « errors » y étaient déjà).

### Lot 150 — Selflow sur mesure — **TERMINÉ le 23/11/2026** (branche `application-sur-mesure`)

Décisions du propriétaire : sous-domaine Selflow **et** domaine propre, au
choix du superadmin par entreprise ; les DNS sont gérés par DC-Knowing ;
« Propulsé par DC-KNOWING » sur toutes les pages de l'espace.

- **Pas de redirection** : l'adresse de l'entreprise pointe sur le serveur
  (cPanel : domaine ajouté vers le dossier `public` de Selflow ; une fois pour
  toutes `*.selflow.ci` pour les sous-domaines ; AutoSSL). Le middleware
  `ReconnaitreEspaceSurMesure` (groupe web) reconnaît l'entreprise à l'hôte,
  correspondance en cache (`espace_hote_*`, versionnée, effacée à chaque
  enregistrement), table absente = Selflow standard.
- Table `espaces_sur_mesure` (migration `2026_11_23_000005`, gardée), modèle
  `EspaceSurMesure` : adresses, couleurs, logos, image de fond, modèles,
  textes, atouts, coordonnées, modules (`accueil`, `connexion`, `couleurs`).
- **Accueil** : modèles Horizon, Immersion, Épure, ou « Sur mesure » (vue
  dédiée `Vues/sur-mesure/espaces/entreprise-{id}.blade.php`). Sans le module
  accueil, l'adresse ouvre la connexion.
- **Connexion** : modèles Panneau, Plein écran, Carte. Pas d'inscription ni de
  Google sur l'espace. Seuls les utilisateurs de l'entreprise et le
  superadmin entrent (même message qu'un mot de passe faux) ; un compte d'une
  autre entreprise déjà connecté est déconnecté.
- **Couleurs dans l'application** : `--primary`, menu latéral, logo et nom de
  l'entreprise, « Propulsé par DC-KNOWING ». « Changer d'entreprise » masqué
  sur une adresse sur mesure.
- **Superadmin, « Selflow sur mesure »** (habilitation `gestion_entreprises`) :
  liste avec recherche, fiche à onglets Domaine (instructions DNS, bouton
  « Vérifier les adresses »), Identité, Page d'accueil, Connexion, Modules
  (dont « Espace actif »), aperçus des deux pages même inactif.
- Images servies par `espace.media` (public, sans SVG).
- Configuration : `SELFLOW_DOMAINE_RACINE` (défaut selflow.ci),
  `SELFLOW_IP_SERVEUR`, `SELFLOW_CIBLE_CNAME`. `SESSION_DOMAIN` doit rester
  vide (sinon la session se partagerait entre sous-domaines).
- La FNE n'est pas touchée.
- `EspaceSurMesureTest` (7). Suite : 213, identiques à `main`.

### Lot 151 — Habillage complet, section « Sur mesure », Abonnement / réabonnement — **TERMINÉ le 23/11/2026**

- **L'entreprise est habillée à ses couleurs partout**, qu'elle arrive par son
  adresse ou par celle de Selflow (module « couleurs », espace actif ;
  `EspaceSurMesure::habillagePour`, en cache). Le superadmin garde Selflow,
  sauf à l'adresse d'un espace.
- **Les endroits fixes qui changent** passent tous par des variables CSS,
  avec la valeur Selflow en repli (aucun changement pour les autres
  entreprises) : `--primary`, `--primary-d`, `--primary-pale`,
  `--primary-halo`, `--bg3`, `--info`, `--marque-600/700/800/900`,
  `--sidebar-bg`, `--sidebar-accent`, `--titre-page`. Menu latéral (fond,
  élément actif, point de vente, période), boutons, liens, onglets, en-têtes
  de tableaux, focus, pastilles, titres de pages, bandeaux, pagination,
  cases à cocher, initiales de l'avatar. Les 37 écrans de l'application qui
  portaient le bleu en dur (`#002B5C`, `#001F42`, `#1e3a8a`, `#1e40af`,
  `#1d4ed8`, `#2563eb`) les lisent désormais, **dans les styles seulement**
  (les couleurs des graphiques, en JavaScript, restent). Exclus : factures,
  documents imprimés et PDF (gelés ou sans habillage), vitrine, superadmin.
  Règle pour la suite : une couleur de marque s'écrit `var(--primary, #002B5C)`.
- **Section « SUR MESURE »** dans le menu du superadmin : « Espaces sur
  mesure » et « Mise en ligne : procédure » (`superadmin.sur_mesure.procedure`).
- **Procédure explicite**, différente pour le sous-domaine (tout chez nous :
  cPanel, Domaines, AutoSSL) et le domaine propre (zone DNS de l'entreprise
  d'abord, A ou CNAME, propagation, puis cPanel et AutoSSL après
  propagation ; domaine nu = A obligatoire, MX à ne pas toucher). Tableau des
  différences ; la fiche de l'entreprise reprend les deux marches à suivre avec
  ses propres valeurs.
- **« Paiements d'abonnement » devient « Abonnement / réabonnement »** :
  onglet Abonnements (à terme, bientôt à terme sous 10 jours, en cours, et les
  paiements à confirmer en tête) et onglet Paiements reçus. Chaque abonnement
  se **prolonge ou se met à jour à tout moment** (`superadmin.paiements.prolonger`) :
  changer d'offre, ajouter des mois (depuis l'échéance qui court encore, sinon
  aujourd'hui) ou fixer une échéance précise ; chaque prolongation est inscrite
  aux paiements.
- Tests : 2 ajoutés à `EspaceSurMesureTest` (9). Suite : 213, identiques à `main`.

### Lot 152 — Panne SF-261123-EED9CF sur `/admin` — **TERMINÉ le 23/11/2026**

- **Cause** : la référence se calcule sur classe, fichier et ligne ; recherchée
  dans le code, elle désigne une `ViewException` née de
  `UrlGenerationException` (« Missing required parameter »). Le menu
  « Changer d'entreprise » (lot 147) chargeait les entreprises du groupe en
  `entreprises:id,nom`, sans `uuid` : dès qu'un administrateur appartenait à
  un groupe actif, **toutes ses pages** tombaient en panne.
- **Correctif** : `uuid` chargé dans `GroupeEntreprises::entreprisesAccessibles`,
  et surtout `IdentifiantOpaque::getRouteKey()` va chercher l'`uuid` d'un
  modèle chargé sans lui (sans le marquer modifié) : la même erreur ne peut plus
  faire tomber une page, sur aucun des 23 modèles concernés.
- Le 403 « Vous n'avez pas les droits nécessaires pour cette page » sur
  `/admin` pour un compte superadmin est normal : l'espace `/admin` est
  réservé aux administrateurs d'entreprise (`role:admin`).
- Méthode à retenir : une référence SF-… se retrouve hors ligne en calculant
  `crc32b(classe|chemin serveur|ligne)` sur les fichiers du dépôt et les vues
  compilées.
- Test ajouté à `GroupesEntreprisesTest` (échoue sans le correctif). Suite : 213,
  identiques à `main`.


### Lot 153 — Sur mesure pour FOR MEN (coiffure et beauté) — **TERMINÉ le 23/11/2026**

- SF-261123-EED9CF confirmée par le détail de la panne : c'est bien le menu
  « Changer d'entreprise » (LA GROIRE SARL, membre d'un groupe), corrigé au
  lot 152.
- **Adresses** : le domaine est `dc-knowing.com`, Selflow est servi à
  `selflow.dc-knowing.com`. Racine par défaut `dc-knowing.com` (espace :
  `formen.dc-knowing.com`), cible CNAME `selflow.dc-knowing.com`. Sous-domaines
  réservés : selflow, comptaflow, www, mail, webmail, cpanel… La procédure
  vise le dossier de selflow.dc-knowing.com, pas celui du site principal.
- **Identité, zone par zone** : ① fond du menu, ② élément actif du menu (ces
  deux-là réglables à part ou « automatiques », tirées de ③), ③ boutons et
  liens, ④ titres des pages, ⑤ logo blanc, ⑥ logo couleur, ⑦ icône
  d'onglet, ⑧ photo. Chaque réglage dit où il agit ; l'aperçu à droite porte
  les mêmes numéros et suit les choix en direct (couleurs et images).
- **Module « Fiche client enrichie »** : style habituel, type de cheveux ou de
  peau, prestataire préféré, anniversaire, remarques (`clients.preferences`,
  JSON). Visible dans les fenêtres d'ajout et de modification, le style et le
  prestataire sous le nom dans la liste. Sans le module : rien n'apparaît,
  rien n'est enregistré.
- **Module « Facture envoyée au client par e-mail »** : PDF de la facture en
  pièce jointe, courriel au nom et à la couleur de l'entreprise, à l'émission
  ou après la certification DGI (au choix). Déclenché par des écouteurs
  `Vente::created/updated` (AppServiceProvider), après la réponse ; une pièce
  reprise du portail (née normalisée) ne part jamais. Bouton « E-mail » dans
  la liste des factures, pour toute entreprise, dès que le client a une
  adresse. Date d'envoi : `ventes.envoyee_au_client_le`. Aucun fichier du
  périmètre FNE n'est modifié (ni `Vente.php`, ni le job de normalisation).
- Le catalogue du salon vient du référentiel existant (profils
  `barbershop`, `coiffure_dames`, `onglerie_beaute`).
- Migration `2026_11_23_000006` (gardée). `SurMesureMetierBeauteTest` (6).
  Suite : 213, identiques à `main`.


### Lot 154 — Pages par entreprise, prestataires, facture en attente, exports, SEO, Comptaflow — **TERMINÉ le 23/11/2026**

- **Factures FNE à intégrer** : « Tout intégrer » tourne sur le serveur
  (`IntegrationPortailEnArrierePlan`, commande `portail-fne:integrer-demandes`
  chaque minute) : on peut quitter la page, changer d'entreprise ou revenir au
  superadmin, la barre de progression reprend au retour. Filet : si le
  planificateur n'a pas touché la demande depuis 90 s, la page ouverte fait
  avancer un lot. Une page au-delà de la dernière ramène à la dernière (« page
  5 » vide alors que 84 pièces attendaient).
- **Comptaflow** (diagnostic) : « Échec signalé sans détail par Comptaflow »
  n'était pas une réponse de Comptaflow mais des échecs anciens (envoi ligne à
  ligne) sans motif enregistré : message corrigé, « Relancer les échecs » les
  renverra. Les 128 « en cours » attendent dans la file `jobs`, que seul
  `schedule:run` (cron) traite : l'écran le dit désormais quand la file est
  bloquée depuis 5 min. Corrigés : lignes au statut NULL oubliées par la mise
  en file ; travail abandonné (délai, tentatives) qui laissait ses lignes « en
  cours » pour toujours (`failed()` les passe en échec avec la raison).
- **Paramètres** : raccourcis sur une seule barre collante qui défile de côté ;
  « Votre configuration » tient sur une ligne, détail repliable.
- **Sur mesure, onglet « Modules et pages »** : toutes les pages de Selflow par
  module (catalogue des habilitations) ; décochée, une page disparaît du menu
  et renvoie 403 pour tous les utilisateurs de l'entreprise, administrateur
  compris (`pages_retirees`, `Utilisateur::aHabilitation`,
  `Habilitations::ouvre`, `VerifierHabilitationRoute`).
- **Adresse créée depuis le superadmin** : `CpanelService` (API cPanel, jeton
  `CPANEL_*`) crée le sous-domaine ou le domaine propre et demande AutoSSL ;
  sans jeton, la procédure manuelle reste affichée.
- **Modules métier indépendants de l'adresse** : seuls l'accueil et la
  connexion attendent « Espace actif » ; couleurs, fiche client, facture
  par e-mail, prestataires, facture en attente s'appliquent dès qu'ils sont
  cochés (`MODULES_D_ADRESSE`).
- **Module « Prestataires »** (FOR MEN) : table `intervenants`,
  `vente_details.intervenant_id` ; « Réalisé par » sur chaque ligne de la
  nouvelle vente et de la modification ; page « Prestataires » (ajout,
  retrait, prestations, clients et chiffre par période, dernières
  prestations). Un prestataire d'une autre entreprise n'est jamais écrit.
- **Module « Facture en attente de règlement »** : « Crédit » devient « En
  attente » à la vente ; la liste affiche « En attente de règlement » et un
  bouton « Encaisser » (règlement espèces ou Mobile Money par
  `enregistrer_reglement`, la banque reste dans Créances & règlements).
- **Superadmin, Entreprises** : export PDF (A4 paysage) et Excel, avec les
  filtres de l'écran.
- **Référencement** : titre et description orientés recherche (« logiciel de
  facturation FNE Côte d'Ivoire »), mots-clés, canonique, Open Graph,
  données structurées (Organization, SoftwareApplication avec offres,
  FAQPage), `sitemap.xml`, `robots.txt` (espaces privés exclus).
- Migrations `2026_11_23_000007` et `000008` (gardées).
  `SurMesurePagesPrestatairesTest` (7). Suite : 213, identiques à `main`.


### Lot 155 — Stock « 13 sur la fiche, 0 à la vente », lenteur, notifications, journal Comptaflow — **TERMINÉ le 23/11/2026**

- **O'Super prix, urgence** : la fiche article affichait 13, la vente refusait
  (« disponible 0 »). Le stock est tenu par site ; l'entrée avait été faite
  sur un autre site que celui de la vente. Le refus le dit désormais : « Vente
  sur le site « X ». Le stock est ailleurs : 13 sur « Y ». Faites un
  transfert… ». Commande `selflow:diagnostic-stock "<article>"` : stock par
  site (fiche, entrées − sorties), utilisateurs affectés, dix derniers
  mouvements.
- **Lenteur** : `Schema::hasTable/hasColumn` interrogeaient `information_schema`
  à chaque page (menu, en-tête) ; passés par `App\Support\Structure`, en
  cache (positif pour toujours, négatif 5 min, rien en test). « Tout intégrer »
  : 25 s par minute au plus, lots de 5 depuis la page.
- **Planificateur** : `withoutOverlapping()` sans durée = verrou de 24 h ; un
  passage tué par l'hébergeur bloquait la file (`queue:work`) toute une
  journée, d'où les 128 opérations Comptaflow « en cours ». Verrous bornés
  (2 min pour la file, 10 à 30 min ailleurs), file en arrière-plan.
- **Journal du déversement** : `storage/logs/comptaflow-deversement.log`
  (mise en file, opération reçue, refusée, abandonnée).
- **Notifications** : le panneau se ferme au clic à côté ou sur Échap, bouton
  « Tout marquer comme lu » et bouton de fermeture.
- `StockAilleursEtNotificationsTest` (2). Suite : 213, identiques à `main`.


### Lot 156 — Connexion au portail : la vraie raison de l'échec — **TERMINÉ le 23/11/2026**

- Nouvelle entreprise 2196217J : « page.waitForURL: Timeout 30000ms exceeded »
  en attendant `/dashboard`. `seConnecter` (fne.js) rapporte désormais ce que
  le portail a montré : message d'erreur de la page de connexion, changement
  de mot de passe exigé (première connexion), page restée sur la connexion,
  ou autre adresse.
- `selflow:diagnostic-stock` lancé avant la mise à jour : Artisan avait pris
  l'abréviation de `selflow:diagnostic-stock-sites` (« Entreprise
  introuvable »). Rien à corriger.


### Lot 157 — Le site de la vente, connexion au portail lisible, paramétrage repris — **TERMINÉ le 23/11/2026**

- **O'Super prix (cause trouvée)** : `selflow:diagnostic-stock` montre un seul
  site (#49, 13 sacs) et aucun membre affecté. La vente prenait pour site la
  session (`'tout'` en affichage « Tous les sites ») ou, pour un caissier, son
  `point_de_vente_id` (vide) : le stock se cherchait sur un site inexistant.
  `VenteControleur::siteDeVente()` : site du membre affecté s'il est de
  l'entreprise, sinon site actif réel, sinon site d'ouverture, sinon le seul
  (ou premier) site. Le diagnostic liste aussi les utilisateurs et leur site.
- **Connexion au portail** : « Il y a eu un problème de notre côté » est une
  erreur du serveur de la DGI, pas un refus d'accès. `seConnecter` classe la
  cause (identifiants, portail, mot de passe à changer, autre), retente une
  fois après une erreur du portail, cite l'adresse du portail utilisée, et
  écrit `etat-connexion/<login>.json` ; « Gestion FNE » affiche « Accès de
  connexion FNE incorrects » ou « Le portail FNE de la DGI est en erreur ».
- **Paramétrage repris** : la fiche du portail est reprise dès que le
  téléchargement est activé (plus seulement « possède un compte FNE ») ; avec
  le téléchargement activé, les points de facturation du portail absents de
  Selflow y sont créés à l'import, sans passer par l'écran.
- **Comptaflow** : le motif réel est enfin lisible : « Les exercices ne se
  recouvrent pas : Selflow 2026, Comptaflow 2025 ». À régler dans Comptaflow
  (exercice 2026 par défaut), puis « Relancer les échecs ».
- `SiteDeVenteEtPortailTest` (4). Suite : 213, identiques à `main`.


### Lot 158 — Portail des relevés choisi par le superadmin, exercice Comptaflow, paramétrage pour tous — **TERMINÉ le 24/11/2026**

- **Cause de l'échec de 2196217J** (trouvée par le propriétaire) : l'entreprise
  n'a aucune clé ; sans clé validée, `AdressePortailFne` visait le portail de
  test, où le compte n'existe pas. Le robot n'a pas besoin de clé (NCC et mot
  de passe). Superadmin › Gestion FNE › « Gérer le compte » : section
  « Portail où chercher les factures », boutons Test / Production / Selon les
  clés (`fne_credentials.portail_releve`, migration `2026_11_24_000001`,
  route `superadmin.fne.portail`) ; le relevé est relancé aussitôt. Aucun
  effet sur la certification (FneService n'utilise pas cette règle).
- **Comptaflow sur une autre année** : boîte d'erreur de 8 s « Veuillez
  sélectionner l'exercice 2026 dans Comptaflow… Comptaflow travaille
  actuellement sur 2025 », tirée du motif renvoyé.
- **Paramétrage mis à jour pour toutes les entreprises** (propriétaire : « le
  système doit mettre à jour ») : coordonnées et mentions reprises du
  portail, points de facturation créés à l'import, compte FNE déclaré ou non.
  **Exception maintenue (règle de conformité)** : timbre de quittance, BAPA et
  seuil des stickers changent le contenu des factures ; ils ne suivent le
  portail que pour une entreprise au compte FNE déclaré (CycleFneTroisCasTest).
  Tests mis à jour : ImportPortailFneTest, ConnexionFneEtatTest,
  PointsDeVenteDuPortailTest ; ajout à SiteDeVenteEtPortailTest (5).
- Suite : 213, identiques à `main`.


### Lot 159 — Les options fiscales suivent aussi le portail — **TERMINÉ le 24/11/2026**

- **Demande explicite du propriétaire (exception n° 3 de la règle FNE)** :
  timbre de quittance, BAPA et seuil d'alerte des stickers suivent le portail
  pour toutes les entreprises, compte FNE déclaré ou non
  (`SynchronisationPortailFneService::reprendre`). L'exception du lot 158 est
  levée.
- Tests mis à jour en conséquence : `CycleFneTroisCasTest`
  (`test_cas_2_les_trois_champs_fiscaux_suivent_le_portail`),
  `ImportPortailFneTest`. `FnePayloadTest` inchangé et vert.
- Comptaflow : exercice 2026 mis par défaut par le propriétaire.
- Suite : 213, identiques à `main`.


### Lot 160 — Déversement minuté et repris, relevé suivi d'une page à l'autre, journaux rangés, écran — **TERMINÉ le 24/11/2026**

- **Déversement Comptaflow** : 128 opérations « en cours » sans aucun travail
  dans la file (envois perdus) : `DeversementHistoriqueService::etat()` les
  remet en file d'elles-mêmes (au plus une fois toutes les 3 min), et le dit.
  Minuteur sous la barre : temps écoulé qui avance, temps restant estimé qui
  décompte, cadence mesurée (≈ 4 s par opération avec le justificatif PDF).
- **« Actualiser » (FNE)** : le suivi survit au changement de page (départ noté
  dans le navigateur) ; badge flottant avec minuteur sur toutes les pages ;
  à la fin, durée, nombre de relevés et nombre de factures qui attendent dans
  « Factures FNE à intégrer », avec le lien.
- **Journaux rangés** : `storage/logs/<type>/JJMMAA-<nom>.log` (achat, vente,
  avoir, portail-fne, comptaflow), un fichier par jour
  (`App\Support\Journaux`, canal `App\Logging\JournalQuotidien` dont le
  chemin se recalcule à chaque écriture ; un `path` imposé reste possible).
  La sortie du robot, la page Robot FNE et les messages suivent.
- **Superadmin, Gestion FNE** : « Activé » et « Appliqué » en vert.
- **Écran** : de 769 à 1600 px, le contenu prend l'échelle 90 % (fini le zoom
  arrière du navigateur) ; sur téléphone, titre sur une ligne, grilles sur
  deux colonnes puis une, fenêtres à la largeur de l'écran, tableaux qui
  défilent.
- `JournauxEtDeversementTest` (2). Suite : 213, identiques à `main`.


### Lot 161 — En-têtes compacts — **TERMINÉ le 24/11/2026**

- « Factures FNE à intégrer » : titre, nombre en attente et boutons sur une
  ligne ; l'explication se déplie (« De quoi s'agit-il ? »).
- Bannière « Configurez votre métier » : une ligne, masquable (retenu par le
  navigateur).
- Proposition laboratoire (prestataire externe payeur + patients multiples)
  envoyée au propriétaire, en attente de validation avant tout code.


### Lot 162 — Déversement : justificatif sans risque, minuteur arrêté, journaux par entreprise — **TERMINÉ le 24/11/2026**

- **« Le PDF source de la facture FNE reçue … est introuvable »** : les 4
  opérations étaient reçues par Comptaflow ; le justificatif, envoyé après,
  levait une erreur qui repassait les lignes en échec et relançait trois
  fois. Le justificatif ne défait plus jamais l'opération (simple
  avertissement au journal), et une facture reçue sans PDF relevé reçoit une
  copie PDF établie d'après le relevé (`DocumentPdfService::factureRecue`,
  vue `fne/facture-recue-pdf`, hors du dossier gelé). « Relancer les échecs »
  remet les 4 en ordre (Comptaflow est idempotent).
- « 6 » : c'est le total des opérations de l'entreprise à transférer, pas les
  lignes validées dans Comptaflow.
- Minuteur : s'arrête dès que plus rien n'est en cours.
- Journaux du déversement par entreprise :
  `storage/logs/comptaflow/<NCC>-<Nom>/JJMMAA-comptaflow-deversement.log`, et
  chaque ligne du journal général porte « NCC · Nom (#id) »
  (`Journaux::deversement`).
- Le bloc « Déverser tout l'historique » est dans la carte « Liaison
  Comptaflow » de la section Comptabilité.


### Lot 163 — Laboratoire : prestataires externes et patients — **TERMINÉ le 24/11/2026**

Validé par le propriétaire (choix : une facture par patient sans prestataire,
option renommée « Prestataires », reprise des factures « apporteur »).
- Option superadmin `apporteurs` renommée « Prestataires externes et
  patients ».
- **Vente** : « Prestataire externe (payeur) » (liste avec recherche, nom
  nouveau créé comme prestataire) et « Patient(s) » (étiquettes ; nom
  nouveau créé comme patient). Au moins l'un des deux. Prestataire choisi :
  il est le payeur (client de la facture, FNE à son nom), les patients sont
  rattachés (`vente_patients`). Sans prestataire : le patient paie ; plusieurs
  patients = une facture par patient (`uneFactureParPatient`, chaque analyse
  affectée par « Pour », jeton anti-double-envoi dérivé par patient).
  Chaque ligne porte son patient (`vente_details.patient_id`).
- **Documents** : bloc « Patients » (nom, nombre d'analyses, sous-total) sur
  la facture écran et le PDF, à la place de « Bénéficiaire des soins », hors
  du bloc de certification. FNE inchangée.
- **Tiers** : onglets Tous / Patients / Prestataires externes ; la case
  « apporteur » devient « Prestataire externe ».
- **Page « Prestataires externes »** : factures, patients envoyés, chiffre
  d'affaires, reste à encaisser, par période.
- Migration `2026_11_24_000002` : `vente_patients`, `vente_details.patient_id`,
  reprise des factures apporteur (bénéficiaire → patient). Modèle
  `VentePatient` (le modèle `Vente`, du périmètre FNE, n'est pas touché).
- `LaboratoirePrestatairesPatientsTest` (5). Suite : 213, identiques à `main`.


### Lot 164 — Brouillons, identité des entreprises, retour robot, fiche du portail, tirets — **TERMINÉ le 24/11/2026**

- **Laboratoire** : les clients existants (non classés) sont proposés des
  deux côtés ; un client choisi comme prestataire le devient.
- **Brouillons de vente** : « Enregistrer en brouillon » dans la vente
  (table `brouillons_vente`, migration `2026_11_24_000003` : ni facture, ni
  stock, ni écriture, ni FNE) ; Factures vente › « Brouillons » ; « Passer en
  facture » rouvre la vente remplie (panier, client, prestataire, patients) ;
  le brouillon facturé disparaît.
- **Superadmin** : la fiche « Modifier » corrige l'e-mail de l'entreprise, son
  téléphone et l'adresse de connexion du responsable. Nouvelle habilitation
  `identite_entreprises` (support) et page « Identité des entreprises » :
  nom, e-mail, téléphone, connexion du responsable, chaque modification
  tracée. La création superadmin a été vérifiée : elle porte déjà le même
  parcours que l'inscription publique (entreprise, responsable, FNE, offre,
  domaine) et s'affiche sans erreur ; à préciser avec le propriétaire si un
  écart précis est constaté sur le serveur.
- **Retour robot** (superadmin) : les connexions au portail qui ont échoué,
  par entreprise : « Accès refusé : vérifiez le NCC et le mot de passe, ou
  que l'entreprise a bien un compte FNE », portail en erreur, mot de passe à
  changer. Compteur dans le menu.
- **Fiche du portail** : « Actualiser » relève aussi la fiche « Paramétrage »
  (IDU, commune, quartier, local, mentions, pied de page) ; le login est le
  NCC de l'entreprise, sinon celui de son compte FNE.
- **Après un enregistrement**, la page revient à la position où l'on était
  (plus de saut en haut). Le passage de tous les formulaires sans rechargement
  reste à faire écran par écran.
- **Tirets** « — » retirés des listes déroulantes (68 options, 28 écrans).
- `BrouillonsIdentiteRetoursTest` (3). Suite : 213, identiques à `main`.


### Lot 165 — Menu Robot et Maintenance, filtres automatiques, titres sans tiret, groupes d'articles — **TERMINÉ le 24/11/2026**

- **Achats** : le robot relève chaque jour les factures reçues depuis le
  1er janvier ; le portail rend toujours les mêmes (6 pour DC-KNOWING CGA, 4
  pour SAS'T), d'où « inchangé » : aucune nouvelle facture d'achat.
- **Menu superadmin** : sections ROBOT (Robot FNE en direct, Retour robot) et
  MAINTENANCE (Pannes & assistance, Maintenance & traçabilité, Corbeille,
  Nettoyage des données), sorties de SUPERVISION.
- **Filtres automatiques** (toute l'application) : dans un formulaire de
  recherche (GET), taper filtre après 0,6 s, changer une liste ou une date
  filtre aussitôt ; boutons « Filtrer », « Chercher », « Afficher » retirés ;
  le curseur revient dans le champ. `data-filtre-manuel` garde le bouton.
- **Tirets** : « — » remplacés par « · » dans les titres d'onglet, la barre
  du haut (« Ventes · Factures FNE à intégrer / SAS'T · SAS'T PREVENT
  COCODY ») et les titres de page (77 écrans).
- **Factures FNE à intégrer** : panneau « Groupes d'articles » à droite :
  lignes de la page par catégorie (articles stockés, prestations de
  services), lignes libres à part, avec le nombre de lignes, le montant HT et
  le compte qui sera passé.
- Test ajouté à `IntegrationFacturesPortailFneTest`. Suite : 213, identiques à `main`.

### Lot 166 — Fiche FNE vide (SAS'T), groupes par nature, relance des échecs visible — **TERMINÉ le 24/11/2026**

- **Fiche de l'espace FNE (SAS'T, 2196217J : IDU, commune, quartier…
  vides)** : dès qu'un relevé existait, *tous* les champs repris se
  grisaient, même ceux que le portail laisse vides : vides et verrouillés.
  Désormais seul un champ que le portail renseigne se grise ; les autres se
  saisissent. Un bandeau dans « DGI & Local professionnel » donne la date du
  dernier relevé, les champs que l'espace FNE ne renseigne pas, l'échec de
  connexion du robot s'il y en a un, et un bouton **Relever maintenant**
  (route `admin.entreprise.parametres.relever-fiche`, qui dit pourquoi le
  robot ne part pas : mot de passe absent, relevé non autorisé).
- **Rangement de la fiche** toutes les 5 minutes (`3-59/5`) au lieu de
  toutes les heures : après « Actualiser », elle mettait jusqu'à une heure à
  paraître.
- **Diagnostic** : `php artisan selflow:diagnostic-fiche <NCC> [--appliquer]`
  suit la chaîne (entreprise, accès du robot, dernière connexion, fichiers
  déposés, relevés rangés, portail face à Selflow) ; `--appliquer` range le
  dossier et reprend la fiche.
- **Groupes d'articles** (Factures FNE à intégrer) : par nature (Ventes,
  Avoirs émis, Achats, Avoirs reçus), avec le nombre de pièces en attente de
  chaque nature sur toutes les pages.
- **Relancer les échecs** : les lignes en échec passent « en file » dès le
  clic (elles restaient « en échec » jusqu'au worker et le cadre rouge
  revenait) ; sablier sur le bouton, cadre rouge effacé, message en bas.
  « Lancer / reprendre » affiche aussi son message en bas. Tous les boutons
  s'enfoncent au clic.
- Tests : `ConnexionFneEtatTest` (règle de grisage mise à jour, relever
  maintenant), `RecetteNouvelleEntrepriseTest`, `JournauxEtDeversementTest` (relance), `IntegrationFacturesPortailFneTest`. Suite : 213, identiques à la référence.

### Lot 167 — Fiche FNE : diagnostic du robot ; cabinets Comptaflow à la liaison — **TERMINÉ le 24/11/2026**

- **SAS'T (2196217J)** : `selflow:diagnostic-fiche` sur le serveur a montré
  une connexion du robot « ok » mais **aucun fichier de fiche déposé** et
  aucun relevé rangé : `fne.js` n'est jamais allé au bout pour ce NCC. La
  commande lit désormais aussi le journal du robot de la fiche
  (`laravel.log`, bloc « -- NCC -- » et lignes `fne[NCC]`) et ses captures
  d'erreur (`SCRAPER-PORTAIL-FNE/erreurs/`). Causes possibles à départager
  avec ce journal : échec sur la page « Paramétrage », ou attente du
  navigateur (verrou) dépassée pendant que ventes, achats et avoirs
  tournent.
- **Accès à la création du dossier Comptaflow** : vérifiés des deux côtés.
  Selflow envoie l'adresse et l'empreinte bcrypt du premier administrateur ;
  Comptaflow crée le compte avec, sans lien d'activation. Si l'adresse
  existe déjà chez Comptaflow, le compte existant n'est pas réécrit (son mot
  de passe reste le sien). En mode « lier », aucun accès ne part.
- **Cabinets Comptaflow** (facultatif) : à la liaison, liste avec recherche
  des cabinets et de leurs membres : « espace du cabinet » (le dossier entre
  dans le portefeuille, le gérant le voit) ou un membre précis (le dossier lui
  est confié, rôle admin, et est rangé aussi dans son cabinet). Bouton
  « cabinet » sur les liaisons actives pour affecter après coup. Le cabinet
  et le membre s'affichent sous le dossier. Colonnes
  `entreprises.comptaflow_cabinet_id/_nom/_membre` (migration
  `2026_11_24_000004`, protégée).
- **Côté Comptaflow** (dépôt hors de portée de cette session) : correctif
  `correctifs-comptaflow/0001-…patch` : `POST /api/external/cabinets`,
  `POST /api/external/companies/affecter`, `affectation` acceptée par
  `companies/provision`, tests `AffectationCabinetSelflowTest` (non joués
  ici : dépendances non téléchargeables). Tant qu'il n'est pas déployé,
  l'écran le dit et la liaison fonctionne sans cabinet.
- Tests : `LiaisonCabinetComptaflowTest` (6).

### Lot 168 — Relevé de la fiche dédié et prioritaire ; correctif Comptaflow poussé — **TERMINÉ le 24/11/2026**

- SAS'T : la fiche a été déposée à 13:00 (`2196217J_20261124.json` et
  `.xlsx`) ; elle se range au passage suivant de `portail-fne:importer`, ou
  tout de suite avec `selflow:diagnostic-fiche 2196217J --appliquer`.
- **Relevé dédié** (propriétaire : « le lancer séparément, destiné
  uniquement à cette tâche ») : `fne.js <NCC> --fiche-seule` fait connexion,
  Paramétrage, fiche et points de facturation, sans les factures reçues
  (achats.js les relève). Il est **prioritaire** : il pose
  `navigateur.priorite` dans le dossier d'import ; ventes, achats et avoirs
  en attente lui laissent le navigateur ; il attend jusqu'à 30 min
  (`FNE_ATTENTE_FICHE_MS`) au lieu de 12. « Relever maintenant » et
  « Actualiser » le lancent ainsi. Le passage de nuit reste complet.
- Comptaflow : correctif du lot 167 poussé sur la branche
  `affectation-cabinets-selflow` de `IT-dcknowing/comptaflow` (non fusionné
  dans `main`).
- Sur le serveur, `node` n'est pas dans le PATH : le chemin est dans
  `PORTAIL_FNE_NODE` du `.env`.

### Lot 169 — Seuil des stickers jamais à 0 ; cabinets Comptaflow fusionnés — **TERMINÉ le 24/11/2026**

- SAS'T : fiche reprise (IDU, commune, quartier, référence cadastrale,
  mentions…), vérifiée sur le serveur avec `selflow:diagnostic-fiche`.
- **Seuil d'alerte des stickers** : un 0 rendu par le portail est repris
  comme **5** (propriétaire : « si c'est 0, on doit écrire 5 ») ;
  migration `2026_11_24_000005` qui passe à 5 les 0 déjà en base. Le
  formulaire refusait déjà 0 (min:1) et la colonne vaut 5 par défaut.
  `AlerteStickersService` (gelé) n'est pas touché.
- Comptaflow : branche `affectation-cabinets-selflow` fusionnée dans `main`
  et poussée (demande du propriétaire).
- Test : `ConnexionFneEtatTest::test_un_seuil_de_stickers_a_zero_au_portail_devient_5`.
  Suite : 213, identiques à la référence.

### Lot 170 — « Déjà payé » cloisonné par entreprise (urgence) ; tous les abonnements ; délier d'un clic ; maquette du tableau de bord — **TERMINÉ le 24/11/2026**

- **Urgence** : une facture de 3 000 F affichait « Montant réglé 551 704 F ».
  `tresorerie_journal` n'a pas d'`entreprise_id` ; « déjà payé » sommait
  tous les encaissements portant le même numéro de facture, **toutes
  entreprises confondues**. Portée `TresorerieJournal::deLEntreprise()`
  (par les points de vente) et `encaissePour()` / `decaissePour()` ;
  appliquées à l'écran et aux PDF de vente, d'achat, du ticket, du bon de
  livraison, aux créances et relevés de tiers, au rapport d'activité, au
  solde client et aux relations `paiements()` de Vente/Achat. **Plus grave
  encore** : la modification d'une vente supprimait les lignes de
  trésorerie du même numéro dans les autres entreprises ; désormais
  limitée à l'entreprise. Aucun champ FNE touché.
- **Abonnement / réabonnement** : les entreprises sans échéance (61) ont
  leur groupe « Sans échéance », avec offre et statut ; « Fixer
  l'abonnement » propose Business (25 000 F/mois) par défaut, les mois
  partant d'aujourd'hui.
- **Liaisons Comptaflow** : le badge « Active » devient « Désactiver » au
  survol et délie (clé révoquée, dossier gardé chez Comptaflow) après
  confirmation.
- **Tableau de bord** : maquette `maquettes/tableau-de-bord-proposition.png`
  (quatre indicateurs, courbe comparée à la période précédente, « À traiter
  maintenant », ventes par site, trésorerie, meilleurs articles), en
  attente de l'accord du propriétaire avant application.
- Tests : `DejaPayeParEntrepriseTest`, `AbonnementsSansEcheanceTest`.
  Suite : 213, identiques à la référence.

### Lot 171 — Correction d'une ligne de BCF, vérification des règlements effacés, justificatifs Comptaflow — **TERMINÉ le 24/11/2026**

- **O'SUPER PRIX, BCF-24-11-2026-0001** : une ligne à 154 100 F au lieu de
  1 541 F. Commande `selflow:corriger-ligne-achat <numéro> --entreprise=…
  --prix-actuel=… --nouveau-prix=… [--appliquer]` : sans `--appliquer`,
  elle montre avant/après ; seule la ligne visée change, les totaux de la
  pièce suivent (calcul de la saisie) ; une pièce facturée, comptabilisée ou
  réglée est refusée.
- **Vérification** : `selflow:verifier-reglements-effaces` (lecture seule)
  liste les numéros de facture portés par plusieurs entreprises, l'encaissé
  de chacune chez elle, les ventes modifiées, et signale « RÈGLEMENT
  MANQUANT ? » quand une facture payée n'a aucun encaissement dans un groupe
  où une vente a été modifiée. Les modifications de vente ne sont pas
  journalisées : la commande déduit des données.
- **Comptaflow, justificatif « 404 NOT FOUND »** : la liste des écritures (et
  six autres écrans) construisait une adresse publique pour des pièces
  rangées en privé ; `App\Support\PieceJustificative::url()` (dépôt
  Comptaflow, `main`) les sert par la route `ecriture.justificatif`. Côté
  Selflow, la pièce transmise est la facture de Selflow, avec son bloc de
  certification FNE quand elle est normalisée.
- Tests : `CorrigerLigneAchatTest`, `DejaPayeParEntrepriseTest` (vérification).

### Lot 172 — Temps d'affichage ; audit et corrections du parcours de paramétrage — **TERMINÉ le 24/11/2026**

- **Maintenance › Temps d'affichage** (superadmin, habilitation
  `administration_interne`) : par page (GET) et par bouton (POST, PUT,
  DELETE), nombre, moyenne et pire temps côté serveur (`visites.route`,
  `duree_ms`) et côté navigateur (`mesures_affichage`, envoyé par la page au
  chargement), filtrable par période et entreprise ; vert < 1 s, orange
  1-3 s, rouge > 3 s. Migration `2026_11_24_000006`. Base vide : aucune page
  ne fait de requêtes en rafale ; la lenteur réelle se lira sur cette page
  avec les données de production (et les Chromium des robots partagent le
  même serveur).
- **Audit du parcours** (domaine → secteurs → modules → catégories →
  produits) ; corrigé :
  - catégories : l'unicité (entreprise, nom) faisait tomber le parcours en
    500 dès qu'un rayon servait à deux métiers ; remplacée par un index
    simple (migration `2026_11_24_000007`, protégée) ;
  - étape 5 : avec secteurs standards ET personnalisés, les catégories des
    standards étaient refusées ; une seule règle `metiersCourants()` ;
    articles et sites validés sur l'entreprise du parcours (le superadmin
    ne pouvait pas finir l'étape pour une entreprise) ;
  - étape 1 : domaines proposés par l'entreprise affichés en premier ; nom
    nettoyé des espaces ; domaine forgé refusé ; un domaine personnalisé
    complète l'inscription (`secteur_activite`) ; le clic sur une tuile
    n'envoie plus un nom à moitié saisi ;
  - étape 3 : vraies cases à cocher, pré-cochées (métier + déjà ouverts),
    structurels et modules portant des données verrouillés ;
  - performance : `modulesVerrouilles` (5 comptages sur les grosses tables)
    calculé une fois par requête.
- **Restent ouverts** (audit) : catégories non cloisonnées par secteur hors
  parcours (création et import d'articles), familles du référentiel non
  cochées par défaut, case « catégorie personnalisée » non lue, écran
  superadmin « Secteurs & Modules » sans effet, pas de vue superadmin des
  domaines proposés, requêtes par ligne à l'étape 5.
- Tests : `TempsAffichageTest`, `CategoriesParSecteurTest`,
  `ParcoursDomainesEtModulesTest`. Suite : 212 (une de moins que la référence).

### Lot 173 — Panne SF-261125-3EF038 (route `mesure.affichage`) — **TERMINÉ le 25/11/2026**

- `/caissier` tombait : « Route [mesure.affichage] not defined ». Le gabarit
  mis à jour appelait une route que le cache de routes du serveur ne
  connaissait pas encore (mise à jour fusionnée sans `optimize:clear`). Le
  script de mesure et le lien « Temps d'affichage » ne s'affichent plus
  que si leur route existe (`Route::has`) : un cache en retard ne fait plus
  tomber les pages.

### Lot 174 — Durée d'abonnement, échéances manquantes, message du superadmin — **TERMINÉ le 25/11/2026**

- **Défaut** : valider une inscription (`validerInscription`) ouvrait
  l'entreprise sans appliquer l'offre demandée ni poser d'échéance ; 61
  entreprises sans échéance. Désormais `Abonnements::activerALaValidation`
  applique l'offre et pose l'échéance (validation + mois choisis), avec une
  ligne de paiement « INSCRIPTION-… ». Pass cadeau : ses 7 jours ; sur
  mesure : sur devis.
- **Durée** : à l'inscription, « Durée de l'abonnement » (1, 2, 3, 6, 12 mois),
  montant et échéance prévue calculés à la volée
  (`entreprises.abonnement_demande_mois`). Même choix au renouvellement et au
  changement d'offre (Paramètres › Facturation, page des offres) : le
  paiement déclaré porte les mois et le montant (prix × mois) ;
  l'échéance avance d'autant à la confirmation du superadmin.
- **Échéances manquantes** : `selflow:fixer-echeances [--exclure=…]
  [--appliquer]` : un mois après la création ; si ce mois est écoulé, à
  terme maintenant (bloquée) ; offre « à choisir » → Business ; inscriptions
  non validées laissées (posées à la validation).
- **Message à l'entreprise** : sur Abonnement / réabonnement, « Envoyer un
  message » par entreprise, avec messages proposés à reformuler
  (`Abonnements::MESSAGES`, {echeance}, {jours}, {entreprise}) ; affiché en
  bandeau déroulant en haut de toutes ses pages, et dans la fenêtre de
  blocage (à terme ou paiement en attente). Migration `2026_11_25_000001`.
- Tests : `AbonnementMoisEtMessageTest` (4). Suite : 212.

### Lot 175 — Message d'abonnement rempli avec les dates — **TERMINÉ le 25/11/2026**

- Côté superadmin, `{echeance}` et `{jours}` restaient visibles dans le
  message proposé : ils n'étaient remplacés qu'à l'affichage chez
  l'entreprise. Les messages proposés arrivent désormais remplis avec les
  dates de chaque entreprise (`Abonnements::remplir`), et le message est
  enregistré tel que l'entreprise le lit (le nombre de jours est celui du
  jour de l'envoi).

### Lot 176 — Vraie échéance (création + 1 mois) et jours réels dans le message — **TERMINÉ le 25/11/2026**

- `selflow:fixer-echeances` posait « maintenant » comme échéance des
  entreprises dont le mois était écoulé : le message disait « le
  25/11/2026, il y a 0 jours ». L'échéance posée est désormais la vraie,
  création + 1 mois, même passée (l'entreprise est à terme depuis cette
  date). `--recaler [--appliquer]` remet à leur vraie date celles posées
  par la première version (échéance des 3 derniers jours, sans paiement
  confirmé) et convertit leur message.
- Le message est gardé en modèle (`Abonnements::versModele`) : le
  superadmin lit et écrit des dates, l'entreprise lit la date d'échéance et
  le nombre de jours du jour (calculés à l'affichage).

### Lot 177 — Message effacé au réabonnement, bouton « Commencer » instantané — **TERMINÉ le 25/11/2026**

- Un réabonnement confirmé (paiement activé, prolongation, validation
  d'inscription) efface le message du superadmin (`Abonnements::sansMessage`).
  Un message antérieur au dernier paiement confirmé n'est plus affiché, même
  enregistré avant cette règle.
- Fenêtre « Abonnement confirmé » : « Commencer » rechargeait toute la page
  des paramètres ; la fenêtre se ferme aussitôt et la confirmation part en
  arrière-plan (réponse 204).

### Lot 178 — Prolonger : échéance, jours et montant calculés à la volée — **TERMINÉ le 25/11/2026**

- Superadmin › Abonnement / réabonnement, « Prolonger / mettre à jour » :
  choisir l'offre ou le nombre de mois remplit l'échéance (échéance actuelle
  si elle court encore, sinon aujourd'hui, + mois), le montant réglé (prix ×
  mois) et affiche « Échéance le … · N jours · prix × mois = total ». Une
  date saisie à la main recalcule les jours. Vérifié au navigateur
  (17/12/2026 + 2 mois = 17/02/2027, 50 000 F ; Premium : 90 000 F).

### Lot 179 — Factures du portail : articles au catalogue, secteur déduit, client divers, libellés « Fact n° », robot — **TERMINÉ le 25/11/2026**

- **Articles au catalogue** : à l'intégration d'une facture FNE (vente,
  avoir, achat), toute ligne sans article devient un produit : prix du
  portail, compte retenu, TVA de la ligne, type déduit (706 en vente, hors
  601-603 en achat, ou unité de temps → service ; sinon marchandise). Plus
  de ligne libre. Une pièce suivante retrouve l'article.
- **Domaine et secteur déduits** (`ClassementParReferentielService`) : le
  nom de l'article est comparé aux 638 articles types et aux familles du
  référentiel ; au-delà de la moitié des mots en commun, l'article prend la
  catégorie de la famille (créée au besoin, rattachée à son domaine et à
  son secteur) et l'entreprise reçoit le secteur et le domaine, sans
  recopier tout le catalogue. Non reconnu : pas de catégorie.
- **Client divers** : un client sans NCC (B2C) va sous « Client divers »
  (410000) ; son nom reste sur la vente (`ventes.nom_client_origine`,
  affiché sous le client dans la liste des factures).
- **Libellés** (défauts de `ModeleLibelle`, jeton `{fact}`) : vente
  « Fact n° {n°} / {nature} » (lignes « Fact n° {n°} / {rôle} »),
  règlement « Rglt/Fact n° {n°} / {nature} » (référence du chèque ou du
  virement à la suite si elle existe), trésorerie « Fact n° {n°} / … ».
  {n°} = numéro FNE sans le NCC qui le précède, sinon numéro Selflow
  (`ComptabiliteService::numeroDeFacture`, lecture seule de `numero_fne`).
  Les gabarits posés par une entreprise restent les siens.
- **NCC** : celui des accès FNE (superadmin) passe sur la fiche quand elle
  n'en a pas (`FneCredential::saved`, migration `2026_11_25_000003`). Le
  RCCM n'est pas sur la page Paramétrage du portail : le robot ne peut pas
  le reprendre.
- **Robot** : cocher le téléchargement lance fiche, ventes, achats et avoirs
  (`ScraperPortailFneService::lancerTout`) ; toutes les 30 minutes, un
  relevé en échec passager (portail, interruption, jamais lancé) est
  relancé (`relancerLesEchecs`) ; un mot de passe refusé ne l'est pas (la
  DGI bloquerait le compte). Portail par défaut : **production** ; le test
  seulement s'il est choisi (« Par défaut (production) » remplace « Selon
  les clés »).
- Migrations `2026_11_25_000002` et `000003`. Tests mis à jour sur les
  règles changées (libellés, portail par défaut, ligne libre) et ajoutés :
  `IntegrationFacturesPortailFneTest` (+4), `LibellesEcritureTest` (+1),
  `NccDesAccesFneTest`, `RelanceDesEchecsDuRobotTest`. Suite : 212.

### Lot 180 — Mots-clés des articles, référentiel enrichi, libellés des achats, panne de mesure — **TERMINÉ le 30/11/2026**

- **Panne SF-261125-66BC70** (`/mesure-affichage`) : interblocage MySQL sur
  la table `cache` (compteur du limiteur de débit), la mesure partant de
  chaque page. La route n'a plus de limiteur ; elle n'est plus comptée comme
  une visite.
- **Libellés pour tous** (propriétaire) : achats « Fact n° {n° du
  fournisseur sans NCC, sinon Selflow} / {nature} », règlements
  fournisseurs « Rglt/Fact n° … / … / {référence} », avoirs « Avoir n° … ».
  La référence du paiement en fin de libellé de règlement est la règle.
- **Mots-clés** (`referentiel_mots_cles`, modèle `Referentiel\MotCle`) :
  381 mots et libellés (honoraire, vêtement, ordinateur, gardiennage,
  SST…) qui désignent une famille du référentiel, donc le domaine, le
  secteur, la catégorie et le **type** (la famille sait si l'article se
  stocke). Mots précis avant mots génériques (« sst » avant « conseil »),
  puis le plus long. Consultés avant la ressemblance ; un article que rien
  ne reconnaît reste sans catégorie. Le type d'un article créé depuis le
  portail vient d'abord de là, le compte et l'unité ne servent qu'à défaut.
- **Référentiel enrichi** : 10 secteurs (matériel informatique,
  électroménager, négoce général, conseil et études, HSE/SST, services
  informatiques, nettoyage, gardiennage, communication, transit), 24
  familles, 48 articles types. Chargé par la migration
  `2026_11_30_000002` (idempotent, sauté en épreuves), ou
  `php artisan db:seed --class=ReferentielSeeder --force`.
- **Superadmin › Mots-clés des articles** (habilitation
  `gestion_secteurs_modules`) : liste, ajout (famille choisie dans une liste
  avec recherche), retrait, et « Tester un libellé ». Les mots ajoutés ne
  sont jamais écrasés par un rechargement du référentiel.
- Tests : `MotsClesDesArticlesTest` (3), `IntegrationFacturesPortailFneTest`
  (+1), `LibellesEcritureTest` (+1), `ReferentielTest` (comptes mis à jour).
  Suite : 212.

### Lot 181 — Libellés avec les articles, « Annulé », suppression des factures, traçabilité — **TERMINÉ le 30/11/2026**

- **Libellés** (propriétaire) : « Fact n° {n°} / article 1, article 2… » ;
  au-delà de 120 caractères, « Vente selon Fact n° {n°} » (« Achat selon… »).
  Le n° est le numéro FNE sans le NCC qui le précède, sinon celui de Selflow.
  Règlements : « Rglt/{même désignation} / {référence} ».
- **Statut DGI « Annulé »** : une facture annulée, ou l'avoir d'annulation
  interne, n'affiche plus « En attente » et ne se coche plus pour le lot.
- **Supprimer une facture** (admin de l'entreprise seulement, non
  certifiée, sans avoir ni conversion) : `SuppressionPieceService`
  contre-passe le stock et la comptabilité, retire la trésorerie, les
  propositions de stock, remet la facture du portail « à rapprocher ».
- **Traçabilité** : l'observateur `TraceurDActions` écrit chaque création,
  modification, suppression faite par une personne (ventes, achats,
  articles, clients, fournisseurs, trésorerie, sites, catégories,
  utilisateurs, entreprise) avec une description brève (« Article « X »
  modifié : prix vente : a → b »). Page superadmin › Traçabilité › audit :
  filtres entreprise, utilisateur, type d'action, recherche. Migration
  `2026_11_30_000003` (colonne `description`, gardée).
- Tests : `SuppressionEtTracabiliteTest` (3), `LibellesEcritureTest` (+3).
  Suite : 212 (base).

### Lot 182 — Remise en montant fixe, timbre toujours actif, conditions acceptées par tous — **TERMINÉ le 30/11/2026**

- **Remise** : Paramètres › Ventes › « Saisie des remises » : pourcentage ou
  montant fixe (`entreprises.mode_remise`, migration `2026_11_30_000004`).
  En montant, la vente et l'achat saisissent des francs (ligne et total) ;
  le montant devient un taux à deux décimales, seul envoyé : la base et le
  payload FNE restent en pourcentage (rien de gelé n'est touché).
- **Timbre de quittance toujours actif** (propriétaire, exception n° 3) :
  migration `2026_11_30_000005` (défaut vrai, toutes les entreprises
  activées) ; le relevé du portail ne le décoche plus ; le robot (`fne.js`,
  `activerLeTimbre`) le coche sur la page Paramétrage et enregistre s'il y
  est décoché (au mieux, journalisé). Paramètres : plus de choix, « toujours
  appliqué ». Barème inchangé (`TimbreQuittanceService` non modifié).
- **Politique d'utilisation** (version du 30/11/2026) : autorisation
  d'appliquer le timbre, de l'activer sur l'espace FNE et de transmettre les
  timbres collectés à la DGI ; journal des actions. Contenu partagé
  (`vitrine/partials/politique-contenu`).
- **Acceptation obligatoire** : `ImposerLesConditions` (groupe web) renvoie
  tout utilisateur d'entreprise, quel que soit son mode d'inscription, vers
  `/conditions-utilisation` tant qu'il n'a pas accepté la version en cours
  (`App\Support\Conditions::VERSION`) ; colonnes `utilisateurs.
  conditions_version` et `conditions_acceptees_le` (migration
  `2026_11_30_000006`), trace `acceptation_conditions` au journal. Ni le
  superadmin ni l'assistance n'acceptent à la place du client. Coupé dans
  les épreuves (`SELFLOW_CONDITIONS_OBLIGATOIRES=false`), rallumé par
  `ConditionsEtTimbreTest`.
- Tests : `RemiseEnMontantTest`, `ConditionsEtTimbreTest` ;
  `ConfigurationFneTest`, `ConnexionFneEtatTest` mis à la nouvelle règle.

### Lot 183 — Démo : la vidéo tout de suite ou un appel en visio — **TERMINÉ le 30/11/2026**

- Le formulaire « Voir une démo » de la page d'accueil porte deux choix,
  l'un obligatoire : « Voir la vidéo » ou « Un call (démonstration) »
  (`demandes_demo.mode`, `appel_le`, `courriel_envoye_le` ; migration
  `2026_11_30_000007`).
- **Vidéo** : message vert « Visualisation de la vidéo en cours. », puis la
  page `/presentation/demo/video` (lien signé, 24 h) lance la vidéo déposée
  dans Superadmin › Démos (fichier MP4/WebM/MOV, ou lien YouTube, Vimeo…),
  sans le son, comme l'exigent les navigateurs pour un lancement d'office.
- **Appel** : fixé à J+7 pour tous (lundi si J+7 tombe un week-end), à
  l'heure du cabinet. Courriel HTML mis en forme envoyé aussitôt
  (`DemoParAppelService`, vue `vitrine/mail-demo-appel`) : date, lien de la
  visio, téléphone et adresse du cabinet. Message vert « Vous allez recevoir
  un mail concernant toutes les informations du visio. ».
- Superadmin › Démos : objet et texte du courriel modifiables, trois modèles
  proposés (cordial, professionnel, court), variables `{date}`, `{heure}`,
  `{lien_visio}`, `{telephone_cabinet}`, `{adresse_cabinet}`… ; la liste
  montre le choix du prospect et la date de l'appel. L'alerte au superadmin
  reste.
- Tests : `AccueilEtDemoTest` (+4).

### Lot 184 — Dupliquer une facture, brouillons d'achat — **TERMINÉ le 30/11/2026**

- **Dupliquer** (ventes et achats) : bouton sur chaque facture de la liste.
  `DuplicationPieceService` fait de la pièce un brouillon complet, à la date
  du jour : client ou fournisseur, articles (catalogue ou lignes libres),
  quantités, prix, remises de ligne et globale, TVA, taxes, mode de
  paiement ; l'écran de saisie s'ouvre dessus (« Duplicata de … »). Rien ne
  bouge (stock, écritures, FNE) avant la validation.
- **Brouillons d'achat** (table `brouillons_achat`, migration
  `2026_11_30_000008`) : « Enregistrer en brouillon » dans l'écran d'achat,
  liste Achats › Brouillons (onglet en tête des factures d'achat),
  « Passer en facture », suppression ; l'achat enregistré retire son
  brouillon.
- Le brouillon de vente rouvert reprend désormais tout l'en-tête (paiement,
  remise, taxes sur le TTC, devise), plus seulement le client et la date.
- Tests : `DuplicataEtBrouillonsAchatTest` (2).

### Lot 185 — Récurrences de factures (ventes et achats) — **TERMINÉ le 30/11/2026**

- Section « Récurrences » (onglet en tête des factures de vente et d'achat,
  routes `admin.ventes.recurrences` / `admin.achats.recurrences`) :
  - **les factures les plus récurrentes** : même client (ou fournisseur) et
    mêmes articles sur douze mois, avec « Programmer » ;
  - **programmer** une facture (recherche dans la liste) : une seule fois,
    chaque semaine, mois, trimestre, semestre ou année, première date, date
    de fin facultative, libellé ; plusieurs programmations par facture ;
  - liste filtrable (recherche n° / tiers / libellé, fréquence, statut,
    prochaine date du… au…), modification en ligne (fréquence, date,
    fin, libellé, active ou arrêtée), suppression.
- À la date prévue, `selflow:recurrences` (planifiée chaque heure, à :07)
  duplique la facture **en brouillon** à cette date (`DuplicationPieceService`)
  puis calcule la date suivante ; « une seule fois » ou date de fin passée :
  la programmation s'arrête. Une date du jour est traitée dès
  l'enregistrement. Table `recurrences_factures` (migration
  `2026_11_30_000009`).
- Tests : `RecurrencesDeFacturesTest` (4).

### Lot 186 — Achats FNE : même parcours que les ventes, tableau et modèles uniformisés — **TERMINÉ le 30/11/2026**

- **« Tout affiche zéro en achat »** : le relevé n'apporte pas toujours les
  totaux d'en-tête d'une facture reçue. `PortailFneFactureRecue::totaux()`
  les recalcule alors sur les lignes (quantité × prix, remise, TVA de la
  ligne) ; l'achat intégré porte ces montants (il était créé à 0 F, donc
  compté nulle part), l'onglet DGI et la page d'intégration les affichent.
- **Un seul parcours** : les factures d'achat FNE s'intègrent par
  « Factures FNE à intégrer », comme les ventes (même intégration, mêmes
  écritures, propositions de stock, fournisseur créé avec son NCC). La page
  se filtre par nature (Toutes, Ventes, Avoirs émis, Achats, Avoirs reçus)
  ou sur une pièce (`?facture=`). Dans Achats › Factures achat DGI, plus de
  « Saisir l'achat » à côté : « Intégrer » mène à ce parcours ; une fois
  intégrée, la pièce est un achat des « Factures enregistrées », comptée
  dans les totaux. « Rattacher » reste quand un achat déjà saisi
  correspond, pour ne pas le doubler.
- **Tableau DGI au style des ventes** (colonnes des achats conservées) :
  ligne verte de pièce certifiée, pastille « Oui », statut « À intégrer » /
  « Intégrée », mode de paiement en français.
- **Modèles d'impression** : la facture reçue (`factures-recues/{id}/
  imprimer`) s'affiche sous les quatre modèles des achats et des ventes ;
  intégrée, elle renvoie à son achat. La reproduction (achat non
  enregistré) porte les mentions « Copie d'après le relevé du portail FNE
  … l'originale certifiée … Il n'atteste rien de ce document-ci ».
  L'ancienne présentation reste sous `?ancien=1`. Demande explicite du
  propriétaire (exception n° 3) pour l'usage du gabarit de `Vues/factures` ;
  le bloc de certification n'est pas modifié.
- Tests : `IntegrationFacturesPortailFneTest` (+1) ;
  `FacturesDuPortailAuxEcransAchatsTest`, `EcranFacturesRecuesTest` mis à
  la nouvelle présentation.

### Lot 187 — Urgences : conditions annoncées par un message, timbre selon la normalisation — **TERMINÉ le 30/11/2026**

- **Conditions d'utilisation** (propriétaire) : plus de page à part qui
  bloque l'accès (`ImposerLesConditions` n'est plus branché). Un message
  « Nos conditions d'utilisation ont été mises à jour » s'affiche dans
  l'application à chaque utilisateur qui ne l'a pas encore confirmé : résumé
  des changements, « Lire les conditions », « Plus tard » (masqué jusqu'à la
  prochaine session), « J'ai pris connaissance » (trace au journal).
  **Règle désormais** : toute révision des conditions s'annonce ainsi, par un
  message de mise à jour, jamais par un écran imposé.
- **Timbre de quittance** : actif d'office **seulement** pour les entreprises
  dont la normalisation FNE est activée (une clé FNE posée par le superadmin,
  `Entreprise::normalisationFneActivee()`) ; les autres restent décochées par
  défaut. Migration `2026_11_30_000010` (défaut faux ; vrai pour les
  entreprises avec clé, faux pour les autres). Poser une clé active le
  timbre. Le relevé ne le décoche pas pour une entreprise qui normalise ; pour
  les autres, le portail fait foi. Le robot ne coche le timbre au portail que
  pour elles (`timbre: true` dans `identifiants.json`).
- Tests : `ConditionsEtTimbreTest` réécrit ; `ConfigurationFneTest`,
  `ConnexionFneEtatTest` à la règle.

### Lot 188 — Urgence : libellé modifiable dans le panier (duplicata) — **TERMINÉ le 30/11/2026**

- Chaque ligne du panier de vente porte son libellé dans un champ
  modifiable. Une ligne libre change simplement de libellé. Un article du
  catalogue garde le nom de sa fiche, qui part à la DGI et dans le stock :
  modifier son libellé en fait une ligne libre (même prix, quantité, remise,
  TVA), après confirmation s'il suit le stock (la ligne ne sortira plus du
  stock). Rien de gelé n'est touché.

### Lot 189 — Libellés « Vente de … », suppression et nettoyage qui emportent tout — **TERMINÉ le 30/11/2026**

- **Libellés** (propriétaire) : « Fact n° X / Vente de article 1, article 2 »,
  « Fact n° X / Achat de … », « Avoir n° X / Avoir sur vente de … » (ou
  « sur achat »), « Rglt/Fact n° X / Vente de … / référence » ; au-delà de
  120 caractères, « Vente selon Fact n° X ». Sur l'opération **et** sur
  chaque ligne d'écriture (gabarits par défaut `{designation}`).
- **Supprimer une facture** : le stock est remis en place et les mouvements
  de la pièce disparaissent ; les écritures sont **supprimées** (celles que
  Comptaflow a déjà reçues sont contre-passées, sans quoi sa comptabilité
  resterait fausse) ; la trésorerie est retirée.
- **Superadmin › Nettoyage des données** : purger des ventes, avoirs ou
  achats emporte écritures, mouvements (stock remis), trésorerie, avoirs et
  bons de livraison non certifiés, propositions de stock ; seule une pièce
  certifiée par la DGI est conservée (le message le dit). Nouvelle cible
  **Produits** : archiver, désarchiver, purger (stock, mouvements, taxes ;
  les lignes de factures gardent le nom de l'article).
- Tests : `SuppressionEtTracabiliteTest` (+1, et contrôle des mouvements et
  écritures), `LibellesEcritureTest` à la règle.

### Lot 190 — FOR MEN : passages en salon (servir d'abord, régler ensuite) — **TERMINÉ le 30/11/2026**

- Module sur mesure **« passages »** (Superadmin › Sur mesure, à activer avec
  « prestataires » pour la liste des employés, et « connexion » sans
  « accueil » : `formen.dc-knowing.com` mène alors droit à la connexion).
- **Passages en cours** (Ventes) : ouvrir un passage pour un client (existant,
  ou nouveau : nom et téléphone) ; y ajouter à tout moment prestations,
  produits ou lignes libres, avec quantité, prix, remise et **l'employé qui
  exécute** ; modifier (libellé compris) ou retirer une ligne ; annuler.
- **Régler un client** : on choisit le client, ses passages ouverts
  s'affichent (cochables), le total se calcule ; mode de paiement Caisse,
  Mobile Money, Banque ou à crédit. La facture est établie par
  `VenteControleur::enregistrer` : stock, écritures, caisse, normalisation
  et timbre suivent les règles habituelles ; l'employé est repris sur chaque
  ligne (« Réalisé par »). Une ligne renommée part en ligne libre (TVA du
  régime de l'entreprise, comme toute ligne libre).
- Tables `passages`, `passage_lignes` (migration `2026_11_30_000011`).
- Tests : `PassagesEnSalonTest` (2).

### Lot 191 — Duplication en lot, pas à pas aligné sur la caisse, devis sans paiement, « Voir » un brouillon — **TERMINÉ le 30/11/2026**

- **Dupliquer en lot** (ventes et achats, Récurrences › « Dupliquer toutes les
  factures d'une période », bouton « Dupliquer en lot » en tête des
  factures) : « toutes les factures de novembre » (raccourci mois, ou du… au…,
  client/fournisseur facultatif) deviennent des brouillons, à la date choisie.
  Tout de suite si la date d'exécution est aujourd'hui, sinon à cette date
  (`selflow:recurrences`) ; une duplication programmée se modifie ou se
  supprime. Table `duplications_lot` (migration `2026_11_30_000012`).
- **Pas à pas** : la boîte de chaque ligne a le **libellé modifiable**, la
  remise en % ou en F selon le réglage, « Réalisé par » et le patient, comme
  le panier de la caisse. Un article renommé passe avec les lignes libres.
- **Devis et bon de commande** (caisse et pas à pas) : plus de timbre ni de
  « Net à payer » mais « Total du devis » / « Total du bon de commande » ; le
  bloc de paiement reste masqué ; en pas à pas, l'étape 3 devient « Taxes ».
  Les montants de chaque ligne et les totaux restent calculés.
- **Brouillons** (vente et achat) : bouton « Voir » : client ou fournisseur,
  date, document, paiement prévu, toutes les lignes, remises, taxes et total
  estimé, avec « Passer en facture ».
- Tests : `RecurrencesDeFacturesTest` (+1), `DuplicataEtBrouillonsAchatTest`
  (vues des brouillons).

### Lot 192 — Le mois du libellé avance au duplicata — **TERMINÉ le 30/11/2026**

- Au duplicata (bouton, duplication en lot, récurrences), les mois écrits
  dans les libellés avancent d'autant de mois que la date de la pièce :
  « Honoraires d'octobre » sur une facture de novembre, dupliquée en
  décembre, devient « Honoraires de novembre » ; « décembre 2026 » +1 →
  « janvier 2027 » ; élisions ajustées (« de » / « d' »). Un article du
  catalogue dont le nom porte un mois passe en ligne libre au nouveau
  libellé. `DuplicationPieceService::avancerLesMois()`.
- Test : `RecurrencesDeFacturesTest` (+1).

### Lot 193 — Un duplicata est une nouvelle facture — **TERMINÉ le 30/11/2026**

- Plus de « (duplicata de VTE-…) » dans le libellé des brouillons ni dans les
  messages : le brouillon porte le seul nom du client (ou du fournisseur),
  comme toute nouvelle facture. La migration `2026_11_30_000013` retire la
  mention des brouillons déjà créés.

### Lot 194 — Urgence : tous les mois des libellés avancent — **TERMINÉ le 30/11/2026**

- Retour du propriétaire (lot d'octobre exécuté le 30/11 : « octobre » restait).
  Les mots-clés de mois sont élargis : noms complets avec ou sans accent
  (« fevrier », « aout »), capitales (« OCTOBRE »), abréviations (« oct. »,
  « sept », « déc »), formes chiffrées « 10/2026 », « 10-2026 », « 2026-10 »
  (jamais une date complète « 15/10/2026 »). Abréviation et casse conservées.
- Duplication en lot : un seul décalage pour tout le lot, du mois de la
  période (« du ») à celui des brouillons (par défaut la date d'exécution).
- Les brouillons déjà créés avant la mise à jour gardent leur ancien
  libellé : les supprimer et relancer la duplication.
- Test : `RecurrencesDeFacturesTest` (+1, le cas des captures).

### Lot 195 — Brouillon modifiable, « Comptoir » et « Guidée », cPanel déjà en place — **TERMINÉ le 30/11/2026**

- Brouillons (vente et achat) : bouton **Modifier** dans la liste et sur la
  page « Voir » ; le brouillon rouvert se réenregistre en brouillon ou se
  valide.
- Écran de vente : les présentations s'appellent **Comptoir** (tout sur un
  écran) et **Guidée** (une étape après l'autre).
- Superadmin › Sur mesure : « A DNS entry … already exists » n'est plus une
  erreur : le sous-domaine (ou domaine) déjà créé est signalé « déjà en
  place », on passe au certificat.
- FOR MEN : la page de connexion suit les couleurs de l'espace ; le logo, le
  logo blanc, l'icône et la photo se déposent dans Superadmin › Sur mesure
  (réglages 5 à 8). Sans module « accueil », l'adresse mène à la connexion.

### Lot 196 — Correction ciblée des brouillons, certificat HTTPS suivi — **TERMINÉ le 30/11/2026**

- `php artisan selflow:corriger-mois-brouillons [--entreprise=N] [--appliquer]` :
  les brouillons créés avant la mise à jour reprennent le mois de leur date
  (« octobre 2026 » sur un brouillon du 30/11 → « novembre 2026 »). Aperçu
  sans `--appliquer`. Rien ne recule.
- Sur mesure › « Demander le certificat HTTPS » : AutoSSL travaillant en
  arrière-plan, le message dit maintenant l'état réel du HTTPS de chaque
  adresse, combien attendre, et quoi faire s'il tarde ; « Vérifier les
  adresses » contrôle aussi le certificat.
- Test : `RecurrencesDeFacturesTest` (+1).

### Lot 197 — Normalisation par le robot du portail FNE (première partie) — **EN COURS, 30/11/2026**

Demande explicite du propriétaire (exception n° 3) : pour une entreprise sans
clé d'API dont les accès au portail sont confiés à Selflow, le robot saisit
la facture dans le formulaire « Générer la facture » du portail.
`FneService` n'est pas touché ; ce chemin est à côté.

- **Selflow** (`NormalisationParRobotService`, table `normalisations_robot`,
  migration `2026_11_30_000014`) : bouton « Normaliser par le robot » sur une
  facture non certifiée ; la demande est écrite dans
  `<dossier d'import>/normalisations/demandes/<NCC>/<id>.json`, dans les
  termes du formulaire (inventaire fourni par le propriétaire) : type de
  facture, mode de paiement (Espèces, Carte bancaire, Chèque, Mobile money,
  Virement, À terme), type de facturation (B2B/B2C/B2F/B2G), RNE, client
  (nom, téléphone, e-mail), autres mentions, pied de page, articles
  (quantité, référence, désignation, unité, PU HT, remise, taux
  d'imposition), remise globale, et les totaux attendus.
- **Robot** (`SCRAPER-PORTAIL-FNE/normaliser.js`) : trouve chaque champ par
  son libellé, choisit les options (le code TVA avant le taux), ajoute les
  articles, **lit le total TTC du portail et n'envoie rien s'il diffère de
  Selflow** (1 F de tolérance), puis « Sauvegarder la facture » (mode par
  défaut, rien n'est certifié) ou « Générer la facture » (mode `generer`),
  lit la référence FNE (réponse du portail ou page). Résultat dans
  `normalisations/resultats/<id>.json`. Une demande retirée de la file avant
  l'envoi ne part jamais deux fois. Les factures avec « autres taxes » sont
  refusées tant que leur saisie n'est pas reconnue.
- `php artisan portail-fne:normaliser-robot` (toutes les 5 min) lit les
  résultats : « generee » avec référence → vente normalisée, `numero_fne`,
  lien de vérification dès que le relevé apporte le jeton.
- Éteint par défaut : `PORTAIL_FNE_NORMALISATION_ROBOT=true` pour allumer,
  `PORTAIL_FNE_NORMALISATION_MODE=generer` pour certifier (après essais en
  « sauvegarder » sur le portail de test).
- **Reste** : `node normaliser.js --reconnaissance <NCC>` sur le serveur pour
  relever le vrai formulaire (adresse, libellés, listes) et ajuster ; les
  autres taxes ; les avoirs.
- Tests : `NormalisationParRobotTest` (3) ; remplissage éprouvé sur une copie
  locale du formulaire (Playwright).

### Lot 198 — Brouillons facturés directement, plus de confirmation du navigateur — **TERMINÉ le 30/11/2026**

- **Brouillons de vente** : « Passer en facture » établit la facture tout de
  suite, telle que préparée (par `VenteControleur::enregistrer` : stock,
  écritures, caisse, normalisation) ; « Modifier » rouvre l'écran de vente.
  Cases à cocher : « Passer en facture la sélection » et « Tout passer en
  facture ». Un brouillon qui ne passe pas (banque sans compte, stock
  insuffisant…) reste, avec la raison affichée.
- **Règle du propriétaire, désormais** : **aucune boîte de confirmation du
  navigateur**. Les 55 `onsubmit/onclick="return confirm(…)"` et les 9
  `confirm()` des scripts sont retirés ; le bouton valide directement. Les
  actions sensibles du superadmin gardent leur confirmation **dans la page**
  (nom de l'entreprise à retaper, case à cocher, mot de passe).
- Écran de vente : plus d'alerte « Le montant payé est obligatoire » ; un
  montant laissé vide vaut « tout payé » (ce que le serveur faisait déjà).
- Test : `DuplicataEtBrouillonsAchatTest` (+1).

### Lot 199 — Le duplicata reprend le paiement et la mention de l'origine — **TERMINÉ le 30/11/2026**

- Retour (capture : 11 brouillons refusés « Veuillez sélectionner la
  banque ») : le duplicata reprend le paiement de la facture d'origine dans
  les termes de l'écran — « Banque : SGBCI » → la banque SGBCI, moyen (chèque,
  virement, carte) repris ; sans banque connue, la banque **BQ** de
  l'entreprise (ou la première) ; « Mobile Money : X » → ce compte ; Espèces
  → Caisse. **Aucune référence de paiement** par défaut.
- La référence de paiement bancaire devient facultative (« pas d'information
  de paiement par défaut »).
- La **mention de la facture** (« Facture du mois d'octobre 2026 ») est
  reprise et son mois avance ; pour les brouillons d'avant, la mention des
  paramètres est mise au mois du brouillon. Elle passe à la vente par l'appel
  interne du duplicata seulement (exception n° 3, demande explicite).
- « Passer en facture » d'un brouillon « Banque » sans compte : banque BQ.
- Tests : `DuplicataEtBrouillonsAchatTest` (+2).

### Lot 200 — Robot de normalisation : le portail de test d'abord — **01/12/2026**

- Le robot normalise sur le **portail de test** (`http://54.247.95.108`)
  tant que `PORTAIL_FNE_NORMALISATION_PORTAIL` n'est pas « production », quel
  que soit le portail des relevés (production par défaut depuis le 25/11).
- Une pièce certifiée sur le test **ne normalise pas la vente** : la demande
  dit « essai réussi sur le portail de test » ; la facture reste à normaliser
  et le robot peut être relancé (en production une fois basculé).
- Mode par défaut « generer » (le test certifie pour de faux) ;
  `PORTAIL_FNE_NORMALISATION_MODE=sauvegarder` reste possible.
- Colonne `normalisations_robot.portail` (migration `2026_12_01_000001`).
- Test : `NormalisationParRobotTest` (+1).

### Lot 201 — Deux routes de normalisation, choisies par entreprise — **TERMINÉ le 01/12/2026**

Règle du propriétaire : la normalisation reste celle de l'**API** jusqu'à
preuve du contraire ; une seconde route, le **robot**, se choisit entreprise
par entreprise ; **l'une coupe l'autre**.

- Superadmin › Gestion FNE : colonne **Normalisation** (API / Robot).
  « Robot » demande le **téléchargement activé** (NCC et mot de passe du
  portail) ; le choisir coupe l'API, choisir « API » coupe le robot ; couper
  le téléchargement ramène l'API. Avec le robot : liste **Portail de test**
  (défaut) / **Portail de production**.
- Colonnes `fne_credentials.route_normalisation` (défaut `api`) et
  `portail_normalisation_robot` (défaut `test`), migration
  `2026_12_01_000002`.
- Aiguillage aux quatre points d'envoi à l'API (`NormaliserFactureFne`,
  `BatchNormalisationJob`, `FneDashboardControleur`, `NormaliserAchatBapaJob`) :
  route robot → la vente part au robot, l'API n'est pas appelée ;
  `FneService` n'est pas touché. Les bordereaux d'achat (BAPA) ne partent pas
  tant que le robot ne les saisit pas (API coupée).
- Le portail du robot est celui de l'entreprise (test par défaut) ; une pièce
  certifiée sur le test ne normalise pas la vente.
- `PORTAIL_FNE_NORMALISATION_ROBOT` n'est plus qu'un interrupteur général
  (allumé par défaut) ; `PORTAIL_FNE_NORMALISATION_PORTAIL` ne sert plus.
- Tests : `NormalisationParRobotTest` (5).

### Lot 202 — Robot : avoirs clients, bordereaux, « enregistrer / normaliser », test comme l'API — **TERMINÉ le 01/12/2026**

- **Fiche du robot** (Gestion FNE, route « Robot ») : portail **Test** (défaut)
  / **Production**, et geste **Enregistrer sur la FNE (sans certifier)**
  (défaut) / **Normaliser directement**, gardé jusqu'à ce qu'on le change
  (`fne_credentials.mode_normalisation_robot`, migration `2026_12_01_000003`).
- **Le portail de test se comporte comme la clé de test de l'API** : une
  pièce certifiée sur le test revient dans Selflow normalisée (numéro FNE de
  test). **Passer le robot en production** demande le mot de passe dans la
  page et **purge les données de test** de l'entreprise (factures, écritures,
  opérations, mouvements, trésorerie, suivi du robot), la même purge que la
  clé réelle de l'API (`SuperadminFneControleur::purgerLesDonneesDeTest`).
- **Avoirs clients** : le robot les établit depuis la facture d'origine
  certifiée (liste des factures émises du portail, bouton « Avoir »),
  quantités à rendre et motif ; refusé tant que la facture d'origine n'est
  pas certifiée. Pas d'avoir fournisseur (règle du 25/09/2026).
- **Bordereaux d'achat (BAPA)** : confiés au robot en route robot (formulaire
  du bordereau du portail) au lieu d'être bloqués ; certifiés → l'achat est
  normalisé. `normalisations_robot.document` (facture/avoir/bapa) et
  `achat_id` (migration `2026_12_01_000004`).
- La reconnaissance relève aussi la page du bordereau et la liste des
  factures émises (adresses à fixer au besoin : `FNE_URL_NOUVEAU_BORDEREAU`,
  `FNE_URL_FACTURES_EMISES`).
- Tests : `NormalisationParRobotTest` (8).

### Lot 203 — FOR MEN bouclé : le caissier du salon — **TERMINÉ le 01/12/2026**

- Les passages sont aussi dans l'**espace caissier** (routes `caissier.passages.*`,
  mêmes écrans, mêmes droits que « Nouvelle vente ») : le caissier ouvre le
  passage, ajoute prestations et employé, et règle le client.
- Menu : nombre de passages en cours en pastille (admin et caissier).
- Règlement Mobile Money : choix du compte Mobile Money de l'entreprise
  (comme à l'écran de vente), l'opérateur saisi à défaut de compte.
- Récapitulatif FOR MEN (`formen.dc-knowing.com`) : modules sur mesure
  « Passages en salon », « Prestataires », « Connexion personnalisée »
  (sans « Page d'accueil » : l'adresse mène à la connexion), « Fiche client
  enrichie », « Facture en attente », « Facture par e-mail » au choix ;
  logo, logo blanc, icône et photo dans Superadmin › Sur mesure ; sous-domaine
  déjà créé sur le serveur, puis « Demander le certificat HTTPS ».
- Test : `PassagesEnSalonTest` (+1).

### Lot 204 — Retours urgents du 02/12/2026 — **TERMINÉ le 02/12/2026**

- **Registre FNE (Factures & Reçus)** : la TVA se lit sur les lignes (remise
  globale appliquée), plus sur l'en-tête — l'en-tête d'une pièce intégrée du
  portail porte le total des taxes, timbre compris : de la « TVA » sur des
  ventes exonérées, parfois plus forte que le HT. Pièces du portail : TVA des
  lignes, sinon en-tête moins le timbre. Nouvelle colonne **Timbre**
  (`timbre_quittance` de la vente, `timbre_fiscal` du portail, `pourAchat`).
  Bouton **Plein écran** (Échap pour sortir) ; n° FNE sans NCC sous le n° de
  pièce.
- **Liste des ventes** : n° FNE sans le NCC (`FneDashboardControleur::numeroFneCourt`)
  sous chaque n° de saisie ; « Oui » + petit **R** quand le robot a certifié
  (une `NormalisationRobot` « generee ») ; rien pour l'API ; bouton Plein écran.
- **Duplicata** : `facturerUn` retraduit tout mode qui n'est pas un mode de
  l'écran (« Banque : virement », « Chèque », « Espèces »…) par
  `DuplicationPieceService::paiementDe` — banque → banque (BQ), plus de
  caisse par défaut.
- **Correction des duplicatas partis en caisse** :
  `php artisan selflow:corriger-paiement-duplicatas --entreprise="DC-KNOWING CGA"`
  (aperçu ; `--appliquer` pour exécuter). Factures normalisées en
  Espèces/Caisse créées depuis le 30/11/2026, hors LA FABRIQUE, AFRICA MOOV,
  B-HOME (`--garder`), ou `--ids=`. Pour chacune : avoir total normalisé, puis
  même facture (même date, mêmes lignes, même mention) en Banque BQ / chèque,
  normalisée.
- **FNE — mode de paiement (périmètre gelé, corrigé avec l'accord explicite
  du propriétaire, exception 3)** : `FneService` n'envoyait le moyen bancaire
  que si `mode_paiement` valait exactement « Banque ». La vente enregistre
  « Banque : SGBCI » → `paymentMethod` tombait dans le défaut `cash`
  (certifiée « Espèces » + timbre). Idem « Mobile Money : X ». Désormais
  `str_starts_with` : Banque + moyen → le moyen (chèque `check`, virement
  `transfer`, carte `card`), Banque sans moyen → `transfer`, Mobile Money →
  `mobile-money`. **Sauvegarde de l'ancien fichier** :
  `SAUVEGARDES/FneService.avant-correction-paiement-2026-12-02.php.bak`
  (retour en arrière décrit dans `SAUVEGARDES/LISEZMOI.md`). Verrou :
  `FneModeBancaireTest`.
- **Facture rétablie** : Banque BQ / chèque, **non payée** (montant reçu 0 →
  statut Crédit) ; `--a-terme` la rétablit en Crédit (« À terme » à la DGI).
  Sécurités : l'aperçu dit si l'avoir est certifiable (identifiants FNE de la
  facture et des lignes) ; refus sur la route Robot ; pas de nouvelle facture
  si l'avoir n'est pas certifié ; pas d'envoi si le TTC diffère de plus d'1 F.
- **Télécharger en image** : reçu (ticket) et facture, PNG par html2canvas
  servi depuis `public/vendor/html2canvas` (la CSP n'admet que le domaine) ;
  partiel `factures/partials/telecharger-image`, hors blocs de certification.
- **Robot** : plus d'« En attente » sans fin. `lancerNormalisation` dit
  pourquoi il ne part pas (`$raisonNonLancement`) et la pièce passe aussitôt
  en échec avec cette raison ; `NormalisationParRobotService::surveiller()`
  (à chaque passage de `portail-fne:normaliser-robot`) met en échec toute
  demande sans réponse après 10 min et la retire de la file ; `normaliser.js`
  écrit un échec pour chaque demande quand il s'arrête (mot de passe absent,
  navigateur, connexion) et borne chaque pièce à 5 min
  (`FNE_DELAI_PIECE_MS`). La liste affiche « depuis N min » et le motif
  d'échec sous « Relancer le robot ».
- Tests : `RetoursDuDeuxDecembreTest` (+5), `FneModeBancaireTest` (+2).

### Lot 205 — Les duplicatas du 30/11 retrouvés, « À terme », montants à leur place — **TERMINÉ le 02/12/2026**

- **Pourquoi le script ne trouvait rien** : il cherchait « Espèces/Caisse » dans
  Selflow. Les 11 duplicatas du 30/11 (VTE-301126-091 à 101) y sont en
  « Banque : … » ; c'est la DGI qui les a certifiés en espèces (timbre 500 F)
  avant la correction de `FneService`. La sélection retient désormais aussi
  toute facture où la DGI a retenu un timbre (`fne_timbre_fiscal > 0`) ;
  `archived` nul accepté ; `--numeros=VTE-…` pour viser des factures précises.
- **Facture rétablie « À terme » par défaut** (préférence du propriétaire) :
  mode Crédit, non payée, `deferred` à la DGI, sans timbre. `--cheque` garde
  l'ancienne option (Banque / chèque non payé).
- L'aperçu compare HT, TVA, TTC de Selflow avec le TTC et le timbre de la DGI.
- **Liste des ventes** : colonnes HT · TVA (des lignes) · Timbre · TTC (HT +
  TVA) ; le net à payer (timbre compris) en petit sous le TTC — le timbre ne
  gonfle plus le TTC. « Originale » disposée comme « Fichier DGI » : ligne
  Facture (voir, télécharger le PDF, e-mail à côté) et ligne Reçu (voir,
  télécharger).
- **Contrôle Selflow ↔ DGI** (lecture seule) :
  `php artisan selflow:controler-factures-fne --entreprise="…" [--depuis=…] [--tout]`
  — TTC, TVA, en-tête contre lignes, et pièces certifiées en espèces alors que
  Selflow dit banque.
- Tests : `FneModeBancaireTest` (cas réel « Banque : SGBCI » + timbre →
  avoir puis facture à terme), `RetoursDuDeuxDecembreTest` (+1).

### Lot 206 — Le total de la facture suit ses lignes, comme la FNE — **TERMINÉ le 02/12/2026**

- **Constat (VTE-301126-098, FNE 1864699A26000000169)** : la FNE certifie
  150 000 F HT, TVA 0 (TVAD), TTC 150 000 ; Selflow affichait TVA 27 000,
  TTC 177 000, alors que sa propre ligne disait TVAD 0 F.
- **Cause** : `VenteControleur::enregistrer` calculait le total d'une ligne
  libre avec `tva ?? 18`, et la ligne avec le régime de l'entreprise (TEE →
  0 %). Les brouillons passés en facture (duplicatas, récurrences) ne
  transmettent pas le taux : 18 % au total, 0 % à la ligne. La FNE lit les
  lignes. Une seule règle désormais : `tauxLigneLibre()` pour les deux.
- **Recalage des ventes déjà enregistrées** (aperçu, puis `--appliquer`) :
  `php artisan selflow:recaler-totaux-ventes --entreprise="…" [--depuis=…] [--numeros=…]`
  — TVA et TTC depuis les lignes ; encaissement et « reçu » ramenés au net dû
  quand ils le dépassent ; statut refait ; écritures contre-passées puis
  refaites. Les lignes et la certification ne bougent pas.
- `selflow:corriger-paiement-duplicatas` refuse une facture au total non
  recalé (l'avoir reprendrait le faux total).
- Modes de paiement à la DGI : six valeurs (Espèces, Carte bancaire, Chèque,
  Mobile money, Virement, À terme). « Crédit » de Selflow = « À terme »
  (`deferred`) ; un chèque payé plus tard reste « Chèque ».
- Tests : `RetoursDuDeuxDecembreTest` (+2).

### Lot 207 — Un NCC, deux entreprises : le test et la production ne se mêlent plus — **TERMINÉ le 02/12/2026**

- **Constat** : le NCC 1864699A porte DC-KNOWING Test (n° 10 : clé de test,
  robot sur le portail de test) et DC-KNOWING CGA (n° 29 : clé de
  production, API). Le relevé du portail et le robot choisissaient « la plus
  récemment modifiée » : les relevés de production allaient à la n° 10.
- **Relevés** : `EntreprisePortailFne::ordonner()` met l'entreprise de
  production en tête (clé « validee », règle de `FneService`, ou portail de
  relevé « production » ; un portail de relevé « test » l'exclut).
  `parAccesFne` et `AdressePortailFne::pourLogin` s'en servent. Le journal ne
  signale plus l'ambiguïté que si deux entreprises du même environnement se
  disputent le NCC.
- **Robot** : une file par portail — `demandes/<NCC>` (production),
  `demandes/<NCC>_TEST` (test), `NormalisationParRobotService::file()`.
  `lancerNormalisation(login, portail, entreprise)` prend le portail de la
  demande et le mot de passe de SON entreprise, et passe la file à
  `normaliser.js` (`FNE_DOSSIER_DEMANDES`). La commande planifiée lance une
  file par login, portail et entreprise.
- Une demande de test déjà en attente dans l'ancienne file commune n'est plus
  lue : la surveillance la passe en échec après 10 min ; la relancer.
- Test : `RetoursDuDeuxDecembreTest` (+1).
- **Robot, formulaire introuvable** (reconnaissance du 02/12/2026 sur le portail
  de test) : la connexion passe (tableau de bord `/fr/dashboard`), mais le
  bouton « Générer la facture » est sur « Reçus et factures émis »
  (`/fr/invoice-management?type=issued`), et toutes les pages portent `/fr`.
  `normaliser.js` part désormais de cette page (puis du tableau de bord), avec
  le préfixe de langue ; même chose pour l'avoir et le bordereau.
- **Formulaire réel relevé** (`/fr/invoice-management/generate`) : Type de
  facture (Vente, Proforma), Mode de paiement (Carte bancaire, Chèque,
  Espèces, Mobile money, Virement, « A terme »), Type de facturation (B2B,
  B2C, B2F, B2G), RNE, Nom de la société / du client, Téléphone, Email,
  Autres Mentions, Pied de page ; par article Quantité, Référence,
  Désignation, Unité de mesure, PU HT, Remise (%), et la TVA dans une liste
  « react-select » sans libellé ; Remise (%) globale ; boutons « Sauvegarder
  la facture » et « Générer la facture ». La TVA se choisit désormais par
  `choisirLaTaxe` (libellé, sinon la n-ième liste). La reconnaissance relève
  aussi la page des factures réceptionnées (bordereau encore introuvable).

### Lot 208 — Robot : un seul bouton, des réponses lues tout de suite — **TERMINÉ le 02/12/2026**

- **Un seul « Normaliser »** dans la liste des ventes, selon la route choisie
  en Superadmin : route API → le bouton de l'API ; route robot → le bouton du
  robot (même libellé, même couleur), puis son suivi à la même place. Les deux
  ne s'affichent plus côte à côte.
- **« En attente du robot » des heures durant** : la demande du 01/12 avait
  échoué en 11 s, mais son résultat n'était lu que par la tâche planifiée
  `portail-fne:normaliser-robot`, qui ne passait pas sur le serveur. La liste
  des ventes lit désormais les résultats et applique la surveillance à
  chaque ouverture, et se relit toute seule toutes les 15 s tant qu'une
  pièce est chez le robot.
- **Erreurs du vrai portail** (journal du 02/12) :
  - « Champ Quantité (n° 2) introuvable » : les champs d'article se
    remplissent par leur nom (`items.<n>.quantity`, `.description`,
    `.measurementUnit`, `.amount`, `.discount`), après avoir attendu la ligne
    ajoutée ;
  - « total TTC illisible » : la relecture cherche le montant dans les blocs
    voisins du libellé, essaie « Montant TTC » et « Total à payer », déduit
    TTC = HT + TVA au besoin. Un total illisible ne bloque plus une simple
    sauvegarde (rien n'est certifié, le message demande de vérifier) ; il
    bloque toujours la certification. La reconnaissance relève aussi les
    lignes de totaux de la page.

### Lot 209 — « Accès non autorisé » dès la connexion d'un caissier — **TERMINÉ le 08/12/2026**

- **Constat** (Poissonnerie EDEN, point de vente farell) : page « Accès non
  autorisé ». Un caissier est envoyé à la connexion sur
  `caissier.tableau_de_bord`, qui exige `tableau_de_bord_personnel` ; sans ce
  droit, la première page était un refus, et « Retour à l'accueil »
  (`errors/403`) le renvoyait au même tableau de bord.
- `Habilitations::accueil($utilisateur)` : la première page ouverte au compte
  (tableau de bord, nouvelle vente, factures, passages, brouillons, stock,
  encaissements, créances). Servie par la connexion (mot de passe et Google),
  le changement de mot de passe et la page 403. Le tableau de bord fermé
  redirige vers cette page au lieu de refuser.
- Chaque refus est écrit au journal : `[accès refusé] utilisateur #id (email,
  rôle) entreprise #id : route …, habilitation « … » manquante`.
- `php artisan selflow:pages-ouvertes <email>` (lecture seule) : rôle, statut,
  entreprise, point de vente (et s'il appartient à une autre entreprise),
  habilitations, page d'arrivée, chaque page de l'espace ouverte ou fermée,
  derniers refus du journal. `selflow:diagnostic-acces` (volets du menu)
  reste inchangée.
- Test : `AccueilDuCaissierTest` (+5).
- Le diagnostic de farell2025@gmail.com : **administrateur** de Poissonnerie
  EDEN (n° 22), sans point de vente. Le message « Accès refusé. Vous ne
  disposez pas de l'habilitation requise… » ne s'adresse qu'aux comptes non
  administrateurs : c'est un autre compte de l'entreprise (caissier ou
  délégué) qui l'a vu. `selflow:pages-ouvertes --entreprise="…"` liste
  chaque compte : rôle, statut, point de vente, habilitations, page
  d'arrivée et s'il peut entrer.
- **Filtre « Point de vente »** sur Superadmin › Switch (`pdv`), Utilisateurs
  (`recherche_pdv` : le compte affecté au point de vente, ou les comptes sans
  point de vente de l'entreprise qui le porte ; le point de vente s'affiche
  sous l'entreprise) et Entreprises (`pdv`).
- **Ce qui n'est pas accordé ne s'affiche pas** (08/12/2026, propriétaire) :
  les caissiers de Poissonnerie EDEN ont « Tableau de bord », « Nouvelle
  vente », « Créances » ; MR NGUESSAN (HEIBN) « Nouvelle vente » et
  « Créances ». Le menu filtrait déjà, mais des boutons dans les pages
  menaient aux factures : « Retour aux factures » sur l'impression qui suit
  la vente (→ « Nouvelle vente » si les factures sont fermées), « Factures
  vente » des brouillons, « Retour/Annuler » de la livraison.
  `admin.{ventes,achats}.factures.fne.actualiser(.statut)` et
  `admin.achats.avoirs_fournisseurs.fne.actualiser(.statut)` classées
  (factures vente / achat) : non classées, elles étaient fermées à tout compte
  non administrateur.

### Lot 210 — L'offre s'élargit : les points de vente manquants arrivent seuls — **TERMINÉ le 08/12/2026**

- **Constat** (propriétaire) : une entreprise créée en Business (3 points de
  vente) déclare plus de 3 points au portail ; le robot n'en a créé que 3,
  ce qui est juste. Passée à une offre supérieure, rien ne reprenait les
  autres : la reprise ne courait qu'à l'import d'un relevé **nouveau** des
  points (un fichier déjà lu est ignoré).
- `Entreprise::booted` (`updated`) : quand `quota_points_de_vente` augmente
  (ou passe à illimité), après validation de la transaction :
  `PointsDeVentePortailService::importer()` sur le dernier relevé connu (les
  points manquants sont créés), `SynchronisationPortailFneService::reprendre()`
  (la fiche reprend ce que le portail détient), puis un relevé frais de la
  fiche et des points en arrière-plan (`lancerPourLogin(login, true)`). Vaut
  pour toute voie qui change le quota : paiement validé, réabonnement,
  modification par le superadmin.
- Rappel : la fiche (informations fiscales) et les points de facturation sont
  relevés à chaque passage du robot (01:00, 13:00, 20:00), cinq minutes avant
  les ventes, achats et avoirs, et au bouton « Actualiser » ; chaque nouveau
  relevé reprend la fiche et crée les points manquants dans la limite de
  l'offre.
- Test : `OffreElargieReprendLesPointsTest` (+1).

### Lot 211 — Les relevés du portail en file : les factures ne renoncent plus — **TERMINÉ le 08/12/2026**

- **Constat** (propriétaire) : accès FNE fournis et téléchargement activé pour
  NEYD, B-HOME et LA FABRIQUE ; seul le paramétrage est arrivé. Impression
  que le robot ne relève qu'après un clic sur « Actualiser ».
- **Cause** : chaque passage (01:00, 13:00, 20:00) et chaque activation
  lançaient d'un coup les quatre relevés (fiche, ventes, achats, avoirs) de
  toutes les entreprises. Un seul navigateur les sert à tour de rôle
  (`navigateur.lock`), la fiche en priorité, et chaque relevé n'attend que
  12 min (`FNE_ATTENTE_NAVIGATEUR_MS`) avant « relevé reporté ». Les fiches
  passaient, les factures renonçaient. `relancerLesEchecs` ne les rattrapait
  pas : elle lit l'état de connexion du login, que la fiche venait de mettre
  à « ok ». « Actualiser », en journée, trouvait le navigateur libre.
- **File** (`FileDuRobotService`) : le passage met en file (login, type) tous
  les relevés de tous les logins autorisés ; `lancerTout()` (accès fournis,
  relances) aussi, et fait partir le premier aussitôt. Une tâche de chaque
  minute (`selflow-portail-fne-file`) lance le suivant quand le navigateur
  est libre (verrou absent ou laissé par un processus mort) et que le
  précédent a eu 90 s pour le prendre. Un relevé écarté (type éteint, accès
  retiré) cède sa place aussitôt. Le bouton « Actualiser » reste direct.
- `php artisan portail-fne:file [--ajouter=NCC] [--avancer]` : la file, le
  navigateur, le dernier lancement.
- Test : `FileDuRobotTest` (+3).

### Lot 212 — Chaque point de vente voit ses articles, et seulement les siens — **TERMINÉ le 08/12/2026**

- **Constat** (HEIBN) : le dépôt NgUESSAN (Mbatto), créé le jour même, sans
  aucun article, affichait au Catalogue « 71 produit(s) · articles de
  NgUESSAN » — ceux de GLOIRE (Abengourou).
- **Cause** : `PointDeVente::initialiserLesFichesDeStock()` posait une fiche
  pour chaque article stockable de l'entreprise, et la colonne
  `stocks.reference` vaut `true` par défaut (lot du 20/10/2026) : chaque
  article devenait « référencé » sur le nouveau site, donc visible
  (`Produit::scopeVisiblesAuSite`) au catalogue, en caisse et en stock.
- **Correction** : la fiche d'un nouveau site s'ouvre **non référencée**
  (sauf entreprise à un seul site) ; l'article y apparaît au premier
  mouvement (achat, entrée, transfert, inventaire — `StockService::verrouiller`).
- **Réparation** : `php artisan selflow:isoler-points-de-vente --entreprise="…"`
  (aperçu, puis `--appliquer`) retire de chaque site les articles qui n'y
  ont jamais servi (quantité nulle, aucun mouvement sur le site) et qui
  servent ailleurs. Rien n'est supprimé ; la fiche reste, non référencée.
- Test : `PointDeVenteIsoleTest` (+2).

### Lot 213 — Entreprise disparue, produits effacés : la purge de la clé réelle bornée, l'enquête — **TERMINÉ le 14/12/2026**

- **Constat** (propriétaire) : HEIBN introuvable dans Selflow ; « les produits
  entrés disparaissent ».
- **Ce qui fait disparaître une entreprise** : rien d'automatique. Seule la
  mise en corbeille par un superadmin (`SuperadminControleur::supprimer`) la
  retire des listes (Switch, Entreprises, Utilisateurs : `horsCorbeille`) ;
  ses comptes passent inactifs et leurs adresses deviennent
  `corbeille.<id>.<id>@selflow.invalid`. Effacement définitif après 30 jours
  (`selflow:purger-corbeille`, 03:30) ou sur « Vider la corbeille ».
  Restauration : Superadmin › Corbeille.
- **Défaut grave corrigé** : `SuperadminFneControleur::ajouterCleReelle`
  lançait `purgerLesDonneesDeTest` à CHAQUE enregistrement de la clé réelle,
  même pour une entreprise déjà en production : produits, ventes, achats,
  stocks, mouvements, trésorerie et écritures effacés. Désormais seulement au
  premier passage en production (statut ≠ « validee » ou aucune clé réelle
  antérieure) ; sinon la clé est mise à jour sans toucher aux données.
- **Traces** : la purge, la mise en corbeille (avec le nom et le NCC) et
  l'effacement définitif écrivent au journal d'audit.
- `php artisan selflow:enquete-entreprise <nom|numéro|email>` (lecture
  seule) : l'entreprise (corbeille comprise, ou « effacée définitivement »),
  par qui et quand elle a été mise en corbeille, ses comptes, points de
  vente, produits, pièces, mouvements, les actions du journal d'audit et les
  traces de purge/corbeille/suppression du journal applicatif.
- Test : `DisparitionEntrepriseTest` (+3).
- **Résultat de l'enquête sur HEIBN** : rien n'a été supprimé. L'entreprise
  #28 a été **renommée « GLOIRE DISTRIBUSTION SARL 2 »** le 08/12/2026 à
  15:54 par Superprixyakro@gmail.com, depuis ses paramètres ; ses points de
  vente s'appellent MBATTO et ABENGOUROU ; 122 produits, 10 146 ventes, 17 351
  mouvements. Elle n'avait pas d'accès FNE : la purge de la clé réelle n'est
  pas en cause chez elle (le défaut reste corrigé pour les autres).
- **Recherche par ancien nom** : `Entreprise::idsParAncienNom()` lit les
  renommages au journal d'audit (traceur d'actions) ; Superadmin › Switch
  (`q`) et Utilisateurs (`recherche_entreprise`) trouvent une entreprise par
  un nom qu'elle a porté ; l'enquête affiche ses renommages (date, auteur,
  ancien → nouveau).

### Lot 214 — Un article créé sur un site y reste, même dans une catégorie partagée — **TERMINÉ le 14/12/2026**

- **Constat** (propriétaire) : des articles entrés sur un point de vente
  apparaissent dans les autres (stock, inventaire…).
- **Vérification par page et par site** (deux sites, un article créé et entré
  à ABENGOUROU) : catalogue, stock, inventaire, nouvelle vente, entrée
  suivent tous `Produit::scopeVisiblesAuSite` ; la page Transferts le propose
  comme source, ce qui est voulu ; le rebut ne liste que les périssables.
- **Fuite trouvée** : `ProduitControleur::creer` référençait l'article sur
  TOUS les sites de sa catégorie. Une catégorie partagée (POISSON, VIANDE —
  la reprise du 10/11 les a affectées aux sites qui les utilisaient)
  rendait un article créé à Abengourou visible au catalogue, au stock, à
  l'inventaire et en caisse de Mbatto. Désormais : référencé seulement sur
  le site où on le crée ; il gagne un autre site par un mouvement. La
  catégorie règle toujours la visibilité des services (non stockables).
- Réparation des articles déjà propagés : `selflow:isoler-points-de-vente`
  (lot 212) les retire des sites où ils n'ont jamais servi.
- Rappel : un article **archivé** qui porte encore du stock reste à
  l'inventaire et au stock (pour être compté), mais n'est plus au catalogue
  actif ni en caisse (onglet « Archives »).
- Test : `PointDeVenteIsoleTest` (+1).

### Lot 215 — CPPA : les patients rangés sous l'acte qu'ils ont fait — **TERMINÉ le 14/12/2026**

- **Demande** (Centre d'anatomie pathologique privé d'Abidjan) : sur la
  facture d'un apporteur, la liste des patients ne disait pas ce que chacun
  avait fait. Chaque acte en titre (couleur du modèle), les patients dessous ;
  un patient qui a fait deux actes figure sous les deux.
- `VentePatient::parActe()` lit les lignes (`vente_details.patient_id`) et
  range les patients par acte (désignation de la ligne), dans l'ordre des
  lignes, avec le nombre de patients ; relation `VenteDetail::patient()`.
- Facture à l'écran (`factures/vente`, les deux modèles qui portaient la liste
  des patients) : `blocPatients()` — « Patients par acte », puis à défaut la
  liste des patients, puis le bénéficiaire des soins, comme avant. PDF
  (`factures/pdf/document`) : même bloc, teinte du modèle. Hors des blocs de
  certification.
- Test : `LaboratoirePrestatairesPatientsTest` (+1).

### Lot 216 — Mot de passe provisoire : on peut revenir à la connexion — **TERMINÉ le 15/12/2026**

- **Constat** (propriétaire) : connecté avec un mot de passe provisoire, on
  est conduit à en saisir un nouveau ; en renonçant pour revenir à la page de
  connexion, on était ramené de force sur cette saisie.
- **Causes** : le lien « Se déconnecter » était un `<a href="#">` placé dans
  le bouton du formulaire — le clic suivait le lien et ne déconnectait pas ;
  et `ForcerChangementMotDePasse` renvoyait toute autre adresse, `/connexion`
  comprise, vers la saisie.
- **Correction** : vrai bouton « Revenir à la page de connexion » (et
  « Se déconnecter ») qui déconnecte ; aller sur `/connexion` pendant un
  changement imposé déconnecte et affiche la connexion. Un compte ordinaire
  connecté n'est pas concerné.
- Test : `MotDePasseProvisoireTest` (+3).

### Lot 217 — Les achats du portail arrivent ; les noms des clients divers — **TERMINÉ le 15/12/2026**

- **Achats non récupérés** (B-HOME : « Achats 0 » à intégrer, alors que le
  portail liste des factures reçues FADCO, FOFANA, TOP TR…) : l'import des
  factures reçues (`ImportFacturesRecuesService`, relevé `achats.js`)
  n'écrivait pas `liste_portail`. « Factures FNE à intégrer »
  (`IntegrationFacturePortailService::enAttente`, `nature`) et l'écran des
  achats ne retiennent que `received` : chaque facture d'achat relevée était
  en base, mais invisible. L'import écrit désormais `received` ; la migration
  `2026_12_15_000001` reprend les factures déjà relevées (imports de type
  `achats`, liste vide).
- **Noms des clients divers** : les clients sans NCC (B2C) sont rangés sous
  « Client divers », leur nom sur la facture (`ventes.nom_client_origine`).
  `Client::nomsDivers()` ; page Tiers › « Voir les noms » sur la ligne
  Client divers (`admin.clients.noms_divers`, recherche, nombre de factures,
  total, dernière date). Nouvelle vente : « Client divers » choisi → champ
  « Nom du client » + « Choisir un nom » (liste avec recherche) ; le nom est
  gardé sur la vente et imprimé (`Vente::nomDuClient()`, écran et PDF). Le
  payload FNE (gelé) n'est pas touché.
- Tests : `ImportFacturesRecuesTest` (+1), `NomsDesClientsDiversTest` (+2).

### Lot 218 — Le planificateur de Selflow n'est pas dans la crontab — **TERMINÉ le 15/12/2026**

- **Constat** (`crontab -l`, 15/12/2026) : `schedule:run` et `queue:work` ne
  sont lancés que pour `/home/cp2255957p00/public_html/api_cga_backend`.
  **Aucune tâche planifiée de Selflow ne tourne** : imports des relevés
  (`portail-fne:importer*` — d'où « Achats 0 » malgré la correction du lot
  217, la migration n'ayant rien à reprendre tant que rien n'était importé),
  passages du robot, file des relevés (seule la fiche partait),
  `portail-fne:integrer-demandes`, robot de normalisation, récurrences,
  corbeille… À AJOUTER sur le serveur (voir la réponse du 15/12) :
  `* * * * * cd …/public_html/Selflow && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1`,
  et un `queue:work` si `QUEUE_CONNECTION` n'est pas `sync`.
- **Selflow ne dépend plus seulement de la crontab** :
  - `ArtisanEnArrierePlan::lancer()` : commande Selflow en processus détaché
    (`nohup`, PHP CLI : `SELFLOW_PHP_CLI` ou `PHP_BINDIR/php`), avec verrou ;
  - « Tout intégrer » lance `portail-fne:integrer-demandes --secondes=1200`
    en arrière-plan : le travail continue page fermée ; le filet de la page
    relance après 30 s d'inaction (au lieu de 90) par lots de 10 ;
  - la commande traite aussi les demandes arrivées en cours, libère son
    verrou à la fin, retire les demandes sans entreprise ou terminées ;
  - un lot ne calcule plus deux fois la liste des pièces en attente (le
    rapprochement coûte) ; le processus travaille par lots de 50 ;
  - `portail-fne:veiller` (lancé dès qu'un relevé entre en file) : chaque
    minute, avance la file et importe les relevés déposés ; s'arrête après
    5 minutes calmes ; « Factures FNE à intégrer » importe aussi à
    l'ouverture (au plus toutes les 10 min).
- Bandeau « Configurez votre métier » : masqué chez une entreprise qui a
  déjà des ventes ou des achats (`Entreprise::dejaEnActivite()`).
- Test : `SansPlanificateurTest` (+2).

## Retour du 04/11/2026 (suite) — affichage multi-sites des entrées de stock

| Lot | Branche | Demande | Correctif préparé |
|---|---|---|---|
| **137** | `entrees-stock-tous-sites-couleurs` | Afficher le point de vente à côté de chaque produit et distinguer visuellement « Tous les points de vente » | La vue « Tous » affiche les fiches de stock référencées ; chaque option porte le couple article/site et sa couleur. La saisie transmet et contrôle le site de chaque ligne côté serveur ; l'historique reprend les mêmes couleurs. |


## Retour du 15/12/2026 (soir) — comptes de tiers, factures FNE à intégrer, accès refusé

Branche `corrections-comptes-tiers-fne-et-acces` (partie de `application-sur-mesure`). Aucune migration. FNE gelée : rien touché.

- **Numéro de tiers modifiable, écritures passées reprises** (propriétaire : « Tout intégrer » crée des tiers avant le
  déversement des contacts). Avant : le n° de tiers était en lecture seule, et changer le compte général d'une fiche ne
  valait que pour l'avenir. Désormais `ReportCompteDeTiersService` : à la modification d'un client ou d'un fournisseur
  (hors fiche venue de Comptaflow et hors « divers » 410000/400000), les écritures du tiers prennent le nouveau
  `compte_tiers`, et leur ligne de tiers le nouveau compte général. Les factures pointent vers la fiche et suivent
  d'elles-mêmes. Ce qui a déjà été envoyé à Comptaflow y reste sous l'ancien numéro : l'écran le dit, avec le nombre.
  `NumerotationTiersTest::test_le_numero_se_corrige_a_la_modification` remplace l'ancien test de lecture seule.
- **Filtres de « Factures FNE à intégrer »** : le nombre de factures, une par numéro FNE (une facture relevée sous deux
  identifiants ne compte plus deux fois), écrit « N factures ».
- **Pastille rouge** au menu (entrée et titre « Ventes ») et **bandeau « Intégrer »** sur les autres pages :
  `IntegrationFacturePortailService::nombreEnAttente()` (requête légère, cache 120 s). La mémoire des sections du menu
  lit le titre seul, pour ne pas changer avec le nombre.
- **« Accès non autorisé » en étant connecté** : la session est commune aux onglets ; « Accéder » / « Se connecter »
  (Switch entreprise) remplace le superadmin dans tous les onglets. `VerifierRole` : une page superadmin demandée
  pendant une assistance referme l'assistance et ouvre la page (`assistance.quitter.lien?retour=`, chemin `/superadmin`
  seulement) ; toute autre page hors de l'espace du compte ramène à son espace avec un message. POST et JSON gardent 403.
- **Tout intégrer à 0** : les achats du portail ne portent pas de point de vente ; avec plusieurs sites, chaque pièce
  part « à compléter à la main ». La barre affiche désormais ce nombre. Choix du propriétaire attendu : point de vente
  pour tout le lot, point de vente des achats par entreprise, ou achats sans point de vente.
- Tests : `CorrectionsDu15DecembreTest` (14). Suite complète : aucun nouvel échec (219 déjà présents sur
  `application-sur-mesure` en local SQLite).

## 16/12/2026 — `application-sur-mesure` ramenée dans `main`

- **Constat** : depuis le 20/11, les lots 150 à 218 et le retour du 15/12 au
  soir ont été faits sur `application-sur-mesure` (environ 105 commits), et
  `main` avait de son côté trois travaux du 10/12 (filtre de point de vente du
  tableau de bord général, articles disparus d'un point de vente, numérotation
  des produits par point de vente).
- **Décision du propriétaire (16/12)** : tout ramener une fois dans `main` ;
  ensuite une branche par groupe de travaux, partie de `main`, fusionnée dans
  `main` et poussée une fois finie.
- **Conflits réglés** (5) :
  - `AdminControleur` : les alertes de stock portent à la fois la quantité du
    site filtré (tableau de bord d'un site) et celle du site où l'alerte se
    déclenche (tableau de bord général).
  - `ProduitApiControleur` : la colonne `reference` reste facultative, la
    quantité de départ entre par un mouvement, et la réponse donne le n° du site.
  - `ProduitControleur` : règle du 14/12 gardée (référencé seulement sur le
    site de création).
  - `PointDeVente` : un nouveau site d'une entreprise à plusieurs sites
    n'hérite pas des articles (règle du 08/12) ; seule une fiche référencée
    reçoit un `numero_produit`.
  - En-tête du journal.
- **Test mis à jour** : `RereferencerProduitsParSiteTest` attendait qu'un
  nouveau site référence tous les articles ; il suit désormais la règle du
  08/12 et du 14/12. La commande `selflow:rereferencer-produits` reste
  disponible, à lancer seulement en constat avant toute réparation, car elle
  va à l'inverse de `selflow:isoler-points-de-vente`.
- **Migration** à lancer sur le serveur :
  `2026_12_10_000001_numero_produit_par_point_de_vente` (gardée : le code
  fonctionne sans elle).
- Suite : 2177 tests, aucun nouvel échec par rapport à
  `corrections-comptes-tiers-fne-et-acces` (les 215 échecs existaient déjà).

## 16/12/2026 — Relevés du portail FNE rangés par paquets (branche `releve-fne-par-paquets`)

- **Constat** (journal du 16/12 à 04:10) : le relevé des ventes de
  L'ARTISAN AUTOMOBILE (2197588Q, 3 680 factures) tombe avec « SQLSTATE[HY000]
  2006 MySQL server has gone away », trace dans `ManagesTransactions.php`.
- **Cause** : tout le fichier était rangé dans une seule transaction, et la
  ligne du relevé recopiait le fichier entier dans `donnees_brutes` (une seule
  requête de plusieurs mégaoctets, au-delà de ce que le MySQL de l'hébergeur
  accepte). La connexion tombée, l'annulation échoue à son tour, d'où la trace.
  Second défaut : la ligne d'erreur gardait l'empreinte du fichier, et le
  passage suivant le disait « déjà importé ». Le relevé n'était plus relu.
- **Correction** (ventes, avoirs, achats — `Concerns\RangeLeReleveParPaquets`) :
  - `donnees_brutes` ne garde que l'enveloppe (login, source, période,
    `nombre_pieces`) ; chaque pièce porte déjà son `contenu_brut` ;
  - pièces rangées par paquets de 200, une transaction courte chacun ; une
    connexion perdue est rouverte et le paquet repris une fois (codes 2006 et
    2013 reconnus même dans un message traduit) ;
  - la ligne du relevé est ouverte « en erreur — Lecture interrompue » et ne
    passe « importé » qu'à la fin ; un relevé interrompu ou tombé avec la
    connexion est relu au passage suivant, sur la même ligne ; un fichier
    illisible reste écarté comme avant ;
  - achats : le rapprochement et les écritures passent avant que le relevé ne
    soit marqué importé, hors de la grande transaction.
- Aucun réglage MySQL demandé à l'hébergeur. Aucune migration. FNE gelée :
  rien touché (`FneService` et consorts).
- Le relevé en erreur du 16/12 (2197588Q_20261216.json) sera relu seul au
  prochain passage, ou tout de suite par `php artisan portail-fne:importer-ventes`.
- Tests : `ReleveFneParPaquetsTest` (6). Suite : 2183 tests, aucun nouvel échec.

## 16/12/2026 — Le travail fait sur le serveur ramené dans `main` (branche `travail-du-serveur-flowhub-et-cga`)

Le `main` du serveur avait avancé seul (commits directs, fusions « keep theirs »).
Il a été poussé tel quel dans `sauvegarde-serveur-2026-12-16`, puis fusionné ici.
Méthode : chaque fichier différent a été classé. Quand la version du serveur est
une ancienne version déjà connue de `main` (21 fichiers : produits par site,
tableau de bord, stock…), `main` est gardé, car il est plus récent. Quand elle
est propre au serveur, elle est reprise telle quelle (`main` n'y avait pas touché
depuis la base commune 9ae9fd1) :

- **FlowHub** : `RapportsHubService`, `HubRapportsController`, route
  `GET /api/rapports/{cle}`, `DashboardApiController` du serveur. Le jeton
  `HUB_TOKEN` n'a plus de valeur de repli : au moins 32 caractères, sinon l'API
  du Hub répond 503 (`VerifierJetonHub`). `SELLFLOW_HUB_TOKEN` du Hub doit être
  identique.
- **CGA Connect** : `CgaController`, `LoginController`, `BoutonRetourCga`,
  composant `retour_cga`, routes `/cga_connect/{id}` (signée) et
  `/api/cga_connect/link/{id}`, `CGA_CONNECT_URL`, message d'erreur sur la page
  de connexion. **Attention :** `/api/cga_connect/link/{id}` est hors du groupe
  `hub.token` : sans protection, n'importe qui obtient un lien de connexion pour
  n'importe quel compte. Repris tel quel ; à protéger avec l'accord du
  propriétaire (CGA doit alors envoyer un jeton).
- `Operation::prochainNumeroSaisie` (lecture `$dernier` inutilisée, sans effet),
  `LiaisonComptaflowService` (mise en forme), migration gardée
  `2026_11_11_000004_create_categorie_point_de_vente_table` (sans effet si la
  table existe, déjà jouée sur le serveur), bloc cPanel de `public/.htaccess`
  (journal PHP), tests `CgaConnectTest` et `TableauDeBordApiHubTest`.

Écartés volontairement : `comptes-selflow.json` (export des comptes avec les
mots de passe chiffrés, à ne jamais versionner), `error_log`,
`DashboardApiController.php.old`. Gardés de `main` : relevés par paquets, report
du compte de tiers, compteur des factures à intégrer, accès en assistance,
règles des articles par site du 14/12.

## 16/12/2026 — « Factures FNE à intégrer » : le titre de chaque groupe compte toutes les pages (branche `compteur-factures-fne-a-integrer`)

Le titre « Factures d’achat reçues (25) » restait figé : il comptait les pièces
de la page (25 au plus), pas le total. Il affiche désormais le total du groupe,
et « · 25 sur cette page » quand il y a plusieurs pages. Test ajouté dans
`CorrectionsDu15DecembreTest`.

Ventes de 2197588Q (L'ARTISAN AUTOMOBILE) vues en achats : rien dans le code ne
change la liste (`issued` / `received`) d'une pièce, hormis l'import qui l'a
déposée (`achats.js` n'interroge que `listing=received`). Diagnostic demandé au
propriétaire sur la base du serveur avant toute correction.

## 16/12/2026 — Onglet actif de « Factures FNE à intégrer » et montants absents des relevés (branche `onglet-actif-et-timbre-des-avoirs`)

- Diagnostic de 2197588Q sur le serveur : aucun mauvais classement. 3 556 ventes
  (`issued`, relevé #4734) et 3 005 vrais achats (`received`, émetteurs CFAO,
  Tractafric, Dynastie Ivoire…). Les ventes n'étaient pas encore relues.
- Onglet noir figé sur « Avoirs reçus » : dans `IntegrationPortailFneControleur::index`,
  la boucle `foreach ($courts as $nature => …)` écrasait le filtre `$nature`
  passé à la vue. Variable renommée `$cleNature`.
- Relevé #4737 (avoirs) en erreur « Column 'timbre_fiscal' cannot be null » :
  un montant à `null` dans le fichier vaut désormais 0, comme la colonne
  (avoirs et ventes ; les achats le faisaient déjà). Une erreur de ce genre
  n'étant pas passagère, le fichier n'est relu qu'après suppression de sa ligne
  d'erreur dans `portail_fne_imports`.

## 16/12/2026 — « Tout intégrer » rapide, sans « à la main » inexpliqué (branche `integration-rapide-site-unique`)

L'ARTISAN AUTOMOBILE (entreprise 96, un seul site, 6 556 pièces) : « 2 intégrée(s) · 3 à compléter à la main » après dix minutes.

- **Lenteur.** Chaque lot relisait toutes les pièces en attente avec leurs lignes, faisait deux requêtes par pièce reçue (BAPA) et relançait le rapprochement. Chaque article et chaque client relisait tout le catalogue ou toute la liste. Et surtout, chaque achat créé déclenchait `RapprochementAutomatiqueService::pourEntreprise` : les 3 005 pièces reçues relues avec leurs lignes, à chaque achat. Désormais : liste légère (`enAttente`, colonnes de tri), pièces complètes pour le seul lot (`completes()`), rapprochement une fois à la demande, catalogue, clients et NCC connus gardés en mémoire le temps d'un lot, et l'achat né d'une pièce du portail ne relance plus le rapprochement (`Achat::sansRapprochementAutomatique`).
- **« À la main » sans raison.** Le processus du serveur, le clic (lot de 5) et la page qui suit (lot de 10) traitaient les mêmes pièces en même temps : la seconde trouvait la pièce « déjà dans Selflow ». Un verrou par entreprise ne laisse tourner qu'un lot à la fois. Une pièce déjà dans Selflow (`PieceDejaDansSelflow`) est rapprochée, comptée « déjà dans Selflow », et non laissée à la main ; le rapprochement couvre aussi les pièces reçues (l'ancienne requête ne prenait que les émises). Chaque pièce laissée à la main garde sa raison, affichée sous la barre et écrite dans `laravel.log`.
- **Un achat, une pièce.** Le rapprochement automatique rattachait à un achat toutes les factures du même fournisseur et du même jour, quel que soit le montant : neuf sur dix disparaissaient de l'intégration. Un achat déjà rattaché n'est plus proposé, et le montant égal passe en premier.
- Point de vente : un seul site est posé d'office, ventes comme achats (déjà le cas ; un achat garde aussi le site déjà posé sur sa pièce).
- Tests : `IntegrationRapideSiteUniqueTest` (6). Suite complète : 2 201 tests, 215 échecs, tous antérieurs.

## 16/12/2026 — Pastille rouge ronde et pop-up dans le coin (branche `badge-rouge-et-pop-up-qui-cache`)

- La pastille « factures FNE à intégrer » à côté de « Ventes » était étirée en longue barre rouge : la règle des titres de section (`.js-nav .nav-section span { flex: 1 }`) s'appliquait aussi à elle. Elle redevient un petit rond rouge avec le chiffre.
- Le pop-up (toast) était au milieu de l'écran (commit 2a7dae26) : son fond blanc cachait la pièce en cours, et une erreur y restait jusqu'à ce qu'on la ferme. Il passe en haut à droite, sous la barre du haut, plus petit (400 px).
- Test : `test_pastille_ronde_et_pop_up_dans_le_coin`. Suite complète : 2 202 tests, 215 échecs, tous antérieurs.

## 16/12/2026 — Avoirs sans facture d'origine dans Selflow (branche `avoirs-sans-facture-d-origine`)

L'ARTISAN AUTOMOBILE : après « Tout intégrer », 5 pièces restaient « à compléter à la main ». Toutes étaient des avoirs (émis et reçus) sur des factures de 2025, d'avant Selflow : « intégrez-la d'abord », sans moyen de le faire. Le propriétaire : avec un seul point de vente, « il n'y a rien à réfléchir ».

- Si la facture d'origine attend dans le relevé du portail, elle est intégrée d'abord, et l'avoir s'y rattache.
- Sinon, l'avoir s'intègre seul (`parent_id` vide), au point de vente de la pièce (le site unique, ou celui que donne le portail), contre le compte du client ou du fournisseur. La raison de l'avoir et la note de rapprochement gardent le numéro de la facture d'origine. La comptabilité d'un avoir ne passe que par le tiers et les comptes des lignes : rien ne dépend de la facture d'origine.
- Une pièce intégrée comme facture d'origine en cours de lot est comptée « déjà dans Selflow », plus « à la main ».
- Le test `test_un_avoir_sans_sa_facture_dans_selflow_attend` devient `..._s_integre_seul`. Nouveaux tests dans `IntegrationRapideSiteUniqueTest`. Suite complète : 2 205 tests, 215 échecs, tous antérieurs.
- La ventilation des achats entre plusieurs points de vente reste en réflexion chez le propriétaire : rien n'y a été touché.

## 16/12/2026 — La facture d'origine d'un avoir, cherchée dans la FNE (branche `facture-d-origine-depuis-la-fne`)

Le propriétaire : « l'avoir vient sur une facture d'origine. Donc on recherche sa facture d'abord… tout vient de la FNE. » Le correctif précédent ne cherchait que dans Selflow et dans le relevé déjà importé, qui ne remonte que l'année en cours : une facture de 2025 n'était jamais trouvée, et l'avoir s'intégrait seul.

- L'ordre est désormais : Selflow, puis le relevé, puis **le portail FNE**. Le robot (`SCRAPER-PORTAIL-FNE/origines.js`) va chercher les seuls numéros manquants, depuis le 1er janvier 2025 (`PORTAIL_FNE_ORIGINES_DEPUIS`), et les dépose dans `portail-fne/origines/`. Il s'arrête dès qu'il les a tous. Il passe par la file du robot (type `origines`), jamais au passage programmé.
- Pendant la recherche, l'avoir **attend** (`OrigineDemandeeAuPortail`) : il n'est ni intégré, ni « à la main ». La barre de progression le dit. Quand la réponse arrive (`portail-fne:importer-origines`, lancé par la veille du robot), les factures trouvées entrent dans le relevé et l'intégration repart seule : la facture d'origine passe d'abord, l'avoir s'y rattache.
- L'avoir seul reste le **dernier recours** : le portail a répondu sans la facture (note « introuvable sur le portail FNE »), le robot est éteint ou l'accès retiré, ou trois recherches dans la journée sont restées sans réponse (note « antérieure à Selflow »).
- Une facture d'origine présente dans le relevé mais qui demande un choix (point de vente, sur plusieurs sites) n'est plus contournée : l'avoir attend « à la main » avec « Intégrez d'abord la facture d'origine … ».
- La facture d'origine de 2025 entre dans Selflow à sa date, comme toute facture du relevé.
- Tests : `FactureDOrigineDepuisLaFneTest` (5). Suite complète : 2 210 tests, 215 échecs, tous antérieurs.

## 16/12/2026 — Facture d'origine d'une année antérieure : rattachement seul (branche `origines-2025-en-reference-seule`)

Le propriétaire : « lorsqu'on récupère les factures, c'est d'abord les factures de l'année en cours… on peut faire une exception pour les avoirs qui sont sur des factures préexistantes d'une année extérieure… il ne faudrait pas que ça crée un décalage ou un gonflement… c'est juste un rattachement qu'on fait. » La version précédente (350b39e6) rangeait la facture de 2025 dans le relevé, d'où elle devenait une vente ou un achat de 2025 avec ses écritures : l'inverse.

- Le relevé reste limité à l'année en cours. Le robot `origines.js` ne cherche que sur les années antérieures (du 1er janvier 2025 à la fin de l'année précédente).
- La facture d'origine rapportée va dans `portail_fne_factures_origines` (migration `2026_12_16_000001`), **pour la référence seule** : ni vente, ni achat, ni pièce du relevé, aucune écriture. Rien d'autre ne lit cette table : aucun total, chiffre d'affaires, TVA ou tableau de bord ne la compte.
- L'avoir s'intègre en son année, avec ses écritures normales. Sa raison nomme la facture d'origine et sa date : « sur la facture X (facture du JJ/MM/2025 retrouvée sur le portail FNE, gardée en référence seule, hors comptabilité) ».
- `php artisan portail-fne:origines-version-precedente` dit ce que la version précédente a fait entrer au relevé ; avec `--defaire`, il range en référence seule les pièces restées sans vente, sans achat et sans écriture. Une pièce déjà devenue vente ou achat est seulement listée.
- Tests : `FactureDOrigineDepuisLaFneTest` (7). Suite complète : 2 212 tests, 215 échecs, tous antérieurs.

## 17/12/2026 — Articles en inventaire mais absents du catalogue (branche `produits-absents-du-catalogue`)

LA GLOIRE DISTRIBUTION 2 (enregistrée « GLOIRE DISTRIBUSTION SARL 2 », entreprise 28), sites MBATTO et EDEN 1 : des articles figurent dans les entrées et l'inventaire, mais pas au catalogue.

- **Cause trouvée dans le code** : le catalogue montre `actifs()->visiblesAuSite()`, l'inventaire, le stock et l'écran d'entrée `visiblesEnStock()->visiblesAuSite()`, qui garde un article **archivé** tant qu'il porte une quantité. Or le catalogue ne montrait aucun archivé : `$produits_archives` était calculé et jamais affiché, et l'icône d'archive, sans confirmation, fait disparaître l'article d'un clic sans moyen de le retrouver hors du superadmin. Pour un article actif, référencé au site, inventaire et catalogue disent la même chose : d'autres causes (fiche non référencée, statut vide, mouvements sans fiche, article d'une autre entreprise) ne se voient qu'en base, d'où la commande.
- **Catalogue** : section « Articles archivés » sous la liste (ceux du site, avec leur stock, « Encore en stock », et « Remettre au catalogue »). La recherche trouve aussi le N° de l'article sur le site (celui que l'inventaire affiche).
- **Inventaire et entrée** : un archivé porte la mention « Archivé » / « (archivé, hors catalogue) ».
- **Commande** `selflow:produits-hors-catalogue {entreprise} --site=… [--appliquer]` : rejoue la requête du catalogue, liste ce que le site porte (quantité ou mouvements) et que le catalogue ne rend pas, avec la cause ; relève les références vides ou en double et les N° de site manquants ou en double. Simulation par défaut. `--appliquer` (une transaction) : archivé encore en stock remis actif, statut inconnu remis actif, fiche référencée et numérotée, fiche créée d'après le dernier mouvement (quantité et CUMP repris tels quels), nouvelle référence pour un doublon (le plus ancien garde la sienne), N° suivant du site. Un archivé sans stock reste rangé ; un article d'une autre entreprise ou supprimé est seulement signalé. Quantités et prix jamais modifiés ni arrondis.
- Tests : `ProduitsHorsCatalogueTest` (4).

### 17/12/2026 (suite) — Point de vente introuvable (branche `produits-hors-catalogue-sites-introuvables`)
- Sur le serveur, l'entreprise 28 n'a que ABENGOUROU (42) et MBATTO (53) : « EDEN 1 » n'y est pas.
- `selflow:produits-hors-catalogue` ne s'arrête plus sur un point de vente introuvable : elle le signale, montre dans quelle(s) autre(s) entreprise(s) ce nom existe (sans rien y traiter) et continue avec les points de vente trouvés. Elle échoue seulement si aucun n'est trouvé.

### 17/12/2026 (suite) — Retrouver un point de vente renommé (branche `chercher-point-de-vente`)
- Le client parle d'« EDEN 1 », que l'entreprise 28 n'a plus sous ce nom (renommé selon l'utilisateur).
- Nouvelle commande en lecture seule `selflow:chercher-point-de-vente "EDEN 1" --entreprise=28` : cherche le nom dans le nom, la ville, la commune et le responsable de tous les points de vente, dans le journal d'audit (ancien et nouveau nom), et liste les points de vente de l'entreprise avec leur activité (fiches de stock, mouvements, dernier mouvement).

## 17/12/2026 — Inscription par Google : nom demandé d'abord, courriels mis en forme

- **Branche `correction-inscription-google-nom-provisoire`** (fusionnée) : chaque compte Google naissait sous « [PENDING_ONBOARDING] » ; depuis l'index unique `entreprises_nom_normalise_unique` (18/11), le deuxième compte en attente échouait (« Duplicate entry '[pending_onboarding]' »). Le nom provisoire n'a plus de `nom_normalise` (NULL) ; fenêtre d'accueil et paramètres refusent un nom déjà pris par un message au lieu d'une erreur SQL ; l'écran d'erreur Google ne montre plus le SQL.
- **Branche `inscription-google-nom-et-courriels`** (propriétaire, 17/12) : au retour de Google, rien n'est créé ; l'identité est gardée en session (30 min). Étape 1 `inscription/google/entreprise` : nom de l'entreprise et acceptation des conditions. Étape 2 `inscription/google/pack` : pack et durée, comme l'inscription classique. Ensuite seulement : création (en attente, `abonnement_demande` posé), message « La demande d'inscription de « X » est prise en compte et en cours de validation », courriel « Votre inscription à Selflow est prise en compte » (`InscriptionRecue`, avec le nom saisi et le pack demandé), alerte au superadministrateur avec le vrai nom. Le formulaire classique envoie aussi `InscriptionRecue`, et non plus l'annonce d'ouverture (celle-ci part à la validation ; `CourrielsDeCompteTest` corrigé en ce sens).
- Alertes superadministrateur : `Mail::raw` remplacé par `AlerteSuperadminCourriel` (gabarit Selflow, « Libellé : valeur » en tableau, bouton « Voir les inscriptions à valider »).
- `CompteSelflowOuvert` : ne montre jamais le nom provisoire ; rappelle « Se connecter avec Google » pour les comptes Google.
- Pas de migration. Le nom d'expéditeur « Sellflow » vient du `.env` du serveur (`MAIL_FROM_NAME`).
- Tests : `InscriptionGoogleNomProvisoireTest`, `AlerteSuperadminTest` mis à jour.

## 17/12/2026 — Nouveau dessin des courriels Selflow

- **Branche `design-courriels-selflow`** (propriétaire, 17/12) : gabarit `emails.compte.gabarit` redessiné, sur le modèle des nouveaux courriels ComptaFlow : logo et « SELFLOW » en tête, carte blanche à liseré bleu, pastille d'état facultative (`@section('badge')`, partiel `emails.compte.badge`), encadré récapitulatif (`emails.compte.recap`), étapes numérotées (`emails.compte.etapes`), bouton bleu.
- Repris avec ces éléments : inscription prise en compte (« En cours de validation »), alerte superadmin (« À valider » pour une inscription, « Alerte Selflow » sinon), accès ouvert (« Accès ouvert », étapes de connexion), réinitialisation (« Sécurité du compte »). Stickers et B2B gardent leur corps dans le nouveau gabarit.
- Le logo vient de `asset('images/selflow/logo-bleu.png')` : il s'affiche si `APP_URL` du serveur est juste.
- Pas de migration. Test d'inscription Google rendu insensible à la casse du statut.

## 18/12/2026 — Courriel d'ouverture : deux chemins, lien pour définir son mot de passe

- Retour du propriétaire (simulation de création d'entreprise) : le courriel « Votre accès à Selflow est ouvert » arrivait dans l'ancien dessin (branche `design-courriels-selflow` pas encore fusionnée) et son texte n'était pas professionnel (« celui que vous a remis la personne qui a créé votre compte », nom répété).
- Inscription validée : « Votre espace Selflow est ouvert », mot de passe « celui choisi lors de votre inscription » (ou connexion Google si `avatar_path` vient de Google), bouton « Accéder à mon espace ».
- Compte ouvert par un tiers (superadministrateur, responsable) : « Votre accès à Selflow est prêt », bouton « Définir mon mot de passe ». Nouveau `DefinitionMotDePasseControleur` : lien signé relatif (`compte.mot-de-passe.definir`), valable 7 jours, à usage unique (empreinte du mot de passe en place dans le lien) ; il enregistre le mot de passe et lève `doit_changer_password`. Page : la vue de réinitialisation, titres paramétrés. Aucune migration.
- Le nom de l'entreprise ne figure qu'une fois, dans le récapitulatif.
- Tests : `DefinitionMotDePasseTest`.

## 22/12/2026 — Le point de vente des factures d'achat FNE (branche `achats-fne-au-bon-point-de-vente`)

Règle du propriétaire (22/12/2026), qui remplace le choix à la main dès qu'il y avait plusieurs sites :

1. un seul point de vente : la facture y va ;
2. plusieurs : le point de livraison écrit sur la facture, s'il concorde avec un point de vente ;
3. aucune indication, ou un doute : le point de vente siège.

- **Où se lit le point de livraison.** Le référentiel DGI n'a pas de champ pour cela, et le relevé ne rapporte pas le PDF des pièces reçues. `clientPointOfSale` et `clientEstablishment` décrivent l'émetteur (constat du 07/09) : jamais lus. `SiteDUneFactureRecueService` lit les textes libres du fournisseur (message commercial, description, pied de page) et les lignes d'articles, et tout champ que le portail nommerait lui-même « livraison » ou « delivery ». Un lieu ne compte que s'il est annoncé comme une livraison (« Point de livraison : … », « Livré à … ») : l'adresse du fournisseur en pied de page ne passe pas pour la nôtre.
- **La comparaison** ignore accents, casse, ponctuation, « PDV », « Dépôt », quelques abréviations (Yop, Treich…) et une lettre d'écart sur un mot long ; elle regarde le nom, puis la commune, puis la ville seule. Deux sites possibles, ou « Marcory 3 » quand on a « Marcory 2 » : doute, donc siège.
- **Le siège** est le point de vente dont le nom porte « siège » (« Siège », « FACTURATION SIEGE ») : Selflow n'a pas d'autre marque. Sans siège reconnu, la pièce reste à choisir à la main et l'écran dit pourquoi.
- **Passent avant la règle** : le choix fait à l'écran, le site déjà posé sur la pièce et, pour un avoir, le site de sa facture d'origine.
- **La raison** s'affiche sous le point de vente dans « Factures FNE à intégrer » et reste dans la note de la pièce intégrée.
- **Achats déjà intégrés : non touchés.** `php artisan portail-fne:sites-des-achats [entreprise]` (lecture seule) dit où iraient les pièces en attente, combien d'achats intégrés la règle mettrait ailleurs, et montre ce que les fournisseurs écrivent dans leurs textes libres.
- Aucune migration. FNE gelée : `FneService` et consorts non touchés.
- Tests : `PointDeVenteDesAchatsFneTest` (16). Suite complète passée sur GitHub par un contrôle temporaire, retiré ensuite : 2 389 tests, 207 échecs, exactement les mêmes que sur `main` (f0e9384f, 2 373 tests) ; aucun nouvel échec.

### 22/12/2026 (suite) — L'utilisateur choisit quand la facture ne dit rien (branche `achats-fne-choix-du-point-de-vente`)

- **Le siège n'est plus imposé.** Le propriétaire, après le premier constat : « pour les factures qui n'ont pas de livraison, nous ne savons pas le point précis… affectés manuellement, c'est mieux ainsi ». Une facture sans point de livraison reconnu attend un choix ; le siège, s'il existe, est seulement proposé.
- **Fenêtre à l'intégration** (`portail-fne/choix-des-sites.blade.php`) : « Tout intégrer » et « Intégrer les reconnus par NCC » l'ouvrent s'il reste un point de vente à choisir. Toutes les factures concernées y sont, et non celles de la page, rangées par lieu lu sur la facture, sinon par fournisseur ; cases à cocher par facture, par groupe ou en entier, recherche, affectation par lot. Le choix se range sur la pièce (`portail_fne_factures_recues.point_de_vente_id`), puis l'intégration part. Ce qui n'est pas choisi reste en attente. Un avoir suit sa facture d'origine et n'est demandé que si elle est inconnue.
- **Rangs** : « 7è », « 7e », « 7ème », « 7 eme » sont le même mot. NEYD (entreprise 62) : « SS ANGRE 7EME TRANCHE 2 » va à « 7è TRANCHE 2 ». « SS LA ANGRE 7 eme » peut être la tranche 1 ou 2, et aucune station ne s'appelle « 8ème » : à l'utilisateur. Un numéro que le site ne porte pas écarte aussi la correspondance par la seule commune.
- « Paiement à la livraison soit en espèces… » n'est plus lu comme un lieu. Entre « Siège » et « FACTURATION SIEGE », le nom exact « Siège » l'emporte.
- **Constat, non corrigé ici :** une facture reçue passe en écriture **dès le relevé** (règle du 06/10/2026, `EcritureFactureRecueService`) et part à Comptaflow. À l'intégration, cette écriture est contre-passée **à la date du jour**, alors que l'achat est écrit à la date de la facture : une facture de novembre intégrée en décembre compte deux fois en novembre et se retranche en décembre. Décision du propriétaire attendue.
- Aucune migration. FNE gelée : rien touché. Tests : `PointDeVenteDesAchatsFneTest`. Suite complète sur GitHub (contrôle temporaire, retiré) : 2 392 tests, 206 échecs, les mêmes que sur `main` (9b634b0a) ; aucun nouvel échec.

### 22/12/2026 (suite) — Intégrer par section ; « avoirs clients » et « avoirs fournisseurs » (branche `integrer-par-section-et-avoirs-client-fournisseur`)

- **Libellés** (propriétaire : « avoir émis, avoir reçu, c'est compliqué… avoir client, avoir fournisseur ») : « Avoirs émis » devient « Avoirs clients », « Avoirs reçus » devient « Avoirs fournisseurs », dans les onglets, titres, groupes, boutons, mentions et libellés d'écriture à venir. Sur le portail, `issued` = avoir client et `received` = avoir fournisseur, vérifié dans chaque écran. Les valeurs en base (`avoir_vente`, `avoir_achat`, `issued`, `received`) et ce qui part à la DGI ne changent pas ; les textes déjà enregistrés non plus.
- **Un bouton Intégrer par section** (factures de vente, avoirs clients, factures d'achat, avoirs fournisseurs), dans le titre de la section et dans le volet de droite ; « Tout intégrer » garde son rôle. La fenêtre du point de vente ne demande que les pièces de la section.
- **Une section ne déborde pas** : un avoir dont la facture attend encore dans l'autre section n'emmène plus sa facture avec lui, il reste à la main avec « elle attend dans la section « Factures d'achat » ». « Tout intégrer » continue de passer la facture d'abord. Une seule intégration à la fois : les boutons attendent la fin.
- Aucune migration. FNE gelée : rien touché. Tests : `PointDeVenteDesAchatsFneTest`, `CorrectionsDu15DecembreTest`. Suite complète sur GitHub (contrôle temporaire, retiré), `main` reprise dans la branche : 2 407 tests, 206 échecs, les mêmes que sur `main` (a8d51f5e, 2 405 tests) ; aucun nouvel échec. Pas encore vu sur un serveur.

## 22/12/2026 — Le courriel des nouvelles factures FNE (branche `mail-des-factures-fne-recues`)

Demande du propriétaire (22/12/2026) : les administrateurs reçoivent un mail quand des factures FNE sont récupérées, avec leur nombre, aux heures de la récupération ; rien de nouveau, pas de mail ; pas de mail pour les anciennes factures. Avant ce lot, seule la notification dans l'application existait (`PortailFneNotificationService`, inchangée).

- **Un courriel par entreprise et par passage** du robot (`PORTAIL_FNE_PASSAGES`, 01:00, 13:00 et 20:00 par défaut), dès que ses relevés sont finis et rangés ; au bout de quatre heures, on n'attend plus un robot en panne. Ce qui arrive entre deux passages (« Actualiser ») attend le passage suivant.
- **Contenu** : le nombre de factures d'achat, de vente, d'avoirs reçus et émis. Ni montant, ni fournisseur, ni numéro. Nouveau dessin des courriels.
- **Ce qui ne compte pas** : une facture datée d'avant le premier relevé de factures de l'entreprise (le moment où sa FNE a été branchée sur Selflow, plutôt que la création de l'entreprise, qui peut la précéder de plusieurs mois) ; les ventes établies dans Selflow ; nos propres bordereaux d'achat ; les pièces mises de côté.
- **Destinataires** : les administrateurs actifs de l'entreprise (rôle `admin`) et ceux qu'un groupe d'entreprises autorise à y entrer, un courriel par entreprise. Ni administrateur secondaire, ni responsable de point de vente, ni caissier, ni superadministrateur.
- **Jamais deux fois** : `portail_fne_annonces` (entreprise et passage, clé unique) et `courriel_annonce_le` sur chaque pièce, écrits avant l'envoi. Aucun courriel parti : les pièces sont annoncées au passage suivant. L'annonce est une tâche à part : un envoi raté ne touche pas la récupération.
- **Éteint par défaut** : `PORTAIL_FNE_COURRIELS=true` dans le `.env` de la production l'allume. Même allumé, rien ne part si `APP_URL` est celle d'une copie de test (`selflow-dev…`). Éteint, les passages sont marqués sans envoi : allumer plus tard n'annonce pas le retard.
- **Migration** `2026_12_22_000001_annonces_des_factures_fne_par_courriel` : elle marque aussi tout ce qui est déjà en base comme annoncé. Sans elle, la tâche ne fait rien.
- Commande `portail-fne:annoncer` : `--constat` (qui recevrait quoi, lecture seule), `--essai=adresse` (un exemple, à cette seule adresse).
- Le passage dépend du planificateur (`schedule:run` dans la crontab, lot 218) : sans lui, ni passage ni courriel.
- FNE gelée : `FneService` et consorts non touchés.
- Tests : `AnnonceFacturesFneTest` (13), sans envoi réel. Suite complète passée sur GitHub par un contrôle temporaire, retiré ensuite : 2 405 tests, 206 échecs, exactement les mêmes que sur `main` (4d1f498d, 2 392 tests) ; aucun nouvel échec.

## 22/12/2026 — Filtrer toutes les pages, changer de page sans recharger (branche `tableaux-filtres-et-pages-sans-rechargement`)

Retour du propriétaire : « quand on filtre, ça filtre seulement que sur la page présente, même au niveau du super admin » ; « quand je bouge d'un tableau de 1, 2, 3, ça recharge la page […] c'est très lent. Trouve une autre méthode. »

- **Constat.** Les filtres étaient presque tous faits par le serveur, mais ils se perdaient en chemin : la page 2 oubliait le filtre (fiches de production, immobilisations, plan comptable, opérations globales, administrateurs…), la recherche des clients et des fournisseurs laissait la liste ComptaFlow entière, les totaux des ventes et des achats ignoraient la recherche et le statut, le total du registre FNE ne portait que sur la page affichée.
- **Une seule méthode, sans dépendance** : `partials/tableaux-sans-rechargement.blade.php`, chargée par le gabarit. Ce qui change est dans une zone `data-tableau="nom"` ; le script redemande la même adresse avec l'en-tête `X-Selflow-Tableau` (`EntetesDesTableaux`), le gabarit ne rend alors que le contenu, et seules les zones sont remplacées. Mêmes contrôleurs, mêmes droits, mêmes requêtes. L'adresse garde le filtre et la page (Retour, actualisation, lien partagé). Au moindre doute (session expirée, erreur, zone absente), la page s'ouvre normalement ; sans JavaScript, tout marche comme avant.
- **Pour un nouvel écran** : `->withQueryString()` et un dernier tri par `id` dans le contrôleur, une zone toujours présente (même vide) dans la vue, `data-tableau-lien` sur un onglet ou un « Effacer », l'événement `selflow:tableau` pour rebrancher un écouteur posé sur chaque ligne. Pas de `onchange="this.form.submit()"` : `submit()` ne passe pas par l'événement que le script écoute.
- **Ordre stable** : des lignes nées à la même seconde (imports, « Tout intégrer ») pouvaient se répéter ou manquer d'une page à l'autre ; chaque liste se départage par `id`.
- **Lenteur** : la liste des ventes chargeait toutes les factures du portail de l'année pour en afficher le nombre ; les achats DGI et avoirs fournisseurs s'affichaient tous à la fois, chaque ligne cherchant son achat ; le registre FNE chargeait toutes les pièces reçues pour en montrer vingt. Vingt lignes à la fois désormais.
- **Totaux** : ceux des ventes et des achats suivent tous les filtres ; celui du registre FNE porte sur tout le résultat ; stock : catégorie et recherche se combinent, la valeur suit ce qui est affiché. Montants non arrondis sur les écrans repris (`@montant`).
- **Cloisonnement** : le journal de trésorerie prenait le point de vente dans l'adresse sans vérifier qu'il appartient à l'entreprise ; c'est refusé, et un membre affecté reste sur son site.
- **Export superadmin** des entreprises : suit aussi le filtre « point de vente ».
- **Rechargent encore, volontairement** : lettrage, inventaire physique, entrée de stock et règlement des passages (le filtre y change toute la saisie) ; onglets d'étape des ventes et des achats (l'écran entier change).
- Aucune migration. FNE gelée : `FneService` et consorts non touchés. Tests : `TableauxSansRechargementTest` (12 tests, 57 écrans ou onglets, avec et sans filtre). Suite complète sur GitHub (contrôle temporaire, retiré) : 2 419 tests, 206 échecs, les mêmes que sur `main` (902336bf, 2 407 tests) ; aucun nouvel échec. Le script a été essayé dans une page simulée (12 cas : Retour, saisie, panne, hors connexion), pas dans un vrai navigateur.
