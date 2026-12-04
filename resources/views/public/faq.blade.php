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
        {{-- Contenu : docs/public/faq.md, converti par App\Support\DocumentMarkdown (HTML brut retiré). --}}
        @foreach ($sections as $s => $section)
          @if ($section['html'] !== '')
            <div class="contenu-legal mb-3">{!! $section['html'] !!}</div>
          @endif

          @if ($section['questions'] !== [])
            <div class="accordion mb-5" id="faq-{{ $s }}">
              @foreach ($section['questions'] as $q => $question)
                <div class="accordion-item border-0 mb-3 shadow-sm rounded-3 overflow-hidden">
                  <h3 class="accordion-header">
                    <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse"
                      data-bs-target="#faq-{{ $s }}-{{ $q }}" aria-expanded="false" aria-controls="faq-{{ $s }}-{{ $q }}">
                      {{ $question['question'] }}
                    </button>
                  </h3>
                  <div id="faq-{{ $s }}-{{ $q }}" class="accordion-collapse collapse" data-bs-parent="#faq-{{ $s }}">
                    <div class="accordion-body contenu-legal">{!! $question['reponse'] !!}</div>
                  </div>
                </div>
              @endforeach
            </div>
          @endif
        @endforeach

        <div class="card border-0 bg-light rounded-4 p-4 text-center">
          <p class="mb-2 fw-bold">Vous n'avez pas trouvé de réponse ?</p>
          <p class="text-muted small mb-3">Adressez-vous au service social de votre province ou à la Direction Générale de la Famille et de l'Enfant.</p>
          <div class="d-flex flex-wrap gap-2 justify-content-center">
            <a href="{{ route('public.plainte') }}" class="btn btn-outline-primary btn-sm px-3">Déposer une plainte</a>
            <a href="{{ route('public.about') }}" class="btn btn-outline-secondary btn-sm px-3">À propos du programme</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
@endsection
