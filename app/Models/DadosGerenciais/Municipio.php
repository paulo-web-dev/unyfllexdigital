<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;

/**
 * Município (dg_municipios), importado da API de localidades do IBGE.
 * `cliente`, `cliente_desde` e `observacoes` são do painel; a importação nunca os altera.
 */
class Municipio extends Model
{
    protected $table = 'dg_municipios';

    protected $fillable = [
        'codigo_ibge', 'nome', 'uf', 'cliente', 'cliente_desde', 'observacoes', 'ultima_coleta_em',
        // Fase 1.1: regiões do IBGE (dados:importar-municipios)
        'mesorregiao_id', 'mesorregiao', 'microrregiao_id', 'microrregiao',
    ];

    protected $casts = [
        'cliente' => 'boolean',
        'cliente_desde' => 'date',
        'ultima_coleta_em' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'codigo_ibge';
    }

    public function getNomeUfAttribute(): string
    {
        return $this->nome.' - '.$this->uf;
    }
}
