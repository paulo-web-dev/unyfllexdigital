@extends('layouts.fornecedores')
@section('title', $empresa->nomeExibicao())
@php
    use App\Models\Fornecedores\Lead;
    use App\Services\Fornecedores\Formatador as F;
    use App\Services\Fornecedores\Tempo;
    $telefones = $empresa->telefonesValidos();
    $fechado = in_array($lead->etapa, Lead::ETAPAS_FECHADAS, true);
    $icones = ['ligacao' => 'phone', 'whatsapp' => 'message-circle', 'email' => 'mail', 'nota' => 'sticky-note', 'mudanca_etapa' => 'git-commit-horizontal', 'tarefa' => 'calendar-clock'];
@endphp

@section('content')
    <div class="fx-page-head">
        <div class="fx-lead-head">
            @include('fornecedores._partials.score', ['score' => $lead->score, 'motivo' => $lead->motivo_score])
            <div>
                <div class="fx-eyebrow"><a href="{{ route('forn.leads.index') }}" class="text-decoration-none">Leads</a> · <span class="fx-mono">{{ $empresa->cnpjFormatado() }}</span></div>
                <h1>{{ $empresa->nomeExibicao() }}</h1>
                <p class="d-flex gap-2 align-items-center flex-wrap mb-0">
                    @include('fornecedores._partials.etapa', ['etapa' => $lead->etapa])
                    @include('fornecedores._partials.selos', ['empresa' => $empresa])
                    <span>{{ $empresa->razao_social }}</span>
                </p>
            </div>
        </div>
        <div class="fx-actions">
            <a href="{{ route('forn.empresas.show', $empresa) }}" class="btn btn-outline-gold"><i data-lucide="building-2"></i> Empresa</a>
            @if ($lead->etapa === 'perdido' && $usuario->vePorTodos())
                <form method="POST" action="{{ route('forn.leads.reabrir', $lead) }}">
                    @csrf
                    <button class="btn btn-gold"><i data-lucide="rotate-ccw"></i> Reabrir lead</button>
                </form>
            @endif
        </div>
    </div>

    @if ($lead->etapa === 'opt_out')
        <div class="fx-alert fx-alert--warning"><i data-lucide="ban"></i><div><strong>Opt-out.</strong> Esta empresa pediu para não ser contatada. Nenhum contato pode ser registrado; só um administrador pode tirar o lead desta etapa.</div></div>
    @elseif ($lead->etapa === 'perdido')
        <div class="fx-alert fx-alert--danger"><i data-lucide="x-circle"></i><div><strong>Perdido</strong>{{ $lead->motivo_perda ? ': '.$lead->motivo_perda : '' }}.{{ $usuario->vePorTodos() ? ' Use "Reabrir lead" para voltar a trabalhar.' : '' }}</div></div>
    @endif

    <div class="row g-3">
        {{-- Coluna lateral --}}
        <div class="col-lg-4 order-lg-1 order-2">
            <div class="fx-card mb-3">
                <div class="fx-card__head"><h2>Contato</h2>@if ($empresa->email)<a href="mailto:{{ $empresa->email }}" class="small">e-mail</a>@endif</div>
                <div class="fx-card__body">
                    @forelse ($telefones as $t)
                        <div class="fx-contato-linha">
                            <a class="fx-tel" href="tel:+55{{ $t }}"><i data-lucide="phone" style="width:16px;height:16px"></i> {{ F::telefone($t) }}</a>
                            @if ($lead->podeWhatsapp())
                                <form method="POST" action="{{ route('forn.leads.whatsapp', $lead) }}" target="_blank">
                                    @csrf <input type="hidden" name="telefone" value="{{ $t }}">
                                    <button class="btn btn-sm btn-whats"><i data-lucide="message-circle"></i> WhatsApp</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="fx-muted mb-2">Sem telefone válido.@if ($empresa->enriquecimento_status !== 'ok') O enriquecimento ainda não trouxe contato.@endif</p>
                    @endforelse
                    @foreach (array_filter([$empresa->telefone_invalido ? $empresa->telefone : null, $empresa->telefone2_invalido ? $empresa->telefone2 : null]) as $inv)
                        <div class="small fx-muted"><s>{{ F::telefone($inv) }}</s> marcado como inválido</div>
                    @endforeach
                    @if ($telefones && ! $lead->podeWhatsapp() && $lead->etapa !== 'opt_out')
                        <p class="small fx-muted mt-2 mb-0"><i data-lucide="info" style="width:14px;height:14px"></i> O WhatsApp é liberado depois de uma ligação atendida (regra de opt-in da Meta).</p>
                    @endif
                    @if ($empresa->email)<div class="mt-2 small"><i data-lucide="mail" style="width:14px;height:14px"></i> <a href="mailto:{{ $empresa->email }}">{{ $empresa->email }}</a></div>@endif

                    <details class="mt-3">
                        <summary class="small fw-semibold" style="cursor:pointer">Editar contato e valor potencial</summary>
                        <form method="POST" action="{{ route('forn.leads.contato', $lead) }}" class="mt-2">
                            @csrf @method('PUT')
                            <div class="mb-2"><label class="form-label small" for="c-t1">Telefone</label><input id="c-t1" name="telefone" class="form-control form-control-sm" value="{{ old('telefone', $empresa->telefone) }}" placeholder="(41) 3333-4444"></div>
                            <div class="mb-2"><label class="form-label small" for="c-t2">Telefone 2</label><input id="c-t2" name="telefone2" class="form-control form-control-sm" value="{{ old('telefone2', $empresa->telefone2) }}"></div>
                            <div class="mb-2"><label class="form-label small" for="c-em">E-mail</label><input id="c-em" type="email" name="email" class="form-control form-control-sm" value="{{ old('email', $empresa->email) }}"></div>
                            <div class="mb-2"><label class="form-label small" for="c-vp">Valor potencial (R$)</label><input id="c-vp" type="number" step="0.01" min="0" name="valor_potencial" class="form-control form-control-sm" value="{{ old('valor_potencial', $lead->valor_potencial) }}"></div>
                            <button class="btn btn-sm btn-ink">Salvar</button>
                        </form>
                    </details>
                </div>
            </div>

            <div class="fx-card mb-3">
                <div class="fx-card__head"><h2>Lead</h2></div>
                <div class="fx-card__body">
                    <dl class="fx-dl mb-3">
                        <dt>Responsável</dt><dd>{{ $lead->responsavel->nome ?? 'Sem responsável' }}</dd>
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

            <div class="fx-card">
                <div class="fx-card__head"><h2>Empresa</h2></div>
                <div class="fx-card__body">
                    <dl class="fx-dl">
                        <dt>Situação</dt><dd>{{ $empresa->situacao_cadastral ?: '—' }}</dd>
                        <dt>CNAE</dt><dd>{{ $empresa->cnae_principal ?: '—' }}@if ($empresa->cnae_descricao)<div class="small fx-muted">{{ $empresa->cnae_descricao }}</div>@endif</dd>
                        <dt>Porte</dt><dd>{{ $empresa->porte ?: '—' }}</dd>
                        <dt>Local</dt><dd>{{ $empresa->municipio ? $empresa->municipio.'/'.$empresa->uf : ($empresa->uf ?: '—') }}</dd>
                        <dt>Abertura</dt><dd>{{ F::data($empresa->data_abertura) }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        {{-- Coluna principal --}}
        <div class="col-lg-8 order-lg-2 order-1">
            @unless ($lead->etapa === 'opt_out')
                <div class="fx-card mb-3">
                    <div class="fx-card__head"><h2>Registrar ligação</h2><small>o resultado ajusta a etapa automaticamente</small></div>
                    <div class="fx-card__body">
                        @include('fornecedores._partials.registro-contato', ['action' => route('forn.leads.atividades', $lead), 'empresa' => $empresa])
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
                                        <strong>{{ $a->tipoLabel() }}</strong>
                                        @if ($a->resultado)<span class="fx-badge fx-badge--neutral fx-badge--plain">{{ $a->resultadoLabel() }}</span>@endif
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
        </div>
    </div>
@endsection
