<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\Participacao;
use App\Models\Fornecedores\Usuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Consultas (filtros + paginação) das telas da Fase 1.
 * Escopo por usuário: Empresas e Contratações são base comum (leitura para todos os papéis
 * que as acessam). O escopo "só o que é do vendedor" se aplica a leads/rotas (Fase 2) — ver escopoVendedor().
 */
class ConsultaService
{
    public const UFS = [
        'AC' => '12', 'AL' => '27', 'AP' => '16', 'AM' => '13', 'BA' => '29', 'CE' => '23', 'DF' => '53',
        'ES' => '32', 'GO' => '52', 'MA' => '21', 'MT' => '51', 'MS' => '50', 'MG' => '31', 'PA' => '15',
        'PB' => '25', 'PR' => '41', 'PE' => '26', 'PI' => '22', 'RJ' => '33', 'RN' => '24', 'RS' => '43',
        'RO' => '11', 'RR' => '14', 'SC' => '42', 'SP' => '35', 'SE' => '28', 'TO' => '17',
    ];

    public function buscas(Request $r): LengthAwarePaginator
    {
        $status = $r->query('status');

        return Busca::query()->with('usuario:id,nome')
            ->when($status === 'travada', fn ($q) => $q->travadas())
            ->when(in_array($status, [Busca::PENDENTE, Busca::EM_ANDAMENTO, Busca::CONCLUIDA, Busca::ERRO], true), fn ($q) => $q->where('status', $status))
            ->when($r->filled('uf'), fn ($q) => $q->where('uf', strtoupper($r->query('uf'))))
            ->latest('id')
            ->paginate(20)->withQueryString();
    }

    public function contratacoes(Request $r): LengthAwarePaginator
    {
        return $this->filtroContratacoes($r)
            ->withCount('participacoes')
            ->orderByDesc('data_publicacao')->orderByDesc('id')
            ->paginate(25)->withQueryString();
    }

    /** Filtros de contratações que a lista e o "Processar atas das filtradas" compartilham. */
    public const FILTROS_CONTRATACAO = ['q', 'orgao', 'municipio', 'uf', 'modalidade', 'busca', 'de', 'ate', 'atas'];

    public function filtroContratacoes(Request $r): Builder
    {
        $texto = trim((string) $r->input('q', ''));
        $orgao = trim((string) $r->input('orgao', ''));
        $municipio = trim((string) $r->input('municipio', ''));
        $atas = (string) $r->input('atas', '');

        return Contratacao::query()
            ->when($texto !== '', fn ($q) => $q->where(fn ($w) => $w->where('objeto', 'like', '%'.$this->like($texto).'%')->orWhere('numero_controle_pncp', 'like', '%'.$this->like($texto).'%')))
            ->when($orgao !== '', function ($q) use ($orgao) {
                $cnpj = preg_replace('/\D/', '', $orgao);
                $q->where(fn ($w) => $w->where('orgao_nome', 'like', '%'.$this->like($orgao).'%')
                    ->when(strlen($cnpj) >= 8, fn ($x) => $x->orWhere('orgao_cnpj', 'like', $cnpj.'%')));
            })
            ->when($municipio !== '', fn ($q) => $q->where(fn ($w) => $w->where('municipio', 'like', '%'.$this->like($municipio).'%')->orWhere('codigo_ibge', $municipio)))
            ->when($r->filled('uf'), fn ($q) => $q->where('uf', strtoupper((string) $r->input('uf'))))
            ->when($r->filled('modalidade'), fn ($q) => $q->where('modalidade', (int) $r->input('modalidade')))
            ->when($r->filled('busca'), fn ($q) => $q->daBusca((int) $r->input('busca')))
            ->when($r->filled('de'), fn ($q) => $q->whereDate('data_publicacao', '>=', $r->input('de')))
            ->when($r->filled('ate'), fn ($q) => $q->whereDate('data_publicacao', '<=', $r->input('ate')))
            ->when($atas !== '' && array_key_exists($atas, Contratacao::ATAS_ROTULOS) && Instalacao::fase3(), fn ($q) => $q->where('atas_status', $atas));
    }

    /** Filtros de empresas que a lista, o "Gerar leads" e o "Enriquecer" compartilham. */
    public const FILTROS_EMPRESA = ['q', 'situacao', 'porte', 'busca', 'uf', 'municipio', 'cnae', 'telefone', 'enriquecimento', 'mei', 'lead'];

