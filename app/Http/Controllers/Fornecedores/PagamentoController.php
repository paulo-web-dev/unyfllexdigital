<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Pagamento;
use App\Models\Fornecedores\Proposta;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\PagamentoPropostaService;
use App\Services\Fornecedores\PropostaService;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Cobranças das propostas no painel (009). Mesmas permissões da proposta: vendedor só nas dele
 * (404 nas outras), gestor e admin em todas. Cancelar cobrança: gestor e admin (rota no grupo
 * forn.papel:admin,gestor e conferido de novo no serviço).
 */
class PagamentoController extends Controller
{
    public function __construct(private PagamentoPropostaService $pagamentos, private PropostaService $propostas) {}

    /** POST /propostas/{p}/pagamento/link — "Copiar link de pagamento" (AJAX): registra na timeline e marca enviada se estava pronta. */
    public function link(Request $request, Proposta $proposta)
    {
        $u = $this->acessoProposta($proposta);
        $this->propostas->atualizarExpiracao($proposta);
        if ($motivo = $this->pagamentos->bloqueio($proposta)) {
            return response()->json(['ok' => false, 'erro' => $motivo], 422);
        }
        if ($proposta->status === 'pronta') {
            $this->propostas->marcarEnviada($proposta, $u, 'link de pagamento copiado');
        }
        \App\Models\Fornecedores\LeadAtividade::create(['lead_id' => $proposta->lead_id, 'usuario_id' => $u->id, 'tipo' => 'proposta',
            'descricao' => "Link de pagamento da proposta {$proposta->numero} copiado", 'concluido_em' => now()]);

        return response()->json(['ok' => true, 'status' => $proposta->status, 'rotulo' => $proposta->statusLabel(), 'link' => PagamentoPropostaService::linkPagar($proposta)]);
    }

    /** POST /propostas/{p}/pagamento/whatsapp — mesma regra do WhatsApp da proposta; abre o wa.me com o link de pagamento. */
    public function whatsapp(Request $request, Proposta $proposta)
    {
        $u = $this->acessoProposta($proposta);
        $proposta->load('lead.empresa');
        try {
            $url = $this->pagamentos->whatsapp($proposta, $u, $request->input('telefone'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->away($url);
    }

    public function atualizar(Pagamento $pagamento)
    {
        $u = $this->acesso($pagamento);
        try {
            $msg = $this->pagamentos->atualizarStatus($pagamento, $u);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $msg);
    }

    public function cancelar(Request $request, Pagamento $pagamento)
    {
        $u = $this->acesso($pagamento);
        $motivo = $request->validate(['motivo' => ['nullable', 'string', 'max:300']])['motivo'] ?? null;
        try {
            $this->pagamentos->cancelar($pagamento, $u, $motivo);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Cobrança cancelada no Asaas.');
    }

    public function resolverAlerta(Pagamento $pagamento)
    {
        $u = $this->acesso($pagamento);
        try {
            $this->pagamentos->resolverAlerta($pagamento, $u);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Alerta marcado como resolvido.');
    }

    private function acessoProposta(Proposta $p): Usuario
    {
        abort_unless(Instalacao::pagamentos(), 404);
        $u = Usuario::atual();
        abort_unless($this->propostas->podeVer($u, $p), 404);

        return $u;
    }

    private function acesso(Pagamento $pg): Usuario
    {
        abort_unless(Instalacao::pagamentos(), 404);
        $u = Usuario::atual();
        abort_unless($this->pagamentos->podeVer($u, $pg), 404);

        return $u;
    }
}
