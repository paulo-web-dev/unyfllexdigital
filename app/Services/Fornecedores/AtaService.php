<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\Documento;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\Participacao;
use App\Models\Fornecedores\Usuario;
use App\Rules\CnpjValido;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Atas com IA (Fase 3). O n8n orquestra; o Laravel decide e grava:
 *
 *   1. GET  atas/pendentes  → reserva contratações (fila) e abre uma execução tipo "atas"
 *   2. n8n lista os anexos de cada contratação no PNCP
 *   3. POST atas/arquivos   → escolhe os candidatos pelo título e cria forn_documentos
 *   4. POST atas/documento  → baixa o PDF (só pncp.gov.br), deduplica por SHA-256, extrai com
 *                             a IA (ClaudeService) e grava as participações (origem ata_ia)
 *   5. POST atas/final      → fecha a execução
 *
 * Fila: só contratações pedidas pelo botão "Processar atas", a menos que Configurações ›
 * "Processar atas automaticamente" esteja ligado (aí entram também as que têm resultado).
 *
 * Precedência ao gravar: linha revisada por humano nunca é tocada; linha da API só muda quando
 * a ata traz inabilitado/desclassificado (informação que a API não tem) ou completa o valor da
 * proposta. Tudo o que muda fica em forn_documentos.alteracoes — "Rejeitar" desfaz.
 */
class AtaService
{
    public const WORKFLOW = 'atas-pncp';

    public const PERDEDORES = ['inabilitado', 'desclassificado'];

    public const FINAIS_CONTRATACAO = ['ok', 'sem_ata', 'pulada'];

    /** Marca do documento que ficou para o dia seguinte (limite diário). Não gasta tentativa. */
    public const ADIADO = 'Adiado: limite diário de leituras.';

    public function __construct(
        private ConfigService $config,
        private N8nService $n8n,
        private ClaudeService $claude,
        private LeadService $leads,
        private ScoreService $score,
    ) {}

    public function maxTentativas(): int
    {
        return max(1, (int) config('fornecedores.atas.max_tentativas', 3));
    }

    // ================================================================= fila

    /**
     * Fila: pedidos manuais sempre; com o modo automático ATIVO (ligado + cotação preenchida),
     * também as contratações homologadas das modalidades escolhidas (padrão: pregão e concorrência
     * eletrônicos). Os limites diários valem para tudo (ver limiteDiario()).
     */
    public function fila(): Builder
    {
        $max = $this->maxTentativas();
        $automatico = $this->automaticoAtivo();
        $modalidades = $this->modalidadesAuto();

        return Contratacao::query()
            ->whereNotNull('orgao_cnpj')->whereNotNull('ano_compra')->whereNotNull('sequencial_compra')
            ->where(fn ($w) => $w->where('atas_status', 'pendente')
                ->orWhere(fn ($e) => $e->where('atas_status', 'erro')->where('atas_tentativas', '<', $max)))
            ->where(function ($w) use ($automatico, $modalidades) {
                $w->whereNotNull('atas_solicitado_em');
                if ($automatico) {
                    $w->orWhere(fn ($a) => $a
                        ->when($modalidades, fn ($q) => $q->whereIn('modalidade', $modalidades))
                        ->where(fn ($h) => $h->where('valor_homologado', '>', 0)
                            ->orWhereExists(fn ($x) => $x->from('forn_contratacao_itens as i')
                                ->whereColumn('i.contratacao_id', 'forn_contratacoes.id')->where('i.tem_resultado', true))));
                }
            });
    }

    /**
     * "Retorno das atas" no mês corrente (Brasília): documentos lidos, % que trouxe perdedor,
     * custo (todas as chamadas à IA de documento, inclusive as que falharam), leads gerados por
     * ata e custo por lead. Valores em US$; em R$ só com a cotação preenchida.
     */
    public function retornoMes(): array
    {
        $ini = Tempo::agora()->startOfMonth()->utc();
        $lidos = Documento::query()->whereIn('status_extracao', [Documento::EXTRAIDO, Documento::SEM_PARTICIPANTES])->where('extraido_em', '>=', $ini);
        $nLidos = (clone $lidos)->count();
        $comPerdedor = Instalacao::fase3b() ? (clone $lidos)->where('perdedores', '>', 0)->count() : 0;
        $chamadas = Execucao::query()->where('tipo', 'ia')->where('referencia_tipo', 'documento')->where('iniciada_em', '>=', $ini);
        $nChamadas = (clone $chamadas)->count();
        $custoUsd = round((float) (clone $chamadas)->sum('custo_estimado'), 6);
        $leads = Instalacao::fase3b() ? Lead::query()->whereNotNull('origem_documento_id')->where('created_at', '>=', $ini)->count() : 0;
        $medioGeral = Instalacao::fase3b() ? Documento::query()->whereNotNull('custo_usd')->avg('custo_usd') : null;
        $cot = $this->cotacao();
        $brl = fn (?float $usd) => $usd !== null && $cot !== null ? round($usd * $cot, 2) : null;

        $r = [
            'documentos_lidos' => $nLidos,
            'com_perdedor' => $comPerdedor,
            'pct_com_perdedor' => $nLidos ? round(100 * $comPerdedor / $nLidos, 1) : null,
            'leituras_ia' => $nChamadas,
            'custo_usd' => $custoUsd,
            'leads_gerados' => $leads,
            'custo_medio_usd' => $nChamadas ? round($custoUsd / $nChamadas, 6) : null,
            'custo_medio_geral_usd' => $medioGeral !== null ? round((float) $medioGeral, 6) : null,
            'custo_por_lead_usd' => $leads ? round($custoUsd / $leads, 6) : null,
            'cotacao' => $cot,
        ];
        foreach (['custo', 'custo_medio', 'custo_medio_geral', 'custo_por_lead'] as $k) {
            $r[$k.'_brl'] = $brl($r[$k.'_usd']);
        }

        return $r;
    }

    /** Modo automático só roda ligado E com a cotação do dólar preenchida (para o teto em R$). */
    public function automaticoAtivo(): bool
    {
        return (bool) $this->config->get('atas_automatico') && $this->cotacao() !== null;
    }

    public function cotacao(): ?float
    {
        $c = $this->config->get('cotacao_dolar');

        return is_numeric($c) && (float) $c > 0 ? (float) $c : null;
    }

