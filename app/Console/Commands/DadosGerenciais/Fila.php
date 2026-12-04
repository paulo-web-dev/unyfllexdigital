<?php

namespace App\Console\Commands\DadosGerenciais;

use App\Services\DadosGerenciais\FilaService;
use App\Services\DadosGerenciais\Instalacao;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Uma volta da fila das coletas em lote (Fase 1.1). Roda a cada minuto pelo agendador
 * (app/Console/Kernel.php, com withoutOverlapping) — em produção o cron do host chama
 *   docker exec -u www-data unyfllexdigital php artisan schedule:run
 * Faz: coletas de lote travadas → erro; reenvios automáticos vencidos → fila; volta da
 * concorrência depois de 2 h sem 429; preenche as vagas (exceto na janela de pausa ou com disco
 * abaixo do mínimo); conclui os lotes sem pendências; grava a hora da volta (aviso na tela do lote).
 * Não grava arquivo nenhum além do log padrão do Laravel (storage/logs, usuário www-data).
 */
class Fila extends Command
{
    protected $signature = 'dados:fila {--silencioso : Não imprime nada quando não houve mudança}';

    protected $description = 'Dados Gerenciais: anda a fila das coletas em lote (reenvios, travadas, 429, vagas).';

    public function handle(FilaService $fila): int
    {
        if (! Instalacao::fase11()) {
            if (! $this->option('silencioso')) {
                $this->warn('Fase 1.1 não instalada (database/dados-gerenciais/003_fase1_1.sql): nada a fazer.');
            }

            return self::SUCCESS;
        }

        try {
            $r = $fila->tick();
        } catch (Throwable $e) {
            Log::error('[dados] dados:fila: '.$e->getMessage());
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $mudou = $r['travadas'] || $r['reenviadas'] || $r['concorrencia_restaurada'] || $r['iniciadas'];
        if ($mudou || ! $this->option('silencioso')) {
            $this->line(sprintf(
                'travadas→erro: %d · reenviadas: %d · concorrência restaurada: %s · iniciadas: %d · rodando: %d de %d',
                $r['travadas'], $r['reenviadas'], $r['concorrencia_restaurada'] ? 'sim' : 'não', $r['iniciadas'], $r['ocupadas'], $r['limite']
            ).($r['bloqueio'] ? ' · sem despachar: '.$r['bloqueio'] : ''));
        }

        return self::SUCCESS;
    }
}
