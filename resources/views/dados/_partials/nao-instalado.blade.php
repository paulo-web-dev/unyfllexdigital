{{-- Aviso quando o SQL da fase ainda não foi rodado. Uso: @include('dados._partials.nao-instalado', ['arquivo' => '002_fase1.sql']) --}}
<div class="dg-alert dg-alert--warning">
    <i data-lucide="database"></i>
    <div>
        <strong>Tabelas ainda não criadas.</strong>
        Rode no banco <code>database/dados-gerenciais/{{ $arquivo ?? '002_fase1.sql' }}</code> para ativar esta tela.
    </div>
</div>
