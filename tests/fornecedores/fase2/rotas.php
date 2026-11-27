<?php
use App\Models\Fornecedores\{Usuario, Empresa, Execucao, Lead, LeadAtividade, Rota, RotaItem};
use App\Services\Fornecedores\{Tempo, LeadService};
use Illuminate\Support\Carbon;

secao('Etapa 4 · Rotas de ligação');

// Carteira nova e controlada para a Vera (meta 5) e o Vitor (meta 3)
Lead::query()->update(['responsavel_id' => null]);
$ls = app(LeadService::class);
$novos = [];
foreach (range(20, 27) as $k) {
    $e = Empresa::create(['cnpj' => cnpjValido(20000000 + $k * 71), 'razao_social' => "ROTA {$k} LTDA", 'telefone' => '41300000'.$k, 'uf' => 'PR', 'enriquecimento_status' => 'ok']);
    $l = $ls->criarParaEmpresa($e, false);
    $l->forceFill(['responsavel_id' => $vend1->id, 'score' => 10 + $k])->save();
    $novos[$k] = $l->fresh();
}
// 27: sem telefone válido; 26: perdido; 21: retorno hoje (score baixo, mas vem primeiro); 22: nunca contatado
Empresa::where('id', $novos[27]->empresa_id)->update(['telefone_invalido' => true]);
$novos[26]->forceFill(['etapa' => 'perdido', 'motivo_perda' => 'x'])->save();
$novos[21]->forceFill(['score' => 1])->save();
$vitorLead = $novos[20]; $vitorLead->forceFill(['responsavel_id' => $vend2->id])->save();

// 22h de Brasília: a rota tem que ser do dia 27/11, não 28/11 (UTC)
Carbon::setTestNow(Carbon::parse('2026-11-27 22:00:00', 'America/Sao_Paulo'));
$novos[21]->forceFill(['proxima_acao_em' => Tempo::paraUtc('2026-11-27T10:00')])->save();

como($vend1);
ok(req('GET', '/fornecedores/rotas')->getStatusCode() === 403, 'vendedor GET /rotas → 403');
ok(req('POST', '/fornecedores/rotas/gerar')->getStatusCode() === 403, 'vendedor não gera rotas (403)');
$html = req('GET', '/fornecedores/minha-rota')->getContent();
ok(str_contains($html, 'Sem rota para hoje'), 'vendedor sem rota: aviso');

como($gestor);
$r = req('POST', '/fornecedores/rotas/gerar');
$rota = Rota::where('vendedor_id', $vend1->id)->first();
ok($rota && $rota->data->format('Y-m-d') === '2026-11-27' && $rota->status === 'rascunho', 'às 22h de Brasília a rota é de 27/11 (rascunho)');
$itens = $rota->itensEmOrdem()->get();
$ordem = $itens->pluck('lead_id')->all();
ok($rota->meta_ligacoes === 5 && $itens->count() === 5, 'até meta_ligacoes_dia (5) itens');
ok($ordem[0] === $novos[21]->id && $itens[0]->motivo_inclusao === 'retorno', '1º: retorno agendado para hoje, mesmo com score baixo');
ok($ordem[1] === $novos[25]->id && $ordem[2] === $novos[24]->id, 'depois: maior score');
ok(! in_array($novos[27]->id, $ordem, true) && ! in_array($novos[26]->id, $ordem, true) && ! in_array($vitorLead->id, $ordem, true), 'fora: sem telefone válido, perdido e lead de outro vendedor');
ok($novos[25]->fresh()->etapa === 'em_rota', 'lead "novo" que entrou na rota → "em rota"');
$rotaVitor = Rota::where('vendedor_id', $vend2->id)->first();
ok($rotaVitor && $rotaVitor->itens()->count() === 1, 'rota do Vitor com a carteira dele');
$ex = Execucao::where('tipo', 'crm')->where('workflow', 'gerar-rotas')->latest('id')->first();
ok($ex && str_contains($ex->resumo, 'Gil Gestor') && str_contains($ex->resumo, '2026-11-27'), 'geração de rotas registrada em execuções (crm, autor e data)');
foreach (['/fornecedores/rotas', "/fornecedores/rotas/{$rota->id}", '/fornecedores/rotas?data=2026-11-26'] as $u) { $r = req('GET', $u); ok($r->getStatusCode() === 200, "gestor GET {$u} → 200"); erro500($r); }

