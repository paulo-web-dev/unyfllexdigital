@extends('layouts.dados')
@section('title', 'Coleta #'.$coleta->id)
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Models\DadosGerenciais\Coleta;
    $p = $coleta->progresso();
    $descartes = array_diff_key((array) $coleta->contadores, ['anos_afetados' => 1]);
    $rotulosDescarte = [
        'fora_da_esfera' => 'Órgão fora da esfera municipal', 'outro_municipio' => 'Unidade de outro município', 'sem_numero' => 'Sem número de controle',
        'pessoa_fisica' => 'Fornecedor pessoa física (sem nome/CPF gravados)', 'estrangeiro' => 'Fornecedor estrangeiro', 'cnpj_invalido' => 'CNPJ de fornecedor inválido',
        'outra_uf' => 'Unidade de outra UF', 'municipio_desconhecido' => 'Município fora do cadastro (dg_municipios)',
    ];
    $lote = $lote ?? null;
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow"><a href="{{ route('dg.coletas.index') }}">Coletas</a> · #{{ $coleta->id }}</div>
            @if ($coleta->mercado())
                <h1>Mercado {{ $coleta->uf }} <span class="dg-muted" style="font-size:.6em">{{ Coleta::MESES[(int) $coleta->mes] ?? $coleta->mes }}/{{ $coleta->ano }} · dispensa e inexigibilidade</span></h1>
            @else
                <h1>{{ $coleta->municipio->nome ?? $coleta->codigo_ibge }} <span class="dg-muted" style="font-size:.6em">{{ $coleta->municipio->uf ?? '' }} · {{ $coleta->ano }}</span></h1>
            @endif
            <p>@include('dados._partials.status-coleta', ['c' => $coleta]) · modo {{ Coleta::MODOS_TODOS[$coleta->modo] ?? $coleta->modo }} · criada por {{ $coleta->usuario->nome ?? '—' }} em {{ F::dataHora($coleta->created_at) }}
                @if ($lote) · <a href="{{ route('dg.coletas.lotes.show', $lote) }}">lote #{{ $lote->id }}</a>@endif
                @if (($coleta->tentativas ?? 0) > 0) · {{ $coleta->tentativas }} reenvio(s) automático(s)@endif
                @if ($coleta->status === 'erro' && $coleta->proxima_tentativa_em) · próximo reenvio em {{ F::dataHora($coleta->proxima_tentativa_em) }}@endif
            </p>
        </div>
        <div class="dg-actions">
            @unless ($coleta->mercado())
                <a href="{{ route('dg.municipios.show', ['municipio' => $coleta->codigo_ibge, 'ano' => $coleta->ano]) }}" class="btn btn-outline-green"><i data-lucide="map-pinned"></i> Ficha do município</a>
            @endunless
            @if ($coleta->podeRetomar())
                <form method="POST" action="{{ route('dg.coletas.retomar', $coleta) }}" data-dg-once>@csrf<button class="btn btn-green" type="submit"><i data-lucide="play"></i> Retomar</button></form>
            @endif
            @if (! $coleta->ativa() || $coleta->travada())
                <form method="POST" action="{{ route('dg.coletas.reprocessar', $coleta) }}" data-dg-once>@csrf<button class="btn btn-ink" type="submit" data-dg-confirm="Recomeçar a coleta do zero? Nada é apagado: classificações manuais e campos internos ficam."><i data-lucide="rotate-ccw"></i> Reprocessar</button></form>
            @endif
            @if ($coleta->ativa())
                <form method="POST" action="{{ route('dg.coletas.cancelar', $coleta) }}">@csrf<button class="btn btn-outline-danger" type="submit" data-dg-confirm="Cancelar esta coleta? O n8n para no próximo lote."><i data-lucide="square"></i> Cancelar</button></form>
            @endif
        </div>
    </div>

    @if ($coleta->travada())
        <div class="dg-alert dg-alert--warning"><i data-lucide="alert-triangle"></i><div><strong>Coleta travada:</strong> sem sinal do n8n há mais de {{ config('dados_gerenciais.coleta_travada_minutos') }} min. Confira a execução no n8n e use "Retomar" (continua de: {{ $coleta->descricaoCursor() }}).</div></div>
    @endif
    @if (in_array($coleta->status, [Coleta::ERRO, Coleta::FALHOU, Coleta::CANCELADA], true) && $coleta->erro_mensagem)
        <div class="dg-alert dg-alert--danger"><i data-lucide="x-octagon"></i><div><strong>Erro:</strong> {{ $coleta->erro_mensagem }}</div></div>
    @endif

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="dg-card mb-3">
                <div class="dg-card__head"><h2>Progresso</h2><small>{{ $p }}%</small></div>
                <div class="dg-card__body">
                    <div class="dg-progress mb-3 {{ $coleta->status === 'concluida' ? 'dg-progress--done' : (in_array($coleta->status, ['erro', 'falhou'], true) ? 'dg-progress--error' : '') }}" style="height: 12px"><span style="width: {{ $p }}%"></span></div>
                    <dl class="dg-dl">
                        <dt>Etapa</dt><dd>{{ $coleta->status === Coleta::NA_FILA ? 'Na fila (aguardando vaga)' : $coleta->descricaoCursor() }}</dd>
                        <dt>Início</dt><dd>{{ F::dataHora($coleta->iniciada_em) }}</dd>
                        <dt>Último lote</dt><dd>{{ F::quando($coleta->lote_recebido_em) }}</dd>
                        <dt>Conclusão</dt><dd>{{ F::dataHora($coleta->concluida_em) }}</dd>
                        <dt>Lotes recebidos</dt><dd>{{ F::numero($coleta->total_lotes) }}</dd>
                        <dt>Contratações</dt><dd>{{ F::numero($coleta->total_contratacoes) }}</dd>
                        @unless ($coleta->mercado())<dt>Contratos / empenhos</dt><dd>{{ F::numero($coleta->total_contratos) }}</dd>@endunless
                        @if ($coleta->mercado() && isset($coleta->cursor['municipios']))<dt>Municípios recalculados</dt><dd>{{ F::numero(min(count($coleta->cursor['municipios']), (int) ($coleta->cursor['feitos'] ?? 0))) }} de {{ F::numero(count($coleta->cursor['municipios'])) }}</dd>@endif
                        @if (($coleta->pncp_429 ?? 0) > 0)<dt>Respostas 429 do PNCP</dt><dd>{{ F::numero($coleta->pncp_429) }}</dd>@endif
                        <dt>Órgãos</dt><dd>{{ F::numero($coleta->total_orgaos) }} @if ($coleta->total_orgaos && $coleta->status !== 'concluida')<span class="small dg-muted">· etapa de contratos estimada em {{ F::estimativa($estimativa) }}</span>@endif</dd>
                        @if (! empty($coleta->contadores['anos_afetados']))
                            <dt>Outros anos tocados</dt><dd>{{ implode(', ', $coleta->contadores['anos_afetados']) }} <span class="small dg-muted">(resumo recalculado se o ano já tiver sido coletado)</span></dd>
                        @endif
                        @if ($coleta->grupo)
                            <dt>Fila</dt><dd>posição {{ $coleta->posicao_fila }} · @foreach ($fila as $st => $n){{ Coleta::STATUS[$st] ?? $st }}: {{ $n }}@if (! $loop->last), @endif @endforeach · <a href="{{ route('dg.coletas.index', ['grupo' => $coleta->grupo]) }}">ver fila</a></dd>
                        @endif
                    </dl>
                </div>
            </div>

            @if ($descartes)
                <div class="dg-card">
                    <div class="dg-card__head"><h2>Registros descartados ou anonimizados</h2></div>
                    <div class="table-responsive">
                        <table class="table dg-table mb-0">
                            <tbody>
                            @foreach ($descartes as $k => $n)
                                <tr><td>{{ $rotulosDescarte[$k] ?? $k }}</td><td class="text-end dg-num">{{ F::numero($n) }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-xl-5">
            <div class="dg-card mb-3">
                <div class="dg-card__head"><h2>Execuções</h2><small>cada disparo/retomada gera uma</small></div>
                @if ($execucoes->isEmpty())
                    <div class="dg-card__body dg-muted">Nenhuma execução.</div>
                @else
                    <div class="table-responsive">
                        <table class="table dg-table align-middle mb-0">
                            <thead><tr><th>#</th><th>Status</th><th>Início</th><th>Duração</th></tr></thead>
                            <tbody>
                            @foreach ($execucoes as $e)
                                <tr>
                                    <td><a href="{{ route('dg.execucoes.show', $e) }}" class="dg-row-link">#{{ $e->id }}</a>@if ($e->id === $coleta->execucao_id) <span class="dg-badge dg-badge--outline">atual</span>@endif</td>
                                    <td>@include('dados._partials.status-execucao', ['status' => $e->status])</td>
                                    <td class="small">{{ F::dataHora($e->iniciada_em) }}</td>
                                    <td class="small">{{ F::duracao($e->duracao_ms) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="dg-card">
                <div class="dg-card__head"><h2>Cursor</h2><small>de onde o n8n retoma</small></div>
                <div class="dg-card__body"><pre class="dg-code mb-0">{{ json_encode($coleta->cursor, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '—' }}</pre></div>
            </div>
        </div>
    </div>
@endsection