    public function filtroEmpresas(Request $r): Builder
    {
        $texto = trim((string) $r->input('q', ''));
        $situacao = $r->input('situacao');
        $fase2 = Instalacao::fase2();

        return Empresa::query()
            ->when($texto !== '', function ($q) use ($texto) {
                $cnpj = preg_replace('/\D/', '', $texto);
                $q->where(fn ($w) => $w->where('razao_social', 'like', '%'.$this->like($texto).'%')
                    ->orWhere('nome_fantasia', 'like', '%'.$this->like($texto).'%')
                    ->when(strlen($cnpj) >= 8, fn ($x) => $x->orWhere('cnpj', 'like', $cnpj.'%')));
            })
            ->when($r->filled('porte'), fn ($q) => $q->where('porte', $r->input('porte')))
            ->when($r->filled('uf'), fn ($q) => $q->where('uf', mb_strtoupper((string) $r->input('uf'))))
            ->when($r->filled('municipio'), function ($q) use ($r, $fase2) {
                $m = trim((string) $r->input('municipio'));
                $q->where(fn ($w) => $w->where('municipio', 'like', '%'.$this->like($m).'%')
                    ->when($fase2 && preg_match('/^\d{7}$/', $m), fn ($x) => $x->orWhere('codigo_ibge', $m)));
            })
            ->when($r->filled('cnae'), fn ($q) => $q->where('cnae_principal', 'like', preg_replace('/\D/', '', (string) $r->input('cnae')).'%'))
            ->when(in_array($situacao, Participacao::SITUACOES, true), fn ($q) => $q->whereHas('participacoes', fn ($p) => $p->where('situacao', $situacao)))
            ->when($r->filled('busca'), fn ($q) => $q->whereHas('participacoes.contratacao', fn ($c) => $c->daBusca((int) $r->input('busca'))))
            ->when($fase2 && $r->input('telefone') === '1', fn ($q) => $q->comTelefoneValido())
            ->when($fase2 && $r->input('telefone') === '0', fn ($q) => $q->whereNot(fn ($w) => $w->comTelefoneValido()))
            ->when($fase2 && in_array($r->input('enriquecimento'), ['pendente', 'processando', 'ok', 'erro', 'nao_encontrado'], true), fn ($q) => $q->where('enriquecimento_status', $r->input('enriquecimento')))
            ->when($r->input('mei') === '1', fn ($q) => $q->where('is_mei', true))
            ->when($r->input('mei') === '0', fn ($q) => $q->where('is_mei', false))
            ->when($fase2 && $r->input('lead') === '1', fn ($q) => $q->whereHas('lead'))
            ->when($fase2 && $r->input('lead') === '0', fn ($q) => $q->whereDoesntHave('lead'));
    }

    public function empresas(Request $r): LengthAwarePaginator
    {
        return $this->filtroEmpresas($r)
            ->withCount([
                'participacoes',
                'participacoes as vitorias_count' => fn ($q) => $q->where('situacao', 'vencedor'),
            ])
            ->withMax('participacoes as ultima_participacao_em', 'created_at')
            ->when(Instalacao::fase2(), fn ($q) => $q->with('lead:id,empresa_id,etapa,score'))
            ->when($r->query('ordem') === 'participacoes', fn ($q) => $q->orderByDesc('participacoes_count'))
            ->when($r->query('ordem') === 'az', fn ($q) => $q->orderBy('razao_social'))
            ->when(! in_array($r->query('ordem'), ['participacoes', 'az'], true), fn ($q) => $q->latest('id'))
            ->paginate(25)->withQueryString();
    }

    public const FILTROS_LEAD = ['q', 'etapa', 'vendedor', 'score_min', 'uf', 'municipio', 'telefone', 'sem_contato', 'vencida', 'mei', 'etiqueta', 'origem'];

