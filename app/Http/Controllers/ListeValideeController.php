<?php

namespace App\Http\Controllers;

use App\Models\BeneficiaireSession;
use App\Models\Commune;
use App\Models\Ecole;
use App\Models\JournalActivite;
use App\Models\Oev;
use App\Models\PaiementEtablissement;
use App\Models\SessionParrainage;
use App\Models\User;
use App\Services\Parrainage\PaiementsParrainage;
use App\Support\Perimetre;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * « Listes validées » (DR, pour sa région ; aussi le DP pour sa province) : les OEV retenus sur la liste définitive
 * des sessions validées, et ce qui empêche leur paiement, à compléter avant le paiement :
 *  - OEV sans établissement : le DR choisit son école (ou son centre de formation) dans la liste de sa commune, ou
 *    l'ajoute avec son RIB ; la fiche de l'OEV est mise à jour et le paiement suit ;
 *  - établissement sans RIB : le DR renseigne le RIB, ou indique qu'il sera payé par chèque trésor.
 * Un établissement déjà payé pour la session n'est plus modifié. Chaque action est tracée dans le journal.
 * Seules les sessions comptant des OEV retenus de la zone sont proposées, celles à compléter en premier ;
 * le DR et le DP n'ouvrent pas la fiche de session : ils passent d'ici au paiement de leurs établissements.
 */
class ListeValideeController extends Controller
{
    public const PROBLEMES = ['etablissement' => 'OEV sans établissement', 'rib' => 'RIB manquant', 'cheque' => 'Chèque trésor'];

    /** Sessions dont la liste est validée et pas encore clôturée : ce qui reste à compléter avant le paiement. */
    public const ETATS_A_COMPLETER = [SessionParrainage::ETAT_VALIDEE, SessionParrainage::ETAT_PAIEMENT];

