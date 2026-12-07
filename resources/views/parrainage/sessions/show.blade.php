@extends('layouts.app')
@use('App\Models\SessionParrainage')
@use('App\Support\Montant')

@section('title', 'Session ' . $session->reference() . ' | ' . $siteSetting->structure_nom)

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
<style nonce="{{ $cspNonce }}">
  /* Cartes Session et Budget pliables (data-repliable, main.js) : pliées, seule la ligne de résumé reste */
  .carte-repliable { padding-top: .9rem; padding-bottom: .9rem; }
  .carte-repliable-titre { width: 100%; margin: 0; padding: 0; background: none; border: 0; text-align: left; color: var(--admin-text); flex-wrap: wrap; }
  .carte-repliable-titre:hover { color: var(--admin-primary); }
  .carte-repliable-resume { font-size: .85rem; font-weight: 600; color: var(--admin-muted); }
  .carte-repliable-chevron { transition: transform .2s ease; }
  .carte-repliable.est-replie .carte-repliable-chevron { transform: rotate(-90deg); }
</style>
@endpush

@php
  $utilisateur = auth()->user();
  $suivant = SessionParrainage::etatSuivant($session->etat);
  // Clôture : les OEV dont l'établissement n'a pas reçu les fonds sont reversés (retenables par une session ultérieure)
  $nonPayes = $suivant === SessionParrainage::ETAT_CLOTUREE ? $session->beneficiaires()->retenus()->nonPayes()->count() : 0;
  // Libellé du bouton qui fait avancer la session, et message de confirmation
  $actionsSuivant = [
      SessionParrainage::ETAT_VALIDEE => ['Valider la session', 'bi-patch-check', 'Valider la session ? Le plafond, les options et les quotas seront figés (l’enveloppe pourra encore être renseignée). Ce passage est normalement déclenché par la validation de la liste définitive dans le module Sélection.'],
      SessionParrainage::ETAT_PAIEMENT => ['Passer en paiement', 'bi-cash-stack', 'Confirmer que l’extraction de paiement a été transmise aux services financiers ?'],
      SessionParrainage::ETAT_CLOTUREE => ['Clôturer la session', 'bi-lock', 'Clôturer la session ? Elle passera en lecture seule.'
          . ($nonPayes ? " {$nonPayes} OEV dont l’établissement n’a pas reçu les fonds seront reversés : ils pourront être retenus par une session ultérieure." : '')],
  ];
  $etatsAnterieurs = array_slice(SessionParrainage::ETATS, 0, array_search($session->etat, array_keys(SessionParrainage::ETATS), true), true);
  $info = fn (string $label, $valeur) => '<div class="oev-info"><span class="oev-info-label">' . e($label) . '</span><span class="oev-info-valeur">' . e($valeur) . '</span></div>';
  $ouiNon = fn (bool $valeur) => $valeur ? 'Oui' : 'Non';
  $totalQuotas = array_sum(array_map('intval', $quotas));
  // Liste définitive arrêtée : chaque retenu doit avoir un suivi de fin d'année
  $avecSuivi = ! $session->parametresModifiables();
