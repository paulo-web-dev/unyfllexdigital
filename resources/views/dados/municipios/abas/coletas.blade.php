@php use App\Services\DadosGerenciais\Formatador as F; @endphp
<div class="dg-card">
    @if ($coletas->isEmpty())
        <div class="dg-empty"><div class="dg-empty__icon"><i data-lucide="radar"></i></div><strong>Nenhuma coleta deste município</strong></div>
    @else
        <div class="table-responsive">
            <table class="table dg-table align-middle">
                <thead><tr><th>#</th><th>Ano</th><th>Modo</th><th>Status</th><th class="text-end">Contratações</th><th class="text-end">Contratos</th><th>Início</th><th>Fim</th><th>Por</th></tr></thead>
                <tbody>
                @foreach ($coletas as $c)
                    <tr>
                        <td>@if ($dgUsuario->podeEditar())<a href="{{ route('dg.coletas.show', $c) }}" class="dg-row-link">#{{ $c->id }}</a>@else #{{ $c->id }} @endif</td>
                        <td>{{ $c->ano }}</td>
                        <td class="small">{{ \App\Models\DadosGerenciais\Coleta::MODOS[$c->modo] ?? $c->modo }}</td>
                        <td>@include('dados._partials.status-coleta', ['c' => $c])</td>
                        <td class="text-end dg-num">{{ F::numero($c->total_contratacoes) }}</td>
                        <td class="text-end dg-num">{{ F::numero($c->total_contratos) }}</td>
                        <td class="small">{{ F::dataHora($c->iniciada_em) }}</td>
                        <td class="small">{{ F::dataHora($c->concluida_em) }}</td>
                        <td class="small">{{ $c->usuario->nome ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @include('dados._partials.paginacao', ['paginator' => $coletas])
</div>
