<?php

/*
| Bateria dos contatos do lead (010): vários contatos por lead.
| NÃO rode direto: php tests/fornecedores/rodar.php --suite=contatos
| Grava a Minha rota renderizada (com os CSS locais) em sys_get_temp_dir()/forn_rota_390_<banco>.html
| para conferência visual em 390 px.
*/

require __DIR__.'/_bootstrap.php';

use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\LeadContato;
use App\Models\Fornecedores\LpInscricao;
use App\Models\Fornecedores\Proposta;
use App\Models\Fornecedores\Rota;
use App\Models\Fornecedores\RotaItem;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\LeadContatoService;
use App\Services\Fornecedores\PropostaService;
use App\Services\Fornecedores\RotaService;
use App\Services\Fornecedores\Tempo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

forn_teste_schema(8);

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
function req($method, $uri, $data = [], $ip = '127.0.0.1')
{
    global $http;
    $r = Illuminate\Http\Request::create($uri, $method, $data, [], [], ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => 'BateriaContatos/1.0']);
    $resp = $http->handle($r);
    $http->terminate($r, $resp);

    return $resp;
}
function como(?Usuario $u) { Auth::guard('fornecedores')->logout(); if ($u) Auth::guard('fornecedores')->login($u); }
function erro500($r) { if ($r->getStatusCode() >= 500) echo '      '.substr(preg_replace('/\s+/', ' ', strip_tags($r->getContent())), 0, 900).PHP_EOL; }
function cnpjValido(int $base): string
{
    $n = str_pad((string) $base, 8, '0', STR_PAD_LEFT).'0001';
    foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pesos) {
        $s = 0; foreach ($pesos as $i => $p) { $s += (int) $n[$i] * $p; } $r = $s % 11; $n .= $r < 2 ? '0' : (string) (11 - $r);
    }

    return $n;
}
$ipSeq = 0;
function ip(): string { global $ipSeq; $ipSeq++; return '10.2.'.intdiv($ipSeq, 250).'.'.($ipSeq % 250 + 1); }
function inscrever(array $campos)
{
    $base = ['form_id' => 'lp-sejafornecedor', 'nome' => 'Fulano de Tal', 'whatsapp' => '(41) 99876-5432', 'email' => 'fulano@empresa.com.br',
        'empresa' => 'Empresa Teste', 'cidade' => 'Curitiba', 'cnpj' => '', 'plano' => 'individual', 'segmento' => '', 'site' => ''];
    foreach ([...LpInscricao::UTMS, 'fbclid'] as $k) { $base[$k] = ''; }
    como(null);

    return req('POST', '/sejafornecedor', $campos + $base, ip());
}
function contatos(Lead $l) { return LeadContato::where('lead_id', $l->id)->orderByDesc('principal')->orderBy('id')->get(); }
function principais(Lead $l): int { return LeadContato::where('lead_id', $l->id)->where('principal', true)->count(); }
function svc(): LeadContatoService { return app(LeadContatoService::class); }
function lead(int $id): Lead { return Lead::with('empresa')->find($id); }
function migrar(): void
{
    global $FORN_MODO, $root;
    if ($FORN_MODO === 'isolado') {
        DB::unprepared(file_get_contents($root.'/database/fornecedores/010_contatos.sql'));
    } else {
        forn_sqlite_migrar_contatos();
    }
}
function csv(string $uri): array
{
    ob_start(); $r = req('GET', $uri); $r->sendContent(); $txt = ob_get_clean();
    $linhas = array_values(array_filter(explode("\n", str_replace("\r", '', ltrim($txt, "\xEF\xBB\xBF")))));
    $rows = array_map(fn ($l) => str_getcsv($l, ';'), $linhas);
    $head = array_shift($rows);

    return [$head, array_map(fn ($r) => array_combine($head, array_pad($r, count($head), '')), $rows)];
}

