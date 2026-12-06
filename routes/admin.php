<?php

use App\Http\Controllers\Admin\PlainteController as AdminPlainteController;
use App\Http\Controllers\AgeOevController;
use App\Http\Controllers\AppuiPartenaireController;
use App\Http\Controllers\BrouillonOevController;
use App\Http\Controllers\CircuitOevController;
use App\Http\Controllers\CommuneController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentationController;
use App\Http\Controllers\DesactivationOevController;
use App\Http\Controllers\EcoleController;
use App\Http\Controllers\EtablissementDossierController;
use App\Http\Controllers\ExtractionController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\ListeReferenceController;
use App\Http\Controllers\ListeValideeController;
use App\Http\Controllers\NatureAppuiController;
use App\Http\Controllers\OevController;
use App\Http\Controllers\PaiementSessionController;
use App\Http\Controllers\ParametreController;
use App\Http\Controllers\ParrainController;
use App\Http\Controllers\PilotageParrainageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProvinceController;
use App\Http\Controllers\QuickLinkController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\SelectionParrainageController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SessionParrainageController;
use App\Http\Controllers\SuiviParrainageController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VillageController;
use App\Models\ListeReference;
use App\Support\Permissions;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes de l'administration (Espace Agent & DAPPN)
|--------------------------------------------------------------------------
| Chargées par routes/web.php dans le groupe « auth », préfixe /admin.
*/

Route::get('/dashboard', DashboardController::class)->name('dashboard');

// Documentation interne (charte d'utilisation, fiche de traitement) : tout utilisateur connecté
Route::get('/documentation', [DocumentationController::class, 'index'])->name('documentation.index');
Route::get('/documentation/mon-guide', [DocumentationController::class, 'monGuide'])->name('documentation.mon-guide');
Route::get('/documentation/{document}/pdf', [DocumentationController::class, 'pdf'])
    ->whereIn('document', array_keys(DocumentationController::DOCUMENTS))
    ->name('documentation.pdf');
Route::get('/documentation/captures/{fichier}', [DocumentationController::class, 'capture'])
    ->where('fichier', '[a-z0-9-]+\.(jpg|png)')
    ->name('documentation.capture');
Route::get('/documentation/{document}', [DocumentationController::class, 'show'])
    ->whereIn('document', array_keys(DocumentationController::DOCUMENTS))
    ->name('documentation.show');

// Module « Gestion de plainte » : niveau central
Route::middleware('can:' . Permissions::VOIR_PLAINTES)->group(function () {
    Route::get('/plaintes', [AdminPlainteController::class, 'index'])->name('admin.plaintes.index');
    Route::get('/plaintes/extraction', [AdminPlainteController::class, 'export'])->name('admin.plaintes.export');
    Route::get('/plaintes/{plainte}', [AdminPlainteController::class, 'show'])->name('admin.plaintes.show');
});

// Gestion des utilisateurs
Route::get('/users', [UserController::class, 'index'])->middleware('can:' . Permissions::VOIR_UTILISATEURS)->name('users.index');
Route::post('/users', [UserController::class, 'store'])->middleware('can:' . Permissions::CREER_UTILISATEURS)->name('users.store');
Route::match(['put', 'patch'], '/users/{user}', [UserController::class, 'update'])->middleware('can:' . Permissions::MODIFIER_UTILISATEURS)->name('users.update');
Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('can:' . Permissions::SUPPRIMER_UTILISATEURS)->name('users.destroy');
Route::middleware('role:superAdmin|administrateur')->group(function () {
    Route::get('/roles-permissions', [RolePermissionController::class, 'index'])->name('roles-permissions.index');
    Route::post('/roles-permissions', [RolePermissionController::class, 'store'])->name('roles-permissions.store');
    Route::put('/roles-permissions/{role}', [RolePermissionController::class, 'update'])->name('roles-permissions.update');
    Route::delete('/roles-permissions/{role}', [RolePermissionController::class, 'destroy'])->name('roles-permissions.destroy');
});

