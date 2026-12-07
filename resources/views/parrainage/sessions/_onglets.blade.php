{{--
  Onglets d'une session : Informations, Quotas (si actifs), Sélection, Paiement (liste validée), précédés de la
  marche à suivre en frise (4 étapes, comme « Constituer dossier enfant »), puis la prochaine étape avec son bouton.
  Variables : $session, $actif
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

{{-- Marche à suivre de la session : frise des 4 étapes (faite, en cours, à venir), puis la prochaine étape et son bouton --}}
<section class="panel mt-3 py-3" aria-labelledby="titre-etapes-session">
  <h2 class="visually-hidden" id="titre-etapes-session">Marche à suivre</h2>
  <ol class="frise mb-3" aria-label="Étapes de la session">
    @foreach ($etapesSession as $i => $etape)
      @php($classe = match ($etape['etat']) { 'faite' => 'is-done', 'courante' => 'is-active', default => '' })
      <li class="{{ $classe }}" @if ($etape['etat'] === 'courante') aria-current="step" @endif>
        {{-- Détail de l'étape au survol (title) : la frise reste sur deux lignes --}}
        @php($infobulle = $etape['texte'] . ($etape['lien'] ? ' — ' . $etape['lien'][1] : ''))
        @if ($etape['lien'])<a class="frise-etape" href="{{ $etape['lien'][0] }}" title="{{ $infobulle }}">@else<span class="frise-etape" title="{{ $infobulle }}">@endif
          <span class="frise-point">
            @if ($etape['etat'] === 'faite')<i class="bi bi-check-lg" aria-hidden="true"></i>@else<i class="bi {{ $etape['icone'] }}" aria-hidden="true"></i>@endif
          </span>
          <span>
            <span class="frise-num">Étape {{ $i + 1 }}</span>
            {{ $etape['titre'] }}
            <span class="visually-hidden">({{ $etape['etat'] === 'faite' ? 'faite' : ($etape['etat'] === 'courante' ? 'prochaine étape' : 'à venir') }})</span>
          </span>
        @if ($etape['lien'])</a>@else</span>@endif
      </li>
    @endforeach
  </ol>
  <div class="d-flex flex-wrap align-items-center gap-2 border-top pt-3">
    @if ($prochaine)
      <span class="badge rounded-pill text-bg-primary">Étape {{ $numeroProchaine }} / {{ count($etapesSession) }}</span>
      <span class="fw-semibold" title="{{ $prochaine['texte'] }}">Prochaine étape : {{ $prochaine['titre'] }}</span>
      @if ($prochaine['lien'])
        <a class="btn btn-primary btn-sm ms-auto" href="{{ $prochaine['lien'][0] }}"><i class="bi bi-arrow-right-circle" aria-hidden="true"></i> {{ $prochaine['lien'][1] }}</a>
      @endif
    @else
      <span class="badge rounded-pill text-bg-success"><i class="bi bi-check-lg" aria-hidden="true"></i> Toutes les étapes sont faites</span>
    @endif
  </div>
</section>

<nav class="oev-onglets mt-3" aria-label="Vues de la session">
  @foreach ($onglets as $cle => [$url, $icone, $libelle])
    <a class="oev-onglet {{ $actif === $cle ? 'is-active' : '' }}" href="{{ $url }}" @if ($actif === $cle) aria-current="page" @endif>
      <i class="bi {{ $icone }}" aria-hidden="true"></i> {{ $libelle }}
    </a>
  @endforeach
</nav>
