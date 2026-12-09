@extends('layouts.app')
@use('App\Support\Montant')

@section('title', $parrain->nom . ' | ' . $siteSetting->structure_nom)

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
@endpush

@php
  $info = fn (string $label, $valeur) => '<div class="oev-info"><span class="oev-info-label">' . e($label) . '</span><span class="oev-info-valeur' . (($valeur === null || $valeur === '') ? ' is-vide' : '') . '">' . e(($valeur === null || $valeur === '') ? 'Non renseigné' : $valeur) . '</span></div>';
  $gere = auth()->user()->can('gérer parrains');
  // Liste d'OEV d'un parrain : préparée par la DGFE seule (les DP et DR suivent la remise des appuis)
  $prepareListes = $gere && auth()->user()->can(\App\Support\Permissions::ENREGISTRER_APPUIS);
  // Accord signé : engagement (particulier), protocole d'entente ou convention de partenariat (organisation) ; aucun pour l'État
  $accord = $parrain->accord();
  $avecAccords = $parrain->aDesAccords();
@endphp

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-person-vcard" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Parrainage · Parrains</p>
        <h1 class="h3 mb-1">{{ $parrain->nom }}</h1>
        <p class="text-muted mb-0">
          {{ $parrain->libelleType() }} ·
          <span class="badge rounded-pill text-bg-{{ $parrain->actif ? 'success' : 'secondary' }}">{{ $parrain->actif ? 'Actif' : 'Inactif' }}</span>
        </p>
      </div>
    </div>
    <div class="heading-actions">
      @include('partials.retour', ['defaut' => route('parrainage.parrains.index'), 'libelle' => 'Répertoire'])
      <a class="btn btn-outline-secondary btn-sm" href="{{ route('parrainage.appuis.index', ['parrain' => $parrain->id]) }}"><i class="bi bi-gift" aria-hidden="true"></i> Ses appuis</a>
      @if ($prepareListes)
        <a class="btn btn-outline-primary btn-sm" href="{{ route('parrainage.liste-parrain', ['parrain_id' => $parrain->id]) }}"><i class="bi bi-person-heart" aria-hidden="true"></i> Liste d’OEV pour ce parrain</a>
      @endif
      @if ($gere)
        <a class="btn btn-outline-primary btn-sm" href="{{ route('parrainage.parrains.edit', $parrain) }}"><i class="bi bi-pencil" aria-hidden="true"></i> Modifier</a>
        @if ($parrain->estSupprimable())
          <form method="POST" action="{{ route('parrainage.parrains.destroy', $parrain) }}" data-confirm="Supprimer le parrain « {{ $parrain->nom }} » ?" data-confirm-danger>
            @csrf
            @method('DELETE')
            <button class="btn btn-outline-danger btn-sm" type="submit"><i class="bi bi-trash" aria-hidden="true"></i> Supprimer</button>
          </form>
        @endif
      @endif
    </div>
  </div>

  {{-- Marche à suivre avec un parrain, étape par étape (ce qui est fait est coché) --}}
  @php
    $nbEngagements = $parrain->engagements->count();
    $nbAppuis = (int) $parAnnee->sum('appuis');
    $etapesParrain = array_values(array_filter([
        ['fait' => true, 'titre' => 'Fiche du parrain', 'texte' => 'Nom, type et contact enregistrés.', 'lien' => $gere ? [route('parrainage.parrains.edit', $parrain), 'Modifier'] : null],
        $avecAccords ? ['fait' => $nbEngagements > 0, 'titre' => $accord['titre'], 'texte' => $nbEngagements ? "{$nbEngagements} document(s) signé(s) chargé(s)." : 'Charger ' . $accord['article'] . ' signé avec le parrain (date de signature, durée).',
            'lien' => $gere ? ['#formEngagement', $nbEngagements ? 'Ajouter ' . $accord['un'] : 'Charger le document'] : null] : null,
        ['fait' => $nbAppuis > 0, 'titre' => 'Liste d’OEV à lui proposer', 'texte' => $nbAppuis
                ? "{$nbAppuis} appui(s) enregistré(s) à partir des listes remises."
                : 'À chaque appui : nature, nombre d’OEV et critères ; la liste téléchargée est enregistrée comme appuis du parrain.',
            'lien' => $prepareListes ? [route('parrainage.liste-parrain', ['parrain_id' => $parrain->id]), 'Préparer la liste'] : null],
    ]));
  @endphp
  <section class="panel mt-3" aria-labelledby="titre-etapes-parrain">
    <h2 class="h6 mb-3" id="titre-etapes-parrain"><i class="bi bi-signpost-split me-1" aria-hidden="true"></i> Marche à suivre</h2>
    <ol class="row g-3 list-unstyled mb-0">
      @foreach ($etapesParrain as $i => $etape)
        <li class="col-sm-6 col-xl-4">
          <div class="h-100 d-flex gap-2">
            <span class="badge rounded-pill {{ $etape['fait'] ? 'text-bg-success' : 'text-bg-light border' }} align-self-start" aria-hidden="true">
              @if ($etape['fait'])<i class="bi bi-check-lg"></i>@else{{ $i + 1 }}@endif
            </span>
            <div>
              <strong class="d-block">{{ $etape['titre'] }} @if ($etape['fait'])<span class="visually-hidden">(fait)</span>@endif</strong>
              <span class="small text-muted d-block">{{ $etape['texte'] }}</span>
              @if ($etape['lien'])
                @if (str_starts_with($etape['lien'][0], '#'))
                  {{-- Engagement, protocole ou convention : ouvre la fenêtre de chargement --}}
                  <button class="btn btn-link btn-sm p-0 align-baseline" type="button" data-bs-toggle="modal" data-bs-target="#modaleProtocole">{{ $etape['lien'][1] }}</button>
                @else
                  <a class="small" href="{{ $etape['lien'][0] }}">{{ $etape['lien'][1] }}</a>
                @endif
              @endif
            </div>
          </div>
        </li>
      @endforeach
    </ol>
  </section>

  <div class="row g-3 mt-1">
    <div class="col-12 col-xl-6">
      <section class="oev-carte">
        <h2 class="oev-carte-titre"><i class="bi bi-telephone" aria-hidden="true"></i> Contact et zone</h2>
        <div class="oev-infos">
          {!! $info('Personne de contact', $parrain->contact_nom) !!}
          {!! $info('Téléphone', $parrain->telephone) !!}
          {!! $info('E-mail', $parrain->email) !!}
          {!! $info('Adresse', $parrain->adresse) !!}
        </div>
      </section>
    </div>

    <div class="col-12 col-xl-6">
      <section class="oev-carte">
        <h2 class="oev-carte-titre"><i class="bi bi-graph-up" aria-hidden="true"></i> Appuis</h2>
        <p class="mb-3"><span class="fs-3 fw-bold">{{ $oevAppuyes }}</span> OEV appuyé(s) @unless (auth()->user()->niveau() === \App\Models\User::NIVEAU_CENTRAL) <span class="text-muted small">dans votre zone</span> @endunless</p>
        @if ($parAnnee->isEmpty())
          <p class="text-muted mb-0">Aucun appui enregistré.</p>
        @else
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead><tr><th scope="col">Année</th><th scope="col" class="text-end">OEV</th><th scope="col" class="text-end">Appuis</th><th scope="col" class="text-end">Montant</th></tr></thead>
              <tbody>
                @foreach ($parAnnee as $ligne)
                  <tr>
                    <td>{{ $ligne->annee }}</td>
                    <td class="text-end">{{ $ligne->oev }}</td>
                    <td class="text-end">{{ $ligne->appuis }}</td>
                    <td class="text-end text-nowrap">{{ Montant::fcfa($ligne->montant) }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </section>
    </div>

    @if ($parrain->estEtat())
      <div class="col-12">
        <p class="text-muted small mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>L’État remet ses appuis ponctuels (ex. kits scolaires) comme un parrain, sans protocole ni convention.</p>
      </div>
    @endif
    @if ($avecAccords)
    <div class="col-12">
      <section class="oev-carte">
        {{-- Accords signés : le document, sa date et sa durée. Le nombre d'OEV et les critères se choisissent
             à chaque appui, dans « Liste d'OEV pour ce parrain ». --}}
        <h2 class="oev-carte-titre"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> {{ $accord['pluriel'] }}</h2>
        @if ($parrain->engagements->isEmpty())
          <p class="text-muted">Aucun document signé chargé.</p>
        @else
          <div class="table-responsive">
            <table class="table align-middle">
              <thead>
                <tr>
                  <th scope="col">Signé le</th>
                  <th scope="col">Durée</th>
                  <th scope="col">Échéance</th>
                  <th scope="col">Document</th>
                  @if ($gere)<th scope="col" class="text-end">Action</th>@endif
                </tr>
              </thead>
              <tbody>
                @foreach ($parrain->engagements as $engagement)
                  @php($echeance = $engagement->duree_mois ? $engagement->date_engagement->copy()->addMonths($engagement->duree_mois) : null)
                  <tr>
                    <td>{{ $engagement->date_engagement->format('d/m/Y') }}</td>
                    <td>{{ $engagement->duree_mois ? $engagement->duree_mois . ' mois' : '—' }}</td>
                    <td>
                      @if ($echeance)
                        {{ $echeance->format('d/m/Y') }}
                        @if ($echeance->isPast())<span class="badge rounded-pill text-bg-secondary ms-1">Échu</span>@else<span class="badge rounded-pill text-bg-success ms-1">En cours</span>@endif
                      @else
                        —
                      @endif
                    </td>
                    <td>
                      @if ($engagement->convention_chemin)
                        <a href="{{ route('parrainage.parrains.engagements.convention', [$parrain, $engagement]) }}" target="_blank" rel="noopener"><i class="bi bi-paperclip" aria-hidden="true"></i> {{ $engagement->convention_nom }}</a>
                      @else
                        <span class="text-warning-emphasis small"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Document à charger</span>
                      @endif
                    </td>
                    @if ($gere)
                      <td class="text-end">
                        <form method="POST" action="{{ route('parrainage.parrains.engagements.destroy', [$parrain, $engagement]) }}" data-confirm="Supprimer ce document signé ({{ $accord['court'] }}) ?" data-confirm-danger>
                          @csrf
                          @method('DELETE')
                          <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Supprimer le document signé"><i class="bi bi-trash" aria-hidden="true"></i></button>
                        </form>
                      </td>
                    @endif
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif

        @if ($gere)
          <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#modaleProtocole">
            <i class="bi bi-plus-lg" aria-hidden="true"></i> Charger {{ $accord['un'] }}
          </button>
        @endif
      </section>
    </div>
    @endif

  </div>
</div>

@if ($gere && $avecAccords)
  {{-- Chargement de l'accord signé : fenêtre ouverte par le bouton ou par la marche à suivre (rouverte en cas d'erreur) --}}
  @php($erreurs = $errors->getBag('engagement'))
  <div class="modal fade" id="modaleProtocole" tabindex="-1" aria-labelledby="modaleProtocoleTitre" aria-hidden="true" @if ($erreurs->any()) data-ouvrir @endif>
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <form class="modal-content" id="formEngagement" method="POST" action="{{ route('parrainage.parrains.engagements.store', $parrain) }}" enctype="multipart/form-data">
        @csrf
        <div class="modal-header">
          <h2 class="modal-title h5" id="modaleProtocoleTitre"><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i> {{ $accord['titre'] }} avec {{ $parrain->nom }}</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
            <div class="row g-3">
              <div class="col-sm-6 col-lg-3">
                <label class="form-label" for="date_engagement">Date de signature <span class="text-danger">*</span></label>
                <input class="form-control @if ($erreurs->has('date_engagement')) is-invalid @endif" id="date_engagement" name="date_engagement" type="date" value="{{ old('date_engagement') }}" required>
                @if ($erreurs->has('date_engagement'))<div class="invalid-feedback">{{ $erreurs->first('date_engagement') }}</div>@endif
              </div>
              <div class="col-sm-6 col-lg-3">
                <label class="form-label" for="duree_mois">Durée (mois)</label>
                <input class="form-control @if ($erreurs->has('duree_mois')) is-invalid @endif" id="duree_mois" name="duree_mois" type="number" min="1" max="600" value="{{ old('duree_mois') }}">
                @if ($erreurs->has('duree_mois'))<div class="invalid-feedback">{{ $erreurs->first('duree_mois') }}</div>@endif
              </div>
              <div class="col-lg-6">
                <label class="form-label" for="convention">Document signé ({{ $accord['court'] }}) <span class="text-danger">*</span> <span class="text-muted small">(PDF, Word ou image, 5 Mo max)</span></label>
                <input class="form-control @if ($erreurs->has('convention')) is-invalid @endif" id="convention" name="convention" type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required>
                @if ($erreurs->has('convention'))<div class="invalid-feedback">{{ $erreurs->first('convention') }}</div>@endif
              </div>
            </div>
            <p class="small text-muted mt-2 mb-0">Le nombre d’OEV, la nature d’appui et les critères se choisissent à chaque appui, dans « Liste d’OEV pour ce parrain ».</p>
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

@push('scripts')
<script nonce="{{ $cspNonce }}">
  // Fenêtre de l'accord signé rouverte après une erreur de saisie
  document.addEventListener('DOMContentLoaded', function () {
    var modale = document.querySelector('#modaleProtocole[data-ouvrir]');
    if (modale) { bootstrap.Modal.getOrCreateInstance(modale).show(); }
  });
</script>
@endpush
