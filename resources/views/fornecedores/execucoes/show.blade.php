@extends('layouts.fornecedores')
@section('title', 'Execução #'.$ex->id)
@php
    use App\Services\Fornecedores\Formatador as F;
    $totais = $resumo['totais'] ?? [];
    $rotulos = [
        'lotes' => 'Lotes (páginas) recebidos', 'contratacoes' => 'Contratações', 'itens' => 'Itens',
        'participacoes' => 'Participações', 'empresas_novas' => 'Empresas novas',
        'descartados_pf' => 'Fornecedores PF/estrangeiros descartados', 'cnpj_invalidos' => 'CNPJs inválidos',
        'contratacoes_invalidas' => 'Contratações sem nº de controle',
    ];
@endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.execucoes.index') }}" class="text-decoration-none">Execuções</a> · #{{ $ex->id }}</div>
            <h1>{{ $ex->workflow ?: strtoupper($ex->tipo) }}</h1>
            <p>Iniciada em {{ F::dataHora($ex->iniciada_em) }}@if ($ex->finalizada_em) · finalizada em {{ F::dataHora($ex->finalizada_em) }}@endif</p>
        </div>
        <div class="fx-actions">
            @if ($busca)
                <a href="{{ route('forn.buscas.show', $busca) }}" class="btn btn-outline-gold"><i data-lucide="radar"></i> Abrir busca #{{ $busca->id }}</a>
                @if (! $busca->estaAberta() || $busca->estaTravada())
                    <form method="POST" action="{{ route('forn.buscas.reprocessar', $busca) }}">
                        @csrf
                        <button class="btn btn-gold" data-fx-confirm="Reprocessar a busca inteira? Nada será duplicado."><i data-lucide="rotate-ccw"></i> Reprocessar</button>
                    </form>
                @endif
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="fx-card mb-3">
                <div class="fx-card__head"><h2>Execução</h2>@include('fornecedores._partials.status', ['status' => $ex->status])</div>
                <div class="fx-card__body">
                    <dl class="fx-dl">
                        <dt>Tipo</dt><dd>{{ strtoupper($ex->tipo) }}</dd>
                        <dt>Workflow</dt><dd>{{ $ex->workflow ?: '—' }}</dd>
                        <dt>Referência</dt><dd>{{ $ex->referencia_tipo ? $ex->referencia_tipo.' #'.$ex->referencia_id : '—' }}</dd>
                        <dt>Duração</dt><dd>{{ F::duracao($ex->duracao_ms) }}</dd>
                        @if ($ex->modelo_ia)
                            <dt>Modelo</dt><dd class="fx-mono">{{ $ex->modelo_ia }}</dd>
                            <dt>Tokens</dt><dd>{{ F::numero($ex->tokens_entrada) }} entrada · {{ F::numero($ex->tokens_saida) }} saída</dd>
                            <dt>Custo</dt><dd>US$ {{ number_format((float) $ex->custo_estimado, 6, ',', '.') }}</dd>
                        @endif
                    </dl>
                </div>
            </div>

            @if ($totais)
                <div class="fx-card">
                    <div class="fx-card__head"><h2>Totais recebidos</h2></div>
                    <div class="fx-card__body">
                        <dl class="fx-dl">
                            @foreach ($rotulos as $k => $rotulo)
                                @if (isset($totais[$k]))
                                    <dt>{{ $rotulo }}</dt><dd class="fw-semibold">{{ F::numero($totais[$k]) }}</dd>
                                @endif
                            @endforeach
                        </dl>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-8">
            @if ($ex->erro)
                <div class="fx-card mb-3" style="border-color:#F2C3BC">
                    <div class="fx-card__head"><h2 class="text-danger">Erro</h2></div>
                    <div class="fx-card__body"><pre class="fx-code mb-0">{{ $ex->erro }}</pre></div>
                </div>
            @endif

            @if (! empty($resumo['paginas']))
                <div class="fx-card mb-3">
                    <div class="fx-card__head"><h2>Páginas recebidas</h2><small>modalidade:página</small></div>
                    <div class="table-responsive" style="max-height:420px">
                        <table class="table fx-table align-middle">
                            <thead><tr><th>Página</th><th class="text-end">Contrat.</th><th class="text-end">Itens</th><th class="text-end">Partic.</th><th class="text-end">Empresas novas</th><th class="text-end">PF desc.</th><th>Recebida</th></tr></thead>
                            <tbody>
                            @foreach ($resumo['paginas'] as $chave => $p)
                                <tr>
                                    <td class="fx-mono">{{ $chave }}</td>
                                    <td class="text-end">{{ F::numero($p['contratacoes'] ?? 0) }}</td>
                                    <td class="text-end">{{ F::numero($p['itens'] ?? 0) }}</td>
                                    <td class="text-end">{{ F::numero($p['participacoes'] ?? 0) }}</td>
                                    <td class="text-end">{{ F::numero($p['empresas_novas'] ?? 0) }}</td>
                                    <td class="text-end">{{ F::numero($p['descartados_pf'] ?? 0) }}</td>
                                    <td class="small fx-muted">{{ F::dataHora($p['recebido_em'] ?? null) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if (! empty($resumo['conclusao']))
                <div class="fx-card">
                    <div class="fx-card__head"><h2>Conclusão</h2></div>
                    <div class="fx-card__body"><pre class="fx-code mb-0">{{ json_encode($resumo['conclusao'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                </div>
            @endif

            @if (! $ex->erro && empty($resumo['paginas']) && empty($resumo['conclusao']))
                <div class="fx-card"><div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="inbox"></i></div><strong>Sem dados ainda</strong>Os contadores aparecem quando o n8n envia o primeiro lote.</div></div>
            @endif
        </div>
    </div>
@endsection
