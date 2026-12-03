{{-- Métricas de pagamento pelo Asaas (009), só admin. $pm = PagamentoPropostaService::metricas(). Valores em centavos. --}}
@php
    use App\Services\Fornecedores\PropostaPrecoService as PR;
    $horas = $pm['tempo_medio_horas'];
    $tempo = $horas === null ? '—' : ($horas >= 48 ? number_format($horas / 24, 1, ',', '.').' dias' : number_format($horas, 1, ',', '.').' h');
@endphp
<div class="fx-card mb-3" data-pagamentos-metricas>
    <div class="fx-card__head"><h2><i data-lucide="credit-card" style="width:17px;height:17px"></i> Pagamentos pelo Asaas</h2>
        <small>recebido {{ PR::brl($pm['recebido_total']) }}{{ $pm['pagas_asaas'] ? ' · '.$pm['pagas_asaas'].' proposta(s) paga(s) pelo Asaas' : '' }}</small></div>
    <div class="fx-card__body">
        <div class="row g-3">
            @foreach ($pm['recebido'] as $f => $r)
                <div class="col-6 col-lg-2"><div class="small fx-muted">{{ $r['rotulo'] }}</div><div class="fw-bold" data-recebido="{{ $f }}">{{ PR::brl($r['total']) }}</div><div class="small fx-muted">{{ $r['qtd'] }} pagamento(s)</div></div>
            @endforeach
            <div class="col-6 col-lg-2"><div class="small fx-muted">Envio → pagamento</div><div class="fw-bold" data-tempo-medio>{{ $tempo }}</div><div class="small fx-muted">tempo médio</div></div>
            <div class="col-6 col-lg-2"><div class="small fx-muted">Pendentes</div><div class="fw-bold" data-pendentes>{{ $pm['pendentes'] }}</div><div class="small fx-muted">{{ PR::brl($pm['valor_pendente']) }}</div></div>
            <div class="col-6 col-lg-2"><div class="small fx-muted">Vencidas</div><div class="fw-bold {{ $pm['vencidas'] ? 'text-danger' : '' }}" data-vencidas>{{ $pm['vencidas'] }}</div><div class="small fx-muted">{{ PR::brl($pm['valor_vencido']) }}</div></div>
        </div>
        <p class="small fx-muted mb-0 mt-2">A taxa de pagamento das propostas enviadas está no quadro "Taxas sobre as enviadas". O "vendido" usa o valor efetivamente recebido quando o pagamento veio pelo Asaas.</p>
    </div>
</div>
