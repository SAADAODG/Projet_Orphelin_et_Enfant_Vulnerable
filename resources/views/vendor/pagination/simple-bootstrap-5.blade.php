{{-- Copie française du gabarit de pagination Bootstrap 5 de Laravel (textes indépendants de APP_LOCALE). --}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{!! 'Pagination' !!}">
        <ul class="pagination">
            {{-- Previous Page Link --}}
            @if ($paginator->onFirstPage())
                <li class="page-item disabled" aria-disabled="true">
                    <span class="page-link">{!! '« Précédent' !!}</span>
                </li>
            @else
                <li class="page-item">
                    <a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">
                        {!! '« Précédent' !!}
                    </a>
                </li>
            @endif

            {{-- Next Page Link --}}
            @if ($paginator->hasMorePages())
                <li class="page-item">
                    <a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">{!! 'Suivant »' !!}</a>
                </li>
            @else
                <li class="page-item disabled" aria-disabled="true">
                    <span class="page-link">{!! 'Suivant »' !!}</span>
                </li>
            @endif
        </ul>
    </nav>
@endif