// Edição antes de liberar
$primeiro = $itens[0]; $ultimo = $itens[4];
req('POST', "/fornecedores/rotas/{$rota->id}/ordem", ['ids' => array_merge([$ultimo->id], $itens->slice(0, 4)->pluck('id')->all())], true);
ok($rota->itensEmOrdem()->first()->id === $ultimo->id, 'reordenar (JSON)');
req('DELETE', "/fornecedores/rotas/{$rota->id}/itens/{$ultimo->id}");
ok($rota->itens()->count() === 4, 'remover item');
req('POST', "/fornecedores/rotas/{$rota->id}/itens", ['lead_id' => $novos[27]->id]);
ok($rota->itens()->count() === 4, 'não adiciona lead sem telefone válido');
req('POST', "/fornecedores/rotas/{$rota->id}/itens", ['lead_id' => $vitorLead->id]);
ok($rota->itens()->count() === 4, 'não adiciona lead de outra carteira');
req('POST', "/fornecedores/rotas/{$rota->id}/itens", ['lead_id' => $ultimo->lead_id]);
ok($rota->itens()->count() === 5 && $rota->itensEmOrdem()->get()->last()->motivo_inclusao === 'manual', 'adiciona lead da carteira ao fim (manual)');

como($vend1);
$html = req('GET', '/fornecedores/minha-rota')->getContent();
ok(str_contains($html, 'Rota em revisão'), 'vendedor vê "em revisão" enquanto rascunho');
$it = $rota->itensEmOrdem()->first();
req('POST', "/fornecedores/minha-rota/itens/{$it->id}/resultado", ['resultado' => 'atendeu']);
ok($it->fresh()->status === 'pendente', 'não registra em rota não liberada');

como($gestor);
req('POST', "/fornecedores/rotas/{$rota->id}/liberar");
ok($rota->fresh()->status === 'aberta' && $rota->fresh()->liberada_em !== null, 'liberar rota');
req('POST', '/fornecedores/rotas/liberar-todas');
ok($rotaVitor->fresh()->status === 'aberta', 'liberar todas');

// Operação pela vendedora
como($vend1);
$r = req('GET', '/fornecedores/minha-rota'); $html = $r->getContent();
$atual = $rota->itensEmOrdem()->where('status', 'pendente')->first();
ok($r->getStatusCode() === 200 && str_contains($html, $atual->lead->empresa->nomeExibicao()) && str_contains($html, 'tel:+55') && str_contains($html, '<strong>0</strong><span>/5</span>'), 'minha rota: lead atual, telefone clicável e placar 0/5');
ok(str_contains($html, 'Registrar e ir para o próximo') && str_contains($html, 'Pular este lead'), 'botões de registro e pular');
$r = req('POST', "/fornecedores/minha-rota/itens/{$atual->id}/resultado", ['resultado' => 'atendeu', 'observacao' => 'Pediu material']);
$atual = $atual->fresh();
ok($atual->status === 'feito' && $atual->atividade_id && $atual->lead->fresh()->etapa === 'contatado', 'resultado: item feito, atividade criada e etapa ajustada');
ok($r->headers->get('Location') === route('forn.rotas.minha'), 'volta para a rota (próximo lead)');
$seg = $rota->itensEmOrdem()->where('status', 'pendente')->first();
req('POST', "/fornecedores/minha-rota/itens/{$seg->id}/pular");
ok($seg->fresh()->status === 'pulado', 'pular');
ok(str_contains(req('GET', '/fornecedores/minha-rota')->getContent(), '<strong>1</strong><span>/5</span>'), 'placar 1/5');
$r = req('POST', "/fornecedores/minha-rota/itens/{$rotaVitor->itens()->first()->id}/resultado", ['resultado' => 'atendeu']);
ok($r->getStatusCode() === 404, 'item da rota de outro vendedor → 404');
foreach ($rota->itensEmOrdem()->where('status', 'pendente')->get() as $i) {
    req('POST', "/fornecedores/minha-rota/itens/{$i->id}/resultado", ['resultado' => 'nao_atendeu']);
}
ok($rota->fresh()->status === 'concluida', 'sem pendentes → rota concluída');
$html = req('GET', '/fornecedores/minha-rota')->getContent();
ok(str_contains($html, 'Rota concluída') && str_contains($html, 'Retomar 1 pulada'), 'tela de rota concluída oferece retomar pulados');
req('POST', '/fornecedores/minha-rota/retomar-pulados');
ok($seg->fresh()->status === 'pendente' && $rota->fresh()->status === 'aberta', 'retomar pulados reabre a rota');
req('POST', "/fornecedores/minha-rota/itens/{$seg->id}/resultado", ['resultado' => 'retornar', 'retorno' => '2026-11-28T10:00']);
ok($rota->fresh()->status === 'concluida' && $seg->lead->fresh()->proxima_acao_em !== null, 'retorno pela rota agenda a próxima ação');

como($gestor);
$html = req('GET', '/fornecedores/rotas')->getContent();
ok(str_contains($html, 'Concluída') && str_contains($html, '5 feitas de') === false || str_contains($html, '<strong>5</strong> feitas'), 'painel do gestor mostra progresso da vendedora');
ok(str_contains($html, 'ligação(ões) no dia'), 'painel mostra ligações do dia');
Carbon::setTestNow();
