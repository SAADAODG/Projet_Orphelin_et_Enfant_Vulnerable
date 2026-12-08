@extends('layouts.app')
@use('App\Models\Oev')
@use('App\Models\SessionParrainage')
@use('App\Services\Parrainage\ExtractionsParrainage')
@use('App\Services\Parrainage\FichiersExtraction')
@use('App\Support\Montant')

@section('title', 'Liste d’OEV pour un parrain | ' . $siteSetting->structure_nom)

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
<style nonce="{{ $cspNonce }}">
  .ext-donnees { display: grid; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); gap: .75rem; }
  .ext-donnees fieldset { border: 1px solid var(--admin-border); border-radius: 12px; padding: .75rem .9rem; background: var(--admin-surface-soft); }
  .ext-donnees legend { float: none; width: auto; font-size: .85rem; font-weight: 700; margin: 0 0 .35rem; padding: 0; }
  .sel-multi-menu { min-width: 100%; max-height: 18rem; overflow-y: auto; }
  .sel-multi-menu--large { min-width: 22rem; max-height: 24rem; }
  .sel-provinces { margin: .1rem 0 .35rem 1.5rem; }
</style>
@endpush

@php
  // Données de la liste pour un parrain, regroupées ; les données d'identité sont réservées au niveau central
  $groupesParrain = [
      'Identité (niveau central)' => ['code', 'nom', 'prenom', 'date_naissance'],
      'Profil' => ['initiales', 'age', 'sexe', 'statut', 'vulnerabilites', 'handicap'],
      'Localité' => ['region', 'province', 'commune'],
      'Scolarité et besoin' => ['cycle', 'classe', 'besoin', 'priorite'],
      'Tuteur (niveau central)' => ['tuteur', 'telephone_tuteur'],
  ];
  $choisies = array_map('strval', (array) old('donnees', $donneesParrainChoisies ?? []));
