@extends('layouts.app')

@use('App\Models\Oev')
@use('App\Http\Controllers\ExtractionController')
@use('App\Services\Parrainage\FichiersExtraction')

@section('title', 'Filtrage et extraction | OEV')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
<style nonce="{{ $cspNonce }}">
  .ext-groupe { border: 1px solid var(--admin-border); border-radius: 14px; padding: 1rem; background: var(--admin-surface-soft); height: 100%; }
  .ext-groupe-titre { display: flex; align-items: center; gap: .5rem; font-weight: 700; font-size: .9rem; margin-bottom: .75rem; }
  .ext-groupe-titre i { color: var(--admin-primary); }
  .ext-groupe .form-label { color: var(--admin-muted); font-size: .875rem; font-weight: 600; margin-bottom: .25rem; }
  /* Listes de localités (composant partagé) à la même taille que les autres filtres */
  .ext-groupe [data-localite] { padding: .25rem 2rem .25rem .5rem; font-size: .875rem; border-radius: var(--bs-border-radius-sm); }
  .ext-groupe [data-localite] + .invalid-feedback { display: none; }
  .form-select.is-filtre, .form-control.is-filtre { border-color: var(--admin-primary); box-shadow: 0 0 0 2px color-mix(in srgb, var(--admin-primary) 15%, transparent); }
  .ext-multi-menu { min-width: 100%; max-height: 18rem; overflow-y: auto; }
  .ext-multi-menu .form-check-label { white-space: normal; }
  .ext-actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
  .ext-stat { display: flex; align-items: center; gap: .75rem; padding: .85rem 1rem; border-radius: 14px; border: 1px solid var(--admin-border); background: var(--admin-surface); height: 100%; }
  .ext-stat i { font-size: 1.3rem; color: var(--admin-primary); }
  .ext-stat strong { font-size: 1.35rem; line-height: 1; display: block; }
  .ext-stat span { font-size: .78rem; color: var(--admin-muted); font-weight: 600; }
</style>
@endpush

@php
  $f = $filtres;
  $ouiNon = ['1' => 'Oui', '0' => 'Non'];
  $requeteActuelle = request()->query();
  $stats = [
    ['bi-people', 'Dossiers trouvés', $synthese->total ?? 0],
    ['bi-gender-female', 'Filles', $synthese->filles ?? 0],
    ['bi-gender-male', 'Garçons', $synthese->garcons ?? 0],
    ['bi-person-dash', 'Orphelins', $synthese->orphelins ?? 0],
    ['bi-backpack', 'Scolarisés', $synthese->scolarises ?? 0],
    ['bi-universal-access', 'En situation de handicap', $synthese->handicap ?? 0],
  ];
