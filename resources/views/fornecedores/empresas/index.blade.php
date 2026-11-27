@extends('layouts.fornecedores')
@section('title', 'Empresas')
@php
    use App\Services\Fornecedores\Formatador as F;
    $gestao = isset($usuario) && $usuario?->vePorTodos() && ($fase2 ?? false);
    $filtrosAtivos = request()->hasAny(\App\Services\Fornecedores\ConsultaService::FILTROS_EMPRESA);
@endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Base</div>
            <h1>Empresas</h1>
            <p>Fornecedores encontrados nas contratações, com histórico de participações e dados de contato.</p>
        </div>
        @if ($gestao && $empresas && $empresas->total() > 0)
            <div class="fx-actions">
                <form method="POST" action="{{ route('forn.empresas.gerar-leads') }}">
                    @csrf
                    @foreach (\App\Services\Fornecedores\ConsultaService::FILTROS_EMPRESA as $f)
                        @if (request()->filled($f))<input type="hidden" name="{{ $f }}" value="{{ request($f) }}">@endif
                    @endforeach
                    <button class="btn btn-gold" data-fx-confirm="Gerar leads para as {{ number_format($empresas->total(), 0, ',', '.') }} empresa(s) do filtro atual? Quem já é lead não é duplicado.">
                        <i data-lucide="kanban-square"></i> Gerar leads ({{ $filtrosAtivos ? 'filtro atual' : 'todas' }}: {{ F::numero($empresas->total()) }})
                    </button>
                </form>
            </div>
        @endif
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @else
        @unless ($fase2)
            @include('fornecedores._partials.nao-instalado', ['arquivo' => '004_fase2.sql'])
        @endunless
        @if ($fase2 && ($pendentesEnriquecimento ?? 0) > 0)
            <div class="fx-alert fx-alert--info">
                <i data-lucide="sparkles"></i>
                <div><strong>{{ F::numero($pendentesEnriquecimento) }} empresa(s) na fila de enriquecimento.</strong>
                    O n8n consulta telefone, e-mail e situação cadastral a cada rodada agendada.
                    <a href="{{ route('forn.empresas.index', ['enriquecimento' => 'pendente']) }}">Ver a fila ›</a></div>
            </div>
        @endif

        <div class="fx-card">
            <form method="GET" class="fx-filters">
                <div style="flex:2 1 220px">
                    <label class="form-label" for="q">Razão social, fantasia ou CNPJ</label>
                    <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control">
                </div>
                <div style="flex:0 1 90px">
                    <label class="form-label" for="uf">UF</label>
                    <select id="uf" name="uf" class="form-select">
                        <option value="">Todas</option>
                        @foreach (array_keys(\App\Services\Fornecedores\ConsultaService::UFS) as $uf)
                            <option value="{{ $uf }}" @selected(strtoupper((string) request('uf')) === $uf)>{{ $uf }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="flex:1 1 140px">
                    <label class="form-label" for="municipio">Município</label>
                    <input type="search" id="municipio" name="municipio" value="{{ request('municipio') }}" class="form-control" placeholder="Nome ou IBGE">
                </div>
                @if ($fase2)
                    <div style="flex:0 1 120px">
                        <label class="form-label" for="cnae">CNAE</label>
                        <input type="search" id="cnae" name="cnae" value="{{ request('cnae') }}" class="form-control" placeholder="ex.: 4789">
                    </div>
                @endif
                <div>
                    <label class="form-label" for="situacao">Já foi</label>
                    <select id="situacao" name="situacao" class="form-select">
                        <option value="">Qualquer</option>
                        @foreach (\App\Models\Fornecedores\Participacao::SITUACOES as $s)
                            <option value="{{ $s }}" @selected(request('situacao') === $s)>{{ ucfirst($s) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="porte">Porte</label>
                    <select id="porte" name="porte" class="form-select">
                        <option value="">Todos</option>
                        @foreach ($portes as $p)
                            <option value="{{ $p }}" @selected(request('porte') === $p)>{{ $p }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($fase2)
                    <div>
                        <label class="form-label" for="telefone">Telefone</label>
                        <select id="telefone" name="telefone" class="form-select">
                            <option value="">Tanto faz</option>
                            <option value="1" @selected(request('telefone') === '1')>Tem telefone</option>
                            <option value="0" @selected(request('telefone') === '0')>Sem telefone</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="enriquecimento">Enriquecimento</label>
                        <select id="enriquecimento" name="enriquecimento" class="form-select">
                            <option value="">Todos</option>
                            @foreach (['pendente' => 'Na fila', 'processando' => 'Consultando', 'ok' => 'Enriquecida', 'erro' => 'Erro', 'nao_encontrado' => 'Não encontrado'] as $k => $v)
                                <option value="{{ $k }}" @selected(request('enriquecimento') === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="lead">Lead</label>
                        <select id="lead" name="lead" class="form-select">
                            <option value="">Todos</option>
                            <option value="1" @selected(request('lead') === '1')>Já é lead</option>
                            <option value="0" @selected(request('lead') === '0')>Ainda não</option>
                        </select>
                    </div>
                @endif
                <div>
                    <label class="form-label" for="mei">MEI</label>
                    <select id="mei" name="mei" class="form-select">
                        <option value="">Todos</option>
                        <option value="0" @selected(request('mei') === '0')>Sem MEI</option>
                        <option value="1" @selected(request('mei') === '1')>Só MEI</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="ordem">Ordenar</label>
                    <select id="ordem" name="ordem" class="form-select">
                        <option value="">Mais recentes</option>
                        <option value="participacoes" @selected(request('ordem') === 'participacoes')>Mais participações</option>
                        <option value="az" @selected(request('ordem') === 'az')>A–Z</option>
                    </select>
                </div>
                @if (request('busca'))<input type="hidden" name="busca" value="{{ request('busca') }}">@endif
                <button class="btn btn-ink"><i data-lucide="search"></i> Filtrar</button>
                @if ($filtrosAtivos || request('ordem'))
                    <a href="{{ route('forn.empresas.index') }}" class="btn btn-ghost">Limpar</a>
                @endif
            </form>
            @if (request('busca'))
                <div class="px-4 pt-3 small">Empresas com participação em contratações da busca #{{ request('busca') }}.</div>
            @endif

            @if ($empresas->isEmpty())
                <div class="fx-empty">
                    <div class="fx-empty__icon"><i data-lucide="building-2"></i></div>
                    <strong>Nenhuma empresa encontrada</strong>
                    As empresas entram na base conforme as buscas trazem resultados homologados.
                </div>
            @else
                <form method="POST" id="fx-sel">
                    @csrf
                    @if ($gestao)
                        <div class="fx-bulk" data-fx-bulk>
                            <span class="small fx-muted"><span data-fx-bulk-count>0</span> selecionada(s)</span>
                            <button class="btn btn-sm btn-outline-gold" formaction="{{ route('forn.empresas.enriquecer.selecionadas') }}" data-fx-bulk-btn disabled><i data-lucide="sparkles"></i> Enriquecer selecionadas</button>
                            <button class="btn btn-sm btn-outline-gold" formaction="{{ route('forn.empresas.gerar-leads') }}" data-fx-bulk-btn disabled><i data-lucide="kanban-square"></i> Gerar leads das selecionadas</button>
                        </div>
                    @endif
                    <div class="table-responsive">
                        <table class="table fx-table align-middle">
                            <thead>
                            <tr>
                                @if ($gestao)<th style="width:36px"><input type="checkbox" class="form-check-input" data-fx-check-all aria-label="Selecionar todas"></th>@endif
                                <th>Empresa</th><th>CNPJ</th><th>Local</th>
                                @if ($fase2)<th>Telefone</th>@endif
                                <th>Porte</th><th class="text-end">Partic.</th><th class="text-end">Vitórias</th>
                                @if ($fase2)<th>Dados</th>@endif
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($empresas as $e)
                                <tr>
                                    @if ($gestao)<td><input type="checkbox" class="form-check-input" name="ids[]" value="{{ $e->id }}" data-fx-check aria-label="Selecionar {{ $e->nomeExibicao() }}"></td>@endif
                                    <td>
                                        <a class="fx-row-link" href="{{ route('forn.empresas.show', $e) }}">{{ $e->nomeExibicao() }}</a>
                                        @include('fornecedores._partials.selos', ['empresa' => $e])
                                        @if ($fase2 && $e->lead && Route::has('forn.leads.show'))
                                            <a href="{{ route('forn.leads.show', $e->lead->id) }}" class="fx-badge fx-badge--gold fx-badge--plain fx-selo text-decoration-none" title="Score {{ $e->lead->score }}">Lead · {{ $e->lead->etapaLabel() }}</a>
                                        @endif
                                        @if ($e->nome_fantasia && $e->razao_social)<div class="small fx-muted">{{ $e->razao_social }}</div>@endif
                                    </td>
                                    <td class="fx-mono small text-nowrap">{{ $e->cnpjFormatado() }}</td>
                                    <td class="small">{{ $e->municipio ? $e->municipio.'/'.$e->uf : ($e->uf ?: '—') }}</td>
                                    @if ($fase2)
                                        <td class="small text-nowrap">{{ $e->telefonePrincipal() ? F::telefone($e->telefonePrincipal()) : '—' }}</td>
                                    @endif
                                    <td class="small">{{ $e->porte ?: '—' }}</td>
                                    <td class="text-end">{{ F::numero($e->participacoes_count) }}</td>
                                    <td class="text-end fw-semibold">{{ F::numero($e->vitorias_count) }}</td>
                                    @if ($fase2)<td>@include('fornecedores._partials.enriquecimento', ['empresa' => $e])</td>@endif
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </form>
            @endif
            @include('fornecedores._partials.paginacao', ['paginator' => $empresas])
        </div>
    @endunless
@endsection
