{{--
  Filtre « Région / Province » d'une liste, limité à la zone de l'utilisateur (voir CloisonneParZone::filtreLocalite).
  À placer dans un formulaire GET, avec son bouton « Appliquer » (data-appliquer). Variables : $localites, $regionId, $provinceId
  Le DP (une seule province) n'a rien à choisir : rien n'est affiché. Les provinces suivent la région choisie,
  sans rechargement (liste liée, voir main.js) ; le DR (une seule région) les voit d'office.
--}}
@if (count($localites) > 1 || count($localites[0]['provinces'] ?? []) > 1)
  <label class="visually-hidden" for="filtre-region-id">Filtrer par région</label>
  <select id="filtre-region-id" class="form-select w-auto" name="region_id">
    @if (count($localites) > 1)<option value="">Toutes les régions</option>@endif
    @foreach ($localites as $region)
      <option value="{{ $region['id'] }}" @selected($regionId === $region['id'])>{{ $region['nom'] }}</option>
    @endforeach
  </select>
  <label class="visually-hidden" for="filtre-province-id">Filtrer par province</label>
  <select id="filtre-province-id" class="form-select w-auto" name="province_id" data-depend-de="region_id">
    <option value="">Toutes les provinces</option>
    @foreach ($localites as $region)
      @foreach ($region['provinces'] ?? [] as $province)
        <option value="{{ $province['id'] }}" data-parent="{{ $region['id'] }}" @selected($provinceId === $province['id'])>{{ $province['nom'] }}</option>
      @endforeach
    @endforeach
  </select>
@endif
