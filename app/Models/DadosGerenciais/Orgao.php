<?php

namespace App\Models\DadosGerenciais;

use App\Services\DadosGerenciais\Texto;
use Illuminate\Database\Eloquent\Model;

/** Órgão público (dg_orgaos), upsert por CNPJ. `tipo` inferido pelo nome; editado → tipo_manual = 1. */
class Orgao extends Model
{
    public const TIPOS = [
        'prefeitura' => 'Prefeitura',
        'camara' => 'Câmara',
        'autarquia' => 'Autarquia / fundação',
        'fundo' => 'Fundo',
        'consorcio' => 'Consórcio',
        'rpps' => 'Previdência (RPPS)',
        'outro' => 'Outro',
    ];

    protected $table = 'dg_orgaos';

    protected $fillable = ['cnpj', 'razao_social', 'esfera', 'poder', 'codigo_ibge', 'tipo', 'tipo_manual'];

    protected $casts = ['tipo_manual' => 'boolean'];

    /** Tipo pelo nome do órgão. A ordem importa: "FUNDO MUNICIPAL DE PREVIDÊNCIA" = rpps. */
    public static function inferirTipo(?string $nome): string
    {
        $n = ' '.Texto::normalizar($nome).' ';

        return match (true) {
            str_contains($n, ' camara ') => 'camara',
            str_contains($n, ' consorcio ') => 'consorcio',
            (bool) preg_match('/ (previdencia|previdenciario|rpps|aposentadoria) /', $n) => 'rpps',
            str_contains($n, ' fundo ') => 'fundo',
            (bool) preg_match('/ (saae|samae|autarquia|instituto|fundacao|servico autonomo|agencia|departamento autonomo) /', $n) => 'autarquia',
            (bool) preg_match('/ (municipio|prefeitura) /', $n) => 'prefeitura',
            default => 'outro',
        };
    }

    public function tipoLabel(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }
}
