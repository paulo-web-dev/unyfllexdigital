{{-- Volume de cada rodada diária (buscas recorrentes). Uso: @include(..., ['rodadas' => $col, 'titulo' => '...', 'compacto' => bool]) --}}
@php use App\Services\Fornecedores\Formatador as F; $compacto = $compacto ?? false; @endphp
<div class="fx-card {{ $compacto ? 'h-100' : '' }}">
    <div class="fx-card__head"><h2>{{ $titulo ?? 'Rodadas diárias' }}</h2>
        @if ($compacto)<a href="{{ route('forn.recorrentes.index') }}" class="small">Ver alvos ›</a>@else<small>uma linha por alvo e dia</small>@endif
    </div>
    @if ($rodadas->isEmpty())
        <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="calendar-clock"></i></div><strong>Nenhuma rodada ainda</strong>Ative um alvo; a rodada diária roda pelo n8n (ou use "Rodar agora").</div>
    @else
        <div class="table-responsive">
            <table class="table fx-table align-middle mb-0">
                <thead><tr><th>Rodada</th><th>Alvo</th>@unless ($compacto)<th>Período</th>@endunless<th class="text-end">Contratações</th><th class="text-end">Empresas novas</th><th>Status</th></tr></thead>
                <tbody>
                @foreach ($rodadas as $b)
                    <tr>
                        <td class="small text-nowrap"><a href="{{ route('forn.buscas.show', $b) }}">#{{ $b->id }}</a> · {{ F::data($b->created_at) }}</td>
                        <td class="small">{{ $b->alvo?->nome ?? '—' }}</td>
                        @unless ($compacto)<td class="small text-nowrap">{{ F::data($b->data_inicial) }} a {{ F::data($b->data_final) }}</td>@endunless
                        <td class="text-end fw-semibold">{{ F::numero($b->total_contratacoes) }}</td>
                        <td class="text-end">{{ F::numero($b->total_empresas_novas) }}</td>
                        <td>@include('fornecedores._partials.status', ['status' => $b->status, 'travada' => $b->estaTravada()])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
