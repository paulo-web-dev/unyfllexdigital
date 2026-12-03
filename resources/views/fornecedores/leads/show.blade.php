@extends('layouts.fornecedores')
@section('title', $lead->nome_exibido)
@php
    use App\Models\Fornecedores\Lead;
    use App\Services\Fornecedores\Formatador as F;
    use App\Services\Fornecedores\Tempo;
    // Lead da LP pode não ter empresa ($empresa null): telefones = WhatsApp informado + empresa.
    $telefones = $lead->telefonesDeContato();
    $fechado = in_array($lead->etapa, Lead::ETAPAS_FECHADAS, true);
    $icones = ['ligacao' => 'phone', 'whatsapp' => 'message-circle', 'email' => 'mail', 'nota' => 'sticky-note', 'mudanca_etapa' => 'git-commit-horizontal', 'tarefa' => 'calendar-clock', 'proposta' => 'file-signature'];
    $emailContato = $lead->contato_email ?: $empresa?->email;
@endphp

@section('content')
    <div class="fx-page-head">
        <div class="fx-lead-head">
            @include('fornecedores._partials.score', ['score' => $lead->score, 'motivo' => $lead->motivo_score])
            <div>
                <div class="fx-eyebrow"><a href="{{ route('forn.leads.index') }}" class="text-decoration-none">Leads</a> · <span class="fx-mono">{{ $empresa ? $empresa->cnpjFormatado() : 'sem CNPJ' }}</span>@if ($lp && $lead->origem) · origem {{ $lead->origemLabel() }}@endif</div>
                <h1>{{ $lead->nome_exibido }}</h1>
                <p class="d-flex gap-2 align-items-center flex-wrap mb-0">
                    @include('fornecedores._partials.etapa', ['etapa' => $lead->etapa])
                    @include('fornecedores._partials.etiquetas', ['lead' => $lead])
                    @if ($empresa)
                        <span>{{ $empresa->razao_social }}@if ($empresa->razao_social_provisoria) <span class="small fx-muted">(nome informado na LP, aguardando a Receita)</span>@endif</span>
                    @elseif ($lead->contato_nome && $lead->contato_nome !== $lead->nome_exibido)
                        <span>{{ $lead->contato_nome }}</span>
                    @endif
                </p>
            </div>
        </div>
        <div class="fx-actions">
            @if ($propostasInstaladas && ! in_array($lead->etapa, ['opt_out', 'perdido'], true))
                <a href="{{ route('forn.propostas.create', ['lead' => $lead->id]) }}" class="btn btn-gold"><i data-lucide="file-signature"></i> Gerar proposta</a>
            @endif
            @if ($empresa)
                <a href="{{ route('forn.empresas.show', $empresa) }}" class="btn btn-outline-gold"><i data-lucide="building-2"></i> Empresa</a>
            @endif
            @if ($lead->etapa === 'perdido' && $usuario->vePorTodos())
                <form method="POST" action="{{ route('forn.leads.reabrir', $lead) }}">
                    @csrf
                    <button class="btn btn-gold"><i data-lucide="rotate-ccw"></i> Reabrir lead</button>
                </form>
            @endif
            @if ($usuario->isAdmin())
                <a href="#excluir-lead" class="btn btn-outline-danger" data-fx-excluir-lead onclick="document.getElementById('excluir-lead').open = true"><i data-lucide="trash-2"></i> Excluir lead</a>
            @endif
        </div>
    </div>

    @if ($usuario->isAdmin())
        <details id="excluir-lead" class="fx-card mb-3" style="border-color:var(--forn-danger)" @if (str_contains((string) session('error'), 'digite exatamente')) open @endif>
            <summary class="fx-card__head" style="cursor:pointer;list-style:none"><h2 style="color:var(--forn-danger)"><i data-lucide="trash-2" style="width:18px;height:18px"></i> Excluir lead</h2><small>só administrador · não tem desfazer</small></summary>
            <div class="fx-card__body">
                <p class="small mb-2">Apaga o lead, a timeline ({{ $timeline->count() }} atividade(s)), as etiquetas e os itens de rota. As pré-inscrições da LP continuam guardadas, sem vínculo com lead.
                    @if ($empresa && $empresa->razao_social_provisoria) A empresa criada pela LP também sai, se não tiver participações nem outro lead.@endif
                    Um snapshot completo fica em Execuções.</p>
                <form method="POST" action="{{ route('forn.leads.excluir', $lead) }}" class="d-flex gap-2 flex-wrap align-items-end">
                    @csrf @method('DELETE')
                    <div>
                        <label class="form-label small" for="excluir-confirmacao">Para confirmar, digite o nome do lead: <strong>{{ $lead->nome_exibido }}</strong></label>
                        <input id="excluir-confirmacao" name="confirmacao" class="form-control form-control-sm" autocomplete="off" required style="min-width:280px">
                    </div>
                    <button class="btn btn-sm btn-danger"><i data-lucide="trash-2"></i> Excluir definitivamente</button>
                </form>
            </div>
        </details>
    @endif

    @if ($lead->etapa === 'opt_out')
        <div class="fx-alert fx-alert--warning"><i data-lucide="ban"></i><div><strong>Opt-out.</strong> Esta empresa pediu para não ser contatada. Nenhum contato pode ser registrado; só um administrador pode tirar o lead desta etapa.</div></div>
    @elseif ($lead->etapa === 'perdido')
        <div class="fx-alert fx-alert--danger"><i data-lucide="x-circle"></i><div><strong>Perdido</strong>{{ $lead->motivo_perda ? ': '.$lead->motivo_perda : '' }}.{{ $usuario->vePorTodos() ? ' Use "Reabrir lead" para voltar a trabalhar.' : '' }}</div></div>
    @endif
    @if ($lead->alertaCnpjInativo())
        <div class="fx-alert fx-alert--warning" data-fx-alerta-cnpj><i data-lucide="alert-triangle"></i><div><strong>CNPJ informado está inativo</strong> na Receita ({{ $empresa->situacao_cadastral }}). A pessoa pediu contato pela LP, então o lead não foi marcado como perdido. Confirme o CNPJ com o contato; se for outro, informe abaixo.</div></div>
    @endif

    @if ($podeVincular)
        @include('fornecedores._partials.vincular-cnpj', ['lead' => $lead, 'conflito' => $conflito, 'usuario' => $usuario, 'empresa' => $empresa])
    @endif

    <div class="row g-3">
        {{-- Coluna lateral --}}
        <div class="col-lg-4 order-lg-1 order-2">
            @if ($contatosInstalados)
                @include('fornecedores._partials.lead-contatos', ['lead' => $lead, 'empresa' => $empresa])
            @else
            <div class="fx-card mb-3">
                <div class="fx-card__head"><h2>Contato</h2>@if ($emailContato)<a href="mailto:{{ $emailContato }}" class="small">e-mail</a>@endif</div>
                <div class="fx-card__body">
                    @if ($lead->contato_nome)
                        <div class="small fw-semibold mb-1"><i data-lucide="user" style="width:14px;height:14px"></i> {{ $lead->contato_nome }}</div>
                    @endif
                    @forelse ($telefones as $t)
                        <div class="fx-contato-linha">
                            <a class="fx-tel" href="tel:+55{{ $t }}"><i data-lucide="phone" style="width:16px;height:16px"></i> {{ F::telefone($t) }}</a>
                            @if ($lead->contato_whatsapp)<span class="small fx-muted">{{ $lead->origemTelefone($t) }}</span>@endif
                            @if ($lead->podeWhatsapp())
                                <form method="POST" action="{{ route('forn.leads.whatsapp', $lead) }}" target="_blank">
                                    @csrf <input type="hidden" name="telefone" value="{{ $t }}">
                                    <button class="btn btn-sm btn-whats"><i data-lucide="message-circle"></i> WhatsApp</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="fx-muted mb-2">Sem telefone válido.@if ($empresa && $empresa->enriquecimento_status !== 'ok') O enriquecimento ainda não trouxe contato.@endif</p>
                    @endforelse
                    @foreach (array_filter([
                        $lead->contato_whatsapp_invalido ? $lead->contato_whatsapp : null,
                        $empresa?->telefone_invalido ? $empresa->telefone : null,
                        $empresa?->telefone2_invalido ? $empresa->telefone2 : null,
                    ]) as $inv)
                        <div class="small fx-muted"><s>{{ F::telefone($inv) }}</s> marcado como inválido</div>
                    @endforeach
                    @if ($telefones && ! $lead->podeWhatsapp() && $lead->etapa !== 'opt_out')
                        <p class="small fx-muted mt-2 mb-0"><i data-lucide="info" style="width:14px;height:14px"></i> Registre uma tentativa de ligação antes de abrir o WhatsApp (regra de opt-in da Meta).</p>
                    @elseif ($lead->lp_inscrito_em && $lead->etapa !== 'opt_out' && ! $lead->temLigacaoRegistrada())
                        <p class="small fx-muted mt-2 mb-0"><i data-lucide="info" style="width:14px;height:14px"></i> WhatsApp liberado: a pessoa pediu contato pelo WhatsApp na pré-inscrição (consentimento registrado).</p>
                    @endif
                    @if ($lead->contato_email)<div class="mt-2 small"><i data-lucide="mail" style="width:14px;height:14px"></i> <a href="mailto:{{ $lead->contato_email }}">{{ $lead->contato_email }}</a> <span class="fx-muted">(contato)</span></div>@endif
                    @if ($empresa?->email)<div class="mt-2 small"><i data-lucide="mail" style="width:14px;height:14px"></i> <a href="mailto:{{ $empresa->email }}">{{ $empresa->email }}</a>@if ($lead->contato_email) <span class="fx-muted">(empresa)</span>@endif</div>@endif

                    <details class="mt-3">
                        <summary class="small fw-semibold" style="cursor:pointer">Editar contato e valor potencial</summary>
                        <form method="POST" action="{{ route('forn.leads.contato', $lead) }}" class="mt-2">
                            @csrf @method('PUT')
                            @if ($lp && ($lead->origem === 'lp' || $lead->contato_whatsapp || ! $empresa))
                                <div class="small fw-semibold fx-muted mb-1">Contato (pessoa)</div>
                                <div class="mb-2"><label class="form-label small" for="c-cn">Nome</label><input id="c-cn" name="contato_nome" class="form-control form-control-sm" value="{{ old('contato_nome', $lead->contato_nome) }}" maxlength="150"></div>
                                <div class="mb-2"><label class="form-label small" for="c-cw">WhatsApp</label><input id="c-cw" name="contato_whatsapp" class="form-control form-control-sm" value="{{ old('contato_whatsapp', $lead->contato_whatsapp) }}" placeholder="(41) 99999-9999"></div>
                                <div class="mb-2"><label class="form-label small" for="c-ce">E-mail</label><input id="c-ce" type="email" name="contato_email" class="form-control form-control-sm" value="{{ old('contato_email', $lead->contato_email) }}"></div>
                            @endif
                            @if ($empresa)
                                <div class="small fw-semibold fx-muted mb-1">Empresa</div>
                                <div class="mb-2"><label class="form-label small" for="c-t1">Telefone</label><input id="c-t1" name="telefone" class="form-control form-control-sm" value="{{ old('telefone', $empresa->telefone) }}" placeholder="(41) 3333-4444"></div>
                                <div class="mb-2"><label class="form-label small" for="c-t2">Telefone 2</label><input id="c-t2" name="telefone2" class="form-control form-control-sm" value="{{ old('telefone2', $empresa->telefone2) }}"></div>
                                <div class="mb-2"><label class="form-label small" for="c-em">E-mail</label><input id="c-em" type="email" name="email" class="form-control form-control-sm" value="{{ old('email', $empresa->email) }}"></div>
                            @endif
                            <div class="mb-2"><label class="form-label small" for="c-vp">Valor potencial (R$)</label><input id="c-vp" type="number" step="0.01" min="0" name="valor_potencial" class="form-control form-control-sm" value="{{ old('valor_potencial', $lead->valor_potencial) }}"></div>
                            <button class="btn btn-sm btn-ink">Salvar</button>
                        </form>
                    </details>
                </div>
            </div>
            @endif

            <div class="fx-card mb-3">
                <div class="fx-card__head"><h2>Lead</h2></div>
                <div class="fx-card__body">
                    <dl class="fx-dl mb-3">
                        <dt>Responsável</dt><dd>{{ $lead->responsavel->nome ?? 'Sem responsável' }}</dd>
                        @if ($lp)
                            <dt>Origem</dt><dd>{{ $lead->origemLabel() }}</dd>
                            @if ($lead->plano_interesse)
                                <dt>Plano de interesse</dt><dd>{{ config("lp_sejafornecedor.planos.{$lead->plano_interesse}.rotulo", $lead->plano_interesse) }}</dd>
                            @endif
                        @endif
                        <dt>Próxima ação</dt><dd class="{{ $lead->proxima_acao_em && $lead->proxima_acao_em->lt(now()) ? 'fx-vencida' : '' }}">{{ F::dataHora($lead->proxima_acao_em) }}</dd>
                        <dt>Último contato</dt><dd>{{ F::dataHora($lead->ultimo_contato_em, 'nunca') }}</dd>
                        <dt>Valor potencial</dt><dd>{{ F::moeda($lead->valor_potencial) }}</dd>
                        <dt>Lead desde</dt><dd>{{ F::dia($lead->created_at) }}</dd>
                    </dl>
                    <div class="small fx-muted mb-1">Score {{ $lead->score }}/100</div>
                    <div class="small">{{ $lead->motivo_score ?: '—' }}</div>

                    @if (! in_array($lead->etapa, ['opt_out'], true) || $usuario->isAdmin())
                        <hr>
                        <form method="POST" action="{{ route('forn.leads.etapa', $lead) }}" data-fx-etapa-form>
                            @csrf
                            <label class="form-label small" for="etapa-sel">Mudar etapa</label>
                            <div class="d-flex gap-2">
                                <select id="etapa-sel" name="etapa" class="form-select form-select-sm">
                                    @foreach (Lead::ETAPAS as $k => $r)
                                        <option value="{{ $k }}" @selected($lead->etapa === $k) @disabled($lead->etapa === 'perdido' && ! $usuario->vePorTodos() && $k !== 'perdido')>{{ $r }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-sm btn-ink">Mover</button>
                            </div>
                            <div class="mt-2" data-fx-motivo hidden>
                                <select name="motivo" class="form-select form-select-sm" aria-label="Motivo da perda">
                                    <option value="">Motivo da perda…</option>
                                    @foreach ($motivos as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach
                                </select>
                            </div>
                        </form>
                    @endif

                    @if ($usuario->vePorTodos())
                        <form method="POST" action="{{ route('forn.leads.responsavel', $lead) }}" class="mt-3">
                            @csrf @method('PUT')
                            <label class="form-label small" for="resp-sel">Responsável</label>
                            <div class="d-flex gap-2">
                                <select id="resp-sel" name="responsavel_id" class="form-select form-select-sm">
                                    <option value="">Sem responsável</option>
                                    @foreach ($vendedores as $v)<option value="{{ $v->id }}" @selected($lead->responsavel_id === $v->id)>{{ $v->nome }}</option>@endforeach
                                </select>
                                <button class="btn btn-sm btn-ink" @disabled($lead->etapa === 'opt_out')>Salvar</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>

            @if ($empresa)
                <div class="fx-card">
                    <div class="fx-card__head"><h2>Empresa</h2></div>
                    <div class="fx-card__body">
                        <dl class="fx-dl">
                            <dt>Situação</dt><dd>{{ $empresa->situacao_cadastral ?: '—' }}</dd>
                            <dt>CNAE</dt><dd>{{ $empresa->cnae_principal ?: '—' }}@if ($empresa->cnae_descricao)<div class="small fx-muted">{{ $empresa->cnae_descricao }}</div>@endif</dd>
                            <dt>Porte</dt><dd>{{ $empresa->porte ?: '—' }}</dd>
                            <dt>Local</dt><dd>{{ $empresa->municipio ? $empresa->municipio.'/'.$empresa->uf : ($empresa->uf ?: '—') }}</dd>
                            <dt>Abertura</dt><dd>{{ F::data($empresa->data_abertura) }}</dd>
                            <dt>Enriquecimento</dt><dd>@include('fornecedores._partials.enriquecimento', ['empresa' => $empresa])</dd>
                        </dl>
                    </div>
                </div>
            @else
                <div class="fx-card">
                    <div class="fx-card__head"><h2>Empresa</h2></div>
                    <div class="fx-card__body">
                        <dl class="fx-dl mb-2">
                            <dt>Informada</dt><dd>{{ $lead->empresa_nome_informada ?: '—' }}</dd>
                            <dt>Cidade</dt><dd>{{ $lead->cidade_informada ?: '—' }}</dd>
                            <dt>Vende</dt><dd>{{ $lead->segmento_informado ?: '—' }}</dd>
                        </dl>
                        <p class="small fx-muted mb-0">Sem CNPJ informado: participações em licitações e dados da Receita aparecem depois de vincular o CNPJ.</p>
                    </div>
                </div>
            @endif
        </div>

        {{-- Coluna principal --}}
        <div class="col-lg-8 order-lg-2 order-1">
            @if ($inscricoes->isNotEmpty())
                @include('fornecedores._partials.lp-inscricao', ['inscricoes' => $inscricoes])
            @endif
            @unless ($lead->etapa === 'opt_out')
                <div class="fx-card mb-3">
                    <div class="fx-card__head"><h2>Registrar ligação</h2><small>o resultado ajusta a etapa automaticamente</small></div>
                    <div class="fx-card__body">
                        @include('fornecedores._partials.registro-contato', ['action' => route('forn.leads.atividades', $lead), 'lead' => $lead])
                        <details class="mt-3">
                            <summary class="small fw-semibold" style="cursor:pointer">Nota ou tarefa sem ligação</summary>
                            <form method="POST" action="{{ route('forn.leads.atividades', $lead) }}" class="row g-2 mt-1">
                                @csrf
                                <div class="col-md-3">
                                    <select name="tipo" class="form-select form-select-sm" aria-label="Tipo"><option value="nota">Nota</option><option value="tarefa">Tarefa</option></select>
                                </div>
                                <div class="col-md-5"><input name="observacao" class="form-control form-control-sm" placeholder="Descrição" maxlength="5000"></div>
                                <div class="col-md-3"><input type="datetime-local" name="retorno" class="form-control form-control-sm" aria-label="Quando (tarefa)"></div>
                                <div class="col-md-1"><button class="btn btn-sm btn-ink w-100">OK</button></div>
                            </form>
                        </details>
                    </div>
                </div>
            @endunless

            @if ($propostas->isNotEmpty())
                @php($destaque = $propostas->first())
                <div class="fx-card mb-3" id="propostas">
                    <div class="fx-card__head"><h2><i data-lucide="file-signature" style="width:17px;height:17px"></i> Propostas</h2>
                        @if ($lead->inscricoes_vendidas)<small>{{ $lead->inscricoes_vendidas }} inscrição(ões) vendida(s) · {{ F::moeda($lead->valor_vendido) }}</small>@endif</div>
                    <div class="fx-card__body">
                        <div class="d-flex justify-content-between gap-2 flex-wrap align-items-start">
                            <div>
                                <a href="{{ route('forn.propostas.show', $destaque) }}" class="fw-bold fx-mono text-decoration-none">{{ $destaque->numero ?: 'Rascunho #'.$destaque->id }}</a>
                                @include('fornecedores._partials.status-proposta', ['status' => $destaque->status])
                                <div class="small mt-1">{{ $destaque->participantes }} participante(s) · <strong>{{ F::moeda($destaque->valor_final) }}</strong>@if ($destaque->desconto_percentual > 0) · {{ \App\Services\Fornecedores\PropostaService::pct($destaque->desconto_percentual) }} de desconto @endif · válida até {{ F::data($destaque->validade) }}</div>
                                <div class="small fx-muted" data-visualizacoes-ficha>@if ($destaque->visualizacoes)aberta {{ $destaque->visualizacoes }}x, última {{ F::quando($destaque->ultima_visualizacao_em) }}@elseif ($destaque->numero)ainda não aberta pelo cliente @endif</div>
                            </div>
                            <div class="d-flex gap-2 flex-wrap">
                                <a href="{{ route('forn.propostas.show', $destaque) }}" class="btn btn-sm btn-outline-gold">Abrir</a>
                                @if ($destaque->numero && ! in_array($destaque->status, ['rascunho', 'aguardando_aprovacao', 'cancelada'], true))
                                    <a href="{{ route('forn.propostas.pdf', $destaque) }}" class="btn btn-sm btn-ghost" target="_blank" rel="noopener"><i data-lucide="file-down"></i> PDF</a>
                                @endif
                            </div>
                        </div>
                        @if ($pagamentosInstalados && $destaque->token)
                            @php($cobrancasDestaque = \App\Models\Fornecedores\Pagamento::where('proposta_id', $destaque->id)->orderByDesc('id')->get())
                            @php($bloqueioDestaque = app(\App\Services\Fornecedores\PagamentoPropostaService::class)->bloqueio($destaque))
                            @if ($cobrancasDestaque->isNotEmpty() || ! $bloqueioDestaque)
                                @include('fornecedores._partials.proposta-pagamentos', ['p' => $destaque, 'cobrancas' => $cobrancasDestaque, 'bloqueioPagamento' => $bloqueioDestaque, 'compacto' => true])
                            @endif
                        @endif
                        @if ($propostas->count() > 1)
                            <div class="small fw-semibold mt-3 mb-1">Histórico</div>
                            <ul class="list-unstyled small mb-0">
                                @foreach ($propostas->slice(1) as $h)
                                    <li class="d-flex justify-content-between gap-2 py-1 border-top"><a href="{{ route('forn.propostas.show', $h) }}" class="fx-mono">{{ $h->numero ?: 'rascunho #'.$h->id }}</a>
                                        <span>@include('fornecedores._partials.status-proposta', ['status' => $h->status]) {{ F::moeda($h->valor_final) }} · {{ F::quando($h->emitida_em ?? $h->created_at) }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            @endif

            @if ($tarefas->isNotEmpty())
                <div class="fx-card mb-3">
                    <div class="fx-card__head"><h2>Retornos e tarefas pendentes</h2></div>
                    <ul class="fx-tl">
                        @foreach ($tarefas as $t)
                            <li class="fx-tl__item">
                                <span class="fx-tl__icon fx-tl__icon--tarefa"><i data-lucide="calendar-clock"></i></span>
                                <div class="d-flex justify-content-between gap-2 flex-wrap">
                                    <div>
                                        <div class="fw-semibold {{ $t->agendado_para->lt(now()) ? 'fx-vencida' : '' }}">{{ F::quando($t->agendado_para) }}</div>
                                        <div class="fx-tl__texto">{{ $t->descricao }}</div>
                                    </div>
                                    <form method="POST" action="{{ route('forn.atividades.concluir', $t) }}">@csrf<button class="btn btn-sm btn-outline-gold"><i data-lucide="check"></i> Concluir</button></form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="fx-card mb-3">
                <div class="fx-card__head"><h2>Timeline</h2><small>{{ $timeline->count() }} atividade(s)</small></div>
                @if ($timeline->isEmpty())
                    <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="history"></i></div><strong>Nenhuma atividade ainda</strong>Registre a primeira ligação acima.</div>
                @else
                    <ul class="fx-tl">
                        @foreach ($timeline as $a)
                            <li class="fx-tl__item">
                                <span class="fx-tl__icon fx-tl__icon--{{ $a->tipo }}"><i data-lucide="{{ $icones[$a->tipo] ?? 'dot' }}"></i></span>
                                <div>
                                    <div class="d-flex gap-2 flex-wrap align-items-center">
                                        @if ($a->tipo === 'ligacao' && $a->contato_rotulo)
                                            <strong>Ligação para {{ $a->contato_rotulo }}{{ $a->resultado ? ': '.mb_strtolower($a->resultadoLabel()) : '' }}</strong>
                                        @else
                                            <strong>{{ $a->tipoLabel() }}</strong>
                                            @if ($a->resultado)<span class="fx-badge fx-badge--neutral fx-badge--plain">{{ $a->resultadoLabel() }}</span>@endif
                                        @endif
                                        @if ($a->estaPendente())<span class="fx-badge fx-badge--warning fx-badge--plain">para {{ F::quando($a->agendado_para) }}</span>@endif
                                    </div>
                                    @if ($a->descricao)<div class="fx-tl__texto">{{ $a->descricao }}</div>@endif
                                    <div class="fx-tl__meta">{{ F::dataHora($a->created_at) }} · {{ $a->usuario->nome ?? 'Sistema' }}</div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @if ($empresa)
            <div class="fx-card">
                <div class="fx-card__head"><h2>Participações em licitações</h2><small>{{ $totalParticipacoes }} no total</small></div>
                @if ($participacoes->isEmpty())
                    <div class="fx-empty"><strong>Sem participações registradas</strong></div>
                @else
                    <div class="table-responsive">
                        <table class="table fx-table align-middle">
                            <thead><tr><th>Publicação</th><th>Contratação</th><th>Situação</th><th class="text-end">Homologado</th></tr></thead>
                            <tbody>
                            @foreach ($participacoes as $p)
                                <tr>
                                    <td class="small text-nowrap">{{ F::data($p->contratacao?->data_publicacao) }}</td>
                                    <td><span class="fx-clamp small">{{ $p->contratacao?->objeto }}</span><div class="small fx-muted">{{ $p->contratacao?->orgao_nome }}</div></td>
                                    <td>@include('fornecedores._partials.status', ['status' => $p->situacao])</td>
                                    <td class="text-end small text-nowrap">{{ F::moeda($p->valor_homologado) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            @endif

            @if ($mesclagens->isNotEmpty())
                @include('fornecedores._partials.mesclagens', ['mesclagens' => $mesclagens, 'usuario' => $usuario])
            @endif
        </div>
    </div>
@endsection

@if ($pagamentosInstalados && $propostas->isNotEmpty())
@push('scripts')
<script src="{{ asset('js/fornecedores/propostas.js') }}?v={{ @filemtime(public_path('js/fornecedores/propostas.js')) }}"></script>
@endpush
@endif
