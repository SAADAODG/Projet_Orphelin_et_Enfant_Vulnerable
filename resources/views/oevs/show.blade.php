@extends('layouts.app')

@use('App\Models\Oev')

@section('title', $oev->reference() . ' | OEV')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/oev.css') }}">
@endpush

@php
  // Seules les pièces qui s'appliquent à cet enfant sont exigées (ex. pas d'acte s'il n'en a pas)
  $piecesRequises = $oev->piecesRequises();
  $totalPieces = count($piecesRequises);
  $pieces = count($oev->piecesFournies());
  $pourcentage = $totalPieces ? (int) round($pieces / $totalPieces * 100) : 100;
  $photo = $documents->get('photo');
  $utilisateur = auth()->user();
  $etat = $oev->statut_dossier;
  $peutModifier = $oev->peutEtreModifiePar($utilisateur);          // DP en constitution, ou DR sur demande de complément
  $estDp = $oev->estModifiable() && $utilisateur->can('constituer dossiers');
  $estDrADecider = $oev->attendDecisionDr() && $utilisateur->can('valider dossiers');
  $estCentral = $utilisateur->can('intégrer OEV');

  // Page de retour selon le rôle et l'étape du dossier
  $retour = match (true) {
      $oev->estIntegre()
          => ['route' => 'oevs.liste', 'label' => 'Liste des OEV', 'icone' => 'bi-person-lines-fill'],
      $estCentral && in_array($etat, [Oev::ETAT_VALIDE, Oev::ETAT_COMPLEMENT, Oev::ETAT_REJETE], true)
          => ['route' => 'oevs.integration', 'label' => 'Intégration des OEV', 'icone' => 'bi-person-check'],
      $utilisateur->can('valider dossiers') && in_array($etat, [Oev::ETAT_SOUMIS, Oev::ETAT_COMPLEMENT, Oev::ETAT_VALIDE, Oev::ETAT_NON_CONFORME, Oev::ETAT_REJETE], true)
          => ['route' => 'oevs.validation', 'label' => 'Validation des dossiers', 'icone' => 'bi-patch-check'],
      $utilisateur->can('constituer dossiers')
          => ['route' => 'oevs.index', 'label' => 'Constituer dossier enfant', 'icone' => 'bi-file-earmark-medical'],
      $utilisateur->can('valider dossiers')
          => ['route' => 'oevs.validation', 'label' => 'Validation des dossiers', 'icone' => 'bi-patch-check'],
      $utilisateur->can('intégrer OEV')
          => ['route' => 'oevs.integration', 'label' => 'Intégration des OEV', 'icone' => 'bi-person-check'],
      default => ['route' => 'dashboard', 'label' => 'Tableau de bord', 'icone' => 'bi-speedometer2'],
  };

  // Parcours : DP (constitution, soumission) → DR (vérification) → central (intégration)
  $rejeteParDr = $etat === Oev::ETAT_REJETE && $oev->rejete_niveau === Oev::REJET_DR;
  $rejeteParCentral = $etat === Oev::ETAT_REJETE && $oev->rejete_niveau === Oev::REJET_CENTRAL;
  $detailRejet = $oev->rejete_at?->format('d/m/Y') . ($oev->auteurRejet ? ' · ' . $oev->auteurRejet->name : '');
  $verifie = in_array($etat, [Oev::ETAT_VALIDE, Oev::ETAT_INTEGRE], true) || $rejeteParCentral;
  $parcours = [
      [
          'niveau' => 'DP', 'titre' => 'Dossier constitué', 'icone' => 'bi-folder-plus', 'etat' => 'faite',
          'detail' => $oev->created_at?->format('d/m/Y') . ($oev->createur ? ' · ' . $oev->createur->name : ''),
      ],
      [
          'niveau' => 'DP', 'titre' => 'Soumis au DR', 'icone' => 'bi-send',
          'etat' => $oev->soumis_at && $etat !== Oev::ETAT_BROUILLON ? 'faite' : ($estDp ? 'courante' : 'a-venir'),
          'detail' => $oev->soumis_at ? $oev->soumis_at->format('d/m/Y') . ($oev->soumetteur ? ' · ' . $oev->soumetteur->name : '') : 'En attente de soumission',
      ],
      match (true) {
          $etat === Oev::ETAT_COMPLEMENT => [
              'niveau' => 'DR', 'icone' => 'bi-arrow-repeat', 'etat' => 'courante',
              'titre' => 'Complément demandé par le central',
              'detail' => $oev->complement_at?->format('d/m/Y') . ($oev->demandeurComplement ? ' · ' . $oev->demandeurComplement->name : '') . ' — en attente du DR',
          ],
          $rejeteParDr => [
              'niveau' => 'DR', 'icone' => 'bi-slash-circle', 'etat' => 'refusee',
              'titre' => 'Rejeté par le DR', 'detail' => $detailRejet,
          ],
          default => [
              'niveau' => 'DR', 'icone' => $etat === Oev::ETAT_NON_CONFORME ? 'bi-x-lg' : 'bi-patch-check',
              'titre' => $etat === Oev::ETAT_NON_CONFORME ? 'Jugé non conforme' : ($verifie ? 'Conforme — validé' : 'Vérification de la conformité'),
              'etat' => $etat === Oev::ETAT_NON_CONFORME ? 'refusee' : ($verifie ? 'faite' : ($etat === Oev::ETAT_SOUMIS ? 'courante' : 'a-venir')),
              'detail' => $oev->verifie_at && $etat !== Oev::ETAT_SOUMIS
                  ? $oev->verifie_at->format('d/m/Y') . ($oev->verificateur ? ' · ' . $oev->verificateur->name : '')
                  : ($etat === Oev::ETAT_SOUMIS ? 'En cours de vérification' : 'Après soumission'),
          ],
      },
      $rejeteParCentral
          ? ['niveau' => 'Central', 'titre' => 'Rejeté par le niveau central', 'icone' => 'bi-slash-circle', 'etat' => 'refusee', 'detail' => $detailRejet]
          : [
              'niveau' => 'Central', 'titre' => $oev->estIntegre() ? 'Intégré — ' . $oev->code : 'Intégration comme OEV', 'icone' => 'bi-person-check',
              'etat' => $oev->estIntegre() ? 'faite' : ($etat === Oev::ETAT_VALIDE ? 'courante' : 'a-venir'),
              'detail' => $oev->integre_at
                  ? $oev->integre_at->format('d/m/Y') . ($oev->integrateur ? ' · ' . $oev->integrateur->name : '')
                  : match (true) {
                      $rejeteParDr => 'Dossier clos',
                      $etat === Oev::ETAT_COMPLEMENT => 'En attente du complément',
                      default => 'Après validation du DR',
                  },
          ],
  ];
  // Drapeaux de l'en-tête : étape suivante du circuit, et pièces à fournir tant que le dossier est chez le DP ou le DR
  $etapeSuivante = match ($etat) {
      Oev::ETAT_BROUILLON, Oev::ETAT_NON_CONFORME => 'soumettre au DR',
      Oev::ETAT_SOUMIS => 'vérification par le DR',
      Oev::ETAT_COMPLEMENT => 'complément par le DR',
      Oev::ETAT_VALIDE => 'intégration par le niveau central',
      default => null,
  };
  $piecesAFournir = $etapeSuivante && $etat !== Oev::ETAT_VALIDE ? count(array_diff_key($piecesRequises, array_flip($oev->piecesFournies()))) : 0;
  // Pièces affichées : exigées, puis facultatives (demande manuscrite) ; pièces exigées encore manquantes
  $piecesAffichees = $oev->piecesAcceptees();
  $piecesManquantes = mb_strtolower(implode(', ', array_diff_key($piecesRequises, array_flip($oev->piecesFournies()))));
  $iconesPieces = [
    'demande_manuscrite' => 'bi-envelope-paper',
    'fiche_frais' => 'bi-cash-coin',
    'acte_naissance' => 'bi-file-earmark-text',
    'certificat_scolarite' => 'bi-journal-bookmark',
    'photo' => 'bi-camera',
    'cnib_tuteur' => 'bi-person-badge',
    'bulletin' => 'bi-award',
    'enquete_sociale' => 'bi-clipboard2-check',
  ];
  $info = function (string $label, $valeur) {
      $vide = $valeur === null || $valeur === '';
      return '<div class="oev-info"><span class="oev-info-label">' . e($label) . '</span><span class="oev-info-valeur' . ($vide ? ' is-vide' : '') . '">' . ($vide ? 'Non renseigné' : e($valeur)) . '</span></div>';
  };
  // Information facultative : n'est affichée que si elle est renseignée
  $infoSi = fn (string $label, $valeur) => ($valeur === null || $valeur === '') ? '' : $info($label, $valeur);
  $ouiNon = fn ($booleen) => $booleen === null ? null : ($booleen ? 'Oui' : 'Non');
