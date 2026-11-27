<?php

namespace App\Models\Fornecedores;

use App\Services\Fornecedores\Formatador;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Empresa (pessoa jurídica) fornecedora. Chave natural: cnpj (14 dígitos, DV validado). */
class Empresa extends Model
{
    protected $table = 'forn_empresas';

    protected $fillable = [
        'cnpj', 'razao_social', 'nome_fantasia', 'cnae_principal', 'porte', 'uf', 'municipio',
        'data_abertura', 'telefone', 'email', 'is_mei', 'enriquecida_em',
    ];

    protected $casts = [
        'data_abertura' => 'date',
        'is_mei' => 'boolean',
        'enriquecida_em' => 'datetime',
    ];

    public function participacoes(): HasMany
    {
        return $this->hasMany(Participacao::class, 'empresa_id');
    }

    public function cnpjFormatado(): string
    {
        return Formatador::cnpj($this->cnpj);
    }

    public function nomeExibicao(): string
    {
        return $this->nome_fantasia ?: ($this->razao_social ?: $this->cnpjFormatado());
    }
}
