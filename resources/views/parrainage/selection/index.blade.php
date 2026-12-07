@extends('layouts.app')
@use('App\Models\Oev')
@use('App\Models\SessionParrainage')
@use('App\Models\BeneficiaireSession')
@use('App\Services\Parrainage\SelectionParrainage')
@use('App\Support\Montant')

@section('title', 'Sélection · Session ' . $session->reference() . ' | ' . $siteSetting->structure_nom)

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
<style nonce="{{ $cspNonce }}">
  .sel-filtres { border: 1px solid var(--admin-border); border-radius: 14px; padding: 1rem; background: var(--admin-surface-soft); }
  .sel-filtres.est-replie { padding-top: .6rem; padding-bottom: .6rem; }
  .sel-filtres > [data-repliable-corps] { margin-top: .75rem; padding: 0; }
  .sel-multi-menu { min-width: 100%; max-height: 18rem; overflow-y: auto; }
  .sel-multi-menu--large { min-width: 22rem; max-height: 24rem; }
  .sel-provinces { margin: .1rem 0 .35rem 1.5rem; }
  .sel-filtres .form-label { font-size: .8rem; font-weight: 600; color: var(--admin-muted); margin-bottom: .2rem; }
  .sel-filtres [data-localite] { padding: .25rem 2rem .25rem .5rem; font-size: .875rem; }
  .sel-filtres [data-localite] + .invalid-feedback { display: none; }
  .sel-frais { max-width: 9rem; }
  /* Pas de défilement horizontal : le texte passe à la ligne, seuls les montants restent sur une ligne */
  .sel-table th { white-space: nowrap; }
  .sel-table td.sel-wrap { min-width: 12rem; }
  .sel-table tbody tr[data-case] { cursor: pointer; }
  .sel-table tr.sel-ineligible > td { background: var(--admin-surface-soft); }
  /* Listes de la sélection resserrées : une ligne par OEV (nom et code côte à côte, petit avatar), détails au survol */
  .session-lisible .sel-table.oev-liste { border-spacing: 0 .25rem; }
  .session-lisible .sel-table.oev-liste tbody td { padding: .3rem .55rem; }
  .sel-table .oev-avatar { width: 1.9rem; height: 1.9rem; font-size: .7rem; border-radius: 8px; }
  .sel-table .oev-nom.d-block { display: inline !important; margin-right: .35rem; }
  .sel-table .d-flex.gap-3 { gap: .6rem !important; }
  .sel-cout { border: 1px solid var(--admin-border); border-radius: 14px; padding: 1rem; background: var(--admin-surface); }
  .sel-cout table td, .sel-cout table th { white-space: nowrap; }
  .sel-coche { position: sticky; bottom: 0; z-index: 5; border: 1px solid var(--admin-border); border-radius: 12px; background: var(--admin-surface); box-shadow: 0 -4px 16px rgba(0, 0, 0, .06); padding: .6rem 1rem; }
</style>
@endpush

@php
  $f = $filtres;
  // Sans enveloppe : pas de reste, le total des OEV retenus (et filtrés) est affiché
  $reste = $session->aUneEnveloppe() ? $session->enveloppe - $budget['engage'] : null;
  $lesDeux = $session->type_appui === SessionParrainage::TYPE_LES_DEUX;
  $couvreScolaire = in_array(SessionParrainage::TYPE_SCOLAIRE, $session->naturesCouvertes(), true);
  $couvreFormation = in_array(SessionParrainage::TYPE_FORMATION, $session->naturesCouvertes(), true);
  $ouiNon = ['1' => 'Oui', '0' => 'Non'];
  $situations = array_filter(SelectionParrainage::SITUATIONS, fn ($cle) => $cle === SelectionParrainage::EN_FORMATION ? $couvreFormation : $couvreScolaire, ARRAY_FILTER_USE_KEY);
  // Filtres liés (voir main.js) : scolarité selon le type d'appui coché ; « Orphelin » et « Handicap » présents dans
  // plusieurs filtres ne restent proposés que dans celui où ils sont cochés
  $situationsParType = [SelectionParrainage::SCOLARISE => SessionParrainage::TYPE_SCOLAIRE, SelectionParrainage::A_SCOLARISER => SessionParrainage::TYPE_SCOLAIRE, SelectionParrainage::EN_FORMATION => SessionParrainage::TYPE_FORMATION];
  $equivalentsStatut = ['orphelin_pere' => 'orphelin', 'orphelin_mere' => 'orphelin', 'orphelin_double' => 'orphelin'];
  $equivalentsVulnerabilite = ['orphelin' => 'orphelin', 'handicap' => 'handicap'];
  $equivalentsHandicap = ['1' => 'handicap', '0' => 'handicap'];
  $select = function (string $nom, string $label, array $options, $valeur, string $tous = 'Tous') {
      $html = '<label class="form-label" for="s-' . $nom . '">' . e($label) . '</label><select class="form-select form-select-sm" id="s-' . $nom . '" name="' . $nom . '"><option value="">' . e($tous) . '</option>';
      foreach ($options as $cle => $libelle) {
          $html .= '<option value="' . e($cle) . '"' . ((string) $valeur === (string) $cle ? ' selected' : '') . '>' . e($libelle) . '</option>';
      }
      return $html . '</select>';
  };
  $quotasAffiches = $session->quotas_actifs
    ? $regions->filter(fn ($r) => $session->quotas->firstWhere('region_id', $r->id) || ($budget['regions'][$r->id] ?? 0))
    : collect();
