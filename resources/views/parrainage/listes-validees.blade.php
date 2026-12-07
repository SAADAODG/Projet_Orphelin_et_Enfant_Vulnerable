@extends('layouts.app')
@use('App\Models\Ecole')
@use('App\Models\Oev')
@use('App\Models\SessionParrainage')
@use('App\Support\Montant')

@section('title', 'Listes validées | ' . $siteSetting->structure_nom)

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
@endpush

@php
  $lien = fn (array $changement) => route('parrainage.listes-validees', array_filter(array_merge(
      ['session' => $session?->id, 'probleme' => $probleme, 'q' => $recherche], $changement), fn ($v) => $v !== null && $v !== ''));
  $cartes = [
    ['cle' => null, 'label' => 'OEV retenus', 'valeur' => $compteurs['total'], 'icone' => 'bi-people', 'style' => '', 'aide' => ''],
    ['cle' => 'etablissement', 'label' => 'OEV sans établissement', 'valeur' => $compteurs['etablissement'], 'icone' => 'bi-building-exclamation', 'style' => $compteurs['etablissement'] ? 'oev-stat--danger' : 'oev-stat--success', 'aide' => ''],
    ['cle' => 'rib', 'label' => 'Établissements sans RIB', 'valeur' => $compteurs['rib'], 'icone' => 'bi-bank', 'style' => $compteurs['rib'] ? 'oev-stat--warning' : 'oev-stat--success', 'aide' => ''],
    ['cle' => 'cheque', 'label' => 'Payés par chèque trésor', 'valeur' => $compteurs['cheque'], 'icone' => 'bi-receipt', 'style' => 'oev-stat--info', 'aide' => ''],
  ];
