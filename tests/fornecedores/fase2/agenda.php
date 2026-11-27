<?php
use App\Models\Fornecedores\{Lead, LeadAtividade};
use App\Services\Fornecedores\{Tempo, AtividadeService};
use Illuminate\Support\Carbon;

secao('Etapa 5 · Agenda');
LeadAtividade::whereNotNull('agendado_para')->update(['concluido_em' => now()]);

// Às 22h de Brasília de 27/11: atrasado (27/11 15h), hoje (27/11 23h), amanhã (28/11 09h), +10 dias (fora)
Carbon::setTestNow(Carbon::parse('2026-11-27 22:00:00', 'America/Sao_Paulo'));
$lv = Lead::where('responsavel_id', $vend1->id)->where('etapa', '<>', 'opt_out')->first();
$lo = Lead::where('responsavel_id', $vend2->id)->first() ?? tap(Lead::where('responsavel_id', '<>', $vend1->id)->first())->forceFill(['responsavel_id' => $vend2->id])->save();
$lo = Lead::where('responsavel_id', $vend2->id)->first();
$mk = fn ($lead, $u, $quando, $txt) => LeadAtividade::create(['lead_id' => $lead->id, 'usuario_id' => $u->id, 'tipo' => 'tarefa', 'descricao' => $txt, 'agendado_para' => Tempo::paraUtc($quando)]);
$t1 = $mk($lv, $vend1, '2026-11-27T15:00', 'Tarefa atrasada');
$t2 = $mk($lv, $vend1, '2026-11-27T23:00', 'Tarefa de hoje 23h');
$t3 = $mk($lv, $vend1, '2026-11-28T09:00', 'Tarefa de amanhã');
$t4 = $mk($lv, $vend1, '2026-12-08T09:00', 'Tarefa distante');
$t5 = $mk($lo, $vend2, '2026-11-27T23:30', 'Tarefa do Vitor');

como($vend1);
$r = req('GET', '/fornecedores/agenda'); $html = $r->getContent();
ok($r->getStatusCode() === 200, 'vendedor GET /agenda → 200'); erro500($r);
$pos = fn ($s) => strpos($html, $s);
ok($pos('Tarefa atrasada') && $pos('Tarefa atrasada') < $pos('>Hoje<') || ($pos('Tarefa atrasada') !== false && $pos('Tarefa atrasada') < $pos('Tarefa de hoje 23h')), 'atrasado aparece em "Atrasados"');
ok($pos('Tarefa de hoje 23h') !== false && $pos('Tarefa de hoje 23h') < $pos('Tarefa de amanhã'), 'às 22h, 23h de hoje ainda é "Hoje" (Brasília), amanhã 09h em "Próximos"');
ok(str_contains($html, 'hoje 23:00') && str_contains($html, 'amanhã 09:00'), 'horários exibidos em Brasília');
ok(! str_contains($html, 'Tarefa distante') && ! str_contains($html, 'Tarefa do Vitor'), 'fora: mais de 7 dias e tarefa de outro vendedor');
req('POST', "/fornecedores/atividades/{$t1->id}/concluir");
ok($t1->fresh()->concluido_em !== null && ! str_contains(req('GET', '/fornecedores/agenda')->getContent(), 'Tarefa atrasada'), 'concluir tira da agenda');
ok(req('POST', "/fornecedores/atividades/{$t5->id}/concluir")->getStatusCode() === 404, 'vendedor não conclui tarefa de lead de outro (404)');

como($gestor);
$html = req('GET', '/fornecedores/agenda')->getContent();
ok(str_contains($html, 'Tarefa do Vitor') && str_contains($html, 'Tarefa de hoje 23h'), 'gestor vê a agenda de todos');
$html = req('GET', "/fornecedores/agenda?vendedor={$vend2->id}")->getContent();
ok(str_contains($html, 'Tarefa do Vitor') && ! str_contains($html, 'Tarefa de hoje 23h'), 'gestor filtra por vendedor');
Carbon::setTestNow();
