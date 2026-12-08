<?php

namespace App\Providers;

use App\Models\Oev;
use App\Models\Plainte;
use App\Models\QuickLink;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Services\Parrainage\SourceSelectionParrainage;
use App\Services\Parrainage\SourceSelection;
use App\Listeners\JournalAudit;
use App\Observers\AuditObserver;
use App\Observers\EtablissementOevObserver;
use App\Observers\ScoreBesoinObserver;
use App\Support\Permissions;
use Carbon\Carbon;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use App\Models\User;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Données du module Sélection (listes des sessions) ; établissements, paiement et suivi scolaire pas encore gérés
        $this->app->bind(SourceSelection::class, SourceSelectionParrainage::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Rapport ANSSI du 17/11/2026, Vul-002 : liens, redirections et courriels construits sur
        // APP_URL, jamais sur l'en-tête Host de la requête. Pas en local (localhost, 127.0.0.1).
        // Le schéma reste celui de la requête (X-Forwarded-Proto du proxy de confiance).
        if (! $this->app->environment('local')) {
            URL::forceRootUrl(config('app.url'));
        }

        Paginator::useBootstrapFive();

        // Dates relatives en français (« il y a 2 heures »)
        Carbon::setLocale('fr');

        // Journal d'audit : enregistrements sensibles, connexions, rôles et permissions
        foreach (AuditObserver::MODELES as $modele) {
            $modele::observe(AuditObserver::class);
        }
        // Score d'urgence enregistré sur la fiche, recalculé en SQL direct (hors journal d'audit)
        Oev::observe(ScoreBesoinObserver::class);
        // Établissement payé par les sessions de parrainage : suit l'école ou le centre de la fiche tant qu'il n'est pas payé
        Oev::observe(EtablissementOevObserver::class);
        // Sessions de parrainage : niveau central seulement (voir Permissions::CONSULTER_SESSIONS)
        Gate::define(Permissions::CONSULTER_SESSIONS, fn (User $utilisateur) => $utilisateur->can(Permissions::VOIR_PARRAINAGE)
            && $utilisateur->niveau() === User::NIVEAU_CENTRAL);
        // Constat de remise des appuis des parrains : DR et DP dans leur zone, administrateurs partout (voir Permissions::CONSTATER_APPUIS)
        Gate::define(Permissions::CONSTATER_APPUIS, fn (User $utilisateur) => $utilisateur->can(Permissions::VOIR_PARRAINAGE)
            && ($utilisateur->supervise() || in_array($utilisateur->niveau(), [User::NIVEAU_REGION, User::NIVEAU_PROVINCE], true)));

        config(['permission.events_enabled' => true]);
        Event::listen(Login::class, [JournalAudit::class, 'connexion']);
        Event::listen(Logout::class, [JournalAudit::class, 'deconnexion']);
        Event::listen(Failed::class, [JournalAudit::class, 'echec']);
        Event::listen(RoleAttachedEvent::class, [JournalAudit::class, 'roleAttribue']);
        Event::listen(RoleDetachedEvent::class, [JournalAudit::class, 'roleRetire']);
        Event::listen(PermissionAttachedEvent::class, [JournalAudit::class, 'permissionAttribuee']);
        Event::listen(PermissionDetachedEvent::class, [JournalAudit::class, 'permissionRetiree']);

        // Pastille rouge du module « Gestion de plainte », calculée seulement si l'utilisateur y a accès
        View::composer('layouts.app', function ($view) {
            /** @var \App\Models\User|null $utilisateur */
            $utilisateur = Auth::user();
            $view->with('plaintesNonLues', $utilisateur?->can(Permissions::VOIR_PLAINTES) ? Plainte::nonLues()->count() : 0);
            // Dossiers validés par les DR, à intégrer par le niveau central (pastille sur « Intégration des OEV »)
            $view->with('dossiersAIntegrer', $utilisateur?->can(Permissions::INTEGRER_OEV)
                ? Oev::etat(Oev::ETAT_VALIDE)->count()
                : 0);
            // Demandes de désactivation des DR en attente de décision : pastille du niveau central sur « Liste des OEV »
            $view->with('demandesDesactivation', $utilisateur?->can(Permissions::INTEGRER_OEV)
                ? Oev::etat(Oev::ETAT_INTEGRE)->where('desactivation_etat', Oev::DESACTIVATION_DEMANDEE)->count()
                : 0);
            // Appuis constatés « Non reçu » que la DGFE n'a pas encore relancés auprès du parrain (pastille rouge)
            $view->with('appuisARelancer', $utilisateur?->can(Permissions::ENREGISTRER_APPUIS) && $utilisateur->can(Permissions::GERER_PARRAINS)
                ? \App\Models\AppuiPartenaire::aRelancer()->count()
                : 0);
            // Listes validées : OEV sans établissement et établissements sans RIB de la zone (région du DR, province du DP),
            // à compléter avant le paiement ; la pastille diminue à mesure qu'ils sont renseignés
            $view->with('listesACompleter', $utilisateur?->canAny([Permissions::VALIDER_DOSSIERS, Permissions::CONSTITUER_DOSSIERS]) && $utilisateur->can(Permissions::VOIR_PARRAINAGE)
                ? \App\Http\Controllers\ListeValideeController::aCompleter($utilisateur)
                : 0);
        });

        // Identité du site, liens rapides et services (Paramètres généraux) : partagés avec les
        // layouts ET les pages qui les étendent, car @extends exécute le contenu de la page avant
        // d'assembler le layout (un composer posé sur le seul layout serait invisible dans les
        // @section('title', ...) des pages).
        View::composer([
            'layouts.*', 'public.*', 'admin.*', 'oevs.*', 'localites.*', 'parametres.*', 'parrainage.*',
            'index', 'login', 'profile', 'users', 'roles-permissions', 'errors.*',
        ], function ($view) {
            // Lu une seule fois par requête : le composer s'applique aussi à chaque vue partielle
            // incluse (champs du formulaire OEV…), qui relançait sinon les trois requêtes à chaque fois.
            $attributs = request()->attributes;
            if (! $attributs->has('identiteSite')) {
                $attributs->set('identiteSite', self::identiteSite());
            }

            $view->with($attributs->get('identiteSite'));
        });
    }

    /** @return array{siteSetting: SiteSetting, quickLinks: \Illuminate\Support\Collection, services: \Illuminate\Support\Collection} */
    private static function identiteSite(): array
    {
        // Repli défensif : une page d'erreur (dont 500) doit pouvoir s'afficher même si la
        // base de données est indisponible ou pas encore migrée.
        try {
            return [
                'siteSetting' => SiteSetting::current(),
                'quickLinks' => QuickLink::orderBy('ordre')->get(),
                'services' => Service::orderBy('ordre')->get(),
            ];
        } catch (\Throwable $e) {
            return [
                'siteSetting' => new SiteSetting([
                    'nom_site' => 'Programme OEV',
                    'structure_nom' => 'DGFE',
                    'ministere_tutelle' => 'Ministère de la Famille et de la Solidarité',
                ]),
                'quickLinks' => collect(),
                'services' => collect(),
            ];
        }
    }
}