@endphp

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-funnel" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Contrôle</p>
        <h1 class="h3 mb-1">Filtrage et extraction</h1>
      </div>
    </div>
    <div class="heading-actions">
      <button class="btn btn-success" type="button" data-bs-toggle="modal" data-bs-target="#extraireModal" @disabled(! ($synthese->total ?? 0))>
        <i class="bi bi-download" aria-hidden="true"></i> Extraire ({{ $synthese->total ?? 0 }})
      </button>
    </div>
  </div>

  <form class="panel mt-3" method="GET" action="{{ route('extraction.index') }}" id="formFiltres">
    {{-- Recherche, tri et actions --}}
    <div class="row g-2 align-items-end">
      <div class="col-lg-5">
        <label class="form-label small fw-semibold mb-1" for="f-q">Recherche libre</label>
        <div class="oev-recherche">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input class="form-control {{ $f['q'] ? 'is-filtre' : '' }}" id="f-q" name="q" type="search" value="{{ $f['q'] }}" placeholder="Code OEV, n° de dossier, nom, parent, tuteur, établissement, localité…">
        </div>
      </div>
      <div class="col-sm-6 col-lg-3">@include('extraction._filtre', ['nom' => 'tri', 'label' => 'Trier par', 'options' => ExtractionController::TRIS, 'valeur' => $f['tri'] === 'recent' ? null : $f['tri'], 'tous' => ExtractionController::TRIS['recent']])</div>
      <div class="col-sm-6 col-lg-4">
        <div class="ext-actions justify-content-lg-end">
          <button class="btn btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#criteres" aria-expanded="{{ $nbFiltres ? 'true' : 'false' }}" aria-controls="criteres">
            <i class="bi bi-sliders" aria-hidden="true"></i> Critères @if ($nbFiltres)<span class="badge rounded-pill text-bg-primary ms-1">{{ $nbFiltres }}</span>@endif
          </button>
          {{-- Filtres appliqués automatiquement (bouton gardé sans JavaScript) --}}
          <noscript><button class="btn btn-primary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Filtrer</button></noscript>
          @if ($nbFiltres)
            <a class="btn btn-link px-1" href="{{ route('extraction.index') }}">Réinitialiser</a>
          @endif
        </div>
      </div>
    </div>

    {{-- Critères détaillés --}}
    <div class="collapse {{ $nbFiltres ? 'show' : '' }}" id="criteres">
      <div class="row g-3 mt-1">
        <div class="col-xl-6">
          <div class="ext-groupe">
            <div class="ext-groupe-titre"><i class="bi bi-geo-alt" aria-hidden="true"></i> Localité</div>
            @include('partials.localite-selects', [
              'localites' => $localites,
              'requis' => false,
              'valeurs' => ['region_id' => $f['region_id'], 'province_id' => $f['province_id'], 'commune_id' => $f['commune_id']],
              'colonnes' => ['region_id' => 'col-md-4', 'province_id' => 'col-md-4', 'commune_id' => 'col-md-4'],
            ])
          </div>
        </div>

        <div class="col-xl-6">
          <div class="ext-groupe">
            <div class="ext-groupe-titre"><i class="bi bi-folder2-open" aria-hidden="true"></i> Dossier</div>
            <div class="row g-2">
              <div class="col-sm-6">@include('extraction._filtre-multiple', ['nom' => 'statut_dossier', 'label' => 'État du dossier', 'options' => Oev::ETATS, 'valeurs' => $f['statut_dossier']])</div>
              <div class="col-sm-6">@include('extraction._filtre-multiple', ['nom' => 'statut', 'label' => 'Statut OEV', 'options' => Oev::STATUTS, 'valeurs' => $f['statut']])</div>
              <div class="col-sm-4">@include('extraction._filtre', ['nom' => 'date_champ', 'label' => 'Période sur', 'options' => ExtractionController::DATES, 'valeur' => $f['date_champ'] === 'integre_at' ? null : $f['date_champ'], 'tous' => ExtractionController::DATES['integre_at']])</div>
              <div class="col-6 col-sm-4">
                <label class="form-label small fw-semibold mb-1" for="f-date_du">Du</label>
                <input class="form-control form-control-sm {{ $f['date_du'] ? 'is-filtre' : '' }}" id="f-date_du" name="date_du" type="date" value="{{ $f['date_du'] }}">
              </div>
              <div class="col-6 col-sm-4">
                <label class="form-label small fw-semibold mb-1" for="f-date_au">Au</label>
                <input class="form-control form-control-sm {{ $f['date_au'] ? 'is-filtre' : '' }}" id="f-date_au" name="date_au" type="date" value="{{ $f['date_au'] }}">
              </div>
            </div>
          </div>
        </div>

        <div class="col-xl-6">
          <div class="ext-groupe">
            <div class="ext-groupe-titre"><i class="bi bi-person" aria-hidden="true"></i> Enfant</div>
            <div class="row g-2">
              <div class="col-sm-4">@include('extraction._filtre-multiple', ['nom' => 'sexe', 'label' => 'Sexe', 'options' => Oev::SEXES, 'valeurs' => $f['sexe']])</div>
              <div class="col-6 col-sm-4">
                <label class="form-label small fw-semibold mb-1" for="f-age_min">Âge minimum</label>
                <input class="form-control form-control-sm {{ $f['age_min'] !== null ? 'is-filtre' : '' }}" id="f-age_min" name="age_min" type="number" min="0" max="25" value="{{ $f['age_min'] }}" placeholder="ans">
              </div>
              <div class="col-6 col-sm-4">
                <label class="form-label small fw-semibold mb-1" for="f-age_max">Âge maximum</label>
                <input class="form-control form-control-sm {{ $f['age_max'] !== null ? 'is-filtre' : '' }}" id="f-age_max" name="age_max" type="number" min="0" max="25" value="{{ $f['age_max'] }}" placeholder="ans">
              </div>
              <div class="col-sm-6">@include('extraction._filtre-multiple', ['nom' => 'groupe_population', 'label' => 'Groupe de population', 'options' => Oev::groupesPopulation(), 'valeurs' => $f['groupe_population']])</div>
              <div class="col-sm-6">@include('extraction._filtre-multiple', ['nom' => 'a_acte_naissance', 'label' => 'Acte de naissance', 'options' => $ouiNon, 'valeurs' => $f['a_acte_naissance']])</div>
              <div class="col-sm-6">@include('extraction._filtre-multiple', ['nom' => 'lieu_de_vie', 'label' => 'Lieu de vie', 'options' => Oev::lieuxDeVie(), 'valeurs' => $f['lieu_de_vie']])</div>
              <div class="col-sm-6">@include('extraction._filtre-multiple', ['nom' => 'vulnerabilite', 'label' => 'Situation de vulnérabilité', 'options' => Oev::vulnerabilites(), 'valeurs' => $f['vulnerabilite'], 'tous' => 'Toutes'])</div>
              <div class="col-sm-4">@include('extraction._filtre-multiple', ['nom' => 'handicap', 'label' => 'Handicap', 'options' => $ouiNon, 'valeurs' => $f['handicap']])</div>
              <div class="col-sm-4">@include('extraction._filtre-multiple', ['nom' => 'type_handicap', 'label' => 'Type de handicap', 'options' => Oev::TYPES_HANDICAP, 'valeurs' => $f['type_handicap']])</div>
              <div class="col-sm-4">@include('extraction._filtre-multiple', ['nom' => 'maladie_chronique', 'label' => 'Maladie', 'options' => $ouiNon, 'valeurs' => $f['maladie_chronique']])</div>
            </div>
          </div>
        </div>

        <div class="col-xl-6">
          <div class="ext-groupe">
            <div class="ext-groupe-titre"><i class="bi bi-people" aria-hidden="true"></i> Parents, tuteur et ménage</div>
            <div class="row g-2">
              <div class="col-sm-6">@include('extraction._filtre-multiple', ['nom' => 'mere_vivante', 'label' => 'Mère vivante', 'options' => Oev::PARENT_VIVANT, 'valeurs' => $f['mere_vivante']])</div>
              <div class="col-sm-6">@include('extraction._filtre-multiple', ['nom' => 'pere_vivant', 'label' => 'Père vivant', 'options' => Oev::PARENT_VIVANT, 'valeurs' => $f['pere_vivant']])</div>
              <div class="col-sm-6">@include('extraction._filtre-multiple', ['nom' => 'tuteur_lien', 'label' => 'Qui s’occupe de l’enfant', 'options' => Oev::liensTuteur(), 'valeurs' => $f['tuteur_lien']])</div>
              <div class="col-sm-3">@include('extraction._filtre-multiple', ['nom' => 'tuteur_a_cnib', 'label' => 'Tuteur avec CNIB', 'options' => $ouiNon, 'valeurs' => $f['tuteur_a_cnib']])</div>
              <div class="col-sm-3">@include('extraction._filtre-multiple', ['nom' => 'tuteur_pret_continuer', 'label' => 'Prêt à continuer', 'options' => $ouiNon, 'valeurs' => $f['tuteur_pret_continuer']])</div>
              <div class="col-sm-4">@include('extraction._filtre-multiple', ['nom' => 'source_revenu', 'label' => 'Source de revenu', 'options' => Oev::SOURCES_REVENU, 'valeurs' => $f['source_revenu'], 'tous' => 'Toutes'])</div>
              <div class="col-sm-4">@include('extraction._filtre-multiple', ['nom' => 'niveau_revenu', 'label' => 'Niveau de revenu', 'options' => Oev::NIVEAUX, 'valeurs' => $f['niveau_revenu']])</div>
              <div class="col-sm-4">@include('extraction._filtre-multiple', ['nom' => 'logement', 'label' => 'Logement', 'options' => Oev::LOGEMENTS, 'valeurs' => $f['logement']])</div>
            </div>
          </div>
        </div>

        <div class="col-12">
          <div class="ext-groupe">
            <div class="ext-groupe-titre"><i class="bi bi-mortarboard" aria-hidden="true"></i> Scolarité et formation</div>
            <div class="row g-2">
              <div class="col-sm-6 col-lg-4">@include('extraction._filtre-multiple', ['nom' => 'situation_scolaire', 'label' => 'Situation scolaire', 'options' => Oev::SITUATIONS_SCOLAIRES, 'valeurs' => $f['situation_scolaire'], 'tous' => 'Toutes'])</div>
              <div class="col-sm-6 col-lg-4">@include('extraction._filtre-multiple', ['nom' => 'niveau_etude', 'label' => 'Niveau d’étude', 'options' => Oev::NIVEAUX_ETUDE, 'valeurs' => $f['niveau_etude']])</div>
              <div class="col-sm-6 col-lg-4">@include('extraction._filtre-multiple', ['nom' => 'classe', 'label' => 'Classe actuelle', 'options' => Oev::toutesLesClasses(), 'valeurs' => $f['classe'], 'tous' => 'Toutes'])</div>
              <div class="col-sm-6 col-lg-4">@include('extraction._filtre-multiple', ['nom' => 'systeme_educatif', 'label' => 'Système éducatif', 'options' => Oev::SYSTEMES_EDUCATIFS, 'valeurs' => $f['systeme_educatif']])</div>
              <div class="col-sm-6 col-lg-4">@include('extraction._filtre-multiple', ['nom' => 'type_etablissement', 'label' => 'Établissement', 'options' => Oev::TYPES_ETABLISSEMENT, 'valeurs' => $f['type_etablissement']])</div>
              <div class="col-sm-6 col-lg-4">@include('extraction._filtre-multiple', ['nom' => 'appreciation', 'label' => 'Appréciation (année précédente)', 'options' => Oev::APPRECIATIONS, 'valeurs' => $f['appreciation'], 'tous' => 'Toutes'])</div>
              <div class="col-sm-6 col-lg-4">@include('extraction._filtre-multiple', ['nom' => 'performance_scolaire', 'label' => 'Performances', 'options' => Oev::PERFORMANCES_SCOLAIRES, 'valeurs' => $f['performance_scolaire'], 'tous' => 'Toutes'])</div>
              <div class="col-sm-6 col-lg-4">@include('extraction._filtre-multiple', ['nom' => 'formation_professionnelle', 'label' => 'Formation professionnelle', 'options' => $ouiNon, 'valeurs' => $f['formation_professionnelle']])</div>
            </div>
          </div>
        </div>
      </div>

      <div class="ext-actions justify-content-end mt-3">
        <span class="small text-muted me-auto"><i class="bi bi-lightning-charge me-1" aria-hidden="true"></i>Les filtres s’appliquent automatiquement ; dans une liste, cochez une ou plusieurs valeurs.</span>
        @if ($nbFiltres)<a class="btn btn-link" href="{{ route('extraction.index') }}">Réinitialiser les filtres</a>@endif
      </div>
    </div>
  </form>

  {{-- Synthèse du résultat --}}
  <section class="row g-3 mt-1" aria-label="Synthèse du résultat">
    @foreach ($stats as [$icone, $libelle, $valeur])
      <div class="col-6 col-md-4 col-xxl-2">
        <div class="ext-stat"><i class="bi {{ $icone }}" aria-hidden="true"></i><div><strong>{{ $valeur }}</strong><span>{{ $libelle }}</span></div></div>
      </div>
    @endforeach
  </section>

  {{-- Résultats --}}
  <section class="panel mt-3">
    @if ($oevs->isEmpty())
      <div class="oev-vide">
        <div class="oev-vide-icone"><i class="bi bi-search" aria-hidden="true"></i></div>
        <h3 class="h5">Aucun dossier ne correspond à ces critères</h3>
        <p class="text-muted mb-0">Retirez ou assouplissez certains filtres.</p>
      </div>
    @else
      <div class="table-responsive">
        <table class="table align-middle mb-0 oev-liste">
          <thead>
            {{-- Colonnes regroupées (référence et âge sous le nom, état sous le statut) : pas de défilement horizontal --}}
            <tr>
              <th>Enfant</th><th>Statut et dossier</th>
              <th class="d-none d-lg-table-cell">Localité</th><th class="d-none d-xl-table-cell">Scolarité</th>
              <th class="text-end"><span class="visually-hidden">Ouvrir</span></th>
            </tr>
          </thead>
          <tbody>
            @foreach ($oevs as $oev)
              <tr data-href="{{ route('oevs.show', $oev) }}">
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <span class="oev-avatar oev-avatar--{{ $oev->sexe }}" aria-hidden="true">{{ $oev->initiales() }}</span>
                    <span>
                      <span class="oev-nom d-block">{{ $oev->nom }} <span class="fw-normal">{{ $oev->prenom }}</span></span>
                      <span class="small text-muted"><a class="oev-code {{ $oev->code ? '' : 'oev-code--dossier' }} text-decoration-none me-1" href="{{ route('oevs.show', $oev) }}">{{ $oev->reference() }}</a>· {{ $oev->age() }} ans</span>
                    </span>
                  </div>
                </td>
                <td>
                  <span class="oev-statut oev-statut--{{ $oev->statut }}">{{ $oev->libelle('statut', Oev::STATUTS) }}</span>
                  <span class="d-block mt-1"><span class="badge rounded-pill text-bg-{{ $oev->couleurEtat() }}">{{ $oev->libelleEtat() }}</span></span>
                </td>
                <td class="d-none d-lg-table-cell small" title="{{ $oev->localiteComplete() }}">{{ $oev->commune?->nom }} <span class="text-muted">· {{ $oev->province?->nom }}</span></td>
                <td class="d-none d-xl-table-cell small">
                  {{ $oev->situation_scolaire ? $oev->libelle('situation_scolaire', Oev::SITUATIONS_SCOLAIRES) : '—' }}
                  @if ($oev->classe)<span class="text-muted">· {{ Oev::toutesLesClasses()[$oev->classe] ?? $oev->classe }}</span>@endif
                </td>
                <td class="text-end"><span class="oev-ouvrir"><i class="bi bi-chevron-right" aria-hidden="true"></i></span></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
        <small class="text-muted">Dossiers {{ $oevs->firstItem() }} à {{ $oevs->lastItem() }} sur {{ $oevs->total() }}</small>
        {{ $oevs->links() }}
      </div>
    @endif
  </section>
