{{-- Paginação pt-BR (substitui pagination::bootstrap-5, que exibe textos em inglês). --}}
@if ($paginator->hasPages())
    <nav aria-label="Paginação">
        <ul class="pagination pagination-sm">
            @if ($paginator->onFirstPage())
                <li class="page-item disabled"><span class="page-link" aria-hidden="true">‹ Anterior</span></li>
            @else
                <li class="page-item"><a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Anterior</a></li>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="page-item disabled"><span class="page-link">{{ $element }}</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li class="page-item active" aria-current="page"><span class="page-link">{{ $page }}</span></li>
                        @else
                            <li class="page-item"><a class="page-link" href="{{ $url }}">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <li class="page-item"><a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Próxima ›</a></li>
            @else
                <li class="page-item disabled"><span class="page-link" aria-hidden="true">Próxima ›</span></li>
            @endif
        </ul>
    </nav>
@endif
