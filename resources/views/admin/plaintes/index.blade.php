@extends('layouts.app')

@section('title', 'Plaintes | Espace Agent OEV')

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-chat-text" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Contrôle</p>
        <h1 class="h3 mb-1">Gestion des plaintes</h1>
        <p class="text-muted mb-0">Plaintes des usagers : fraudes, abus, atteintes à la confidentialité, contestations et autres situations.</p>
      </div>
    </div>
  </div>

  <section class="row g-3 mt-1" aria-label="Résumé des plaintes">
    @php
      $cartes = [
        ['label' => $objet ? \App\Models\Plainte::OBJETS[$objet] : 'Plaintes reçues', 'valeur' => $total, 'classe' => 'metric-primary', 'icone' => 'bi-collection'],
        ['label' => 'Non lues', 'valeur' => $compteurs['non_lue'], 'classe' => 'metric-danger', 'icone' => 'bi-envelope-exclamation'],
        ['label' => 'Lues', 'valeur' => $compteurs['lue'], 'classe' => 'metric-success', 'icone' => 'bi-envelope-open'],
      ];
      $filtresActifs = request()->only('q', 'objet', 'lecture');
    @endphp
    @foreach ($cartes as $carte)
      <div class="col-12 col-sm-4">
        <article class="metric-card {{ $carte['classe'] }}">
          <div class="metric-top">
            <span class="metric-label">{{ $carte['label'] }}</span>
            <span class="metric-icon"><i class="bi {{ $carte['icone'] }}" aria-hidden="true"></i></span>
          </div>
          <div class="metric-value">{{ $carte['valeur'] }}</div>
        </article>
      </div>
    @endforeach
  </section>

  <section class="panel mt-3">
    <div class="panel-header flex-wrap">
      <ul class="nav nav-pills statut-tabs gap-1">
        <li class="nav-item">
          <a class="nav-link {{ ! $lecture ? 'active' : '' }}" href="{{ route('admin.plaintes.index', request()->only('q', 'objet')) }}">Toutes <span class="ms-1 opacity-75">({{ $total }})</span></a>
        </li>
        @foreach (\App\Models\Plainte::LECTURES as $valeur => $libelle)
          <li class="nav-item">
            <a class="nav-link {{ $lecture === $valeur ? 'active' : '' }}" href="{{ route('admin.plaintes.index', ['lecture' => $valeur] + request()->only('q', 'objet')) }}">
              {{ $libelle }} <span class="ms-1 opacity-75">({{ $compteurs[$valeur] }})</span>
            </a>
          </li>
        @endforeach
      </ul>
      <div class="d-flex flex-wrap gap-2">
        <form method="GET" action="{{ route('admin.plaintes.index') }}" class="d-flex flex-wrap gap-2">
          @if ($lecture)<input type="hidden" name="lecture" value="{{ $lecture }}">@endif
          <label class="visually-hidden" for="filtre-objet">Nature de la plainte</label>
          <select id="filtre-objet" class="form-select form-select-sm w-auto" name="objet" data-auto-submit>
            <option value="">Toutes les natures</option>
            @foreach (\App\Models\Plainte::OBJETS as $valeur => $libelle)
              <option value="{{ $valeur }}" @selected($objet === $valeur)>{{ $libelle }}</option>
            @endforeach
          </select>
          <input class="form-control form-control-sm table-search" type="search" name="q" value="{{ request('q') }}" placeholder="Référence, mot-clé, lieu..." aria-label="Rechercher une plainte">
          <button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Rechercher</span></button>
        </form>
        <div class="dropdown">
          <button class="btn btn-success btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" @disabled(! $plaintes->total())>
            <i class="bi bi-download me-1" aria-hidden="true"></i> Extraire
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="{{ route('admin.plaintes.export', ['format' => 'xlsx'] + $filtresActifs) }}"><i class="bi bi-file-earmark-excel me-2 text-success" aria-hidden="true"></i>Excel (.xlsx)</a></li>
            <li><a class="dropdown-item" href="{{ route('admin.plaintes.export', ['format' => 'pdf'] + $filtresActifs) }}"><i class="bi bi-file-earmark-pdf me-2 text-danger" aria-hidden="true"></i>PDF</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><span class="dropdown-item-text small text-muted">{{ $plaintes->total() }} plainte(s) selon les filtres affichés</span></li>
          </ul>
        </div>
      </div>
    </div>

    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th scope="col">Référence</th>
            <th scope="col">Nature</th>
            <th scope="col">Lieu</th>
            <th scope="col">Plaignant</th>
            <th scope="col">Reçue le</th>
            <th scope="col">Lecture</th>
            <th scope="col" class="text-end">Action</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($plaintes as $plainte)
            <tr class="{{ $plainte->lu_at ? '' : 'signalement-row-new' }}">
              <td>
                <span class="fw-bold">{{ $plainte->reference }}</span>
                @unless ($plainte->lu_at)
                  <span class="badge text-bg-danger ms-1">Nouveau</span>
                @endunless
              </td>
              <td>
                <span class="badge text-bg-{{ \App\Models\Plainte::OBJETS_COULEURS[$plainte->objet] ?? 'secondary' }}"><i class="bi {{ \App\Models\Plainte::OBJETS_ICONES[$plainte->objet] ?? 'bi-chat' }} me-1" aria-hidden="true"></i>{{ $plainte->objet_libelle }}</span>
                <div class="small text-muted">{{ \Illuminate\Support\Str::limit($plainte->description, 70) }}</div>
              </td>
              <td>{{ $plainte->province?->nom ?? '—' }}@if ($plainte->commune || $plainte->localite)<div class="small text-muted">{{ collect([$plainte->commune?->nom, $plainte->localite])->filter()->implode(' — ') }}</div>@endif</td>
              <td>
                @if ($plainte->anonyme || ! $plainte->nom)
                  <span class="text-muted"><i class="bi bi-incognito me-1" aria-hidden="true"></i>Anonyme</span>
                @else
                  {{ $plainte->nom }}
                @endif
                <div class="small {{ $plainte->peut_etre_contacte ? 'text-success' : 'text-muted' }}">
                  {{ $plainte->peut_etre_contacte ? 'Joignable' : 'Sans contact' }}
                </div>
              </td>
              <td class="text-nowrap">{{ $plainte->created_at->format('d/m/Y H:i') }}</td>
              <td>
                @if ($plainte->lu_at)
                  <span class="badge text-bg-success">Lue</span>
                  <div class="small text-muted text-nowrap">le {{ $plainte->lu_at->format('d/m/Y') }}</div>
                @else
                  <span class="badge text-bg-danger">Non lue</span>
                @endif
              </td>
              <td class="text-end">
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.plaintes.show', $plainte) }}">
                  <i class="bi bi-eye" aria-hidden="true"></i> Voir
                </a>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="7" class="text-center text-muted py-5">
                <i class="bi bi-inbox fs-2 d-block mb-2" aria-hidden="true"></i>
                {{ $objet || $lecture || request()->filled('q') ? 'Aucune plainte ne correspond à ces critères.' : 'Aucune plainte pour le moment.' }}
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if ($plaintes->hasPages())
      <div class="mt-3">{{ $plaintes->links() }}</div>
    @endif
  </section>
</div>
@endsection
