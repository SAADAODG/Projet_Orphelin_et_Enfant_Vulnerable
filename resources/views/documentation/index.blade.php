@extends('layouts.app')

@section('title', 'Documentation | OEV')

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-book" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Documentation</p>
        <h1 class="h3 mb-1">Guides et documents de référence</h1>
        <p class="text-muted mb-0">Guides pas à pas par profil, règles d'utilisation et protection des données des enfants.</p>
      </div>
    </div>
  </div>

  <h2 class="h6 text-uppercase text-muted mb-2">Guides utilisateur</h2>
  <section class="row g-3 mb-4">
    @foreach ($documents as $cle => $document)
      @continue($document['groupe'] !== 'guides')
      @php($estMonGuide = in_array($cle, $pourMoi, true))
      <div class="col-12 col-md-6 col-xl-4">
        <a class="panel h-100 d-block text-decoration-none text-reset {{ $estMonGuide ? 'border border-primary border-2' : '' }}" href="{{ route('documentation.show', $cle) }}">
          @if ($estMonGuide)<span class="badge text-bg-primary mb-2">Votre guide</span>@endif
          <h3 class="h6 mb-2"><i class="bi {{ $document['icone'] }} me-2" aria-hidden="true"></i>{{ $document['titre'] }}</h3>
          <p class="text-muted small mb-0">{{ $document['resume'] }}</p>
        </a>
      </div>
    @endforeach
  </section>

  <h2 class="h6 text-uppercase text-muted mb-2">Documents de référence</h2>
  <section class="row g-3">
    @foreach ($documents as $cle => $document)
      @continue($document['groupe'] !== 'reference')
      <div class="col-12 col-md-6">
        <a class="panel h-100 d-block text-decoration-none text-reset" href="{{ route('documentation.show', $cle) }}">
          <h3 class="h6 mb-2"><i class="bi {{ $document['icone'] }} me-2" aria-hidden="true"></i>{{ $document['titre'] }}</h3>
          <p class="text-muted small mb-0">{{ $document['resume'] }}</p>
        </a>
      </div>
    @endforeach

    <div class="col-12">
      <div class="panel">
        <h3 class="h6 mb-2">Pages publiques</h3>
        <p class="text-muted small mb-2">Textes présentés au public sur le portail, à connaître pour répondre aux familles.</p>
        <ul class="mb-0 small">
          @foreach (\App\Http\Controllers\PageLegaleController::PAGES as $route => $page)
            <li><a href="{{ route($route) }}">{{ $page['titre'] }}</a></li>
          @endforeach
        </ul>
      </div>
    </div>
  </section>
</div>
@endsection
