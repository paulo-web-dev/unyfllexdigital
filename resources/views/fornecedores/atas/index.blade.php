@extends('layouts.fornecedores')
@section('title', 'Atas')
@php use App\Services\Fornecedores\Formatador as F; use App\Models\Fornecedores\Documento; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Coleta · Atas com IA</div>
            <h1>Atas e documentos</h1>
            <p>Anexos do PNCP lidos pela IA: quem foi inabilitado, desclassificado ou ficou para trás. Parte das extrações vai para revisão por amostra.</p>
        </div>
        @if ($instalado)
            <div class="fx-actions">
                <a href="{{ route('forn.contratacoes.index') }}" class="btn btn-outline-gold"><i data-lucide="landmark"></i> Escolher contratações</a>
            </div>
        @endif
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '005_fase3.sql'])
    @else
        @unless ($iaConfigurada)
            <div class="fx-alert fx-alert--warning"><i data-lucide="bot"></i><div><strong>IA não configurada.</strong> Sem <code>FORNECEDORES_ANTHROPIC_API_KEY</code> os documentos ficam com erro. Veja <a href="{{ route('forn.integracoes.index') }}">Integrações</a>.</div></div>
        @endunless

        @php $usd4 = fn ($v) => $v === null ? '—' : 'US$ '.number_format((float) $v, 4, ',', '.'); @endphp
        <div class="fx-alert fx-alert--{{ $uso['atingido'] ? 'warning' : 'info' }}">
            <i data-lucide="gauge"></i>
            <div>
                <strong>Hoje:</strong> {{ F::numero($uso['documentos']) }} de {{ F::numero($uso['max_documentos']) }} leitura(s)
                · {{ $uso['custo_brl'] !== null ? F::moeda($uso['custo_brl']).' de '.F::moeda($uso['max_brl']) : 'US$ '.number_format($uso['custo_usd'], 2, ',', '.').' (sem cotação: teto em R$ não calculado)' }}
                @if ($uso['atingido']) — <strong>{{ $uso['atingido'] }} atingido</strong>: as leituras continuam amanhã.@endif
                <br>
                Custo médio por leitura: {{ $usd4($retorno['custo_medio_usd']) }} no mês @if ($fase3b) · {{ $usd4($retorno['custo_medio_geral_usd']) }} desde o início @endif
                · Modo automático:
                @if ($automatico) <strong>ativo</strong>
                @elseif ($automaticoLigado) <strong>bloqueado</strong> até preencher a cotação do dólar em <a href="{{ route('forn.configuracoes.index') }}">Configurações</a>
                @else desligado @endif
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3">
                <div class="fx-card fx-kpi">
                    <div class="fx-kpi__icon"><i data-lucide="list-checks"></i></div>
                    <div class="fx-kpi__label">Contratações na fila</div>
                    <div class="fx-kpi__value">{{ F::numero($naFila) }}</div>
                    <div class="fx-kpi__hint">{{ $webhook ? 'n8n chamado ao pedir' : 'entram na rodada agendada' }}</div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <a href="{{ route('forn.atas.index', ['revisao' => 'pendente']) }}" class="fx-card fx-kpi d-block text-decoration-none">
                    <div class="fx-kpi__icon"><i data-lucide="eye"></i></div>
                    <div class="fx-kpi__label">Aguardando revisão</div>
                    <div class="fx-kpi__value">{{ F::numero($porRevisao['pendente'] ?? 0) }}</div>
                    <div class="fx-kpi__hint">amostra e casos duvidosos</div>
                </a>
            </div>
            <div class="col-6 col-xl-3">
                <a href="{{ route('forn.atas.index', ['revisao' => '', 'status' => 'extraido']) }}" class="fx-card fx-kpi d-block text-decoration-none">
                    <div class="fx-kpi__icon"><i data-lucide="file-check-2"></i></div>
                    <div class="fx-kpi__label">Documentos extraídos</div>
                    <div class="fx-kpi__value">{{ F::numero($porStatus['extraido'] ?? 0) }}</div>
                    <div class="fx-kpi__hint">{{ F::numero($porStatus['sem_participantes'] ?? 0) }} sem participantes</div>
                </a>
            </div>
            <div class="col-6 col-xl-3">
                <a href="{{ route('forn.atas.index', ['revisao' => '', 'status' => 'erro']) }}" class="fx-card fx-kpi d-block text-decoration-none">
                    <div class="fx-kpi__icon"><i data-lucide="file-warning"></i></div>
                    <div class="fx-kpi__label">Com erro</div>
                    <div class="fx-kpi__value">{{ F::numero($porStatus['erro'] ?? 0) }}</div>
                    <div class="fx-kpi__hint">{{ F::numero(($porStatus['ignorado'] ?? 0) + ($porStatus['duplicado'] ?? 0)) }} ignorados/duplicados</div>
                </a>
            </div>
        </div>

        <div class="fx-card">
            <form method="GET" class="fx-filters">
                <div>
                    <label class="form-label" for="revisao">Revisão</label>
                    <select id="revisao" name="revisao" class="form-select" data-fx-autosubmit>
                        <option value="">Todas</option>
                        @foreach (Documento::REVISAO_ROTULOS as $k => $v)
                            <option value="{{ $k }}" @selected($revisao === $k)>{{ $v }} ({{ F::numero($porRevisao[$k] ?? 0) }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="status">Extração</label>
                    <select id="status" name="status" class="form-select" data-fx-autosubmit>
                        <option value="">Todas</option>
                        @foreach (Documento::STATUS_ROTULOS as $k => $v)
                            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }} ({{ F::numero($porStatus[$k] ?? 0) }})</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button class="btn btn-gold">Filtrar</button></noscript>
            </form>

            @if ($documentos->isEmpty())
                <div class="fx-empty">
                    <div class="fx-empty__icon"><i data-lucide="file-search"></i></div>
                    <strong>Nenhum documento aqui</strong>
                    Em Contratações, use "Processar atas" numa contratação ou nas filtradas.
                </div>
            @else
                <div class="table-responsive">
                    <table class="table fx-table align-middle">
                        <thead><tr><th>Documento</th><th>Contratação</th><th>Extração</th><th class="text-end">Linhas</th><th>Revisão</th><th>Quando</th></tr></thead>
                        <tbody>
                        @foreach ($documentos as $d)
                            @php $t = (array) $d->totais; @endphp
                            <tr>
                                <td style="min-width:220px">
                                    <a class="fx-row-link" href="{{ route('forn.atas.show', $d) }}"><span class="fx-clamp">{{ $d->tituloExibicao() }}</span></a>
                                    <div class="small fx-muted">{{ $d->tipo ?: 'Anexo' }} · nº {{ $d->sequencial_documento }}</div>
                                </td>
                                <td class="small" style="min-width:220px">
                                    @if ($d->contratacao)
                                        <a href="{{ route('forn.contratacoes.show', $d->contratacao) }}" class="text-decoration-none"><span class="fx-clamp">{{ $d->contratacao->objeto ?: $d->contratacao->numero_controle_pncp }}</span></a>
                                        <div class="fx-muted">{{ $d->contratacao->orgao_nome }}</div>
                                    @endif
                                </td>
                                <td>@include('fornecedores._partials.status-documento', ['status' => $d->status_extracao])</td>
                                <td class="text-end small text-nowrap">
                                    @if ($t)
                                        <span title="criadas / atualizadas">{{ (int) ($t['criadas'] ?? 0) }} / {{ (int) ($t['atualizadas'] ?? 0) }}</span>
                                    @else — @endif
                                </td>
                                <td>
                                    @include('fornecedores._partials.status-revisao', ['status' => $d->revisao_status])
                                    @if ($d->revisao_status === 'pendente' && $d->revisao_motivo)<div class="small fx-muted fx-clamp" style="max-width:240px">{{ $d->revisao_motivo }}</div>@endif
                                </td>
                                <td class="small text-nowrap">{{ F::dataHora($d->extraido_em ?? $d->updated_at) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @include('fornecedores._partials.paginacao', ['paginator' => $documentos])
        </div>
    @endunless
@endsection
