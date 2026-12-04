<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;

/**
 * Log de cada execução de automação (dg_execucoes): n8n, IA, PNCP, importação, classificação.
 * resumo: JSON em texto (contadores, lotes recebidos etc.).
 */
class Execucao extends Model
{
    public const TIPOS = ['n8n', 'ia', 'pncp', 'import', 'classificacao', 'fila'];

    public const TIPOS_ROTULOS = [
        'n8n' => 'n8n', 'ia' => 'IA', 'pncp' => 'PNCP', 'import' => 'Importação', 'classificacao' => 'Classificação', 'fila' => 'Fila de coletas',
    ];

    public const RODANDO = 'rodando';

    public const SUCESSO = 'sucesso';

    public const ERRO = 'erro';

    protected $table = 'dg_execucoes';

    protected $fillable = [
        'tipo', 'referencia_tipo', 'referencia_id', 'workflow', 'status', 'iniciada_em', 'finalizada_em',
        'duracao_ms', 'modelo_ia', 'tokens_entrada', 'tokens_saida', 'custo_estimado', 'resumo', 'erro',
    ];

    protected $casts = [
        'referencia_id' => 'integer',
        'iniciada_em' => 'datetime',
        'finalizada_em' => 'datetime',
        'duracao_ms' => 'integer',
        'tokens_entrada' => 'integer',
        'tokens_saida' => 'integer',
        'custo_estimado' => 'decimal:6',
    ];

    /** resumo como array (vazio se não for JSON). */
    public function resumoArray(): array
    {
        $dados = json_decode((string) $this->resumo, true);

        return is_array($dados) ? $dados : [];
    }

    public function gravarResumo(array $resumo): void
    {
        $this->forceFill(['resumo' => json_encode($resumo, JSON_UNESCAPED_UNICODE)])->save();
    }

    public function finalizar(string $status, ?string $erro = null): void
    {
        $fim = now();
        $this->forceFill([
            'status' => $status,
            'finalizada_em' => $fim,
            'duracao_ms' => $this->iniciada_em ? (int) $this->iniciada_em->diffInMilliseconds($fim) : null,
            // TEXT = 64 KB em bytes; 16 mil caracteres cabem mesmo com acentos (até 4 bytes cada).
            'erro' => $erro !== null ? mb_substr($erro, 0, 16000) : $this->erro,
        ])->save();
    }

    public function referenciaUrl(): ?string
    {
        if ($this->referencia_tipo === 'coleta' && $this->referencia_id) {
            return route('dg.coletas.show', $this->referencia_id);
        }
        if ($this->referencia_tipo === 'lote' && $this->referencia_id) {
            return route('dg.coletas.lotes.show', $this->referencia_id);
        }

        return null;
    }
}
