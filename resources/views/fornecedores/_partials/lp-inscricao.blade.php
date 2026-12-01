{{-- Bloco "Pré-inscrição LP" da ficha: a mais recente em destaque, as anteriores resumidas. --}}
@php
    use App\Services\Fornecedores\Formatador as F;
    $ultima = $inscricoes->first();
@endphp
<div class="fx-card mb-3" data-fx-lp-inscricao>
    <div class="fx-card__head">
        <h2>Pré-inscrição LP</h2>
        <small>{{ $inscricoes->count() === 1 ? '1 inscrição' : $inscricoes->count().' inscrições' }} · {{ $ultima->form_id }}</small>
    </div>
    <div class="fx-card__body">
        <dl class="fx-dl mb-2">
            <dt>Data</dt><dd>{{ F::dataHora($ultima->created_at) }}</dd>
            <dt>Plano</dt><dd><strong>{{ $ultima->planoLabel() }}</strong></dd>
            <dt>Vende</dt><dd>{{ $ultima->segmento ?: '—' }}</dd>
            <dt>Empresa / cidade</dt><dd>{{ $ultima->empresa }} · {{ $ultima->cidade }}@if ($ultima->cnpj) · <span class="fx-mono">{{ F::cnpj($ultima->cnpj) }}</span>@endif</dd>
            <dt>De onde veio</dt>
            <dd>
                @forelse ($ultima->utmsPreenchidas() as $k => $v)
                    <span class="fx-badge fx-badge--neutral fx-badge--plain">{{ str_replace('utm_', '', $k) }}: {{ $v }}</span>
                @empty
                    <span class="fx-muted">sem UTM (acesso direto)</span>
                @endforelse
                @if ($ultima->fbclid)<span class="fx-badge fx-badge--info fx-badge--plain" title="{{ $ultima->fbclid }}">fbclid</span>@endif
            </dd>
            <dt>Consentimento</dt><dd class="small">WhatsApp · {{ F::dataHora($ultima->consentimento_em) }} · IP {{ $ultima->ip ?: '—' }}</dd>
        </dl>
        @if ($inscricoes->count() > 1)
            <details>
                <summary class="small fw-semibold" style="cursor:pointer">Inscrições anteriores</summary>
                <ul class="small mb-0 mt-2">
                    @foreach ($inscricoes->skip(1) as $i)
                        <li>{{ F::dataHora($i->created_at) }} · {{ $i->planoLabel() }} · {{ $i->utm_source ?: 'direto' }}{{ $i->utm_campaign ? ' / '.$i->utm_campaign : '' }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
</div>
