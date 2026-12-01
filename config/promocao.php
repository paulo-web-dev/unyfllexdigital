<?php

/*
|--------------------------------------------------------------------------
| Campanha de preço único das minisséries
|--------------------------------------------------------------------------
| Enquanto `preco` > 0, TODA minissérie é vendida por esse valor (site e
| checkout). O banco (classes.valor, compartilhado com o unyflex.com.br)
| não é alterado.
|
| Encerrar a campanha: PROMO_PRECO=0 no .env (e php artisan config:cache).
| Com a campanha desligada, vale o classes.valor de cada curso.
*/

return [
    // Preço por minissérie durante a campanha (0 = campanha desligada)
    'preco' => (float) env('PROMO_PRECO', 199),

    // Preço "de" mostrado riscado durante a campanha
    'preco_de' => (float) env('PROMO_PRECO_DE', 899),

    // Preço usado nos textos genéricos ("R$ X à vista") quando não há campanha
    'preco_padrao' => (float) env('PRECO_PADRAO_MINISSERIE', 899),

    // Nº de parcelas sem juros anunciado nas páginas
    'parcelas' => 10,
];
