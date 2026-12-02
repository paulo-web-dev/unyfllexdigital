@extends('layouts.dados')
@section('title', 'Execuções')
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Models\DadosGerenciais\Execucao;
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow">Coleta</div>
            <h1>Execuções</h1>
            <p>Log das automações: disparos do n8n, importações e (Fase 2) chamadas de IA.</p>
        </div>
    </div>

    @unless ($instalado)
        @include('dados._partials.nao-instalado', ['arquivo' => '001_fase0.sql'])
    @else
        <div class="dg-card">
            <form method="GET" class="dg-filters">
                <div>
                    <label class="form-label" for="tipo">Tipo</label>
                    <select id="tipo" name="tipo" class="form-select" data-dg-autosubmit>
                        <option value="">Todos</option>
                        @foreach (Execucao::TIPOS_ROTULOS as $k => $v)<option value="{{ $k }}" @selected($tipo === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-dg-autosubmit>
                        <option value="">Todos</option>
                        <option value="rodando" @selected($status === 'rodando')>Rodando</option>
                        <option value="sucesso" @selected($status === 'sucesso')>Sucesso</option>
                        <option value="erro" @selected($status === 'erro')>Erro</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="workflow">Workflow</label>
                    <select id="workflow" name="workflow" class="form-select" data-dg-autosubmit>
                        <option value="">Todos</option>
                        @foreach ($workflows as $w)<option value="{{ $w }}" @selected(request('workflow') === $w)>{{ $w }}</option>@endforeach
                    </select>
                </div>
            </form>

            @if ($execucoes->isEmpty())
                <div class="dg-empty"><div class="dg-empty__icon"><i data-lucide="activity"></i></div><strong>Nenhuma execução</strong></div>
            @else
                <div class="table-responsive">
                    <table class="table dg-table align-middle">
                        <thead><tr><th>#</th><th>Tipo</th><th>Workflow</th><th>Referência</th><th>Status</th><th>Início</th><th>Duração</th><th class="text-end">Tokens</th><th class="text-end">Custo</th><th>Erro</th></tr></thead>
                        <tbody>
                        @foreach ($execucoes as $e)
                            <tr>
                                <td><a href="{{ route('dg.execucoes.show', $e) }}" class="dg-row-link">#{{ $e->id }}</a></td>
                                <td>{{ Execucao::TIPOS_ROTULOS[$e->tipo] ?? $e->tipo }}</td>
                                <td class="small dg-mono">{{ $e->workflow ?? '—' }}</td>
                                <td class="small">@if ($u = $e->referenciaUrl())<a href="{{ $u }}">{{ $e->referencia_tipo }} #{{ $e->referencia_id }}</a>@else{{ $e->referencia_tipo ? $e->referencia_tipo.' #'.$e->referencia_id : '—' }}@endif</td>
                                <td>@include('dados._partials.status-execucao', ['status' => $e->status])</td>
                                <td class="small text-nowrap">{{ F::dataHora($e->iniciada_em) }}</td>
                                <td class="small">{{ F::duracao($e->duracao_ms) }}</td>
                                <td class="text-end small dg-num">{{ $e->tokens_entrada || $e->tokens_saida ? F::numero($e->tokens_entrada + $e->tokens_saida) : '—' }}</td>
                                <td class="text-end small dg-num">{{ $e->custo_estimado !== null ? 'US$ '.number_format((float) $e->custo_estimado, 4, ',', '.') : '—' }}</td>
                                <td class="small" style="max-width: 280px"><span class="dg-clamp">{{ $e->erro }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @include('dados._partials.paginacao', ['paginator' => $execucoes])
        </div>
    @endunless
@endsection
