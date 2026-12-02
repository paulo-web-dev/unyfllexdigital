{{-- Fornecedores e valor considerado de uma contratação (a partir de $c->valores). --}}
@php use App\Services\DadosGerenciais\Formatador as F; @endphp
@forelse ($c->valores as $v)
    <div class="d-flex justify-content-between gap-2 small {{ $loop->last ? '' : 'mb-1' }}">
        <span class="text-truncate" style="max-width: 260px">
            @if ($v->is_unyflex)<span class="dg-unyflex">Unyflex</span>@endif
            @if ($v->fornecedor)
                <a href="{{ route('dg.fornecedores.show', $v->fornecedor) }}" class="text-decoration-none" title="{{ F::cnpj($v->fornecedor->cnpj) }}">{{ $v->fornecedor->razao_social ?: F::cnpj($v->fornecedor->cnpj) }}</a>
            @elseif ($v->tipo_pessoa === 'PF')
                <span class="dg-muted">Pessoa física (não identificada)</span>
            @elseif ($v->tipo_pessoa === 'PE')
                <span class="dg-muted">Estrangeiro (não identificado)</span>
            @else
                <span class="dg-muted">Fornecedor não identificado</span>
            @endif
        </span>
        <span class="dg-num {{ $v->fonte_valor === 'estimado' ? 'text-decoration-line-through dg-muted' : '' }}" title="{{ \App\Models\DadosGerenciais\Valor::FONTES[$v->fonte_valor] ?? $v->fonte_valor }}">{{ F::moeda($v->valor) }}</span>
    </div>
@empty
    <span class="small dg-muted">Sem valor informado</span>
@endforelse