// --- Dossiers enfants / OEV : DP (constituer) → DR (valider) → niveau central (intégrer) ---
Route::middleware('can:' . Permissions::CONSTITUER_DOSSIERS)->group(function () {
    Route::get('/oevs', [OevController::class, 'index'])->name('oevs.index');
    Route::get('/oevs/create', [OevController::class, 'create'])->name('oevs.create');
    Route::post('/oevs', [OevController::class, 'store'])->name('oevs.store');
    // Brouillons du formulaire : saisie enregistrée à n'importe quelle étape, reprise par son auteur (oevs.create?brouillon=…)
    Route::post('/oevs/brouillons', [BrouillonOevController::class, 'store'])->name('oevs.brouillons.store');
    Route::delete('/oevs/brouillons/{brouillon}', [BrouillonOevController::class, 'destroy'])->name('oevs.brouillons.destroy');
});
Route::get('/validation-dossiers', [OevController::class, 'validation'])->middleware('can:' . Permissions::VALIDER_DOSSIERS)->name('oevs.validation');
Route::middleware('can:' . Permissions::INTEGRER_OEV)->group(function () {
    Route::get('/integration-oev', [OevController::class, 'integration'])->name('oevs.integration');
    // Intégration de plusieurs dossiers validés cochés dans la liste
    Route::post('/integration-oev', [CircuitOevController::class, 'integrerLot'])->name('oevs.integrer-lot');
});
Route::middleware('can:' . Permissions::VOIR_OEV)->group(function () {
    Route::get('/liste-oev', [OevController::class, 'liste'])->name('oevs.liste');
    // OEV sortants : désactivés (décès, majorité…) et demandes de désactivation en attente
    Route::get('/oevs-sortants', [DesactivationOevController::class, 'index'])->name('oevs.sortants');
});
// Un dossier : chaque action selon l'étape du circuit (déclarées après « /oevs/create »)
Route::prefix('oevs/{oev}')->name('oevs.')->group(function () {
    Route::middleware('can:' . Permissions::CONSTITUER_DOSSIERS)->group(function () {
        Route::delete('/', [OevController::class, 'destroy'])->name('destroy');
        Route::post('/soumettre', [CircuitOevController::class, 'soumettre'])->name('soumettre');
    });
    Route::middleware('can:' . Permissions::VOIR_OEV)->group(function () {
        Route::get('/', [OevController::class, 'show'])->name('show');
        Route::get('/documents/{document}', [OevController::class, 'showDocument'])->name('documents.show');
        // Modification : DP pendant la constitution, DR sur demande de complément (contrôlé dans le contrôleur)
        Route::get('/edit', [OevController::class, 'edit'])->name('edit');
        Route::put('/', [OevController::class, 'update'])->name('update');
        Route::delete('/documents/{document}', [OevController::class, 'destroyDocument'])->name('documents.destroy');
        // Rejet définitif : DR ou niveau central selon l'étape (contrôlé dans le contrôleur)
        Route::post('/rejeter', [CircuitOevController::class, 'rejeter'])->name('rejeter');
        // Désactivation d'un OEV intégré : demandée par le DR, décidée par le niveau central (contrôlé dans le contrôleur)
        Route::post('/desactiver', [DesactivationOevController::class, 'desactiver'])->name('desactiver');
        Route::post('/desactivation/decision', [DesactivationOevController::class, 'decider'])->name('desactivation.decider');
        Route::post('/reactiver', [DesactivationOevController::class, 'reactiver'])->name('reactiver');
    });
    Route::middleware('can:' . Permissions::VALIDER_DOSSIERS)->group(function () {
        Route::post('/conforme', [CircuitOevController::class, 'conforme'])->name('conforme');
        Route::post('/non-conforme', [CircuitOevController::class, 'nonConforme'])->name('non-conforme');
    });
    Route::middleware('can:' . Permissions::INTEGRER_OEV)->group(function () {
        Route::post('/integrer', [CircuitOevController::class, 'integrer'])->name('integrer');
        Route::post('/complement', [CircuitOevController::class, 'demanderComplement'])->name('complement');
    });
});
// Filtrage multicritère des dossiers enfants / OEV et export CSV (limités à la zone de l'utilisateur)
Route::middleware(['can:' . Permissions::VOIR_RAPPORTS, 'can:' . Permissions::VOIR_OEV])->group(function () {
    Route::get('/filtrage-extraction', [ExtractionController::class, 'index'])->name('extraction.index');
    Route::get('/filtrage-extraction/export', [ExtractionController::class, 'export'])->name('extraction.export');
});