    /**
     * Leads com filtros + escopo do usuário (vendedor só vê os dele).
     * Sem filtro de etapa: todas, exceto opt_out (que só aparece se pedido explicitamente).
     * LEFT JOIN em forn_empresas: lead da LP pode não ter empresa (empresa_id NULL).
     */
    public function filtroLeads(Request $r, Usuario $usuario): Builder
    {
        $lp = Instalacao::lp();
        $q = Lead::query()->select('forn_leads.*')->leftJoin('forn_empresas as e', 'e.id', '=', 'forn_leads.empresa_id');
        self::escopoVendedor($q, $usuario, 'forn_leads.responsavel_id');

        $etapa = $r->input('etapa');
        if (array_key_exists((string) $etapa, Lead::ETAPAS)) {
            $q->where('forn_leads.etapa', $etapa);
        } elseif ($etapa === 'abertos') {
            $q->whereNotIn('forn_leads.etapa', Lead::ETAPAS_FECHADAS);
        } else {
            $q->where('forn_leads.etapa', '<>', 'opt_out');
        }

        $texto = trim((string) $r->input('q', ''));
        if ($texto !== '') {
            $like = '%'.$this->like($texto).'%';
            $digitos = preg_replace('/\D/', '', $texto);
            $q->where(fn ($w) => $w->where('e.razao_social', 'like', $like)
                ->orWhere('e.nome_fantasia', 'like', $like)
                ->when(strlen($digitos) >= 8, fn ($x) => $x->orWhere('e.cnpj', 'like', $digitos.'%'))
                ->when($lp, fn ($x) => $x->orWhere('forn_leads.empresa_nome_informada', 'like', $like)
                    ->orWhere('forn_leads.contato_nome', 'like', $like)
                    ->orWhere('forn_leads.contato_email', 'like', $like)
                    ->when(strlen($digitos) >= 8, fn ($y) => $y->orWhere('forn_leads.contato_whatsapp', 'like', '%'.$digitos.'%')))
                ->when(Instalacao::contatos(), fn ($x) => $x->orWhereExists(fn ($s) => $s->selectRaw('1')->from('forn_lead_contatos as lcq')
                    ->whereColumn('lcq.lead_id', 'forn_leads.id')
                    ->where(fn ($c) => $c->where('lcq.nome', 'like', $like)->orWhere('lcq.email', 'like', $like)
                        ->when(strlen($digitos) >= 8, fn ($y) => $y->orWhere('lcq.telefone', 'like', '%'.$digitos.'%'))))));
        }
        if ($usuario->vePorTodos() && $r->filled('vendedor')) {
            $r->input('vendedor') === 'sem'
                ? $q->whereNull('forn_leads.responsavel_id')
                : $q->where('forn_leads.responsavel_id', (int) $r->input('vendedor'));
        }
        if ($r->filled('score_min')) {
            $q->where('forn_leads.score', '>=', (int) $r->input('score_min'));
        }
        if ($r->filled('uf')) {
            // Lead sem empresa não tem UF confiável (a LP só pede a cidade): só entra pelo município.
            $q->where('e.uf', mb_strtoupper((string) $r->input('uf')));
        }
        if ($r->filled('municipio')) {
            $m = trim((string) $r->input('municipio'));
            $q->where(fn ($w) => $w->where('e.municipio', 'like', '%'.$this->like($m).'%')->orWhere('e.codigo_ibge', $m)
                ->when($lp, fn ($x) => $x->orWhere('forn_leads.cidade_informada', 'like', '%'.$this->like($m).'%')));
        }
        $telValido = self::condicaoTelefoneValido($lp);
        if ($r->input('telefone') === '1') {
            $q->where($telValido);
        } elseif ($r->input('telefone') === '0') {
            $q->whereNot($telValido);
        }
        if ($r->filled('sem_contato')) {
            $dias = max(1, (int) $r->input('sem_contato'));
            $q->where(fn ($w) => $w->whereNull('forn_leads.ultimo_contato_em')->orWhere('forn_leads.ultimo_contato_em', '<', now()->subDays($dias)));
        }
        if ($r->input('vencida') === '1') {
            $q->whereNotNull('forn_leads.proxima_acao_em')->where('forn_leads.proxima_acao_em', '<', now());
        }
        if ($r->input('mei') === '1') {
            $q->where('e.is_mei', true);
        } elseif ($r->input('mei') === '0') {
            $q->where(fn ($w) => $w->where('e.is_mei', false)->orWhereNull('e.id'));
        }
        if ($lp && $r->filled('etiqueta')) {
            $etiqueta = mb_substr(trim((string) $r->input('etiqueta')), 0, 40);
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('forn_lead_etiquetas as le')
                ->whereColumn('le.lead_id', 'forn_leads.id')->where('le.etiqueta', $etiqueta));
        }
        if ($lp && array_key_exists((string) $r->input('origem'), Lead::ORIGENS)) {
            $q->where('forn_leads.origem', $r->input('origem'));
        }

