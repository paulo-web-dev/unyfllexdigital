{{--
    Espaço em disco e tamanho das tabelas dg_ (tela Coletas). Parâmetros: $disco (DiscoService::situacao),
    $tabelasDg (DiscoService::tabelas).
--}}
@php
    use App\Services\DadosGerenciais\DiscoService as D;
    use App\Services\DadosGerenciais\Formatador as F;
    $pct = fn ($v) => number_format((float) $v, 1, ',', '.').'%';
@endphp
<div class="dg-card mb-3" data-dg-disco>
    <div class="dg-card__head">
        <h2>Disco e tabelas dg_</h2>
        <small>
            @if (! $disco['verificar'])
                <span class="dg-badge dg-badge--neutral">verificação desligada</span>
            @elseif ($disco['suficiente'])
                <span class="dg-badge dg-badge--success" data-dg-disco-status="ok"><i data-lucide="hard-drive" style="width:12px;height:12px"></i> espaço suficiente</span>
            @else
                <span class="dg-badge dg-badge--danger" data-dg-disco-status="baixo"><i data-lucide="hard-drive" style="width:12px;height:12px"></i> abaixo do mínimo</span>
            @endif
        </small>
    </div>
    <div class="dg-card__body">
        <p class="mb-2">
            @if ($disco['medido'])
                Livre: <strong data-dg-disco-livre>{{ D::bytes($disco['livre']) }}</strong> de {{ D::bytes($disco['total']) }} (<strong>{{ $pct($disco['pct_livre']) }}</strong>)
            @else
                <strong>Não foi possível medir o espaço livre.</strong>
            @endif
            · mínimo para criar, retomar e despachar: {{ $pct($disco['min_pct']) }} e {{ D::bytes($disco['min_bytes']) }} livres
            <span class="small dg-muted">· medido em <code>{{ $disco['caminho'] }}</code> (precisa ser o disco do MySQL)</span>
        </p>
        @unless ($disco['suficiente'])
            <div class="dg-alert dg-alert--danger mb-2"><i data-lucide="hard-drive"></i><div>Criar ou retomar lote está bloqueado e a fila não despacha partes novas: {{ $disco['motivo'] }}.</div></div>
        @endunless
        @if ($tabelasDg['tabelas'])
            <div class="table-responsive">
                <table class="table dg-table table-sm mb-0" data-dg-tabelas-dg>
                    <thead><tr><th>Tabela</th><th class="text-end">≈ Linhas</th><th class="text-end">Dados</th><th class="text-end">Índices</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                    @foreach ($tabelasDg['tabelas'] as $t)
                        <tr><td><code>{{ $t->tabela }}</code></td><td class="text-end">{{ F::numero($t->linhas) }}</td><td class="text-end">{{ D::bytes($t->dados) }}</td><td class="text-end">{{ D::bytes($t->indices) }}</td><td class="text-end"><strong>{{ D::bytes($t->total) }}</strong></td></tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><th>Total das dg_</th><th></th><th></th><th></th><th class="text-end" data-dg-tabelas-total>{{ D::bytes($tabelasDg['total']) }}</th></tr></tfoot>
                </table>
            </div>
            <div class="small dg-muted mt-1">Linhas do InnoDB são aproximadas. Coleta de mercado de um ano: ~190 MB (PR) e ~325 MB (SC) nas tabelas, mais um volume parecido de binlog do MySQL enquanto ele não expira (CONTEXTO §13.6).</div>
        @else
            <div class="dg-muted small">Não foi possível ler o tamanho das tabelas.</div>
        @endif
    </div>
</div>
