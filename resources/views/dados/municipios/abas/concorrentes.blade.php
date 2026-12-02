@php use App\Services\DadosGerenciais\Formatador as F; @endphp
<p class="dg-muted small">Fornecedores (PJ) de capacitação em {{ $municipio->nome }} no ano, exceto a Unyflex. Pessoas físicas não são identificadas (LGPD).</p>
<div class="dg-card">
    @if ($concorrentes->isEmpty())
        <div class="dg-empty"><div class="dg-empty__icon"><i data-lucide="swords"></i></div><strong>Nenhum concorrente identificado em {{ $ano }}</strong></div>
    @else
        @php $somaTotal = (float) $concorrentes->sum('total'); @endphp
        <div class="table-responsive">
            <table class="table dg-table align-middle">
                <thead><tr><th>Fornecedor</th><th>Porte</th><th class="text-end">Registros</th><th class="text-end">Valor contratado</th><th class="text-end">% da capacitação</th><th></th></tr></thead>
                <tbody>
                @foreach ($concorrentes as $f)
                    <tr>
                        <td>
                            <a href="{{ route('dg.fornecedores.show', $f->id) }}" class="dg-row-link">{{ $f->razao_social ?: 'CNPJ sem nome' }}</a>
                            @if ($f->marcado_concorrente)<span class="dg-badge dg-badge--warning ms-1">concorrente</span>@endif
                            <div class="small dg-muted dg-mono">{{ F::cnpj($f->cnpj) }}</div>
                        </td>
                        <td class="small">{{ $f->porte ?: '—' }}</td>
                        <td class="text-end dg-num">{{ F::numero($f->qtd) }}</td>
                        <td class="text-end dg-num">{{ F::moeda($f->total) }}</td>
                        <td class="text-end dg-num">{{ F::percentual((float) $f->total, $cap) }}</td>
                        <td class="text-end">
                            @if ($dgUsuario->podeEditar())
                                <form method="POST" action="{{ route('dg.fornecedores.concorrente', $f->id) }}" class="d-inline">
                                    @csrf
                                    <button class="btn btn-xs btn-outline-green" type="submit">{{ $f->marcado_concorrente ? 'Desmarcar' : 'Marcar concorrente' }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><td colspan="3">Total dos concorrentes</td><td class="text-end dg-num">{{ F::moeda($somaTotal) }}</td><td class="text-end dg-num">{{ F::percentual($somaTotal, $cap) }}</td><td></td></tr></tfoot>
            </table>
        </div>
    @endif
</div>
