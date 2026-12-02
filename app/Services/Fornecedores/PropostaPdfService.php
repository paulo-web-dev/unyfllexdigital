<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Proposta;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * PDF A4 da proposta.
 *   driver "gotenberg": manda o HTML do documento (modo pdf) e os assets (JPEGs e fontes woff2, no mesmo
 *     multipart: o contêiner não precisa de rede externa) para o Chromium do Gotenberg e guarda o PDF em
 *     storage/app/fornecedores/propostas/AAAA/ (fora de public/).
 *   driver "navegador": nada é gerado no servidor; o botão abre a versão de impressão (@page A4).
 *
 * O PDF é refeito sempre que o documento muda antes do envio (o caminho é zerado ao salvar).
 * Depois de enviada, a proposta não muda e o PDF também não (só é gerado de novo se o arquivo sumir,
 * a partir do mesmo snapshot).
 */
class PropostaPdfService
{
    public const DIR = 'fornecedores/propostas';

    public function driver(): string
    {
        return config('fornecedores.pdf.driver') === 'gotenberg' && trim((string) config('fornecedores.pdf.gotenberg_url')) !== ''
            ? 'gotenberg' : 'navegador';
    }

    public function html(Proposta $p, string $modo, array $extra = []): string
    {
        return view('fornecedores.propostas.documento', ['s' => $p->snapshot, 'modo' => $modo] + $extra)->render();
    }

    /** JPEGs e fontes que o documento usa, por nome simples (como aparecem no HTML do modo pdf). */
    public static function assets(): array
    {
        $base = public_path('fornecedores/proposta');
        $lista = [];
        foreach (array_merge(glob($base.'/img/*.jpg') ?: [], glob($base.'/fonts/*.woff2') ?: []) as $arq) {
            $lista[basename($arq)] = $arq;
        }

        return $lista;
    }

    /** Gera (ou refaz) o PDF no Gotenberg. Lança em erro. Devolve o caminho relativo em storage/app. */
    public function gerar(Proposta $p): string
    {
        if ($this->driver() !== 'gotenberg') {
            throw new RuntimeException('Gotenberg não configurado (FORNECEDORES_PDF_DRIVER=gotenberg e FORNECEDORES_GOTENBERG_URL).');
        }
        if (! $p->numero || ! $p->snapshot) {
            throw new RuntimeException('A proposta ainda não foi emitida.');
        }
        $req = Http::timeout(max(10, (int) config('fornecedores.pdf.timeout', 60)))->asMultipart()
            ->attach('files', $this->html($p, 'pdf'), 'index.html', ['Content-Type' => 'text/html']);
        foreach (self::assets() as $nome => $arq) {
            $req = $req->attach('files', file_get_contents($arq), $nome);
        }
        $url = rtrim((string) config('fornecedores.pdf.gotenberg_url'), '/').'/forms/chromium/convert/html';
        $resp = $req->post($url, [
            'paperWidth' => '8.27', 'paperHeight' => '11.69',
            'marginTop' => '0', 'marginBottom' => '0', 'marginLeft' => '0', 'marginRight' => '0',
            'preferCssPageSize' => 'true', 'printBackground' => 'true', 'emulatedMediaType' => 'print',
        ]);
        if (! $resp->successful()) {
            throw new RuntimeException('Gotenberg respondeu HTTP '.$resp->status().': '.mb_substr(trim(strip_tags($resp->body())), 0, 300));
        }
        $pdf = $resp->body();
        if (! str_starts_with($pdf, '%PDF')) {
            throw new RuntimeException('Gotenberg não devolveu um PDF.');
        }

        $ano = substr((string) $p->numero, 10, 4) ?: Tempo::agora()->format('Y');
        $caminho = self::DIR.'/'.$ano.'/'.$p->numero.'.pdf';
        Storage::disk('local')->put($caminho, $pdf);
        $p->forceFill(['pdf_caminho' => $caminho, 'pdf_bytes' => strlen($pdf), 'pdf_gerado_em' => now()])->save();
        if (strlen($pdf) > (int) config('fornecedores.pdf.max_bytes', 3 * 1024 * 1024)) {
            $this->registrarFalha($p, 'PDF com '.round(strlen($pdf) / 1048576, 1).' MB (acima do limite para WhatsApp).');
        }

        return $caminho;
    }

    /** Gera só se o driver for gotenberg. Nunca lança: devolve a mensagem de erro (ou null). */
    public function gerarSeConfigurado(Proposta $p): ?string
    {
        if ($this->driver() !== 'gotenberg') {
            return null;
        }
        try {
            $this->gerar($p);

            return null;
        } catch (Throwable $e) {
            $this->registrarFalha($p, $e->getMessage());

            return 'Não foi possível gerar o PDF agora ('.$e->getMessage().'). Use "Versão para imprimir" e salve como PDF.';
        }
    }

    /** Caminho absoluto do PDF pronto para download; gera na hora se faltar (driver gotenberg). null = usar impressão. */
    public function arquivo(Proposta $p): ?string
    {
        if ($p->pdf_caminho && Storage::disk('local')->exists($p->pdf_caminho)) {
            return Storage::disk('local')->path($p->pdf_caminho);
        }
        if ($this->driver() !== 'gotenberg' || ! in_array($p->status, [...Proposta::PUBLICAVEIS, 'expirada'], true)) {
            return null;
        }
        try {
            return Storage::disk('local')->path($this->gerar($p));
        } catch (Throwable $e) {
            $this->registrarFalha($p, $e->getMessage());

            return null;
        }
    }

    public static function nomeDownload(Proposta $p): string
    {
        $empresa = trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) ($p->snapshot['lead']['nome'] ?? ''))), '-');

        return $p->numero.($empresa ? '-'.mb_substr($empresa, 0, 60) : '').'.pdf';
    }

    private function registrarFalha(Proposta $p, string $erro): void
    {
        try {
            Execucao::create([
                'tipo' => 'crm', 'workflow' => 'proposta-pdf', 'status' => Execucao::ERRO, 'iniciada_em' => now(), 'finalizada_em' => now(),
                'referencia_tipo' => 'proposta', 'referencia_id' => $p->id, 'erro' => mb_substr($erro, 0, 2000),
                'resumo' => json_encode(['proposta' => $p->numero, 'driver' => $this->driver()], JSON_UNESCAPED_UNICODE),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
