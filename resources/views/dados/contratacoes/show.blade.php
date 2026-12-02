@extends('layouts.dados')
@section('title', 'Contratação')
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Models\DadosGerenciais\Contratacao;
    use App\Models\DadosGerenciais\Valor;
    $temUnyflex = $c->valores->contains('is_unyflex', true);
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow">
                <a href="{{ route('dg.municipios.show', ['municipio' => $c->codigo_ibge, 'ano' => $c->ano]) }}">{{ $c->municipio->nome_uf ?? $c->codigo_ibge }}</a> · {{ $c->ano }}
            </div>
            <h1 style="font-size: 22px; max-width: 980px">{{ $c->objeto ?: '(sem objeto)' }}</h1>
            <p class="dg-mono">{{ $c->numero_controle_pncp }}</p>
        </div>
        <div class="dg-actions">
            @if ($link = $c->linkPncp())<a href="{{ $link }}" target="_blank" rel="noopener" class="btn btn-outline-green"><i data-lucide="external-link"></i> Abrir no PNCP</a>@endif
            @include('dados._partials.reclassificar', ['rota' => route('dg.contratacoes.reclassificar', $c), 'atual' => $c->categoria, 'manual' => $c->categoria_origem === 'manual'])
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="dg-card mb-3">
                <div class="dg-card__head"><h2>Dados da contratação</h2>@include('dados._partials.categoria', ['r' => $c])</div>
                <div class="dg-card__body">
                    <dl class="dg-dl">
                        <dt>Órgão</dt><dd>{{ $c->orgao->razao_social ?? '—' }} @if ($c->orgao)<span class="small dg-muted dg-mono">{{ F::cnpj($c->orgao->cnpj) }} · {{ $c->orgao->tipoLabel() }}</span>@endif</dd>
                        <dt>Modalidade</dt><dd>{{ $c->modalidadeNome() }}</dd>
                        <dt>Amparo legal</dt><dd>{{ $c->amparo_legal_codigo ? $c->amparo_legal_codigo.' · ' : '' }}{{ $c->amparo_legal_nome ?? '—' }}</dd>
                        <dt>Publicação PNCP</dt><dd>{{ F::data($c->data_publicacao) }}</dd>
                        <dt>Situação</dt><dd>{{ $c->situacao ?? '—' }}</dd>
                        <dt>Valor estimado</dt><dd class="dg-num">{{ F::moeda($c->valor_estimado) }}</dd>
                        <dt>Valor homologado</dt><dd class="dg-num">{{ F::moeda($c->valor_homologado) }}</dd>
                        @if ($c->informacao_complementar)<dt>Informação complementar</dt><dd class="small">{{ $c->informacao_complementar }}</dd>@endif
                        <dt>Classificação</dt>
                        <dd class="small">
                            {{ Contratacao::ORIGENS[$c->categoria_origem] ?? $c->categoria_origem }}
                            @if ($c->categoria_confianca !== null) · confiança {{ F::numero((float) $c->categoria_confianca * 100) }}%@endif
                            @if ($c->categoria_motivo)<div class="dg-muted">{{ $c->categoria_motivo }}</div>@endif
                            @if ($c->revisor)<div class="dg-muted">revisada por {{ $c->revisor->nome }} em {{ F::dataHora($c->revisado_em) }}</div>@endif
                        </dd>
                    </dl>
                </div>
            </div>

            <div class="dg-card mb-3">
                <div class="dg-card__head"><h2>Itens e resultados</h2><small>{{ $c->itensEmOrdem->count() }} item(ns)</small></div>
                @if ($c->itensEmOrdem->isEmpty())
                    <div class="dg-card__body dg-muted">Nenhum item recebido.</div>
                @else
                    <div class="table-responsive">
                        <table class="table dg-table align-middle">
                            <thead><tr><th>#</th><th>Descrição</th><th class="text-end">Qtd.</th><th class="text-end">Estimado</th><th>Resultado (fornecedor · valor homologado)</th></tr></thead>
                            <tbody>
                            @foreach ($c->itensEmOrdem as $i)
                                <tr>
                                    <td>{{ $i->numero_item }}</td>
                                    <td class="small" style="min-width: 240px"><span class="dg-clamp">{{ $i->descricao }}</span><div class="dg-muted">{{ $i->situacao }}</div></td>
                                    <td class="text-end dg-num small">{{ $i->quantidade !== null ? F::numero((float) $i->quantidade, 2) : '—' }}</td>
                                    <td class="text-end dg-num small">{{ F::moeda($i->valor_total) }}</td>
                                    <td class="small" style="min-width: 240px">
                                        @forelse ($i->resultados as $r)
                                            <div class="{{ $r->cancelado ? 'text-decoration-line-through dg-muted' : '' }}">
                                                {{ $r->fornecedor ? ($r->fornecedor->razao_social ?: F::cnpj($r->fornecedor->cnpj)) : ($r->tipo_pessoa === 'PF' ? 'Pessoa física (não identificada)' : 'Não identificado') }}
                                                · <span class="dg-num">{{ F::moeda($r->valor_total) }}</span>
                                                @if ($r->cancelado)<span class="dg-badge dg-badge--neutral">cancelado</span>@endif
                                            </div>
                                        @empty
                                            <span class="dg-muted">{{ $i->tem_resultado ? 'resultado não recebido' : 'sem resultado publicado' }}</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="dg-card">
                <div class="dg-card__head"><h2>Contratos e empenhos ligados</h2><small>pelo nº de controle da compra</small></div>
                @if ($c->contratos->isEmpty())
                    <div class="dg-card__body dg-muted">Nenhum contrato/empenho ligado.</div>
                @else
                    <div class="table-responsive">
                        <table class="table dg-table align-middle mb-0">
                            <thead><tr><th>Tipo</th><th>Fornecedor</th><th>Assinatura</th><th class="text-end">Valor global</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($c->contratos as $k)
                                <tr>
                                    <td class="small">{{ $k->tipo_contrato ?? '—' }}</td>
                                    <td class="small">{{ $k->fornecedor ? ($k->fornecedor->razao_social ?: F::cnpj($k->fornecedor->cnpj)) : ($k->tipo_pessoa === 'PF' ? 'Pessoa física (não identificada)' : 'Não identificado') }}</td>
                                    <td class="small">{{ F::data($k->data_assinatura) }}</td>
                                    <td class="text-end dg-num">{{ F::moeda($k->valor_global ?? $k->valor_inicial) }}</td>
                                    <td class="text-end"><a href="{{ route('dg.contratos.show', $k) }}" class="btn btn-xs btn-outline-green">Detalhes</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-xl-5">
            <div class="dg-card mb-3 {{ $temUnyflex ? 'border-success' : '' }}">
                <div class="dg-card__head"><h2>Valor considerado</h2><small>base dos totais (§7.1)</small></div>
                <div class="dg-card__body">
                    @include('dados._partials.fornecedores-valores', ['c' => $c])
                    @if ($c->valores->isNotEmpty())
                        <hr>
                        <div class="d-flex justify-content-between"><strong>Total considerado</strong><strong class="dg-num">{{ F::moeda($c->valores->where('fonte_valor', '<>', 'estimado')->sum('valor')) }}</strong></div>
                        <div class="small dg-muted mt-1">Fonte: {{ $c->valores->pluck('fonte_valor')->unique()->map(fn ($f) => Valor::FONTES[$f] ?? $f)->implode(', ') }}</div>
                        @if ($c->valores->every(fn ($v) => $v->fonte_valor === 'estimado'))
                            <div class="dg-alert dg-alert--warning mt-3 mb-0"><i data-lucide="alert-triangle"></i><div>Só valor estimado: fica <strong>fora</strong> dos totais até haver homologação, resultado ou contrato.</div></div>
                        @endif
                    @endif
                </div>
            </div>

            <div class="dg-card">
                <div class="dg-card__head"><h2>Campos internos</h2><small>separação das vendas Unyflex</small></div>
                <div class="dg-card__body">
                    @if ($dgUsuario->podeEditar())
                        <form method="POST" action="{{ route('dg.contratacoes.interno', $c) }}">
                            @csrf @method('PUT')
                            <div class="mb-3">
                                <label class="form-label" for="vinculo_interno">Vínculo interno</label>
                                <input type="text" id="vinculo_interno" name="vinculo_interno" value="{{ old('vinculo_interno', $c->vinculo_interno) }}" class="form-control" maxlength="190" placeholder="turma, venda ou proposta">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="observacao_interna">Observação interna</label>
                                <textarea id="observacao_interna" name="observacao_interna" class="form-control" rows="3" maxlength="5000">{{ old('observacao_interna', $c->observacao_interna) }}</textarea>
                            </div>
                            <button type="submit" class="btn btn-green btn-sm"><i data-lucide="save"></i> Salvar</button>
                        </form>
                    @else
                        <dl class="dg-dl">
                            <dt>Vínculo</dt><dd>{{ $c->vinculo_interno ?? '—' }}</dd>
                            <dt>Observação</dt><dd>{{ $c->observacao_interna ?? '—' }}</dd>
                        </dl>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
