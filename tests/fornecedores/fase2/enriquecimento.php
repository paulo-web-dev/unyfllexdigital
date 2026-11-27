<?php
use App\Models\Fornecedores\{Usuario, Empresa, Execucao, Lead, LeadAtividade};
use App\Services\Fornecedores\{Tempo, Instalacao, ConfigService, LeadService, EnriquecimentoService};
use App\Services\Fornecedores\Provedores\{Normalizador, CnpjaNormalizador};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Http};

secao('Etapa 1 · Enriquecimento');
ok(Instalacao::fase2(), 'Instalacao::fase2() com as tabelas e colunas novas');

// Fuso: 22h de Brasília = 01h UTC do dia seguinte
Carbon::setTestNow(Carbon::parse('2026-11-27 22:00:00', 'America/Sao_Paulo'));
ok(Tempo::hoje() === '2026-11-27' && now()->toDateString() === '2026-11-28', '22h de Brasília: Tempo::hoje() = 27/11 (UTC já é 28/11)');
ok(Tempo::inicioDoDiaUtc()->format('Y-m-d H:i') === '2026-11-27 03:00', 'início do dia de Brasília em UTC = 03:00');
ok(App\Services\Fornecedores\Formatador::dataHora('2026-11-28 01:00:00') === '27/11/2026 22:00', 'Formatador::dataHora converte UTC → Brasília');
Carbon::setTestNow();

// Lead para empresa 3 (prioridade 2) e pedido manual para empresa 5 (prioridade 1)
$leadE3 = app(LeadService::class)->criarParaEmpresa($emp[3]);
$emp[5]->forceFill(['enriquecimento_solicitado_em' => now()])->save();
$emp[6]->forceFill(['enriquecimento_status' => 'erro', 'enriquecimento_tentativas' => 3])->save();

$r = api('GET', '/api/n8n/fornecedores/enriquecimento/pendentes', ['limite' => 3]);
$j = json_decode($r->getContent(), true);
ok($r->getStatusCode() === 200 && $j['total'] === 3, 'pendentes: 3 reservados (limite=3)');
ok($j['cnpjs'][0] === $emp[5]->cnpj && $j['cnpjs'][1] === $emp[3]->cnpj, 'prioridade: pedido manual → empresa com lead → demais');
ok(! in_array($emp[6]->cnpj, $j['cnpjs'], true), 'erro com 3 tentativas fica fora da fila');
ok($j['provedor'] === 'brasilapi' && $j['intervalo_ms'] === 1500 && str_contains($j['url_modelo'], '{cnpj}'), 'provedor, URL modelo e intervalo vêm do Laravel');
ok($j['callback_resultado'] === 'https://tunel.exemplo.test/api/n8n/fornecedores/enriquecimento/resultado', 'callback_resultado usa FORNECEDORES_CALLBACK_URL');
$ex = Execucao::find($j['execucao_id']);
ok($ex && $ex->tipo === 'enriquecimento' && $ex->status === 'rodando', 'execução tipo enriquecimento aberta');
ok(Empresa::where('enriquecimento_status', 'processando')->count() === 3, 'reservados ficam "processando"');
$j2 = json_decode(api('GET', '/api/n8n/fornecedores/enriquecimento/pendentes', ['limite' => 50])->getContent(), true);
ok(count(array_intersect($j2['cnpjs'], $j['cnpjs'])) === 0, 'segunda rodada não pega os reservados');
Empresa::whereIn('cnpj', $j2['cnpjs'])->update(['enriquecimento_status' => 'pendente', 'enriquecimento_reservado_em' => null]);
Execucao::find($j2['execucao_id'])?->finalizar('sucesso');

Empresa::where('cnpj', $j['cnpjs'][2])->update(['enriquecimento_reservado_em' => now()->subMinutes(45)]);
$j3 = json_decode(api('GET', '/api/n8n/fornecedores/enriquecimento/pendentes', ['limite' => 50])->getContent(), true);
ok(in_array($j['cnpjs'][2], $j3['cnpjs'], true), 'reserva esquecida há 45 min volta para a fila');
Empresa::where('enriquecimento_status', 'processando')->whereNotIn('cnpj', $j['cnpjs'])->update(['enriquecimento_status' => 'pendente', 'enriquecimento_reservado_em' => null]);
Execucao::find($j3['execucao_id'])?->finalizar('sucesso');

