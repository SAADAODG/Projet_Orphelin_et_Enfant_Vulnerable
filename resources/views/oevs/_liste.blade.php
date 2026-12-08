{{--
  Liste commune aux écrans du circuit des dossiers.
  Variables : $oevs, $etats, $compteurs, $filtres (fournis par le contrôleur), $lienVide (optionnel : url, label, icone)
              $route         nom de la route de la page (filtres et onglets)
              $carteTous     libellé d'une carte « tous les états », ou null si la page n'en a pas
              $messageVide   texte affiché quand l'onglet est vide
              $integrationLot (optionnel) cases à cocher et bouton « Intégrer la sélection » (dossiers validés, niveau central)
--}}
@use('App\Models\Oev')

@php
  $iconesEtats = [
    Oev::ETAT_BROUILLON => 'bi-pencil',
    Oev::ETAT_SOUMIS => 'bi-send',
    Oev::ETAT_NON_CONFORME => 'bi-x-octagon',
    Oev::ETAT_VALIDE => 'bi-patch-check',
    Oev::ETAT_COMPLEMENT => 'bi-arrow-repeat',
    Oev::ETAT_INTEGRE => 'bi-person-check',
    Oev::ETAT_REJETE => 'bi-slash-circle',
  ];
  $stylesEtats = [
    Oev::ETAT_BROUILLON => '',
    Oev::ETAT_SOUMIS => 'oev-stat--info',
    Oev::ETAT_NON_CONFORME => 'oev-stat--danger',
    Oev::ETAT_VALIDE => '',
    Oev::ETAT_COMPLEMENT => 'oev-stat--warning',
    Oev::ETAT_INTEGRE => 'oev-stat--success',
    Oev::ETAT_REJETE => 'oev-stat--rejete',
  ];
  $filtreActif = $filtres['statut'] || $filtres['recherche'] !== '' || $filtres['region_id'];
  // Localité choisie : conservée par les onglets d'état
  $localiteChoisie = array_filter(['region_id' => $filtres['region_id'], 'province_id' => $filtres['province_id']]) + ($parametresVue ?? []);
  $cartes = collect($etats)->map(fn ($e) => ['cle' => $e, 'label' => Oev::ETATS[$e], 'valeur' => $compteurs[$e] ?? 0, 'icone' => $iconesEtats[$e], 'style' => $stylesEtats[$e]]);
  if ($carteTous) {
    $cartes->prepend(['cle' => null, 'label' => $carteTous, 'valeur' => $compteurs->sum(), 'icone' => 'bi-folder2-open', 'style' => '']);
  }
  $colonnes = $cartes->count() >= 5 ? 'col-6 col-md-4 col-xxl' : 'col-6 col-xl';
@endphp

