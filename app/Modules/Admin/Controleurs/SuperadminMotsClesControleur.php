<?php

namespace App\Modules\Admin\Controleurs;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\Referentiel\Famille;
use App\Modules\Admin\Modeles\Referentiel\MotCle;
use App\Modules\Admin\Services\ClassementParReferentielService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Superadmin › Mots-clés des articles (30/11/2026) : les mots et libellés
 * qui désignent une famille du référentiel, donc le secteur, le domaine et
 * le type d'un article créé depuis le portail FNE. On y teste un libellé.
 */
class SuperadminMotsClesControleur extends Controller
{
    public function index(Request $request): View
    {
        $recherche = trim((string) $request->query('q', ''));
        $essai = trim((string) $request->query('essai', ''));

        $mots = MotCle::with('famille.profil.categorie', 'famille.typeArticle')
            ->when($recherche !== '', fn ($q) => $q->where('mot', 'like', '%' . MotCle::normaliser($recherche) . '%'))
            ->orderBy('mot')->orderBy('id')->paginate(60)->withQueryString();

        $resultat = null;
        if ($essai !== '') {
            $famille = ClassementParReferentielService::familleDe($essai);
            $resultat = [
                'libelle' => $essai,
                'famille' => $famille,
                'type'    => $famille ? ClassementParReferentielService::typeProduit($famille) : null,
                'par_mot' => (bool) ClassementParReferentielService::familleParMotCle($essai),
            ];
        }

        $familles = Famille::with('profil.categorie', 'typeArticle')->get()
            ->sortBy(fn ($f) => ($f->profil?->categorie?->nom ?? '') . ' ' . ($f->profil?->nom ?? '') . ' ' . $f->nom)->values();

        return view('admin::superadmin.mots-cles.index', compact('mots', 'recherche', 'essai', 'resultat', 'familles'));
    }

    public function ajouter(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'mots'       => ['required', 'string', 'max:1000'],
            'famille_id' => ['required', 'integer', Rule::exists('referentiel_familles', 'id')],
        ], ['mots.required' => 'Saisissez au moins un mot ou un libellé.']);

        $ajoutes = 0;
        foreach (preg_split('/[,;\n]+/', $donnees['mots']) ?: [] as $mot) {
            $mot = MotCle::normaliser($mot);
            if ($mot === '' || mb_strlen($mot) > 120) {
                continue;
            }
            MotCle::updateOrCreate(['mot' => $mot], ['famille_id' => (int) $donnees['famille_id'], 'source' => MotCle::SUPERADMIN]);
            $ajoutes++;
        }
        ClassementParReferentielService::oublier();

        return back()->with('success', $ajoutes . ' mot(s) enregistré(s).');
    }

    public function retirer(MotCle $motCle): RedirectResponse
    {
        $motCle->delete();
        ClassementParReferentielService::oublier();

        return back()->with('success', '« ' . $motCle->mot . ' » retiré.');
    }
}