// Filtro de UF
app(ConfigService::class)->salvar(['enriquecer_ufs' => ['SC']]);
$j4 = json_decode(api('GET', '/api/n8n/fornecedores/enriquecimento/pendentes', ['limite' => 50])->getContent(), true);
ok(in_array($emp[7]->cnpj, $j4['cnpjs'], true) && in_array($emp[8]->cnpj, $j4['cnpjs'], true) && ! in_array($emp[2]->cnpj, $j4['cnpjs'], true), 'UFs para enriquecer = SC: entra empresa de SC e a sem UF que participou em SC; PR fica fora');
Empresa::whereIn('cnpj', $j4['cnpjs'])->update(['enriquecimento_status' => 'pendente', 'enriquecimento_reservado_em' => null]);
Execucao::find($j4['execucao_id'])?->finalizar('sucesso');
app(ConfigService::class)->salvar(['enriquecer_ufs' => []]);

// Resultado BrasilAPI (formato real) — empresa 5 ATIVA, empresa 3 BAIXADA; QSA enviado de propósito
$brasil = fn ($nome, $sit, $ibge, $uf, $tel1, $tel2, $mei) => [
    'razao_social' => $nome, 'nome_fantasia' => '', 'descricao_situacao_cadastral' => $sit, 'situacao_cadastral' => 2,
    'cnae_fiscal' => 4789099, 'cnae_fiscal_descricao' => 'Comércio varejista', 'codigo_porte' => 1, 'porte' => 'MICRO EMPRESA',
    'natureza_juridica' => 'Sociedade Empresária Limitada', 'data_inicio_atividade' => '2015-03-10', 'municipio' => 'CURITIBA', 'uf' => $uf,
    'codigo_municipio_ibge' => $ibge, 'ddd_telefone_1' => $tel1, 'ddd_telefone_2' => $tel2, 'email' => 'CONTATO@EMPRESA.COM.BR', 'opcao_pelo_mei' => $mei,
    'qsa' => [['nome_socio' => 'PESSOA FISICA', 'cnpj_cpf_do_socio' => '***123456**']],
];
$res = api('POST', '/api/n8n/fornecedores/enriquecimento/resultado', ['execucao_id' => $ex->id, 'provedor' => 'brasilapi', 'final' => false, 'resultados' => [
    ['cnpj' => $emp[5]->cnpj, 'ok' => true, 'status_http' => 200, 'dados' => $brasil('EMPRESA CINCO LTDA', 'ATIVA', 4106902, 'PR', '4133334444', '(41) 99999-8888', false)],
    ['cnpj' => $emp[3]->cnpj, 'ok' => true, 'status_http' => 200, 'dados' => $brasil('EMPRESA TRES LTDA', 'BAIXADA', 4209102, 'SC', '', '', false)],
]]);
$jr = json_decode($res->getContent(), true);
ok($res->getStatusCode() === 200 && $jr['ok'] === true && $jr['enriquecidas'] === 2 && $jr['inativas'] === 1, 'resultado: 2 ok, 1 inativa ('.$res->getContent().')');
$e5 = $emp[5]->fresh();
ok($e5->telefone === '4133334444' && $e5->telefone2 === '41999998888' && $e5->email === 'contato@empresa.com.br', 'telefones normalizados e e-mail em minúsculas');
ok($e5->situacao_cadastral === 'ATIVA' && $e5->cnae_principal === '4789099' && $e5->porte === 'ME' && $e5->codigo_ibge === '4106902' && $e5->data_abertura->format('Y-m-d') === '2015-03-10', 'situação, CNAE, porte ME, IBGE e abertura gravados');
ok($e5->enriquecimento_status === 'ok' && $e5->fonte_enriquecimento === 'brasilapi' && $e5->enriquecida_em && ! $e5->enriquecimento_solicitado_em, 'status ok, fonte e enriquecida_em');
$colunas = implode(' ', array_keys($e5->getAttributes()));
ok(! str_contains($colunas, 'qsa') && ! str_contains(json_encode($e5->getAttributes()), 'PESSOA FISICA'), 'QSA não gravado');
$l3 = $leadE3->fresh();
ok($l3->etapa === 'perdido' && $l3->motivo_perda === 'CNPJ inativo' && $l3->score === 0, 'CNPJ BAIXADA → lead perdido "CNPJ inativo", score 0');
ok(LeadAtividade::where('lead_id', $l3->id)->where('tipo', 'mudanca_etapa')->where('descricao', 'like', '%CNPJ inativo%automático%')->exists(), 'mudança automática registrada na timeline');

