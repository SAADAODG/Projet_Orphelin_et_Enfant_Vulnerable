@extends('layouts.public')

@section('title', 'Plainte envoyée | OEV')

@section('content')
<section class="public-section">
  <div class="container px-3 px-lg-4">
    <div class="row justify-content-center">
      <div class="col-12 col-lg-7">
        <div class="suivi-card text-center">
          <div class="merci-icon"><i class="bi bi-check-lg" aria-hidden="true"></i></div>
          <h1 class="h3 fw-bold text-dark mb-2">Votre plainte a été soumise avec succès</h1>
          <p class="text-muted mb-0">Merci. Elle sera examinée avec confidentialité par les services compétents.</p>

          <div class="d-flex flex-wrap justify-content-center gap-2 mt-4">
            <a href="{{ route('public.home') }}" class="btn btn-primary px-4 fw-bold">
              <i class="bi bi-house-door me-1"></i> Retour à l'accueil
            </a>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
@endsection
