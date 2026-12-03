{{--
  Onglets de « Liste des OEV » : OEV actifs / OEV sortants (désactivés, demandes de désactivation, âge de sortie atteint).
  Variables : $nbDesactives, $nbDemandes, $nbAgeAtteint — un badge orange signale ce qui reste à traiter :
  demandes en attente de décision, OEV ayant atteint l'âge de sortie sans être encore désactivés.
--}}
@php
  $surSortants = request()->routeIs('oevs.sortants');
  $nbAgeAtteint ??= 0;
  $vueSortants = match (true) {
      $nbDemandes > 0 => ['vue' => 'demandes'],
      $nbAgeAtteint > 0 => ['vue' => 'age'],
      default => [],
  };
@endphp
<nav class="oev-onglets" aria-label="Liste des OEV">
  <a class="oev-onglet {{ $surSortants ? '' : 'is-active' }}" href="{{ route('oevs.liste') }}" @unless ($surSortants) aria-current="page" @endunless>
    <i class="bi bi-person-lines-fill" aria-hidden="true"></i> OEV actifs
  </a>
  <a class="oev-onglet {{ $surSortants ? 'is-active' : '' }}" href="{{ route('oevs.sortants', $vueSortants) }}" @if ($surSortants) aria-current="page" @endif>
    <i class="bi bi-person-slash" aria-hidden="true"></i> OEV sortants
    <span class="badge rounded-pill text-bg-light border ms-1" title="OEV désactivés">{{ $nbDesactives }}</span>
    @if ($nbDemandes)
      <span class="badge rounded-pill text-bg-warning" title="Demandes de désactivation en attente de décision">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> {{ $nbDemandes }} à traiter
      </span>
    @endif
    @if ($nbAgeAtteint)
      <span class="badge rounded-pill text-bg-warning" title="OEV ayant atteint l’âge de sortie, pas encore désactivés">
        <i class="bi bi-hourglass-bottom" aria-hidden="true"></i> {{ $nbAgeAtteint }} âge atteint
      </span>
    @endif
  </a>
</nav>
