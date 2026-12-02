{{-- Abas Capacitação, Unyflex e Todas as contratações --}}
@php
    $textos = [
        'capacitacao' => 'Contratações classificadas como capacitação. "Reclassificar" grava uma classificação manual, que nunca é sobrescrita.',
        'unyflex' => 'Contratações com fornecedor de CNPJ próprio. Use "Interno" para registrar a turma, venda ou proposta correspondente.',
        'todas' => 'Tudo o que foi coletado no ano (ano da publicação no PNCP).',
    ];
@endphp
<p class="dg-muted small">{{ $textos[$aba] }}</p>

<div class="dg-card">
    @if ($aba === 'todas')
        <form method="GET" class="dg-filters">
            <input type="hidden" name="ano" value="{{ $ano }}">
            <input type="hidden" name="aba" value="todas">
            <div>
                <label class="form-label" for="f-categoria">Categoria</label>
                <select id="f-categoria" name="categoria" class="form-select" data-dg-autosubmit>
                    <option value="">Todas</option>
                    @foreach (config('dados_gerenciais.categorias') as $k => $v)<option value="{{ $k }}" @selected(($f['categoria'] ?? '') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="f-modalidade">Modalidade</label>
                <select id="f-modalidade" name="modalidade" class="form-select" data-dg-autosubmit>
                    <option value="">Todas</option>
                    @foreach (config('dados_gerenciais.pncp.modalidades') as $k => $v)<option value="{{ $k }}" @selected((string) ($f['modalidade'] ?? '') === (string) $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
        </form>
    @endif
    @include('dados._partials.tabela-contratacoes', ['contratacoes' => $contratacoes, 'mostrarMunicipio' => false, 'interno' => $aba === 'unyflex'])
</div>

@include('dados._partials.tabela-avulsos', ['avulsos' => $avulsos, 'valoresAvulsos' => $valoresAvulsos])
