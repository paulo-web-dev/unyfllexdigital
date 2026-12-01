<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\ConfigService;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\EnriquecimentoService;
use App\Services\Fornecedores\Instalacao;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Configurações do CRM (só admin). Nenhum segredo é exibido. */
class ConfiguracaoController extends Controller
{
    public const PESOS = [
        'perdeu' => 'Perdeu alguma licitação (classificado/inabilitado/desclassificado)',
        'venceu' => 'Venceu alguma vez',
        'participacao_12m' => 'Por participação nos últimos 12 meses',
        'participacao_12m_max' => 'Teto das participações em 12 meses',
        'porte_me_epp' => 'Porte ME ou EPP',
        'sede_municipio' => 'Mesmo município da sede',
        'sede_uf' => 'Mesma UF da sede',
        'telefone' => 'Tem telefone válido',
        'recente_60d' => 'Participou nos últimos 60 dias',
        'perdeu_recente_ata' => 'Inabilitada/desclassificada recentemente (ata)',
        'origem_lp' => 'Pré-inscrição na LP (demanda ativa)',
    ];

    public function index(ConfigService $config, EnriquecimentoService $enriquecimento)
    {
        if (! Instalacao::fase2()) {
            return view('fornecedores.configuracoes', ['instalado' => false]);
        }

        return view('fornecedores.configuracoes', [
            'instalado' => true,
            'c' => $config->todos(),
            'pesos' => $config->pesos(),
            'rotulosPesos' => self::PESOS,
            'ufs' => array_keys(ConsultaService::UFS),
            'provedor' => $enriquecimento->provedor(),
            'intervalo' => $enriquecimento->intervaloMs(),
            'webhookEnriq' => (bool) config('fornecedores.cnpj.webhook'),
            'fase3' => Instalacao::fase3(),
        ]);
    }

    public function update(Request $request, ConfigService $config)
    {
        abort_unless(Instalacao::fase2(), 503, 'Rode database/fornecedores/004_fase2.sql.');
        $regrasPesos = [];
        foreach (array_keys(self::PESOS) as $k) {
            // Peso da Fase 3B é opcional no envio (formulário antigo mantém o valor atual).
            $regrasPesos["pesos.{$k}"] = [in_array($k, ['perdeu_recente_ata', 'origem_lp'], true) ? 'nullable' : 'required', 'integer', 'min:0', 'max:100'];
        }
        $dados = $request->validate($regrasPesos + [
            'motivos_perda' => ['required', 'string', 'max:3000'],
            'dias_sem_contato' => ['required', 'integer', 'min:1', 'max:365'],
            'limite_por_vendedor' => ['required', 'integer', 'min:1', 'max:100000'],
            'meta_ligacoes_padrao' => ['required', 'integer', 'min:1', 'max:500'],
            'enriquecer_ufs' => ['nullable', 'array'],
            'enriquecer_ufs.*' => [Rule::in(array_keys(ConsultaService::UFS))],
            'sede_uf' => ['required', Rule::in(array_keys(ConsultaService::UFS))],
            'sede_codigo_ibge' => ['required', 'digits:7'],
            'sede_municipio_nome' => ['nullable', 'string', 'max:120'],
            'atas_amostra_percentual' => ['nullable', 'integer', 'min:0', 'max:100'],
            'atas_confianca_minima' => ['nullable', 'integer', 'min:0', 'max:100'],
            'atas_sistemas_pular' => ['nullable', 'string', 'max:2000'],
            'atas_modalidades_auto' => ['nullable', 'array'],
            'atas_modalidades_auto.*' => ['integer', Rule::in(array_keys((array) config('fornecedores.pncp.modalidades')))],
            'atas_limite_documentos_dia' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'atas_limite_custo_dia_brl' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'cotacao_dolar' => ['nullable', 'numeric', 'gt:0', 'max:100'],
            'perdedor_recente_dias' => ['nullable', 'integer', 'min:1', 'max:365'],
        ], [
            'cotacao_dolar.gt' => 'A cotação do dólar precisa ser maior que zero (ou deixe vazio).',
            'sede_codigo_ibge.digits' => 'O código IBGE da sede tem 7 dígitos (Curitiba: 4106902).',
            'motivos_perda.required' => 'Informe ao menos um motivo de perda.',
        ]);

        if (substr($dados['sede_codigo_ibge'], 0, 2) !== ConsultaService::UFS[$dados['sede_uf']]) {
            return back()->withInput()->withErrors(['sede_codigo_ibge' => 'O código IBGE da sede não pertence à UF escolhida.']);
        }

        $motivos = array_values(array_unique(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 120), preg_split('/\R/', $dados['motivos_perda'])))));
        if (! in_array('CNPJ inativo', $motivos, true)) {
            $motivos[] = 'CNPJ inativo'; // usado pelo enriquecimento automático
        }

        $config->salvar([
            'score_pesos' => array_map('intval', array_merge($config->pesos(), array_filter($dados['pesos'], fn ($v) => $v !== null))),
            'motivos_perda' => $motivos,
            'dias_sem_contato' => (int) $dados['dias_sem_contato'],
            'limite_por_vendedor' => (int) $dados['limite_por_vendedor'],
            'meta_ligacoes_padrao' => (int) $dados['meta_ligacoes_padrao'],
            'leads_automaticos' => $request->boolean('leads_automaticos'),
            'leads_incluir_mei' => $request->boolean('leads_incluir_mei'),
            'enriquecer_ufs' => array_values($dados['enriquecer_ufs'] ?? []),
            'sede_uf' => $dados['sede_uf'],
            'sede_codigo_ibge' => $dados['sede_codigo_ibge'],
            'sede_municipio_nome' => trim((string) ($dados['sede_municipio_nome'] ?? '')) ?: $config->get('sede_municipio_nome'),
        ] + (Instalacao::fase3() ? [
            'atas_automatico' => $request->boolean('atas_automatico'),
            'atas_amostra_percentual' => (int) ($dados['atas_amostra_percentual'] ?? $config->get('atas_amostra_percentual')),
            'atas_confianca_minima' => (int) ($dados['atas_confianca_minima'] ?? $config->get('atas_confianca_minima')),
            'atas_incluir_homologacao' => $request->boolean('atas_incluir_homologacao'),
            'atas_sistemas_pular' => array_values(array_unique(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 80), preg_split('/\R/', (string) ($dados['atas_sistemas_pular'] ?? '')))))),
            'atas_modalidades_auto' => array_values(array_unique(array_map('intval', $dados['atas_modalidades_auto'] ?? []))),
            'atas_limite_documentos_dia' => (int) ($dados['atas_limite_documentos_dia'] ?? $config->get('atas_limite_documentos_dia')),
            'atas_limite_custo_dia_brl' => round((float) ($dados['atas_limite_custo_dia_brl'] ?? $config->get('atas_limite_custo_dia_brl')), 2),
            'cotacao_dolar' => isset($dados['cotacao_dolar']) && $dados['cotacao_dolar'] !== '' ? round((float) $dados['cotacao_dolar'], 4) : null,
            'leads_perdedor_ata' => $request->boolean('leads_perdedor_ata'),
            'perdedor_recente_dias' => (int) ($dados['perdedor_recente_dias'] ?? $config->get('perdedor_recente_dias')),
        ] : []), Usuario::atual()->id);

        return back()->with('success', 'Configurações salvas. Para aplicar novos pesos ou a nova sede aos leads existentes, use "Recalcular score de todos".');
    }
}
