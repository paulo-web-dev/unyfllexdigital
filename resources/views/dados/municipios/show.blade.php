@extends('layouts.dados')
@section('title', $municipio->nome_uf)
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Services\DadosGerenciais\Tempo;
    use App\Services\DadosGerenciais\ConsultaService;
    use App\Models\DadosGerenciais\Coleta;
@endphp

@section('content')
    @unless ($instalado)
        <div class="dg-page-head"><div><div class="dg-eyebrow"><a href="{{ route('dg.municipios.index') }}">Municípios</a></div><h1>{{ $municipio->nome_uf }}</h1></div></div>
        @include('dados._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @else
        @php
            $anosComDados = $historico->pluck('ano')->map(fn ($a) => (int) $a)->all();
            $cap = (float) ($resumo->total_capacitacao ?? 0);
            $unyCap = (float) ($resumo->total_unyflex_capacitacao ?? 0);
            $podeEditar = $dgUsuario->podeEditar();
            $url = fn (array $extra = []) => route('dg.municipios.show', array_merge(['municipio' => $municipio->codigo_ibge, 'ano' => $ano, 'aba' => $aba], $extra));
        @endphp

        {{-- Cabeçalho --}}
        <div class="dg-page-head">
            <div>
                <div class="dg-eyebrow"><a href="{{ route('dg.municipios.index', ['ano' => $ano]) }}">Municípios</a> · IBGE {{ $municipio->codigo_ibge }}</div>
                <h1>
                    {{ $municipio->nome }} <span class="dg-muted" style="font-size:.6em">{{ $municipio->uf }}</span>
                    @if ($municipio->cliente)<span class="dg-badge dg-badge--brand align-middle"><i data-lucide="star"></i> Cliente{{ $municipio->cliente_desde ? ' desde '.F::data($municipio->cliente_desde) : '' }}</span>@endif
                </h1>
                <p>
                    Última coleta: {{ F::dataHora($municipio->ultima_coleta_em, 'nunca') }}
                    @if ($ultimaColeta) · coleta de {{ $ano }}: @include('dados._partials.status-coleta', ['c' => $ultimaColeta]) @endif
                </p>
            </div>
            <div class="dg-actions">
                @if ($podeEditar)
                    <button class="btn btn-outline-green" type="button" data-bs-toggle="collapse" data-bs-target="#editar-municipio"><i data-lucide="pencil"></i> Editar</button>
                    @if ($coletaAtiva)
                        <a href="{{ route('dg.coletas.show', $coletaAtiva) }}" class="btn btn-ink"><i data-lucide="loader"></i> Coleta em andamento</a>
                    @else
                        <form method="POST" action="{{ route('dg.coletas.store') }}" class="d-flex gap-2" data-dg-once>
                            @csrf
                            <input type="hidden" name="codigo_ibge" value="{{ $municipio->codigo_ibge }}">
                            <input type="hidden" name="ano" value="{{ $ano }}">
                            <select name="modo" class="form-select form-select-sm" aria-label="Modo" style="width:auto">
                                <option value="completa">Completa</option>
                                <option value="rapida">Rápida</option>
                            </select>
                            <button type="submit" class="btn btn-green" data-dg-confirm="Coletar {{ $municipio->nome_uf }} em {{ $ano }} no PNCP? A etapa de contratos pode levar bastante tempo."><i data-lucide="radar"></i> Coletar {{ $ano }}</button>
                        </form>
                    @endif
                @endif
            </div>
        </div>

        @if ($podeEditar)
            <div class="collapse mb-3" id="editar-municipio">
                <div class="dg-card"><div class="dg-card__body">
                    <form method="POST" action="{{ route('dg.municipios.update', $municipio) }}" class="row g-3 align-items-end">
                        @csrf @method('PUT')
                        <div class="col-md-2">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" name="cliente" id="cliente" value="1" @checked($municipio->cliente)>
                                <label class="form-check-label" for="cliente"><strong>Cliente</strong></label>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="cliente_desde">Cliente desde</label>
                            <input type="text" id="cliente_desde" name="cliente_desde" value="{{ $municipio->cliente_desde ? F::data($municipio->cliente_desde) : '' }}" class="form-control" placeholder="dd/mm/aaaa" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="observacoes">Observações</label>
                            <input type="text" id="observacoes" name="observacoes" value="{{ $municipio->observacoes }}" class="form-control" maxlength="5000">
                        </div>
                        <div class="col-md-2"><button type="submit" class="btn btn-green w-100"><i data-lucide="save"></i> Salvar</button></div>
                    </form>
                </div></div>
            </div>
        @elseif ($municipio->observacoes)
            <div class="dg-alert dg-alert--info"><i data-lucide="sticky-note"></i><div>{{ $municipio->observacoes }}</div></div>
        @endif

        {{-- Ano + cobertura --}}
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div class="dg-years" aria-label="Ano">
                @for ($a = Tempo::anoAtual(); $a >= config('dados_gerenciais.ano_minimo'); $a--)
                    <a href="{{ $url(['ano' => $a]) }}" class="dg-year {{ $a === $ano ? 'is-active' : '' }} {{ in_array($a, $anosComDados, true) ? 'has-data' : '' }}" title="{{ in_array($a, $anosComDados, true) ? 'coletado' : 'não coletado' }}">{{ $a }}</a>
                @endfor
            </div>
            @if ($resumo)
                <div class="dg-coverage small">
                    <span class="dg-badge dg-badge--{{ $cobertura['sem_fornecedor'] ? 'warning' : 'success' }}" title="Contratações com valor homologado mas sem fornecedor identificado (sem resultado e sem contrato no PNCP)"><i data-lucide="user-x"></i> {{ F::numero($cobertura['sem_fornecedor']) }} sem fornecedor</span>
                    <span class="dg-badge dg-badge--{{ $cobertura['so_estimado'] ? 'warning' : 'success' }}" title="Só valor estimado: fora dos totais"><i data-lucide="circle-dashed"></i> {{ F::numero($cobertura['so_estimado']) }} só estimado</span>
                    <span class="dg-badge dg-badge--{{ $cobertura['sem_valor'] ? 'warning' : 'success' }}" title="Contratações publicadas sem nenhum valor"><i data-lucide="circle-off"></i> {{ F::numero($cobertura['sem_valor']) }} sem valor</span>
                    @if ($cobertura['pf_qtd'])
                        <span class="dg-badge dg-badge--neutral" title="Fornecedor pessoa física: valor somado, sem nome nem CPF (LGPD)"><i data-lucide="user"></i> {{ F::numero($cobertura['pf_qtd']) }} PF · {{ F::moedaCurta($cobertura['pf_valor']) }}</span>
                    @endif
                    <span class="dg-muted">recalculado {{ F::quando($resumo->recalculado_em) }}</span>
                </div>
            @endif
        </div>

        @if ($resumo && ($resumo->cobertura ?? null) === 'mercado')
            <div class="dg-alert dg-alert--warning" data-dg-parcial><i data-lucide="alert-triangle"></i><div><strong>Dados parciais em {{ $ano }}:</strong> só a coleta de mercado da UF (dispensa e inexigibilidade, sem contratos e sem as outras modalidades). O <strong>total contratado é parcial</strong>; capacitação e Unyflex também podem estar incompletos. {{ $podeEditar ? 'Faça uma coleta completa do município para os números completos.' : 'Peça a um gestor uma coleta completa.' }}</div></div>
        @endif

        @unless ($resumo)
            <div class="dg-alert dg-alert--info"><i data-lucide="info"></i><div><strong>{{ $ano }} ainda não foi coletado para {{ $municipio->nome }}.</strong> {{ $podeEditar ? 'Use "Coletar '.$ano.'" acima.' : 'Peça a um gestor para coletar.' }}</div></div>
        @endunless

        {{-- Abas --}}
        <nav class="dg-tabs" aria-label="Abas da ficha">
            @foreach (ConsultaService::ABAS as $k => [$rotulo, $icone])
                <a href="{{ route('dg.municipios.show', ['municipio' => $municipio->codigo_ibge, 'ano' => $ano, 'aba' => $k]) }}" class="dg-tab {{ $aba === $k ? 'is-active' : '' }}">
                    <i data-lucide="{{ $icone }}"></i> {{ $rotulo }}
                    @isset($contagens[$k])<span class="dg-tab__n">{{ F::numero($contagens[$k]) }}</span>@endisset
                </a>
            @endforeach
        </nav>

        @includeWhen($aba === 'resumo', 'dados.municipios.abas.resumo')
        @includeWhen(in_array($aba, ['capacitacao', 'unyflex', 'todas'], true), 'dados.municipios.abas.contratacoes')
        @includeWhen($aba === 'concorrentes', 'dados.municipios.abas.concorrentes')
        @includeWhen($aba === 'orgaos', 'dados.municipios.abas.orgaos')
        @includeWhen($aba === 'coletas', 'dados.municipios.abas.coletas')
    @endunless
@endsection
