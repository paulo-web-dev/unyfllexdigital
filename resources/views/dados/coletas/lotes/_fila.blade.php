{{--
    Estado da fila das coletas em lote (Fase 1.1). Parâmetros: $estado (dg_fila_estado), $limite, $limiteConfigurado,
    $ocupadas, $naFila, $loteId (para registrar o "Voltar para N" na execução do lote; null na tela Coletas).
--}}
@php
    use App\Services\DadosGerenciais\Formatador as F;
    $filaSrv = app(\App\Services\DadosGerenciais\FilaService::class);
    $bloqueio = $filaSrv->bloqueio();
    $janela = $filaSrv->janelaPausa();
    $volta = $estado->limite_reduzido
        ? \Carbon\Carbon::parse(max((string) $estado->reduzido_em, (string) ($estado->ultimo_429_em ?? $estado->reduzido_em)))->addMinutes((int) config('dados_gerenciais.fila.volta_429_minutos', 120))
        : null;
@endphp
@if ($estado->limite_reduzido)
    <div class="dg-alert dg-alert--warning" data-dg-fila-reduzida>
        <i data-lucide="gauge"></i>
        <div class="flex-grow-1">
            <strong>Concorrência reduzida para 1</strong> desde {{ F::dataHora($estado->reduzido_em) }}: {{ $estado->reduzido_motivo }}.
            Volta sozinha para {{ $limiteConfigurado }} em {{ F::dataHora($volta) }} se o PNCP não responder 429 de novo.
            <span class="small dg-muted">Rodando {{ $ocupadas }} · na fila {{ F::numero($naFila) }}.</span>
        </div>
        <form method="POST" action="{{ route('dg.coletas.fila.restaurar') }}">
            @csrf @if ($loteId)<input type="hidden" name="lote" value="{{ $loteId }}">@endif
            <button type="submit" class="btn btn-sm btn-ink" data-dg-confirm="Voltar a concorrência para {{ $limiteConfigurado }} agora?"><i data-lucide="gauge"></i> Voltar para {{ $limiteConfigurado }}</button>
        </form>
    </div>
@else
    <div class="dg-alert dg-alert--info" data-dg-fila>
        <i data-lucide="layers"></i>
        <div>Fila: <strong>{{ $ocupadas }} de {{ $limite }}</strong> coleta(s) rodando ao mesmo tempo (máximo {{ config('dados_gerenciais.fila.concorrencia_maxima', 3) }}) · <strong>{{ F::numero($naFila) }}</strong> na fila dos lotes ativos.
            @if ($janela)<span class="small dg-muted" data-dg-fila-janela>Pausa diária {{ $janela['inicio'] }}–{{ $janela['fim'] }} (Brasília).</span>@endif
            @if ($estado->ultimo_429_em)<span class="small dg-muted">Último 429 do PNCP: {{ F::dataHora($estado->ultimo_429_em) }}.</span>@endif
        </div>
    </div>
@endif
@if ($bloqueio)
    <div class="dg-alert dg-alert--warning" data-dg-fila-bloqueio>
        <i data-lucide="pause-circle"></i>
        <div><strong>A fila não despacha partes novas agora</strong>: {{ $bloqueio }}. As que estão rodando continuam.</div>
    </div>
@endif
