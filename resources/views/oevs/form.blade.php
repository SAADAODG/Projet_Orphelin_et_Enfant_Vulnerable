@extends('layouts.app')

@use('App\Models\Oev')
@use('App\Models\Ecole')

@php
    $edition = $oev->exists;
    // Le DP peut enregistrer et soumettre au DR en une fois (création, ou dossier en constitution / non conforme)
    $peutSoumettre = auth()->user()->can('constituer dossiers') && (!$edition || $oev->estModifiable());

    // Valeurs à afficher : saisie précédente (après erreur) sinon valeur enregistrée
    $v = fn(string $champ) => old($champ, $oev->{$champ});
    $vDate = fn(string $champ) => old($champ, $oev->{$champ}?->toDateString());
    $vBool = function (string $champ) use ($oev) {
        $valeur = old($champ, $oev->{$champ});
        return $valeur === null || $valeur === '' ? null : ((string) $valeur === '1' || $valeur === true ? '1' : '0');
    };
    $vListe = fn(string $champ) => old($champ, $oev->{$champ} ?? []);
    // Lieu de naissance : id de commune, « autre » si un lieu hors référentiel est saisi
    // Lieu de naissance saisi librement (un ancien dossier rattaché à une commune affiche son nom)
    $lieuNaissance = old('lieu_naissance', $oev->lieuDeNaissance());
    // École en cours : id d'une école du référentiel, « autre » si l'établissement a été saisi (hors liste ou ancien dossier)
    $ecoleChoisie = (string) old('ecole_id', $oev->ecole_id ?? ($oev->etablissement_actuel ? 'autre' : ''));
    $ecolePrecedenteChoisie = (string) old(
        'ecole_precedente_id',
        $oev->ecole_precedente_id ?? ($oev->etablissement_precedent ? 'autre' : ''),
    );
    $lieuProvenanceChoisi = old(
        'lieu_provenance_commune_id',
        $oev->lieu_provenance_commune_id ?? ($oev->lieu_provenance ? 'autre' : ''),
    );
    // Maladies proposées : liste paramétrable (Paramètres > Maladies), éléments actifs
    $maladies = Oev::maladies(true);
    // Classes dont la moyenne est notée sur 10 (préscolaire, primaire)
    $classesSur10 = collect(Oev::NIVEAUX_NOTES_SUR_10)
        ->flatMap(fn($niveau) => array_keys(Oev::classesDuNiveau($niveau)))
        ->values();

    $etapes = [
        1 => ['titre' => 'Enfant & localité', 'icone' => 'bi-person-vcard'],
        2 => ['titre' => 'Parents & tuteur', 'icone' => 'bi-people'],
        3 => ['titre' => 'Situation & santé', 'icone' => 'bi-house-heart'],
        4 => ['titre' => 'Scolarité', 'icone' => 'bi-mortarboard'],
        5 => ['titre' => 'Pièces du dossier', 'icone' => 'bi-folder2-open'],
        6 => ['titre' => 'Récapitulatif', 'icone' => 'bi-clipboard-check'],
    ];
    $etapeFichiers = 5;

    // Étape à ouvrir en cas d'erreur de validation côté serveur
    $champsParEtape = [
        1 => [
            'nom',
            'prenom',
            'sexe',
            'date_naissance',
            'date_naissance_estimee',
            'age_estime',
            'lieu_naissance',
            'nationalite',
            'a_acte_naissance',
            'numero_acte_naissance',
            'groupe_population',
            'region_id',
            'province_id',
            'commune_id',
            'village_id',
            'quartier',
            'lieu_provenance_commune_id',
            'lieu_provenance',
        ],
        2 => [
            'mere_nom',
            'mere_prenoms',
            'mere_vivante',
            'mere_date_deces',
            'mere_deces_confirme',
            'pere_nom',
            'pere_prenoms',
            'pere_vivant',
            'pere_date_deces',
            'pere_deces_confirme',
            'tuteur_lien',
            'tuteur_lien_precision',
            'nom_tuteur',
            'prenom_tuteur',
            'contact_tuteur',
            'tuteur_sexe',
            'tuteur_a_cnib',
            'tuteur_cnib',
            'tuteur_pret_continuer',
            'tuteur_raison_arret',
        ],
        3 => [
            'lieu_de_vie',
            'lieu_de_vie_precision',
            'vulnerabilites',
            'vulnerabilite_precision',
            'handicap',
            'types_handicap',
            'nature_handicap',
            'maladie_chronique',
            'maladie_nom',
            'maladie_precision',
            'suivi_clinique',
            'source_revenu',
            'revenu_menage_annuel',
            'revenu_menage_mensuel',
            'taille_menage',
            'niveau_revenu',
            'logement',
        ],
        4 => [
            'situation_scolaire',
            'parcours',
            'parcours_ecole',
            'systeme_educatif',
            'niveau_etude',
            'raison_non_scolarisation',
            'raison_non_scolarisation_precision',
            'ecole_precedente_id',
            'etablissement_precedent',
            'classe_precedente',
            'moyenne_annuelle',
            'appreciation',
            'performance_scolaire',
            'performance_difficultes',
            'ecole_id',
            'etablissement_actuel',
            'type_etablissement',
            'classe',
            'frais_scolarite',
            'formation_professionnelle',
            'formation_etat',
            'formation_filiere',
            'formation_type_centre',
            'centre_formation_id',
            'formation_duree_mois',
            'formation_duree_recue_mois',
            'souhait_avenir',
            'souhait_avenir_precision',
        ],
        5 => array_keys(Oev::DOCUMENTS),
        // Dossier semblable (homonyme) : confirmation au récapitulatif
        6 => ['doublon'],
    ];
    // Établissement absent de la liste ou sans RIB : ajouté / complété depuis le formulaire (DP, DR pour un complément)
    $peutAjouterEtablissement = auth()->user()->canAny(['constituer dossiers', 'valider dossiers']);

    // Brouillon repris (création seulement) : le formulaire s'ouvre à l'étape enregistrée
    $brouillon ??= null;
    $avecBrouillon = !$edition && auth()->user()->can('constituer dossiers');
    $etapeInitiale = $brouillon && !$errors->any() ? $brouillon->etape : 1;
    foreach ($champsParEtape as $numero => $champs) {
        if ($errors->hasAny($champs)) {
            $etapeInitiale = $numero;
            break;
        }
    }

    $iconesPieces = [
        'demande_manuscrite' => 'bi-envelope-paper',
        'fiche_frais' => 'bi-cash-coin',
        'acte_naissance' => 'bi-file-earmark-text',
        'certificat_scolarite' => 'bi-journal-bookmark',
        'photo' => 'bi-camera',
        'cnib_tuteur' => 'bi-person-badge',
        'bulletin' => 'bi-award',
        'enquete_sociale' => 'bi-clipboard2-check',
    ];
    // Pièce demandée seulement si la condition est remplie (mêmes règles que Oev::pieceRequise)
    $conditionsPieces = [
        'acte_naissance' => 'a_acte_naissance:1',
        'certificat_scolarite' => 'situation_scolaire:scolarise',
        'fiche_frais' => 'situation_scolaire:scolarise',
        'bulletin' => 'situation_scolaire!:non_scolarise&&ecole_precedente_id:*',
        'cnib_tuteur' => 'tuteur_a_cnib:1',
    ];
    // « Situation scolaire et professionnelle » (parcours) : Scolaire, Formation professionnelle ou Néant ; hors de l'école,
    // « jamais scolarisé » ou « a quitté l'école » (parcours_ecole). Les champs situation_scolaire et formation_professionnelle,
    // masqués, en sont déduits (voir majParcours) : les conditions ci-dessous s'appuient sur eux.
    $parcoursChoisi = old('parcours', Oev::parcoursDe($oev->situation_scolaire, $oev->formation_professionnelle));
    $parcoursEcole = old('parcours_ecole', $oev->situation_scolaire === 'scolarise' ? null : $oev->situation_scolaire);
    $sansScolarite = 'situation_scolaire:non_scolarise|descolarise';
    // Formation professionnelle : choisie comme situation ($siFormation('x') ajoute une condition)
    $siFormation = fn(?string $condition = null) => 'parcours:professionnel' . ($condition ? "&&{$condition}" : '');
    // Néant, ou formation achevée : son souhait est demandé (mêmes règles que Oev::sansScolariteNiFormation)
    $sansActivite = 'parcours:neant||parcours:professionnel&&formation_etat:achevee'
        . '||parcours:professionnel&&parcours_ecole:descolarise&&niveau_etude:prescolaire';
    // Souhait « école » formulé selon la situation : retourner à l'école (a quitté l'école)
    $souhaitEcoleSelonSituation = [
        'descolarise' => 'Retourner à l’école',
    ];

    // Limites de taille réelles (application ∩ configuration PHP du serveur)
    $maxFichiersKo = collect(Oev::DOCUMENTS)->keys()->mapWithKeys(fn($t) => [$t => Oev::tailleMaxFichierKo($t)])->all();
    $maxEnvoiKo = Oev::tailleMaxEnvoiKo();
    $enMo = fn(int $ko) => str_replace('.', ',', (string) round($ko / 1024, 1)) . ' Mo';

    $groupesMobiles = implode('|', Oev::GROUPES_MOBILES);
@endphp

@section('title', ($edition ? 'Modifier ' . $oev->reference() : 'Constituer dossier enfant') . ' | OEV')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
    <style nonce="{{ $cspNonce }}">
        .oev-stepper {
            display: flex;
            list-style: none;
            padding: 0;
            margin: 0;
            gap: .5rem;
        }

        .oev-stepper li {
            flex: 1;
            position: relative;
        }

        .oev-stepper li:not(:last-child)::after {
            content: "";
            position: absolute;
            top: 1.25rem;
            left: calc(50% + 1.6rem);
            right: calc(-50% + 1.6rem);
            height: 3px;
            border-radius: 3px;
            background: var(--admin-border);
            transition: background .3s;
        }

        .oev-stepper li.is-done:not(:last-child)::after {
            background: var(--admin-primary);
        }

        .oev-step-btn {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: .4rem;
            width: 100%;
            background: none;
            border: 0;
            padding: 0;
            color: var(--admin-muted);
            font-size: .85rem;
            font-weight: 600;
            text-align: center;
        }

        .oev-step-btn:disabled {
            cursor: default;
        }

        .oev-step-dot {
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 50%;
            display: grid;
            place-items: center;
            font-size: 1.1rem;
            background: var(--admin-surface);
            border: 2px solid var(--admin-border);
            transition: all .25s;
        }

        .oev-stepper li.is-active .oev-step-btn {
            color: var(--admin-primary);
        }

        .oev-stepper li.is-active .oev-step-dot {
            border-color: var(--admin-primary);
            color: var(--admin-primary);
            box-shadow: var(--admin-ring);
        }

        .oev-stepper li.is-done .oev-step-btn {
            color: var(--admin-text);
        }

        .oev-stepper li.is-done .oev-step-dot {
            background: var(--admin-primary);
            border-color: var(--admin-primary);
            color: #fff;
        }

        .oev-step-num {
            font-size: .72rem;
            font-weight: 500;
            color: var(--admin-muted);
            display: block;
        }

        .oev-bloc {
            border: 1px solid var(--admin-border);
            border-radius: 14px;
            padding: 1.25rem;
            background: var(--admin-surface-soft);
            height: 100%;
        }

        .oev-bloc-titre {
            display: flex;
            align-items: center;
            gap: .6rem;
            font-size: 1rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }

        .oev-bloc-titre i {
            width: 2rem;
            height: 2rem;
            border-radius: 10px;
            display: grid;
            place-items: center;
            background: color-mix(in srgb, var(--admin-primary) 12%, transparent);
            color: var(--admin-primary);
        }

        .oev-sous-bloc {
            border-top: 1px dashed var(--admin-border);
            padding-top: 1rem;
            margin-top: .25rem;
        }

        .oev-choix {
            display: flex;
            gap: .5rem;
            flex-wrap: wrap;
        }

        .oev-choix .btn {
            min-width: 5.5rem;
        }

        .oev-cases {
            display: flex;
            gap: .4rem;
            flex-wrap: wrap;
        }

        .oev-cases .btn .bi-check2 {
            display: none;
        }

        .oev-cases .btn-check:checked+.btn .bi-check2 {
            display: inline;
        }

        .oev-cases .btn-check:disabled+.btn {
            opacity: 1;
            cursor: not-allowed;
            border-style: dashed;
        }

        .oev-cases .btn-check:disabled:checked+.btn {
            border-style: solid;
        }

        .oev-auto {
            color: var(--admin-primary);
        }

        .btn-check:checked+.btn .oev-auto {
            color: #fff;
        }

        .oev-statut-calcule {
            display: flex;
            align-items: center;
            gap: .6rem;
            flex-wrap: wrap;
            padding: .75rem 1rem;
            border-radius: 12px;
            background: var(--admin-surface);
            border: 1px solid var(--admin-border);
        }

        .oev-note {
            display: flex;
            gap: .6rem;
            align-items: flex-start;
            padding: .75rem 1rem;
            border-radius: 12px;
            font-size: .85rem;
            background: var(--admin-surface);
            border: 1px dashed var(--admin-border);
            color: var(--admin-muted);
            height: 100%;
        }

        .oev-piece {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: .35rem;
            min-height: 170px;
            padding: 1.25rem;
            text-align: center;
            cursor: pointer;
            height: 100%;
            border: 2px dashed var(--admin-border);
            border-radius: 14px;
            background: var(--admin-surface-soft);
            transition: all .2s;
        }

        .oev-piece:hover,
        .oev-piece:focus-within {
            border-color: var(--admin-primary);
            background: color-mix(in srgb, var(--admin-primary) 5%, var(--admin-surface));
        }

        .oev-piece.is-filled {
            border-style: solid;
            border-color: var(--admin-success);
            background: color-mix(in srgb, var(--admin-success) 6%, var(--admin-surface));
        }

        .oev-piece.is-invalid {
            border-color: var(--admin-danger);
        }

        .oev-piece input[type=file] {
            position: absolute;
            inset: 0;
            opacity: 0;
            cursor: pointer;
        }

        .oev-piece-icone {
            font-size: 2rem;
            color: var(--admin-primary);
            line-height: 1;
        }

        .oev-piece.is-filled .oev-piece-icone {
            color: var(--admin-success);
        }

        .oev-piece-nom {
            font-weight: 700;
        }

        .oev-piece-etat {
            font-size: .8rem;
            color: var(--admin-muted);
            word-break: break-all;
        }

        .oev-piece-apercu {
            width: 64px;
            height: 64px;
            object-fit: cover;
            border-radius: 10px;
        }

        .oev-recap-bloc {
            border: 1px solid var(--admin-border);
            border-radius: 14px;
            padding: 1rem 1.25rem;
            height: 100%;
        }

        .oev-recap-bloc h3 {
            font-size: .95rem;
            font-weight: 700;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: .75rem;
        }

        .oev-recap-bloc dl {
            display: grid;
            grid-template-columns: minmax(8rem, 40%) 1fr;
            gap: .35rem .75rem;
            margin: 0;
            font-size: .875rem;
        }

        .oev-recap-bloc dt {
            color: var(--admin-muted);
            font-weight: 500;
        }

        .oev-recap-bloc dd {
            margin: 0;
            font-weight: 600;
            word-break: break-word;
        }

        .d-contents {
            display: contents;
        }

        .oev-indicatif {
            gap: .45rem;
            font-weight: 600;
        }

        .oev-drapeau {
            border-radius: 2px;
            box-shadow: 0 0 0 1px rgba(0, 0, 0, .12);
            flex-shrink: 0;
        }

        .oev-nav {
            position: sticky;
            bottom: 0;
            z-index: 5;
            background: var(--admin-surface);
            border-top: 1px solid var(--admin-border);
        }

        @media (max-width: 991.98px) {
            .oev-step-label {
                display: none;
            }

            .oev-stepper li:not(:last-child)::after {
                left: calc(50% + 1.5rem);
                right: calc(-50% + 1.5rem);
            }
        }
    </style>
@endpush