</div>

{{-- Extraction : choix des données à faire figurer, puis Excel ou PDF (avec les filtres de la recherche) --}}
<div class="modal fade" id="extraireModal" tabindex="-1" aria-labelledby="extraireModalTitre" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      {{-- Exports limités (mémoire du serveur) : boutons désactivés, avec l'explication, au-delà --}}
      <form class="modal-formulaire" method="GET" action="{{ route('extraction.export') }}" id="formExtraction"
            data-lignes="{{ (int) ($synthese->total ?? 0) }}" data-pdf-max="{{ FichiersExtraction::PDF_LIGNES_MAX }}"
            data-cellules-max="{{ FichiersExtraction::CELLULES_MAX }}" data-lignes-max="{{ FichiersExtraction::LIGNES_MAX }}">
        @foreach ($requeteActuelle as $cle => $valeur)
          @continue(in_array($cle, ['page', 'colonnes', 'format'], true))
          @foreach ((array) $valeur as $element)
            <input type="hidden" name="{{ is_array($valeur) ? $cle . '[]' : $cle }}" value="{{ $element }}">
          @endforeach
        @endforeach
        <div class="modal-header">
          <h2 class="modal-title h5" id="extraireModalTitre"><i class="bi bi-download me-1" aria-hidden="true"></i> Extraire {{ $synthese->total ?? 0 }} dossier(s)</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <span class="fw-semibold">Cochez les données à afficher</span>
            <span class="d-flex gap-2">
              <button class="btn btn-outline-secondary btn-sm" type="button" data-cocher="tout">Tout cocher</button>
              <button class="btn btn-outline-secondary btn-sm" type="button" data-cocher="rien">Tout décocher</button>
            </span>
          </div>
          <div class="row g-3">
            @foreach ($groupesColonnes as $groupe => $libelles)
              <div class="col-sm-6 col-lg-4">
                <fieldset class="ext-groupe" data-groupe-colonnes>
                  <legend class="ext-groupe-titre mb-2 w-100 d-flex justify-content-between">
                    <span>{{ $groupe }}</span>
                    <button class="btn btn-link btn-sm p-0" type="button" data-cocher-groupe>Tout</button>
                  </legend>
                  @foreach ($libelles as $libelle)
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="colonnes[]" value="{{ $libelle }}" id="col-{{ $loop->parent->index }}-{{ $loop->index }}"
                             @checked(in_array($libelle, ExtractionController::COLONNES_PAR_DEFAUT, true))>
                      <label class="form-check-label" for="col-{{ $loop->parent->index }}-{{ $loop->index }}">{{ $libelle }}</label>
                    </div>
                  @endforeach
                </fieldset>
              </div>
            @endforeach
          </div>
        </div>
        <div class="modal-footer">
          <span class="small text-muted me-auto"><span data-nb-colonnes></span> <span class="d-block text-danger" data-limite-message hidden></span></span>
          <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Annuler</button>
          <button class="btn btn-outline-danger" type="submit" name="format" value="pdf"><i class="bi bi-filetype-pdf" aria-hidden="true"></i> PDF</button>
          <button class="btn btn-success" type="submit" name="format" value="xlsx"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Excel</button>
        </div>
      </form>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce }}">
  document.querySelectorAll('.oev-liste tr[data-href]').forEach(function (ligne) {
    ligne.addEventListener('click', function (e) {
      if (e.target.closest('a')) { return; }
      if (e.ctrlKey || e.metaKey) { window.open(ligne.dataset.href, '_blank'); } else { window.location = ligne.dataset.href; }
    });
  });
  // Fenêtre d'extraction : cocher / décocher tout ou un groupe, nombre de données choisies
  (function () {
    var formulaire = document.getElementById('formExtraction');
    if (!formulaire) { return; }
    var cases = formulaire.querySelectorAll('input[name="colonnes[]"]');
    var compteur = formulaire.querySelector('[data-nb-colonnes]');
    var pdf = formulaire.querySelector('button[value="pdf"]');
    var excel = formulaire.querySelector('button[value="xlsx"]');
    var message = formulaire.querySelector('[data-limite-message]');
    var lignes = +formulaire.dataset.lignes;
    var nombre = function (v) { return v.toLocaleString('fr-FR'); };
    var maj = function () {
      var n = formulaire.querySelectorAll('input[name="colonnes[]"]:checked').length;
      compteur.textContent = n + ' donnée(s) choisie(s)';
      // Limites des exports : PDF en lignes, Excel en cellules (lignes × données cochées)
      var excelMax = Math.min(+formulaire.dataset.lignesMax, Math.floor(+formulaire.dataset.cellulesMax / Math.max(1, n)));
      var pdfTrop = lignes > +formulaire.dataset.pdfMax;
      var excelTrop = lignes > excelMax;
      pdf.disabled = n === 0 || pdfTrop;
      excel.disabled = n === 0 || excelTrop;
      var textes = [];
      if (pdfTrop) { textes.push('PDF limité à ' + nombre(+formulaire.dataset.pdfMax) + ' lignes.'); }
      if (excelTrop) { textes.push('Excel limité à ' + nombre(excelMax) + ' lignes avec ' + n + ' donnée(s) cochée(s).'); }
      if (textes.length) { textes.push(nombre(lignes) + ' dossiers : affinez les filtres' + (excelTrop ? ' ou cochez moins de données.' : '.')); }
      message.textContent = textes.join(' ');
      message.hidden = !textes.length;
    };
    formulaire.querySelectorAll('[data-cocher]').forEach(function (b) {
      b.addEventListener('click', function () { cases.forEach(function (c) { c.checked = b.dataset.cocher === 'tout'; }); maj(); });
    });
    formulaire.querySelectorAll('[data-cocher-groupe]').forEach(function (b) {
      b.addEventListener('click', function () {
        var groupe = b.closest('[data-groupe-colonnes]').querySelectorAll('input[type="checkbox"]');
        var toutCoche = Array.prototype.every.call(groupe, function (c) { return c.checked; });
        groupe.forEach(function (c) { c.checked = !toutCoche; });
        maj();
      });
    });
    formulaire.addEventListener('change', maj);
    maj();
  })();
  // Filtres appliqués automatiquement : listes simples aussitôt, listes à cocher à leur fermeture,
  // saisies (recherche, âges, dates) après une courte pause. La position de la page est retrouvée au rechargement.
  (function () {
    var filtres = document.getElementById('formFiltres');
    var CLE = 'extraction-retour';
    try {
      var retour = JSON.parse(sessionStorage.getItem(CLE) || 'null');
      sessionStorage.removeItem(CLE);
      if (retour) {
        window.scrollTo(0, retour.y || 0);
        var champ = retour.champ && document.getElementById(retour.champ);
        if (champ) {
          champ.focus({ preventScroll: true });
          if (champ.setSelectionRange && champ.type === 'search') { champ.setSelectionRange(champ.value.length, champ.value.length); }
        }
      }
    } catch (e) {}
    var minuterie;
    var appliquer = function (declencheur) {
      clearTimeout(minuterie);
      try { sessionStorage.setItem(CLE, JSON.stringify({ y: window.scrollY, champ: declencheur && declencheur.id })); } catch (e) {}
      filtres.requestSubmit ? filtres.requestSubmit() : filtres.submit();
    };
    filtres.addEventListener('change', function (e) {
      var multi = e.target.closest('[data-multi]');
      if (multi) { multi.dataset.modifie = '1'; return; }
      if (e.target.tagName === 'SELECT') { appliquer(e.target); }
      else if (e.target.type === 'date') { appliquer(e.target); }
    });
    filtres.addEventListener('input', function (e) {
      if (!e.target.matches('input[type="search"], input[type="number"]')) { return; }
      clearTimeout(minuterie);
      minuterie = setTimeout(function () { appliquer(e.target); }, 700);
    });
    filtres.querySelectorAll('[data-multi]').forEach(function (liste) {
      liste.addEventListener('hidden.bs.dropdown', function () {
        if (liste.dataset.modifie) { appliquer(liste.querySelector('[data-bs-toggle]')); }
      });
    });
    // URL plus lisible : les filtres laissés vides ne sont pas envoyés
    filtres.addEventListener('submit', function () {
      this.querySelectorAll('input, select').forEach(function (champ) { if (!champ.value) { champ.disabled = true; } });
    });
  })();
</script>
@endpush
