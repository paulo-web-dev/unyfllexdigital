<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\AtividadeService;
use App\Services\Fornecedores\ConfigService;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\ExportacaoService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\LeadService;
use App\Services\Fornecedores\LeadVinculoService;
use App\Services\Fornecedores\Provedores\Normalizador;
use App\Services\Fornecedores\ScoreService;
use App\Services\Fornecedores\Tempo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * CRM — leads. Vendedor: só os próprios (404 nos outros), registra atividades e muda etapa,
 * mas não reatribui nem exporta. Gestor/admin: tudo (ações de gestão protegidas na rota).
 */
class LeadController extends Controller
{
    public function __construct(
        private ConsultaService $consulta,
        private LeadService $leads,
        private AtividadeService $atividades,
        private ConfigService $config,
        private LeadVinculoService $vinculo,
    ) {}

    public function index(Request $request)
    {
        if (! Instalacao::fase2()) {
            return view('fornecedores.leads.index', ['instalado' => false]);
        }
        $usuario = Usuario::atual();
        $porEtapa = ConsultaService::escopoVendedor(Lead::query(), $usuario)
            ->selectRaw('etapa, COUNT(*) as n')->groupBy('etapa')->pluck('n', 'etapa');

        return view('fornecedores.leads.index', [
            'instalado' => true,
            'usuario' => $usuario,
            'leads' => $this->consulta->leads($request, $usuario),
            'porEtapa' => $porEtapa,
            'vendedores' => $this->vendedores(),
            'motivos' => (array) $this->config->get('motivos_perda'),
            'diasSemContato' => (int) $this->config->get('dias_sem_contato'),
            'etiquetas' => self::etiquetasEmUso(),
        ]);
    }

    public function show(Lead $lead)
    {
        $usuario = $this->acesso($lead);
        $lp = Instalacao::lp();
        $contatos = Instalacao::contatos();
        $lead->load(array_merge(['empresa', 'responsavel:id,nome'], $lp ? ['etiquetas'] : [], $contatos ? ['contatosOrdenados'] : []));
        $empresa = $lead->empresa; // null = lead da LP sem CNPJ

        return view('fornecedores.leads.show', [
            'lead' => $lead,
            'usuario' => $usuario,
            'empresa' => $empresa,
            'lp' => $lp,
            'timeline' => $lead->atividades()->with('usuario:id,nome')->orderByDesc('created_at')->orderByDesc('id')->limit(150)->get(),
            'tarefas' => $lead->atividades()->whereNotNull('agendado_para')->whereNull('concluido_em')->orderBy('agendado_para')->get(),
            'participacoes' => $empresa ? $empresa->participacoes()->with('contratacao')
                ->join('forn_contratacoes as c', 'c.id', '=', 'forn_participacoes.contratacao_id')
                ->select('forn_participacoes.*')->orderByDesc('c.data_publicacao')->limit(12)->get() : collect(),
            'totalParticipacoes' => $empresa ? $empresa->participacoes()->count() : 0,
            'inscricoes' => $lp ? $lead->inscricoesLpRecentes()->limit(10)->get() : collect(),
            'mesclagens' => $lp ? LeadVinculoService::historico($lead) : collect(),
            'podeVincular' => $lp && $this->vinculo->podeVincular($lead),
            'conflito' => session('lead_conflito') ? Lead::with('empresa', 'responsavel:id,nome')->find(session('lead_conflito')) : null,
            'motivos' => (array) $this->config->get('motivos_perda'),
            'vendedores' => $usuario->vePorTodos() ? $this->vendedores() : collect(),
            'propostasInstaladas' => $propInst = Instalacao::propostas(),
            'propostas' => $propInst ? $lead->propostasRecentes()->with('consultor:id,nome')->limit(20)->get() : collect(),
            // Pagamento pelo Asaas (009): cobranças da proposta em destaque
            'pagamentosInstalados' => Instalacao::pagamentos(),
            // Vários contatos por lead (010)
            'contatosInstalados' => $contatos,
        ]);
    }

