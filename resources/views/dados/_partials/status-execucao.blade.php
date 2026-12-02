{{-- Badge de status da execução. Uso: @include('dados._partials.status-execucao', ['status' => $e->status]) --}}
@php
    [$cls, $ico, $txt] = match ($status) {
        'rodando' => ['brand dg-badge--running', 'loader', 'Rodando'],
        'sucesso' => ['success', 'check-circle-2', 'Sucesso'],
        'erro' => ['danger', 'x-circle', 'Erro'],
        default => ['neutral', 'circle', ucfirst((string) $status)],
    };
@endphp
<span class="dg-badge dg-badge--{{ $cls }}"><i data-lucide="{{ $ico }}"></i> {{ $txt }}</span>
