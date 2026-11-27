<?php

/*
| Bateria da Fase 2 (CRM + enriquecimento) do módulo Fornecedores.
| NÃO rode direto: php tests/fornecedores/rodar.php --suite=fase2 [--etapas=...]
| Etapas (em ordem, cada uma parte do estado deixado pela anterior):
|   enriquecimento, leads, rotas, agenda, dashboard   (visual = só monta cenário para inspeção)
*/

require __DIR__.'/_bootstrap.php';

use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Participacao;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Tempo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

forn_teste_schema(2);

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
function req($method, $uri, $data = [], $json = false) {
    global $http;
    $h = $json ? ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : ['HTTP_ACCEPT' => 'text/html'];
    $r = Illuminate\Http\Request::create($uri, $method, $data, [], [], $h);
    $resp = $http->handle($r); $http->terminate($r, $resp);
    return $resp;
}
function api($method, $uri, $payload = [], $segredo = 'segredo-teste') {
    global $http;
    $h = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_SECRET' => $segredo];
    $r = Illuminate\Http\Request::create($uri, $method, $method === 'GET' ? $payload : [], [], [], $h, $method === 'GET' ? null : json_encode($payload));
    $resp = $http->handle($r); $http->terminate($r, $resp);
    return $resp;
}
function como(?Usuario $u) { Auth::guard('fornecedores')->logout(); if ($u) Auth::guard('fornecedores')->login($u); }
function erro500($r) { if ($r->getStatusCode() >= 500) echo '      '.substr(preg_replace('/\s+/', ' ', strip_tags($r->getContent())), 0, 700).PHP_EOL; }

$admin = Usuario::create(['nome' => 'Ana Admin', 'email' => 'ana@t.local', 'password' => 'senha-forte-1', 'papel' => 'admin', 'ativo' => true]);
$gestor = Usuario::create(['nome' => 'Gil Gestor', 'email' => 'gil@t.local', 'password' => 'senha-forte-1', 'papel' => 'gestor', 'ativo' => true]);
$vend1 = Usuario::create(['nome' => 'Vera Vendedora', 'email' => 'vera@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true, 'meta_ligacoes_dia' => 5]);
$vend2 = Usuario::create(['nome' => 'Vitor Vendedor', 'email' => 'vitor@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true, 'meta_ligacoes_dia' => 3]);

// CNPJs de teste: DV válido calculado, prefixo 10.000.xxx (fictícios para o SQLite local).
function cnpjValido(int $base): string {
    $n = str_pad((string) $base, 8, '0', STR_PAD_LEFT).'0001';
    foreach ([[5,4,3,2,9,8,7,6,5,4,3,2], [6,5,4,3,2,9,8,7,6,5,4,3,2]] as $pesos) {
        $s = 0; foreach ($pesos as $i => $p) $s += (int) $n[$i] * $p; $r = $s % 11; $n .= $r < 2 ? '0' : (string) (11 - $r);
    }
    return $n;
}
$busca = Busca::create(['usuario_id' => $admin->id, 'uf' => 'PR', 'codigo_ibge' => '4106902', 'municipio_nome' => 'Curitiba', 'data_inicial' => now()->subDays(30), 'data_final' => now(), 'modalidades' => [6], 'progresso' => [], 'status' => 'concluida']);
$contr = [];
foreach ([[10, 'PR'], [200, 'PR'], [400, 'SC']] as $i => [$dias, $uf]) {
    $contr[$i] = Contratacao::create(['numero_controle_pncp' => "C-{$i}", 'busca_id' => $busca->id, 'uf' => $uf, 'municipio' => 'X', 'objeto' => "Objeto {$i}", 'data_publicacao' => Tempo::agora()->subDays($dias)->format('Y-m-d H:i:s')]);
    DB::table('forn_busca_contratacoes')->insert(['busca_id' => $busca->id, 'contratacao_id' => $contr[$i]->id]);
}
$emp = [];
foreach (range(1, 8) as $k) {
    $emp[$k] = Empresa::create(['cnpj' => cnpjValido(10000000 + $k * 137), 'razao_social' => "EMPRESA {$k} LTDA", 'porte' => $k % 2 ? 'ME' : 'DEMAIS', 'uf' => $k === 7 ? 'SC' : null]);
}
Participacao::create(['empresa_id' => $emp[1]->id, 'contratacao_id' => $contr[0]->id, 'numero_item' => 1, 'situacao' => 'classificado', 'origem' => 'api_pncp']);
Participacao::create(['empresa_id' => $emp[1]->id, 'contratacao_id' => $contr[1]->id, 'numero_item' => 1, 'situacao' => 'vencedor', 'origem' => 'api_pncp']);
Participacao::create(['empresa_id' => $emp[2]->id, 'contratacao_id' => $contr[0]->id, 'numero_item' => 1, 'situacao' => 'vencedor', 'origem' => 'api_pncp']);
Participacao::create(['empresa_id' => $emp[8]->id, 'contratacao_id' => $contr[2]->id, 'numero_item' => 1, 'situacao' => 'vencedor', 'origem' => 'api_pncp']);

$etapas = array_values(array_filter(explode(',', (string) (getenv('FORN_TESTE_ETAPAS') ?: 'enriquecimento,leads,rotas,agenda,dashboard'))));
foreach ($etapas as $etapa) {
    if (! preg_match('/^[a-z]+$/', $etapa) || ! is_file(__DIR__."/fase2/{$etapa}.php")) {
        forn_abortar("Etapa desconhecida: {$etapa}");
    }
    require __DIR__."/fase2/{$etapa}.php";
}

forn_teste_fim();