@section('content')
    <div class="container-fluid px-3 px-lg-4 py-4">
        <div class="page-heading">
            <div class="page-heading-copy">
                <span class="page-icon"><i class="bi {{ $edition ? 'bi-pencil-square' : 'bi-file-earmark-medical' }}"
                        aria-hidden="true"></i></span>
                <div>
                    <p class="eyebrow mb-1">
                        {{ !$edition ? 'Dossiers enfants' : ($oev->statut_dossier === Oev::ETAT_COMPLEMENT ? 'Validation des dossiers · Complément' : 'Constituer dossier enfant') }}
                    </p>
                    <h1 class="h3 mb-1">
                        {{ $edition ? 'Modifier le dossier ' . $oev->reference() : 'Constituer dossier enfant' }}</h1>
                    <p class="text-muted mb-0">Remplissez les étapes puis vérifiez le récapitulatif. Les champs marqués
                        <span class="text-danger">*</span> sont obligatoires ; les questions s’adaptent à vos réponses.</p>
                </div>
            </div>
            @if ($edition)
                <div class="heading-actions">
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('oevs.show', $oev) }}"><i class="bi bi-x-lg"
                            aria-hidden="true"></i> Annuler</a>
                </div>
            @endif
        </div>

        @unless ($edition)
            <div class="mt-3">@include('oevs._onglets')</div>
        @endunless

        {{-- Rappel de la demande à traiter : non-conformité du DR (pour le DP) ou complément du central (pour le DR) --}}
        @if ($edition && $oev->statut_dossier === Oev::ETAT_COMPLEMENT)
            <div class="alert alert-warning mt-3">
                <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>
                <strong>Complément demandé par le niveau central :</strong> {{ $oev->motif_complement }}
            </div>
        @elseif ($edition && $oev->statut_dossier === Oev::ETAT_NON_CONFORME && $oev->motif_non_conformite)
            <div class="alert alert-danger mt-3">
                <i class="bi bi-x-octagon me-1" aria-hidden="true"></i>
                <strong>Motif de non-conformité (DR) :</strong> {{ $oev->motif_non_conformite }}
            </div>
        @endif

        {{-- Erreurs affichées par SweetAlert (partials/alertes), avec ce rappel sur les fichiers --}}
        @php
            $noteErreursFormulaire = "Les informations saisies ont été conservées, mais les fichiers choisis doivent être sélectionnés à nouveau (étape {$etapeFichiers}).";
        @endphp

        <form id="oevWizard" method="POST" action="{{ $edition ? route('oevs.update', $oev) : route('oevs.store') }}"
            enctype="multipart/form-data" class="mt-3" novalidate data-etape-initiale="{{ $etapeInitiale }}">
            @csrf
            @if ($edition)
                @method('PUT')
            @endif

            <section class="panel">
                {{-- Barre de progression --}}
                <ol class="oev-stepper mb-4" aria-label="Étapes du formulaire">
                    @foreach ($etapes as $numero => $etape)
                        <li data-stepper="{{ $numero }}">
                            <button type="button" class="oev-step-btn" data-aller="{{ $numero }}" disabled>
                                <span class="oev-step-dot"><i class="bi {{ $etape['icone'] }}"
                                        aria-hidden="true"></i></span>
                                <span class="oev-step-label"><span class="oev-step-num">Étape
                                        {{ $numero }}</span>{{ $etape['titre'] }}</span>
                            </button>
                        </li>
                    @endforeach
                </ol>

                {{-- ================= ÉTAPE 1 : Enfant et localité ================= --}}
                <div data-etape="1">
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="oev-bloc">
                                <div class="oev-bloc-titre"><i class="bi bi-person" aria-hidden="true"></i> Identité de
                                    l’enfant</div>
                                <div class="row g-3">
                                    <div class="col-md-4">@include('oevs.champs._texte', [
                                        'nom' => 'nom',
                                        'label' => 'Nom de l’enfant',
                                        'valeur' => $v('nom'),
                                        'max' => 100,
                                        'requis' => true,
                                        'erreur' => 'Le nom est obligatoire.',
                                    ])</div>
                                    <div class="col-md-4">@include('oevs.champs._texte', [
                                        'nom' => 'prenom',
                                        'label' => 'Prénom(s) de l’enfant',
                                        'valeur' => $v('prenom'),
                                        'max' => 150,
                                        'requis' => true,
                                        'erreur' => 'Le(s) prénom(s) sont obligatoires.',
                                    ])</div>
                                    <div class="col-md-4">@include('oevs.champs._texte', [
                                        'nom' => 'nationalite',
                                        'label' => 'Nationalité',
                                        'valeur' => $v('nationalite') ?? ($edition ? null : 'Burkinabè'),
                                        'max' => 100,
                                    ])</div>
                                    <div class="col-md-4">@include('oevs.champs._texte', [
                                        'nom' => 'lieu_naissance',
                                        'label' => 'Lieu de naissance',
                                        'valeur' => $lieuNaissance,
                                        'max' => 150,
                                        'placeholder' => 'Ville ou village, pays',
                                    ])</div>
                                    <div class="col-md-4">@include('oevs.champs._choix', [
                                        'nom' => 'groupe_population',
                                        'label' => 'Groupe de population',
                                        'options' => Oev::groupesPopulation(true),
                                        'valeur' => $v('groupe_population'),
                                        'mode' => 'liste',
                                    ])</div>
                                    <div class="col-md-4">
                                        <span class="form-label d-block">Sexe <span class="text-danger">*</span></span>
                                        <div class="oev-choix" role="radiogroup" aria-label="Sexe">
                                            @foreach (Oev::SEXES as $cle => $label)
                                                <input class="btn-check" type="radio" name="sexe"
                                                    id="sexe-{{ $cle }}" value="{{ $cle }}"
                                                    @checked($v('sexe') === $cle) required
                                                    data-libelle="{{ $label }}">
                                                <label class="btn btn-outline-primary" for="sexe-{{ $cle }}"><i
                                                        class="bi {{ $cle === 'F' ? 'bi-gender-female' : 'bi-gender-male' }}"
                                                        aria-hidden="true"></i> {{ $label }}</label>
                                            @endforeach
                                        </div>
                                        <div class="text-danger small mt-1" data-erreur-groupe="sexe" hidden>Ce choix est
                                            obligatoire.</div>
                                    </div>
                                    <div class="col-md-4">@include('oevs.champs._choix', [
                                        'nom' => 'a_acte_naissance',
                                        'label' => 'L’enfant a-t-il un acte de naissance ?',
                                        'options' => Oev::OUI_NON,
                                        'valeur' => $vBool('a_acte_naissance'),
                                        'requis' => true,
                                        'aide' => 'Oui : date de naissance de l’acte. Non : âge estimatif.',
                                    ])</div>
                                    {{-- Avec acte : date exacte et numéro de l'acte --}}
                                    <div class="col-md-4" data-si="a_acte_naissance:1">
                                        @include('oevs.champs._texte', [
                                            'nom' => 'date_naissance',
                                            'label' => 'Date de naissance',
                                            'valeur' => $vDate('date_naissance'),
                                            'type' => 'date',
                                            'requisSi' => 'a_acte_naissance:1',
                                            'attributs' =>
                                                'min="' .
                                                now()->subYears(App\Models\ParametreOev::ageLimite(true))->addDay()->toDateString() .
                                                '" max="' .
                                                now()->toDateString() .
                                                '"',
                                            'erreur' =>
                                                'Date valide requise (moins de ' .
                                                App\Models\ParametreOev::ageLimite() .
                                                ' ans, ' .
                                                App\Models\ParametreOev::ageLimite(true) .
                                                ' en situation de handicap ; pas de date future).',
                                        ])
                                        <div class="form-text" data-age-calcule></div>
                                    </div>
                                    <div class="col-md-4" data-si="a_acte_naissance:1">@include('oevs.champs._texte', [
                                        'nom' => 'numero_acte_naissance',
                                        'label' => 'N° de l’acte de naissance',
                                        'valeur' => $v('numero_acte_naissance'),
                                        'max' => 50,
                                        'requisSi' => 'a_acte_naissance:1',
                                        'placeholder' => 'Numéro inscrit sur l’acte',
                                        'erreur' => 'Saisissez le numéro de l’acte de naissance.',
                                    ])</div>
                                    {{-- Sans acte : âge estimatif (la date enregistrée devient le 1er janvier de l'année estimée) --}}
                                    @php
                                        $ageEstime = old('age_estime', ! $oev->a_acte_naissance && $oev->date_naissance ? $oev->date_naissance->age : null);
                                    @endphp
                                    <div class="col-md-4" data-si="a_acte_naissance:0">@include('oevs.champs._texte', [
                                        'nom' => 'age_estime',
                                        'label' => 'Âge estimatif (en années)',
                                        'valeur' => $ageEstime,
                                        'type' => 'number',
                                        'requisSi' => 'a_acte_naissance:0',
                                        'attributs' => 'min="0" max="' . (App\Models\ParametreOev::ageLimite(true) - 1) . '" step="1" inputmode="numeric"',
                                        'placeholder' => 'ex : 8',
                                        'erreur' =>
                                            'Âge requis (moins de ' .
                                            App\Models\ParametreOev::ageLimite() .
                                            ' ans, ' .
                                            App\Models\ParametreOev::ageLimite(true) .
                                            ' en situation de handicap).',
                                    ])</div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="oev-bloc">
                                <div class="oev-bloc-titre"><i class="bi bi-geo-alt" aria-hidden="true"></i> Adresse
                                    actuelle de l’enfant</div>
                                <div class="row g-3">
                                    {{-- Région > Province > Commune > Village : listes du référentiel des localités (limitées à la zone de l'agent) --}}
                                    <div class="col-12">
                                        @include('partials.localite-selects', [
                                            'localites' => $localitesZone,
                                            'avecVillage' => true,
                                            'libelleVillage' => 'Village / ville',
                                            'valeurs' => $oev->only([
                                                'region_id',
                                                'province_id',
                                                'commune_id',
                                                'village_id',
                                            ]),
                                            'colonnes' => [
                                                'region_id' => 'col-md-3',
                                                'province_id' => 'col-md-3',
                                                'commune_id' => 'col-md-3',
                                                'village_id' => 'col-md-3',
                                            ],
                                        ])
                                    </div>
                                    <div class="col-md-6">@include('oevs.champs._texte', [
                                        'nom' => 'quartier',
                                        'label' => 'Quartier',
                                        'valeur' => $v('quartier'),
                                        'max' => 150,
                                        'placeholder' =>
                                            'Quartier, hameau, repère… (ou village non encore enregistré)',
                                    ])</div>
                                    {{-- Lieu de provenance (enfant déplacé, réfugié…) : commune du référentiel, ou « autre lieu » à préciser --}}
                                    <div class="col-md-6" data-si="groupe_population:{{ $groupesMobiles }}">
                                        <label class="form-label" for="lieu_provenance_commune_id">Lieu de provenance de
                                            l’enfant</label>
                                        <select
                                            class="form-select @error('lieu_provenance_commune_id') is-invalid @enderror"
                                            id="lieu_provenance_commune_id" name="lieu_provenance_commune_id">
                                            <option value="">Sélectionner la commune d’origine…</option>
                                            @foreach ($localites as $regionLieu)
                                                @foreach ($regionLieu['provinces'] as $provinceLieu)
                                                    <optgroup
                                                        label="{{ $provinceLieu['nom'] }} ({{ $regionLieu['nom'] }})">
                                                        @foreach ($provinceLieu['communes'] as $communeLieu)
                                                            <option value="{{ $communeLieu['id'] }}"
                                                                @selected((string) $lieuProvenanceChoisi === (string) $communeLieu['id'])>{{ $communeLieu['nom'] }}
                                                            </option>
                                                        @endforeach
                                                    </optgroup>
                                                @endforeach
                                            @endforeach
                                            <option value="autre" @selected($lieuProvenanceChoisi === 'autre')>Autre lieu / hors du
                                                Burkina Faso</option>
                                        </select>
                                        <div class="invalid-feedback">
                                            {{ $errors->first('lieu_provenance_commune_id') ?: 'Choisissez le lieu de provenance dans la liste.' }}
                                        </div>
                                    </div>
                                    <div class="col-md-6"
                                        data-si="groupe_population:{{ $groupesMobiles }}&&lieu_provenance_commune_id:autre">
                                        @include('oevs.champs._texte', [
                                            'nom' => 'lieu_provenance',
                                            'label' => 'Précisez le lieu de provenance',
                                            'valeur' => $v('lieu_provenance'),
                                            'max' => 150,
                                            'requis' => true,
                                            'placeholder' => 'Ville, pays',
                                            'erreur' => 'Précisez le lieu de provenance.',
                                        ])</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ================= ÉTAPE 2 : Parents et tuteur ================= --}}
                <div data-etape="2" hidden>
                    <div class="row g-3">
                        @foreach (['mere' => ['titre' => 'Mère', 'vivant' => 'mere_vivante', 'question' => 'La mère est-elle vivante ?', 'icone' => 'bi-gender-female'], 'pere' => ['titre' => 'Père', 'vivant' => 'pere_vivant', 'question' => 'Le père est-il vivant ?', 'icone' => 'bi-gender-male']] as $parent => $p)
                            <div class="col-lg-6">
                                <div class="oev-bloc">
                                    <div class="oev-bloc-titre"><i class="bi {{ $p['icone'] }}"
                                            aria-hidden="true"></i> {{ $p['titre'] }}</div>
                                    <div class="row g-3">
                                        {{-- Obligatoires quand ce parent s'occupe de l'enfant : ils sont repris comme nom du tuteur --}}
                                        <div class="col-sm-5">@include('oevs.champs._texte', [
                                            'nom' => "{$parent}_nom",
                                            'label' => 'Nom',
                                            'valeur' => $v("{$parent}_nom"),
                                            'max' => 100,
                                            'requisSi' => "tuteur_lien:{$parent}|parents",
                                            'erreur' => 'Obligatoire : ce parent s’occupe de l’enfant.',
                                        ])</div>
                                        <div class="col-sm-7">@include('oevs.champs._texte', [
                                            'nom' => "{$parent}_prenoms",
                                            'label' => 'Prénoms',
                                            'valeur' => $v("{$parent}_prenoms"),
                                            'max' => 150,
                                            'requisSi' => "tuteur_lien:{$parent}|parents",
                                            'erreur' => 'Obligatoire : ce parent s’occupe de l’enfant.',
                                        ])</div>
                                        <div class="col-12">@include('oevs.champs._choix', [
                                            'nom' => $p['vivant'],
                                            'label' => $p['question'],
                                            'options' => Oev::PARENT_VIVANT,
                                            'valeur' => $v($p['vivant']),
                                            'requis' => true,
                                        ])</div>
                                        <div class="col-12" data-si="{{ $p['vivant'] }}:non">
                                            <div class="row g-3 oev-sous-bloc">
                                                <div class="col-sm-6">
                                                    @include('oevs.champs._texte', [
                                                        'nom' => "{$parent}_date_deces",
                                                        'label' => 'Date du décès',
                                                        'valeur' => $vDate("{$parent}_date_deces"),
                                                        'type' => 'date',
                                                        'attributs' =>
                                                            'max="' .
                                                            now()->toDateString() .
                                                            '" data-deces="' .
                                                            $parent .
                                                            '"',
                                                        'erreur' =>
                                                            $parent === 'mere'
                                                                ? 'La mère ne peut pas être décédée avant la naissance de l’enfant.'
                                                                : 'Le père ne peut pas être décédé plus de 9 mois avant la naissance de l’enfant.',
                                                    ])
                                                </div>
                                                <div class="col-sm-6">@include('oevs.champs._choix', [
                                                    'nom' => "{$parent}_deces_confirme",
                                                    'label' =>
                                                        'Décès confirmé par une autre source que l’enfant ?',
                                                    'options' => Oev::OUI_NON,
                                                    'valeur' => $vBool("{$parent}_deces_confirme"),
                                                ])</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach

                        <div class="col-12">
                            <div class="oev-statut-calcule">
                                <i class="bi bi-magic text-primary" aria-hidden="true"></i>
                                <span class="small text-muted">Statut OEV déterminé automatiquement :</span>
                                <span class="oev-statut" data-statut-calcule>—</span>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="oev-bloc">
                                {{-- Titre adapté aux parents encore en vie : « Père ou tuteur… », « Mère ou tuteur… » ou « Tuteur… » --}}
                                <div class="oev-bloc-titre"><i class="bi bi-person-heart" aria-hidden="true"></i> <span
                                        data-titre-tuteur>Parent ou tuteur qui s’occupe de l’enfant</span></div>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label" for="tuteur_lien">Qui s’occupe de l’enfant ? <span
                                                class="text-danger">*</span></label>
                                        <select class="form-select @error('tuteur_lien') is-invalid @enderror"
                                            id="tuteur_lien" name="tuteur_lien" required>
                                            <option value="">Sélectionner…</option>
                                            @foreach (Oev::liensTuteur(true) as $cle => $label)
                                                {{-- Les parents ne sont proposés que s'ils sont déclarés vivants --}}
                                                <option value="{{ $cle }}" @selected($v('tuteur_lien') === $cle)
                                                    @if ($cle === 'mere') data-masquer-si="mere_vivante!:oui" @elseif ($cle === 'pere') data-masquer-si="pere_vivant!:oui" @elseif ($cle === 'parents') data-masquer-si="mere_vivante!:oui||pere_vivant!:oui" @endif>
                                                    {{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <div class="invalid-feedback">
                                            {{ $errors->first('tuteur_lien') ?: 'Indiquez qui s’occupe de l’enfant.' }}
                                        </div>
                                    </div>
                                    <div class="col-md-4" data-si="tuteur_lien:autre_parent">@include('oevs.champs._texte', [
                                        'nom' => 'tuteur_lien_precision',
                                        'label' => 'Quel membre de la famille ?',
                                        'valeur' => $v('tuteur_lien_precision'),
                                        'max' => 100,
                                        'requis' => true,
                                        'placeholder' => 'ex : cousin, belle-mère…',
                                        'erreur' => 'Précisez le lien.',
                                    ])
                                    </div>

                                    {{-- Tuteur autre qu'un parent : identité à saisir --}}
                                    <div class="col-sm-5 col-md-4" data-si="tuteur_lien!:parents|mere|pere">
                                        @include('oevs.champs._texte', [
                                            'nom' => 'nom_tuteur',
                                            'label' => 'Nom du tuteur',
                                            'valeur' => $v('nom_tuteur'),
                                            'max' => 100,
                                            'requis' => true,
                                            'erreur' => 'Le nom est obligatoire.',
                                        ])</div>
                                    <div class="col-sm-7 col-md-4" data-si="tuteur_lien!:parents|mere|pere">
                                        @include('oevs.champs._texte', [
                                            'nom' => 'prenom_tuteur',
                                            'label' => 'Prénom(s) du tuteur',
                                            'valeur' => $v('prenom_tuteur'),
                                            'max' => 150,
                                            'requis' => true,
                                            'erreur' => 'Le(s) prénom(s) sont obligatoires.',
                                        ])</div>
                                    <div class="col-md-4" data-si="tuteur_lien!:parents|mere|pere">
                                        @include('oevs.champs._choix', [
                                            'nom' => 'tuteur_sexe',
                                            'label' => 'Sexe du tuteur',
                                            'options' => ['M' => 'Homme', 'F' => 'Femme'],
                                            'valeur' => $v('tuteur_sexe'),
                                            'requis' => true,
                                        ])</div>

                                    <div class="col-md-4">
                                        <label class="form-label" for="contact_tuteur">Téléphone du parent / tuteur <span
                                                class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text oev-indicatif" title="Burkina Faso">
                                                <svg class="oev-drapeau" viewBox="0 0 30 20" width="24"
                                                    height="16">
                                                    <title>Drapeau du Burkina Faso</title>
                                                    <rect width="30" height="10" fill="#EF2B2D" />
                                                    <rect y="10" width="30" height="10" fill="#009E49" />
                                                    <polygon fill="#FCD116"
                                                        points="15,6.7 15.74,8.98 18.14,8.98 16.2,10.39 16.94,12.67 15,11.26 13.06,12.67 13.8,10.39 11.86,8.98 14.26,8.98" />
                                                </svg>
                                                <span>{{ Oev::INDICATIF }}</span>
                                            </span>
                                            <input class="form-control @error('contact_tuteur') is-invalid @enderror"
                                                id="contact_tuteur" name="contact_tuteur" type="text"
                                                inputmode="numeric" autocomplete="tel-national"
                                                value="{{ $v('contact_tuteur') ? implode(' ', str_split(Oev::numeroLocal($v('contact_tuteur')), 2)) : '' }}"
                                                placeholder="70 12 34 56" pattern="\d{2} \d{2} \d{2} \d{2}" required>
                                            <div class="invalid-feedback">
                                                {{ $errors->first('contact_tuteur') ?: 'Saisissez les 8 chiffres du numéro (ex : 70 12 34 56).' }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">@include('oevs.champs._choix', [
                                        'nom' => 'tuteur_a_cnib',
                                        'label' => 'Possède une CNIB ?',
                                        'options' => Oev::OUI_NON,
                                        'valeur' => $vBool('tuteur_a_cnib'),
                                        'requis' => true,
                                        'aide' =>
                                            'Pour les deux parents : celle du parent référent. Détermine si la CNIB est demandée dans les pièces.',
                                    ])</div>
                                    <div class="col-md-4" data-si="tuteur_a_cnib:1">@include('oevs.champs._texte', [
                                        'nom' => 'tuteur_cnib',
                                        'label' => 'N° CNIB',
                                        'valeur' => $v('tuteur_cnib'),
                                        'max' => 50,
                                        'requis' => true,
                                        'erreur' => 'Saisissez le numéro de CNIB.',
                                    ])</div>
                                    <div class="col-md-4">@include('oevs.champs._choix', [
                                        'nom' => 'tuteur_pret_continuer',
                                        'label' => 'Prêt à continuer à s’occuper de l’enfant ?',
                                        'options' => Oev::OUI_NON,
                                        'valeur' => $vBool('tuteur_pret_continuer'),
                                        'requis' => true,
                                    ])</div>
                                    <div class="col-md-8" data-si="tuteur_pret_continuer:0">@include('oevs.champs._texte', [
                                        'nom' => 'tuteur_raison_arret',
                                        'label' => 'Pourquoi ne peut-il (elle) pas continuer ?',
                                        'valeur' => $v('tuteur_raison_arret'),
                                        'max' => 255,
                                        'requis' => true,
                                        'placeholder' => 'ex : manque de moyens, maladie, départ…',
                                        'erreur' => 'Indiquez la raison.',
                                    ])
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ================= ÉTAPE 3 : Situation et santé ================= --}}
                <div data-etape="3" hidden>
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="oev-bloc">
                                <div class="oev-bloc-titre"><i class="bi bi-house-heart" aria-hidden="true"></i>
                                    Conditions de vie</div>
                                <div class="row g-3">
                                    <div class="col-12">@include('oevs.champs._choix', [
                                        'nom' => 'lieu_de_vie',
                                        'label' => 'Où vit l’enfant ?',
                                        'options' => Oev::lieuxDeVie(true),
                                        'valeur' => $v('lieu_de_vie'),
                                        'mode' => 'liste',
                                    ])</div>
                                    <div class="col-12" data-si="lieu_de_vie:autre">@include('oevs.champs._texte', [
                                        'nom' => 'lieu_de_vie_precision',
                                        'label' => 'Précisez le lieu de vie',
                                        'valeur' => $v('lieu_de_vie_precision'),
                                        'max' => 150,
                                        'requis' => true,
                                        'erreur' => 'Précisez le lieu de vie.',
                                    ])</div>
                                    <div class="col-12">@include('oevs.champs._choix', [
                                        'nom' => 'handicap',
                                        'label' => 'Enfant en situation de handicap ?',
                                        'options' => Oev::OUI_NON,
                                        'valeur' => $vBool('handicap') ?? ($edition ? '0' : null),
                                        'requis' => true,
                                    ])</div>
                                    <div class="col-12" data-si="handicap:1">
                                        <div class="row g-3 oev-sous-bloc">
                                            <div class="col-12">@include('oevs.champs._cases', [
                                                'nom' => 'types_handicap',
                                                'label' => 'Type de handicap',
                                                'options' => Oev::TYPES_HANDICAP,
                                                'valeurs' => $vListe('types_handicap'),
                                                'requis' => true,
                                            ])</div>
                                            {{-- Détails demandés seulement pour le type « Autres » --}}
                                            <div class="col-12" data-si="types_handicap[]:autre">@include('oevs.champs._texte', [
                                                'nom' => 'nature_handicap',
                                                'label' => 'Précisez le handicap',
                                                'valeur' => $v('nature_handicap'),
                                                'max' => 255,
                                                'requis' => true,
                                                'erreur' => 'Précisez le handicap.',
                                            ])</div>
                                        </div>
                                    </div>
                                    <div class="col-12">@include('oevs.champs._choix', [
                                        'nom' => 'maladie_chronique',
                                        'label' => 'L’enfant souffre-t-il d’une maladie ?',
                                        'options' => Oev::OUI_NON,
                                        'valeur' => $vBool('maladie_chronique'),
                                    ])</div>
                                    <div class="col-12" data-si="maladie_chronique:1">
                                        <div class="row g-3 oev-sous-bloc">
                                            {{-- Liste paramétrable : Paramètres > Maladies --}}
                                            <div class="col-sm-7">@include('oevs.champs._choix', [
                                                'nom' => 'maladie_nom',
                                                'label' => 'Maladie',
                                                'options' => $maladies,
                                                'valeur' => $v('maladie_nom'),
                                                'mode' => 'liste',
                                                'requis' => true,
                                            ])</div>
                                            <div class="col-sm-5">@include('oevs.champs._choix', [
                                                'nom' => 'suivi_clinique',
                                                'label' => 'Suivi clinique ?',
                                                'options' => Oev::OUI_NON,
                                                'valeur' => $vBool('suivi_clinique'),
                                                'requis' => true,
                                            ])</div>
                                            <div class="col-12" data-si="maladie_nom:autre">@include('oevs.champs._texte', [
                                                'nom' => 'maladie_precision',
                                                'label' => 'Précisez la maladie',
                                                'valeur' => $v('maladie_precision'),
                                                'max' => 150,
                                                'requis' => true,
                                                'erreur' => 'Précisez la maladie.',
                                            ])</div>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        @include('oevs.champs._cases', [
                                            'nom' => 'vulnerabilites',
                                            'label' => 'Situations de vulnérabilité',
                                            'options' => Oev::vulnerabilites(true),
                                            'valeurs' => $vListe('vulnerabilites'),
                                            'automatiques' => [
                                                'orphelin' => 'mere_vivante:non||pere_vivant:non',
                                                'handicap' => 'handicap:1',
                                                'sans_acte_naissance' => 'a_acte_naissance:0',
                                                // Saisi une seule fois : question « L'enfant souffre-t-il d'une maladie ? » (plus haut)
                                                'sante_grave' => 'maladie_chronique:1',
                                            ],
                                            'conditions' => ['grossesse' => 'sexe:F'],
                                        ])
                                    </div>
                                    <div class="col-12" data-si="vulnerabilites[]:autre">@include('oevs.champs._texte', [
                                        'nom' => 'vulnerabilite_precision',
                                        'label' => 'Autre situation (précisez)',
                                        'valeur' => $v('vulnerabilite_precision'),
                                        'max' => 255,
                                        'requis' => true,
                                        'erreur' => 'Précisez la situation.',
                                    ])
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="oev-bloc">
                                <div class="oev-bloc-titre"><i class="bi bi-wallet2" aria-hidden="true"></i> Situation du
                                    ménage</div>
                                <div class="row g-3">
                                    <div class="col-12">@include('oevs.champs._choix', [
                                        'nom' => 'source_revenu',
                                        'label' => 'Source du revenu',
                                        'options' => Oev::SOURCES_REVENU,
                                        'valeur' => $v('source_revenu'),
                                        'mode' => 'liste',
                                        'masquerSi' => array_fill_keys(
                                            Oev::SOURCES_REVENU_PARENTS_VIVANTS,
                                            'mere_vivante:non&&pere_vivant:non'),
                                    ])</div>
                                    {{-- Revenu estimatif : le niveau du revenu est classé d'office (seuil national de pauvreté par personne) --}}
                                    <div class="col-sm-7">
                                        {{-- Saisi par mois ; enregistré par an (×12) pour classer le niveau du revenu. Facultatif :
                                             non renseigné, le niveau est « faible » par défaut --}}
                                        <label class="form-label" for="revenu_menage_mensuel">Revenu mensuel estimé du ménage <span class="text-muted small">(facultatif)</span></label>
                                        <div class="input-group">
                                            <input class="form-control @error('revenu_menage_annuel') is-invalid @enderror"
                                                id="revenu_menage_mensuel" name="revenu_menage_mensuel" type="number"
                                                min="0" step="1" inputmode="numeric"
                                                value="{{ old('revenu_menage_mensuel', $oev->revenu_menage_annuel === null ? null : (int) round($oev->revenu_menage_annuel / 12)) }}"
                                                placeholder="ex : 50000">
                                            <span class="input-group-text">FCFA / mois</span>
                                            <div class="invalid-feedback">
                                                {{ $errors->first('revenu_menage_annuel') ?: 'Montant invalide.' }}</div>
                                        </div>
                                    </div>
                                    <div class="col-sm-5">
                                        <label class="form-label" for="taille_menage">Personnes du ménage <span
                                                class="text-danger" data-si="revenu_menage_mensuel:*">*</span></label>
                                        <input class="form-control @error('taille_menage') is-invalid @enderror"
                                            id="taille_menage" name="taille_menage" type="number" min="1" max="100"
                                            step="1" inputmode="numeric" value="{{ $v('taille_menage') }}"
                                            data-requis-si="revenu_menage_mensuel:*">
                                        <div class="invalid-feedback">
                                            {{ $errors->first('taille_menage') ?: 'Indiquez le nombre de personnes (au moins 1).' }}
                                        </div>
                                    </div>
                                    {{-- Le niveau du revenu est classé par le serveur (Oev::niveauRevenuSelon), sans être affiché ici --}}
                                    <div class="col-12">@include('oevs.champs._choix', [
                                        'nom' => 'logement',
                                        'label' => 'Logement',
                                        'options' => Oev::LOGEMENTS,
                                        'valeur' => $v('logement'),
                                        'mode' => 'liste',
                                    ])</div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                {{-- ================= ÉTAPE 4 : Scolarité ================= --}}
                <div data-etape="4" hidden>
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="oev-bloc">
                                <div class="oev-bloc-titre"><i class="bi bi-backpack" aria-hidden="true"></i> Scolarité et
                                    formation</div>
                                <div class="row g-3">
                                    <div class="col-md-6">@include('oevs.champs._choix', [
                                        'nom' => 'parcours',
                                        'label' => 'Situation scolaire et professionnelle',
                                        'options' => Oev::PARCOURS,
                                        'valeur' => $parcoursChoisi,
                                        'requis' => true,
                                    ])</div>
                                    <div class="col-md-6" data-si="parcours:professionnel|neant">@include('oevs.champs._choix', [
                                        'nom' => 'parcours_ecole',
                                        'label' => 'L’enfant a-t-il déjà été à l’école ?',
                                        'options' => Oev::PARCOURS_ECOLE,
                                        'valeur' => $parcoursEcole,
                                        'requis' => true,
                                    ])</div>
                                    {{-- Déduits de la réponse ci-dessus (majParcours) ; lus par les conditions d'affichage --}}
                                    <input type="text" name="situation_scolaire" value="{{ $v('situation_scolaire') }}" hidden data-deduit>
                                    <input type="text" name="formation_professionnelle" value="{{ $vBool('formation_professionnelle') }}" hidden data-deduit>
                                    @error('situation_scolaire')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
                                    <div class="col-md-4" data-si="situation_scolaire:scolarise|descolarise">
                                        <label class="form-label" for="niveau_etude"><span
                                                data-si="situation_scolaire:scolarise">Niveau d’étude actuel</span><span
                                                data-si="situation_scolaire:descolarise">Dernier niveau d’étude</span>
                                            <span class="text-danger">*</span></label>
                                        <select class="form-select @error('niveau_etude') is-invalid @enderror"
                                            id="niveau_etude" name="niveau_etude" required>
                                            <option value="">Sélectionner…</option>
                                            @foreach (Oev::NIVEAUX_ETUDE as $cle => $label)
                                                <option value="{{ $cle }}" @selected($v('niveau_etude') === $cle)>
                                                    {{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <div class="invalid-feedback">
                                            {{ $errors->first('niveau_etude') ?: 'Indiquez le niveau d’étude.' }}</div>
                                    </div>
                                    <div class="col-md-4" data-si="situation_scolaire:non_scolarise|descolarise">
                                        <label class="form-label" for="raison_non_scolarisation">Raison principale <span
                                                class="text-danger">*</span></label>
                                        <select class="form-select @error('raison_non_scolarisation') is-invalid @enderror"
                                            id="raison_non_scolarisation" name="raison_non_scolarisation" required>
                                            <option value="">Sélectionner…</option>
                                            @foreach (Oev::RAISONS_NON_SCOLARISATION as $cle => $label)
                                                <option value="{{ $cle }}" @selected($v('raison_non_scolarisation') === $cle)>
                                                    {{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <div class="invalid-feedback">
                                            {{ $errors->first('raison_non_scolarisation') ?: 'Indiquez pourquoi l’enfant n’est pas scolarisé.' }}
                                        </div>
                                    </div>
                                    <div class="col-md-4"
                                        data-si="situation_scolaire:non_scolarise|descolarise&&raison_non_scolarisation:autre">
                                        @include('oevs.champs._texte', [
                                            'nom' => 'raison_non_scolarisation_precision',
                                            'label' => 'Précisez la raison',
                                            'valeur' => $v('raison_non_scolarisation_precision'),
                                            'max' => 255,
                                            'requis' => true,
                                            'erreur' => 'Précisez la raison.',
                                        ])</div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12" data-si="situation_scolaire!:non_scolarise">
                            <div class="oev-bloc">
                                <div class="oev-bloc-titre"><i class="bi bi-clock-history" aria-hidden="true"></i> Année
                                    précédente</div>
                                <div class="row g-3">
                                    <div class="col-md-6">@include('oevs.champs._ecole', [
                                        'nom' => 'ecole_precedente_id',
                                        'label' => 'Établissement fréquenté',
                                        'valeur' => $ecolePrecedenteChoisie,
                                        'vide' => 'Non renseigné',
                                    ])</div>
                                    <div class="col-md-6" data-si="ecole_precedente_id:autre">
                                        @include('oevs.champs._texte', [
                                            'nom' => 'etablissement_precedent',
                                            'label' => 'Nom de l’établissement',
                                            'valeur' => $v('etablissement_precedent'),
                                            'max' => 255,
                                            'requis' => true,
                                            'placeholder' =>
                                                'Établissement absent de la liste (lycée, collège, autre commune…)',
                                            'erreur' => 'Saisissez le nom de l’établissement.',
                                        ])</div>
                                    <div class="col-md-3" data-si="ecole_precedente_id:*">
                                        <label class="form-label" for="classe_precedente">Classe <span
                                                class="text-danger" data-si="moyenne_annuelle:*">*</span></label>
                                        <select class="form-select @error('classe_precedente') is-invalid @enderror"
                                            id="classe_precedente" name="classe_precedente">
                                            <option value="">Sélectionner…</option>
                                            @foreach (Oev::CLASSES as $niveau => $classes)
                                                <optgroup label="{{ Oev::NIVEAUX_ETUDE[$niveau] }}">
                                                    @foreach ($classes as $cle => $label)
                                                        <option value="{{ $cle }}"
                                                            data-niveau="{{ $niveau }}"
                                                            data-rang="{{ Oev::rangClasse($cle) }}"
                                                            @selected($v('classe_precedente') === $cle)>{{ $label }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                        <div class="invalid-feedback">
                                            {{ $errors->first('classe_precedente') ?: 'Indiquez la classe (elle fixe le barème de la moyenne).' }}
                                        </div>
                                    </div>
                                    <div class="col-md-3" data-si="ecole_precedente_id:*">
                                        <label class="form-label" for="moyenne_annuelle">Moyenne annuelle obtenue</label>
                                        <div class="input-group">
                                            <input class="form-control @error('moyenne_annuelle') is-invalid @enderror"
                                                id="moyenne_annuelle" name="moyenne_annuelle" type="number"
                                                step="0.01" min="0" max="20"
                                                value="{{ $v('moyenne_annuelle') }}">
                                            <span class="input-group-text" data-bareme>/ 20</span>
                                            <div class="invalid-feedback" data-bareme-erreur>
                                                {{ $errors->first('moyenne_annuelle') ?: 'Moyenne entre 0 et 20.' }}</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6" data-si="ecole_precedente_id:*">
                                        <span class="form-label d-block">Appréciation</span>
                                        <div class="oev-choix" role="radiogroup" aria-label="Appréciation">
                                            @foreach (Oev::APPRECIATIONS as $cle => $label)
                                                <input class="btn-check" type="radio" name="appreciation"
                                                    id="appreciation-{{ $cle }}" value="{{ $cle }}"
                                                    @checked($v('appreciation') === $cle) data-libelle="{{ $label }}">
                                                <label
                                                    class="btn btn-outline-{{ $cle === 'admis' ? 'success' : ($cle === 'redouble' ? 'warning' : 'danger') }}"
                                                    for="appreciation-{{ $cle }}">{{ $label }}</label>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12" data-si="situation_scolaire:scolarise">
                            <div class="oev-bloc">
                                <div class="oev-bloc-titre"><i class="bi bi-mortarboard" aria-hidden="true"></i> Année en
                                    cours</div>
                                <div class="row g-3">
                                    <div class="col-md-6">@include('oevs.champs._ecole', [
                                        'nom' => 'ecole_id',
                                        'label' => 'Établissement fréquenté',
                                        'valeur' => $ecoleChoisie,
                                        'requis' => true,
                                        'vide' => 'Choisir l’établissement…',
                                    ])</div>
                                    <div class="col-md-6" data-si="ecole_id:autre">@include('oevs.champs._texte', [
                                        'nom' => 'etablissement_actuel',
                                        'label' => 'Nom de l’établissement',
                                        'valeur' => $v('etablissement_actuel'),
                                        'max' => 255,
                                        'requis' => true,
                                        'placeholder' =>
                                            'Établissement absent de la liste (lycée, collège, autre commune…)',
                                        'erreur' => 'Saisissez le nom de l’établissement.',
                                    ])</div>
                                    {{-- RIB propre au dossier : seulement pour un établissement sans RIB connu (école du fichier sans RIB, ou « Autre ») --}}
                                    <div class="col-md-6" data-rib-dossier hidden>@include('oevs.champs._texte', [
                                        'nom' => 'rib_etablissement',
                                        'label' => 'RIB de l’établissement',
                                        'valeur' => $v('rib_etablissement'),
                                        'max' => 60,
                                        'placeholder' => 'Code banque, guichet, n° de compte, clé RIB',
                                    ])</div>
                                    {{-- Public ou privé et système éducatif : affichés (non modifiables) quand le fichier des écoles les donne ;
                                         à choisir sinon (« Autre », école sans ces données). Voir majSelonEcole. --}}
                                    <div class="col-md-6">
                                        <div data-manuel="type_etablissement">@include('oevs.champs._choix', [
                                            'nom' => 'type_etablissement',
                                            'label' => 'Public ou privé',
                                            'options' => Oev::TYPES_ETABLISSEMENT,
                                            'valeur' => $v('type_etablissement'),
                                            'requis' => true,
                                        ])</div>
                                        <div data-fixe="type_etablissement" hidden>
                                            <span class="form-label d-block">Public ou privé</span>
                                            <div class="fw-semibold py-1" data-fixe-valeur></div>
                                            <div class="form-text"><i class="bi bi-magic" aria-hidden="true"></i> D’après le fichier des écoles</div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div data-fixe="systeme_educatif" hidden>
                                            <span class="form-label d-block">Système éducatif</span>
                                            <div class="fw-semibold py-1" data-fixe-valeur></div>
                                            <div class="form-text"><i class="bi bi-magic" aria-hidden="true"></i> D’après le fichier des écoles</div>
                                        </div>
                                        <div data-manuel="systeme_educatif">
                                        <label class="form-label" for="systeme_educatif">Système éducatif <span
                                                class="text-danger">*</span></label>
                                        <select class="form-select @error('systeme_educatif') is-invalid @enderror"
                                            id="systeme_educatif" name="systeme_educatif" required>
                                            <option value="">Sélectionner…</option>
                                            @foreach (Oev::SYSTEMES_EDUCATIFS as $cle => $label)
                                                <option value="{{ $cle }}" @selected($v('systeme_educatif') === $cle)>
                                                    {{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <div class="invalid-feedback">
                                            {{ $errors->first('systeme_educatif') ?: 'Choisissez le système éducatif.' }}
                                        </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label" for="classe">Classe <span
                                                class="text-danger">*</span></label>
                                        <select class="form-select @error('classe') is-invalid @enderror" id="classe"
                                            name="classe" required>
                                            <option value="" data-invite>Choisissez d’abord le niveau…</option>
                                            @foreach (Oev::CLASSES as $niveau => $classes)
                                                @foreach ($classes as $cle => $label)
                                                    <option value="{{ $cle }}"
                                                        data-niveau="{{ $niveau }}"
                                                        data-rang="{{ Oev::rangClasse($cle) }}"
                                                        @selected($v('classe') === $cle && $v('niveau_etude') === $niveau)>{{ $label }}</option>
                                                @endforeach
                                            @endforeach
                                        </select>
                                        <div class="form-text" data-aide-classe hidden></div>
                                        <div class="invalid-feedback">
                                            {{ $errors->first('classe') ?: 'Choisissez la classe correspondant au niveau (pas en dessous de celle de l’année précédente).' }}
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label" for="frais_scolarite">Frais de scolarité</label>
                                        <div class="input-group">
                                            <input class="form-control @error('frais_scolarite') is-invalid @enderror"
                                                id="frais_scolarite" name="frais_scolarite" type="number"
                                                min="0" step="1" value="{{ $v('frais_scolarite') }}">
                                            <span class="input-group-text">FCFA</span>
                                            <div class="invalid-feedback">
                                                {{ $errors->first('frais_scolarite') ?: 'Montant invalide.' }}</div>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <div class="row g-3 oev-sous-bloc">
                                            <div class="col-lg-7">
                                                <span class="form-label d-block"
                                                    id="performance_scolaire-label">Performances scolaires <span
                                                        class="text-danger">*</span></span>
                                                <div class="oev-choix" role="radiogroup"
                                                    aria-labelledby="performance_scolaire-label">
                                                    @foreach (Oev::PERFORMANCES_SCOLAIRES as $cle => $label)
                                                        <input class="btn-check" type="radio"
                                                            name="performance_scolaire"
                                                            id="performance_scolaire-{{ $cle }}"
                                                            value="{{ $cle }}" @checked($v('performance_scolaire') === $cle)
                                                            required data-libelle="{{ $label }}">
                                                        <label
                                                            class="btn btn-outline-{{ ['bonnes' => 'success', 'passables' => 'primary', 'faibles' => 'warning'][$cle] }}"
                                                            for="performance_scolaire-{{ $cle }}">{{ $label }}</label>
                                                    @endforeach
                                                </div>
                                                <div class="text-danger small mt-1"
                                                    data-erreur-groupe="performance_scolaire" hidden>Ce choix est
                                                    obligatoire.</div>
                                                @error('performance_scolaire')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            <div class="col-lg-5">
                                                @include('oevs.champs._texte', [
                                                    'nom' => 'performance_difficultes',
                                                    'label' => 'Observation sur la performance scolaire (facultatif)',
                                                    'valeur' => $v('performance_difficultes'),
                                                    'max' => 255,
                                                    'placeholder' => 'ex : difficultés en lecture, absences, irrégularité…',
                                                ])</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12" data-si="{{ $siFormation() }}">
                            <div class="oev-bloc">
                                <div class="oev-bloc-titre"><i class="bi bi-tools" aria-hidden="true"></i> Formation
                                    professionnelle</div>
                                <div class="row g-3">
                                    <div class="col-12" data-si="formation_professionnelle:1">
                                        <div class="row g-3">
                                            <div class="col-sm-4">@include('oevs.champs._choix', [
                                                'nom' => 'formation_etat',
                                                'label' => 'État',
                                                'options' => Oev::ETATS_FORMATION,
                                                'valeur' => $v('formation_etat'),
                                                'requis' => true,
                                            ])</div>
                                            <div class="col-sm-4">@include('oevs.champs._texte', [
                                                'nom' => 'formation_filiere',
                                                'label' => 'Filière de formation',
                                                'valeur' => $v('formation_filiere'),
                                                'max' => 150,
                                                'requis' => true,
                                                'placeholder' => 'ex : couture, mécanique…',
                                                'erreur' => 'Indiquez la filière.',
                                            ])</div>
                                            <div class="col-sm-4">@include('oevs.champs._choix', [
                                                'nom' => 'formation_type_centre',
                                                'label' => 'Type de centre (facultatif)',
                                                'options' => Oev::TYPES_ETABLISSEMENT,
                                                'valeur' => $v('formation_type_centre'),
                                            ])</div>
                                            {{-- Centre du référentiel (Paramètres > Écoles et centres) : son RIB sert au paiement d'un parrainage en formation --}}
                                            <div class="col-sm-8">
                                                <label class="form-label" for="centre_formation_id">Centre de
                                                    formation</label>
                                                <select
                                                    class="form-select @error('centre_formation_id') is-invalid @enderror"
                                                    id="centre_formation_id" name="centre_formation_id" data-centres
                                                    data-url="{{ route('localites.ecoles-commune', ['commune' => '__COMMUNE__', 'nature' => App\Models\Ecole::NATURE_CENTRE]) }}"
                                                    data-valeur="{{ old('centre_formation_id', $oev->centre_formation_id) }}">
                                                    <option value="">Choisissez d’abord la commune de l’enfant (étape
                                                        1)</option>
                                                </select>
                                                @error('centre_formation_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                                <div class="form-text">Centres de la commune de l’enfant, puis des autres communes de la province.
                                                    @if ($peutAjouterEtablissement) Absent de la liste : choisissez « Ajouter un centre ». @else Absent de la liste : à ajouter dans Paramètres &gt; Écoles et centres. @endif
                                                </div>
                                                <div class="small text-warning-emphasis mt-1" data-rib-manquant hidden>
                                                    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Ce centre n’a pas de RIB enregistré.
                                                    <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-renseigner-rib>Renseigner le RIB</button>
                                                </div>
                                            </div>
                                            <div class="col-sm-4">
                                                <label class="form-label" for="formation_duree_mois">Durée de la formation
                                                    <span class="text-danger">*</span></label>
                                                <div class="input-group">
                                                    <input
                                                        class="form-control @error('formation_duree_mois') is-invalid @enderror"
                                                        id="formation_duree_mois" name="formation_duree_mois"
                                                        type="number" min="1" max="120" step="1"
                                                        value="{{ $v('formation_duree_mois') }}" required>
                                                    <span class="input-group-text">mois</span>
                                                    <div class="invalid-feedback">
                                                        {{ $errors->first('formation_duree_mois') ?: 'Durée entre 1 et 120 mois.' }}
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-sm-4" data-si="formation_etat:en_cours">
                                                <label class="form-label" for="formation_duree_recue_mois">Durée déjà
                                                    reçue <span class="text-danger">*</span></label>
                                                <div class="input-group">
                                                    <input
                                                        class="form-control @error('formation_duree_recue_mois') is-invalid @enderror"
                                                        id="formation_duree_recue_mois" name="formation_duree_recue_mois"
                                                        type="number" min="0" step="1"
                                                        value="{{ $v('formation_duree_recue_mois') }}" required>
                                                    <span class="input-group-text">mois</span>
                                                    <div class="invalid-feedback">
                                                        {{ $errors->first('formation_duree_recue_mois') ?: 'Ne peut pas dépasser la durée de la formation.' }}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Ni scolarisé ni en formation : le souhait de l'enfant oriente un futur parrainage (inscription à l'école ou formation) --}}
                        <div class="col-12" data-si="{{ $sansActivite }}">
                            <div class="oev-bloc">
                                <div class="oev-bloc-titre"><i class="bi bi-signpost" aria-hidden="true"></i> Souhait de
                                    l’enfant</div>
                                <div class="row g-3">
                                    <div class="col-lg-8">
                                        {{-- Question et premier choix adaptés à la situation scolaire cochée --}}
                                        <span class="form-label d-block" id="souhait_avenir-label">
                                            <span data-si="situation_scolaire:non_scolarise">L’enfant n’a jamais été à
                                                l’école : que souhaite-t-il ?</span>
                                            <span data-si="situation_scolaire:descolarise">L’enfant a quitté l’école : que
                                                souhaite-t-il ?</span>
                                            <span class="text-danger">*</span>
                                        </span>
                                        <div class="oev-choix" role="radiogroup" aria-labelledby="souhait_avenir-label">
                                            @foreach (Oev::SOUHAITS_AVENIR as $cle => $label)
                                                <input class="btn-check" type="radio" name="souhait_avenir"
                                                    id="souhait_avenir-{{ $cle }}" value="{{ $cle }}"
                                                    @checked($v('souhait_avenir') === $cle) required
                                                    data-libelle="{{ $label }}">
                                                <label class="btn btn-outline-primary"
                                                    for="souhait_avenir-{{ $cle }}">
                                                    @if ($cle === 'ecole')
                                                        <span
                                                            data-si="situation_scolaire!:descolarise">{{ $label }}</span>
                                                        @foreach ($souhaitEcoleSelonSituation as $situationSouhait => $texteSouhait)
                                                            <span
                                                                data-si="situation_scolaire:{{ $situationSouhait }}">{{ $texteSouhait }}</span>
                                                        @endforeach
                                                    @else
                                                        {{ $label }}
                                                    @endif
                                                </label>
                                            @endforeach
                                        </div>
                                        <div class="form-text">Sa réponse oriente un futur parrainage : inscription à
                                            l’école ou formation professionnelle.</div>
                                        <div class="form-text text-warning-emphasis" data-aide-exclu hidden><i
                                                class="bi bi-info-circle" aria-hidden="true"></i> Exclu l’année précédente
                                            : l’enfant ne peut plus prétendre retourner à l’école.</div>
                                        <div class="text-danger small mt-1" data-erreur-groupe="souhait_avenir" hidden>Ce
                                            choix est obligatoire.</div>
                                        @error('souhait_avenir')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4" data-si="souhait_avenir:formation">
                                        @include('oevs.champs._texte', [
                                            'nom' => 'souhait_avenir_precision',
                                            'label' => 'Quelle formation ? (facultatif)',
                                            'valeur' => $v('souhait_avenir_precision'),
                                            'max' => 150,
                                            'placeholder' => 'ex : couture, mécanique…',
                                        ])
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ================= ÉTAPE 5 : Pièces du dossier ================= --}}
                <div data-etape="5" hidden>
                    <p class="text-muted mb-3">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        Seules les pièces qui s’appliquent à l’enfant sont demandées. Cliquez sur une carte (ou glissez-y un
                        fichier) : PDF, JPG ou PNG,
                        <strong>{{ $enMo($maxFichiersKo['acte_naissance']) }} max par fichier</strong> (photo : JPG ou PNG,
                        {{ $enMo($maxFichiersKo['photo']) }} max),
                        <strong>{{ $enMo($maxEnvoiKo) }} au total</strong>. Les pièces peuvent être ajoutées plus tard,
                        mais le dossier doit être complet pour être soumis au DR (la demande manuscrite et la photo sont facultatives).
                    </p>
                    <div class="alert alert-danger py-2" data-alerte-taille hidden></div>
                    <div class="row g-3">
                        @foreach (Oev::DOCUMENTS as $type => $libelle)
                            @php
                                $existant = $documents->get($type);
                            @endphp
                            <div class="col-sm-6 col-xl-4"
                                @isset($conditionsPieces[$type]) data-si="{{ $conditionsPieces[$type] }}" @endisset
                                data-carte-piece="{{ $type }}">
                                <label
                                    class="oev-piece {{ $existant ? 'is-filled' : '' }} @error($type) is-invalid @enderror"
                                    data-piece="{{ $type }}" data-existant="{{ $existant?->nom_original }}">
                                    <input type="file" id="{{ $type }}" name="{{ $type }}"
                                        accept="{{ $type === 'photo' ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png' }}"
                                        aria-label="{{ $libelle }}">
                                    @if ($type === 'photo' && $existant)
                                        <img class="oev-piece-apercu"
                                            src="{{ route('oevs.documents.show', [$oev, $existant]) }}" alt=""
                                            data-apercu>
                                        <i class="bi {{ $iconesPieces[$type] }} oev-piece-icone" aria-hidden="true"
                                            hidden data-icone></i>
                                    @else
                                        <img class="oev-piece-apercu" alt="" data-apercu hidden>
                                        <i class="bi {{ $existant ? 'bi-check-circle-fill' : $iconesPieces[$type] }} oev-piece-icone"
                                            aria-hidden="true" data-icone
                                            data-icone-base="{{ $iconesPieces[$type] }}"></i>
                                    @endif
                                    <span class="oev-piece-nom">{{ $libelle }}@if (in_array($type, Oev::PIECES_FACULTATIVES, true))
                                            <span class="d-block small fw-normal text-muted">Facultative</span>@else<span class="text-danger" title="Obligatoire"> *</span>@endif</span>
                                    <span class="oev-piece-etat"
                                        data-etat>{{ $existant ? 'Déjà fourni : ' . $existant->nom_original . ' (cliquer pour remplacer)' : 'Cliquer pour choisir un fichier' }}</span>
                                    @error($type)
                                        <span class="text-danger small">{{ $message }}</span>
                                    @enderror
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- ================= ÉTAPE 6 : Récapitulatif ================= --}}
                <div data-etape="6" hidden>
                    {{-- Dossier semblable déjà enregistré (homonyme) : l'agent vérifie, puis confirme avec un motif --}}
                    @if (session('doublonsOev'))
                        <div class="alert alert-warning" role="alert" data-alerte-doublon>
                            <div class="fw-bold mb-1"><i class="bi bi-people-fill me-1" aria-hidden="true"></i> Dossier(s) semblable(s) déjà enregistré(s)</div>
                            <p class="small mb-2">Mêmes nom et prénom(s), et même date de naissance ou même nom de parent. S’il s’agit du même enfant, n’enregistrez pas ce dossier.</p>
                            <ul class="small mb-3">
                                @foreach (session('doublonsOev') as $semblable)
                                    <li>{{ $semblable }}</li>
                                @endforeach
                            </ul>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="confirmer_doublon" name="confirmer_doublon" value="1" @checked(old('confirmer_doublon'))>
                                <label class="form-check-label fw-semibold" for="confirmer_doublon">Je confirme qu’il s’agit d’un autre enfant</label>
                            </div>
                            <label class="form-label small mt-2" for="motif_doublon">Motif <span class="text-danger">*</span></label>
                            <textarea class="form-control form-control-sm @error('doublon') is-invalid @enderror" id="motif_doublon" name="motif_doublon" rows="2" maxlength="1000"
                                placeholder="ex : homonyme, parents et village différents">{{ old('motif_doublon') }}</textarea>
                        </div>
                    @endif
                    <div class="alert alert-info d-flex gap-2 align-items-center">
                        <i class="bi bi-eye fs-5" aria-hidden="true"></i>
                        <span>Vérifiez les informations ci-dessous. Utilisez « Modifier » pour revenir sur une étape. Les
                            rubriques sans réponse ne sont pas affichées.</span>
                    </div>
                    @php
                        // [titre, icône, étape, [ [libellé, champ, format?, condition?] … ]] — conditions : mêmes règles que le formulaire
                        $recap = [
                            [
                                'Enfant',
                                'bi-person',
                                1,
                                [
                                    ['Nom', 'nom'],
                                    ['Prénom(s)', 'prenom'],
                                    ['Nationalité', 'nationalite'],
                                    ['Lieu de naissance', 'lieu_naissance'],
                                    ['Groupe de population', 'groupe_population'],
                                    ['Sexe', 'sexe'],
                                    ['Acte de naissance', 'a_acte_naissance'],
                                    ['Date de naissance', 'date_naissance', 'date', 'a_acte_naissance:1'],
                                    ['N° de l’acte', 'numero_acte_naissance', null, 'a_acte_naissance:1'],
                                    ['Âge estimatif (ans)', 'age_estime', null, 'a_acte_naissance:0'],
                                ],
                            ],
                            [
                                'Adresse',
                                'bi-geo-alt',
                                1,
                                [
                                    ['Région', 'region_id'],
                                    ['Province', 'province_id'],
                                    ['Commune', 'commune_id'],
                                    ['Village / ville', 'village_id'],
                                    ['Quartier', 'quartier'],
                                    [
                                        'Lieu de provenance',
                                        'lieu_provenance_commune_id',
                                        null,
                                        'groupe_population:' . $groupesMobiles,
                                    ],
                                    [
                                        'Précision de la provenance',
                                        'lieu_provenance',
                                        null,
                                        'groupe_population:' . $groupesMobiles . '&&lieu_provenance_commune_id:autre',
                                    ],
                                ],
                            ],
                            [
                                'Parents',
                                'bi-diagram-3',
                                2,
                                [
                                    ['Mère', 'mere_nom'],
                                    ['Prénoms de la mère', 'mere_prenoms'],
                                    ['Mère vivante', 'mere_vivante'],
                                    ['Décès de la mère', 'mere_date_deces', 'date_simple', 'mere_vivante:non'],
                                    ['Décès confirmé', 'mere_deces_confirme', null, 'mere_vivante:non'],
                                    ['Père', 'pere_nom'],
                                    ['Prénoms du père', 'pere_prenoms'],
                                    ['Père vivant', 'pere_vivant'],
                                    ['Décès du père', 'pere_date_deces', 'date_simple', 'pere_vivant:non'],
                                    ['Décès confirmé', 'pere_deces_confirme', null, 'pere_vivant:non'],
                                ],
                            ],
                            [
                                'Parent / tuteur',
                                'bi-person-heart',
                                2,
                                [
                                    ['Qui s’occupe de l’enfant', 'tuteur_lien'],
                                    ['Précision', 'tuteur_lien_precision', null, 'tuteur_lien:autre_parent'],
                                    ['Nom', 'nom_tuteur', null, 'tuteur_lien!:parents|mere|pere'],
                                    ['Prénom(s)', 'prenom_tuteur', null, 'tuteur_lien!:parents|mere|pere'],
                                    ['Sexe', 'tuteur_sexe', null, 'tuteur_lien!:parents|mere|pere'],
                                    ['Téléphone', 'contact_tuteur', 'telephone'],
                                    ['Possède une CNIB', 'tuteur_a_cnib'],
                                    ['N° CNIB', 'tuteur_cnib', null, 'tuteur_a_cnib:1'],
                                    ['Prêt à continuer', 'tuteur_pret_continuer'],
                                    ['Raison', 'tuteur_raison_arret', null, 'tuteur_pret_continuer:0'],
                                ],
                            ],
                            [
                                'Situation et santé',
                                'bi-house-heart',
                                3,
                                [
                                    ['Lieu de vie', 'lieu_de_vie'],
                                    ['Précision', 'lieu_de_vie_precision', null, 'lieu_de_vie:autre'],
                                    ['Handicap', 'handicap'],
                                    ['Type de handicap', 'types_handicap[]', null, 'handicap:1'],
                                    ['Précision du handicap', 'nature_handicap', null, 'handicap:1&&types_handicap[]:autre'],
                                    ['Maladie', 'maladie_chronique'],
                                    ['Nom de la maladie', 'maladie_nom', null, 'maladie_chronique:1'],
                                    ['Précision', 'maladie_precision', null, 'maladie_chronique:1&&maladie_nom:autre'],
                                    ['Suivi clinique', 'suivi_clinique', null, 'maladie_chronique:1'],
                                    ['Vulnérabilités', 'vulnerabilites[]'],
                                    ['Autre vulnérabilité', 'vulnerabilite_precision', null, 'vulnerabilites[]:autre'],
                                    ['Source de revenu', 'source_revenu'],
                                    ['Revenu mensuel du ménage', 'revenu_menage_mensuel', 'fcfa'],
                                    ['Personnes du ménage', 'taille_menage'],
                                    ['Logement', 'logement'],
                                ],
                            ],
                            [
                                'Scolarité',
                                'bi-mortarboard',
                                4,
                                [
                                    ['Situation scolaire et professionnelle', 'parcours'],
                                    ['Déjà allé à l’école ?', 'parcours_ecole', null, 'parcours:professionnel|neant'],
                                    [
                                        'Niveau d’étude',
                                        'niveau_etude',
                                        null,
                                        'situation_scolaire:scolarise|descolarise',
                                    ],
                                    [
                                        'Raison',
                                        'raison_non_scolarisation',
                                        null,
                                        'situation_scolaire:non_scolarise|descolarise',
                                    ],
                                    [
                                        'Précision',
                                        'raison_non_scolarisation_precision',
                                        null,
                                        'situation_scolaire:non_scolarise|descolarise&&raison_non_scolarisation:autre',
                                    ],
                                    [
                                        'Établ. précédent',
                                        'ecole_precedente_id',
                                        null,
                                        'situation_scolaire!:non_scolarise',
                                    ],
                                    [
                                        'Nom de l’établ. précédent',
                                        'etablissement_precedent',
                                        null,
                                        'situation_scolaire!:non_scolarise&&ecole_precedente_id:autre',
                                    ],
                                    [
                                        'Classe précédente',
                                        'classe_precedente',
                                        null,
                                        'situation_scolaire!:non_scolarise&&ecole_precedente_id:*',
                                    ],
                                    [
                                        'Moyenne annuelle',
                                        'moyenne_annuelle',
                                        'moyenne',
                                        'situation_scolaire!:non_scolarise&&ecole_precedente_id:*',
                                    ],
                                    [
                                        'Appréciation',
                                        'appreciation',
                                        null,
                                        'situation_scolaire!:non_scolarise&&ecole_precedente_id:*',
                                    ],
                                    ['Établ. en cours', 'ecole_id', null, 'situation_scolaire:scolarise'],
                                    [
                                        'Nom de l’établissement',
                                        'etablissement_actuel',
                                        null,
                                        'situation_scolaire:scolarise&&ecole_id:autre',
                                    ],
                                    [
                                        'RIB de l’établissement',
                                        'rib_etablissement',
                                        null,
                                        'situation_scolaire:scolarise',
                                    ],
                                    ['Public / privé', 'type_etablissement', null, 'situation_scolaire:scolarise'],
                                    ['Système éducatif', 'systeme_educatif', null, 'situation_scolaire:scolarise'],
                                    ['Classe', 'classe', null, 'situation_scolaire:scolarise'],
                                    ['Frais de scolarité', 'frais_scolarite', 'fcfa', 'situation_scolaire:scolarise'],
                                    ['Performances', 'performance_scolaire', null, 'situation_scolaire:scolarise'],
                                    [
                                        'Observation (performances)',
                                        'performance_difficultes',
                                        null,
                                        'situation_scolaire:scolarise&&performance_difficultes:*',
                                    ],
                                    ['État', 'formation_etat', null, $siFormation('formation_professionnelle:1')],
                                    ['Filière', 'formation_filiere', null, $siFormation('formation_professionnelle:1')],
                                    ['Type de centre', 'formation_type_centre', null, $siFormation('formation_professionnelle:1')],
                                    ['Durée', 'formation_duree_mois', 'mois', $siFormation('formation_professionnelle:1')],
                                    [
                                        'Durée déjà reçue',
                                        'formation_duree_recue_mois',
                                        'mois',
                                        $siFormation('formation_professionnelle:1&&formation_etat:en_cours'),
                                    ],
                                    ['Souhait de l’enfant', 'souhait_avenir', null, $sansActivite],
                                    [
                                        'Formation souhaitée',
                                        'souhait_avenir_precision',
                                        null,
                                        "{$sansScolarite}&&souhait_avenir:formation",
                                    ],
                                ],
                            ],
                        ];
                    @endphp
                    <div class="row g-3">
                        @foreach ($recap as [$titre, $icone, $etape, $lignes])
                            <div class="col-lg-6">
                                <div class="oev-recap-bloc">
                                    <h3><span><i class="bi {{ $icone }} me-1" aria-hidden="true"></i>
                                            {{ $titre }}</span><button type="button"
                                            class="btn btn-link btn-sm p-0"
                                            data-aller="{{ $etape }}">Modifier</button></h3>
                                    <dl>
                                        @foreach ($lignes as $ligne)
                                            <div class="d-contents" data-ligne-recap
                                                @isset($ligne[3]) data-condition="{{ $ligne[3] }}" @endisset>
                                                <dt>{{ $ligne[0] }}</dt>
                                                <dd data-r="{{ $ligne[1] }}"
                                                    @if ($ligne[2] ?? null) data-format="{{ $ligne[2] }}" @endif>
                                                </dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                </div>
                            </div>
                        @endforeach
                        <div class="col-lg-6">
                            <div class="oev-recap-bloc">
                                <h3><span><i class="bi bi-folder2-open me-1" aria-hidden="true"></i> Pièces du
                                        dossier</span><button type="button" class="btn btn-link btn-sm p-0"
                                        data-aller="{{ $etapeFichiers }}">Modifier</button></h3>
                                <ul class="list-unstyled mb-2" id="recapPieces"></ul>
                                <div class="small text-muted" data-recap-rib></div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Navigation --}}
                <div class="oev-nav d-flex justify-content-between align-items-center gap-2 mt-4 pt-3 pb-1">
                    <button type="button" class="btn btn-outline-secondary" data-precedent hidden><i
                            class="bi bi-arrow-left" aria-hidden="true"></i> Précédent</button>
                    @if ($avecBrouillon)
                        {{-- Brouillon : « Suivant » enregistre la saisie en arrière-plan (sans les pièces jointes), à reprendre après une coupure --}}
                        <input type="hidden" name="brouillon_id" value="{{ old('brouillon_id', $brouillon?->id) }}"
                            data-brouillon-id data-url-brouillon="{{ route('oevs.brouillons.store') }}">
                    @endif
                    <span class="text-muted small ms-auto me-2 d-none d-sm-inline" data-compteur></span>
                    <button type="button" class="btn btn-primary px-4" data-suivant>Suivant <i class="bi bi-arrow-right"
                            aria-hidden="true"></i></button>
                    {{-- « hidden » sur l'enveloppe : une classe d-flex sur le même élément l'emporterait sur l'attribut --}}
                    <span data-enregistrer hidden>
                        <span class="d-flex flex-wrap gap-2">
                            <input type="hidden" name="soumettre" value="0" data-champ-soumettre>
                            <button type="submit"
                                class="btn {{ $peutSoumettre ? 'btn-outline-success' : 'btn-success' }} px-4"><i
                                    class="bi bi-save" aria-hidden="true"></i>
                                {{ $edition ? 'Enregistrer les modifications' : 'Enregistrer le dossier' }}</button>
                            @if ($peutSoumettre)
                                <button type="submit" class="btn btn-success px-4" data-avec-soumission
                                    title="Le dossier doit comporter toutes les pièces demandées"><i
                                        class="bi bi-send-check" aria-hidden="true"></i> Enregistrer et soumettre au
                                    DR</button>
                            @endif
                        </span>
                    </span>
                </div>
            </section>
        </form>

        @if ($peutAjouterEtablissement)
            {{-- Ajout d'un établissement au référentiel, ou RIB d'un établissement qui n'en a pas (hors du formulaire du dossier) --}}
            <div class="modal fade" id="modaleEtablissement" tabindex="-1" aria-labelledby="modaleEtablissementTitre" aria-hidden="true"
                data-url-ajout="{{ route('etablissements.store') }}" data-url-rib="{{ route('etablissements.rib', '__ID__') }}">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title h5" id="modaleEtablissementTitre" data-titre>Ajouter un établissement</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-danger small" data-erreurs hidden></div>
                            <p class="small text-muted" data-explication></p>
                            <div class="row g-3">
                                <div class="col-12" data-mode-ajout>
                                    <label class="form-label" for="etab-nom">Nom de l’établissement <span class="text-danger">*</span></label>
                                    <input class="form-control" id="etab-nom" type="text" maxlength="255" data-champ="nom">
                                </div>
                                <div class="col-12" data-mode-ajout>
                                    <span class="form-label d-block">Public ou privé <span class="text-danger">*</span></span>
                                    <div class="oev-choix" role="radiogroup" aria-label="Public ou privé">
                                        @foreach (Oev::TYPES_ETABLISSEMENT as $cle => $libelle)
                                            <input class="btn-check" type="radio" name="etab-statut" id="etab-statut-{{ $cle }}" value="{{ $cle }}" data-champ-statut>
                                            <label class="btn btn-outline-secondary" for="etab-statut-{{ $cle }}">{{ $libelle }}</label>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="col-sm-5">
                                    <label class="form-label" for="etab-banque">Banque</label>
                                    <input class="form-control" id="etab-banque" type="text" maxlength="120" data-champ="banque" placeholder="ex : Coris Bank">
                                </div>
                                <div class="col-sm-7">
                                    <label class="form-label" for="etab-rib">RIB <span class="text-danger" data-rib-obligatoire hidden>*</span></label>
                                    <input class="form-control" id="etab-rib" type="text" maxlength="60" data-champ="rib" placeholder="Code banque, guichet, n° de compte, clé">
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Annuler</button>
                            <button class="btn btn-primary" type="button" data-enregistrer-etablissement><i class="bi bi-check-lg" aria-hidden="true"></i> Enregistrer</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    <script nonce="{{ $cspNonce }}">
        document.addEventListener('DOMContentLoaded', function() {
            var form = document.getElementById('oevWizard');

            /* ----- Établissements : ajout au référentiel et RIB manquant, depuis le formulaire (fenêtre #modaleEtablissement) ----- */
            var etablissements = (function() {
                var modaleEl = document.getElementById('modaleEtablissement');
                var api = {
                    AJOUTER: '__ajouter',
                    ajoutPermis: !!modaleEl,
                    ouvrirAjout: function() {},
                    ouvrirRib: function() {},
                    // Alerte « pas de RIB » sous l'école de l'année en cours ou le centre de formation choisis
                    majRib: function(select, connus) {
                        var alerte = select.parentElement.querySelector('[data-rib-manquant]');
                        if (!alerte) {
                            return;
                        }
                        var etab = connus[select.value];
                        alerte.hidden = !(api.ajoutPermis && select.id !== 'ecole_precedente_id' && etab && etab.a_rib === false);
                        alerte.querySelector('[data-renseigner-rib]').onclick = function() {
                            api.ouvrirRib(select, etab, connus);
                        };
                    }
                };
                if (!modaleEl) {
                    return api;
                }
                var modale = bootstrap.Modal.getOrCreateInstance(modaleEl);
                var erreurs = modaleEl.querySelector('[data-erreurs]');
                var contexte = null;
                var enregistre = false;
                var champ = function(nom) {
                    return modaleEl.querySelector('[data-champ="' + nom + '"]');
                };

                function preparer(c, titre, explication) {
                    contexte = c;
                    enregistre = false;
                    modaleEl.querySelector('[data-titre]').textContent = titre;
                    modaleEl.querySelector('[data-explication]').textContent = explication;
                    modaleEl.querySelectorAll('[data-mode-ajout]').forEach(function(b) {
                        b.hidden = c.mode !== 'ajout';
                    });
                    modaleEl.querySelector('[data-rib-obligatoire]').hidden = c.mode !== 'rib';
                    ['nom', 'banque', 'rib'].forEach(function(n) {
                        champ(n).value = '';
                    });
                    modaleEl.querySelectorAll('[data-champ-statut]').forEach(function(r) {
                        r.checked = false;
                    });
                    erreurs.hidden = true;
                    modale.show();
                }

                api.ouvrirAjout = function(select, nature, apres) {
                    var centre = nature === @json(Ecole::NATURE_CENTRE);
                    preparer({ mode: 'ajout', select: select, nature: nature, apres: apres },
                        centre ? 'Ajouter un centre de formation' : 'Ajouter une école',
                        'L’établissement est ajouté à la liste de la commune de l’enfant. Son RIB sert au paiement d’un parrainage : renseignez-le si vous l’avez.');
                };
                api.ouvrirRib = function(select, etab, connus) {
                    preparer({ mode: 'rib', select: select, etab: etab, connus: connus }, 'RIB de « ' + etab.nom + ' »',
                        'Ce RIB sert au paiement des parrainages des enfants qui fréquentent cet établissement.');
                };
                modaleEl.addEventListener('shown.bs.modal', function() {
                    (contexte && contexte.mode === 'ajout' ? champ('nom') : champ('banque')).focus();
                });
                // Ajout abandonné : la liste revient au choix précédent
                modaleEl.addEventListener('hidden.bs.modal', function() {
                    if (contexte && contexte.mode === 'ajout' && !enregistre) {
                        contexte.select.value = contexte.select.dataset.precedent || '';
                    }
                    contexte = null;
                });

                modaleEl.querySelector('[data-enregistrer-etablissement]').addEventListener('click', function() {
                    var c = contexte;
                    if (!c) {
                        return;
                    }
                    var donnees = new FormData();
                    var jeton = form.querySelector('input[name="_token"]').value;
                    donnees.append('_token', jeton);
                    donnees.append('banque', champ('banque').value);
                    donnees.append('rib', champ('rib').value);
                    var url;
                    if (c.mode === 'ajout') {
                        var statut = modaleEl.querySelector('[data-champ-statut]:checked');
                        donnees.append('nature', c.nature);
                        donnees.append('commune_id', champCommune.value);
                        donnees.append('nom', champ('nom').value);
                        donnees.append('statut', statut ? statut.value : '');
                        url = modaleEl.dataset.urlAjout;
                    } else {
                        donnees.append('_method', 'PATCH');
                        url = modaleEl.dataset.urlRib.replace('__ID__', encodeURIComponent(c.etab.id));
                    }
                    var bouton = this;
                    bouton.disabled = true;
                    fetch(url, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': jeton },
                            body: donnees,
                            credentials: 'same-origin'
                        })
                        .then(function(r) {
                            return r.json().catch(function() { return {}; }).then(function(d) {
                                return { ok: r.ok, d: d };
                            });
                        })
                        .then(function(res) {
                            bouton.disabled = false;
                            if (!res.ok) {
                                var messages = res.d.errors ? Object.values(res.d.errors).flat() : [res.d.message ||
                                    'L’enregistrement a échoué. Réessayez.'];
                                erreurs.textContent = messages.join(' ');
                                erreurs.hidden = false;
                                return;
                            }
                            enregistre = true;
                            if (c.mode === 'ajout') {
                                c.apres(res.d);
                            } else {
                                c.etab.a_rib = true;
                                api.majRib(c.select, c.connus);
                            }
                            modale.hide();
                        })
                        .catch(function() {
                            bouton.disabled = false;
                            erreurs.textContent = 'Connexion impossible. Vérifiez la connexion puis réessayez.';
                            erreurs.hidden = false;
                        });
                });

                return api;
            })();

            var total = {{ count($etapes) }};
            var etapeFichiers = {{ $etapeFichiers }};
            var courante = 1;
            var atteinte = 1;
            var pieces = @json(Oev::DOCUMENTS);
            var piecesFacultatives = @json(Oev::PIECES_FACULTATIVES);
            var statuts = @json(Oev::STATUTS);

            /* ----- Limites de taille des fichiers (en Ko, fournies par le serveur) ----- */
            var limites = {
                fichiers: @json($maxFichiersKo),
                envoi: {{ min($maxEnvoiKo, PHP_INT_MAX >> 11) }}
            };
            var zoneAlerteTaille = form.querySelector('[data-alerte-taille]');

            function enMo(ko) {
                return (ko / 1024).toLocaleString('fr-FR', {
                    maximumFractionDigits: 1
                }) + ' Mo';
            }

            function alerteTaille(message) {
                zoneAlerteTaille.textContent = message;
                zoneAlerteTaille.hidden = !message;
            }

            var panneaux = form.querySelectorAll('[data-etape]');
            var puces = form.querySelectorAll('[data-stepper]');
            var btnPrec = form.querySelector('[data-precedent]');
            var btnSuiv = form.querySelector('[data-suivant]');
            var btnEnr = form.querySelector('[data-enregistrer]');
            var compteur = form.querySelector('[data-compteur]');

            /* ----- Lecture des valeurs du formulaire ----- */
            // Valeurs d'un champ (tableau) : cases cochées (y compris automatiques), bouton radio choisi, liste ou texte.
            function valeursDe(nom) {
                var champs = Array.prototype.filter.call(form.querySelectorAll('[name="' + nom +
                    '"], [data-nom-auto="' + nom + '"]'), function(c) {
                    return c.type !== 'hidden';
                });
                if (!champs.length) {
                    return [];
                }
                var c = champs[0];
                if (c.type === 'radio' || c.type === 'checkbox') {
                    return champs.filter(function(x) {
                        return x.checked;
                    }).map(function(x) {
                        return x.value;
                    });
                }
                return c.value.trim() ? [c.value.trim()] : [];
            }

            /*
             * Conditions entre champs : « champ:v1|v2 » (une des valeurs), « champ!:v1|v2 » (aucune de ces valeurs),
             * « champ:* » (renseigné) ; « && » = toutes les conditions, « || » = au moins un groupe.
             */
            function conditionRemplie(expression) {
                return expression.split('||').some(function(groupe) {
                    return groupe.split('&&').every(function(cond) {
                        var negation = cond.indexOf('!:') !== -1;
                        var morceaux = cond.split(negation ? '!:' : ':');
                        var valeurs = valeursDe(morceaux[0].trim());
                        var attendues = morceaux[1].split('|');
                        var trouve = attendues[0] === '*' ? valeurs.length > 0 : valeurs.some(
                            function(v) {
                                return attendues.indexOf(v) !== -1;
                            });
                        return negation ? !trouve : trouve;
                    });
                });
            }

            /* ----- Cohérence en direct : affichage conditionnel, cases automatiques, options interdites ----- */
            var champLien = document.getElementById('tuteur_lien');
            var champNiveau = document.getElementById('niveau_etude');
            var champClasse = document.getElementById('classe');
            var champMoyenne = document.getElementById('moyenne_annuelle');
            var classesSur10 = @json($classesSur10);

            // Date de naissance retenue : celle de l'acte, ou le 1er janvier de l'année déduite de l'âge estimatif
            function dateNaissanceRetenue() {
                if (conditionRemplie('a_acte_naissance:0')) {
                    var age = document.getElementById('age_estime').value;
                    return age === '' ? '' : (new Date().getFullYear() - parseInt(age, 10)) + '-01-01';
                }
                return document.getElementById('date_naissance').value;
            }

            function majCoherence() {
                // Cases déduites des réponses (orphelin, handicap, absence d'acte)
                form.querySelectorAll('[data-auto]').forEach(function(c) {
                    c.checked = conditionRemplie(c.dataset.auto);
                });
                // Blocs affichés selon les réponses (le calcul peut dépendre d'une case automatique)
                form.querySelectorAll('[data-si]').forEach(function(bloc) {
                    bloc.hidden = !conditionRemplie(bloc.dataset.si);
                });
                // Exclu l'année précédente : « Aller à l'école » n'est plus proposé comme souhait (même règle que le serveur)
                var exclu = conditionRemplie(
                    'situation_scolaire!:non_scolarise&&ecole_precedente_id:*&&appreciation:exclu');
                var souhaitEcole = document.getElementById('souhait_avenir-ecole');
                souhaitEcole.disabled = exclu;
                souhaitEcole.nextElementSibling.hidden = exclu;
                if (exclu) {
                    souhaitEcole.checked = false;
                }
                form.querySelector('[data-aide-exclu]').hidden = !exclu;
                // Une option masquée (ex. « Grossesse » pour un garçon) est décochée
                form.querySelectorAll('.oev-case[hidden] input:checked').forEach(function(c) {
                    c.checked = false;
                });

                // Options retirées selon les réponses : parent non déclaré vivant comme tuteur, fonds propres sans parents…
                form.querySelectorAll('option[data-masquer-si]').forEach(function(o) {
                    var masquee = conditionRemplie(o.dataset.masquerSi);
                    o.hidden = masquee;
                    o.disabled = masquee;
                    if (masquee && o.selected) {
                        o.parentElement.value = '';
                    }
                });

                // Titre du bloc tuteur selon les parents en vie
                var mereVivante = valeursDe('mere_vivante')[0] === 'oui',
                    pereVivant = valeursDe('pere_vivant')[0] === 'oui';
                form.querySelector('[data-titre-tuteur]').textContent = (mereVivante && pereVivant ?
                        'Parent ou tuteur' :
                        mereVivante ? 'Mère ou tuteur' : pereVivant ? 'Père ou tuteur' : 'Tuteur') +
                    ' qui s’occupe de l’enfant';

                // Champs obligatoires selon une autre réponse (ex. nom de la mère si elle s'occupe de l'enfant)
                form.querySelectorAll('[data-requis-si]').forEach(function(c) {
                    c.required = conditionRemplie(c.dataset.requisSi);
                });

                // Barème de la moyenne selon la classe de l'année précédente : /10 (maternelle, primaire) ou /20
                var bareme = classesSur10.indexOf(document.getElementById('classe_precedente').value) !== -1 ? 10 :
                    20;
                champMoyenne.max = bareme;
                form.querySelector('[data-bareme]').textContent = '/ ' + bareme;
                form.querySelector('[data-bareme-erreur]').textContent = 'Moyenne entre 0 et ' + bareme + '.';
                // La classe est obligatoire dès qu'une moyenne est saisie (elle fixe le barème)
                document.getElementById('classe_precedente').required = champMoyenne.value.trim() !== '';

                // Formation : la durée déjà reçue ne peut pas dépasser la durée totale
                var dureeTotale = document.getElementById('formation_duree_mois').value;
                document.getElementById('formation_duree_recue_mois').max = dureeTotale || '';

                // Classes proposées selon le niveau d'étude, et jamais en dessous de la classe de l'année précédente
                // (ex. 5e l'an dernier : la 6e n'est pas proposée cette année)
                var champClassePrec = document.getElementById('classe_precedente');
                // Année précédente : pas de classe d'un cycle supérieur au niveau d'étude (actuel ou dernier)
                // (ex. niveau « primaire » : ni 6e ni Licence). Même règle que Oev::classeDansLeNiveau
                var cycles = @json(array_keys(Oev::CLASSES));
                var niveauConnu = conditionRemplie('situation_scolaire:scolarise|descolarise') && champNiveau.value;
                var cycleMax = niveauConnu ? cycles.indexOf(champNiveau.value) : cycles.length;
                Array.prototype.forEach.call(champClassePrec.querySelectorAll('optgroup'), function(groupe) {
                    var interdit = cycles.indexOf(groupe.querySelector('option').dataset.niveau) > cycleMax;
                    groupe.hidden = interdit;
                    groupe.querySelectorAll('option').forEach(function(o) {
                        o.disabled = interdit;
                        if (interdit && o.selected) {
                            champClassePrec.value = '';
                        }
                    });
                });
                var optionPrec = champClassePrec.value ? champClassePrec.options[champClassePrec.selectedIndex] :
                    null;
                var anneePrecedente = conditionRemplie('ecole_precedente_id:*') && optionPrec;
                var rangPrecedent = anneePrecedente && optionPrec.dataset.rang ? Number(optionPrec.dataset.rang) :
                    null;
                // Appréciation de l'an dernier (même règle que le serveur) : un redoublant reste dans la même classe, un admis en change
                var appreciation = anneePrecedente && conditionRemplie('situation_scolaire:scolarise') ? valeursDe(
                    'appreciation')[0] : null;
                var redouble = appreciation === 'redouble',
                    admis = appreciation === 'admis';
                // Redoublant : son niveau d'étude est celui de sa classe de l'an dernier
                if (redouble && optionPrec.dataset.niveau && champNiveau.value !== optionPrec.dataset.niveau) {
                    champNiveau.value = optionPrec.dataset.niveau;
                }
                var niveau = champNiveau.value;
                Array.prototype.forEach.call(champClasse.options, function(o) {
                    if (o.hasAttribute('data-invite')) {
                        o.textContent = niveau ? 'Sélectionner…' : 'Choisissez d’abord le niveau…';
                        return;
                    }
                    var visible = o.dataset.niveau === niveau && !(rangPrecedent !== null && o.dataset
                            .rang !== '' && Number(o.dataset.rang) < rangPrecedent) &&
                        !(redouble && o.value !== champClassePrec.value) && !(admis && o.value ===
                            champClassePrec.value);
                    o.hidden = !visible;
                    o.disabled = !visible;
                    if (!visible && o.selected) {
                        champClasse.value = '';
                    }
                });
                // Redoublant : sa classe est choisie d'office
                if (redouble) {
                    champClasse.value = champClassePrec.value;
                }
                var aideClasse = form.querySelector('[data-aide-classe]');
                var classePrecTexte = optionPrec ? optionPrec.textContent.trim() : '';
                aideClasse.textContent = redouble ? 'L’enfant a redoublé : il reste en ' + classePrecTexte +
                    ' (même classe que l’année précédente).' :
                    admis ? 'L’enfant a été admis : sa classe doit être au-dessus de ' + classePrecTexte + '.' : '';
                aideClasse.hidden = !aideClasse.textContent;

                // Bornes des dates liées à la naissance
                var naissance = dateNaissanceRetenue();
                var decesMere = document.getElementById('mere_date_deces');
                var decesPere = document.getElementById('pere_date_deces');
                decesMere.min = naissance || '';
                if (naissance) {
                    var d = new Date(naissance);
                    d.setMonth(d.getMonth() - 9);
                    decesPere.min = d.toISOString().slice(0, 10);
                } else {
                    decesPere.min = '';
                }
            }
            // « Situation scolaire et professionnelle » : renseigne les champs masqués situation_scolaire et
            // formation_professionnelle, sur lesquels s'appuient les conditions d'affichage (même règle que le serveur)
            function majParcours() {
                var parcours = valeursDe('parcours')[0] || '';
                var ecole = valeursDe('parcours_ecole')[0] || '';
                form.querySelector('[name="situation_scolaire"][data-deduit]').value = parcours === 'scolaire' ? 'scolarise' : (parcours ? ecole : '');
                form.querySelector('[name="formation_professionnelle"][data-deduit]').value = parcours === 'professionnel' ? '1' : (parcours ? '0' : '');
            }
            form.addEventListener('change', function(e) {
                if (e.target.name === 'parcours' || e.target.name === 'parcours_ecole') {
                    majParcours();
                }
            });
            majParcours();
            form.addEventListener('change', majCoherence);
            // Champs dont la saisie modifie d'autres champs (affichage, barème, rappel du tuteur)
            var champsSuivis = ['etablissement_precedent', 'moyenne_annuelle', 'formation_duree_mois', 'revenu_menage_mensuel', 'mere_nom',
                'mere_prenoms', 'pere_nom', 'pere_prenoms'
            ];
            form.addEventListener('input', function(e) {
                if (champsSuivis.indexOf(e.target.id) !== -1) {
                    majCoherence();
                }
            });

            /* ----- Écoles (année précédente et en cours) : celles de la commune de l'enfant (Paramètres > Écoles), chargées à la demande ----- */
            var champCommune = document.getElementById('commune_id');
            var ecolesParCommune = {};
            var ecolesConnues = {};
            // Choix de l'école en cours : public / privé et système éducatif proposés d'après son statut et son type
            var typeSelonStatut = @json(Ecole::TYPE_ETABLISSEMENT_OEV);
            var systemeSelonType = @json(Ecole::SYSTEME_EDUCATIF_OEV);

            function sansAccents(texte) {
                return texte.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
            }

            // Écoles d'une commune : une seule requête par commune, partagée par les deux listes
            function ecolesDe(commune) {
                if (!ecolesParCommune[commune]) {
                    ecolesParCommune[commune] = fetch(form.querySelector('[data-ecoles]').dataset.url.replace(
                            '__COMMUNE__', encodeURIComponent(commune)), {
                            headers: {
                                'Accept': 'application/json'
                            }
                        })
                        .then(function(reponse) {
                            return reponse.ok ? reponse.json() : [];
                        })
                        .catch(function() {
                            return [];
                        })
                        .then(function(ecoles) {
                            ecoles.forEach(function(e) {
                                ecolesConnues[e.id] = e;
                            });
                            return ecoles;
                        });
                }
                return ecolesParCommune[commune];
            }

            form.querySelectorAll('[data-ecoles]').forEach(function(champ) {
                var bloc = champ.closest('[data-bloc-ecole]');
                var filtre = bloc.querySelector('[data-filtre-ecoles]');
                var aide = bloc.querySelector('[data-aide-ecoles]');
                var optionAutre = champ.querySelector('option[value="autre"]');

                function remplir(ecoles, valeur) {
                    champ.innerHTML = '';
                    champ.add(new Option(ecoles.length ? champ.dataset.vide :
                        champCommune.value ?
                        'Aucune école enregistrée pour cette commune : choisissez « Autre »' :
                        'Choisissez d’abord la commune de l’enfant (étape 1)', ''));
                    // Écoles groupées par CEB
                    var groupes = {};
                    ecoles.forEach(function(e) {
                        var ceb = e.ceb || 'Sans CEB';
                        if (!groupes[ceb]) {
                            groupes[ceb] = document.createElement('optgroup');
                            groupes[ceb].label = 'CEB ' + ceb;
                            champ.appendChild(groupes[ceb]);
                        }
                        groupes[ceb].appendChild(new Option(e.nom, e.id, false, String(e.id) ===
                            String(valeur)));
                    });
                    champ.appendChild(optionAutre);
                    optionAutre.selected = valeur === 'autre';
                    // École de l'année en cours absente : ajoutée au référentiel (avec son RIB) depuis le formulaire
                    if (etablissements.ajoutPermis && champ.id === 'ecole_id' && champCommune.value) {
                        champ.appendChild(new Option('+ Ajouter l’école à la liste (avec son RIB)…', etablissements.AJOUTER));
                    }
                    filtre.value = '';
                    // Champ de recherche et son bouton (voir main.js) : seulement pour une longue liste
                    filtre.closest('[data-recherche-liste]').hidden = ecoles.length < 15;
                    aide.textContent = ecoles.length ? ecoles.length +
                        ' école(s) dans la commune. Établissement absent de la liste (lycée, autre commune…) : choisissez « Autre »' +
                        (etablissements.ajoutPermis && champ.id === 'ecole_id' ? ' ou ajoutez-le à la liste.' : '.') :
                        '';
                    champ.dataset.precedent = champ.value;
                    etablissements.majRib(champ, ecolesConnues);
                    if (champ.id === 'ecole_id') {
                        majSelonEcole(true);
                    }
                    majCoherence();
                }
                champ._recharger = function(valeur) {
                    charger(valeur);
                };
                champ.addEventListener('change', function() {
                    if (champ.value === etablissements.AJOUTER) {
                        etablissements.ouvrirAjout(champ, @json(Ecole::NATURE_ECOLE), function(ecole) {
                            ecolesConnues[ecole.id] = ecole;
                            ecolesDe(String(ecole.commune_id)).then(function(liste) {
                                liste.push(ecole);
                                form.querySelectorAll('[data-ecoles]').forEach(function(autre) {
                                    autre._recharger(autre === champ ? String(ecole.id) : autre.value);
                                });
                                champ.dispatchEvent(new Event('change', { bubbles: true }));
                            });
                        });
                        return;
                    }
                    champ.dataset.precedent = champ.value;
                    etablissements.majRib(champ, ecolesConnues);
                });

                function charger(valeur) {
                    var commune = champCommune.value;
                    if (!commune) {
                        remplir([], valeur);
                        return;
                    }
                    champ.options[0].textContent = 'Chargement des écoles…';
                    ecolesDe(commune).then(function(ecoles) {
                        if (champCommune.value === commune) {
                            remplir(ecoles, valeur);
                        }
                    });
                }

                charger(champ.dataset.valeur);
                // Changer de région, de province ou de commune change la liste (« Autre » reste choisi)
                form.addEventListener('change', function(e) {
                    if (['region_id', 'province_id', 'commune_id'].indexOf(e.target.id) !== -1) {
                        charger(champ.value === 'autre' ? 'autre' : '');
                    }
                });
                // Recherche dans une longue liste (ex. Ouagadougou) : les écoles et CEB qui ne correspondent pas sont masquées
                filtre.addEventListener('input', function() {
                    var terme = sansAccents(filtre.value.trim());
                    champ.querySelectorAll('optgroup').forEach(function(groupe) {
                        var cebCorrespond = sansAccents(groupe.label).indexOf(terme) !== -1;
                        var visibles = 0;
                        groupe.querySelectorAll('option').forEach(function(o) {
                            o.hidden = !(cebCorrespond || sansAccents(o.text)
                                .indexOf(terme) !== -1);
                            if (!o.hidden) {
                                visibles++;
                            }
                        });
                        groupe.hidden = visibles === 0;
                    });
                });
            });

            // École de l'année en cours choisie dans la liste : « public ou privé » et système éducatif sont repris du
            // fichier des écoles et affichés en texte (le choix est masqué, sa valeur envoyée). Choix à faire pour
            // « Autre », ou si le fichier ne les donne pas (école communautaire, type passerelle…). Au chargement d'un
            // dossier, une valeur déjà enregistrée et différente du fichier est laissée telle quelle (modifiable).
            // Le RIB du dossier n'est demandé que pour un établissement sans RIB connu (école sans RIB, ou « Autre »).
            function majSelonEcole(auChargement) {
                var ecole = ecolesConnues[document.getElementById('ecole_id').value];
                var radios = form.querySelectorAll('input[name="type_etablissement"]');
                var champSysteme = document.getElementById('systeme_educatif');
                var choisi = (form.querySelector('input[name="type_etablissement"]:checked') || {}).value || '';
                var type = ecole ? typeSelonStatut[ecole.statut] || '' : '';
                var systeme = ecole ? systemeSelonType[ecole.type] || '' : '';
                if (auChargement && type && choisi && choisi !== type) {
                    type = '';
                }
                if (auChargement && systeme && champSysteme.value && champSysteme.value !== systeme) {
                    systeme = '';
                }
                radios.forEach(function(r) {
                    if (type) {
                        r.checked = r.value === type;
                    }
                    r.disabled = !!type && r.value !== type;
                });
                if (systeme) {
                    champSysteme.value = systeme;
                }
                Array.prototype.forEach.call(champSysteme.options, function(o) {
                    o.disabled = !!systeme && o.value !== systeme;
                });
                var afficherFixe = function(nom, libelle) {
                    form.querySelector('[data-manuel="' + nom + '"]').hidden = !!libelle;
                    var fixe = form.querySelector('[data-fixe="' + nom + '"]');
                    fixe.hidden = !libelle;
                    fixe.querySelector('[data-fixe-valeur]').textContent = libelle || '';
                };
                var radioType = type ? form.querySelector('input[name="type_etablissement"][value="' + type + '"]') : null;
                afficherFixe('type_etablissement', radioType ? radioType.dataset.libelle : '');
                afficherFixe('systeme_educatif', systeme ? champSysteme.options[champSysteme.selectedIndex].text.trim() : '');
                var valeurEcole = document.getElementById('ecole_id').value;
                form.querySelector('[data-rib-dossier]').hidden = !(valeurEcole === 'autre' || (ecole && ecole.a_rib === false));
                if (type) {
                    erreurGroupe('type_etablissement', false);
                }
                if (systeme) {
                    champSysteme.classList.remove('is-invalid');
                }
            }
            document.getElementById('ecole_id').addEventListener('change', function() {
                majSelonEcole(false);
            });

            // Centre de formation : centres de la commune de l'enfant, puis des autres communes de la province,
            // chargés à la demande (une requête par commune)
            var champCentre = form.querySelector('[data-centres]');
            if (champCentre) {
                var centresParCommune = {};
                var centresConnus = {};
                var chargerCentres = function(valeur) {
                    var commune = champCommune.value;
                    var remplir = function(centres) {
                        champCentre.innerHTML = '';
                        champCentre.add(new Option(centres.length ? 'Non répertorié' : (commune ?
                            'Aucun centre enregistré dans la province' :
                            'Choisissez d’abord la commune de l’enfant (étape 1)'), ''));
                        var autres = null;
                        centres.forEach(function(c) {
                            centresConnus[c.id] = c;
                            var option = new Option(c.commune ? c.nom + ' — ' + c.commune : c.nom, c.id, false,
                                String(c.id) === String(valeur));
                            if (c.commune) {
                                if (!autres) {
                                    autres = document.createElement('optgroup');
                                    autres.label = 'Autres communes de la province';
                                    champCentre.appendChild(autres);
                                }
                                autres.appendChild(option);
                            } else {
                                champCentre.insertBefore(option, autres);
                            }
                        });
                        if (etablissements.ajoutPermis && commune) {
                            champCentre.appendChild(new Option('+ Ajouter un centre de formation (avec son RIB)…', etablissements.AJOUTER));
                        }
                        champCentre.dataset.precedent = champCentre.value;
                        etablissements.majRib(champCentre, centresConnus);
                    };
                    if (!commune) {
                        remplir([]);
                        return;
                    }
                    if (!centresParCommune[commune]) {
                        centresParCommune[commune] = fetch(champCentre.dataset.url.replace('__COMMUNE__',
                                encodeURIComponent(commune)), {
                                headers: {
                                    'Accept': 'application/json'
                                }
                            })
                            .then(function(reponse) {
                                return reponse.ok ? reponse.json() : [];
                            })
                            .catch(function() {
                                return [];
                            });
                    }
                    centresParCommune[commune].then(function(centres) {
                        if (champCommune.value === commune) {
                            remplir(centres);
                        }
                    });
                };
                chargerCentres(champCentre.dataset.valeur);
                form.addEventListener('change', function(e) {
                    if (['region_id', 'province_id', 'commune_id'].indexOf(e.target.id) !== -1) {
                        chargerCentres('');
                    }
                });
                champCentre.addEventListener('change', function() {
                    if (champCentre.value === etablissements.AJOUTER) {
                        etablissements.ouvrirAjout(champCentre, @json(Ecole::NATURE_CENTRE), function(centre) {
                            centresParCommune[String(centre.commune_id)].then(function(liste) {
                                liste.unshift(centre);
                                chargerCentres(String(centre.id));
                            });
                        });
                        return;
                    }
                    champCentre.dataset.precedent = champCentre.value;
                    etablissements.majRib(champCentre, centresConnus);
                });
            }

            /* ----- Statut OEV déduit des parents (même règle que le serveur) ----- */
            var badgeStatut = form.querySelector('[data-statut-calcule]');

            function statutCalcule() {
                var mere = valeursDe('mere_vivante')[0],
                    pere = valeursDe('pere_vivant')[0];
                if (!mere || !pere) {
                    return null;
                }
                if (mere === 'non' && pere === 'non') {
                    return 'orphelin_double';
                }
                if (mere === 'non') {
                    return 'orphelin_mere';
                }
                if (pere === 'non') {
                    return 'orphelin_pere';
                }
                return 'vulnerable';
            }

            function majStatut() {
                var s = statutCalcule();
                badgeStatut.className = 'oev-statut' + (s ? ' oev-statut--' + s : '');
                badgeStatut.textContent = s ? statuts[s] : 'Répondez aux questions sur la mère et le père';
            }
            form.addEventListener('change', majStatut);

            /* ----- Date de naissance : âge calculé (années révolues) ----- */
            var champDate = document.getElementById('date_naissance');
            var ageCalcule = form.querySelector('[data-age-calcule]');

            function ageDepuis(dateIso) {
                var p = dateIso.split('-').map(Number);
                var auj = new Date();
                var age = auj.getFullYear() - p[0];
                if (auj.getMonth() + 1 < p[1] || (auj.getMonth() + 1 === p[1] && auj.getDate() < p[2])) {
                    age--;
                }
                return Math.max(0, age);
            }

            function majAge() {
                var ok = champDate.value && champDate.checkValidity();
                ageCalcule.textContent = ok ? 'Âge : ' + ageDepuis(champDate.value) + ' an(s)' : '';
            }
            champDate.addEventListener('input', majAge);
            champDate.addEventListener('change', majAge);

            /* ----- Téléphone : 8 chiffres groupés par deux (l'indicatif +226 est affiché à part) ----- */
            [document.getElementById('contact_tuteur')].forEach(
                function(champTel) {
                    champTel.addEventListener('input', function() {
                        var chiffres = champTel.value.replace(/\D/g, '');
                        if (chiffres.length > 8 && chiffres.indexOf('226') === 0) {
                            chiffres = chiffres.slice(3);
                        }
                        champTel.value = chiffres.slice(0, 8).replace(/(\d{2})(?=\d)/g, '$1 ');
                    });
                });

            /* ----- Pièces : seules les cartes affichées (pièces demandées) comptent et sont envoyées ----- */
            function pieceDemandee(type) {
                return !form.querySelector('[data-carte-piece="' + type + '"]').hidden;
            }

            function tailleTotaleKo() {
                var octets = 0;
                Object.keys(pieces).forEach(function(type) {
                    var f = document.getElementById(type).files[0];
                    if (f && pieceDemandee(type)) {
                        octets += f.size;
                    }
                });
                return octets / 1024;
            }

            form.querySelectorAll('[data-piece]').forEach(function(carte) {
                var input = carte.querySelector('input[type=file]');
                var etat = carte.querySelector('[data-etat]');
                var icone = carte.querySelector('[data-icone]');
                var apercu = carte.querySelector('[data-apercu]');
                input.addEventListener('change', function() {
                    var fichier = input.files[0];
                    carte.classList.remove('is-invalid');
                    if (fichier && fichier.size > limites.fichiers[carte.dataset.piece] * 1024) {
                        alerteTaille('« ' + fichier.name + ' » pèse ' + enMo(fichier.size / 1024) +
                            ' : le maximum pour « ' + pieces[carte.dataset.piece] +
                            ' » est de ' + enMo(limites.fichiers[carte.dataset.piece]) +
                            '. Choisissez un fichier plus léger.');
                        input.value = '';
                        carte.classList.add('is-invalid');
                        fichier = null;
                    } else {
                        alerteTaille('');
                    }
                    if (fichier) {
                        carte.classList.add('is-filled');
                        etat.textContent = fichier.name + ' (' + Math.max(1, Math.round(fichier
                            .size / 1024)) + ' Ko)';
                        if (fichier.type.indexOf('image/') === 0 && carte.dataset.piece ===
                            'photo') {
                            apercu.src = URL.createObjectURL(fichier);
                            apercu.hidden = false;
                            icone.hidden = true;
                        } else {
                            icone.className = 'bi bi-check-circle-fill oev-piece-icone';
                        }
                    } else if (!carte.dataset.existant) {
                        carte.classList.remove('is-filled');
                        etat.textContent = 'Cliquer pour choisir un fichier';
                        icone.className = 'bi ' + icone.dataset.iconeBase + ' oev-piece-icone';
                    }
                });
            });

            /* ----- Validation d'une étape (les champs masqués sont ignorés) ----- */
            function visible(el) {
                return !el.closest('[hidden]');
            }

            function erreurGroupe(nom, afficher) {
                var el = form.querySelector('[data-erreur-groupe="' + nom + '"]');
                if (el) {
                    el.hidden = !afficher;
                }
            }

            function validerEtape(n) {
                var panneau = form.querySelector('[data-etape="' + n + '"]');
                var premier = null;
                Array.prototype.filter.call(panneau.querySelectorAll(
                        'input:not([type=file]):not([type=hidden]):not(:disabled), select, textarea'), visible)
                    .forEach(function(c) {
                        var ok = c.checkValidity();
                        if (c.type === 'radio') {
                            form.querySelectorAll('input[name="' + c.name + '"] + label').forEach(function(l) {
                                l.classList.toggle('border-danger', !ok);
                            });
                            erreurGroupe(c.name, !ok);
                        } else if (c.type !== 'checkbox') {
                            c.classList.toggle('is-invalid', !ok);
                        }
                        if (!ok && !premier) {
                            premier = c;
                        }
                    });
                // Groupes de cases à cocher obligatoires (au moins une case)
                Array.prototype.filter.call(panneau.querySelectorAll('[data-groupe-requis]'), visible).forEach(
                    function(g) {
                        var ok = g.querySelectorAll('input:checked').length > 0;
                        erreurGroupe(g.dataset.groupeRequis, !ok);
                        if (!ok && !premier) {
                            premier = g.querySelector('input');
                        }
                    });
                if (premier) {
                    premier.focus({
                        preventScroll: false
                    });
                }
                return !premier;
            }
            form.addEventListener('input', function(e) {
                if (e.target.classList.contains('is-invalid') && e.target.checkValidity()) {
                    e.target.classList.remove('is-invalid');
                }
            });
            form.addEventListener('change', function(e) {
                if (e.target.type === 'radio') {
                    form.querySelectorAll('input[name="' + e.target.name + '"] + label').forEach(function(
                    l) {
                        l.classList.remove('border-danger');
                    });
                    erreurGroupe(e.target.name, false);
                }
                if (e.target.type === 'checkbox') {
                    erreurGroupe(e.target.name, false);
                }
            });

            /* ----- Récapitulatif ----- */
            function libelleRecap(nom) {
                var champs = Array.prototype.filter.call(form.querySelectorAll('[name="' + nom +
                    '"], [data-nom-auto="' + nom + '"]'), function(c) {
                    return c.type !== 'hidden';
                });
                if (!champs.length) {
                    return '';
                }
                var c = champs[0];
                if (c.type === 'radio' || (c.type === 'checkbox' && /\[\]$/.test(nom))) {
                    return champs.filter(function(x) {
                        return x.checked;
                    }).map(function(x) {
                        return x.dataset.libelle || x.value;
                    }).join(', ');
                }
                if (c.type === 'checkbox') {
                    return c.checked ? 'Oui' : '';
                }
                if (c.tagName === 'SELECT') {
                    return c.value ? c.options[c.selectedIndex].text : '';
                }
                return c.value.trim();
            }

            function construireRecap() {
                majCoherence();
                form.querySelectorAll('[data-r]').forEach(function(dd) {
                    var val = libelleRecap(dd.dataset.r);
                    var f = dd.dataset.format;
                    if (val && f === 'fcfa') {
                        val = Number(val).toLocaleString('fr-FR') + ' FCFA';
                    } else if (val && f === 'date') {
                        val = val.split('-').reverse().join('/') + ' (' + ageDepuis(val) + ' ans)';
                    } else if (val && f === 'date_simple') {
                        val = val.split('-').reverse().join('/');
                    } else if (val && f === 'moyenne') {
                        val = Number(val).toLocaleString('fr-FR', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        }) + ' ' + form.querySelector('[data-bareme]').textContent;
                    } else if (val && f === 'mois') {
                        val = val + ' mois';
                    } else if (val && f === 'telephone') {
                        val = @json(Oev::INDICATIF) + ' ' + val;
                    }
                    dd.textContent = val;
                    // Ligne masquée si vide ou si sa condition n'est pas remplie
                    var ligne = dd.closest('[data-ligne-recap]');
                    ligne.hidden = !val || (ligne.dataset.condition && !conditionRemplie(ligne.dataset
                        .condition));
                });

                var liste = document.getElementById('recapPieces');
                liste.innerHTML = '';
                var fournies = 0,
                    demandees = 0;
                Object.keys(pieces).forEach(function(type) {
                    if (!pieceDemandee(type)) {
                        return;
                    }
                    // Pièce facultative (demande manuscrite) : listée, mais hors du compte des pièces exigées
                    var facultative = piecesFacultatives.indexOf(type) !== -1;
                    var carte = form.querySelector('[data-piece="' + type + '"]');
                    var fichier = document.getElementById(type).files[0];
                    var nom = fichier ? fichier.name : carte.dataset.existant;
                    if (!facultative) {
                        demandees++;
                        if (nom) {
                            fournies++;
                        }
                    }
                    var li = document.createElement('li');
                    li.className = 'd-flex gap-2 align-items-start py-1';
                    var ic = document.createElement('i');
                    ic.className = 'bi ' + (nom ? 'bi-check-circle-fill text-success' :
                        'bi-dash-circle text-secondary');
                    var txt = document.createElement('span');
                    txt.innerHTML = '<strong></strong><br><small class="text-muted"></small>';
                    txt.querySelector('strong').textContent = pieces[type] + (facultative ? ' (facultative)' : '');
                    txt.querySelector('small').textContent = nom ? (fichier ? 'Nouveau : ' :
                        'Déjà fourni : ') + nom : 'Non fourni';
                    li.appendChild(ic);
                    li.appendChild(txt);
                    liste.appendChild(li);
                });
                var rib = form.querySelector('[data-recap-rib]');
                rib.textContent = fournies + '/' + demandees + ' pièce(s) demandée(s) : ' + (fournies ===
                    demandees ? 'dossier complet.' : 'dossier incomplet (complétable plus tard).');
            }

            /* ----- Navigation ----- */
            function afficher(n, sansDefilement) {
                courante = n;
                atteinte = Math.max(atteinte, n);
                panneaux.forEach(function(p) {
                    p.hidden = Number(p.dataset.etape) !== n;
                });
                puces.forEach(function(li) {
                    var i = Number(li.dataset.stepper);
                    li.classList.toggle('is-active', i === n);
                    li.classList.toggle('is-done', i < n);
                    var btn = li.querySelector('button');
                    btn.disabled = i > atteinte || i === n;
                    if (i === n) {
                        btn.setAttribute('aria-current', 'step');
                    } else {
                        btn.removeAttribute('aria-current');
                    }
                });
                btnPrec.hidden = n === 1;
                btnSuiv.hidden = n === total;
                btnEnr.hidden = n !== total;
                compteur.textContent = 'Étape ' + n + ' sur ' + total;
                if (n === total) {
                    construireRecap();
                }
                if (!sansDefilement) {
                    form.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            }

            /* ----- Brouillon (création par le DP) : chaque étape franchie est enregistrée en arrière-plan ----- */
            var champBrouillon = form.querySelector('[data-brouillon-id]');
            var envoiBrouillon = Promise.resolve();
            var brouillonsEnCours = 0;

            function enregistrerBrouillon(etapeFaite, etapeReprise) {
                if (!champBrouillon) {
                    return;
                }
                brouillonsEnCours++;
                // Envois à la suite : le second réutilise l'identifiant rendu par le premier (pas de doublon)
                envoiBrouillon = envoiBrouillon.then(function() {
                    var donnees = new FormData(form);
                    donnees.delete('_method');
                    // Les pièces jointes ne sont pas gardées dans un brouillon : inutile de les envoyer
                    Object.keys(pieces).forEach(function(type) {
                        donnees.delete(type);
                    });
                    donnees.set('brouillon_id', champBrouillon.value);
                    donnees.set('etape_brouillon', etapeReprise);
                    return fetch(champBrouillon.dataset.urlBrouillon, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value
                            },
                            body: donnees,
                            credentials: 'same-origin'
                        })
                        .then(function(r) {
                            return r.ok ? r.json() : Promise.reject();
                        })
                        .then(function(d) {
                            champBrouillon.value = d.id;
                            if (window.Alertes) {
                                Alertes.succes('Étape ' + etapeFaite + ' enregistrée' + (etapeFaite === etapeFichiers ?
                                    ' (sans les fichiers joints)' : ''));
                            }
                        })
                        .catch(function() {
                            if (window.Alertes) {
                                Alertes.info('Étape ' + etapeFaite +
                                    ' non enregistrée : connexion perdue. Elle le sera à la prochaine étape.');
                            }
                        })
                        .then(function() {
                            brouillonsEnCours--;
                        });
                });
            }

            function aller(n) {
                // On peut toujours revenir en arrière ; pour avancer, chaque étape intermédiaire doit être valide.
                var depart = courante;
                for (var i = courante; i < n; i++) {
                    if (!validerEtape(i)) {
                        if (i !== courante) {
                            afficher(i);
                            validerEtape(i);
                        }
                        return;
                    }
                }
                afficher(n);
                if (n > depart) {
                    enregistrerBrouillon(n - 1, n);
                }
            }
            btnSuiv.addEventListener('click', function() {
                aller(courante + 1);
            });
            btnPrec.addEventListener('click', function() {
                afficher(courante - 1);
            });
            form.querySelectorAll('[data-aller]').forEach(function(b) {
                b.addEventListener('click', function() {
                    aller(Number(b.dataset.aller));
                });
            });

            // Entrée dans un champ = étape suivante (pas d'envoi prématuré)
            form.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && e.target.tagName === 'INPUT' && courante < total) {
                    e.preventDefault();
                    aller(courante + 1);
                }
            });
            form.addEventListener('submit', function(e) {
                // Brouillon en cours d'envoi : on attend sa réponse, pour que le dossier enregistré supprime bien le brouillon
                if (brouillonsEnCours > 0) {
                    e.preventDefault();
                    var bouton = e.submitter;
                    envoiBrouillon.then(function() {
                        form.requestSubmit(bouton || undefined);
                    });
                    return;
                }
                for (var i = 1; i < total; i++) {
                    // Les étapes non affichées sont masquées : on les révèle le temps de la vérification
                    var panneau = form.querySelector('[data-etape="' + i + '"]');
                    var etaitMasque = panneau.hidden;
                    panneau.hidden = false;
                    var ok = validerEtape(i);
                    panneau.hidden = etaitMasque;
                    if (!ok) {
                        e.preventDefault();
                        afficher(i);
                        validerEtape(i);
                        return;
                    }
                }
                // Marge de 256 Ko pour les champs texte de la requête
                var totalKo = tailleTotaleKo();
                if (totalKo > limites.envoi - 256) {
                    e.preventDefault();
                    afficher(etapeFichiers);
                    alerteTaille('Les fichiers sélectionnés totalisent ' + enMo(totalKo) +
                        ' : le maximum autorisé en un seul envoi est de ' + enMo(limites.envoi - 256) +
                        '. Retirez ou allégez certaines pièces (elles pourront être ajoutées plus tard via « Modifier / compléter »).'
                        );
                    return;
                }
                // Les fichiers des pièces non demandées ne sont pas envoyés
                Object.keys(pieces).forEach(function(type) {
                    if (!pieceDemandee(type)) {
                        document.getElementById(type).value = '';
                    }
                });
                // « Enregistrer et soumettre au DR » : le serveur soumet le dossier s'il est complet
                var avecSoumission = e.submitter && e.submitter.hasAttribute('data-avec-soumission');
                form.querySelector('[data-champ-soumettre]').value = avecSoumission ? '1' : '0';
                btnEnr.querySelectorAll('button').forEach(function(b) {
                    b.disabled = true;
                });
                if (e.submitter) {
                    e.submitter.innerHTML =
                        '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> ' +
                        (avecSoumission ? 'Soumission…' : 'Enregistrement…');
                }
            });

            // État initial
            majCoherence();
            majStatut();
            majAge();
            var initiale = Number(form.dataset.etapeInitiale) || 1;
            atteinte = @json($edition || $errors->any()) ? total : initiale;
            afficher(initiale, true);
        });
    </script>
@endpush
