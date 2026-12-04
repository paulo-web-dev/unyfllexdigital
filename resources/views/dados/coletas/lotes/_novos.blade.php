{{-- Formulários "Coletar em lote" (municípios) e "Coleta de mercado (UF)": vão para a prévia (GET). --}}
@php
    use App\Models\DadosGerenciais\ColetaLote;
    $ufs = (array) config('dados_gerenciais.ufs', ['PR', 'SC']);
    $temRegioes = ! empty($mesorregioes);
@endphp
<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <div class="dg-card h-100" id="lote-municipios">
            <div class="dg-card__head"><h2>Coletar em lote</h2><small>vários municípios · um ano</small></div>
            <div class="dg-card__body">
                <form method="GET" action="{{ route('dg.coletas.lotes.previa') }}" class="row g-3">
                    <input type="hidden" name="tipo" value="municipio">
                    <div class="col-md-3">
                        <label class="form-label" for="l-uf">UF</label>
                        <select id="l-uf" name="uf" class="form-select">
                            <option value="">PR e SC</option>
                            @foreach ($ufs as $uf)<option value="{{ $uf }}">{{ $uf }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="l-meso">Mesorregião</label>
                        <select id="l-meso" name="mesorregiao_id" class="form-select" @disabled(! $temRegioes)>
                            <option value="">Todas</option>
                            @foreach ($mesorregioes as $uf => $lista)
                                <optgroup label="{{ $uf }}">@foreach ($lista as $id => $nome)<option value="{{ $id }}">{{ $nome }}</option>@endforeach</optgroup>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="l-micro">Microrregião</label>
                        <select id="l-micro" name="microrregiao_id" class="form-select" @disabled(! $temRegioes)>
                            <option value="">Todas</option>
                            @foreach ($microrregioes as $uf => $lista)
                                <optgroup label="{{ $uf }}">@foreach ($lista as $id => $nome)<option value="{{ $id }}">{{ $nome }}</option>@endforeach</optgroup>
                            @endforeach
                        </select>
                    </div>
                    @unless ($temRegioes)
                        <div class="col-12"><div class="small dg-muted">Meso e microrregiões aparecem depois de rodar <code>php artisan dados:importar-municipios PR SC</code> com o 003 instalado.</div></div>
                    @endunless
                    <div class="col-md-5">
                        <label class="form-label" for="l-filtro">Municípios</label>
                        <select id="l-filtro" name="filtro" class="form-select">
                            @foreach (ColetaLote::FILTROS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="l-ano">Ano</label>
                        <select id="l-ano" name="ano" class="form-select">
                            @for ($a = $anoAtual; $a >= config('dados_gerenciais.ano_minimo'); $a--)<option value="{{ $a }}" @selected($a === $anoSelecionado)>{{ $a }}</option>@endfor
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="l-modo">Modo</label>
                        <select id="l-modo" name="modo" class="form-select">
                            <option value="completa">Completa</option>
                            <option value="rapida">Rápida</option>
                        </select>
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-3 align-items-center justify-content-between">
                        <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="forcar" value="1"> Forçar: coletar de novo quem já tem coleta concluída (nunca duplica coleta ativa)</label>
                        <button type="submit" class="btn btn-green"><i data-lucide="list-checks"></i> Ver prévia</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="dg-card h-100" id="lote-mercado">
            <div class="dg-card__head"><h2>Coleta de mercado</h2><small>UF inteira · dispensa e inexigibilidade</small></div>
            <div class="dg-card__body">
                <p class="small dg-muted">Uma coleta por mês da UF no ano (12 partes, na mesma fila), sem a etapa de contratos. Os municípios ficam com o total contratado <strong>parcial</strong> até terem uma coleta própria.
                    Estimativa medida em 03/12/2026: cerca de 29 h por UF/ano numa fila de 1; ~15 h com 2 ao mesmo tempo.</p>
                @unless ($configuradoUf)
                    <div class="dg-alert dg-alert--warning"><i data-lucide="plug-zap"></i><div>Preencha <code>DADOS_N8N_WEBHOOK_COLETA_UF</code> (workflow <code>coleta-uf</code>); sem ele as partes ficam com erro.</div></div>
                @endunless
                <form method="GET" action="{{ route('dg.coletas.lotes.previa') }}" class="row g-3 align-items-end">
                    <input type="hidden" name="tipo" value="mercado">
                    <div class="col-5">
                        <label class="form-label" for="m-uf">UF</label>
                        <select id="m-uf" name="uf" class="form-select">@foreach ($ufs as $uf)<option value="{{ $uf }}">{{ $uf }}</option>@endforeach</select>
                    </div>
                    <div class="col-7">
                        <label class="form-label" for="m-ano">Ano</label>
                        <select id="m-ano" name="ano" class="form-select">
                            @for ($a = $anoAtual; $a >= config('dados_gerenciais.ano_minimo'); $a--)<option value="{{ $a }}" @selected($a === $anoSelecionado)>{{ $a }}</option>@endfor
                        </select>
                    </div>
                    <div class="col-12"><label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="forcar" value="1"> Forçar: coletar de novo os meses já coletados</label></div>
                    <div class="col-12"><button type="submit" class="btn btn-green w-100"><i data-lucide="map"></i> Ver prévia</button></div>
                </form>
            </div>
        </div>
    </div>
</div>
