{{--
  Onglets d'une session : Informations, Quotas (si actifs), Sélection, Paiement (liste validée), précédés de la
  marche à suivre (prochaine étape avec son bouton, puis les 7 étapes dans un bloc pliable). Variables : $session, $actif
--}}
@php
  $onglets = array_filter([
    'informations' => [route('parrainage.sessions.show', $session), 'bi-info-circle', 'Informations'],
    'quotas' => $session->quotas_actifs ? [route('parrainage.sessions.show', ['session' => $session, 'vue' => 'quotas']), 'bi-pie-chart', 'Quotas'] : null,
    'selection' => [route('parrainage.sessions.selection', $session), 'bi-funnel', 'Sélection des OEV'],
    'paiements' => in_array($session->etat, App\Services\Parrainage\PaiementsParrainage::ETATS_PAIEMENT, true) && App\Http\Controllers\PaiementSessionController::peutConsulter(auth()->user())
      ? [route('parrainage.sessions.paiements', $session), 'bi-bank', 'Paiement'] : null,
  ]);
  $etapesSession = app(App\Services\Parrainage\EtapesSession::class)->pour($session, auth()->user());
  $prochaine = collect($etapesSession)->firstWhere('etat', App\Services\Parrainage\EtapesSession::COURANTE);
  $numeroProchaine = $prochaine ? array_search($prochaine, $etapesSession, true) + 1 : null;
@endphp

{{-- Marche à suivre de la session : où en est-on, et quoi faire ensuite --}}
<section class="panel mt-3 py-3" aria-labelledby="titre-etapes-session">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h2 class="h6 mb-0 me-2" id="titre-etapes-session"><i class="bi bi-signpost-split me-1" aria-hidden="true"></i> Marche à suivre</h2>
    @if ($prochaine)
      <span class="badge rounded-pill text-bg-primary">Étape {{ $numeroProchaine }} / {{ count($etapesSession) }}</span>
      <span class="fw-semibold">Prochaine étape : {{ $prochaine['titre'] }}</span>
      <span class="small text-muted">— {{ $prochaine['texte'] }}</span>
      @if ($prochaine['lien'])
        <a class="btn btn-primary btn-sm ms-auto" href="{{ $prochaine['lien'][0] }}"><i class="bi bi-arrow-right-circle" aria-hidden="true"></i> {{ $prochaine['lien'][1] }}</a>
      @endif
    @else
      <span class="badge rounded-pill text-bg-success"><i class="bi bi-check-lg" aria-hidden="true"></i> Toutes les étapes sont faites</span>
    @endif
  </div>
  <div class="bloc-repliable mt-2" data-repliable="session-etapes" data-replie>
    <button class="bloc-repliable-titre" type="button" data-repliable-bouton aria-expanded="true">
      <i class="bi bi-chevron-down" aria-hidden="true"></i> Toutes les étapes
    </button>
    <ol class="row g-2 list-unstyled mb-0" data-repliable-corps>
      @foreach ($etapesSession as $i => $etape)
        <li class="col-md-6 col-xl-3">
          <div class="h-100 d-flex gap-2 p-2 rounded-3 {{ $etape['etat'] === 'courante' ? 'border border-primary bg-body' : '' }}">
            <span class="badge rounded-pill align-self-start {{ $etape['etat'] === 'faite' ? 'text-bg-success' : ($etape['etat'] === 'courante' ? 'text-bg-primary' : 'text-bg-light border') }}" aria-hidden="true">
              @if ($etape['etat'] === 'faite')<i class="bi bi-check-lg"></i>@else{{ $i + 1 }}@endif
            </span>
            <div>
              <strong class="d-block small">{{ $etape['titre'] }}
                <span class="visually-hidden">({{ $etape['etat'] === 'faite' ? 'faite' : ($etape['etat'] === 'courante' ? 'prochaine étape' : 'à venir') }})</span></strong>
              <span class="small text-muted d-block">{{ $etape['texte'] }}</span>
              @if ($etape['lien'])<a class="small" href="{{ $etape['lien'][0] }}">{{ $etape['lien'][1] }}</a>@endif
            </div>
          </div>
        </li>
      @endforeach
    </ol>
  </div>
</section>

<nav class="oev-onglets mt-3" aria-label="Vues de la session">
  @foreach ($onglets as $cle => [$url, $icone, $libelle])
    <a class="oev-onglet {{ $actif === $cle ? 'is-active' : '' }}" href="{{ $url }}" @if ($actif === $cle) aria-current="page" @endif>
      <i class="bi {{ $icone }}" aria-hidden="true"></i> {{ $libelle }}
    </a>
  @endforeach
</nav>
