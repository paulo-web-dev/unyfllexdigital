<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Lead;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exportação CSV dos leads (";" + BOM UTF-8, abre direto no Excel).
 *   - opt_out nunca sai;
 *   - MEI (pessoa física): só razão social, CNPJ, telefone e e-mail comerciais (LGPD);
 *   - células começando com = + - @ ganham apóstrofo (anti CSV injection).
 */
class ExportacaoService
{
    private const COLUNAS = [
        'Razão social', 'Nome fantasia', 'CNPJ', 'Telefone', 'Telefone 2', 'E-mail', 'Município', 'UF',
        'CNAE', 'Porte', 'Situação cadastral', 'Etapa', 'Score', 'Responsável', 'Último contato', 'Próxima ação', 'Observação',
    ];

    public function leads(Builder $query, string $arquivo): StreamedResponse
    {
        $query = $query->clone()->where('forn_leads.etapa', '<>', 'opt_out')->with(['empresa', 'responsavel:id,nome']);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUNAS, ';');
            foreach ($query->lazyById(500, 'forn_leads.id', 'id') as $lead) {
                fputcsv($out, array_map([$this, 'seguro'], $this->linha($lead)), ';');
            }
            fclose($out);
        }, $arquivo, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function linha(Lead $lead): array
    {
        $e = $lead->empresa;
        $tel = $e?->telefonesValidos() ?? [];

        if ($e?->is_mei) {
            return [$e->razao_social, '', $e->cnpjFormatado(), Formatador::telefone($tel[0] ?? ''), '', $e->email, '', '', '', '', '', '', '', '', '', '', 'MEI: dados restritos (LGPD)'];
        }

        return [
            $e?->razao_social, $e?->nome_fantasia, $e?->cnpjFormatado(),
            Formatador::telefone($tel[0] ?? ''), Formatador::telefone($tel[1] ?? ''), $e?->email,
            $e?->municipio, $e?->uf, trim(($e?->cnae_principal ?? '').' '.($e?->cnae_descricao ?? '')), $e?->porte, $e?->situacao_cadastral,
            $lead->etapaLabel(), $lead->score, $lead->responsavel?->nome,
            Formatador::dataHora($lead->ultimo_contato_em, ''), Formatador::dataHora($lead->proxima_acao_em, ''), '',
        ];
    }

    private function seguro($v): string
    {
        $s = (string) ($v ?? '');

        return $s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$s : $s;
    }
}