    public function modalidadesAuto(): array
    {
        return array_values(array_filter(array_map('intval', (array) $this->config->get('atas_modalidades_auto'))));
    }

    /**
     * Uso do dia (Brasília): leituras pela IA (chamadas tipo "ia" de documento, inclusive as que
     * falharam — também custam) e custo em US$ → R$ pela cotação. 'atingido' diz qual limite parou.
     */
    public function limiteDiario(): array
    {
        $inicio = Tempo::inicioDoDiaUtc();
        $base = Execucao::query()->where('tipo', 'ia')->where('referencia_tipo', 'documento')->where('iniciada_em', '>=', $inicio);
        $docs = (clone $base)->count();
        $custoUsd = round((float) (clone $base)->sum('custo_estimado'), 6);
        $cotacao = $this->cotacao();
        $custoBrl = $cotacao !== null ? round($custoUsd * $cotacao, 2) : null;
        $maxDocs = max(0, (int) $this->config->get('atas_limite_documentos_dia'));
        $maxBrl = max(0.0, (float) $this->config->get('atas_limite_custo_dia_brl'));

        $atingido = null;
        if ($docs >= $maxDocs) {
            $atingido = "limite de {$maxDocs} documento(s) por dia";
        } elseif ($custoBrl !== null && $custoBrl >= $maxBrl) {
            $atingido = 'limite de R$ '.number_format($maxBrl, 2, ',', '.').' por dia';
        }

        return [
            'documentos' => $docs, 'max_documentos' => $maxDocs, 'restantes' => max(0, $maxDocs - $docs),
            'custo_usd' => $custoUsd, 'custo_brl' => $custoBrl, 'max_brl' => $maxBrl, 'cotacao' => $cotacao,
            'atingido' => $atingido,
        ];
    }

    public function contarPendentes(): int
    {
        try {
            return Instalacao::fase3() ? $this->fila()->count() : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Reserva até $limite contratações. Sem pendentes: não abre execução (o agendamento do n8n
     * roda a cada 30 min e não deve encher o log).
     */
    public function reservar(int $limite): array
    {
        $limite = max(1, min($limite, 50));
        $uso = $this->limiteDiario();
        if ($uso['atingido']) {
            return ['execucao_id' => null, 'contratacoes' => [], 'motivo' => 'Atingido o '.$uso['atingido'].'. Continua amanhã.'];
        }

        return DB::transaction(function () use ($limite) {
            // Reservas esquecidas (n8n caiu no meio) voltam para a fila.
            Contratacao::where('atas_status', 'processando')
                ->where('atas_reservado_em', '<', now()->subMinutes((int) config('fornecedores.atas.reserva_minutos', 90)))
                ->update(['atas_status' => 'pendente', 'atas_reservado_em' => null]);

            $lista = $this->fila()
                ->orderByRaw('CASE WHEN atas_solicitado_em IS NULL THEN 1 ELSE 0 END')
                ->orderBy('atas_solicitado_em')
                ->orderByDesc('data_publicacao')
                ->orderBy('id')
                ->limit($limite)
                ->lockForUpdate()
                ->get(['id', 'numero_controle_pncp', 'orgao_cnpj', 'ano_compra', 'sequencial_compra']);

            if ($lista->isEmpty()) {
                return ['execucao_id' => null, 'contratacoes' => []];
            }

            Contratacao::whereIn('id', $lista->pluck('id'))->update(['atas_status' => 'processando', 'atas_reservado_em' => now()]);

            $execucao = Execucao::create([
                'tipo' => 'atas',
                'workflow' => self::WORKFLOW,
                'status' => Execucao::RODANDO,
                'iniciada_em' => now(),
                'resumo' => json_encode(['contratacoes' => $lista->pluck('id')->all(), 'totais' => (object) []], JSON_UNESCAPED_UNICODE),
            ]);

            $modelo = (string) config('fornecedores.atas.url_arquivos');

            return [
                'execucao_id' => $execucao->id,
                'contratacoes' => $lista->map(fn ($c) => [
                    'contratacao_id' => $c->id,
                    'numero_controle_pncp' => $c->numero_controle_pncp,
                    'url_arquivos' => strtr($modelo, ['{cnpj}' => $c->orgao_cnpj, '{ano}' => $c->ano_compra, '{sequencial}' => $c->sequencial_compra]),
                ])->all(),
            ];
        });
    }

    // ================================================================= arquivos

    /**
     * Recebe a lista de anexos de uma contratação (campos da API do PNCP, sem tradução) e devolve
     * os ids dos documentos que o n8n deve pedir para processar.
     */
    public function registrarArquivos(Contratacao $c, ?Execucao $ex, bool $ok, ?int $statusHttp, ?string $erro, array $arquivos): array
    {
        $cont = ['contratacoes_listadas' => 1, 'arquivos_listados' => 0, 'candidatos' => 0];

        if (! $ok && $statusHttp !== 404) {
            $tent = (int) $c->atas_tentativas + 1;
            $c->forceFill([
                'atas_status' => 'erro',
                'atas_tentativas' => $tent,
                'atas_erro' => mb_substr('Falha ao listar anexos no PNCP'.($statusHttp ? " (HTTP {$statusHttp})" : '').($erro ? ': '.$erro : ''), 0, 500),
                'atas_reservado_em' => null,
            ])->save();
            $this->acumular($ex, $cont + ['erros_listagem' => 1]);

            return ['documentos' => []];
        }

        // Sistema que publica ata só com o vencedor (Configurações › "Sistemas a pular"): nem lê.
        if ($sistema = $this->sistemaPulado($c)) {
            $c->forceFill([
                'atas_status' => Instalacao::fase3b() ? 'pulada' : 'sem_ata',
                'atas_erro' => mb_substr("Pulada: sistema \"{$sistema}\" está em Configurações › Sistemas a pular (ata só com o vencedor).", 0, 500),
                'atas_processadas' => true, 'atas_processadas_em' => now(), 'atas_reservado_em' => null,
            ])->save();
            $this->acumular($ex, $cont + ['puladas_sistema' => 1]);

            return ['documentos' => []];
        }

        $max = $this->maxTentativas();
        $candidatos = [];
        foreach ($ok ? $arquivos : [] as $a) {
            $a = (array) $a;
            $cont['arquivos_listados']++;
            $seq = (int) ($a['sequencialDocumento'] ?? 0);
            $url = (string) ($a['url'] ?? $a['uri'] ?? '');
            $titulo = trim((string) ($a['titulo'] ?? ''));
            if ($seq <= 0 || ($a['statusAtivo'] ?? true) === false || ! $this->urlPermitida($url)) {
                continue;
            }
            $prioridade = $this->prioridadeTitulo($titulo);
            if ($prioridade === null) {
                continue;
            }
            $candidatos[] = ['seq' => $seq, 'url' => $url, 'titulo' => $titulo, 'prioridade' => $prioridade, 'a' => $a];
        }

        // Mais promissores primeiro (ata/julgamento antes de homologação), depois os mais recentes.
        usort($candidatos, fn ($x, $y) => [$y['prioridade'], $y['seq']] <=> [$x['prioridade'], $x['seq']]);
        $candidatos = array_slice($candidatos, 0, max(1, (int) config('fornecedores.atas.max_documentos', 3)));

        // Teto diário: não oferece mais documentos do que ainda cabe hoje.
        $uso = $this->limiteDiario();
        $restantes = $uso['atingido'] ? 0 : $uso['restantes'];

        $ids = [];
        $adiados = 0;
        foreach ($candidatos as $k) {
            $doc = Documento::firstOrNew(['contratacao_id' => $c->id, 'sequencial_documento' => $k['seq']]);
            if ($doc->exists && $doc->finalizado($max)) {
                continue;
            }
            $adiar = count($ids) >= $restantes;
            $doc->fill([
                'tipo_documento_id' => is_numeric($k['a']['tipoDocumentoId'] ?? null) ? (int) $k['a']['tipoDocumentoId'] : null,
                'tipo' => mb_substr((string) ($k['a']['tipoDocumentoNome'] ?? ''), 0, 80) ?: null,
                'titulo' => mb_substr($k['titulo'], 0, 255) ?: null,
                'url_origem' => mb_substr($k['url'], 0, 500),
            ]);
            if (! $doc->exists || $doc->status_extracao === Documento::AGUARDANDO) {
                $doc->status_extracao = Documento::AGUARDANDO;
                $doc->erro = $adiar ? self::ADIADO : null;
            }
            $doc->save();
            if ($adiar) {
                $adiados++;

                continue;
            }
            $ids[] = $doc->id;
            $cont['candidatos']++;
        }

        $this->acumular($ex, $cont + ($adiados ? ['adiados_limite' => $adiados] : []));
        if (! $ids && $adiados) {
            $this->adiarContratacao($c); // volta amanhã, sem gastar tentativa
        } elseif (! $ids) {
            $this->atualizarContratacao($c);
        }

        return ['documentos' => $ids];
    }

    /** Devolve a contratação à fila sem contar tentativa (limite diário atingido). */
    private function adiarContratacao(Contratacao $c): void
    {
        $c->forceFill(['atas_status' => 'pendente', 'atas_reservado_em' => null, 'atas_erro' => 'Adiada: limite diário de leituras atingido.'])->save();
    }

    /** Nome do sistema de origem (usuarioNome do PNCP) se ele estiver na lista a pular. */
    public function sistemaPulado(Contratacao $c): ?string
    {
        $usuario = (string) (($c->payload ?? [])['usuarioNome'] ?? '');
        if ($usuario === '') {
            return null;
        }
        $normal = fn ($s) => trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(Str::ascii((string) $s))));
        $alvo = $normal($usuario);
        foreach ((array) $this->config->get('atas_sistemas_pular') as $termo) {
            $t = $normal($termo);
            if ($t !== '' && str_contains($alvo, $t)) {
                return $usuario;
            }
        }

        return null;
    }

