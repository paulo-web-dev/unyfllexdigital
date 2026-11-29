<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\Participacao;

/**
 * Prompt e schema da extração de participantes de uma ata/termo (Fase 3).
 * A IA recebe o PDF (lê texto e páginas escaneadas) + o contexto da contratação já coletado
 * pela API do PNCP, e devolve JSON no schema abaixo (saída estruturada).
 */
class ExtracaoAta
{
    public const TIPOS = ['ata_sessao', 'termo_homologacao', 'termo_adjudicacao', 'resultado_julgamento', 'relatorio_disputa', 'ata_registro_precos', 'outro'];

    public static function sistema(): string
    {
        return <<<'TXT'
Você extrai dados de documentos de licitações públicas brasileiras (atas de sessão, termos de homologação e adjudicação, resultados de julgamento, relatórios de disputa) publicados no PNCP.

Objetivo: listar as EMPRESAS (pessoas jurídicas) que participaram da licitação e o desfecho de cada uma, principalmente quem foi inabilitado ou desclassificado e por quê.

Regras:
- Use só o que está escrito no documento. Não invente CNPJ, nome, valor nem motivo. Se um campo não aparece, use null.
- CNPJ: copie os 14 dígitos exatamente como estão no documento. Se o documento não mostra o CNPJ da empresa, use null.
- Pessoas físicas (CPF, nome de pessoa sem CNPJ, pregoeiro, membros da comissão, representantes, sócios) NÃO entram em participantes. Nunca escreva CPF.
- situacao, por empresa (e por item, quando o documento separa por item):
  vencedor = adjudicada/homologada/arrematante vencedora;
  classificado = proposta aceita/classificada mas não venceu (2º lugar em diante, cadastro reserva);
  inabilitado = reprovada na habilitação (documentos, qualificação técnica/econômica, regularidade fiscal);
  desclassificado = proposta desclassificada (preço inexequível/acima do estimado, não atendeu ao edital, amostra reprovada);
  participante = participou, mas o documento não diz o resultado.
- motivo: resumo curto (até 300 caracteres) do motivo de inabilitação/desclassificação, com o item do edital se houver. null para vencedor/classificado sem observação.
- numero_item: número do item/lote da contratação a que a linha se refere; null quando vale para a licitação inteira ou o documento não separa por item. Uma empresa pode aparecer em várias linhas (uma por item).
- ordem_classificacao: posição na classificação daquele item, se o documento informar.
- valor_proposta: valor final da proposta/lance da empresa naquele item, em reais (número com ponto decimal), se informado.
- confianca: de 0 a 1, o quanto a linha está claramente sustentada pelo texto (legibilidade, CNPJ visível, resultado explícito).
- trecho: frase curta do documento que sustenta a linha (até 200 caracteres), sem dados de pessoa física.
- documento_relevante = false quando o documento não traz participantes nem resultado (ex.: edital, termo de referência, aviso). Nesse caso, participantes = [].
- resumo: 1 ou 2 frases sobre o que o documento é e o resultado. observacoes: avisos de leitura (páginas ilegíveis, documento incompleto) ou null.
TXT;
    }

    public static function schema(): array
    {
        $nulo = fn (string $tipo) => ['anyOf' => [['type' => $tipo], ['type' => 'null']]];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['documento_relevante', 'tipo_documento', 'resumo', 'participantes', 'observacoes'],
            'properties' => [
                'documento_relevante' => ['type' => 'boolean'],
                'tipo_documento' => ['type' => 'string', 'enum' => self::TIPOS],
                'resumo' => ['type' => 'string'],
                'participantes' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['cnpj', 'razao_social', 'situacao', 'motivo', 'numero_item', 'ordem_classificacao', 'valor_proposta', 'confianca', 'trecho'],
                        'properties' => [
                            'cnpj' => $nulo('string'),
                            'razao_social' => ['type' => 'string'],
                            'situacao' => ['type' => 'string', 'enum' => Participacao::SITUACOES],
                            'motivo' => $nulo('string'),
                            'numero_item' => $nulo('integer'),
                            'ordem_classificacao' => $nulo('integer'),
                            'valor_proposta' => $nulo('number'),
                            'confianca' => ['type' => 'number'],
                            'trecho' => $nulo('string'),
                        ],
                    ],
                ],
                'observacoes' => $nulo('string'),
            ],
        ];
    }

    /** Blocos de conteúdo: o(s) PDF(s) primeiro (um .zip pode ter vários), depois o contexto. */
    public static function conteudo(string|array $pdfsBase64, Contratacao $c): array
    {
        $blocos = [];
        foreach ((array) $pdfsBase64 as $pdf) {
            $blocos[] = ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $pdf]];
        }
        $blocos[] = ['type' => 'text', 'text' => self::contexto($c).(count($blocos) > 1 ? "\n\nOs ".count($blocos).' PDFs anexados são partes do mesmo processo (vieram num .zip): considere todos.' : '')];

        return $blocos;
    }

    public static function contexto(Contratacao $c): string
    {
        $linhas = [
            'Contexto da contratação (dados da API do PNCP, para conferência):',
            '- Nº de controle PNCP: '.$c->numero_controle_pncp,
            '- Órgão: '.($c->orgao_nome ?: '—').($c->municipio ? " ({$c->municipio}/{$c->uf})" : ''),
            '- Modalidade: '.$c->modalidadeLabel(),
            '- Objeto: '.mb_substr((string) $c->objeto, 0, 1500),
        ];

        $itens = $c->itens()->orderBy('numero_item')->limit(80)->get(['numero_item', 'descricao']);
        if ($itens->isNotEmpty()) {
            $linhas[] = '';
            $linhas[] = 'Itens da contratação (número — descrição):';
            foreach ($itens as $i) {
                $linhas[] = "{$i->numero_item} — ".mb_substr(preg_replace('/\s+/', ' ', (string) $i->descricao), 0, 140);
            }
        }

        $conhecidos = $c->participacoes()->with('empresa:id,cnpj,razao_social')->limit(100)->get();
        if ($conhecidos->isNotEmpty()) {
            $linhas[] = '';
            $linhas[] = 'Fornecedores que a API já informou (CNPJ — razão social — item — situação):';
            foreach ($conhecidos as $p) {
                $linhas[] = ($p->empresa?->cnpj ?: '?').' — '.mb_substr((string) $p->empresa?->razao_social, 0, 120).' — '.($p->numero_item ?: 'geral').' — '.$p->situacao;
            }
        }

        $linhas[] = '';
        $linhas[] = 'Extraia os participantes do documento anexado conforme as regras. A lista acima é só referência: inclua todas as empresas que o documento mostra, inclusive as que não estão nela.';

        return implode("\n", $linhas);
    }
}
