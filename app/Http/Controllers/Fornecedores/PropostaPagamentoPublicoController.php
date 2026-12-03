<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Proposta;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\PagamentoPropostaService;
use App\Services\Fornecedores\PropostaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

/**
 * Página de pagamento da proposta (009): /proposta/{token}/pagar. Pública, sem login, noindex.
 * Mesmo token e mesmas regras de acesso do link público: token inválido, rascunho, aguardando
 * aprovação ou cancelada → página neutra (404). O POST (limiter "proposta-pagar", por IP e por token)
 * cria a cobrança no Asaas e redireciona para a invoiceUrl. Nenhum dado de cartão passa por aqui.
 */
class PropostaPagamentoPublicoController extends Controller
{
    public function __construct(private PagamentoPropostaService $pagamentos, private PropostaService $propostas) {}

    public function show(string $token)
    {
        $p = $this->proposta($token);
        if (! $p instanceof Proposta) {
            return $p;
        }
        $bloqueio = $this->pagamentos->bloqueio($p);
        $opcoes = null;
        if (! $bloqueio) {
            try {
                $opcoes = $this->pagamentos->opcoes($p);
            } catch (InvalidArgumentException $e) {
                $bloqueio = $e->getMessage();
            }
        }

        return $this->semIndice(response()->view('fornecedores.propostas.pagar', [
            'p' => $p,
            's' => (array) $p->snapshot,
            'token' => $token,
            'bloqueio' => $bloqueio,
            'paga' => $p->status === 'paga',
            'o' => $opcoes,
            'pagador' => $this->pagamentos->pagadorSugerido($p),
        ]));
    }

    public function pagar(Request $request, string $token)
    {
        $p = $this->proposta($token);
        if (! $p instanceof Proposta) {
            return $p;
        }
        $d = $request->validate([
            'forma' => ['required', Rule::in(['pix', 'cartao', 'boleto'])],
            'parcelas' => ['nullable', 'integer', 'min:1', 'max:12'],
            'nome' => ['required', 'string', 'max:150'],
            'cpf_cnpj' => ['required', 'string', 'max:20'],
            'email' => ['required', 'string', 'max:150'],
            'telefone' => ['required', 'string', 'max:20'],
        ], [
            'forma.required' => 'Escolha a forma de pagamento.',
            'nome.required' => 'Informe o nome ou a razão social de quem vai pagar.',
            'cpf_cnpj.required' => 'Informe o CPF ou o CNPJ.',
            'email.required' => 'Informe o e-mail.',
            'telefone.required' => 'Informe o telefone com DDD.',
        ]);

        try {
            $pg = $this->pagamentos->pagar($p, $d['forma'], (int) ($d['parcelas'] ?? 1), $d);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->route('proposta.publica.pagar', $token)->withInput()->with('erro', $e->getMessage());
        }

        return redirect()->away($pg->invoice_url);
    }

    /** Proposta do token (mesma regra do link público), já com a expiração atualizada; senão a página neutra. */
    private function proposta(string $token)
    {
        if (! Instalacao::pagamentos() || ! preg_match('/^[A-Za-z0-9]{48}$/', $token)) {
            return $this->neutra();
        }
        $p = Proposta::where('token', $token)->first();
        if (! $p || ! hash_equals((string) $p->token, $token)) {
            return $this->neutra();
        }
        $this->propostas->atualizarExpiracao($p);
        if (! in_array($p->status, [...Proposta::PUBLICAVEIS, 'expirada'], true)) {
            return $this->neutra();
        }

        return $p;
    }

    private function neutra()
    {
        return $this->semIndice(response()->view('fornecedores.propostas.publica-neutra', ['tipo' => 'indisponivel', 'consultor' => null], 404));
    }

    private function semIndice($resp)
    {
        $resp->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $resp->headers->set('Referrer-Policy', 'no-referrer');
        $resp->headers->set('Cache-Control', 'private, no-store');

        return $resp;
    }
}
