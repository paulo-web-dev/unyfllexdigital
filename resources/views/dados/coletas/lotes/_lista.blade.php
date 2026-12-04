{{-- Lotes recentes na tela Coletas. Parâmetros: $lotes, $contagensLotes [lote_id => [status => n]]. --}}
@php
    use App\Models\DadosGerenciais\ColetaLote;
    use App\Services\DadosGerenciais\Formatador as F;
@endphp
@if ($lotes->isNotEmpty())
    <div class="dg-card mb-3">
        <div class="dg-card__head"><h2>Lotes</h2><small>os 8 mais recentes</small></div>
        <div class="table-responsive">
            <table class="table dg-table align-middle mb-0">
                <thead><tr><th>#</th><th>Lote</th><th>Status</th><th style="min-width:180px">Progresso</th><th class="text-end">Concluídas</th><th class="text-end">Erro</th><th class="text-end">Falharam</th><th class="text-end">Na fila</th><th>Criado</th></tr></thead>
                <tbody>
                @foreach ($lotes as $l)
                    @php
                        $c = $contagensLotes[$l->id] ?? [];
                        $tot = max(1, array_sum($c));
                        $fim = ($c['concluida'] ?? 0) + ($c['falhou'] ?? 0) + ($c['cancelada'] ?? 0);
                        $cls = ['ativo' => 'brand dg-badge--running', 'pausado' => 'warning', 'cancelado' => 'neutral', 'concluido' => 'success'][$l->status] ?? 'neutral';
                    @endphp
                    <tr>
                        <td><a href="{{ route('dg.coletas.lotes.show', $l) }}" class="dg-row-link">#{{ $l->id }}</a></td>
                        <td><a href="{{ route('dg.coletas.lotes.show', $l) }}" class="dg-row-link">{{ $l->descricao }}</a></td>
                        <td><span class="dg-badge dg-badge--{{ $cls }}">{{ ColetaLote::STATUS[$l->status] ?? $l->status }}</span></td>
                        <td><div class="dg-progress"><span style="width: {{ round($fim / $tot * 100) }}%"></span></div><div class="small dg-muted">{{ $fim }}/{{ array_sum($c) }}</div></td>
                        <td class="text-end dg-num">{{ F::numero($c['concluida'] ?? 0) }}</td>
                        <td class="text-end dg-num">{{ F::numero($c['erro'] ?? 0) }}</td>
                        <td class="text-end dg-num">{{ F::numero($c['falhou'] ?? 0) }}</td>
                        <td class="text-end dg-num">{{ F::numero($c['na_fila'] ?? 0) }}</td>
                        <td class="small dg-muted">{{ F::dataHora($l->created_at) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
