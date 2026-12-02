<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;

/**
 * Regra de classificação (dg_regras_classificacao). Semântica em
 * App\Services\DadosGerenciais\ClassificacaoService e no comentário do 001_fase0.sql.
 */
class RegraClassificacao extends Model
{
    public const TIPOS = ['amparo' => 'Amparo legal', 'inclui' => 'Inclui', 'exclui' => 'Exclui'];

    public const CAMPOS = [
        'todos' => 'Objeto e itens',
        'objeto' => 'Objeto (e inf. complementar)',
        'item' => 'Descrição dos itens',
        'amparo' => 'Amparo legal (código)',
    ];

    protected $table = 'dg_regras_classificacao';

    protected $fillable = ['tipo', 'termo', 'campo', 'categoria', 'peso', 'ativo', 'observacao'];

    protected $casts = ['ativo' => 'boolean', 'peso' => 'integer'];
}
