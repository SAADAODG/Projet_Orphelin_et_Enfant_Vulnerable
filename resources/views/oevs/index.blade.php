@extends('layouts.app')

@section('title', 'Constituer dossier enfant | OEV')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
@endpush

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-file-earmark-medical" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Dossiers enfants · Niveau provincial (DP)</p>
        <h1 class="h3 mb-1">Constituer dossier enfant</h1>
        <p class="text-muted mb-0">Le DP constitue le dossier de l’enfant puis le soumet au DR pour vérification de la conformité.</p>
      </div>
    </div>
  </div>

  <div class="mt-3">@include('oevs._onglets')</div>

  {{-- Brouillons du formulaire (saisie enregistrée en cours de route, pas encore un dossier) --}}
  @if ($brouillons->isNotEmpty())
    <section class="panel mt-3" aria-labelledby="titre-brouillons">
      <div class="panel-header">
        <div>
          <h2 class="h5 mb-1 section-title" id="titre-brouillons"><i class="bi bi-pencil-square" aria-hidden="true"></i><span>Brouillons à terminer</span>
            <span class="badge rounded-pill text-bg-light border ms-1">{{ $brouillons->count() }}</span></h2>
          <p class="text-muted mb-0">Saisies enregistrées à chaque étape (« Suivant ») : reprenez-les pour terminer et enregistrer le dossier.</p>
        </div>
      </div>
      <ul class="list-group list-group-flush">
        @foreach ($brouillons as $brouillon)
          <li class="list-group-item d-flex flex-wrap align-items-center gap-2 px-0">
            <span class="me-auto">
              <strong>{{ $brouillon->libelle ?: 'Enfant sans nom' }}</strong>
              <span class="d-block small text-muted">Reprise à l’étape {{ $brouillon->etape }} · enregistré {{ $brouillon->updated_at->diffForHumans() }}</span>
            </span>
            <a class="btn btn-primary btn-sm" href="{{ route('oevs.create', ['brouillon' => $brouillon->id]) }}"><i class="bi bi-arrow-right-circle" aria-hidden="true"></i> Reprendre</a>
            <form method="POST" action="{{ route('oevs.brouillons.destroy', $brouillon) }}" data-confirm="Supprimer ce brouillon ? La saisie sera perdue." data-confirm-danger>
              @csrf
              @method('DELETE')
              <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Supprimer le brouillon {{ $brouillon->libelle }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
            </form>
          </li>
        @endforeach
      </ul>
    </section>
  @endif


  @include('oevs._liste', [
    'route' => 'oevs.index',
    'carteTous' => $vue === 'integres' ? null : 'Total',
    'messageVide' => 'Aucun dossier dans cette catégorie',
    'lienVide' => auth()->user()->can('constituer dossiers') && ! $filtres['etat'] && $vue !== 'integres'
      ? ['url' => route('oevs.create'), 'label' => 'Constituer un premier dossier', 'icone' => 'bi-plus-lg']
      : null,
  ])
</div>
@endsection
