<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\Rota;
use App\Models\Fornecedores\RotaItem;
use App\Models\Fornecedores\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Rotas diárias de ligação ("hoje" = data de Brasília).
 * Geração, por vendedor ativo, até meta_ligacoes_dia leads da carteira dele:
 *   1º retornos agendados até hoje (inclui atrasados) · 2º maior score · 3º sem contato há mais tempo.
 * Só entram leads com telefone válido e fora de perdido/matriculado/opt_out.
 * Status: rascunho (gestor edita) → aberta (liberada ao vendedor) → concluida (nada pendente).
 */
class RotaService
{
    public function __construct(
        private ConfigService $config,
        private LeadService $leads,
        private AtividadeService $atividades,
    ) {}

    /**
     * Gera (ou regera, se ainda rascunho) as rotas do dia. Registra execução "crm".
     * Retorna [vendedor => ['itens' => n, 'status' => ...]].
     */
    public function gerar(Usuario $autor, ?string $data = null, ?array $vendedorIds = null): array
    {
        $data = $data ?: Tempo::hoje();
        $vendedores = Usuario::where('papel', Usuario::PAPEL_VENDEDOR)->where('ativo', true)
            ->when($vendedorIds, fn ($q) => $q->whereIn('id', $vendedorIds))->orderBy('nome')->get();
        if ($vendedores->isEmpty()) {
            throw new InvalidArgumentException('Não há vendedores ativos.');
        }

        $ex = $this->leads->abrirExecucao('gerar-rotas', $autor);
        $r = [];
        foreach ($vendedores as $v) {
            $r[$v->nome] = DB::transaction(fn () => $this->gerarPara($v, $data, $autor));
        }
        $this->leads->fecharExecucao($ex, ['data' => $data, 'rotas' => $r]);

        return $r;
    }

    private function gerarPara(Usuario $vendedor, string $data, Usuario $autor): array
    {
        $rota = Rota::where('vendedor_id', $vendedor->id)->whereDate('data', $data)->first()
            ?? new Rota(['vendedor_id' => $vendedor->id, 'data' => $data]);
        if ($rota->exists && $rota->status !== Rota::RASCUNHO) {
            return ['itens' => $rota->itens()->count(), 'status' => 'mantida ('.$rota->statusLabel().')'];
        }
        $meta = (int) ($vendedor->meta_ligacoes_dia ?: $this->config->get('meta_ligacoes_padrao'));
        $rota->fill(['status' => Rota::RASCUNHO, 'meta_ligacoes' => $meta, 'gerada_por' => $autor->id])->save();
        $rota->itens()->delete();

        $fimDoDia = Tempo::fimDoDiaUtc($data);
        $base = fn () => $this->elegiveis($vendedor->id);

        // 1º retornos agendados até o fim do dia (atrasados inclusive), mais antigos primeiro
        $retornos = $base()->whereNotNull('forn_leads.proxima_acao_em')->where('forn_leads.proxima_acao_em', '<', $fimDoDia)
            ->orderBy('forn_leads.proxima_acao_em')->limit($meta)->pluck('forn_leads.id')->all();
        // 2º maior score, 3º sem contato há mais tempo (nunca contatados primeiro)
        $restante = max(0, $meta - count($retornos));
        $demais = $restante ? $base()->whereNotIn('forn_leads.id', $retornos ?: [0])
            ->orderByDesc('forn_leads.score')
            ->orderByRaw('forn_leads.ultimo_contato_em IS NOT NULL')->orderBy('forn_leads.ultimo_contato_em')
            ->limit($restante)->pluck('forn_leads.id')->all() : [];

        $ordem = 0;
        foreach ([['retorno', $retornos], ['score', $demais]] as [$motivo, $ids]) {
            foreach ($ids as $id) {
                RotaItem::create(['rota_id' => $rota->id, 'lead_id' => $id, 'ordem' => ++$ordem, 'status' => 'pendente', 'motivo_inclusao' => $motivo]);
            }
        }

        // Leads "novo" que entraram na rota → "em rota"
        Lead::whereIn('id', array_merge($retornos, $demais))->where('etapa', 'novo')->get()
            ->each(fn (Lead $l) => $this->leads->mudarEtapa($l, 'em_rota', $autor));

        return ['itens' => $ordem, 'status' => 'gerada'];
    }

    /** Leads da carteira do vendedor que podem entrar numa rota. */
    public function elegiveis(int $vendedorId): Builder
    {
        return Lead::query()->select('forn_leads.*')
            ->join('forn_empresas as e', 'e.id', '=', 'forn_leads.empresa_id')
            ->where('forn_leads.responsavel_id', $vendedorId)
            ->whereNotIn('forn_leads.etapa', Lead::ETAPAS_FECHADAS)
            ->where(fn ($w) => $w
                ->where(fn ($a) => $a->whereNotNull('e.telefone')->where('e.telefone', '<>', '')->where('e.telefone_invalido', false))
                ->orWhere(fn ($b) => $b->whereNotNull('e.telefone2')->where('e.telefone2', '<>', '')->where('e.telefone2_invalido', false)));
    }