$admin = Usuario::create(['nome' => 'Ana Admin', 'email' => 'ana@t.local', 'password' => 'senha-forte-1', 'papel' => 'admin', 'ativo' => true]);
$gestor = Usuario::create(['nome' => 'Gil Gestor', 'email' => 'gil@t.local', 'password' => 'senha-forte-1', 'papel' => 'gestor', 'ativo' => true]);
$fred = Usuario::create(['nome' => 'Frederico Vendedor', 'email' => 'frederico@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true, 'meta_ligacoes_dia' => 10, 'telefone' => '41999990000']);
$vera = Usuario::create(['nome' => 'Vera Vendedora', 'email' => 'vera@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true, 'meta_ligacoes_dia' => 10]);
config(['lp_sejafornecedor.responsavel_email' => 'frederico@t.local']);

// ======================================================================== C1 SQL e migração
secao('C1 · 010, diagnóstico e migração da pré-inscrição');
ok(Instalacao::contatos(), 'Instalacao::contatos() depois do 010');
$eLp = Empresa::create(['cnpj' => cnpjValido(51000001), 'razao_social' => 'Madeireira Dailton Ltda', 'telefone' => '4433334444', 'is_mei' => false, 'municipio' => 'Maringá', 'uf' => 'PR']);
$lLp = Lead::create(['empresa_id' => $eLp->id, 'origem' => 'lp', 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now(), 'lp_inscrito_em' => now(),
    'contato_nome' => 'Dailton Souza', 'contato_whatsapp' => '44999998888', 'contato_email' => 'Dailton@Madeireira.com.br']);
$lInv = Lead::create(['origem' => 'lp', 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now(),
    'contato_nome' => 'Rosa Inválida', 'contato_whatsapp' => '41911112222', 'contato_whatsapp_invalido' => true, 'empresa_nome_informada' => 'Rosa Doces']);
$lSoEmail = Lead::create(['origem' => 'lp', 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now(), 'contato_email' => 'so@email.com.br', 'empresa_nome_informada' => 'Só E-mail ME']);
$eSem = Empresa::create(['cnpj' => cnpjValido(51000002), 'razao_social' => 'Sem Contato Ltda', 'telefone' => '4130303030', 'is_mei' => false]);
$lSem = Lead::create(['empresa_id' => $eSem->id, 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now()]);
$lJa = Lead::create(['origem' => 'lp', 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now(), 'contato_nome' => 'Já Tem', 'contato_whatsapp' => '41933334444']);
LeadContato::create(['lead_id' => $lJa->id, 'nome' => 'Contato Manual', 'telefone' => '41955556666', 'principal' => true]);
migrar();
$c = contatos($lLp)->first();
ok(contatos($lLp)->count() === 1 && $c->principal && $c->nome === 'Dailton Souza' && $c->telefone === '44999998888' && $c->tem_whatsapp && $c->email === 'dailton@madeireira.com.br'
    && $c->observacao === 'Informado na pré-inscrição da LP' && ! $c->telefone_invalido, 'lead da LP: contato da pré-inscrição vira o principal, com WhatsApp e e-mail (minúsculo)');
ok(contatos($lInv)->first()?->telefone_invalido === true, 'WhatsApp marcado inválido continua inválido no contato');
ok(contatos($lSoEmail)->first()?->nome === 'Contato da pré-inscrição' && contatos($lSoEmail)->first()->telefone === null && ! contatos($lSoEmail)->first()->tem_whatsapp, 'só e-mail, sem nome: "Contato da pré-inscrição", sem telefone');
ok(contatos($lSem)->isEmpty(), 'telefone da empresa (Receita) NÃO vira contato');
ok(contatos($lJa)->count() === 1 && contatos($lJa)->first()->nome === 'Contato Manual', 'lead que já tem contato: a migração não mexe');
$antes = LeadContato::count();
migrar();
ok(LeadContato::count() === $antes, 'migração idempotente (rodar de novo não duplica)');
if ($FORN_MODO === 'isolado') {
    try {
        DB::unprepared(file_get_contents($root.'/database/fornecedores/010_contatos.sql'));
        ok(LeadContato::count() === $antes, '010 inteiro rodado de novo sem erro');
    } catch (Throwable $e) {
        ok(false, '010 idempotente: '.$e->getMessage());
    }
    Instalacao::limpar();
}
$d = Instalacao::diagnosticoContatos();
ok($d['ok'] === true && $d['tabelas_faltando'] === [] && $d['colunas_faltando'] === [] && $d['leads_com_contato_da_pre_inscricao_sem_migrar'] === 0, 'diagnosticoContatos(): ok, nada sem migrar');
ok($lLp->fresh()->contato_nome === 'Dailton Souza' && $lLp->fresh()->contato_whatsapp === '44999998888', 'contato_* da pré-inscrição ficam como estavam (congelados)');

// ======================================================================== C2 CRUD e permissões
secao('C2 · CRUD com os 3 papéis e um único principal');
$eA = Empresa::create(['cnpj' => cnpjValido(52000001), 'razao_social' => 'Construtora Alfa Ltda', 'telefone' => '4433331111', 'telefone2' => '4433332222', 'is_mei' => false, 'municipio' => 'Maringá', 'uf' => 'PR', 'email' => 'contato@alfa.com.br']);
$lA = Lead::create(['empresa_id' => $eA->id, 'etapa' => 'contatado', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now()]);
como($fred);
$r = req('POST', "/fornecedores/leads/{$lA->id}/contatos", ['nome' => '  Dailton  ', 'cargo' => 'Diretor', 'telefone' => '(44) 99999-9999', 'tem_whatsapp' => '1', 'email' => 'Dailton@Alfa.com.br']); erro500($r);
$dailton = LeadContato::where('lead_id', $lA->id)->where('nome', 'Dailton')->first();
ok($r->getStatusCode() === 302 && $dailton && $dailton->telefone === '44999999999' && $dailton->tem_whatsapp && $dailton->principal && $dailton->criado_por === $fred->id && $dailton->email === 'dailton@alfa.com.br',
    'vendedor dono adiciona: telefone só com dígitos, e-mail minúsculo, 1º contato vira principal, criado_por');
$r = req('POST', "/fornecedores/leads/{$lA->id}/contatos", ['nome' => 'Hellen', 'cargo' => 'RH', 'telefone' => '44 3333-3333', 'tem_whatsapp' => '0']);
$hellen = LeadContato::where('lead_id', $lA->id)->where('nome', 'Hellen')->first();
ok($hellen && ! $hellen->principal && ! $hellen->tem_whatsapp && $hellen->telefone === '4433333333' && principais($lA) === 1, '2º contato não vira principal');
foreach ([
    [['nome' => '', 'telefone' => '44988887777'], 'nome', 'sem nome'],
    [['nome' => 'Sem Nada'], 'telefone ou o e-mail', 'sem telefone e sem e-mail'],
    [['nome' => 'Tel Ruim', 'telefone' => '123'], 'Telefone inválido', 'telefone inválido'],
    [['nome' => 'Mail Ruim', 'email' => 'nao-e-email'], 'E-mail do contato inválido', 'e-mail inválido'],
    [['nome' => 'Repetido', 'telefone' => '(44) 99999-9999'], 'já está no contato Dailton · Diretor', 'telefone repetido no lead'],
] as [$dados, $trecho, $rot]) {
    $n = LeadContato::where('lead_id', $lA->id)->count();
    $r = req('POST', "/fornecedores/leads/{$lA->id}/contatos", $dados);
    $erro = (string) session('error').' '.implode(' ', session('errors')?->all() ?? []);
    ok($r->getStatusCode() === 302 && LeadContato::where('lead_id', $lA->id)->count() === $n && str_contains($erro, $trecho), "recusado: {$rot}");
}
ok(session('contato_form') === 'novo', 'erro reabre o formulário de novo contato');
como($vera);
ok(req('POST', "/fornecedores/leads/{$lA->id}/contatos", ['nome' => 'Intrusa', 'telefone' => '41977776666'])->getStatusCode() === 404
    && req('PUT', "/fornecedores/leads/{$lA->id}/contatos/{$hellen->id}", ['nome' => 'X', 'telefone' => '4433333333'])->getStatusCode() === 404
    && req('POST', "/fornecedores/leads/{$lA->id}/contatos/{$hellen->id}/principal")->getStatusCode() === 404
    && req('DELETE', "/fornecedores/leads/{$lA->id}/contatos/{$hellen->id}")->getStatusCode() === 404
    && LeadContato::where('lead_id', $lA->id)->count() === 2 && $hellen->fresh()->nome === 'Hellen', 'outra vendedora: 404 em criar, editar, tornar principal e remover');
como($gestor);
$r = req('PUT', "/fornecedores/leads/{$lA->id}/contatos/{$hellen->id}", ['nome' => 'Hellen', 'cargo' => 'RH', 'telefone' => '(44) 3333-3333', 'observacao' => 'Melhor à tarde', 'tem_whatsapp' => '0']);
ok($r->getStatusCode() === 302 && $hellen->fresh()->observacao === 'Melhor à tarde', 'gestor edita contato de qualquer lead');
ok(req('PUT', "/fornecedores/leads/{$lLp->id}/contatos/{$hellen->id}", ['nome' => 'X', 'telefone' => '4433333333'])->getStatusCode() === 404, 'contato de outro lead pela URL: 404');
como($admin);
$r = req('POST', "/fornecedores/leads/{$lA->id}/contatos/{$hellen->id}/principal");
ok($r->getStatusCode() === 302 && $hellen->fresh()->principal && ! $dailton->fresh()->principal && principais($lA) === 1, 'admin: "Tornar principal" troca o principal (só 1)');
$r = req('POST', "/fornecedores/leads/{$lA->id}/contatos", ['nome' => 'Novo Principal', 'telefone' => '44981234567', 'principal' => '1']);
$np = LeadContato::where('lead_id', $lA->id)->where('nome', 'Novo Principal')->first();
ok($np->principal && principais($lA) === 1 && ! $hellen->fresh()->principal, 'novo contato marcado como principal tira o anterior');
$dupla = false;
try {
    DB::transaction(fn () => LeadContato::whereKey($dailton->id)->update(['principal' => true]));
} catch (Throwable) {
    $dupla = true;
}
ok($dupla && principais($lA) === 1, 'o banco recusa um 2º principal no mesmo lead (UNIQUE)');
$r = req('DELETE', "/fornecedores/leads/{$lA->id}/contatos/{$np->id}");
ok($r->getStatusCode() === 302 && ! LeadContato::find($np->id) && $dailton->fresh()->principal && principais($lA) === 1, 'remover o principal: o mais antigo (Dailton) assume');
como($fred);
$r = req('PUT', "/fornecedores/leads/{$lA->id}/contatos/{$dailton->id}", ['nome' => 'Dailton', 'cargo' => 'Diretor', 'telefone' => '(44) 99999-9999', 'tem_whatsapp' => '1', 'email' => 'dailton@alfa.com.br']);
ok($dailton->fresh()->principal, 'editar o principal mantém o principal');

$h = req('GET', "/fornecedores/leads/{$lA->id}")->getContent(); erro500(req('GET', "/fornecedores/leads/{$lA->id}"));
ok(str_contains($h, '<h2>Contatos</h2>') && str_contains($h, 'fx-pessoa__nome">Dailton<') && str_contains($h, '· Diretor') && str_contains($h, '(44) 99999-9999')
    && str_contains($h, 'fx-selo-principal">principal<'), 'ficha: linha "Dailton · Diretor · (44) 99999-9999" com selo principal');
ok(str_contains($h, 'data-fx-copiar="Dailton - Diretor - (44) 99999-9999"') && str_contains($h, 'data-fx-copiar="Hellen - RH - (44) 3333-3333"')
    && str_contains($h, "data-fx-copiar=\"Dailton - Diretor - (44) 99999-9999\nHellen - RH - (44) 3333-3333\""), 'Copiar (uma pessoa) e Copiar todos (uma por linha)');
ok(str_contains($h, 'href="tel:+5544999999999"') && str_contains($h, 'href="mailto:dailton@alfa.com.br"') && str_contains($h, 'Adicionar contato') && str_contains($h, 'list="fx-cargos"')
    && str_contains($h, '<option value="Licitações">'), 'Ligar (tel:), e-mail (mailto:), + Adicionar contato com sugestões de cargo');
ok(str_contains($h, 'Telefones da empresa (Receita)') && str_contains($h, '(44) 3333-1111') && str_contains($h, '(44) 3333-2222'), 'bloco separado "Telefones da empresa (Receita)"');
ok(! str_contains($h, 'name="contato_id" value="'.$dailton->id.'"'), 'antes de uma ligação: sem botão de WhatsApp do contato');
ok(str_contains($h, 'data-fx-confirmar="Remover o contato Dailton · Diretor?"') && str_contains($h, route('forn.leads.contatos.principal', [$lA, $hellen])), 'Remover com confirmação; Tornar principal');

// ======================================================================== C3 ordem dos telefones
secao('C3 · telefonesDeContato(): principal → outros contatos → empresa (e a mesma regra em SQL)');
LeadContato::create(['lead_id' => $lA->id, 'nome' => 'Mesmo da Empresa', 'cargo' => 'Comercial', 'telefone' => '4433332222']);
LeadContato::create(['lead_id' => $lA->id, 'nome' => 'Quebrado', 'telefone' => '4430001111', 'telefone_invalido' => true]);
LeadContato::create(['lead_id' => $lA->id, 'nome' => 'Só E-mail', 'email' => 'so@alfa.com.br']);
ok(lead($lA->id)->telefonesDeContato() === ['44999999999', '4433333333', '4433332222', '4433331111'], 'ordem: Dailton (principal), Hellen, contato com o número da empresa (sem repetir), empresa; inválido e sem telefone ficam fora');
ok(lead($lA->id)->origemTelefone('4433333333') === 'Hellen · RH' && lead($lA->id)->origemTelefone('4433331111') === 'Empresa', 'origem do número = nome · cargo do contato ou "Empresa"');
$eSoContato = Empresa::create(['cnpj' => cnpjValido(52000002), 'razao_social' => 'Sem Telefone Ltda', 'is_mei' => false]);
$lSoContato = Lead::create(['empresa_id' => $eSoContato->id, 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now()]);
LeadContato::create(['lead_id' => $lSoContato->id, 'nome' => 'Único', 'telefone' => '41988887777', 'principal' => true]);
$lSoInvalido = Lead::create(['empresa_id' => Empresa::create(['cnpj' => cnpjValido(52000003), 'razao_social' => 'Só Inválido', 'is_mei' => false])->id, 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now()]);
LeadContato::create(['lead_id' => $lSoInvalido->id, 'nome' => 'Inválido', 'telefone' => '41988880000', 'telefone_invalido' => true, 'principal' => true]);
$eleg = app(RotaService::class)->elegiveis($fred->id)->pluck('forn_leads.id')->all();
ok(in_array($lSoContato->id, $eleg) && ! in_array($lSoInvalido->id, $eleg) && ! in_array($lSoEmail->id, $eleg), 'rota: lead só com contato válido é elegível; só com número inválido ou só e-mail, não');
como($fred);
$hl = req('GET', '/fornecedores/leads?telefone=1&etapa=abertos')->getContent();
$hl0 = req('GET', '/fornecedores/leads?telefone=0&etapa=abertos')->getContent();
ok(str_contains($hl, 'Sem Telefone Ltda') && ! str_contains($hl, 'Só Inválido') && str_contains($hl0, 'Só Inválido'), 'filtro "Tem telefone" da lista usa a mesma regra');
ok(app(\App\Services\Fornecedores\ScoreService::class)->recalcular(lead($lSoContato->id)) !== null && str_contains((string) $lSoContato->fresh()->motivo_score, 'Tem telefone'), 'score conta o telefone do contato');

// ======================================================================== C4 ligação com contato
secao('C4 · registro de ligação com o contato e "número inválido" por contato');
$h = req('GET', "/fornecedores/leads/{$lA->id}")->getContent();
ok(str_contains($h, 'Com quem falou?') && str_contains($h, '<option value="c:'.$dailton->id.'" selected>Dailton · Diretor · (44) 99999-9999</option>')
    && str_contains($h, '<option value="c:'.$hellen->id.'" >Hellen · RH · (44) 3333-3333</option>') && str_contains($h, 'value="e:4433331111"'),
    '"Com quem falou?": contatos (principal já selecionado) e telefone da empresa');
$r = req('POST', "/fornecedores/leads/{$lA->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'nao_atendeu', 'telefone' => 'c:'.$hellen->id]); erro500($r);
$at = LeadAtividade::where('lead_id', $lA->id)->where('tipo', 'ligacao')->latest('id')->first();
ok($at && $at->contato_id === $hellen->id && $at->telefone === '4433333333' && $at->contato_rotulo === 'Hellen (RH)', 'atividade grava contato_id, telefone e "Hellen (RH)"');
$h = req('GET', "/fornecedores/leads/{$lA->id}")->getContent();
ok(str_contains($h, 'Ligação para Hellen (RH): não atendeu'), 'timeline: "Ligação para Hellen (RH): não atendeu"');
req('POST', "/fornecedores/leads/{$lA->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'atendeu', 'telefone' => 'e:4433331111']);
ok(LeadAtividade::where('lead_id', $lA->id)->latest('id')->first()->contato_rotulo === 'telefone da empresa', 'ligação para o telefone da empresa: "telefone da empresa"');
$hellen->forceFill(['nome' => 'Hellen Renomeada'])->save();
ok(str_contains(req('GET', "/fornecedores/leads/{$lA->id}")->getContent(), 'Ligação para Hellen (RH)'), 'timeline continua certa depois de editar o contato (rótulo gravado)');
$hellen->forceFill(['nome' => 'Hellen'])->save();
$etapa = $lA->fresh()->etapa;
req('POST', "/fornecedores/leads/{$lA->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'numero_invalido', 'telefone' => 'c:'.$hellen->id]);
ok($hellen->fresh()->telefone_invalido && ! $dailton->fresh()->telefone_invalido && ! $eA->fresh()->telefone_invalido && $lA->fresh()->etapa === $etapa, '"Número inválido" marca só o telefone daquele contato (o lead segue igual)');
ok(! in_array('4433333333', lead($lA->id)->telefonesDeContato(), true) && in_array('44999999999', lead($lA->id)->telefonesDeContato(), true), 'número inválido sai da lista de telefones');
$mesmo = LeadContato::where('lead_id', $lA->id)->where('nome', 'Mesmo da Empresa')->first();
req('POST', "/fornecedores/leads/{$lA->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'numero_invalido', 'telefone' => 'e:4433332222']);
ok($eA->fresh()->telefone2_invalido && $mesmo->fresh()->telefone_invalido && ! $eA->fresh()->telefone_invalido, 'mesmo número na empresa e num contato: marca os dois (é a mesma linha)');
ok(str_contains(req('GET', "/fornecedores/leads/{$lA->id}")->getContent(), '<s class="fx-muted" title="Marcado como inválido">(44) 3333-3333</s>'), 'ficha mostra o número inválido riscado');
$r = req('PUT', "/fornecedores/leads/{$lA->id}/contatos/{$hellen->id}", ['nome' => 'Hellen', 'cargo' => 'RH', 'telefone' => '(44) 3333-0000']);
ok(! $hellen->fresh()->telefone_invalido && $hellen->fresh()->telefone === '4433330000', 'trocar o número desfaz a marca de inválido');

// ======================================================================== C5 WhatsApp por contato
secao('C5 · WhatsApp por contato (regra de liberação)');
$eB = Empresa::create(['cnpj' => cnpjValido(53000001), 'razao_social' => 'Beta Comércio Ltda', 'is_mei' => false]);
$lB = Lead::create(['empresa_id' => $eB->id, 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now()]);
$beto = svc()->salvar(lead($lB->id), ['nome' => 'Beto', 'cargo' => 'Sócio', 'telefone' => '41987654321', 'tem_whatsapp' => true], $fred->id);
como($fred);
$r = req('POST', "/fornecedores/leads/{$lB->id}/whatsapp", ['contato_id' => $beto->id]);
ok($r->getStatusCode() === 302 && str_contains((string) session('error'), 'Registre uma tentativa de ligação') && ! LeadAtividade::where('lead_id', $lB->id)->where('tipo', 'whatsapp')->exists(), 'sem ligação registrada: WhatsApp bloqueado');
req('POST', "/fornecedores/leads/{$lB->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'caixa_postal', 'telefone' => 'c:'.$beto->id]);
$h = req('GET', "/fornecedores/leads/{$lB->id}")->getContent();
ok(str_contains($h, 'name="contato_id" value="'.$beto->id.'"'), 'depois da ligação: botão de WhatsApp na linha do contato');
$r = req('POST', "/fornecedores/leads/{$lB->id}/whatsapp", ['contato_id' => $beto->id]);
$w = LeadAtividade::where('lead_id', $lB->id)->where('tipo', 'whatsapp')->latest('id')->first();
ok($r->getStatusCode() === 302 && $r->headers->get('Location') === 'https://wa.me/5541987654321' && $w && $w->contato_id === $beto->id
    && $w->descricao === 'Conversa aberta no WhatsApp com Beto (Sócio) ((41) 98765-4321)' && $lB->fresh()->ultimo_contato_em !== null, 'abre wa.me do contato, registra "WhatsApp com Beto (Sócio)" e conta como contato');
$r = req('POST', "/fornecedores/leads/{$lB->id}/whatsapp", ['contato_id' => $dailton->id]);
ok($r->getStatusCode() === 302 && str_contains((string) session('error'), 'não encontrado neste lead'), 'contato de outro lead: recusado');
$beto->forceFill(['telefone_invalido' => true])->save();
$r = req('POST', "/fornecedores/leads/{$lB->id}/whatsapp", ['contato_id' => $beto->id]);
ok(str_contains((string) session('error'), 'Telefone inválido para WhatsApp'), 'contato com número inválido: recusado');
$beto->forceFill(['telefone_invalido' => false])->save();
$lB->forceFill(['etapa' => 'opt_out'])->save();
$r = req('POST', "/fornecedores/leads/{$lB->id}/whatsapp", ['contato_id' => $beto->id]);
ok(str_contains((string) session('error'), 'opt-out'), 'opt-out: bloqueado');
como($fred);
$r = req('POST', "/fornecedores/leads/{$lLp->id}/whatsapp", ['contato_id' => contatos($lLp)->first()->id]);
ok($r->getStatusCode() === 302 && $r->headers->get('Location') === 'https://wa.me/5544999998888', 'lead da LP: liberado sem ligação (consentimento da pré-inscrição)');

// ======================================================================== C6 LP gera contatos
secao('C6 · pré-inscrição da LP gera contatos (e deduplica por contato)');
$cnpjLp = cnpjValido(54000001);
$r = inscrever(['nome' => 'Marta Licitações', 'whatsapp' => '(44) 98765-1111', 'email' => 'marta@gama.com.br', 'empresa' => 'Gama Ltda', 'cnpj' => $cnpjLp]); erro500($r);
$lG = Lead::find(LpInscricao::latest('id')->first()->lead_id);
$cs = contatos($lG);
ok($lG && $cs->count() === 1 && $cs[0]->principal && $cs[0]->nome === 'Marta Licitações' && $cs[0]->telefone === '44987651111' && $cs[0]->tem_whatsapp && $cs[0]->email === 'marta@gama.com.br',
    'lead novo da LP: a pessoa vira o contato principal, com WhatsApp');
ok($lG->contato_nome === 'Marta Licitações' && $lG->contato_whatsapp === '44987651111', 'contato_* gravados como registro da pré-inscrição');
inscrever(['nome' => 'Otávio Financeiro', 'whatsapp' => '(44) 98765-2222', 'email' => 'otavio@gama.com.br', 'empresa' => 'Gama Ltda', 'cnpj' => $cnpjLp]);
$cs = contatos($lG);
ok(Lead::where('empresa_id', $lG->empresa_id)->count() === 1 && $cs->count() === 2 && $cs[0]->nome === 'Marta Licitações' && ! $cs[1]->principal && $cs[1]->nome === 'Otávio Financeiro',
    '2ª pessoa da mesma empresa: novo contato, não principal');
inscrever(['nome' => 'Marta de Novo', 'whatsapp' => '(44) 98765-1111', 'email' => 'marta@gama.com.br', 'empresa' => 'Gama Ltda', 'cnpj' => $cnpjLp]);
ok(contatos($lG)->count() === 2, 'mesma pessoa de novo: não duplica o contato');
$lManual = Lead::create(['empresa_id' => Empresa::create(['cnpj' => cnpjValido(54000002), 'razao_social' => 'Delta Ltda', 'is_mei' => false])->id, 'etapa' => 'contatado', 'responsavel_id' => $vera->id, 'etapa_alterada_em' => now()]);
LeadContato::create(['lead_id' => $lManual->id, 'nome' => 'Pedro', 'telefone' => '41976543210', 'principal' => true]);
$nLeads = Lead::count();
inscrever(['nome' => 'Pedro Delta', 'whatsapp' => '(41) 97654-3210', 'email' => 'pedro@delta.com.br', 'empresa' => 'Delta', 'cnpj' => '']);
ok(Lead::count() === $nLeads && LpInscricao::latest('id')->first()->lead_id === $lManual->id && $lManual->fresh()->temEtiqueta('LP'), 'dedup da LP também pelos contatos do lead (WhatsApp de um contato cadastrado à mão)');
ok(contatos($lManual)->count() === 1 && contatos($lManual)->first()->tem_whatsapp && contatos($lManual)->first()->email === 'pedro@delta.com.br', 'contato existente só é completado (WhatsApp e e-mail)');

// ======================================================================== C7 Minha rota
secao('C7 · Minha rota (celular, 390 px)');
$lR = Lead::create(['empresa_id' => Empresa::create(['cnpj' => cnpjValido(55000001), 'razao_social' => 'Rota Materiais de Construção e Ferragens do Norte do Paraná Ltda', 'telefone' => '4430302020', 'is_mei' => false, 'municipio' => 'Londrina', 'uf' => 'PR'])->id,
    'etapa' => 'em_rota', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now()]);
$rc1 = svc()->salvar(lead($lR->id), ['nome' => 'Maria Aparecida dos Santos Oliveira', 'cargo' => 'Licitações', 'telefone' => '43999991111', 'tem_whatsapp' => true], $fred->id);
$rc2 = svc()->salvar(lead($lR->id), ['nome' => 'João', 'cargo' => 'Financeiro', 'telefone' => '4333332222'], $fred->id);
LeadAtividade::create(['lead_id' => $lR->id, 'usuario_id' => $fred->id, 'tipo' => 'ligacao', 'resultado' => 'nao_atendeu', 'concluido_em' => now()]);
$rota = Rota::create(['vendedor_id' => $fred->id, 'data' => Tempo::hoje(), 'status' => 'aberta', 'meta_ligacoes' => 10, 'liberada_em' => now()]);
$item = RotaItem::create(['rota_id' => $rota->id, 'lead_id' => $lR->id, 'ordem' => 1, 'status' => 'pendente', 'motivo_inclusao' => 'score']);
como($fred);
$r = req('GET', '/fornecedores/minha-rota'); erro500($r);
$h = $r->getContent();
ok($r->getStatusCode() === 200 && str_contains($h, 'data-rota-contatos') && str_contains($h, 'fx-rota-pessoa__id">Maria Aparecida dos Santos Oliveira <small>· Licitações</small>')
    && str_contains($h, 'fx-rota-pessoa__id">João <small>· Financeiro</small>'), 'cada contato com nome e cargo em destaque');
ok(str_contains($h, 'href="tel:+5543999991111"') && str_contains($h, 'name="contato_id" value="'.$rc1->id.'"') && ! str_contains($h, 'name="contato_id" value="'.$rc2->id.'"')
    && str_contains($h, 'href="tel:+554430302020"') && str_contains($h, 'Telefone da empresa'), 'Ligar e WhatsApp (só para quem tem WhatsApp); telefone da empresa no fim');
ok(str_contains($h, 'Com quem falou?') && str_contains($h, 'value="c:'.$rc1->id.'" selected'), 'registro de ligação da rota com "Com quem falou?" (principal selecionado)');
$css = file_get_contents($root.'/public/css/fornecedores/painel.css');
ok(str_contains($css, '.fx-rota-pessoa__botoes .btn { min-height: 48px;') && str_contains($css, '.fx-rota-pessoa__botoes { display: grid; grid-template-columns: 1fr 1fr;')
    && str_contains($css, 'word-break: break-word'), 'CSS: botões com 48 px de altura, em grade de 2 colunas, nome longo quebra a linha');
// HTML para conferir em 390 px: os assets do servidor viram arquivos locais.
$html = preg_replace_callback('#(href|src)="'.preg_quote(rtrim(asset(''), '/'), '#').'/([^"?]+)(\?[^"]*)?"#', fn ($m) => $m[1].'="file:///'.str_replace('\\', '/', $root).'/public/'.$m[2].'"', $h);
$arq = sys_get_temp_dir().DIRECTORY_SEPARATOR.'forn_rota_390_'.$FORN_MODO.'.html';
file_put_contents($arq, $html);
ok(is_file($arq) && str_contains($html, 'public/css/fornecedores/painel.css'), 'Minha rota renderizada para conferência visual: '.$arq);
$r = req('POST', "/fornecedores/minha-rota/itens/{$item->id}/resultado", ['resultado' => 'atendeu', 'telefone' => 'c:'.$rc2->id]); erro500($r);
$at = LeadAtividade::where('lead_id', $lR->id)->where('tipo', 'ligacao')->latest('id')->first();
ok($item->fresh()->status === 'feito' && $at->contato_id === $rc2->id && $at->contato_rotulo === 'João (Financeiro)', 'resultado pela rota grava com quem falou');

// ======================================================================== C8 kanban e lista
secao('C8 · kanban e lista de leads mostram o contato principal');
como($fred);
$k = req('GET', '/fornecedores/leads/kanban'); erro500($k);
ok(str_contains($k->getContent(), 'data-contato-principal><i data-lucide="user" style="width:12px;height:12px"></i> Dailton · Diretor'), 'kanban: "Dailton · Diretor"');
$l = req('GET', '/fornecedores/leads?etapa=abertos')->getContent();
ok(str_contains($l, 'data-contato-principal><i data-lucide="user" style="width:12px;height:12px"></i> Dailton · Diretor'), 'lista: "Dailton · Diretor"');
ok(str_contains(req('GET', '/fornecedores/leads?q=Hellen')->getContent(), 'Construtora Alfa Ltda') && str_contains(req('GET', '/fornecedores/leads?q=3333-0000')->getContent(), 'Construtora Alfa Ltda'),
    'busca da lista acha o lead pelo nome e pelo telefone de um contato');
DB::enableQueryLog();
req('GET', '/fornecedores/leads/kanban');
$nContatos = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'forn_lead_contatos'))->count();
DB::disableQueryLog();
ok($nContatos <= 8, "kanban carrega os contatos por coluna, não por lead ({$nContatos} consultas em forn_lead_contatos)");

// ======================================================================== C9 propostas e pagamento
secao('C9 · A/C da proposta e WhatsApp da proposta e do link de pagamento');
como($fred);
$h = req('GET', "/fornecedores/propostas/nova?lead={$lA->id}")->getContent();
ok(str_contains($h, 'name="contato_id"') && str_contains($h, '<option value="'.$dailton->id.'" selected>Dailton · Diretor (principal)</option>') && str_contains($h, '<option value="" >Outro… (digitar)</option>'),
    'nova proposta: A/C = seletor dos contatos (principal selecionado) + "Outro…"');
$jl = req('GET', '/fornecedores/propostas/leads?q=Alfa');
$it = collect(json_decode($jl->getContent(), true)['itens'] ?? [])->firstWhere('id', $lA->id);
ok($it && ($it['contato'] ?? null) === 'Dailton' && collect($it['contatos'] ?? [])->firstWhere('principal', true)['rotulo'] === 'Dailton · Diretor', 'busca de lead do formulário devolve os contatos (para o seletor)');
$ps = app(PropostaService::class);
$p = $ps->salvar(['lead_id' => $lA->id, 'contato_id' => $hellen->id, 'participantes' => 2, 'desconto_tipo' => 'percentual', 'desconto' => 0, 'validade' => \Carbon\Carbon::parse(Tempo::hoje())->addDays(5)->toDateString()], $fred, true)->fresh();
ok($p->contato_id === $hellen->id && $p->contato_ac === 'Hellen', 'A/C escolhido: contato_id gravado e A/C = nome do contato');
$p2 = $ps->salvar(['lead_id' => $lA->id, 'contato_id' => '', 'contato_ac' => 'Fulano Externo', 'participantes' => 1, 'desconto_tipo' => 'percentual', 'desconto' => 0, 'validade' => \Carbon\Carbon::parse(Tempo::hoje())->addDays(5)->toDateString()], $fred, false)->fresh();
ok($p2->contato_id === null && $p2->contato_ac === 'Fulano Externo', '"Outro…": texto livre, sem contato_id');
$erroAc = false;
try { $ps->salvar(['lead_id' => $lA->id, 'contato_id' => $beto->id, 'participantes' => 1, 'desconto_tipo' => 'percentual', 'desconto' => 0, 'validade' => \Carbon\Carbon::parse(Tempo::hoje())->addDays(5)->toDateString()], $fred, false); } catch (InvalidArgumentException $e) { $erroAc = str_contains($e->getMessage(), 'não é deste lead'); }
ok($erroAc, 'contato de outro lead no A/C: recusado');
$hellen->forceFill(['tem_whatsapp' => true])->save();
$h = req('GET', "/fornecedores/propostas/{$p->id}")->getContent(); erro500(req('GET', "/fornecedores/propostas/{$p->id}"));
ok(str_contains($h, '<option value="c:'.$hellen->id.'" selected>Hellen · RH · (44) 3333-0000</option>') && str_contains($h, '<option value="c:'.$dailton->id.'" >Dailton · Diretor · (44) 99999-9999</option>'),
    'WhatsApp da proposta: lista os contatos; padrão = o contato do A/C');
$r = req('POST', "/fornecedores/propostas/{$p->id}/whatsapp", ['telefone' => 'c:'.$dailton->id]); erro500($r);
$loc = (string) $r->headers->get('Location'); parse_str((string) parse_url($loc, PHP_URL_QUERY), $qs);
$w = LeadAtividade::where('lead_id', $lA->id)->where('tipo', 'whatsapp')->latest('id')->first();
ok(str_starts_with($loc, 'https://wa.me/5544999999999?text=') && str_starts_with($qs['text'] ?? '', 'Olá, Dailton!') && $w->contato_id === $dailton->id && $p->fresh()->status === 'enviada',
    'WhatsApp da proposta para o contato escolhido: wa.me dele, "Olá, Dailton!", atividade com o contato');
if (Instalacao::pagamentos()) {
    $h = req('GET', "/fornecedores/propostas/{$p->id}")->getContent();
    ok(str_contains($h, route('forn.propostas.pagamento.whatsapp', $p)) && substr_count($h, '<option value="c:'.$hellen->id.'" selected>') === 2, 'link de pagamento: mesmo seletor (padrão: contato do A/C)');
    $r = req('POST', "/fornecedores/propostas/{$p->id}/pagamento/whatsapp", ['telefone' => 'c:'.$hellen->id]); erro500($r);
    $loc = (string) $r->headers->get('Location'); parse_str((string) parse_url($loc, PHP_URL_QUERY), $qs);
    ok(str_starts_with($loc, 'https://wa.me/554433330000?text=') && str_starts_with($qs['text'] ?? '', 'Olá, Hellen!') && str_contains($qs['text'], '/pagar'), 'WhatsApp do link de pagamento para a Hellen');
    $r = req('POST', "/fornecedores/propostas/{$p->id}/pagamento/whatsapp", []);
    ok(str_starts_with((string) $r->headers->get('Location'), 'https://wa.me/554433330000?text='), 'sem escolha: vai para o contato do A/C');
}

// ======================================================================== C10 mesclagem
secao('C10 · mesclar leads: contatos sem duplicar telefone, um só principal');
inscrever(['nome' => 'Zeca Origem', 'whatsapp' => '(44) 99999-9999', 'email' => 'zeca@origem.com.br', 'empresa' => 'Alfa (sem CNPJ)', 'cnpj' => '']);
ok(LpInscricao::latest('id')->first()->lead_id === $lA->id, 'LP com o WhatsApp do Dailton (contato do lead Alfa) cai no lead Alfa, sem criar outro');
// origem da mesclagem criada à mão (lead sem CNPJ com contatos)
$lO = Lead::create(['origem' => 'lp', 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now(), 'empresa_nome_informada' => 'Alfa (sem CNPJ)', 'lp_inscrito_em' => now()]);
svc()->salvar(lead($lO->id), ['nome' => 'Dailton S.', 'cargo' => '', 'telefone' => '44999999999', 'tem_whatsapp' => true, 'email' => 'dailton@pessoal.com.br', 'observacao' => 'Prefere WhatsApp'], $fred->id);
svc()->salvar(lead($lO->id), ['nome' => 'Irene', 'cargo' => 'Contabilidade', 'telefone' => '44955554444'], $fred->id);
$nDestino = LeadContato::where('lead_id', $lA->id)->count();
$dailton->forceFill(['observacao' => null])->save();
como($gestor);
$r = req('POST', "/fornecedores/leads/{$lO->id}/mesclar/{$lA->id}"); erro500($r);
$cs = contatos($lA);
ok($r->getStatusCode() === 302 && Lead::find($lO->id) === null && LeadContato::where('lead_id', $lO->id)->count() === 0, 'mesclado: nenhum contato fica no lead apagado');
ok($cs->count() === $nDestino + 1 && $cs->where('telefone', '44999999999')->count() === 1 && $cs->firstWhere('nome', 'Irene')?->cargo === 'Contabilidade', 'mesmo telefone não duplica; Irene entra');
ok($dailton->fresh()->observacao === 'Prefere WhatsApp' && $dailton->fresh()->email === 'dailton@alfa.com.br' && $dailton->fresh()->nome === 'Dailton', 'contato que ficou só recebe o que estava vazio');
ok(principais($lA) === 1 && $dailton->fresh()->principal && ! $cs->firstWhere('nome', 'Irene')->principal, 'um só principal (o do lead que fica)');
$ex = Execucao::where('workflow', 'mesclar-leads')->latest('id')->first();
ok(count($ex->resumoArray()['origem']['pessoas'] ?? []) === 2, 'snapshot da mesclagem guarda os contatos da origem');
$lO2 = Lead::create(['origem' => 'lp', 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now(), 'empresa_nome_informada' => 'Sem Contato', 'lp_inscrito_em' => now()]);
svc()->salvar(lead($lO2->id), ['nome' => 'Paula', 'cargo' => 'Comercial', 'telefone' => '41944443333', 'tem_whatsapp' => true], $fred->id);
req('POST', "/fornecedores/leads/{$lO2->id}/mesclar/{$lSem->id}");
ok(principais($lSem) === 1 && contatos($lSem)->first()->nome === 'Paula', 'destino sem contatos: o principal da origem continua principal');

// ======================================================================== C11 exclusão
secao('C11 · excluir lead: contatos no snapshot e apagados');
$lX = Lead::create(['origem' => 'lp', 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now(), 'empresa_nome_informada' => 'Excluir Contatos Ltda']);
$cx = svc()->salvar(lead($lX->id), ['nome' => 'Xavier', 'cargo' => 'Diretor', 'telefone' => '41933332222'], $admin->id);
como($admin);
$r = req('DELETE', "/fornecedores/leads/{$lX->id}", ['confirmacao' => 'Excluir Contatos Ltda']); erro500($r);
$ex = Execucao::where('workflow', 'excluir-lead')->latest('id')->first();
ok(Lead::find($lX->id) === null && ! LeadContato::find($cx->id) && ($ex->resumoArray()['origem']['pessoas'][0]['nome'] ?? null) === 'Xavier'
    && ($ex->resumoArray()['resultado']['pessoas'] ?? null) === 1, 'contatos no snapshot e apagados junto com o lead');

// ======================================================================== C12 exportação
secao('C12 · exportação CSV (principal + "Outros contatos"; regra do MEI)');
$eMei = Empresa::create(['cnpj' => cnpjValido(56000001), 'razao_social' => 'JOAO DA SILVA 12345678901', 'telefone' => '4130001234', 'email' => 'mei@empresa.com', 'is_mei' => true]);
$lMei = Lead::create(['empresa_id' => $eMei->id, 'etapa' => 'contatado', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now()]);
svc()->salvar(lead($lMei->id), ['nome' => 'João da Silva', 'cargo' => 'Dono', 'telefone' => '41987650000', 'email' => 'joao@pessoal.com'], $fred->id);
svc()->salvar(lead($lMei->id), ['nome' => 'Esposa', 'cargo' => 'Financeiro', 'telefone' => '41987650001'], $fred->id);
como($admin);
[$head, $rows] = csv('/fornecedores/leads/exportar');
ok(array_slice($head, -5) === ['Contato principal', 'Cargo', 'Telefone do contato', 'E-mail do contato', 'Outros contatos'] && ! in_array('WhatsApp do contato', $head, true)
    && in_array('Origem', $head, true) && in_array('Plano de interesse', $head, true), 'colunas: as do contato principal + "Outros contatos" no lugar das colunas de pessoa da LP');
$alfa = collect($rows)->firstWhere('Razão social', 'Construtora Alfa Ltda');
ok($alfa && $alfa['Contato principal'] === 'Dailton' && $alfa['Cargo'] === 'Diretor' && $alfa['Telefone do contato'] === '(44) 99999-9999' && $alfa['E-mail do contato'] === 'dailton@alfa.com.br'
    && str_contains($alfa['Outros contatos'], 'Hellen (RH) (44) 3333-0000') && str_contains($alfa['Outros contatos'], 'Irene (Contabilidade) (44) 95555-4444') && str_contains($alfa['Outros contatos'], '; '),
    'linha: principal (nome, cargo, telefone, e-mail) e os demais em texto');
ok($alfa['Telefone'] === '(44) 99999-9999', 'coluna Telefone = 1º de telefonesDeContato() (o principal)');
$mei = collect($rows)->firstWhere('Razão social', 'JOAO DA SILVA 12345678901');
ok($mei && $mei['Contato principal'] === '' && $mei['Cargo'] === '' && $mei['Outros contatos'] === '' && $mei['Telefone do contato'] === '(41) 98765-0000'
    && $mei['E-mail do contato'] === 'joao@pessoal.com' && $mei['Telefone'] === '(41) 3000-1234' && $mei['E-mail'] === 'mei@empresa.com', 'MEI: só telefone e e-mail do principal (e os da empresa, como antes); sem nome, cargo e outros');
$semEmp = collect($rows)->firstWhere('Razão social', 'Rosa Doces');
ok($semEmp && $semEmp['Contato principal'] === 'Rosa Inválida' && $semEmp['Telefone do contato'] === '', 'lead sem empresa: principal; número inválido não sai');

// ======================================================================== C13 lead sem empresa
secao('C13 · lead sem empresa');
$lN = Lead::create(['origem' => 'lp', 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now(), 'empresa_nome_informada' => 'Padaria Sem CNPJ']);
como($fred);
$r = req('GET', "/fornecedores/leads/{$lN->id}"); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), '<h2>Contatos</h2>') && ! str_contains($r->getContent(), 'Telefones da empresa (Receita)') && str_contains($r->getContent(), 'Editar valor potencial'),
    'ficha sem empresa: bloco Contatos, sem "Telefones da empresa"');
req('POST', "/fornecedores/leads/{$lN->id}/contatos", ['nome' => 'Nina', 'cargo' => 'Sócio', 'telefone' => '41912340000', 'tem_whatsapp' => '1']);
ok(lead($lN->id)->telefonesDeContato() === ['41912340000'] && contatos($lN)->first()->principal, 'contato adicionado vira o principal e o único telefone');
ok(in_array($lN->id, app(RotaService::class)->elegiveis($fred->id)->pluck('forn_leads.id')->all()), 'lead sem empresa entra na rota pelo contato');
$h = req('GET', "/fornecedores/leads/{$lLp->id}")->getContent();
ok(str_contains($h, '<h2>Pré-inscrição LP</h2>') && str_contains($h, 'Dailton Souza') && ! str_contains($h, 'name="contato_whatsapp"'), 'bloco "Pré-inscrição LP" só leitura (contato_* não são mais editáveis)');
$r = req('PUT', "/fornecedores/leads/{$lLp->id}/contato", ['contato_nome' => 'Trocado', 'contato_whatsapp' => '41900000000', 'telefone' => '4433334444', 'valor_potencial' => '100']);
ok($lLp->fresh()->contato_nome === 'Dailton Souza' && $lLp->fresh()->contato_whatsapp === '44999998888' && (float) $lLp->fresh()->valor_potencial === 100.0, 'PUT do contato antigo não altera os contato_* congelados (valor potencial salva)');

forn_teste_fim();