@endphp

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-list-check" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Parrainage</p>
        <h1 class="h3 mb-1">Listes validées</h1>
        <p class="text-muted mb-0">OEV retenus de votre zone sur la liste définitive de chaque session. Avant le paiement, complétez l’établissement des OEV et le RIB des établissements (ou le chèque trésor).</p>
      </div>
    </div>
  </div>

  @if (! $session)
    <section class="panel mt-3">
      <div class="oev-vide">
        <div class="oev-vide-icone"><i class="bi bi-list-check" aria-hidden="true"></i></div>
        <h2 class="h5">Aucune liste validée pour le moment</h2>
        <p class="text-muted mb-0">Une session apparaît ici dès que le niveau central a validé sa liste définitive, si elle retient des OEV de votre zone.</p>
      </div>
    </section>
  @else
    <form class="d-flex flex-wrap gap-2 align-items-center mt-3" method="GET" action="{{ route('parrainage.listes-validees') }}">
      <label class="form-label mb-0 fw-semibold" for="session">Session</label>
      <select class="form-select form-select-sm w-auto" id="session" name="session">
        @foreach ($sessions as $s)
          <option value="{{ $s->id }}" @selected($s->id === $session->id)>{{ $s->reference() }} · {{ $s->libelleTypeAppui() }} · {{ $aCompleter->has($s->id) ? 'à compléter' : $s->libelleEtat() }}</option>
        @endforeach
      </select>
      <button class="btn btn-outline-primary btn-sm btn-appliquer" type="submit" data-appliquer><i class="bi bi-eye" aria-hidden="true"></i> Afficher</button>
      @if ($aCompleter->has($session->id))
        <span class="badge rounded-pill text-bg-warning"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Établissements ou RIB à compléter</span>
      @endif
      {{-- Paiement des établissements de la zone (le DP y confirme la réception des fonds) --}}
      <a class="btn btn-outline-primary btn-sm ms-sm-auto" href="{{ route('parrainage.sessions.paiements', $session) }}"><i class="bi bi-bank" aria-hidden="true"></i> Paiement des établissements</a>
    </form>

    @unless ($modifiable)
      <p class="small text-muted mt-2 mb-0"><i class="bi bi-lock" aria-hidden="true"></i> Session clôturée : consultation seulement.</p>
    @endunless

    <section class="row g-3 mt-1" aria-label="À compléter">
      @foreach ($cartes as $carte)
        <div class="col-6 col-xl-3">
          <a class="oev-stat {{ $carte['style'] }} {{ $probleme === $carte['cle'] ? 'is-active' : '' }}" href="{{ $lien(['probleme' => $carte['cle'], 'page' => null]) }}" @if ($probleme === $carte['cle']) aria-current="true" @endif>
            <span class="oev-stat-icone"><i class="bi {{ $carte['icone'] }}" aria-hidden="true"></i></span>
            <span>
              <span class="oev-stat-valeur d-block">{{ $carte['valeur'] }}</span>
              <span class="oev-stat-label">{{ $carte['label'] }}</span>
            </span>
          </a>
        </div>
      @endforeach
    </section>

    <section class="panel mt-3">
      <form class="oev-toolbar" method="GET" action="{{ route('parrainage.listes-validees') }}" role="search">
        <input type="hidden" name="session" value="{{ $session->id }}">
        @if ($probleme)<input type="hidden" name="probleme" value="{{ $probleme }}">@endif
        <div class="oev-recherche">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input class="form-control" name="q" type="search" value="{{ $recherche }}" placeholder="Code OEV, nom, prénom…" aria-label="Rechercher un OEV">
        </div>
        <button class="btn btn-primary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Rechercher</button>
      </form>

      @if ($lignes->isEmpty())
        <div class="oev-vide">
          <div class="oev-vide-icone"><i class="bi bi-check2-all" aria-hidden="true"></i></div>
          <h2 class="h5">{{ $probleme ? 'Rien à compléter dans cette liste' : 'Aucun OEV retenu dans votre zone pour cette session' }}</h2>
        </div>
      @else
        <div class="table-responsive">
          <table class="table align-middle mb-0 oev-liste">
            <thead>
              <tr>
                <th scope="col">OEV</th>
                <th scope="col" class="d-none d-md-table-cell">Commune</th>
                <th scope="col" class="d-none d-lg-table-cell">Appui</th>
                <th scope="col" class="text-end">Montant</th>
                <th scope="col">Établissement et paiement</th>
                <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              @foreach ($lignes as $ligne)
                @php
                  $oev = $ligne->oev;
                  $etab = $ligne->etablissement;
                  $paye = $etab && $payes->has($etab->id);
                  $formation = $ligne->type_appui === SessionParrainage::TYPE_FORMATION;
                @endphp
                <tr>
                  <td>@include('parrainage._oev', ['oev' => $oev, 'detail' => '· ' . $oev->age() . ' ans'])</td>
                  <td class="d-none d-md-table-cell small">{{ $oev->commune?->nom ?? '—' }} <span class="text-muted">· {{ $oev->province?->nom }}</span></td>
                  <td class="d-none d-lg-table-cell small">{{ $formation ? 'Formation' : 'Scolaire' }}</td>
                  <td class="text-end small text-nowrap">{{ Montant::fcfa((int) $ligne->montant_retenu) }}</td>
                  <td class="small">
                    @if (! $etab)
                      <span class="badge text-bg-danger">Sans établissement</span>
                    @else
                      <strong class="d-block">{{ $etab->nom }}</strong>
                      <span class="text-muted">{{ $etab->commune?->nom }}</span>
                      @if ($paye)
                        <span class="badge text-bg-success ms-1">Payé</span>
                      @elseif ($etab->paieParChequeTresor())
                        <span class="badge text-bg-info ms-1">{{ Ecole::LIBELLE_CHEQUE_TRESOR }}</span>
                      @elseif ($etab->ribManquant())
                        <span class="badge text-bg-warning ms-1">RIB manquant</span>
                      @else
                        <span class="d-block font-monospace">{{ $etab->banque ? $etab->banque . ' · ' : '' }}{{ $etab->rib }}</span>
                      @endif
                    @endif
                  </td>
                  <td class="text-end">
                    @if ($modifiable && auth()->user()->can('valider dossiers') && ! $paye)
                      <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                        @if (! $etab)
                          <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#modaleEtablissementLigne"
                                  data-action="{{ route('parrainage.listes-validees.etablissement', $ligne) }}" data-oev="{{ $oev->nomComplet() }}"
                                  data-centre="{{ $formation ? '1' : '0' }}"
                                  data-url="{{ $oev->commune_id ? route('localites.ecoles-commune', ['commune' => $oev->commune_id] + ($formation ? ['nature' => Ecole::NATURE_CENTRE] : [])) : '' }}">
                            <i class="bi bi-building-add" aria-hidden="true"></i> Choisir l’établissement
                          </button>
                        @elseif ($etab->ribManquant())
                          <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#modaleRib"
                                  data-action="{{ route('parrainage.listes-validees.rib', $etab) }}" data-etablissement="{{ $etab->nom }}">
                            <i class="bi bi-bank" aria-hidden="true"></i> Renseigner le RIB
                          </button>
                          <form method="POST" action="{{ route('parrainage.listes-validees.cheque', $etab) }}" data-confirm="Payer « {{ $etab->nom }} » par chèque trésor ?">
                            @csrf
                            <button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bi bi-receipt" aria-hidden="true"></i> Chèque trésor</button>
                          </form>
                        @endif
                      </div>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
          <small class="text-muted">Affichage de {{ $lignes->firstItem() }} à {{ $lignes->lastItem() }} sur {{ $lignes->total() }} OEV</small>
          {{ $lignes->links() }}
        </div>
      @endif
    </section>
  @endif
