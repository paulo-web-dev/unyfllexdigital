@extends('layouts.fornecedores')
@section('title', 'Nova busca')
@php
    $ufs = \App\Services\Fornecedores\ConsultaService::UFS;
    $maxDias = config('fornecedores.pncp.periodo_max_dias');
    $padrao = config('fornecedores.pncp.modalidades_padrao');
    $nomes = config('fornecedores.pncp.modalidades');
@endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.buscas.index') }}" class="text-decoration-none">Buscas</a></div>
            <h1>Nova busca no PNCP</h1>
            <p>Contratações publicadas no município e no período escolhidos, com itens e fornecedores homologados.</p>
        </div>
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @endunless
    @unless ($n8nConfigurado)
        <div class="fx-alert fx-alert--warning">
            <i data-lucide="plug-zap"></i>
            <div><strong>n8n não configurado.</strong> Defina <code>FORNECEDORES_N8N_WEBHOOK_BUSCA</code> e <code>FORNECEDORES_N8N_SECRET</code> no <code>.env</code>. Sem isso, a busca é criada mas fica com erro de disparo.</div>
        </div>
    @endunless

    <form method="POST" action="{{ route('forn.buscas.store') }}" novalidate id="fx-busca-form">
        @csrf
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="fx-card">
                    <div class="fx-card__head"><h2>Onde</h2><small>UF e município (código IBGE)</small></div>
                    <div class="fx-card__body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label" for="uf">UF</label>
                                <select id="uf" name="uf" class="form-select @error('uf') is-invalid @enderror" required>
                                    <option value="">—</option>
                                    @foreach ($ufs as $sigla => $cod)
                                        <option value="{{ $sigla }}" data-codigo="{{ $cod }}" @selected(old('uf', 'PR') === $sigla)>{{ $sigla }}</option>
                                    @endforeach
                                </select>
                                @error('uf')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="municipio_nome">Município</label>
                                <input type="text" id="municipio_nome" name="municipio_nome" list="fx-municipios" value="{{ old('municipio_nome', old('uf') ? '' : 'Curitiba') }}"
                                       class="form-control @error('municipio_nome') is-invalid @enderror" autocomplete="off" required placeholder="Comece a digitar…">
                                <datalist id="fx-municipios"></datalist>
                                @error('municipio_nome')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text" id="fx-municipio-ajuda">A lista vem do IBGE. Se não carregar, digite o nome e o código à mão.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="codigo_ibge">Código IBGE</label>
                                <input type="text" id="codigo_ibge" name="codigo_ibge" value="{{ old('codigo_ibge', old('uf') ? '' : '4106902') }}" inputmode="numeric" maxlength="7"
                                       class="form-control fx-mono @error('codigo_ibge') is-invalid @enderror" required placeholder="4106902">
                                @error('codigo_ibge')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    </div>
                </div>

                <div class="fx-card mt-3">
                    <div class="fx-card__head"><h2>Quando</h2><small>data de publicação no PNCP · até {{ $maxDias }} dias</small></div>
                    <div class="fx-card__body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" for="data_inicial">Data inicial</label>
                                <input type="date" id="data_inicial" name="data_inicial" value="{{ old('data_inicial', \App\Services\Fornecedores\Tempo::agora()->subDays(29)->toDateString()) }}" class="form-control @error('data_inicial') is-invalid @enderror" max="{{ \App\Services\Fornecedores\Tempo::hoje() }}" required>
                                @error('data_inicial')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="data_final">Data final</label>
                                <input type="date" id="data_final" name="data_final" value="{{ old('data_final', \App\Services\Fornecedores\Tempo::hoje()) }}" class="form-control @error('data_final') is-invalid @enderror" max="{{ \App\Services\Fornecedores\Tempo::hoje() }}" required>
                                @error('data_final')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <div class="btn-group w-100" role="group" aria-label="Atalhos de período">
                                    <button type="button" class="btn btn-outline-gold btn-sm" data-fx-periodo="7">7 dias</button>
                                    <button type="button" class="btn btn-outline-gold btn-sm" data-fx-periodo="30">30</button>
                                    <button type="button" class="btn btn-outline-gold btn-sm" data-fx-periodo="90">90</button>
                                </div>
                            </div>
                        </div>
                        <div class="form-text mt-2" id="fx-periodo-info"></div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="fx-card">
                    <div class="fx-card__head"><h2>Modalidade</h2></div>
                    <div class="fx-card__body">
                        <label class="form-label" for="modalidade">Modalidade (opcional)</label>
                        <select id="modalidade" name="modalidade" class="form-select @error('modalidade') is-invalid @enderror">
                            <option value="">Padrão — com disputa</option>
                            @foreach ($nomes as $cod => $nome)
                                <option value="{{ $cod }}" @selected((string) old('modalidade') === (string) $cod)>{{ $cod }} · {{ $nome }}</option>
                            @endforeach
                        </select>
                        @error('modalidade')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <p class="small fx-muted mt-3 mb-0">
                            A API do PNCP exige uma modalidade por consulta. Sem escolha, o n8n percorre:
                        </p>
                        <ul class="small mt-1 mb-0 ps-3">
                            @foreach ($padrao as $cod)
                                <li>{{ $cod }} · {{ $nomes[$cod] }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                <div class="d-grid gap-2 mt-3">
                    <button type="submit" class="btn btn-gold" @disabled(! $instalado)><i data-lucide="radar"></i> Criar e iniciar busca</button>
                    <a href="{{ route('forn.buscas.index') }}" class="btn btn-ghost">Cancelar</a>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    var uf = document.getElementById('uf');
    var nome = document.getElementById('municipio_nome');
    var codigo = document.getElementById('codigo_ibge');
    var lista = document.getElementById('fx-municipios');
    var ajuda = document.getElementById('fx-municipio-ajuda');
    var cache = {};
    var mapa = {};

    function norm(s) { return (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); }

    function preencher(municipios) {
        mapa = {};
        lista.innerHTML = '';
        municipios.forEach(function (m) {
            mapa[norm(m.nome)] = String(m.id);
            var o = document.createElement('option');
            o.value = m.nome;
            lista.appendChild(o);
        });
        ajuda.textContent = municipios.length + ' municípios carregados do IBGE. O código é preenchido ao escolher.';
    }

    function carregar() {
        var sigla = uf.value;
        if (!sigla) return;
        if (cache[sigla]) return preencher(cache[sigla]);
        ajuda.textContent = 'Carregando municípios do IBGE…';
        fetch('https://servicodados.ibge.gov.br/api/v1/localidades/estados/' + encodeURIComponent(sigla) + '/municipios?orderBy=nome')
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (dados) {
                cache[sigla] = dados.map(function (m) { return { id: m.id, nome: m.nome }; });
                preencher(cache[sigla]);
            })
            .catch(function () { ajuda.textContent = 'Não foi possível carregar a lista do IBGE. Digite o nome e o código à mão.'; });
    }

    nome.addEventListener('change', function () {
        var c = mapa[norm(nome.value)];
        if (c) codigo.value = c;
    });
    nome.addEventListener('input', function () {
        var c = mapa[norm(nome.value)];
        if (c) codigo.value = c;
    });
    uf.addEventListener('change', function () { nome.value = ''; codigo.value = ''; carregar(); });
    carregar();

    // Período
    var ini = document.getElementById('data_inicial');
    var fim = document.getElementById('data_final');
    var info = document.getElementById('fx-periodo-info');
    var max = {{ (int) $maxDias }};
    function iso(d) { return d.toISOString().slice(0, 10); }
    function atualizar() {
        if (!ini.value || !fim.value) { info.textContent = ''; return; }
        var dias = Math.round((new Date(fim.value) - new Date(ini.value)) / 86400000) + 1;
        info.textContent = dias > 0 ? (dias + ' dia(s) no período' + (dias > max ? ' — acima do limite de ' + max + ' dias.' : '.')) : 'A data final precisa ser depois da inicial.';
        info.classList.toggle('text-danger', dias > max || dias <= 0);
    }
    document.querySelectorAll('[data-fx-periodo]').forEach(function (b) {
        b.addEventListener('click', function () {
            var n = parseInt(b.getAttribute('data-fx-periodo'), 10);
            var hoje = new Date();
            var inicio = new Date(); inicio.setDate(hoje.getDate() - (n - 1));
            fim.value = iso(hoje); ini.value = iso(inicio); atualizar();
        });
    });
    ini.addEventListener('change', atualizar);
    fim.addEventListener('change', atualizar);
    atualizar();
})();
</script>
@endpush
