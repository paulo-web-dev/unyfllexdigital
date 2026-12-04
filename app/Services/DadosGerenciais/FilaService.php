<?php

namespace App\Services\DadosGerenciais;

use App\Models\DadosGerenciais\Coleta;
use App\Models\DadosGerenciais\ColetaLote;
use App\Models\DadosGerenciais\Execucao;
use App\Models\DadosGerenciais\Usuario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fila das coletas em lote (Fase 1.1, CONTEXTO §13).
 *
 * - Concorrência GLOBAL: coletas pendentes/em andamento (de lote ou avulsas; travadas não contam)
 *   nunca passam de limite() = DADOS_COLETA_CONCORRENCIA (máx. 3), ou 1 quando reduzida por 429.
 * - As vagas são preenchidas a cada concluída/erro (callbacks) e pelo dados:fila (a cada minuto).
 *   A linha única de dg_fila_estado é a trava (FOR UPDATE): duas chamadas não pegam a mesma vaga.
 * - Coleta de lote com erro: reenvio automático a partir do cursor (15 min, 1 h, 3 h); depois,
 *   status "falhou" + registro em Execuções, e a fila segue.
 * - 429 do PNCP: N respostas em X min (ou coleta que falhou por 429) → concorrência 1, registrado
 *   em Execuções; volta sozinha depois de Y min sem 429 (ou pelo botão "Voltar para N").
 * - Janela de pausa diária (DADOS_COLETA_PAUSA, padrão 05:30–08:00 de Brasília) e disco abaixo do
 *   mínimo (DiscoService): a fila não despacha partes novas; as que estão rodando continuam.
 * - Cada volta completa do dados:fila grava dg_fila_estado.ultima_volta_em (aviso na tela do lote).
 */
class FilaService
{
    // ── Concorrência ────────────────────────────────────────────────────────

    public function limiteConfigurado(): int
    {
        $max = max(1, (int) config('dados_gerenciais.fila.concorrencia_maxima', 3));

        return max(1, min((int) config('dados_gerenciais.fila.concorrencia', 2), $max));
    }

    public function estado(): object
    {
        $e = DB::table('dg_fila_estado')->where('id', 1)->first();
        if (! $e) {
            DB::table('dg_fila_estado')->insertOrIgnore(['id' => 1, 'limite_reduzido' => 0, 'updated_at' => now()]);
            $e = DB::table('dg_fila_estado')->where('id', 1)->first();
        }

        return $e;
    }

    public function reduzido(): bool
    {
        return (bool) $this->estado()->limite_reduzido;
    }

    public function limite(): int
    {
        return $this->reduzido() ? 1 : $this->limiteConfigurado();
    }

    /** Coletas ocupando vaga: pendentes/em andamento com sinal recente (travadas não seguram vaga). */
    public function ocupadas(): int
    {
        $corte = now()->subMinutes((int) config('dados_gerenciais.coleta_travada_minutos', 30));

        return Coleta::whereIn('status', [Coleta::PENDENTE, Coleta::EM_ANDAMENTO])
            ->whereRaw('COALESCE(lote_recebido_em, iniciada_em, updated_at) >= ?', [$corte])
            ->count();
    }

    // ── Janela de pausa e bloqueios ─────────────────────────────────────────

