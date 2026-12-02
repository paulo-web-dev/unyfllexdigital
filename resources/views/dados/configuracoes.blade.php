@extends('layouts.dados')
@section('title', 'Configurações')
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Models\DadosGerenciais\RegraClassificacao as R;
    $categorias = config('dados_gerenciais.categorias');
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow">Administração</div>
            <h1>Configurações</h1>
            <p>CNPJs da Unyflex e regras que classificam as contratações em capacitação, consultoria ou outros.</p>
        </div>
    </div>

    @unless ($instalado)
        @include('dados._partials.nao-instalado', ['arquivo' => '001_fase0.sql'])
    @else
        <div class="row g-3">
            {{-- CNPJs próprios --}}
            <div class="col-xl-5">
                <div class="dg-card h-100">
                    <div class="dg-card__head">
                        <h2>CNPJs próprios</h2>
                        <small>Fornecedor com um destes CNPJs ativos = Unyflex</small>
                    </div>
                    <div class="table-responsive">
                        <table class="table dg-table align-middle">
                            <thead><tr><th>Empresa</th><th>Situação</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($cnpjs as $c)
                                <tr>
                                    <td>
                                        <div class="dg-strong">{{ $c->nome }}</div>
                                        <div class="small dg-muted dg-mono">{{ F::cnpj($c->cnpj) }}</div>
                                    </td>
                                    <td>
                                        @if ($c->ativo)
                                            <span class="dg-badge dg-badge--success"><i data-lucide="check"></i> Ativo</span>
                                        @else
                                            <span class="dg-badge dg-badge--neutral"><i data-lucide="pause"></i> Inativo</span>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <form method="POST" action="{{ route('dg.configuracoes.cnpjs.alternar', $c) }}" class="d-inline">
                                            @csrf
                                            <button class="btn btn-xs btn-outline-green" type="submit">{{ $c->ativo ? 'Desativar' : 'Ativar' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('dg.configuracoes.cnpjs.destroy', $c) }}" class="d-inline">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-xs btn-outline-danger" type="submit" data-dg-confirm="Remover o CNPJ de {{ $c->nome }}? Depois, reaplique as regras para atualizar os totais." aria-label="Remover"><i data-lucide="trash-2"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="dg-muted">Nenhum CNPJ cadastrado. Sem CNPJ próprio, nada aparece como Unyflex.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="dg-card__body border-top">
                        <form method="POST" action="{{ route('dg.configuracoes.cnpjs.store') }}" class="row g-2 align-items-end" data-dg-once>
                            @csrf
                            <div class="col-sm-5">
                                <label class="form-label" for="cnpj">CNPJ</label>
                                <input type="text" id="cnpj" name="cnpj" value="{{ old('cnpj') }}" class="form-control" placeholder="00.000.000/0000-00" maxlength="20" required>
                            </div>
                            <div class="col-sm-7">
                                <label class="form-label" for="nome_cnpj">Nome</label>
                                <input type="text" id="nome_cnpj" name="nome" value="{{ old('nome') }}" class="form-control" maxlength="190" placeholder="Ex.: UNYFLEX - UNYGOV" required>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-green btn-sm"><i data-lucide="plus"></i> Adicionar CNPJ</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Reaplicar + categorias --}}
            <div class="col-xl-7">
                <div class="dg-card mb-3">
                    <div class="dg-card__head"><h2>Reaplicar regras</h2><small>Depois de mudar regras ou CNPJs</small></div>
                    <div class="dg-card__body">
                        <p class="dg-muted mb-3">As regras valem para as próximas coletas. Para refletir uma mudança nos totais já calculados, reaplique no ano desejado: todas as contratações e contratos avulsos do ano são reclassificados, os valores e os resumos dos municípios são recalculados. <strong>Classificações manuais não mudam.</strong></p>
                        @if ($fase1)
                            <form method="POST" action="{{ route('dg.configuracoes.reaplicar') }}" class="d-flex gap-2 align-items-end flex-wrap" data-dg-once>
                                @csrf
                                <div>
                                    <label class="form-label" for="ano_reaplicar">Ano</label>
                                    <select id="ano_reaplicar" name="ano" class="form-select">
                                        @for ($a = $anoAtual; $a >= config('dados_gerenciais.ano_minimo'); $a--)
                                            <option value="{{ $a }}">{{ $a }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-ink" data-dg-confirm="Reaplicar as regras em todas as contratações do ano escolhido? Pode levar alguns segundos."><i data-lucide="refresh-cw"></i> Reaplicar regras</button>
                            </form>
                        @else
                            @include('dados._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
                        @endif
                    </div>
                </div>

                <div class="dg-card">
                    <div class="dg-card__head"><h2>Categorias</h2><small>Fixas nesta fase</small></div>
                    <div class="dg-card__body">
                        <dl class="dg-dl">
                            <dt>Capacitação</dt><dd>Cursos, treinamentos, inscrições em eventos, seminários, congressos, EAD.</dd>
                            <dt>Consultoria</dt><dd>Consultorias e assessorias.</dd>
                            <dt>Outros</dt><dd>Todo o resto (o que nenhuma regra classificou).</dd>
                        </dl>
                        <p class="small dg-muted mt-3 mb-0">Ordem da classificação: amparo legal → regras de palavras → CNPJ próprio → outros. A classificação manual (na ficha do município) sempre vence e nunca é sobrescrita.</p>
                    </div>
                </div>
            </div>

            {{-- Regras --}}
            <div class="col-12">
                <div class="dg-card">
                    <div class="dg-card__head">
                        <h2>Regras de classificação</h2>
                        <div class="dg-years">
                            <a href="{{ route('dg.configuracoes') }}" class="dg-year {{ ! $tipo ? 'is-active' : '' }}">Todas</a>
                            @foreach (R::TIPOS as $k => $v)
                                <a href="{{ route('dg.configuracoes', ['tipo' => $k]) }}" class="dg-year {{ $tipo === $k ? 'is-active' : '' }}">{{ $v }}</a>
                            @endforeach
                        </div>
                    </div>
                    <div class="dg-card__body border-bottom small dg-muted">
                        Comparação sem acento e por <strong>palavra inteira</strong> ("curso" não casa com "concurso"). Termo terminado em <code>*</code> casa por prefixo (<code>capacit*</code>).
                        <strong>Inclui</strong> soma o peso à categoria; <strong>exclui</strong> subtrai o peso e tira o trecho do texto antes de contar as inclusões. Vence a maior soma positiva.
                        <strong>Amparo</strong> usa o código do amparo legal do PNCP (13 = art. 74, III, "f").
                    </div>
                    <div class="table-responsive">
                        <table class="table dg-table align-middle">
                            <thead><tr><th>Tipo</th><th>Termo</th><th>Campo</th><th>Categoria</th><th class="text-end">Peso</th><th>Situação</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($regras as $r)
                                <tr class="{{ $r->ativo ? '' : 'opacity-50' }}">
                                    <td><span class="dg-badge dg-badge--{{ $r->tipo === 'exclui' ? 'warning' : ($r->tipo === 'amparo' ? 'info' : 'brand') }}">{{ R::TIPOS[$r->tipo] ?? $r->tipo }}</span></td>
                                    <td>
                                        <span class="dg-strong">{{ $r->termo }}</span>
                                        @if ($r->observacao)<div class="small dg-muted">{{ $r->observacao }}</div>@endif
                                    </td>
                                    <td class="small">{{ R::CAMPOS[$r->campo] ?? $r->campo }}</td>
                                    <td>{{ $categorias[$r->categoria] ?? $r->categoria }}</td>
                                    <td class="text-end dg-num">{{ $r->tipo === 'exclui' ? '−' : '+' }}{{ $r->peso }}</td>
                                    <td>{{ $r->ativo ? 'Ativa' : 'Inativa' }}</td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('dg.configuracoes', ['tipo' => $tipo, 'editar' => $r->id]) }}#regra-form" class="btn btn-xs btn-outline-green" aria-label="Editar"><i data-lucide="pencil"></i></a>
                                        <form method="POST" action="{{ route('dg.configuracoes.regras.alternar', $r) }}" class="d-inline">
                                            @csrf
                                            <button class="btn btn-xs btn-outline-green" type="submit">{{ $r->ativo ? 'Desativar' : 'Ativar' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('dg.configuracoes.regras.destroy', $r) }}" class="d-inline">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-xs btn-outline-danger" type="submit" data-dg-confirm="Remover a regra &quot;{{ $r->termo }}&quot;?" aria-label="Remover"><i data-lucide="trash-2"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="dg-muted">Nenhuma regra cadastrada.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="dg-card__body border-top" id="regra-form">
                        <h3 class="h6 fw-bold mb-3">{{ $editar ? 'Editar regra "'.$editar->termo.'"' : 'Nova regra' }}</h3>
                        <form method="POST" action="{{ $editar ? route('dg.configuracoes.regras.update', $editar) : route('dg.configuracoes.regras.store') }}" class="row g-2 align-items-end" data-dg-once>
                            @csrf
                            @if ($editar) @method('PUT') @endif
                            <div class="col-md-2">
                                <label class="form-label" for="r_tipo">Tipo</label>
                                <select id="r_tipo" name="tipo" class="form-select">
                                    @foreach (R::TIPOS as $k => $v)
                                        <option value="{{ $k }}" @selected(old('tipo', $editar->tipo ?? 'inclui') === $k)>{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="r_termo">Termo</label>
                                <input type="text" id="r_termo" name="termo" value="{{ old('termo', $editar->termo ?? '') }}" class="form-control" maxlength="190" required placeholder="ex.: capacitação">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="r_campo">Campo</label>
                                <select id="r_campo" name="campo" class="form-select">
                                    @foreach (R::CAMPOS as $k => $v)
                                        <option value="{{ $k }}" @selected(old('campo', $editar->campo ?? 'todos') === $k)>{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="r_categoria">Categoria</label>
                                <select id="r_categoria" name="categoria" class="form-select">
                                    @foreach ($categorias as $k => $v)
                                        <option value="{{ $k }}" @selected(old('categoria', $editar->categoria ?? 'capacitacao') === $k)>{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-1">
                                <label class="form-label" for="r_peso">Peso</label>
                                <input type="number" id="r_peso" name="peso" value="{{ old('peso', $editar->peso ?? 1) }}" class="form-control" min="1" max="100" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="r_obs">Observação</label>
                                <input type="text" id="r_obs" name="observacao" value="{{ old('observacao', $editar->observacao ?? '') }}" class="form-control" maxlength="255">
                            </div>
                            <div class="col-12 d-flex gap-2">
                                <button type="submit" class="btn btn-green btn-sm"><i data-lucide="{{ $editar ? 'save' : 'plus' }}"></i> {{ $editar ? 'Salvar regra' : 'Adicionar regra' }}</button>
                                @if ($editar)<a href="{{ route('dg.configuracoes', ['tipo' => $tipo]) }}" class="btn btn-ghost btn-sm">Cancelar</a>@endif
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endunless
@endsection
