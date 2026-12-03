{{--
  Pagamento da proposta pelo Asaas (009) — ficha da proposta e bloco "Propostas" da ficha do lead.
  $p (Proposta), $lead, $usuario, $cobrancas (forn_pagamentos da proposta, mais recentes primeiro),
  $bloqueioPagamento (motivo de não aceitar pagamento, ou null), $compacto (ficha do lead: sem a lista longa).
--}}
@php
    use App\Services\Fornecedores\Formatador as F;
    use App\Services\Fornecedores\PagamentoPropostaService as PPS;
    use App\Services\Fornecedores\PropostaPrecoService as PR;
    $compacto = $compacto ?? false;
    $linkPagar = PPS::linkPagar($p);
    $telefones = $lead->telefonesDeContato();
    $sufixo = $compacto ? '-l'.$p->id : '';
    $badge = ['pendente' => 'warning', 'paga' => 'success', 'vencida' => 'danger', 'cancelada' => 'neutral', 'estornada' => 'danger', 'chargeback' => 'danger', 'erro' => 'danger'];
@endphp
<div class="{{ $compacto ? 'mt-3 pt-3 border-top' : 'fx-card mb-3' }}" id="pagamento{{ $sufixo }}">
    @unless ($compacto)
        <div class="fx-card__head"><h2><i data-lucide="credit-card" style="width:17px;height:17px"></i> Pagamento pelo Asaas</h2>
            <small>{{ $cobrancas->count() ? $cobrancas->count().' cobrança(s)' : 'nenhuma cobrança gerada' }}</small></div>
    @else
        <div class="small fw-semibold mb-2"><i data-lucide="credit-card" style="width:14px;height:14px"></i> Pagamento pelo Asaas</div>
    @endunless
    <div class="{{ $compacto ? '' : 'fx-card__body' }}">
        @if ($bloqueioPagamento)
            <p class="small fx-muted mb-{{ $cobrancas->isNotEmpty() ? '2' : '0' }}">{{ $bloqueioPagamento }}</p>
        @elseif ($linkPagar)
            <div class="input-group input-group-sm mb-2">
                <input class="form-control fx-mono small" value="{{ $linkPagar }}" readonly aria-label="Link de pagamento">
                <button type="button" class="btn btn-outline-gold" data-copiar-link data-link="{{ $linkPagar }}" data-url="{{ route('forn.propostas.pagamento.link', $p) }}"><i data-lucide="copy"></i> Copiar link de pagamento</button>
                <a class="btn btn-ghost" href="{{ $linkPagar }}" target="_blank" rel="noopener" title="Abrir a página de pagamento"><i data-lucide="external-link"></i></a>
            </div>
            @if ($lead->podeWhatsapp() && $telefones)
                <form method="POST" action="{{ route('forn.propostas.pagamento.whatsapp', $p) }}" target="_blank" class="d-flex gap-2 flex-wrap align-items-center mb-2">
                    @csrf
                    @if (count($telefones) > 1)
                        <select name="telefone" class="form-select form-select-sm" style="width:auto" aria-label="Telefone">
                            @foreach ($telefones as $t)<option value="{{ $t }}">{{ F::telefone($t) }}</option>@endforeach
                        </select>
                    @else
                        <input type="hidden" name="telefone" value="{{ $telefones[0] }}">
                    @endif
                    <button class="btn btn-sm btn-whats"><i data-lucide="message-circle"></i> Enviar pagamento pelo WhatsApp</button>
                    <span class="small fx-muted">registra o contato</span>
                </form>
            @elseif ($lead->etapa !== 'opt_out' && $telefones)
                <p class="small fx-muted mb-2"><i data-lucide="info" style="width:14px;height:14px"></i> Registre uma tentativa de ligação antes de enviar pelo WhatsApp. O link pode ser copiado.</p>
            @endif
        @endif

        @if ($cobrancas->isNotEmpty())
            <div class="table-responsive"><table class="table fx-table align-middle mb-0 small">
                <thead><tr><th>Forma</th><th class="text-end">Valor</th><th>Status</th><th>Criada</th><th></th></tr></thead>
                <tbody>
                @foreach ($compacto ? $cobrancas->take(3) : $cobrancas as $c)
                    <tr>
                        <td class="text-nowrap">{{ $c->formaLabel() }}<div class="fx-muted fx-mono" style="font-size:11px">{{ $c->external_reference }}</div></td>
                        <td class="text-end text-nowrap">{{ PR::brl($c->valor_pago_centavos ?? $c->valor_centavos) }}</td>
                        <td>
                            <span class="fx-badge fx-badge--{{ $badge[$c->status] ?? 'neutral' }}">{{ $c->statusLabel() }}</span>
                            @if ($c->status_asaas)<div class="fx-muted" style="font-size:11px">Asaas: {{ $c->status_asaas }}</div>@endif
                            @if ($c->alertaAberto())<div class="text-danger" style="font-size:11px"><i data-lucide="alert-triangle" style="width:12px;height:12px"></i> {{ $c->alertaLabel() }}</div>@endif
                        </td>
                        <td class="text-nowrap">{{ F::quando($c->created_at) }}@if ($c->status === 'pendente' && $c->vencimento)<div class="fx-muted" style="font-size:11px">vence {{ F::data($c->vencimento) }}</div>@endif @if ($c->pago_em)<div class="fx-muted" style="font-size:11px">paga {{ F::quando($c->pago_em) }}</div>@endif</td>
                        <td class="text-end text-nowrap">
                            @if ($c->invoice_url)<a href="{{ $c->invoice_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-ghost" title="Fatura no Asaas"><i data-lucide="receipt"></i></a>@endif
                            @if ($c->asaas_payment_id)
                                <form method="POST" action="{{ route('forn.pagamentos.atualizar', $c) }}" class="d-inline">@csrf<button class="btn btn-sm btn-ghost" title="Atualizar status (consulta o Asaas)"><i data-lucide="refresh-cw"></i></button></form>
                            @endif
                            @if ($usuario->vePorTodos() && in_array($c->status, ['pendente', 'vencida'], true))
                                <form method="POST" action="{{ route('forn.pagamentos.cancelar', $c) }}" class="d-inline" onsubmit="return confirm('Cancelar esta cobrança no Asaas?')">@csrf<button class="btn btn-sm btn-ghost text-danger" title="Cancelar cobrança"><i data-lucide="x-circle"></i></button></form>
                            @endif
                            @if ($c->alertaAberto() && ($usuario->isAdmin() || $c->alerta === 'vencida'))
                                <form method="POST" action="{{ route('forn.pagamentos.resolver-alerta', $c) }}" class="d-inline">@csrf<button class="btn btn-sm btn-ghost" title="Marcar alerta como resolvido"><i data-lucide="check-check"></i></button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @if ($compacto && $cobrancas->count() > 3)
                <a href="{{ route('forn.propostas.show', $p) }}#pagamento" class="small">Ver as {{ $cobrancas->count() }} cobranças ›</a>
            @endif
        @endif
    </div>
</div>
