<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\ModularCourseController;
use App\Http\Controllers\Admin\CourseMaterialController;
use App\Http\Controllers\Admin\AdCreativeController;
use App\Http\Controllers\Admin\CourseCoverController;
use App\Http\Controllers\Admin\CourseVideoController;
use App\Http\Controllers\Admin\BlogGeneratorController;
use App\Http\Controllers\Admin\SocialGeneratorController;
use App\Http\Controllers\Admin\SocialPublisherController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Callback do n8n com os rascunhos gerados (resumo / podcast / vídeo).
// Sem CSRF (grupo 'api'); protegido pelo header X-Webhook-Secret no controller.
Route::post('/n8n/cursos-modulares/assets', [ModularCourseController::class, 'callback'])
    ->name('api.cursos-modulares.callback');

// Callback do n8n com as artes do media kit (card / story).
Route::post('/n8n/cursos-modulares/media-kit', [ModularCourseController::class, 'mediaKitCallback'])
    ->name('api.cursos-modulares.media-kit');

// Callback do n8n com o áudio do podcast (.wav em base64).
Route::post('/n8n/cursos-modulares/podcast-audio', [ModularCourseController::class, 'podcastAudioCallback'])
    ->name('api.cursos-modulares.podcast-audio');

Route::post('/n8n/cursos-modulares/materiais', [CourseMaterialController::class, 'materialCallback'])
    ->name('api.cursos-modulares.materiais');

// Callback do n8n com a prova de um PAINEL (course_id = id do painel, mesmo
// workflow de prova dos modulares). Grava em panel_provas.
Route::post('/n8n/paineis/prova', [\App\Http\Controllers\Admin\PanelProvaController::class, 'provaCallback'])
    ->name('api.paineis.prova');

Route::post('/n8n/cursos-modulares/ads', [AdCreativeController::class, 'adsCallback'])
    ->name('api.cursos-modulares.ads');

Route::post('/n8n/cursos-modulares/capa', [CourseCoverController::class, 'capaCallback'])
    ->name('api.cursos-modulares.capa');

// Callback do n8n com a URL do vídeo de resumo (.mp4 hospedado no video-assembler).
Route::post('/n8n/cursos-modulares/video', [CourseVideoController::class, 'videoCallback'])
    ->name('api.cursos-modulares.video');

// Callback do n8n com o artigo de blog gerado pela IA (cria rascunho).
// Sem CSRF (grupo 'api'); protegido pelo header X-Webhook-Secret no controller.
Route::post('/n8n/blog/artigo', [BlogGeneratorController::class, 'callback'])
    ->name('api.blog.artigo');

// Callback do n8n com as artes do dia geradas pela IA (cria posts pré-agendados).
Route::post('/n8n/social/artes', [SocialGeneratorController::class, 'callback'])
    ->name('api.social.artes');

// Fase 3 — publicação automática:
// due: n8n pede os posts agendados vencidos (e trava como "publicando").
Route::post('/n8n/social/due', [SocialPublisherController::class, 'due'])
    ->name('api.social.due');
// publicado: n8n devolve o resultado da publicação (marca publicado/falhou).
Route::post('/n8n/social/publicado', [SocialPublisherController::class, 'publicado'])
    ->name('api.social.publicado');

// ── Dados Gerenciais Unyflex Digital — callbacks do workflow n8n coleta-municipio ──
// Sem CSRF (grupo 'api'); header X-Webhook-Secret validado com hash_equals no controller.
// Segredo vazio na config (DADOS_N8N_SECRET) = 503: falha fechado.
// Limite próprio (limiter "dg-n8n" em RouteServiceProvider) no lugar do throttle:api.
Route::prefix('n8n/dados')->name('api.dg.')
    ->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class.':api')
    ->middleware('throttle:dg-n8n')
    ->group(function () {
    $c = \App\Http\Controllers\DadosGerenciais\Api\CallbackColetaController::class;
    Route::post('/lote', [$c, 'lote'])->name('lote');
    Route::get('/coletas/{coleta}/orgaos', [$c, 'orgaos'])->name('orgaos')->whereNumber('coleta');
    Route::post('/coletas/{coleta}/recalcular', [$c, 'recalcular'])->name('recalcular')->whereNumber('coleta');
    Route::post('/concluida', [$c, 'concluida'])->name('concluida');
    Route::post('/erro', [$c, 'erro'])->name('erro');
});

// ── Fornecedores Unyflex Digital — callbacks do workflow n8n busca-pncp ──
// Sem CSRF (grupo 'api'); header X-Webhook-Secret validado com hash_equals no controller.
// Segredo vazio na config (FORNECEDORES_N8N_SECRET) = 503: falha fechado.
// Limite próprio (limiter "forn-n8n" em RouteServiceProvider): remove o throttle:api do grupo
// só nestas rotas; o restante do grupo api continua com 60/min.
Route::prefix('n8n/fornecedores')->name('api.forn.')
    ->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class.':api')
    ->middleware('throttle:forn-n8n')
    ->group(function () {
    $c = \App\Http\Controllers\Fornecedores\Api\CallbackPncpController::class;
    Route::post('/lote', [$c, 'lote'])->name('lote');
    Route::post('/concluida', [$c, 'concluida'])->name('concluida');
    Route::post('/erro', [$c, 'erro'])->name('erro');

    // Fase 2 — workflow enriquecimento-cnpj
    $e = \App\Http\Controllers\Fornecedores\Api\CallbackEnriquecimentoController::class;
    Route::get('/enriquecimento/pendentes', [$e, 'pendentes'])->name('enriquecimento.pendentes');
    Route::post('/enriquecimento/resultado', [$e, 'resultado'])->name('enriquecimento.resultado');

    // Fase 3 — workflow atas-pncp
    $a = \App\Http\Controllers\Fornecedores\Api\CallbackAtasController::class;
    Route::get('/atas/pendentes', [$a, 'pendentes'])->name('atas.pendentes');
    Route::post('/atas/arquivos', [$a, 'arquivos'])->name('atas.arquivos');
    Route::post('/atas/documento', [$a, 'documento'])->name('atas.documento');
    Route::post('/atas/final', [$a, 'final'])->name('atas.final');

    // Fase 3B — workflow buscas-recorrentes (rodada diária dos alvos)
    Route::post('/recorrentes/rodar', [\App\Http\Controllers\Fornecedores\Api\CallbackRecorrenteController::class, 'rodar'])->name('recorrentes.rodar');
});