</div>

@can('valider dossiers')
  {{-- Établissement d'un OEV : choisi dans la liste, ou ajouté (avec son RIB) --}}
  <div class="modal fade" id="modaleEtablissementLigne" tabindex="-1" aria-labelledby="titreEtablissementLigne" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="POST" action="" data-formulaire-etablissement>
        @csrf
        <div class="modal-header">
          <h2 class="modal-title h5" id="titreEtablissementLigne" data-titre>Établissement</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <label class="form-label fw-semibold" for="ligne-ecole">Établissement fréquenté</label>
          {{-- Recherche dans une longue liste : bouton ou Entrée (voir main.js) --}}
          <div class="input-group input-group-sm mb-1" data-recherche-liste hidden>
            <input class="form-control" type="search" placeholder="Rechercher…" aria-label="Rechercher un établissement" data-filtre>
            <button class="btn btn-outline-primary" type="button" data-rechercher-liste><i class="bi bi-search" aria-hidden="true"></i> Rechercher</button>
          </div>
          <select class="form-select" id="ligne-ecole" name="ecole_id" data-liste></select>
          <div class="form-text" data-aide></div>
          <details class="mt-3" data-ajout>
            <summary class="fw-semibold">Absent de la liste : l’ajouter</summary>
            <div class="row g-2 mt-1">
              <div class="col-12">
                <label class="form-label small" for="ligne-nom">Nom</label>
                <input class="form-control form-control-sm" id="ligne-nom" name="nom" type="text" maxlength="255">
              </div>
              <div class="col-sm-5">
                <label class="form-label small" for="ligne-statut">Public ou privé</label>
                <select class="form-select form-select-sm" id="ligne-statut" name="statut">
                  <option value="">Choisir</option>
                  @foreach (Oev::TYPES_ETABLISSEMENT as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                </select>
              </div>
            </div>
          </details>
          {{-- Paiement : l'établissement choisi (ou ajouté) n'a pas de RIB → le renseigner tout de suite, ou le chèque trésor --}}
          <fieldset class="border rounded-3 p-2 mt-3" data-paiement hidden>
            <legend class="float-none w-auto px-1 mb-1 small fw-semibold"><i class="bi bi-bank me-1" aria-hidden="true"></i>Paiement de l’établissement <span class="fw-normal text-muted">(sans RIB)</span></legend>
            <div class="row g-2">
              <div class="col-sm-5">
                <label class="form-label small" for="ligne-banque">Banque</label>
                <input class="form-control form-control-sm" id="ligne-banque" name="banque" type="text" maxlength="120" data-champ-rib>
              </div>
              <div class="col-sm-7">
                <label class="form-label small" for="ligne-rib">RIB</label>
                <input class="form-control form-control-sm" id="ligne-rib" name="rib" type="text" maxlength="60" data-champ-rib>
              </div>
              <div class="col-12">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" id="ligne-cheque" name="cheque_tresor" value="1" data-cheque>
                  <label class="form-check-label small" for="ligne-cheque">Pas de compte bancaire : payer par <strong>chèque trésor</strong></label>
                </div>
              </div>
            </div>
            <p class="small text-muted mb-0 mt-1">Facultatif : sans RIB ni chèque trésor, l’établissement reste « à compléter ».</p>
          </fieldset>
          <p class="small text-muted mt-3 mb-0">La fiche de l’OEV est mise à jour avec cet établissement.</p>
        </div>
        <div class="modal-footer">
          <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Annuler</button>
          <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i> Enregistrer</button>
        </div>
      </form>
    </div>
  </div>

  {{-- RIB d'un établissement qui n'en a pas --}}
  <div class="modal fade" id="modaleRib" tabindex="-1" aria-labelledby="titreRib" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="POST" action="" data-formulaire-rib>
        @csrf
        <div class="modal-header">
          <h2 class="modal-title h5" id="titreRib" data-titre>RIB</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body row g-2">
          <div class="col-sm-5">
            <label class="form-label small" for="rib-banque">Banque</label>
            <input class="form-control" id="rib-banque" name="banque" type="text" maxlength="120">
          </div>
          <div class="col-sm-7">
            <label class="form-label small" for="rib-rib">RIB <span class="text-danger">*</span></label>
            <input class="form-control" id="rib-rib" name="rib" type="text" maxlength="60" required>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Annuler</button>
          <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i> Enregistrer le RIB</button>
        </div>
      </form>
    </div>
  </div>
@endcan
@endsection

@push('scripts')
<script nonce="{{ $cspNonce }}">
  document.addEventListener('DOMContentLoaded', function () {
    var listes = {};
    var charger = function (url) {
      if (!listes[url]) {
        listes[url] = fetch(url, { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.ok ? r.json() : []; })
          .catch(function () { return []; });
      }
      return listes[url];
    };

    // Établissement d'un OEV : écoles de sa commune (centres de sa province pour la formation)
    var modale = document.getElementById('modaleEtablissementLigne');
    if (modale) {
      var formulaire = modale.querySelector('[data-formulaire-etablissement]');
      var liste = modale.querySelector('[data-liste]');
      var filtre = modale.querySelector('[data-filtre]');
      var aide = modale.querySelector('[data-aide]');
      modale.addEventListener('show.bs.modal', function (e) {
        var bouton = e.relatedTarget;
        var centre = bouton.dataset.centre === '1';
        formulaire.action = bouton.dataset.action;
        formulaire.reset();
        modale.querySelector('[data-ajout]').open = false;
        modale.querySelector('[data-titre]').textContent = (centre ? 'Centre de formation de ' : 'École de ') + bouton.dataset.oev;
        liste.innerHTML = '';
        liste.add(new Option('Chargement…', ''));
        filtre.closest('[data-recherche-liste]').hidden = true;
        filtre.value = '';
        if (!bouton.dataset.url) {
          liste.options[0].textContent = 'Commune de l’OEV non renseignée : ajoutez l’établissement';
          return;
        }
        charger(bouton.dataset.url).then(function (etabs) {
          liste.innerHTML = '';
          liste.add(new Option(etabs.length ? 'Choisir…' : 'Aucun établissement enregistré : ajoutez-le', ''));
          etabs.forEach(function (et) {
            var libelle = et.nom + (et.commune ? ' — ' + et.commune : '') + (et.a_rib ? '' : ' (sans RIB)');
            var option = new Option(libelle, et.id);
            option.dataset.sansRib = et.a_rib ? '0' : '1';
            liste.add(option);
          });
          filtre.closest('[data-recherche-liste]').hidden = etabs.length < 15;
          aide.textContent = centre ? 'Centres de la commune de l’OEV, puis des autres communes de la province.' : 'Écoles de la commune de l’OEV.';
        });
      });
      filtre.addEventListener('input', function () {
        var terme = filtre.value.trim().toLowerCase();
        Array.prototype.forEach.call(liste.options, function (o) {
          o.hidden = o.value !== '' && terme !== '' && o.text.toLowerCase().indexOf(terme) === -1;
        });
      });
      // Paiement (RIB ou chèque trésor) : proposé si l'établissement choisi n'a pas de RIB, ou s'il est ajouté
      var blocPaiement = modale.querySelector('[data-paiement]');
      var cheque = modale.querySelector('[data-cheque]');
      var majPaiement = function () {
        var choisie = liste.selectedOptions[0];
        var ajout = modale.querySelector('[data-ajout]').open;
        blocPaiement.hidden = !(ajout || (choisie && choisie.value && choisie.dataset.sansRib === '1'));
        // Chèque trésor : pas de RIB à saisir
        blocPaiement.querySelectorAll('[data-champ-rib]').forEach(function (c) { c.disabled = cheque.checked; if (cheque.checked) { c.value = ''; } });
      };
      cheque.addEventListener('change', majPaiement);
      modale.addEventListener('show.bs.modal', function () { setTimeout(majPaiement); });
      // Choisir dans la liste ou ajouter : l'un ou l'autre
      liste.addEventListener('change', function () { if (liste.value) { modale.querySelector('[data-ajout]').open = false; } majPaiement(); });
      modale.querySelector('[data-ajout]').addEventListener('toggle', function () { if (this.open) { liste.value = ''; } majPaiement(); });
    }

    var modaleRib = document.getElementById('modaleRib');
    if (modaleRib) {
      modaleRib.addEventListener('show.bs.modal', function (e) {
        var bouton = e.relatedTarget;
        var formulaireRib = modaleRib.querySelector('[data-formulaire-rib]');
        formulaireRib.action = bouton.dataset.action;
        formulaireRib.reset();
        modaleRib.querySelector('[data-titre]').textContent = 'RIB de « ' + bouton.dataset.etablissement + ' »';
      });
    }
  });
</script>
@endpush
