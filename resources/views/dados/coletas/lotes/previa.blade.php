@extends('layouts.dados')
@section('title', 'Prévia do lote')
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Services\DadosGerenciais\LoteService;
    use App\Models\DadosGerenciais\Coleta;
    use App\Models\DadosGerenciais\ColetaLote;
    $mercado = $d['tipo'] === 'mercado';
    $entram = $mercado ? count($previa['entram']) : $previa['entram']->count();
    $pulados = $mercado ? count($previa['pulados']) : $previa['pulados']->count();
    $porColeta = $mercado ? $segundosPorParte : (int) config('dados_gerenciais.fila.estimativa_municipio_segundos', 3600);
    $estimativa = $entram ? (int) ceil($entram / max(1, $limite)) * $porColeta : 0;
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow"><a href="{{ route('dg.coletas.index') }}">Coletas</a> · prévia do lote</div>
            <h1>{{ $mercado ? 'Mercado '.$d['uf'].' '.$d['ano'] : 'Coleta em lote '.$d['ano'] }}</h1>
            <p>
                @if ($mercado)
                    Dispensa e inexigibilidade de todos os municípios de {{ $d['uf'] }}, mês a mês, sem contratos.
                @else
                    {{ $d['uf'] ?: 'PR e SC' }} · {{ ColetaLote::FILTROS[$d['filtro']] ?? $d['filtro'] }} · modo {{ mb_strtolower(Coleta::MODOS[$d['modo']] ?? $d['modo']) }}
                @endif
                @if ($d['forcar']) · <strong>forçar</strong> (refaz as concluídas)@endif
            </p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-sm-4"><div class="dg-card dg-kpi"><div class="dg-kpi__label">Entram no lote</div><div class="dg-kpi__value" data-dg-previa-entram>{{ F::numero($entram) }}</div><div class="dg-kpi__hint">{{ $mercado ? 'meses' : 'municípios' }}</div></div></div>
        <div class="col-sm-4"><div class="dg-card dg-kpi"><div class="dg-kpi__label">Pulados</div><div class="dg-kpi__value" data-dg-previa-pulados>{{ F::numero($pulados) }}</div><div class="dg-kpi__hint">coleta ativa ou já concluída</div></div></div>
        <div class="col-sm-4"><div class="dg-card dg-kpi"><div class="dg-kpi__label">Tempo estimado</div><div class="dg-kpi__value" style="font-size:1.25rem">{{ $entram ? F::estimativa($estimativa) : '—' }}</div><div class="dg-kpi__hint">{{ $limite }} ao mesmo tempo · {{ $mercado ? '~2,5 h por mês (medido)' : 'estimativa inicial; a tela do lote recalcula' }}</div></div></div>
    </div>

    @unless ($disco['suficiente'])
        <div class="dg-alert dg-alert--danger" data-dg-previa-disco><i data-lucide="hard-drive"></i><div><strong>A criação será recusada</strong>: {{ $disco['motivo'] }}. Libere espaço antes de criar o lote.</div></div>
    @endunless

    @if ($entram)
        <form method="POST" action="{{ route('dg.coletas.lotes.store') }}" class="mb-3" data-dg-once>
            @csrf
            @foreach (['tipo', 'ano', 'modo', 'uf', 'mesorregiao_id', 'microrregiao_id', 'filtro'] as $campo)
                @if ($d[$campo] !== null && $d[$campo] !== '')<input type="hidden" name="{{ $campo }}" value="{{ $d[$campo] }}">@endif
            @endforeach
            <input type="hidden" name="forcar" value="{{ $d['forcar'] ? 1 : 0 }}">
            <button type="submit" class="btn btn-green"><i data-lucide="play"></i> Criar lote com {{ F::numero($entram) }} {{ $mercado ? ($entram === 1 ? 'mês' : 'meses') : ($entram === 1 ? 'município' : 'municípios') }}</button>
            <a href="{{ route('dg.coletas.index') }}" class="btn btn-outline-green">Voltar</a>
        </form>
    @else
        <div class="dg-alert dg-alert--warning"><i data-lucide="info"></i><div>Nada para coletar com estes filtros. <a href="{{ route('dg.coletas.index') }}">Voltar</a></div></div>
    @endif

    <div class="row g-3">
        <div class="col-xl-6">
            <div class="dg-card">
                <div class="dg-card__head"><h2>Entram</h2><small>{{ F::numero($entram) }}</small></div>
                <div class="dg-card__body">
                    @if ($mercado)
                        {{ collect($previa['entram'])->map(fn ($m) => LoteService::mes($m, $d['ano']))->implode(' · ') ?: '—' }}
                    @else
                        <div class="small" style="columns: 2">
                            @foreach ($previa['entram']->take(400) as $m)<div>{{ $m->nome }} <span class="dg-muted">{{ $m->uf }}</span>@if ($m->cliente) <i data-lucide="star" style="width:12px;height:12px"></i>@endif</div>@endforeach
                            @if ($entram > 400)<div class="dg-muted">… e mais {{ F::numero($entram - 400) }}</div>@endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="dg-card">
                <div class="dg-card__head"><h2>Pulados</h2><small>{{ F::numero($pulados) }}</small></div>
                @if (! $pulados)
                    <div class="dg-card__body dg-muted">Nenhum.</div>
                @else
                    <div class="table-responsive">
                        <table class="table dg-table mb-0">
                            <tbody>
                            @foreach (collect($previa['pulados'])->take(300) as $p)
                                <tr>
                                    <td>{{ $mercado ? LoteService::mes($p['mes'], $d['ano']) : $p['municipio']->nome.' - '.$p['municipio']->uf }}</td>
                                    <td class="small">{{ $p['motivo'] }}</td>
                                    <td class="text-end small"><a href="{{ route('dg.coletas.show', $p['coleta_id']) }}">#{{ $p['coleta_id'] }}</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
