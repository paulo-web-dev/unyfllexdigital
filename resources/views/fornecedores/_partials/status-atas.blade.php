{{-- Badge da fila de atas de uma contratação (Fase 3). Uso: @include(..., ['c' => $contratacao]) --}}
@php
    $status = $c->atas_status ?? 'pendente';
    $mapa = [
        'pendente' => $c->atas_solicitado_em ? ['info', 'Na fila'] : ['neutral', 'Não processadas'],
        'processando' => ['info', 'Processando'],
        'ok' => ['success', 'Processadas'],
        'sem_ata' => ['neutral', 'Sem ata no PNCP'],
        'erro' => ['danger', 'Erro'],
        'pulada' => ['neutral', 'Pulada (sistema)'],
    ];
    [$cor, $rotulo] = $mapa[$status] ?? ['neutral', (string) $status];
@endphp
<span class="fx-badge fx-badge--{{ $cor }} {{ $status === 'processando' ? 'fx-badge--running' : '' }}">{{ $rotulo }}</span>