@endphp

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4 session-lisible">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-funnel" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Parrainage · Session {{ $session->reference() }}</p>
        <h1 class="h3 mb-1">{{ $session->description }}</h1>
        <p class="text-muted mb-0">
          <span class="badge rounded-pill text-bg-{{ $session->couleurEtat() }}">{{ $session->libelleEtat() }}</span>
          · {{ $session->libelleTypeAppui() }} · {{ $session->plafond_beneficiaire === null ? 'sans plafond' : 'plafond ' . Montant::fcfa($session->plafond_beneficiaire) . ' par bénéficiaire' }}
        </p>
      </div>
    </div>
    <div class="heading-actions">
      <a class="btn btn-outline-secondary btn-sm" href="{{ route('parrainage.sessions.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Sessions</a>
      @if ($modifiable)
        <form method="POST" action="{{ route('parrainage.sessions.selection.valider', $session) }}"
              data-confirm="Valider la liste définitive ? {{ $nbRetenus }} OEV retenu(s) pour {{ Montant::fcfa($budget['engage']) }}. La liste et les quotas seront figés.">
          @csrf
          <button class="btn btn-success btn-sm" type="submit" @disabled($nbRetenus === 0)><i class="bi bi-patch-check" aria-hidden="true"></i> Valider la liste définitive</button>
        </form>
      @endif
    </div>
  </div>

  @include('parrainage.sessions._onglets', ['actif' => 'selection'])

  @unless ($session->parametresModifiables())
    <div class="alert alert-info small mt-3 mb-0"><i class="bi bi-lock me-1" aria-hidden="true"></i>Liste définitive : elle ne peut plus être modifiée.</div>
  @endunless

  {{-- Quotas enregistrés : la liste se propose automatiquement (les plus urgents de chaque région, dans la limite de son quota) --}}
  @if ($modifiable && $session->quotas_actifs)
    <div class="panel mt-3 py-3 d-flex flex-wrap align-items-center gap-2">
      @if ($session->quotas->isEmpty())
        <span class="fw-semibold me-auto"><i class="bi bi-pie-chart me-1" aria-hidden="true"></i>Enregistrez d’abord les quotas par région.</span>
        <a class="btn btn-primary btn-sm" href="{{ route('parrainage.sessions.show', ['session' => $session, 'vue' => 'quotas']) }}"><i class="bi bi-pie-chart" aria-hidden="true"></i> Quotas</a>
      @else
        <span class="fw-semibold me-auto"><i class="bi bi-magic me-1" aria-hidden="true"></i>{{ $nbRetenus ? 'Compléter la liste selon le reste des quotas' : 'Proposer la liste selon les quotas' }}</span>
        @include('parrainage.selection._proposer', ['session' => $session, 'deja' => $nbRetenus > 0])
      @endif
    </div>
  @endif

  {{-- Budget ; la carte « retenus » ouvre la liste de la session --}}
  <section class="row g-3 mt-1 oev-stats--compact" aria-label="Budget de la session">
    @foreach ([
      ['bi-wallet2', 'Enveloppe', $session->aUneEnveloppe() ? Montant::fcfa($session->enveloppe) : 'Non renseignée', '', null],
      ['bi-cash-coin', $session->aUneEnveloppe() ? 'Engagé (retenus)' : 'Total des retenus', Montant::fcfa($budget['engage']), '', null],
      ['bi-piggy-bank', 'Reste disponible', $reste === null ? '—' : Montant::fcfa($reste), $reste === null ? '' : ($reste < 0 ? 'oev-stat--danger' : 'oev-stat--success'), null],
      ['bi-person-check', 'OEV retenus', $nbRetenus, 'oev-stat--info', route('parrainage.sessions.selection', ['session' => $session, 'onglet' => 'liste'])],
    ] as [$icone, $libelle, $valeur, $style, $url])
      <div class="col-6 col-md-4 col-xl">
        <{{ $url ? 'a' : 'div' }} class="oev-stat {{ $style }} {{ $url && $onglet === 'liste' ? 'is-active' : '' }}" @if ($url) href="{{ $url }}" @endif>
          <span class="oev-stat-icone"><i class="bi {{ $icone }}" aria-hidden="true"></i></span>
          <span>
            <span class="oev-stat-valeur d-block">{{ $valeur }}</span>
            <span class="oev-stat-label">{{ $libelle }}</span>
          </span>
        </{{ $url ? 'a' : 'div' }}>
      </div>
    @endforeach
  </section>

  @if ($quotasAffiches->isNotEmpty())
    <details class="panel mt-3 py-2">
      <summary class="fw-semibold small"><i class="bi bi-pie-chart me-1" aria-hidden="true"></i>Quotas par région</summary>
      <div class="table-responsive mt-2">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>Région</th><th class="text-end">Quota</th><th class="text-end">Engagé</th><th class="text-end">Reste</th></tr></thead>
          <tbody>
            @foreach ($quotasAffiches as $region)
              @php
                $quota = (int) ($session->quotas->firstWhere('region_id', $region->id)?->montant ?? 0);
                $engage = $budget['regions'][$region->id] ?? 0;
              @endphp
              <tr>
                <td>{{ $region->nom }}</td>
                <td class="text-end">{{ $quota ? Montant::fcfa($quota) : 'Aucun quota' }}</td>
                <td class="text-end">{{ Montant::fcfa($engage) }}</td>
                <td class="text-end {{ $quota - $engage < 0 ? 'text-danger' : '' }}">{{ Montant::fcfa($quota - $engage) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </details>
  @endif

  {{-- Sous-onglets : liste de la session / recherche d'éligibles --}}
  <ul class="nav nav-pills mt-3 gap-2">
    <li class="nav-item">
      <a class="nav-link {{ $onglet === 'liste' ? 'active' : '' }}" href="{{ route('parrainage.sessions.selection', ['session' => $session, 'onglet' => 'liste']) }}">
        <i class="bi bi-list-check" aria-hidden="true"></i> Liste de la session <span class="badge rounded-pill text-bg-light border ms-1">{{ $nbRetenus }}</span>
      </a>
    </li>
    @if ($session->parametresModifiables())
      <li class="nav-item">
        <a class="nav-link {{ $onglet === 'eligibles' ? 'active' : '' }}" href="{{ route('parrainage.sessions.selection', ['session' => $session, 'onglet' => 'eligibles']) }}">
          <i class="bi bi-search" aria-hidden="true"></i> Rechercher et ajouter des OEV
        </a>
      </li>
    @endif
  </ul>

  @if ($onglet === 'liste')
    {{-- ================= Liste de la session : page par page, recherche par code, nom ou prénom ================= --}}
    @if ($nbRetenus > 0)
      <form class="d-flex flex-wrap gap-2 mt-3" method="GET" action="{{ route('parrainage.sessions.selection', $session) }}" role="search">
        <input type="hidden" name="onglet" value="liste">
        <input class="form-control form-control-sm w-auto" type="search" name="recherche" value="{{ $rechercheListe }}" placeholder="Code OEV, nom ou prénom" aria-label="Rechercher dans la liste de la session">
        <button class="btn btn-outline-primary btn-sm btn-appliquer" type="submit" data-appliquer><i class="bi bi-search" aria-hidden="true"></i> Rechercher</button>
        @if ($rechercheListe)<a class="btn btn-link btn-sm" href="{{ route('parrainage.sessions.selection', ['session' => $session, 'onglet' => 'liste']) }}">Effacer</a>@endif
      </form>
    @endif

    <section class="panel mt-3">
      <div class="panel-header">
        <div>
          <h2 class="h5 mb-1">OEV retenus <span class="badge rounded-pill text-bg-light border ms-1">{{ $rechercheListe ? $retenus->total() . ' / ' : '' }}{{ $nbRetenus }}</span></h2>
        </div>
      </div>
      @if ($nbRetenus === 0)
        <div class="oev-vide">
          <div class="oev-vide-icone"><i class="bi bi-person-plus" aria-hidden="true"></i></div>
          <h3 class="h5">Aucun OEV retenu pour le moment</h3>
          @if ($modifiable)
            <a class="btn btn-primary" href="{{ route('parrainage.sessions.selection', ['session' => $session, 'onglet' => 'eligibles']) }}"><i class="bi bi-person-plus" aria-hidden="true"></i> Ajouter des OEV</a>
          @endif
        </div>
      @elseif ($retenus->isEmpty())
        <p class="text-muted mb-0">Aucun OEV retenu ne correspond à « {{ $rechercheListe }} ».</p>
      @else
        @include('parrainage.selection._lignes', ['lignes' => $retenus, 'total' => $rechercheListe ? null : $montantRetenus])
        @include('parrainage.selection._pagination', ['liste' => $retenus])
      @endif
    </section>
  @else
    {{-- ================= Recherche des éligibles ================= --}}
    <section class="panel mt-3">
      <form class="sel-filtres bloc-repliable" method="GET" action="{{ route('parrainage.sessions.selection', $session) }}" id="formFiltresSelection"
            data-repliable="selection-filtres" @if (! $nbFiltres) data-replie @endif>
        <input type="hidden" name="onglet" value="eligibles">
        {{-- Filtres pliables (nombreux) : dépliés d'office quand un filtre est actif. Le bouton « Appliquer » reste
             sur la ligne du titre, plié ou déplié (le bloc plié ne prend qu'une ligne). --}}
        <div class="d-flex flex-wrap align-items-center gap-2">
          <button class="bloc-repliable-titre px-0 py-0 w-auto me-auto" type="button" data-repliable-bouton aria-expanded="true">
            <i class="bi bi-chevron-down" aria-hidden="true"></i> Filtres
            @if ($nbFiltres)<span class="badge rounded-pill text-bg-primary">{{ $nbFiltres }}</span>@endif
          </button>
          @if ($nbFiltres)
            <a class="btn btn-link btn-sm" href="{{ route('parrainage.sessions.selection', ['session' => $session, 'onglet' => 'eligibles']) }}">Réinitialiser</a>
          @endif
          <button class="btn btn-outline-primary btn-sm btn-appliquer" type="submit" data-appliquer><i class="bi bi-funnel" aria-hidden="true"></i> Appliquer les filtres</button>
        </div>
        <div class="row g-2" data-repliable-corps>
          <div class="col-sm-6 col-lg-2">{!! $select('eligibilite', 'Éligibilité', ['non' => 'Non éligibles', 'tous' => 'Éligibles et non éligibles'], $f['eligibilite'] === 'oui' ? null : $f['eligibilite'], 'Éligibles') !!}</div>
          <div class="col-lg-4">
            <label class="form-label" for="s-q">Recherche</label>
            <input class="form-control form-control-sm" id="s-q" name="q" type="search" value="{{ $f['q'] }}" placeholder="Code OEV, nom, prénom, établissement…">
          </div>
          @if ($lesDeux)
            <div class="col-sm-6 col-lg-2">@include('parrainage.selection._filtre-multiple', ['nom' => 'type', 'label' => 'Type d’appui', 'options' => [SessionParrainage::TYPE_SCOLAIRE => 'Scolaire', SessionParrainage::TYPE_FORMATION => 'Formation'], 'valeurs' => $f['type']])</div>
          @endif
          <div class="col-sm-6 col-lg-2">@include('parrainage.selection._filtre-multiple', ['nom' => 'scolarite', 'label' => 'Scolarité', 'options' => $situations, 'valeurs' => $f['scolarite'], 'tous' => 'Toutes', 'pourType' => $situationsParType])</div>
          <div class="col-6 col-lg-2">@include('parrainage.selection._filtre-multiple', ['nom' => 'sexe', 'label' => 'Sexe', 'options' => Oev::SEXES, 'valeurs' => $f['sexe']])</div>

          <div class="col-6 col-lg-1">
            <label class="form-label" for="s-age_min">Âge min.</label>
            <input class="form-control form-control-sm" id="s-age_min" name="age_min" type="number" min="0" max="25" value="{{ $f['age_min'] }}">
          </div>
          <div class="col-6 col-lg-1">
            <label class="form-label" for="s-age_max">Âge max.</label>
            <input class="form-control form-control-sm" id="s-age_max" name="age_max" type="number" min="0" max="25" value="{{ $f['age_max'] }}">
          </div>
          <div class="col-sm-6 col-lg-2">@include('parrainage.selection._filtre-multiple', ['nom' => 'statut', 'label' => 'Statut OEV', 'options' => Oev::STATUTS, 'valeurs' => $f['statut'], 'equivalents' => $equivalentsStatut])</div>
          <div class="col-sm-6 col-lg-3">@include('parrainage.selection._filtre-multiple', ['nom' => 'vulnerabilite', 'label' => 'Vulnérabilité', 'options' => Oev::vulnerabilites(), 'valeurs' => $f['vulnerabilite'], 'tous' => 'Toutes', 'equivalents' => $equivalentsVulnerabilite])</div>
          <div class="col-6 col-lg-1">@include('parrainage.selection._filtre-multiple', ['nom' => 'handicap', 'label' => 'Handicap', 'options' => $ouiNon, 'valeurs' => $f['handicap'], 'equivalents' => $equivalentsHandicap])</div>
          {{-- Niveau d'étude : appui scolaire seulement (masqué si seule la formation est couverte ou cochée) --}}
          @if ($couvreScolaire)
            <div class="col-6 col-lg-2" data-pour-type="{{ SessionParrainage::TYPE_SCOLAIRE }}">@include('parrainage.selection._filtre-multiple', ['nom' => 'niveau_etude', 'label' => 'Niveau d’étude', 'options' => Oev::NIVEAUX_ETUDE, 'valeurs' => $f['niveau_etude']])</div>
          @endif
          <div class="col-sm-6 col-lg-2">@include('parrainage.selection._filtre-multiple', ['nom' => 'groupe_population', 'label' => 'Groupe de population', 'options' => Oev::groupesPopulation(), 'valeurs' => $f['groupe_population']])</div>

          <div class="col-sm-6 col-lg-4">
            @include('parrainage.selection._filtre-localites', ['localites' => $localites, 'regions' => $f['regions'], 'provinces' => $f['provinces']])
          </div>
        </div>
      </form>

      {{-- Estimation du coût : frais de scolarité cumulés + montants estimatifs pour les OEV sans frais connus --}}
      @if ($estimation)
        <div class="sel-cout mt-3">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
              <h2 class="h6 mb-1"><i class="bi bi-calculator me-1" aria-hidden="true"></i>Estimation du coût des {{ Montant::nombre($estimation['nombre']) }} OEV éligibles {{ $nbFiltres ? 'filtrés' : '' }}</h2>
            </div>
          </div>

          @if ($modifiable)
            <form class="row g-2 align-items-end mt-1" method="POST" action="{{ route('parrainage.sessions.selection.estimations', $session) }}" id="formEstimations">
              @csrf
              @method('PUT')
              @if ($couvreScolaire)
                <div class="col-sm-6 col-lg-4">
                  <label class="form-label small fw-semibold mb-1" for="estimation_scolarisation">Montant estimatif · enfant à inscrire à l’école (FCFA)</label>
                  <input class="form-control form-control-sm text-end @error('estimation_scolarisation') is-invalid @enderror" id="estimation_scolarisation" name="estimation_scolarisation"
                         type="text" inputmode="numeric" value="{{ old('estimation_scolarisation', $session->estimation_scolarisation === null ? '' : Montant::nombre($session->estimation_scolarisation)) }}" placeholder="Ex : 25 000">
                  @error('estimation_scolarisation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
              @endif
              @if ($couvreFormation)
                <div class="col-sm-6 col-lg-4">
                  <label class="form-label small fw-semibold mb-1" for="estimation_formation">Montant estimatif · OEV en formation professionnelle (FCFA)</label>
                  <input class="form-control form-control-sm text-end @error('estimation_formation') is-invalid @enderror" id="estimation_formation" name="estimation_formation"
                         type="text" inputmode="numeric" value="{{ old('estimation_formation', $session->estimation_formation === null ? '' : Montant::nombre($session->estimation_formation)) }}" placeholder="Ex : 75 000">
                  @error('estimation_formation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
              @endif
              <div class="col-auto">
                <span class="small text-muted" data-etat-enregistrement><i class="bi bi-cloud-check me-1" aria-hidden="true"></i>Enregistrement automatique</span>
                <noscript><button class="btn btn-outline-primary btn-sm" type="submit">Enregistrer les montants</button></noscript>
              </div>
            </form>
          @endif

          <div class="table-responsive mt-3">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr><th scope="col">Situation</th><th scope="col" class="text-end">OEV</th><th scope="col" class="text-end">Cumul des frais</th><th scope="col" class="text-end">Pris en charge</th></tr>
              </thead>
              <tbody>
                @foreach ($situations as $cle => $libelle)
                  @php
                    $g = $estimation['groupes'][$cle];
                  @endphp
                  <tr>
                    <td>
                      {{ $libelle }}
                      @if ($cle === SelectionParrainage::A_SCOLARISER)
                        <span class="d-block small text-muted">{{ $session->estimation_scolarisation === null ? 'Montant estimatif non saisi : plafond retenu' : Montant::fcfa($session->estimation_scolarisation) . ' par enfant' }}</span>
                      @elseif ($cle === SelectionParrainage::EN_FORMATION)
                        <span class="d-block small text-muted">{{ $session->estimation_formation === null ? 'Montant estimatif non saisi : plafond retenu' : Montant::fcfa($session->estimation_formation) . ' par OEV' }}</span>
                      @elseif ($g['sans_frais'])
                        <span class="d-block small text-muted">dont {{ $g['sans_frais'] }} sans frais renseignés (plafond retenu)</span>
                      @endif
                    </td>
                    <td class="text-end">{{ Montant::nombre($g['nombre']) }}</td>
                    <td class="text-end">{{ Montant::fcfa($g['frais']) }}</td>
                    <td class="text-end">{{ Montant::fcfa($g['pris_en_charge']) }}</td>
                  </tr>
                @endforeach
              </tbody>
              <tfoot>
                <tr class="fw-semibold">
                  <td>Total estimé</td>
                  <td class="text-end">{{ Montant::nombre($estimation['nombre']) }}</td>
                  <td class="text-end">{{ Montant::fcfa($estimation['frais']) }}</td>
                  <td class="text-end">{{ Montant::fcfa($estimation['pris_en_charge']) }}</td>
                </tr>
                @if ($reste !== null)
                  <tr>
                    <td colspan="3" class="text-end small">Reste disponible de l’enveloppe ({{ Montant::fcfa($reste) }}) après ajout de tous ces OEV</td>
                    <td class="text-end fw-semibold {{ $reste - $estimation['pris_en_charge'] < 0 ? 'text-danger' : 'text-success' }}">{{ Montant::fcfa($reste - $estimation['pris_en_charge']) }}</td>
                  </tr>
                @else
                  <tr>
                    <td colspan="3" class="text-end small">Total des retenus après ajout de tous ces OEV (aucune enveloppe renseignée)</td>
                    <td class="text-end fw-semibold">{{ Montant::fcfa($budget['engage'] + $estimation['pris_en_charge']) }}</td>
                  </tr>
                @endif
              </tfoot>
            </table>
          </div>
        </div>
      @endif

      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
        <p class="mb-0">
          <strong>{{ $eligibles->total() }}</strong> OEV{{ match ($f['eligibilite'] ?? null) { 'non' => ' non éligible(s)', 'tous' => ', dont ' . $nbAjoutables . ' éligible(s)', default => ' éligible(s)' } }}, du plus urgent au moins urgent
        </p>
        @if ($modifiable && $nbAjoutables)
          <form method="POST" action="{{ route('parrainage.sessions.selection.ajouter', $session) }}"
                data-confirm="Ajouter les {{ $nbAjoutables }} OEV éligibles correspondant aux filtres (coût estimé : {{ Montant::fcfa($estimation['pris_en_charge']) }}) ? {{ $session->aUneEnveloppe() || $session->quotas_actifs ? 'Ils seront tous retenus, ou aucun si le total dépasse l’enveloppe ou un quota.' : 'Ils seront tous retenus (aucune enveloppe renseignée).' }}">
            @csrf
            <input type="hidden" name="tous" value="1">
            {{-- Mêmes filtres que la recherche, y compris les choix multiples --}}
            @foreach (array_filter($f, fn ($v) => $v !== null && $v !== '' && $v !== []) as $cle => $valeur)
              @foreach ((array) $valeur as $element)
                <input type="hidden" name="{{ is_array($valeur) ? $cle . '[]' : $cle }}" value="{{ $element }}">
              @endforeach
            @endforeach
            <button class="btn btn-outline-primary btn-sm" type="submit"><i class="bi bi-plus-square-dotted" aria-hidden="true"></i> Tout ajouter ({{ $nbAjoutables }})</button>
          </form>
        @endif
      </div>

      @if ($eligibles->isEmpty())
        <div class="oev-vide">
          <div class="oev-vide-icone"><i class="bi bi-search" aria-hidden="true"></i></div>
          <h3 class="h5 mb-0">Aucun OEV ne correspond</h3>
        </div>
      @else
        <form method="POST" action="{{ route('parrainage.sessions.selection.ajouter', $session) }}" id="formAjout">
          @csrf
          <div class="table-responsive mt-2">
            <table class="table align-middle mb-0 sel-table oev-liste">
              <thead>
                <tr>
                  @if ($modifiable)<th><input class="form-check-input" type="checkbox" data-tout-cocher aria-label="Tout cocher sur cette page" @checked(count($motifs) < count($eligibles->items()))></th>@endif
                  <th>OEV</th><th>Localité</th><th>Scolarité</th><th class="text-end">Montant prévu</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($eligibles as $oev)
                  @php
                    $type = SelectionParrainage::typePour($oev, $session);
                    ['frais' => $frais, 'estime' => $estime] = SelectionParrainage::fraisPour($oev, $session, $type);
                    // Complément : l'État a déjà versé une partie des frais cette année (session précédente)
                    $dejaVerse = $dejaFinance[$oev->id] ?? 0;
                    $frais = SelectionParrainage::fraisRestants($frais, $dejaVerse);
                    $montantPrevu = BeneficiaireSession::montantPour($frais, $session->plafond_beneficiaire);
                    $motif = $motifs[$oev->id] ?? null;
                    // Non éligible parce qu'il n'est pas concerné par l'appui (âge, scolarité) : retenable par dérogation
                    $derogeable = $motif && isset($derogeables[$oev->id]);
                    $dernierSuivi = $suivis[$oev->id] ?? null;
                    // Ligne réduite à l'essentiel : les détails s'affichent au survol (title) et par de petites icônes
                    $scolarite = match (true) {
                        $oev->situation_scolaire === 'scolarise' => Oev::toutesLesClasses()[$oev->classe] ?? 'Scolarisé',
                        $oev->formation_professionnelle && $oev->formation_etat === 'en_cours' => 'Formation' . ($oev->formation_filiere ? ' · ' . $oev->formation_filiere : ''),
                        SelectionParrainage::situationDe($oev) === SelectionParrainage::A_SCOLARISER => 'À inscrire',
                        default => Oev::SITUATIONS_SCOLAIRES[$oev->situation_scolaire] ?? 'Non scolarisé',
                    };
                    $detailScolarite = implode(' · ', array_filter([
                        $oev->type_etablissement ? (Oev::TYPES_ETABLISSEMENT[$oev->type_etablissement] ?? null) : null,
                        $oev->souhait_avenir ? 'Souhaite : ' . mb_strtolower(Oev::SOUHAITS_AVENIR[$oev->souhait_avenir] ?? '') . ($oev->souhait_avenir_precision ? ' (' . $oev->souhait_avenir_precision . ')' : '') : null,
                    ]));
                    $noteMontant = match (true) {
                        $frais === null => ($estime ? 'Montant estimatif non saisi' : 'Frais non renseignés') . ' : plafond retenu',
                        $estime => 'Montant estimatif',
                        $session->plafond_beneficiaire !== null && $frais > $session->plafond_beneficiaire => 'Frais ' . Montant::fcfa($frais) . ', plafonnés',
                        default => $type === SessionParrainage::TYPE_FORMATION ? 'Frais de formation' : 'Frais de scolarité',
                    };
                    $infobulle = implode("\n", array_filter([
                        implode(' · ', array_filter([$oev->libelle('statut', Oev::STATUTS), implode(', ', $oev->libelles('vulnerabilites', Oev::vulnerabilites()))])),
                        $motif ? 'Non éligible : ' . $motif . ($derogeable ? ' (peut être retenu par dérogation, motif demandé)' : '') : null,
                        $dejaVerse && ! $motif ? 'Complément : ' . Montant::fcfa($dejaVerse) . ' déjà versés par une session précédente' : null,
                        $dernierSuivi ? 'Déjà parrainé : ' . $dernierSuivi->resume() : null,
                    ]));
                  @endphp
                  {{-- Éligible (ou dérogeable) : un clic sur la ligne coche ou décoche l'OEV (le nom ouvre sa fiche dans un nouvel onglet) --}}
                  <tr class="{{ $motif ? 'sel-ineligible' : '' }}" @if ($modifiable && (! $motif || $derogeable)) data-case @endif title="{{ $infobulle }}">
                    @if ($modifiable)
                      <td>
                        @if ($derogeable)
                          <input class="form-check-input" type="checkbox" name="derogations[]" value="{{ $oev->id }}" aria-label="Retenir {{ $oev->nomComplet() }} par dérogation ({{ $motif }})"
                                 title="Non éligible : {{ $motif }}. Cochez pour le retenir par dérogation." data-case-oev data-derogation data-montant="{{ $montantPrevu }}">
                        @elseif ($motif)
                          <input class="form-check-input" type="checkbox" disabled aria-label="{{ $oev->nomComplet() }} : non éligible ({{ $motif }})" title="Non éligible : {{ $motif }}">
                        @else
                          <input class="form-check-input" type="checkbox" name="oev_ids[]" value="{{ $oev->id }}" aria-label="Ajouter {{ $oev->nomComplet() }}" data-case-oev data-montant="{{ $montantPrevu }}" checked>
                        @endif
                      </td>
                    @endif
                    <td class="sel-wrap">
                      @php
                        $indices = array_filter([
                            $motif ? ['bi-slash-circle text-secondary', 'Non éligible : ' . $motif] : null,
                            $derogeable ? ['bi-unlock text-primary', 'Peut être retenu par dérogation (motif demandé)'] : null,
                            $dejaVerse && ! $motif ? ['bi-plus-circle text-warning', 'Complément : ' . Montant::fcfa($dejaVerse) . ' déjà versés'] : null,
                            $dernierSuivi ? ['bi-journal-check text-' . $dernierSuivi->couleur(), 'Déjà parrainé : ' . $dernierSuivi->resume()] : null,
                        ]);
                        $detailOev = '· ' . $oev->age() . ' ans';
                      @endphp
                      <div class="d-flex align-items-center gap-2">
                        @include('parrainage._oev', ['oev' => $oev, 'detail' => $detailOev, 'nouvelOnglet' => true])
                        @foreach ($indices as [$icone, $texte])
                          <i class="bi {{ $icone }}" title="{{ $texte }}" aria-label="{{ $texte }}" role="img"></i>
                        @endforeach
                      </div>
                    </td>
                    <td class="small text-nowrap">{{ $oev->localitePour(auth()->user()) }}</td>
                    <td class="small text-nowrap" @if ($detailScolarite) title="{{ $detailScolarite }}" @endif>
                      <span class="{{ $oev->situation_scolaire === 'scolarise' || str_starts_with($scolarite, 'Formation') ? '' : 'text-muted' }}">{{ $scolarite }}</span>
                    </td>
                    <td class="text-end small text-nowrap" @unless ($motif && ! $derogeable) title="{{ $noteMontant }}" @endunless>
                      @if ($motif && ! $derogeable)
                        <span class="text-muted">—</span>
                      @else
                        {{ Montant::fcfa($montantPrevu) }}@if ($frais === null || $estime)<span class="text-muted" aria-hidden="true"> *</span>@endif
                      @endif
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="mt-3">{{ $eligibles->links() }}</div>
          @if ($modifiable)
            {{-- Coût des OEV cochés, recalculé à chaque case --}}
            {{-- Enveloppe renseignée : la somme des OEV cochés ne peut pas la dépasser (bouton désactivé au-delà) --}}
            <div class="sel-coche d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2"
                 @if ($reste !== null) data-reste="{{ $reste }}" @else data-engage="{{ $budget['engage'] }}" @endif>
              <span class="small">
                <strong data-nb-coches-texte>0</strong> OEV coché(s) · coût <strong data-cout-coches>0 FCFA</strong>
                @if ($reste !== null)
                  · reste après ajout <strong data-reste-coches>{{ Montant::fcfa($reste) }}</strong>
                  <span class="d-block text-danger" data-depassement hidden>Le total coché dépasse le reste de l’enveloppe : décochez des OEV.</span>
                @else
                  · total des retenus après ajout <strong data-total-coches>{{ Montant::fcfa($budget['engage']) }}</strong>
                @endif
              </span>
              <button class="btn btn-primary" type="submit" data-bouton-ajout disabled><i class="bi bi-person-plus" aria-hidden="true"></i> Ajouter à la session <span data-nb-coches>(0)</span></button>
              {{-- OEV non éligibles cochés : motif de la dérogation obligatoire, enregistré avec chaque OEV et dans le journal --}}
              <div class="w-100" data-bloc-derogation hidden>
                <label class="form-label small fw-semibold mb-1" for="motif_derogation">
                  <i class="bi bi-unlock me-1" aria-hidden="true"></i>Motif de la dérogation pour <span data-nb-derogations>0</span> OEV non éligible(s) coché(s) <span class="text-danger">*</span>
                </label>
                <input class="form-control form-control-sm" id="motif_derogation" name="motif_derogation" type="text" maxlength="1000" minlength="5"
                       value="{{ old('motif_derogation') }}" placeholder="Ex : l’âge déclaré ne correspond pas, l’enfant est en âge d’aller à l’école">
              </div>
            </div>
          @endif
        </form>
      @endif
    </section>
  @endif
</div>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce }}">
  document.addEventListener('DOMContentLoaded', function () {
    // Cases à cocher des éligibles : tout cocher, compteur du bouton d'ajout
    var formulaire = document.getElementById('formAjout');
    if (formulaire) {
      var cases = formulaire.querySelectorAll('[data-case-oev]');
      var bouton = formulaire.querySelector('[data-bouton-ajout]');
      var barre = formulaire.querySelector('.sel-coche');
      var format = function (n) { return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(n).replace(/ | /g, ' ') + ' FCFA'; };
      var blocDerogation = formulaire.querySelector('[data-bloc-derogation]');
      var maj = function () {
        var cochees = formulaire.querySelectorAll('[data-case-oev]:checked');
        // Non éligibles cochés (dérogation) : motif obligatoire
        var derogations = formulaire.querySelectorAll('[data-derogation]:checked').length;
        if (blocDerogation) {
          blocDerogation.hidden = derogations === 0;
          blocDerogation.querySelector('input').required = derogations > 0;
          blocDerogation.querySelector('[data-nb-derogations]').textContent = derogations;
        }
        var cout = 0;
        cochees.forEach(function (c) { cout += Number(c.dataset.montant) || 0; });
        var depasse = false;
        if (barre) {
          barre.querySelector('[data-nb-coches-texte]').textContent = cochees.length;
          barre.querySelector('[data-cout-coches]').textContent = format(cout);
          if (barre.dataset.reste !== undefined) {
            // Enveloppe : pas de sélection au-delà du reste disponible
            var reste = Number(barre.dataset.reste) - cout;
            depasse = reste < 0;
            var champReste = barre.querySelector('[data-reste-coches]');
            champReste.textContent = format(reste);
            champReste.classList.toggle('text-danger', depasse);
            barre.querySelector('[data-depassement]').hidden = !depasse;
          } else {
            barre.querySelector('[data-total-coches]').textContent = format(Number(barre.dataset.engage) + cout);
          }
        }
        if (bouton) { bouton.disabled = cochees.length === 0 || depasse; bouton.querySelector('[data-nb-coches]').textContent = '(' + cochees.length + ')'; }
      };
      var tout = formulaire.querySelector('[data-tout-cocher]');
      // « Tout cocher » : les éligibles seulement (une dérogation se coche une à une)
      if (tout) { tout.addEventListener('change', function () { cases.forEach(function (c) { if (!c.hasAttribute('data-derogation')) { c.checked = tout.checked; } }); maj(); }); }
      cases.forEach(function (c) {
        c.addEventListener('change', function () {
          if (tout) { tout.checked = formulaire.querySelectorAll('[data-case-oev]:not([data-derogation]):not(:checked)').length === 0; }
          maj();
        });
      });
      // Un clic sur la ligne d'un éligible coche ou décoche sa case (les liens gardent leur action)
      formulaire.querySelectorAll('tr[data-case]').forEach(function (ligne) {
        ligne.addEventListener('click', function (e) {
          if (e.target.closest('a, button, input, label')) { return; }
          var c = ligne.querySelector('[data-case-oev]');
          if (c) { c.checked = !c.checked; c.dispatchEvent(new Event('change', { bubbles: true })); }
        });
      });
      // Les éligibles de la page arrivent cochés : coût et bouton d'ajout à jour dès l'affichage
      maj();
    }

    // Liste de la session : toute la ligne ouvre la fiche de l'OEV (frais, retrait et liens gardent leur action)
    document.querySelectorAll('.sel-table tr[data-href]').forEach(function (ligne) {
      ligne.addEventListener('click', function (e) {
        if (e.target.closest('a, button, form, input')) { return; }
        if (e.ctrlKey || e.metaKey) { window.open(ligne.dataset.href, '_blank'); } else { window.location = ligne.dataset.href; }
      });
    });

    // Rechargement automatique (filtres, montants estimatifs) : on retrouve la position et le champ en cours
    var CLE = 'selection-parrainage-retour';
    try {
      var retour = JSON.parse(sessionStorage.getItem(CLE) || 'null');
      sessionStorage.removeItem(CLE);
      if (retour) {
        window.scrollTo(0, retour.y || 0);
        var champ = retour.champ && document.getElementById(retour.champ);
        if (champ) {
          champ.focus({ preventScroll: true });
          if (champ.setSelectionRange && champ.type !== 'number') { champ.setSelectionRange(champ.value.length, champ.value.length); }
        }
      }
    } catch (e) {}
    var envoyerAuto = function (formulaire, declencheur) {
      try { sessionStorage.setItem(CLE, JSON.stringify({ y: window.scrollY, champ: declencheur && declencheur.id })); } catch (e) {}
      formulaire.requestSubmit ? formulaire.requestSubmit() : formulaire.submit();
    };
    // Listes : envoi immédiat ; saisie libre : envoi après une courte pause de frappe
    var brancherAuto = function (formulaire, delai) {
      var minuterie;
      formulaire.addEventListener('change', function (e) {
        if (!e.target.matches('input, select')) { return; }
        if (e.target.closest('[data-multi]')) { e.target.closest('[data-multi]').dataset.modifie = '1'; return; }
        clearTimeout(minuterie);
        envoyerAuto(formulaire, e.target);
      });
      formulaire.addEventListener('input', function (e) {
        if (!e.target.matches('input[type="search"], input[type="text"], input[type="number"]')) { return; }
        clearTimeout(minuterie);
        minuterie = setTimeout(function () { envoyerAuto(formulaire, e.target); }, delai);
      });
    };

    // Filtres : appliqués au clic sur « Appliquer les filtres » (voir main.js) ; filtres vides non envoyés (URL plus lisible)
    var filtres = document.getElementById('formFiltresSelection');
    if (filtres) {
      filtres.addEventListener('submit', function () {
        filtres.querySelectorAll('input, select').forEach(function (c) { if (!c.value) { c.disabled = true; } });
      });
      // Localité : les provinces d'une région ne se choisissent qu'une fois la région cochée
      filtres.querySelectorAll('[data-region]').forEach(function (bloc) {
        var region = bloc.querySelector('[data-region-case]');
        var provinces = bloc.querySelector('[data-provinces]');
        region.addEventListener('change', function () {
          provinces.hidden = !region.checked;
          provinces.querySelectorAll('input').forEach(function (c) { c.disabled = !region.checked; if (!region.checked) { c.checked = false; } });
        });
      });
    }

    // Montants estimatifs : enregistrés automatiquement
    var estimations = document.getElementById('formEstimations');
    if (estimations) {
      estimations.addEventListener('submit', function () {
        var etat = estimations.querySelector('[data-etat-enregistrement]');
        if (etat) { etat.textContent = 'Enregistrement…'; }
      });
      brancherAuto(estimations, 1200);
    }
  });
</script>
@endpush
