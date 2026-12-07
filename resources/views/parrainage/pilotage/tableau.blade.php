@extends('layouts.app')
@use('App\Models\Oev')
@use('App\Models\SessionParrainage')
@use('App\Models\User')
@use('App\Support\Montant')

@section('title', 'Pilotage du parrainage | ' . $siteSetting->structure_nom)

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/barres.css') }}">
<style nonce="{{ $cspNonce }}">
  .pil-filtres { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
  .pil-filtres .form-select { width: auto; min-width: 9rem; }
  .pil-nd { color: var(--admin-muted); font-size: .95rem; font-weight: 600; }
  .pil-chiffres { display: grid; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); gap: .75rem; }
  .pil-chiffre { display: grid; grid-template-columns: auto 1fr; column-gap: .75rem; align-items: center; padding: .85rem 1rem;
    border: 1px solid var(--admin-border); border-radius: 12px; background: var(--admin-surface-soft); }
  .pil-chiffre i { grid-row: span 2; font-size: 1.5rem; color: var(--admin-primary); }
  .pil-chiffre strong { font-size: 1.35rem; line-height: 1.1; }
  .pil-chiffre span { font-size: .8rem; color: var(--admin-muted); }
  .pil-chiffre--filles i { color: #db2777; }
  .pil-chiffre--garcons i { color: #2563eb; }
  .pil-sexes { display: flex; height: 1.6rem; border-radius: 999px; overflow: hidden; background: var(--admin-surface-soft); font-size: .78rem; font-weight: 700; color: #fff; }
  .pil-sexes span { display: flex; align-items: center; justify-content: center; white-space: nowrap; }
  .pil-sexes-filles { background: #db2777; }
  .pil-sexes-garcons { background: #2563eb; }
  .pil-blocs { display: grid; grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr)); gap: 1rem; }
  .pil-bloc { padding: 1rem 1.1rem; border: 1px solid var(--admin-border); border-radius: 12px; }
  .pil-bloc-titre { display: flex; align-items: center; gap: .5rem; font-size: .95rem; font-weight: 700; margin-bottom: .9rem; }
  .pil-bloc-titre i { color: var(--admin-primary); }
  @media (max-width: 575.98px) { .pil-filtres .form-select { width: 100%; } }
</style>
@endpush

@php
  $b = $indicateurs['budget'];
  $c = $indicateurs['couverture'];
  $p = $indicateurs['profil'];
  $pa = $indicateurs['partenaires'];
  $nd = 'Données non disponibles';
  $fcfa = fn (?int $n) => $n === null ? $nd : Montant::fcfa($n);
  // Chiffres clés : la couverture de la zone (l'argent est détaillé dans les blocs) ; définition de chaque chiffre au survol
  $cartes = [
      ['libelle' => 'OEV actifs', 'valeur' => Montant::nombre($c['eligibles']), 'aide' => 'Intégrés et non désactivés, dans la zone', 'icone' => 'bi-people', 'couleur' => 'primary',
          'definition' => 'Dossiers intégrés comme OEV et non désactivés, dans la zone (et du sexe choisi). Base du taux de couverture.'],
      ['libelle' => 'Parrainés par l’État', 'valeur' => $c['etat'] === null ? null : Montant::nombre($c['etat']), 'aide' => 'Listes définitives arrêtées', 'icone' => 'bi-bank', 'couleur' => 'warning',
          'definition' => 'OEV retenus sur la liste définitive des sessions de l’année (ou de la session choisie) dont la liste est arrêtée.'],
      ['libelle' => 'Appuyés par un parrain', 'valeur' => Montant::nombre($c['partenaires']), 'aide' => 'Appuis de l’année, hors « non reçus »', 'icone' => 'bi-gift', 'couleur' => 'success',
          'definition' => 'OEV ayant au moins un appui d’un parrain pour l’année, sauf les appuis constatés « Non reçu » par le DP ou le DR.'],
      ['libelle' => 'Couverture', 'valeur' => $c['taux'] === null ? '—' : $c['taux'] . ' %', 'aide' => Montant::nombre($c['appuyes']) . ' OEV appuyés sur ' . Montant::nombre($c['eligibles']), 'icone' => 'bi-bullseye', 'couleur' => 'danger',
          'definition' => 'Part des OEV actifs appuyés par l’État ou par un parrain (un OEV appuyé par les deux n’est compté qu’une fois).'],
  ];
@endphp

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="page-heading flex-wrap">
    <div class="page-heading-copy">
      <span class="page-icon"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span>
      <div>
        <p class="eyebrow mb-1">Parrainage</p>
        <h1 class="h3 mb-1">Pilotage</h1>
        <p class="text-muted mb-0"><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ $f['perimetre']->libelle() }} · année {{ $f['annee'] }}{{ $f['session'] ? ' · session ' . $f['session']->reference() : '' }}</p>
      </div>
    </div>
  </div>

  <form class="pil-filtres panel mt-3" method="GET" action="{{ route('parrainage.pilotage.index') }}" aria-label="Filtrer le tableau de bord">
    <label class="visually-hidden" for="filtre-annee">Année</label>
    <select class="form-select form-select-sm w-auto" id="filtre-annee" name="annee" title="Année scolaire" data-vider="session_id">
      @foreach (SessionParrainage::anneesScolaires($f['annee']) as $annee)
        <option value="{{ $annee }}" @selected($f['annee'] === $annee)>{{ $annee }}</option>
      @endforeach
    </select>
    <label class="visually-hidden" for="filtre-session">Session</label>
    <select class="form-select form-select-sm" id="filtre-session" name="session_id">
      <option value="">Toutes les sessions de l’année</option>
      @foreach ($f['sessions'] as $session)
        <option value="{{ $session->id }}" @selected($f['session']?->id === $session->id)>Session n°{{ $session->numero }}@if ($central) — {{ $session->description }}@endif</option>
      @endforeach
    </select>
    <label class="visually-hidden" for="filtre-type">Type d’appui</label>
    <select class="form-select form-select-sm" id="filtre-type" name="type_appui">
      <option value="">Tous les types d’appui</option>
      @foreach (SessionParrainage::TYPES_APPUI as $cle => $libelle)
        <option value="{{ $cle }}" @selected($f['type_appui'] === $cle)>{{ $libelle }}</option>
      @endforeach
    </select>
    <label class="visually-hidden" for="filtre-sexe">Sexe</label>
    <select class="form-select form-select-sm" id="filtre-sexe" name="sexe">
      <option value="">Les deux sexes</option>
      @foreach (Oev::SEXES as $cle => $libelle)
        <option value="{{ $cle }}" @selected($f['sexe'] === $cle)>{{ $libelle }}</option>
      @endforeach
    </select>
    @if ($f['perimetre']->niveau === User::NIVEAU_CENTRAL)
      <label class="visually-hidden" for="filtre-region">Région</label>
      <select class="form-select form-select-sm" id="filtre-region" name="region_id">
        <option value="">Toutes les régions</option>
        @foreach ($regions as $region)
          <option value="{{ $region->id }}" @selected($f['perimetre']->region?->id === $region->id)>{{ $region->nom }}</option>
        @endforeach
      </select>
      {{-- Provinces de la région choisie (liste liée, sans rechargement) --}}
      <label class="visually-hidden" for="filtre-province">Province</label>
      <select class="form-select form-select-sm" id="filtre-province" name="province_id" data-depend-de="region_id">
        <option value="">Toutes les provinces</option>
        @foreach ($regions as $region)
          @foreach ($region->provinces as $province)
            <option value="{{ $province->id }}" data-parent="{{ $region->id }}" @selected($f['perimetre']->province?->id === $province->id)>{{ $province->nom }}</option>
          @endforeach
        @endforeach
      </select>
    @endif
    <button class="btn btn-outline-primary btn-sm btn-appliquer" type="submit" data-appliquer><i class="bi bi-funnel" aria-hidden="true"></i> Appliquer les filtres</button>
  </form>

  @unless ($disponible)
    <div class="alert alert-info small mt-3 mb-0">
      <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
      Les chiffres de l’État (listes définitives, paiements, résultats) ne sont pas disponibles pour le moment. Les appuis des parrains sont comptés.
    </div>
  @endunless

  <section class="row g-3 mt-1" aria-label="Chiffres clés">
    @foreach ($cartes as $carte)
      <div class="col-12 col-sm-6 col-xl-3">
        <article class="metric-card metric-{{ $carte['couleur'] }}" title="{{ $carte['definition'] }}">
          <div class="metric-top">
            <span class="metric-label">{{ $carte['libelle'] }}</span>
            <span class="metric-icon"><i class="bi {{ $carte['icone'] }}" aria-hidden="true"></i></span>
          </div>
          <div class="metric-value">@if ($carte['valeur'] === null)<span class="pil-nd">{{ $nd }}</span>@else{{ $carte['valeur'] }}@endif</div>
          <div class="metric-meta"><span>{{ $carte['aide'] }}</span></div>
        </article>
      </div>
    @endforeach
  </section>

  <div class="row g-3 mt-1">
    {{-- 1. Parrainage de l'État : même périmètre pour l'enveloppe, l'engagé et le versé (sessions dont la liste est arrêtée) --}}
    <div class="col-12 col-xl-7">
      <section class="oev-carte h-100">
        <h2 class="oev-carte-titre"><i class="bi bi-bank" aria-hidden="true"></i> Parrainage de l’État</h2>
        <div class="oev-infos">
          @if ($central)
            <div class="oev-info" title="Total des enveloppes des sessions dont la liste définitive est arrêtée."><span class="oev-info-label">Enveloppe</span><span class="oev-info-valeur">{{ $b['enveloppe'] === null ? 'Non renseignée' : Montant::fcfa($b['enveloppe']) }}</span></div>
          @endif
          <div class="oev-info" title="Somme des montants retenus des OEV de la liste définitive (zone, type d’appui et sexe choisis)."><span class="oev-info-label">Montant engagé</span><span class="oev-info-valeur">{{ $fcfa($b['engage']) }}</span></div>
          <div class="oev-info" title="Montants des OEV dont l’établissement a reçu les fonds (réception enregistrée)."><span class="oev-info-label">Versé aux établissements</span><span class="oev-info-valeur">{{ Montant::fcfa($b['verse']) }}</span></div>
          <div class="oev-info" title="Montant engagé moins le montant versé."><span class="oev-info-label">Reste à verser</span><span class="oev-info-valeur">{{ $fcfa($b['reste_a_verser']) }}</span></div>
          @if ($central)
            <div class="oev-info" title="Montant engagé rapporté à l’enveloppe des mêmes sessions."><span class="oev-info-label">Taux de consommation</span><span class="oev-info-valeur">{{ $b['taux'] === null ? '—' : $b['taux'] . ' %' }}</span></div>
          @endif
        </div>
        <div class="oev-infos mt-2">
          <div class="oev-info" title="OEV de la liste dont l’établissement a reçu les fonds."><span class="oev-info-label">OEV payés</span><span class="oev-info-valeur">{{ Montant::nombre($b['oev_payes']) }}</span></div>
          <div class="oev-info" title="OEV de la liste dont l’établissement n’a pas encore reçu les fonds (ou sans établissement)."><span class="oev-info-label">OEV à payer</span><span class="oev-info-valeur">{{ Montant::nombre($b['oev_a_payer']) }}</span></div>
          <div class="oev-info" title="OEV non payés à la clôture de la session : ils peuvent être retenus par une session ultérieure."><span class="oev-info-label">OEV reversés</span><span class="oev-info-valeur">{{ Montant::nombre($b['oev_reverses']) }}</span></div>
        </div>
        @if ($central)
          <p class="small text-muted mt-2 mb-0">
            {{ $b['sessions'] }} session(s) dont la liste est arrêtée{{ $f['session'] ? '' : ' en ' . $f['annee'] }}.
            @if ($b['sessions_en_cours']) {{ $b['sessions_en_cours'] }} session(s) en cours de sélection ne sont pas comptées. @endif
          </p>
        @endif
        @if ($central && $b['quotas'])
          <h3 class="h6 mt-3">Par région (quotas)</h3>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead><tr><th scope="col">Région</th><th scope="col" class="text-end">Quota</th><th scope="col" class="text-end">Engagé</th><th scope="col" class="text-end">Reste</th></tr></thead>
              <tbody>
                @foreach ($b['quotas'] as $ligne)
                  <tr>
                    <td>{{ $ligne['region'] }}</td>
                    <td class="text-end text-nowrap">{{ Montant::fcfa($ligne['quota']) }}</td>
                    <td class="text-end text-nowrap">{{ $ligne['engage'] === null ? '—' : Montant::fcfa($ligne['engage']) }}</td>
                    <td class="text-end text-nowrap @if (($ligne['reste'] ?? 0) < 0) text-danger @endif">{{ $ligne['reste'] === null ? '—' : Montant::fcfa($ligne['reste']) }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </section>
    </div>

    {{-- 2. Appuis des parrains : l'année entière (ils ne dépendent pas des sessions), avec les constats de remise --}}
    <div class="col-12 col-xl-5">
      <section class="oev-carte h-100">
        <h2 class="oev-carte-titre"><i class="bi bi-gift" aria-hidden="true"></i> Appuis des parrains · {{ $f['annee'] }}</h2>
        @if ($f['session'])
          <p class="small text-muted">Les appuis des parrains ne dépendent pas des sessions : ce bloc porte sur toute l’année {{ $f['annee'] }}.</p>
        @endif
        <div class="oev-infos">
          <div class="oev-info" title="Appuis enregistrés pour l’année (listes d’OEV remises aux parrains)."><span class="oev-info-label">Appuis</span><span class="oev-info-valeur">{{ Montant::nombre($pa['appuis']) }}</span></div>
          <div class="oev-info" title="Parrains actifs{{ $f['perimetre']->region ? ' ayant appuyé des OEV de la zone' : '' }}."><span class="oev-info-label">Parrains actifs</span><span class="oev-info-valeur">{{ $pa['actifs'] }}</span></div>
          <div class="oev-info" title="Somme des montants des appuis (les appuis en nature n’ont pas de montant)."><span class="oev-info-label">Montant</span><span class="oev-info-valeur">{{ Montant::fcfa($pa['montant']) }}</span></div>
        </div>
        <h3 class="h6 mt-3">Remise à l’enfant (constats des DP et DR)</h3>
        @include('parrainage.pilotage._barres', ['couleur' => 'success', 'base' => $pa['appuis'], 'lignes' => [
            ['libelle' => 'Reçus', 'total' => $pa['constats'][App\Models\AppuiPartenaire::RECU]],
            ['libelle' => 'Reçus en partie', 'total' => $pa['constats'][App\Models\AppuiPartenaire::RECU_EN_PARTIE]],
            ['libelle' => 'Non reçus', 'total' => $pa['constats'][App\Models\AppuiPartenaire::NON_RECU]],
            ['libelle' => 'À vérifier', 'total' => $pa['constats']['a_verifier']],
        ], 'vide' => 'Aucun appui de parrain pour cette année.'])
        @if ($pa['parParrain']->isNotEmpty())
          <h3 class="h6 mt-3">Par parrain</h3>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead><tr><th scope="col">Parrain</th><th scope="col" class="text-end">OEV</th><th scope="col" class="text-end">Montant</th></tr></thead>
              <tbody>
                @foreach ($pa['parParrain'] as $ligne)
                  <tr><td>{{ $ligne['libelle'] }}</td><td class="text-end">{{ $ligne['oev'] }}</td><td class="text-end text-nowrap">{{ Montant::fcfa($ligne['montant']) }}</td></tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <h3 class="h6 mt-3">Par nature d’appui</h3>
          <ul class="list-unstyled small mb-0">
            @foreach ($pa['parNature'] as $ligne)
              <li class="d-flex justify-content-between gap-2"><span>{{ $ligne['libelle'] }}</span><span class="text-muted text-nowrap">{{ $ligne['oev'] }} OEV · {{ Montant::fcfa($ligne['montant']) }}</span></li>
            @endforeach
          </ul>
        @endif
      </section>
    </div>

    {{-- 3. Couverture : la base (OEV actifs), puis qui les appuie --}}
    <div class="col-12 col-xl-5">
      <section class="oev-carte h-100">
        <h2 class="oev-carte-titre"><i class="bi bi-bullseye" aria-hidden="true"></i> Couverture</h2>
        @include('parrainage.pilotage._barres', ['couleur' => 'primary', 'base' => $c['eligibles'], 'lignes' => array_values(array_filter([
            ['libelle' => 'Parrainés par l’État', 'total' => $c['etat'] ?? 0],
            ['libelle' => 'Appuyés par un parrain', 'total' => $c['partenaires']],
            $c['les_deux'] === null ? null : ['libelle' => 'Par l’État et un parrain', 'total' => $c['les_deux']],
            ['libelle' => 'Appuyés (au total)', 'total' => $c['appuyes']],
        ])), 'vide' => 'Aucun OEV appuyé dans cette zone.'])
        <p class="small text-muted mt-3 mb-0">
          Pourcentages rapportés aux <strong>{{ Montant::nombre($c['eligibles']) }} OEV actifs</strong> de la zone.
          Couverture : <strong>{{ $c['taux'] === null ? '—' : $c['taux'] . ' %' }}</strong> (un OEV appuyé par l’État et par un parrain n’est compté qu’une fois).
        </p>
      </section>
    </div>

    {{-- 4. Résultats de fin d'année des parrainés de l'État --}}
    <div class="col-12 col-xl-7">
      <section class="oev-carte h-100">
        <h2 class="oev-carte-titre"><i class="bi bi-mortarboard" aria-hidden="true"></i> Résultats des parrainés de l’État · {{ $f['annee'] }}</h2>
        @if ($indicateurs['resultats'] === null)
          <p class="text-muted small mb-0">{{ $nd }}.</p>
        @else
          @include('parrainage.pilotage._barres', ['couleur' => 'primary', 'lignes' => $indicateurs['resultats'], 'base' => collect($indicateurs['resultats'])->sum('total'), 'vide' => 'Aucun suivi de fin d’année renseigné pour ces parrainés.'])
          <p class="small text-muted mt-3 mb-0">D’après les suivis de fin d’année (appui scolaire) des OEV parrainés par l’État ; les appuis des parrains n’ont pas de suivi.</p>
        @endif
      </section>
    </div>

    {{-- Profil des OEV appuyés (État ou parrain) --}}
    @php
      $totalProfil = $p['total'];
      $part = fn (int $n) => $totalProfil ? round($n / $totalProfil * 100) : 0;
      $garcons = (int) ($p['sexe']->firstWhere('libelle', Oev::SEXES['M'])['total'] ?? 0);
      $filles = (int) ($p['sexe']->firstWhere('libelle', Oev::SEXES['F'])['total'] ?? 0);
      $avecHandicap = (int) ($p['handicap']->first()['total'] ?? 0);
    @endphp
    <div class="col-12">
      <section class="oev-carte">
        <h2 class="oev-carte-titre"><i class="bi bi-person-badge" aria-hidden="true"></i> Profil des OEV appuyés (État ou parrain)</h2>
        @if ($totalProfil === 0)
          <p class="text-muted mb-0">Aucun OEV appuyé pour ces filtres.</p>
        @else
          <div class="pil-chiffres">
            <div class="pil-chiffre"><i class="bi bi-people" aria-hidden="true"></i><strong>{{ Montant::nombre($totalProfil) }}</strong><span>OEV appuyés</span></div>
            <div class="pil-chiffre pil-chiffre--filles"><i class="bi bi-gender-female" aria-hidden="true"></i><strong>{{ $part($filles) }} %</strong><span>{{ $filles }} fille(s)</span></div>
            <div class="pil-chiffre pil-chiffre--garcons"><i class="bi bi-gender-male" aria-hidden="true"></i><strong>{{ $part($garcons) }} %</strong><span>{{ $garcons }} garçon(s)</span></div>
            <div class="pil-chiffre"><i class="bi bi-universal-access" aria-hidden="true"></i><strong>{{ $part($avecHandicap) }} %</strong><span>{{ $avecHandicap }} en situation de handicap</span></div>
          </div>
          <div class="pil-blocs mt-4">
            <div class="pil-bloc">
              <h3 class="pil-bloc-titre"><i class="bi bi-calendar3" aria-hidden="true"></i> Âge</h3>
              @include('parrainage.pilotage._barres', ['couleur' => 'primary', 'lignes' => $p['age'], 'base' => $totalProfil])
            </div>
            <div class="pil-bloc">
              <h3 class="pil-bloc-titre"><i class="bi bi-mortarboard" aria-hidden="true"></i> Cycle ou filière</h3>
              @include('parrainage.pilotage._barres', ['couleur' => 'success', 'lignes' => $p['cycle']->filter(fn ($l) => $l['total'] > 0)->values(), 'base' => $totalProfil])
            </div>
            <div class="pil-bloc">
              <h3 class="pil-bloc-titre"><i class="bi bi-exclamation-diamond" aria-hidden="true"></i> Principales vulnérabilités</h3>
              @include('parrainage.pilotage._barres', ['couleur' => 'warning', 'lignes' => $p['vulnerabilites']->take(6), 'base' => $totalProfil, 'vide' => 'Aucune vulnérabilité renseignée.'])
              @if ($p['vulnerabilites']->count() > 6)
                <p class="small text-muted mt-2 mb-0">+ {{ $p['vulnerabilites']->count() - 6 }} autre(s) type(s). Un OEV peut cumuler plusieurs vulnérabilités.</p>
              @endif
            </div>
          </div>
        @endif
      </section>
    </div>
  </div>
</div>
@endsection
