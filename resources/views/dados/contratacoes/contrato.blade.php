@extends('layouts.dados')
@section('title', 'Contrato')
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Models\DadosGerenciais\Contratacao;
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow">
                <a href="{{ route('dg.municipios.show', ['municipio' => $k->codigo_ibge, 'ano' => $k->ano]) }}">{{ $k->municipio->nome_uf ?? $k->codigo_ibge }}</a> · {{ $k->ano }} · {{ $k->tipo_contrato ?? 'Contrato' }}
            </div>
            <h1 style="font-size: 22px; max-width: 980px">{{ $k->objeto ?: '(sem objeto)' }}</h1>
            <p class="dg-mono">{{ $k->numero_controle_pncp }}</p>
        </div>
        <div class="dg-actions">
            @if ($link = $k->linkPncp())<a href="{{ $link }}" target="_blank" rel="noopener" class="btn btn-outline-green"><i data-lucide="external-link"></i> Abrir no PNCP</a>@endif
            @unless ($k->contratacao_id)
                @include('dados._partials.reclassificar', ['rota' => route('dg.contratos.reclassificar', $k), 'atual' => $k->categoria, 'manual' => $k->categoria_origem === 'manual'])
            @endunless
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="dg-card">
                <div class="dg-card__head"><h2>Dados do contrato</h2>@include('dados._partials.categoria', ['r' => $k])</div>
                <div class="dg-card__body">
                    <dl class="dg-dl">
                        <dt>Contratação ligada</dt>
                        <dd>
                            @if ($k->contratacao)
                                <a href="{{ route('dg.contratacoes.show', $k->contratacao) }}">{{ $k->contratacao->numero_controle_pncp }}</a>
                                <div class="small dg-muted">a categoria e o ano seguem a contratação</div>
                            @elseif ($k->numero_controle_compra)
                                <span class="dg-mono">{{ $k->numero_controle_compra }}</span> <span class="small dg-muted">(compra não coletada; o contrato entra por conta própria)</span>
                            @else — @endif
                        </dd>
                        <dt>Órgão</dt><dd>{{ $k->orgao->razao_social ?? '—' }}</dd>
                        <dt>Fornecedor</dt>
                        <dd>
                            @if ($k->fornecedor)
                                <a href="{{ route('dg.fornecedores.show', $k->fornecedor) }}">{{ $k->fornecedor->razao_social ?: F::cnpj($k->fornecedor->cnpj) }}</a> <span class="small dg-muted dg-mono">{{ F::cnpj($k->fornecedor->cnpj) }}</span>
                            @else
                                <span class="dg-muted">{{ $k->tipo_pessoa === 'PF' ? 'Pessoa física (não identificada — LGPD)' : 'Não identificado' }}</span>
                            @endif
                        </dd>
                        <dt>Número</dt><dd>{{ $k->numero_contrato ?? '—' }}</dd>
                        <dt>Assinatura</dt><dd>{{ F::data($k->data_assinatura) }}</dd>
                        <dt>Vigência</dt><dd>{{ F::data($k->vigencia_inicio) }} a {{ F::data($k->vigencia_fim) }}</dd>
                        <dt>Publicação PNCP</dt><dd>{{ F::data($k->data_publicacao) }}</dd>
                        <dt>Valor inicial</dt><dd class="dg-num">{{ F::moeda($k->valor_inicial) }}</dd>
                        <dt>Valor global</dt><dd class="dg-num">{{ F::moeda($k->valor_global) }}</dd>
                        <dt>Classificação</dt><dd class="small">{{ Contratacao::ORIGENS[$k->categoria_origem] ?? $k->categoria_origem }}@if ($k->categoria_motivo) · {{ $k->categoria_motivo }}@endif</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="dg-card">
                <div class="dg-card__head"><h2>Valor considerado</h2></div>
                <div class="dg-card__body">
                    @if ($k->contratacao_id)
                        <p class="mb-0 small">Entra no valor da contratação ligada (por fornecedor: contratos que não são empenho; sem eles, os empenhos).</p>
                    @elseif ($valor)
                        <div class="dg-kpi__value">{{ F::moeda($valor->valor) }}</div>
                        @if ($valor->is_unyflex)<span class="dg-unyflex mt-2">Unyflex</span>@endif
                    @else
                        <p class="mb-0 small dg-muted">Não somado: empenho de uma compra que já tem contrato contado, ou sem valor.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