    public function index(Request $request): View
    {
        $zone = $this->zone($request->user());
        // Sessions validées comptant des OEV retenus de la zone ; celles où il manque un établissement ou un RIB d'abord
        $sessions = SessionParrainage::whereIn('etat', PaiementsParrainage::ETATS_PAIEMENT)
            ->whereHas('beneficiaires', fn ($q) => $q->retenus()->whereHas('oev', fn ($q) => $zone->appliquer($q)))
            ->orderByDesc('annee')->orderByDesc('numero')->get();
        $aCompleter = $sessions->filter(fn (SessionParrainage $s) => in_array($s->etat, self::ETATS_A_COMPLETER, true)
            && (self::filtrer(self::lignes($s, $zone), 'etablissement')->exists() || self::filtrer(self::lignes($s, $zone), 'rib')->exists()))
            ->pluck('id')->flip();
        $sessions = $sessions->sortBy(fn (SessionParrainage $s) => $aCompleter->has($s->id) ? 0 : 1)->values();
        $session = $sessions->firstWhere('id', $request->integer('session')) ?? $sessions->first();
        $probleme = array_key_exists((string) $request->query('probleme'), self::PROBLEMES) ? (string) $request->query('probleme') : null;
        $recherche = trim((string) $request->query('q')) ?: null;

        $base = fn () => $session ? self::lignes($session, $zone) : BeneficiaireSession::whereRaw('1 = 0');
        $lignes = $base()
            ->when($probleme, fn ($q, $p) => self::filtrer($q, $p))
            ->when($recherche, fn ($q, $t) => $q->whereHas('oev', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('code', "%{$t}%")->orWhereLike('nom', "%{$t}%")->orWhereLike('prenom', "%{$t}%"))))
            ->with(['oev.commune', 'oev.province', 'etablissement.commune'])
            ->orderByRaw('case when beneficiaires_session.etablissement_id is null then 0 else 1 end')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        return view('parrainage.listes-validees', [
            'sessions' => $sessions,
            'aCompleter' => $aCompleter,
            'session' => $session,
            'lignes' => $lignes,
            'probleme' => $probleme,
            'recherche' => $recherche,
            'compteurs' => [
                'total' => $base()->count(),
                'etablissement' => self::filtrer($base(), 'etablissement')->count(),
                'rib' => self::filtrer($base(), 'rib')->distinct()->count('beneficiaires_session.etablissement_id'),
                'cheque' => self::filtrer($base(), 'cheque')->distinct()->count('beneficiaires_session.etablissement_id'),
            ],
            'payes' => $session ? PaiementEtablissement::where('session_parrainage_id', $session->id)->pluck('etablissement_id')->flip() : collect(),
            'modifiable' => $session && in_array($session->etat, self::ETATS_A_COMPLETER, true),
        ]);
    }

    /**
     * OEV sans établissement : son école ou son centre (choisi, ou ajouté) ; la fiche de l'OEV est mise à jour. Si
     * l'établissement n'a pas de RIB, son RIB (ou le chèque trésor) se renseigne en même temps.
     */
    public function etablissement(Request $request, BeneficiaireSession $ligne): RedirectResponse
    {
        $ligne->load(['session', 'oev']);
        $this->verifierLigne($request, $ligne);
        $oev = $ligne->oev;
        $formation = $ligne->type_appui === SessionParrainage::TYPE_FORMATION;
        $nature = $formation ? Ecole::NATURE_CENTRE : Ecole::NATURE_ECOLE;
        abort_if($oev->commune_id === null, 422, 'La commune de l’OEV n’est pas renseignée sur sa fiche.');

        $donnees = $request->validate([
            'ecole_id' => ['nullable', 'required_without:nom', 'integer', Rule::exists('ecoles', 'id')->where('nature', $nature)
                ->where(fn ($q) => $formation
                    ? $q->whereIn('commune_id', Commune::where('province_id', $oev->province_id)->select('id'))
                    : $q->where('commune_id', $oev->commune_id))],
            'nom' => ['nullable', 'required_without:ecole_id', 'string', 'max:255',
                Rule::unique('ecoles', 'nom')->where(fn ($q) => $q->where('commune_id', $oev->commune_id)->whereNull('ceb'))],
            'statut' => ['nullable', 'required_with:nom', Rule::in(['public', 'prive'])],
            'banque' => ['nullable', 'string', 'max:120'],
            'rib' => ['nullable', 'string', 'max:60'],
            'cheque_tresor' => ['nullable', 'boolean'],
        ], [
            'ecole_id.required_without' => 'Choisissez l’établissement dans la liste, ou ajoutez-le.',
            'ecole_id.exists' => $formation ? 'Choisissez un centre de formation de la province de l’OEV.' : 'Choisissez une école de la commune de l’OEV.',
            'nom.unique' => 'Cet établissement existe déjà dans la commune : choisissez-le dans la liste.',
            'statut.required_with' => 'Indiquez si l’établissement est public ou privé.',
        ]);

        $ecole = DB::transaction(function () use ($donnees, $oev, $nature, $formation, $ligne) {
            $rib = trim((string) ($donnees['rib'] ?? '')) ?: null;
            $banque = trim((string) ($donnees['banque'] ?? '')) ?: null;
            // Paiement de l'établissement : le RIB saisi, sinon le chèque trésor s'il est choisi
            $paiement = match (true) {
                $rib !== null => ['banque' => $banque, 'rib' => $rib, 'mode_paiement' => Ecole::PAIEMENT_VIREMENT],
                (bool) ($donnees['cheque_tresor'] ?? false) => ['mode_paiement' => Ecole::PAIEMENT_CHEQUE_TRESOR],
                default => [],
            };
            if (filled($donnees['ecole_id'] ?? null)) {
                $ecole = Ecole::findOrFail($donnees['ecole_id']);
                // Un RIB existant ne se modifie pas ici (paramètres) : seulement celui qui manque
                if ($ecole->ribManquant() && $paiement) {
                    $ecole->update($paiement);
                }
            } else {
                $ecole = Ecole::create(['nature' => $nature, 'commune_id' => $oev->commune_id, 'nom' => trim($donnees['nom']), 'statut' => $donnees['statut']] + $paiement);
            }

            // La fiche de l'OEV prend l'établissement ; les lignes non payées des sessions suivent (EtablissementOevObserver)
            $oev->update($formation ? ['centre_formation_id' => $ecole->id] : ['ecole_id' => $ecole->id, 'etablissement_actuel' => $ecole->nom]);
            $ligne->update(['etablissement_id' => $ecole->id]);

            return $ecole;
        });
        JournalActivite::consigner('etablissement.oev', $oev, "Établissement de l’OEV {$oev->reference()} pour le paiement : « {$ecole->nom} »",
            ['session' => $ligne->session_parrainage_id, 'etablissement' => $ecole->id, 'ajoute' => blank($donnees['ecole_id'] ?? null),
                'paiement' => $ecole->paieParChequeTresor() ? 'cheque_tresor' : (filled($donnees['rib'] ?? null) ? 'rib' : null)]);

        return back()->with('success', "{$oev->nomComplet()} est rattaché(e) à « {$ecole->nom} »."
            . ($ecole->ribManquant() ? ' Cet établissement n’a pas de RIB : renseignez-le ou choisissez le chèque trésor.' : ''));
    }

    /** RIB d'un établissement qui n'en a pas (un RIB existant ne se modifie que dans les paramètres). */
    public function rib(Request $request, Ecole $ecole): RedirectResponse
    {
        $this->verifierEtablissement($request, $ecole);
        $donnees = $request->validate(
            ['banque' => ['nullable', 'string', 'max:120'], 'rib' => ['required', 'string', 'max:60']],
            ['rib.required' => 'Saisissez le RIB de l’établissement.'],
        );
        $ecole->update(['banque' => trim((string) ($donnees['banque'] ?? '')) ?: $ecole->banque, 'rib' => trim($donnees['rib']), 'mode_paiement' => Ecole::PAIEMENT_VIREMENT]);
        JournalActivite::consigner('etablissement.rib', $ecole, "RIB de « {$ecole->nom} » renseigné (listes validées)");

        return back()->with('success', "RIB de « {$ecole->nom} » enregistré.");
    }

    /** Établissement sans RIB payé par chèque trésor. */
    public function chequeTresor(Request $request, Ecole $ecole): RedirectResponse
    {
        $this->verifierEtablissement($request, $ecole);
        $ecole->update(['mode_paiement' => Ecole::PAIEMENT_CHEQUE_TRESOR]);
        JournalActivite::consigner('etablissement.cheque_tresor', $ecole, "« {$ecole->nom} » payé par chèque trésor");

        return back()->with('success', "« {$ecole->nom} » sera payé par chèque trésor.");
    }

    /** Nombre de points à compléter dans la zone (pastille du menu) : OEV sans établissement et établissements sans RIB. */
    public static function aCompleter(User $utilisateur): int
    {
        $zone = Perimetre::pour($utilisateur);
        $sessions = SessionParrainage::whereIn('etat', self::ETATS_A_COMPLETER)->pluck('id');
        if ($sessions->isEmpty() || ! $zone->defini) {
            return 0;
        }
        $lignes = fn () => BeneficiaireSession::retenus()->whereIn('beneficiaires_session.session_parrainage_id', $sessions)->whereHas('oev', fn ($q) => $zone->appliquer($q));

        return self::filtrer($lignes(), 'etablissement')->count()
            + self::filtrer($lignes(), 'rib')->distinct()->count('beneficiaires_session.etablissement_id');
    }

    private static function lignes(SessionParrainage $session, Perimetre $zone): Builder
    {
        return BeneficiaireSession::retenus()
            ->where('beneficiaires_session.session_parrainage_id', $session->id)
            ->whereHas('oev', fn ($q) => $zone->appliquer($q));
    }

    private static function filtrer(Builder $q, string $probleme): Builder
    {
        return match ($probleme) {
            'etablissement' => $q->whereNull('beneficiaires_session.etablissement_id'),
            'rib' => $q->whereHas('etablissement', fn ($q) => $q->where(fn ($q) => $q->whereNull('rib')->orWhere('rib', ''))
                ->where(fn ($q) => $q->whereNull('mode_paiement')->orWhere('mode_paiement', '!=', Ecole::PAIEMENT_CHEQUE_TRESOR))),
            'cheque' => $q->whereHas('etablissement', fn ($q) => $q->where('mode_paiement', Ecole::PAIEMENT_CHEQUE_TRESOR)),
        };
    }

    private function zone(User $utilisateur): Perimetre
    {
        abort_unless($utilisateur->canAny([Permissions::VALIDER_DOSSIERS, Permissions::CONSTITUER_DOSSIERS]), 403);

        return Perimetre::pour($utilisateur);
    }

    /** Ligne de la zone, session validée non clôturée, établissement pas encore payé. */
    private function verifierLigne(Request $request, BeneficiaireSession $ligne): void
    {
        abort_unless($request->user()->can(Permissions::VALIDER_DOSSIERS), 403);
        abort_unless($ligne->statut === BeneficiaireSession::RETENU && in_array($ligne->session->etat, self::ETATS_A_COMPLETER, true), 404);
        abort_unless(Oev::whereKey($ligne->oev_id)->tap(fn ($q) => Perimetre::pour($request->user())->appliquer($q))->exists(), 403);
        abort_if($ligne->etablissement_id && PaiementEtablissement::where('session_parrainage_id', $ligne->session_parrainage_id)
            ->where('etablissement_id', $ligne->etablissement_id)->exists(), 422, 'Cet établissement a déjà reçu les fonds de la session.');
    }

    /** Établissement d'un OEV retenu de la zone (session à compléter), sans RIB. */
    private function verifierEtablissement(Request $request, Ecole $ecole): void
    {
        abort_unless($request->user()->can(Permissions::VALIDER_DOSSIERS), 403);
        $zone = Perimetre::pour($request->user());
        abort_unless(BeneficiaireSession::retenus()->where('etablissement_id', $ecole->id)
            ->whereHas('session', fn ($q) => $q->whereIn('etat', self::ETATS_A_COMPLETER))
            ->whereHas('oev', fn ($q) => $zone->appliquer($q))->exists(), 403, 'Cet établissement n’accueille aucun OEV retenu de votre zone.');
        abort_if(filled($ecole->rib), 422, 'Cet établissement a déjà un RIB : il se modifie dans Paramètres > Écoles et centres.');
    }
}
