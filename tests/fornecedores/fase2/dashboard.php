<?php
use App\Models\Fornecedores\{Lead, LeadAtividade};
use App\Services\Fornecedores\{Tempo, ConfigService, DashboardService};
use Illuminate\Support\Carbon;

secao('Etapa 6 · Dashboard e configurações');

// Dashboard: vendedor x gestor
Carbon::setTestNow(Carbon::parse('2026-11-27 22:00:00', 'America/Sao_Paulo'));
$lv = Lead::where('responsavel_id', $vend1->id)->first();
$lv->forceFill(['etapa' => 'matriculado', 'etapa_alterada_em' => now()])->save();
LeadAtividade::create(['lead_id' => $lv->id, 'usuario_id' => $vend2->id, 'tipo' => 'ligacao', 'resultado' => 'atendeu', 'concluido_em' => now(), 'created_at' => now(), 'updated_at' => now()]);

$dv = app(DashboardService::class)->montar($vend1->fresh());
$dg = app(DashboardService::class)->montar($gestor->fresh());
$minhas = LeadAtividade::where('tipo', 'ligacao')->where('usuario_id', $vend1->id)->whereBetween('created_at', [Tempo::inicioDoDiaUtc(), Tempo::fimDoDiaUtc()])->count();
ok($dv['crm']['ligacoes_hoje_total'] === $minhas && count($dv['crm']['ligacoes_hoje']) === 1, "vendedor: ligações de hoje só dele ({$minhas})");
ok($dg['crm']['ligacoes_hoje_total'] >= $minhas + 1 && count($dg['crm']['ligacoes_hoje']) === 2, 'gestor: ligações de hoje por vendedor (2 vendedores)');
ok(array_sum($dv['crm']['funil']) === Lead::where('responsavel_id', $vend1->id)->count(), 'vendedor: funil só da carteira dele');
ok(array_sum($dg['crm']['funil']) === Lead::count(), 'gestor: funil de todos');
ok($dv['crm']['matriculados_mes'] === 1, 'matriculados no mês (Brasília)');
ok($dv['crm']['enriquecimento_pendente'] === null && $dg['crm']['enriquecimento_pendente'] !== null, 'enriquecimento pendente só para gestão');
ok($dv['kpis']['empresas'] === 0 && $dg['kpis']['empresas'] > 0, 'vendedor não recebe os KPIs globais de coleta');
ok($dg['crm']['taxa_atendimento_7d'] !== null, 'taxa de atendimento calculada');

como($vend1);
$r = req('GET', '/fornecedores'); $html = $r->getContent();
ok($r->getStatusCode() === 200 && str_contains($html, 'Funil por etapa') && ! str_contains($html, 'Coleta · PNCP') && ! str_contains($html, 'Nova busca no PNCP'), 'dashboard do vendedor: CRM sem a coleta');
como($gestor);
$r = req('GET', '/fornecedores'); $html = $r->getContent();
ok($r->getStatusCode() === 200 && str_contains($html, 'Funil por etapa') && str_contains($html, 'Coleta · PNCP') && str_contains($html, 'Vera Vendedora') && str_contains($html, 'Vitor Vendedor'), 'dashboard do gestor: CRM + coleta + ligações por vendedor');
Carbon::setTestNow();

// Configurações
foreach ([$vend1, $gestor] as $u) { como($u); ok(req('GET', '/fornecedores/configuracoes')->getStatusCode() === 403 && req('PUT', '/fornecedores/configuracoes')->getStatusCode() === 403, "{$u->papel}: configurações → 403"); }
como($admin);
$r = req('GET', '/fornecedores/configuracoes'); ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Pesos do score') && ! str_contains($r->getContent(), 'segredo-teste'), 'admin abre configurações (sem segredo na tela)'); erro500($r);
$pesos = ['perdeu' => 40, 'venceu' => 5, 'participacao_12m' => 2, 'participacao_12m_max' => 10, 'porte_me_epp' => 10, 'sede_municipio' => 20, 'sede_uf' => 8, 'telefone' => 20, 'recente_60d' => 5];
req('PUT', '/fornecedores/configuracoes', ['pesos' => $pesos, 'motivos_perda' => "Sem orçamento\nPreço\n\nSem orçamento", 'dias_sem_contato' => 20, 'limite_por_vendedor' => 50, 'meta_ligacoes_padrao' => 30,
    'leads_automaticos' => '1', 'leads_incluir_mei' => '0', 'enriquecer_ufs' => ['PR', 'SC'], 'sede_uf' => 'SC', 'sede_codigo_ibge' => '4219507']);