    /** POST /leads/{lead}/etapa — form ou JSON (kanban). */
    public function etapa(Request $request, Lead $lead)
    {
        $usuario = $this->acesso($lead);
        $dados = $request->validate([
            'etapa' => ['required', Rule::in(array_keys(Lead::ETAPAS))],
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->leads->mudarEtapa($lead, $dados['etapa'], $usuario, $dados['motivo'] ?? null);
        } catch (InvalidArgumentException $e) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'erro' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'etapa' => $lead->etapa, 'rotulo' => $lead->etapaLabel()])
            : back()->with('success', 'Etapa alterada para '.$lead->etapaLabel().'.');
    }

    /** POST /leads/{lead}/reabrir — gestor/admin. */
    public function reabrir(Request $request, Lead $lead)
    {
        $usuario = $this->acesso($lead);
        try {
            $this->leads->reabrir($lead, $usuario, $request->input('observacao'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Lead reaberto como "Contatado".');
    }

    /** POST /leads/{lead}/atividades — registro rápido (ligação), nota ou tarefa. */
    public function atividade(Request $request, Lead $lead)
    {
        $usuario = $this->acesso($lead);
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(['ligacao', 'nota', 'tarefa'])],
            'resultado' => ['required_if:tipo,ligacao', 'nullable', Rule::in(array_keys(LeadAtividade::RESULTADOS))],
            'observacao' => ['nullable', 'string', 'max:5000', 'required_if:tipo,nota'],
            'retorno' => ['nullable', 'date', 'required_if:tipo,tarefa'],
            'telefone' => ['nullable', 'string', 'max:30'], // número, ou "c:{id}" (contato) / "e:{tel}" (empresa)
        ], [
            'resultado.required_if' => 'Escolha o resultado da ligação.',
            'observacao.required_if' => 'Escreva a nota.',
            'retorno.required_if' => 'Informe a data e a hora.',
        ]);

        try {
            $msg = match ($dados['tipo']) {
                'ligacao' => $this->registrarLigacao($lead, $usuario, $dados),
                'nota' => $this->atividades->registrarNota($lead, $usuario, $dados['observacao']) ? 'Nota registrada.' : '',
                'tarefa' => $this->agendarTarefa($lead, $usuario, $dados),
            };
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $msg);
    }

    /** POST /atividades/{atividade}/concluir */
    public function concluir(LeadAtividade $atividade)
    {
        $usuario = $this->acesso($atividade->lead);
        $this->atividades->concluirTarefa($atividade, $usuario);

        return back()->with('success', 'Tarefa concluída.');
    }

    /** POST /leads/{lead}/whatsapp — registra e abre o wa.me. */
    public function whatsapp(Request $request, Lead $lead)
    {
        $usuario = $this->acesso($lead);
        $lead->load('empresa');
        try {
            // contato_id (010) = WhatsApp daquele contato; senão o telefone informado (ou o principal).
            $sel = $request->filled('contato_id') ? 'c:'.(int) $request->input('contato_id') : (string) $request->input('telefone');
            [$contato, $tel] = app(\App\Services\Fornecedores\LeadContatoService::class)->resolver($lead, $sel);
            if (! $tel) {
                return back()->with('error', 'Telefone inválido para WhatsApp.');
            }
            $this->atividades->registrarWhatsapp($lead, $usuario, $tel, $contato);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->away('https://wa.me/55'.$tel);
    }

    /** PUT /leads/{lead}/contato — telefones, e-mail e valor potencial. */
    public function contato(Request $request, Lead $lead)
    {
        $this->acesso($lead);
        $dados = $request->validate([
            'telefone' => ['nullable', 'string', 'max:20'],
            'telefone2' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'contato_nome' => ['nullable', 'string', 'max:150'],
            'contato_whatsapp' => ['nullable', 'string', 'max:20'],
            'contato_email' => ['nullable', 'email', 'max:190'],
            'valor_potencial' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ], ['email.email' => 'E-mail inválido.', 'contato_email.email' => 'E-mail do contato inválido.']);
        $invalido = fn () => back()->withInput()->with('error', 'Telefone inválido: use DDD + número (10 ou 11 dígitos).');

        // Telefones/e-mail da EMPRESA (só existe bloco na tela quando o lead tem empresa).
        if ($e = $lead->empresa) {
            foreach (['telefone' => 'telefone_invalido', 'telefone2' => 'telefone2_invalido'] as $campo => $flag) {
                $novo = Normalizador::telefone($dados[$campo] ?? null);
                if (($dados[$campo] ?? '') !== '' && ! $novo) {
                    return $invalido();
                }
                if ($novo !== $e->{$campo}) {
                    $e->{$campo} = $novo;
                    $e->{$flag} = false;
                }
            }
            $e->email = ($dados['email'] ?? null) ? mb_strtolower($dados['email']) : null;
            $e->save();
        }

        // Contato da pessoa (LP). Trocar o WhatsApp desfaz a marca de "inválido".
        $contato = [];
        // Com o 010 os contato_* ficam congelados como registro da pré-inscrição (os contatos têm tela própria).
        if (Instalacao::lp() && ! Instalacao::contatos() && $request->has('contato_whatsapp')) {
            $whats = Normalizador::telefone($dados['contato_whatsapp'] ?? null);
            if (($dados['contato_whatsapp'] ?? '') !== '' && ! $whats) {
                return $invalido();
            }
            if ($whats !== $lead->contato_whatsapp) {
                $contato += ['contato_whatsapp' => $whats, 'contato_whatsapp_invalido' => false];
            }
            $contato['contato_nome'] = trim((string) ($dados['contato_nome'] ?? '')) ?: null;
            $contato['contato_email'] = ($dados['contato_email'] ?? null) ? mb_strtolower($dados['contato_email']) : null;
        }
        $lead->forceFill($contato + ['valor_potencial' => $dados['valor_potencial'] ?? null])->save();
        app(ScoreService::class)->recalcular($lead);

        return back()->with('success', 'Contato atualizado.');
    }

    /** PUT /leads/{lead}/responsavel — gestor/admin. */
    public function responsavel(Request $request, Lead $lead)
    {
        $usuario = Usuario::atual();
        $dados = $request->validate(['responsavel_id' => ['nullable', 'integer']]);
        $vendedor = $dados['responsavel_id'] ? Usuario::where('ativo', true)->find($dados['responsavel_id']) : null;
        if ($dados['responsavel_id'] && ! $vendedor) {
            return back()->with('error', 'Responsável inválido ou inativo.');
        }
        $n = $this->leads->atribuir(collect([$lead->load('responsavel')]), $vendedor, $usuario);

        return back()->with($n ? 'success' : 'warning', $n ? 'Responsável atualizado.' : 'Nada mudou (opt-out não é atribuído).');
    }

    /** POST /leads/massa — atribuir ou mudar etapa dos selecionados (gestor/admin). */
    public function massa(Request $request)
    {
        $usuario = Usuario::atual();
        $dados = $request->validate([
            'ids' => ['required', 'array', 'max:1000'], 'ids.*' => ['integer'],
            'acao' => ['required', Rule::in(['atribuir', 'etapa'])],
            'vendedor_id' => ['nullable', 'string'],
            'etapa' => ['nullable', Rule::in(array_keys(Lead::ETAPAS))],
            'motivo' => ['nullable', 'string', 'max:255'],
        ], ['ids.required' => 'Selecione ao menos um lead.']);

        $leads = Lead::with('responsavel')->whereIn('id', $dados['ids'])->get();

        if ($dados['acao'] === 'atribuir') {
            $vendedor = ($dados['vendedor_id'] ?? '') !== '' && $dados['vendedor_id'] !== 'nenhum'
                ? Usuario::where('ativo', true)->find((int) $dados['vendedor_id']) : null;
            if (($dados['vendedor_id'] ?? '') !== 'nenhum' && ! $vendedor) {
                return back()->with('error', 'Escolha o vendedor.');
            }
            $n = $this->leads->atribuir($leads, $vendedor, $usuario);

            return back()->with('success', "{$n} lead(s) atribuído(s)".($vendedor ? " a {$vendedor->nome}" : ' a ninguém').'.');
        }

        if (empty($dados['etapa'])) {
            return back()->with('error', 'Escolha a etapa.');
        }
        $ok = 0;
        $erros = [];
        foreach ($leads as $lead) {
            try {
                $this->leads->mudarEtapa($lead, $dados['etapa'], $usuario, $dados['motivo'] ?? null) && $ok++;
            } catch (InvalidArgumentException $e) {
                $erros[$e->getMessage()] = ($erros[$e->getMessage()] ?? 0) + 1;
            }
        }
        $msg = "{$ok} lead(s) movido(s) para ".Lead::ETAPAS[$dados['etapa']].'.';
        foreach ($erros as $m => $n) {
            $msg .= " {$n} não: {$m}";
        }

        return back()->with($erros ? 'warning' : 'success', $msg);
    }

    /** POST /leads/distribuir — rodízio entre vendedores ativos (gestor/admin). */
    public function distribuir(Request $request)
    {
        try {
            $r = $this->leads->distribuir(Usuario::atual(), $this->consulta->filtroLeads($request, Usuario::atual()));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        $det = collect($r['por_vendedor'])->map(fn ($n, $nome) => "{$nome}: {$n}")->implode(' · ');
        $msg = "{$r['total']} lead(s) distribuído(s)".($det ? " ({$det})" : '').'.';
        if ($r['sem_vaga']) {
            $msg .= " {$r['sem_vaga']} ficaram sem responsável: todos os vendedores atingiram o limite de {$r['limite']} leads abertos.";
        }

        return back()->with($r['total'] ? 'success' : 'warning', $msg);
    }

    /** POST /leads/recalcular-score — selecionados ou o filtro atual (gestor/admin). */
    public function recalcularScore(Request $request, ScoreService $score)
    {
        $q = $request->filled('ids')
            ? Lead::whereIn('id', array_map('intval', (array) $request->input('ids')))
            : $this->consulta->filtroLeads($request, Usuario::atual());
        $n = 0;
        $q->clone()->with('empresa')->chunkById(500, function ($bloco) use ($score, &$n) {
            $n += $score->recalcularVarios($bloco);
        }, 'forn_leads.id', 'id');

        return back()->with('success', "Score recalculado em {$n} lead(s).");
    }

    /**
     * POST /leads/{lead}/vincular-cnpj — lead sem empresa (ou da LP com CNPJ inativo) recebe o CNPJ.
     * Se já existe lead daquela empresa, volta para a ficha oferecendo mesclar.
     */
    public function vincular(Request $request, Lead $lead)
    {
        $usuario = $this->acesso($lead);
        $dados = $request->validate(
            ['cnpj' => ['required', 'string', 'max:20', new \App\Rules\CnpjValido]],
            ['cnpj.required' => 'Informe o CNPJ.']
        );
        try {
            $r = $this->vinculo->vincular($lead, $dados['cnpj'], $usuario);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        if ($r['status'] === 'existe') {
            $d = $r['destino'];
            $msg = $this->vinculo->podeMesclar($lead, $d, $usuario)
                ? 'Já existe um lead dessa empresa. Confira abaixo e mescle os dois, se for o mesmo contato.'
                : 'Já existe um lead dessa empresa (responsável: '.($d->responsavel?->nome ?? 'sem responsável').'). Peça a um gestor para mesclar.';

            return back()->with('warning', $msg)->with('lead_conflito', $d->id);
        }

        return back()->with('success', 'CNPJ vinculado: '.$r['empresa']->nomeExibicao().'.');
    }

    /** POST /leads/{lead}/mesclar/{destino} — o lead sem empresa entra no lead da empresa (snapshot antes). */
    public function mesclar(Lead $lead, Lead $destino)
    {
        $usuario = $this->acesso($lead);
        try {
            $ex = $this->vinculo->mesclar($lead, $destino, $usuario);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('forn.leads.show', $destino)->with('success', 'Leads mesclados. O histórico da mesclagem (#'.$ex->id.') está no fim da ficha.');
    }

    /** DELETE /leads/{lead} — só admin (rota + serviço); confirma digitando o nome do lead. */
    public function excluir(Request $request, Lead $lead, \App\Services\Fornecedores\LeadExclusaoService $exclusao)
    {
        $nome = $lead->nome_exibido;
        try {
            $ex = $exclusao->excluir($lead, Usuario::atual(), $request->input('confirmacao'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('forn.leads.index')
            ->with('success', "Lead \"{$nome}\" excluído. O snapshot ficou guardado em Execuções (#{$ex->id}).");
    }

    /** GET /leads/exportar — CSV do filtro atual (gestor/admin). */
    public function exportar(Request $request, ExportacaoService $export)
    {
        return $export->leads($this->consulta->filtroLeads($request, Usuario::atual()), 'leads-'.Tempo::agora()->format('Y-m-d-His').'.csv');
    }

    // ------------------------------------------------------------------------

    /** Vendedor só acessa leads dos quais é responsável: os demais respondem 404. */
    private function acesso(Lead $lead): Usuario
    {
        $usuario = Usuario::atual();
        abort_unless($usuario->vePorTodos() || (int) $lead->responsavel_id === (int) $usuario->id, 404);

        return $usuario;
    }

    /** Etiquetas existentes (filtro da lista e do kanban). Vazio antes do 007. */
    public static function etiquetasEmUso()
    {
        return Instalacao::lp()
            ? \App\Models\Fornecedores\LeadEtiqueta::query()->select('etiqueta')->distinct()->orderBy('etiqueta')->pluck('etiqueta')
            : collect();
    }

    private function vendedores()
    {
        return Usuario::where('ativo', true)->whereIn('papel', ['vendedor', 'gestor', 'admin'])->orderByRaw("CASE WHEN papel = 'vendedor' THEN 0 ELSE 1 END")->orderBy('nome')->get(['id', 'nome', 'papel']);
    }

    private function registrarLigacao(Lead $lead, Usuario $usuario, array $d): string
    {
        $lead->loadMissing('empresa');
        $at = $this->atividades->registrarContato($lead, $usuario, $d['resultado'], $d['observacao'] ?? null, $d['retorno'] ?? null, $d['telefone'] ?? null);

        return 'Ligação registrada: '.$at->resultadoLabel().'. Etapa atual: '.$lead->fresh()->etapaLabel().'.';
    }

    private function agendarTarefa(Lead $lead, Usuario $usuario, array $d): string
    {
        $quando = Tempo::paraUtc($d['retorno']);
        if ($quando->lt(now()->subMinutes(5))) {
            throw new InvalidArgumentException('A tarefa precisa ser agendada para o futuro.');
        }
        $this->atividades->agendar($lead, $usuario, $quando, trim((string) ($d['observacao'] ?? '')) ?: 'Tarefa');

        return 'Tarefa agendada para '.Tempo::local($quando)->format('d/m/Y H:i').'.';
    }
}
