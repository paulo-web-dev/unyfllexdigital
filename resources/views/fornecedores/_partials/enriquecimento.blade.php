{{-- Badge do status de enriquecimento. Uso: @include(..., ['empresa' => $e]) --}}
@php
    $mapaEnriq = [
        'pendente' => ['neutral', 'Na fila'],
        'processando' => ['info', 'Consultando'],
        'ok' => ['success', 'Enriquecida'],
        'erro' => ['danger', 'Erro'],
        'nao_encontrado' => ['warning', 'Não encontrado'],
    ];
    [$corE, $rotE] = $mapaEnriq[$empresa->enriquecimento_status ?? 'pendente'] ?? ['neutral', $empresa->enriquecimento_status];
    $tituloE = $empresa->enriquecimento_erro ?: ($empresa->enriquecida_em ? 'Em '.\App\Services\Fornecedores\Formatador::dataHora($empresa->enriquecida_em).' via '.$empresa->fonte_enriquecimento : '');
@endphp
<span class="fx-badge fx-badge--{{ $corE }} {{ $empresa->enriquecimento_status === 'processando' ? 'fx-badge--running' : '' }}" title="{{ $tituloE }}">{{ $rotE }}@if (($empresa->enriquecimento_status ?? '') === 'erro') ({{ (int) $empresa->enriquecimento_tentativas }}/{{ config('fornecedores.cnpj.max_tentativas') }})@endif</span>
