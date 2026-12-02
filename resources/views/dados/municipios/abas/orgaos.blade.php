@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Models\DadosGerenciais\Orgao;
@endphp
<p class="dg-muted small">Órgãos municipais encontrados nas coletas (prefeitura, câmara, autarquias, fundos, RPPS, consórcios). Totais de {{ $ano }}. O tipo é inferido pelo nome; corrigido à mão, não muda mais.</p>
<div class="dg-card">
    @if ($orgaos->isEmpty())
        <div class="dg-empty"><div class="dg-empty__icon"><i data-lucide="landmark"></i></div><strong>Nenhum órgão encontrado ainda</strong>Os órgãos aparecem depois da primeira coleta.</div>
    @else
        <div class="table-responsive">
            <table class="table dg-table align-middle">
                <thead><tr><th>Órgão</th><th>Tipo</th><th class="text-end">Registros</th><th class="text-end">Total contratado</th><th class="text-end">Capacitação</th><th class="text-end">Unyflex</th></tr></thead>
                <tbody>
                @foreach ($orgaos as $o)
                    <tr>
                        <td><span class="dg-strong">{{ $o->razao_social ?: '—' }}</span><div class="small dg-muted dg-mono">{{ F::cnpj($o->cnpj) }}</div></td>
                        <td>
                            @if ($dgUsuario->podeEditar())
                                <form method="POST" action="{{ route('dg.orgaos.update', $o) }}" class="m-0">
                                    @csrf @method('PUT')
                                    <select name="tipo" class="form-select form-select-sm" data-dg-autosubmit aria-label="Tipo do órgão" style="min-width: 170px">
                                        @foreach (Orgao::TIPOS as $k => $v)<option value="{{ $k }}" @selected($o->tipo === $k)>{{ $v }}</option>@endforeach
                                    </select>
                                </form>
                                @if ($o->tipo_manual)<span class="small dg-muted">ajustado à mão</span>@endif
                            @else
                                {{ $o->tipoLabel() }}
                            @endif
                        </td>
                        <td class="text-end dg-num">{{ F::numero($o->qtd_ano) }}</td>
                        <td class="text-end dg-num">{{ F::moeda($o->total_ano) }}</td>
                        <td class="text-end dg-num">{{ F::moeda($o->capacitacao_ano) }}</td>
                        <td class="text-end dg-num">{{ F::moeda($o->unyflex_ano) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
