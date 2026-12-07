@extends('layouts.app')
@use('App\Models\AppuiPartenaire')
@use('App\Http\Controllers\AppuiPartenaireController')
@use('App\Support\Montant')
@use('App\Support\Permissions')

@section('title', 'Appuis des parrains | ' . $siteSetting->structure_nom)

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
@endpush

@php
  // DP, DR : suivi des appuis (constat de remise) ; DGFE : correction des appuis
  $constate = auth()->user()->can(Permissions::CONSTATER_APPUIS);
  $corrige = auth()->user()->can(Permissions::GERER_PARRAINS) && auth()->user()->can(Permissions::ENREGISTRER_APPUIS);
  $lien = fn (?string $constat) => route('parrainage.appuis.index', array_filter(array_merge($filtres, ['constat' => $constat]), fn ($v) => $v !== null && $v !== ''));
  $cartes = [
    ['cle' => 'a_verifier', 'label' => 'À vérifier', 'valeur' => $compteurs['a_verifier'], 'icone' => 'bi-hourglass-split', 'style' => $compteurs['a_verifier'] ? 'oev-stat--warning' : 'oev-stat--success'],
    ['cle' => AppuiPartenaire::RECU, 'label' => 'Reçus', 'valeur' => $compteurs[AppuiPartenaire::RECU], 'icone' => 'bi-check2-circle', 'style' => 'oev-stat--success'],
    ['cle' => AppuiPartenaire::RECU_EN_PARTIE, 'label' => 'Reçus en partie', 'valeur' => $compteurs[AppuiPartenaire::RECU_EN_PARTIE], 'icone' => 'bi-circle-half', 'style' => 'oev-stat--info'],
    ['cle' => AppuiPartenaire::NON_RECU, 'label' => 'Non reçus', 'valeur' => $compteurs[AppuiPartenaire::NON_RECU], 'icone' => 'bi-x-octagon', 'style' => $compteurs[AppuiPartenaire::NON_RECU] ? 'oev-stat--danger' : ''],
  ];
  $aujourdhui = now()->toDateString();
