<?php

namespace App\Modules\Admin\Controleurs;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\BrouillonVente;
use App\Modules\Admin\Modeles\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Les brouillons de vente (24/11/2026, propriétaire) : on prépare la vente,
 * on l'enregistre sans facturer ; « Passer en facture » la rouvre dans
 * l'écran de vente, où on la modifie et la valide.
 */
class BrouillonVenteControleur extends Controller
{
    public function index(): View
    {
        return view('admin::ventes.brouillons', [
            'brouillons' => BrouillonVente::with(['utilisateur:id,nom,prenom', 'pointDeVente:id,nom'])
                ->where('entreprise_id', Auth::user()->entreprise_id)
                ->when(Auth::user()->estAffecteAUnSite(), fn ($q) => $q->where('point_de_vente_id', Auth::user()->point_de_vente_id))
                ->latest('updated_at')->get(),
        ]);
    }

    public function enregistrer(Request $request): RedirectResponse
    {
        $panier = json_decode((string) $request->input('panier_json', '{}'), true);
        if (! is_array($panier) || $panier === []) {
            return back()->with('error', 'Ajoutez au moins un article avant d\'enregistrer le brouillon.');
        }

        $donnees = $request->except(['_token', 'panier_json', 'jeton_envoi', 'articles']);
        $donnees['panier'] = $panier;
        $total = collect($panier)->sum(fn ($l) => (float) ($l['prix'] ?? 0) * (float) ($l['qte'] ?? 0) * (1 - (float) ($l['remise_taux'] ?? 0) / 100));

        $libelle = null;
        if (! empty($donnees['client_id'])) {
            $libelle = Client::where('entreprise_id', Auth::user()->entreprise_id)->whereKey((int) $donnees['client_id'])->value('nom');
        }
        $libelle ??= trim((string) ($donnees['prestataire_nom'] ?? '')) ?: null;
        if (! $libelle && ! empty($donnees['patients'])) {
            $libelle = collect((array) $donnees['patients'])->map(fn ($c) => preg_replace('/^(id|nom):/', '', (string) $c))->implode(', ');
        }

        $attributs = [
            'entreprise_id' => Auth::user()->entreprise_id,
            'point_de_vente_id' => session('point_de_vente_actif_id') && is_numeric(session('point_de_vente_actif_id')) ? (int) session('point_de_vente_actif_id') : Auth::user()->point_de_vente_id,
            'utilisateur_id' => Auth::id(),
            'libelle' => $libelle ? mb_substr($libelle, 0, 250) : 'Client de passage',
            'total' => round($total, 2),
            'lignes' => count($panier),
            'donnees' => $donnees,
        ];

        $existant = $request->filled('brouillon_id')
            ? BrouillonVente::where('entreprise_id', Auth::user()->entreprise_id)->find((int) $request->input('brouillon_id'))
            : null;
        $existant ? $existant->update($attributs) : BrouillonVente::create($attributs);

        $prefixe = $request->routeIs('caissier.*') ? 'caissier' : 'admin';

        return redirect()->route($prefixe . '.ventes.nouvelle')
            ->with('succes', 'Brouillon enregistré. Retrouvez-le dans Factures vente › Brouillons.')
            ->with('brouillon_enregistre', true);
    }

    /** Voir le brouillon en entier : client, lignes, remises, totaux, paiement prévu (30/11/2026). */
    public function voir(BrouillonVente $brouillon): View
    {
        abort_unless((int) $brouillon->entreprise_id === (int) Auth::user()->entreprise_id, 404);
        $d = (array) $brouillon->donnees;
        $lignes = collect((array) ($d['panier'] ?? []))->map(fn ($l) => [
            'libelle' => (string) ($l['nom'] ?? 'Article'),
            'quantite' => (float) ($l['qte'] ?? 0),
            'unite' => (string) ($l['unite'] ?? 'Unité'),
            'prix' => (float) ($l['prix'] ?? 0),
            'remise' => (float) ($l['remise_taux'] ?? 0),
            'tva' => (float) ($l['tva'] ?? 0),
            'libre' => (bool) ($l['isVirtual'] ?? false),
        ])->values();

        return view('admin::brouillons.voir', [
            'brouillon' => $brouillon,
            'nature' => 'vente',
            'tiers' => ! empty($d['client_id']) ? Client::where('entreprise_id', Auth::user()->entreprise_id)->find((int) $d['client_id'])?->nom : null,
            'date' => $d['date_vente'] ?? null,
            'donnees' => $d,
            'lignes' => $lignes,
            'lienFacture' => route((request()->routeIs('caissier.*') ? 'caissier' : 'admin') . '.ventes.nouvelle', ['brouillon' => $brouillon->id]),
            'lienListe' => route((request()->routeIs('caissier.*') ? 'caissier' : 'admin') . '.ventes.brouillons'),
        ]);
    }

