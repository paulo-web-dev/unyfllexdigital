<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;

/** Configuração chave → valor (JSON) do ambiente Fornecedores. Use ConfigService, não este model direto. */
class Config extends Model
{
    protected $table = 'forn_config';

    protected $fillable = ['chave', 'valor', 'atualizado_por'];

    protected $casts = ['valor' => 'json'];
}
