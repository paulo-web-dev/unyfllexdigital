@extends('layouts.fornecedores')
@section('title', 'Integrações')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Operação</div>
            <h1>Integrações</h1>
            <p>Status do n8n, da Claude Platform e do PNCP. Nenhum segredo é exibido: só se está configurado.</p>
        </div>
    </div>

    @php
        $sim = fn (bool $v, string $okTxt = 'configurado', string $naoTxt = 'não configurado') => '<span class="fx-badge fx-badge--'.($v ? 'success' : 'warning').'">'.e($v ? $okTxt : $naoTxt).'</span>';
        $nomes = ['busca-pncp' => ['Busca no PNCP', 'FORNECEDORES_N8N_WEBHOOK_BUSCA'], 'enriquecimento-cnpj' => ['Enriquecimento de CNPJ', 'FORNECEDORES_N8N_WEBHOOK_ENRIQUECIMENTO'], 'atas-pncp' => ['Atas com IA', 'FORNECEDORES_N8N_WEBHOOK_ATAS']];
    @endphp

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="fx-card h-100">
                <div class="fx-card__head"><h2>n8n</h2></div>
                <div class="fx-card__body">
                    <dl class="fx-dl mb-3">
                        <dt>Segredo</dt><dd>{!! $sim($n8n['segredo']) !!} <span class="small fx-muted">FORNECEDORES_N8N_SECRET (callbacks recusados sem ele)</span></dd>
                        <dt>Callbacks em</dt><dd class="fx-mono small text-break">{{ $n8n['callback'] }}/api/n8n/fornecedores/…</dd>
                    </dl>
                    <div class="table-responsive">
                        <table class="table fx-table align-middle mb-0">
                            <thead><tr><th>Workflow</th><th>Webhook</th><th>Última execução</th></tr></thead>
                            <tbody>
                            @foreach ($nomes as $wf => [$nome, $env])
                                @php $ex = $ultimas[$wf] ?? null; @endphp
                                <tr>
                                    <td><strong>{{ $nome }}</strong><div class="small fx-muted fx-mono">{{ $wf }}.json</div></td>
                                    <td>{!! $sim($n8n['webhooks'][$wf]) !!}<div class="small fx-muted fx-mono">{{ $env }}</div></td>
                                    <td class="small">
                                        @if ($ex)
                                            <a href="{{ route('forn.execucoes.show', $ex) }}">#{{ $ex->id }}</a> @include('fornecedores._partials.status', ['status' => $ex->status])
                                            <div class="fx-muted">{{ F::dataHora($ex->iniciada_em) }}</div>
                                        @else — @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="small fx-muted mt-3 mb-0">Sem webhook, os botões só colocam na fila: o trabalho acontece na próxima rodada agendada do workflow. Os JSON ficam em <code>docs/fornecedores/n8n/</code>.</p>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="fx-card mb-3">
                <div class="fx-card__head"><h2>Claude Platform</h2></div>
                <div class="fx-card__body">
                    <dl class="fx-dl mb-3">
                        <dt>Chave</dt><dd>{!! $sim($claude['configurado']) !!} <span class="small fx-muted">FORNECEDORES_ANTHROPIC_API_KEY</span></dd>
                        <dt>Modelo</dt><dd class="fx-mono">{{ $claude['modelo'] }}</dd>
                        <dt>Esforço</dt><dd>{{ $claude['effort'] }}</dd>
                        <dt>Reserva em recusa</dt><dd>{{ $claude['fallbacks'] ? 'ligada (fallback automático da API)' : 'desligada' }}</dd>
                        <dt>Preço usado</dt><dd>US$ {{ number_format($claude['preco'][0], 2, ',', '.') }} entrada · US$ {{ number_format($claude['preco'][1], 2, ',', '.') }} saída <span class="small fx-muted">por milhão de tokens</span></dd>
                        <dt>Última chamada</dt>
                        <dd>
                            @if ($claude['ultima'])
                                <a href="{{ route('forn.execucoes.show', $claude['ultima']) }}">#{{ $claude['ultima']->id }}</a> @include('fornecedores._partials.status', ['status' => $claude['ultima']->status])
                                <span class="small fx-muted">{{ F::dataHora($claude['ultima']->iniciada_em) }}</span>
                            @else — @endif
                        </dd>
                    </dl>
                    <form method="POST" action="{{ route('forn.integracoes.testar', 'claude') }}">
                        @csrf
                        <button class="btn btn-outline-gold" @disabled(! $claude['configurado'])><i data-lucide="zap"></i> Testar conexão</button>
                        <span class="small fx-muted ms-2">chamada mínima, registrada em Execuções</span>
                    </form>
                </div>
            </div>

            <div class="fx-card">
                <div class="fx-card__head"><h2>PNCP</h2></div>
                <div class="fx-card__body">
                    <p class="small mb-3">API pública de consulta (<span class="fx-mono">pncp.gov.br/api/consulta</span>) e de anexos (<span class="fx-mono">pncp.gov.br/api/pncp</span>). Os documentos das atas só são baixados de <span class="fx-mono">pncp.gov.br</span>.</p>
                    <form method="POST" action="{{ route('forn.integracoes.testar', 'pncp') }}">
                        @csrf
                        <button class="btn btn-outline-gold"><i data-lucide="radar"></i> Testar PNCP</button>
                    </form>
                    @unless ($fase3)
                        <p class="small fx-muted mt-3 mb-0">Atas com IA: rode <code>database/fornecedores/005_fase3.sql</code> para ativar.</p>
                    @endunless
                </div>
            </div>
        </div>
    </div>
@endsection
