<?php

/*
| Processo filho do teste de concorrência da numeração (só no servidor isolado).
| Chamado pela bateria propostas.php com o MESMO ambiente (FORN_TESTE_*, DB_*): passa pelas
| mesmas travas do _bootstrap.php. Emite N números e imprime um por linha.
*/

require __DIR__.'/../_bootstrap.php';

$n = max(1, (int) ($argv[1] ?? 10));
$svc = app(App\Services\Fornecedores\PropostaService::class);
for ($i = 0; $i < $n; $i++) {
    // mesma forma da emissão real: número dentro de uma transação que também grava
    Illuminate\Support\Facades\DB::transaction(function () use ($svc) {
        echo $svc->proximoNumero().PHP_EOL;
        usleep(random_int(0, 3000));
    }, 5);
}
$GLOBALS['forn_chegou_ao_fim'] = true;
exit(0);
