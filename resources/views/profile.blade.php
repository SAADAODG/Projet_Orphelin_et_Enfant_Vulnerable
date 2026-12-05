@extends('layouts.app')

@section('title', 'Mon profil | OEV')

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Compte</p>
        <h1 class="h3 mb-1">Mon profil</h1>
        <p class="text-muted mb-0">Consultez et modifiez vos informations personnelles et votre mot de passe.</p>
      </div>
    </div>
  </div>

  <section class="row g-3">
    <div class="col-12 col-xl-4">
      <div class="panel h-100 text-center profile-card">
        <div class="profile-cover">
          <img src="{{ asset('assets/images/png/dasher-ui-bootstrap-5.jpg') }}" alt="adminHMD dashboard preview">
        </div>
        <img class="avatar-img avatar-xl profile-photo" src="{{ asset('assets/images/avatar/avatar.jpg') }}" alt="{{ $user->name }}">
        <h2 class="h5 mt-3 mb-1">{{ $user->name }}</h2>
        <p class="text-muted mb-3">{{ $user->getRoleNames()->join(', ') ?: 'Utilisateur' }}</p>
        @php
          // Zone de travail : la province du DP, la région du DR, tout le pays pour le niveau central
          $niveauProfil = $user->niveau();
          $zoneProfil = match ($niveauProfil) {
              App\Models\User::NIVEAU_PROVINCE => $user->province ? 'Province : ' . $user->province->nom : 'Aucune province rattachée',
              App\Models\User::NIVEAU_REGION => $user->region ? 'Région : ' . $user->region->nom : 'Aucune région rattachée',
              default => 'Niveau central · tout le pays',
          };
        @endphp
        <div class="d-flex justify-content-center gap-2">
          <span class="badge text-bg-primary fs-6"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>{{ $zoneProfil }}</span>
        </div>
        <div class="info-list mt-4 text-start">
          <div><span>E-mail</span><strong>{{ $user->email }}</strong></div>
          <div><span>Rôle</span><strong>{{ $user->getRoleNames()->join(', ') ?: 'Aucun rôle' }}</strong></div>
          @if ($niveauProfil === App\Models\User::NIVEAU_PROVINCE)
            <div><span>Province</span><strong>{{ $user->province?->nom ?? 'Non rattachée' }}</strong></div>
            <div><span>Région</span><strong>{{ $user->province?->region?->nom ?? '—' }}</strong></div>
          @elseif ($niveauProfil === App\Models\User::NIVEAU_REGION)
            <div><span>Région</span><strong>{{ $user->region?->nom ?? 'Non rattachée' }}</strong></div>
          @endif
          <div><span>Membre depuis</span><strong>{{ $user->created_at?->format('d/m/Y') }}</strong></div>
          <div><span>Dernière modification</span><strong>{{ $user->updated_at?->format('d/m/Y à H:i') }}</strong></div>
        </div>
      </div>
    </div>
    <div class="col-12 col-xl-8">
      <form class="panel needs-validation" method="POST" action="{{ route('profile.update') }}" novalidate>
        @csrf
        @method('PUT')
        <div class="panel-header">
          <div>
            <h2 class="h5 mb-1 section-title"><i class="bi bi-person-gear" aria-hidden="true"></i><span>Informations personnelles</span></h2>
            <p class="text-muted mb-0">Mettez à jour votre nom et votre adresse e-mail.</p>
          </div>
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="profileName">Nom complet</label>
            <input class="form-control" id="profileName" name="name" type="text" value="{{ old('name', $user->name) }}" required>
            <div class="invalid-feedback">Le nom est obligatoire.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="profileEmail">Adresse e-mail</label>
            <input class="form-control" id="profileEmail" name="email" type="email" value="{{ old('email', $user->email) }}" required>
            <div class="invalid-feedback">Saisissez une adresse valide.</div>
          </div>
        </div>
        <div class="d-flex justify-content-end mt-4">
          <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle" aria-hidden="true"></i> Enregistrer</button>
        </div>
      </form>

      {{-- Paramètres du compte (ancienne page « Paramètres ») : changement du mot de passe --}}
      <form class="panel needs-validation mt-3" method="POST" action="{{ route('profile.password.update') }}" novalidate>
        @csrf
        @method('PUT')
        <div class="panel-header">
          <div>
            <h2 class="h5 mb-1 section-title"><i class="bi bi-shield-lock" aria-hidden="true"></i><span>Changer le mot de passe</span></h2>
            <p class="text-muted mb-0">Au moins 8 caractères. Vous serez ensuite déconnecté : reconnectez-vous avec le nouveau mot de passe.</p>
          </div>
        </div>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label" for="currentPassword">Mot de passe actuel</label>
            <input class="form-control" id="currentPassword" name="current_password" type="password" autocomplete="current-password" required>
            <div class="invalid-feedback">Saisissez votre mot de passe actuel.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="newPassword">Nouveau mot de passe</label>
            <input class="form-control" id="newPassword" name="password" type="password" minlength="8" autocomplete="new-password" required>
            <div class="invalid-feedback">Au moins 8 caractères.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="passwordConfirmation">Confirmer le nouveau mot de passe</label>
            <input class="form-control" id="passwordConfirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
            <div class="invalid-feedback">Confirmez le nouveau mot de passe.</div>
          </div>
        </div>
        <div class="d-flex justify-content-end mt-4">
          <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle" aria-hidden="true"></i> Modifier le mot de passe</button>
        </div>
      </form>
    </div>
  </section>
</div>
@endsection