    public function adicionar(Rota $rota, Lead $lead): RotaItem
    {
        $this->editavel($rota);
        if ((int) $lead->responsavel_id !== (int) $rota->vendedor_id) {
            throw new InvalidArgumentException('O lead não é da carteira deste vendedor.');
        }
        if (! $this->elegiveis($rota->vendedor_id)->where('forn_leads.id', $lead->id)->exists()) {
            throw new InvalidArgumentException('Lead sem telefone válido ou em etapa fechada.');
        }
        if ($rota->itens()->where('lead_id', $lead->id)->exists()) {
            throw new InvalidArgumentException('O lead já está na rota.');
        }

        return RotaItem::create([
            'rota_id' => $rota->id, 'lead_id' => $lead->id, 'status' => 'pendente', 'motivo_inclusao' => 'manual',
            'ordem' => (int) $rota->itens()->max('ordem') + 1,
        ]);
    }

    public function remover(RotaItem $item): void
    {
        $this->editavel($item->rota);
        if ($item->status !== 'pendente') {
            throw new InvalidArgumentException('Só itens pendentes podem sair da rota.');
        }
        $item->delete();
    }

    /** Nova ordem a partir da lista de ids de itens. */
    public function reordenar(Rota $rota, array $ids): void
    {
        $this->editavel($rota);
        $ordem = 0;
        foreach ($ids as $id) {
            RotaItem::where('rota_id', $rota->id)->whereKey((int) $id)->update(['ordem' => ++$ordem]);
        }
    }

    public function liberar(Rota $rota): void
    {
        if ($rota->status !== Rota::RASCUNHO) {
            return;
        }
        $rota->forceFill(['status' => Rota::ABERTA, 'liberada_em' => now()])->save();
        $this->talvezConcluir($rota);
    }

    // ---------------------------------------------------------------- vendedor

    /** Rota de hoje do usuário (só aparece liberada ou concluída). */
    public function deHoje(Usuario $usuario): ?Rota
    {
        return Rota::where('vendedor_id', $usuario->id)->whereDate('data', Tempo::hoje())->first();
    }

    public function itemAtual(Rota $rota): ?RotaItem
    {
        return $rota->itensEmOrdem()->where('status', 'pendente')->with(['lead.empresa'])->first();
    }

    /** Resultado de um item: cria a atividade (com as regras de etapa) e marca o item como feito. */
    public function registrar(RotaItem $item, Usuario $autor, array $dados): LeadAtividade
    {
        $this->operavel($item);
        $lead = $item->lead()->with('empresa')->first();

        return DB::transaction(function () use ($item, $autor, $dados, $lead) {
            $at = $this->atividades->registrarContato($lead, $autor, $dados['resultado'], $dados['observacao'] ?? null, $dados['retorno'] ?? null, $dados['telefone'] ?? null);
            $item->forceFill(['status' => 'feito', 'atividade_id' => $at->id])->save();
            $this->talvezConcluir($item->rota);

            return $at;
        });
    }

    public function pular(RotaItem $item): void
    {
        $this->operavel($item);
        $item->forceFill(['status' => 'pulado'])->save();
        $this->talvezConcluir($item->rota);
    }

    /** Pulados voltam para o fim da fila. */
    public function retomarPulados(Rota $rota): int
    {
        $max = (int) $rota->itens()->max('ordem');
        $n = 0;
        foreach ($rota->itensEmOrdem()->where('status', 'pulado')->get() as $item) {
            $item->forceFill(['status' => 'pendente', 'ordem' => $max + ++$n])->save();
        }
        if ($n && $rota->status === Rota::CONCLUIDA) {
            $rota->forceFill(['status' => Rota::ABERTA])->save();
        }

        return $n;
    }

    /** ['feitos','pulados','pendentes','total','meta','pct'] */
    public function progresso(Rota $rota): array
    {
        $c = $rota->itens()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $feitos = (int) ($c['feito'] ?? 0);
        $meta = max(1, (int) $rota->meta_ligacoes);

        return [
            'feitos' => $feitos, 'pulados' => (int) ($c['pulado'] ?? 0), 'pendentes' => (int) ($c['pendente'] ?? 0),
            'total' => (int) $c->sum(), 'meta' => (int) $rota->meta_ligacoes, 'pct' => min(100, (int) floor(100 * $feitos / $meta)),
        ];
    }

    private function talvezConcluir(Rota $rota): void
    {
        if ($rota->status === Rota::ABERTA && ! $rota->itens()->where('status', 'pendente')->exists()) {
            $rota->forceFill(['status' => Rota::CONCLUIDA])->save();
        }
    }

    private function editavel(Rota $rota): void
    {
        if ($rota->status === Rota::CONCLUIDA) {
            throw new InvalidArgumentException('Rota concluída não pode ser editada.');
        }
    }

    private function operavel(RotaItem $item): void
    {
        if ($item->rota->status !== Rota::ABERTA) {
            throw new InvalidArgumentException($item->rota->status === Rota::RASCUNHO ? 'A rota ainda não foi liberada pelo gestor.' : 'A rota já foi concluída.');
        }
        if ($item->status !== 'pendente') {
            throw new InvalidArgumentException('Este item já foi trabalhado.');
        }
    }
}