<section class="row g-3 mt-1 {{ $cartes->count() >= 5 ? 'oev-stats--compact' : '' }}" aria-label="Dossiers par état">
  @foreach ($cartes as $carte)
    <div class="{{ $colonnes }}">
      <a class="oev-stat {{ $carte['style'] }} {{ $filtres['etat'] === $carte['cle'] ? 'is-active' : '' }}"
         href="{{ route($route, ['etat' => $carte['cle'] ?? 'tous'] + $localiteChoisie) }}"
         @if ($filtres['etat'] === $carte['cle']) aria-current="true" @endif>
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
  <div class="panel-header">
    <div>
      <h2 class="h5 mb-1">
        {{ $filtres['etat'] ? Oev::ETATS[$filtres['etat']] : 'Tous les dossiers' }}
        <span class="badge rounded-pill text-bg-light border ms-1">{{ $oevs->total() }}</span>
      </h2>
      <p class="text-muted mb-0">
        @if ($filtreActif)
          Résultats filtrés — <a href="{{ route($route, array_filter(['etat' => $filtres['etat']]) + ($parametresVue ?? [])) }}" class="text-decoration-none">retirer les filtres</a>
        @else
          Cliquez sur un dossier pour ouvrir la fiche complète de l’enfant.
        @endif
      </p>
    </div>
  </div>

  <form class="oev-toolbar" method="GET" action="{{ route($route) }}" role="search">
    @if ($filtres['etat'])<input type="hidden" name="etat" value="{{ $filtres['etat'] }}">@endif
    @foreach ($parametresVue ?? [] as $cle => $valeur)<input type="hidden" name="{{ $cle }}" value="{{ $valeur }}">@endforeach
    <div class="oev-recherche">
      <i class="bi bi-search" aria-hidden="true"></i>
      <input class="form-control" name="q" type="search" value="{{ $filtres['recherche'] }}" placeholder="N° de dossier, code OEV, nom, prénom, tuteur, localité…" aria-label="Rechercher un dossier">
    </div>
    @include('partials.filtre-localite', ['localites' => $localites, 'regionId' => $filtres['region_id'], 'provinceId' => $filtres['province_id']])
    <label class="visually-hidden" for="filtre-statut">Filtrer par statut de l’enfant</label>
    <select id="filtre-statut" class="form-select" name="statut">
      <option value="">Tous les statuts</option>
      @foreach (Oev::STATUTS as $cle => $label)
        <option value="{{ $cle }}" @selected($filtres['statut'] === $cle)>{{ $label }}</option>
      @endforeach
    </select>
    <button class="btn btn-outline-primary btn-appliquer" type="submit" data-appliquer><i class="bi bi-search" aria-hidden="true"></i> Rechercher</button>
  </form>

  @if ($oevs->isEmpty())
    <div class="oev-vide">
      <div class="oev-vide-icone"><i class="bi {{ $filtreActif ? 'bi-search' : 'bi-inbox' }}" aria-hidden="true"></i></div>
      @if ($filtreActif)
        <h3 class="h5">Aucun dossier ne correspond à votre recherche</h3>
        <p class="text-muted">Essayez d’autres mots-clés ou retirez les filtres.</p>
      @else
        <h3 class="h5">{{ $messageVide }}</h3>
        @isset($lienVide)
          <a class="btn btn-primary mt-2" href="{{ $lienVide['url'] }}"><i class="bi {{ $lienVide['icone'] }}" aria-hidden="true"></i> {{ $lienVide['label'] }}</a>
        @endisset
      @endif
    </div>
  @else
    @php($integrationLot ??= false)
    @if ($integrationLot)
      {{-- Intégration de plusieurs dossiers : les cases de la liste sont rattachées à ce formulaire (attribut form) --}}
      <form id="formIntegrationLot" class="d-flex flex-wrap align-items-center gap-2 mb-3" method="POST" action="{{ route('oevs.integrer-lot') }}"
            data-confirm="Intégrer les dossiers cochés ? Chaque enfant devient OEV et reçoit son code OEV.">
        @csrf
        <button class="btn btn-success" type="submit" data-integrer-lot disabled>
          <i class="bi bi-person-check" aria-hidden="true"></i> Intégrer la sélection (<span data-nb-coches>0</span>)
        </button>
        <small class="text-muted">Cochez les dossiers à intégrer, ou tous ceux de la page avec la case de l’en-tête.</small>
        @error('oevs')<div class="text-danger small w-100">{{ $message }}</div>@enderror
      </form>
    @endif
    <div class="table-responsive">
      <table class="table align-middle mb-0 oev-liste">
        <thead>
          <tr>
            @if ($integrationLot)
              <th class="text-center" style="width: 2.5rem">
                <input class="form-check-input" type="checkbox" data-tout-cocher aria-label="Tout cocher (dossiers de la page)">
              </th>
            @endif
            <th>Référence</th><th>Nom</th><th class="d-none d-md-table-cell">Prénom(s)</th><th>Statut</th><th>Dossier</th>
            <th class="text-end"><span class="visually-hidden">Ouvrir</span></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($oevs as $oev)
            <tr data-href="{{ route('oevs.show', $oev) }}">
              @if ($integrationLot)
                <td class="text-center">
                  {{-- Dossier incomplet : il ne peut pas être intégré (complément à demander au DR) --}}
                  @if ($oev->estComplet())
                    <input class="form-check-input" type="checkbox" name="oevs[]" value="{{ $oev->id }}" form="formIntegrationLot" data-case-oev
                           aria-label="Cocher le dossier de {{ $oev->nomComplet() }}">
                  @else
                    <input class="form-check-input" type="checkbox" disabled title="Dossier incomplet : demandez un complément au DR"
                           aria-label="Dossier de {{ $oev->nomComplet() }} incomplet : intégration impossible">
                  @endif
                </td>
              @endif
              <td>
                <a class="oev-code text-decoration-none {{ $oev->code ? '' : 'oev-code--dossier' }}" href="{{ route('oevs.show', $oev) }}">{{ $oev->reference() }}<span class="visually-hidden"> : ouvrir le dossier de {{ $oev->nomComplet() }}</span></a>
              </td>
              <td>
                <div class="d-flex align-items-center gap-3">
                  <span class="oev-avatar oev-avatar--{{ $oev->sexe }}" aria-hidden="true">{{ $oev->initiales() }}</span>
                  <span>
                    <span class="oev-nom d-block">{{ $oev->nom }}</span>
                    <span class="d-md-none small text-muted">{{ $oev->prenom }}</span>
                  </span>
                </div>
              </td>
              <td class="d-none d-md-table-cell">{{ $oev->prenom }}</td>
              <td><span class="oev-statut oev-statut--{{ $oev->statut }}">{{ $oev->libelle('statut', Oev::STATUTS) }}</span></td>
              <td>
                <span class="badge rounded-pill text-bg-{{ $oev->couleurEtat() }}">{{ $oev->libelleEtat() }}</span>
                {{-- Délai de traitement dépassé (10 jours) : signalé, sans blocage --}}
                @if ($oev->enRetard())
                  <span class="badge rounded-pill text-bg-danger" title="En attente depuis {{ $oev->joursEnAttente() }} jours (délai : {{ Oev::DELAI_TRAITEMENT_JOURS }} jours)"><i class="bi bi-alarm me-1" aria-hidden="true"></i>En retard · {{ $oev->joursEnAttente() }} j</span>
                @elseif ($oev->joursEnAttente() !== null)
                  <small class="d-block text-muted mt-1">En attente depuis {{ $oev->joursEnAttente() }} j</small>
                @endif
                @if ($oev->estDesactive())
                  <span class="badge rounded-pill text-bg-dark" title="{{ $oev->libelleMotifDesactivation() }}">Désactivé</span>
                @elseif ($oev->desactivationDemandee())
                  <span class="badge rounded-pill text-bg-warning">Désactivation demandée</span>
                @endif
                @if ($oev->estModifiable())
                  @if ($oev->estComplet())
                    <small class="d-block text-success fw-semibold mt-1"><i class="bi bi-send" aria-hidden="true"></i> Prêt à soumettre au DR</small>
                  @else
                    <small class="d-block text-muted mt-1">{{ count($oev->piecesFournies()) }}/{{ count($oev->piecesRequises()) }} pièce(s)</small>
                  @endif
                @elseif ($oev->statut_dossier !== Oev::ETAT_REJETE && ! $oev->estComplet())
                  {{-- Dossier déjà transmis mais incomplet (pièce ajoutée à la liste, ou dossier ancien) --}}
                  <small class="d-block text-danger fw-semibold mt-1"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Pièces incomplètes ({{ count($oev->piecesFournies()) }}/{{ count($oev->piecesRequises()) }})</small>
                @endif
              </td>
              <td class="text-end"><span class="oev-ouvrir"><i class="bi bi-chevron-right" aria-hidden="true"></i></span></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
      <small class="text-muted">Affichage de {{ $oevs->firstItem() }} à {{ $oevs->lastItem() }} sur {{ $oevs->total() }} dossier(s)</small>
      {{ $oevs->links() }}
    </div>
  @endif