    public function supprimer(BrouillonVente $brouillon): RedirectResponse
    {
        abort_unless((int) $brouillon->entreprise_id === (int) Auth::user()->entreprise_id, 404);
        $brouillon->delete();

        return back()->with('succes', 'Brouillon supprimé.');
    }

    /** « Dupliquer » une facture de vente : un brouillon complet, rouvert aussitôt (30/11/2026). */
    public function dupliquer(\App\Modules\Admin\Modeles\Vente $vente): RedirectResponse
    {
        $vente->loadMissing('pointDeVente:id,entreprise_id');
        abort_unless((int) ($vente->pointDeVente->entreprise_id ?? 0) === (int) Auth::user()->entreprise_id, 404);
        $brouillon = \App\Modules\Admin\Services\DuplicationPieceService::brouillonDeVente($vente, Auth::id());
        $prefixe = request()->routeIs('caissier.*') ? 'caissier' : 'admin';

        return redirect()->route($prefixe . '.ventes.nouvelle', ['brouillon' => $brouillon->id])
            ->with('succes', 'Nouvelle facture préparée : vérifiez, puis validez.');
    }

    /**
     * « Passer en facture » sans rouvrir l'écran (30/11/2026, propriétaire) :
     * le brouillon devient une facture tel quel, par le circuit de vente
     * habituel (stock, écritures, caisse, normalisation). Pas de confirmation.
     */
    public function facturer(BrouillonVente $brouillon): RedirectResponse
    {
        abort_unless((int) $brouillon->entreprise_id === (int) Auth::user()->entreprise_id, 404);
        [$vente, $erreur] = $this->facturerUn($brouillon);

        return $vente
            ? back()->with('succes', 'Facture ' . $vente->numero_facture . ' établie pour ' . ($brouillon->libelle ?: 'le client') . '.')
            : back()->with('error', $erreur);
    }

    /** Les brouillons cochés, ou tous : chacun devient une facture. */
    public function facturerLot(Request $request): RedirectResponse
    {
        $requete = BrouillonVente::where('entreprise_id', Auth::user()->entreprise_id)
            ->when(Auth::user()->estAffecteAUnSite(), fn ($q) => $q->where('point_de_vente_id', Auth::user()->point_de_vente_id));
        if (! $request->boolean('tous')) {
            $ids = collect((array) $request->input('brouillons'))->map(fn ($v) => (int) $v)->filter()->all();
            if ($ids === []) {
                return back()->with('error', 'Cochez au moins un brouillon.');
            }
            $requete->whereIn('id', $ids);
        }

        $faites = [];
        $erreurs = [];
        foreach ($requete->orderBy('id')->get() as $brouillon) {
            [$vente, $erreur] = $this->facturerUn($brouillon);
            $vente ? $faites[] = $vente->numero_facture : $erreurs[] = ($brouillon->libelle ?: 'Brouillon ' . $brouillon->id) . ' : ' . $erreur;
        }

        $retour = back();
        if ($faites) {
            $retour = $retour->with('succes', count($faites) . ' facture(s) établie(s) : ' . implode(', ', $faites) . '.');
        }
        if ($erreurs) {
            $retour = $retour->with('error', count($erreurs) . ' brouillon(s) non facturé(s) — ' . implode(' · ', $erreurs));
        }

        return $retour;
    }

