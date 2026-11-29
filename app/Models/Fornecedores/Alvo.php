<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Alvo de busca recorrente (Fase 3B): UF (ou município) + modalidades. Todo dia o n8n pede a
 * rodada e o Laravel cria uma busca por alvo ativo, cobrindo os últimos `dias` dias pelo
 * endpoint /contratacoes/atualizacao do PNCP (pega também as homologações de compras antigas).
 */
class Alvo extends Model
{
    protected $table = 'forn_alvos';

    protected $fillable = ['nome', 'uf', 'codigo_ibge', 'municipio_nome', 'modalidades', 'dias', 'ativo', 'ultima_rodada_em'];

    protected $casts = [
        'modalidades' => 'array',
        'dias' => 'integer',
        'ativo' => 'boolean',
        'ultima_rodada_em' => 'datetime',
    ];

    /** Buscas criadas pelas rodadas deste alvo — sem ordenação (segura para agregar). */
    public function buscas(): HasMany
    {
        return $this->hasMany(Busca::class, 'alvo_id');
    }

    public function localLabel(): string
    {
        return ($this->municipio_nome ?: 'UF inteira').' / '.$this->uf;
    }

    public function modalidadesLabel(): string
    {
        $nomes = (array) config('fornecedores.pncp.modalidades');

        return implode(', ', array_map(fn ($m) => $nomes[(int) $m] ?? "Modalidade {$m}", (array) $this->modalidades));
    }
}
