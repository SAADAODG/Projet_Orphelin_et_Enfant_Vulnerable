{{-- Vues du sous-onglet « Parrains » : répertoire / liste d'OEV pour un parrain / appuis enregistrés --}}
@php
  $ongletParrains = match (true) {
      request()->routeIs('parrainage.appuis.*') => 'appuis',
      request()->routeIs('parrainage.liste-parrain*') => 'liste',
      default => 'repertoire',
  };
  $ongletsParrains = [
      'repertoire' => [route('parrainage.parrains.index'), 'bi-person-vcard', 'Répertoire des parrains'],
      'liste' => [route('parrainage.liste-parrain'), 'bi-person-heart', 'Liste d’OEV pour un parrain'],
      'appuis' => [route('parrainage.appuis.index'), 'bi-gift', 'Appuis enregistrés'],
  ];
@endphp
<nav class="oev-onglets" aria-label="Parrains">
  @foreach ($ongletsParrains as $cle => [$url, $icone, $libelle])
    <a class="oev-onglet {{ $ongletParrains === $cle ? 'is-active' : '' }}" href="{{ $url }}" @if ($ongletParrains === $cle) aria-current="page" @endif>
      <i class="bi {{ $icone }}" aria-hidden="true"></i> {{ $libelle }}
    </a>
  @endforeach
</nav>
