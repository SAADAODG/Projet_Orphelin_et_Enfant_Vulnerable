@extends('layouts.app')
@use('App\Models\SessionParrainage')
@use('App\Support\Montant')

@section('title', 'Sessions de parrainage | ' . $siteSetting->structure_nom)

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
@endpush

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4 session-lisible">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-calendar2-range" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Parrainage</p>
        <h1 class="h3 mb-1">Sessions de parrainage</h1>
      </div>
    </div>
    @can('gérer sessions parrainage')
      <div class="heading-actions">
        <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#nouvelleSessionModal"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nouvelle session</button>
      </div>
    @endcan
  </div>

  <section class="panel mt-3">
    <div class="panel-header">
      <div>
        <h2 class="h5 mb-0">Liste des sessions <span class="badge rounded-pill text-bg-light border ms-1">{{ $sessions->total() }}</span></h2>
      </div>
      <form class="d-flex flex-wrap gap-2" method="GET" action="{{ route('parrainage.sessions.index') }}">
        <label class="visually-hidden" for="filtre-annee">Filtrer par année</label>
        <select id="filtre-annee" class="form-select form-select-sm w-auto" name="annee">
          <option value="">Toutes les années</option>
          @foreach ($annees as $annee)
            <option value="{{ $annee }}" @selected($filtres['annee'] === $annee)>{{ $annee }}</option>
          @endforeach
        </select>
        <label class="visually-hidden" for="filtre-type-appui">Filtrer par type d’appui</label>
        <select id="filtre-type-appui" class="form-select form-select-sm w-auto" name="type_appui">
          <option value="">Tous les types</option>
          @foreach (SessionParrainage::TYPES_APPUI as $cle => $libelle)
            <option value="{{ $cle }}" @selected($filtres['type_appui'] === $cle)>{{ $libelle }}</option>
          @endforeach
        </select>
        <label class="visually-hidden" for="filtre-etat">Filtrer par état</label>
        <select id="filtre-etat" class="form-select form-select-sm w-auto" name="etat">
          <option value="">Tous les états</option>
          @foreach (SessionParrainage::ETATS as $cle => $libelle)
            <option value="{{ $cle }}" @selected($filtres['etat'] === $cle)>{{ $libelle }}</option>
          @endforeach
        </select>
        <button class="btn btn-outline-primary btn-sm btn-appliquer" type="submit" data-appliquer><i class="bi bi-funnel" aria-hidden="true"></i> Appliquer les filtres</button>
        @if (array_filter($filtres))
          <a class="btn btn-outline-secondary btn-sm" href="{{ route('parrainage.sessions.index') }}"><i class="bi bi-x-lg" aria-hidden="true"></i> Effacer</a>
        @endif
      </form>
    </div>
    <div class="table-responsive">
      <table class="table align-middle mb-0 oev-liste">
        <thead>
          <tr>
            <th scope="col">Session</th>
            <th scope="col">Description</th>
            <th scope="col" class="text-end">Enveloppe</th>
            <th scope="col" class="text-end">OEV retenus</th>
            <th scope="col">État</th>
            <th scope="col"><span class="visually-hidden">Ouvrir</span></th>
          </tr>
        </thead>
        <tbody>
          {{-- Toute la ligne ouvre la session ; la suppression se fait depuis sa fiche --}}
          @forelse ($sessions as $session)
            <tr data-href="{{ route('parrainage.sessions.show', $session) }}">
              <td class="text-nowrap"><span class="oev-code">{{ $session->annee }}</span> <span class="fw-semibold ms-1">n°{{ $session->numero }}</span></td>
              <td class="oev-nom">{{ $session->description }}<span class="d-block small text-muted fw-normal">{{ $session->libelleTypeAppui() }}</span></td>
              <td class="text-end text-nowrap">{{ $session->aUneEnveloppe() ? Montant::fcfa($session->enveloppe) : "—" }}</td>
              <td class="text-end">{{ Montant::nombre($session->nb_retenus) }}</td>
              <td><span class="badge rounded-pill text-bg-{{ $session->couleurEtat() }}">{{ $session->libelleEtat() }}</span></td>
              <td class="text-end"><a class="oev-ouvrir" href="{{ route('parrainage.sessions.show', $session) }}" aria-label="Ouvrir la session {{ $session->reference() }}"><i class="bi bi-chevron-right" aria-hidden="true"></i></a></td>
            </tr>
          @empty
            <tr>
              <td colspan="6" class="text-center text-muted py-4">Aucune session de parrainage.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @if ($sessions->hasPages())
      <div class="d-flex justify-content-center mt-3">
        {{ $sessions->links('pagination::bootstrap-5') }}
      </div>
    @endif
  </section>
</div>

@if ($formulaire)
  @include('parrainage._modale-creation', [
    'id' => 'nouvelleSessionModal',
    'titre' => 'Nouvelle session',
    'icone' => 'bi-calendar2-plus',
    'action' => route('parrainage.sessions.store'),
    'vue' => 'parrainage.sessions._form',
    'donnees' => $formulaire,
    'bouton' => 'Ouvrir la session',
    'taille' => 'modal-xl',
    'ouvrir' => old('_modale') === 'nouvelleSessionModal' || request()->boolean('nouveau'),
  ])
@endif
@endsection

@push('scripts')
<script nonce="{{ $cspNonce }}">
  // Toute la ligne ouvre la session (les boutons gardent leur action)
  document.querySelectorAll('.oev-liste tr[data-href]').forEach(function (ligne) {
    ligne.addEventListener('click', function (e) {
      if (e.target.closest('a, button, form')) { return; }
      if (e.ctrlKey || e.metaKey) { window.open(ligne.dataset.href, '_blank'); } else { window.location = ligne.dataset.href; }
    });
  });
</script>
@endpush
