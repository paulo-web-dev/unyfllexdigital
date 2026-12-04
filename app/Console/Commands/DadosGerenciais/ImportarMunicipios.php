<?php

namespace App\Console\Commands\DadosGerenciais;

use App\Models\DadosGerenciais\Execucao;
use App\Services\DadosGerenciais\Instalacao;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Importa municípios da API de localidades do IBGE e faz upsert em dg_municipios por codigo_ibge.
 *   php artisan dados:importar-municipios PR SC
 *   php artisan dados:importar-municipios PR --dry-run
 * Atualiza nome, UF e (com o 003_fase1_1.sql) meso e microrregião. Nunca mexe em cliente,
 * cliente_desde, observacoes nem ultima_coleta_em.
 * Grava uma linha em dg_execucoes (tipo import).
 */
class ImportarMunicipios extends Command
{
    protected $signature = 'dados:importar-municipios
                            {ufs* : Siglas das UFs (ex.: PR SC)}
                            {--dry-run : Só mostra o que faria, sem gravar}';

    protected $description = 'Importa/atualiza municípios das UFs informadas a partir da API do IBGE (dg_municipios).';

    public function handle(): int
    {
        if (! Instalacao::tem('dg_municipios')) {
            $this->error('A tabela dg_municipios não existe. Rode antes database/dados-gerenciais/001_fase0.sql.');

            return self::FAILURE;
        }

        $ufs = array_values(array_unique(array_map(fn ($u) => strtoupper(trim($u)), (array) $this->argument('ufs'))));
        $invalidas = array_filter($ufs, fn ($u) => ! preg_match('/^[A-Z]{2}$/', $u));
        if ($invalidas) {
            $this->error('UF inválida: '.implode(', ', $invalidas).'. Use a sigla com 2 letras (ex.: PR SC).');

            return self::FAILURE;
        }

        $seco = (bool) $this->option('dry-run');
        $execucao = $seco ? null : Execucao::create([
            'tipo' => 'import', 'workflow' => 'importar-municipios', 'status' => Execucao::RODANDO,
            'iniciada_em' => now(), 'resumo' => json_encode(['ufs' => $ufs]),
        ]);

        $totais = [];
        try {
            foreach ($ufs as $uf) {
                $totais[$uf] = $this->importarUf($uf, $seco);
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            $execucao?->gravarResumo(['ufs' => $ufs, 'totais' => $totais]);
            $execucao?->finalizar(Execucao::ERRO, $e->getMessage());

            return self::FAILURE;
        }

        $this->table(['UF', 'Recebidos da API', 'Novos', 'Atualizados', 'Sem mudança'], array_map(
            fn ($uf, $t) => [$uf, $t['recebidos'], $t['novos'], $t['atualizados'], $t['iguais']],
            array_keys($totais), $totais
        ));

        if ($seco) {
            $this->warn('Dry-run: nada foi gravado.');
        } else {
            $execucao->gravarResumo(['ufs' => $ufs, 'totais' => $totais]);
            $execucao->finalizar(Execucao::SUCESSO);
            $this->info('Importação concluída.');
        }

        return self::SUCCESS;
    }

    /** @return array{recebidos:int,novos:int,atualizados:int,iguais:int} */
    private function importarUf(string $uf, bool $seco): array
    {
        $url = str_replace('{uf}', $uf, (string) config('dados_gerenciais.ibge.url_municipios'));
        $this->line("Buscando {$uf} no IBGE...");

        $resp = Http::timeout((int) config('dados_gerenciais.ibge.timeout', 30))->acceptJson()->retry(3, 2000, throw: false)->get($url);
        if (! $resp->successful()) {
            throw new \RuntimeException("IBGE respondeu HTTP {$resp->status()} para {$uf}.");
        }

        $lista = (array) $resp->json();
        if (! $lista) {
            throw new \RuntimeException("O IBGE não devolveu municípios para {$uf}. Confira a sigla.");
        }

        $regioes = Instalacao::coluna('dg_municipios', 'mesorregiao_id');
        $existentes = DB::table('dg_municipios')->where('uf', $uf)->get()->keyBy('codigo_ibge')
            ->map(fn ($m) => $regioes ? [$m->nome, $m->mesorregiao_id, $m->mesorregiao, $m->microrregiao_id, $m->microrregiao] : [$m->nome])->all();
        $t = ['recebidos' => count($lista), 'novos' => 0, 'atualizados' => 0, 'iguais' => 0];
        $agora = now();

        foreach ($lista as $m) {
            $codigo = str_pad((string) ($m['id'] ?? ''), 7, '0', STR_PAD_LEFT);
            $nome = trim((string) ($m['nome'] ?? ''));
            if (! preg_match('/^\d{7}$/', $codigo) || $nome === '') {
                continue;
            }
            $micro = is_array($m['microrregiao'] ?? null) ? $m['microrregiao'] : [];
            $meso = is_array($micro['mesorregiao'] ?? null) ? $micro['mesorregiao'] : [];
            $linha = ['codigo_ibge' => $codigo, 'nome' => mb_substr($nome, 0, 120), 'uf' => $uf, 'created_at' => $agora, 'updated_at' => $agora];
            $novo = [$linha['nome']];
            if ($regioes) {
                $linha += [
                    'mesorregiao_id' => isset($meso['id']) ? (int) $meso['id'] : null, 'mesorregiao' => isset($meso['nome']) ? mb_substr((string) $meso['nome'], 0, 120) : null,
                    'microrregiao_id' => isset($micro['id']) ? (int) $micro['id'] : null, 'microrregiao' => isset($micro['nome']) ? mb_substr((string) $micro['nome'], 0, 120) : null,
                ];
                $novo = [$linha['nome'], $linha['mesorregiao_id'], $linha['mesorregiao'], $linha['microrregiao_id'], $linha['microrregiao']];
            }

            if (! array_key_exists($codigo, $existentes)) {
                // Pode existir com outra UF (não deveria): o upsert abaixo corrige.
                $t['novos']++;
            } elseif (array_map(fn ($v) => $v === null ? null : (string) $v, $existentes[$codigo]) !== array_map(fn ($v) => $v === null ? null : (string) $v, $novo)) {
                $t['atualizados']++;
            } else {
                $t['iguais']++;

                continue;
            }

            if (! $seco) {
                DB::table('dg_municipios')->upsert(
                    [$linha],
                    ['codigo_ibge'],
                    array_merge(['nome', 'uf', 'updated_at'], $regioes ? ['mesorregiao_id', 'mesorregiao', 'microrregiao_id', 'microrregiao'] : [])
                );
            }
        }

        return $t;
    }
}
