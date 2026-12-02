<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;

/** CNPJ da Unyflex (dg_cnpjs_proprios): o fornecedor com um destes CNPJs ativos é "Unyflex". */
class CnpjProprio extends Model
{
    protected $table = 'dg_cnpjs_proprios';

    protected $fillable = ['cnpj', 'nome', 'ativo'];

    protected $casts = ['ativo' => 'boolean'];

    /** CNPJs ativos (14 dígitos). */
    public static function ativos(): array
    {
        return static::where('ativo', true)->pluck('cnpj')->map(fn ($c) => (string) $c)->all();
    }
}
