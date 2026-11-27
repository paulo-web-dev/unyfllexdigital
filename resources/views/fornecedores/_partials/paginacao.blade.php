@if ($paginator->total() > 0)
    <div class="fx-pagination">
        <span class="fx-muted small">
            Mostrando {{ number_format($paginator->firstItem(), 0, ',', '.') }}–{{ number_format($paginator->lastItem(), 0, ',', '.') }}
            de {{ number_format($paginator->total(), 0, ',', '.') }}
        </span>
        @if ($paginator->hasPages())
            {{ $paginator->onEachSide(1)->links('fornecedores._partials.links') }}
        @endif
    </div>
@endif
