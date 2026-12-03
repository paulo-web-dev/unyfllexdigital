<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadContato;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\LeadContatoService;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Contatos (pessoas) do lead (010). Vendedor: só nos leads dele (404 nos outros); gestor/admin: em todos.
 * Lead em opt-out: os contatos continuam editáveis (só não se registra contato com ele).
 */
class LeadContatoController extends Controller
{
    public function __construct(private LeadContatoService $contatos) {}

    /** POST /leads/{lead}/contatos */
    public function store(Request $request, Lead $lead)
    {
        $usuario = $this->acesso($lead);
        try {
            $c = $this->contatos->salvar($lead, $this->dados($request), $usuario->id);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage())->with('contato_form', 'novo');
        }

        return back()->with('success', 'Contato '.$c->rotulo().' adicionado.');
    }

    /** PUT /leads/{lead}/contatos/{contato} */
    public function update(Request $request, Lead $lead, LeadContato $contato)
    {
        $this->acesso($lead, $contato);
        try {
            $c = $this->contatos->salvar($lead, $this->dados($request), null, $contato);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage())->with('contato_form', (string) $contato->id);
        }

        return back()->with('success', 'Contato '.$c->rotulo().' atualizado.');
    }

    /** POST /leads/{lead}/contatos/{contato}/principal */
    public function principal(Lead $lead, LeadContato $contato)
    {
        $this->acesso($lead, $contato);
        $this->contatos->tornarPrincipal($contato);

        return back()->with('success', $contato->rotulo().' agora é o contato principal.');
    }

    /** DELETE /leads/{lead}/contatos/{contato} */
    public function destroy(Lead $lead, LeadContato $contato)
    {
        $this->acesso($lead, $contato);
        $nome = $contato->rotulo();
        $this->contatos->remover($contato);

        return back()->with('success', "Contato {$nome} removido.");
    }

    private function dados(Request $request): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:150'],
            'cargo' => ['nullable', 'string', 'max:80'],
            'telefone' => ['nullable', 'string', 'max:20'],
            'tem_whatsapp' => ['nullable', 'boolean'],
            'email' => ['nullable', 'string', 'max:190'],
            'observacao' => ['nullable', 'string', 'max:255'],
            'principal' => ['nullable', 'boolean'],
        ], ['nome.required' => 'Informe o nome do contato.']);
    }

    private function acesso(Lead $lead, ?LeadContato $contato = null): Usuario
    {
        abort_unless(Instalacao::contatos(), 404);
        $usuario = Usuario::atual();
        abort_unless($usuario->vePorTodos() || (int) $lead->responsavel_id === (int) $usuario->id, 404);
        abort_if($contato && (int) $contato->lead_id !== (int) $lead->id, 404);

        return $usuario;
    }
}
