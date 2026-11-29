<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Alvo;
use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Usuario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Ciclo de vida das buscas no PNCP (Fase 1). O trabalho pesado fica no n8n;
 * aqui só se cria o registro, a execução e o disparo.
 */
class BuscaService
{
    public const WORKFLOW = 'busca-pncp';

    public const TAMANHO_PAGINA = 20; // a API aceita 10–50 em /v1/contratacoes/publicacao

    public function __construct(private N8nService $n8n) {}

    /** Cria e dispara. Se o disparo falhar, a busca fica em "erro" com a mensagem. */
    public function criar(array $dados, Usuario $usuario): Busca
    {
        $modalidade = ! empty($dados['modalidade']) ? (int) $dados['modalidade'] : null;

        $busca = Busca::create([
            'usuario_id' => $usuario->id,
            'fonte' => 'pncp',
            'uf' => strtoupper($dados['uf']),
            'codigo_ibge' => $dados['codigo_ibge'],
            'municipio_nome' => $dados['municipio_nome'],
            'data_inicial' => $dados['data_inicial'],
            'data_final' => $dados['data_final'],
            'modalidade' => $modalidade,
            'modalidades' => $modalidade ? [$modalidade] : config('fornecedores.pncp.modalidades_padrao'),
            'progresso' => [],
            'status' => Busca::PENDENTE,
            'ultima_pagina_processada' => 0,
            'total_paginas' => 0,
            'total_contratacoes' => 0,
            'total_empresas_novas' => 0,
        ]);

        $this->iniciarExecucao($busca);

        return $busca->refresh();
    }

    /**
     * Busca da rodada diária de um alvo (Fase 3B): endpoint /contratacoes/atualizacao do PNCP,
     * que traz também as contratações antigas que foram atualizadas (homologadas) no período.
     */
    public function criarRecorrente(Alvo $alvo, string $dataInicial, string $dataFinal): Busca
    {
        $busca = Busca::create([
            'usuario_id' => null,
            'alvo_id' => $alvo->id,
            'fonte' => 'pncp',
            'endpoint' => 'atualizacao',
            'uf' => $alvo->uf,
            'codigo_ibge' => $alvo->codigo_ibge,
            'municipio_nome' => $alvo->municipio_nome,
            'data_inicial' => $dataInicial,
            'data_final' => $dataFinal,
            'modalidade' => null,
            'modalidades' => array_values(array_map('intval', (array) $alvo->modalidades)),
            'progresso' => [],
            'status' => Busca::PENDENTE,
            'ultima_pagina_processada' => 0,
            'total_paginas' => 0,
            'total_contratacoes' => 0,
            'total_empresas_novas' => 0,
        ]);

        $this->iniciarExecucao($busca);

        return $busca->refresh();
    }

    /** Continua a partir do progresso salvo (busca travada ou com erro). */
    public function retomar(Busca $busca): Busca
    {
        if ($busca->status === Busca::CONCLUIDA) {
            throw new InvalidArgumentException('A busca já foi concluída. Use "reprocessar" para rodar de novo.');
        }
        if ($busca->estaAberta() && ! $busca->estaTravada()) {
            throw new InvalidArgumentException('A busca ainda está em andamento. Só é possível retomar quando ela trava ou dá erro.');
        }

        $busca->forceFill(['status' => Busca::PENDENTE, 'erro_mensagem' => null, 'concluida_em' => null])->save();
        $this->iniciarExecucao($busca);

        return $busca->refresh();
    }

    /** Zera o progresso e roda tudo de novo (o upsert é idempotente: nada duplica). */
    public function reprocessar(Busca $busca): Busca
    {
        if ($busca->estaAberta() && ! $busca->estaTravada()) {
            throw new InvalidArgumentException('A busca está em andamento. Aguarde terminar (ou travar) para reprocessar.');
        }

        $busca->forceFill([
            'status' => Busca::PENDENTE, 'erro_mensagem' => null, 'progresso' => [],
            'ultima_pagina_processada' => 0, 'total_paginas' => 0, 'total_empresas_novas' => 0,
            'iniciada_em' => null, 'ultimo_lote_em' => null, 'concluida_em' => null,
        ])->save();
        $this->iniciarExecucao($busca);

        return $busca->refresh();
    }

    /** Execução "rodando" mais recente da busca (a que recebe os callbacks). */
    public function execucaoAtual(Busca $busca): ?Execucao
    {
        return Execucao::where('referencia_tipo', 'busca')->where('referencia_id', $busca->id)
            ->where('tipo', 'n8n')->latest('id')->first();
    }

    private function iniciarExecucao(Busca $busca): void
    {
        // Encerra execuções anteriores que ficaram abertas.
        Execucao::where('referencia_tipo', 'busca')->where('referencia_id', $busca->id)
            ->where('status', Execucao::RODANDO)->get()
            ->each(fn (Execucao $e) => $e->finalizar(Execucao::ERRO, 'Interrompida: substituída por uma nova execução da busca.'));

        $execucao = Execucao::create([
            'tipo' => 'n8n',
            'referencia_tipo' => 'busca',
            'referencia_id' => $busca->id,
            'workflow' => self::WORKFLOW,
            'status' => Execucao::RODANDO,
            'iniciada_em' => now(),
            'resumo' => json_encode(['paginas' => (object) []]),
        ]);

        try {
            $this->n8n->disparar((string) config('fornecedores.n8n.webhook_busca_pncp', ''), $this->payload($busca, $execucao));
        } catch (RuntimeException $e) {
            Log::warning("[fornecedores] busca #{$busca->id}: disparo falhou — ".$e->getMessage());
            DB::transaction(function () use ($busca, $execucao, $e) {
                $execucao->finalizar(Execucao::ERRO, $e->getMessage());
                $busca->forceFill(['status' => Busca::ERRO, 'erro_mensagem' => $e->getMessage()])->save();
            });
        }
    }

    private function payload(Busca $busca, Execucao $execucao): array
    {
        return [
            'busca_id' => $busca->id,
            'execucao_id' => $execucao->id,
            // publicacao (buscas manuais) | atualizacao (rodadas diárias dos alvos, Fase 3B)
            'endpoint' => $busca->endpoint === 'atualizacao' ? 'atualizacao' : 'publicacao',
            'filtros' => [
                'uf' => $busca->uf,
                'codigo_ibge' => $busca->codigo_ibge,
                'municipio_nome' => $busca->municipio_nome,
                // Formato exigido pela API de Consulta do PNCP: AAAAMMDD
                'data_inicial' => Carbon::parse($busca->data_inicial)->format('Ymd'),
                'data_final' => Carbon::parse($busca->data_final)->format('Ymd'),
            ],
            'modalidades' => $busca->listaModalidades(),
            // Retomada: o n8n continua de progresso[m].pagina + 1 e pula modalidades "ok".
            'progresso' => (object) ($busca->progresso ?? []),
            'tamanho_pagina' => self::TAMANHO_PAGINA,
            'callbacks' => [
                'lote' => $this->n8n->callbackUrl('lote'),
                'concluida' => $this->n8n->callbackUrl('concluida'),
                'erro' => $this->n8n->callbackUrl('erro'),
            ],
        ];
    }
}
