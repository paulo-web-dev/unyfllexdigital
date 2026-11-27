{{-- Badge de status. Uso: @include('fornecedores._partials.status', ['status' => $x, 'travada' => bool]) --}}
@php
    $mapa = [
        'pendente'     => ['neutral', 'Pendente'],
        'em_andamento' => ['info', 'Em andamento'],
        'concluida'    => ['success', 'Concluída'],
        'erro'         => ['danger', 'Erro'],
        'rodando'      => ['info', 'Rodando'],
        'sucesso'      => ['success', 'Sucesso'],
        'vencedor'        => ['success', 'Vencedor'],
        'classificado'    => ['info', 'Classificado'],
        'inabilitado'     => ['danger', 'Inabilitado'],
        'desclassificado' => ['warning', 'Desclassificado'],
        'participante'    => ['neutral', 'Participante'],
    ];
    [$cor, $rotulo] = $mapa[$status] ?? ['neutral', ucfirst(str_replace('_', ' ', (string) $status))];
    if (! empty($travada)) { [$cor, $rotulo] = ['warning', 'Travada']; }
    $animado = in_array($status, ['em_andamento', 'rodando'], true) && empty($travada);
@endphp
<span class="fx-badge fx-badge--{{ $cor }} {{ $animado ? 'fx-badge--running' : '' }}">{{ $rotulo }}</span>
