{{-- Selos compactos de uma empresa. Uso: @include('fornecedores._partials.selos', ['empresa' => $e]) --}}
@if ($empresa->is_mei)
    <span class="fx-badge fx-badge--warning fx-badge--plain fx-selo" title="Microempreendedor individual: dado de pessoa física, tratar só no contexto B2B (LGPD)">MEI</span>
@endif
@if (($empresa->situacao_cadastral ?? null) && $empresa->estaAtiva() === false)
    <span class="fx-badge fx-badge--danger fx-badge--plain fx-selo" title="Situação cadastral na Receita">{{ $empresa->situacao_cadastral }}</span>
@endif
@if ($empresa->perdeuRecentemente())
    <span class="fx-badge fx-badge--danger fx-badge--plain fx-selo" title="Inabilitada ou desclassificada em licitação recente (lido em ata) — {{ \App\Services\Fornecedores\Formatador::data($empresa->ultima_perda_ata_em) }}">Perdeu recentemente</span>
@endif
