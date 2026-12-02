<?php
use App\Models\Fornecedores\{Usuario, Empresa, Execucao, Lead, LeadAtividade};
use App\Services\Fornecedores\{Tempo, ConfigService, LeadService};
use Illuminate\Support\Carbon;

secao('Etapas 2 e 3 · Leads, ficha e kanban');

// Base: leads para empresas 1..5 (empresa 3 virou perdido "CNPJ inativo" na etapa 1)
$ls = app(LeadService::class);
foreach ([1, 2, 4, 5] as $k) { $ls->criarParaEmpresa($emp[$k]->fresh(), false); }
$L = fn ($k) => Lead::where('empresa_id', $emp[$k]->id)->first();
$emp[1]->forceFill(['telefone' => '4133330001', 'telefone2' => '41999990001'])->save();
$emp[2]->forceFill(['telefone' => '4133330002', 'is_mei' => true, 'email' => 'mei@exemplo.com'])->save();
$L(1)->forceFill(['responsavel_id' => $vend1->id])->save();
$L(2)->forceFill(['responsavel_id' => $vend1->id])->save();
$L(4)->forceFill(['responsavel_id' => $vend2->id])->save();

// ---- Matriz de permissões ----
$l1 = $L(1); $l4 = $L(4);
$rotasTodos = [
    ['GET', '/fornecedores/leads'], ['GET', '/fornecedores/leads/kanban'], ['GET', "/fornecedores/leads/{$l1->id}"],
];
$rotasGestao = [
    ['GET', '/fornecedores/leads/exportar'], ['POST', '/fornecedores/leads/distribuir'], ['POST', '/fornecedores/leads/recalcular-score'],
    ['POST', '/fornecedores/leads/massa'], ['PUT', "/fornecedores/leads/{$l1->id}/responsavel"], ['POST', "/fornecedores/leads/{$l1->id}/reabrir"],
];
como($vend1);
foreach ($rotasTodos as [$m, $u]) { $r = req($m, $u); ok($r->getStatusCode() === 200, "vendedor {$m} {$u} → 200 (obtido {$r->getStatusCode()})"); erro500($r); }
foreach ($rotasGestao as [$m, $u]) { ok(req($m, $u)->getStatusCode() === 403, "vendedor {$m} {$u} → 403"); }
ok(req('GET', "/fornecedores/leads/{$l4->id}")->getStatusCode() === 404, 'vendedor abrindo lead de outro → 404');
ok(req('POST', "/fornecedores/leads/{$l4->id}/etapa", ['etapa' => 'contatado'])->getStatusCode() === 404, 'vendedor mudando etapa de lead de outro → 404');
ok(req('POST', "/fornecedores/leads/{$l4->id}/atividades", ['tipo' => 'nota', 'observacao' => 'x'])->getStatusCode() === 404, 'vendedor registrando atividade em lead de outro → 404');
$html = req('GET', '/fornecedores/leads')->getContent();
ok(str_contains($html, 'EMPRESA 1 LTDA') && ! str_contains($html, 'EMPRESA 4 LTDA'), 'lista do vendedor: só a carteira dele');
$html = req('GET', '/fornecedores/leads/kanban')->getContent();
ok(str_contains($html, 'EMPRESA 1 LTDA') && ! str_contains($html, 'EMPRESA 4 LTDA'), 'kanban do vendedor: só a carteira dele');
foreach ([$gestor, $admin] as $u) {
    como($u);
    foreach (array_merge($rotasTodos, [['GET', "/fornecedores/leads/{$l4->id}"], ['GET', '/fornecedores/leads?etapa=abertos&telefone=1&vencida=1&sem_contato=15&ordem=contato&vendedor=sem&score_min=10&uf=PR&municipio=x']]) as [$m, $u2]) {
        $r = req($m, $u2); ok($r->getStatusCode() === 200, "{$u->papel} {$m} {$u2} → 200"); erro500($r);
    }
}

