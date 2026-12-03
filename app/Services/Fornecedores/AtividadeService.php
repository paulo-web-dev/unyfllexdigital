<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\LeadContato;
use App\Models\Fornecedores\Usuario;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Registro do dia a dia: ligações (com etapa automática), retornos agendados, WhatsApp, notas.
 *   qualquer ligação registrada libera o WhatsApp (regra de 01/12/2026: inclusive não atendeu/caixa postal)
 *   atendeu        → contatado (se estava em novo/em_rota)
 *   retornar       → exige data/hora; cria tarefa na agenda; contatado
 *   interessado    → interessado
 *   sem_interesse  → perdido ("Sem interesse")
 *   numero_invalido→ marca o telefone discado como inválido (em todo o lead: contatos e empresa)
 * Com o 010, a ligação e o WhatsApp gravam com quem foi (contato_id, telefone, contato_rotulo).
 *   nao_atendeu / caixa_postal → só registra a tentativa
 */
class AtividadeService
{
    /** Resultados que indicam que alguém atendeu a ligação (marcam primeiro_atendimento_em). */
    public const ATENDIDOS = ['atendeu', 'retornar', 'interessado', 'sem_interesse'];

    public function __construct(private LeadService $leads, private ScoreService $score, private LeadContatoService $contatos) {}

    /**
     * @param  string|null  $retornoLocal  data/hora digitada (horário de Brasília), ex. "2026-11-28T14:30"
     * @param  string|null  $telefone  número discado, ou a seleção da tela: "c:{id}" (contato) / "e:{tel}" (empresa)
     */
    public function registrarContato(Lead $lead, Usuario $autor, string $resultado, ?string $observacao = null, ?string $retornoLocal = null, ?string $telefone = null): LeadAtividade
    {
        if (! array_key_exists($resultado, LeadAtividade::RESULTADOS)) {
            throw new InvalidArgumentException('Resultado inválido.');
        }
        if ($lead->etapa === 'opt_out') {
            throw new InvalidArgumentException('Lead em opt-out: nenhum contato pode ser registrado.');
        }
        $retorno = Tempo::paraUtc($retornoLocal);
        if ($resultado === 'retornar' && ! $retorno) {
            throw new InvalidArgumentException('Informe a data e a hora do retorno.');
        }
        if ($retorno && $retorno->lt(now()->subMinutes(5))) {
            throw new InvalidArgumentException('O retorno precisa ser agendado para o futuro.');
        }

        [$contato, $tel] = $this->contatos->resolver($lead, $telefone, false);

        return DB::transaction(function () use ($lead, $autor, $resultado, $observacao, $retorno, $contato, $tel) {
            $obs = $observacao !== null ? trim($observacao) : null;
            $ligacao = LeadAtividade::create([
                'lead_id' => $lead->id, 'usuario_id' => $autor->id, 'tipo' => 'ligacao', 'resultado' => $resultado,
                'descricao' => $obs ? mb_substr($obs, 0, 5000) : null, 'concluido_em' => now(),
            ] + $this->com($contato, $tel));

            $lead->ultimo_contato_em = now();
            $lead->marcarLigacaoRegistrada(); // libera o WhatsApp já nesta requisição
            if (in_array($resultado, self::ATENDIDOS, true) && ! $lead->primeiro_atendimento_em) {
                $lead->primeiro_atendimento_em = now();
            }
            $lead->save();

            match ($resultado) {
                'atendeu', 'retornar' => in_array($lead->etapa, ['novo', 'em_rota'], true) ? $this->leads->mudarEtapa($lead, 'contatado', $autor) : null,
                'interessado' => in_array($lead->etapa, ['novo', 'em_rota', 'contatado'], true) ? $this->leads->mudarEtapa($lead, 'interessado', $autor) : null,
                'sem_interesse' => ! in_array($lead->etapa, ['perdido', 'matriculado'], true) ? $this->leads->mudarEtapa($lead, 'perdido', $autor, 'Sem interesse') : null,
                'numero_invalido' => $this->contatos->marcarTelefoneInvalido($lead, $tel),
                default => null,
            };

            if ($retorno) {
                $this->agendar($lead, $autor, $retorno, $resultado === 'retornar' ? 'Retornar ligação'.($obs ? ': '.$obs : '') : ($obs ?: 'Nova tentativa de contato'));
            }

            return $ligacao;
        });
    }

