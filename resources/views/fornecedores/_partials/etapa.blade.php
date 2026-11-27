{{-- Badge de etapa do funil. Uso: @include('fornecedores._partials.etapa', ['etapa' => $lead->etapa]) --}}
@php
    $coresEtapa = [
        'novo' => 'neutral', 'em_rota' => 'info', 'contatado' => 'info', 'interessado' => 'gold',
        'proposta' => 'warning', 'matriculado' => 'success', 'perdido' => 'danger', 'opt_out' => 'optout',
    ];
@endphp
<span class="fx-badge fx-badge--{{ $coresEtapa[$etapa] ?? 'neutral' }} fx-etapa">{{ \App\Models\Fornecedores\Lead::ETAPAS[$etapa] ?? $etapa }}</span>
