<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Plateforme OEV du Ministère de la Famille et de la Solidarité">
  <title>@yield('title', 'Ministère de la Famille et de la Solidarité')</title>
  @include('partials.favicon')

  <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/vendors/fontawesome/css/all.min.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/vendors/bootstrap-icons/bootstrap-icons.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">
  {{-- Police de l'interface admin, réglable depuis Paramètres généraux > Apparence (voir
       config/fonts.php) : {!! !!} car la valeur vient d'une liste fermée, jamais d'une saisie libre. --}}
  @if ($siteSetting->police_admin_config['stylesheet'])
    <link rel="stylesheet" href="{{ asset($siteSetting->police_admin_config['stylesheet']) }}">
  @endif
  <style nonce="{{ $cspNonce }}">:root { --admin-font: {!! $siteSetting->police_admin_config['family'] !!}; }</style>
  @stack('styles')
</head>

<body>
  <div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-close></div>

    <aside class="admin-sidebar" id="adminSidebar" aria-label="Main navigation">
      <div class="sidebar-header">
        <a class="brand-mark" href="{{ route('dashboard') }}" aria-label="Tableau de bord du Ministère de la Famille et de la Solidarité">
          <span class="brand-icon"><img src="{{ asset('assets/images/armoiries-240.png') }}" alt="Armoiries du Burkina Faso"></span>
          <span class="brand-copy">
            <span class="brand-title">Ministère de la Famille et de la Solidarité</span>
            <span class="brand-subtitle">Programme OEV</span>
          </span>
        </a>
      </div>

      <nav class="sidebar-nav" aria-label="Menu principal">
        {{-- Chaque module n'apparaît que si le rôle de l'utilisateur y donne accès --}}
        <div class="nav-section">
          <span class="nav-section-label">Tableau de bord</span>
          <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}" {{ request()->routeIs('dashboard') ? 'aria-current="page"' : '' }}>
            <span class="nav-icon"><i class="bi bi-speedometer2" aria-hidden="true"></i></span>
            <span class="nav-text">Tableau de bord</span>
          </a>
          {{-- Pilotage du parrainage : couvre le parrainage de l'État et les appuis des parrains --}}
          @can('voir parrainage')
          <a class="nav-link {{ request()->routeIs('parrainage.pilotage.*') ? 'active' : '' }}" href="{{ route('parrainage.pilotage.index') }}" @if (request()->routeIs('parrainage.pilotage.*')) aria-current="page" @endif>
            <span class="nav-icon"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span>
            <span class="nav-text">Pilotage du parrainage</span>
          </a>
          @endcan
        </div>

        @php
          // Fiche, modification, pièces d'un dossier : l'entrée du menu suit l'étape du dossier et les droits de
          // l'utilisateur (un OEV intégré ouvert depuis la liste ne doit pas allumer « Constituer dossier enfant »)
          $oevCourant = request()->route('oev');
          $ecranFiche = null;
          if ($oevCourant instanceof \App\Models\Oev) {
              $utilisateurMenu = auth()->user();
              $candidats = match ($oevCourant->statut_dossier) {
                  \App\Models\Oev::ETAT_INTEGRE => ['liste' => 'voir OEV', 'integration' => 'intégrer OEV'],
                  \App\Models\Oev::ETAT_BROUILLON => ['dossiers' => 'constituer dossiers'],
                  \App\Models\Oev::ETAT_VALIDE => ['integration' => 'intégrer OEV', 'validation' => 'valider dossiers', 'dossiers' => 'constituer dossiers'],
                  default => ['validation' => 'valider dossiers', 'integration' => 'intégrer OEV', 'dossiers' => 'constituer dossiers'],
              };
              foreach ($candidats as $ecran => $permission) {
                  if ($utilisateurMenu->can($permission)) {
                      $ecranFiche = $ecran;
                      break;
                  }
              }
          }
          $ecranOev = match (true) {
              request()->routeIs('oevs.validation') => 'validation',
              request()->routeIs('oevs.integration') => 'integration',
              request()->routeIs('oevs.liste') => 'liste',
              request()->routeIs('oevs.sortants') => 'liste',
              $ecranFiche !== null => $ecranFiche,
              request()->routeIs('oevs.*') => 'dossiers',
              default => null,
          };
        @endphp

        {{-- Constitution et validation des dossiers : DP (province) et DR (région) --}}
        @canany(['constituer dossiers', 'valider dossiers'])
        <div class="nav-section">
          <span class="nav-section-label">Dossiers</span>
          @can('constituer dossiers')
          <a class="nav-link {{ $ecranOev === 'dossiers' ? 'active' : '' }}" href="{{ route('oevs.index') }}" @if ($ecranOev === 'dossiers') aria-current="page" @endif>
            <span class="nav-icon"><i class="bi bi-file-earmark-medical" aria-hidden="true"></i></span>
            <span class="nav-text">Constituer dossier enfant</span>
          </a>
          @endcan
          @can('valider dossiers')
          <a class="nav-link {{ $ecranOev === 'validation' ? 'active' : '' }}" href="{{ route('oevs.validation') }}" @if ($ecranOev === 'validation') aria-current="page" @endif>
            <span class="nav-icon"><i class="bi bi-patch-check" aria-hidden="true"></i></span>
            <span class="nav-text">Validation des dossiers</span>
          </a>
          @endcan
        </div>
        @endcanany

        @canany(['intégrer OEV', 'voir OEV'])
        <div class="nav-section">
          <span class="nav-section-label">OEV</span>
          @can('intégrer OEV')
          <a class="nav-link {{ $ecranOev === 'integration' ? 'active' : '' }}" href="{{ route('oevs.integration') }}" @if ($ecranOev === 'integration') aria-current="page" @endif>
            <span class="nav-icon position-relative">
              <i class="bi bi-person-check" aria-hidden="true"></i>
              @if ($dossiersAIntegrer)
                <span class="notif-dot" title="Nouveaux dossiers à intégrer" aria-label="{{ $dossiersAIntegrer }} dossier(s) à intégrer">{{ $dossiersAIntegrer > 99 ? '99+' : $dossiersAIntegrer }}</span>
              @endif
            </span>
            <span class="nav-text">Intégration des OEV</span>
          </a>
          @endcan
          @can('voir OEV')
          <a class="nav-link {{ $ecranOev === 'liste' ? 'active' : '' }}" href="{{ $demandesDesactivation ? route('oevs.sortants', ['vue' => 'demandes']) : route('oevs.liste') }}" @if ($ecranOev === 'liste') aria-current="page" @endif>
            <span class="nav-icon position-relative">
              <i class="bi bi-person-lines-fill" aria-hidden="true"></i>
              @if ($demandesDesactivation)
                <span class="notif-dot" title="Demandes de désactivation à traiter" aria-label="{{ $demandesDesactivation }} demande(s) de désactivation à traiter">{{ $demandesDesactivation > 99 ? '99+' : $demandesDesactivation }}</span>
              @endif
            </span>
            <span class="nav-text">Liste des OEV</span>
          </a>
          {{-- « Suivi des OEV » : à réafficher quand l'écran sera réalisé --}}
          @endcan
        </div>
        @endcanany

        {{-- Deux circuits distincts : le parrainage de l'État (sessions financées par une enveloppe : Sessions avec la
             Sélection, niveau central seulement ; Listes validées, DR et DP ; Suivi des parrainés) et les appuis des
             parrains (liste d'OEV remise au parrain, l'État compris pour ses appuis ponctuels : Parrains ; Suivi des
             appuis, DR et DP). Le pilotage, commun aux deux, est sous « Tableau de bord ». --}}
        @can('voir parrainage')
        <div class="nav-section">
          <span class="nav-section-label">Parrainage de l’État</span>
          @can(App\Support\Permissions::CONSULTER_SESSIONS)
          <a class="nav-link {{ request()->routeIs('parrainage.sessions.*') ? 'active' : '' }}" href="{{ route('parrainage.sessions.index') }}" @if (request()->routeIs('parrainage.sessions.*')) aria-current="page" @endif>
            <span class="nav-icon"><i class="bi bi-calendar2-range" aria-hidden="true"></i></span>
            <span class="nav-text">Sessions</span>
          </a>
          @endcan
          @canany(['valider dossiers', 'constituer dossiers'])
          {{-- DR / DP : OEV retenus des listes validées de leur zone, établissements et RIB à compléter --}}
          @php($ecranListes = request()->routeIs('parrainage.listes-validees*') || (request()->routeIs('parrainage.sessions.paiements*') && auth()->user()->cannot(App\Support\Permissions::CONSULTER_SESSIONS)))
          <a class="nav-link {{ $ecranListes ? 'active' : '' }}" href="{{ route('parrainage.listes-validees') }}" @if ($ecranListes) aria-current="page" @endif>
            <span class="nav-icon position-relative">
              <i class="bi bi-list-check" aria-hidden="true"></i>
              @if ($listesACompleter)
                <span class="notif-dot" title="Établissements ou RIB à compléter" aria-label="{{ $listesACompleter }} établissement(s) ou RIB à compléter">{{ $listesACompleter > 99 ? '99+' : $listesACompleter }}</span>
              @endif
            </span>
            <span class="nav-text">Listes validées</span>
          </a>
          @endcanany
          <a class="nav-link {{ request()->routeIs('parrainage.suivis.*') ? 'active' : '' }}" href="{{ route('parrainage.suivis.index') }}" @if (request()->routeIs('parrainage.suivis.*')) aria-current="page" @endif>
            <span class="nav-icon"><i class="bi bi-journal-check" aria-hidden="true"></i></span>
            <span class="nav-text">Suivi des parrainés</span>
          </a>
        </div>

        <div class="nav-section">
          <span class="nav-section-label">Appuis des parrains</span>
          {{-- DR / DP : les appuis ont leur propre entrée (suivi de la remise aux enfants) --}}
          @php($suitAppuis = auth()->user()->can(App\Support\Permissions::CONSTATER_APPUIS))
          @php($ecranParrains = request()->routeIs('parrainage.parrains.*', 'parrainage.liste-parrain*') || (! $suitAppuis && request()->routeIs('parrainage.appuis.*')))
          {{-- DGFE : appuis non reçus à relancer (pastille rouge) ; le lien mène à leur liste --}}
          @php($pastilleRelance = $appuisARelancer ? '<span class="notif-dot" title="Appuis non reçus : parrains à relancer" aria-label="' . $appuisARelancer . ' appui(s) non reçu(s) à relancer">' . ($appuisARelancer > 99 ? '99+' : $appuisARelancer) . '</span>' : '')
          @php($lienRelance = route('parrainage.appuis.index', ['constat' => 'a_relancer']))
          <a class="nav-link {{ $ecranParrains ? 'active' : '' }}" href="{{ $appuisARelancer && ! $suitAppuis ? $lienRelance : route('parrainage.parrains.index') }}" @if ($ecranParrains) aria-current="page" @endif>
            <span class="nav-icon position-relative"><i class="bi bi-people" aria-hidden="true"></i>@unless ($suitAppuis){!! $pastilleRelance !!}@endunless</span>
            <span class="nav-text">Parrains</span>
          </a>
          @if ($suitAppuis)
          <a class="nav-link {{ request()->routeIs('parrainage.appuis.*') ? 'active' : '' }}" href="{{ $appuisARelancer ? $lienRelance : route('parrainage.appuis.index') }}" @if (request()->routeIs('parrainage.appuis.*')) aria-current="page" @endif>
            <span class="nav-icon position-relative"><i class="bi bi-clipboard2-check" aria-hidden="true"></i>{!! $pastilleRelance !!}</span>
            <span class="nav-text">Suivi des appuis</span>
          </a>
          @endif
        </div>
        @endcan

        @canany(['voir plaintes', 'voir rapports'])
        <div class="nav-section">
          <span class="nav-section-label">Contrôle</span>
          @can('voir plaintes')
          <a class="nav-link {{ request()->routeIs('admin.plaintes.*') ? 'active' : '' }}" href="{{ route('admin.plaintes.index') }}" @if (request()->routeIs('admin.plaintes.*')) aria-current="page" @endif>
            <span class="nav-icon position-relative">
              <i class="bi bi-chat-text" aria-hidden="true"></i>
              @if ($plaintesNonLues)
                <span class="notif-dot" aria-label="{{ $plaintesNonLues }} nouvelle(s) plainte(s)">{{ $plaintesNonLues > 99 ? '99+' : $plaintesNonLues }}</span>
              @endif
            </span>
            <span class="nav-text">Gestion de plainte</span>
          </a>
          @endcan
          @can('voir rapports')
          <a class="nav-link {{ request()->routeIs('extraction.*') ? 'active' : '' }}" href="{{ route('extraction.index') }}" @if (request()->routeIs('extraction.*')) aria-current="page" @endif>
            <span class="nav-icon"><i class="bi bi-funnel" aria-hidden="true"></i></span>
            <span class="nav-text">Filtrage et extraction</span>
          </a>
          @endcan
        </div>
        @endcanany

        @if (auth()->user()->canAny(['voir utilisateurs', 'gérer paramètres']) || auth()->user()->supervise())
        <div class="nav-section">
          <span class="nav-section-label">Administration</span>
          @can('voir utilisateurs')
          <a class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}" @if (request()->routeIs('users.*')) aria-current="page" @endif>
            <span class="nav-icon"><i class="bi bi-people" aria-hidden="true"></i></span>
            <span class="nav-text">Gestion utilisateur</span>
          </a>
          @endcan
          @if (auth()->user()->supervise())
          <a class="nav-link {{ request()->routeIs('roles-permissions.*') ? 'active' : '' }}" href="{{ route('roles-permissions.index') }}" @if (request()->routeIs('roles-permissions.*')) aria-current="page" @endif>
            <span class="nav-icon"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
            <span class="nav-text">Gestion role et permission</span>
          </a>
          @endif
          @can('voir journal')
          <a class="nav-link {{ request()->routeIs('journal.*') ? 'active' : '' }}" href="{{ route('journal.index') }}" @if (request()->routeIs('journal.*')) aria-current="page" @endif>
            <span class="nav-icon"><i class="bi bi-journal-text" aria-hidden="true"></i></span>
            <span class="nav-text">Journal d’audit</span>
          </a>
          @endcan
          @can('gérer paramètres')
          @include('partials.menu-parametres')
          @endcan
        </div>
        @endif

        <a class="nav-link {{ request()->routeIs('documentation.*') ? 'active' : '' }}" href="{{ route('documentation.index') }}" @if (request()->routeIs('documentation.*')) aria-current="page" @endif>
          <span class="nav-icon"><i class="bi bi-book" aria-hidden="true"></i></span>
          <span class="nav-text">Documentation</span>
        </a>

        <a class="nav-link {{ request()->routeIs('profile') ? 'active' : '' }}" href="{{ route('profile') }}">
          <span class="nav-icon"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
          <span class="nav-text">Profil</span>
        </a>
      </nav>

      <div class="sidebar-user">
        <img class="avatar-img avatar-md sidebar-user-avatar" src="{{ asset('assets/images/avatar/avatar.jpg') }}" alt="{{ auth()->user()->name }}">
        <strong>{{ auth()->user()->name }}</strong>
        <small>{{ auth()->user()->getRoleNames()->join(', ') ?: 'Utilisateur' }}</small>
        {{-- Zone de travail du DR / DP (sa région, sa province) --}}
        @switch (auth()->user()->niveau())
          @case (App\Models\User::NIVEAU_PROVINCE)
            <small class="d-block fw-semibold">Province : {{ auth()->user()->province?->nom ?? 'non rattachée' }}</small>
            @break
          @case (App\Models\User::NIVEAU_REGION)
            <small class="d-block fw-semibold">Région : {{ auth()->user()->region?->nom ?? 'non rattachée' }}</small>
            @break
        @endswitch
      </div>

      <div class="sidebar-footer">
        <span class="status-dot"></span>
        <span class="sidebar-footer-text">System running smoothly</span>
      </div>
    </aside>

    <div class="admin-main">
      <nav class="navbar admin-navbar navbar-expand bg-white" aria-label="Barre d'outils">
        <div class="container-fluid px-3 px-lg-4">
          <button class="sidebar-toggle" type="button" data-sidebar-toggle aria-controls="adminSidebar" aria-expanded="true" aria-label="Toggle sidebar">
            <span></span>
            <span></span>
            <span></span>
          </button>

          {{-- Recherche rapide d'un OEV (code, nom, prénom) dans la zone de l'utilisateur : ouvre la liste des OEV --}}
          @can('voir OEV')
          <form class="d-none d-md-flex ms-3 flex-grow-1" role="search" method="GET" action="{{ route('oevs.liste') }}">
            <input class="form-control search-input" type="search" name="q" value="{{ request()->routeIs('oevs.liste') ? request('q') : '' }}" placeholder="Rechercher un OEV : code, nom, prénom…" aria-label="Rechercher un OEV">
          </form>
          @endcan

          <div class="navbar-actions ms-auto">
            <button class="icon-button theme-toggle" type="button" data-theme-toggle aria-label="Switch color theme" title="Switch color theme">
              <i class="bi bi-moon-stars" data-theme-icon aria-hidden="true"></i>
            </button>
            <div class="dropdown">
              <button class="icon-button" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                <span class="notification-dot"></span>
                <i class="bi bi-bell" aria-hidden="true"></i>
              </button>
              <div class="dropdown-menu dropdown-menu-end notification-menu">
                <div class="dropdown-header fw-bold text-body">Notifications</div>
                @if ($dossiersAIntegrer)
                <a class="dropdown-item" href="{{ route('oevs.integration') }}">
                  <span class="notification-title">{{ $dossiersAIntegrer }} dossier(s) validé(s) à intégrer</span>
                  <span class="notification-time">Intégration des OEV</span>
                </a>
                @endif
                @can('voir utilisateurs')
                <a class="dropdown-item" href="{{ route('users.index') }}">
                  <span class="notification-title">New user registered</span>
                  <span class="notification-time">4 minutes ago</span>
                </a>
                @endcan
                @if (auth()->user()->supervise())
                <a class="dropdown-item" href="{{ route('roles-permissions.index') }}">
                  <span class="notification-title">Vérification des accès terminée</span>
                  <span class="notification-time">Il y a 32 minutes</span>
                </a>
                @endif
                <a class="dropdown-item" href="{{ route('profile') }}">
                  <span class="notification-title">Security review completed</span>
                  <span class="notification-time">1 hour ago</span>
                </a>
              </div>
            </div>

            <div class="dropdown">
              <button class="profile-button dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <img class="avatar-img avatar-sm" src="{{ asset('assets/images/avatar/avatar.jpg') }}" alt="{{ auth()->user()->name }}">
                <span class="profile-name d-none d-sm-inline">{{ auth()->user()->name ?? 'Utilisateur' }}</span>
              </button>
              <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('profile') }}">Profil</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="{{ route('documentation.mon-guide') }}"><i class="bi bi-question-circle me-2" aria-hidden="true"></i>Mon guide utilisateur</a></li>
                <li><a class="dropdown-item" href="{{ route('documentation.mon-guide', ['format' => 'pdf']) }}"><i class="bi bi-file-earmark-pdf me-2" aria-hidden="true"></i>Télécharger mon guide (PDF)</a></li>
                <li><a class="dropdown-item" href="{{ route('documentation.index') }}"><i class="bi bi-book me-2" aria-hidden="true"></i>Documentation</a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                  <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="dropdown-item text-start w-100 border-0 bg-transparent">Déconnexion</button>
                  </form>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </nav>

      <main class="dashboard-content">
        @yield('content')
      </main>

      <footer class="admin-footer">
        <div class="container-fluid px-3 px-lg-4">
          <span>Direction des Systèmes d’Informations du MFS</span>
          <span>Plateforme OEV</span>
        </div>
      </footer>
    </div>
  </div>

  <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
  {{-- Version = date du fichier : après une mise à jour, le navigateur ne garde pas l'ancien script en cache --}}
  <script src="{{ asset('assets/js/main.js') }}?v={{ filemtime(public_path('assets/js/main.js')) }}"></script>
  @include('partials.alertes')
  @stack('scripts')
</body>
</html>
