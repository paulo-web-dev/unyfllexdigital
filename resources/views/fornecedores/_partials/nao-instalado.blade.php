{{-- Aviso quando o SQL da fase ainda não foi rodado. Uso: @include(..., ['arquivo' => '002_fase1.sql']) --}}
@php
    $arquivo = $arquivo ?? '002_fase1.sql';
    // A Fase 1 completa = 002 + 003 (ajustes).
    $arquivos = $arquivo === '002_fase1.sql' ? ['002_fase1.sql', '003_fase1_ajustes.sql'] : [$arquivo];
@endphp
<div class="fx-alert fx-alert--warning">
    <i data-lucide="database"></i>
    <div>
        <strong>Tabelas ainda não criadas.</strong>
        Rode no banco, nesta ordem:
        @foreach ($arquivos as $a)<code>database/fornecedores/{{ $a }}</code>@if (! $loop->last), @endif @endforeach
        para ativar esta tela.
    </div>
</div>