@endphp

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi {{ $constate ? 'bi-clipboard2-check' : 'bi-people' }}" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Parrainage</p>
        <h1 class="h3 mb-1">{{ $constate ? 'Suivi des appuis des parrains' : 'Parrains' }}</h1>
        @if ($constate)
          <p class="text-muted mb-0">Appuis accordés par les parrains aux OEV de votre zone : vérifiez que chaque enfant en bénéficie, puis enregistrez votre constat.</p>
        @endif
      </div>
    </div>
  </div>

  @unless ($constate)
    <div class="mt-3">@include('parrainage.parrains._onglets')</div>
  @endunless

  {{-- Suivi de la remise : chaque carte affiche la liste correspondante --}}
  <section class="row g-3 mt-1" aria-label="Suivi de la remise des appuis">
    @foreach ($cartes as $carte)
      <div class="col-6 col-xl-3">
        <a class="oev-stat {{ $carte['style'] }} {{ $filtres['constat'] === $carte['cle'] ? 'is-active' : '' }}" href="{{ $lien($filtres['constat'] === $carte['cle'] ? null : $carte['cle']) }}"
           @if ($filtres['constat'] === $carte['cle']) aria-current="true" @endif>
          <span class="oev-stat-icone"><i class="bi {{ $carte['icone'] }}" aria-hidden="true"></i></span>
          <span>
            <span class="oev-stat-valeur d-block">{{ $carte['valeur'] }}</span>
            <span class="oev-stat-label">{{ $carte['label'] }}</span>
          </span>
        </a>
      </div>
    @endforeach
  </section>

  {{-- Listes déjà remises à ce parrain (« Ses appuis ») : retéléchargeables à l'identique, sans nouvel appui --}}
  @if ($listesRemises->isNotEmpty())
    <section class="panel mt-3" aria-labelledby="titre-listes-remises">
      <h2 class="h5 mb-1" id="titre-listes-remises"><i class="bi bi-file-earmark-arrow-down me-1" aria-hidden="true"></i> Listes remises à {{ $parrains[$filtres['parrain']] ?? 'ce parrain' }}</h2>
      <p class="text-muted small mb-2">Une liste perdue se retélécharge ici, avec les mêmes OEV et les mêmes données : aucun nouvel appui n’est enregistré.</p>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead>
            <tr><th scope="col">Remise le</th><th scope="col">Appui</th><th scope="col" class="text-end">OEV</th><th scope="col">Par</th><th scope="col" class="text-end"><span class="visually-hidden">Télécharger</span></th></tr>
          </thead>
          <tbody>
            @foreach ($listesRemises as $remise)
              <tr>
                <td class="text-nowrap">{{ $remise->created_at->format('d/m/Y H:i') }}</td>
                <td>{{ $remise->naturesAppui()->pluck('libelle')->implode(', ') }} · {{ $remise->annee }}@if ($remise->montant !== null) <span class="text-muted">· {{ Montant::fcfa($remise->montant) }} par OEV</span>@endif</td>
                <td class="text-end">{{ $remise->nombre_oev }}</td>
                <td class="small text-muted">{{ $remise->auteur?->name ?? '—' }}</td>
                <td class="text-end text-nowrap">
                  <a class="btn btn-outline-success btn-sm" href="{{ route('parrainage.liste-parrain.copie', [$filtres['parrain'], $remise, 'xlsx']) }}"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Excel</a>
                  <a class="btn btn-outline-primary btn-sm" href="{{ route('parrainage.liste-parrain.copie', [$filtres['parrain'], $remise, 'pdf']) }}"><i class="bi bi-filetype-pdf" aria-hidden="true"></i> PDF</a>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  @endif

  <section class="panel mt-3">
    <div class="panel-header">
      <div>
        <h2 class="h5 mb-1">{{ $filtres['constat'] ? AppuiPartenaireController::FILTRES_CONSTAT[$filtres['constat']] : 'Appuis enregistrés' }} <span class="badge rounded-pill text-bg-light border ms-1">{{ $appuis->total() }}</span></h2>
        <p class="text-muted mb-0">
          @if (array_filter($filtres))
            Résultats filtrés — <a href="{{ route('parrainage.appuis.index') }}" class="text-decoration-none">retirer les filtres</a>
          @elseif ($constate)
            Les appuis à vérifier apparaissent en premier. Ils sont enregistrés par la DGFE, au téléchargement de la liste d’OEV d’un parrain.
          @else
            Appuis des parrains aux OEV de votre zone. Ils s’enregistrent depuis la fiche d’un parrain, au téléchargement de sa liste d’OEV ; les DP et DR constatent leur remise.
          @endif
        </p>
      </div>
    </div>
      <form class="oev-toolbar" method="GET" action="{{ route('parrainage.appuis.index') }}" role="search">
        @if ($filtres['constat'])<input type="hidden" name="constat" value="{{ $filtres['constat'] }}">@endif
        <div class="oev-recherche">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input class="form-control" type="search" name="q" value="{{ $filtres['q'] }}" placeholder="Code, nom ou prénom de l’OEV" aria-label="Rechercher un OEV">
        </div>
        <label class="visually-hidden" for="filtre-annee">Filtrer par année</label>
        <select id="filtre-annee" class="form-select" name="annee">
          <option value="">Toutes les années</option>
          @foreach ($annees as $annee)
            <option value="{{ $annee }}" @selected($filtres['annee'] === $annee)>{{ $annee }}</option>
          @endforeach
        </select>
        <label class="visually-hidden" for="filtre-nature">Filtrer par nature</label>
        <select id="filtre-nature" class="form-select" name="nature">
          <option value="">Toutes les natures</option>
          @foreach ($natures as $nature)
            <option value="{{ $nature->id }}" @selected($filtres['nature'] === $nature->id)>{{ $nature->libelle }}</option>
          @endforeach
        </select>
        <label class="visually-hidden" for="filtre-parrain">Filtrer par parrain</label>
        <select id="filtre-parrain" class="form-select" name="parrain">
          <option value="">Tous les parrains</option>
          @foreach ($parrains as $id => $nom)
            <option value="{{ $id }}" @selected($filtres['parrain'] === $id)>{{ $nom }}</option>
          @endforeach
        </select>
        <button class="btn btn-outline-primary btn-appliquer" type="submit" data-appliquer><i class="bi bi-search" aria-hidden="true"></i> Rechercher</button>
      </form>
    <div class="table-responsive">
      <table class="table align-middle mb-0 oev-liste">
        <thead>
          <tr>
            <th scope="col">OEV</th>
            <th scope="col">Parrain</th>
            <th scope="col">Nature</th>
            <th scope="col" class="text-end">Montant</th>
            <th scope="col">Remise à l’enfant</th>
            @if ($constate || $corrige)<th scope="col" class="text-end"><span class="visually-hidden">Action</span></th>@endif
          </tr>
        </thead>
        <tbody>
          @forelse ($appuis as $appui)
            <tr>
              <td>@include('parrainage._oev', ['oev' => $appui->oev, 'detail' => $appui->oev->commune ? '· ' . $appui->oev->commune->nom : ''])</td>
              <td>{{ $appui->parrain->nom }}<span class="d-block small text-muted">{{ $appui->annee }}</span></td>
              <td>
                {{ $appui->libelleNature() }}
                @if ($appui->motif_doublon)
                  <span class="badge rounded-pill text-bg-warning" title="{{ $appui->motif_doublon }}">2e appui de même nature</span>
                @endif
                @if ($appui->date_debut || $appui->date_fin)
                  <span class="d-block small text-muted text-nowrap">{{ $appui->date_debut?->format('d/m/Y') ?? '…' }} → {{ $appui->date_fin?->format('d/m/Y') ?? '…' }}</span>
                @endif
              </td>
              <td class="text-end text-nowrap">{{ $appui->montant !== null ? Montant::fcfa($appui->montant) : 'En nature' }}</td>
              <td class="small">
                @if ($appui->constat)
                  <span class="badge rounded-pill text-bg-{{ AppuiPartenaire::COULEURS_CONSTAT[$appui->constat] ?? 'secondary' }}">{{ AppuiPartenaire::CONSTATS[$appui->constat] ?? $appui->constat }}</span>
                  <span class="d-block text-muted">Le {{ $appui->constate_le?->format('d/m/Y') }}{{ $appui->constatePar ? ' · ' . $appui->constatePar->name : '' }}</span>
                  @if ($appui->constat_observation)<span class="d-block">{{ $appui->constat_observation }}</span>@endif
                  {{-- Non reçu : l'enfant redevient proposable pour cette nature ; la DGFE relance le parrain --}}
                  @if ($appui->constat === AppuiPartenaire::NON_RECU)
                    @if ($appui->relance_le)
                      <span class="d-block text-success"><i class="bi bi-telephone-outbound me-1" aria-hidden="true"></i>Parrain relancé le {{ $appui->relance_le->format('d/m/Y') }}{{ $appui->relancePar ? ' · ' . $appui->relancePar->name : '' }}</span>
                    @else
                      <span class="d-block text-danger fw-semibold"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>Parrain à relancer</span>
                    @endif
                    <span class="d-block text-muted fst-italic">L’enfant peut être proposé à un autre parrain.</span>
                  @endif
                @else
                  <span class="badge rounded-pill text-bg-light border text-muted"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>À vérifier</span>
                @endif
              </td>
              @if ($constate || $corrige)
                <td class="text-end">
                  @if ($constate)
                    <button class="btn btn-sm {{ $appui->constat ? 'btn-outline-secondary' : 'btn-primary' }} text-nowrap" type="button" data-bs-toggle="modal" data-bs-target="#modaleConstat"
                            data-action="{{ route('parrainage.appuis.constat', $appui) }}" data-oev="{{ $appui->oev->nomComplet() }}"
                            data-appui="{{ $appui->libelleNature() }} · {{ $appui->parrain->nom }} · {{ $appui->annee }}"
                            data-constat="{{ $appui->constat }}" data-date="{{ $appui->constate_le?->toDateString() ?? $aujourdhui }}" data-observation="{{ $appui->constat_observation }}">
                      <i class="bi {{ $appui->constat ? 'bi-pencil' : 'bi-clipboard2-check' }}" aria-hidden="true"></i> {{ $appui->constat ? 'Modifier le constat' : 'Constater' }}
                    </button>
                  @endif
                  @if ($corrige && $appui->constat === AppuiPartenaire::NON_RECU && ! $appui->relance_le)
                    <form class="d-inline" method="POST" action="{{ route('parrainage.appuis.relance', $appui) }}" data-confirm="Confirmer que {{ $appui->parrain->nom }} a été relancé pour {{ $appui->oev->nomComplet() }} ?">
                      @csrf
                      <button class="btn btn-danger btn-sm text-nowrap" type="submit"><i class="bi bi-telephone-outbound" aria-hidden="true"></i> Parrain relancé</button>
                    </form>
                  @endif
                  @if ($corrige)
                    <button class="btn btn-light btn-sm text-nowrap" type="button" data-bs-toggle="modal" data-bs-target="#modaleCorrection"
                            title="Corriger l’appui enregistré (parrain, nature, montant, période) en cas d’erreur de saisie"
                            data-action="{{ route('parrainage.appuis.update', $appui) }}" data-oev-id="{{ $appui->oev_id }}"
                            data-oev="{{ $appui->oev->reference() }} — {{ $appui->oev->nomComplet() }}" data-parrain="{{ $appui->parrain_id }}"
                            data-annee="{{ $appui->annee }}" data-nature="{{ $appui->nature_appui_id }}"
                            data-montant="{{ $appui->montant === null ? '' : Montant::nombre($appui->montant) }}"
                            data-debut="{{ $appui->date_debut?->toDateString() }}" data-fin="{{ $appui->date_fin?->toDateString() }}"
                            data-observations="{{ $appui->observations }}"><i class="bi bi-pencil-square" aria-hidden="true"></i> Corriger l’appui</button>
                  @endif
                </td>
              @endif
            </tr>
          @empty
            <tr>
              <td colspan="6" class="text-center text-muted py-4">Aucun appui enregistré.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @if ($appuis->total())
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
        <small class="text-muted">Affichage de {{ $appuis->firstItem() }} à {{ $appuis->lastItem() }} sur {{ $appuis->total() }} appui(s)</small>
        {{ $appuis->links('pagination::bootstrap-5') }}
      </div>
    @endif
  </section>
</div>

@if ($constate)
  {{-- Constat de remise d'un appui : fenêtre commune, remplie par le bouton de la ligne (rouverte en cas d'erreur) --}}
  <div class="modal fade" id="modaleConstat" tabindex="-1" aria-labelledby="titreConstat" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="POST" action="{{ old('action_constat', '') }}" data-formulaire-constat>
        @csrf
        <input type="hidden" name="action_constat" value="{{ old('action_constat') }}" data-action-constat>
        <div class="modal-header">
          <div>
            <h2 class="modal-title h5" id="titreConstat" data-titre>Constat de remise</h2>
            <p class="small text-muted mb-0" data-appui></p>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <span class="form-label d-block fw-semibold">L’enfant a-t-il reçu l’appui ? <span class="text-danger">*</span></span>
          <fieldset class="btn-group flex-wrap mb-3" aria-label="Remise de l’appui">
            @foreach (AppuiPartenaire::CONSTATS as $code => $libelle)
              <input type="radio" class="btn-check" name="constat" id="constat-{{ $code }}" value="{{ $code }}" autocomplete="off" required @checked(old('constat') === $code)>
              <label class="btn btn-outline-{{ AppuiPartenaire::COULEURS_CONSTAT[$code] }}" for="constat-{{ $code }}">{{ $libelle }}</label>
            @endforeach
          </fieldset>
          <div class="row g-3">
            <div class="col-sm-5">
              <label class="form-label" for="constate_le">Constaté le <span class="text-danger">*</span></label>
              <input class="form-control" id="constate_le" name="constate_le" type="date" max="{{ $aujourdhui }}" value="{{ old('constate_le', $aujourdhui) }}" required>
            </div>
            <div class="col-12">
              <label class="form-label" for="constat_observation">Observation <span class="text-muted small" data-observation-aide>(obligatoire si l’appui n’a pas été reçu en entier)</span></label>
              <textarea class="form-control" id="constat_observation" name="constat_observation" rows="3" maxlength="2000" placeholder="Ex : kit scolaire remis le jour de la rentrée ; frais payés à l’école…">{{ old('constat_observation') }}</textarea>
            </div>
          </div>
          @if ($errors->any())
            <div class="alert alert-danger small mt-3 mb-0">{{ implode(' ', $errors->all()) }}</div>
          @endif
        </div>
        <div class="modal-footer">
          <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Annuler</button>
          <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i> Enregistrer le constat</button>
        </div>
      </form>
    </div>
  </div>
@endif

@if ($corrige)
  {{-- Correction d'un appui (DGFE) : fenêtre commune, remplie par le bouton de la ligne ; rouverte en cas d'erreur ou
       de doublon à confirmer (un seul appui de même nature par an, sauf confirmation avec motif) --}}
  @php
    $actionCorrection = old('action_correction');
    $doublons = $actionCorrection ? session('doublons', []) : [];
    $erreursCorrection = $actionCorrection ? $errors : new \Illuminate\Support\ViewErrorBag;
  @endphp
  <div class="modal fade" id="modaleCorrection" tabindex="-1" aria-labelledby="titreCorrection" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <form class="modal-content" method="POST" action="{{ $actionCorrection ?? '' }}" data-formulaire-correction>
        @csrf
        @method('PUT')
        <input type="hidden" name="action_correction" value="{{ $actionCorrection }}" data-champ="action">
        <input type="hidden" name="oev_id" value="{{ old('oev_id') }}" data-champ="oev_id">
        <div class="modal-header">
          <div>
            <h2 class="modal-title h5" id="titreCorrection"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Corriger l’appui</h2>
            <p class="small text-muted mb-0" data-champ="oev">{{ old('oev_libelle') }}</p>
            <input type="hidden" name="oev_libelle" value="{{ old('oev_libelle') }}" data-champ="oev_libelle">
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          @if ($doublons)
            <div class="alert alert-warning" role="alert">
              <p class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> Cet OEV a déjà un appui de même nature pour cette année :</p>
              <ul class="mb-2">@foreach ($doublons as $doublon)<li>{{ $doublon }}</li>@endforeach</ul>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" id="corr-confirmer" name="confirmer_doublon" value="1" @checked(old('confirmer_doublon')) required>
                <label class="form-check-label" for="corr-confirmer">Je confirme l’enregistrement de ce deuxième appui</label>
              </div>
              <label class="form-label fw-semibold mt-2" for="corr-motif">Motif <span class="text-danger">*</span></label>
              <textarea class="form-control" id="corr-motif" name="motif_doublon" rows="2" maxlength="2000" required>{{ old('motif_doublon') }}</textarea>
            </div>
          @endif
          <div class="row g-3">
            <div class="col-sm-6">
              <label class="form-label" for="corr-parrain">Parrain <span class="text-danger">*</span></label>
              <select class="form-select" id="corr-parrain" name="parrain_id" required data-champ="parrain">
                <option value="">Choisir…</option>
                @foreach ($parrainsCorrection as $parrain)
                  <option value="{{ $parrain->id }}" @selected((string) old('parrain_id') === (string) $parrain->id)>{{ $parrain->nom }}@unless ($parrain->actif) (inactif)@endunless</option>
                @endforeach
              </select>
            </div>
            <div class="col-sm-6">
              <label class="form-label" for="corr-annee">Année scolaire <span class="text-danger">*</span></label>
              <input class="form-control" id="corr-annee" name="annee" type="text" maxlength="9" pattern="\d{4}-\d{4}" value="{{ old('annee') }}" placeholder="2026-2027" required data-champ="annee">
            </div>
            <div class="col-sm-6">
              <label class="form-label" for="corr-nature">Nature de l’appui <span class="text-danger">*</span></label>
              <select class="form-select" id="corr-nature" name="nature_appui_id" required data-champ="nature">
                <option value="">Choisir…</option>
                @foreach ($natures as $nature)
                  <option value="{{ $nature->id }}" @selected((string) old('nature_appui_id') === (string) $nature->id)>{{ $nature->libelle }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-sm-6">
              <label class="form-label" for="corr-montant">Montant (FCFA)</label>
              <input class="form-control" id="corr-montant" name="montant" type="text" inputmode="numeric" value="{{ old('montant') }}" placeholder="Vide pour un appui en nature" data-champ="montant">
            </div>
            <div class="col-sm-6">
              <label class="form-label" for="corr-debut">Date de début</label>
              <input class="form-control" id="corr-debut" name="date_debut" type="date" value="{{ old('date_debut') }}" data-champ="debut">
            </div>
            <div class="col-sm-6">
              <label class="form-label" for="corr-fin">Date de fin</label>
              <input class="form-control" id="corr-fin" name="date_fin" type="date" value="{{ old('date_fin') }}" data-champ="fin">
            </div>
            <div class="col-12">
              <label class="form-label" for="corr-observations">Observations</label>
              <textarea class="form-control" id="corr-observations" name="observations" rows="2" maxlength="2000" data-champ="observations">{{ old('observations') }}</textarea>
            </div>
          </div>
          @if ($erreursCorrection->any())
            <div class="alert alert-danger small mt-3 mb-0">{{ implode(' ', $erreursCorrection->all()) }}</div>
          @endif
          <p class="small text-muted mt-3 mb-0">L’OEV appuyé ne change pas ; un appui ne se supprime pas (signalez une erreur dans les observations).</p>
        </div>
        <div class="modal-footer">
          <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Annuler</button>
          <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i> Enregistrer</button>
        </div>
      </form>
    </div>
  </div>
@endif
@endsection

@if ($corrige)
@push('scripts')
<script nonce="{{ $cspNonce }}">
  document.addEventListener('DOMContentLoaded', function () {
    var modale = document.getElementById('modaleCorrection');
    if (!modale) { return; }
    var formulaire = modale.querySelector('[data-formulaire-correction]');
    var champ = function (nom) { return formulaire.querySelector('[data-champ="' + nom + '"]'); };
    // Fenêtre ouverte depuis une ligne : champs remplis avec l'appui de la ligne
    modale.addEventListener('show.bs.modal', function (e) {
      var b = e.relatedTarget;
      if (!b) { return; }
      formulaire.action = b.dataset.action;
      champ('action').value = b.dataset.action;
      champ('oev_id').value = b.dataset.oevId;
      champ('oev').textContent = b.dataset.oev;
      champ('oev_libelle').value = b.dataset.oev;
      champ('parrain').value = b.dataset.parrain;
      champ('annee').value = b.dataset.annee;
      champ('nature').value = b.dataset.nature;
      champ('montant').value = b.dataset.montant || '';
      champ('debut').value = b.dataset.debut || '';
      champ('fin').value = b.dataset.fin || '';
      champ('observations').value = b.dataset.observations || '';
      // Avertissement de doublon d'une correction précédente : sans objet pour cette ligne
      var alerte = modale.querySelector('.alert-warning');
      if (alerte && b.dataset.action !== '{{ $actionCorrection ?? '' }}') { alerte.remove(); }
    });
    // Erreur de saisie ou doublon à confirmer : la fenêtre se rouvre avec la saisie
    if (formulaire.getAttribute('action') && window.bootstrap) { bootstrap.Modal.getOrCreateInstance(modale).show(); }
  });
</script>
@endpush
@endif

@if ($constate)
@push('scripts')
<script nonce="{{ $cspNonce }}">
  document.addEventListener('DOMContentLoaded', function () {
    var modale = document.getElementById('modaleConstat');
    if (!modale) { return; }
    var formulaire = modale.querySelector('[data-formulaire-constat]');
    var observation = formulaire.querySelector('[name="constat_observation"]');
    // Observation exigée si l'appui n'a pas été reçu en entier
    var majObservation = function () {
      var choix = formulaire.querySelector('[name="constat"]:checked');
      observation.required = !!choix && choix.value !== '{{ AppuiPartenaire::RECU }}';
    };
    formulaire.querySelectorAll('[name="constat"]').forEach(function (r) { r.addEventListener('change', majObservation); });
    modale.addEventListener('show.bs.modal', function (e) {
      var bouton = e.relatedTarget;
      if (!bouton) { return; }
      formulaire.action = bouton.dataset.action;
      formulaire.querySelector('[data-action-constat]').value = bouton.dataset.action;
      modale.querySelector('[data-titre]').textContent = 'Constat de remise : ' + bouton.dataset.oev;
      modale.querySelector('[data-appui]').textContent = bouton.dataset.appui;
      formulaire.querySelectorAll('[name="constat"]').forEach(function (r) { r.checked = r.value === bouton.dataset.constat; });
      formulaire.querySelector('[name="constate_le"]').value = bouton.dataset.date;
      observation.value = bouton.dataset.observation || '';
      majObservation();
    });
    // Erreur de saisie : la fenêtre se rouvre avec le message
    if (formulaire.getAttribute('action') && window.bootstrap) { bootstrap.Modal.getOrCreateInstance(modale).show(); }
  });
</script>
@endpush
@endif
