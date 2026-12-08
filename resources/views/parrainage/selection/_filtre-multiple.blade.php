{{--
  Filtre à choix multiple : liste déroulante de cases à cocher (« l'une ou l'autre » des valeurs).
  Variables : $nom (envoyé en $nom[]), $label, $options (valeur => libellé), $valeurs (cochées), $tous (libellé sans choix)
  Facultatives (voir main.js, initFiltresLies) :
   - $equivalents (valeur => clé) : une valeur cochée ici masque, dans les autres filtres, les valeurs de même clé
     (ex. « Orphelin » du statut et de la vulnérabilité) ;
   - $pourType (valeur => type d'appui) : valeur proposée seulement si ce type d'appui est choisi (ou aucun) ;
   - $requis (bool) : filtre obligatoire, marqué d'un astérisque ;
   - $erreur (texte) : filtre signalé en erreur (cadre rouge et message sous la liste), ex. obligatoire non choisi.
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
  $pourType ??= [];
  $erreur ??= null;
@endphp
<label class="form-label" for="m-{{ $nom }}">{{ $label }}@if ($requis ?? false) <span class="text-danger" title="Obligatoire">*</span>@endif</label>
<div class="dropdown" data-multi data-tous="{{ $tous ?? 'Tous' }}">
  <button class="form-select form-select-sm text-start text-truncate @if ($erreur) is-invalid @endif" id="m-{{ $nom }}" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" data-multi-resume>
    {{ $resume }}
  </button>
  <div class="dropdown-menu sel-multi-menu p-2">
    @foreach ($options as $cle => $libelle)
      <div class="form-check" @isset($pourType[$cle]) data-pour-type="{{ $pourType[$cle] }}" @endisset>
        <input class="form-check-input" type="checkbox" id="m-{{ $nom }}-{{ $loop->index }}" name="{{ $nom }}[]" value="{{ $cle }}" @checked(in_array((string) $cle, $valeurs, true))
               @isset($equivalents[$cle]) data-equivalent="{{ $equivalents[$cle] }}" @endisset>
        <label class="form-check-label" for="m-{{ $nom }}-{{ $loop->index }}">{{ $libelle }}</label>
      </div>
    @endforeach
  </div>
</div>
@if ($erreur)
  <div class="invalid-feedback d-block" data-multi-erreur>{{ $erreur }}</div>
@endif