    /** Cria uma tarefa/retorno na agenda do responsável (ou do autor) e atualiza a próxima ação. */
    public function agendar(Lead $lead, Usuario $autor, CarbonInterface $quandoUtc, string $descricao): LeadAtividade
    {
        $tarefa = LeadAtividade::create([
            'lead_id' => $lead->id,
            'usuario_id' => $lead->responsavel_id ?: $autor->id,
            'tipo' => 'tarefa',
            'descricao' => mb_substr($descricao, 0, 5000),
            'agendado_para' => $quandoUtc,
        ]);
        $this->recalcularProximaAcao($lead);

        return $tarefa;
    }

    public function concluirTarefa(LeadAtividade $tarefa, Usuario $autor): void
    {
        if ($tarefa->concluido_em) {
            return;
        }
        $tarefa->forceFill(['concluido_em' => now()])->save();
        $this->recalcularProximaAcao($tarefa->lead);
    }

    /**
     * WhatsApp só depois de uma ligação registrada, de qualquer resultado (opt-in da Meta), ou quando a
     * pessoa pediu contato pelo WhatsApp na pré-inscrição da LP. Registra a atividade.
     */
    public function registrarWhatsapp(Lead $lead, Usuario $autor, string $telefone, ?LeadContato $contato = null): LeadAtividade
    {
        if (! $lead->podeWhatsapp()) {
            throw new InvalidArgumentException($lead->etapa === 'opt_out'
                ? 'Lead em opt-out: nenhum contato pode ser feito.'
                : 'Registre uma tentativa de ligação antes de abrir o WhatsApp.');
        }

        // Abrir o WhatsApp conta como contato: atualiza o último contato (e tira o lead da faixa
        // "pré-inscrição LP sem contato" da geração de rotas).
        $lead->forceFill(['ultimo_contato_em' => now()])->save();

        $contato ??= $lead->contatoDoTelefone($telefone);

        return LeadAtividade::create([
            'lead_id' => $lead->id, 'usuario_id' => $autor->id, 'tipo' => 'whatsapp', 'concluido_em' => now(),
            'descricao' => 'Conversa aberta no WhatsApp'.($contato ? ' com '.$contato->rotuloCurto() : '').' ('.Formatador::telefone($telefone).')',
        ] + $this->com($contato, $telefone));
    }

    public function registrarNota(Lead $lead, Usuario $autor, string $texto): LeadAtividade
    {
        return LeadAtividade::create([
            'lead_id' => $lead->id, 'usuario_id' => $autor->id, 'tipo' => 'nota', 'concluido_em' => now(),
            'descricao' => mb_substr(trim($texto), 0, 5000),
        ]);
    }

    public function recalcularProximaAcao(Lead $lead): void
    {
        $proxima = LeadAtividade::where('lead_id', $lead->id)->whereNotNull('agendado_para')->whereNull('concluido_em')->min('agendado_para');
        $lead->forceFill(['proxima_acao_em' => $proxima])->save();
    }

    /** Colunas do 010 (com quem foi). Sem o 010, nada (as colunas não existem). */
    private function com(?LeadContato $contato, ?string $telefone): array
    {
        if (! Instalacao::contatos()) {
            return [];
        }

        return [
            'contato_id' => $contato?->id,
            'telefone' => $telefone ? mb_substr(preg_replace('/\D/', '', $telefone), 0, 11) : null,
            'contato_rotulo' => $contato ? mb_substr($contato->rotuloCurto(), 0, 240) : ($telefone ? 'telefone da empresa' : null),
        ];
    }
}