// --- Parrainage : sessions gérées et consultées par le niveau central ; le DR et le DP voient leur zone
// dans « Listes validées » et le paiement de leurs établissements ---
Route::prefix('parrainage')->name('parrainage.')->group(function () {
    Route::get('/sessions', [SessionParrainageController::class, 'index'])->middleware('can:' . Permissions::CONSULTER_SESSIONS)->name('sessions.index');
    Route::middleware('can:' . Permissions::GERER_SESSIONS_PARRAINAGE)->group(function () {
        Route::get('/sessions/create', [SessionParrainageController::class, 'create'])->name('sessions.create');
        Route::post('/sessions', [SessionParrainageController::class, 'store'])->name('sessions.store');
    });
    Route::prefix('sessions/{session}')->name('sessions.')->group(function () {
        Route::middleware('can:' . Permissions::GERER_SESSIONS_PARRAINAGE)->group(function () {
            Route::get('/edit', [SessionParrainageController::class, 'edit'])->name('edit');
            Route::put('/', [SessionParrainageController::class, 'update'])->name('update');
            Route::put('/quotas', [SessionParrainageController::class, 'updateQuotas'])->name('quotas');
            Route::delete('/', [SessionParrainageController::class, 'destroy'])->name('destroy');
            // Sélection des OEV de la session : ajout, frais, validation de la liste définitive ; réception des fonds
            Route::post('/selection', [SelectionParrainageController::class, 'ajouter'])->name('selection.ajouter');
            // Proposition automatique : les plus urgents de chaque région, dans la limite de son quota
            Route::post('/selection/proposer', [SelectionParrainageController::class, 'proposer'])->name('selection.proposer');
            Route::put('/selection/estimations', [SelectionParrainageController::class, 'estimations'])->name('selection.estimations');
            Route::patch('/selection/{ligne}', [SelectionParrainageController::class, 'modifier'])->name('selection.modifier');
            Route::delete('/selection/{ligne}', [SelectionParrainageController::class, 'retirer'])->name('selection.retirer');
            Route::post('/selection/valider', [SelectionParrainageController::class, 'valider'])->name('selection.valider');
        });
        Route::middleware('can:' . Permissions::CONSULTER_SESSIONS)->group(function () {
            Route::get('/', [SessionParrainageController::class, 'show'])->name('show');
            Route::get('/selection', [SelectionParrainageController::class, 'index'])->name('selection');
            // Droits contrôlés par le service : avancer (gestionnaires), revenir en arrière (administrateurs)
            Route::post('/etat', [SessionParrainageController::class, 'changerEtat'])->name('etat');
        });
        // Paiement d'une session validée : niveau central (tout le pays), DR (sa région, en consultation),
        // DP (sa province : il confirme la réception des fonds par ses établissements) ; droits dans le contrôleur
        Route::middleware('can:' . Permissions::VOIR_PARRAINAGE)->group(function () {
            Route::get('/paiements', [PaiementSessionController::class, 'index'])->name('paiements');
            Route::get('/paiements/export', [PaiementSessionController::class, 'export'])->name('paiements.export');
            Route::post('/paiements', [PaiementSessionController::class, 'store'])->name('paiements.store');
            Route::delete('/paiements/{paiement}', [PaiementSessionController::class, 'destroy'])->name('paiements.destroy');
        });
    });
    // Suivi de fin d'année des parrainés : le DP pour sa province, le niveau central pour tout le pays
    Route::put('/suivis/{ligne}', [SuiviParrainageController::class, 'enregistrer'])
        ->middleware('can:' . Permissions::SUIVRE_PARRAINAGES)->name('suivis.enregistrer');
    // Répertoire des parrains : géré par le niveau central, consulté par tous
    Route::get('/parrains', [ParrainController::class, 'index'])->middleware('can:' . Permissions::VOIR_PARRAINAGE)->name('parrains.index');
    Route::middleware('can:' . Permissions::GERER_PARRAINS)->group(function () {
        Route::get('/parrains/create', [ParrainController::class, 'create'])->name('parrains.create');
        Route::post('/parrains', [ParrainController::class, 'store'])->name('parrains.store');
    });
    Route::prefix('parrains/{parrain}')->name('parrains.')->group(function () {
        Route::middleware('can:' . Permissions::GERER_PARRAINS)->group(function () {
            Route::get('/edit', [ParrainController::class, 'edit'])->name('edit');
            Route::put('/', [ParrainController::class, 'update'])->name('update');
            Route::delete('/', [ParrainController::class, 'destroy'])->name('destroy');
            Route::post('/engagements', [ParrainController::class, 'storeEngagement'])->name('engagements.store');
            Route::delete('/engagements/{engagement}', [ParrainController::class, 'destroyEngagement'])->name('engagements.destroy');
        });
        Route::middleware('can:' . Permissions::VOIR_PARRAINAGE)->group(function () {
            Route::get('/', [ParrainController::class, 'show'])->name('show');
            Route::get('/engagements/{engagement}/convention', [ParrainController::class, 'convention'])->name('engagements.convention');
        });
    });
    // Appuis des parrains : la DGFE seule prépare les listes d'OEV des parrains, enregistre et corrige les appuis
    Route::middleware(['can:' . Permissions::ENREGISTRER_APPUIS, 'can:' . Permissions::GERER_PARRAINS])->group(function () {
        Route::get('/appuis/{appui}/edit', [AppuiPartenaireController::class, 'edit'])->name('appuis.edit');
        // Appui constaté « Non reçu » : parrain relancé
        Route::post('/appuis/{appui}/relance', [AppuiPartenaireController::class, 'relance'])->name('appuis.relance');
        Route::put('/appuis/{appui}', [AppuiPartenaireController::class, 'update'])->name('appuis.update');
        // Parrains > « Liste d'OEV pour un parrain » (anciennement dans Pilotage > Extractions)
        Route::get('/parrains-liste-oev', [PilotageParrainageController::class, 'extractions'])->name('liste-parrain');
        Route::get('/parrains-liste-oev/export', [PilotageParrainageController::class, 'listeParrain'])->name('liste-parrain.export');
        // Liste déjà remise (perdue) : retéléchargée à l'identique, sans nouvel appui
        Route::get('/parrains/{parrain}/listes/{liste}/{format}', [PilotageParrainageController::class, 'retelechargerListe'])
            ->whereIn('format', ['xlsx', 'pdf'])->name('liste-parrain.copie');
    });
    // Suivi des appuis : le DP et le DR constatent, dans leur zone, que l'enfant a bien reçu l'appui du parrain
    Route::post('/appuis/{appui}/constat', [AppuiPartenaireController::class, 'constat'])
        ->middleware('can:' . Permissions::CONSTATER_APPUIS)->name('appuis.constat');
    Route::middleware('can:' . Permissions::VOIR_PARRAINAGE)->group(function () {
        Route::get('/appuis', [AppuiPartenaireController::class, 'index'])->name('appuis.index');
        // Pilotage : tableau de bord, dans la zone de l'utilisateur (droits fins contrôlés dans le contrôleur)
        Route::get('/pilotage', [PilotageParrainageController::class, 'tableauDeBord'])->name('pilotage.index');
        Route::get('/pilotage/extractions/paiement', [PilotageParrainageController::class, 'paiement'])->name('pilotage.paiement');
        // Anciennes adresses (favoris) : vers la nouvelle page, filtres conservés
        Route::get('/pilotage/extractions', fn (\Illuminate\Http\Request $request) => redirect()->route('parrainage.liste-parrain', $request->query()));
        Route::get('/suivis', [SuiviParrainageController::class, 'index'])->name('suivis.index');
        // Pièces annuelles jointes aux suivis (certificat de scolarité, bulletin, fiche des frais), dans la zone
        Route::get('/suivis/documents/{document}', [SuiviParrainageController::class, 'document'])->name('suivis.documents.show');
        // Listes validées (DR, DP) : OEV retenus de la zone ; établissements et RIB à compléter avant le paiement (droits contrôlés dans le contrôleur)
        Route::get('/listes-validees', [ListeValideeController::class, 'index'])->name('listes-validees');
        Route::post('/listes-validees/{ligne}/etablissement', [ListeValideeController::class, 'etablissement'])->name('listes-validees.etablissement');
        Route::post('/listes-validees/etablissements/{ecole}/rib', [ListeValideeController::class, 'rib'])->name('listes-validees.rib');
        Route::post('/listes-validees/etablissements/{ecole}/cheque-tresor', [ListeValideeController::class, 'chequeTresor'])->name('listes-validees.cheque');
    });
});

