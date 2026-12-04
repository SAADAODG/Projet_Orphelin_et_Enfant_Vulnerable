@extends('layouts.public')

@section('title', $page['titre'].' | OEV')

@section('content')
<div class="bg-light py-4 border-bottom">
  <div class="container px-3 px-lg-4">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-1">
        <li class="breadcrumb-item"><a href="{{ route('public.home') }}" class="text-decoration-none">Accueil</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ $page['titre'] }}</li>
      </ol>
    </nav>
    <h1 class="h3 fw-bold text-dark mb-1">{{ $page['titre'] }}</h1>
    <p class="text-muted mb-0">{{ $page['resume'] }}</p>
  </div>
</div>

<section class="public-section">
  <div class="container px-3 px-lg-4">
    <div class="row justify-content-center">
      <div class="col-12 col-lg-9">
        {{-- {!! !!} : HTML produit par PageLegaleController à partir des fichiers de docs/,
             HTML brut retiré à la conversion (html_input = strip). --}}
        <article class="contenu-legal card border-0 shadow-sm rounded-4 p-4 p-md-5">
          {!! $contenu !!}
        </article>

        <nav class="d-flex flex-wrap gap-3 justify-content-center mt-4 small" aria-label="Autres informations légales">
          @foreach (\App\Http\Controllers\PageLegaleController::PAGES_LEGALES as $route)
            @unless (request()->routeIs($route))
              <a href="{{ route($route) }}" class="text-decoration-none"><i class="bi bi-file-earmark-text me-1"></i>{{ \App\Http\Controllers\PageLegaleController::PAGES[$route]['titre'] }}</a>
            @endunless
          @endforeach
        </nav>
      </div>
    </div>
  </div>
</section>
@endsection
