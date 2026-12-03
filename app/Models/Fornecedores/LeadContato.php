<?php

namespace App\Models\Fornecedores;

use App\Services\Fornecedores\Formatador;
use App\Services\Fornecedores\Provedores\Normalizador;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pessoa de contato do lead (010): nome, cargo, telefone (só dígitos), WhatsApp, e-mail.
 * No máximo 1 principal por lead (coluna gerada principal_lead + UNIQUE). Regras em LeadContatoService.
 */
class LeadContato extends Model
{
    /** Sugestões do campo cargo/área (texto livre). */
    public const CARGOS = ['Diretor', 'Sócio', 'Comercial', 'Licitações', 'Financeiro', 'RH', 'Contabilidade'];

    protected $table = 'forn_lead_contatos';

    protected $fillable = ['lead_id', 'nome', 'cargo', 'telefone', 'tem_whatsapp', 'email', 'observacao', 'principal', 'telefone_invalido', 'criado_por'];

    protected $casts = [
        'tem_whatsapp' => 'boolean',
        'principal' => 'boolean',
        'telefone_invalido' => 'boolean',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function criador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'criado_por');
    }

    /** Telefone utilizável (válido e não marcado inválido), só dígitos. */
    public function telefoneValido(): ?string
    {
        if (! $this->telefone || $this->telefone_invalido) {
            return null;
        }

        return Normalizador::telefone($this->telefone);
    }

    /** "Dailton · Diretor" */
    public function rotulo(string $sep = ' · '): string
    {
        return $this->nome.($this->cargo ? $sep.$this->cargo : '');
    }

    /** "Hellen (RH)" — usado na timeline ("Ligação para Hellen (RH)"). */
    public function rotuloCurto(): string
    {
        return $this->nome.($this->cargo ? " ({$this->cargo})" : '');
    }

    /** "Dailton - Diretor - (44) 99999-9999" (botão Copiar). */
    public function textoCopia(): string
    {
        $partes = [$this->nome];
        if ($this->cargo) {
            $partes[] = $this->cargo;
        }
        if ($this->telefone) {
            $partes[] = Formatador::telefone($this->telefone);
        } elseif ($this->email) {
            $partes[] = $this->email;
        }

        return implode(' - ', $partes);
    }

    public function telefoneFormatado(): string
    {
        return $this->telefone ? Formatador::telefone($this->telefone) : '';
    }
}