// --- Paramétrage : localités (Régions > Provinces > Communes > Villages) et paramètres généraux du site ---
Route::middleware('can:' . Permissions::GERER_PARAMETRES)->group(function () {
    Route::prefix('localites')->name('localites.')->group(function () {
        Route::resource('regions', RegionController::class)->except('show');
        Route::resource('provinces', ProvinceController::class)->except('show');
        Route::resource('communes', CommuneController::class)->except('show');
        Route::resource('villages', VillageController::class)->except('show');
    });

    Route::get('/parametres', [ParametreController::class, 'edit'])->name('parametres.edit');
    Route::put('/parametres', [ParametreController::class, 'update'])->name('parametres.update');
    // Paramètres > Écoles : référentiel proposé dans le formulaire OEV (établissement fréquenté)
    Route::prefix('parametres')->name('parametres.')->group(function () {
        Route::post('/ecoles/import', [EcoleController::class, 'import'])->name('ecoles.import');
        Route::resource('ecoles', EcoleController::class)->except('show');
        // Listes de choix de la fiche OEV : groupes de population, qui s'occupe de l'enfant, conditions de vie, vulnérabilités
        Route::prefix('listes/{liste}')->name('listes.')->whereIn('liste', array_keys(ListeReference::listes()))->group(function () {
            Route::get('/', [ListeReferenceController::class, 'index'])->name('index');
            Route::post('/', [ListeReferenceController::class, 'store'])->name('store');
            Route::put('/{element}', [ListeReferenceController::class, 'update'])->name('update');
            Route::delete('/{element}', [ListeReferenceController::class, 'destroy'])->name('destroy');
        });
        // Âge de sortie des OEV (cas général, enfant en situation de handicap)
        Route::get('/age-oev', [AgeOevController::class, 'edit'])->name('age-oev.edit');
        Route::put('/age-oev', [AgeOevController::class, 'update'])->name('age-oev.update');
        // Natures d'appui du parrainage (appuis des partenaires, engagements, extractions)
        Route::resource('natures-appui', NatureAppuiController::class)->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['natures-appui' => 'nature']);
    });
    Route::post('/quick-links', [QuickLinkController::class, 'store'])->name('quick-links.store');
    Route::put('/quick-links/{quickLink}', [QuickLinkController::class, 'update'])->name('quick-links.update');
    Route::delete('/quick-links/{quickLink}', [QuickLinkController::class, 'destroy'])->name('quick-links.destroy');
    Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
    Route::put('/services/{service}', [ServiceController::class, 'update'])->name('services.update');
    Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');
});

