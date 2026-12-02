@extends('layouts.dados')
@section('title', 'Integrações')
@php use App\Services\DadosGerenciais\Formatador as F; @endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow">Administração</div>
            <h1>Integrações</h1>
            <p>Status do n8n, do PNCP e da Claude Platform. Nenhum segredo é exibido: só se está configurado.</p>
        </div>
    </div>

    @php
        $sim = fn (bool $v, string $ok = 'configurado', string $nao = 'não configurado') => '<span class="dg-badge dg-badge--'.($v ? 'success' : 'warning').'"><i data-lucide="'.($v ? 'check' : 'alert-triangle').'"></i> '.e($v ? $ok : $nao).'</span>';
    @endphp

    @if ($faltando)
        <div class="dg-alert dg-alert--warning"><i data-lucide="database"></i><div><strong>Tabelas que faltam:</strong> <code>{{ implode(', ', $faltando) }}</code>. Rode os SQL de <code>database/dados-gerenciais/</code> em ordem (001 → 002).</div></div>
    @endif

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="dg-card h-100">
                <div class="dg-card__head"><h2>n8n · coleta-municipio</h2></div>
                <div class="dg-card__body">
                    <dl class="dg-dl mb-3">
                        <dt>Webhook</dt><dd>{!! $sim($n8n['webhook']) !!} <div class="small dg-muted dg-mono">DADOS_N8N_WEBHOOK_COLETA</div></dd>
                        <dt>Segredo</dt><dd>{!! $sim($n8n['segredo']) !!} <div class="small dg-muted dg-mono">DADOS_N8N_SECRET (callbacks recusados sem ele)</div></dd>
                        <dt>Callbacks em</dt><dd class="dg-mono small text-break">{{ $n8n['callback'] }}/api/n8n/dados/…</dd>
                        <dt>Última execução</dt>
                        <dd>
                            @if ($ultima)
                                <a href="{{ route('dg.execucoes.show', $ultima) }}">#{{ $ultima->id }}</a> @include('dados._partials.status-execucao', ['status' => $ultima->status])
                                <div class="small dg-muted">{{ F::dataHora($ultima->iniciada_em) }}</div>
                            @else — @endif
                        </dd>
                    </dl>
                    <form method="POST" action="{{ route('dg.integracoes.testar', 'n8n') }}">
                        @csrf
                        <button class="btn btn-outline-green" @disabled(! $n8n['webhook'])><i data-lucide="zap"></i> Testar conexão</button>
                        <span class="small dg-muted ms-2">consulta o /healthz do servidor do n8n; não dispara coleta</span>
                    </form>
                    <p class="small dg-muted mt-3 mb-0">Workflow para importar: <code>docs/dados-gerenciais/n8n/coleta-municipio.json</code>.</p>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="dg-card mb-3">
                <div class="dg-card__head"><h2>PNCP</h2></div>
                <div class="dg-card__body">
                    <p class="small mb-3">API pública de consulta (<span class="dg-mono">pncp.gov.br/api/consulta</span>) e de itens/resultados (<span class="dg-mono">pncp.gov.br/api/pncp</span>). Quem chama o PNCP na coleta é o n8n; este teste sai do servidor do Laravel.</p>
                    <form method="POST" action="{{ route('dg.integracoes.testar', 'pncp') }}">
                        @csrf
                        <button class="btn btn-outline-green"><i data-lucide="radar"></i> Testar PNCP</button>
                    </form>
                </div>
            </div>

            <div class="dg-card">
                <div class="dg-card__head"><h2>Claude Platform</h2><span class="dg-badge dg-badge--neutral">Fase 2</span></div>
                <div class="dg-card__body">
                    <dl class="dg-dl mb-0">
                        <dt>Chave</dt><dd>{!! $sim($claude['configurado']) !!} <div class="small dg-muted dg-mono">DADOS_ANTHROPIC_API_KEY</div></dd>
                        <dt>Modelo</dt><dd class="dg-mono">{{ $claude['modelo'] }}</dd>
                    </dl>
                    <p class="small dg-muted mt-3 mb-0">A classificação por IA dos casos ambíguos entra na Fase 2.</p>
                </div>
            </div>
        </div>
    </div>
@endsection
