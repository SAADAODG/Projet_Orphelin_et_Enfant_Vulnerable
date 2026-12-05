{{--
  Choix d'une école parmi celles de la commune de l'enfant (étape 1), chargées à la demande
  (Paramètres > Écoles) ; « Autre » pour un établissement hors liste, alors saisi dans un champ à part.
  Variables : $nom, $label, $valeur (id d'école, « autre » ou ''), $requis (bool),
              $vide (libellé du choix vide quand la liste est chargée, ex. « Non renseigné »)
--}}
@php($requis ??= false)
<div data-bloc-ecole>
  <label class="form-label" for="{{ $nom }}">{{ $label }} @if ($requis)<span class="text-danger">*</span>@endif</label>
  {{-- Recherche dans la liste (affichée quand elle est longue) : bouton ou Entrée, voir main.js --}}
  <div class="input-group input-group-sm mb-1" data-recherche-liste hidden>
    <input class="form-control" type="search" placeholder="Rechercher une école dans la liste…" aria-label="Rechercher une école" data-filtre-ecoles>
    <button class="btn btn-outline-primary" type="button" data-rechercher-liste><i class="bi bi-search" aria-hidden="true"></i> Rechercher</button>
  </div>
  <select class="form-select @error($nom) is-invalid @enderror" id="{{ $nom }}" name="{{ $nom }}" @if ($requis) required @endif
          data-ecoles data-url="{{ route('localites.ecoles-commune', '__COMMUNE__') }}" data-valeur="{{ $valeur }}" data-vide="{{ $vide }}">
    <option value="">Choisissez d’abord la commune de l’enfant (étape 1)</option>
    <option value="autre" @selected($valeur === 'autre')>Autre établissement (non répertorié)</option>
  </select>
  <div class="form-text" data-aide-ecoles></div>
  {{-- École choisie sans RIB (paiement d'un parrainage) : à compléter par le DP / DR --}}
  <div class="small text-warning-emphasis mt-1" data-rib-manquant hidden>
    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Cette école n’a pas de RIB enregistré.
    <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-renseigner-rib>Renseigner le RIB</button>
  </div>
  <div class="invalid-feedback">{{ $errors->first($nom) ?: 'L’établissement est obligatoire.' }}</div>
</div>