// Erro, 404, tentativas
$res = api('POST', '/api/n8n/fornecedores/enriquecimento/resultado', ['execucao_id' => $ex->id, 'provedor' => 'brasilapi', 'final' => true, 'resultados' => [
    ['cnpj' => $emp[8]->cnpj, 'ok' => false, 'status_http' => 404, 'erro' => 'não encontrado'],
    ['cnpj' => $emp[1]->cnpj, 'ok' => false, 'status_http' => 429, 'erro' => 'limite'],
    ['cnpj' => '00000000000000', 'ok' => true, 'dados' => []],
]]);
$jr = json_decode($res->getContent(), true);
ok($jr['nao_encontrado'] === 1 && $jr['erro'] === 1 && $jr['ignorados'] === 1, '404 → não encontrado; 429 → erro; CNPJ desconhecido ignorado');
ok($emp[8]->fresh()->enriquecimento_status === 'nao_encontrado', 'status nao_encontrado');
ok($emp[1]->fresh()->enriquecimento_tentativas === 1 && $emp[1]->fresh()->enriquecimento_status === 'erro', 'erro soma 1 tentativa');
$ex->refresh();
ok($ex->status === 'sucesso' && ($ex->resumoArray()['totais']['enriquecidas'] ?? 0) === 2 && ($ex->resumoArray()['totais']['lotes'] ?? 0) === 2, 'final=true fecha a execução com totais acumulados');

$exErr = Execucao::create(['tipo' => 'enriquecimento', 'workflow' => 'enriquecimento-cnpj', 'status' => 'rodando', 'iniciada_em' => now(), 'resumo' => '{}']);
api('POST', '/api/n8n/fornecedores/enriquecimento/resultado', ['execucao_id' => $exErr->id, 'provedor' => 'brasilapi', 'final' => true, 'erro_rodada' => 'Code node falhou', 'resultados' => []]);
ok($exErr->fresh()->status === 'erro' && str_contains($exErr->fresh()->erro, 'Code node'), 'erro_rodada fecha a execução como erro');
ok(api('POST', '/api/n8n/fornecedores/enriquecimento/resultado', ['provedor' => 'outro', 'resultados' => []])->getStatusCode() === 422, 'provedor desconhecido → 422');
ok(api('GET', '/api/n8n/fornecedores/enriquecimento/pendentes', [], 'errado')->getStatusCode() === 401, 'pendentes sem segredo válido → 401');

// CNPJá (formato real) e piso de intervalo
$n = (new CnpjaNormalizador)->normalizar(['taxId' => 'x', 'alias' => 'Fantasia', 'founded' => '1966-08-01', 'status' => ['id' => 2, 'text' => 'Ativa'],
    'company' => ['name' => 'RAZAO SA', 'nature' => ['text' => 'Sociedade Anônima'], 'size' => ['id' => 3, 'acronym' => 'EPP'], 'simei' => ['optant' => true], 'members' => [['person' => ['name' => 'X']]]],
    'address' => ['municipality' => 5300108, 'city' => 'Brasília', 'state' => 'DF'], 'phones' => [['area' => '61', 'number' => '34939002']],
    'emails' => [['ownership' => 'PERSONAL', 'address' => 'pessoa@gmail.com'], ['ownership' => 'CORPORATE', 'address' => 'contato@razao.com.br']], 'mainActivity' => ['id' => 6422100, 'text' => 'Bancos']]);
ok($n['situacao_cadastral'] === 'ATIVA' && $n['porte'] === 'EPP' && $n['codigo_ibge'] === '5300108' && $n['telefone'] === '6134939002' && $n['email'] === 'contato@razao.com.br' && $n['is_mei'] === true, 'CNPJá normalizada (e-mail corporativo primeiro, MEI pelo simei)');
config(['fornecedores.cnpj.provedor' => 'cnpja', 'fornecedores.cnpj.intervalo_ms' => 1500]);
ok(app(EnriquecimentoService::class)->intervaloMs() === 12000, 'CNPJá com intervalo 1500 → usa 12000 automaticamente');
config(['fornecedores.cnpj.provedor' => 'brasilapi']);
ok(Normalizador::porte(null, 'Demais') === 'DEMAIS' && Normalizador::porte(null, 'EPP') === 'EPP' && Normalizador::telefone('55 (41) 3333-4444') === '4133334444' && Normalizador::telefone('123') === null, 'porte PNCP por nome e telefone com 55/curto');

