<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;

/** Fornecedor PJ (dg_fornecedores), upsert por CNPJ válido. Pessoa física nunca entra aqui (LGPD). */
class Fornecedor extends Model
{
    protected $table = 'dg_fornecedores';

    protected $fillable = ['cnpj', 'razao_social', 'porte', 'natureza_juridica', 'uf', 'municipio', 'cnae_principal', 'marcado_concorrente'];

    protected $casts = ['marcado_concorrente' => 'boolean'];
}
