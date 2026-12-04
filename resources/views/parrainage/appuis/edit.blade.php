@extends('layouts.app')

@section('title', 'Modifier un appui | ' . $siteSetting->structure_nom)

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-gift" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Parrainage · Appuis</p>
        <h1 class="h3 mb-1">Modifier l’appui</h1>
        <p class="text-muted mb-0">{{ $appui->oev->nomComplet() }} · {{ $appui->oev->reference() }}</p>
      </div>
    </div>
    <div class="heading-actions">
      <a class="btn btn-outline-secondary btn-sm" href="{{ route('parrainage.appuis.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Retour aux appuis</a>
    </div>
  </div>

  <section class="row g-3 mt-1">
    <div class="col-12 col-xl-9">
      <form class="panel" method="POST" action="{{ route('parrainage.appuis.update', $appui) }}">
        @csrf
        @method('PUT')
        <div class="panel-header">
          <div><h2 class="h5 mb-1 section-title"><i class="bi bi-gift" aria-hidden="true"></i><span>Appui</span></h2></div>
        </div>
        @include('parrainage.appuis._form')
        <div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
          <a class="btn btn-outline-secondary" href="{{ route('parrainage.appuis.index') }}">Annuler</a>
          <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i> Enregistrer</button>
        </div>
      </form>

      {{-- Appui enregistré par erreur (mauvais enfant, doublon) : suppression tracée dans le journal --}}
      <form class="panel mt-3 d-flex flex-wrap align-items-center justify-content-between gap-2" method="POST"
            action="{{ route('parrainage.appuis.destroy', $appui) }}"
            data-confirm="Supprimer cet appui ? La suppression est enregistrée dans le journal d’audit." data-confirm-danger>
        @csrf
        @method('DELETE')
        <span class="small text-muted">Appui enregistré par erreur (mauvais enfant, doublon) ?</span>
        <button class="btn btn-outline-danger btn-sm" type="submit"><i class="bi bi-trash" aria-hidden="true"></i> Supprimer l’appui</button>
      </form>
    </div>
  </section>
</div>
@endsection