@endphp

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-person-heart" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Parrainage · Parrains · {{ $parrain->nom }}</p>
        <h1 class="h3 mb-1">Liste d’OEV pour ce parrain</h1>
      </div>
    </div>
    <div class="heading-actions">
      <a class="btn btn-outline-secondary btn-sm" href="{{ route('parrainage.parrains.show', $parrain) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Fiche du parrain</a>
    </div>
  </div>

  {{-- La liste pour paiement se consulte dans l'onglet « Paiement » de chaque session validée --}}
    {{-- ================= Liste d'OEV pour ce parrain (ouverte depuis sa fiche) ================= --}}
    <form class="panel mt-3" method="GET" action="{{ route('parrainage.liste-parrain') }}" id="formParrain">
      <input type="hidden" name="filtre" value="1">
      <input type="hidden" name="parrain_id" value="{{ $parrain->id }}">
      <div class="panel-header">
        <div>
          <h2 class="h5 mb-1 section-title"><i class="bi bi-person-heart" aria-hidden="true"></i><span>OEV à proposer à {{ $parrain->nom }}</span></h2>
          <p class="text-muted mb-0">
            <strong>1.</strong> Ajustez si besoin l’année, la nature d’appui, la zone et le nombre d’OEV, puis cliquez sur « Appliquer les filtres » (les OEV déjà appuyés pour cette nature sont exclus).
            <strong>2.</strong> Téléchargez la liste en Excel ou en PDF : ses OEV sont enregistrés comme appuis du parrain.
          </p>
        </div>
      </div>
      {{-- Nature d'appui et montant : erreur signalée sous le champ ; les autres erreurs ici --}}
      @if ($errors->hasAny(array_diff($errors->keys(), ['nature_id', 'montant_appui'])))
        <div class="alert alert-danger small">{{ collect($errors->getMessages())->except(['nature_id', 'montant_appui'])->flatten()->first() }}</div>
      @endif

      <div class="row g-3">
        @if ($parrain)
          <div class="col-sm-4 col-lg-2">
            <label class="form-label" for="annee">Année scolaire <span class="text-danger" title="Obligatoire">*</span></label>
            <select class="form-select" id="annee" name="annee" required>
              @foreach (SessionParrainage::anneesScolaires($f['annee']) as $annee)
                <option value="{{ $annee }}" @selected($f['annee'] === $annee)>{{ $annee }}</option>
              @endforeach
            </select>
          </div>
          {{-- Natures d'appui : plusieurs possibles ; celles du parrain d'abord (cochées au premier affichage) --}}
          <div class="col-sm-8 col-lg-3">
            @include('parrainage.selection._filtre-multiple', [
              'nom' => 'natures',
              'label' => 'Nature d’appui',
              'options' => $natures->sortBy(fn ($n) => in_array($n->id, $f['natures_parrain'], true) ? 0 : 1)
                  ->mapWithKeys(fn ($n) => [$n->id => $n->libelle . (in_array($n->id, $f['natures_parrain'], true) ? ' (proposée par le parrain)' : '')])->all(),
              'valeurs' => $f['natures']->pluck('id')->all(),
              'tous' => 'À choisir (obligatoire)',
              'requis' => true,
              'erreur' => $errors->first('nature_id') ?: ($f['natures']->isEmpty() ? 'Obligatoire : cochez au moins une nature d’appui.' : null),
            ])
          </div>

          {{-- Zone d'intervention : choisie à l'extraction (toutes les régions par défaut) --}}
          <div class="col-md-6 col-lg-4">
            @include('parrainage.selection._filtre-localites', ['localites' => $localites, 'regions' => $f['regions'], 'provinces' => $f['provinces'], 'label' => 'Zone d’intervention'])
          </div>

          {{-- Nombre d'OEV demandé pour cet appui : les plus urgents parmi ceux qui correspondent aux filtres --}}
          {{-- Prérempli au premier affichage (10) ; choix rapides ou saisie libre, vide = tous --}}
          <div class="col-md-6 col-lg-3">
            <label class="form-label fw-semibold" for="nombre_oev">Nombre d’OEV</label>
            <input class="form-control form-control-sm" id="nombre_oev" name="nombre_oev" type="number" min="1" step="1" value="{{ $f['limite'] }}" placeholder="Tous">
            <div class="d-flex flex-wrap gap-1 mt-1" role="group" aria-label="Choix rapide du nombre d’OEV">
              @foreach ([10, 25, 50, 100, null] as $choix)
                <button class="btn btn-sm py-0 px-2 {{ $f['limite'] === $choix ? 'btn-primary' : 'btn-outline-secondary' }}" type="button" data-nombre-oev="{{ $choix }}"
                        @if ($f['limite'] === $choix) aria-pressed="true" @endif>{{ $choix ?? 'Tous' }}</button>
              @endforeach
            </div>
          </div>

          {{-- Autres critères à choix multiple : bloc pliable (déplié d'office si un critère est choisi) --}}
          @php
            $nbCriteres = count(array_filter([$f['sexe'], $f['statut'], $f['vulnerabilite'], $f['niveau_etude'], $f['handicap'], $f['age_min'], $f['age_max']], fn ($v) => $v !== null && $v !== []));
          @endphp
          <div class="col-12">
            <div class="bloc-repliable" data-repliable="parrain-criteres" @if (! $nbCriteres) data-replie @endif>
              <button class="bloc-repliable-titre" type="button" data-repliable-bouton aria-expanded="true">
                <i class="bi bi-chevron-down" aria-hidden="true"></i> Autres critères (sexe, statut, vulnérabilité, niveau, handicap, âge)
                @if ($nbCriteres)<span class="badge rounded-pill text-bg-primary">{{ $nbCriteres }}</span>@endif
              </button>
              <div class="row g-3" data-repliable-corps>
                <div class="col-6 col-md-3 col-lg-2">@include('parrainage.selection._filtre-multiple', ['nom' => 'sexe', 'label' => 'Sexe', 'options' => Oev::SEXES, 'valeurs' => $f['sexe']])</div>
                <div class="col-6 col-md-3 col-lg-3">@include('parrainage.selection._filtre-multiple', ['nom' => 'statut', 'label' => 'Statut OEV', 'options' => Oev::STATUTS, 'valeurs' => $f['statut'], 'equivalents' => ['orphelin_pere' => 'orphelin', 'orphelin_mere' => 'orphelin', 'orphelin_double' => 'orphelin']])</div>
                <div class="col-md-6 col-lg-3">@include('parrainage.selection._filtre-multiple', ['nom' => 'vulnerabilite', 'label' => 'Vulnérabilité', 'options' => Oev::vulnerabilites(), 'valeurs' => $f['vulnerabilite'], 'tous' => 'Toutes', 'equivalents' => ['orphelin' => 'orphelin', 'handicap' => 'handicap']])</div>
                <div class="col-6 col-md-3 col-lg-2">@include('parrainage.selection._filtre-multiple', ['nom' => 'niveau_etude', 'label' => 'Niveau d’étude', 'options' => Oev::NIVEAUX_ETUDE, 'valeurs' => $f['niveau_etude']])</div>
                <div class="col-6 col-md-3 col-lg-2">@include('parrainage.selection._filtre-multiple', ['nom' => 'handicap', 'label' => 'Handicap', 'options' => ['1' => 'Oui', '0' => 'Non'], 'valeurs' => $f['handicap'], 'equivalents' => ['1' => 'handicap', '0' => 'handicap']])</div>
                <div class="col-3 col-lg-1">
                  <label class="form-label" for="age_min">Âge min.</label>
                  <input class="form-control form-control-sm" id="age_min" name="age_min" type="number" min="0" max="25" value="{{ $f['age_min'] }}">
                </div>
                <div class="col-3 col-lg-1">
                  <label class="form-label" for="age_max">Âge max.</label>
                  <input class="form-control form-control-sm" id="age_max" name="age_max" type="number" min="0" max="25" value="{{ $f['age_max'] }}">
                </div>
              </div>
            </div>
          </div>

          {{-- Données à extraire : bloc pliable (plié par défaut, les données anonymisées étant cochées d'office) --}}
          <div class="col-12" data-hors-filtres>
            <div class="bloc-repliable" data-repliable="parrain-donnees" data-replie>
              <button class="bloc-repliable-titre" type="button" data-repliable-bouton aria-expanded="true">
                <i class="bi bi-chevron-down" aria-hidden="true"></i> Données à extraire
                <span class="small fw-normal text-muted" data-nb-donnees></span>
              </button>
              <div data-repliable-corps>
            <p class="small text-muted mb-2">Les initiales sont la première lettre du nom et du prénom (ex : « OA » pour OUEDRAOGO Awa).
              @unless ($central) Les données d’identité et du tuteur sont réservées au niveau central. @endunless</p>
            <div class="ext-donnees">
              @foreach ($groupesParrain as $groupe => $cles)
                <fieldset>
                  <legend>{{ $groupe }}</legend>
                  @foreach ($cles as $cle)
                    @php($identifiante = $donneesParrain[$cle][2])
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" id="d-{{ $cle }}" name="donnees[]" value="{{ $cle }}"
                             @checked(in_array($cle, $choisies, true) && ($central || ! $identifiante)) @disabled($identifiante && ! $central) @if ($identifiante) data-identite @endif>
                      <label class="form-check-label" for="d-{{ $cle }}">{{ $donneesParrain[$cle][0] }}</label>
                    </div>
                  @endforeach
                </fieldset>
              @endforeach
            </div>
              </div>
            </div>
          </div>

          @if ($central)
            <div class="col-12" data-confirmation-identite data-hors-filtres hidden>
              <div class="alert alert-warning small mb-0">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" id="confirmation_identite" name="confirmation_identite" value="1">
                  <label class="form-check-label" for="confirmation_identite">
                    Des données d’identité des enfants sont cochées. Je confirme qu’elles sont transmises dans le cadre d’une convention avec ce parrain. L’extraction sera tracée.
                  </label>
                </div>
              </div>
            </div>
          @endif

          {{-- La liste remise au parrain vaut toujours appui : les OEV ne sont plus proposés pour cette nature cette année
               (ni par l'État). Liste perdue : la retélécharger depuis « Listes remises » de la fiche du parrain. --}}
          <div class="col-12" data-hors-filtres>
            <div class="border rounded-3 p-3 {{ $f['natures']->isEmpty() ? 'border-warning' : 'border-primary-subtle' }}">
              <p class="fw-semibold mb-1">
                <i class="bi bi-gift me-1" aria-hidden="true"></i>
                Au téléchargement, ces {{ Montant::nombre($nombreListe) }} OEV sont enregistrés comme appuis de {{ $parrain->nom }}.
              </p>
              <p class="small text-muted mb-2">
                {{-- Plusieurs natures : un appui par OEV et par nature --}}
                @if ($f['natures']->count() > 1)
                  Un appui par OEV pour chacune des natures « {{ $f['natures']->pluck('libelle')->implode(' », « ') }} » {{ $f['annee'] }} : ces OEV ne seront plus proposés pour ces natures cette année, ni par un autre parrain, ni par l’État.
                @elseif ($f['natures']->isNotEmpty())
                  Appui « {{ $f['natures']->first()->libelle }} » {{ $f['annee'] }} : ces OEV ne seront plus proposés pour cette nature cette année, ni par un autre parrain, ni par l’État.
                @else
                  <span class="text-warning-emphasis fw-semibold">Choisissez la nature d’appui, puis appliquez les filtres : elle est obligatoire pour télécharger la liste.</span>
                @endif
              </p>
              <div class="col-sm-6 col-lg-3">
                <label class="form-label small" for="montant_appui">Montant par OEV{{ $f['natures']->count() > 1 ? ' et par nature' : '' }} (FCFA, facultatif)</label>
                <input class="form-control form-control-sm @error('montant_appui') is-invalid @enderror" id="montant_appui" name="montant_appui" type="text" inputmode="numeric" value="{{ old('montant_appui') }}" placeholder="Vide : appui en nature">
                @error('montant_appui')<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>
            </div>
          </div>
        @endif
      </div>

      @if ($parrain)
        {{-- Exports limités (mémoire du serveur) : le bouton est désactivé, avec l'explication, au-delà --}}
        @php($pdfTropGrand = $nombreListe > FichiersExtraction::PDF_LIGNES_MAX)
        <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mt-4"
             data-limite-export @if ($f['natures']->isEmpty()) data-sans-nature @endif data-lignes="{{ $nombreListe }}" data-cellules-max="{{ FichiersExtraction::CELLULES_MAX }}" data-lignes-max="{{ FichiersExtraction::LIGNES_MAX }}">
          <p class="small text-muted mb-0 me-auto" data-limite-message @unless ($pdfTropGrand) hidden @endunless>
            @if ($pdfTropGrand) PDF limité à {{ Montant::nombre(FichiersExtraction::PDF_LIGNES_MAX) }} lignes : exportez en Excel ou affinez les filtres. @endif
          </p>
          {{-- Filtres appliqués au clic ; le téléchargement attend qu'ils le soient (le fichier = l'aperçu) --}}
          <button class="btn btn-outline-primary btn-appliquer" type="submit" data-appliquer><i class="bi bi-funnel" aria-hidden="true"></i> Appliquer les filtres</button>
          <button class="btn btn-outline-primary" type="submit" formaction="{{ route('parrainage.liste-parrain.export') }}" name="format" value="pdf" data-apres-filtres @disabled($pdfTropGrand || $f['natures']->isEmpty())><i class="bi bi-filetype-pdf" aria-hidden="true"></i> PDF</button>
          <button class="btn btn-primary" type="submit" formaction="{{ route('parrainage.liste-parrain.export') }}" name="format" value="xlsx" data-export-excel data-apres-filtres @disabled($f['natures']->isEmpty())><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Excel</button>
        </div>
      @endif
    </form>

    @if ($parrain)
      <section class="panel mt-3">
        <div class="panel-header">
          <div>
            <h2 class="h5 mb-1 section-title">
              <i class="bi bi-eye" aria-hidden="true"></i><span>Aperçu</span>
              <span class="badge rounded-pill text-bg-light border ms-1">{{ Montant::nombre($nombreListe) }}</span>
            </h2>
            <p class="small text-muted mb-0">
              @if ($f['limite'])
                <strong>{{ Montant::nombre($nombreListe) }} OEV retenus</strong> (les plus urgents) sur {{ Montant::nombre($nombreCorrespondants) }} correspondant aux filtres.
              @else
                Les plus urgents d’abord.
              @endif
              {{ $nombreListe > 10 ? '10 premiers affichés. ' : '' }}Les noms ne figurent dans le fichier que si les données d’identité sont cochées.
            </p>
          </div>
        </div>
        {{-- Même présentation que les autres listes ; la ligne ouvre la fiche de l'OEV dans un nouvel onglet (les filtres restent) --}}
        <div class="table-responsive">
          <table class="table align-middle mb-0 oev-liste">
            <thead>
              <tr>
                <th scope="col">OEV</th>
                <th scope="col">Localité</th>
                <th scope="col">Cycle ou filière</th>
                <th scope="col" class="text-end">Besoin estimé</th>
                <th scope="col">Urgence</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($apercu as $oev)
                {{-- Forme courte de @php : un bloc @php après les @php(...) du fichier casserait la compilation --}}
                @php([$urgence, $couleurUrgence] = \App\Services\Parrainage\ScoreBesoin::niveau((int) $oev->score_besoin))
                <tr data-href="{{ route('oevs.show', $oev) }}">
                  <td>@include('parrainage._oev', ['oev' => $oev, 'detail' => '· ' . $oev->age() . ' ans', 'nouvelOnglet' => true])</td>
                  <td class="small">{{ $oev->commune?->nom ?? '—' }}@if ($oev->province) <span class="text-muted">· {{ $oev->province->nom }}</span>@endif</td>
                  <td class="small">{{ $donneesParrain['cycle'][1]($oev) ?: '—' }}</td>
                  <td class="text-end fw-semibold text-nowrap">{{ Montant::fcfa((int) $oev->besoin_estime) }}</td>
                  <td><span class="badge rounded-pill text-bg-{{ $couleurUrgence }}">{{ $urgence }}</span></td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-center text-muted py-3">Aucun OEV ne correspond à ces filtres.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </section>
    @endif
</div>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce }}">
  // Aperçu : la ligne ouvre la fiche de l'OEV dans un nouvel onglet (les filtres de la page restent)
  document.querySelectorAll('.oev-liste tr[data-href]').forEach(function (ligne) {
    ligne.addEventListener('click', function (e) {
      if (e.target.closest('a, button, form, input')) { return; }
      window.open(ligne.dataset.href, '_blank');
    });
  });

  document.addEventListener('DOMContentLoaded', function () {
    var formulaire = document.getElementById('formParrain');
    if (!formulaire) return;

    // Filtres appliqués au clic sur « Appliquer les filtres » (voir main.js). Nombre d'OEV : les choix rapides
    // remplissent le champ (le bouton s'allume). Entrée dans un champ applique les filtres (sans quoi le premier
    // bouton, « PDF », lancerait le téléchargement).
    var bouton = formulaire.querySelector('[data-appliquer]');
    formulaire.querySelectorAll('[data-nombre-oev]').forEach(function (choix) {
      choix.addEventListener('click', function () {
        var champ = formulaire.querySelector('#nombre_oev');
        champ.value = choix.dataset.nombreOev;
        champ.dispatchEvent(new Event('input', { bubbles: true }));
        formulaire.querySelectorAll('[data-nombre-oev]').forEach(function (b) {
          var actif = b === choix;
          b.classList.toggle('btn-primary', actif);
          b.classList.toggle('btn-outline-secondary', !actif);
          b.setAttribute('aria-pressed', actif ? 'true' : 'false');
        });
      });
    });
    formulaire.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); bouton.click(); }
    });

    // Nature d'appui obligatoire : le signalement disparaît dès qu'une nature est cochée, revient si toutes sont décochées
    var naturesCases = formulaire.querySelectorAll('input[name="natures[]"]');
    var naturesBouton = formulaire.querySelector('#m-natures');
    var naturesErreur = naturesBouton ? naturesBouton.closest('[data-multi]').parentElement.querySelector('[data-multi-erreur]') : null;
    if (naturesErreur) {
      var majNatures = function () {
        var aucune = !formulaire.querySelector('input[name="natures[]"]:checked');
        naturesBouton.classList.toggle('is-invalid', aucune);
        naturesErreur.classList.toggle('d-block', aucune);
        if (aucune) { naturesErreur.textContent = 'Obligatoire : cochez au moins une nature d’appui.'; }
      };
      naturesCases.forEach(function (c) { c.addEventListener('change', majNatures); });
    }

    // Localité : les provinces d'une région ne se choisissent qu'une fois la région cochée
    formulaire.querySelectorAll('[data-region]').forEach(function (bloc) {
      var region = bloc.querySelector('[data-region-case]');
      var provinces = bloc.querySelector('[data-provinces]');
      region.addEventListener('change', function () {
        provinces.hidden = !region.checked;
        provinces.querySelectorAll('input').forEach(function (c) { c.disabled = !region.checked; if (!region.checked) { c.checked = false; } });
      });
    });

    // Confirmation demandée dès qu'une donnée d'identité est cochée ; nombre de données cochées dans le titre du bloc
    var confirmation = formulaire.querySelector('[data-confirmation-identite]');
    var nbDonnees = formulaire.querySelector('[data-nb-donnees]');
    var maj = function () {
      if (nbDonnees) { nbDonnees.textContent = '(' + formulaire.querySelectorAll('input[name="donnees[]"]:checked').length + ' cochée(s))'; }
      if (!confirmation) return;
      confirmation.hidden = !formulaire.querySelector('input[data-identite]:checked');
    };
    formulaire.addEventListener('change', maj);
    maj();

    // Export Excel limité en cellules (lignes × données cochées) : bouton désactivé au-delà, avec l'explication
    var limite = formulaire.querySelector('[data-limite-export]');
    if (limite) {
      var excel = limite.querySelector('[data-export-excel]');
      var message = limite.querySelector('[data-limite-message]');
      var messagePdf = message.textContent.trim();
      var lignes = +limite.dataset.lignes;
      var nombre = function (n) { return n.toLocaleString('fr-FR'); };
      var verifier = function () {
        var colonnes = Math.max(1, formulaire.querySelectorAll('input[name="donnees[]"]:checked').length);
        var max = Math.min(+limite.dataset.lignesMax, Math.floor(+limite.dataset.cellulesMax / colonnes));
        var tropGrand = lignes > max;
        // Sans nature d'appui, ou filtres modifiés mais pas encore appliqués : téléchargement en attente
        excel.disabled = tropGrand || limite.hasAttribute('data-sans-nature') || formulaire.classList.contains('filtres-modifies');
        var texte = tropGrand
          ? 'Excel limité à ' + nombre(max) + ' lignes avec ' + colonnes + ' donnée(s) cochée(s) (' + nombre(lignes) + ' OEV) : affinez les filtres ou cochez moins de données.'
          : '';
        message.textContent = [messagePdf, texte].filter(Boolean).join(' ');
        message.hidden = !message.textContent;
      };
      formulaire.addEventListener('change', verifier);
      verifier();
    }
  });
</script>
@endpush