    /** @return array{inicio: string, fim: string}|null janela diária "HH:MM-HH:MM" (Brasília) */
    public function janelaPausa(): ?array
    {
        $v = trim((string) config('dados_gerenciais.fila.pausa', ''));
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)\s*-\s*([01]\d|2[0-3]):([0-5]\d)$/', $v, $m)) {
            return null;
        }
        $inicio = $m[1].':'.$m[2];
        $fim = $m[3].':'.$m[4];

        return $inicio === $fim ? null : ['inicio' => $inicio, 'fim' => $fim];
    }

    /** Fim da janela de pausa em curso (Carbon em Brasília), ou null fora dela. Aceita janela que passa da meia-noite. */
    public function fimDaPausa(?Carbon $agora = null): ?Carbon
    {
        $j = $this->janelaPausa();
        if (! $j) {
            return null;
        }
        $agora = ($agora ?? Tempo::agora())->copy()->setTimezone(Tempo::TZ);
        $hhmm = $agora->format('H:i');
        $cruza = $j['inicio'] > $j['fim'];
        $dentro = $cruza ? ($hhmm >= $j['inicio'] || $hhmm < $j['fim']) : ($hhmm >= $j['inicio'] && $hhmm < $j['fim']);
        if (! $dentro) {
            return null;
        }
        [$h, $i] = array_map('intval', explode(':', $j['fim']));
        $fim = $agora->copy()->setTime($h, $i);

        return $fim->lte($agora) ? $fim->addDay() : $fim;
    }

    public function emPausa(?Carbon $agora = null): bool
    {
        return $this->fimDaPausa($agora) !== null;
    }

    /** Por que a fila não despacha partes novas agora (janela de pausa ou disco), ou null. */
    public function bloqueio(): ?string
    {
        if ($fim = $this->fimDaPausa()) {
            $j = $this->janelaPausa();

            return 'janela de pausa '.$j['inicio'].'–'.$j['fim'].' (Fornecedores consulta o PNCP às 6h): nenhuma parte nova até '.$fim->format('H:i');
        }
        if ($disco = $this->disco()->bloqueio()) {
            return $disco;
        }

        return null;
    }

    // ── Vagas ───────────────────────────────────────────────────────────────

    /** Dispara coletas na_fila dos lotes ativos até ocupar as vagas. Devolve quantas iniciou. */
    public function preencher(): int
    {
        if ($this->bloqueio() !== null) {
            return 0;
        }
        $iniciadas = 0;
        for ($i = 0; $i < 100; $i++) {
            $proxima = DB::transaction(function () {
                DB::table('dg_fila_estado')->where('id', 1)->lockForUpdate()->first();
                if ($this->ocupadas() >= $this->limite()) {
                    return null;
                }
                $c = Coleta::query()
                    ->whereIn('lote_id', ColetaLote::where('status', ColetaLote::ATIVO)->select('id'))
                    ->where('status', Coleta::NA_FILA)
                    ->orderBy('lote_id')->orderBy('posicao_fila')->orderBy('id')
                    ->lockForUpdate()->first();
                $c?->forceFill(['status' => Coleta::PENDENTE, 'lote_recebido_em' => null, 'iniciada_em' => $c->iniciada_em ?? now()])->save();

                return $c;
            });
            if (! $proxima) {
                break;
            }
            try {
                $this->coletas()->iniciar($proxima, ! empty($proxima->cursor));
                $iniciadas++;
            } catch (Throwable $e) {
                // iniciar() já deixou a coleta com erro: agenda o reenvio. O n8n provavelmente está fora:
                // não dispara outras agora (senão a fila inteira viraria erro); a próxima volta tenta de novo.
                Log::warning('[dados] fila: falha ao iniciar a coleta '.$proxima->id.': '.$e->getMessage());
                $this->agendarReenvio($proxima->fresh());
                break;
            }
        }

        return $iniciadas;
    }

    /** Chamado quando uma coleta de lote termina (concluída, erro ou cancelada). */
    public function aoTerminar(Coleta $coleta): void
    {
        if ($coleta->status === Coleta::ERRO) {
            if (preg_match('/\b429\b/', (string) $coleta->erro_mensagem)) {
                $this->registrar429($coleta, 1, 'a coleta #'.$coleta->id.' falhou por HTTP 429 do PNCP', true);
            }
            $this->agendarReenvio($coleta);
        }
        $this->preencher();
        if ($coleta->lote_id) {
            $this->verificarLote((int) $coleta->lote_id);
        }
    }

    // ── Reenvio automático ──────────────────────────────────────────────────

    /** Intervalos (minutos) antes de cada reenvio automático. */
    public function intervalos(): array
    {
        $i = array_values(array_filter((array) config('dados_gerenciais.fila.reenvio_minutos', [15, 60, 180]), fn ($m) => (int) $m > 0));

        return $i ?: [15, 60, 180];
    }

    /** Coleta de lote com erro: agenda o próximo reenvio ou, esgotados, marca "falhou". */
    public function agendarReenvio(?Coleta $c): void
    {
        if (! $c || ! $c->lote_id || $c->status !== Coleta::ERRO) {
            return;
        }
        $intervalos = $this->intervalos();
        $feitas = (int) $c->tentativas;
        if ($feitas >= count($intervalos)) {
            $c->forceFill(['status' => Coleta::FALHOU, 'proxima_tentativa_em' => null])->save();
            $this->registrarExecucao('coleta-falhou', Execucao::ERRO, $c->lote_id, [
                'coleta_id' => $c->id, 'coleta' => $c->rotulo(), 'tentativas' => $feitas, 'ultimo_erro' => $c->erro_mensagem,
            ], 'Coleta #'.$c->id.' ('.$c->rotulo().') falhou depois de '.$feitas.' reenvio(s) automático(s): '.$c->erro_mensagem);

            return;
        }
        $c->forceFill(['proxima_tentativa_em' => now()->addMinutes((int) $intervalos[$feitas])])->save();
    }

    /** Erros com reenvio vencido (lote ativo) voltam para a fila, a partir do cursor. */
    public function reenviarAgendadas(): int
    {
        $n = 0;
        $vencidas = Coleta::where('status', Coleta::ERRO)->whereNotNull('lote_id')
            ->whereNotNull('proxima_tentativa_em')->where('proxima_tentativa_em', '<=', now())
            ->whereIn('lote_id', ColetaLote::where('status', ColetaLote::ATIVO)->select('id'))
            ->orderBy('id')->get();
        foreach ($vencidas as $c) {
            $outra = $c->mercado()
                ? Coleta::where('modo', 'mercado')->where('uf', $c->uf)->where('ano', $c->ano)->where('mes', $c->mes)
                : Coleta::where('codigo_ibge', $c->codigo_ibge)->where('ano', $c->ano);
            $outra = $outra->where('id', '<>', $c->id)->whereIn('status', Coleta::ATIVOS)->first();
            if ($outra) {
                $c->forceFill(['status' => Coleta::CANCELADA, 'proxima_tentativa_em' => null,
                    'erro_mensagem' => 'Substituída pela coleta #'.$outra->id.' (já ativa).'])->save();

                continue;
            }
            $c->forceFill(['status' => Coleta::NA_FILA, 'tentativas' => (int) $c->tentativas + 1, 'proxima_tentativa_em' => null])->save();
            $n++;
        }

        return $n;
    }

    /** Coletas de lote travadas (sem sinal do n8n): viram erro e entram no reenvio automático. */
    public function marcarTravadas(): int
    {
        $corte = now()->subMinutes((int) config('dados_gerenciais.coleta_travada_minutos', 30));
        $travadas = Coleta::whereNotNull('lote_id')->whereIn('status', [Coleta::PENDENTE, Coleta::EM_ANDAMENTO])
            ->whereRaw('COALESCE(lote_recebido_em, iniciada_em, updated_at) < ?', [$corte])->get();
        foreach ($travadas as $c) {
            $this->coletas()->marcarErro($c, 'Sem sinal do n8n há mais de '.config('dados_gerenciais.coleta_travada_minutos').' min (travada). Reenvio automático a partir de: '.$c->descricaoCursor().'.');
            $this->agendarReenvio($c->fresh());
        }

        return $travadas->count();
    }

    // ── 429 ─────────────────────────────────────────────────────────────────

    /** O n8n informou respostas 429 do PNCP. Pode reduzir a concorrência para 1. */
    public function registrar429(Coleta $coleta, int $quantidade, ?string $motivo = null, bool $imediato = false): void
    {
        if ($quantidade <= 0) {
            return;
        }
        DB::table('dg_pncp_429')->insert(['coleta_id' => $coleta->id, 'lote_id' => $coleta->lote_id, 'quantidade' => $quantidade, 'created_at' => now()]);
        DB::table('dg_fila_estado')->where('id', 1)->update(['ultimo_429_em' => now(), 'updated_at' => now()]);
        Coleta::whereKey($coleta->id)->increment('pncp_429', $quantidade);

        if ($this->reduzido() || $this->limiteConfigurado() <= 1) {
            return;
        }
        $janela = (int) config('dados_gerenciais.fila.janela_429_minutos', 10);
        $soma = (int) DB::table('dg_pncp_429')->where('created_at', '>=', now()->subMinutes($janela))->sum('quantidade');
        if ($imediato || $soma >= (int) config('dados_gerenciais.fila.limite_429', 3)) {
            $this->reduzir($motivo ?? "{$soma} respostas HTTP 429 do PNCP em {$janela} min", $coleta->lote_id);
        }
    }

    public function reduzir(string $motivo, ?int $loteId = null): void
    {
        $de = $this->limiteConfigurado();
        $mudou = DB::table('dg_fila_estado')->where('id', 1)->where('limite_reduzido', 0)->update([
            'limite_reduzido' => 1, 'limite_anterior' => $de, 'reduzido_em' => now(), 'reduzido_motivo' => mb_substr($motivo, 0, 255), 'updated_at' => now(),
        ]);
        if ($mudou) {
            $this->registrarExecucao('concorrencia', Execucao::SUCESSO, $loteId, ['acao' => 'reduzida', 'de' => $de, 'para' => 1, 'motivo' => $motivo],
                null, "Concorrência reduzida de {$de} para 1: {$motivo}.");
        }
    }

    /** Volta a concorrência para o valor anterior. $por = "automático" ou o nome do usuário. */
    public function restaurar(string $por, ?int $loteId = null): bool
    {
        $e = $this->estado();
        if (! $e->limite_reduzido) {
            return false;
        }
        $para = $this->limiteConfigurado();
        DB::table('dg_fila_estado')->where('id', 1)->update(['limite_reduzido' => 0, 'limite_anterior' => null, 'reduzido_em' => null, 'reduzido_motivo' => null, 'updated_at' => now()]);
        $this->registrarExecucao('concorrencia', Execucao::SUCESSO, $loteId, ['acao' => 'restaurada', 'de' => 1, 'para' => $para, 'por' => $por],
            null, "Concorrência voltou de 1 para {$para} ({$por}).");
        $this->preencher();

        return true;
    }

    /** Reduzida há mais de X min e sem nenhum 429 nesse intervalo → volta sozinha. */
    public function restaurarSeCalmo(): bool
    {
        $e = $this->estado();
        if (! $e->limite_reduzido) {
            return false;
        }
        $min = (int) config('dados_gerenciais.fila.volta_429_minutos', 120);
        $corte = now()->subMinutes($min);
        $ultimo = $e->ultimo_429_em ? Carbon::parse($e->ultimo_429_em) : null;
        $desde = $e->reduzido_em ? Carbon::parse($e->reduzido_em) : null;
        if (($desde && $desde->gt($corte)) || ($ultimo && $ultimo->gt($corte))) {
            return false;
        }

        return $this->restaurar("automático, {$min} min sem 429");
    }

    // ── Lotes ───────────────────────────────────────────────────────────────

    /** Lote ativo sem nada pendente (na fila, rodando ou com erro aguardando reenvio) → concluído. */
    public function verificarLote(int $loteId): void
    {
        $lote = ColetaLote::find($loteId);
        if (! $lote || $lote->status !== ColetaLote::ATIVO) {
            return;
        }
        $abertas = Coleta::where('lote_id', $loteId)->whereIn('status', [Coleta::NA_FILA, Coleta::PENDENTE, Coleta::EM_ANDAMENTO, Coleta::ERRO])->exists();
        if (! $abertas) {
            $lote->forceFill(['status' => ColetaLote::CONCLUIDO, 'concluido_em' => now()])->save();
        }
    }

    public function pausar(ColetaLote $lote): void
    {
        if ($lote->status === ColetaLote::ATIVO) {
            $lote->forceFill(['status' => ColetaLote::PAUSADO, 'pausado_em' => now()])->save();
        }
    }

    /** @throws \InvalidArgumentException disco abaixo do mínimo */
    public function retomar(ColetaLote $lote): void
    {
        if ($lote->status === ColetaLote::PAUSADO) {
            $this->disco()->exigir('retomar o lote');
            $lote->forceFill(['status' => ColetaLote::ATIVO, 'pausado_em' => null])->save();
            $this->reenviarAgendadas();
            $this->preencher();
            $this->verificarLote($lote->id);
        }
    }

    /** Cancela o lote: as da fila e as com erro viram canceladas; as que estão rodando são canceladas (n8n recebe 409). */
    public function cancelar(ColetaLote $lote, Usuario $usuario): int
    {
        if (! $lote->aberto()) {
            return 0;
        }
        $lote->forceFill(['status' => ColetaLote::CANCELADO, 'cancelado_em' => now()])->save();
        $n = Coleta::where('lote_id', $lote->id)->whereIn('status', [Coleta::NA_FILA, Coleta::ERRO])->update([
            'status' => Coleta::CANCELADA, 'proxima_tentativa_em' => null, 'erro_mensagem' => 'Lote cancelado por '.$usuario->nome.'.', 'updated_at' => now(),
        ]);
        foreach (Coleta::where('lote_id', $lote->id)->whereIn('status', [Coleta::PENDENTE, Coleta::EM_ANDAMENTO])->get() as $c) {
            $this->coletas()->cancelar($c, $usuario, false);
            $n++;
        }
        $this->preencher();

        return $n;
    }

    /** "Reenviar as com erro": erro e falhou voltam para a fila (do cursor), com as tentativas zeradas. */
    /** @throws \InvalidArgumentException disco abaixo do mínimo */
    public function reenviarComErro(ColetaLote $lote): int
    {
        $this->disco()->exigir('reenviar as coletas do lote');
        $n = Coleta::where('lote_id', $lote->id)->whereIn('status', [Coleta::ERRO, Coleta::FALHOU])->update([
            'status' => Coleta::NA_FILA, 'tentativas' => 0, 'proxima_tentativa_em' => null, 'updated_at' => now(),
        ]);
        if ($n && $lote->status === ColetaLote::CONCLUIDO) {
            $lote->forceFill(['status' => ColetaLote::ATIVO, 'concluido_em' => null])->save();
        }
        $this->preencher();

        return $n;
    }

    /** Contagens e estimativa da tela do lote. */
    public function painel(ColetaLote $lote): array
    {
        $porStatus = Coleta::where('lote_id', $lote->id)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
        $n = fn (string $s) => (int) ($porStatus[$s] ?? 0);
        $restantes = $n(Coleta::NA_FILA) + $n(Coleta::PENDENTE) + $n(Coleta::EM_ANDAMENTO) + $n(Coleta::ERRO);

        $media = Coleta::where('lote_id', $lote->id)->where('status', Coleta::CONCLUIDA)->whereNotNull('iniciada_em')->whereNotNull('concluida_em')
            ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, iniciada_em, concluida_em)) as m')->value('m');
        $base = $media !== null ? 'média das concluídas deste lote' : 'estimativa inicial';
        $media = $media !== null ? (int) round((float) $media) : $this->estimativaPorColeta($lote);
        $limite = $this->limite();
        $segundos = $restantes > 0 ? (int) ceil($restantes / $limite) * $media : 0;

        return [
            'total' => array_sum($porStatus),
            'concluidas' => $n(Coleta::CONCLUIDA),
            'erro' => $n(Coleta::ERRO),
            'falharam' => $n(Coleta::FALHOU),
            'na_fila' => $n(Coleta::NA_FILA),
            'rodando' => $n(Coleta::PENDENTE) + $n(Coleta::EM_ANDAMENTO),
            'canceladas' => $n(Coleta::CANCELADA),
            'restantes' => $restantes,
            'segundos_restantes' => $segundos,
            'previsao' => $restantes > 0 && $lote->status === ColetaLote::ATIVO ? now()->addSeconds($segundos) : null,
            'media_segundos' => $media,
            'base_estimativa' => $base,
            'limite' => $limite,
        ];
    }

    private function estimativaPorColeta(ColetaLote $lote): int
    {
        if ($lote->mercado()) {
            return (int) config('dados_gerenciais.mercado.segundos_por_parte', 9000);
        }
        $orgaos = (float) DB::table('dg_orgaos')->whereIn('codigo_ibge', Coleta::where('lote_id', $lote->id)->select('codigo_ibge'))
            ->selectRaw('COUNT(*) / GREATEST(COUNT(DISTINCT codigo_ibge), 1) as m')->value('m');
        if ($orgaos > 0 && $lote->modo === 'completa') {
            return $this->coletas()->estimativaSegundos((int) ceil($orgaos), (int) $lote->ano) + 600;
        }

        return (int) config('dados_gerenciais.fila.estimativa_municipio_segundos', 3600);
    }

    // ── Agendador ───────────────────────────────────────────────────────────

    /** Uma volta do dados:fila: travadas → reenvios vencidos → volta da concorrência → vagas → lotes. */
    public function tick(): array
    {
        $r = [
            'travadas' => $this->marcarTravadas(),
            'reenviadas' => $this->reenviarAgendadas(),
            'concorrencia_restaurada' => $this->restaurarSeCalmo(),
        ];
        $r['iniciadas'] = $this->preencher();
        foreach (ColetaLote::where('status', ColetaLote::ATIVO)->pluck('id') as $id) {
            $this->verificarLote((int) $id);
        }
        $r['limite'] = $this->limite();
        $r['ocupadas'] = $this->ocupadas();
        $r['bloqueio'] = $this->bloqueio();
        DB::table('dg_fila_estado')->where('id', 1)->update(['ultima_volta_em' => now()]);

        return $r;
    }

    /** Última volta completa do dados:fila (UTC), ou null se nunca rodou. */
    public function ultimaVolta(): ?Carbon
    {
        $v = $this->estado()->ultima_volta_em ?? null;

        return $v ? Carbon::parse($v, 'UTC') : null;
    }

    /** O dados:fila não completa uma volta há mais de N min (padrão 5): o agendador parou ou está falhando. */
    public function semVolta(): bool
    {
        $u = $this->ultimaVolta();

        return ! $u || $u->lt(now()->subMinutes(max(1, (int) config('dados_gerenciais.fila.alerta_sem_volta_minutos', 5))));
    }

    // ── Apoio ───────────────────────────────────────────────────────────────

    private function registrarExecucao(string $workflow, string $status, ?int $loteId, array $resumo, ?string $erro = null, ?string $texto = null): void
    {
        $e = Execucao::create([
            'tipo' => 'fila', 'referencia_tipo' => $loteId ? 'lote' : null, 'referencia_id' => $loteId, 'workflow' => $workflow,
            'status' => Execucao::RODANDO, 'iniciada_em' => now(), 'resumo' => json_encode($resumo + ($texto ? ['texto' => $texto] : []), JSON_UNESCAPED_UNICODE),
        ]);
        $e->finalizar($status, $erro);
    }

    private function disco(): DiscoService
    {
        return app(DiscoService::class);
    }

    private function coletas(): ColetaService
    {
        return app(ColetaService::class);
    }
}
