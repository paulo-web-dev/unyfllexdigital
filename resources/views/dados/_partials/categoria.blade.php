{{-- Badge de categoria + origem. Uso: @include('dados._partials.categoria', ['r' => $contratacaoOuContrato]) --}}
@php
    $cat = $r->categoria ?? 'outros';
    $cls = ['capacitacao' => 'brand', 'consultoria' => 'info', 'outros' => 'neutral'][$cat] ?? 'neutral';
    $origem = $r->categoria_origem ?? null;
    $titulo = trim((\App\Models\DadosGerenciais\Contratacao::ORIGENS[$origem] ?? '').($r->categoria_motivo ? ' · '.$r->categoria_motivo : ''));
@endphp
<span class="dg-badge dg-badge--{{ $cls }}" title="{{ $titulo }}">
    @if ($origem === 'manual')<i data-lucide="hand"></i>@elseif ($origem === 'amparo')<i data-lucide="scale"></i>@endif
    {{ config('dados_gerenciais.categorias.'.$cat, $cat) }}
</span>