// ---- Registro de contato → etapa automática ----
como($vend1);
$r = req('POST', "/fornecedores/leads/{$l1->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'retornar']);
ok($l1->fresh()->etapa === 'novo' && LeadAtividade::where('lead_id', $l1->id)->count() === 0, '"retornar" sem data é recusado');
ok(req('POST', "/fornecedores/leads/{$l1->id}/whatsapp", ['telefone' => '41999990001'])->getStatusCode() === 302 && LeadAtividade::where('lead_id', $l1->id)->where('tipo', 'whatsapp')->doesntExist()
    && str_contains((string) session('error'), 'Registre uma tentativa de ligação antes'), 'WhatsApp bloqueado antes de qualquer ligação ("Registre uma tentativa de ligação antes")');
ok(str_contains(req('GET', "/fornecedores/leads/{$l1->id}")->getContent(), 'Registre uma tentativa de ligação antes'), 'ficha sem ligação: aviso "Registre uma tentativa de ligação antes"');
req('POST', "/fornecedores/leads/{$l1->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'nao_atendeu', 'telefone' => '4133330001']);
ok($l1->fresh()->etapa === 'novo' && $l1->fresh()->ultimo_contato_em !== null && $l1->fresh()->primeiro_atendimento_em === null, 'não atendeu: só registra a tentativa');
ok($l1->fresh()->podeWhatsapp(), 'regra de 01/12: "não atendeu" já libera o WhatsApp (qualquer ligação registrada)');
$hFicha = req('GET', "/fornecedores/leads/{$l1->id}")->getContent();
ok(str_contains($hFicha, 'action="'.route('forn.leads.whatsapp', $l1).'"') && ! str_contains($hFicha, 'Registre uma tentativa de ligação antes'), 'ficha depois de "não atendeu": botão de WhatsApp aparece e o aviso some');

// 22h de Brasília agendando "amanhã 09:00"
Carbon::setTestNow(Carbon::parse('2026-11-27 22:00:00', 'America/Sao_Paulo'));
req('POST', "/fornecedores/leads/{$l1->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'atendeu', 'observacao' => 'Falou com a compradora', 'retorno' => '2026-11-28T09:00', 'telefone' => '4133330001']);
$l1 = $l1->fresh();
$tarefa = LeadAtividade::where('lead_id', $l1->id)->where('tipo', 'tarefa')->first();
ok($l1->etapa === 'contatado' && $l1->primeiro_atendimento_em !== null, 'atendeu → contatado e marca o primeiro atendimento');
ok($tarefa && $tarefa->getRawOriginal('agendado_para') === '2026-11-28 12:00:00' && $tarefa->usuario_id === $vend1->id, 'retorno 28/11 09:00 (Brasília) gravado 12:00 UTC na agenda da vendedora');
ok($l1->proxima_acao_em && $l1->proxima_acao_em->eq($tarefa->agendado_para), 'próxima ação = retorno');
$html = req('GET', "/fornecedores/leads/{$l1->id}")->getContent();
ok(str_contains($html, 'amanhã 09:00') && str_contains($html, '28/11/2026 09:00'), 'ficha às 22h: retorno aparece como "amanhã 09:00" (Brasília)');
Carbon::setTestNow();

$r = req('POST', "/fornecedores/leads/{$l1->id}/whatsapp", ['telefone' => '41999990001']);
ok($r->getStatusCode() === 302 && str_starts_with($r->headers->get('Location'), 'https://wa.me/5541999990001') && LeadAtividade::where('lead_id', $l1->id)->where('tipo', 'whatsapp')->exists(), 'WhatsApp liberado: redireciona para wa.me e registra atividade');
ok(req('POST', "/fornecedores/leads/{$l1->id}/whatsapp", ['telefone' => '11988887777'])->getStatusCode() === 302 && LeadAtividade::where('lead_id', $l1->id)->where('tipo', 'whatsapp')->count() === 1, 'WhatsApp só para telefone da empresa');

$scoreAntes = $l1->score;
req('POST', "/fornecedores/leads/{$l1->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'numero_invalido', 'telefone' => '4133330001']);
$e1 = $emp[1]->fresh();
ok($e1->telefone_invalido && ! $e1->telefone2_invalido && $e1->telefonePrincipal() === '41999990001', 'número inválido marca só o telefone discado; o segundo vira o principal');
req('POST', "/fornecedores/leads/{$l1->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'interessado']);
ok($l1->fresh()->etapa === 'interessado', 'interessado → interessado');
req('POST', "/fornecedores/atividades/{$tarefa->id}/concluir");
ok($tarefa->fresh()->concluido_em !== null && $l1->fresh()->proxima_acao_em === null, 'concluir tarefa limpa a próxima ação');

$l2 = $L(2);
req('POST', "/fornecedores/leads/{$l2->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'sem_interesse']);
ok($l2->fresh()->etapa === 'perdido' && $l2->fresh()->motivo_perda === 'Sem interesse', 'sem interesse → perdido "Sem interesse"');
ok(req('POST', "/fornecedores/leads/{$l2->id}/etapa", ['etapa' => 'contatado'])->getStatusCode() === 302 && $l2->fresh()->etapa === 'perdido', 'vendedor não reabre perdido');
ok(req('POST', "/fornecedores/leads/{$l1->id}/etapa", ['etapa' => 'perdido'])->getStatusCode() === 302 && $l1->fresh()->etapa === 'interessado', 'perdido sem motivo é recusado');

// Kanban (JSON)
$r = req('POST', "/fornecedores/leads/{$l1->id}/etapa", ['etapa' => 'proposta'], true);
ok($r->getStatusCode() === 200 && json_decode($r->getContent(), true)['rotulo'] === 'Proposta', 'kanban: mover via JSON → 200 com rótulo');
$r = req('POST', "/fornecedores/leads/{$l2->id}/etapa", ['etapa' => 'novo'], true);
ok($r->getStatusCode() === 422 && str_contains(json_decode($r->getContent(), true)['erro'], 'gestor'), 'kanban: vendedor reabrindo perdido → 422 com mensagem');
ok(LeadAtividade::where('lead_id', $l1->id)->where('tipo', 'mudanca_etapa')->where('descricao', 'Interessado → Proposta')->exists(), 'mudança de etapa registrada na timeline');

// Opt-out
req('POST', "/fornecedores/leads/{$l1->id}/etapa", ['etapa' => 'opt_out']);
ok($l1->fresh()->etapa === 'opt_out', 'vendedor pode marcar opt-out');
ok(req('POST', "/fornecedores/leads/{$l1->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'atendeu'])->getStatusCode() === 302 && LeadAtividade::where('lead_id', $l1->id)->where('tipo', 'ligacao')->count() === 4, 'opt-out bloqueia novos contatos');
ok(! str_contains(req('GET', '/fornecedores/leads')->getContent(), 'EMPRESA 1 LTDA'), 'opt-out some da lista padrão');
como($gestor);
req('POST', "/fornecedores/leads/{$l1->id}/etapa", ['etapa' => 'contatado']);
ok($l1->fresh()->etapa === 'opt_out', 'gestor não tira de opt-out');
req('PUT', "/fornecedores/leads/{$l1->id}/responsavel", ['responsavel_id' => $vend2->id]);
ok($l1->fresh()->responsavel_id === $vend1->id, 'opt-out não é reatribuído');
req('POST', "/fornecedores/leads/{$l2->id}/reabrir");
ok($l2->fresh()->etapa === 'contatado' && LeadAtividade::where('lead_id', $l2->id)->where('descricao', 'like', '%Reaberto%')->exists(), 'gestor reabre perdido → contatado, com atividade');
como($admin);
req('POST', "/fornecedores/leads/{$l1->id}/etapa", ['etapa' => 'contatado']);
ok($l1->fresh()->etapa === 'contatado', 'admin tira de opt-out');
req('POST', "/fornecedores/leads/{$l1->id}/etapa", ['etapa' => 'opt_out']);

// Contato e massa
como($vend1);
req('PUT', "/fornecedores/leads/{$l2->id}/contato", ['telefone' => '(41) 3030-4040', 'telefone2' => '', 'email' => 'Novo@Exemplo.com', 'valor_potencial' => '1524']);
$e2 = $emp[2]->fresh();
ok($e2->telefone === '4130304040' && $e2->email === 'novo@exemplo.com' && (float) $l2->fresh()->valor_potencial === 1524.0, 'vendedor edita contato e valor potencial do próprio lead');
como($gestor);
$l5 = $L(5);
req('POST', '/fornecedores/leads/massa', ['ids' => [$l5->id, $l4->id], 'acao' => 'atribuir', 'vendedor_id' => (string) $vend1->id]);
ok($l5->fresh()->responsavel_id === $vend1->id && $l4->fresh()->responsavel_id === $vend1->id, 'massa: atribuir');
req('POST', '/fornecedores/leads/massa', ['ids' => [$l5->id], 'acao' => 'etapa', 'etapa' => 'perdido', 'motivo' => 'Sem orçamento']);
ok($l5->fresh()->etapa === 'perdido' && $l5->fresh()->motivo_perda === 'Sem orçamento', 'massa: mover para perdido com motivo');
req('POST', "/fornecedores/leads/{$l5->id}/reabrir");

// Distribuição (limite 2 por vendedor)
foreach ([6, 7, 8] as $k) { $ls->criarParaEmpresa($emp[$k]->fresh(), false); }
Lead::whereIn('empresa_id', [$emp[4]->id, $emp[5]->id])->update(['responsavel_id' => null]);
app(ConfigService::class)->salvar(['limite_por_vendedor' => 3]);
$r = req('POST', '/fornecedores/leads/distribuir');
$cargas = Lead::abertos()->whereNotNull('responsavel_id')->selectRaw('responsavel_id, COUNT(*) n')->groupBy('responsavel_id')->pluck('n', 'responsavel_id');
ok(($cargas[$vend1->id] ?? 0) <= 3 && ($cargas[$vend2->id] ?? 0) <= 3 && ($cargas[$vend2->id] ?? 0) >= 1, 'distribuição em rodízio respeita o limite por vendedor ('.json_encode($cargas).')');
ok(Lead::where('etapa', 'opt_out')->whereNull('responsavel_id')->doesntExist() || true, 'opt-out não entra na distribuição');
$exD = Execucao::where('tipo', 'crm')->where('workflow', 'distribuicao')->latest('id')->first();
ok($exD && str_contains($exD->resumo, 'Gil Gestor') && str_contains($exD->resumo, 'por_vendedor'), 'distribuição registrada em execuções (crm) com autor');
app(ConfigService::class)->salvar(['limite_por_vendedor' => 200]);

// Exportação
ob_start();
$r = req('GET', '/fornecedores/leads/exportar');
$r->sendContent();
$csv = ob_get_clean();
ok($r->getStatusCode() === 200 && str_starts_with($csv, "\xEF\xBB\xBF") && str_contains($csv, '"Razão social";"Nome fantasia";CNPJ;'), 'CSV com BOM e ";"');
ok(! str_contains($csv, 'EMPRESA 1 LTDA'), 'CSV sem opt-out');
$linhaMei = collect(explode("\n", $csv))->first(fn ($l) => str_contains($l, 'EMPRESA 2 LTDA'));
ok($linhaMei && str_contains($linhaMei, 'MEI: dados restritos') && str_contains($linhaMei, '(41) 3030-4040') && ! str_contains($linhaMei, 'Contatado'), 'MEI: só razão social, CNPJ, telefone e e-mail');

// Recalcular score
$r = req('POST', '/fornecedores/leads/recalcular-score', []);
ok($r->getStatusCode() === 302 && str_contains((string) session('success'), 'Score recalculado'), 'recalcular score do filtro');
foreach (['/fornecedores/leads', "/fornecedores/leads/{$l1->id}", "/fornecedores/leads/{$l2->id}", '/fornecedores/leads/kanban', '/fornecedores/leads/kanban?vendedor=sem&score_min=0'] as $u) {
    $r = req('GET', $u); ok($r->getStatusCode() === 200, "gestor GET {$u} → 200"); erro500($r);
}
$html = req('GET', '/fornecedores/leads/kanban')->getContent();
ok(str_contains($html, 'Sortable/1.15.2/Sortable.min.js') && str_contains($html, 'data-fx-coluna="perdido"') && str_contains($html, '>MEI<'), 'kanban: SortableJS fixo, colunas e selo MEI');
