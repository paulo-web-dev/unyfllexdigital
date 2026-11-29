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

    public const FINAIS_CONTRATACAO = ['ok', 'sem_ata'];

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

    public function fila(): Builder
    {
        $max = $this->maxTentativas();
        $automatico = (bool) $this->config->get('atas_automatico');

        return Contratacao::query()
            ->whereNotNull('orgao_cnpj')->whereNotNull('ano_compra')->whereNotNull('sequencial_compra')
            ->where(fn ($w) => $w->where('atas_status', 'pendente')
                ->orWhere(fn ($e) => $e->where('atas_status', 'erro')->where('atas_tentativas', '<', $max)))
            ->where(function ($w) use ($automatico) {
                $w->whereNotNull('atas_solicitado_em');
                if ($automatico) {
                    $w->orWhereExists(fn ($x) => $x->from('forn_contratacao_itens as i')
                        ->whereColumn('i.contratacao_id', 'forn_contratacoes.id')->where('i.tem_resultado', true));
                }
            });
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

        $ids = [];
        foreach ($candidatos as $k) {
            $doc = Documento::firstOrNew(['contratacao_id' => $c->id, 'sequencial_documento' => $k['seq']]);
            if ($doc->exists && $doc->finalizado($max)) {
                continue;
            }
            $doc->fill([
                'tipo_documento_id' => is_numeric($k['a']['tipoDocumentoId'] ?? null) ? (int) $k['a']['tipoDocumentoId'] : null,
                'tipo' => mb_substr((string) ($k['a']['tipoDocumentoNome'] ?? ''), 0, 80) ?: null,
                'titulo' => mb_substr($k['titulo'], 0, 255) ?: null,
                'url_origem' => mb_substr($k['url'], 0, 500),
            ]);
            if (! $doc->exists) {
                $doc->status_extracao = Documento::AGUARDANDO;
            }
            $doc->save();
            $ids[] = $doc->id;
            $cont['candidatos']++;
        }

        $this->acumular($ex, $cont);
        if (! $ids) {
            $this->atualizarContratacao($c);
        }

        return ['documentos' => $ids];
    }

    /** null = não é candidato; maior = mais promissor. */
    public function prioridadeTitulo(string $titulo): ?int
    {
        $t = ' '.trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(Str::ascii($titulo)))).' ';
        if (preg_match('/ (doc|docx|xls|xlsx|odt|ods|zip|rar|7z|jpg|jpeg|png) $/', $t)) {
            return null; // a IA lê PDF; os demais formatos ficam de fora
        }
        foreach ((array) config('fornecedores.atas.excluir', []) as $termo) {
            if ($this->casa($t, (string) $termo)) {
                return null;
            }
        }
        $fortes = ['ata', 'atas', 'sessao', 'julgamento', 'habilit*', 'inabilit*', 'desclassific*', 'disputa', 'lances'];
        $pontos = null;
        foreach ((array) config('fornecedores.atas.incluir', []) as $termo) {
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
        $totais = [];
        try {
            $bytes = $this->baixar($doc->url_origem);

            if (! str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-')) {
                $doc->forceFill(['status_extracao' => Documento::IGNORADO, 'erro' => 'O arquivo não é PDF (a IA só lê PDF).', 'tamanho_bytes' => strlen($bytes)])->save();
            } else {
                $hash = hash('sha256', $bytes);
                $original = Documento::where('hash_sha256', $hash)->where('id', '<>', $doc->id)->first();
                if ($original) {
                    $doc->forceFill(['status_extracao' => Documento::DUPLICADO, 'duplicado_de' => $original->id, 'tamanho_bytes' => strlen($bytes), 'erro' => null])->save();
                } else {
                    $caminho = trim((string) config('fornecedores.atas.pasta', 'fornecedores/atas'), '/').'/'.substr($hash, 0, 2).'/'.$hash.'.pdf';
                    Storage::disk('local')->put($caminho, $bytes);
                    $temTexto = str_contains($bytes, '/Font');
                    $doc->forceFill([
                        'caminho' => $caminho, 'tamanho_bytes' => strlen($bytes), 'hash_sha256' => $hash,
                        // Sem camada de texto (PDF escaneado): a IA lê as páginas como imagem.
                        'tem_texto' => $temTexto, 'ocr_usado' => ! $temTexto,
                    ])->save();

                    $r = $this->claude->extrairJson(
                        ExtracaoAta::sistema(),
                        ExtracaoAta::conteudo(base64_encode($bytes), $contratacao),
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
        $this->acumular($ex, ['documentos' => 1, 'docs_'.$doc->status_extracao => 1] + array_intersect_key($totais, array_flip(['criadas', 'atualizadas', 'empresas_novas'])));
        $this->atualizarContratacao($contratacao->fresh());

        return ['documento_id' => $doc->id, 'status' => $doc->status_extracao, 'revisao' => $doc->revisao_status, 'erro' => $doc->erro] + $totais;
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
            'empresas_novas' => 0, 'criadas' => 0, 'atualizadas' => 0, 'ja_conhecidos' => 0, 'protegidas' => 0];
        $motivos = [];
        $alteracoes = [];
        $empresasAfetadas = [];
        $confMin = max(0, min(100, (int) $this->config->get('atas_confianca_minima'))) / 100;

        $participantes = array_values(array_filter((array) ($dados['participantes'] ?? []), 'is_array'));
        $guardados = [];

        DB::transaction(function () use ($doc, $c, $participantes, $confMin, &$cont, &$motivos, &$alteracoes, &$empresasAfetadas, &$guardados) {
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

        $this->recalcularScores(array_keys($empresasAfetadas));

        return $cont;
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

        $this->recalcularScores(array_keys($empresas));

        return $n;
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
        $docs = $c->documentos()->get(['id', 'status_extracao', 'tentativas']);
        $abertos = $docs->reject(fn ($d) => $d->finalizado($max));

        if ($abertos->contains('status_extracao', Documento::AGUARDANDO)) {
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
