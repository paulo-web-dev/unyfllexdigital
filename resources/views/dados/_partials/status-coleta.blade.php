{{-- Badge de status da coleta. Uso: @include('dados._partials.status-coleta', ['c' => $coleta]) — aceita model ou linha do DB. --}}
@php
    $st = $c->status ?? 'pendente';
    $travada = \App\Models\DadosGerenciais\Coleta::travadaDados($c);
    [$cls, $ico, $txt] = match (true) {
        $travada => ['warning', 'alert-triangle', 'Travada'],
        $st === 'na_fila' => ['neutral', 'list-ordered', 'Na fila'],
        $st === 'pendente' => ['info', 'clock', 'Pendente'],
        $st === 'em_andamento' => ['brand dg-badge--running', 'loader', 'Em andamento'],
        $st === 'concluida' => ['success', 'check-circle-2', 'Concluída'],
        $st === 'erro' && ! empty($c->proxima_tentativa_em) => ['warning', 'rotate-cw', 'Erro · reenvio agendado'],
        $st === 'erro' => ['danger', 'x-circle', 'Erro'],
        $st === 'falhou' => ['danger', 'x-octagon', 'Falhou'],
        $st === 'cancelada' => ['neutral', 'ban', 'Cancelada'],
        default => ['neutral', 'circle', ucfirst((string) $st)],
    };
@endphp
<span class="dg-badge dg-badge--{{ $cls }}"><i data-lucide="{{ $ico }}"></i> {{ $txt }}</span>
