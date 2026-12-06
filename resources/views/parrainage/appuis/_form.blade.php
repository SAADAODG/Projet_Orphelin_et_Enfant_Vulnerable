{{--
  Correction d'un appui. Variables : $appui (avec son OEV), $parrains, $natures
  L'OEV appuyé ne change pas. Si l'OEV a déjà un autre appui de même nature cette année (session « doublons »),
  l'agent confirme avec un motif.
--}}
@use('App\Support\Montant')
@php
  $doublons = session('doublons', []);
  $montant = old('montant', $appui->montant);
@endphp

@if ($doublons)
  <div class="alert alert-warning" role="alert">
    <p class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> Cet OEV a déjà un appui de même nature pour cette année :</p>
    <ul class="mb-2">
      @foreach ($doublons as $doublon)
        <li>{{ $doublon }}</li>
      @endforeach
    </ul>
    <div class="form-check">
      <input class="form-check-input" type="checkbox" id="confirmer_doublon" name="confirmer_doublon" value="1" @checked(old('confirmer_doublon')) required>
      <label class="form-check-label" for="confirmer_doublon">Je confirme l’enregistrement de ce deuxième appui</label>
    </div>
    <label class="form-label fw-semibold mt-2" for="motif_doublon">Motif <span class="text-danger">*</span></label>
    <textarea class="form-control @error('motif_doublon') is-invalid @enderror" id="motif_doublon" name="motif_doublon" rows="2" maxlength="2000" required>{{ old('motif_doublon') }}</textarea>
    @error('motif_doublon')<div class="invalid-feedback">{{ $message }}</div>@enderror
  </div>
@endif

<div class="row g-3">
  <div class="col-12">
    <label class="form-label" for="oev_appuye">OEV appuyé</label>
    <input type="hidden" name="oev_id" value="{{ $appui->oev_id }}">
    <input class="form-control @error('oev_id') is-invalid @enderror" id="oev_appuye" type="text" value="{{ $appui->oev->reference() }} — {{ $appui->oev->nomComplet() }}" disabled>
    @error('oev_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
  </div>

  <div class="col-sm-6">
    <label class="form-label" for="parrain_id">Parrain <span class="text-danger">*</span></label>
    <select class="form-select @error('parrain_id') is-invalid @enderror" id="parrain_id" name="parrain_id" required>
      <option value="">Choisir…</option>
      @foreach ($parrains as $parrain)
        <option value="{{ $parrain->id }}" @selected((string) old('parrain_id', $appui->parrain_id) === (string) $parrain->id)>{{ $parrain->nom }}@unless ($parrain->actif) (inactif)@endunless</option>
      @endforeach
    </select>
    @error('parrain_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
  </div>
  <div class="col-sm-6">
    <label class="form-label" for="annee">Année scolaire <span class="text-danger">*</span></label>
    <input class="form-control @error('annee') is-invalid @enderror" id="annee" name="annee" type="text" maxlength="9" pattern="\d{4}-\d{4}" value="{{ old('annee', $appui->annee) }}" placeholder="2026-2027" required>
    @error('annee')<div class="invalid-feedback">{{ $message }}</div>@enderror
  </div>

  <div class="col-sm-6">
    <label class="form-label" for="nature_appui_id">Nature de l’appui <span class="text-danger">*</span></label>
    <select class="form-select @error('nature_appui_id') is-invalid @enderror" id="nature_appui_id" name="nature_appui_id" required>
      <option value="">Choisir…</option>
      @foreach ($natures as $nature)
        <option value="{{ $nature->id }}" @selected((string) old('nature_appui_id', $appui->nature_appui_id) === (string) $nature->id)>{{ $nature->libelle }}</option>
      @endforeach
    </select>
    @error('nature_appui_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
  </div>

  <div class="col-sm-4">
    <label class="form-label" for="montant">Montant (FCFA)</label>
    <input class="form-control @error('montant') is-invalid @enderror" id="montant" name="montant" type="text" inputmode="numeric"
           value="{{ $montant === null || $montant === '' ? '' : (is_numeric($montant) ? Montant::nombre($montant) : $montant) }}" placeholder="Vide pour un appui en nature">
    @error('montant')<div class="invalid-feedback">{{ $message }}</div>@enderror
  </div>
  <div class="col-sm-4">
    <label class="form-label" for="date_debut">Date de début</label>
    <input class="form-control @error('date_debut') is-invalid @enderror" id="date_debut" name="date_debut" type="date" value="{{ old('date_debut', $appui->date_debut?->toDateString()) }}">
    @error('date_debut')<div class="invalid-feedback">{{ $message }}</div>@enderror
  </div>
  <div class="col-sm-4">
    <label class="form-label" for="date_fin">Date de fin</label>
    <input class="form-control @error('date_fin') is-invalid @enderror" id="date_fin" name="date_fin" type="date" value="{{ old('date_fin', $appui->date_fin?->toDateString()) }}">
    @error('date_fin')<div class="invalid-feedback">{{ $message }}</div>@enderror
  </div>

  <div class="col-12">
    <label class="form-label" for="observations">Observations</label>
    <textarea class="form-control @error('observations') is-invalid @enderror" id="observations" name="observations" rows="3" maxlength="2000">{{ old('observations', $appui->observations) }}</textarea>
    @error('observations')<div class="invalid-feedback">{{ $message }}</div>@enderror
  </div>
</div>
