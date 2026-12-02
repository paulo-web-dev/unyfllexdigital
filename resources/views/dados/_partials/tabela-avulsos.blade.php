{{-- Contratos/empenhos sem contratação na base. Parâmetros: $avulsos (paginator), $valoresAvulsos (keyBy origem_id) --}}
@php use App\Services\DadosGerenciais\Formatador as F; @endphp
@if ($avulsos->total() > 0)
    <div class="dg-card mt-3">
        <div class="dg-card__head">
            <h2>Contratos e empenhos sem contratação ligada</h2>
            <small>Entram por conta própria nos totais (§7.1)</small>
        </div>
        <div class="table-responsive">
            <table class="table dg-table align-middle">
                <thead><tr><th>Assinatura</th><th>Objeto</th><th>Tipo</th><th>Fornecedor</th><th class="text-end">Valor considerado</th><th>Categoria</th><th></th></tr></thead>
                <tbody>
                @foreach ($avulsos as $k)
                    @php $v = $valoresAvulsos->get($k->id); @endphp
                    <tr class="{{ $v && $v->is_unyflex ? 'is-unyflex' : '' }}">
                        <td class="small text-nowrap">{{ F::data($k->data_assinatura) }}</td>
                        <td style="min-width: 260px">
                            <a href="{{ route('dg.contratos.show', $k) }}" class="dg-row-link"><span class="dg-clamp">{{ $k->objeto ?: '(sem objeto)' }}</span></a>
                            <div class="small dg-muted">{{ $k->orgao->razao_social ?? '—' }}</div>
                        </td>
                        <td class="small">{{ $k->tipo_contrato ?? '—' }}</td>
                        <td class="small">
                            @if ($v && $v->is_unyflex)<span class="dg-unyflex">Unyflex</span>@endif
                            @if ($k->fornecedor)
                                <a href="{{ route('dg.fornecedores.show', $k->fornecedor) }}">{{ $k->fornecedor->razao_social ?: F::cnpj($k->fornecedor->cnpj) }}</a>
                            @else
                                <span class="dg-muted">{{ $k->tipo_pessoa === 'PF' ? 'Pessoa física (não identificada)' : 'Não identificado' }}</span>
                            @endif
                        </td>
                        <td class="text-end dg-num">
                            @if ($v){{ F::moeda($v->valor) }}@else<span class="dg-muted" title="Empenho da mesma compra já contado no contrato, ou sem valor">—</span>@endif
                        </td>
                        <td>@include('dados._partials.categoria', ['r' => $k])</td>
                        <td class="text-end text-nowrap">
                            @if ($link = $k->linkPncp())<a href="{{ $link }}" target="_blank" rel="noopener" class="btn btn-xs btn-ghost"><i data-lucide="external-link"></i> PNCP</a>@endif
                            @include('dados._partials.reclassificar', ['rota' => route('dg.contratos.reclassificar', $k), 'atual' => $k->categoria, 'manual' => $k->categoria_origem === 'manual'])
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @include('dados._partials.paginacao', ['paginator' => $avulsos])
    </div>
@endif