@endphp

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4 session-lisible">
  <div class="page-heading">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-calendar2-range" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Parrainage · Session {{ $session->reference() }}</p>
        <h1 class="h3 mb-1">{{ $session->description }}</h1>
        <p class="text-muted mb-0">
          <span class="badge rounded-pill text-bg-{{ $session->couleurEtat() }}">{{ $session->libelleEtat() }}</span>
          · {{ $session->libelleTypeAppui() }} · {{ $session->libelleEnveloppe() }}
        </p>
      </div>
    </div>
    <div class="heading-actions">
      <a class="btn btn-outline-secondary btn-sm" href="{{ route('parrainage.sessions.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Sessions</a>
      @if ($gere && $session->parametresModifiables())
        <a class="btn btn-primary btn-sm" href="{{ route('parrainage.sessions.selection', $session) }}"><i class="bi bi-person-plus" aria-hidden="true"></i> Ajouter des OEV</a>
      @endif
      @if ($gere && $session->estModifiable())
        <a class="btn btn-outline-primary btn-sm" href="{{ route('parrainage.sessions.edit', $session) }}"><i class="bi bi-pencil" aria-hidden="true"></i> Modifier</a>
      @endif
      @if ($session->peutEtreSupprimeePar($utilisateur))
        @include('parrainage.sessions._supprimer', ['session' => $session])
      @endif
    </div>
  </div>

  @error('etat')
    <div class="alert alert-danger mt-3" role="alert"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $message }}</div>
  @enderror

  {{-- Changement d'état : avancer (gestionnaires), revenir en arrière (administrateurs, motif obligatoire) --}}
  {{-- La validation (liste définitive) se fait depuis l'onglet « Sélection », où mène la marche à suivre --}}
  @if (($gere && $suivant && $suivant !== SessionParrainage::ETAT_VALIDEE) || ($utilisateur->supervise() && $etatsAnterieurs))
    <div class="panel mt-3">
      <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="me-auto"></span>
        @if ($gere && $suivant && $suivant !== SessionParrainage::ETAT_VALIDEE)
          <form method="POST" action="{{ route('parrainage.sessions.etat', $session) }}" data-confirm="{{ $actionsSuivant[$suivant][2] }}">
            @csrf
            <input type="hidden" name="etat" value="{{ $suivant }}">
            <button class="btn btn-primary btn-sm" type="submit"><i class="bi {{ $actionsSuivant[$suivant][1] }}" aria-hidden="true"></i> {{ $actionsSuivant[$suivant][0] }}</button>
          </form>
        @endif
        @if ($utilisateur->supervise() && $etatsAnterieurs)
          <button class="btn btn-outline-dark btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#formRetourEtat" aria-expanded="{{ $errors->has('etat') && old('motif') !== null ? 'true' : 'false' }}" aria-controls="formRetourEtat">
            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Revenir à un état antérieur
          </button>
        @endif
      </div>
      @if ($utilisateur->supervise() && $etatsAnterieurs)
        <form class="collapse mt-3 {{ $errors->has('etat') && old('motif') !== null ? 'show' : '' }}" id="formRetourEtat" method="POST" action="{{ route('parrainage.sessions.etat', $session) }}"
              data-confirm="Ramener la session à un état antérieur ? Le motif sera tracé dans le journal." data-confirm-danger>
          @csrf
          <div class="row g-2">
            <div class="col-sm-4">
              <label class="form-label small fw-semibold" for="etat-anterieur">Nouvel état</label>
              <select class="form-select form-select-sm" id="etat-anterieur" name="etat" required>
                @foreach ($etatsAnterieurs as $cle => $libelle)
                  <option value="{{ $cle }}" @selected($loop->last)>{{ $libelle }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-sm-8">
              <label class="form-label small fw-semibold" for="motif">Motif <span class="text-danger">*</span></label>
              <textarea class="form-control form-control-sm" id="motif" name="motif" rows="2" maxlength="2000" required>{{ old('motif') }}</textarea>
            </div>
          </div>
          <button class="btn btn-dark btn-sm mt-2" type="submit"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Confirmer le retour</button>
        </form>
      @endif
    </div>
  @endif

  @include('parrainage.sessions._onglets', ['actif' => $vue])

  @if ($vue === 'informations')
    {{-- Session (avec ses options de sélection) et budget : deux cartes pliables, résumées sur une ligne une fois pliées --}}
    {{-- Les deux cartes se plient et se déplient ensemble, à la même hauteur (voir le script) --}}
    <div class="row g-3 mt-1">
      <div class="col-12 col-xl-6">
        <section class="oev-carte carte-repliable" data-repliable="session-carte-session" data-replie>
          <h2 class="mb-0">
            <button class="oev-carte-titre carte-repliable-titre" type="button" data-repliable-bouton aria-expanded="true">
              <i class="bi bi-calendar2-range" aria-hidden="true"></i> Session
              <span class="carte-repliable-resume">{{ $session->annee }} · n°{{ $session->numero }} · {{ $session->libelleTypeAppui() }}</span>
              <span class="bi bi-chevron-down ms-auto carte-repliable-chevron" aria-hidden="true"></span>
            </button>
          </h2>
          <div class="oev-infos mt-3" data-repliable-corps>
            {!! $info('Année scolaire', $session->annee) !!}
            {!! $info('Numéro', $session->numero) !!}
            {!! $info('Type d’appui', $session->libelleTypeAppui()) !!}
            {!! $info('État', $session->libelleEtat()) !!}
            {!! $info('Date d’ouverture', $session->date_ouverture?->format('d/m/Y')) !!}
            {!! $info('Date de clôture', $session->date_cloture?->format('d/m/Y') ?? '—') !!}
            {!! $info('Créée par', ($session->createur?->name ?? '—') . ' le ' . $session->created_at?->format('d/m/Y')) !!}
            @if ($session->sessionOrigine)
              <div class="oev-info">
                <span class="oev-info-label">Session d’origine</span>
                <span class="oev-info-valeur"><a href="{{ route('parrainage.sessions.show', $session->sessionOrigine) }}">{{ $session->sessionOrigine->reference() }}</a></span>
              </div>
            @endif
            {{-- Options de sélection (ancienne carte séparée) --}}
            {!! $info('Quotas par région', $ouiNon($session->quotas_actifs)) !!}
            {!! $info('Exclure les OEV déjà appuyés par un partenaire', $ouiNon($session->exclure_deja_appuyes)) !!}
          </div>
        </section>
      </div>

      <div class="col-12 col-xl-6">
        <section class="oev-carte carte-repliable" data-repliable="session-carte-budget" data-replie>
          <h2 class="mb-0">
            <button class="oev-carte-titre carte-repliable-titre" type="button" data-repliable-bouton aria-expanded="true">
              <i class="bi bi-wallet2" aria-hidden="true"></i> Budget
              <span class="carte-repliable-resume">{{ $session->aUneEnveloppe() ? Montant::fcfa($session->enveloppe) : 'Enveloppe non renseignée' }} · {{ $session->libellePlafond() }}</span>
              <span class="bi bi-chevron-down ms-auto carte-repliable-chevron" aria-hidden="true"></span>
            </button>
          </h2>
          <div class="oev-infos mt-3" data-repliable-corps>
            {!! $info('Enveloppe budgétaire', $session->aUneEnveloppe() ? Montant::fcfa($session->enveloppe) : 'Non renseignée') !!}
            {!! $info('Plafond par bénéficiaire', $session->libellePlafond()) !!}
            @if ($session->quotas_actifs)
              {!! $info('Total des quotas régionaux', Montant::fcfa($session->totalQuotas())) !!}
            @endif
            @if ($session->sessionOrigine)
              {!! $info('Reste de la session d’origine', $resteOrigine === null ? 'Données non disponibles (module Sélection)' : Montant::fcfa($resteOrigine)) !!}
            @endif
          </div>
        </section>
      </div>

      {{-- OEV retenus sur la liste de la session --}}
      <div class="col-12">
        <section class="oev-carte">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <h2 class="oev-carte-titre mb-0">
              <i class="bi bi-person-check" aria-hidden="true"></i> OEV retenus
              <span class="badge rounded-pill text-bg-light border ms-1">{{ $totalRetenus->nombre }}</span>
            </h2>
            <div class="d-flex flex-wrap gap-2">
              <a class="btn btn-outline-secondary btn-sm" href="{{ route('parrainage.sessions.selection', ['session' => $session, 'onglet' => 'liste']) }}"><i class="bi bi-list-check" aria-hidden="true"></i> Gérer la liste</a>
              @if ($avecSuivi)
                <a class="btn btn-outline-primary btn-sm" href="{{ route('parrainage.suivis.index', ['annee' => $session->annee, 'session' => $session->id]) }}"><i class="bi bi-journal-check" aria-hidden="true"></i> Suivi des parrainés</a>
              @endif
              @if ($gere && $session->parametresModifiables())
                <a class="btn btn-primary btn-sm" href="{{ route('parrainage.sessions.selection', $session) }}"><i class="bi bi-person-plus" aria-hidden="true"></i> Ajouter des OEV</a>
              @endif
            </div>
          </div>
          <p class="text-muted small mt-1 mb-2">
            Montant engagé : <strong>{{ Montant::fcfa((int) $totalRetenus->montant) }}</strong>
            @if ($session->aUneEnveloppe())
              sur {{ Montant::fcfa($session->enveloppe) }} · reste {{ Montant::fcfa($session->enveloppe - (int) $totalRetenus->montant) }}
            @else
              (aucune enveloppe renseignée)
            @endif
            @unless ($session->parametresModifiables()) · liste définitive @endunless
          </p>
          @if ($retenus->isEmpty())
            <p class="text-muted mb-0">Aucun OEV retenu pour le moment.</p>
          @else
            <div class="table-responsive">
              <table class="table align-middle mb-0 oev-liste">
                <thead>
                  <tr>
                    <th scope="col">OEV</th><th scope="col">Localité</th><th scope="col" class="text-end">Montant retenu</th>
                    @if ($avecSuivi)<th scope="col">Suivi</th>@endif
                  </tr>
                </thead>
                <tbody>
                  {{-- Toute la ligne ouvre la fiche de l'OEV --}}
                  @foreach ($retenus as $ligne)
                    <tr data-href="{{ route('oevs.show', $ligne->oev) }}">
                      <td>@include('parrainage._oev', ['oev' => $ligne->oev, 'detail' => '· ' . $ligne->oev->age() . ' ans'])</td>
                      <td class="small">{{ $ligne->oev->commune?->nom }} <span class="text-muted">· {{ $ligne->region?->nom }}</span></td>
                      <td class="text-end fw-semibold text-nowrap">
                        {{ Montant::fcfa($ligne->montant_retenu) }}
                        @if ($ligne->frais_estimes)<span class="d-block small text-muted fw-normal">estimé</span>@endif
                      </td>
                      @if ($avecSuivi)
                        <td class="small">
                          @if ($ligne->suivi)
                            <span class="badge rounded-pill text-bg-{{ $ligne->suivi->couleur() }}">{{ $ligne->suivi->libelleResultat() }}</span>
                          @else
                            <span class="text-muted">À renseigner</span>
                          @endif
                        </td>
                      @endif
                    </tr>
                  @endforeach
                </tbody>
                <tfoot>
                  <tr class="fw-semibold">
                    <td colspan="2" class="text-end">Total</td>
                    <td class="text-end text-nowrap">{{ Montant::fcfa((int) $totalRetenus->montant) }}</td>
                    @if ($avecSuivi)<td></td>@endif
                  </tr>
                </tfoot>
              </table>
            </div>
            @if ($retenus->hasPages())
              <div class="mt-3">{{ $retenus->links('pagination::bootstrap-5') }}</div>
            @endif
          @endif
        </section>
      </div>

    </div>
  @else
    {{-- Vue « Quotas » : un montant par région ; total ≤ enveloppe --}}
    @php
      $editable = $gere && $session->parametresModifiables();
      $quotasEnregistres = $session->quotas()->exists();
      $dejaRetenus = $session->beneficiaires()->retenus()->exists();
    @endphp
    <form class="panel mt-3" method="POST" action="{{ route('parrainage.sessions.quotas', $session) }}" data-quotas data-enveloppe="{{ $session->enveloppe }}">
      @csrf
      @method('PUT')
      <div class="panel-header">
        <div>
          <h2 class="h5 mb-0 section-title"><i class="bi bi-pie-chart" aria-hidden="true"></i><span>Quotas par région</span></h2>
        </div>
        @if ($editable)
          <a class="btn btn-outline-secondary btn-sm" href="{{ route('parrainage.sessions.show', ['session' => $session, 'vue' => 'quotas', 'prorata' => 1]) }}">
            <i class="bi bi-distribute-vertical" aria-hidden="true"></i> Répartir au prorata
          </a>
        @endif
      </div>

      @if ($prorata)
        <div class="alert alert-info small">
          <i class="bi bi-lightbulb me-1" aria-hidden="true"></i>
          Proposition calculée au prorata des OEV : corrigez si besoin, puis enregistrez.
        </div>
      @endif
      @error('quotas')<div class="alert alert-danger small">{{ $message }}</div>@enderror

      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr>
              <th scope="col">Région</th>
              <th scope="col" class="text-end">OEV éligibles</th>
              <th scope="col" class="text-end" style="width: 14rem">Quota (FCFA)</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($regions as $region)
              @php
                $valeur = old('quotas.' . $region->id, $quotas[$region->id] ?? null);
              @endphp
              <tr>
                <td class="fw-semibold"><label for="quota-{{ $region->id }}" class="mb-0">{{ $region->nom }}</label></td>
                <td class="text-end">{{ Montant::nombre($eligibles[$region->id] ?? 0) }}</td>
                <td class="text-end">
                  @if ($editable)
                    <input class="form-control form-control-sm text-end @error('quotas.' . $region->id) is-invalid @enderror" id="quota-{{ $region->id }}" name="quotas[{{ $region->id }}]"
                           type="text" inputmode="numeric" value="{{ $valeur === null || $valeur === '' ? '' : (is_numeric($valeur) ? Montant::nombre($valeur) : $valeur) }}" placeholder="0" data-quota>
                    @error('quotas.' . $region->id)<div class="invalid-feedback">{{ $message }}</div>@enderror
                  @else
                    {{ Montant::fcfa($valeur ?? 0) }}
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
          <tfoot>
            <tr class="fw-semibold">
              <td colspan="2" class="text-end">Total des quotas</td>
              <td class="text-end text-nowrap" data-total-quotas>{{ Montant::fcfa($totalQuotas) }}</td>
            </tr>
            <tr>
              <td colspan="2" class="text-end">Reste à répartir</td>
              <td class="text-end text-nowrap {{ $totalQuotas > $session->enveloppe ? 'text-danger' : '' }}" data-reste-quotas>{{ Montant::fcfa($session->enveloppe - $totalQuotas) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>

      @if ($editable)
        <div class="d-flex justify-content-end gap-2 mt-3">
          <a class="btn btn-outline-secondary" href="{{ route('parrainage.sessions.show', ['session' => $session, 'vue' => 'quotas']) }}">Annuler</a>
          <button class="btn {{ $quotasEnregistres ? 'btn-outline-primary' : 'btn-primary' }}" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i> Enregistrer les quotas</button>
        </div>
      @endif
    </form>

    {{-- Quotas enregistrés : étape suivante, la liste proposée selon les quotas --}}
    @if ($editable && $quotasEnregistres && ! $prorata)
      <div class="panel mt-3 py-3 d-flex flex-wrap align-items-center gap-2">
        <span class="fw-semibold me-auto"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>Étape suivante : {{ $dejaRetenus ? 'compléter la liste selon le reste des quotas' : 'proposer la liste des OEV selon les quotas' }}</span>
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('parrainage.sessions.selection', ['session' => $session, 'onglet' => 'eligibles']) }}"><i class="bi bi-hand-index" aria-hidden="true"></i> Choisir à la main</a>
        @include('parrainage.selection._proposer', ['session' => $session, 'deja' => $dejaRetenus])
      </div>
    @endif
  @endif
</div>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce }}">
  // Lignes cliquables (OEV retenus) : ouvrent la fiche, les liens et boutons gardent leur action
  document.querySelectorAll('.oev-liste tr[data-href]').forEach(function (ligne) {
    ligne.addEventListener('click', function (e) {
      if (e.target.closest('a, button, form, input')) { return; }
      if (e.ctrlKey || e.metaKey) { window.open(ligne.dataset.href, '_blank'); } else { window.location = ligne.dataset.href; }
    });
  });

  // Cartes Session et Budget : plier ou déplier l'une fait de même pour l'autre (hauteurs égales).
  // main.js applique d'abord le clic à la carte cliquée ; on recopie ensuite son état sur l'autre et on le mémorise.
  document.addEventListener('DOMContentLoaded', function () {
    var cartes = document.querySelectorAll('.carte-repliable');
    if (cartes.length !== 2) return;
    var appliquer = function (carte, plie) {
      carte.querySelector('[data-repliable-corps]').hidden = plie;
      carte.querySelector('[data-repliable-bouton]').setAttribute('aria-expanded', plie ? 'false' : 'true');
      carte.classList.toggle('est-replie', plie);
      try { window.localStorage.setItem('oev.repli.' + carte.dataset.repliable, plie ? '1' : '0'); } catch (e) {}
    };
    // Au chargement : même état pour les deux (celui de la carte Session)
    appliquer(cartes[1], cartes[0].querySelector('[data-repliable-corps]').hidden);
    cartes.forEach(function (carte, i) {
      carte.querySelector('[data-repliable-bouton]').addEventListener('click', function () {
        appliquer(cartes[1 - i], carte.querySelector('[data-repliable-corps]').hidden);
      });
    });
  });

  // Total des quotas et reste à répartir, recalculés pendant la saisie
  document.addEventListener('DOMContentLoaded', function () {
    var formulaire = document.querySelector('[data-quotas]');
    if (!formulaire) return;
    var enveloppe = Number(formulaire.dataset.enveloppe);
    var format = function (n) { return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(n).replace(/ /g, ' ') + ' FCFA'; };
    var recalculer = function () {
      var total = 0;
      formulaire.querySelectorAll('[data-quota]').forEach(function (champ) {
        total += Number(champ.value.replace(/[^\d]/g, '')) || 0;
      });
      formulaire.querySelector('[data-total-quotas]').textContent = format(total);
      var reste = formulaire.querySelector('[data-reste-quotas]');
      reste.textContent = format(enveloppe - total);
      reste.classList.toggle('text-danger', total > enveloppe);
    };
    formulaire.addEventListener('input', recalculer);
    recalculer();
  });
</script>
@endpush
