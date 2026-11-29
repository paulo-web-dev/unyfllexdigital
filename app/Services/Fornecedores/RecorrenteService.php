<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Alvo;
use App\Models\Fornecedores\Busca;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Buscas recorrentes (Fase 3B). Todo dia o n8n (workflow buscas-recorrentes) chama a rodada:
 * para cada alvo ativo, uma busca cobrindo os últimos `dias` dias (padrão 2: ontem e hoje,
 * horário de Brasília) pelo endpoint /contratacoes/atualizacao. Sem duplicar: chave única
 * (alvo, data_inicial, data_final) — rodar duas vezes no mesmo dia não cria outra busca.
 */
class RecorrenteService
{
    public function __construct(private BuscaService $buscas) {}

    /** @return array{alvos: int, criadas: int[], existentes: int, erros: string[]} */
    public function rodar(?array $alvoIds = null): array
    {
        $r = ['alvos' => 0, 'criadas' => [], 'existentes' => 0, 'erros' => []];
        $alvos = Alvo::query()->where('ativo', true)
            ->when($alvoIds !== null, fn ($q) => $q->whereIn('id', $alvoIds))
            ->orderBy('id')->get();

        foreach ($alvos as $alvo) {
            $r['alvos']++;
            [$ini, $fim] = $this->periodo($alvo);
            if (Busca::where('alvo_id', $alvo->id)->whereDate('data_inicial', $ini)->whereDate('data_final', $fim)->exists()) {
                $r['existentes']++;

                continue;
            }
            try {
                $busca = $this->buscas->criarRecorrente($alvo, $ini, $fim);
                $r['criadas'][] = $busca->id;
            } catch (QueryException $e) {
                $r['existentes']++; // corrida com outra chamada: a chave única segurou
            } catch (Throwable $e) {
                $r['erros'][] = "{$alvo->nome}: ".mb_substr($e->getMessage(), 0, 200);
            }
            $alvo->forceFill(['ultima_rodada_em' => now()])->save();
        }

        return $r;
    }

    /** [data_inicial, data_final] no formato Y-m-d (Brasília). */
    public function periodo(Alvo $alvo): array
    {
        $hoje = Carbon::parse(Tempo::hoje());

        return [$hoje->copy()->subDays(max(1, (int) $alvo->dias) - 1)->toDateString(), $hoje->toDateString()];
    }

    /** Últimas rodadas (buscas recorrentes) com o volume de cada uma, mais recentes primeiro. */
    public function rodadas(int $limite = 30, ?int $alvoId = null): Collection
    {
        return Busca::query()->whereNotNull('alvo_id')
            ->when($alvoId, fn ($q) => $q->where('alvo_id', $alvoId))
            ->with('alvo:id,nome,uf')
            ->orderByDesc('id')->limit($limite)->get();
    }
}