    /** null = não é candidato; maior = mais promissor. */
    public function prioridadeTitulo(string $titulo): ?int
    {
        $t = ' '.trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(Str::ascii($titulo)))).' ';
        if (preg_match('/ (doc|docx|xls|xlsx|odt|ods|rar|7z|jpg|jpeg|png) $/', $t)) {
            return null; // a IA lê PDF (e .zip com PDFs dentro); os demais formatos ficam de fora
        }
        foreach ((array) config('fornecedores.atas.excluir', []) as $termo) {
            if ($this->casa($t, (string) $termo)) {
                return null;
            }
        }
        $fortes = (array) config('fornecedores.atas.fortes', []);
        $incluir = (array) config('fornecedores.atas.incluir', []);
        if ($this->config->get('atas_incluir_homologacao')) {
            $incluir = array_merge($incluir, (array) config('fornecedores.atas.incluir_homologacao', []));
        }
        $pontos = null;
        foreach ($incluir as $termo) {
            if ($this->casa($t, (string) $termo)) {
                $pontos = max($pontos ?? 0, in_array($termo, $fortes, true) ? 2 : 1);
            }
        }

        return $pontos;
    }

    private function casa(string $tituloNormalizado, string $termo): bool
    {
        $prefixo = str_ends_with($termo, '*');
        $termo = trim(rtrim($termo, '*'));
        if ($termo === '') {
            return false;
        }

        return (bool) preg_match('/ '.preg_quote($termo, '/').($prefixo ? '' : ' ').'/', $tituloNormalizado);
    }

    public function urlPermitida(string $url): bool
    {
        $partes = parse_url($url);
        if (! $partes || strtolower($partes['scheme'] ?? '') !== 'https' || isset($partes['user']) || isset($partes['port'])) {
            return false;
        }

        return in_array(strtolower((string) ($partes['host'] ?? '')), (array) config('fornecedores.atas.hosts_permitidos', []), true);
    }

    // ================================================================= documento

    /**
     * Baixa, extrai e grava. Nunca lança: falhas viram status "erro" (com nova tentativa
     * enquanto houver) e a resposta diz o que aconteceu.
     */
    public function processarDocumento(Documento $doc, ?Execucao $ex): array
    {
        $max = $this->maxTentativas();
        if ($doc->finalizado($max)) {
            return ['documento_id' => $doc->id, 'status' => $doc->status_extracao, 'ja_processado' => true];
        }

        $contratacao = $doc->contratacao;

        // Limite diário (documentos e R$): fica para amanhã, sem gastar tentativa.
        if ($atingido = $this->limiteDiario()['atingido']) {
            $doc->forceFill(['status_extracao' => Documento::AGUARDANDO, 'erro' => self::ADIADO])->save();
            $this->adiarContratacao($contratacao);
            $this->acumular($ex, ['adiados_limite' => 1]);

            return ['documento_id' => $doc->id, 'status' => 'adiado', 'erro' => "Atingido o {$atingido}."];
        }

        $totais = [];
        try {
            $bytes = $this->baixar($doc->url_origem);
            [$pdfs, $formato, $motivo] = $this->pdfsDoArquivo($bytes);

            if (! $pdfs) {
                $doc->forceFill(['status_extracao' => Documento::IGNORADO, 'erro' => $motivo, 'tamanho_bytes' => strlen($bytes)])->save();
            } else {
                $hash = hash('sha256', $bytes);
                $original = Documento::where('hash_sha256', $hash)->where('id', '<>', $doc->id)->first();
                if ($original) {
                    $doc->forceFill(['status_extracao' => Documento::DUPLICADO, 'duplicado_de' => $original->id, 'tamanho_bytes' => strlen($bytes), 'erro' => null])->save();
                } else {
                    $caminho = trim((string) config('fornecedores.atas.pasta', 'fornecedores/atas'), '/').'/'.substr($hash, 0, 2).'/'.$hash.'.'.$formato;
                    Storage::disk('local')->put($caminho, $bytes);
                    $temTexto = collect($pdfs)->contains(fn ($p) => str_contains($p, '/Font'));
                    $doc->forceFill([
                        'caminho' => $caminho, 'tamanho_bytes' => strlen($bytes), 'hash_sha256' => $hash,
                        // Sem camada de texto (PDF escaneado): a IA lê as páginas como imagem.
                        'tem_texto' => $temTexto, 'ocr_usado' => ! $temTexto,
                    ])->save();

                    $r = $this->claude->extrairJson(
                        ExtracaoAta::sistema(),
                        ExtracaoAta::conteudo(array_map('base64_encode', $pdfs), $contratacao),
                        ExtracaoAta::schema(),
                        ['tipo' => 'documento', 'id' => $doc->id, 'workflow' => 'extracao-ata'],
                    );
                    $doc->execucao_ia_id = $r['execucao']->id;
                    $totais = $this->aplicar($doc, $r['dados']);
                }
            }
        } catch (Throwable $e) {
            if (! $e instanceof RuntimeException) {
                Log::error('[fornecedores] documento '.$doc->id.': '.$e->getMessage(), ['exception' => $e]);
            }
            $tent = (int) $doc->tentativas + 1;
            $doc->forceFill([
                'status_extracao' => Documento::ERRO,
                'tentativas' => $tent,
                'erro' => mb_substr($e->getMessage().($tent >= $max ? ' — limite de tentativas atingido' : ''), 0, 1000),
                'execucao_ia_id' => $e instanceof ClaudeFalhou ? $e->execucao?->id : $doc->execucao_ia_id,
            ])->save();
        }

        $doc->refresh();
        $this->registrarCusto($doc);
        $this->acumular($ex, ['documentos' => 1, 'docs_'.$doc->status_extracao => 1] + array_intersect_key($totais, array_flip(['criadas', 'atualizadas', 'empresas_novas', 'perdedores', 'leads_gerados'])));
        $this->atualizarContratacao($contratacao->fresh());

        return ['documento_id' => $doc->id, 'status' => $doc->status_extracao, 'revisao' => $doc->revisao_status, 'erro' => $doc->erro] + $totais;
    }

    /** Custo real da leitura (tokens × preço, da chamada registrada em Execuções) no documento. */
    private function registrarCusto(Documento $doc): void
    {
        if (! Instalacao::fase3b() || ! $doc->execucao_ia_id) {
            return;
        }
        $ia = Execucao::find($doc->execucao_ia_id);
        if ($ia) {
            $doc->forceFill(['custo_usd' => $ia->custo_estimado, 'tokens_entrada' => $ia->tokens_entrada, 'tokens_saida' => $ia->tokens_saida])->save();
        }
    }

    /**
     * PDFs a ler: o próprio arquivo (PDF) ou até N PDFs de dentro de um .zip (somando no máximo
     * max_bytes descompactados — proteção contra zip-bomb). @return array{0: string[], 1: string, 2: ?string}
     */
    private function pdfsDoArquivo(string $bytes): array
    {
        if (str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-')) {
            return [[$bytes], 'pdf', null];
        }
        if (! str_starts_with($bytes, "PK\x03\x04")) {
            return [[], 'bin', 'O arquivo não é PDF nem .zip (a IA só lê PDF).'];
        }
        if (! class_exists(\ZipArchive::class)) {
            return [[], 'zip', 'Arquivo .zip, mas a extensão zip do PHP não está instalada no servidor.'];
        }

        $tmp = tempnam(sys_get_temp_dir(), 'forn_zip_');
        file_put_contents($tmp, $bytes);
        $pdfs = [];
        try {
            $zip = new \ZipArchive;
            if ($zip->open($tmp) !== true) {
                return [[], 'zip', 'Não foi possível abrir o .zip.'];
            }
            $max = (int) config('fornecedores.atas.max_bytes', 20 * 1024 * 1024);
            $limitePdfs = max(1, (int) config('fornecedores.atas.zip_max_pdfs', 3));
            $total = 0;
            for ($i = 0; $i < $zip->numFiles && count($pdfs) < $limitePdfs; $i++) {
                $info = $zip->statIndex($i);
                if (! $info || ! str_ends_with(mb_strtolower($info['name']), '.pdf') || str_contains($info['name'], '..')) {
                    continue;
                }
                if ($info['size'] <= 0 || $total + $info['size'] > $max) {
                    continue; // teto descompactado
                }
                $conteudo = $zip->getFromIndex($i, $max - $total);
                if (is_string($conteudo) && str_starts_with(ltrim(substr($conteudo, 0, 1024)), '%PDF-')) {
                    $pdfs[] = $conteudo;
                    $total += strlen($conteudo);
                }
            }
            $zip->close();
        } finally {
            @unlink($tmp);
        }

        return $pdfs ? [$pdfs, 'zip', null] : [[], 'zip', 'O .zip não tem PDF (ou passa do limite de tamanho).'];
    }

    /** Download com host restrito, sem redirecionamento e com teto de tamanho. */
    private function baixar(string $url): string
    {
        if (! $this->urlPermitida($url)) {
            throw new RuntimeException('URL fora dos hosts permitidos: '.mb_substr($url, 0, 120));
        }
        $max = (int) config('fornecedores.atas.max_bytes', 20 * 1024 * 1024);
        try {
            $resp = Http::timeout((int) config('fornecedores.atas.download_timeout', 60))
                ->withOptions([
                    'allow_redirects' => false,
                    'on_headers' => function ($r) use ($max) {
                        if ((int) $r->getHeaderLine('Content-Length') > $max) {
                            throw new RuntimeException('Arquivo maior que o limite.');
                        }
                    },
                ])
                ->get($url);
        } catch (Throwable $e) {
            throw new RuntimeException('Falha ao baixar o documento do PNCP: '.mb_substr($e->getMessage(), 0, 300), 0, $e);
        }
        if (! $resp->successful()) {
            throw new RuntimeException('O PNCP respondeu HTTP '.$resp->status().' ao baixar o documento.');
        }
        $bytes = $resp->body();
        if (strlen($bytes) > $max) {
            throw new RuntimeException('Arquivo maior que o limite de '.round($max / 1048576).' MB.');
        }
        if ($bytes === '') {
            throw new RuntimeException('O PNCP devolveu um arquivo vazio.');
        }

        return $bytes;
    }

    // ================================================================= gravação

    /**
     * Grava o resultado da IA em forn_participacoes e decide a revisão. Retorna contadores.
     * PF (CPF) nunca é gravada — nem no json_extraido guardado (LGPD).
     */
    public function aplicar(Documento $doc, array $dados): array
    {
        $c = $doc->contratacao;
        $cont = ['participantes' => 0, 'validos' => 0, 'pf_descartados' => 0, 'cnpj_invalidos' => 0, 'sem_cnpj' => 0,
            'empresas_novas' => 0, 'criadas' => 0, 'atualizadas' => 0, 'ja_conhecidos' => 0, 'protegidas' => 0,
            'perdedores' => 0, 'leads_gerados' => 0];
        $perdedoras = [];   // empresa_id => true (classificado/inabilitado/desclassificado lido na ata)
        $inabilitadas = []; // empresa_id => Empresa (inabilitado/desclassificado: candidata a lead automático)
        $motivos = [];
        $alteracoes = [];
        $empresasAfetadas = [];
        $confMin = max(0, min(100, (int) $this->config->get('atas_confianca_minima'))) / 100;

        $participantes = array_values(array_filter((array) ($dados['participantes'] ?? []), 'is_array'));
        $guardados = [];

        DB::transaction(function () use ($doc, $c, $participantes, $confMin, &$cont, &$motivos, &$alteracoes, &$empresasAfetadas, &$guardados, &$perdedoras, &$inabilitadas) {
            $itens = $c->itens()->pluck('numero_item')->map(fn ($n) => (int) $n)->all();
            $existentes = Participacao::where('contratacao_id', $c->id)->with('empresa:id,cnpj,razao_social')->get();
            $porNome = [];
            foreach ($existentes as $p) {
                if ($p->empresa && $this->nomeNormalizado($p->empresa->razao_social) !== '') {
                    $porNome[$this->nomeNormalizado($p->empresa->razao_social)] = $p->empresa;
                }
            }

            foreach ($participantes as $p) {
                $cont['participantes']++;
                $doc14 = preg_replace('/\D/', '', (string) ($p['cnpj'] ?? ''));
                $razao = mb_substr(trim((string) ($p['razao_social'] ?? '')), 0, 255);

                if (strlen($doc14) === 11) { // CPF: pessoa física — descarta e não guarda
                    $cont['pf_descartados']++;

                    continue;
                }

                $empresa = null;
                if ($doc14 === '') {
                    $nome = $this->nomeNormalizado($razao);
                    $empresa = $nome !== '' ? ($porNome[$nome] ?? null) : null;
                    if (! $empresa) {
                        $cont['sem_cnpj']++;
                        $guardados[] = $this->linhaGuardada($p, null, 'sem CNPJ no documento');

                        continue;
                    }
                } elseif (! CnpjValido::valido($doc14)) {
                    $cont['cnpj_invalidos']++;
                    $motivos['cnpj'] = 'CNPJ lido na ata com dígito verificador inválido';
                    $guardados[] = $this->linhaGuardada($p, $doc14, 'CNPJ inválido');

                    continue;
                }

                $situacao = in_array($p['situacao'] ?? null, Participacao::SITUACOES, true) ? $p['situacao'] : 'participante';
                $confianca = is_numeric($p['confianca'] ?? null) ? max(0.0, min(1.0, (float) $p['confianca'])) : 0.0;
                if ($confianca < $confMin) {
                    $motivos['confianca'] = 'Linha com confiança abaixo de '.round($confMin * 100).'%';
                }

                if (! $empresa) {
                    $empresa = Empresa::firstOrCreate(['cnpj' => $doc14], ['razao_social' => $razao ?: null, 'is_mei' => false]);
                    if ($empresa->wasRecentlyCreated) {
                        $cont['empresas_novas']++;
                        $this->leads->automaticoParaNovaEmpresa($empresa);
                    } elseif (! $empresa->razao_social && $razao) {
                        $empresa->forceFill(['razao_social' => $razao])->save();
                    }
                }
                $cont['validos']++;
                $guardados[] = $this->linhaGuardada($p, $empresa->cnpj, null);
                if ($situacao !== 'vencedor' && $situacao !== 'participante') {
                    $perdedoras[$empresa->id] = true;
                }
                if (in_array($situacao, self::PERDEDORES, true)) {
                    $inabilitadas[$empresa->id] = $empresa;
                }

                $item = is_numeric($p['numero_item'] ?? null) && in_array((int) $p['numero_item'], $itens, true) ? (int) $p['numero_item'] : 0;
                $novo = [
                    'situacao' => $situacao,
                    'motivo' => $this->textoOuNull($p['motivo'] ?? null, 2000),
                    'ordem_classificacao' => is_numeric($p['ordem_classificacao'] ?? null) && (int) $p['ordem_classificacao'] > 0 ? min(65535, (int) $p['ordem_classificacao']) : null,
                    'valor_proposta' => is_numeric($p['valor_proposta'] ?? null) && (float) $p['valor_proposta'] >= 0 ? round((float) $p['valor_proposta'], 2) : null,
                ];
                $chave = ['empresa_id' => $empresa->id, 'contratacao_id' => $c->id, 'numero_item' => $item];
                $existente = Participacao::where($chave)->first();
                $daApi = $existentes->where('empresa_id', $empresa->id)->where('origem', Participacao::ORIGEM_API);

                if (! $existente && $item === 0 && $daApi->isNotEmpty()) {
                    // A API já tem esta empresa por item: a linha "geral" da ata só acrescenta perda.
                    if (! in_array($situacao, self::PERDEDORES, true)) {
                        $cont['ja_conhecidos']++;

                        continue;
                    }
                    if ($daApi->contains('situacao', 'vencedor')) {
                        $motivos['conflito'] = 'A ata aponta perda para empresa que a API dá como vencedora';
                    }
                }

                if ($existente) {
                    if ($existente->revisado_por) {
                        $cont['protegidas']++;

                        continue;
                    }
                    $anterior = $this->estado($existente);
                    if ($existente->origem === Participacao::ORIGEM_API) {
                        if (in_array($situacao, self::PERDEDORES, true) && $existente->situacao !== $situacao) {
                            if ($existente->situacao === 'vencedor') {
                                $motivos['conflito'] = 'A ata aponta perda para empresa que a API dá como vencedora';
                            }
                            $existente->fill([
                                'situacao' => $situacao, 'motivo' => $novo['motivo'],
                                'valor_proposta' => $novo['valor_proposta'] ?? $existente->valor_proposta,
                                'origem' => Participacao::ORIGEM_ATA, 'documento_id' => $doc->id,
                            ]);
                        } elseif ($existente->valor_proposta === null && $novo['valor_proposta'] !== null) {
                            $existente->valor_proposta = $novo['valor_proposta'];
                        } else {
                            $cont['ja_conhecidos']++;

                            continue;
                        }
                    } else {
                        $existente->fill($novo + ['origem' => Participacao::ORIGEM_ATA, 'documento_id' => $doc->id]);
                    }
                    if (! $existente->isDirty()) {
                        $cont['ja_conhecidos']++;

                        continue;
                    }
                    $existente->save();
                    $alteracoes[] = ['participacao_id' => $existente->id, 'criada' => false, 'anterior' => $anterior, 'novo' => $this->estado($existente)];
                    $cont['atualizadas']++;
                } else {
                    $criada = Participacao::create($chave + $novo + ['origem' => Participacao::ORIGEM_ATA, 'documento_id' => $doc->id]);
                    $alteracoes[] = ['participacao_id' => $criada->id, 'criada' => true, 'anterior' => null, 'novo' => $this->estado($criada)];
                    $cont['criadas']++;
                }
                $empresasAfetadas[$empresa->id] = true;
            }

            $mudou = $cont['criadas'] + $cont['atualizadas'] > 0;
            $amostra = (int) $this->config->get('atas_amostra_percentual');
            $sorteado = $mudou && $amostra > 0 && random_int(1, 100) <= $amostra;
            $revisao = ($mudou && $motivos) || $sorteado ? Documento::REVISAO_PENDENTE : Documento::REVISAO_NAO_REQUER;
            if ($sorteado && ! $motivos) {
                $motivos['amostra'] = "Amostra aleatória ({$amostra}%)";
            }

            $cont['perdedores'] = count($perdedoras);
            if (Instalacao::fase3b()) {
                $doc->perdedores = $cont['perdedores'];
            }
            $doc->forceFill([
                'status_extracao' => $cont['validos'] > 0 || $cont['participantes'] > $cont['pf_descartados'] ? Documento::EXTRAIDO : Documento::SEM_PARTICIPANTES,
                'tipo_identificado' => in_array($dados['tipo_documento'] ?? null, ExtracaoAta::TIPOS, true) ? $dados['tipo_documento'] : null,
                'json_extraido' => [
                    'documento_relevante' => (bool) ($dados['documento_relevante'] ?? false),
                    'tipo_documento' => $dados['tipo_documento'] ?? null,
                    'resumo' => $this->textoOuNull($dados['resumo'] ?? null, 2000),
                    'observacoes' => $this->textoOuNull($dados['observacoes'] ?? null, 2000),
                    'participantes' => $guardados,
                ],
                'alteracoes' => $alteracoes,
                'totais' => $cont,
                'revisao_status' => $revisao,
                'revisao_motivo' => $revisao === Documento::REVISAO_PENDENTE ? mb_substr(implode('; ', $motivos), 0, 500) : null,
                'erro' => null,
                'extraido_em' => now(),
            ])->save();
        });

        if (Instalacao::fase3b()) {
            $this->atualizarUltimaPerda(array_keys($empresasAfetadas + $inabilitadas));
            $cont['leads_gerados'] = $this->leadsParaPerdedores($doc, $inabilitadas);
            if ($cont['leads_gerados']) {
                $doc->forceFill(['totais' => $cont])->save();
            }
        }
        $this->recalcularScores(array_keys($empresasAfetadas + $inabilitadas));

        return $cont;
    }

    /**
     * forn_empresas.ultima_perda_ata_em = data mais recente em que a empresa foi inabilitada ou
     * desclassificada segundo uma ata. Data de referência da contratação: encerramento das
     * propostas (≈ sessão), senão a publicação. Recalculada depois de gravar e de rejeitar.
     */
    public function atualizarUltimaPerda(array $empresaIds): void
    {
        if (! $empresaIds || ! Instalacao::fase3b()) {
            return;
        }
        $linhas = Participacao::query()->whereIn('empresa_id', $empresaIds)
            ->where('origem', Participacao::ORIGEM_ATA)->whereIn('situacao', self::PERDEDORES)
            ->with('contratacao:id,data_publicacao,payload')->get(['id', 'empresa_id', 'contratacao_id']);
        $datas = [];
        foreach ($linhas as $l) {
            $ref = $this->dataReferencia($l->contratacao);
            if ($ref && (! isset($datas[$l->empresa_id]) || $ref > $datas[$l->empresa_id])) {
                $datas[$l->empresa_id] = $ref;
            }
        }
        foreach ($empresaIds as $id) {
            Empresa::whereKey($id)->update(['ultima_perda_ata_em' => $datas[$id] ?? null]);
        }
    }

    private function dataReferencia(?Contratacao $c): ?string
    {
        if (! $c) {
            return null;
        }
        $bruto = ($c->payload ?? [])['dataEncerramentoProposta'] ?? null;
        try {
            $data = $bruto ? \Illuminate\Support\Carbon::parse($bruto) : $c->data_publicacao;
        } catch (Throwable) {
            $data = $c->data_publicacao;
        }

        return $data?->format('Y-m-d');
    }

    /** Lead automático para inabilitado/desclassificado recente (Configurações › liga/desliga). */
    private function leadsParaPerdedores(Documento $doc, array $empresas): int
    {
        if (! $empresas || ! $this->config->get('leads_perdedor_ata')) {
            return 0;
        }
        $criados = 0;
        foreach ($empresas as $empresa) {
            $empresa->refresh();
            if (! $empresa->perdeuRecentemente()) {
                continue;
            }
            try {
                $lead = $this->leads->criarParaEmpresa($empresa);
                if ($lead && $lead->wasRecentlyCreated) {
                    $lead->forceFill(['origem_documento_id' => $doc->id])->save();
                    $criados++;
                }
            } catch (Throwable $e) {
                Log::warning('[fornecedores] lead automático da ata '.$doc->id.': '.$e->getMessage());
            }
        }

        return $criados;
    }

    /** O que fica guardado de cada linha (sem nada que identifique pessoa física). */
    private function linhaGuardada(array $p, ?string $cnpj, ?string $descartada): array
    {
        return array_filter([
            'cnpj' => $cnpj,
            'razao_social' => mb_substr(trim((string) ($p['razao_social'] ?? '')), 0, 255),
            'situacao' => $p['situacao'] ?? null,
            'motivo' => $this->textoOuNull($p['motivo'] ?? null, 600),
            'numero_item' => is_numeric($p['numero_item'] ?? null) ? (int) $p['numero_item'] : null,
            'ordem_classificacao' => is_numeric($p['ordem_classificacao'] ?? null) ? (int) $p['ordem_classificacao'] : null,
            'valor_proposta' => is_numeric($p['valor_proposta'] ?? null) ? (float) $p['valor_proposta'] : null,
            'confianca' => is_numeric($p['confianca'] ?? null) ? round((float) $p['confianca'], 2) : null,
            'trecho' => $this->textoOuNull($p['trecho'] ?? null, 300),
            'descartada' => $descartada,
        ], fn ($v) => $v !== null && $v !== '');
    }

    // ================================================================= revisão

    /** Aprova: as linhas deste documento passam a "revisadas" (nenhuma coleta as sobrescreve). */
    public function aprovar(Documento $doc, Usuario $autor): int
    {
        $this->exigirRevisavel($doc);

        return DB::transaction(function () use ($doc, $autor) {
            $n = Participacao::where('documento_id', $doc->id)->whereNull('revisado_por')->update(['revisado_por' => $autor->id]);
            $doc->forceFill(['revisao_status' => Documento::REVISAO_APROVADO, 'revisado_por' => $autor->id, 'revisado_em' => now()])->save();

            return $n;
        });
    }

    /** Rejeita: desfaz o que a extração mudou (só onde a linha ainda está como o documento deixou). */
    public function rejeitar(Documento $doc, Usuario $autor, ?string $observacao = null): int
    {
        $this->exigirRevisavel($doc);
        $empresas = [];

        $n = DB::transaction(function () use ($doc, $autor, $observacao, &$empresas) {
            $desfeitas = 0;
            foreach (array_reverse((array) $doc->alteracoes) as $alt) {
                $p = Participacao::find((int) ($alt['participacao_id'] ?? 0));
                if (! $p || $p->revisado_por || $this->estado($p) != (array) ($alt['novo'] ?? [])) {
                    continue; // apagada, revisada ou alterada depois: não mexe
                }
                $empresas[$p->empresa_id] = true;
                if (! empty($alt['criada'])) {
                    $p->delete();
                } else {
                    $p->forceFill((array) $alt['anterior'])->save();
                }
                $desfeitas++;
            }
            $doc->forceFill([
                'revisao_status' => Documento::REVISAO_REJEITADO, 'revisado_por' => $autor->id, 'revisado_em' => now(),
                'revisao_motivo' => mb_substr(trim(($doc->revisao_motivo ? $doc->revisao_motivo.' · ' : '').'Rejeitado'.($observacao ? ': '.$observacao : '')), 0, 500),
            ])->save();

            return $desfeitas;
        });

        if (Instalacao::fase3b()) {
            $this->atualizarUltimaPerda(array_keys($empresas));
            $this->removerLeadsDaAta($doc);
        }
        $this->recalcularScores(array_keys($empresas));

        return $n;
    }

    /**
     * Lead que a ata criou e ninguém tocou (ainda "novo", sem responsável e sem atividade) sai junto
     * com a rejeição. Lead já trabalhado fica: só perde o vínculo com o documento.
     */
    private function removerLeadsDaAta(Documento $doc): void
    {
        foreach (Lead::where('origem_documento_id', $doc->id)->get() as $lead) {
            $intocado = $lead->etapa === 'novo' && ! $lead->responsavel_id
                && ! \App\Models\Fornecedores\LeadAtividade::where('lead_id', $lead->id)->exists()
                && ! DB::table('forn_rota_itens')->where('lead_id', $lead->id)->exists()
                // Recebeu pré-inscrição da LP (ou etiqueta): nunca apagar.
                && ! (Instalacao::lp() && ($lead->lp_inscrito_em
                    || DB::table('forn_lead_etiquetas')->where('lead_id', $lead->id)->exists()
                    || DB::table('forn_lp_inscricoes')->where('lead_id', $lead->id)->exists()));
            $intocado ? $lead->delete() : $lead->forceFill(['origem_documento_id' => null])->save();
        }
    }

    private function exigirRevisavel(Documento $doc): void
    {
        if ($doc->status_extracao !== Documento::EXTRAIDO || ! in_array($doc->revisao_status, [Documento::REVISAO_PENDENTE, Documento::REVISAO_NAO_REQUER], true)) {
            throw new \InvalidArgumentException('Este documento já foi revisado ou não tem extração para revisar.');
        }
    }

    /** Campos comparáveis de uma participação (para desfazer com segurança). */
    private function estado(Participacao $p): array
    {
        return [
            'situacao' => (string) $p->situacao,
            'motivo' => $p->motivo !== null ? (string) $p->motivo : null,
            'ordem_classificacao' => $p->ordem_classificacao !== null ? (int) $p->ordem_classificacao : null,
            'valor_proposta' => $p->valor_proposta !== null ? number_format((float) $p->valor_proposta, 2, '.', '') : null,
            'origem' => (string) $p->origem,
            'documento_id' => $p->documento_id !== null ? (int) $p->documento_id : null,
        ];
    }

    // ================================================================= contratação / rodada

    /** Fecha a contratação quando todos os documentos terminaram. */
    public function atualizarContratacao(Contratacao $c): void
    {
        $max = $this->maxTentativas();
        $docs = $c->documentos()->get(['id', 'status_extracao', 'tentativas', 'erro']);
        $abertos = $docs->reject(fn ($d) => $d->finalizado($max));

        $aguardando = $abertos->where('status_extracao', Documento::AGUARDANDO);
        if ($aguardando->isNotEmpty()) {
            if ($aguardando->every(fn ($d) => $d->erro === self::ADIADO)) {
                $this->adiarContratacao($c); // só sobrou o que ficou para amanhã
            }

            return; // ainda há documento a processar nesta rodada
        }
        if ($abertos->isNotEmpty()) { // só erros com tentativa sobrando: volta para a fila
            $c->forceFill([
                'atas_status' => 'erro', 'atas_tentativas' => (int) $c->atas_tentativas + 1,
                'atas_erro' => 'Documento com erro; nova tentativa na próxima rodada.', 'atas_reservado_em' => null,
            ])->save();

            return;
        }

        $lidos = $docs->whereIn('status_extracao', [Documento::EXTRAIDO, Documento::SEM_PARTICIPANTES])->isNotEmpty();
        $soErro = $docs->isNotEmpty() && $docs->every(fn ($d) => $d->status_extracao === Documento::ERRO);
        $c->forceFill([
            'atas_status' => $lidos ? 'ok' : ($soErro ? 'erro' : 'sem_ata'),
            'atas_tentativas' => $soErro ? $max : $c->atas_tentativas,
            'atas_erro' => $soErro ? 'Todos os documentos falharam (limite de tentativas atingido).' : null,
            'atas_processadas' => true,
            'atas_processadas_em' => now(),
            'atas_reservado_em' => null,
        ])->save();
    }

    /** Callback final do n8n. Contratações da rodada que ficaram no meio voltam para a fila com erro. */
    public function finalizarRodada(Execucao $ex, ?string $erroRodada): void
    {
        $ids = (array) ($ex->resumoArray()['contratacoes'] ?? []);
        if ($ids) {
            foreach (Contratacao::whereIn('id', $ids)->where('atas_status', 'processando')->get() as $c) {
                Documento::where('contratacao_id', $c->id)->where('status_extracao', Documento::AGUARDANDO)
                    ->where(fn ($q) => $q->whereNull('erro')->orWhere('erro', '<>', self::ADIADO))
                    ->update(['status_extracao' => Documento::ERRO, 'tentativas' => DB::raw('tentativas + 1'), 'erro' => 'A rodada terminou sem processar o documento.']);
                $c->forceFill([
                    'atas_status' => 'erro', 'atas_tentativas' => (int) $c->atas_tentativas + 1,
                    'atas_erro' => mb_substr('Rodada encerrada sem concluir'.($erroRodada ? ': '.$erroRodada : '.'), 0, 500), 'atas_reservado_em' => null,
                ])->save();
            }
        }
        if ($ex->status === Execucao::RODANDO) {
            $ex->finalizar($erroRodada ? Execucao::ERRO : Execucao::SUCESSO, $erroRodada);
        }
    }

    // ================================================================= pedido manual

    /**
     * Coloca contratações na fila (prioridade manual) e chama o webhook do n8n.
     * Retorna [quantidade, disparou?, mensagem].
     */
    public function solicitar(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (! $ids) {
            return [0, false, 'Nenhuma contratação selecionada.'];
        }
        $q = Contratacao::whereIn('id', $ids)->where('atas_status', '<>', 'processando')
            ->whereNotNull('orgao_cnpj')->whereNotNull('ano_compra')->whereNotNull('sequencial_compra');
        $alvo = (clone $q)->pluck('id')->all();
        $n = $alvo ? Contratacao::whereIn('id', $alvo)->update([
            'atas_status' => 'pendente', 'atas_tentativas' => 0, 'atas_erro' => null, 'atas_solicitado_em' => now(),
        ]) : 0;
        if ($alvo) {
            // Documentos com erro ganham novas tentativas.
            Documento::whereIn('contratacao_id', $alvo)->where('status_extracao', Documento::ERRO)->update(['tentativas' => 0]);
        }

        $webhook = (string) config('fornecedores.atas.webhook', '');
        if ($n === 0) {
            return [0, false, 'Nada a enfileirar (já em processamento ou sem identificação da compra no PNCP).'];
        }
        if ($webhook === '') {
            return [$n, false, 'Webhook de atas não configurado: as contratações entram na próxima rodada agendada do n8n.'];
        }
        try {
            $this->n8n->disparar($webhook, ['origem' => 'manual', 'limite' => min($n, 50)]);

            return [$n, true, 'Processamento disparado no n8n.'];
        } catch (RuntimeException $e) {
            return [$n, false, 'Na fila, mas o disparo falhou ('.$e->getMessage().'). Entram na próxima rodada agendada.'];
        }
    }

    // ================================================================= apoio

    private function acumular(?Execucao $ex, array $cont): void
    {
        if (! $ex) {
            return;
        }
        $ex->refresh();
        $resumo = $ex->resumoArray();
        $totais = (array) ($resumo['totais'] ?? []);
        foreach ($cont as $k => $v) {
            $totais[$k] = (int) ($totais[$k] ?? 0) + (int) $v;
        }
        $resumo['totais'] = $totais;
        $ex->forceFill(['resumo' => json_encode($resumo, JSON_UNESCAPED_UNICODE)])->save();
    }

    private function recalcularScores(array $empresaIds): void
    {
        if (! $empresaIds || ! Instalacao::fase2()) {
            return;
        }
        try {
            $this->score->recalcularVarios(Lead::whereIn('empresa_id', $empresaIds)->get());
        } catch (Throwable $e) {
            Log::warning('[fornecedores] recálculo de score após ata: '.$e->getMessage());
        }
    }

    private function nomeNormalizado(?string $nome): string
    {
        $n = ' '.preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(Str::ascii((string) $nome))).' ';
        $n = preg_replace('/ (ltda|me|epp|eireli|s a|sa|cia|comercio|e) /', ' ', $n);

        return trim(preg_replace('/\s+/', ' ', $n));
    }

    private function textoOuNull($v, int $max): ?string
    {
        if (! is_string($v)) {
            return null;
        }
        $s = trim($v);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }
}
