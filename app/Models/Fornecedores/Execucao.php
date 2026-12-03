<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;

/**
 * Log de cada execução de automação: n8n, chamada à IA, PNCP, importação.
 * resumo: JSON em texto (contadores, páginas recebidas etc.).
 */
class Execucao extends Model
{
    public const TIPOS = ['n8n', 'ia', 'pncp', 'import', 'enriquecimento', 'crm', 'atas', 'lp', 'pagamento'];

    public const TIPOS_ROTULOS = [
        'n8n' => 'n8n', 'ia' => 'IA', 'pncp' => 'PNCP', 'import' => 'Importação',
        'enriquecimento' => 'Enriquecimento', 'crm' => 'CRM', 'atas' => 'Atas', 'lp' => 'LP', 'pagamento' => 'Pagamento',
    ];

    public const RODANDO = 'rodando';

    public const SUCESSO = 'sucesso';

    public const ERRO = 'erro';

    protected $table = 'forn_execucoes';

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
        if ($this->referencia_tipo === 'busca' && $this->referencia_id) {
            return route('forn.buscas.show', $this->referencia_id);
        }
        if ($this->referencia_tipo === 'documento' && $this->referencia_id) {
            return route('forn.atas.show', $this->referencia_id);
        }
        if ($this->referencia_tipo === 'proposta' && $this->referencia_id) {
            return route('forn.propostas.show', $this->referencia_id);
        }
        if ($this->referencia_tipo === 'lead' && $this->referencia_id) {
            return route('forn.leads.show', $this->referencia_id);
        }

        return null;
    }
}