@endphp

@section('content')
<div class="container-fluid px-3 px-lg-4 py-4">
  <nav aria-label="Fil d’Ariane" class="mb-3">
    <ol class="breadcrumb mb-0 small">
      <li class="breadcrumb-item"><a class="text-decoration-none" href="{{ route($retour['route']) }}"><i class="bi {{ $retour['icone'] }} me-1" aria-hidden="true"></i>{{ $retour['label'] }}</a></li>
      <li class="breadcrumb-item active" aria-current="page">{{ $oev->reference() }}</li>
    </ol>
  </nav>


  {{-- En-tête --}}
  <section class="oev-hero">
    <div class="oev-hero-banniere"></div>
    <div class="oev-hero-corps">
      @if ($photo)
        <img class="oev-avatar" src="{{ route('oevs.documents.show', [$oev, $photo]) }}" alt="{{ $oev->nomComplet() }}">
      @else
        <span class="oev-avatar oev-avatar--{{ $oev->sexe }}" aria-hidden="true">{{ $oev->initiales() }}</span>
      @endif

      <div class="oev-hero-identite">
        <h1>{{ $oev->nom }} <span>{{ $oev->prenom }}</span></h1>
        <div class="oev-puces">
          <span class="oev-code {{ $oev->code ? '' : 'oev-code--dossier' }}" title="{{ $oev->code ? 'Code OEV' : 'Numéro de dossier' }}">{{ $oev->reference() }}</span>
          <span class="badge rounded-pill text-bg-{{ $oev->couleurEtat() }}">{{ $oev->libelleEtat() }}</span>
          @if ($etapeSuivante)
            <span class="badge rounded-pill text-bg-primary"><i class="bi bi-flag-fill me-1" aria-hidden="true"></i>Étape suivante : {{ $etapeSuivante }}</span>
          @endif
          @if ($piecesAFournir)
            <span class="badge rounded-pill text-bg-warning"><i class="bi bi-flag me-1" aria-hidden="true"></i>{{ $piecesAFournir }} pièce(s) à fournir</span>
          @endif
          <span class="oev-statut oev-statut--{{ $oev->statut }}">{{ $oev->libelle('statut', Oev::STATUTS) }}</span>
          <span class="oev-puce"><i class="bi {{ $oev->sexe === 'F' ? 'bi-gender-female' : 'bi-gender-male' }}" aria-hidden="true"></i>{{ $oev->libelle('sexe', Oev::SEXES) }}</span>
          <span class="oev-puce"><i class="bi bi-cake2" aria-hidden="true"></i>{{ $oev->age() }} ans</span>
          @if ($oev->ageLimiteAtteint())
            <span class="badge rounded-pill text-bg-danger" title="Âge de sortie : {{ $oev->ageLimite() }} ans (Paramètres > Âge des OEV)"><i class="bi bi-hourglass-bottom" aria-hidden="true"></i> Âge de sortie atteint</span>
          @endif
          @if ($oev->handicap)
            <span class="oev-puce"><i class="bi bi-universal-access" aria-hidden="true"></i>{{ $oev->nature_handicap ?: 'Situation de handicap' }}</span>
          @endif
        </div>
      </div>

      <div class="d-flex align-items-center gap-3">
        <div class="oev-anneau {{ $pieces >= $totalPieces ? 'is-complet' : '' }}" style="--p: {{ $pourcentage }}" aria-hidden="true">
          <span>{{ $pieces }}/{{ $totalPieces }}</span>
        </div>
        <div class="small">
          <span class="visually-hidden">Dossier : {{ $pieces }} pièce(s) sur {{ $totalPieces }}.</span>
          <div class="fw-bold">{{ $pieces >= $totalPieces ? 'Dossier complet' : ($pieces ? 'Dossier incomplet' : 'Aucune pièce') }}</div>
          <div class="text-muted">pièces fournies</div>
        </div>
      </div>

      @if ($peutModifier)
        <div class="oev-hero-actions w-100 justify-content-end">
          <a class="btn btn-outline-primary" href="{{ route('oevs.edit', $oev) }}"><i class="bi bi-pencil-square" aria-hidden="true"></i> Modifier / compléter</a>
          @if ($estDp)
            <form method="POST" action="{{ route('oevs.destroy', $oev) }}" data-confirm="Supprimer ce dossier ?" data-confirm-danger>
              @csrf @method('DELETE')
              <button class="btn btn-outline-danger" type="submit"><i class="bi bi-trash" aria-hidden="true"></i> Supprimer</button>
            </form>
          @endif
        </div>
      @endif
    </div>
  </section>

  {{-- Action attendue selon l'étape du circuit et le rôle de l'utilisateur --}}
  @if ($estDp)
    @if ($etat === Oev::ETAT_NON_CONFORME)
      <section class="oev-action oev-action--danger mt-3">
        <div>
          <div class="fw-bold"><i class="bi bi-x-octagon me-1" aria-hidden="true"></i> Dossier jugé non conforme par le DR{{ $oev->verificateur ? ' (' . $oev->verificateur->name . ')' : '' }}</div>
          <div class="small mt-1"><strong>Motif :</strong> {{ $oev->motif_non_conformite }}</div>
          <div class="small text-muted mt-1">Corrigez le dossier puis soumettez-le à nouveau.</div>
        </div>
      </section>
    @endif
    <section class="oev-action mt-3">
      <div>
        <div class="fw-bold"><i class="bi bi-send me-1" aria-hidden="true"></i> Étape suivante : soumettre le dossier au DR</div>
        <div class="small text-muted">
          @if ($oev->estComplet())
            Le dossier est complet. Une fois soumis, il ne pourra plus être modifié sauf s’il est jugé non conforme.
          @else
            Il manque : {{ $piecesManquantes }}. Le dossier doit être complet pour être soumis.
          @endif
        </div>
      </div>
      <form method="POST" action="{{ route('oevs.soumettre', $oev) }}" data-confirm="Soumettre ce dossier au DR ?">
        @csrf
        <button class="btn btn-primary" type="submit" @disabled(! $oev->estComplet())><i class="bi bi-send" aria-hidden="true"></i> Soumettre au DR</button>
      </form>
    </section>
  @elseif ($estDrADecider)
    @if ($etat === Oev::ETAT_COMPLEMENT)
      <section class="oev-action oev-action--warning mt-3">
        <div>
          <div class="fw-bold"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i> Complément demandé par le niveau central{{ $oev->demandeurComplement ? ' (' . $oev->demandeurComplement->name . ')' : '' }}{{ $oev->complement_at ? ' le ' . $oev->complement_at->format('d/m/Y') : '' }}</div>
          <div class="small mt-1"><strong>Demande :</strong> {{ $oev->motif_complement }}</div>
          <div class="small text-muted mt-1">Complétez le dossier vous-même puis validez-le, ou renvoyez-le au DP si vous ne pouvez pas apporter le complément.</div>
        </div>
      </section>
    @endif
    <section class="oev-action mt-3">
      <div>
        @if ($etat === Oev::ETAT_COMPLEMENT)
          <div class="fw-bold"><i class="bi bi-patch-check me-1" aria-hidden="true"></i> Traitement du complément (DR)</div>
          <div class="small text-muted">Une fois le dossier complété, validez-le pour le renvoyer au niveau central.</div>
        @else
          <div class="fw-bold"><i class="bi bi-patch-check me-1" aria-hidden="true"></i> Vérification de la conformité (DR)</div>
          <div class="small text-muted">Contrôlez les informations et les pièces ci-dessous, puis rendez votre décision.</div>
        @endif
        {{-- Un dossier incomplet ne peut pas être validé : il n'arrive au niveau central que complet --}}
        @unless ($oev->estComplet())
          <div class="small text-danger mt-1"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Dossier incomplet : il manque {{ $piecesManquantes }}. Il ne peut pas être validé.</div>
        @endunless
      </div>
      <div class="d-flex flex-wrap gap-2">
        @if ($etat === Oev::ETAT_COMPLEMENT)
          <a class="btn btn-outline-primary" href="{{ route('oevs.edit', $oev) }}"><i class="bi bi-pencil-square" aria-hidden="true"></i> Compléter le dossier</a>
        @endif
        <form method="POST" action="{{ route('oevs.conforme', $oev) }}" data-confirm="{{ $etat === Oev::ETAT_COMPLEMENT ? 'Valider ce dossier et le renvoyer au niveau central ?' : 'Déclarer ce dossier conforme et le valider ?' }}">
          @csrf
          <button class="btn btn-success" type="submit" @disabled(! $oev->estComplet())><i class="bi bi-check2-circle" aria-hidden="true"></i> {{ $etat === Oev::ETAT_COMPLEMENT ? 'Valider et renvoyer au central' : 'Conforme — valider' }}</button>
        </form>
        <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#formNonConforme" aria-expanded="{{ $errors->has('motif_non_conformite') ? 'true' : 'false' }}" aria-controls="formNonConforme">
          <i class="bi {{ $etat === Oev::ETAT_COMPLEMENT ? 'bi-arrow-return-left' : 'bi-x-circle' }}" aria-hidden="true"></i> {{ $etat === Oev::ETAT_COMPLEMENT ? 'Renvoyer au DP' : 'Non conforme' }}
        </button>
        @include('oevs._rejet', ['cible' => 'bouton'])
      </div>
      @include('oevs._rejet', ['cible' => 'formulaire'])
      <form class="collapse w-100 {{ $errors->has('motif_non_conformite') ? 'show' : '' }}" id="formNonConforme" method="POST" action="{{ route('oevs.non-conforme', $oev) }}">
        @csrf
        <label class="form-label fw-semibold" for="motif_non_conformite">{{ $etat === Oev::ETAT_COMPLEMENT ? 'Ce que le DP doit compléter' : 'Motif de non-conformité' }} (transmis au DP) <span class="text-danger">*</span></label>
        <textarea class="form-control @error('motif_non_conformite') is-invalid @enderror" id="motif_non_conformite" name="motif_non_conformite" rows="3" maxlength="2000" required placeholder="ex : acte de naissance illisible, certificat de scolarité de l’année précédente…">{{ old('motif_non_conformite', $etat === Oev::ETAT_COMPLEMENT ? 'Complément demandé par le niveau central : ' . $oev->motif_complement : '') }}</textarea>
        <button class="btn btn-danger mt-2" type="submit"><i class="bi bi-arrow-return-left" aria-hidden="true"></i> Renvoyer au DP pour correction</button>
      </form>
    </section>
  @elseif ($etat === Oev::ETAT_VALIDE && $estCentral)
    <section class="oev-action oev-action--success mt-3">
      <div>
        @if ($oev->estComplet())
          <div class="fw-bold"><i class="bi bi-person-check me-1" aria-hidden="true"></i> Dossier validé par le DR : prêt pour l’intégration</div>
          <div class="small text-muted">En l’intégrant, l’enfant devient OEV et reçoit son code OEV. S’il manque une information ou une pièce, demandez un complément au DR.</div>
        @else
          <div class="fw-bold text-danger"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> Dossier validé par le DR, mais incomplet</div>
          <div class="small">Il manque {{ $piecesManquantes }}. Il ne peut pas être intégré : demandez un complément au DR.</div>
        @endif
      </div>
      <div class="d-flex flex-wrap gap-2">
        <form method="POST" action="{{ route('oevs.integrer', $oev) }}" data-confirm="Intégrer cet enfant comme OEV ?">
          @csrf
          <button class="btn btn-success" type="submit" @disabled(! $oev->estComplet())><i class="bi bi-person-check" aria-hidden="true"></i> Intégrer comme OEV</button>
        </form>
        <button class="btn btn-outline-warning" type="button" data-bs-toggle="collapse" data-bs-target="#formComplement" aria-expanded="{{ $errors->has('motif_complement') ? 'true' : 'false' }}" aria-controls="formComplement">
          <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Demander un complément
        </button>
        @include('oevs._rejet', ['cible' => 'bouton'])
      </div>
      @include('oevs._rejet', ['cible' => 'formulaire'])
      <form class="collapse w-100 {{ $errors->has('motif_complement') ? 'show' : '' }}" id="formComplement" method="POST" action="{{ route('oevs.complement', $oev) }}">
        @csrf
        <label class="form-label fw-semibold" for="motif_complement">Complément attendu (transmis au DR) <span class="text-danger">*</span></label>
        <textarea class="form-control @error('motif_complement') is-invalid @enderror" id="motif_complement" name="motif_complement" rows="3" maxlength="2000" required placeholder="ex : fournir le RIB à jour de la structure, préciser la classe de l’année en cours…">{{ old('motif_complement') }}</textarea>
        <button class="btn btn-warning mt-2" type="submit"><i class="bi bi-send" aria-hidden="true"></i> Envoyer la demande au DR</button>
      </form>
    </section>
  @elseif ($etat === Oev::ETAT_COMPLEMENT)
    {{-- Suivi (central, DP…) : le dossier est chez le DR --}}
    <section class="oev-action oev-action--warning mt-3">
      <div>
        <div class="fw-bold"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i> Complément demandé{{ $oev->complement_at ? ' le ' . $oev->complement_at->format('d/m/Y') : '' }} — en attente du DR</div>
        <div class="small mt-1"><strong>Demande :</strong> {{ $oev->motif_complement }}</div>
      </div>
    </section>
  @elseif ($etat === Oev::ETAT_REJETE)
    {{-- Dossier clos : visible de tous, avec le motif --}}
    <section class="oev-action oev-action--rejet mt-3">
      <div>
        <div class="fw-bold">
          <i class="bi bi-slash-circle me-1" aria-hidden="true"></i>
          Dossier rejeté par {{ $oev->rejete_niveau === Oev::REJET_CENTRAL ? 'le niveau central' : 'le DR' }}{{ $oev->auteurRejet ? ' (' . $oev->auteurRejet->name . ')' : '' }}{{ $oev->rejete_at ? ' le ' . $oev->rejete_at->format('d/m/Y') : '' }}
        </div>
        <div class="small mt-1"><strong>Motif :</strong> {{ $oev->motif_rejet }}</div>
        <div class="small text-muted mt-1">Le dossier est clos : il ne peut plus être modifié ni intégré.</div>
      </div>
    </section>
  @endif

  @if ($oev->estIntegre())
    @include('oevs._desactivation')
  @endif

  <div class="row g-3 mt-1">
    <div class="col-12 col-xl-8">
      <div class="d-flex flex-column gap-3 h-100">
        {{-- Enfant --}}
        <section class="oev-carte">
          <h2 class="oev-carte-titre"><i class="bi bi-person" aria-hidden="true"></i> Identité de l’enfant</h2>
          <div class="oev-infos">
            {!! $info('Nom', $oev->nom) !!}
            {!! $info('Prénom(s)', $oev->prenom) !!}
            {!! $info('Sexe', $oev->libelle('sexe', Oev::SEXES)) !!}
            {!! $info('Date de naissance', $oev->date_naissance->format('d/m/Y') . ' (' . $oev->age() . ' ans)' . ($oev->date_naissance_estimee ? ' — estimée' : '')) !!}
            {!! $infoSi('Lieu de naissance', $oev->lieuDeNaissance()) !!}
            {!! $infoSi('Nationalité', $oev->nationalite) !!}
            {!! $infoSi('Acte de naissance', $oev->a_acte_naissance === null ? null : ($oev->a_acte_naissance ? 'Oui' . ($oev->numero_acte_naissance ? ' — n° ' . $oev->numero_acte_naissance : '') : 'Non')) !!}
            {!! $infoSi('Groupe de population', $oev->groupe_population ? $oev->libelle('groupe_population', Oev::groupesPopulation()) : null) !!}
            {!! $info('Statut OEV', $oev->libelle('statut', Oev::STATUTS)) !!}
          </div>
        </section>

        {{-- Parents --}}
        <section class="oev-carte">
          <h2 class="oev-carte-titre"><i class="bi bi-diagram-3" aria-hidden="true"></i> Parents</h2>
          <div class="row g-3">
            @foreach (['mere' => ['Mère', 'mere_vivante'], 'pere' => ['Père', 'pere_vivant']] as $parent => [$titreParent, $champVivant])
              <div class="col-md-6">
                <div class="oev-annee h-100">
                  <h3>{{ $titreParent }}</h3>
                  <dl>
                    <div><dt>Nom et prénoms</dt><dd>{{ trim($oev->{"{$parent}_nom"} . ' ' . $oev->{"{$parent}_prenoms"}) ?: '—' }}</dd></div>
                    <div>
                      <dt>En vie ?</dt>
                      <dd>
                        @if ($oev->{$champVivant})
                          <span class="badge rounded-pill text-bg-{{ ['oui' => 'success', 'non' => 'dark', 'ne_sait_pas' => 'secondary'][$oev->{$champVivant}] ?? 'secondary' }}">{{ $oev->libelle($champVivant, Oev::PARENT_VIVANT) }}</span>
                        @else
                          —
                        @endif
                      </dd>
                    </div>
                    @if ($oev->{$champVivant} === 'non')
                      <div><dt>Date du décès</dt><dd>{{ $oev->{"{$parent}_date_deces"}?->format('d/m/Y') ?? '—' }}</dd></div>
                      <div><dt>Décès confirmé</dt><dd>{{ $ouiNon($oev->{"{$parent}_deces_confirme"}) ?? '—' }}</dd></div>
                    @endif
                  </dl>
                </div>
              </div>
            @endforeach
          </div>
        </section>

        {{-- Situation de l'enfant --}}
        <section class="oev-carte">
          <h2 class="oev-carte-titre"><i class="bi bi-house-heart" aria-hidden="true"></i> Situation de l’enfant</h2>
          <div class="oev-infos">
            {!! $infoSi('Lieu de vie', $oev->lieu_de_vie ? $oev->libelle('lieu_de_vie', Oev::lieuxDeVie()) . ($oev->lieu_de_vie_precision ? ' — ' . $oev->lieu_de_vie_precision : '') : null) !!}
            {!! $info('Situation de handicap', $oev->handicap ? 'Oui' : 'Non') !!}
            @if ($oev->handicap)
              {!! $infoSi('Type de handicap', implode(', ', $oev->libelles('types_handicap', Oev::TYPES_HANDICAP))) !!}
              {!! $infoSi('Précision du handicap', $oev->nature_handicap) !!}
            @endif
            {!! $infoSi('Maladie', $oev->maladie_chronique === null ? null : ($oev->maladie_chronique ? ($oev->maladieLibelle() ?: 'Oui') : 'Non')) !!}
            @if ($oev->maladie_chronique)
              {!! $infoSi('Suivi clinique', $ouiNon($oev->suivi_clinique)) !!}
            @endif
            {!! $infoSi('Source de revenu', $oev->source_revenu ? $oev->libelle('source_revenu', Oev::SOURCES_REVENU) : null) !!}
            {!! $infoSi('Revenu annuel du ménage', $oev->revenu_menage_annuel !== null ? number_format($oev->revenu_menage_annuel, 0, ',', ' ') . ' FCFA' . ($oev->taille_menage ? ' (' . $oev->taille_menage . ' pers.)' : '') : null) !!}
            {!! $infoSi('Niveau de revenu', $oev->niveau_revenu ? $oev->libelle('niveau_revenu', Oev::NIVEAUX) . ($oev->revenu_menage_annuel !== null && $oev->taille_menage ? ' — ' . number_format(intdiv($oev->revenu_menage_annuel, $oev->taille_menage), 0, ',', ' ') . ' FCFA / pers. / an' : '') : null) !!}
            {!! $infoSi('Logement', $oev->logement ? $oev->libelle('logement', Oev::LOGEMENTS) : null) !!}
          </div>
          @if ($oev->vulnerabilites)
            <div class="mt-3">
              <span class="oev-info-label">Situations de vulnérabilité</span>
              <div class="d-flex flex-wrap gap-2 mt-1">
                @foreach ($oev->libelles('vulnerabilites', Oev::vulnerabilites()) as $vulnerabilite)
                  <span class="oev-puce"><i class="bi bi-exclamation-diamond" aria-hidden="true"></i>{{ $vulnerabilite }}</span>
                @endforeach
                @if ($oev->vulnerabilite_precision)
                  <span class="oev-puce">{{ $oev->vulnerabilite_precision }}</span>
                @endif
              </div>
            </div>
          @endif
        </section>

        {{-- Scolarité --}}
        <section class="oev-carte">
          <h2 class="oev-carte-titre"><i class="bi bi-mortarboard" aria-hidden="true"></i> Scolarité</h2>
          <div class="d-flex flex-wrap gap-2 mb-3">
            @if ($oev->situation_scolaire)
              <span class="badge rounded-pill text-bg-{{ $oev->situation_scolaire === 'scolarise' ? 'success' : 'warning' }}">{{ $oev->libelle('situation_scolaire', Oev::SITUATIONS_SCOLAIRES) }}</span>
            @endif
            @if ($oev->niveau_etude)<span class="oev-puce">{{ $oev->libelle('niveau_etude', Oev::NIVEAUX_ETUDE) }}</span>@endif
            @if ($oev->systeme_educatif)<span class="oev-puce">{{ $oev->libelle('systeme_educatif', Oev::SYSTEMES_EDUCATIFS) }}</span>@endif
          </div>
          @if ($oev->raison_non_scolarisation)
            <div class="alert alert-warning py-2 small">
              <strong>Raison de la non-scolarisation :</strong> {{ $oev->libelle('raison_non_scolarisation', Oev::RAISONS_NON_SCOLARISATION) }}{{ $oev->raison_non_scolarisation_precision ? ' — ' . $oev->raison_non_scolarisation_precision : '' }}
            </div>
          @endif
          <div class="oev-annees">
            <div class="oev-annee">
              <h3>Année précédente</h3>
              <dl>
                <div><dt>Établissement fréquenté</dt><dd>{{ $oev->etablissement_precedent ?: '—' }}</dd></div>
                <div><dt>Classe</dt><dd>{{ Oev::toutesLesClasses()[$oev->classe_precedente] ?? '—' }}</dd></div>
                <div><dt>Moyenne annuelle</dt><dd>{{ $oev->moyenne_annuelle !== null ? number_format((float) $oev->moyenne_annuelle, 2, ',', ' ') . ' / ' . Oev::baremeMoyenne($oev->classe_precedente) : '—' }}</dd></div>
                <div>
                  <dt>Appréciation</dt>
                  <dd>
                    @if ($oev->appreciation)
                      <span class="badge rounded-pill text-bg-{{ ['admis' => 'success', 'redouble' => 'warning', 'exclu' => 'danger'][$oev->appreciation] ?? 'secondary' }}">{{ $oev->libelle('appreciation', Oev::APPRECIATIONS) }}</span>
                    @else
                      —
                    @endif
                  </dd>
                </div>
              </dl>
            </div>
            <div class="oev-annee-fleche" aria-hidden="true"><i class="bi bi-arrow-right-circle"></i></div>
            <div class="oev-annee is-courante">
              <h3>Année en cours</h3>
              @if ($oev->situation_scolaire === 'scolarise')
                <dl>
                  <div><dt>Établissement fréquenté</dt><dd>{{ $oev->etablissement_actuel }} @if ($oev->type_etablissement)<span class="badge rounded-pill text-bg-light border ms-1">{{ $oev->libelle('type_etablissement', Oev::TYPES_ETABLISSEMENT) }}</span>@endif</dd></div>
                  @if ($oev->rib_etablissement)<div><dt>RIB de l’établissement</dt><dd>{{ $oev->rib_etablissement }}</dd></div>@endif
                  <div><dt>Classe</dt><dd>{{ Oev::toutesLesClasses()[$oev->classe] ?? ($oev->classe ?: '—') }}</dd></div>
                  <div><dt>Frais de scolarité</dt><dd>{{ $oev->frais_scolarite !== null ? number_format($oev->frais_scolarite, 0, ',', ' ') . ' FCFA' : '—' }}</dd></div>
                  <div>
                    <dt>Performances</dt>
                    <dd>
                      @if ($oev->performance_scolaire)
                        <span class="badge rounded-pill text-bg-{{ ['bonnes' => 'success', 'passables' => 'primary', 'faibles' => 'warning', 'irregulieres' => 'warning', 'difficultes' => 'danger'][$oev->performance_scolaire] ?? 'secondary' }}">{{ $oev->libelle('performance_scolaire', Oev::PERFORMANCES_SCOLAIRES) }}</span>
                        @if ($oev->performance_difficultes)<div class="small fw-normal mt-1">{{ $oev->performance_difficultes }}</div>@endif
                      @else
                        —
                      @endif
                    </dd>
                  </div>
                </dl>
              @else
                <p class="text-muted small mb-0">L’enfant n’est pas scolarisé cette année.</p>
              @endif
            </div>
          </div>
          @if ($oev->formation_professionnelle)
            <div class="oev-infos mt-3">
              {!! $info('Formation professionnelle', 'Oui' . ($oev->formation_etat ? ' — ' . mb_strtolower($oev->libelle('formation_etat', Oev::ETATS_FORMATION)) : '')) !!}
              {!! $infoSi('Filière', $oev->formation_filiere) !!}
              {!! $infoSi('Type de centre', $oev->formation_type_centre ? $oev->libelle('formation_type_centre', Oev::TYPES_ETABLISSEMENT) : null) !!}
              {!! $infoSi('Centre de formation', $oev->centreFormation?->nom) !!}
              {!! $infoSi('Durée de la formation', $oev->formation_duree_mois ? $oev->formation_duree_mois . ' mois' : null) !!}
              {!! $infoSi('Durée déjà reçue', $oev->formation_duree_recue_mois !== null ? $oev->formation_duree_recue_mois . ' mois' : null) !!}
              {!! $infoSi('Frais de formation', $oev->frais_formation !== null ? number_format($oev->frais_formation, 0, ',', ' ') . ' FCFA' : null) !!}
            </div>
          @endif
          @if ($oev->souhait_avenir)
            <div class="alert alert-info py-2 small mt-3 mb-0">
              <i class="bi bi-signpost me-1" aria-hidden="true"></i>
              <strong>Souhait de l’enfant :</strong> {{ $oev->libelle('souhait_avenir', Oev::SOUHAITS_AVENIR) }}{{ $oev->souhait_avenir_precision ? ' — ' . $oev->souhait_avenir_precision : '' }}
            </div>
          @endif
        </section>
      </div>
    </div>

    <div class="col-12 col-xl-4">
      <div class="d-flex flex-column gap-3 h-100">
        {{-- Tuteur --}}
        <section class="oev-carte">
          <h2 class="oev-carte-titre"><i class="bi bi-people" aria-hidden="true"></i> Parent / tuteur</h2>
          <div class="oev-contact">
            <span class="oev-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($oev->nom_tuteur, 0, 1) . mb_substr($oev->prenom_tuteur, 0, 1)) }}</span>
            <div class="min-w-0">
              <div class="fw-bold">{{ $oev->nom_tuteur }} {{ $oev->prenom_tuteur }}</div>
              <a class="oev-tel" href="tel:{{ str_replace(' ', '', $oev->contact_tuteur) }}"><i class="bi bi-telephone-fill text-success" aria-hidden="true"></i>{{ $oev->contact_tuteur }}</a>
            </div>
          </div>
          @php
            $detailsTuteur = array_filter([
              'Sexe' => $oev->tuteur_sexe ? ['M' => 'Homme', 'F' => 'Femme'][$oev->tuteur_sexe] ?? null : null,
              'Qui s’occupe de l’enfant' => $oev->tuteur_lien
                  ? $oev->libelle('tuteur_lien', Oev::liensTuteur()) . ($oev->tuteur_lien_precision ? ' (' . $oev->tuteur_lien_precision . ')' : '')
                  : null,
              'CNIB' => $oev->tuteur_a_cnib === null ? null : ($oev->tuteur_a_cnib ? ($oev->tuteur_cnib ?: 'Oui') : 'N’en possède pas'),
              'Prêt à continuer' => $oev->tuteur_pret_continuer === false && $oev->tuteur_raison_arret
                  ? 'Non — ' . $oev->tuteur_raison_arret
                  : $ouiNon($oev->tuteur_pret_continuer),
            ]);
          @endphp
          @if ($detailsTuteur)
            <div class="small d-grid gap-1 mt-3">
              @foreach ($detailsTuteur as $libelle => $valeur)
                <div class="d-flex justify-content-between gap-2"><span class="text-muted">{{ $libelle }}</span><strong class="text-end">{{ $valeur }}</strong></div>
              @endforeach
            </div>
          @endif
        </section>

        {{-- Localité --}}
        <section class="oev-carte">
          <h2 class="oev-carte-titre"><i class="bi bi-geo-alt" aria-hidden="true"></i> Localité</h2>
          <ul class="oev-lieu">
            @foreach (array_filter(['Région' => $oev->region?->nom, 'Province' => $oev->province?->nom, 'Commune' => $oev->commune?->nom, 'Village / ville' => $oev->village?->nom, 'Quartier' => $oev->quartier]) as $niveau => $lieu)
              <li>
                <span class="oev-lieu-point" aria-hidden="true"></span>
                <div><small class="text-muted d-block">{{ $niveau }}</small><strong>{{ $lieu ?? '—' }}</strong></div>
              </li>
            @endforeach
          </ul>
          @if ($oev->lieuDeProvenance())
            <div class="small mt-2"><span class="text-muted">Provenance :</span> <strong>{{ $oev->lieuDeProvenance() }}</strong></div>
          @endif
        </section>

        {{-- Parrainages de l'État et leur suivi de fin d'année --}}
        @if ($parrainages->isNotEmpty())
          <section class="oev-carte">
            <h2 class="oev-carte-titre"><i class="bi bi-journal-check" aria-hidden="true"></i> Parrainages et suivi</h2>
            <ul class="list-unstyled mb-0">
              @foreach ($parrainages as $parrainage)
                <li class="py-2 @unless ($loop->last) border-bottom @endunless">
                  <span class="fw-semibold">{{ $parrainage->session->annee }}</span>
                  <span class="text-muted small">· session n°{{ $parrainage->session->numero }} · {{ App\Models\SessionParrainage::TYPES_APPUI[$parrainage->type_appui] ?? $parrainage->type_appui }} · {{ App\Support\Montant::fcfa($parrainage->montant_retenu) }}</span>
                  @if ($suivi = $parrainage->suivi)
                    <span class="d-block small">
                      <span class="badge rounded-pill text-bg-{{ $suivi->couleur() }}">{{ $suivi->libelleResultat() }}</span>
                      <span class="{{ $suivi->a_reconduire ? 'text-success' : 'text-muted' }}">{{ $suivi->a_reconduire ? 'recommandé pour un nouveau parrainage' : 'non recommandé' }}</span>
                    </span>
                    @if ($suivi->observation)<span class="d-block small text-muted fst-italic">{{ $suivi->observation }}</span>@endif
                    {{-- Pièces annuelles jointes au suivi (certificat de scolarité, bulletin, fiche des frais) --}}
                    @foreach ($suivi->documents as $pieceSuivi)
                      <a class="d-block small" href="{{ route('parrainage.suivis.documents.show', $pieceSuivi) }}" target="_blank" rel="noopener"><i class="bi bi-paperclip" aria-hidden="true"></i> {{ $pieceSuivi->libelle() }} {{ $suivi->annee }}</a>
                    @endforeach
                  @else
                    <span class="d-block small text-muted">Suivi de fin d’année à renseigner</span>
                  @endif
                </li>
              @endforeach
            </ul>
          </section>
        @endif

        {{-- Parcours du dossier --}}
        <section class="oev-carte">
          <h2 class="oev-carte-titre"><i class="bi bi-signpost-split" aria-hidden="true"></i> Parcours du dossier</h2>
          <ol class="oev-parcours">
            @foreach ($parcours as $etape)
              <li class="oev-etape is-{{ $etape['etat'] }}">
                <span class="oev-etape-point"><i class="bi {{ $etape['etat'] === 'faite' ? 'bi-check-lg' : $etape['icone'] }}" aria-hidden="true"></i></span>
                <div>
                  <div class="oev-etape-niveau">{{ $etape['niveau'] }}</div>
                  <div class="oev-etape-titre">{{ $etape['titre'] }}</div>
                  <div class="oev-etape-detail">{{ $etape['detail'] }}</div>
                </div>
              </li>
            @endforeach
          </ol>
        </section>
      </div>
    </div>

    {{-- Parcours scolaire et professionnel, année par année (rien n'est écrasé : l'historique vient des suivis) --}}
    @if (count($cursus) > 1 || $oev->estIntegre())
      <div class="col-12">
        <section class="oev-carte" id="cursus">
          <h2 class="oev-carte-titre"><i class="bi bi-mortarboard" aria-hidden="true"></i> Parcours scolaire et professionnel</h2>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead>
                <tr><th scope="col">Année</th><th scope="col">Scolarité / formation</th><th scope="col">Frais</th><th scope="col">Résultat</th><th scope="col">Parrainage et suite</th></tr>
              </thead>
              <tbody>
                @foreach ($cursus as $etape)
                  <tr @class(['table-light' => $etape['periode'] === 'actuelle'])>
                    <td class="text-nowrap fw-semibold">
                      {{ $etape['annee'] }}
                      @if ($etape['periode'] === 'actuelle')<span class="badge rounded-pill text-bg-primary ms-1">Actuelle</span>@endif
                    </td>
                    <td>
                      <span class="fw-semibold">{{ $etape['situation'] }}</span>
                      @if ($etape['detail'])<span class="d-block small text-muted">{{ $etape['detail'] }}</span>@endif
                    </td>
                    <td class="small text-nowrap">{{ $etape['frais'] ?? '—' }}</td>
                    <td class="small">
                      @if ($etape['resultat'])
                        <span class="badge rounded-pill text-bg-{{ $etape['couleur'] ?? 'secondary' }}">{{ $etape['resultat'] }}</span>
                      @elseif ($etape['periode'] === 'actuelle')
                        <span class="text-muted">En cours</span>
                      @else
                        —
                      @endif
                      @if ($etape['moyenne'])<span class="d-block">Moyenne {{ $etape['moyenne'] }}</span>@endif
                    </td>
                    <td class="small">
                      @if ($etape['parrainage'])<span class="d-block text-success">{{ $etape['parrainage'] }}</span>@endif
                      @if ($etape['suite'])<span class="d-block">{{ $etape['suite'] }}</span>@endif
                      @if ($etape['observation'])<span class="d-block text-muted fst-italic">{{ $etape['observation'] }}</span>@endif
                      @if (! $etape['parrainage'] && ! $etape['suite'])<span class="text-muted">—</span>@endif
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </section>
      </div>
    @endif

    {{-- Dossier --}}
    <div class="col-12">
      <section class="oev-carte" id="dossier">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
          <div>
            <h2 class="oev-carte-titre mb-1"><i class="bi bi-folder2-open" aria-hidden="true"></i> Pièces du dossier</h2>
            <p class="text-muted small mb-0">{{ $pieces }} pièce(s) sur {{ $totalPieces }}{{ $pieces >= $totalPieces ? ' — dossier complet' : '' }}.</p>
          </div>
          @if ($peutModifier && $pieces < $totalPieces)
            <a class="btn btn-primary btn-sm" href="{{ route('oevs.edit', $oev) }}"><i class="bi bi-folder-plus" aria-hidden="true"></i> Compléter le dossier</a>
          @endif
        </div>

        <div class="oev-docs">
          @foreach ($piecesAffichees as $type => $libelle)
            @php
              $document = $documents->get($type);
            @endphp
            @php($facultative = ! isset($piecesRequises[$type]))
            <article class="oev-doc {{ $document ? 'is-fourni' : 'is-manquant' }}">
              <div class="oev-doc-entete">
                <span class="oev-doc-icone"><i class="bi {{ $iconesPieces[$type] }}" aria-hidden="true"></i></span>
                <span class="badge rounded-pill text-bg-{{ $document ? 'success' : ($facultative ? 'light border text-muted' : 'secondary') }}">
                  <i class="bi {{ $document ? 'bi-check-lg' : 'bi-dash' }}" aria-hidden="true"></i> {{ $document ? 'Fournie' : ($facultative ? 'Facultative' : 'Manquante') }}
                </span>
              </div>
              <div class="oev-doc-nom">{{ $libelle }}</div>
              @if ($document)
                <div class="oev-doc-fichier">{{ $document->nom_original }} · {{ number_format($document->taille / 1024, 0, ',', ' ') }} Ko<br>Ajouté le {{ $document->created_at->format('d/m/Y') }}</div>
                <div class="oev-doc-actions">
                  <a class="btn btn-sm btn-outline-primary" href="{{ route('oevs.documents.show', [$oev, $document]) }}" target="_blank" rel="noopener"><i class="bi bi-eye" aria-hidden="true"></i> Ouvrir</a>
                  @if ($peutModifier)
                    <form class="flex-fill d-flex" method="POST" action="{{ route('oevs.documents.destroy', [$oev, $document]) }}" data-confirm="Retirer cette pièce du dossier ?" data-confirm-danger>
                      @csrf @method('DELETE')
                      <button class="btn btn-sm btn-outline-danger w-100" type="submit" aria-label="Retirer {{ $libelle }}"><i class="bi bi-trash" aria-hidden="true"></i> Retirer</button>
                    </form>
                  @endif
                </div>
              @else
                <div class="oev-doc-fichier">Pièce non encore fournie.</div>
                @if ($peutModifier)
                  <div class="oev-doc-actions">
                    <a class="btn btn-sm btn-light border" href="{{ route('oevs.edit', $oev) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> Ajouter</a>
                  </div>
                @endif
              @endif
            </article>
          @endforeach
        </div>
      </section>
    </div>
  </div>
</div>
@endsection
