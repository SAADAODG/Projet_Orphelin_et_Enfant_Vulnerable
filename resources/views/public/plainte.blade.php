@extends('layouts.public')

@section('title', 'Plainte | OEV')

@section('content')
<section class="plainte-section">
  <div class="container px-3 px-lg-4">
    <div class="plainte-wrap">
      <p class="plainte-eyebrow">Déposer une plainte</p>
      <h1 class="plainte-titre">Signalez une situation, un abus ou une irrégularité</h1>
      <p class="plainte-intro">Utilisez ce formulaire pour transmettre une plainte ou un signalement. Votre dossier sera examiné avec confidentialité par les services compétents.</p>

      <form action="{{ route('public.plainte.store') }}" method="POST" class="plainte-form" novalidate>
        @csrf

        <div class="row g-3">
          <div class="col-md-6">
            <label class="visually-hidden" for="nom">Votre nom complet</label>
            <input type="text" class="form-control @error('nom') is-invalid @enderror" id="nom" name="nom" value="{{ old('nom') }}" placeholder="Votre nom complet" maxlength="150">
            @error('nom')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>
          <div class="col-md-6">
            <label class="visually-hidden" for="email">Votre email</label>
            <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email') }}" placeholder="Votre email" maxlength="150">
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="col-12">
            <div class="form-floating">
              <select class="form-select @error('objet') is-invalid @enderror" id="objet" name="objet" required>
                <option value="" disabled {{ old('objet') ? '' : 'selected' }}>Choisir la nature de la plainte</option>
                @foreach ($objets as $valeur => $libelle)
                  <option value="{{ $valeur }}" {{ old('objet') === $valeur ? 'selected' : '' }}>{{ $libelle }}</option>
                @endforeach
              </select>
              <label for="objet">Nature de la plainte</label>
              @error('objet')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
          </div>

          <div class="col-12">
            <label class="visually-hidden" for="description">Description de la plainte</label>
            <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="4" maxlength="5000" placeholder="Description de la plainte" required>{{ old('description') }}</textarea>
            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="col-12">
            <button type="submit" class="btn plainte-btn">Soumettre la plainte</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</section>
@endsection
