{{-- Vues du sous-onglet « Parrains » : répertoire / appuis enregistrés (la liste d'OEV s'ouvre depuis la fiche d'un parrain).
     DR et DP : pas d'onglets, le suivi des appuis a sa propre entrée dans le menu. --}}
@cannot(App\Support\Permissions::CONSTATER_APPUIS)
@php
  $ongletParrains = request()->routeIs('parrainage.appuis.*') ? 'appuis' : 'repertoire';
  $ongletsParrains = [
      'repertoire' => [route('parrainage.parrains.index'), 'bi-person-vcard', 'Répertoire des parrains'],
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
@endcannot
