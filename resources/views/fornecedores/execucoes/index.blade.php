@extends('layouts.fornecedores')
@section('title', 'Execuções')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Operação</div>
            <h1>Execuções</h1>
            <p>Log de cada execução do n8n e, a partir da Fase 3, de cada chamada à IA: status, duração, tokens, custo e erro.</p>
        </div>
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @else
        <div class="fx-card">
            <form method="GET" class="fx-filters">
                <div>
                    <label class="form-label" for="tipo">Tipo</label>
                    <select id="tipo" name="tipo" class="form-select" data-fx-autosubmit>
                        <option value="">Todos</option>
                        @foreach (['n8n' => 'n8n', 'ia' => 'IA', 'pncp' => 'PNCP', 'import' => 'Importação', 'enriquecimento' => 'Enriquecimento', 'crm' => 'CRM'] as $k => $v)
                            <option value="{{ $k }}" @selected(request('tipo') === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-fx-autosubmit>
                        <option value="">Todos</option>
                        @foreach (['rodando' => 'Rodando', 'sucesso' => 'Sucesso', 'erro' => 'Erro'] as $k => $v)
                            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                @if (request('busca'))<input type="hidden" name="busca" value="{{ request('busca') }}">@endif
                @if (request()->hasAny(['tipo', 'status', 'busca']))
                    <a href="{{ route('forn.execucoes.index') }}" class="btn btn-ghost">Limpar</a>
                @endif
            </form>
            @if (request('busca'))
                <div class="px-4 pt-3 small">Execuções da <a href="{{ route('forn.buscas.show', request('busca')) }}">busca #{{ request('busca') }}</a>.</div>
            @endif

            @if ($execucoes->isEmpty())
                <div class="fx-empty">
                    <div class="fx-empty__icon"><i data-lucide="activity"></i></div>
                    <strong>Nenhuma execução registrada</strong>
                    Cada busca disparada para o n8n cria uma execução aqui.
                </div>
            @else
                <div class="table-responsive">
                    <table class="table fx-table align-middle">
                        <thead>
                        <tr><th>#</th><th>Tipo</th><th>Workflow</th><th>Referência</th><th>Status</th><th>Início</th><th>Duração</th><th class="text-end">Tokens</th><th class="text-end">Custo</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($execucoes as $ex)
                            <tr>
                                <td><a class="fx-row-link fx-mono" href="{{ route('forn.execucoes.show', $ex) }}">{{ $ex->id }}</a></td>
                                <td><span class="fx-badge fx-badge--neutral fx-badge--plain">{{ strtoupper($ex->tipo) }}</span></td>
                                <td class="small">{{ $ex->workflow ?: '—' }}</td>
                                <td class="small">
                                    @if ($ex->referenciaUrl())<a href="{{ $ex->referenciaUrl() }}">{{ $ex->referencia_tipo }} #{{ $ex->referencia_id }}</a>
                                    @else {{ $ex->referencia_tipo ? $ex->referencia_tipo.' #'.$ex->referencia_id : '—' }} @endif
                                </td>
                                <td>@include('fornecedores._partials.status', ['status' => $ex->status])
                                    @if ($ex->status === 'erro' && $ex->erro)<div class="small text-danger text-truncate" style="max-width:260px">{{ $ex->erro }}</div>@endif</td>
                                <td class="small text-nowrap">{{ F::dataHora($ex->iniciada_em) }}</td>
                                <td class="small">{{ F::duracao($ex->duracao_ms) }}</td>
                                <td class="text-end small">{{ $ex->tokens_entrada || $ex->tokens_saida ? F::numero($ex->tokens_entrada).' / '.F::numero($ex->tokens_saida) : '—' }}</td>
                                <td class="text-end small">{{ $ex->custo_estimado !== null ? 'US$ '.number_format((float) $ex->custo_estimado, 4, ',', '.') : '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @include('fornecedores._partials.paginacao', ['paginator' => $execucoes])
        </div>
    @endunless
@endsection