// Journal d'audit : consultation et export (administrateurs)
Route::middleware('can:' . Permissions::VOIR_JOURNAL)->group(function () {
    Route::get('/journal', [JournalController::class, 'index'])->name('journal.index');
    Route::get('/journal/export', [JournalController::class, 'export'])->name('journal.export');
});

// Villages d'une commune, chargés à la demande par les listes de localités (tout agent connecté)
Route::get('/localites/communes/{commune}/villages', [VillageController::class, 'parCommune'])->name('localites.villages-commune');
// Écoles d'une commune, chargées à la demande par le formulaire OEV (tout agent connecté)
Route::get('/localites/communes/{commune}/ecoles', [EcoleController::class, 'parCommune'])->name('localites.ecoles-commune');
// Depuis le dossier enfant : le DP (ou le DR) ajoute un établissement de sa zone, ou complète un RIB manquant (droits contrôlés dans le contrôleur)
Route::post('/etablissements', [EtablissementDossierController::class, 'store'])->name('etablissements.store');
Route::patch('/etablissements/{ecole}/rib', [EtablissementDossierController::class, 'rib'])->name('etablissements.rib');

Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
// Ancienne page « Paramètres du compte », réunie au profil : les anciens liens y mènent
Route::get('/settings', [ProfileController::class, 'settings'])->name('settings');
