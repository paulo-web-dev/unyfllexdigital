@extends('layouts.fornecedores')
@php
    use App\Models\Fornecedores\Proposta;
    use App\Services\Fornecedores\Formatador as F;
    use App\Services\Fornecedores\PropostaService as PS;
    $emitida = (bool) $p->numero;
    $liberada = $emitida && ! in_array($p->status, ['rascunho', 'aguardando_aprovacao', 'cancelada'], true);
    $podeDesfecho = in_array($p->status, ['pronta', 'enviada', 'visualizada', 'aceita', 'expirada'], true);
    $telefones = $lead->telefonesDeContato();
@endphp
@section('title', $p->numero ?: 'Rascunho de proposta')

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.propostas.index') }}" class="text-decoration-none">Propostas</a> · <a href="{{ route('forn.leads.show', $lead) }}" class="text-decoration-none">{{ $lead->nome_exibido }}</a></div>
            <h1 class="fx-mono">{{ $p->numero ?: 'Rascunho #'.$p->id }}</h1>
            <p class="d-flex gap-2 align-items-center flex-wrap mb-0">
                <span data-status-proposta>@include('fornecedores._partials.status-proposta', ['status' => $p->status])</span>
                <span>{{ $p->participantes }} participante(s) · {{ F::moeda($p->valor_final) }} · válida até {{ F::data($p->validade) }}</span>
                <span class="fx-muted">· consultor {{ $p->consultor->nome ?? '—' }}</span>
            </p>
        </div>
        <div class="fx-actions">
            @if ($p->editavel())
                <a href="{{ route('forn.propostas.edit', $p) }}" class="btn btn-outline-gold"><i data-lucide="pencil"></i> Editar</a>
            @endif
            @if ($liberada)
                <a href="{{ route('forn.propostas.pdf', $p) }}" class="btn btn-gold" @if ($driver !== 'gotenberg') target="_blank" rel="noopener" @endif><i data-lucide="file-down"></i> Baixar PDF</a>
                <a href="{{ route('forn.propostas.imprimir', $p) }}" class="btn btn-ghost" target="_blank" rel="noopener" title="Abre a versão A4: use Salvar como PDF"><i data-lucide="printer"></i> Versão para imprimir</a>
            @endif
        </div>
    </div>

    @if ($p->status === 'aguardando_aprovacao')
        <div class="fx-card mb-3" id="aprovacao" style="border-color:var(--forn-warning)">
            <div class="fx-card__head"><h2><i data-lucide="shield-alert" style="width:17px;height:17px"></i> Aguardando aprovação do desconto</h2><span class="fx-badge fx-badge--warning">{{ PS::pct($p->desconto_percentual) }} · − {{ F::moeda($p->desconto_valor) }}</span></div>
            <div class="fx-card__body">
                @if ($usuario->isAdmin())
                    <p class="small">O desconto passa do limite de quem gerou a proposta. Aprovando, o PDF e o link são liberados na hora. Recusando, a proposta volta para rascunho com a sua observação.</p>
                    <div class="row g-3">
                        <form method="POST" action="{{ route('forn.propostas.aprovar', $p) }}" class="col-md-6">
                            @csrf
                            <label class="form-label small" for="obs-aprovar">Observação (opcional)</label>
                            <input id="obs-aprovar" name="obs" class="form-control form-control-sm mb-2" maxlength="500">
                            <button class="btn btn-gold"><i data-lucide="check"></i> Aprovar desconto</button>
                        </form>
                        <form method="POST" action="{{ route('forn.propostas.recusar-desconto', $p) }}" class="col-md-6">
                            @csrf
                            <label class="form-label small" for="obs-recusar">Por que recusar? (o vendedor vê)</label>
                            <input id="obs-recusar" name="obs" class="form-control form-control-sm mb-2" maxlength="500" required>
                            <button class="btn btn-outline-danger"><i data-lucide="x"></i> Recusar desconto</button>
                        </form>
                    </div>
                @else
                    <p class="mb-0 small">O desconto de {{ PS::pct($p->desconto_percentual) }} passa do seu limite. O administrador precisa aprovar antes de o PDF e o link serem liberados. O pedido já aparece no dashboard dele.</p>
                @endif
            </div>
        </div>
    @elseif ($p->status === 'rascunho' && $p->aprovacao_status === 'recusada' && $p->aprovacao_obs)
        <div class="fx-alert fx-alert--warning"><i data-lucide="message-square-warning"></i><div><strong>Desconto recusado{{ $p->aprovador ? ' por '.$p->aprovador->nome : '' }}:</strong> {{ $p->aprovacao_obs }} Ajuste em "Editar" e gere de novo.</div></div>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
            @if ($liberada)
                <div class="fx-card mb-3">
                    <div class="fx-card__head"><h2><i data-lucide="send" style="width:17px;height:17px"></i> Enviar ao cliente</h2>
                        <small>{{ $p->enviada_em ? 'enviada '.F::quando($p->enviada_em) : 'ainda não enviada' }}</small></div>
                    <div class="fx-card__body">
                        <div class="input-group mb-2">
                            <input class="form-control fx-mono small" value="{{ $p->linkPublico() }}" readonly aria-label="Link público da proposta">
                            <button type="button" class="btn btn-outline-gold" data-copiar-link data-link="{{ $p->linkPublico() }}" data-url="{{ route('forn.propostas.enviada', $p) }}"><i data-lucide="copy"></i> Copiar link</button>
                            <a class="btn btn-ghost" href="{{ $p->linkPublico() }}" target="_blank" rel="noopener" title="Abrir como o cliente vê (sua visita não conta)"><i data-lucide="external-link"></i></a>
                        </div>
                        @if ($lead->podeWhatsapp() && $telefones)
                            <form method="POST" action="{{ route('forn.propostas.whatsapp', $p) }}" target="_blank" class="d-flex gap-2 flex-wrap align-items-center">
                                @csrf
                                @if (count($telefones) > 1)
                                    <select name="telefone" class="form-select form-select-sm" style="width:auto" aria-label="Telefone">
                                        @foreach ($telefones as $t)<option value="{{ $t }}">{{ F::telefone($t) }}</option>@endforeach
                                    </select>
                                @else
                                    <input type="hidden" name="telefone" value="{{ $telefones[0] }}">
                                @endif
                                <button class="btn btn-whats"><i data-lucide="message-circle"></i> Enviar pelo WhatsApp</button>
                                <span class="small fx-muted">registra o contato e marca como enviada</span>
                            </form>
                            <details class="mt-2"><summary class="small fx-muted" style="cursor:pointer">Mensagem que vai junto</summary><p class="small mt-1 mb-0">{{ $mensagemWhatsapp }}</p></details>
                        @elseif ($lead->etapa === 'opt_out')
                            <p class="small fx-muted mb-0">Lead em opt-out: nenhum contato.</p>
                        @elseif (! $telefones)
                            <p class="small fx-muted mb-0">O lead não tem telefone válido para WhatsApp. Copie o link e envie por outro canal.</p>
                        @else
                            <p class="small fx-muted mb-0"><i data-lucide="info" style="width:14px;height:14px"></i> Registre uma tentativa de ligação antes de enviar pelo WhatsApp (regra de opt-in da Meta). O "Copiar link" continua disponível.</p>
                        @endif
                    </div>
                </div>
            @endif

            @if ($pagamentosInstalados && $p->token && ($cobrancas->isNotEmpty() || ! $bloqueioPagamento || $p->status === 'paga'))
                @include('fornecedores._partials.proposta-pagamentos', ['compacto' => false])
            @endif

            @if ($podeDesfecho || ! in_array($p->status, ['paga', 'cancelada', 'recusada'], true))
                <div class="fx-card mb-3">
                    <div class="fx-card__head"><h2><i data-lucide="flag" style="width:17px;height:17px"></i> Desfecho</h2></div>
                    <div class="fx-card__body d-flex flex-column gap-3">
                        @if (in_array($p->status, ['pronta', 'enviada', 'visualizada'], true))
                            <form method="POST" action="{{ route('forn.propostas.aceita', $p) }}">@csrf<button class="btn btn-outline-gold"><i data-lucide="thumbs-up"></i> Marcar como aceita</button></form>
                        @endif
                        @if ($podeDesfecho)
                            <form method="POST" action="{{ route('forn.propostas.paga', $p) }}" class="d-flex gap-2 flex-wrap align-items-end">
                                @csrf
                                <div><label class="form-label small" for="forma">Forma</label>
                                    <select id="forma" name="forma_pagamento" class="form-select form-select-sm">
                                        <option value="">—</option>
                                        @foreach ($formas as $k => $rot)<option value="{{ $k }}">{{ $rot }}</option>@endforeach
                                    </select></div>
                                <div><label class="form-label small" for="valor_pago">Valor pago <span class="fx-muted">(vazio = final; Pix = valor do Pix)</span></label>
                                    <input id="valor_pago" name="valor_pago" class="form-control form-control-sm" inputmode="decimal" placeholder="{{ number_format((float) $p->valor_final, 2, ',', '.') }}"></div>
                                <button class="btn btn-gold"><i data-lucide="badge-check"></i> Inscrição paga</button>
                            </form>
                            <form method="POST" action="{{ route('forn.propostas.recusada', $p) }}" class="d-flex gap-2 flex-wrap align-items-end">
                                @csrf
                                <div style="flex:1 1 220px"><label class="form-label small" for="motivo">Motivo da recusa</label>
                                    <input id="motivo" name="motivo" class="form-control form-control-sm" list="motivos-perda" maxlength="500" required></div>
                                <datalist id="motivos-perda">@foreach ($motivosPerda as $mp)<option value="{{ $mp }}">@endforeach</datalist>
                                <div class="form-check mb-1"><input class="form-check-input" type="checkbox" name="perder_lead" value="1" id="perder_lead"><label class="form-check-label small" for="perder_lead">marcar o lead como perdido</label></div>
                                <button class="btn btn-outline-danger btn-sm"><i data-lucide="thumbs-down"></i> Recusada</button>
                            </form>
                        @endif
                        @if (! in_array($p->status, ['paga', 'cancelada', 'recusada'], true))
                            <form method="POST" action="{{ route('forn.propostas.cancelar', $p) }}" class="d-flex gap-2 flex-wrap align-items-end">
                                @csrf
                                <div style="flex:1 1 220px"><label class="form-label small" for="motivo-cancelar">Cancelar (opcional: motivo)</label>
                                    <input id="motivo-cancelar" name="motivo" class="form-control form-control-sm" maxlength="300"></div>
                                <button class="btn btn-ghost btn-sm"><i data-lucide="ban"></i> Cancelar proposta</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            @if ($p->status === 'paga' || $p->status === 'recusada')
                <div class="fx-alert fx-alert--{{ $p->status === 'paga' ? 'success' : 'danger' }}">
                    <i data-lucide="{{ $p->status === 'paga' ? 'badge-check' : 'thumbs-down' }}"></i>
                    <div>@if ($p->status === 'paga')Paga {{ F::quando($p->paga_em) }}: {{ F::moeda($p->valor_pago) }}{{ $p->forma_pagamento ? ' · '.($formas[$p->forma_pagamento] ?? $p->forma_pagamento) : '' }}.@else Recusada {{ F::quando($p->recusada_em) }}: {{ $p->motivo_recusa }}@endif</div>
                </div>
            @endif

            <div class="fx-card mb-3">
                <div class="fx-card__head"><h2><i data-lucide="eye" style="width:17px;height:17px"></i> Visualizações</h2>
                    <small data-visualizacoes>@if ($p->visualizacoes)aberta {{ $p->visualizacoes }}x, última {{ F::quando($p->ultima_visualizacao_em) }}@else ainda não aberta pelo cliente @endif</small></div>
                @if ($visualizacoes->isEmpty())
                    <div class="fx-card__body small fx-muted">As aberturas do link aparecem aqui (as suas, logado no painel, não contam; prévias de link do WhatsApp ficam marcadas como robô).</div>
                @else
                    <div class="table-responsive"><table class="table fx-table align-middle mb-0"><tbody>
                        @foreach ($visualizacoes as $v)
                            <tr><td class="small text-nowrap">{{ F::dataHoraLocal($v->created_at) }}</td><td class="small fx-mono">{{ $v->ip }}</td>
                                <td class="small fx-muted">{{ \Illuminate\Support\Str::limit($v->user_agent, 70) }}</td>
                                <td>@if ($v->robo)<span class="fx-badge fx-badge--neutral">prévia (robô)</span>@endif</td></tr>
                        @endforeach
                    </tbody></table></div>
                @endif
            </div>
        </div>

        <div class="col-lg-5">
            <div class="fx-card mb-3">
                <div class="fx-card__head"><h2><i data-lucide="calculator" style="width:17px;height:17px"></i> Valores</h2></div>
                <div class="fx-card__body">
                    <dl class="fx-dl">
                        <dt>Valor de tabela</dt><dd class="text-end">{{ F::moeda($p->valor_tabela) }}</dd>
                        <dt>Desconto</dt><dd class="text-end">{{ $p->desconto_valor > 0 ? '− '.F::moeda($p->desconto_valor).' ('.PS::pct($p->desconto_percentual).')' : 'sem desconto' }}</dd>
                        <dt>Valor final</dt><dd class="text-end fw-bold">{{ F::moeda($p->valor_final) }}</dd>
                        <dt>Por participante</dt><dd class="text-end">{{ F::moeda(round((float) $p->valor_final / max(1, $p->participantes), 2)) }}</dd>
                        <dt>Pix</dt><dd class="text-end">{{ F::moeda($p->valor_pix) }}</dd>
                        <dt>Cartão</dt><dd class="text-end">{{ $p->parcelas }}x de {{ F::moeda($p->valor_parcela) }}</dd>
                        @if ($p->contato_ac)<dt>A/C</dt><dd class="text-end">{{ $p->contato_ac }}</dd>@endif
                        @if ($p->nomes())<dt>Participantes</dt><dd class="text-end small">{{ implode(', ', $p->nomes()) }}</dd>@endif
                        @if ($p->observacao)<dt>Condição especial</dt><dd class="text-end small">{{ $p->observacao }}</dd>@endif
                        @if ($p->aprovacao_status === 'aprovada')<dt>Desconto aprovado</dt><dd class="text-end small">{{ $p->aprovador->nome ?? '—' }}, {{ F::quando($p->aprovado_em) }}</dd>@endif
                        @if ($p->pdf_gerado_em)<dt>PDF</dt><dd class="text-end small">{{ F::quando($p->pdf_gerado_em) }} · {{ number_format($p->pdf_bytes / 1048576, 1, ',', '.') }} MB</dd>@endif
                    </dl>
                </div>
            </div>

            @if ($historico->isNotEmpty())
                <div class="fx-card">
                    <div class="fx-card__head"><h2><i data-lucide="history" style="width:17px;height:17px"></i> Outras propostas do lead</h2></div>
                    <ul class="list-unstyled mb-0 p-3 small">
                        @foreach ($historico as $h)
                            <li class="d-flex justify-content-between gap-2 py-1"><a href="{{ route('forn.propostas.show', $h) }}" class="fx-mono">{{ $h->numero ?: 'rascunho #'.$h->id }}</a>
                                <span>@include('fornecedores._partials.status-proposta', ['status' => $h->status]) {{ F::moeda($h->valor_final) }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('js/fornecedores/propostas.js') }}?v={{ @filemtime(public_path('js/fornecedores/propostas.js')) }}"></script>
@endpush
