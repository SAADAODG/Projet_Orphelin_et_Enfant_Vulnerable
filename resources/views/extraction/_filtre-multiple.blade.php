{{--
  Filtre à choix multiple : liste déroulante de cases à cocher (« l'une ou l'autre » des valeurs cochées).
  Variables : $nom (envoyé en $nom[]), $label, $options [valeur => libellé], $valeurs (cochées),
  $tous (libellé quand rien n'est coché, défaut « Tous ») ; facultatif : $equivalents (valeur => clé, voir main.js :
  une valeur cochée ici masque les valeurs de même clé des autres filtres, ex. « Orphelin », « Handicap »).
  Les filtres s'appliquent au clic sur « Appliquer les filtres » ; le résumé du bouton suit les cases cochées.
--}}
@php
  $valeurs = array_map('strval', (array) $valeurs);
  $choisis = array_intersect_key($options, array_flip($valeurs));
  $resume = match (count($choisis)) {
      0 => $tous ?? 'Tous',
      1 => reset($choisis),
      default => count($choisis) . ' choisis',
  };
  $equivalents ??= [];
@endphp
<label class="form-label small fw-semibold mb-1" for="f-{{ $nom }}">{{ $label }}</label>
<div class="dropdown" data-multi data-tous="{{ $tous ?? 'Tous' }}">
  <button class="form-select form-select-sm text-start text-truncate {{ $choisis ? 'is-filtre' : '' }}" id="f-{{ $nom }}" type="button"
          data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="{{ implode(', ', $choisis) }}" data-multi-resume>{{ $resume }}</button>
  <div class="dropdown-menu ext-multi-menu p-2">
    @foreach ($options as $cle => $libelle)
      <div class="form-check">
        <input class="form-check-input" type="checkbox" id="f-{{ $nom }}-{{ $loop->index }}" name="{{ $nom }}[]" value="{{ $cle }}" @checked(in_array((string) $cle, $valeurs, true))
               @isset($equivalents[$cle]) data-equivalent="{{ $equivalents[$cle] }}" @endisset>
        <label class="form-check-label" for="f-{{ $nom }}-{{ $loop->index }}">{{ $libelle }}</label>
      </div>
    @endforeach
  </div>
</div>
