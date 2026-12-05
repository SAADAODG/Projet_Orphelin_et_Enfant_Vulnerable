@extends('layouts.public')

@section('title', 'Plainte | OEV')

@section('content')
<section class="plainte-section">
  <div class="container px-3 px-lg-4">
    <div class="plainte-wrap">
      <div class="plainte-entete">
        <p class="plainte-eyebrow">Déposer une plainte</p>
        <h1 class="plainte-titre">Signalez une situation, un abus ou une irrégularité</h1>
        <p class="plainte-intro">Votre plainte sera examinée avec confidentialité par les services compétents.</p>
      </div>

      <form action="{{ route('public.plainte.store') }}" method="POST" class="plainte-form" novalidate>
        @csrf

        <div class="row g-3">
          <div class="col-12">
            <label class="form-label" for="objet">Nature de la plainte</label>
            <select class="form-select @error('objet') is-invalid @enderror" id="objet" name="objet" required>
              <option value="" disabled {{ old('objet') ? '' : 'selected' }}>Choisir…</option>
              @foreach ($objets as $valeur => $libelle)
                <option value="{{ $valeur }}" {{ old('objet') === $valeur ? 'selected' : '' }}>{{ $libelle }}</option>
              @endforeach
            </select>
            @error('objet')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="col-12">
            <label class="form-label" for="description">Description</label>
            <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="5" maxlength="5000" placeholder="Décrivez la situation : ce qui s’est passé, où et quand." required>{{ old('description') }}</textarea>
            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <!-- Coordonnées facultatives : sans elles, la plainte est enregistrée comme anonyme -->
          <div class="col-12">
            <div class="plainte-anonymat">
              <p class="fw-semibold small mb-0">Vos coordonnées <span class="facultatif fw-normal text-muted">(facultatif)</span></p>
              <p class="aide">Laissez-les si vous souhaitez être recontacté. Sinon, laissez ces champs vides.</p>

              <div class="row g-3 mt-1">
                <div class="col-12">
                  <label class="form-label" for="nom">Nom complet</label>
                  <input type="text" class="form-control @error('nom') is-invalid @enderror" id="nom" name="nom" value="{{ old('nom') }}" maxlength="150" autocomplete="name">
                  @error('nom')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="telephone">Téléphone</label>
                  <input type="tel" class="form-control @error('telephone') is-invalid @enderror" id="telephone" name="telephone" value="{{ old('telephone') }}" placeholder="70 00 00 00" maxlength="30" autocomplete="tel">
                  @error('telephone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="email">E-mail</label>
                  <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email') }}" placeholder="nom@exemple.com" maxlength="150" autocomplete="email">
                  @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
              </div>
            </div>
          </div>

          {{-- Information sur l'usage des données personnelles (pages légales du portail) --}}
          <div class="col-12">
            @include('public.partials.mention-donnees', ['finalite' => 'traiter votre plainte et, si vous avez laissé un contact, vous répondre'])
          </div>

          <div class="col-12">
            <div class="plainte-pied">
              <p class="confidentiel"><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Vos informations restent confidentielles.</p>
              <button type="submit" class="btn plainte-btn"><i class="bi bi-send me-2" aria-hidden="true"></i>Soumettre la plainte</button>
            </div>
          </div>
        </div>
      </form>
    </div>
  </div>
</section>
@endsection
