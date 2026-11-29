@extends('layouts.fornecedores')
@section('title', 'Documento')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div style="max-width:900px">
            <div class="fx-eyebrow"><a href="{{ route('forn.atas.index') }}" class="text-decoration-none">Atas</a> · documento {{ $d->sequencial_documento }}</div>
            <h1 style="font-size:24px">{{ $d->tituloExibicao() }}</h1>
            <p>
                @include('fornecedores._partials.status-documento', ['status' => $d->status_extracao])
                @include('fornecedores._partials.status-revisao', ['status' => $d->revisao_status])
                @if ($c) · <a href="{{ route('forn.contratacoes.show', $c) }}">{{ \Illuminate\Support\Str::limit($c->objeto ?: $c->numero_controle_pncp, 120) }}</a>@endif
            </p>
        </div>
        <div class="fx-actions">
            @if ($d->caminho)
                <a href="{{ route('forn.atas.arquivo', $d) }}" target="_blank" rel="noopener" class="btn btn-outline-gold"><i data-lucide="file-text"></i> Abrir PDF</a>
            @endif
            <a href="{{ $d->url_origem }}" target="_blank" rel="noopener noreferrer" class="btn btn-ghost"><i data-lucide="external-link"></i> Original no PNCP</a>
        </div>
    </div>

    @if ($revisavel)
        <div class="fx-card mb-3">
            <div class="fx-card__head">
                <h2>{{ $d->revisao_status === 'pendente' ? 'Revisão pendente' : 'Conferência' }}</h2>
                @if ($d->revisao_motivo)<small>{{ $d->revisao_motivo }}</small>@endif
            </div>
            <div class="fx-card__body d-flex flex-wrap gap-2 align-items-end">
                <form method="POST" action="{{ route('forn.atas.aprovar', $d) }}">
                    @csrf
                    <button class="btn btn-gold"><i data-lucide="check"></i> Aprovar extração</button>
                </form>
                <form method="POST" action="{{ route('forn.atas.rejeitar', $d) }}" class="d-flex flex-wrap gap-2 align-items-end">
                    @csrf
                    <div>
                        <label class="form-label small" for="observacao">Motivo da rejeição (opcional)</label>
                        <input id="observacao" name="observacao" maxlength="300" class="form-control form-control-sm" style="min-width:260px" placeholder="ex.: CNPJs trocados entre itens">
                    </div>
                    <button class="btn btn-outline-danger" data-fx-confirm="Rejeitar desfaz as participações criadas ou alteradas por este documento. Continuar?"><i data-lucide="undo-2"></i> Rejeitar e desfazer</button>
                </form>
                <p class="small fx-muted w-100 mb-0">Aprovar marca as linhas como revisadas (nenhuma coleta as sobrescreve). Rejeitar desfaz o que este documento gravou, exceto linhas que alguém já mudou depois.</p>
            </div>
        </div>
    @elseif ($d->revisado_em)
        <div class="fx-alert fx-alert--{{ $d->revisao_status === 'aprovado' ? 'success' : 'warning' }}">
            <i data-lucide="{{ $d->revisao_status === 'aprovado' ? 'badge-check' : 'undo-2' }}"></i>
            <div>{{ $d->revisaoLabel() }} por {{ $d->revisor?->nome ?? '—' }} em {{ F::dataHora($d->revisado_em) }}.@if ($d->revisao_motivo) {{ $d->revisao_motivo }}@endif</div>
        </div>
    @endif

    @if ($d->erro)
        <div class="fx-alert fx-alert--{{ $d->status_extracao === 'erro' ? 'danger' : 'warning' }}"><i data-lucide="alert-triangle"></i><div>{{ $d->erro }}@if ($d->status_extracao === 'erro') <span class="fx-muted">(tentativa {{ $d->tentativas }})</span>@endif</div></div>
    @endif
    @if ($original)
        <div class="fx-alert fx-alert--warning"><i data-lucide="copy"></i><div>Mesmo arquivo (SHA-256) do <a href="{{ route('forn.atas.show', $original) }}">documento #{{ $original->id }}</a>: não foi lido de novo.</div></div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="fx-card h-100">
                <div class="fx-card__head"><h2>Arquivo</h2></div>
                <div class="fx-card__body">
                    <dl class="fx-dl">
                        <dt>Tipo no PNCP</dt><dd>{{ $d->tipo ?: '—' }}</dd>
                        <dt>Identificado</dt><dd>{{ $d->tipo_identificado ? str_replace('_', ' ', $d->tipo_identificado) : '—' }}</dd>
                        <dt>Tamanho</dt><dd>{{ $d->tamanho_bytes ? F::numero($d->tamanho_bytes / 1024).' KB' : '—' }}</dd>
                        <dt>Texto</dt><dd>{{ $d->tem_texto === null ? '—' : ($d->tem_texto ? 'PDF com texto' : 'Escaneado (lido como imagem)') }}</dd>
                        <dt>SHA-256</dt><dd class="fx-mono small text-break">{{ $d->hash_sha256 ?: '—' }}</dd>
                        <dt>Extraído</dt><dd>{{ F::dataHora($d->extraido_em) }}</dd>
                        @if ($d->execucaoIa)
                            <dt>Chamada IA</dt>
                            <dd><a href="{{ route('forn.execucoes.show', $d->execucaoIa) }}">#{{ $d->execucaoIa->id }}</a>
                                <div class="small fx-muted">{{ $d->execucaoIa->modelo_ia }} · {{ F::numero($d->execucaoIa->tokens_entrada) }} + {{ F::numero($d->execucaoIa->tokens_saida) }} tokens
                                    @if ($d->execucaoIa->custo_estimado !== null) · US$ {{ number_format((float) $d->execucaoIa->custo_estimado, 4, ',', '.') }}@endif</div></dd>
                        @endif
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="fx-card h-100">
                <div class="fx-card__head"><h2>Leitura da IA</h2>
                    @if ($d->totais)<small>{{ (int) ($d->totais['validos'] ?? 0) }} empresa(s) válida(s) · {{ (int) ($d->totais['criadas'] ?? 0) }} criada(s) · {{ (int) ($d->totais['atualizadas'] ?? 0) }} atualizada(s)</small>@endif
                </div>
                <div class="fx-card__body">
                    @if ($extraido)
                        <p class="mb-2">{{ $extraido['resumo'] ?? '—' }}</p>
                        @if (! empty($extraido['observacoes']))<p class="small fx-muted mb-2"><strong>Observações:</strong> {{ $extraido['observacoes'] }}</p>@endif
                        @php $t = (array) $d->totais; @endphp
                        @if ($t)
                            <p class="small fx-muted mb-0">
                                Descartados: {{ (int) ($t['pf_descartados'] ?? 0) }} pessoa(s) física(s) (não gravadas) ·
                                {{ (int) ($t['cnpj_invalidos'] ?? 0) }} CNPJ inválido(s) · {{ (int) ($t['sem_cnpj'] ?? 0) }} sem CNPJ ·
                                {{ (int) ($t['ja_conhecidos'] ?? 0) }} já conhecido(s) pela API · {{ (int) ($t['protegidas'] ?? 0) }} revisado(s) antes
                            </p>
                        @endif
                    @else
                        <p class="fx-muted mb-0">Sem extração.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if (! empty($extraido['participantes']))
        <div class="fx-card mb-3">
            <div class="fx-card__head"><h2>O que a IA leu</h2><small>linhas como vieram do documento</small></div>
            <div class="table-responsive">
                <table class="table fx-table align-middle">
                    <thead><tr><th>Empresa</th><th>Item</th><th>Situação</th><th>Motivo</th><th class="text-end">Proposta</th><th class="text-end">Confiança</th></tr></thead>
                    <tbody>
                    @foreach ($extraido['participantes'] as $p)
                        <tr @if (! empty($p['descartada'])) class="opacity-50" @endif>
                            <td style="min-width:220px">
                                <span class="fw-semibold">{{ $p['razao_social'] ?? '—' }}</span>
                                <div class="small fx-mono fx-muted">{{ ! empty($p['cnpj']) ? F::cnpj($p['cnpj']) : 'sem CNPJ' }}@if (! empty($p['descartada'])) · descartada: {{ $p['descartada'] }}@endif</div>
                                @if (! empty($p['trecho']))<div class="small fx-muted fst-italic fx-clamp">“{{ $p['trecho'] }}”</div>@endif
                            </td>
                            <td class="fx-mono">{{ $p['numero_item'] ?? '—' }}</td>
                            <td>@include('fornecedores._partials.status', ['status' => $p['situacao'] ?? 'participante'])</td>
                            <td class="small" style="min-width:220px">{{ $p['motivo'] ?? '—' }}</td>
                            <td class="text-end small text-nowrap">{{ isset($p['valor_proposta']) ? F::moeda($p['valor_proposta']) : '—' }}</td>
                            <td class="text-end small">{{ isset($p['confianca']) ? round($p['confianca'] * 100).'%' : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="fx-card">
        <div class="fx-card__head"><h2>Participações gravadas por este documento</h2><small>{{ F::numero($d->participacoes->count()) }} linha(s) com origem nesta ata</small></div>
        @if ($d->participacoes->isEmpty())
            <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="database"></i></div><strong>Nenhuma linha</strong>Nada gravado (ou a extração foi rejeitada).</div>
        @else
            <div class="table-responsive">
                <table class="table fx-table align-middle">
                    <thead><tr><th>Empresa</th><th>Item</th><th>Situação</th><th>Motivo</th><th>Revisada</th></tr></thead>
                    <tbody>
                    @foreach ($d->participacoes->sortBy('numero_item') as $p)
                        <tr>
                            <td><a class="fw-semibold text-decoration-none" href="{{ route('forn.empresas.show', $p->empresa_id) }}">{{ $p->empresa?->nomeExibicao() }}</a>
                                <div class="small fx-mono fx-muted">{{ F::cnpj($p->empresa?->cnpj) }}</div></td>
                            <td class="fx-mono">{{ $p->numero_item ?: 'geral' }}</td>
                            <td>@include('fornecedores._partials.status', ['status' => $p->situacao])</td>
                            <td class="small" style="min-width:220px">{{ $p->motivo ?: '—' }}</td>
                            <td class="small">{{ $p->revisado_por ? 'sim' : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
