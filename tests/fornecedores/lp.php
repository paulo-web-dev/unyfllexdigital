<?php

/*
| Bateria da LP "Seja Fornecedor" (007): página pública, pré-inscrição → CRM, lead sem empresa
| em todas as telas, etiquetas, score, rota, WhatsApp, vínculo de CNPJ e mesclagem.
| NÃO rode direto: php tests/fornecedores/rodar.php --suite=lp
| Sem rede (nada da LP chama serviço externo).
*/

require __DIR__.'/_bootstrap.php';

use App\Models\Fornecedores\Documento;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\LeadEtiqueta;
use App\Models\Fornecedores\LpInscricao;
use App\Models\Fornecedores\Rota;
use App\Models\Fornecedores\RotaItem;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\AtaService;
use App\Services\Fornecedores\ConfigService;
use App\Services\Fornecedores\EnriquecimentoService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\LpInscricaoService;
use App\Services\Fornecedores\RotaService;
use App\Services\Fornecedores\Tempo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

forn_teste_schema(5);

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
/** Requisição com IP e cookies próprios (o limite da LP é por IP). */
function req($method, $uri, $data = [], $ip = '127.0.0.1', array $cookies = [], array $server = [])
{
    global $http;
    $r = Illuminate\Http\Request::create($uri, $method, $data, $cookies, [], ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => 'BateriaLP/1.0'] + $server);
    $resp = $http->handle($r);
    $http->terminate($r, $resp);

    return $resp;
}
function como(?Usuario $u) { Auth::guard('fornecedores')->logout(); if ($u) Auth::guard('fornecedores')->login($u); }
function erro500($r) { if ($r->getStatusCode() >= 500) echo '      '.substr(preg_replace('/\s+/', ' ', strip_tags($r->getContent())), 0, 900).PHP_EOL; }
function cnpjValido(int $base): string {
    $n = str_pad((string) $base, 8, '0', STR_PAD_LEFT).'0001';
    foreach ([[5,4,3,2,9,8,7,6,5,4,3,2], [6,5,4,3,2,9,8,7,6,5,4,3,2]] as $pesos) {
        $s = 0; foreach ($pesos as $i => $p) $s += (int) $n[$i] * $p; $r = $s % 11; $n .= $r < 2 ? '0' : (string) (11 - $r);
    }
    return $n;
}
function cookiesDe($resp): array {
    $c = [];
    foreach ($resp->headers->getCookies() as $ck) { $c[$ck->getName()] = $ck->getValue(); }
    return $c;
}
$ipSeq = 0;
function ip(): string { global $ipSeq; $ipSeq++; return '10.1.'.intdiv($ipSeq, 250).'.'.($ipSeq % 250 + 1); }
/** Envia a pré-inscrição (IP novo a cada envio, para não esbarrar no limite). */
function inscrever(array $campos, ?string $ip = null) {
    $base = ['form_id' => 'lp-sejafornecedor', 'nome' => 'Fulano de Tal', 'whatsapp' => '(41) 99876-5432', 'email' => 'fulano@empresa.com.br',
        'empresa' => 'Empresa Teste', 'cidade' => 'Curitiba', 'cnpj' => '', 'plano' => 'individual', 'segmento' => '', 'site' => ''];
    foreach ([...LpInscricao::UTMS, 'fbclid'] as $k) { $base[$k] = ''; }
    return req('POST', '/sejafornecedor', $campos + $base, $ip ?? ip());
}
function textoVisivel(string $html): string {
    $html = preg_replace('/<!--.*?-->/s', '', $html);
    $html = preg_replace('/<(script|style)\b.*?<\/\1>/is', '', $html);
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

$admin = Usuario::create(['nome' => 'Ana Admin', 'email' => 'ana@t.local', 'password' => 'senha-forte-1', 'papel' => 'admin', 'ativo' => true]);
$gestor = Usuario::create(['nome' => 'Gil Gestor', 'email' => 'gil@t.local', 'password' => 'senha-forte-1', 'papel' => 'gestor', 'ativo' => true]);
$fred = Usuario::create(['nome' => 'Frederico Vendedor', 'email' => 'frederico@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true, 'meta_ligacoes_dia' => 10]);
$vera = Usuario::create(['nome' => 'Vera Vendedora', 'email' => 'vera@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true, 'meta_ligacoes_dia' => 10]);
config(['lp_sejafornecedor.responsavel_email' => 'Frederico@t.local']); // maiúscula de propósito
// Limite de vendedor baixo: a LP precisa ignorá-lo.
app(ConfigService::class)->salvar(['limite_por_vendedor' => 1]);

// ======================================================================== T1 schema
secao('T1 · 007 e diagnóstico');
ok(Instalacao::lp() && Instalacao::diagnosticoLp()['ok'] === true, 'diagnosticoLp() ok depois do 007');
if ($FORN_MODO === 'isolado') {
    try {
        DB::unprepared(file_get_contents($root.'/database/fornecedores/007_lp_sejafornecedor.sql'));
        $col = DB::selectOne("SELECT IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forn_leads' AND COLUMN_NAME = 'empresa_id'");
        ok(($col->n ?? null) === 'YES', '007 rodado duas vezes sem erro (idempotente); empresa_id aceita NULL');
    } catch (Throwable $e) {
        ok(false, '007 idempotente: '.$e->getMessage());
    }
    Instalacao::limpar();
}

// ======================================================================== T2 página
secao('T2 · página da LP');
$r = req('GET', '/sejafornecedor'); erro500($r);
$html = $r->getContent();
ok($r->getStatusCode() === 200, 'GET /sejafornecedor → 200');
ok(str_contains($html, "fbq('init','1168799437651546')") && str_contains($html, "fbq('track','PageView')"), 'Pixel base (init + PageView) no head');
ok(! str_contains($html, "'Lead'"), 'LP sem evento Lead');
$js = file_get_contents($root.'/public/lp/sejafornecedor/js/lp.js');
ok(! str_contains($js, "'Lead'") && ! str_contains($js, '"Lead"'), 'lp.js sem evento Lead (nem no submit)');
ok(preg_match('/<input type="hidden" name="_token" value="[^"]+"/', $html) === 1 && str_contains($html, 'action="'.route('lp.sejafornecedor.enviar').'"'), 'formulário com CSRF e POST para a rota da LP');
$exceto = (new ReflectionProperty(App\Http\Middleware\VerifyCsrfToken::class, 'except'))->getDefaultValue();
ok(! array_filter((array) $exceto, fn ($p) => str_contains($p, 'sejafornecedor')), 'rota da LP não está fora do CSRF');
foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_id', 'utm_term', 'utm_content', 'fbclid'] as $k) {
    if (! str_contains($html, 'name="'.$k.'"')) { ok(false, "campo {$k} no form"); }
}
ok(str_contains($html, 'name="site"') && str_contains($html, 'value="lp-sejafornecedor"'), 'honeypot "site" e form_id = lp-sejafornecedor');

// Fidelidade: o texto visível da página é IDÊNTICO ao do protótipo (textos, preços e datas).
$prot = file_get_contents($root.'/docs/fornecedores/lp-sejafornecedor/index.html');
$protBody = substr($prot, strpos($prot, '<body>'), strrpos($prot, '<script>') - strpos($prot, '<body>'));
$lpBody = substr($html, strpos($html, '<body>'), strpos($html, '<script src=') - strpos($html, '<body>'));
$a = textoVisivel($protBody); $b = textoVisivel($lpBody);
if ($a !== $b) {
    $i = 0; while ($i < min(strlen($a), strlen($b)) && $a[$i] === $b[$i]) $i++;
    echo '      protótipo: …'.substr($a, max(0, $i - 60), 140)."…\n      laravel:   …".substr($b, max(0, $i - 60), 140)."…\n";
}
ok($a === $b && strlen($a) > 3000, 'texto visível idêntico ao protótipo ('.strlen($b).' caracteres)');
ok(preg_match('/<title>Seja Fornecedor para o Poder Público · Imersão 20 e 21 de janeiro · Unyflex<\/title>/', $html) === 1, 'title igual ao protótipo');
ok(str_contains($html, 'data-alvo="2027-01-20T09:00:00-03:00"'), 'contagem regressiva até o início (9h, config da imersão)');
// CSS do protótipo sem mudanças (exceto o caminho das imagens)
$cssProt = substr($prot, strpos($prot, '<style>') + 7, strpos($prot, '</style>') - strpos($prot, '<style>') - 7);
$css = file_get_contents($root.'/public/lp/sejafornecedor/css/lp.css');
ok(trim(str_replace("url('img/", "url('../img/", $cssProt)) === trim($css), 'CSS idêntico ao protótipo (só o caminho relativo das imagens muda)');
preg_match_all('/src="([^"]+)"/', $lpBody, $m);
$faltando = array_filter($m[1], fn ($u) => ! is_file($root.'/public'.parse_url($u, PHP_URL_PATH)));
ok(count($m[1]) >= 15 && ! $faltando, count($m[1]).' imagens via asset(), todas existem em public/'.($faltando ? ' — faltando: '.implode(', ', $faltando) : ''));
ok(str_contains(file_get_contents($root.'/app/Http/Controllers/SitemapController.php'), "route('lp.sejafornecedor.index')"), 'LP no sitemap');

// ======================================================================== T3 sem CNPJ
secao('T3 · pré-inscrição válida SEM CNPJ');
$utms = ['utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'imersao-jan', 'utm_id' => '123', 'utm_term' => 'licitacao', 'utm_content' => 'video-a', 'fbclid' => 'IwAR-teste'];
$r = inscrever(['nome' => 'maria aparecida silva', 'whatsapp' => '(41) 99111-2222', 'email' => 'Maria@Padaria.com.br', 'empresa' => 'Padaria da Maria',
    'cidade' => 'Curitiba', 'plano' => 'dupla', 'segmento' => 'pães e salgados'] + $utms, '10.0.0.10'); erro500($r);
$loc = $r->headers->get('Location');
ok($r->getStatusCode() === 302 && $loc === route('lp.sejafornecedor.obrigado'), 'redireciona para o obrigado SEM query string ('.$loc.')');
ok(session('lp_primeiro_nome') === 'Maria', 'flash só com o primeiro nome');
$cookiesMaria = cookiesDe($r);
$insc = LpInscricao::latest('id')->first();
$maria = Lead::with('etiquetas')->find($insc->lead_id);
ok($insc->status === 'processada' && $insc->lead_novo && $insc->form_id === 'lp-sejafornecedor' && $insc->whatsapp === '41991112222' && $insc->email === 'maria@padaria.com.br', 'inscrição gravada e processada');
ok($insc->utm_source === 'facebook' && $insc->utm_medium === 'cpc' && $insc->utm_campaign === 'imersao-jan' && $insc->utm_id === '123' && $insc->utm_term === 'licitacao' && $insc->utm_content === 'video-a' && $insc->fbclid === 'IwAR-teste', '6 UTMs + fbclid gravados');
ok($insc->ip === '10.0.0.10' && $insc->user_agent === 'BateriaLP/1.0' && $insc->consentimento_em && str_contains($insc->consentimento_texto, 'WhatsApp'), 'IP, user agent e consentimento (texto + data/hora)');
ok($maria && $maria->empresa_id === null && $maria->origem === 'lp' && $maria->etapa === 'novo' && $maria->plano_interesse === 'dupla', 'lead sem empresa, origem lp, etapa novo, plano salvo');
ok($maria->responsavel_id === $fred->id && $maria->temEtiqueta('LP'), 'responsável Frederico (e-mail sem diferenciar maiúsculas) + etiqueta LP');
ok($maria->contato_whatsapp === '41991112222' && $maria->contato_email === 'maria@padaria.com.br' && $maria->empresa_nome_informada === 'Padaria da Maria' && $maria->cidade_informada === 'Curitiba' && $maria->segmento_informado === 'pães e salgados', 'contato e dados informados no lead');
ok($maria->nome_exibido === 'Padaria da Maria' && $maria->cidade_exibida === 'Curitiba', 'accessors nome_exibido / cidade_exibida');
$tarefa = LeadAtividade::where('lead_id', $maria->id)->where('tipo', 'tarefa')->first();
ok($tarefa && $tarefa->descricao === 'Retornar pré-inscrição da LP' && $tarefa->usuario_id === $fred->id && $tarefa->agendado_para->lte(now()->addSecond()) && ! $tarefa->concluido_em, 'tarefa "Retornar pré-inscrição da LP" para o Frederico, agora');
ok($maria->proxima_acao_em !== null, 'próxima ação preenchida');
$nota = LeadAtividade::where('lead_id', $maria->id)->where('tipo', 'nota')->first();
ok($nota && str_contains($nota->descricao, 'lead criado') && str_contains($nota->descricao, 'source=facebook') && str_contains($nota->descricao, '2 participantes'), 'nota com os dados da inscrição e a origem');
ok($maria->score === 65 && str_contains($maria->motivo_score, 'Pré-inscrição na LP (+40)') && str_contains($maria->motivo_score, 'cidade informada'), "score sem empresa = LP 40 + telefone 15 + sede 10 = {$maria->score}");
ok($maria->podeWhatsapp(), 'WhatsApp liberado desde o início (pediu contato na LP)');

// ======================================================================== T16 obrigado
secao('T16 · página de obrigado');
$r = req('GET', '/sejafornecedor/obrigado', [], '10.0.0.10', $cookiesMaria); erro500($r);
$h = $r->getContent();
ok($r->getStatusCode() === 200 && str_contains($h, 'Obrigado, Maria!') && str_contains($h, 'Pré-inscrição recebida!'), 'com flash: "Obrigado, Maria!"');
ok(substr_count($h, "fbq('track','Lead')") === 1 && str_contains($h, "fbq('init','1168799437651546')"), 'obrigado dispara Lead (uma vez) + Pixel base');
ok(str_contains($h, 'noindex') && $r->headers->get('X-Robots-Tag') === 'noindex', 'obrigado com noindex');
ok(! str_contains($h, 'maria@padaria') && ! str_contains($h, '99111') && ! str_contains($h, 'Padaria da Maria'), 'obrigado sem outros dados pessoais');
$r = req('GET', '/sejafornecedor/obrigado', [], '10.0.0.11');
ok($r->getStatusCode() === 200 && ! str_contains($r->getContent(), 'Obrigado,') && str_contains($r->getContent(), 'Pré-inscrição recebida!'), 'sem flash: versão genérica');
$r = req('GET', '/sejafornecedor/obrigado?nome=Maria&email=x@y.com', [], '10.0.0.12');
ok(! str_contains($r->getContent(), 'Maria'), 'query string não personaliza a página');

// ======================================================================== T17 reenvio
secao('T17 · reenvio sem CNPJ com o mesmo WhatsApp');
$antes = Lead::count();
inscrever(['nome' => 'Maria A. Silva', 'whatsapp' => '41991112222', 'email' => 'outro@email.com', 'empresa' => 'Padaria da Maria', 'plano' => 'equipe5']);
ok(Lead::count() === $antes && LpInscricao::where('lead_id', $maria->id)->count() === 2, 'mesmo lead, 2 inscrições');
ok($maria->fresh()->plano_interesse === 'equipe5' && $maria->fresh()->contato_email === 'maria@padaria.com.br', 'plano atualizado; e-mail já preenchido não é trocado');
ok(LeadAtividade::where('lead_id', $maria->id)->where('tipo', 'tarefa')->count() === 2, 'nova tarefa de retorno');

// ======================================================================== T4 com CNPJ
secao('T4 · pré-inscrição válida COM CNPJ');
$cnpjNovo = cnpjValido(31000001);
$r = inscrever(['nome' => 'João Souza', 'whatsapp' => '41 3333-4444', 'email' => 'joao@acme.com.br', 'empresa' => 'ACME Uniformes', 'cnpj' => substr($cnpjNovo, 0, 2).'.'.substr($cnpjNovo, 2, 3).'.'.substr($cnpjNovo, 5, 3).'/'.substr($cnpjNovo, 8, 4).'-'.substr($cnpjNovo, 12)]);
$acme = Empresa::where('cnpj', $cnpjNovo)->first();
$leadAcme = $acme ? Lead::where('empresa_id', $acme->id)->first() : null;
ok($acme && $acme->razao_social === 'ACME Uniformes' && $acme->razao_social_provisoria && $acme->enriquecimento_status === 'pendente', 'empresa nova: razão social = empresa digitada, provisória, na fila de enriquecimento');
ok($acme && $acme->razao_social !== 'João Souza', 'razão social nunca é o nome da pessoa');
ok($leadAcme && $leadAcme->origem === 'lp' && $leadAcme->responsavel_id === $fred->id && $leadAcme->contato_whatsapp === '4133334444' && $leadAcme->temEtiqueta('LP'), 'lead da empresa criado (origem lp, Frederico, etiqueta)');
$existente = Empresa::create(['cnpj' => cnpjValido(31000002), 'razao_social' => 'RAZAO OFICIAL LTDA', 'is_mei' => false, 'enriquecimento_status' => 'ok']);
inscrever(['empresa' => 'Nome Fantasia Digitado', 'cnpj' => $existente->cnpj, 'whatsapp' => '41988880001', 'email' => 'a@b.com.br']);
ok($existente->fresh()->razao_social === 'RAZAO OFICIAL LTDA' && ! $existente->fresh()->razao_social_provisoria, 'empresa existente: razão social intocada');
ok(Lead::where('empresa_id', $existente->id)->where('origem', 'lp')->exists(), 'empresa existente sem lead: lead criado');

// ======================================================================== T5 validação
secao('T5 · validação no servidor');
$n = LpInscricao::count();
$ref = route('lp.sejafornecedor.index').'?utm_source=google&utm_campaign=x';
$casos = [
    'cnpj' => ['cnpj' => '11.111.111/1111-11'],
    'whatsapp' => ['whatsapp' => '419999'],
    'plano' => ['plano' => 'vip'],
    'email' => ['email' => 'sem-arroba'],
    'nome' => ['nome' => 'Jo'],
];
foreach ($casos as $campo => $c) {
    $r = req('POST', '/sejafornecedor', $c + ['nome' => 'Fulano Teste', 'whatsapp' => '41999998888', 'email' => 'f@t.com.br', 'empresa' => 'X Ltda', 'cidade' => 'Curitiba', 'plano' => 'individual'], ip(), [], ['HTTP_REFERER' => $ref]);
    $errs = session('errors');
    ok($r->getStatusCode() === 302 && $r->headers->get('Location') === $ref.'#inscricao' && $errs && $errs->has($campo), "{$campo} inválido → volta para o formulário (#inscricao, UTMs mantidas) com erro");
}
ok(session()->getOldInput('nome') === 'Jo' && session()->getOldInput('empresa') === 'X Ltda' && session()->getOldInput('cidade') === 'Curitiba', 'valores preservados (old input)');
ok(LpInscricao::count() === $n, 'nada gravado com dados inválidos');
foreach (['nome', 'whatsapp', 'email', 'empresa', 'cidade'] as $obrig) {
    $d = ['nome' => 'Fulano Teste', 'whatsapp' => '41999998888', 'email' => 'f@t.com.br', 'empresa' => 'X Ltda', 'cidade' => 'Curitiba', 'plano' => 'individual'];
    unset($d[$obrig]);
    req('POST', '/sejafornecedor', $d, ip());
    if (! session('errors')?->has($obrig)) { ok(false, "{$obrig} obrigatório"); }
}
ok(true, 'nome, WhatsApp, e-mail, empresa e cidade obrigatórios');
// erro renderizado no formulário: classe .err no campo
$r = req('POST', '/sejafornecedor', ['nome' => 'Fulano Teste', 'whatsapp' => '41999998888', 'email' => 'f@t.com.br', 'empresa' => 'X', 'cidade' => 'Curitiba', 'plano' => 'individual', 'cnpj' => '123'], '10.0.5.5', [], ['HTTP_REFERER' => $ref]);
$r2 = req('GET', '/sejafornecedor?utm_source=google&utm_campaign=x', [], '10.0.5.5', cookiesDe($r));
ok(str_contains($r2->getContent(), '<div class="field err"><label for="f-cnpj">') && str_contains($r2->getContent(), 'value="Fulano Teste"'), 'erro do servidor marca o campo (.err) e mantém os valores');

// ======================================================================== T6 honeypot
secao('T6 · honeypot');
$n = LpInscricao::count(); $nl = Lead::count();
$r = inscrever(['site' => 'http://spam.example', 'nome' => 'Robô Spam', 'email' => 'spam@spam.com']);
ok($r->getStatusCode() === 302 && $r->headers->get('Location') === route('lp.sejafornecedor.obrigado') && session('lp_primeiro_nome') === null, 'honeypot: finge sucesso (obrigado sem flash)');
ok(LpInscricao::count() === $n && Lead::count() === $nl, 'honeypot: nada gravado');

// ======================================================================== T7 limite
secao('T7 · limite de 5 envios por minuto por IP');
$codigos = [];
for ($i = 1; $i <= 6; $i++) {
    $codigos[] = inscrever(['site' => 'x'], '10.9.9.9')->getStatusCode();
}
$r = inscrever(['site' => 'x'], '10.9.9.9');
ok($codigos === [302, 302, 302, 302, 302, 429], 'envios 1–5 aceitos, o 6º recusado ('.implode(',', $codigos).')');
ok($r->getStatusCode() === 429 && str_contains($r->getContent(), 'Aguarde um minuto') && ! str_contains($r->getContent(), "'Lead'"), 'página 429 amigável, sem evento Lead');
ok(inscrever(['site' => 'x'], '10.9.9.10')->getStatusCode() === 302, 'outro IP não é afetado');

// ======================================================================== base do CRM para os próximos casos
$mkEmp = fn (int $k, array $extra = []) => Empresa::create($extra + ['cnpj' => cnpjValido(32000000 + $k), 'razao_social' => "EMPRESA {$k} LTDA", 'is_mei' => false, 'telefone' => '4130300'.str_pad((string) $k, 3, '0', STR_PAD_LEFT), 'uf' => 'PR', 'municipio' => 'CURITIBA', 'codigo_ibge' => '4106902', 'situacao_cadastral' => 'ATIVA', 'enriquecimento_status' => 'ok']);
$e1 = $mkEmp(1); $e2 = $mkEmp(2); $e3 = $mkEmp(3); $e4 = $mkEmp(4); $e5 = $mkEmp(5); $e6 = $mkEmp(6);
$l1 = Lead::create(['empresa_id' => $e1->id, 'etapa' => 'contatado', 'responsavel_id' => $vera->id, 'etapa_alterada_em' => now()]);
$l2 = Lead::create(['empresa_id' => $e2->id, 'etapa' => 'opt_out', 'responsavel_id' => $vera->id, 'etapa_alterada_em' => now()]);
$l3 = Lead::create(['empresa_id' => $e3->id, 'etapa' => 'perdido', 'motivo_perda' => 'Sem orçamento', 'etapa_alterada_em' => now()]);
$l4 = Lead::create(['empresa_id' => $e4->id, 'etapa' => 'matriculado', 'responsavel_id' => $vera->id, 'etapa_alterada_em' => now()]);
$l5 = Lead::create(['empresa_id' => $e5->id, 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now()]);
$l6 = Lead::create(['empresa_id' => $e6->id, 'etapa' => 'novo', 'responsavel_id' => $fred->id, 'etapa_alterada_em' => now()]);

// ======================================================================== T8 lead existente
secao('T8 · lead existente (não duplica)');
$r = inscrever(['nome' => 'Carlos Lima', 'whatsapp' => '41977776666', 'email' => 'carlos@e1.com.br', 'empresa' => 'Empresa Um', 'cnpj' => $e1->cnpj, 'plano' => 'individual']);
$l1->refresh()->load('etiquetas');
ok(Lead::where('empresa_id', $e1->id)->count() === 1, 'sem duplicar o lead da empresa');
ok($l1->temEtiqueta('LP') && $l1->origem === 'pncp' && $l1->lp_inscrito_em && $l1->plano_interesse === 'individual', 'etiqueta LP acrescentada; origem continua pncp');
ok($l1->responsavel_id === $vera->id && $l1->etapa === 'contatado', 'responsável e etapa mantidos (Vera, contatado)');
ok($l1->contato_whatsapp === '41977776666' && $l1->contato_nome === 'Carlos Lima', 'contato vazio preenchido');
ok(LeadAtividade::where('lead_id', $l1->id)->where('tipo', 'nota')->where('descricao', 'like', 'Nova pré-inscrição na LP%')->exists(), 'nota "Nova pré-inscrição na LP"');
ok(LeadAtividade::where('lead_id', $l1->id)->where('tipo', 'tarefa')->where('usuario_id', $vera->id)->exists(), 'tarefa para o responsável atual (Vera)');
ok($l1->podeWhatsapp(), 'WhatsApp liberado (pediu contato na LP)');
ok(LpInscricao::latest('id')->first()->lead_novo === false, 'inscrição marcada como lead existente');

secao('T8b · CNPJ (a) e WhatsApp (b) apontam para leads diferentes');
$inscMaria = LpInscricao::where('lead_id', $maria->id)->count();
inscrever(['nome' => 'Maria A. Silva', 'whatsapp' => '41991112222', 'email' => 'maria@padaria.com.br', 'empresa' => 'Empresa Um', 'cnpj' => $e1->cnpj]);
$ultima = LpInscricao::latest('id')->first();
ok($ultima->lead_id === $l1->id, 'usa o lead da empresa do CNPJ (a)');
ok(LpInscricao::where('lead_id', $maria->id)->count() === $inscMaria && Lead::find($maria->id) !== null, 'não mescla nem mexe no outro lead');
$notaConf = LeadAtividade::where('lead_id', $l1->id)->where('tipo', 'nota')->latest('id')->first();
ok($notaConf && str_contains($notaConf->descricao, "Existe outro lead com o mesmo contato: #{$maria->id}"), 'nota avisa do outro lead com o mesmo contato');

// ======================================================================== T9 opt-out
secao('T9 · lead em opt-out');
$tarefasAntes = LeadAtividade::where('lead_id', $l2->id)->where('tipo', 'tarefa')->count();
inscrever(['cnpj' => $e2->cnpj, 'whatsapp' => '41966665555', 'email' => 'x@e2.com.br']);
$l2->refresh();
ok($l2->etapa === 'opt_out' && ! $l2->temEtiqueta('LP') && ! $l2->lp_inscrito_em && ! $l2->contato_whatsapp, 'etapa, etiqueta e contato intocados');
ok(LeadAtividade::where('lead_id', $l2->id)->where('tipo', 'tarefa')->count() === $tarefasAntes, 'nenhuma tarefa');
ok(LeadAtividade::where('lead_id', $l2->id)->where('tipo', 'nota')->where('descricao', 'like', '%opt-out%')->exists(), 'só a nota (avisando do opt-out)');
ok(! RotaItem::where('lead_id', $l2->id)->exists() && $l2->responsavel_id === $vera->id, 'sem rota e responsável mantido');

secao('T9b · perdido reabre como interessado; matriculado mantém');
inscrever(['cnpj' => $e3->cnpj, 'whatsapp' => '41955554444', 'email' => 'x@e3.com.br']);
$l3->refresh();
ok($l3->etapa === 'interessado' && $l3->motivo_perda === null && $l3->responsavel_id === $fred->id, 'perdido → interessado; sem responsável → Frederico');
ok(LeadAtividade::where('lead_id', $l3->id)->where('tipo', 'mudanca_etapa')->where('descricao', 'like', '%Nova pré-inscrição na LP (automático)%')->exists(), 'reabertura registrada na timeline');
ok(LeadAtividade::where('lead_id', $l3->id)->where('tipo', 'nota')->where('descricao', 'like', 'Responsável: sem responsável → Frederico%')->exists(), 'atribuição ao Frederico registrada');
inscrever(['cnpj' => $e4->cnpj, 'whatsapp' => '41944443333', 'email' => 'x@e4.com.br']);
$l4->refresh();
ok($l4->etapa === 'matriculado' && LeadAtividade::where('lead_id', $l4->id)->where('tipo', 'tarefa')->exists(), 'matriculado: etapa mantida, nota + tarefa');
ok(Lead::where('responsavel_id', $fred->id)->abertos()->count() > 1, 'responsável da LP recebe leads acima do limite por vendedor (limite = 1)');

// ======================================================================== T10 responsável
secao('T10 · responsável inexistente / inativo');
config(['lp_sejafornecedor.responsavel_email' => 'ninguem@t.local']);
$exAntes = Execucao::where('tipo', 'lp')->count();
inscrever(['nome' => 'Sem Dono', 'whatsapp' => '41933332222', 'email' => 'semdono@x.com.br', 'empresa' => 'Sem Dono ME']);
$semDono = Lead::find(LpInscricao::latest('id')->first()->lead_id);
ok($semDono && $semDono->responsavel_id === null && $semDono->temEtiqueta('LP'), 'lead criado sem responsável');
$ex = Execucao::where('tipo', 'lp')->latest('id')->first();
ok(Execucao::where('tipo', 'lp')->count() === $exAntes + 1 && $ex->status === 'erro' && str_contains($ex->erro, 'ninguem@t.local'), 'aviso em forn_execucoes (tipo lp)');
como($admin);
$d = req('GET', '/fornecedores')->getContent();
ok(str_contains($d, 'data-fx-alerta-lp') && str_contains($d, 'não existe no Fornecedores'), 'alerta no dashboard (admin)');
como($gestor);
ok(str_contains(req('GET', '/fornecedores')->getContent(), 'data-fx-alerta-lp'), 'alerta no dashboard (gestor)');
como($fred);
ok(! str_contains(req('GET', '/fornecedores')->getContent(), 'data-fx-alerta-lp'), 'vendedor não vê o alerta');
config(['lp_sejafornecedor.responsavel_email' => 'frederico@t.local']);
$fred->forceFill(['ativo' => false])->save();
inscrever(['nome' => 'Inativo Teste', 'whatsapp' => '41922221111', 'email' => 'inativo@x.com.br', 'empresa' => 'Inativo SA']);
ok(Lead::find(LpInscricao::latest('id')->first()->lead_id)->responsavel_id === null && str_contains(Execucao::where('tipo', 'lp')->latest('id')->first()->erro, 'inativo'), 'responsável inativo: sem responsável + aviso');
como($admin);
ok(str_contains(req('GET', '/fornecedores')->getContent(), 'está inativo'), 'dashboard: responsável inativo');
$fred->forceFill(['ativo' => true])->save();
ok(! str_contains(req('GET', '/fornecedores')->getContent(), 'data-fx-alerta-lp'), 'alerta some quando o responsável está ok');

// ======================================================================== T11 falha no CRM
secao('T11 · falha no CRM não perde a inscrição');
Lead::creating(function () { throw new RuntimeException('falha simulada no CRM'); });
$r = inscrever(['nome' => 'Falha Simulada', 'whatsapp' => '41911110000', 'email' => 'falha@x.com.br', 'empresa' => 'Falha ME']);
Lead::flushEventListeners();
$insFalha = LpInscricao::latest('id')->first();
ok($r->getStatusCode() === 302 && $r->headers->get('Location') === route('lp.sejafornecedor.obrigado') && session('lp_primeiro_nome') === 'Falha', 'usuário vê o obrigado mesmo assim');
ok($insFalha->nome === 'Falha Simulada' && $insFalha->status === 'erro' && str_contains($insFalha->erro, 'falha simulada') && $insFalha->lead_id === null, 'inscrição guardada com status erro');
ok(Execucao::where('tipo', 'lp')->where('status', 'erro')->where('referencia_id', $insFalha->id)->exists(), 'erro registrado em forn_execucoes (tipo lp)');
ok(! Lead::where('contato_email', 'falha@x.com.br')->exists(), 'transação desfeita (sem lead pela metade)');
ok(str_contains(req('GET', '/fornecedores')->getContent(), 'com erro ao criar o lead'), 'dashboard avisa das inscrições com erro');

// ======================================================================== T12/T13 CNPJ inativo + razão social provisória
secao('T12/T13 · enriquecimento: razão provisória, CNPJ inativo (LP × PNCP)');
$brasil = fn ($nome, $sit) => ['razao_social' => $nome, 'nome_fantasia' => '', 'descricao_situacao_cadastral' => $sit, 'situacao_cadastral' => 8,
    'cnae_fiscal' => 4781400, 'cnae_fiscal_descricao' => 'Comércio de uniformes', 'codigo_porte' => 1, 'porte' => 'MICRO EMPRESA',
    'natureza_juridica' => 'Sociedade Empresária Limitada', 'data_inicio_atividade' => '2015-03-10', 'municipio' => 'CURITIBA', 'uf' => 'PR',
    'codigo_municipio_ibge' => 4106902, 'ddd_telefone_1' => '4132320000', 'ddd_telefone_2' => '', 'email' => 'contato@acme.com.br', 'opcao_pelo_mei' => false];
$pncpInativa = $mkEmp(7); $lPncp = Lead::create(['empresa_id' => $pncpInativa->id, 'etapa' => 'novo', 'etapa_alterada_em' => now()]);
app(EnriquecimentoService::class)->registrar(null, 'brasilapi', [
    ['cnpj' => $acme->cnpj, 'ok' => true, 'status_http' => 200, 'dados' => $brasil('ACME CONFECCOES OFICIAL LTDA', 'BAIXADA')],
    ['cnpj' => $pncpInativa->cnpj, 'ok' => true, 'status_http' => 200, 'dados' => $brasil('EMPRESA 7 LTDA', 'BAIXADA')],
], true);
$acme->refresh(); $leadAcme->refresh();
ok($acme->razao_social === 'ACME CONFECCOES OFICIAL LTDA' && ! $acme->razao_social_provisoria, 'enriquecimento substitui a razão social provisória pela oficial');
ok($leadAcme->etapa === 'novo' && $leadAcme->score > 0 && str_contains($leadAcme->motivo_score, 'score mantido'), "lead da LP com CNPJ inativo: etapa mantida, score {$leadAcme->score} (não zera)");
ok($leadAcme->alertaCnpjInativo() && LeadAtividade::where('lead_id', $leadAcme->id)->where('descricao', 'like', 'CNPJ informado na LP está baixada%')->exists(), 'alerta + nota "CNPJ informado está inativo"');
$lPncp->refresh();
ok($lPncp->etapa === 'perdido' && $lPncp->score === 0, 'lead do PNCP com CNPJ inativo: perdido e score 0 (regra atual)');
como($fred);
$h = req('GET', "/fornecedores/leads/{$leadAcme->id}")->getContent();
ok(str_contains($h, 'data-fx-alerta-cnpj') && str_contains($h, 'CNPJ informado está inativo') && str_contains($h, 'Trocar o CNPJ'), 'ficha: alerta + campo para trocar o CNPJ');

// ======================================================================== T14/T15 rota
secao('T14 · rota aberta hoje: lead da LP no topo');
$rota = Rota::create(['vendedor_id' => $fred->id, 'data' => Tempo::hoje(), 'status' => 'aberta', 'meta_ligacoes' => 10, 'liberada_em' => now()]);
$i5 = RotaItem::create(['rota_id' => $rota->id, 'lead_id' => $l5->id, 'ordem' => 1, 'status' => 'pendente', 'motivo_inclusao' => 'score']);
$i6 = RotaItem::create(['rota_id' => $rota->id, 'lead_id' => $l6->id, 'ordem' => 2, 'status' => 'pendente', 'motivo_inclusao' => 'score']);
inscrever(['nome' => 'Rita Rota', 'whatsapp' => '41912345678', 'email' => 'rita@rota.com.br', 'empresa' => 'Rita Doces']);
$rita = Lead::find(LpInscricao::latest('id')->first()->lead_id);
$itRita = RotaItem::where('rota_id', $rota->id)->where('lead_id', $rita->id)->first();
ok($itRita && $itRita->ordem === 1 && $itRita->motivo_inclusao === 'lp' && $i5->fresh()->ordem === 2 && $i6->fresh()->ordem === 3, 'entra na posição 1; os demais descem');
ok($rita->fresh()->etapa === 'em_rota', 'novo → em rota');
como($fred);
$h = req('GET', '/fornecedores/minha-rota')->getContent();
ok(preg_match('/fx-rota-lead__nome">Rita Doces</', $h) === 1 && str_contains($h, 'Pré-inscrição LP') && str_contains($h, '(41) 91234-5678'), 'Minha rota: lead sem empresa é o primeiro, com o WhatsApp informado');
ok(str_contains($h, 'action="'.route('forn.leads.whatsapp', $rita).'"'), 'Minha rota: botão de WhatsApp liberado');
// rota concluída volta a ficar liberada
RotaItem::where('rota_id', $rota->id)->update(['status' => 'feito']);
$rota->forceFill(['status' => 'concluida'])->save();
inscrever(['nome' => 'Bruno Final', 'whatsapp' => '41923456789', 'email' => 'bruno@final.com.br', 'empresa' => 'Bruno Final ME']);
$bruno = Lead::find(LpInscricao::latest('id')->first()->lead_id);
ok($rota->fresh()->status === 'aberta' && RotaItem::where('rota_id', $rota->id)->where('lead_id', $bruno->id)->value('ordem') === 1, 'rota concluída volta a "liberada" com o lead no topo');

secao('T15 · sem rota hoje: entra no topo quando a rota é gerada');
RotaItem::where('rota_id', $rota->id)->delete(); $rota->delete();
inscrever(['nome' => 'Paula Gerada', 'whatsapp' => '41934567890', 'email' => 'paula@gerada.com.br', 'empresa' => 'Paula Gerada ME']);
$paula = Lead::find(LpInscricao::latest('id')->first()->lead_id);
ok(! RotaItem::where('lead_id', $paula->id)->exists(), 'sem rota hoje: nada a fazer na hora');
app(RotaService::class)->gerar($admin, Tempo::hoje(), [$fred->id]);
$nova = Rota::where('vendedor_id', $fred->id)->whereDate('data', Tempo::hoje())->first();
$itens = $nova->itensEmOrdem()->get();
$lpIds = $itens->where('motivo_inclusao', 'lp')->pluck('lead_id')->all();
ok($nova && in_array($paula->id, $lpIds, true) && in_array($maria->id, $lpIds, true), 'geração inclui as pré-inscrições sem contato (faixa lp), inclusive sem empresa');
ok($itens->first()->motivo_inclusao === 'lp' && $itens->take(count($lpIds))->every(fn ($i) => $i->motivo_inclusao === 'lp'), 'faixa lp vem antes de retornos e score');
ok(! in_array($l2->id, $itens->pluck('lead_id')->all(), true), 'opt-out fora da rota');

// ======================================================================== T23 elegibilidade
secao('T23 · elegibilidade da rota pelo telefone de contato');
$el = fn ($lead) => app(RotaService::class)->elegiveis($fred->id)->where('forn_leads.id', $lead->id)->exists();
ok($el($maria), 'lead sem empresa com WhatsApp válido é elegível');
$maria->forceFill(['contato_whatsapp_invalido' => true])->save();
ok(! $el($maria), 'WhatsApp marcado inválido: deixa de ser elegível');
$maria->forceFill(['contato_whatsapp_invalido' => false])->save();

// ======================================================================== T20–T22, T25, T30–T33 telas
secao('T20–T33 · lead sem empresa em todas as telas, por papel');
$maria->refresh();
foreach (['admin' => $admin, 'gestor' => $gestor, 'frederico (dono)' => $fred] as $rotulo => $u) {
    como($u);
    foreach ([
        '/fornecedores/leads' => 'Padaria da Maria',
        '/fornecedores/leads?q=Maria' => 'Padaria da Maria',
        '/fornecedores/leads?q=maria%40padaria' => 'Padaria da Maria',
        '/fornecedores/leads?q=91112222' => 'Padaria da Maria',
        '/fornecedores/leads?municipio=curitiba' => 'Padaria da Maria',
        '/fornecedores/leads?telefone=1' => 'Padaria da Maria',
        '/fornecedores/leads?mei=0' => 'Padaria da Maria',
        '/fornecedores/leads?ordem=az' => 'Padaria da Maria',
        '/fornecedores/leads?ordem=contato' => 'Padaria da Maria',
        '/fornecedores/leads?etiqueta=LP' => 'Padaria da Maria',
        '/fornecedores/leads?origem=lp&etapa=abertos' => 'Padaria da Maria',
        '/fornecedores/leads/kanban' => 'Padaria da Maria',
        '/fornecedores/leads/kanban?etiqueta=LP' => 'Padaria da Maria',
        "/fornecedores/leads/{$maria->id}" => 'Sem CNPJ informado',
        '/fornecedores/agenda' => 'Padaria da Maria',
    ] as $uri => $esperado) {
        $r = req('GET', $uri); erro500($r);
        if ($r->getStatusCode() !== 200 || ! str_contains($r->getContent(), $esperado)) {
            ok(false, "{$rotulo}: GET {$uri} → {$r->getStatusCode()} (esperado 200 com \"{$esperado}\")");
        }
    }
    ok(true, "{$rotulo}: lista (busca, município, telefone, MEI, ordens, etiqueta, origem), kanban, ficha e agenda com lead sem empresa");
    if ($u->vePorTodos()) {
        $r = req('GET', "/fornecedores/rotas/{$nova->id}"); erro500($r);
        ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Paula Gerada ME') && str_contains($r->getContent(), 'Pré-inscrição LP'), "{$rotulo}: rota do vendedor mostra o lead sem empresa (motivo Pré-inscrição LP)");
    }
}
como($fred);
$r = req('GET', '/fornecedores/leads?uf=PR');
ok($r->getStatusCode() === 200 && ! str_contains($r->getContent(), 'Padaria da Maria'), 'filtro de UF: lead sem empresa fica de fora (não tem UF)');
$h = req('GET', "/fornecedores/leads/{$maria->id}")->getContent();
ok(str_contains($h, 'data-fx-lp-inscricao') && str_contains($h, '2 inscrições') && str_contains($h, 'sem UTM (acesso direto)') && str_contains($h, 'facebook / imersao-jan') && str_contains($h, 'Equipe completa (5)'), 'ficha: bloco Pré-inscrição LP (a mais recente em destaque, a anterior com a origem facebook/imersao-jan)');
ok(! str_contains($h, 'Participações em licitações') && ! str_contains($h, '<i data-lucide="building-2"></i> Empresa</a>') && str_contains($h, 'data-fx-vincular'), 'ficha sem empresa: sem participações/link de empresa; campo de vincular CNPJ');
ok(str_contains($h, '>LP<') && str_contains($h, 'Plano de interesse'), 'ficha: etiqueta LP e plano de interesse');
$h = req('GET', "/fornecedores/leads/{$l1->id}")->getContent();
como($gestor);
$h = req('GET', "/fornecedores/leads/{$l1->id}")->getContent();
ok(str_contains($h, 'Participações em licitações') && str_contains($h, 'data-fx-lp-inscricao') && str_contains($h, '(41) 97777-6666'), 'ficha com empresa + LP: participações e bloco LP juntos, WhatsApp de contato');
como($vera);
ok(req('GET', "/fornecedores/leads/{$maria->id}")->getStatusCode() === 404, 'outro vendedor: 404 na ficha do lead sem empresa');
$h = req('GET', '/fornecedores/leads')->getContent();
ok(! str_contains($h, 'Padaria da Maria') && str_contains($h, 'EMPRESA 1 LTDA'), 'outro vendedor: lista só com a própria carteira');
ok(req('GET', '/fornecedores/agenda')->getStatusCode() === 200 && ! str_contains(req('GET', '/fornecedores/agenda')->getContent(), 'Padaria da Maria'), 'outro vendedor: agenda sem a tarefa do Frederico');

// ======================================================================== T34 exportação
secao('T34 · exportação');
como($gestor);
ob_start(); $r = req('GET', '/fornecedores/leads/exportar'); $r->sendContent(); $csv = ob_get_clean();
$linhaMaria = collect(explode("\n", $csv))->first(fn ($l) => str_contains($l, 'Padaria da Maria'));
ok($r->getStatusCode() === 200 && str_contains($csv, ';Origem;Etiquetas;Contato;"E-mail do contato";"WhatsApp do contato";"Plano de interesse"'), 'CSV com as colunas da LP no fim');
ok($linhaMaria && str_contains($linhaMaria, '(41) 99111-2222') && str_contains($linhaMaria, 'Curitiba') && str_contains($linhaMaria, 'Sem CNPJ informado') && str_contains($linhaMaria, ';LP;LP;') && str_contains($linhaMaria, 'Equipe completa (5)'), 'linha do lead sem empresa: nome, cidade, WhatsApp, origem, etiqueta e plano');
ok(! str_contains($csv, 'EMPRESA 2 LTDA'), 'opt-out continua fora');

// ======================================================================== T24 score
secao('T24 · score com o que existir');
$cfg = app(ConfigService::class);
$sc = app(App\Services\Fornecedores\ScoreService::class);
$t = new Lead(['origem' => 'lp', 'lp_inscrito_em' => now(), 'cidade_informada' => 'Curitiba / PR', 'contato_whatsapp' => '41999990000', 'etapa' => 'novo']);
ok($sc->calcular($t, [])[0] === 65, 'Curitiba/PR: LP 40 + município 10 + telefone 15');
$t->cidade_informada = 'Londrina-PR';
ok($sc->calcular($t, [])[0] === 60, 'outra cidade do PR: LP 40 + UF 5 + telefone 15');
$t->cidade_informada = 'São Paulo'; $t->contato_whatsapp = null;
ok($sc->calcular($t, [])[0] === 40, 'sem proximidade nem telefone: só LP 40');
$t->lp_inscrito_em = null; $t->origem = 'pncp';
ok($sc->calcular($t, []) === [0, 'Sem critérios pontuados'], 'sem nada: 0');
como($gestor);
$r = req('POST', '/fornecedores/leads/recalcular-score', []);
ok($r->getStatusCode() === 302 && $maria->fresh()->score === 65, 'recalcular em lote inclui lead sem empresa');

// ======================================================================== T27 contato
secao('T27 · editar contato de lead sem empresa');
como($fred);
$maria->forceFill(['contato_whatsapp_invalido' => true])->save();
$r = req('PUT', "/fornecedores/leads/{$maria->id}/contato", ['contato_nome' => 'Maria Aparecida', 'contato_whatsapp' => '(41) 98888-7777', 'contato_email' => 'MARIA@nova.com.br', 'valor_potencial' => '2190']);
$maria->refresh();
ok($r->getStatusCode() === 302 && $maria->contato_whatsapp === '41988887777' && ! $maria->contato_whatsapp_invalido && $maria->contato_email === 'maria@nova.com.br' && (float) $maria->valor_potencial === 2190.0, 'contato salvo; trocar o WhatsApp desfaz o "inválido"');
$r = req('PUT', "/fornecedores/leads/{$maria->id}/contato", ['contato_whatsapp' => '123']);
ok(str_contains((string) session('error'), 'Telefone inválido') && $maria->fresh()->contato_whatsapp === '41988887777', 'WhatsApp inválido recusado');

// ======================================================================== T28 WhatsApp
secao('T28 · WhatsApp');
$pendLp = new ReflectionMethod(RotaService::class, 'pendentesLp'); $pendLp->setAccessible(true);
$naFaixaLp = fn (Lead $l) => $pendLp->invoke(app(RotaService::class), app(RotaService::class)->elegiveis($fred->id))->where('forn_leads.id', $l->id)->exists();
$maria->refresh();
ok($maria->ultimo_contato_em === null && $naFaixaLp($maria), 'antes do WhatsApp: sem contato, na faixa "LP sem contato" da rota');
$r = req('POST', "/fornecedores/leads/{$maria->id}/whatsapp", ['telefone' => '41988887777']);
ok($r->getStatusCode() === 302 && $r->headers->get('Location') === 'https://wa.me/5541988887777', 'lead da LP: WhatsApp liberado sem ligação');
ok(LeadAtividade::where('lead_id', $maria->id)->where('tipo', 'whatsapp')->exists(), 'atividade de WhatsApp registrada');
$maria->refresh();
ok($maria->ultimo_contato_em !== null && $maria->ultimo_contato_em->gte($maria->lp_inscrito_em) && ! $naFaixaLp($maria), 'clique no WhatsApp conta como contato: último contato atualizado e lead sai da faixa LP');
$r = req('POST', "/fornecedores/leads/{$l5->id}/whatsapp", ['telefone' => $e5->telefone]);
ok(str_contains((string) session('error'), 'Registre uma tentativa de ligação antes'), 'lead do PNCP sem nenhuma ligação: WhatsApp bloqueado');
req('POST', "/fornecedores/leads/{$l5->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'caixa_postal', 'telefone' => $e5->telefone]);
$antes = LeadAtividade::where('lead_id', $l5->id)->where('tipo', 'whatsapp')->count();
$r = req('POST', "/fornecedores/leads/{$l5->id}/whatsapp", ['telefone' => $e5->telefone]);
ok(str_starts_with((string) $r->headers->get('Location'), 'https://wa.me/55'.$e5->telefone) && LeadAtividade::where('lead_id', $l5->id)->where('tipo', 'whatsapp')->count() === $antes + 1,
    'regra de 01/12: depois de "caixa postal" o WhatsApp é liberado para o lead do PNCP');
$r = req('POST', "/fornecedores/leads/{$maria->id}/whatsapp", ['telefone' => '41900000000']);
ok(str_contains((string) session('error'), 'Telefone inválido'), 'número que não é do lead: recusado');

// ======================================================================== T29 número inválido
secao('T29 · "número inválido" marca o telefone discado');
como($gestor);
$l1->refresh();
req('POST', "/fornecedores/leads/{$l1->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'numero_invalido', 'telefone' => '41977776666']);
$l1->refresh(); $e1->refresh();
ok($l1->contato_whatsapp_invalido && ! $e1->telefone_invalido, 'discou o WhatsApp da LP: só o contato fica inválido');
req('POST', "/fornecedores/leads/{$l1->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'numero_invalido', 'telefone' => $e1->telefone]);
ok($e1->fresh()->telefone_invalido, 'discou o telefone da empresa: a empresa fica marcada');
$paula->refresh();
req('POST', "/fornecedores/leads/{$paula->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'numero_invalido']);
ok($paula->fresh()->contato_whatsapp_invalido && $paula->fresh()->telefonesDeContato() === [], 'sem número informado: marca o principal (WhatsApp da LP)');
$mesmo = $mkEmp(8, ['telefone' => '41911112233']);
$lMesmo = Lead::create(['empresa_id' => $mesmo->id, 'etapa' => 'novo', 'contato_whatsapp' => '41911112233', 'responsavel_id' => $fred->id]);
req('POST', "/fornecedores/leads/{$lMesmo->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'numero_invalido', 'telefone' => '41911112233']);
ok($lMesmo->fresh()->contato_whatsapp_invalido && $mesmo->fresh()->telefone_invalido, 'mesmo número nos dois lugares: marca os dois');

// ======================================================================== T30 Minha rota: registrar
secao('T30 · Minha rota: registrar resultado de lead sem empresa');
$nova->forceFill(['status' => 'aberta', 'liberada_em' => now()])->save();
$item = $nova->itensEmOrdem()->where('status', 'pendente')->first();
como($fred);
$r = req('POST', "/fornecedores/minha-rota/itens/{$item->id}/resultado", ['resultado' => 'atendeu', 'observacao' => 'Conversamos']);
erro500($r);
ok($r->getStatusCode() === 302 && $item->fresh()->status === 'feito' && str_contains((string) session('success'), $item->lead->nome_exibido), 'resultado registrado; mensagem com o nome exibido');
ok($item->lead->fresh()->etapa === 'contatado', 'atendeu → contatado');

// ======================================================================== T35 distribuir
secao('T35 · distribuir com lead sem empresa');
como($gestor);
app(ConfigService::class)->salvar(['limite_por_vendedor' => 500]);
$r = req('POST', '/fornecedores/leads/distribuir', []);
ok($semDono->fresh()->responsavel_id !== null, 'lead sem empresa e sem responsável entra no rodízio');
$sel = Lead::whereNull('empresa_id')->where('id', '<>', $maria->id)->limit(2)->pluck('id')->all();
$r = req('POST', '/fornecedores/leads/massa', ['ids' => $sel, 'acao' => 'atribuir', 'vendedor_id' => (string) $vera->id]);
erro500($r);
ok($r->getStatusCode() < 500, 'ações em massa com leads sem empresa');

// ======================================================================== T36 rejeitar ata
secao('T36 · rejeitar ata não apaga lead que recebeu pré-inscrição');
if (Instalacao::fase3b()) {
    $c = App\Models\Fornecedores\Contratacao::create(['numero_controle_pncp' => 'C-LP-1', 'uf' => 'PR', 'objeto' => 'x']);
    $doc = Documento::create(['contratacao_id' => $c->id, 'sequencial_documento' => 1, 'url_origem' => 'https://pncp.gov.br/x']);
    $eA = $mkEmp(9); $eB = $mkEmp(10);
    $comLp = Lead::create(['empresa_id' => $eA->id, 'origem_documento_id' => $doc->id, 'etapa' => 'novo', 'lp_inscrito_em' => now()]);
    $semLp = Lead::create(['empresa_id' => $eB->id, 'origem_documento_id' => $doc->id, 'etapa' => 'novo']);
    $m = new ReflectionMethod(AtaService::class, 'removerLeadsDaAta'); $m->setAccessible(true);
    $m->invoke(app(AtaService::class), $doc);
    ok(Lead::find($comLp->id) !== null && Lead::find($semLp->id) === null, 'lead com pré-inscrição fica; lead intocado da ata sai');
} else {
    ok(false, 'fase 3B instalada no schema 5');
}

// ======================================================================== T37/T38 vincular e mesclar
secao('T37 · vincular CNPJ (sem lead existente)');
como($fred);
$cnpjMaria = cnpjValido(33000001);
$r = req('POST', "/fornecedores/leads/{$maria->id}/vincular-cnpj", ['cnpj' => $cnpjMaria]);
$maria->refresh();
$empMaria = Empresa::where('cnpj', $cnpjMaria)->first();
ok($r->getStatusCode() === 302 && $maria->empresa_id === $empMaria?->id && $empMaria->razao_social === 'Padaria da Maria' && $empMaria->razao_social_provisoria, 'CNPJ vinculado; empresa nova com a razão provisória = empresa informada');
ok(LeadAtividade::where('lead_id', $maria->id)->where('descricao', 'like', 'CNPJ vinculado:%')->exists(), 'nota do vínculo');
ok(str_contains(req('GET', "/fornecedores/leads/{$maria->id}")->getContent(), 'Participações em licitações'), 'ficha passa a mostrar participações');
$r = req('POST', "/fornecedores/leads/{$maria->id}/vincular-cnpj", ['cnpj' => '11111111111111']);
ok($r->getStatusCode() === 302 && session('errors')?->has('cnpj'), 'CNPJ inválido recusado');

secao('T38 · vincular com lead existente → mesclar (snapshot)');
inscrever(['nome' => 'Joana Junta', 'whatsapp' => '41945678901', 'email' => 'joana@junta.com.br', 'empresa' => 'Joana Junta', 'plano' => 'equipe5', 'utm_source' => 'instagram']);
$joana = Lead::find(LpInscricao::latest('id')->first()->lead_id);
LeadAtividade::create(['lead_id' => $joana->id, 'usuario_id' => $fred->id, 'tipo' => 'ligacao', 'resultado' => 'nao_atendeu', 'concluido_em' => now()]);
$ativJoana = LeadAtividade::where('lead_id', $joana->id)->pluck('id')->sort()->values()->all();
como($fred);
$r = req('POST', "/fornecedores/leads/{$joana->id}/vincular-cnpj", ['cnpj' => $e1->cnpj]);
ok(str_contains((string) session('warning'), 'Peça a um gestor') && session('lead_conflito') === $l1->id && $joana->fresh()->empresa_id === null, 'vendedor: lead da empresa é de outra vendedora → aviso, sem vincular');
$r = req('POST', "/fornecedores/leads/{$joana->id}/mesclar/{$l1->id}");
ok(str_contains((string) session('error'), 'peça a um gestor') && Lead::find($joana->id) !== null, 'vendedor não consegue mesclar no lead de outro vendedor');
como($gestor);
$r = req('POST', "/fornecedores/leads/{$joana->id}/vincular-cnpj", ['cnpj' => $e1->cnpj]);
ok(str_contains((string) session('warning'), 'mescle os dois'), 'gestor: oferece mesclar');
$h = req('GET', "/fornecedores/leads/{$joana->id}", [], '127.0.0.1', cookiesDe($r))->getContent();
$r = req('POST', "/fornecedores/leads/{$joana->id}/mesclar/{$l1->id}"); erro500($r);
$ex = Execucao::where('tipo', 'crm')->where('workflow', 'mesclar-leads')->latest('id')->first();
$snap = $ex ? $ex->resumoArray() : [];
ok($r->getStatusCode() === 302 && $r->headers->get('Location') === route('forn.leads.show', $l1) && Lead::find($joana->id) === null, 'mesclado: lead de origem apagado, volta para o lead da empresa');
ok(($snap['por'] ?? null) === 'Gil Gestor' && ($snap['origem']['lead']['id'] ?? null) == $joana->id && ($snap['origem']['contatos']['whatsapp'] ?? null) === '41945678901'
    && ($snap['origem']['etiquetas'] ?? null) === ['LP'] && collect($snap['origem']['atividades_movidas'] ?? [])->sort()->values()->all() === $ativJoana, 'snapshot completo em forn_execucoes (lead, etiquetas, contatos, atividades movidas, quem mesclou)');
ok(LeadAtividade::whereIn('id', $ativJoana)->where('lead_id', $l1->id)->count() === count($ativJoana) && LpInscricao::where('lead_id', $l1->id)->where('nome', 'Joana Junta')->exists(), 'atividades e inscrição movidas para o lead da empresa');
ok(LeadEtiqueta::where('lead_id', $joana->id)->count() === 0 && $l1->fresh()->temEtiqueta('LP'), 'etiquetas transferidas');
ok($l1->fresh()->responsavel_id === $vera->id, 'responsável do destino mantido');
$h = req('GET', "/fornecedores/leads/{$l1->id}")->getContent();
ok(str_contains($h, 'data-fx-mesclagens') && str_contains($h, "Lead #{$joana->id} · Joana Junta") && str_contains($h, 'execução #'.$ex->id), 'ficha do lead que sobreviveu mostra o histórico da mesclagem');
como($vera);
$h = req('GET', "/fornecedores/leads/{$l1->id}")->getContent();
ok(str_contains($h, 'data-fx-mesclagens') && ! str_contains($h, route('forn.execucoes.show', $ex)), 'vendedora vê o histórico (sem link para Execuções)');

// ======================================================================== T39 configurações
secao('T39 · configurações (peso origem_lp e município da sede)');
como($admin);
$r = req('GET', '/fornecedores/configuracoes'); erro500($r);
ok(str_contains($r->getContent(), 'Pré-inscrição na LP (demanda ativa)') && str_contains($r->getContent(), 'name="sede_municipio_nome"'), 'tela mostra o peso e o município');
$r = req('PUT', '/fornecedores/configuracoes', [
    'pesos' => ['origem_lp' => 55] + $cfg->pesos(), 'motivos_perda' => "Sem interesse\nOutro", 'dias_sem_contato' => 15, 'limite_por_vendedor' => 200,
    'meta_ligacoes_padrao' => 40, 'sede_uf' => 'PR', 'sede_codigo_ibge' => '4106902', 'sede_municipio_nome' => 'Curitiba',
]); erro500($r);
$cfg->limpar();
ok($cfg->pesos()['origem_lp'] === 55 && $cfg->get('sede_municipio_nome') === 'Curitiba', 'peso origem_lp salvo (55)');
ok($sc->calcular(new Lead(['origem' => 'lp', 'lp_inscrito_em' => now()]), [])[0] === 55, 'score usa o peso configurado');

// ======================================================================== T40 excluir lead
secao('T40 · excluir lead (só admin, confirmação pelo nome, snapshot)');
config(['lp_sejafornecedor.responsavel_email' => 'frederico@t.local']);
$cnpjEx = cnpjValido(34000001);
inscrever(['nome' => 'Ester Exclui', 'whatsapp' => '41956781234', 'email' => 'ester@exclui.com.br', 'empresa' => 'Exclui Comércio Ltda', 'cnpj' => $cnpjEx, 'utm_campaign' => 'manual']);
$ins = LpInscricao::latest('id')->first();
$alvo = Lead::find($ins->lead_id);
$empEx = Empresa::where('cnpj', $cnpjEx)->first();
LeadAtividade::create(['lead_id' => $alvo->id, 'usuario_id' => $fred->id, 'tipo' => 'ligacao', 'resultado' => 'nao_atendeu', 'descricao' => 'Caixa cheia', 'concluido_em' => now()]);
$rotaEx = Rota::where('vendedor_id', $fred->id)->whereDate('data', Tempo::hoje())->first();
RotaItem::where('rota_id', $rotaEx->id)->where('status', 'pendente')->update(['status' => 'feito']);
$rotaEx->forceFill(['status' => 'aberta'])->save();
$itEx = RotaItem::firstOrCreate(['rota_id' => $rotaEx->id, 'lead_id' => $alvo->id], ['ordem' => 1, 'status' => 'pendente', 'motivo_inclusao' => 'lp']);
$atvIds = LeadAtividade::where('lead_id', $alvo->id)->orderBy('id')->pluck('id')->all();
ok($alvo && $empEx->razao_social_provisoria && count($atvIds) >= 3 && $alvo->temEtiqueta('LP'), 'cenário: lead da LP com empresa provisória, atividades, etiqueta e item de rota');
foreach (['gestor' => $gestor, 'frederico (dono)' => $fred] as $rot => $u) {
    como($u);
    $h = req('GET', "/fornecedores/leads/{$alvo->id}")->getContent();
    $r = req('DELETE', "/fornecedores/leads/{$alvo->id}", ['confirmacao' => 'Exclui Comércio Ltda']);
    ok(! str_contains($h, 'data-fx-excluir-lead') && in_array($r->getStatusCode(), [403, 404], true) && Lead::find($alvo->id), "{$rot}: sem botão e DELETE recusado ({$r->getStatusCode()})");
}
como($admin);
$h = req('GET', "/fornecedores/leads/{$alvo->id}")->getContent();
ok(str_contains($h, 'data-fx-excluir-lead') && str_contains($h, 'name="confirmacao"') && str_contains($h, 'digite o nome do lead: <strong>Exclui Comércio Ltda</strong>'), 'admin: botão e confirmação pedindo o nome do lead');
$r = req('DELETE', "/fornecedores/leads/{$alvo->id}", ['confirmacao' => 'Exclui Comercio']);
ok($r->getStatusCode() === 302 && str_contains((string) session('error'), 'digite exatamente') && Lead::find($alvo->id), 'nome errado: nada apagado');
$r = req('DELETE', "/fornecedores/leads/{$alvo->id}", []);
ok(Lead::find($alvo->id) !== null, 'sem confirmação: nada apagado');
$exAntes = Execucao::where('workflow', 'excluir-lead')->count();
$r = req('DELETE', "/fornecedores/leads/{$alvo->id}", ['confirmacao' => '  exclui  COMERCIO ltda ']); erro500($r);
ok($r->getStatusCode() === 302 && $r->headers->get('Location') === route('forn.leads.index') && str_contains((string) session('success'), 'excluído') && Lead::find($alvo->id) === null, 'nome confere (sem diferenciar maiúsculas/acentos/espaços): lead excluído');
ok(LeadAtividade::whereIn('id', $atvIds)->count() === 0 && LeadEtiqueta::where('lead_id', $alvo->id)->count() === 0 && ! RotaItem::where('lead_id', $alvo->id)->exists(), 'atividades, etiquetas e itens de rota apagados');
$ins->refresh();
ok($ins->exists && $ins->lead_id === null && $ins->empresa_id === null && $ins->nome === 'Ester Exclui', 'pré-inscrição da LP mantida, sem vínculo');
ok(Empresa::where('cnpj', $cnpjEx)->doesntExist(), 'empresa provisória criada pela LP, sem participações nem outro lead: apagada');
ok($rotaEx->fresh()->status === 'concluida', 'rota liberada que ficou sem pendentes é concluída');
$ex = Execucao::where('tipo', 'crm')->where('workflow', 'excluir-lead')->latest('id')->first();
$s = $ex ? $ex->resumoArray() : [];
ok(Execucao::where('workflow', 'excluir-lead')->count() === $exAntes + 1 && $ex->status === 'sucesso' && ($s['por'] ?? null) === 'Ana Admin' && ($s['acao'] ?? null) === 'excluir', 'snapshot em forn_execucoes (tipo crm), com quem excluiu');
ok(($s['origem']['lead']['id'] ?? null) == $alvo->id && ($s['origem']['nome_exibido'] ?? null) === 'Exclui Comércio Ltda' && ($s['origem']['etiquetas'] ?? null) === ['LP']
    && ($s['origem']['contatos']['whatsapp'] ?? null) === '41956781234' && ($s['origem']['atividades_movidas'] ?? null) === $atvIds
    && collect($s['origem']['atividades'] ?? [])->contains(fn ($a) => $a['descricao'] === 'Caixa cheia') && ($s['origem']['inscricoes_lp'] ?? null) === [$ins->id]
    && ($s['origem']['empresa']['apagada'] ?? null) === true && count($s['origem']['rota_itens'] ?? []) === 1, 'snapshot completo: lead, etiquetas, contatos, atividades (conteúdo), rota, inscrições e empresa');
ok($ex->referenciaUrl() === null, 'execução não aponta para a ficha que não existe mais');
// empresa que NÃO pode sair junto
$cProv = App\Models\Fornecedores\Contratacao::create(['numero_controle_pncp' => 'C-LP-EX', 'uf' => 'PR', 'objeto' => 'x']);
$empPart = Empresa::create(['cnpj' => cnpjValido(34000002), 'razao_social' => 'Com Participacao', 'razao_social_provisoria' => true, 'is_mei' => false]);
App\Models\Fornecedores\Participacao::create(['empresa_id' => $empPart->id, 'contratacao_id' => $cProv->id, 'numero_item' => 1, 'situacao' => 'vencedor', 'origem' => 'api_pncp']);
$lPart = Lead::create(['empresa_id' => $empPart->id, 'origem' => 'lp', 'etapa' => 'novo']);
req('DELETE', "/fornecedores/leads/{$lPart->id}", ['confirmacao' => 'Com Participacao']);
ok(Lead::find($lPart->id) === null && Empresa::find($empPart->id) !== null, 'empresa provisória com participação: lead sai, empresa fica');
$l6->refresh();
req('DELETE', "/fornecedores/leads/{$l6->id}", ['confirmacao' => $l6->nome_exibido]);
ok(Lead::find($l6->id) === null && Empresa::find($e6->id) !== null, 'empresa do PNCP (não provisória): lead sai, empresa fica');
$snap6 = Execucao::where('workflow', 'excluir-lead')->latest('id')->first()->resumoArray();
ok(($snap6['origem']['empresa']['apagada'] ?? null) === false && ($snap6['origem']['etiquetas'] ?? null) === [], 'snapshot registra que a empresa foi mantida');

// ======================================================================== T41 UTM inteira (caso do lead 995: "manual" virou "manua")
secao('T41 · utm_campaign gravada inteira, inclusive depois de erro de validação');
$urlUtm = route('lp.sejafornecedor.index').'?utm_source=teste&utm_campaign=manual';
$r = req('POST', '/sejafornecedor', ['nome' => 'Utm Teste', 'whatsapp' => '419', 'email' => 'utm@t.com.br', 'empresa' => 'Utm Ltda', 'cidade' => 'Curitiba', 'plano' => 'individual', 'utm_source' => 'teste', 'utm_campaign' => 'manual'], '10.7.7.7', [], ['HTTP_REFERER' => $urlUtm]);
ok($r->headers->get('Location') === $urlUtm.'#inscricao', 'erro de validação volta para a URL com as UTMs completas');
$h = req('GET', '/sejafornecedor?utm_source=teste&utm_campaign=manual', [], '10.7.7.7', cookiesDe($r))->getContent();
ok(str_contains($h, 'name="utm_campaign" value="manual"'), 'formulário reapresentado com utm_campaign="manual"');
inscrever(['nome' => 'Utm Teste', 'whatsapp' => '41977001100', 'email' => 'utm@t.com.br', 'empresa' => 'Utm Ltda', 'utm_source' => 'teste', 'utm_campaign' => 'manual'], '10.7.7.8');
$iu = LpInscricao::latest('id')->first();
ok($iu->utm_campaign === 'manual' && $iu->utm_source === 'teste', 'gravado "manual" inteiro');
$longa = str_repeat('c', 255);
inscrever(['nome' => 'Utm Longa', 'whatsapp' => '41977001101', 'email' => 'utm2@t.com.br', 'utm_campaign' => $longa]);
ok(LpInscricao::latest('id')->first()->utm_campaign === $longa, 'utm_campaign de 255 caracteres gravada inteira');
como($admin);
$h = req('GET', '/fornecedores/leads/'.$iu->lead_id)->getContent();
ok(str_contains($h, 'campaign: manual<'), 'selo da ficha mostra "campaign: manual"');

// ======================================================================== serviço: responsável() e situacaoResponsavel()
secao('Responsável da LP');
config(['lp_sejafornecedor.responsavel_email' => '']);
ok(str_contains((string) LpInscricaoService::situacaoResponsavel(), 'não está configurado'), 'e-mail vazio: alerta "não configurado"');
config(['lp_sejafornecedor.responsavel_email' => 'frederico@t.local']);
ok(LpInscricaoService::situacaoResponsavel() === null, 'responsável ok: sem alerta');

forn_teste_fim();
