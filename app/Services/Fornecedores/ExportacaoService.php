<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Lead;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exportação CSV dos leads (";" + BOM UTF-8, abre direto no Excel).
 *   - opt_out nunca sai;
 *   - MEI (pessoa física): só razão social, CNPJ, telefone e e-mail comerciais (LGPD);
 *   - lead SEM empresa (pré-inscrição da LP sem CNPJ): nome e cidade informados, telefone de contato;
 *   - com o 007 instalado, colunas da LP no fim (origem, etiquetas, contato, plano);
 *   - com o 010, as colunas de pessoa da LP dão lugar às do contato principal (nome, cargo, telefone,
 *     e-mail) + "Outros contatos" em texto. MEI: só telefone e e-mail do principal (nome, cargo e
 *     outros contatos ficam vazios);
 *   - células começando com = + - @ ganham apóstrofo (anti CSV injection).
 */
class ExportacaoService
{
    private const COLUNAS = [
        'Razão social', 'Nome fantasia', 'CNPJ', 'Telefone', 'Telefone 2', 'E-mail', 'Município', 'UF',
        'CNAE', 'Porte', 'Situação cadastral', 'Etapa', 'Score', 'Responsável', 'Último contato', 'Próxima ação', 'Observação',
    ];

    private const COLUNAS_LP = ['Origem', 'Etiquetas', 'Contato', 'E-mail do contato', 'WhatsApp do contato', 'Plano de interesse'];

    private const COLUNAS_LP_SEM_PESSOA = ['Origem', 'Etiquetas', 'Plano de interesse'];

    private const COLUNAS_CONTATOS = ['Contato principal', 'Cargo', 'Telefone do contato', 'E-mail do contato', 'Outros contatos'];

    public function leads(Builder $query, string $arquivo): StreamedResponse
    {
        $lp = Instalacao::lp();
        $contatos = Instalacao::contatos();
        $query = $query->clone()->where('forn_leads.etapa', '<>', 'opt_out')
            ->with(array_merge(['empresa', 'responsavel:id,nome'], $lp ? ['etiquetas'] : [], $contatos ? ['contatosOrdenados'] : []));

        return response()->streamDownload(function () use ($query, $lp, $contatos) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, match (true) {
                $contatos => array_merge(self::COLUNAS, self::COLUNAS_LP_SEM_PESSOA, self::COLUNAS_CONTATOS),
                $lp => array_merge(self::COLUNAS, self::COLUNAS_LP),
                default => self::COLUNAS,
            }, ';');
            foreach ($query->lazyById(500, 'forn_leads.id', 'id') as $lead) {
                $linha = $this->linha($lead);
                if ($contatos) {
                    $linha = array_merge($linha, $this->linhaLpSemPessoa($lead), $this->linhaContatos($lead));
                } elseif ($lp) {
                    $linha = array_merge($linha, $this->linhaLp($lead));
                }
                fputcsv($out, array_map([$this, 'seguro'], $linha), ';');
            }
            fclose($out);
        }, $arquivo, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function linha(Lead $lead): array
    {
        $e = $lead->empresa;
        $tel = $lead->telefonesDeContato();

        if (! $e) {
            return [
                $lead->empresa_nome_informada ?: $lead->nome_exibido, '', '',
                Formatador::telefone($tel[0] ?? ''), Formatador::telefone($tel[1] ?? ''), $lead->contato_email,
                $lead->cidade_informada, '', '', '', '',
                $lead->etapaLabel(), $lead->score, $lead->responsavel?->nome,
                Formatador::dataHora($lead->ultimo_contato_em, ''), Formatador::dataHora($lead->proxima_acao_em, ''), 'Sem CNPJ informado',
            ];
        }

        if ($e->is_mei) {
            $telEmp = $e->telefonesValidos();

            return [$e->razao_social, '', $e->cnpjFormatado(), Formatador::telefone($telEmp[0] ?? ''), '', $e->email, '', '', '', '', '', '', '', '', '', '', 'MEI: dados restritos (LGPD)'];
        }

        return [
            $e->razao_social, $e->nome_fantasia, $e->cnpjFormatado(),
            Formatador::telefone($tel[0] ?? ''), Formatador::telefone($tel[1] ?? ''), $e->email,
            $e->municipio, $e->uf, trim(($e->cnae_principal ?? '').' '.($e->cnae_descricao ?? '')), $e->porte, $e->situacao_cadastral,
            $lead->etapaLabel(), $lead->score, $lead->responsavel?->nome,
            Formatador::dataHora($lead->ultimo_contato_em, ''), Formatador::dataHora($lead->proxima_acao_em, ''), '',
        ];
    }

    private function linhaLp(Lead $lead): array
    {
        return [
            $lead->origemLabel(),
            $lead->etiquetas->pluck('etiqueta')->implode(', '),
            $lead->contato_nome,
            $lead->contato_email,
            Formatador::telefone((string) $lead->contato_whatsapp),
            $lead->plano_interesse ? config("lp_sejafornecedor.planos.{$lead->plano_interesse}.rotulo", $lead->plano_interesse) : '',
        ];
    }

    private function linhaLpSemPessoa(Lead $lead): array
    {
        return [
            $lead->origemLabel(),
            $lead->etiquetas->pluck('etiqueta')->implode(', '),
            $lead->plano_interesse ? config("lp_sejafornecedor.planos.{$lead->plano_interesse}.rotulo", $lead->plano_interesse) : '',
        ];
    }

    /** Contato principal + "Outros contatos". MEI (LGPD): só telefone e e-mail do principal. */
    private function linhaContatos(Lead $lead): array
    {
        $todos = $lead->listaContatos();
        $p = $todos->firstWhere('principal', true);
        $tel = $p?->telefoneValido() ? Formatador::telefone($p->telefone) : '';
        if ($lead->empresa?->is_mei) {
            return ['', '', $tel, (string) $p?->email, ''];
        }

        return [(string) $p?->nome, (string) $p?->cargo, $tel, (string) $p?->email,
            LeadContatoService::resumo($todos->reject(fn ($c) => $p && $c->id === $p->id))];
    }

    private function seguro($v): string
    {
        $s = (string) ($v ?? '');

        return $s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$s : $s;
    }
}
