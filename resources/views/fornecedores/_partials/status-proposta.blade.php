{{-- Badge de status da proposta. Uso: @include('fornecedores._partials.status-proposta', ['status' => $p->status]) --}}
@php
    $coresProposta = [
        'rascunho' => 'neutral', 'aguardando_aprovacao' => 'warning', 'pronta' => 'info', 'enviada' => 'info',
        'visualizada' => 'gold', 'aceita' => 'gold', 'paga' => 'success', 'recusada' => 'danger', 'expirada' => 'neutral', 'cancelada' => 'optout',
    ];
@endphp
<span class="fx-badge fx-badge--{{ $coresProposta[$status] ?? 'neutral' }}">{{ \App\Models\Fornecedores\Proposta::STATUS[$status] ?? $status }}</span>