// Botões (web): gestor dispara webhook; vendedor 403
Http::fake(['n8n.exemplo.test/*' => Http::response(['ok' => true], 200)]);
como($gestor);
$r = req('POST', "/fornecedores/empresas/{$emp[4]->id}/enriquecer");
Http::assertSent(fn ($rq) => str_contains($rq->url(), 'webhook/enriq') && $rq->hasHeader('X-Webhook-Secret', 'segredo-teste'));
ok($r->getStatusCode() === 302 && $emp[4]->fresh()->enriquecimento_solicitado_em !== null, 'gestor: "Enriquecer" marca a empresa e dispara o webhook');
$r = req('POST', '/fornecedores/empresas/enriquecer', ['ids' => [$emp[1]->id, $emp[2]->id]]);
ok($emp[1]->fresh()->enriquecimento_tentativas === 0 && $emp[1]->fresh()->enriquecimento_status === 'pendente', 'enriquecer selecionadas zera tentativas e volta para a fila');
como($vend1);
ok(req('POST', "/fornecedores/empresas/{$emp[4]->id}/enriquecer")->getStatusCode() === 403, 'vendedor não pode enriquecer (403)');
ok(req('POST', '/fornecedores/empresas/gerar-leads')->getStatusCode() === 403, 'vendedor não pode gerar leads (403)');

// Telas
como($admin);
foreach (['/fornecedores/empresas', '/fornecedores/empresas?telefone=1&uf=PR&enriquecimento=ok&mei=0&lead=0&cnae=4789', "/fornecedores/empresas/{$emp[5]->id}", "/fornecedores/empresas/{$emp[3]->id}", '/fornecedores/execucoes?tipo=enriquecimento'] as $uri) {
    $r = req('GET', $uri); ok($r->getStatusCode() === 200, "GET {$uri} → 200"); erro500($r);
}
$html = req('GET', "/fornecedores/empresas/{$emp[5]->id}")->getContent();
ok(str_contains($html, '(41) 3333-4444') && str_contains($html, 'tel:+554133334444') && str_contains($html, 'ATIVA'), 'ficha: telefone formatado com tel: e situação');
$html = req('GET', '/fornecedores/empresas?telefone=1')->getContent();
ok(str_contains($html, 'EMPRESA CINCO') && ! str_contains($html, 'EMPRESA 2 LTDA'), 'filtro "tem telefone"');

// Gerar leads com filtro + MEI
$emp[6]->forceFill(['is_mei' => true])->save();
app(ConfigService::class)->salvar(['leads_incluir_mei' => false]);
$r = req('POST', '/fornecedores/empresas/gerar-leads', ['lead' => '0']);
ok(Lead::where('empresa_id', $emp[6]->id)->doesntExist() && Lead::where('empresa_id', $emp[5]->id)->exists(), 'gerar leads: MEI ignorado quando a config desliga');
$exCrm = Execucao::where('tipo', 'crm')->where('workflow', 'gerar-leads')->latest('id')->first();
ok($exCrm && $exCrm->status === 'sucesso' && str_contains($exCrm->resumo, 'Ana Admin'), 'geração de leads registrada em execuções (tipo crm, com autor)');
app(ConfigService::class)->salvar(['leads_incluir_mei' => true]);
$antes = Lead::count();
req('POST', '/fornecedores/empresas/gerar-leads', []);
ok(Lead::count() === 8 && Lead::count() > $antes, 'gerar de novo: 1 lead por empresa, sem duplicar');
$l5 = Lead::where('empresa_id', $emp[5]->id)->first();
ok($l5->score > 0 && str_contains($l5->motivo_score, 'Mesmo município da sede') && str_contains($l5->motivo_score, 'Tem telefone'), 'score do lead 5: sede Curitiba + telefone ('.$l5->score.': '.$l5->motivo_score.')');
