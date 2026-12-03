<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Proposta;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\PagamentoPropostaService;
use App\Services\Fornecedores\PropostaPdfService;
use App\Services\Fornecedores\PropostaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Link público da proposta: /proposta/{token} (sem login, noindex). Mostra só a proposta daquele token.
 * Token inválido, rascunho, aguardando aprovação ou cancelada → página neutra (404), sem vazar nada.
 * Expirada → aviso sem valores. Cada abertura da página web é registrada (robôs de prévia não contam;
 * usuário logado no painel não é registrado).
 */
class PropostaPublicaController extends Controller
{
    public function __construct(private PropostaService $propostas, private PropostaPdfService $pdf) {}

    public function show(Request $request, string $token)
    {
        $p = $this->proposta($token);
        if ($p instanceof \Illuminate\Http\Response) {
            return $p;
        }
        $this->propostas->registrarVisualizacao($p, $request->ip(), $request->userAgent(), Auth::guard('fornecedores')->check());
        $p->refresh();
        if ($p->status === 'expirada') {
            return $this->neutra('expirada', $p, 200);
        }
        $imprimir = $this->pdf->driver() !== 'gotenberg';

        return $this->semIndice(response($this->pdf->html($p, 'web', [
            'baixarUrl' => $imprimir ? route('proposta.publica.imprimir', $token) : route('proposta.publica.pdf', $token),
            'baixarImprimir' => $imprimir,
            // "Pagar agora" (009): só quando os pagamentos estão instalados e a proposta aceita pagamento
            'pagarUrl' => Instalacao::pagamentos() && ! app(PagamentoPropostaService::class)->bloqueio($p) ? route('proposta.publica.pagar', $token) : null,
        ])));
    }

    public function pdf(string $token)
    {
        $p = $this->proposta($token);
        if ($p instanceof \Illuminate\Http\Response) {
            return $p;
        }
        if ($p->status === 'expirada') {
            return $this->neutra('expirada', $p, 200);
        }
        $arquivo = $this->pdf->arquivo($p);
        if (! $arquivo) {
            return redirect()->route('proposta.publica.imprimir', $token);
        }

        return $this->semIndice(response()->download($arquivo, PropostaPdfService::nomeDownload($p), ['Content-Type' => 'application/pdf']));
    }

    public function imprimir(Request $request, string $token)
    {
        $p = $this->proposta($token);
        if ($p instanceof \Illuminate\Http\Response) {
            return $p;
        }
        if ($p->status === 'expirada') {
            return $this->neutra('expirada', $p, 200);
        }

        return $this->semIndice(response($this->pdf->html($p, 'impressao', ['autoImprimir' => ! $request->boolean('sem_dialogo')])));
    }

    /** Proposta publicável do token, já com a expiração atualizada; senão a resposta neutra. */
    private function proposta(string $token)
    {
        if (! Instalacao::propostas() || ! preg_match('/^[A-Za-z0-9]{48}$/', $token)) {
            return $this->neutra('indisponivel', null, 404);
        }
        $p = Proposta::where('token', $token)->first();
        if (! $p || ! hash_equals((string) $p->token, $token)) {
            return $this->neutra('indisponivel', null, 404);
        }
        $this->propostas->atualizarExpiracao($p);
        if (! in_array($p->status, [...Proposta::PUBLICAVEIS, 'expirada'], true)) {
            return $this->neutra('indisponivel', null, 404);
        }

        return $p;
    }

    private function neutra(string $tipo, ?Proposta $p, int $status)
    {
        return $this->semIndice(response()->view('fornecedores.propostas.publica-neutra', [
            'tipo' => $tipo,
            'consultor' => $tipo === 'expirada' ? ($p->snapshot['consultor'] ?? null) : null,
        ], $status));
    }

    private function semIndice($resp)
    {
        $resp->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $resp->headers->set('Referrer-Policy', 'no-referrer');
        $resp->headers->set('Cache-Control', 'private, no-store');

        return $resp;
    }
}
