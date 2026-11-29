{{-- Badge do status de extração de um documento (Fase 3). Uso: @include(..., ['status' => $d->status_extracao]) --}}
@php
    $mapa = [
        'aguardando' => ['info', 'Aguardando'],
        'extraido' => ['success', 'Extraído'],
        'sem_participantes' => ['neutral', 'Sem participantes'],
        'ignorado' => ['neutral', 'Ignorado'],
        'duplicado' => ['neutral', 'Duplicado'],
        'erro' => ['danger', 'Erro'],
    ];
    [$cor, $rotulo] = $mapa[$status] ?? ['neutral', ucfirst(str_replace('_', ' ', (string) $status))];
@endphp
<span class="fx-badge fx-badge--{{ $cor }} {{ $status === 'aguardando' ? 'fx-badge--running' : '' }}">{{ $rotulo }}</span>
