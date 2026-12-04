@extends('layouts.dados')
@section('title', 'Coletas')
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Models\DadosGerenciais\Coleta;
    use App\Models\DadosGerenciais\ColetaLote;
    $fase11 = $fase11 ?? false;
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow">Coleta</div>
            <h1>Coletas</h1>
            <p>Uma coleta = um município + um ano no PNCP: contratações, itens, resultados e contratos/empenhos.@if ($fase11) Em lote, a fila roda até {{ $limiteConfigurado }} ao mesmo tempo.@endif</p>
        </div>
    </div>

    @unless ($instalado)
        @include('dados._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @else
        @unless ($configurado)
            <div class="dg-alert dg-alert--warning"><i data-lucide="plug-zap"></i><div><strong>n8n não configurado.</strong> Preencha <code>DADOS_N8N_WEBHOOK_COLETA</code> e <code>DADOS_N8N_SECRET</code> no <code>.env</code>; sem eles a coleta é criada e fica com erro.</div></div>
        @endunless

        @if ($fase11)
            @include('dados.coletas.lotes._fila', ['estado' => $estadoFila, 'limite' => $limite, 'limiteConfigurado' => $limiteConfigurado, 'ocupadas' => $ocupadas, 'naFila' => $naFila, 'loteId' => null])
        @endif

        <div class="row g-3 mb-3">
            {{-- Nova coleta --}}
            <div class="col-xl-7">
                <div class="dg-card h-100">
                    <div class="dg-card__head"><h2>Nova coleta</h2><small>município + ano</small></div>
                    <div class="dg-card__body">
                        <form method="POST" action="{{ route('dg.coletas.store') }}" data-dg-once data-dg-estimativa-form
                              data-dg-segundos-mes="{{ config('dados_gerenciais.pncp.segundos_por_mes_orgao') }}"
                              data-dg-meses="{{ json_encode($mesesPorAno) }}"
                              @if ($municipioInicial) data-dg-municipio-inicial="{{ json_encode($municipioInicial) }}" @endif>
                            @csrf
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label class="form-label" for="municipio-texto">Município</label>
                                    <div class="dg-ac" data-dg-ac="{{ route('dg.municipios.buscar') }}">
                                        <input type="text" id="municipio-texto" class="form-control" autocomplete="off" placeholder="Digite o nome (ex.: Medianeira)" data-dg-ac-texto
                                               value="{{ $municipioInicial ? $municipioInicial['nome'].' - '.$municipioInicial['uf'] : old('municipio_texto') }}" name="municipio_texto">
                                        <input type="hidden" name="codigo_ibge" value="{{ old('codigo_ibge', $municipioInicial['codigo_ibge'] ?? '') }}" data-dg-ac-valor>
                                        <ul class="dg-ac__list" hidden></ul>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="ano">Ano</label>
                                    <select id="ano" name="ano" class="form-select">
                                        @for ($a = $anoAtual; $a >= config('dados_gerenciais.ano_minimo'); $a--)
                                            <option value="{{ $a }}" @selected((int) old('ano', $anoSelecionado) === $a)>{{ $a }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <input type="radio" class="btn-check" name="modo" id="modo-completa" value="completa" @checked(old('modo', 'completa') === 'completa')>
                                    <label class="dg-option" for="modo-completa">
                                        <strong>Completa</strong>
                                        <small>Contratos de todos os órgãos do município. Necessária para o total contratado e para contratos sem contratação ligada.</small>
                                    </label>
                                </div>
                                <div class="col-md-6">
                                    <input type="radio" class="btn-check" name="modo" id="modo-rapida" value="rapida" @checked(old('modo') === 'rapida')>
                                    <label class="dg-option" for="modo-rapida">
                                        <strong>Rápida</strong>
                                        <small>Contratos só dos órgãos com contratação de capacitação no ano. Bem mais rápida; o total geral fica parcial.</small>
                                    </label>
                                </div>
                                <div class="col-12">
                                    <div class="dg-alert dg-alert--info mb-0"><i data-lucide="timer"></i><div data-dg-estimativa>Escolha o município para ver a estimativa.</div></div>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-green"><i data-lucide="radar"></i> Coletar</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Todos os clientes --}}
            <div class="col-xl-5">
                <div class="dg-card dg-kpi--dark h-100" style="background: var(--dg-ink-800); color: var(--dg-on-dark)">
                    <div class="dg-card__head" style="border-color: rgba(255,255,255,.08)"><h2 style="color:#fff">Todos os clientes do ano</h2></div>
                    <div class="dg-card__body">
                        <p class="small" style="color: var(--dg-on-dark-muted)">
                            @if ($fase11)
                                Atalho do lote com o filtro <strong style="color:#fff">só clientes</strong>: uma coleta para cada um dos <strong style="color:#fff">{{ F::numero($clientes) }}</strong> municípios clientes, na fila com até <strong style="color:#fff">{{ $limiteConfigurado }}</strong> ao mesmo tempo. Pula quem já tem coleta ativa ou concluída no ano.
                            @else
                                Cria uma coleta para cada um dos <strong style="color:#fff">{{ F::numero($clientes) }}</strong> municípios clientes e processa <strong style="color:#fff">uma de cada vez</strong>.
                            @endif
                            Pode levar horas: prefira rodar fora do horário comercial.
                            @if ($orgaosClientes)
                                Modo completo, estimativa da etapa de contratos: <strong style="color: var(--dg-green-300)">{{ F::estimativa($orgaosClientes * ($mesesPorAno[$anoSelecionado] ?? 15) * (int) config('dados_gerenciais.pncp.segundos_por_mes_orgao')) }}</strong>
                                ({{ F::numero($orgaosClientes) }} órgãos já conhecidos).
                            @endif
                        </p>
                        <form method="POST" action="{{ route('dg.coletas.clientes') }}" class="row g-2 align-items-end" data-dg-once>
                            @csrf
                            <div class="col-5">
                                <label class="form-label" for="ano-clientes" style="color: var(--dg-on-dark)">Ano</label>
                                <select id="ano-clientes" name="ano" class="form-select">
                                    @for ($a = $anoAtual; $a >= config('dados_gerenciais.ano_minimo'); $a--)
                                        <option value="{{ $a }}" @selected($a === $anoSelecionado)>{{ $a }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div class="col-7">
                                <label class="form-label" for="modo-clientes" style="color: var(--dg-on-dark)">Modo</label>
                                <select id="modo-clientes" name="modo" class="form-select">
                                    <option value="completa">Completa</option>
                                    <option value="rapida">Rápida</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-green w-100" @disabled(! $clientes) data-dg-confirm="Criar uma coleta para cada município cliente? Elas rodam na fila e podem levar horas.">
                                    <i data-lucide="list-ordered"></i> Coletar todos os clientes
                                </button>
                                @unless ($clientes)<div class="small mt-2" style="color: var(--dg-on-dark-muted)">Marque os clientes na ficha de cada município.</div>@endunless
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        @if ($fase11)
            @include('dados.coletas.lotes._novos')
            @include('dados.coletas.lotes._lista', ['lotes' => $lotes, 'contagensLotes' => $contagensLotes])
            @include('dados.coletas.lotes._disco', ['disco' => $disco, 'tabelasDg' => $tabelasDg])
        @endif

        {{-- Lista --}}
        <div class="dg-card">
            <form method="GET" class="dg-filters">
                <div>
                    <label class="form-label" for="f-status">Status</label>
                    <select id="f-status" name="status" class="form-select" data-dg-autosubmit>
                        <option value="">Todos</option>
                        @foreach (Coleta::STATUS as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="f-ano">Ano</label>
                    <select id="f-ano" name="ano" class="form-select" data-dg-autosubmit>
                        <option value="">Todos</option>
                        @for ($a = $anoAtual; $a >= config('dados_gerenciais.ano_minimo'); $a--)<option value="{{ $a }}" @selected(request('ano') == $a)>{{ $a }}</option>@endfor
                    </select>
                </div>
                @if (request('lote'))
                    <input type="hidden" name="lote" value="{{ request('lote') }}">
                    <div class="align-self-center"><a href="{{ route('dg.coletas.lotes.show', (int) request('lote')) }}" class="dg-badge dg-badge--info"><i data-lucide="layers"></i> lote #{{ (int) request('lote') }}</a> <a href="{{ route('dg.coletas.index') }}" class="small">ver todas</a></div>
                @endif
                @if (request('grupo'))
                    <input type="hidden" name="grupo" value="{{ request('grupo') }}">
                    <div class="align-self-center"><span class="dg-badge dg-badge--info"><i data-lucide="list-ordered"></i> fila "todos os clientes"</span> <a href="{{ route('dg.coletas.index') }}" class="small">ver todas</a></div>
                @endif
            </form>

            @if ($coletas->isEmpty())
                <div class="dg-empty"><div class="dg-empty__icon"><i data-lucide="radar"></i></div><strong>Nenhuma coleta</strong>Crie a primeira acima.</div>
            @else
                <div class="table-responsive">
                    <table class="table dg-table align-middle">
                        <thead><tr><th>#</th><th>Município</th><th>Ano</th><th>Modo</th><th>Status</th><th>Etapa / progresso</th><th class="text-end">Contratações</th><th class="text-end">Contratos</th><th>Último sinal</th></tr></thead>
                        <tbody>
                        @foreach ($coletas as $c)
                            @php $p = $c->progresso(); @endphp
                            <tr>
                                <td><a href="{{ route('dg.coletas.show', $c) }}" class="dg-row-link">#{{ $c->id }}</a>
                                    @if ($fase11 && $c->lote_id)<div class="small"><a href="{{ route('dg.coletas.lotes.show', $c->lote_id) }}" class="dg-muted">lote #{{ $c->lote_id }}</a></div>@elseif ($c->grupo)<div class="small dg-muted">fila {{ $c->posicao_fila }}</div>@endif</td>
                                <td>
                                    @if ($c->modo === 'mercado')
                                        <strong>Mercado {{ $c->uf }}</strong> <span class="dg-muted small">{{ Coleta::MESES[(int) $c->mes] ?? $c->mes }}/{{ $c->ano }}</span>
                                    @else
                                        <a href="{{ route('dg.municipios.show', ['municipio' => $c->codigo_ibge, 'ano' => $c->ano]) }}" class="dg-row-link">{{ $c->municipio->nome ?? $c->codigo_ibge }}</a> <span class="dg-muted small">{{ $c->municipio->uf ?? '' }}</span>
                                    @endif
                                </td>
                                <td>{{ $c->ano }}</td>
                                <td class="small">{{ Coleta::MODOS_TODOS[$c->modo] ?? $c->modo }}</td>
                                <td>@include('dados._partials.status-coleta', ['c' => $c])</td>
                                <td style="min-width: 200px">
                                    <div class="small mb-1">{{ $c->status === Coleta::NA_FILA ? 'aguardando vaga na fila' : $c->descricaoCursor() }}</div>
                                    <div class="dg-progress {{ $c->status === 'concluida' ? 'dg-progress--done' : (in_array($c->status, ['erro', 'falhou'], true) ? 'dg-progress--error' : '') }}"><span style="width: {{ $p }}%"></span></div>
                                </td>
                                <td class="text-end dg-num">{{ F::numero($c->total_contratacoes) }}</td>
                                <td class="text-end dg-num">{{ F::numero($c->total_contratos) }}</td>
                                <td class="small dg-muted">{{ F::quando($c->lote_recebido_em ?? $c->iniciada_em) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @include('dados._partials.paginacao', ['paginator' => $coletas])
        </div>
    @endunless
@endsection