$cfg = new ConfigService; $cfg->limpar();
ok($cfg->pesos()['perdeu'] === 40 && $cfg->get('sede_codigo_ibge') === '4219507' && $cfg->get('enriquecer_ufs') === ['PR', 'SC'], 'salva pesos, sede e UFs');
ok($cfg->get('motivos_perda') === ['Sem orçamento', 'Preço', 'CNPJ inativo'], 'motivos sem duplicados e "CNPJ inativo" garantido');
ok($cfg->get('leads_automaticos') === true && $cfg->get('leads_incluir_mei') === false && $cfg->get('meta_ligacoes_padrao') === 30, 'liga/desliga e meta padrão');
$r = req('PUT', '/fornecedores/configuracoes', ['pesos' => $pesos, 'motivos_perda' => 'x', 'dias_sem_contato' => 20, 'limite_por_vendedor' => 50, 'meta_ligacoes_padrao' => 30, 'sede_uf' => 'PR', 'sede_codigo_ibge' => '4219507']);
$cfg->limpar();
ok($cfg->get('sede_uf') === 'SC', 'IBGE da sede de outra UF é recusado');

// Lead automático para empresa nova vinda do PNCP
$buscaA = App\Models\Fornecedores\Busca::create(['usuario_id' => $admin->id, 'uf' => 'PR', 'codigo_ibge' => '4106902', 'municipio_nome' => 'Curitiba', 'data_inicial' => now()->subDays(3), 'data_final' => now(), 'modalidades' => [6], 'progresso' => [], 'status' => 'em_andamento']);
$cnpjNovo = cnpjValido(30000123);
$r = api('POST', '/api/n8n/fornecedores/lote', ['busca_id' => $buscaA->id, 'modalidade' => 6, 'pagina' => 1, 'total_paginas' => 1, 'contratacoes' => [[
    'numeroControlePNCP' => 'AUTO-1', 'orgaoEntidade' => ['cnpj' => '76417005000186'], 'unidadeOrgao' => ['ufSigla' => 'PR', 'codigoIbge' => '4106902'], 'anoCompra' => 2026, 'sequencialCompra' => 9,
    'itens' => [['numeroItem' => 1, 'quantidade' => 2, 'resultados' => [['niFornecedor' => $cnpjNovo, 'tipoPessoa' => 'PJ', 'nomeRazaoSocialFornecedor' => 'NOVA AUTO LTDA', 'porteFornecedorNome' => 'EPP', 'valorUnitarioHomologado' => 10, 'valorTotalHomologado' => 20,
        'localidadeFornecedor' => ['uf' => 'SC', 'codigoIbgeMunicipio' => '4219507', 'nomeMunicipio' => 'Xanxerê']]]]],
]]]);
$eNova = App\Models\Fornecedores\Empresa::where('cnpj', $cnpjNovo)->first();
ok($r->getStatusCode() === 200 && $eNova && $eNova->porte === 'EPP' && $eNova->codigo_ibge === '4219507' && $eNova->uf === 'SC', 'coleta: porte do PNCP padronizado e localidadeFornecedor gravada');
$lNova = Lead::where('empresa_id', $eNova->id)->first();
ok($lNova && str_contains($lNova->motivo_score, 'Mesmo município da sede') && str_contains($lNova->motivo_score, 'Porte EPP'), 'lead automático criado; proximidade da sede (Xanxerê) pela localidade do PNCP');
app(ConfigService::class)->salvar(['leads_automaticos' => false, 'sede_uf' => 'PR', 'sede_codigo_ibge' => '4106902', 'leads_incluir_mei' => true, 'enriquecer_ufs' => []]);

// Telas finais em todos os papéis (sem 500)
foreach ([$admin, $gestor, $vend1] as $u) {
    como($u);
    foreach (['/fornecedores', '/fornecedores/leads', '/fornecedores/leads/kanban', '/fornecedores/agenda', '/fornecedores/minha-rota', '/fornecedores/empresas'] as $uri) {
        $r = req('GET', $uri); ok($r->getStatusCode() === 200, "{$u->papel} GET {$uri} → 200"); erro500($r);
    }
}
