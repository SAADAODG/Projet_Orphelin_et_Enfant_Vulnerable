{{--
  Bouton « Retour » d'une fiche : ramène à la page d'où l'on vient (liste filtrée, extraction, sélection…), retenue par
  App\Support\PageDOrigine ; à défaut, à la page donnée. Variables : $defaut (URL), $libelle (texte par défaut)
--}}
@php($pageRetour = App\Support\PageDOrigine::pour(request(), $defaut, $libelle))
<a class="btn btn-outline-secondary btn-sm" href="{{ $pageRetour['url'] }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> {{ $pageRetour['libelle'] }}</a>
