<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;

class ResumoMunicipioAno extends Model
{
    protected $table = 'dg_resumos_municipio_ano';

    protected $fillable = [
        'codigo_ibge', 'ano', 'total_contratado', 'total_capacitacao', 'total_unyflex', 'total_unyflex_capacitacao',
        'qtd_contratacoes', 'qtd_capacitacao', 'qtd_contratos_avulsos', 'qtd_sem_fornecedor', 'qtd_so_estimado', 'qtd_orgaos', 'recalculado_em',
    ];

    protected $casts = ['ano' => 'integer', 'recalculado_em' => 'datetime'];
}