</section>

@push('scripts')
<script nonce="{{ $cspNonce }}">
  // Toute la ligne ouvre la fiche (la référence reste un vrai lien pour le clavier et le clic molette)
  document.querySelectorAll('.oev-liste tr[data-href]').forEach(function (ligne) {
    ligne.addEventListener('click', function (e) {
      if (e.target.closest('a, input, label')) { return; }
      if (e.ctrlKey || e.metaKey) { window.open(ligne.dataset.href, '_blank'); } else { window.location = ligne.dataset.href; }
    });
  });

  // Intégration de plusieurs dossiers : « tout cocher » et nombre de dossiers cochés sur le bouton
  (function () {
    var bouton = document.querySelector('[data-integrer-lot]');
    if (!bouton) { return; }
    var tout = document.querySelector('[data-tout-cocher]');
    var cases = Array.prototype.slice.call(document.querySelectorAll('[data-case-oev]'));
    var maj = function () {
      var nb = cases.filter(function (c) { return c.checked; }).length;
      bouton.querySelector('[data-nb-coches]').textContent = nb;
      bouton.disabled = nb === 0;
      if (tout) { tout.checked = nb > 0 && nb === cases.length; tout.indeterminate = nb > 0 && nb < cases.length; }
    };
    cases.forEach(function (c) { c.addEventListener('change', maj); });
    if (tout) {
      tout.addEventListener('change', function () { cases.forEach(function (c) { c.checked = tout.checked; }); maj(); });
    }
    maj();
  })();
</script>
@endpush