        return $q;
    }

    /**
     * "Tem telefone utilizável" em SQL (alias "e" = forn_empresas, LEFT JOIN): telefone/telefone2 válido
     * da empresa OU, com o 010, algum contato com telefone válido (sem o 010: o WhatsApp informado na
     * LP, não marcado inválido). Mesma regra de Lead::telefonesDeContato(). Usada na lista de leads e
     * na elegibilidade das rotas.
     */
    public static function condicaoTelefoneValido(?bool $lp = null): \Closure
    {
        $lp ??= Instalacao::lp();
        $contatos = Instalacao::contatos();

        return fn ($w) => $w
            ->where(fn ($a) => $a->whereNotNull('e.telefone')->where('e.telefone', '<>', '')->where('e.telefone_invalido', false))
            ->orWhere(fn ($b) => $b->whereNotNull('e.telefone2')->where('e.telefone2', '<>', '')->where('e.telefone2_invalido', false))
            ->when($contatos, fn ($x) => $x->orWhereExists(fn ($s) => $s->selectRaw('1')->from('forn_lead_contatos as lc')
                ->whereColumn('lc.lead_id', 'forn_leads.id')->whereNotNull('lc.telefone')->where('lc.telefone', '<>', '')->where('lc.telefone_invalido', false)))
            ->when($lp && ! $contatos, fn ($x) => $x->orWhere(fn ($c) => $c->whereNotNull('forn_leads.contato_whatsapp')
                ->where('forn_leads.contato_whatsapp', '<>', '')->where('forn_leads.contato_whatsapp_invalido', false)));
    }

    public function leads(Request $r, Usuario $usuario): LengthAwarePaginator
    {
        $q = $this->filtroLeads($r, $usuario)->with(['empresa', 'responsavel:id,nome']);
        if (Instalacao::lp()) {
            $q->with('etiquetas');
        }
        if (Instalacao::contatos()) {
            $q->with('contatosOrdenados'); // contato principal e telefones sem uma consulta por lead
        }
        match ($r->input('ordem')) {
            'contato' => $q->orderByRaw('forn_leads.ultimo_contato_em IS NOT NULL')->orderBy('forn_leads.ultimo_contato_em'),
            'proxima' => $q->orderByRaw('forn_leads.proxima_acao_em IS NULL')->orderBy('forn_leads.proxima_acao_em'),
            'recentes' => $q->orderByDesc('forn_leads.id'),
            'az' => Instalacao::lp()
                ? $q->orderByRaw('COALESCE(e.razao_social, forn_leads.empresa_nome_informada, forn_leads.contato_nome)')
                : $q->orderBy('e.razao_social'),
            default => $q->orderByDesc('forn_leads.score')->orderByDesc('forn_leads.id'),
        };

        return $q->paginate(30)->withQueryString();
    }

    /** Texto curto dos filtros aplicados (para o histórico das execuções). */
    public function descreverFiltros(Request $r): string
    {
        $partes = [];
        foreach (self::FILTROS_EMPRESA as $f) {
            if ($r->filled($f)) {
                $partes[] = $f.'='.mb_substr((string) $r->input($f), 0, 40);
            }
        }

        return $partes ? implode(', ', $partes) : 'sem filtros';
    }

    public function portes(): array
    {
        return Empresa::query()->whereNotNull('porte')->distinct()->orderBy('porte')->pluck('porte')->all();
    }

    public function historicoEmpresa(Empresa $empresa): LengthAwarePaginator
    {
        return Participacao::query()
            ->where('empresa_id', $empresa->id)
            ->with('contratacao')
            ->join('forn_contratacoes as c', 'c.id', '=', 'forn_participacoes.contratacao_id')
            ->select('forn_participacoes.*')
            ->orderByDesc('c.data_publicacao')->orderBy('forn_participacoes.numero_item')
            ->paginate(30)->withQueryString();
    }

    public function execucoes(Request $r): LengthAwarePaginator
    {
        return Execucao::query()
            ->when(in_array($r->query('tipo'), Execucao::TIPOS, true), fn ($q) => $q->where('tipo', $r->query('tipo')))
            ->when(in_array($r->query('status'), [Execucao::RODANDO, Execucao::SUCESSO, Execucao::ERRO], true), fn ($q) => $q->where('status', $r->query('status')))
            ->when($r->filled('busca'), fn ($q) => $q->where('referencia_tipo', 'busca')->where('referencia_id', (int) $r->query('busca')))
            ->latest('id')
            ->paginate(25)->withQueryString();
    }

    /**
     * Escopo do vendedor para consultas de leads/rotas (Fase 2): vendedor só vê o que tem
     * responsavel_id = ele; admin/gestor veem tudo. Ponto único para aplicar a regra.
     */
    public static function escopoVendedor($query, Usuario $usuario, string $coluna = 'responsavel_id')
    {
        return $usuario->vePorTodos() ? $query : $query->where($coluna, $usuario->id);
    }

    private function like(string $s): string
    {
        return addcslashes($s, '%_\\');
    }
}
