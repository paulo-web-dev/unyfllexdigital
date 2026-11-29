<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Execucao;
use RuntimeException;

/** Falha numa chamada à IA, com a execução (já finalizada como erro). */
class ClaudeFalhou extends RuntimeException
{
    public function __construct(string $mensagem, public ?Execucao $execucao = null)
    {
        parent::__construct($mensagem);
    }
}