    /** @return array{0: ?\App\Modules\Admin\Modeles\Vente, 1: ?string} */
    public function facturerUn(BrouillonVente $brouillon): array
    {
        $d = (array) $brouillon->donnees;
        $articles = [];
        foreach ((array) ($d['panier'] ?? []) as $cle => $l) {
            $libre = (bool) ($l['isVirtual'] ?? false) || ! ctype_digit((string) $cle);
            $articles[] = array_filter([
                'produit_id'      => $libre ? null : (int) $cle,
                'libelle_virtuel' => $libre ? (string) ($l['nom'] ?? 'Article') : null,
                'quantite'        => (float) ($l['qte'] ?? 1),
                'unite'           => $l['unite'] ?? 'Unité',
                'prix_unitaire'   => (float) ($l['prix'] ?? 0),
                'remise_taux'     => (float) ($l['remise_taux'] ?? 0),
                'tva'             => $libre ? null : ($l['tva'] ?? null),
                'code_tva'        => $l['code_tva'] ?? null,
                'intervenant_id'  => $l['intervenant_id'] ?? null,
                'taxes'           => $libre && ! empty($l['taxes']) ? array_values((array) $l['taxes']) : null,
                'ajouter_catalogue' => $libre ? '0' : null,
            ], fn ($v) => $v !== null && $v !== '');
        }
        if ($articles === []) {
            return [null, 'le brouillon n\'a aucune ligne.'];
        }

        $champs = collect($d)->only(['client_id', 'apporteur_id', 'mode_paiement', 'moyen_bancaire', 'reference_paiement', 'banque_id', 'remise_taux',
            'type_piece', 'devise', 'taux_change', 'mobile_money_operateur', 'mobile_money_journal_id', 'montant_paye', 'taxes_ttc'])
            ->filter(fn ($v) => $v !== null && $v !== '')->all();
        $champs += ['mode_paiement' => 'Caisse'];
        // Banque sans compte choisi (brouillons d'avant le 30/11/2026) : la
        // banque « BQ » de l'entreprise, ou la première ; pas de référence.
        // Un mode tel que la vente l'a enregistré (« Banque : SGBCI »,
        // « Virement », « Chèque », « Espèces ») n'est pas un mode de l'écran :
        // il partait en caisse, et la facture normalisée disait « Espèces »
        // avec un timbre (02/12/2026). Il se retraduit : banque → banque.
        $modesDeLEcran = ['Caisse', 'Banque', 'Mobile Money', 'Crédit'];
        if (! in_array($champs['mode_paiement'], $modesDeLEcran, true)
            || ($champs['mode_paiement'] === 'Banque' && empty($champs['banque_id']))) {
            unset($champs['banque_id']);
            $champs = array_merge($champs, array_filter(\App\Modules\Admin\Services\DuplicationPieceService::paiementDe((string) $champs['mode_paiement'], $champs['moyen_bancaire'] ?? null, (int) $brouillon->entreprise_id)));
        }
        $champs['date_vente'] = $d['date_vente'] ?? now()->toDateString();
        $champs['etape'] = 'Facture';
        $champs['articles'] = $articles;
        $champs['brouillon_id'] = $brouillon->id;

        $sous = Request::create('/admin/ventes/enregistrer', 'POST', $champs);
        // La mention de la facture (« Facture du mois de novembre 2026 ») : celle
        // du duplicata, sinon celle des paramètres mise au mois du brouillon.
        $mention = $d['autres_mentions'] ?? null;
        if (! $mention) {
            $parametre = (string) (\App\Modules\Admin\Modeles\Entreprise::whereKey($brouillon->entreprise_id)->value('facture_autres_mentions') ?? '');
            $auMois = $parametre !== '' ? \App\Modules\Admin\Services\DuplicationPieceService::versLeMoisDe($parametre, \Illuminate\Support\Carbon::parse($champs['date_vente'])) : '';
            $mention = $auMois !== $parametre ? $auMois : null;
        }
        if ($mention) {
            $sous->attributes->set('autres_mentions_duplicata', $mention);
        }
        $sous->setLaravelSession(request()->session());
        $sous->setUserResolver(fn () => Auth::user());
        $ancienSite = session('point_de_vente_actif_id');
        session(['point_de_vente_actif_id' => $brouillon->point_de_vente_id ?: $ancienSite]);
        session()->forget('error');
        $dernier = (int) \App\Modules\Admin\Modeles\Vente::withoutGlobalScopes()->max('id');

        try {
            app(VenteControleur::class)->enregistrer($sous);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return [null, collect($e->errors())->flatten()->first() ?: 'données incomplètes.'];
        } finally {
            session(['point_de_vente_actif_id' => $ancienSite]);
        }

        $vente = \App\Modules\Admin\Modeles\Vente::withoutGlobalScopes()->where('id', '>', $dernier)
            ->where('point_de_vente_id', $brouillon->point_de_vente_id ?: session('point_de_vente_actif_id'))->orderBy('id')->first();

        return $vente ? [$vente, null] : [null, session('error') ?: 'la facture n\'a pas pu être établie.'];
    }

    /** Le brouillon d'une vente rouverte, pour l'écran de vente. */
    public static function pourLaVente(?int $id): ?BrouillonVente
    {
        return $id ? BrouillonVente::where('entreprise_id', Auth::user()->entreprise_id)->find($id) : null;
    }
}
