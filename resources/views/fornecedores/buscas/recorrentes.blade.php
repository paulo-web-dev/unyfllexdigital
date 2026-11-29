@extends('layouts.fornecedores')
@section('title', 'Buscas recorrentes')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.buscas.index') }}" class="text-decoration-none">Buscas</a> · Recorrentes</div>
            <h1>Buscas recorrentes</h1>
            <p>Todo dia o n8n roda uma busca por alvo ativo, cobrindo os últimos dias pelo endpoint <span class="fx-mono">/contratacoes/atualizacao</span> do PNCP: entram as contratações novas e também as antigas que foram homologadas.</p>
        </div>
        @if ($instalado)
            <div class="fx-actions">
                <a href="{{ route('forn.recorrentes.create') }}" class="btn btn-outline-gold"><i data-lucide="plus"></i> Novo alvo</a>
                <form method="POST" action="{{ route('forn.recorrentes.rodar') }}">
                    @csrf
                    <button class="btn btn-gold" data-fx-confirm="Rodar agora a busca de todos os alvos ativos? Períodos que já têm busca não são repetidos."><i data-lucide="play"></i> Rodar agora</button>
                </form>
            </div>
        @endif
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '006_fase3b.sql'])
    @else
        @unless ($n8nConfigurado)
            <div class="fx-alert fx-alert--warning"><i data-lucide="plug-zap"></i><div>Webhook da busca no PNCP ou segredo do n8n não configurados: as buscas da rodada ficam com erro. Veja <a href="{{ route('forn.integracoes.index') }}">Integrações</a>.</div></div>
        @endunless

        <div class="fx-card mb-3">
            <div class="fx-card__head"><h2>Alvos</h2><small>só os ativos entram na rodada diária</small></div>
            @if ($alvos->isEmpty())
                <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="target"></i></div><strong>Nenhum alvo</strong>Crie um alvo (UF ou município + modalidades).</div>
            @else
                <div class="table-responsive">
                    <table class="table fx-table align-middle">
                        <thead><tr><th>Alvo</th><th>Local</th><th>Modalidades</th><th>Janela</th><th>Última rodada</th><th>Situação</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($alvos as $a)
                            @php [$ini, $fim] = $periodos[$a->id]; @endphp
                            <tr>
                                <td class="fw-semibold">{{ $a->nome }}</td>
                                <td class="small">{{ $a->localLabel() }}</td>
                                <td class="small">{{ $a->modalidadesLabel() }}</td>
                                <td class="small">{{ $a->dias }} dia(s)<div class="fx-muted">hoje: {{ F::data($ini) }} a {{ F::data($fim) }}</div></td>
                                <td class="small">{{ F::dataHora($a->ultima_rodada_em) }}</td>
                                <td><span class="fx-badge fx-badge--{{ $a->ativo ? 'success' : 'neutral' }}">{{ $a->ativo ? 'Ativo' : 'Desativado' }}</span></td>
                                <td class="text-end text-nowrap">
                                    <form method="POST" action="{{ route('forn.recorrentes.alternar', $a) }}" class="d-inline">
                                        @csrf
                                        <button class="btn btn-sm {{ $a->ativo ? 'btn-ghost' : 'btn-gold' }}">{{ $a->ativo ? 'Desativar' : 'Ativar' }}</button>
                                    </form>
                                    <a href="{{ route('forn.recorrentes.edit', $a) }}" class="btn btn-sm btn-ghost">Editar</a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @include('fornecedores.buscas._rodadas', ['rodadas' => $rodadas, 'titulo' => 'Volume das rodadas diárias'])
    @endunless
@endsection
