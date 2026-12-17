@extends('admin::gabarits.application')
@section('titre', 'Paramètres de l\'entreprise')
@section('topbar_titre', 'Mon entreprise · Paramètres')

{{-- La grille vivait en style écrit dans la balise, ce qui interdisait toute
     règle de largeur : un style de balise l'emporte sur la feuille, même sous
     media query. Sur un portable, les deux colonnes restaient donc côte à côte
     et les champs devenaient illisibles. --}}
@section('styles')
    <style>
        /* Champs repris de l'espace FNE : visibles, non modifiables. */
        [data-champ-portail][readonly] { background:#f1f5f9; color:#64748b; cursor:not-allowed; }
        .grille-parametres {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            align-items: start;
        }

        .colonne-parametres {
            display: flex;
            flex-direction: column;
            gap: 20px;
            min-width: 0;
        }

        .pleine-largeur {
            grid-column: 1 / -1;
        }

        .conformite-corps {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 22px;
            align-items: start;
        }

        .conformite-etapes {
            list-style: none;
            padding: 0;
            margin: 0;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px 22px;
        }

        @media (max-width: 1280px) {
            .conformite-corps { grid-template-columns: 1fr; }
        }

        @media (max-width: 1024px) {
            .grille-parametres { grid-template-columns: 1fr; }
            .conformite-etapes { grid-template-columns: 1fr; }
        }
    </style>
@endsection


@section('contenu')
    <div class="page-header">
        <div>
            <h1><i class="fas fa-building"></i> Paramètres de l'entreprise</h1>
            <p>Informations légales, fiscales et logos qui apparaissent sur vos factures</p>
        </div>
    </div>

    {{-- La page porte treize cartes sur deux colonnes et trois écrans de
         haut : on y cherchait un réglage en faisant défiler.

         Les raccourcis étaient une seule rangée de onze pastilles, toutes
         pareilles — « Identité », « Identité fiscale », « Liaison Comptaflow »,
         « DGI & local »… —, et rien ne disait laquelle regardait quoi. Une
         liste de onze choses indifférenciées ne se lit pas : elle se parcourt,
         ce qui est exactement ce qu'elle devait éviter.

         Elles sont donc rangées par sujet. Et deux cartes ajoutées depuis n'y
         figuraient pas du tout — les libellés d'écriture et les pièces
         refusées : les raccourcis ne menaient pas à tout ce que la page
         portait. --}}
    @php
        // Selflow est vente, achat, facturation, stock. La comptabilité
        // intervient pour ceux qui la veulent — et ceux-là ont Comptaflow.
        // Tant qu'elle n'est pas demandée, ses raccourcis n'ont rien à
        // désigner : les laisser mènerait à des cartes absentes.
        $comptabiliteOuverte = (bool) $entreprise?->comptabiliteOuverte();

        $familles = [
            'FNE DGI' => [
                'dgi'        => ['DGI & local', 'fa-map-marker-alt'],
                'compte-fne' => ['Compte FNE', 'fa-id-card-clip'],
                'statut-fne' => ['Statut FNE', 'fa-key'],
                'options'    => ['Options fiscales', 'fa-check-square'],
                'conformite' => ['Conformité FNE', 'fa-clipboard-check'],
                'rejets'     => ['Pièces refusées', 'fa-triangle-exclamation'],
            ],
            "L'entreprise" => [
                'facturation' => ['Facturation', 'fa-file-invoice-dollar'],
                'identite'   => ['Identité', 'fa-info-circle'],
                'fiscal'     => ['Identité fiscale', 'fa-file-invoice'],
                'exercices'  => ['Exercices comptables', 'fa-calendar-alt'],
            ],
            // La liaison Comptaflow et la numérotation des tiers restent quoi
            // qu'il arrive : c'est par elles que les écritures partent chez
            // Comptaflow, et elles servent précisément **quand** la
            // comptabilité locale est masquée. Les libellés d'écriture, eux,
            // ne règlent plus rien : ils partent avec les écrans.
            'Comptabilité' => array_merge(
                [
                    'comptabilite' => ['Activer la comptabilité', 'fa-toggle-on'],
                    'stock-comptabilite' => ['Écritures de stock', 'fa-boxes-stacked'],
                    'comptaflow'   => ['Liaison Comptaflow', 'fa-link'],
                ],
                // Comptabilité fermée, la numérotation ne se règle pas : le
                // système prend le numéro par défaut (préfixe + compteur).
                $comptabiliteOuverte ? [
                    'tiers'    => ['Numérotation des tiers', 'fa-hashtag'],
                    'libelles' => ["Libellés d'écriture", 'fa-pen-nib'],
                ] : []
            ),
            'Documents' => [
                'reglages-vente' => ['Ventes', 'fa-cash-register'],
                'impression' => ['Impression', 'fa-print'],
            ],
        ];
    @endphp
    {{-- 23/11/2026 : une seule barre, collée sous l'en-tête, qui défile de
         côté sur petit écran. Les quatre blocs empilés prenaient un demi-écran. --}}
    <style>
        .param-barre { position:sticky; top:var(--topbar-h, 64px); z-index:20; display:flex; align-items:center; gap:4px; overflow-x:auto; scrollbar-width:thin;
            margin:0 0 18px; padding:8px 10px; background:var(--surface); border:1px solid var(--border); border-radius:12px; box-shadow:0 6px 16px -14px rgba(15,23,42,.4); }
        .param-barre .famille { font-size:10px; font-weight:800; color:var(--text-3); text-transform:uppercase; letter-spacing:.5px; white-space:nowrap; padding:0 4px 0 8px; }
        .param-barre .famille:not(:first-child) { border-left:1px solid var(--border); margin-left:4px; padding-left:12px; }
        .param-barre a { display:inline-flex; align-items:center; gap:5px; padding:5px 9px; border-radius:8px; color:var(--text-2); font-size:12px; font-weight:600; text-decoration:none; white-space:nowrap; }
        .param-barre a:hover { background:var(--bg3); color:var(--primary); }
        .param-barre a i { color:var(--primary); font-size:10.5px; }
    </style>
    <nav aria-label="Sections des paramètres" class="param-barre">
        @foreach($familles as $famille => $ancres)
            <span class="famille">{{ $famille }}</span>
            @foreach($ancres as $ancre => [$libelle, $icone])
                <a href="#{{ $ancre }}"><i class="fas {{ $icone }}"></i>{{ $libelle }}</a>
            @endforeach
        @endforeach
    </nav>

    {{-- ══ Votre configuration ══

         Les secteurs d'activité se cochaient ici, dans une liste qui ne parlait
         pas au parcours de configuration : on pouvait déclarer « Santé » dans
         cet écran et souscrire au métier « Boulangerie » dans l'autre, et les
         deux réponses cohabitaient sans que rien ne le signale. Le domaine se
         choisit désormais **au parcours**, et se lit ici. --}}
    {{-- ══ Votre configuration ══ (23/11/2026 : une ligne ; le détail se déplie) --}}
    <div class="card" style="padding:14px 18px;margin-bottom:22px;">
                @php
                    // Les noms sont ceux de la barre latérale, pris à la même
                    // source. L'écran fabriquait le sien à partir du code —
                    // « Comptabilite » sans accent, « Fne » pour la section que
                    // le menu appelle « Fiscalité & DGI » — et l'utilisateur
                    // devait deviner quelle case commandait quelle section.
                    $nommer = fn ($m) => \App\Modules\Admin\Modeles\Entreprise::libelleModule($m);

                    $lignesConfig = [
                        ['Domaines', $configuration['domaines'] ?? []],
                        ['Métiers',  $configuration['metiers']  ?? []],
                        ['Modules ouverts', array_map($nommer, $configuration['modules'] ?? [])],
                    ];
                @endphp
        <details>
            <summary style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;cursor:pointer;list-style:none;">
                <span style="font-size:12px;font-weight:800;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;white-space:nowrap;">
                    <i class="fas fa-sliders" style="color:var(--primary);"></i> Votre configuration
                </span>
                <span style="flex:1;min-width:200px;font-size:13px;color:var(--text-2);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                    {{ implode(', ', $configuration['domaines'] ?? []) ?: 'Domaine à choisir' }}
                    · {{ count($configuration['metiers'] ?? []) }} métier{{ count($configuration['metiers'] ?? []) > 1 ? 's' : '' }}
                    · {{ count($configuration['modules'] ?? []) }} module{{ count($configuration['modules'] ?? []) > 1 ? 's' : '' }} ouverts
                </span>
                <span style="font-size:12px;color:var(--primary);font-weight:700;white-space:nowrap;">Voir le détail <i class="fas fa-chevron-down" style="font-size:10px;"></i></span>
                <a href="{{ route('admin.souscription.index', ['etape' => 1]) }}" class="btn btn-primary btn-sm" onclick="event.stopPropagation()"
                   title="Le parcours repart du choix du domaine. Rien de ce que vous avez déjà n'est perdu : ce qui est souscrit revient coché."
                   style="white-space:nowrap;"><i class="fas fa-plus"></i> Ajouter une configuration</a>
            </summary>
            <div style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border);">
                <div style="display:grid;grid-template-columns:120px 1fr;gap:10px 14px;align-items:start;">
                    @foreach($lignesConfig as [$intitule, $valeurs])
                        <span style="font-size:12px;color:var(--text-3);padding-top:4px;">{{ $intitule }}</span>
                        <div style="display:flex;flex-wrap:wrap;gap:6px;">
                            @forelse($valeurs as $valeur)
                                <span style="display:inline-block;padding:3px 10px;border-radius:20px;background:var(--bg3);border:1px solid var(--border);font-size:12px;font-weight:600;">{{ $valeur }}</span>
                            @empty
                                <span style="font-size:12px;color:var(--text-3);font-style:italic;">pas encore choisi</span>
                            @endforelse
                        </div>
                    @endforeach
                </div>
                @if(!empty($configuration['rouverts']))
                    <p
                        style="margin-top:14px;font-size:12px;line-height:1.6;color:#92400E;background:#FFFBEB;border:1px solid #FCD34D;border-radius:8px;padding:11px 14px;">
                        <i class="fas fa-rotate-left" style="color:#D97706;"></i>
                        <strong>{{ implode(', ', array_map($nommer, $configuration['rouverts'])) }}</strong>
                        {{ count($configuration['rouverts']) > 1 ? 'ont été rouverts' : 'a été rouvert' }} :
                        {{ count($configuration['rouverts']) > 1 ? 'ces modules portaient' : 'ce module portait' }}
                        vos données alors {{ count($configuration['rouverts']) > 1 ? 'qu\'ils étaient fermés' : 'qu\'il était fermé' }},
                        et les écrans où {{ count($configuration['rouverts']) > 1 ? 'elles se lisent avaient' : 'elles se lisent avaient' }}
                        disparu de votre menu.
                    </p>
                @endif

                @if(!empty($configuration['verrous']))
                    <p
                        style="margin-top:14px;font-size:12px;line-height:1.6;color:#065f46;background:rgba(5,150,105,.06);border:1px solid rgba(5,150,105,.22);border-radius:8px;padding:11px 14px;">
                        <i class="fas fa-lock" style="color:#059669;"></i>
                        {{ count($configuration['verrous']) }} module{{ count($configuration['verrous']) > 1 ? 's' : '' }}
                        porte{{ count($configuration['verrous']) > 1 ? 'nt' : '' }} déjà vos données
                        ({{ implode(', ', array_map($nommer, array_keys($configuration['verrous']))) }}).
                        Ils ne se referment plus : les fermer ne supprimerait rien, mais ferait disparaître de votre
                        menu les écrans où ces données se lisent.
                    </p>
                @endif
                <small style="display:block;margin-top:10px;font-size:11px;color:var(--text-3);line-height:1.55;">« Ajouter une configuration » repart du choix du domaine, puis les métiers, les modules, les rayons et les prix. Rien de ce que vous avez déjà n'est perdu.</small>
            </div>
        </details>
    </div>

    @if(session('succes'))
        <div class="alert alert-success"
            style="display:flex;align-items:center;gap:10px;padding:14px 18px;background:#d1fae5;border:1px solid #6ee7b7;border-radius:10px;margin-bottom:20px;color:#065f46;font-weight:500;">
            <i class="fas fa-check-circle" style="font-size:16px;color:#10b981;"></i>
            {{ session('succes') }}
        </div>
    @endif

    @if(!$entreprise->estInscriptionComplete())
        <div
            style="display:flex;align-items:center;justify-content:space-between;gap:16px;background:#FFFBEB;border:1px solid #FCD34D;border-radius:12px;padding:16px 20px;margin-bottom:22px;color:#92400E;flex-wrap:wrap;">
            <div style="display:flex;align-items:center;gap:12px;">
                <span style="font-size:18px;color:#D97706;"><i class="fas fa-triangle-exclamation"></i></span>
                <div>
                    <h4 style="font-weight:700;font-size:14px;margin-bottom:2px;">Inscription incomplète</h4>
                    <p style="font-size:12px;color:#B45309;">Remplissez les champs marqués <span
                            style="color:#DC2626;font-weight:700;">*</span> pour finaliser l'inscription. Vous pouvez déjà vendre,
                        acheter et facturer : ces informations ne sont exigées qu'à la normalisation DGI.
                        {{-- Le secteur ne se coche plus dans ce formulaire : sans cette
                             phrase, une entreprise qui n'a pas fait son parcours resterait
                             « incomplète » en remplissant pourtant tous les champs visibles,
                             sans qu'aucun écran ne dise où aller. --}}
                        @if(empty($entreprise->secteur_activite))
                            <br><strong>Votre domaine d'activité n'est pas encore choisi</strong> — il se règle au
                            <a href="{{ route('admin.souscription.index') }}"
                                style="color:#92400E;text-decoration:underline;">parcours de configuration</a>.
                        @endif
                    </p>
                </div>
            </div>
            <span
                style="background:#FCD34D;color:#92400E;padding:4px 12px;border-radius:20px;font-size:11px;font-weight:700;">{{ $entreprise->nom === '[PENDING_ONBOARDING]' ? 'Démarrage' : 'En cours' }}</span>
        </div>
    @endif

    {{-- La facturation de l'abonnement (15/10/2026) : hors du formulaire des
         paramètres, ses propres boutons envoient leurs propres demandes. --}}
    @if(auth()->user()->role === 'admin')
        @include('admin::abonnements.partials.facturation', ['entreprise' => $entreprise])
    @endif

    <form method="POST" action="{{ route('admin.entreprise.parametres.enregistrer') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        {{-- Les cartes tenaient toutes dans la colonne de gauche, sauf les
             logos et le récapitulatif : de « DGI & Local professionnel »
             jusqu'à « Impression des factures », la moitié droite de la
             page restait blanche sur quatre écrans de défilement. Les deux
             colonnes portent maintenant des hauteurs comparables, et la
             procédure de conformité — la plus longue — passe en pleine
             largeur sous elles. --}}
        {{-- « Compte sur la plateforme FNE » vient en premier, juste après
             « Votre configuration » (chantier 10.1) : c'est la question qui
             commande tout le reste — ce que l'entreprise doit saisir dépend
             de la réponse. --}}
        <div style="margin-bottom:22px;">
                {{-- ── Compte sur la plateforme FNE ──

                     Propriétaire, 08/10/2026. La question ne se pose qu'une
                     fois : à l'inscription, ou ici si l'inscription l'a
                     laissée sans réponse. Une fois réglée, la carte ne montre
                     plus que l'état de la connexion :

                     - « J'ai déjà un compte » et accès reçus → connexion en
                       cours, puis en test, puis établie (selon la clé posée) ;
                     - « Je n'en ai pas encore » et informations complètes →
                       création du compte en cours, puis les mêmes étapes.

                     Le détail de l'état vit sur le modèle
                     (Entreprise::etatConnexionFne) : le superadministrateur
                     lit le même. --}}
                @php
                    $etatFne = $entreprise->etatConnexionFne();
                    // Un champ ne se grise que lorsque le portail a été relevé :
                    // avant, il resterait vide et verrouillé, et l'adresse,
                    // exigée pour vendre, bloquerait toute l'activité (recette
                    // du 08/10/2026). Saisi en attendant, il sera remplacé par
                    // la valeur de l'espace FNE au premier relevé.
                    $ficheFne = \App\Modules\Admin\Modeles\PortailFneFiche::where('entreprise_id', $entreprise->id)
                        ->orderByDesc('date_scraping')->orderByDesc('id')->first();
                    $releveFneDisponible = $ficheFne !== null;
                    $champsPortailVerrouilles = $entreprise->possede_compte_fne === true && $releveFneDisponible;
                    // 24/11/2026 : un champ que le portail laisse VIDE ne se grise
                    // pas. Il restait vide et verrouillé (SAS'T : IDU, commune,
                    // quartier…) : l'entreprise ne pouvait ni le voir repris ni le
                    // saisir. Seul ce que l'espace FNE renseigne est verrouillé.
                    $portailRempli = fn (string $champ) => $ficheFne !== null && filled($ficheFne->{$champ});
                    $verrouPortail = fn (string $champ) => $champsPortailVerrouilles && $portailRempli($champ);
                    $champsVidesAuPortail = $ficheFne
                        ? collect(['commune' => 'Commune', 'quartier' => 'Quartier', 'idu' => 'IDU', 'reference_cadastrale' => 'Référence cadastrale', 'proprietaire_local' => 'Propriétaire du local', 'pied_de_page_facture' => 'Pied de page', 'facture_autres_mentions' => 'Autres mentions'])
                            ->reject(fn ($l, $c) => $portailRempli($c))->values()->all()
                        : [];
                    $connexionFiche = \App\Modules\Admin\Services\ScraperPortailFneService::etatConnexion((string) ($entreprise->ncc ?: $entreprise->fneCredential?->ncc_associe));
                    $aCompteFne = $entreprise->possede_compte_fne;
                    $infosFne = $entreprise->informationsFne();
                    $manquants = $entreprise->informationsFneManquantes();
                    $acces = $entreprise->fneCredential;
                    $accesFneConnu = $acces && filled($acces->ncc_associe)
                        && ($acces->acces_fourni_at || filled($acces->cle_reelle) || filled($acces->cle_test));
                    $couleursEtat = [
                        'vert'   => ['#ecfdf5', '#a7f3d0', '#047857', 'fa-circle-check'],
                        'bleu'   => ['#eff6ff', '#bfdbfe', '#1d4ed8', 'fa-flask'],
                        'orange' => ['#fffbeb', '#fde68a', '#b45309', 'fa-hourglass-half'],
                        'gris'   => ['#f8fafc', '#e2e8f0', '#475569', 'fa-circle-question'],
                    ][$etatFne['couleur']];
                @endphp

                <div class="card" style="padding:24px;">
                    <div style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:12px;display:flex;align-items:center;gap:8px;">
                        <span id="compte-fne" style="scroll-margin-top:90px;"></span><i class="fas fa-id-card-clip" style="color:var(--primary);"></i> Compte sur la plateforme FNE
                    </div>

                    <div data-etat-fne="{{ $etatFne['code'] }}"
                         style="display:flex;gap:12px;align-items:flex-start;padding:12px 14px;border-radius:10px;background:{{ $couleursEtat[0] }};border:1px solid {{ $couleursEtat[1] }};margin-bottom:{{ $etatFne['a_saisir'] ? '16px' : '0' }};">
                        <i class="fas {{ $couleursEtat[3] }}" style="color:{{ $couleursEtat[2] }};font-size:18px;margin-top:2px;"></i>
                        <div>
                            <div style="font-weight:700;font-size:14px;color:{{ $couleursEtat[2] }};">{{ $etatFne['libelle'] }}</div>
                            <div style="font-size:12.5px;color:var(--text-2);line-height:1.6;margin-top:2px;">{{ $etatFne['detail'] }}</div>
                            @if($aCompteFne === true && !$releveFneDisponible)
                                <div style="font-size:12px;color:#92400e;line-height:1.6;margin-top:6px;">
                                    <i class="fas fa-hourglass-half"></i> Votre espace FNE n'a pas encore été relevé :
                                    renseignez vos coordonnées en attendant. Elles seront remplacées automatiquement
                                    par les informations exactes de votre espace FNE.
                                </div>
                            @endif
                            @if(!$etatFne['a_saisir'] && $aCompteFne === true && $releveFneDisponible)
                                <div style="font-size:12px;color:var(--text-3);line-height:1.6;margin-top:6px;">
                                    <i class="fas fa-rotate"></i> L'enregistrement des champs grisés se fait automatiquement,
                                    avec les informations exactes de votre espace FNE. Veuillez bien remplir ce qui reste.
                                </div>
                            @endif
                        </div>
                    </div>

                    @if($etatFne['a_saisir'])
                    <div data-bloc-compte-fne>
                        @if($aCompteFne === null)
                        <div style="display:flex;gap:10px;margin-bottom:14px;flex-wrap:wrap;">
                            <label style="display:flex;align-items:center;gap:8px;padding:10px 14px;border-radius:8px;border:1px solid var(--border);background:var(--bg3);cursor:pointer;font-size:13px;font-weight:600;">
                                <input type="radio" name="possede_compte_fne" value="1" data-choix-fne="oui" {{ $aCompteFne === true ? 'checked' : '' }}>
                                J'ai déjà un compte FNE
                            </label>
                            <label style="display:flex;align-items:center;gap:8px;padding:10px 14px;border-radius:8px;border:1px solid var(--border);background:var(--bg3);cursor:pointer;font-size:13px;font-weight:600;">
                                <input type="radio" name="possede_compte_fne" value="0" data-choix-fne="non" {{ $aCompteFne === false ? 'checked' : '' }}>
                                Je n'en ai pas encore
                            </label>
                        </div>
                        @endif

                        {{-- « J'ai déjà un compte » : les deux champs, comme à l'inscription. --}}
                        <div data-volet-fne="oui" style="display:{{ $aCompteFne === true ? 'block' : 'none' }};">
                            @if(!$accesFneConnu)
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                                <div class="form-group" style="margin-bottom:0;">
                                    <label class="form-label" for="param-fne-ncc">NCC de l'espace FNE</label>
                                    <input type="text" id="param-fne-ncc" name="fne_ncc" class="form-control"
                                           maxlength="8" placeholder="Ex. 1864699A" style="text-transform:uppercase;"
                                           value="{{ old('fne_ncc', $acces?->ncc_associe) }}">
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <label class="form-label" for="param-fne-mdp">Mot de passe de l'espace FNE</label>
                                    <input type="password" id="param-fne-mdp" name="fne_mot_de_passe" class="form-control" autocomplete="new-password">
                                </div>
                            </div>
                            @endif
                            <div style="padding:11px 13px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;font-size:12.5px;color:var(--marque-800, #1e40af);line-height:1.65;">
                                <i class="fas fa-rotate"></i>
                                <strong>L'enregistrement des champs grisés se fera automatiquement</strong>, avec les
                                informations exactes de votre espace FNE. Veuillez bien remplir ce qui reste.
                            </div>
                        </div>

                        {{-- « Je n'en ai pas encore » : les informations fiscales, seulement celles qui manquent. --}}
                        <div data-volet-fne="non" style="display:{{ $aCompteFne === false ? 'block' : 'none' }};">
                            <div style="padding:12px 14px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;font-size:12.5px;color:var(--marque-800, #1e40af);line-height:1.7;margin-bottom:14px;">
                                <strong>Renseignez vos informations fiscales</strong> dans les sections ci-dessous :
                                ce sont celles que la DGI exige pour ouvrir un compte. Nous nous chargeons
                                ensuite de l'inscription, sans démarche de votre côté.
                            </div>
                            <div style="font-size:12px;font-weight:700;color:var(--text-2);margin-bottom:10px;">
                                @if($manquants > 0)
                                    Informations à compléter
                                    <span style="font-weight:600;color:#b45309;">— {{ $manquants }}</span>
                                @else
                                    <span style="font-weight:600;color:#047857;"><i class="fas fa-circle-check"></i> Toutes les informations fiscales sont renseignées.</span>
                                @endif
                            </div>
                            <div style="display:flex;flex-direction:column;gap:8px;">
                                @foreach(collect($infosFne)->filter(fn ($i) => blank($i['valeur'])) as $info)
                                    <div style="display:flex;gap:10px;align-items:flex-start;padding:9px 11px;border-radius:8px;background:#fffbeb;border:1px solid #fde68a;">
                                        <i class="fas fa-circle-exclamation" style="color:#d97706;font-size:13px;margin-top:2px;"></i>
                                        <div style="flex:1;min-width:0;">
                                            <div style="font-size:12.5px;font-weight:600;color:var(--text);">{{ $info['champ'] }}</div>
                                            <div style="font-size:11.5px;color:var(--text-3);line-height:1.5;margin-top:1px;">{{ $info['note'] }}</div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
        </div>

        <div class="grille-parametres">

            {{-- Colonne gauche — l'entreprise telle que la DGI la connaît --}}
            <div class="colonne-parametres">

                {{-- Informations générales --}}
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <span id="identite" style="scroll-margin-top:90px;"></span><i class="fas fa-info-circle" style="color:var(--primary);"></i> Informations générales
                    </div>
                    <div style="display:flex;flex-direction:column;gap:14px;">
                        @php
                            $user = Auth::user();
                            // Si l'entreprise vient d'être créée via Google, vider le nom temporaire
                            $nomEntreprise = ($entreprise->nom === '[PENDING_ONBOARDING]') ? '' : $entreprise->nom;
                        @endphp
                        <div class="form-group">
                            <label class="form-label">Nom de l'entreprise <span style="color:var(--danger)">*</span></label>
                            <input type="text" name="nom" class="form-control" value="{{ old('nom', $nomEntreprise) }}"
                                required placeholder="Ex: Commerce Général Ivoirien SARL">
                        </div>

                        {{-- Informations Gérant — pré-remplies depuis les infos de connexion --}}
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">Nom du Gérant / Représentant <span
                                        style="color:var(--danger)">*</span></label>
                                <input type="text" name="gerant_nom" class="form-control"
                                    value="{{ old('gerant_nom', $entreprise->gerant_nom ?: $user->nom) }}"
                                    placeholder="Ex: Koné">
                            </div>
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">Prénom du Gérant <span
                                        style="color:var(--danger)">*</span></label>
                                <input type="text" name="gerant_prenom" class="form-control"
                                    value="{{ old('gerant_prenom', $entreprise->gerant_prenom ?: $user->prenom) }}"
                                    placeholder="Ex: Mamadou">
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">Fonction du Gérant <span
                                        style="color:var(--danger)">*</span></label>
                                <input type="text" name="gerant_fonction" class="form-control"
                                    value="{{ old('gerant_fonction', $entreprise->gerant_fonction) }}"
                                    placeholder="Ex: Directeur Général / Gérant">
                            </div>
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">E-mail du gérant</label>
                                <input type="email" class="form-control" value="{{ $user->email }}" disabled
                                    style="background:var(--bg3);cursor:not-allowed;" title="Email du compte connecté">
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Adresse physique <span style="color:var(--danger)">*</span></label>
                            <input type="text" name="adresse" data-champ-portail="{{ $portailRempli('adresse') ? 1 : 0 }}" @if($verrouPortail('adresse')) readonly title="Repris automatiquement de votre espace FNE" @endif class="form-control"
                                value="{{ old('adresse', $entreprise->adresse) }}"
                                placeholder="Ex: Cocody, Abidjan, Côte d'Ivoire">
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">Téléphone</label>
                                <input type="text" name="telephone" data-champ-portail="{{ $portailRempli('telephone') ? 1 : 0 }}" @if($verrouPortail('telephone')) readonly title="Repris automatiquement de votre espace FNE" @endif class="form-control"
                                    value="{{ old('telephone', $entreprise->telephone) }}"
                                    placeholder="Ex: +225 07 00 00 00">
                            </div>
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">E-mail</label>
                                <input type="email" name="email" data-champ-portail="{{ $portailRempli('email') ? 1 : 0 }}" @if($verrouPortail('email')) readonly title="Repris automatiquement de votre espace FNE" @endif class="form-control"
                                    value="{{ old('email', $entreprise->email) }}"
                                    placeholder="Ex: contact@monentreprise.com">
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:2fr 1fr;gap:12px;">
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">
                                    RCCM <span style="color:var(--danger)">*</span>
                                    <span style="font-size:10px;color:var(--text-3);font-weight:400;"> — Registre du Commerce et
                                        du Crédit Mobilier</span>
                                </label>
                                <input type="text" name="rccm" class="form-control" value="{{ old('rccm', $entreprise->rccm) }}"
                                    placeholder="Ex: CI-ABJ-03-2021-B13-05438">
                            </div>
                            {{-- Elle n'était demandée qu'au formulaire d'inscription,
                                 et ne se corrigeait plus ensuite : la passerelle
                                 Comptaflow retombait sur « SARL » pour tout le monde. --}}
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">Forme juridique</label>
                                <select name="forme_juridique" class="form-control">
                                    <option value="">Choisir</option>
                                    @foreach(['Entreprise individuelle','SARL','SARL Unipersonnelle','SA','SAS','SNC','GIE','Coopérative','Association'] as $fj)
                                        <option value="{{ $fj }}" {{ old('forme_juridique', $entreprise->forme_juridique) === $fj ? 'selected' : '' }}>{{ $fj }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Informations fiscales --}}
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        {{-- L'en-tête annonçait « Lecture seule » au-dessus de cinq
                             champs qui se saisissent tous, et dont deux — le NCC et
                             le régime — décident du code TVA transmis à la DGI.
                             Annoncer qu'on ne peut rien changer là où tout se change
                             est la pire des indications. --}}
                        <span id="fiscal" style="scroll-margin-top:90px;"></span><i class="fas fa-file-invoice" style="color:var(--primary);"></i> Identité fiscale
                    </div>
                    <div style="display:flex;flex-direction:column;gap:14px;">
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">NCC — N° Compte Contribuable <span
                                        style="color:var(--danger)">*</span></label>
                                <input type="text" name="ncc" class="form-control"
                                    value="{{ old('ncc', $entreprise->ncc) }}" placeholder="Ex: 2169728N">
                            </div>
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">Régime d'imposition <span
                                        style="color:var(--danger)">*</span></label>
                                {{-- La liste vient du modele : elle vivait ici en dur,
                                     et trois autres ecrans en portaient chacun une
                                     version differente. TCE et RME manquaient a
                                     certaines, alors que la DGI les cite parmi les
                                     regimes ouvrant droit a l'exoneration legale. --}}
                                <select name="regime_imposition" class="form-control">
                                    <option value="">Choisir un régime</option>
                                    @foreach(\App\Modules\Admin\Modeles\Entreprise::REGIMES_IMPOSITION as $code => $libelle)
                                        <option value="{{ $code }}" {{ old('regime_imposition', $entreprise->regime_imposition) === $code ? 'selected' : '' }}>{{ $libelle }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Centre des impôts <span style="color:var(--danger)">*</span></label>
                            <input type="text" name="centre_impots" class="form-control"
                                value="{{ old('centre_impots', $entreprise->centre_impots) }}"
                                placeholder="Ex: 2 PLATEAUX 3">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Références bancaires</label>
                            <textarea name="ref_bancaire" data-champ-portail="{{ $portailRempli('ref_bancaire') ? 1 : 0 }}" @if($verrouPortail('ref_bancaire')) readonly title="Repris automatiquement de votre espace FNE" @endif class="form-control" rows="3"
                                placeholder="Ex: Établissement : SGBCI — N° compte : 00123456789">{{ old('ref_bancaire', $entreprise->ref_bancaire) }}</textarea>
                            <small style="color:var(--text-3);font-size:11px;">Ces informations apparaîtront en bas de vos
                                factures.</small>
                        </div>
                        {{-- === LIAISON COMPTAFLOW === --}}
                        <div
                            style="border:2px solid {{ $entreprise->comptaflow_sync_status === 'active' ? '#10b981' : 'var(--border)' }};border-radius:12px;padding:18px;background:{{ $entreprise->comptaflow_sync_status === 'active' ? '#f0fdf4' : 'var(--bg3)' }};margin-top:4px;">
                            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
                                <div
                                    style="font-size:12px;font-weight:700;color:{{ $entreprise->comptaflow_sync_status === 'active' ? '#065f46' : 'var(--text-2)' }};text-transform:uppercase;letter-spacing:.5px;display:flex;align-items:center;gap:8px;">
                                    <i class="fas fa-link"
                                        style="color:{{ $entreprise->comptaflow_sync_status === 'active' ? '#10b981' : 'var(--text-3)' }};"></i>
                                    <span id="comptaflow" style="scroll-margin-top:90px;"></span>Liaison COMPTAFLOW
                                </div>
                                @if($entreprise->comptaflow_sync_status === 'active')
                                    <span
                                        style="background:#dcfce7;color:#166534;padding:3px 10px;border-radius:30px;font-size:11px;font-weight:700;display:flex;align-items:center;gap:5px;">
                                        <span
                                            style="width:7px;height:7px;background:#10b981;border-radius:50%;display:inline-block;animation:pulse 2s infinite;"></span>
                                        Active
                                    </span>
                                @else
                                    <span
                                        style="background:#fef3c7;color:#92400e;padding:3px 10px;border-radius:30px;font-size:11px;font-weight:700;">
                                        Non configurée
                                    </span>
                                @endif
                            </div>

                            @if($entreprise->comptaflow_sync_status === 'active')
                                <div
                                    style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px;font-size:12px;">
                                    <div style="background:white;border-radius:8px;padding:8px 12px;border:1px solid #d1fae5;">
                                        <div style="color:#6b7280;font-size:10px;text-transform:uppercase;letter-spacing:.5px;">
                                            Dernière sync</div>
                                        <div style="font-weight:700;color:#065f46;">
                                            {{ $entreprise->comptaflow_last_sync_at ? \Carbon\Carbon::parse($entreprise->comptaflow_last_sync_at)->format('d/m/Y H:i') : '—' }}
                                        </div>
                                    </div>
                                    <div style="background:white;border-radius:8px;padding:8px 12px;border:1px solid #d1fae5;">
                                        <div style="color:#6b7280;font-size:10px;text-transform:uppercase;letter-spacing:.5px;">
                                            ID COMPTAFLOW</div>
                                        <div style="font-weight:700;color:#065f46;">
                                            #{{ $entreprise->comptaflow_company_id ?? '—' }}</div>
                                    </div>
                                </div>
                            @endif

                            <div style="margin-top:14px;padding:12px 14px;background:var(--surface);border:1px solid var(--border);border-radius:8px;">
                                <label for="comptaflow_mode_deversement" style="display:block;font-size:12px;font-weight:700;color:var(--text);margin-bottom:6px;">
                                    Mode de transfert des écritures
                                </label>
                                <select id="comptaflow_mode_deversement" name="comptaflow_mode_deversement" class="form-control">
                                    <option value="manuel" {{ old('comptaflow_mode_deversement', $entreprise->comptaflow_mode_deversement ?? 'manuel') === 'manuel' ? 'selected' : '' }}>Manuel — uniquement après clic sur « Déverser »</option>
                                    <option value="automatique" {{ old('comptaflow_mode_deversement', $entreprise->comptaflow_mode_deversement ?? 'manuel') === 'automatique' ? 'selected' : '' }}>Automatique — après validation de chaque opération équilibrée</option>
                                </select>
                                <small style="display:block;margin-top:6px;color:var(--text-3);font-size:11px;line-height:1.5;">
                                    Le mode manuel est sélectionné par défaut. Le changement de mode ne modifie pas les écritures déjà enregistrées.
                                </small>
                            </div>

                            {{-- Le champ « Clé de synchronisation COMPTAFLOW »
                                 était ici, en saisie libre, avec la consigne
                                 d'aller la chercher sur Comptaflow. Coller la
                                 clé d'une autre entreprise ouvrait la liaison
                                 vers ses livres : le secret partagé est détenu
                                 par le serveur, il ne dit pas qui appelle.
                                 La liaison se demande en bas de page ; la clé
                                 est délivrée, jamais saisie. --}}
                            <div style="font-size:12px;color:var(--text-2);line-height:1.6;">
                                @if($entreprise->liaisonComptaflowActive())
                                    <i class="fas fa-circle-check" style="color:#10b981;"></i>
                                    Vos écritures partent vers votre dossier comptable
                                    <strong>#{{ $entreprise->comptaflow_company_id }}</strong>.
                                @elseif($entreprise->demandeComptaflowEnAttente())
                                    <i class="fas fa-hourglass-half" style="color:#d97706;"></i>
                                    Votre demande de dossier comptable attend d'être validée.
                                @else
                                    <i class="fas fa-circle-info" style="color:var(--text-3);"></i>
                                    Aucun dossier comptable relié.
                                @endif
                                <a href="#comptaflow-liaison" style="color:var(--primary);font-weight:600;">Voir le détail</a>
                            </div>
                            {{-- 24/11/2026 : le déversement vit dans la carte « Liaison Comptaflow ». --}}
                            @if($entreprise->liaisonComptaflowActive())
                    {{-- Lancer le déversement de tout ce que Selflow détient.
                         Rien ne le permettait depuis un écran : une entreprise
                         reliée après six mois d'activité gardait ses six mois,
                         et seules les écritures créées ensuite partaient. --}}
                    @php $etatDeversement = \App\Modules\Admin\Services\DeversementHistoriqueService::etat($entreprise); @endphp
                    <div id="bloc-deversement-comptaflow" style="margin-top:14px;padding:12px 14px;background:#fff;border:1px solid var(--border);border-radius:8px;font-size:12.5px;line-height:1.7;">
                        <strong>Déverser tout l'historique</strong>
                        <div id="deversement-message" role="status" aria-live="polite" style="margin-top:5px;color:var(--text-2);">Chargement de l'état du transfert…</div>
                        <div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-top:10px;">
                            <div style="padding:8px;background:#f8fafc;border-radius:7px;"><small style="display:block;color:#64748b;">Total autorisé</small><strong id="devers-total">—</strong></div>
                            <div style="padding:8px;background:#f0fdf4;border-radius:7px;"><small style="display:block;color:#15803d;">Reçues</small><strong id="devers-recues">—</strong></div>
                            <div style="padding:8px;background:#fff7ed;border-radius:7px;"><small style="display:block;color:#c2410c;">Restantes</small><strong id="devers-restantes">—</strong></div>
                            <div style="padding:8px;background:#fef2f2;border-radius:7px;"><small style="display:block;color:#b91c1c;">En échec</small><strong id="devers-echecs">—</strong></div>
                        </div>
                        <div style="height:10px;background:#e2e8f0;border-radius:99px;overflow:hidden;margin-top:12px;">
                            <div id="devers-barre" style="height:100%;width:0%;background:#059669;border-radius:99px;transition:width .35s ease;"></div>
                        </div>
                        <div style="display:flex;justify-content:space-between;margin-top:3px;color:var(--text-3);font-size:11px;">
                            <span id="devers-pourcentage">0 %</span><span id="devers-encours">0 opération en cours</span>
                        </div>
                        {{-- Le minuteur du transfert (24/11/2026). --}}
                        <div id="devers-chrono" style="display:none;margin-top:8px;padding:8px 10px;border-radius:8px;background:#eff6ff;color:#1e3a8a;font-size:12px;font-weight:600;font-variant-numeric:tabular-nums;"></div>
                        <div id="devers-erreurs" style="display:none;margin-top:10px;padding:9px 10px;background:#fff7f7;border:1px solid #fecaca;border-radius:6px;color:#991b1b;"></div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
                            <button type="button" id="btn-deverser-tout" onclick="lancerLeDeversementComptaflow()" class="btn btn-outline btn-sm" style="padding:7px 14px;">
                                <i class="fas fa-cloud-arrow-up"></i> Lancer / reprendre le déversement
                            </button>
                            <button type="button" id="btn-reessayer-deversement" onclick="relancerEchecsComptaflow()" class="btn btn-outline btn-sm" style="padding:7px 14px;display:none;">
                                <i class="fas fa-rotate-right"></i> Relancer les échecs
                            </button>
                            <span style="align-self:center;color:var(--text-3);font-size:11px;">Le transfert continue en arrière-plan. Vous pouvez quitter cette page.</span>
                        </div>
                        <div id="retour-deversement" style="display:none;margin-top:10px;padding:10px 12px;border-radius:6px;font-size:12px;line-height:1.5;"></div>
                    </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- ── Section DGI & Local ── --}}
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <span id="dgi" style="scroll-margin-top:90px;"></span><i class="fas fa-map-marker-alt" style="color:var(--primary);"></i> DGI & Local professionnel
                    </div>
                    {{-- 24/11/2026 : dire d'où viennent (ou pourquoi manquent) ces
                         informations, et pouvoir relancer le robot sans attendre la nuit. --}}
                    @if($entreprise->possede_compte_fne === true)
                    @php
                        $statutCo = $connexionFiche['statut'] ?? null;
                        $libellesCo = ['identifiants' => 'NCC ou mot de passe du portail refusé', 'mot_de_passe' => 'mot de passe du portail à changer', 'portail' => 'portail FNE injoignable', 'autre' => 'échec du robot'];
                    @endphp
                    <div id="releve-fiche-fne" style="display:flex;gap:10px;align-items:flex-start;flex-wrap:wrap;padding:10px 12px;border-radius:10px;background:var(--bg3);border:1px solid var(--border);margin-bottom:14px;font-size:12.5px;line-height:1.6;">
                        <i class="fas fa-robot" style="color:var(--primary);margin-top:3px;"></i>
                        <div style="flex:1 1 260px;">
                            @if($ficheFne)
                                <strong>Dernier relevé de votre espace FNE : {{ $ficheFne->date_scraping?->format('d/m/Y') }}</strong>
                                @if($champsVidesAuPortail)
                                    <div style="color:#92400e;">Votre espace FNE ne renseigne pas : {{ implode(', ', $champsVidesAuPortail) }}.
                                        Saisissez-les ici, ou complétez-les dans l'onglet « Paramétrage » du portail FNE : ils seront repris au prochain relevé.</div>
                                @endif
                            @else
                                <strong>Votre espace FNE n'a encore jamais été relevé.</strong>
                            @endif
                            @if($statutCo && $statutCo !== 'ok')
                                <div style="color:#b91c1c;"><i class="fas fa-triangle-exclamation"></i> Dernière tentative{{ !empty($connexionFiche['quand']) ? ' (' . \Illuminate\Support\Carbon::parse($connexionFiche['quand'])->format('d/m/Y H:i') . ')' : '' }} : {{ $libellesCo[$statutCo] ?? $statutCo }}.</div>
                            @endif
                        </div>
                        <button type="button" class="btn btn-secondary" id="btn-relever-fiche" style="font-size:12px;padding:6px 12px;" onclick="releverFicheFne(this)">
                            <i class="fas fa-rotate"></i> Relever maintenant
                        </button>
                    </div>
                    @endif
                    <div style="display:flex;flex-direction:column;gap:14px;">

                        <div class="form-group">
                            {{-- L'IDU n'est pas exige par l'API FNE : aucun champ du
                            referentiel ne le reprend. L'asterisque laissait croire
                            le contraire et bloquait des entreprises qui n'en ont
                            pas. --}}
                            <label class="form-label">
                                IDU — Identifiant Unique DGI
                            </label>
                            <input type="text" name="idu" data-champ-portail="{{ $portailRempli('idu') ? 1 : 0 }}" @if($verrouPortail('idu')) readonly title="Repris automatiquement de votre espace FNE" @endif class="form-control" value="{{ old('idu', $entreprise->idu) }}"
                                placeholder="Ex: CI-001-2025-A123456">
                            <small style="color:var(--text-3);font-size:11px;">Cet identifiant apparaît sur chaque facture
                                normalisée FNE.</small>
                        </div>

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">Commune</label>
                                <input type="text" name="commune" data-champ-portail="{{ $portailRempli('commune') ? 1 : 0 }}" @if($verrouPortail('commune')) readonly title="Repris automatiquement de votre espace FNE" @endif class="form-control"
                                    value="{{ old('commune', $entreprise->commune) }}" placeholder="Ex: COCODY">
                            </div>
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label">Quartier</label>
                                <input type="text" name="quartier" data-champ-portail="{{ $portailRempli('quartier') ? 1 : 0 }}" @if($verrouPortail('quartier')) readonly title="Repris automatiquement de votre espace FNE" @endif class="form-control"
                                    value="{{ old('quartier', $entreprise->quartier) }}"
                                    placeholder="Ex: Angré 8ème Tranche">
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Référence Cadastrale</label>
                            <input type="text" name="reference_cadastrale" data-champ-portail="{{ $portailRempli('reference_cadastrale') ? 1 : 0 }}" @if($verrouPortail('reference_cadastrale')) readonly title="Repris automatiquement de votre espace FNE" @endif class="form-control"
                                value="{{ old('reference_cadastrale', $entreprise->reference_cadastrale) }}"
                                placeholder="Ex: Section B, Parcelle 042">
                        </div>

                        <div class="form-group">
                            <label class="form-label">Propriétaire du local professionnel</label>
                            <input type="text" name="proprietaire_local" data-champ-portail="{{ $portailRempli('proprietaire_local') ? 1 : 0 }}" @if($verrouPortail('proprietaire_local')) readonly title="Repris automatiquement de votre espace FNE" @endif class="form-control"
                                value="{{ old('proprietaire_local', $entreprise->proprietaire_local) }}"
                                placeholder="Ex: SCI IMMOBILIERE COCODY">
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                Seuil d'alerte stickers <span style="color:#E53E3E">*</span>
                            </label>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <input type="number" name="sticker_solde_alerte" data-champ-portail="{{ $portailRempli('sticker_solde_alerte') ? 1 : 0 }}" @if($verrouPortail('sticker_solde_alerte')) readonly title="Repris automatiquement de votre espace FNE" @endif class="form-control"
                                    value="{{ old('sticker_solde_alerte', $entreprise->sticker_solde_alerte ?? 5) }}"
                                    min="1" max="9999" style="max-width:120px;">
                                <small style="color:var(--text-3);font-size:12px;">sticker(s) restants → notification
                                    d'alerte</small>
                            </div>
                        </div>

                    </div>
                </div>

                {{-- ── Numérotation des tiers ──

                     Le numéro de tiers n'est pas le compte général. 411000 est
                     le compte collectif « Clients » du plan comptable ; 411001
                     ou 411KONE désigne un client précis. Les confondre fait
                     remonter, dans le relevé d'un client, le solde de tous.

                     Comptabilité fermée, la carte disparaît : le numéro par
                     défaut (préfixe + compteur) s'applique sans rien régler.
                     Décision du propriétaire, 08/10/2026. --}}
                @if($comptabiliteOuverte)
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <span id="tiers" style="scroll-margin-top:90px;"></span><i class="fas fa-hashtag" style="color:var(--primary);"></i> Numérotation des tiers
                    </div>

                    <div style="font-size:12px;color:var(--text-3);margin-bottom:14px;line-height:1.6;">
                        Le système attribue lui-même le numéro d'un client ou d'un fournisseur :
                        il ne se saisit pas, vous choisissez seulement sa forme.
                        Comptaflow applique ensuite ses propres réglages : ce choix ne lui impose rien.
                        Les fiches déjà créées gardent leur numéro.
                    </div>

                    <div style="display:flex;flex-direction:column;gap:10px;">
                        @foreach(\App\Modules\Admin\Services\NumerotationTiersService::CONVENTIONS as $cle => $libelle)
                        <label
                            style="display:flex;align-items:flex-start;gap:12px;cursor:pointer;padding:14px;background:var(--bg3);border-radius:10px;border:1px solid var(--border);">
                            <input type="radio" name="numerotation_tiers" value="{{ $cle }}"
                                {{ old('numerotation_tiers', $entreprise->numerotation_tiers ?? \App\Modules\Admin\Services\NumerotationTiersService::NUMERIQUE) === $cle ? 'checked' : '' }}
                                style="margin-top:3px;width:16px;height:16px;cursor:pointer;">
                            <div>
                                <div style="font-weight:600;font-size:13px;color:var(--text);">{{ $libelle }}</div>
                                <div style="font-size:12px;color:var(--text-3);margin-top:2px;">
                                    @if($cle === \App\Modules\Admin\Services\NumerotationTiersService::NUMERIQUE)
                                        Le préfixe du collectif, puis un compteur :
                                        <code>410001</code>, <code>410002</code> pour les clients,
                                        <code>400001</code> pour les fournisseurs. Jamais d'homonyme,
                                        mais il faut ouvrir la fiche pour savoir de qui il s'agit.
                                    @else
                                        Le préfixe, trois lettres du nom, puis un compteur :
                                        <code>41KON1</code>, <code>40KOF1</code>. Lisible directement
                                        en grand livre ; deux Koné reçoivent <code>41KON1</code> et
                                        <code>41KON2</code>.
                                    @endif
                                </div>
                            </div>
                        </label>
                        @endforeach
                    </div>

                    <div style="margin-top:12px;font-size:12px;color:var(--text-3);line-height:1.6;">
                        Le numéro fait {{ \App\Modules\Admin\Services\NumerotationTiersService::LONGUEUR }} caractères,
                        préfixe compris — la même longueur que <code>tier_digits</code> dans Comptaflow.
                        Le préfixe tient sur deux chiffres&nbsp;: <code>41</code> pour un client rattaché
                        au <code>411000</code>, <code>40</code> pour un fournisseur rattaché au
                        <code>401000</code>. <strong>Le numéro de tiers n'est pas le compte
                        collectif</strong> : le premier désigne une personne, le second regroupe
                        tout le monde.
                    </div>
                </div>
                @endif

                {{-- Les pièces refusées par la DGI. Elles vivaient dans le menu
                     « Fiscalité & DGI », comme un écran qu'on visite. Ce n'en
                     est pas un : c'est une alerte qu'on traite quand elle
                     survient, et elle relève de la configuration DGI. --}}
                @php
                    $rejetsOuverts = \App\Modules\Admin\Modeles\FneRejet::where('entreprise_id', $entreprise->id)
                        ->whereIn('statut', ['ouvert', 'diagnostique'])->count();
                @endphp
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <span id="rejets" style="scroll-margin-top:90px;"></span><i class="fas fa-triangle-exclamation" style="color:var(--primary);"></i> Pièces refusées par la DGI
                    </div>

                    <div style="font-size:12px;color:var(--text-3);margin-bottom:14px;line-height:1.6;">
                        Une pièce que la plateforme a examinée puis refusée. Tant que la cause
                        n'est pas levée, elle ne repart pas — et le plus souvent, la cause est
                        un point de vente qui ne porte pas le même nom des deux côtés.
                        @if($rejetsOuverts > 0)
                            <br><strong style="color:#c2410c;">{{ $rejetsOuverts }} pièce(s) attendent d'être traitées.</strong>
                        @else
                            <br><strong style="color:#15803d;">Aucune pièce en attente.</strong>
                        @endif
                    </div>

                    {{-- ANO-SF-02 (17/12/2026) : la page des pièces refusées vit sous
                         `modules:comptabilite` et l'habilitation « fne_gestion ».
                         Le lien suit la même règle que la route : il menait à un
                         403 dans une entreprise sans le module Comptabilité. --}}
                    @php
                        $__moduleRejets = \App\Modules\Authentification\Middleware\VerifierModulesActifs::ouvre(auth()->user(), 'comptabilite');
                        $__droitRejets = \App\Modules\Authentification\Regles\Habilitations::ouvre(auth()->user(), 'admin.fne.rejets');
                    @endphp
                    @if($__moduleRejets && $__droitRejets)
                    <a href="{{ route('admin.fne.rejets') }}" class="btn btn-outline">
                        <i class="fas fa-triangle-exclamation"></i> Voir les pièces refusées
                        @if($rejetsOuverts > 0)
                            <span style="background:#E53E3E;color:#fff;border-radius:20px;padding:1px 7px;font-size:10px;margin-left:6px;font-weight:700;">{{ $rejetsOuverts }}</span>
                        @endif
                    </a>
                    @else
                    <div style="font-size:12px;color:var(--text-3);line-height:1.6;">
                        @if(! $__moduleRejets)
                            Le détail des pièces refusées fait partie du module « Comptabilité » (écrans FNE DGI),
                            qui n'est pas activé pour votre entreprise.
                        @else
                            Le détail des pièces refusées n'est pas ouvert à votre compte (habilitation « Gestion FNE »).
                        @endif
                    </div>
                    @endif
                </div>

            </div>{{-- /colonne gauche --}}

            {{-- Colonne droite — ce que Selflow en fait : la plateforme FNE,
                 les options constatées, les logos et l'impression --}}
            <div class="colonne-parametres">

                {{-- Logos --}}
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <i class="fas fa-image" style="color:var(--primary);"></i> Logos (affichés sur les factures)
                    </div>

                    {{-- Logo principal --}}
                    <div style="margin-bottom:20px;">
                        <label class="form-label" style="margin-bottom:10px;display:block;">Logo principal de
                            l'entreprise</label>
                        @if($entreprise->logo_path)
                            <div
                                style="margin-bottom:10px;padding:12px;background:var(--bg3);border-radius:8px;display:flex;align-items:center;gap:12px;">
                                <img src="{{ \App\Modules\Admin\Services\FichierPublic::url($entreprise->logo_path) }}"
                                    alt="Logo entreprise"
                                    style="max-height:60px;max-width:140px;object-fit:contain;border-radius:4px;">
                                <span style="font-size:12px;color:var(--text-2);">Logo actuel</span>
                            </div>
                        @else
                            <div
                                style="margin-bottom:10px;padding:16px;background:var(--bg3);border-radius:8px;text-align:center;border:1.5px dashed var(--border);">
                                <i class="fas fa-image"
                                    style="font-size:28px;color:var(--text-3);margin-bottom:6px;display:block;"></i>
                                <span style="font-size:12px;color:var(--text-3);">Aucun logo défini</span>
                            </div>
                        @endif
                        <input type="file" name="logo" id="logo" class="form-control"
                            accept="image/png,image/jpeg,image/jpg,image/svg+xml,image/webp" style="margin-top:8px;">
                        <small style="color:var(--text-3);font-size:11px;">PNG, JPG ou SVG · Max 2 Mo. Ce logo apparaît en
                            haut à gauche des factures.</small>
                    </div>

                    {{-- Logo FNE / secondaire — posé par le système, jamais déposé
                         (chantier 10.5). Il reste affiché en toutes circonstances :
                         c'est le visuel de la certification. --}}
                    <div>
                        <label class="form-label" style="margin-bottom:10px;display:block;">Logo secondaire (FNE, certification)</label>
                        <div style="margin-bottom:10px;padding:12px;background:var(--bg3);border-radius:8px;display:flex;align-items:center;gap:12px;">
                            <img src="{{ asset('logo-FNE.png') }}" alt="Logo FNE"
                                 style="max-height:60px;max-width:140px;object-fit:contain;border-radius:4px;">
                            <span style="font-size:12px;color:var(--text-2);">Posé par Selflow sur vos documents certifiés.</span>
                        </div>
                    </div>
                </div>

                {{-- ── Options fiscales ──
                Ces deux cases existent aussi dans les paramètres de la
                plateforme FNE, et c'est là qu'elles font foi. L'API ne les
                expose pas : Selflow ne peut ni les lire ni les modifier.
                Elles servent donc à noter ici l'état constaté chez la DGI,
                en attendant que l'API le communique. --}}
                {{-- ── Activer la comptabilité ──
                     Selflow est vente, achat, facturation, stock. Les numéros
                     de compte, les codes journaux et le plan comptable ne sont
                     nécessaires à aucune facture : la comptabilité intervient
                     pour ceux qui la veulent — et ceux-là ont Comptaflow, qui
                     tient les livres.

                     La case ne commande que l'affichage. Les écritures
                     continuent d'être produites et rangées, décochée comme
                     cochée : c'est ce qui permet d'ouvrir la comptabilité six
                     mois plus tard et d'avoir les livres complets. --}}
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <span id="comptabilite" style="scroll-margin-top:90px;"></span><i class="fas fa-toggle-on" style="color:var(--primary);"></i> Activer la comptabilité
                    </div>

                    <div style="font-size:12px;color:var(--text-3);margin-bottom:14px;line-height:1.6;">
                        Selflow établit vos ventes, vos achats, vos factures et votre stock sans
                        qu'aucun numéro de compte ne vous soit demandé. Votre comptabilité se tient
                        dans Comptaflow. Activez cette option pour retrouver dans Selflow le solde &amp;
                        journal, les codes journaux, les créances &amp; règlements, le plan comptable et
                        la configuration des comptes.
                    </div>

                    {{-- Le champ caché fait que la case est toujours postée :
                         décochée, elle vaut « 0 ». Sans lui, une case non
                         cochée ne s'envoie pas, et le réglage ne pourrait
                         jamais se refermer. --}}
                    <input type="hidden" name="comptabilite_activee" value="0">
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13px;color:var(--text);">
                        <input type="checkbox" name="comptabilite_activee" value="1" style="margin-top:2px;"
                               {{-- Accordée par la plateforme, elle se montre « cochée et
                                    verrouillée », comme l'annonce l'écran Attributions : grisée
                                    et vide, elle disait le contraire de l'état réel. --}}
                               {{ ($entreprise?->comptabilite_activee || $entreprise?->aAttribution('comptabilite')) ? 'checked' : '' }}
                               {{ $entreprise?->aAttribution('comptabilite') ? 'disabled' : '' }}>
                        <span>
                            <b>Je tiens ma comptabilité</b>
                        </span>
                    </label>

                    @if($entreprise?->aAttribution('comptabilite'))
                    <div style="margin-top:12px;font-size:12px;color:#8a5300;background:#fdf3e2;border:1px solid #f5d9a8;border-radius:8px;padding:10px 12px;line-height:1.6;">
                        <i class="fas fa-circle-info"></i> La comptabilité vous a été ouverte par
                        l'administrateur de la plateforme. Elle reste disponible même si vous
                        décochez cette case.
                    </div>
                    @endif
                </div>

                @if($comptabiliteOuverte)
                {{-- Les libellés d'écriture : ce que le journal dira d'une
                     opération. C'était un écran du menu Comptabilité, où il
                     n'avait rien à faire — on ne le consulte pas, on le règle
                     une fois.

                     Sans comptabilité, il ne règle rien : la carte part avec
                     les écrans auxquels elle mène. --}}
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <span id="libelles" style="scroll-margin-top:90px;"></span><i class="fas fa-pen-nib" style="color:var(--primary);"></i> Libellés d'écriture
                    </div>

                    <div style="font-size:12px;color:var(--text-3);margin-bottom:14px;line-height:1.6;">
                        Ce que le journal écrit en face de chaque opération — une vente, un
                        encaissement, un achat. Les modèles sont propres à votre entreprise ;
                        sans réglage, Selflow emploie l'intitulé du compte.
                    </div>

                    <a href="{{ route('admin.comptabilite.libelles') }}" class="btn btn-outline">
                        <i class="fas fa-pen-nib"></i> Régler les libellés d'écriture
                    </a>
                </div>
                @endif

<div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <span id="options" style="scroll-margin-top:90px;"></span><i class="fas fa-check-square" style="color:var(--primary);"></i> Options fiscales
                    </div>

                    <div
                        style="font-size:12px;color:var(--text-3);line-height:1.6;margin-bottom:14px;padding:10px 12px;background:#eff6ff;border-radius:8px;border:1px solid #bfdbfe;">
                        <i class="fas fa-circle-info" style="color:var(--marque-600, #2563eb);"></i>
                        Ces options se règlent sur la <strong>plateforme FNE</strong>, et c'est
                        là qu'elles s'appliquent. Reportez ici l'état que vous y avez
                        constaté : le système de la DGI ne le communique pas encore.
                    </div>

                    <div style="display:flex;flex-direction:column;gap:14px;">

                        {{-- Le timbre de quittance (30/11/2026, propriétaire) : appliqué
                             d'office quand la normalisation FNE est activée, sans
                             choix ; sinon non appliqué par défaut. --}}
                        @php $__timbreActif = $entreprise->normalisationFneActivee() || $entreprise->timbre_quittance; @endphp
                        <div
                            style="display:flex;align-items:flex-start;gap:12px;padding:14px;background:var(--bg3);border-radius:10px;border:1px solid var(--border);">
                            <i class="fas {{ $__timbreActif ? 'fa-circle-check' : 'fa-circle-minus' }}" style="margin-top:3px;font-size:16px;color:{{ $__timbreActif ? 'var(--success)' : 'var(--text-3)' }};"></i>
                            <div>
                                <div style="font-weight:600;font-size:13px;color:var(--text);">
                                    Timbre de quittance —
                                    @if($entreprise->normalisationFneActivee())
                                        <span style="color:var(--success);">toujours appliqué</span>
                                    @elseif($entreprise->timbre_quittance)
                                        <span style="color:var(--success);">appliqué</span>
                                    @else
                                        <span style="color:var(--text-3);">non appliqué</span>
                                    @endif
                                </div>
                                <div style="font-size:12px;color:var(--text-3);margin-top:6px;line-height:1.6;">
                                    Ce droit est établi au barème de l'article 873 du CGI et
                                    <strong>réclamé au client sur les règlements en espèces</strong> :
                                    il entre dans le net à payer de la facture et dans l'écriture de caisse.
                                    @if($entreprise->normalisationFneActivee())
                                        La normalisation FNE étant activée, il s'applique à toutes vos factures ; Selflow l'active
                                        aussi sur votre espace FNE s'il y est décoché, afin que les timbres collectés soient
                                        transmis à la DGI, comme le prévoient les
                                        <a href="{{ route('vitrine.politique') }}" target="_blank">conditions d'utilisation</a>.
                                    @else
                                        Il s'appliquera d'office dès que la normalisation FNE sera activée pour votre entreprise.
                                    @endif
                                </div>
                            </div>
                        </div>

                        {{-- Le BAPA était une case à cocher. Elle ne commandait
                             rien : aucune ligne du code ne la lisait, hors le
                             résumé de cette page. Le bordereau se choisit à la
                             saisie de l'achat, et c'est l'espace FNE de
                             l'entreprise qui l'autorise ou le refuse. Une case
                             qui paraît commander ce qu'elle ne commande pas est
                             pire qu'une case absente : elle devient une
                             information, qui dit où le réglage se trouve
                             vraiment. --}}
                        <div style="display:flex;align-items:flex-start;gap:12px;padding:14px;background:var(--bg3);border-radius:10px;border:1px solid var(--border);">
                            <i class="fas fa-circle-info" style="margin-top:3px;color:var(--primary);"></i>
                            <div>
                                <div style="font-weight:600;font-size:13px;color:var(--text);">Bordereau d'Achat de Produits
                                    Agricoles (BAPA)</div>
                                <div style="font-size:12px;color:var(--text-3);margin-top:2px;">
                                    Le bordereau se choisit pièce par pièce, à la saisie de l'achat.
                                    Son ouverture ne se règle pas ici mais sur <strong>votre espace
                                    FNE</strong> : si l'option n'y est pas cochée, la plateforme
                                    refusera le bordereau, quoi que Selflow en dise.
                                </div>
                                <div style="font-size:12px;margin-top:6px;color:{{ $entreprise->bapa ? '#065f46' : '#b45309' }};">
                                    <i class="fas {{ $entreprise->bapa ? 'fa-circle-check' : 'fa-circle-xmark' }}"></i>
                                    Option BAPA de votre espace FNE : <strong>{{ $entreprise->bapa ? 'cochée' : 'non cochée' }}</strong>
                                    — {{ $entreprise->bapa ? 'le bordereau BAPA est disponible dans vos achats.' : 'le bordereau BAPA n\'apparaîtra pas dans l\'application.' }}
                                    Repris automatiquement à chaque relevé du portail.
                                </div>
                            </div>
                        </div>

                        {{-- Quand certifier : dès l'émission, ou à la main.
                             Une seule case, et non deux. Le reçu et la facture
                             empruntent la même porte — même envoi, même code QR,
                             même sticker ; seul le format d'impression les
                             sépare. Deux réglages pour une seule décision ne
                             disaient pas lequel commandait la pièce qu'on avait
                             sous les yeux. Les deux colonnes restent en base :
                             la case y écrit la même valeur. --}}
                        <label
                            style="display:flex;align-items:flex-start;gap:12px;cursor:pointer;padding:14px;background:var(--bg3);border-radius:10px;border:1px solid var(--border);">
                            <input type="checkbox" name="normalisation_auto" value="1"
                                {{ old('normalisation_auto', $entreprise->normalisation_auto_factures ?? false) ? 'checked' : '' }}
                                style="margin-top:3px;width:16px;height:16px;cursor:pointer;">
                            <div>
                                <div style="font-weight:600;font-size:13px;color:var(--text);">
                                    Normaliser automatiquement les factures et les reçus
                                </div>
                                <div style="font-size:12px;color:var(--text-3);margin-top:2px;">
                                    Cochée, chaque pièce part à la DGI dès son émission — facture
                                    comme reçu. Décochée, elle reste enregistrée et porte la mention
                                    <em>En attente</em> dans la liste des ventes ; vous la normalisez
                                    vous-même, après vérification, par le bouton
                                    <strong>Normaliser</strong>.
                                    <strong>Une pièce certifiée ne se reprend pas.</strong>
                                </div>
                            </div>
                        </label>

                    </div>
                </div>

                {{-- ── Ventes (26/10/2026) ── --}}
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <span id="reglages-vente" style="scroll-margin-top:90px;"></span><i class="fas fa-cash-register" style="color:var(--primary);"></i> Ventes
                    </div>
                    <input type="hidden" name="masquer_ruptures_vente" value="0">
                    <label style="display:flex;align-items:flex-start;gap:12px;cursor:pointer;padding:14px;background:var(--bg3);border-radius:10px;border:1px solid var(--border);">
                        <input type="checkbox" name="masquer_ruptures_vente" value="1" id="masquer_ruptures_vente"
                            {{ old('masquer_ruptures_vente', $entreprise->masquer_ruptures_vente ?? false) ? 'checked' : '' }}
                            style="margin-top:3px;width:16px;height:16px;cursor:pointer;">
                        <div>
                            <div style="font-weight:600;font-size:13px;color:var(--text);">
                                Masquer les articles en rupture à la vente
                            </div>
                            <div style="font-size:12px;color:var(--text-3);margin-top:2px;">
                                Cochée, un article stockable qui n'a plus de stock sur le point de vente
                                n'apparaît plus à la caisse ni dans la vente pas à pas. Les prestations restent.
                                L'<strong>administrateur</strong> de l'entreprise continue de tout voir.
                            </div>
                        </div>
                    </label>
                    {{-- La remise en pourcentage ou en montant fixe (30/11/2026). --}}
                    @php $modeRemise = old('mode_remise', $entreprise->mode_remise ?? 'pourcentage'); @endphp
                    <div style="margin-top:14px;padding:14px;background:var(--bg3);border-radius:10px;border:1px solid var(--border);">
                        <div style="font-weight:600;font-size:13px;color:var(--text);">Saisie des remises (ventes et achats)</div>
                        <div style="display:flex;gap:18px;flex-wrap:wrap;margin-top:8px;font-size:13px;">
                            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                                <input type="radio" name="mode_remise" value="pourcentage" @checked($modeRemise !== 'montant')> En pourcentage (%)
                            </label>
                            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                                <input type="radio" name="mode_remise" value="montant" @checked($modeRemise === 'montant')> En montant fixe (F CFA)
                            </label>
                        </div>
                        <div style="font-size:12px;color:var(--text-3);margin-top:6px;">
                            En montant fixe, la remise saisie en francs est convertie en taux sur la facture
                            (la FNE attend un pourcentage) ; le montant appliqué s'affiche à côté.
                        </div>
                    </div>
                </div>

                {{-- ── Impression des factures ── --}}
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <span id="impression" style="scroll-margin-top:90px;"></span><i class="fas fa-print" style="color:var(--primary);"></i> Impression des factures
                    </div>
                    <div style="display:flex;flex-direction:column;gap:14px;">
                        {{-- Le solde du client sur ses factures (26/10/2026). --}}
                        <input type="hidden" name="afficher_solde_client_facture" value="0">
                        <label style="display:flex;align-items:flex-start;gap:12px;cursor:pointer;padding:14px;background:var(--bg3);border-radius:10px;border:1px solid var(--border);">
                            <input type="checkbox" name="afficher_solde_client_facture" value="1" id="afficher_solde_client_facture"
                                {{ old('afficher_solde_client_facture', $entreprise->afficher_solde_client_facture ?? false) ? 'checked' : '' }}
                                style="margin-top:3px;width:16px;height:16px;cursor:pointer;">
                            <div>
                                <div style="font-weight:600;font-size:13px;color:var(--text);">
                                    Afficher le solde du client sur les factures
                                </div>
                                <div style="font-size:12px;color:var(--text-3);margin-top:2px;">
                                    Cochée, la facture d'un client connu qui a des restes à payer porte son
                                    <strong>solde antérieur</strong>, le reste de la facture et le <strong>solde cumulé</strong>.
                                    Rien n'est imprimé pour un client de passage ni pour un client à jour.
                                    Ces montants ne sont pas transmis à la DGI.
                                </div>
                            </div>
                        </label>
                        <div class="form-group">
                            <label class="form-label">Pied de page des factures</label>
                            <textarea name="pied_de_page_facture" data-champ-portail="{{ $portailRempli('pied_de_page_facture') ? 1 : 0 }}" @if($verrouPortail('pied_de_page_facture')) readonly title="Repris automatiquement de votre espace FNE" @endif id="piedDePageFactureInput" class="form-control" rows="3"
                                maxlength="248" oninput="majCompteurParametre('piedDePageFacture')"
                                placeholder="Ex: Merci pour votre confiance. Paiement à 30 jours. Pénalités de retard : 1,5% / mois.">{{ old('pied_de_page_facture', $entreprise->pied_de_page_facture) }}</textarea>
                            <small style="color:var(--text-3);font-size:11px;">
                                Ce texte apparaît en bas de chaque facture imprimée et est transmis à la DGI.
                                <span id="piedDePageFactureCompteur">0</span>/248 caractères.
                            </small>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Autres mentions légales</label>
                            <textarea name="facture_autres_mentions" data-champ-portail="{{ $portailRempli('facture_autres_mentions') ? 1 : 0 }}" @if($verrouPortail('facture_autres_mentions')) readonly title="Repris automatiquement de votre espace FNE" @endif id="factureAutresMentionsInput" class="form-control"
                                rows="3" maxlength="248" oninput="majCompteurParametre('factureAutresMentions')"
                                placeholder="Ex: Capital social : 1 000 000 FCFA — Forme juridique : SARL">{{ old('facture_autres_mentions', $entreprise->facture_autres_mentions) }}</textarea>
                            <small style="color:var(--text-3);font-size:11px;">
                                Mentions additionnelles : capital social, forme juridique, etc. Transmises à la DGI.
                                <span id="factureAutresMentionsCompteur">0</span>/248 caractères.
                            </small>
                            <script>
                                function majCompteurParametre(prefixe) {
                                    const champ = document.getElementById(prefixe + 'Input');
                                    const compteur = document.getElementById(prefixe + 'Compteur');
                                    if (champ && compteur) compteur.textContent = champ.value.length;
                                }
                                document.addEventListener('DOMContentLoaded', function () {
                                    majCompteurParametre('piedDePageFacture');
                                    majCompteurParametre('factureAutresMentions');
                                });
                            </script>
                        </div>
                    </div>
                </div>

                {{-- Prévisualisation résumé --}}
                <div class="card" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                        <i class="fas fa-eye" style="color:var(--primary);"></i> Récapitulatif actuel
                    </div>
                    <div style="display:flex;flex-direction:column;gap:8px;font-size:13px;">
                        @php
                            // Le récapitulatif taisait la forme juridique et
                            // l'IDU, deux informations que la page demande et
                            // qu'on vient justement vérifier ici.
                            $infos = [
                                ['Forme juridique', $entreprise->forme_juridique],
                                ['NCC', $entreprise->ncc],
                                ['Régime', $entreprise->regime_imposition],
                                ['Centre des impôts', $entreprise->centre_impots],
                                ['RCCM', $entreprise->rccm],
                                ['IDU', $entreprise->idu],
                                ['Téléphone', $entreprise->telephone],
                                ['E-mail', $entreprise->email],
                            ];
                        @endphp
                        @foreach($infos as [$label, $valeur])
                            <div
                                style="display:flex;justify-content:space-between;padding:7px 0;border-bottom:0.5px solid var(--border);">
                                <span style="color:var(--text-2);">{{ $label }}</span>
                                <span style="font-weight:600;color:{{ $valeur ? 'var(--text)' : 'var(--text-3)' }};">
                                    {{ $valeur ?? '— Non renseigné —' }}
                                </span>
                            </div>
                        @endforeach
                        @if($entreprise->ref_bancaire)
                            <div
                                style="padding:8px;background:var(--bg3);border-radius:6px;font-size:12px;color:var(--text-2);margin-top:4px;">
                                <strong>Références bancaires :</strong><br>{{ $entreprise->ref_bancaire }}
                            </div>
                        @endif
                    </div>
                </div>

            </div>{{-- /colonne droite --}}

                {{-- ── Procédure de conformité FNE ──
                Ce qui suit n'est pas un rappel decoratif : chaque point
                correspond a un cas ou une facture part chez la DGI avec
                des montants ou des mentions differents de ceux etablis
                ici. On les a tous rencontres a la mise au point. --}}
                <div class="card pleine-largeur" style="padding:24px;">
                    <div
                        style="font-size:12px;font-weight:700;color:var(--text-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;display:flex;align-items:center;gap:8px;">
                        <span id="conformite" style="scroll-margin-top:90px;"></span><i class="fas fa-clipboard-check" style="color:var(--primary);"></i> Procédure à suivre — conformité
                        FNE
                    </div>
                    {{-- La phrase d'introduction disait « Selflow établit vos
                         factures et les certifient directement auprès de la
                         DGI. Les deux doivent dire la même chose. » — reste
                         d'une version où Selflow et la plateforme étaient deux
                         systèmes à tenir d'accord. Depuis, Selflow certifie
                         lui-même ; « les deux » ne désignait plus rien. --}}
                    <p style="font-size:12px;color:var(--text-3);line-height:1.6;margin-bottom:16px;">
                        Selflow établit vos factures et les envoie lui-même à la plateforme de la
                        DGI, qui les certifie. Ce que vous renseignez ici part avec elles : ces six
                        points sont ceux qui, négligés, font revenir une pièce certifiée
                        <strong>différente de celle que vous avez établie</strong> — ou pas de pièce
                        du tout.
                    </p>

                    @php
                        // Chaque point porte son motif : sans lui, l'utilisateur
                        // n'a aucun moyen de juger de ce qu'il risque a le negliger.
                        //
                        // `fait` valait `null` sur cinq points des six : la liste
                        // affichait cinq pastilles numerotees, indiscernables
                        // d'un travail non fait, alors que rien n'avait ete
                        // verifie. Ce qui se verifie porte maintenant sa coche ;
                        // ce qui ne se verifie pas d'ici le dit, plutot que de
                        // laisser croire a un manquement.
                        $sitesNommes = $entreprise->pointsDeVente()->count();
                        $clientsAvecNcc = \App\Modules\Admin\Modeles\Client::where('entreprise_id', $entreprise->id)
                            ->whereNotNull('ncc')->where('ncc', '!=', '')->count();
                        $tauxHorsBareme = \App\Modules\Admin\Modeles\Produit::where('entreprise_id', $entreprise->id)
                            ->selectionnables()
                            ->whereNotNull('taux_tva')
                            ->whereNotIn('taux_tva', \App\Modules\Admin\Modeles\Produit::TAUX_TVA_DGI)
                            ->count();

                        $etapesConformite = [
                            [
                                'titre' => 'Renseigner l\'identité fiscale complète',
                                'texte' => 'NCC, régime d\'imposition, RCCM et centre des impôts. Le NCC identifie votre entreprise auprès de la plateforme : sans lui, aucune facture n\'est certifiée.',
                                'fait' => !empty($entreprise->ncc) && !empty($entreprise->regime_imposition) && !empty($entreprise->rccm),
                                'constat' => null,
                            ],
                            [
                                'titre' => 'Nommer les points de vente à l\'identique',
                                'texte' => 'Le nom saisi dans Selflow est transmis tel quel à la plateforme, qui refuse la facture s\'il ne correspond à aucun point de vente déclaré sur votre espace.',
                                // On sait compter les sites ; on ne peut pas lire
                                // les noms declares chez la DGI — l'API ne les
                                // expose pas. Le point reste donc a verifier a la
                                // main, et le dire vaut mieux que le taire.
                                'fait' => null,
                                'constat' => $sitesNommes === 1
                                    ? 'Un point de vente déclaré ici. Vérifiez qu\'il porte le même nom sur votre espace FNE.'
                                    : $sitesNommes . ' points de vente déclarés ici. Vérifiez que chacun porte le même nom sur votre espace FNE.',
                            ],
                            [
                                'titre' => 'N\'utiliser que les taux de TVA du barème DGI',
                                'texte' => '18 %, 9 % ou 0 %. La plateforme ne reçoit pas un pourcentage mais un code, et applique le taux attaché à ce code : un taux intermédiaire — 5 % par exemple — serait taxé à 18 % sur la facture certifiée.',
                                'fait' => $tauxHorsBareme === 0,
                                'constat' => $tauxHorsBareme === 0
                                    ? 'Aucun article hors barème dans votre catalogue.'
                                    : $tauxHorsBareme . ' article(s) portent un taux que la plateforme ne sait pas représenter.',
                            ],
                            [
                                'titre' => 'Saisir le NCC des clients professionnels',
                                'texte' => 'Une facture B2B sans NCC client est rejetée par la plateforme. Sans NCC, la vente relève du B2C — ce qui est juste pour un particulier, et faux pour une entreprise.',
                                // Aucun moyen de savoir lesquels de vos clients
                                // sont des professionnels : la fiche ne porte pas
                                // la distinction. On compte ce qu'on sait compter.
                                'fait' => null,
                                'constat' => $clientsAvecNcc . ' de vos clients portent un NCC.',
                            ],
                            [
                                'titre' => 'Signaler un écart avec les options de votre espace FNE',
                                'texte' => 'Le timbre de quittance et le bordereau d\'achat agricole se règlent sur la plateforme, et le système de la DGI ne permet pas de les lire. L\'état affiché plus bas est celui que votre administrateur Selflow y a constaté : s\'il ne correspond plus, signalez-le — vous encaisseriez un timbre que la plateforme ne retiendra pas.',
                                'fait' => null,
                                'constat' => 'Timbre de quittance : ' . ($entreprise->timbre_quittance ? 'appliqué' : 'non appliqué')
                                    . ' · Normalisation : ' . (($entreprise->normalisation_auto_factures ?? true) ? 'automatique' : 'manuelle') . '.',
                            ],
                            [
                                'titre' => 'Surveiller le solde de stickers',
                                'texte' => 'La certification consomme un sticker par pièce. À zéro, plus rien n\'est normalisé. Le solde figure sur la page Gestion FNE, tel que la plateforme l\'a renvoyé à la dernière certification.',
                                'fait' => null,
                                'constat' => 'Vous serez alerté à ' . (int) ($entreprise->sticker_solde_alerte ?? 5) . ' sticker(s) restants.',
                            ],
                        ];
                    @endphp

                    {{-- Sur une demi-largeur, les six points formaient une
                         colonne de texte longue de deux écrans, et la moitié
                         droite de la page restait vide. La carte prend toute
                         la largeur : les points tiennent sur deux colonnes et
                         le barème du timbre occupe la place laissée libre. --}}
                    <div class="conformite-corps">
                        <ol class="conformite-etapes">
                        @foreach($etapesConformite as $etape)
                            @php
                                // Trois états, et non deux : vérifié, à corriger,
                                // et « nous ne pouvons pas le vérifier d'ici ».
                                // Confondre les deux derniers sous une même
                                // pastille grise faisait passer six points pour
                                // autant de travaux en retard.
                                $couleurs = match ($etape['fait']) {
                                    true  => ['fond' => '#d1fae5', 'bord' => '#6ee7b7', 'encre' => '#047857'],
                                    false => ['fond' => '#fef3c7', 'bord' => '#fcd34d', 'encre' => '#b45309'],
                                    default => ['fond' => 'var(--bg3)', 'bord' => 'var(--border)', 'encre' => 'var(--text-3)'],
                                };
                            @endphp
                            <li style="display:flex;gap:12px;align-items:flex-start;">
                                <span
                                    style="flex-shrink:0;width:22px;height:22px;border-radius:50%;background:{{ $couleurs['fond'] }};border:1px solid {{ $couleurs['bord'] }};display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:{{ $couleurs['encre'] }};margin-top:1px;">
                                    @if($etape['fait'] === true)
                                        <i class="fas fa-check" style="font-size:9px;"></i>
                                    @elseif($etape['fait'] === false)
                                        <i class="fas fa-exclamation" style="font-size:9px;"></i>
                                    @else
                                        {{ $loop->iteration }}
                                    @endif
                                </span>
                                <div>
                                    <div style="font-weight:600;font-size:13px;color:var(--text);">
                                        {{ $etape['titre'] }}
                                        @if($etape['fait'] === null)
                                            <span style="font-size:10px;font-weight:600;color:var(--text-3);text-transform:none;letter-spacing:0;">
                                                — à vérifier sur votre espace FNE
                                            </span>
                                        @endif
                                    </div>
                                    <div style="font-size:12px;color:var(--text-3);line-height:1.6;margin-top:2px;">
                                        {{ $etape['texte'] }}</div>
                                    @if($etape['constat'])
                                        <div style="font-size:11.5px;color:{{ $couleurs['encre'] }};line-height:1.5;margin-top:4px;font-weight:600;">
                                            {{ $etape['constat'] }}
                                        </div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>

                    <div
                        style="padding:12px 14px;background:#fffbeb;border:1px solid #fcd34d;border-radius:8px;font-size:12px;color:#92400e;line-height:1.6;">
                        <strong><i class="fas fa-scale-balanced"></i> Droit de timbre de quittance</strong> —
                        barème de l'article 873 du Code général des impôts, appliqué aux règlements
                        en espèces. Il est dû par le client (article 875) : vous le collectez pour l'État.
                        <div
                            style="margin-top:8px;display:grid;grid-template-columns:1fr auto;gap:2px 16px;font-family:ui-monospace,monospace;font-size:11px;">
                            <span>0 – 5 000</span><span style="text-align:right;">0 F</span>
                            <span>5 001 – 100 000</span><span style="text-align:right;">100 F</span>
                            <span>100 001 – 500 000</span><span style="text-align:right;">500 F</span>
                            <span>500 001 – 1 000 000</span><span style="text-align:right;">1 000 F</span>
                            <span>1 000 001 – 5 000 000</span><span style="text-align:right;">2 000 F</span>
                            <span>au-delà de 5 000 000</span><span style="text-align:right;">5 000 F</span>
                        </div>
                        <div style="margin-top:8px;">
                            Ni les avoirs ni les bordereaux d'achat n'en relèvent : le timbre frappe
                            la quittance, l'acte qui constate un encaissement.
                        </div>
                    </div>
                    </div>{{-- /corps sur deux colonnes --}}
                </div>
        </div>{{-- /grille --}}

        {{-- Comptabilisation du stock : indépendante du simple suivi physique. --}}
        @php
            $stockComptaActive = (bool) old('comptabilite_stock_active', $entreprise->comptabilite_stock_active ?? true);
            $stockComptaQuotidienne = (bool) old('comptabilite_stock_quotidienne', $entreprise->comptabilite_stock_quotidienne ?? false);
            $stockComptaPeriodeMois = (int) old('comptabilite_stock_periode_mois', $entreprise->comptabilite_stock_periode_mois ?? 3);
        @endphp
        <div class="card pleine-largeur" style="margin-top:22px;padding:22px;border:1px solid var(--border);">
            <span id="stock-comptabilite" style="scroll-margin-top:90px;"></span>
            <div style="font-size:14px;font-weight:700;color:var(--text);display:flex;align-items:center;gap:9px;margin-bottom:10px;">
                <i class="fas fa-boxes-stacked" style="color:var(--primary);"></i>
                Comptabilisation des mouvements de stock
            </div>
            <p style="font-size:12.5px;color:var(--text-2);line-height:1.6;margin-bottom:14px;">
                Le suivi physique du stock continue dans tous les cas. La comptabilisation des mouvements est
                activée par défaut tous les trois mois. Vous pouvez choisir une autre périodicité ou activer
                le traitement quotidien si votre organisation le nécessite.
            </p>

            <input type="hidden" name="comptabilite_stock_active" value="0">
            <label style="display:flex;align-items:center;gap:10px;font-weight:700;font-size:13px;margin-bottom:16px;">
                <input type="checkbox" name="comptabilite_stock_active" value="1" {{ $stockComptaActive ? 'checked' : '' }}>
                Activer les écritures comptables de stock
            </label>

            <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;">
                <div style="padding:14px;border:1px solid var(--border);border-radius:9px;">
                    <input type="hidden" name="comptabilite_stock_quotidienne" value="0">
                    <label style="display:flex;align-items:center;gap:9px;font-size:13px;font-weight:700;">
                        <input type="checkbox" name="comptabilite_stock_quotidienne" value="1" {{ $stockComptaQuotidienne ? 'checked' : '' }}>
                        Comptabilisation quotidienne
                    </label>
                    <div style="font-size:11.5px;color:var(--text-3);margin-top:7px;line-height:1.5;">
                        Une opération de stock agrégée est créée chaque jour, par point de vente.
                    </div>
                </div>
                <div style="padding:14px;border:1px solid var(--border);border-radius:9px;">
                    <label for="comptabilite_stock_periode_mois" style="display:block;font-size:12px;font-weight:700;margin-bottom:7px;">
                        Périodicité si le quotidien n'est pas coché
                    </label>
                    <select id="comptabilite_stock_periode_mois" name="comptabilite_stock_periode_mois" class="form-control">
                        @foreach(range(1, 12) as $mois)
                            <option value="{{ $mois }}" {{ $stockComptaPeriodeMois === $mois ? 'selected' : '' }}>
                                {{ $mois === 1 ? 'Chaque mois' : 'Tous les ' . $mois . ' mois' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="comptabilite_stock_date_debut" style="display:block;font-size:12px;font-weight:700;margin-bottom:7px;">
                        Début de la période de variation
                    </label>
                    <input type="date" id="comptabilite_stock_date_debut" name="comptabilite_stock_date_debut" class="form-control"
                           value="{{ old('comptabilite_stock_date_debut', $entreprise->comptabilite_stock_date_debut?->format('Y-m-d') ?? now()->toDateString()) }}">
                </div>
                <div>
                    <label for="comptabilite_stock_date_fin" style="display:block;font-size:12px;font-weight:700;margin-bottom:7px;">
                        Fin de la période de variation (facultative)
                    </label>
                    <input type="date" id="comptabilite_stock_date_fin" name="comptabilite_stock_date_fin" class="form-control"
                           value="{{ old('comptabilite_stock_date_fin', $entreprise->comptabilite_stock_date_fin?->format('Y-m-d')) }}" placeholder="Aucune date de fin">
                </div>
            </div>
            <div style="font-size:11.5px;color:var(--text-3);margin-top:10px;line-height:1.5;">
                Les périodes échues sont regroupées par site et par comptes de stock/variation. Une période déjà
                comptabilisée n'est jamais rejouée. Les montants et les mouvements physiques ne sont pas modifiés.
            </div>
        </div>

        <div style="display:flex;justify-content:flex-end;margin-top:20px;gap:10px;">
            <a href="{{ route('admin.tableau_de_bord') }}" class="btn btn-outline">Annuler</a>
            <button type="submit" class="btn btn-primary" style="padding:12px 28px;">
                <i class="fas fa-save"></i> Enregistrer les paramètres
            </button>
        </div>
    </form>

    <div class="card" style="margin-top:24px; padding:24px;">
        <div
            style="font-size:14px;font-weight:700;color:var(--text);text-transform:uppercase;letter-spacing:.5px;margin-bottom:20px;display:flex;align-items:center;gap:8px;border-bottom:1px solid var(--border);padding-bottom:10px;">
            <span id="exercices" style="scroll-margin-top:90px;"></span><i class="far fa-calendar-alt" style="color:var(--primary); font-size:16px;"></i> Gestion des Exercices
            Comptables (Périodes)
        </div>

        <div style="display:grid; grid-template-columns: 1fr 2fr; gap:32px; align-items:start;">
            {{-- Formulaire de création d'un exercice --}}
            <div style="background:var(--bg3); border-radius:10px; padding:20px; border:1px solid var(--border);">
                <h3 style="font-size:13px; font-weight:700; margin-bottom:14px; color:var(--primary);"><i
                        class="fas fa-plus"></i> Nouvel Exercice</h3>

                <form method="POST" action="{{ route('admin.entreprise.periodes.creer') }}">
                    @csrf
                    <div class="form-group" style="margin-bottom:14px;">
                        <label class="form-label">Date de début <span style="color:var(--danger)">*</span></label>
                        <input type="date" name="date_debut" class="form-control" required value="{{ date('Y-01-01') }}">
                    </div>

                    <div class="form-group" style="margin-bottom:14px;">
                        <label class="form-label">Date de fin <span style="color:var(--danger)">*</span></label>
                        <input type="date" name="date_fin" class="form-control" required value="{{ date('Y-12-31') }}">
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm" style="width:100%; justify-content:center;">
                        <i class="fas fa-circle-check"></i> Créer l'exercice
                    </button>
                </form>
            </div>

            {{-- Tableau des exercices existants --}}
            <div>
                <h3 style="font-size:13px; font-weight:700; margin-bottom:14px; color:var(--text-2);"><i
                        class="fas fa-list-ul"></i> Exercices enregistrés</h3>
                <div class="table-wrap" style="border:1px solid var(--border);">
                    <table>
                        <thead>
                            <tr>
                                <th>Nom</th>
                                <th>Période</th>
                                <th style="text-align: center;">Statut</th>
                                <th style="text-align: center;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($periodes as $p)
                                <tr>
                                    <td><strong>{{ $p->nom }}</strong></td>
                                    <td>
                                        Du {{ \Carbon\Carbon::parse($p->date_debut)->format('d/m/Y') }}
                                        au {{ \Carbon\Carbon::parse($p->date_fin)->format('d/m/Y') }}
                                    </td>
                                    <td style="text-align: center;">
                                        @if($p->estCloture())
                                            <span class="badge badge-danger"
                                                style="background:#fef2f2; color:#991b1b; border:1px solid #fca5a5;"><i
                                                    class="fas fa-lock"></i> Clôturé</span>
                                        @elseif(session('active_periode_id') == $p->id)
                                            <span class="badge badge-success"><i class="fas fa-circle-check"></i> Sélectionné</span>
                                        @elseif($p->est_active)
                                            <span class="badge badge-info">Actif</span>
                                        @else
                                            <span class="badge badge-gray">Inactif</span>
                                        @endif
                                    </td>
                                    <td style="text-align: center;">
                                        @if($p->estCloture())
                                            <span style="font-size:11px; font-weight:600; color:var(--text-3);">Aucune action</span>
                                        @elseif(session('active_periode_id') == $p->id)
                                            <span style="font-size:11px; font-weight:600; color:var(--success);">Actif en
                                                session</span>
                                        @else
                                            <div style="display:flex; gap:6px; justify-content:center; align-items:center;">
                                                <form method="POST" action="{{ route('admin.periods.switch') }}" style="margin:0;">
                                                    @csrf
                                                    <input type="hidden" name="periode_id" value="{{ $p->id }}">
                                                    <button type="submit" class="btn btn-outline btn-sm"
                                                        style="padding: 4px 8px; font-size:11px;">
                                                        <i class="fas fa-right-from-bracket"></i> Basculer
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.entreprise.periodes.cloturer', $p) }}"
                                                    style="margin:0;">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline btn-sm"
                                                        style="padding: 4px 8px; font-size:11px; color:var(--danger); border-color:var(--danger);">
                                                        <i class="fas fa-lock"></i> Clôturer
                                                    </button>
                                                </form>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" style="text-align: center; color: var(--text-3); padding: 20px 0;">
                                        Aucun exercice enregistré.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- ── LIAISON COMPTAFLOW ──────────────────────────────────────────────

         Cette carte portait un bouton « Lancer la synchronisation test » qui
         annonçait « Synchronisation bidirectionnelle réussie ! Les écritures
         comptables et les statuts des factures ont été synchronisés » sans
         qu'aucun appel ne parte. Elle affichait par ailleurs un statut
         comparé à « Actif » quand le reste du code écrit « active » : le
         voyant restait rouge sur une liaison qui marchait.

         Et le champ de clé, plus haut dans la page, laissait coller la clé
         d'une autre entreprise — la liaison s'ouvrait alors vers ses livres.
         Personne ne saisit plus de clé : on demande, le superadministrateur
         valide, Comptaflow la délivre. --}}
    <div class="card" style="margin-top:24px; padding:24px;">
        <div
            style="font-size:14px;font-weight:700;color:var(--text);text-transform:uppercase;letter-spacing:.5px;margin-bottom:20px;display:flex;align-items:center;gap:8px;border-bottom:1px solid var(--border);padding-bottom:10px;">
            <span id="comptaflow-liaison" style="scroll-margin-top:90px;"></span><i class="fas fa-link" style="color:var(--primary); font-size:16px;"></i> Comptabilité — liaison Comptaflow
        </div>

        @php
            $liee     = $entreprise->liaisonComptaflowActive();
            $enAttente = $entreprise->demandeComptaflowEnAttente();
            $refusee  = $entreprise->comptaflow_demande_statut === \App\Modules\Admin\Modeles\Entreprise::DEMANDE_REFUSEE;
        @endphp

        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:28px; align-items:start;" class="conformite-corps">
            <div>
                <div style="font-size:13px; color:var(--text-2); margin-bottom:16px; line-height:1.6;">
                    Comptaflow est la solution comptable reliée à Selflow. Une fois la liaison
                    ouverte, chaque écriture produite ici — vente, achat, règlement, mouvement de
                    stock — part vers votre dossier comptable au fil de l'eau, avec votre plan
                    comptable, vos journaux et vos tiers.
                    <br><br>
                    <strong>Vous n'avez aucune clé à saisir ni à aller chercher.</strong> Elle est
                    délivrée à votre dossier quand votre demande est validée.
                </div>

                <div style="display:flex; flex-direction:column; gap:10px; font-size:13px;">
                    <div>
                        État :
                        @if($liee)
                            <span class="badge badge-success">Liaison active</span>
                        @elseif($enAttente)
                            <span class="badge badge-warning">Demande en attente de validation</span>
                        @elseif($refusee)
                            <span class="badge badge-danger">Demande refusée</span>
                        @else
                            <span class="badge badge-danger">Aucune liaison</span>
                        @endif
                    </div>
                    @if($liee)
                        <div>Dossier Comptaflow : <strong>#{{ $entreprise->comptaflow_company_id ?? '—' }}</strong></div>
                        <div>Liaison ouverte le :
                            <strong>{{ $entreprise->comptaflow_liee_le?->format('d/m/Y à H:i') ?? '—' }}</strong>
                        </div>
                        <div>Dernier déversement :
                            <strong>{{ $entreprise->comptaflow_last_sync_at?->format('d/m/Y à H:i') ?? 'aucun' }}</strong>
                        </div>
                        {{-- Quatre caractères, et rien de plus : de quoi
                             reconnaître la clé, pas de quoi s'en servir. --}}
                        <div style="color:var(--text-3);">Clé du dossier :
                            <code>{{ $entreprise->indiceCleComptaflow() ?? '••••' }}</code>
                        </div>
                    @elseif($enAttente)
                        <div>Demandée le :
                            <strong>{{ $entreprise->comptaflow_demande_le?->format('d/m/Y à H:i') ?? '—' }}</strong>
                        </div>
                    @endif
                </div>
            </div>

            <div style="background:var(--bg3); border-radius:10px; padding:22px; border:1px solid var(--border);">
                @if($liee)
                    <div style="font-size:13px;color:#065f46;line-height:1.7;">
                        <i class="fas fa-circle-check" style="color:#10b981;"></i>
                        <strong>Tout est en place.</strong> Vos écritures partent d'elles-mêmes.
                    </div>

                    {{-- L'entreprise apprenait qu'elle avait un dossier comptable
                         sans savoir où le consulter, ni avec quels identifiants.
                         Les deux manquaient : l'adresse n'était écrite nulle
                         part, et rien ne disait que le compte est le même. --}}
                    <div style="margin-top:14px;padding:12px 14px;background:#fff;border:1px solid #d1fae5;border-radius:8px;font-size:12.5px;line-height:1.7;">
                        <strong>Vos accès sont les mêmes qu'ici.</strong><br>
                        Identifiant : <strong>{{ Auth::user()->email }}</strong><br>
                        Mot de passe : celui de votre compte Selflow.
                        <div style="margin-top:10px;">
                            <a href="{{ rtrim(config('selflow.comptaflow_app_url'), '/') }}" target="_blank" rel="noopener"
                               class="btn btn-primary btn-sm" style="padding:7px 14px;">
                                <i class="fas fa-arrow-up-right-from-square"></i> Ouvrir ma comptabilité
                            </a>
                        </div>
                    </div>



                    <div id="modal-confirmation-deversement" aria-hidden="true" style="display:none;position:fixed;inset:0;z-index:10050;background:rgba(15,23,42,.58);align-items:center;justify-content:center;padding:20px;">
                        <div role="dialog" aria-modal="true" aria-labelledby="titre-modal-deversement" style="width:min(520px,100%);background:#fff;border-radius:14px;box-shadow:0 24px 70px rgba(0,0,0,.28);padding:22px;color:#1e293b;">
                            <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
                                <i class="fas fa-cloud-arrow-up" style="font-size:22px;color:#0f766e;"></i>
                                <strong id="titre-modal-deversement" style="font-size:17px;">Confirmer le déversement</strong>
                            </div>
                            <p style="margin:0 0 12px;color:#475569;">Avant de lancer le déversement, vérifiez la configuration de votre dossier Comptaflow :</p>
                            <ul style="margin:0 0 14px;padding-left:22px;color:#475569;">
                                <li>le modèle de plan comptable ;</li>
                                <li>le modèle de tiers ;</li>
                                <li>le modèle de journaux.</li>
                            </ul>
                            <p style="margin:0 0 20px;color:#475569;">Cette configuration sert à numéroter les comptes, journaux et tiers. Le transfert continue en arrière-plan : vous pouvez poursuivre votre travail.</p>
                            <div style="display:flex;justify-content:flex-end;gap:9px;">
                                <button type="button" class="btn btn-outline btn-sm" onclick="fermerConfirmationDeversement()">Annuler</button>
                                <button type="button" class="btn btn-primary btn-sm" onclick="confirmerLancementDeversement()"><i class="fas fa-cloud-arrow-up"></i> Lancer le déversement</button>
                            </div>
                        </div>
                    </div>

                    {{-- Les exercices antérieurs (propriétaire, 08/10/2026) : ils
                         se demandent, exercice par exercice, et ne partent
                         qu'une fois accordés par l'administrateur de la
                         plateforme. L'exercice en cours n'attend rien. --}}
                    @php
                        $anneesAnterieures = \App\Modules\Admin\Services\DeversementHistoriqueService::anneesAnterieuresNonDeversees($entreprise);
                        $anneesAccordees   = \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::anneesAccordees($entreprise->id);
                        $anneesDemandees   = \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::anneesEnAttente($entreprise->id);
                        $anneesADemander   = array_values(array_diff($anneesAnterieures, $anneesAccordees, $anneesDemandees));
                    @endphp
                    @if($anneesAnterieures !== [] || $anneesAccordees !== [] || $anneesDemandees !== [])
                    <div id="exercices-anterieurs" style="margin-top:12px;padding:12px 14px;background:#fff;border:1px solid var(--border);border-radius:8px;font-size:12.5px;line-height:1.7;">
                        <strong>Comptabilité des exercices antérieurs</strong><br>
                        <span style="color:var(--text-3);">
                            Les exercices passés partent chez Comptaflow une fois accordés par l'administrateur de la plateforme.
                        </span>
                        @if($anneesAccordees !== [])
                            <div style="margin-top:6px;color:#047857;"><i class="fas fa-circle-check"></i> Accordés : {{ implode(', ', $anneesAccordees) }}</div>
                        @endif
                        @if($anneesDemandees !== [])
                            <div style="margin-top:6px;color:#b45309;"><i class="fas fa-hourglass-half"></i> Demande en attente : {{ implode(', ', $anneesDemandees) }}</div>
                        @endif
                        @if($anneesADemander !== [])
                            <div style="margin-top:8px;" data-exercices-a-demander>
                                @foreach($anneesADemander as $annee)
                                    <label style="display:inline-flex;align-items:center;gap:5px;margin-right:12px;font-weight:600;">
                                        <input type="checkbox" value="{{ $annee }}" data-exercice-anterieur> {{ $annee }}
                                    </label>
                                @endforeach
                                <div style="margin-top:8px;">
                                    <button type="button" onclick="demanderExercicesAnterieurs(this)" class="btn btn-outline btn-sm" style="padding:7px 14px;">
                                        <i class="fas fa-paper-plane"></i> Demander ces exercices
                                    </button>
                                </div>
                                <div id="retour-exercices" style="display:none;margin-top:8px;font-size:12px;"></div>
                            </div>
                        @endif
                    </div>
                    @endif

                    <div style="margin-top:12px;font-size:11.5px;color:var(--text-3);line-height:1.6;">
                        Pour délier ce dossier, écrivez au support : la clé doit être révoquée
                        des deux côtés le même jour.
                    </div>
                @elseif($enAttente)
                    <div style="font-size:13px;color:#92400e;line-height:1.7;">
                        <i class="fas fa-hourglass-half"></i>
                        <strong>Votre demande est enregistrée.</strong> Elle est vérifiée avant
                        qu'un livre s'ouvre à votre nom : identité fiscale, NCC, RCCM. Vous
                        n'avez rien d'autre à faire — la liaison se fera seule.
                    </div>
                @else
                    @if($refusee && $entreprise->comptaflow_refus_motif)
                        <div style="font-size:12.5px;color:#991b1b;background:#fee2e2;border:1px solid #fca5a5;border-radius:8px;padding:10px 12px;margin-bottom:14px;line-height:1.6;">
                            <strong>Demande précédente refusée :</strong>
                            {{ $entreprise->comptaflow_refus_motif }}
                        </div>
                    @endif
                    <p style="font-size:13px;color:var(--text-2);line-height:1.6;margin-bottom:16px;">
                        Demandez l'ouverture d'un dossier comptable. Les informations déjà
                        renseignées sur cette page suffisent ; rien ne vous sera redemandé.
                    </p>
                    <form method="POST" action="{{ route('admin.entreprise.comptaflow.demander') }}" style="margin:0;">
                        @csrf
                        {{-- Plus d'un exercice : cocher ceux à déverser (16/10/2026). --}}
                        @php
                            $exercicesSelflow = \App\Modules\Admin\Services\LiaisonComptaflowService::exercicesParEntreprise($entreprise->id)[$entreprise->id] ?? [];
                        @endphp
                        @if(count($exercicesSelflow) > 1)
                            <div style="margin-bottom:14px; padding:12px 14px; background:#fff; border:1px solid var(--border); border-radius:8px; font-size:12.5px; line-height:1.7;">
                                <strong>Exercices à déverser dans Comptaflow</strong><br>
                                @foreach($exercicesSelflow as $annee)
                                    <label style="display:inline-flex; align-items:center; gap:5px; margin-right:14px; font-weight:600;">
                                        @if($annee >= (int) now()->year)
                                            <input type="checkbox" checked disabled> {{ $annee }} <small style="color:var(--text-3); font-weight:400;">(en cours)</small>
                                        @else
                                            <input type="checkbox" name="annees[]" value="{{ $annee }}"> {{ $annee }}
                                        @endif
                                    </label>
                                @endforeach
                                <div style="color:var(--text-3); font-size:11.5px;">L'exercice en cours part toujours ; les exercices antérieurs sont accordés à la validation.</div>
                            </div>
                        @endif
                        <button type="submit" class="btn btn-primary" style="padding:10px 22px;font-weight:700;gap:8px;">
                            <i class="fas fa-link"></i> Demander la liaison Comptaflow
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    {{-- ── STATUT FNE (DGI) — Lecture seule, la clé n'est jamais affichée ici ── --}}
    <div class="card" style="margin-top:24px; padding:24px;">
        <div
            style="font-size:14px;font-weight:700;color:var(--text);text-transform:uppercase;letter-spacing:.5px;margin-bottom:20px;display:flex;align-items:center;gap:8px;border-bottom:1px solid var(--border);padding-bottom:10px;">
            <span id="statut-fne" style="scroll-margin-top:90px;"></span><i class="fas fa-key" style="color:var(--primary); font-size:16px;"></i> FNE — Facture Normalisée Électronique
            (DGI)
        </div>

        <div style="display:grid; grid-template-columns: 1fr 2fr; gap:32px; align-items:center;">
            <div>
                <div style="font-size:13px; color:var(--text-2); margin-bottom:14px; line-height:1.5;">
                    La normalisation électronique des factures auprès de la DGI nécessite une clé propre à votre entreprise.
                    Pour des raisons de sécurité, cette clé n'est ni affichée ni modifiable ici — seul le support Selflow
                    peut la configurer, sur la base de la clé que vous recevez de la DGI.
                </div>

                <div style="display:flex; flex-direction:column; gap:10px; font-size:13px;">
                    <div>
                        Statut :
                        @php
                            $fneBadgeClasse = match ($fneStatut['statut']) {
                                'validee' => 'badge-success',
                                'test' => 'badge-warning',
                                default => 'badge-danger',
                            };
                        @endphp
                        <span id="fne-status-badge" class="badge {{ $fneBadgeClasse }}">{{ $fneStatut['label'] }}</span>
                    </div>
                    <div>
                        Dernière vérification :
                        <strong
                            id="fne-last-check">{{ $fneStatut['derniere_verification'] ? \Carbon\Carbon::parse($fneStatut['derniere_verification'])->format('d/m/Y \à H:i:s') : 'Jamais vérifié' }}</strong>
                    </div>
                    @if($fneStatut['statut'] === 'non_configure')
                        <div
                            style="color:#92400e; background:#fffbeb; border:1px solid #fcd34d; border-radius:8px; padding:10px 12px; margin-top:4px;">
                            <i class="fas fa-circle-info"></i> Aucune clé FNE n'est encore configurée. Contactez le support
                            Selflow pour lancer la demande auprès de la DGI.
                        </div>
                    @elseif($fneStatut['statut'] === 'test')
                        <div
                            style="color:#92400e; background:#fffbeb; border:1px solid #fcd34d; border-radius:8px; padding:10px 12px; margin-top:4px;">
                            <i class="fas fa-flask"></i> Vous êtes en phase de test DGI. Les factures normalisées ne sont pas
                            encore fiscalement définitives.
                        </div>
                    @endif
                </div>
            </div>

            <div
                style="background:var(--bg3); border-radius:10px; padding:24px; border:1px solid var(--border); text-align:center;">
                <p style="font-size:13px; font-weight:600; margin-bottom:16px; color:var(--text-1);">Vérifier la
                    joignabilité du serveur DGI</p>

                <div id="fne-feedback"
                    style="display:none; padding:12px; border-radius:8px; font-size:13px; margin-bottom:16px; text-align:left; font-weight:500;">
                </div>

                <button type="button" id="btn-fne-test" onclick="testerConnexionFne()" class="btn btn-primary"
                    style="margin:0 auto; padding:10px 24px; font-weight:700; gap:8px;" {{ $fneStatut['statut'] === 'non_configure' ? 'disabled' : '' }}>
                    <i class="fas fa-satellite-dish"></i> Tester la connexion
                </button>
                <span id="fne-loader" style="display:none; font-size:13px; color:var(--text-3); font-weight:600;">
                    <i class="fas fa-spinner fa-spin" style="color:var(--primary); margin-right:8px;"></i> Test en cours...
                </span>
            </div>
        </div>
    </div>

    <script>
        function testerConnexionFne() {
            const btn = document.getElementById('btn-fne-test');
            const loader = document.getElementById('fne-loader');
            const feedback = document.getElementById('fne-feedback');
            const lastCheck = document.getElementById('fne-last-check');

            btn.style.display = 'none';
            loader.style.display = 'inline-flex';
            feedback.style.display = 'none';

            fetch("{{ route('admin.entreprise.fne.tester_connexion') }}", {
                method: "POST",
                headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": "{{ csrf_token() }}" }
            })
                .then(response => response.json())
                .then(data => {
                    btn.style.display = 'inline-flex';
                    loader.style.display = 'none';
                    feedback.style.display = 'block';

                    if (data.success) {
                        feedback.style.background = '#d1fae5';
                        feedback.style.border = '1px solid #6ee7b7';
                        feedback.style.color = '#065f46';
                    } else {
                        feedback.style.background = '#fee2e2';
                        feedback.style.border = '1px solid #fca5a5';
                        feedback.style.color = '#991b1b';
                    }
                    feedback.innerHTML = data.message;
                    lastCheck.textContent = new Date().toLocaleString('fr-FR');
                })
                .catch(() => {
                    btn.style.display = 'inline-flex';
                    loader.style.display = 'none';
                    feedback.style.display = 'block';
                    feedback.style.background = '#fee2e2';
                    feedback.style.border = '1px solid #fca5a5';
                    feedback.style.color = '#991b1b';
                    feedback.innerHTML = "Une erreur réseau s'est produite lors du test.";
                });
        }
    </script>
<script>
/**
 * Lancer le deversement de l'historique vers Comptaflow.
 *
 * La confirmation avertit de ce qui compte : **la configuration de Comptaflow
 * s'applique**, et c'est celle qui est en place au moment du deversement. La
 * verifier apres coup ne rattraperait rien -- les numeros seront deja poses.
 */
var deversementPolling = null;
var deversementEnCoursDeLecture = false;

function formaterMotifDeversement(motif) {
    var texte = String(motif || 'Motif non communiqué par Comptaflow.');
    var debut = texte.indexOf('{');
    if (debut >= 0) {
        try {
            var donnees = JSON.parse(texte.slice(debut));
            if (Array.isArray(donnees.refus) && donnees.refus.length) {
                texte = Array.from(new Set(donnees.refus.map(String))).join(' ; ');
                if (/journal.{0,20}inconnu/i.test(texte)) {
                    texte += '. Vérifiez que les codes journaux concernés existent et sont actifs dans Comptaflow.';
                }
                return texte;
            }
            if (donnees.message) return String(donnees.message);
        } catch (e) {
            // Les anciens motifs non JSON restent affichés tels quels.
        }
    }
    return texte.replace(/\\u([0-9a-fA-F]{4})/g, function (_, code) {
        return String.fromCharCode(parseInt(code, 16));
    });
}

// Le minuteur du transfert (24/11/2026) : temps écoulé qui avance, temps
// restant qui décompte, chaque seconde, entre deux relevés de l'état.
var __chronoDeversement = null, __tickDeversement = null;
function minuteurDeversement(chrono, repriseAuto) {
    var zone = document.getElementById('devers-chrono');
    if (!zone) return;
    if (!chrono) { zone.style.display = 'none'; clearInterval(__tickDeversement); __tickDeversement = null; return; }
    __chronoDeversement = { recu: Date.now(), ecoule: chrono.ecoule, reste: chrono.reste_estime, cadence: chrono.secondes_par_operation, faites: chrono.faites, repriseAuto: !!repriseAuto };
    var mmss = function (s) { s = Math.max(0, Math.round(s)); var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60; return (h ? h + ' h ' : '') + String(m).padStart(2, '0') + ':' + String(x).padStart(2, '0'); };
    var dessiner = function () {
        var c = __chronoDeversement; if (!c) return;
        var passe = (Date.now() - c.recu) / 1000;
        zone.style.display = 'block';
        zone.innerHTML = '<i class="fas fa-stopwatch"></i> Écoulé ' + mmss(c.ecoule + passe)
            + ' &nbsp;·&nbsp; <i class="fas fa-hourglass-half"></i> Reste estimé ' + mmss(c.reste - passe)
            + ' &nbsp;·&nbsp; ≈ ' + c.cadence + ' s par opération' + (c.faites ? ' (' + c.faites + ' reçue(s) depuis le départ)' : '')
            + (c.repriseAuto ? '<br><span style="font-weight:500;color:#475569;">Des opérations attendaient sans envoi : elles viennent d’être remises en file.</span>' : '');
    };
    dessiner();
    if (!__tickDeversement) __tickDeversement = setInterval(dessiner, 1000);
}

function afficherEtatDeversement(etat) {
    if (!etat) return;
    document.getElementById('devers-total').textContent = etat.total ?? 0;
    document.getElementById('devers-recues').textContent = etat.recues ?? 0;
    document.getElementById('devers-restantes').textContent = etat.restantes ?? 0;
    document.getElementById('devers-echecs').textContent = etat.en_echec ?? 0;
    document.getElementById('devers-pourcentage').textContent = (etat.progression ?? 0) + ' %';
    document.getElementById('devers-barre').style.width = Math.max(0, Math.min(100, etat.progression ?? 0)) + '%';
    document.getElementById('devers-encours').textContent = (etat.en_cours ?? 0) + ' opération(s) en cours';
    minuteurDeversement(etat.chrono || null, etat.reprise_auto);

    var message = document.getElementById('deversement-message');
    if ((etat.total ?? 0) === 0) {
        message.textContent = 'Aucune opération autorisée à déverser pour le moment.';
        message.style.color = '#64748b';
    } else if ((etat.en_echec ?? 0) > 0) {
        message.textContent = (etat.en_echec) + ' opération(s) en échec. Consultez les motifs ci-dessous ; le transfert n’est pas terminé.'
            + ((etat.file && etat.file.bloquee) ? ' Par ailleurs, ' + etat.en_cours + ' opération(s) attendent depuis ' + etat.file.plus_ancienne_minutes + ' min dans la file du serveur, qui n’avance pas : le planificateur (cron « php artisan schedule:run ») ne tourne pas.' : '');
        message.style.color = '#b91c1c';
    } else if ((etat.restantes ?? 0) === 0) {
        message.textContent = '✓ Déversement terminé : toutes les opérations autorisées sont reçues par Comptaflow.';
        message.style.color = '#047857';
    } else if ((etat.en_cours ?? 0) > 0 && etat.file && etat.file.bloquee) {
        // 23/11/2026 : les envois attendent dans la file du serveur, que rien ne traite.
        message.textContent = etat.en_cours + ' opération(s) attendent depuis ' + etat.file.plus_ancienne_minutes + ' min dans la file du serveur, qui n’avance pas : le planificateur (tâche cron « php artisan schedule:run », chaque minute) ne tourne pas. Rien n’est encore parti vers Comptaflow.';
        message.style.color = '#b91c1c';
    } else if ((etat.en_cours ?? 0) > 0) {
        message.textContent = 'Déversement en arrière-plan : ' + etat.recues + ' opération(s) reçue(s), ' + etat.restantes + ' restante(s).';
        message.style.color = '#1d4ed8';
    } else {
        message.textContent = etat.restantes + ' opération(s) restent à traiter. La file les prendra dès que le worker sera disponible.';
        message.style.color = '#c2410c';
    }

    // 24/11/2026 : Comptaflow sur une autre année que Selflow. Le motif est
    // dit en clair dans une boîte qui s'efface, une fois par affichage.
    if (!window.__exerciceComptaflowSignale && etat.erreurs && etat.erreurs.length) {
        var motifExercice = etat.erreurs.map(function (e) { return e.motif || ''; }).find(function (m) { return /exercices ne se recouvrent pas/i.test(m); });
        if (motifExercice && window.selflowToast) {
            var annees = (motifExercice.match(/(\d{2}\/\d{2}\/)(\d{4})/g) || []).map(function (d) { return d.slice(-4); });
            var anneeSelflow = annees[0] || '', anneeComptaflow = annees[2] || '';
            window.selflowToast({
                type: 'erreur',
                titre: 'Comptaflow est sur une autre année',
                message: 'Veuillez sélectionner l’exercice ' + (anneeSelflow || 'en cours') + ' dans Comptaflow (Gérer les exercices › par défaut)'
                    + (anneeComptaflow ? ' : Comptaflow travaille actuellement sur ' + anneeComptaflow + '.' : '.')
                    + ' Puis cliquez sur « Relancer les échecs ».',
                duree: 8000
            });
            window.__exerciceComptaflowSignale = true;
        }
    }

    var erreurs = document.getElementById('devers-erreurs');
    var retry = document.getElementById('btn-reessayer-deversement');
    if (etat.erreurs && etat.erreurs.length) {
        erreurs.style.display = 'block';
        erreurs.innerHTML = '<strong>Opérations en échec :</strong><ul style="margin:5px 0 0;padding-left:18px;">'
            + etat.erreurs.map(function (e) {
                return '<li>Opération #' + Number(e.operation_id) + ' — '
                    + formaterMotifDeversement(e.motif).replace(/[&<>"']/g, function (c) {
                        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
                    }) + '</li>';
            }).join('') + '</ul>';
        retry.style.display = 'inline-flex';
    } else {
        erreurs.style.display = 'none';
        erreurs.textContent = '';
        retry.style.display = 'none';
    }
}

function actualiserEtatDeversementComptaflow() {
    if (deversementEnCoursDeLecture) return;
    deversementEnCoursDeLecture = true;
    fetch(@json(route('admin.entreprise.comptaflow.deversement.etat')), {
        headers: {'Accept': 'application/json'},
        cache: 'no-store'
    })
    .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
    .then(function (d) { if (d.success) afficherEtatDeversement(d.etat); })
    .catch(function () {
        document.getElementById('deversement-message').textContent = 'Impossible d’actualiser le suivi. Le traitement en arrière-plan continue.';
    })
    .finally(function () { deversementEnCoursDeLecture = false; });
}

function afficherRetourDeversement(message, success) {
    var retour = document.getElementById('retour-deversement');
    retour.style.display = 'block';
    var couleur = success === true ? ['#f0fdf4','#86efac','#15803d'] : (success === 'info' ? ['#eff6ff','#bfdbfe','#1d4ed8'] : ['#fef2f2','#fca5a5','#991b1b']);
    retour.style.background = couleur[0];
    retour.style.border = '1px solid ' + couleur[1];
    retour.style.color = couleur[2];
    retour.textContent = message;
}

function ouvrirConfirmationDeversement() {
    var modal = document.getElementById('modal-confirmation-deversement');
    modal.style.display = 'flex';
    modal.setAttribute('aria-hidden', 'false');
}
function fermerConfirmationDeversement() {
    var modal = document.getElementById('modal-confirmation-deversement');
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden', 'true');
}
function lancerLeDeversementComptaflow() {
    ouvrirConfirmationDeversement();
}
function confirmerLancementDeversement() {
    fermerConfirmationDeversement();
    var bouton = document.getElementById('btn-deverser-tout');
    bouton.disabled = true;
    bouton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mise en file…';
    afficherRetourDeversement('Demande envoyée au serveur. Préparation du transfert en arrière-plan…', null);

    fetch(@json(route('admin.entreprise.comptaflow.deverser')), {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json'
        }
    })
    .then(function (r) { return r.json().then(function (d) { return {ok:r.ok,d:d}; }); })
    .then(function (res) {
        var ok = res.ok && res.d.success;
        afficherRetourDeversement(
            res.d.message || (ok ? 'La demande de déversement a été mise en file.' : 'Le serveur a refusé la demande de déversement.'),
            ok ? 'info' : false
        );
        if (window.selflowToast) {
            window.selflowToast({ type: ok ? 'succes' : 'erreur', titre: ok ? 'Déversement lancé' : 'Déversement refusé',
                message: res.d.message || (ok ? 'La demande a été mise en file.' : 'Le serveur a refusé la demande.'), duree: 6000 });
        }
        actualiserEtatDeversementComptaflow();
    })
    .catch(function () { afficherRetourDeversement('Impossible de joindre le serveur. Vérifiez la connexion puis réessayez.', false); })
    .finally(function () {
        bouton.disabled = false;
        bouton.innerHTML = '<i class="fas fa-cloud-arrow-up"></i> Lancer / reprendre le déversement';
    });
}

function relancerEchecsComptaflow() {
    // 24/11/2026 : le clic se voit (sablier, bouton grisé), le cadre rouge
    // s'efface aussitôt, et un message en bas dit ce qui a été relancé.
    var bouton = document.getElementById('btn-reessayer-deversement');
    if (bouton.disabled) return;
    var libelle = bouton.innerHTML;
    bouton.disabled = true;
    bouton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Relance…';
    var erreurs = document.getElementById('devers-erreurs');
    var cadreAvant = erreurs.innerHTML;
    erreurs.style.transition = 'opacity .3s';
    erreurs.style.opacity = '0';
    setTimeout(function () { erreurs.style.display = 'none'; erreurs.style.opacity = '1'; }, 300);
    fetch(@json(route('admin.entreprise.comptaflow.deversement.reessayer')), {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json'
        }
    })
    .then(function (r) { return r.json().then(function (d) { return {ok:r.ok,d:d}; }); })
    .then(function (res) {
        var ok = res.ok && res.d.success;
        if (window.selflowToast) {
            window.selflowToast({
                type: ok ? 'succes' : 'erreur',
                titre: ok ? 'Échecs relancés' : 'Relance refusée',
                message: res.d.message || (ok ? 'Les opérations repartent vers Comptaflow.' : 'Le serveur a refusé la relance.'),
                duree: 6000
            });
        }
        if (!ok) {
            erreurs.innerHTML = cadreAvant;
            erreurs.style.display = 'block';
        }
        if (res.d.etat) { afficherEtatDeversement(res.d.etat); } else { actualiserEtatDeversementComptaflow(); }
    })
    .catch(function () {
        erreurs.innerHTML = cadreAvant;
        erreurs.style.display = 'block';
        if (window.selflowToast) window.selflowToast({ type: 'erreur', titre: 'Serveur injoignable', message: 'La relance n’a pas pu être envoyée. Réessayez.' });
    })
    .finally(function () { bouton.disabled = false; bouton.innerHTML = libelle; });
}

document.addEventListener('DOMContentLoaded', function () {
    if (!document.getElementById('bloc-deversement-comptaflow')) return;
    actualiserEtatDeversementComptaflow();
    deversementPolling = window.setInterval(actualiserEtatDeversementComptaflow, 3000);
});
</script>


<script>
// Compte FNE (propriétaire, 08/10/2026) : le choix ouvre son volet, et
// « J'ai déjà un compte » grise ce que l'espace FNE fournira de lui-même.
(function () {
    var bloc = document.querySelector('[data-bloc-compte-fne]');
    if (!bloc) return;
    var champs = document.querySelectorAll('[data-champ-portail]');
    // Sans relevé du portail, rien ne se grise : les champs resteraient vides.
    var releve = @json($releveFneDisponible ?? false);

    function appliquer(choix) {
        bloc.querySelectorAll('[data-volet-fne]').forEach(function (v) {
            v.style.display = v.dataset.voletFne === choix ? 'block' : 'none';
        });
        champs.forEach(function (c) {
            if (choix === 'oui' && releve && c.dataset.champPortail === '1') {
                c.setAttribute('readonly', 'readonly');
                c.title = 'Repris automatiquement de votre espace FNE';
            } else {
                c.removeAttribute('readonly');
                c.removeAttribute('title');
            }
        });
    }

    bloc.querySelectorAll('[data-choix-fne]').forEach(function (radio) {
        radio.addEventListener('change', function () { appliquer(radio.dataset.choixFne); });
    });
})();
</script>


<script>
function demanderExercicesAnterieurs(bouton) {
    var annees = Array.from(document.querySelectorAll('[data-exercice-anterieur]:checked')).map(function (c) { return c.value; });
    var retour = document.getElementById('retour-exercices');
    if (!annees.length) { retour.style.display = 'block'; retour.style.color = '#b91c1c'; retour.textContent = 'Cochez au moins un exercice.'; return; }
    bouton.disabled = true;
    fetch(@json(route('admin.entreprise.comptaflow.exercices_anterieurs')), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                   'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify({ annees: annees })
    })
    .then(function (r) { return r.json().catch(function () { return { message: 'Réponse illisible (' + r.status + ').' }; }); })
    .then(function (d) {
        retour.style.display = 'block';
        retour.style.color = d.success ? '#047857' : '#b91c1c';
        retour.textContent = d.message || (d.errors ? Object.values(d.errors)[0][0] : 'Erreur.');
        if (d.success) setTimeout(function () { location.reload(); }, 1500);
    })
    .finally(function () { bouton.disabled = false; });
}
</script>


<script>
// 24/11/2026 : relancer le relevé de la fiche FNE depuis les paramètres.
function releverFicheFne(btn) {
    if (btn.disabled) return;
    var html = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Lancement…';
    fetch(@json(route('admin.entreprise.parametres.relever-fiche')), {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' }
    }).then(function (r) { return r.json(); }).then(function (d) {
        if (window.selflowToast) window.selflowToast({ type: d.ok ? 'succes' : 'erreur', titre: d.ok ? 'Relevé lancé' : 'Relevé non lancé', message: d.message, duree: 7000 });
        btn.innerHTML = d.ok ? '<i class="fas fa-check"></i> Lancé' : html;
        if (!d.ok) btn.disabled = false;
    }).catch(function () {
        btn.disabled = false; btn.innerHTML = html;
        if (window.selflowToast) window.selflowToast({ type: 'erreur', titre: 'Erreur', message: 'Le relevé n\'a pas pu être lancé.' });
    });
}
</script>
@endsection