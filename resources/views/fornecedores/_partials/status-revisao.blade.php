{{-- Badge da revisão de uma extração (Fase 3). Uso: @include(..., ['status' => $d->revisao_status]) --}}
@php
    $mapa = [
        'nao_requer' => ['neutral', 'Não requer'],
        'pendente' => ['warning', 'Revisar'],
        'aprovado' => ['success', 'Aprovado'],
        'rejeitado' => ['danger', 'Rejeitado'],
    ];
    [$cor, $rotulo] = $mapa[$status] ?? ['neutral', (string) $status];
@endphp
<span class="fx-badge fx-badge--{{ $cor }}">{{ $rotulo }}</span>
