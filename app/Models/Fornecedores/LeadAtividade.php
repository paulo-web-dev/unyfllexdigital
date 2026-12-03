<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Atividade da timeline do lead. Tarefas/retornos = atividades com agendado_para
 * (pendentes enquanto concluido_em for null).
 */
class LeadAtividade extends Model
{
    public const TIPOS = [
        'ligacao' => 'Ligação', 'whatsapp' => 'WhatsApp', 'email' => 'E-mail', 'nota' => 'Nota',
        'mudanca_etapa' => 'Mudança de etapa', 'tarefa' => 'Retorno/tarefa', 'proposta' => 'Proposta',
    ];

    public const RESULTADOS = [
        'atendeu' => 'Atendeu', 'nao_atendeu' => 'Não atendeu', 'caixa_postal' => 'Caixa postal',
        'numero_invalido' => 'Número inválido', 'retornar' => 'Retornar', 'sem_interesse' => 'Sem interesse',
        'interessado' => 'Interessado',
    ];

    protected $table = 'forn_lead_atividades';

    // contato_id, telefone e contato_rotulo só existem depois do 010 (só são gravados quando Instalacao::contatos()).
    protected $fillable = ['lead_id', 'usuario_id', 'tipo', 'resultado', 'descricao', 'agendado_para', 'concluido_em', 'contato_id', 'telefone', 'contato_rotulo'];

    protected $casts = [
        'agendado_para' => 'datetime',
        'concluido_em' => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** Contato com quem falou (010). O rótulo gravado vale mesmo se o contato for editado ou removido. */
    public function contato(): BelongsTo
    {
        return $this->belongsTo(LeadContato::class, 'contato_id');
    }

    public function tipoLabel(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }

    public function resultadoLabel(): ?string
    {
        return $this->resultado ? (self::RESULTADOS[$this->resultado] ?? $this->resultado) : null;
    }

    public function estaPendente(): bool
    {
        return $this->agendado_para !== null && $this->concluido_em === null;
    }
}
