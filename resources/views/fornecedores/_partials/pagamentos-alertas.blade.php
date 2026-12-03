{{-- Alertas de pagamento (009) no dashboard. $pa = PagamentoPropostaService::alertas($usuario). --}}
@php
    use App\Services\Fornecedores\Formatador as F;
    use App\Services\Fornecedores\PropostaPrecoService as PR;
@endphp
@if ($pa['admin']->isNotEmpty() || $pa['eventos_erro'])
    <div class="fx-alert fx-alert--danger" data-alertas-pagamento><i data-lucide="shield-alert"></i><div class="w-100">
        <strong>Pagamentos que pedem decisão do administrador</strong> (a venda não foi desfeita automaticamente)
        @if ($pa['eventos_erro'])
            <div class="small mt-1">{{ $pa['eventos_erro'] }} evento(s) do Asaas com erro de processamento nos últimos 30 dias. <a href="{{ route('forn.execucoes.index', ['tipo' => 'pagamento', 'status' => 'erro']) }}">Ver execuções</a> e use "Atualizar status" na cobrança.</div>
        @endif
        @if ($pa['admin']->isNotEmpty())
            <ul class="small mb-0 mt-1 ps-3">
                @foreach ($pa['admin'] as $a)
                    <li><strong>{{ $a->alertaLabel() }}</strong> · <a href="{{ route('forn.propostas.show', $a->proposta_id) }}#pagamento" class="fx-mono">{{ $a->proposta->numero ?? '#'.$a->proposta_id }}</a>
                        · {{ $a->lead->nome_exibido ?? '' }} · {{ $a->formaLabel() }} {{ PR::brl($a->valor_pago_centavos ?? $a->valor_centavos) }} · {{ F::quando($a->alerta_em) }}</li>
                @endforeach
            </ul>
        @endif
    </div></div>
@endif
@if ($pa['vencidas']->isNotEmpty())
    <div class="fx-alert fx-alert--warning" data-alertas-vencidas><i data-lucide="calendar-x"></i><div class="w-100">
        <strong>{{ $pa['vencidas']->count() }} cobrança(s) vencida(s) sem pagamento</strong>: fale com o cliente e reenvie o link de pagamento.
        <ul class="small mb-0 mt-1 ps-3">
            @foreach ($pa['vencidas'] as $a)
                <li><a href="{{ route('forn.propostas.show', $a->proposta_id) }}#pagamento" class="fx-mono">{{ $a->proposta->numero ?? '#'.$a->proposta_id }}</a> · {{ $a->lead->nome_exibido ?? '' }} · {{ $a->formaLabel() }} {{ PR::brl($a->valor_centavos) }} · venceu {{ F::data($a->vencimento) }}</li>
            @endforeach
        </ul>
    </div></div>
@endif
