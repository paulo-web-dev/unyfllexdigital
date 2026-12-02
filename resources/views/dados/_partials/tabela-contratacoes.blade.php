{{--
    Tabela de contratações (ficha do município e busca global).
    Parâmetros: $contratacoes (paginator), $mostrarMunicipio (bool), $interno (bool: campos internos editáveis)
--}}
@php use App\Services\DadosGerenciais\Formatador as F; @endphp
@if ($contratacoes->isEmpty())
    <div class="dg-empty">
        <div class="dg-empty__icon"><i data-lucide="search-x"></i></div>
        <strong>Nenhuma contratação</strong>
        Nada encontrado neste recorte.
    </div>
@else
    <div class="table-responsive">
        <table class="table dg-table align-middle">
            <thead>
            <tr>
                <th>Publicação</th>
                @if ($mostrarMunicipio ?? false)<th>Município</th>@endif
                <th>Objeto</th>
                <th>Modalidade / amparo</th>
                <th>Fornecedor · valor contratado</th>
                <th>Categoria</th>
                <th class="text-end"></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($contratacoes as $c)
                @php
                    $temUnyflex = $c->valores->contains('is_unyflex', true);
                    $soEstimado = $c->valores->isNotEmpty() && $c->valores->every(fn ($v) => $v->fonte_valor === 'estimado');
                @endphp
                <tr class="{{ $temUnyflex ? 'is-unyflex' : '' }}">
                    <td class="small text-nowrap">{{ F::data($c->data_publicacao) }}</td>
                    @if ($mostrarMunicipio ?? false)
                        <td class="small"><a href="{{ route('dg.municipios.show', ['municipio' => $c->codigo_ibge, 'ano' => $c->ano]) }}" class="dg-row-link">{{ $c->municipio_nome }}</a> <span class="dg-muted">{{ $c->municipio_uf }}</span></td>
                    @endif
                    <td style="min-width: 280px">
                        <a href="{{ route('dg.contratacoes.show', $c) }}" class="dg-row-link"><span class="dg-clamp">{{ $c->objeto ?: '(sem objeto)' }}</span></a>
                        <div class="small dg-muted text-truncate" style="max-width: 420px">{{ $c->orgao->razao_social ?? '—' }}</div>
                        @if (($interno ?? false) && ($c->vinculo_interno || $c->observacao_interna))
                            <div class="small mt-1"><span class="dg-badge dg-badge--outline"><i data-lucide="link-2"></i> {{ $c->vinculo_interno ?: 'observação' }}</span></div>
                        @endif
                    </td>
                    <td class="small">
                        {{ $c->modalidadeNome() }}
                        @if ($c->amparo_legal_codigo)<div class="dg-muted" title="{{ $c->amparo_legal_nome }}">Amparo {{ $c->amparo_legal_codigo }}</div>@endif
                    </td>
                    <td style="min-width: 260px">
                        @include('dados._partials.fornecedores-valores', ['c' => $c])
                        @if ($soEstimado)<span class="dg-badge dg-badge--warning mt-1"><i data-lucide="alert-triangle"></i> só estimado, fora dos totais</span>@endif
                    </td>
                    <td>@include('dados._partials.categoria', ['r' => $c])</td>
                    <td class="text-end text-nowrap">
                        @if ($link = $c->linkPncp())
                            <a href="{{ $link }}" target="_blank" rel="noopener" class="btn btn-xs btn-ghost" title="Abrir no PNCP"><i data-lucide="external-link"></i> PNCP</a>
                        @endif
                        @include('dados._partials.reclassificar', ['rota' => route('dg.contratacoes.reclassificar', $c), 'atual' => $c->categoria, 'manual' => $c->categoria_origem === 'manual'])
                        @if (($interno ?? false) && $dgUsuario->podeEditar())
                            <button class="btn btn-xs btn-outline-green" type="button" data-bs-toggle="collapse" data-bs-target="#interno-{{ $c->id }}" aria-expanded="false">Interno</button>
                        @endif
                    </td>
                </tr>
                @if (($interno ?? false) && $dgUsuario->podeEditar())
                    <tr class="collapse" id="interno-{{ $c->id }}">
                        <td colspan="{{ ($mostrarMunicipio ?? false) ? 7 : 6 }}" style="background: var(--dg-green-50)">
                            <form method="POST" action="{{ route('dg.contratacoes.interno', $c) }}" class="row g-2 align-items-end">
                                @csrf @method('PUT')
                                <div class="col-md-4">
                                    <label class="form-label small">Vínculo interno (turma, venda, proposta)</label>
                                    <input type="text" name="vinculo_interno" value="{{ $c->vinculo_interno }}" class="form-control form-control-sm" maxlength="190">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small">Observação interna</label>
                                    <input type="text" name="observacao_interna" value="{{ $c->observacao_interna }}" class="form-control form-control-sm" maxlength="5000">
                                </div>
                                <div class="col-md-2"><button class="btn btn-sm btn-green w-100" type="submit"><i data-lucide="save"></i> Salvar</button></div>
                            </form>
                        </td>
                    </tr>
                @endif
            @endforeach
            </tbody>
        </table>
    </div>
@endif
@include('dados._partials.paginacao', ['paginator' => $contratacoes])
