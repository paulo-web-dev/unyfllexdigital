<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\Proposta;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\PropostaMetricasService;
use App\Services\Fornecedores\PropostaPdfService;
use App\Services\Fornecedores\PropostaPrecoService;
use App\Services\Fornecedores\PropostaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Gerador de Propostas (008). Vendedor: só as propostas dos leads dele (404 nas outras); gestor e admin:
 * todas. Aprovação de desconto e comissão: só admin. Regras em PropostaService.
 */
class PropostaController extends Controller
{
    public function __construct(
        private PropostaService $propostas,
        private PropostaPrecoService $precos,
        private PropostaPdfService $pdf,
        private PropostaMetricasService $metricas,
    ) {}

    // ================================================================ lista e métricas

    public function index(Request $request)
    {
        if (! Instalacao::propostas()) {
            return view('fornecedores.propostas.index', ['instalado' => false]);
        }
        $u = Usuario::atual();
        $f = $request->validate([
            'de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d'],
            'vendedor' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(array_keys(Proposta::STATUS))], 'q' => ['nullable', 'string', 'max:120'],
        ]);
        $metricas = $this->metricas->resumo($u, $f['de'] ?? null, $f['ate'] ?? null, isset($f['vendedor']) ? (int) $f['vendedor'] : null);

        $q = $this->propostas->escopo(Proposta::query(), $u)->with(['lead.empresa', 'consultor:id,nome'])
            ->when($f['status'] ?? null, fn ($w, $s) => $w->where('status', $s))
            ->when($u->vePorTodos() && ($f['vendedor'] ?? null), fn ($w) => $w->where('consultor_id', (int) $f['vendedor']))
            ->when($f['de'] ?? null, fn ($w, $d) => $w->where(fn ($x) => $x->where('emitida_em', '>=', \App\Services\Fornecedores\Tempo::inicioDoDiaUtc($d))->orWhereNull('emitida_em')))
            ->when($f['ate'] ?? null, fn ($w, $d) => $w->where(fn ($x) => $x->where('emitida_em', '<', \App\Services\Fornecedores\Tempo::fimDoDiaUtc($d))->orWhereNull('emitida_em')))
            ->when(trim((string) ($f['q'] ?? '')), function ($w, $t) {
                $w->where(function ($x) use ($t) {
                    $x->where('numero', 'like', '%'.$t.'%')
                        ->orWhereIn('lead_id', $this->leadsQueCasam($t)->select('forn_leads.id'));
                });
            })
            ->orderByDesc('created_at')->orderByDesc('id');

        return view('fornecedores.propostas.index', [
            'instalado' => true,
            'usuario' => $u,
            'm' => $metricas,
            'propostas' => $q->paginate(30)->withQueryString(),
            // Pagamentos pelo Asaas (009): só admin
            'pagamentosMetricas' => $u->isAdmin() && Instalacao::pagamentos()
                ? app(\App\Services\Fornecedores\PagamentoPropostaService::class)->metricas(isset($f['vendedor']) ? (int) $f['vendedor'] : null) : null,
            'vendedores' => $u->vePorTodos() ? Usuario::where('ativo', true)->whereIn('papel', [Usuario::PAPEL_VENDEDOR, Usuario::PAPEL_GESTOR, Usuario::PAPEL_ADMIN])->orderBy('nome')->get(['id', 'nome', 'papel']) : collect(),
        ]);
    }

    // ================================================================ formulário

    public function create(Request $request)
    {
        abort_unless(Instalacao::propostas(), 404);
        $u = Usuario::atual();
        $lead = $request->integer('lead') ? Lead::with('empresa')->find($request->integer('lead')) : null;
        if ($lead && ! $this->propostas->podeCriarPara($u, $lead)) {
            abort(404);
        }

        $principal = $lead?->principal();
        $nova = new Proposta([
            'participantes' => 1, 'validade' => $this->precos->validadePadrao(), 'consultor_id' => $u->id,
            'contato_ac' => $principal?->nome ?? $lead?->contato_nome, 'lead_id' => $lead?->id,
        ]);
        if ($principal) {
            $nova->setAttribute('contato_id', $principal->id); // A/C padrão: o contato principal (010)
        }

        return $this->formulario($u, $nova, $lead);
    }

    public function edit(Proposta $proposta)
    {
        $u = $this->acesso($proposta);
        if (! $proposta->editavel()) {
            return redirect()->route('forn.propostas.show', $proposta)->with('error', 'Proposta já enviada: não pode mais ser alterada. Cancele e gere uma nova.');
        }

        return $this->formulario($u, $proposta, $proposta->lead()->with('empresa')->first());
    }

    private function formulario(Usuario $u, Proposta $p, ?Lead $lead)
    {
        $regras = $this->precos->regras();

        return view('fornecedores.propostas.form', [
            'usuario' => $u,
            'p' => $p,
            'lead' => $lead,
            'regras' => $regras,
            'tabela' => $this->precos->tabelaAte(60, $regras),
            'limite' => PropostaPrecoService::limitePercentual($u->papel, $regras),
            'consultores' => $u->vePorTodos() ? Usuario::where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'papel']) : collect(),
            'hoje' => \App\Services\Fornecedores\Tempo::hoje(),
            'contatosInstalados' => Instalacao::contatos(),
            'contatosLead' => $lead ? $lead->listaContatos() : collect(),
        ]);
    }

    /** GET /propostas/leads?q= — busca de lead (nome, CNPJ, contato) para o formulário. Vendedor: só os dele. */
    public function buscarLeads(Request $request)
    {
        abort_unless(Instalacao::propostas(), 404);
        $t = trim((string) $request->query('q', ''));
        if (mb_strlen($t) < 2) {
            return response()->json(['itens' => []]);
        }
        $itens = $this->leadsQueCasam($t)->whereNotIn('forn_leads.etapa', ['opt_out'])
            ->with(Instalacao::contatos() ? ['empresa', 'contatosOrdenados'] : ['empresa'])->limit(15)->get()
            ->map(fn (Lead $l) => [
                'id' => $l->id, 'nome' => $l->nome_exibido, 'cidade' => $l->cidade_exibida,
                'contato' => $l->principal()?->nome ?? $l->contato_nome,
                // 010: contatos do lead para o seletor do A/C (principal primeiro)
                'contatos' => $l->listaContatos()->map(fn ($c) => ['id' => $c->id, 'nome' => $c->nome, 'rotulo' => $c->rotulo(), 'principal' => $c->principal])->values(),
                'cnpj' => $l->empresa?->cnpjFormatado(), 'etapa' => $l->etapaLabel(), 'perdido' => $l->etapa === 'perdido',
            ]);

        return response()->json(['itens' => $itens]);
    }

    private function leadsQueCasam(string $t)
    {
        $digitos = preg_replace('/\D/', '', $t);
        $q = Lead::query()->select('forn_leads.*')->leftJoin('forn_empresas as e', 'e.id', '=', 'forn_leads.empresa_id')
            ->where(function ($w) use ($t, $digitos) {
                $like = '%'.$t.'%';
                $w->where('e.razao_social', 'like', $like)->orWhere('e.nome_fantasia', 'like', $like)
                    ->orWhere('forn_leads.empresa_nome_informada', 'like', $like)->orWhere('forn_leads.contato_nome', 'like', $like)
                    ->orWhere('forn_leads.contato_email', 'like', $like);
                if (strlen($digitos) >= 4) {
                    $w->orWhere('e.cnpj', 'like', '%'.$digitos.'%')->orWhere('forn_leads.contato_whatsapp', 'like', '%'.$digitos.'%');
                }
            });
        ConsultaService::escopoVendedor($q, Usuario::atual(), 'forn_leads.responsavel_id');

        return $q;
    }

    public function store(Request $request)
    {
        abort_unless(Instalacao::propostas(), 404);

        return $this->salvar($request, null);
    }

    public function update(Request $request, Proposta $proposta)
    {
        $this->acesso($proposta);

        return $this->salvar($request, $proposta);
    }

    private function salvar(Request $request, ?Proposta $proposta)
    {
        $u = Usuario::atual();
        $dados = $request->validate([
            'lead_id' => [$proposta ? 'nullable' : 'required', 'integer'],
            'consultor_id' => ['nullable', 'integer'],
            'contato_ac' => ['nullable', 'string', 'max:150'],
            'contato_id' => ['nullable', 'integer'],
            'participantes' => ['required', 'integer', 'min:1', 'max:500'],
            'participantes_nomes' => ['nullable', 'string', 'max:20000'],
            'desconto_tipo' => ['required', Rule::in(['percentual', 'valor'])],
            'desconto' => ['nullable', 'string', 'max:20'],
            'validade' => ['required', 'date_format:Y-m-d'],
            'observacao' => ['nullable', 'string', 'max:300'],
            'acao' => ['nullable', Rule::in(['gerar', 'rascunho'])],
        ], [
            'lead_id.required' => 'Escolha o lead.',
            'participantes.min' => 'Informe ao menos 1 participante.',
            'validade.date_format' => 'Informe a validade.',
            'observacao.max' => 'A observação tem no máximo 300 caracteres.',
        ]);
        if ($proposta) {
            $dados['lead_id'] = $proposta->lead_id; // o lead de uma proposta não muda
        }
        $gerar = ($dados['acao'] ?? 'gerar') === 'gerar';

        try {
            $p = $this->propostas->salvar($dados, $u, $gerar, $proposta);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $erroPdf = $this->propostas->depoisDeSalvar($p);

        $msg = match ($p->status) {
            'rascunho' => 'Rascunho salvo.',
            'aguardando_aprovacao' => "Proposta {$p->numero} gerada. O desconto de ".PropostaService::pct($p->desconto_percentual).' passa do seu limite: aguardando a aprovação do administrador. O PDF e o link são liberados depois da aprovação.',
            default => "Proposta {$p->numero} pronta.",
        };

        $r = redirect()->route('forn.propostas.show', $p)->with($p->status === 'aguardando_aprovacao' ? 'warning' : 'success', $msg);

        return $erroPdf ? $r->with('error', $erroPdf) : $r;
    }

    // ================================================================ detalhe e ações

    public function show(Proposta $proposta)
    {
        $u = $this->acesso($proposta);
        $this->propostas->atualizarExpiracao($proposta);
        $proposta->load(['lead.empresa', 'consultor:id,nome', 'aprovador:id,nome']);

        return view('fornecedores.propostas.show', [
            'usuario' => $u,
            'p' => $proposta,
            'lead' => $proposta->lead,
            'driver' => $this->pdf->driver(),
            'visualizacoes' => $proposta->registrosVisualizacao()->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get(),
            'historico' => $proposta->lead->propostasRecentes()->where('id', '<>', $proposta->id)->with('consultor:id,nome')->limit(20)->get(),
            'mensagemWhatsapp' => $proposta->token ? $this->propostas->mensagemWhatsapp($proposta) : null,
            'formas' => (array) config('imersao_sejafornecedor.comercial.formas_pagamento'),
            'motivosPerda' => (array) app(\App\Services\Fornecedores\ConfigService::class)->get('motivos_perda'),
            // Pagamento pelo Asaas (009)
            'pagamentosInstalados' => $pgInst = Instalacao::pagamentos(),
            'cobrancas' => $pgInst ? \App\Models\Fornecedores\Pagamento::where('proposta_id', $proposta->id)->orderByDesc('id')->get() : collect(),
            'bloqueioPagamento' => $pgInst ? app(\App\Services\Fornecedores\PagamentoPropostaService::class)->bloqueio($proposta) : null,
        ]);
    }

    /** POST /propostas/{p}/enviada — "Copiar link" (AJAX) marca como enviada. */
    public function enviada(Request $request, Proposta $proposta)
    {
        $u = $this->acesso($proposta);
        try {
            $this->propostas->marcarEnviada($proposta, $u, 'link copiado');
        } catch (InvalidArgumentException $e) {
            return $request->expectsJson() ? response()->json(['ok' => false, 'erro' => $e->getMessage()], 422) : back()->with('error', $e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'status' => $proposta->status, 'rotulo' => $proposta->statusLabel(), 'link' => $proposta->linkPublico()])
            : back()->with('success', 'Link copiado: proposta marcada como enviada.');
    }

    /** POST /propostas/{p}/whatsapp — registra o contato, marca enviada e abre o wa.me com a mensagem e o link. */
    public function whatsapp(Request $request, Proposta $proposta)
    {
        $u = $this->acesso($proposta);
        $proposta->load('lead.empresa');
        try {
            $url = $this->propostas->whatsapp($proposta, $u, $request->input('telefone'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->away($url);
    }

    public function aceita(Proposta $proposta)
    {
        return $this->acao($proposta, fn ($u) => $this->propostas->aceitar($proposta, $u), 'Proposta marcada como aceita.');
    }

    public function paga(Request $request, Proposta $proposta)
    {
        $d = $request->validate(['forma_pagamento' => ['nullable', Rule::in(array_keys((array) config('imersao_sejafornecedor.comercial.formas_pagamento')))], 'valor_pago' => ['nullable', 'string', 'max:20']]);

        return $this->acao($proposta, fn ($u) => $this->propostas->pagar($proposta, $u, $d['forma_pagamento'] ?? null, $d['valor_pago'] ?? null),
            'Inscrição confirmada: lead matriculado.');
    }

    public function recusada(Request $request, Proposta $proposta)
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Informe o motivo da recusa.']);

        return $this->acao($proposta, fn ($u) => $this->propostas->recusar($proposta, $u, $d['motivo'], $request->boolean('perder_lead')),
            $request->boolean('perder_lead') ? 'Proposta recusada e lead marcado como perdido.' : 'Proposta marcada como recusada.');
    }

    public function cancelar(Request $request, Proposta $proposta)
    {
        return $this->acao($proposta, fn ($u) => $this->propostas->cancelar($proposta, $u, $request->input('motivo')), 'Proposta cancelada.');
    }

    public function aprovar(Request $request, Proposta $proposta)
    {
        $obs = $request->validate(['obs' => ['nullable', 'string', 'max:500']])['obs'] ?? null;
        $r = $this->acao($proposta, fn ($u) => $this->propostas->aprovar($proposta, $u, $obs), 'Desconto aprovado: proposta pronta para envio.');
        if ($proposta->status === 'pronta' && ($erro = $this->propostas->depoisDeSalvar($proposta))) {
            session()->flash('error', $erro);
        }

        return $r;
    }

    public function recusarDesconto(Request $request, Proposta $proposta)
    {
        $obs = $request->validate(['obs' => ['required', 'string', 'max:500']], ['obs.required' => 'Explique ao vendedor por que o desconto foi recusado.'])['obs'];

        return $this->acao($proposta, fn ($u) => $this->propostas->recusarAprovacao($proposta, $u, $obs), 'Desconto recusado: a proposta voltou para rascunho com a sua observação.');
    }

    private function acao(Proposta $p, callable $fn, string $ok)
    {
        $u = $this->acesso($p);
        try {
            $fn($u);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $ok);
    }

    // ================================================================ PDF e impressão

    /** GET /propostas/{p}/pdf — Gotenberg: baixa o PDF; navegador: abre a versão de impressão. */
    public function pdf(Proposta $proposta)
    {
        $this->acesso($proposta);
        if (! $proposta->numero) {
            return back()->with('error', 'Gere a proposta antes de baixar o PDF.');
        }
        if ($proposta->status === 'aguardando_aprovacao') {
            return back()->with('error', 'O PDF é liberado depois da aprovação do desconto.');
        }
        $arquivo = $this->pdf->arquivo($proposta);
        if (! $arquivo) {
            return redirect()->route('forn.propostas.imprimir', $proposta);
        }

        return response()->download($arquivo, PropostaPdfService::nomeDownload($proposta), ['Content-Type' => 'application/pdf']);
    }

    public function imprimir(Request $request, Proposta $proposta)
    {
        $this->acesso($proposta);
        abort_unless($proposta->numero && $proposta->snapshot, 404);

        return response($this->pdf->html($proposta, 'impressao', ['autoImprimir' => ! $request->boolean('sem_dialogo')]))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    // ================================================================ acesso

    /** Vendedor: só as propostas dos leads dele (404 nas outras). */
    private function acesso(Proposta $p): Usuario
    {
        abort_unless(Instalacao::propostas(), 404);
        $u = Usuario::atual();
        abort_unless($this->propostas->podeVer($u, $p), 404);

        return $u;
    }
}
