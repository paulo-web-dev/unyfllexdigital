<?php

use App\Http\Controllers\Admin\AdCreativeController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\BlogCategoryController;
use App\Http\Controllers\Admin\BlogGeneratorController;
use App\Http\Controllers\Admin\BlogPostController;
use App\Http\Controllers\Admin\BlogTagController;
use App\Http\Controllers\Admin\CourseCoverController;
use App\Http\Controllers\Admin\CourseMaterialController;
use App\Http\Controllers\Admin\CourseVideoController;
use App\Http\Controllers\Admin\LeadsGuiaController;
use App\Http\Controllers\Admin\ModularCourseController;
use App\Http\Controllers\Admin\ModularEnrollmentController;
use App\Http\Controllers\Admin\PropostaController;
use App\Http\Controllers\Admin\SocialAccountController;
use App\Http\Controllers\Admin\SocialArtReviewController;
use App\Http\Controllers\Admin\SocialGeneratorController;
use App\Http\Controllers\Admin\SocialPostController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\AssinaturaVitrineController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Ava\CertificadosAvaController;
use App\Http\Controllers\Ava\CursosAvaController;
use App\Http\Controllers\Ava\ModularStudyController;
use App\Http\Controllers\Ava\PerfilController;
use App\Http\Controllers\Ava\PlayerController;
use App\Http\Controllers\Ava\SubscriptionAreaController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CertificadoController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CursoController;
use App\Http\Controllers\CursoLandingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GuiaLicitacoesController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// ══════════════════════════════════════════════════════════════════════════
// DADOS GERENCIAIS UNYFLEX DIGITAL — ambiente isolado (guard "dados", tabelas dg_*)
// Especificação: docs/dados-gerenciais/CONTEXTO_DADOS_GERENCIAIS.md
// Sem DADOS_DOMAIN → prefixo /dados. Com domínio → Route::domain(), sem prefixo.
// Fica NO TOPO pelo mesmo motivo do Fornecedores (modo domínio casa antes das rotas sem domínio).
// Todos os nomes começam com "dg." (nenhum colide com o restante). O papel "consulta" só
// alcança rotas GET: toda escrita fica atrás de dg.papel:admin,gestor ou dg.papel:admin.
// ══════════════════════════════════════════════════════════════════════════
$dgRotas = Route::name('dg.');
if ($dgDominio = config('dados_gerenciais.domain')) {
    $dgRotas->domain($dgDominio);
} else {
    $dgRotas->prefix(config('dados_gerenciais.prefix', 'dados'));
}
$dgRotas->group(function () {
    $d = 'App\\Http\\Controllers\\DadosGerenciais\\';

    // Autenticação (guard dados)
    Route::get('/login', [$d.'AuthController', 'showLogin'])->name('login');
    Route::post('/login', [$d.'AuthController', 'login'])->name('login.submit');
    Route::get('/esqueci-senha', [$d.'AuthController', 'showForgotPassword'])->name('password.request');
    Route::post('/esqueci-senha', [$d.'AuthController', 'sendResetLink'])->name('password.email');
    Route::get('/redefinir-senha/{token}', [$d.'AuthController', 'showResetPassword'])->name('password.reset');
    Route::post('/redefinir-senha', [$d.'AuthController', 'resetPassword'])->name('password.update');

    Route::middleware('dg.auth')->group(function () use ($d) {
        Route::post('/logout', [$d.'AuthController', 'logout'])->name('logout');
        Route::get('/', [$d.'DashboardController', 'index'])->name('dashboard');

        // Leitura — todos os papéis (inclusive consulta)
        Route::get('/municipios', [$d.'MunicipioController', 'index'])->name('municipios.index');
        Route::get('/municipios/buscar', [$d.'MunicipioController', 'buscar'])->name('municipios.buscar');
        Route::get('/municipios/{municipio}', [$d.'MunicipioController', 'show'])->name('municipios.show')->where('municipio', '[0-9]{7}');
        Route::get('/contratacoes', [$d.'ContratacaoController', 'index'])->name('contratacoes.index');
        Route::get('/contratacoes/{contratacao}', [$d.'ContratacaoController', 'show'])->name('contratacoes.show')->whereNumber('contratacao');
        Route::get('/contratos/{contrato}', [$d.'ContratacaoController', 'contrato'])->name('contratos.show')->whereNumber('contrato');
        Route::get('/fornecedores', [$d.'FornecedorController', 'index'])->name('fornecedores.index');
        Route::get('/fornecedores/{fornecedor}', [$d.'FornecedorController', 'show'])->name('fornecedores.show')->whereNumber('fornecedor');
        Route::get('/mercado', $d.'EmConstrucaoController')->name('mercado')->defaults('modulo', 'mercado');

        // Escrita e operação — admin e gestor
        Route::middleware('dg.papel:admin,gestor')->group(function () use ($d) {
            Route::put('/municipios/{municipio}', [$d.'MunicipioController', 'update'])->name('municipios.update')->where('municipio', '[0-9]{7}');
            Route::put('/orgaos/{orgao}', [$d.'MunicipioController', 'updateOrgao'])->name('orgaos.update')->whereNumber('orgao');
            Route::post('/contratacoes/{contratacao}/reclassificar', [$d.'ContratacaoController', 'reclassificar'])->name('contratacoes.reclassificar')->whereNumber('contratacao');
            Route::put('/contratacoes/{contratacao}/interno', [$d.'ContratacaoController', 'interno'])->name('contratacoes.interno')->whereNumber('contratacao');
            Route::post('/contratos/{contrato}/reclassificar', [$d.'ContratacaoController', 'reclassificarContrato'])->name('contratos.reclassificar')->whereNumber('contrato');
            Route::post('/fornecedores/{fornecedor}/concorrente', [$d.'FornecedorController', 'concorrente'])->name('fornecedores.concorrente')->whereNumber('fornecedor');

            Route::get('/coletas', [$d.'ColetaController', 'index'])->name('coletas.index');
            Route::post('/coletas', [$d.'ColetaController', 'store'])->name('coletas.store');
            Route::post('/coletas/clientes', [$d.'ColetaController', 'clientes'])->name('coletas.clientes');
            Route::get('/coletas/lotes/novo', [$d.'LoteController', 'previa'])->name('coletas.lotes.previa');
            Route::post('/coletas/lotes', [$d.'LoteController', 'store'])->name('coletas.lotes.store');
            Route::get('/coletas/lotes/{lote}', [$d.'LoteController', 'show'])->name('coletas.lotes.show')->whereNumber('lote');
            Route::post('/coletas/lotes/{lote}/pausar', [$d.'LoteController', 'pausar'])->name('coletas.lotes.pausar')->whereNumber('lote');
            Route::post('/coletas/lotes/{lote}/retomar', [$d.'LoteController', 'retomar'])->name('coletas.lotes.retomar')->whereNumber('lote');
            Route::post('/coletas/lotes/{lote}/cancelar', [$d.'LoteController', 'cancelar'])->name('coletas.lotes.cancelar')->whereNumber('lote');
            Route::post('/coletas/lotes/{lote}/reenviar', [$d.'LoteController', 'reenviar'])->name('coletas.lotes.reenviar')->whereNumber('lote');
            Route::post('/coletas/fila/restaurar', [$d.'LoteController', 'restaurarConcorrencia'])->name('coletas.fila.restaurar');
            Route::get('/coletas/{coleta}', [$d.'ColetaController', 'show'])->name('coletas.show')->whereNumber('coleta');
            Route::post('/coletas/{coleta}/retomar', [$d.'ColetaController', 'retomar'])->name('coletas.retomar')->whereNumber('coleta');
            Route::post('/coletas/{coleta}/reprocessar', [$d.'ColetaController', 'reprocessar'])->name('coletas.reprocessar')->whereNumber('coleta');
            Route::post('/coletas/{coleta}/cancelar', [$d.'ColetaController', 'cancelar'])->name('coletas.cancelar')->whereNumber('coleta');

            Route::get('/execucoes', [$d.'ExecucaoController', 'index'])->name('execucoes.index');
            Route::get('/execucoes/{execucao}', [$d.'ExecucaoController', 'show'])->name('execucoes.show')->whereNumber('execucao');
        });

        // Administração — só admin
        Route::middleware('dg.papel:admin')->group(function () use ($d) {
            Route::get('/integracoes', [$d.'IntegracaoController', 'index'])->name('integracoes');
            Route::post('/integracoes/testar/{alvo}', [$d.'IntegracaoController', 'testar'])->name('integracoes.testar')->whereIn('alvo', ['n8n', 'pncp']);

            Route::get('/usuarios', [$d.'UsuarioController', 'index'])->name('usuarios.index');
            Route::get('/usuarios/novo', [$d.'UsuarioController', 'create'])->name('usuarios.create');
            Route::post('/usuarios', [$d.'UsuarioController', 'store'])->name('usuarios.store');
            Route::get('/usuarios/{usuario}/editar', [$d.'UsuarioController', 'edit'])->name('usuarios.edit')->whereNumber('usuario');
            Route::put('/usuarios/{usuario}', [$d.'UsuarioController', 'update'])->name('usuarios.update')->whereNumber('usuario');

            Route::get('/configuracoes', [$d.'ConfiguracaoController', 'index'])->name('configuracoes');
            Route::post('/configuracoes/cnpjs', [$d.'ConfiguracaoController', 'storeCnpj'])->name('configuracoes.cnpjs.store');
            Route::post('/configuracoes/cnpjs/{cnpj}/alternar', [$d.'ConfiguracaoController', 'alternarCnpj'])->name('configuracoes.cnpjs.alternar')->whereNumber('cnpj');
            Route::delete('/configuracoes/cnpjs/{cnpj}', [$d.'ConfiguracaoController', 'destroyCnpj'])->name('configuracoes.cnpjs.destroy')->whereNumber('cnpj');
            Route::post('/configuracoes/regras', [$d.'ConfiguracaoController', 'storeRegra'])->name('configuracoes.regras.store');
            Route::put('/configuracoes/regras/{regra}', [$d.'ConfiguracaoController', 'updateRegra'])->name('configuracoes.regras.update')->whereNumber('regra');
            Route::post('/configuracoes/regras/{regra}/alternar', [$d.'ConfiguracaoController', 'alternarRegra'])->name('configuracoes.regras.alternar')->whereNumber('regra');
            Route::delete('/configuracoes/regras/{regra}', [$d.'ConfiguracaoController', 'destroyRegra'])->name('configuracoes.regras.destroy')->whereNumber('regra');
            Route::post('/configuracoes/reaplicar', [$d.'ConfiguracaoController', 'reaplicar'])->name('configuracoes.reaplicar');
        });
    });
});

// ══════════════════════════════════════════════════════════════════════════
// FORNECEDORES UNYFLEX DIGITAL — ambiente isolado (guard "fornecedores", tabelas forn_*)
// Especificação: docs/fornecedores/CONTEXTO_FORNECEDORES.md
// Sem FORNECEDORES_DOMAIN → prefixo /fornecedores. Com domínio → Route::domain(), sem prefixo.
// Fica NO TOPO de propósito: no modo domínio, precisa casar antes das rotas sem domínio
// (ex.: /login do AVA). Todos os nomes começam com "forn." (nenhum colide com o restante).
// ══════════════════════════════════════════════════════════════════════════
$fornRotas = Route::name('forn.');
if ($fornDominio = config('fornecedores.domain')) {
    $fornRotas->domain($fornDominio);
} else {
    $fornRotas->prefix(config('fornecedores.prefix', 'fornecedores'));
}
$fornRotas->group(function () {
    $f = 'App\\Http\\Controllers\\Fornecedores\\';

    // Autenticação (guard fornecedores)
    Route::get('/login', [$f.'AuthController', 'showLogin'])->name('login');
    Route::post('/login', [$f.'AuthController', 'login'])->name('login.submit');
    Route::get('/esqueci-senha', [$f.'AuthController', 'showForgotPassword'])->name('password.request');
    Route::post('/esqueci-senha', [$f.'AuthController', 'sendResetLink'])->name('password.email');
    Route::get('/redefinir-senha/{token}', [$f.'AuthController', 'showResetPassword'])->name('password.reset');
    Route::post('/redefinir-senha', [$f.'AuthController', 'resetPassword'])->name('password.update');

    Route::middleware('forn.auth')->group(function () use ($f) {
        Route::post('/logout', [$f.'AuthController', 'logout'])->name('logout');
        Route::get('/', [$f.'DashboardController', 'index'])->name('dashboard');

        // Empresas — todos (vendedor: só leitura; tudo aqui é leitura na Fase 1)
        Route::get('/empresas', [$f.'EmpresaController', 'index'])->name('empresas.index');
        Route::get('/empresas/{empresa}', [$f.'EmpresaController', 'show'])->name('empresas.show')->whereNumber('empresa');

        // CRM — Fase 2. Vendedor só nos próprios leads (checado no controller: 404 nos outros).
        Route::get('/leads', [$f.'LeadController', 'index'])->name('leads.index');
        Route::get('/leads/kanban', [$f.'KanbanController', 'index'])->name('leads.kanban');
        Route::get('/leads/{lead}', [$f.'LeadController', 'show'])->name('leads.show')->whereNumber('lead');
        Route::post('/leads/{lead}/etapa', [$f.'LeadController', 'etapa'])->name('leads.etapa')->whereNumber('lead');
        Route::post('/leads/{lead}/atividades', [$f.'LeadController', 'atividade'])->name('leads.atividades')->whereNumber('lead');
        Route::post('/leads/{lead}/whatsapp', [$f.'LeadController', 'whatsapp'])->name('leads.whatsapp')->whereNumber('lead');
        Route::put('/leads/{lead}/contato', [$f.'LeadController', 'contato'])->name('leads.contato')->whereNumber('lead');
        // Vários contatos por lead (010)
        Route::post('/leads/{lead}/contatos', [$f.'LeadContatoController', 'store'])->name('leads.contatos.store')->whereNumber('lead');
        Route::put('/leads/{lead}/contatos/{contato}', [$f.'LeadContatoController', 'update'])->name('leads.contatos.update')->whereNumber(['lead', 'contato']);
        Route::post('/leads/{lead}/contatos/{contato}/principal', [$f.'LeadContatoController', 'principal'])->name('leads.contatos.principal')->whereNumber(['lead', 'contato']);
        Route::delete('/leads/{lead}/contatos/{contato}', [$f.'LeadContatoController', 'destroy'])->name('leads.contatos.destroy')->whereNumber(['lead', 'contato']);
        // LP (007): lead sem empresa recebe o CNPJ; conflito → mesclar (vendedor só para a própria carteira)
        Route::post('/leads/{lead}/vincular-cnpj', [$f.'LeadController', 'vincular'])->name('leads.vincular')->whereNumber('lead');
        Route::post('/leads/{lead}/mesclar/{destino}', [$f.'LeadController', 'mesclar'])->name('leads.mesclar')->whereNumber(['lead', 'destino']);
        Route::post('/atividades/{atividade}/concluir', [$f.'LeadController', 'concluir'])->name('atividades.concluir')->whereNumber('atividade');
        // Minha rota de hoje — qualquer papel, sempre a rota do próprio usuário.
        Route::get('/minha-rota', [$f.'MinhaRotaController', 'index'])->name('rotas.minha');
        Route::post('/minha-rota/itens/{item}/resultado', [$f.'MinhaRotaController', 'resultado'])->name('rotas.minha.resultado')->whereNumber('item');
        Route::post('/minha-rota/itens/{item}/pular', [$f.'MinhaRotaController', 'pular'])->name('rotas.minha.pular')->whereNumber('item');
        Route::post('/minha-rota/retomar-pulados', [$f.'MinhaRotaController', 'retomarPulados'])->name('rotas.minha.retomar');
        Route::get('/agenda', [$f.'AgendaController', 'index'])->name('agenda.index');

        // Propostas (008) — todos os papéis; vendedor só vê as dos leads dele (PropostaController::acesso)
        Route::get('/propostas', [$f.'PropostaController', 'index'])->name('propostas.index');
        Route::get('/propostas/nova', [$f.'PropostaController', 'create'])->name('propostas.create');
        Route::get('/propostas/leads', [$f.'PropostaController', 'buscarLeads'])->name('propostas.leads');
        Route::post('/propostas', [$f.'PropostaController', 'store'])->name('propostas.store');
        Route::get('/propostas/{proposta}', [$f.'PropostaController', 'show'])->name('propostas.show')->whereNumber('proposta');
        Route::get('/propostas/{proposta}/editar', [$f.'PropostaController', 'edit'])->name('propostas.edit')->whereNumber('proposta');
        Route::put('/propostas/{proposta}', [$f.'PropostaController', 'update'])->name('propostas.update')->whereNumber('proposta');
        Route::post('/propostas/{proposta}/enviada', [$f.'PropostaController', 'enviada'])->name('propostas.enviada')->whereNumber('proposta');
        Route::post('/propostas/{proposta}/whatsapp', [$f.'PropostaController', 'whatsapp'])->name('propostas.whatsapp')->whereNumber('proposta');
        Route::post('/propostas/{proposta}/aceita', [$f.'PropostaController', 'aceita'])->name('propostas.aceita')->whereNumber('proposta');
        Route::post('/propostas/{proposta}/paga', [$f.'PropostaController', 'paga'])->name('propostas.paga')->whereNumber('proposta');
        Route::post('/propostas/{proposta}/recusada', [$f.'PropostaController', 'recusada'])->name('propostas.recusada')->whereNumber('proposta');
        Route::post('/propostas/{proposta}/cancelar', [$f.'PropostaController', 'cancelar'])->name('propostas.cancelar')->whereNumber('proposta');
        Route::get('/propostas/{proposta}/pdf', [$f.'PropostaController', 'pdf'])->name('propostas.pdf')->whereNumber('proposta');
        Route::get('/propostas/{proposta}/imprimir', [$f.'PropostaController', 'imprimir'])->name('propostas.imprimir')->whereNumber('proposta');
        // Pagamento das propostas pelo Asaas (009)
        Route::post('/propostas/{proposta}/pagamento/link', [$f.'PagamentoController', 'link'])->name('propostas.pagamento.link')->whereNumber('proposta');
        Route::post('/propostas/{proposta}/pagamento/whatsapp', [$f.'PagamentoController', 'whatsapp'])->name('propostas.pagamento.whatsapp')->whereNumber('proposta');
        Route::post('/pagamentos/{pagamento}/atualizar', [$f.'PagamentoController', 'atualizar'])->name('pagamentos.atualizar')->whereNumber('pagamento');
        Route::post('/pagamentos/{pagamento}/resolver-alerta', [$f.'PagamentoController', 'resolverAlerta'])->name('pagamentos.resolver-alerta')->whereNumber('pagamento');

        // Coleta e operação — admin e gestor
        Route::middleware('forn.papel:admin,gestor')->group(function () use ($f) {
            Route::post('/pagamentos/{pagamento}/cancelar', [$f.'PagamentoController', 'cancelar'])->name('pagamentos.cancelar')->whereNumber('pagamento');
            Route::get('/buscas', [$f.'BuscaController', 'index'])->name('buscas.index');
            Route::get('/buscas/nova', [$f.'BuscaController', 'create'])->name('buscas.create');
            Route::post('/buscas', [$f.'BuscaController', 'store'])->name('buscas.store');
            Route::get('/buscas/{busca}', [$f.'BuscaController', 'show'])->name('buscas.show')->whereNumber('busca');
            // Fase 3B — buscas recorrentes (alvos + volume das rodadas diárias)
            Route::get('/buscas/recorrentes', [$f.'RecorrenteController', 'index'])->name('recorrentes.index');
            Route::get('/buscas/recorrentes/novo', [$f.'RecorrenteController', 'create'])->name('recorrentes.create');
            Route::post('/buscas/recorrentes', [$f.'RecorrenteController', 'store'])->name('recorrentes.store');
            Route::post('/buscas/recorrentes/rodar', [$f.'RecorrenteController', 'rodar'])->name('recorrentes.rodar');
            Route::get('/buscas/recorrentes/{alvo}/editar', [$f.'RecorrenteController', 'edit'])->name('recorrentes.edit')->whereNumber('alvo');
            Route::put('/buscas/recorrentes/{alvo}', [$f.'RecorrenteController', 'update'])->name('recorrentes.update')->whereNumber('alvo');
            Route::post('/buscas/recorrentes/{alvo}/ativo', [$f.'RecorrenteController', 'alternar'])->name('recorrentes.alternar')->whereNumber('alvo');
            Route::post('/buscas/{busca}/retomar', [$f.'BuscaController', 'retomar'])->name('buscas.retomar')->whereNumber('busca');
            Route::post('/buscas/{busca}/reprocessar', [$f.'BuscaController', 'reprocessar'])->name('buscas.reprocessar')->whereNumber('busca');

            Route::get('/contratacoes', [$f.'ContratacaoController', 'index'])->name('contratacoes.index');
            Route::get('/contratacoes/{contratacao}', [$f.'ContratacaoController', 'show'])->name('contratacoes.show')->whereNumber('contratacao');

            // Fase 3 — atas com IA (fila, revisão por amostra, arquivo baixado)
            Route::post('/contratacoes/atas', [$f.'AtaController', 'solicitarFiltradas'])->name('contratacoes.atas.filtradas');
            Route::post('/contratacoes/{contratacao}/atas', [$f.'AtaController', 'solicitar'])->name('contratacoes.atas')->whereNumber('contratacao');
            Route::get('/atas', [$f.'AtaController', 'index'])->name('atas.index');
            Route::get('/atas/{documento}', [$f.'AtaController', 'show'])->name('atas.show')->whereNumber('documento');
            Route::get('/atas/{documento}/arquivo', [$f.'AtaController', 'arquivo'])->name('atas.arquivo')->whereNumber('documento');
            Route::post('/atas/{documento}/aprovar', [$f.'AtaController', 'aprovar'])->name('atas.aprovar')->whereNumber('documento');
            Route::post('/atas/{documento}/rejeitar', [$f.'AtaController', 'rejeitar'])->name('atas.rejeitar')->whereNumber('documento');

            // CRM — ações de gestão (vendedor não reatribui nem exporta)
            Route::post('/leads/massa', [$f.'LeadController', 'massa'])->name('leads.massa');
            Route::post('/leads/distribuir', [$f.'LeadController', 'distribuir'])->name('leads.distribuir');
            Route::post('/leads/recalcular-score', [$f.'LeadController', 'recalcularScore'])->name('leads.recalcular-score');
            Route::get('/leads/exportar', [$f.'LeadController', 'exportar'])->name('leads.exportar');
            Route::put('/leads/{lead}/responsavel', [$f.'LeadController', 'responsavel'])->name('leads.responsavel')->whereNumber('lead');
            Route::post('/leads/{lead}/reabrir', [$f.'LeadController', 'reabrir'])->name('leads.reabrir')->whereNumber('lead');

            // Rotas de ligação — gestão do dia
            Route::get('/rotas', [$f.'RotaController', 'index'])->name('rotas.index');
            Route::post('/rotas/gerar', [$f.'RotaController', 'gerar'])->name('rotas.gerar');
            Route::post('/rotas/liberar-todas', [$f.'RotaController', 'liberarTodas'])->name('rotas.liberar-todas');
            Route::get('/rotas/{rota}', [$f.'RotaController', 'show'])->name('rotas.show')->whereNumber('rota');
            Route::post('/rotas/{rota}/itens', [$f.'RotaController', 'adicionar'])->name('rotas.itens.store')->whereNumber('rota');
            Route::delete('/rotas/{rota}/itens/{item}', [$f.'RotaController', 'remover'])->name('rotas.itens.destroy')->whereNumber('rota')->whereNumber('item');
            Route::post('/rotas/{rota}/ordem', [$f.'RotaController', 'ordem'])->name('rotas.ordem')->whereNumber('rota');
            Route::post('/rotas/{rota}/liberar', [$f.'RotaController', 'liberar'])->name('rotas.liberar')->whereNumber('rota');

            // Fase 2 — enriquecimento e geração de leads a partir de Empresas
            Route::post('/empresas/enriquecer', [$f.'EmpresaController', 'enriquecerSelecionadas'])->name('empresas.enriquecer.selecionadas');
            Route::post('/empresas/{empresa}/enriquecer', [$f.'EmpresaController', 'enriquecer'])->name('empresas.enriquecer')->whereNumber('empresa');
            Route::post('/empresas/gerar-leads', [$f.'EmpresaController', 'gerarLeads'])->name('empresas.gerar-leads');

            Route::get('/execucoes', [$f.'ExecucaoController', 'index'])->name('execucoes.index');
            Route::get('/execucoes/{execucao}', [$f.'ExecucaoController', 'show'])->name('execucoes.show')->whereNumber('execucao');
        });

        // Administração — só admin
        Route::middleware('forn.papel:admin')->group(function () use ($f) {
            Route::get('/usuarios', [$f.'UsuarioController', 'index'])->name('usuarios.index');
            Route::get('/usuarios/novo', [$f.'UsuarioController', 'create'])->name('usuarios.create');
            Route::post('/usuarios', [$f.'UsuarioController', 'store'])->name('usuarios.store');
            Route::get('/usuarios/{usuario}/editar', [$f.'UsuarioController', 'edit'])->name('usuarios.edit')->whereNumber('usuario');
            Route::put('/usuarios/{usuario}', [$f.'UsuarioController', 'update'])->name('usuarios.update')->whereNumber('usuario');

            Route::get('/integracoes', [$f.'IntegracaoController', 'index'])->name('integracoes.index');
            Route::post('/integracoes/testar/{alvo}', [$f.'IntegracaoController', 'testar'])->name('integracoes.testar')->whereIn('alvo', ['claude', 'pncp']);
            // Excluir lead (só admin; confirmação digitando o nome; snapshot em forn_execucoes)
            Route::delete('/leads/{lead}', [$f.'LeadController', 'excluir'])->name('leads.excluir')->whereNumber('lead');
            Route::get('/configuracoes', [$f.'ConfiguracaoController', 'index'])->name('configuracoes.index');
            Route::put('/configuracoes', [$f.'ConfiguracaoController', 'update'])->name('configuracoes.update');
            Route::put('/configuracoes/propostas', [$f.'ConfiguracaoController', 'propostas'])->name('configuracoes.propostas');
            // Propostas: aprovação de desconto acima do limite (só admin)
            Route::post('/propostas/{proposta}/aprovar', [$f.'PropostaController', 'aprovar'])->name('propostas.aprovar')->whereNumber('proposta');
            Route::post('/propostas/{proposta}/recusar-desconto', [$f.'PropostaController', 'recusarDesconto'])->name('propostas.recusar-desconto')->whereNumber('proposta');
        });
    });
});
unset($fornRotas, $fornDominio);

// ── Site ──────────────────────────────────────────────────────────────────
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/minisseries', [CursoController::class, 'index'])->name('cursos');
Route::get('/minisseries/{slug}', [CursoController::class, 'show'])->name('curso.show');
Route::get('/minisseriespos/{slug}', [CursoController::class, 'showPos'])->name('curso.showPos');

Route::get('/sobre', [PageController::class, 'sobre'])->name('sobre');
Route::get('/contato', [PageController::class, 'contato'])->name('contato');
Route::post('/contato', [PageController::class, 'contatoEnviar'])->name('contato.enviar');
Route::get('/redirect', [PageController::class, 'redirect'])->name('redirect');
Route::get('/view/minisseries/{slug}', [CursoLandingController::class, 'show'])->name('curso.show');
Route::get('/lp/licitacoes/{slug}', [CursoLandingController::class, 'showLicitacoes'])->name('lp.licitacoes');

// Validação pública do certificado por painel (código de autenticidade = panel_certificates.token)
Route::get('/certificado/validar', [CertificadoController::class, 'validar'])->name('certificado.validar');
Route::get('/certificado/validar/{token}', [CertificadoController::class, 'validar'])->name('certificado.validar.token')->where('token', '[A-Za-z0-9]{1,40}');

// Blog
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');
Route::get('/categoria/{slug}', [BlogController::class, 'category'])->name('blog.category');
Route::get('/tag/{slug}', [BlogController::class, 'tag'])->name('blog.tag');

// ── Checkout ──────────────────────────────────────────────────────────────
Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout');
Route::post('/checkout', [CheckoutController::class, 'processar'])->name('checkout.processar');
Route::get('/checkout/sucesso', [CheckoutController::class, 'sucesso'])->name('checkout.sucesso');
Route::get('/checkout/status/{paymentId}', [CheckoutController::class, 'status'])->name('checkout.status');
Route::post('/webhooks/asaas', [WebhookController::class, 'asaas'])->name('webhooks.asaas');
// ACESSO PÓS — mantida por compatibilidade com links antigos. Nome próprio para não colidir
// com a rota autenticada 'player' (route('player') deve resolver /dashboard/player/{slug}).
Route::get('/dashboard/playerpos/{slug}', [PlayerController::class, 'show'])->name('player.pos');

// ── Vitrine pública da Assinatura Premium (órgãos públicos; conversão pelo WhatsApp) ──
Route::get('/assinatura', [AssinaturaVitrineController::class, 'home'])->name('assinatura.home');
Route::get('/assinatura/planos', [AssinaturaVitrineController::class, 'planos'])->name('assinatura.planos');
Route::get('/assinatura/categorias', [AssinaturaVitrineController::class, 'categorias'])->name('assinatura.categorias');
Route::get('/assinatura/categorias/{slug}', [AssinaturaVitrineController::class, 'categoria'])->name('assinatura.categoria')->where('slug', '[a-z0-9-]+');

// ---- Landing page publica + captura de lead ----
Route::get('/guia-licitacoes', [GuiaLicitacoesController::class, 'landing'])->name('guia.landing');
Route::post('/guia-licitacoes', [GuiaLicitacoesController::class, 'store'])->name('guia.store');
Route::get('/guia-licitacoes/obrigado', [GuiaLicitacoesController::class, 'obrigado'])->name('guia.obrigado');

// Link do arquivo enviado por e-mail (URL assinada — middleware 'signed').
Route::get('/guia-licitacoes/arquivo', [GuiaLicitacoesController::class, 'arquivo'])
    ->name('guia.arquivo')
    ->middleware('signed');

// ---- LP "Seja Fornecedor" (imersão) → pré-inscrição vira lead no CRM do Fornecedores ----
// Fora do grupo /fornecedores e sem login. POST limitado por IP (RouteServiceProvider: lp-sejafornecedor).
Route::get('/sejafornecedor', [\App\Http\Controllers\Lp\SejaFornecedorController::class, 'index'])->name('lp.sejafornecedor.index');
Route::post('/sejafornecedor', [\App\Http\Controllers\Lp\SejaFornecedorController::class, 'enviar'])
    ->name('lp.sejafornecedor.enviar')->middleware('throttle:lp-sejafornecedor');
Route::get('/sejafornecedor/obrigado', [\App\Http\Controllers\Lp\SejaFornecedorController::class, 'obrigado'])->name('lp.sejafornecedor.obrigado');

// ---- Link público da proposta (Fornecedores · 008): sem login, noindex; só a proposta do token ----
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/proposta/{token}', [\App\Http\Controllers\Fornecedores\PropostaPublicaController::class, 'show'])->name('proposta.publica');
    Route::get('/proposta/{token}/pdf', [\App\Http\Controllers\Fornecedores\PropostaPublicaController::class, 'pdf'])->name('proposta.publica.pdf');
    Route::get('/proposta/{token}/imprimir', [\App\Http\Controllers\Fornecedores\PropostaPublicaController::class, 'imprimir'])->name('proposta.publica.imprimir');
    Route::get('/proposta/{token}/pagar', [\App\Http\Controllers\Fornecedores\PropostaPagamentoPublicoController::class, 'show'])->name('proposta.publica.pagar');
});
// Pagamento (009): POST cria a cobrança no Asaas. Limiter "proposta-pagar" (RouteServiceProvider): por IP e por token.
Route::post('/proposta/{token}/pagar', [\App\Http\Controllers\Fornecedores\PropostaPagamentoPublicoController::class, 'pagar'])
    ->name('proposta.publica.pagar.enviar')->middleware('throttle:proposta-pagar');

// ── Auth ──────────────────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
    Route::get('/esqueci-senha', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/esqueci-senha', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/redefinir-senha/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/redefinir-senha', [AuthController::class, 'resetPassword'])->name('password.update');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ── AVA ───────────────────────────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/cursos', [CursosAvaController::class, 'index'])->name('ava.cursos');
    Route::get('/dashboard/player/{slug}', [PlayerController::class, 'show'])->name('player');
    Route::post('/dashboard/player/{id}/concluir', [PlayerController::class, 'concluir'])->name('player.concluir');
    // Certificado da TURMA (Curso Livre Aprofundado, 20h): aprovação em todas as provas dos
    // painéis. Registrada ANTES de player.video ({slug}/{videoId}) para não ser capturada por ela.
    Route::get('/dashboard/player/{slug}/certificado-turma', [PlayerController::class, 'certificadoTurma'])->name('player.certificado.turma');
    Route::get('/dashboard/certificados', [CertificadosAvaController::class, 'index'])->name('ava.certificados');
    Route::get('/dashboard/perfil', [PerfilController::class, 'index'])->name('perfil');
    Route::post('/dashboard/perfil', [PerfilController::class, 'update'])->name('perfil.update');
    Route::get('/dashboard/modulares', [ModularStudyController::class, 'index'])->name('ava.modulares');
    Route::get('/dashboard/modulares/{slug}', [ModularStudyController::class, 'show'])->name('ava.modulares.show');
    Route::post('/dashboard/modulares/{id}/prova/resultado', [ModularStudyController::class, 'provaResultado'])->name('ava.modulares.prova')->whereNumber('id');

    // Route::get('/dashboard/player/{slug}',[PlayerController::class, 'show'])->name('player');
    Route::get('/dashboard/player/{slug}/{videoId}', [PlayerController::class, 'show'])->name('player.video');

    Route::post('/dashboard/player/{slug}/{videoId}/concluir', [PlayerController::class, 'concluir'])->name('player.concluir');

    Route::post('/dashboard/player/{slug}/material/{materialId}/registrar', [PlayerController::class, 'registrarMaterial'])->name('player.material.registrar');

    // Prova do painel (aba Prova do player do assinante). Autorização no controller:
    // matrícula checked na turma OU assinatura vigente.
    Route::post('/dashboard/player/{slug}/prova/{painelId}/resultado', [PlayerController::class, 'provaResultado'])->name('player.prova.resultado')->whereNumber('painelId');

    // Certificado do PAINEL (minissérie e Curso Modular, 12h): melhor nota >= 70% na prova.
    // Mesma autorização da prova; critérios revalidados no controller. Curso Livre não emite por painel.
    Route::get('/dashboard/player/{slug}/certificado/{painelId}', [PlayerController::class, 'certificado'])->name('player.certificado')->whereNumber('painelId');
});
Route::get('/busca', [SearchController::class, 'index'])->name('busca');
// Route::post('/funil/registrar', [FunnelController::class, 'registrar'])->name('funil.registrar');

Route::get('/comprarealizada', fn () => view('pages.compra-realizada'))->name('compra.realizada');
// ══════════════════════════════════════════════════════════════════════════
// ADMIN — middleware 'admin' bloqueia power < 13
// Rotas sensíveis adicionalmente protegidas por 'admin.can:gate_name'
// ══════════════════════════════════════════════════════════════════════════
Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin', 'admin.can:admin.blog'])->group(function () {

    // Gerador por IA
    Route::get('/blog/gerar', [BlogGeneratorController::class, 'form'])->name('blog.generate.form');
    Route::post('/blog/gerar', [BlogGeneratorController::class, 'gerar'])->name('blog.generate.run');

    // Posts
    Route::get('/blog/posts', [BlogPostController::class, 'index'])->name('blog.posts.index');
    Route::get('/blog/posts/criar', [BlogPostController::class, 'create'])->name('blog.posts.create');
    Route::post('/blog/posts', [BlogPostController::class, 'store'])->name('blog.posts.store');
    Route::get('/blog/posts/{post}/editar', [BlogPostController::class, 'edit'])->name('blog.posts.edit');
    Route::put('/blog/posts/{post}', [BlogPostController::class, 'update'])->name('blog.posts.update');
    Route::delete('/blog/posts/{post}', [BlogPostController::class, 'destroy'])->name('blog.posts.destroy');
    Route::get('/blog/posts/{post}/preview', [BlogPostController::class, 'preview'])->name('blog.posts.preview');

    // Categorias
    Route::get('/blog/categorias', [BlogCategoryController::class, 'index'])->name('blog.categories.index');
    Route::post('/blog/categorias', [BlogCategoryController::class, 'store'])->name('blog.categories.store');
    Route::put('/blog/categorias/{category}', [BlogCategoryController::class, 'update'])->name('blog.categories.update');
    Route::delete('/blog/categorias/{category}', [BlogCategoryController::class, 'destroy'])->name('blog.categories.destroy');

    // Tags
    Route::get('/blog/tags', [BlogTagController::class, 'index'])->name('blog.tags.index');
    Route::post('/blog/tags', [BlogTagController::class, 'store'])->name('blog.tags.store');
    Route::put('/blog/tags/{tag}', [BlogTagController::class, 'update'])->name('blog.tags.update');
    Route::delete('/blog/tags/{tag}', [BlogTagController::class, 'destroy'])->name('blog.tags.destroy');
});
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'admin'])
    ->group(function () {

        Route::get('/', fn () => redirect()->route('admin.dashboard'));
        // Proposta
        Route::get('/proposta', [PropostaController::class, 'form'])->name('proposta');
        Route::post('/proposta', [PropostaController::class, 'gerar'])->name('proposta.gerar');
        // ── Dashboard (todos os admins, dados filtrados no controller) ────
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

        // ── Busca global (dados filtrados no controller) ──────────────────
        Route::get('/busca', [AdminController::class, 'adminBusca'])->name('busca');

        // ── Alunos (super admin + comercial) ─────────────────────────────
        Route::get('/alunos', [AdminController::class, 'alunos'])->name('alunos');
        Route::get('/alunos/criar', [AdminController::class, 'alunoCreate'])->name('alunos.create');
        Route::post('/alunos', [AdminController::class, 'alunoStore'])->name('alunos.store');
        Route::get('/alunos/busca', [AdminController::class, 'alunosBusca'])->name('alunos.busca');
        Route::get('/alunos/{id}/editar', [AdminController::class, 'alunoEdit'])->name('alunos.edit');
        Route::put('/alunos/{id}', [AdminController::class, 'alunoUpdate'])->name('alunos.update');
        // ── Leads do Guia de Licitacoes ──────────────────────────────
        Route::get('/leads-guia', [LeadsGuiaController::class, 'index'])->name('leads-guia');
        Route::get('/leads-guia/exportar', [LeadsGuiaController::class, 'exportar'])->name('leads-guia.export');
        Route::post('/leads-guia/{id}/contatado', [LeadsGuiaController::class, 'toggleContatado'])->name('leads-guia.toggle');
        Route::post('/leads-guia/{id}/observacao', [LeadsGuiaController::class, 'salvarObservacao'])->name('leads-guia.note');

        // ── Matrículas (super admin + comercial) ──────────────────────────
        Route::get('/matriculas', [AdminController::class, 'matriculas'])->name('matriculas');
        Route::get('/matriculas/criar', [AdminController::class, 'matriculaCreate'])->name('matriculas.create');
        Route::post('/matriculas', [AdminController::class, 'matriculaStore'])->name('matriculas.store');
        Route::get('/matriculas/{id}/editar', [AdminController::class, 'matriculaEdit'])->name('matriculas.edit');
        Route::put('/matriculas/{id}', [AdminController::class, 'matriculaUpdate'])->name('matriculas.update');

        // ── Assinaturas (modalidade que libera TODOS os cursos) ──────────
        Route::get('/assinaturas', [SubscriptionController::class, 'index'])->name('assinaturas.index');
        Route::get('/assinaturas/criar', [SubscriptionController::class, 'create'])->name('assinaturas.create');
        Route::post('/assinaturas', [SubscriptionController::class, 'store'])->name('assinaturas.store');
        Route::get('/assinaturas/{id}/editar', [SubscriptionController::class, 'edit'])->name('assinaturas.edit');
        Route::put('/assinaturas/{id}', [SubscriptionController::class, 'update'])->name('assinaturas.update');
        Route::post('/assinaturas/{id}/cancelar', [SubscriptionController::class, 'cancel'])->name('assinaturas.cancel');
        Route::get('/assinaturas/{id}/acessos', [SubscriptionController::class, 'acessos'])->name('assinaturas.acessos');

        // ── Financeiro / Analytics / Relatórios — apenas super admin ─────
        Route::get('/financeiro', [AdminController::class, 'financeiro'])->name('financeiro')->middleware('admin.can:admin.financeiro');
        Route::get('/analytics', [AdminController::class, 'analytics'])->name('analytics')->middleware('admin.can:admin.analytics');
        Route::get('/relatorios', [AdminController::class, 'relatorios'])->name('relatorios')->middleware('admin.can:admin.relatorios');
        Route::get('/vendas', [AdminController::class, 'vendas'])->name('vendas')->middleware('admin.can:admin.financeiro');
        Route::get('/cupons', [AdminController::class, 'cupons'])->name('cupons')->middleware('admin.can:admin.financeiro');

        // ── Cursos / Materiais — apenas super admin ───────────────────────
        Route::get('/cursos', [AdminController::class, 'cursos'])->name('cursos')->middleware('admin.can:admin.cursos');
        Route::get('/cursos/criar', [AdminController::class, 'cursoCreate'])->name('cursos.create')->middleware('admin.can:admin.cursos');
        Route::post('/cursos', [AdminController::class, 'cursoStore'])->name('cursos.store')->middleware('admin.can:admin.cursos');
        Route::get('/cursos/{id}', [AdminController::class, 'cursoShow'])->name('cursos.show')->middleware('admin.can:admin.cursos');
        Route::get('/cursos/{id}/editar', [AdminController::class, 'cursoEdit'])->name('cursos.edit')->middleware('admin.can:admin.cursos');
        Route::put('/cursos/{id}', [AdminController::class, 'cursoUpdate'])->name('cursos.update')->middleware('admin.can:admin.cursos');

        Route::get('/cursos/{classeId}/panels/criar', [AdminController::class, 'panelCreate'])->name('panels.create')->middleware('admin.can:admin.cursos');
        Route::post('/cursos/{classeId}/panels', [AdminController::class, 'panelStore'])->name('panels.store')->middleware('admin.can:admin.cursos');
        Route::get('/panels/{id}/editar', [AdminController::class, 'panelEdit'])->name('panels.edit')->middleware('admin.can:admin.cursos');
        Route::put('/panels/{id}', [AdminController::class, 'panelUpdate'])->name('panels.update')->middleware('admin.can:admin.cursos');
        Route::post('/panels/{id}/prova/gerar', [\App\Http\Controllers\Admin\PanelProvaController::class, 'gerar'])->name('panels.prova.gerar')->middleware('admin.can:admin.cursos');
        Route::get('/panels/{panelId}/materiais/adicionar', [AdminController::class, 'materialParaPanel'])->name('panels.material.create')->middleware('admin.can:admin.cursos');
        Route::post('/panels/{panelId}/materiais', [AdminController::class, 'materialParaPanelStore'])->name('panels.material.store')->middleware('admin.can:admin.cursos');
        Route::put('/videos/{id}', [AdminController::class, 'videoUpdate'])->name('videos.update')->middleware('admin.can:admin.cursos');

        Route::get('/materiais', [AdminController::class, 'materiais'])->name('materiais')->middleware('admin.can:admin.cursos');
        Route::get('/materiais/criar', [AdminController::class, 'materialCreate'])->name('materiais.create')->middleware('admin.can:admin.cursos');
        Route::post('/materiais', [AdminController::class, 'materialStore'])->name('materiais.store')->middleware('admin.can:admin.cursos');
        Route::get('/materiais/{id}/editar', [AdminController::class, 'materialEdit'])->name('materiais.edit')->middleware('admin.can:admin.cursos');
        Route::put('/materiais/{id}', [AdminController::class, 'materialUpdate'])->name('materiais.update')->middleware('admin.can:admin.cursos');
        Route::delete('/materiais/{id}', [AdminController::class, 'materialDestroy'])->name('materiais.destroy')->middleware('admin.can:admin.cursos');
        Route::post('/materiais/{mId}/vincular/{pId}', [AdminController::class, 'materialVincular'])->name('materiais.vincular')->middleware('admin.can:admin.cursos');
        Route::delete('/materiais/{mId}/desvincular/{pId}', [AdminController::class, 'materialDesvincular'])->name('materiais.desvincular')->middleware('admin.can:admin.cursos');

        // ── Cursos Modulares (apostila PDF → curso) — apenas super admin ──
        Route::get('/cursos-modulares', [ModularCourseController::class, 'index'])->name('cursos-modulares')->middleware('admin.can:admin.cursos');
        Route::get('/cursos-modulares/criar', [ModularCourseController::class, 'create'])->name('cursos-modulares.create')->middleware('admin.can:admin.cursos');
        Route::post('/cursos-modulares', [ModularCourseController::class, 'store'])->name('cursos-modulares.store')->middleware('admin.can:admin.cursos');
        Route::get('/cursos-modulares/{id}', [ModularCourseController::class, 'show'])->name('cursos-modulares.show')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::get('/cursos-modulares/{id}/arquivo', [ModularCourseController::class, 'download'])->name('cursos-modulares.download')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::delete('/cursos-modulares/{id}', [ModularCourseController::class, 'destroy'])->name('cursos-modulares.destroy')->middleware('admin.can:admin.cursos')->whereNumber('id');

        // Cursos Modulares — geração (n8n) + gerência dos assets
        Route::post('/cursos-modulares/{id}/gerar', [ModularCourseController::class, 'gerar'])->name('cursos-modulares.gerar')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::post('/cursos-modulares/{id}/assets/{assetId}/aprovar', [ModularCourseController::class, 'assetApprove'])->name('cursos-modulares.assets.approve')->middleware('admin.can:admin.cursos')->whereNumber('id')->whereNumber('assetId');
        Route::post('/cursos-modulares/{id}/assets/{assetId}/reprovar', [ModularCourseController::class, 'assetReject'])->name('cursos-modulares.assets.reject')->middleware('admin.can:admin.cursos')->whereNumber('id')->whereNumber('assetId');
        Route::put('/cursos-modulares/{id}/assets/{assetId}', [ModularCourseController::class, 'assetUpdate'])->name('cursos-modulares.assets.update')->middleware('admin.can:admin.cursos')->whereNumber('id')->whereNumber('assetId');
        Route::delete('/cursos-modulares/{id}/assets/{assetId}', [ModularCourseController::class, 'assetDestroy'])->name('cursos-modulares.assets.destroy')->middleware('admin.can:admin.cursos')->whereNumber('id')->whereNumber('assetId');

        // Cursos Modulares — Media Kit (card + story) + gerar tudo
        Route::post('/cursos-modulares/{id}/media-kit/gerar', [ModularCourseController::class, 'gerarMediaKit'])->name('cursos-modulares.media.gerar')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::post('/cursos-modulares/{id}/gerar-tudo', [ModularCourseController::class, 'gerarTudo'])->name('cursos-modulares.gerar-tudo')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::post('/cursos-modulares/{id}/media/{assetId}/aprovar', [ModularCourseController::class, 'mediaApprove'])->name('cursos-modulares.media.approve')->middleware('admin.can:admin.cursos')->whereNumber('id')->whereNumber('assetId');
        Route::post('/cursos-modulares/{id}/media/{assetId}/reprovar', [ModularCourseController::class, 'mediaReject'])->name('cursos-modulares.media.reject')->middleware('admin.can:admin.cursos')->whereNumber('id')->whereNumber('assetId');
        Route::put('/cursos-modulares/{id}/media/{assetId}/legenda', [ModularCourseController::class, 'mediaUpdateCaption'])->name('cursos-modulares.media.caption')->middleware('admin.can:admin.cursos')->whereNumber('id')->whereNumber('assetId');
        Route::delete('/cursos-modulares/{id}/media/{assetId}', [ModularCourseController::class, 'mediaDestroy'])->name('cursos-modulares.media.destroy')->middleware('admin.can:admin.cursos')->whereNumber('id')->whereNumber('assetId');

        // Cursos Modulares — Podcast em áudio (Gemini TTS)
        Route::post('/cursos-modulares/{id}/podcast-audio/gerar', [ModularCourseController::class, 'gerarPodcastAudio'])->name('cursos-modulares.podcast.gerar')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::delete('/cursos-modulares/{id}/podcast-audio', [ModularCourseController::class, 'podcastAudioDestroy'])->name('cursos-modulares.podcast.destroy')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::post('/cursos-modulares/{id}/resumo-pdf/gerar', [CourseMaterialController::class, 'gerarResumoPdf'])->name('cursos-modulares.resumo-pdf.gerar')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::post('/cursos-modulares/{id}/cartoes/gerar', [CourseMaterialController::class, 'gerarCartoes'])->name('cursos-modulares.cartoes.gerar')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::post('/cursos-modulares/{id}/prova/gerar', [CourseMaterialController::class, 'gerarProva'])->name('cursos-modulares.prova.gerar')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::post('/cursos-modulares/{id}/ads/gerar', [AdCreativeController::class, 'gerarAds'])->name('cursos-modulares.ads.gerar')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::delete('/cursos-modulares/{id}/ads', [AdCreativeController::class, 'adDestroy'])->name('cursos-modulares.ads.destroy')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::post('/cursos-modulares/{id}/capa/gerar', [CourseCoverController::class, 'gerarCapa'])->name('cursos-modulares.capa.gerar')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::delete('/cursos-modulares/{id}/capa', [CourseCoverController::class, 'capaDestroy'])->name('cursos-modulares.capa.destroy')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::post('/cursos-modulares/{id}/video/gerar', [CourseVideoController::class, 'gerar'])->name('cursos-modulares.video.gerar')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::delete('/cursos-modulares/{id}/video/{videoId}', [CourseVideoController::class, 'videoDestroy'])->name('cursos-modulares.video.destroy')->middleware('admin.can:admin.cursos')->whereNumber('id')->whereNumber('videoId');
        Route::post('/cursos-modulares/{id}/matriculas', [ModularEnrollmentController::class, 'matricular'])->name('cursos-modulares.matriculas.store')->middleware('admin.can:admin.cursos')->whereNumber('id');
        Route::patch('/cursos-modulares/{id}/matriculas/{matricula}/cancelar', [ModularEnrollmentController::class, 'cancelar'])->name('cursos-modulares.matriculas.cancelar')->middleware('admin.can:admin.cursos')->whereNumber('id')->whereNumber('matricula');
        Route::delete('/cursos-modulares/{id}/materiais/{type}', [CourseMaterialController::class, 'materialDestroy'])->name('cursos-modulares.materiais.destroy')->middleware('admin.can:admin.cursos')->whereNumber('id');

        Route::get('/meu-link', [AdminController::class, 'meuLink'])->name('meu-link');

        // ── Sistema — apenas super admin ──────────────────────────────────
        Route::get('/referral', [AdminController::class, 'referralAnalytics'])
            ->name('referral')
            ->middleware('admin.can:admin.super');
        Route::get('/funil', [AdminController::class, 'funilAnalytics'])->name('funil')->middleware('admin.can:admin.super');

        Route::get('/certif', [AdminController::class, 'certif'])->name('certif');
        Route::get('/suporte', [AdminController::class, 'suporte'])->name('suporte');
        Route::get('/equipe', [AdminController::class, 'equipe'])->name('equipe')->middleware('admin.can:admin.equipe');
        Route::get('/permissoes', [AdminController::class, 'permissoes'])->name('permissoes')->middleware('admin.can:admin.permissoes');
        Route::get('/logs', [AdminController::class, 'logs'])->name('logs')->middleware('admin.can:admin.logs');
        Route::get('/integ', [AdminController::class, 'integ'])->name('integ')->middleware('admin.can:admin.integ');
        Route::get('/config', [AdminController::class, 'config'])->name('config')->middleware('admin.can:admin.config');
    });

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin', 'admin.can:admin.social'])->group(function () {

    // Conta conectada
    Route::get('social/conta', [SocialAccountController::class, 'index'])->name('social.accounts.index');
    Route::put('social/conta', [SocialAccountController::class, 'update'])->name('social.accounts.update');

    // Calendário editorial
    Route::get('social/calendario', [SocialPostController::class, 'calendar'])->name('social.calendar');

    // Geração com IA (dispara para o n8n)
    Route::post('social/gerar', [SocialGeneratorController::class, 'gerar'])->name('social.generate');

    // Fila de aprovação das artes geradas
    Route::get('social/aprovacao', [SocialArtReviewController::class, 'index'])->name('social.review.index');
    Route::post('social/aprovacao/{draft}/aprovar', [SocialArtReviewController::class, 'aprovar'])->name('social.review.aprovar');
    Route::post('social/aprovacao/{draft}/descartar', [SocialArtReviewController::class, 'descartar'])->name('social.review.descartar');
    Route::post('social/aprovacao/{draft}/reprovar', [SocialArtReviewController::class, 'reprovar'])->name('social.review.reprovar');

    // Posts
    Route::get('social/posts', [SocialPostController::class, 'index'])->name('social.posts.index');
    Route::get('social/posts/novo', [SocialPostController::class, 'create'])->name('social.posts.create');
    Route::post('social/posts', [SocialPostController::class, 'store'])->name('social.posts.store');
    Route::get('social/posts/{post}/editar', [SocialPostController::class, 'edit'])->name('social.posts.edit');
    Route::put('social/posts/{post}', [SocialPostController::class, 'update'])->name('social.posts.update');
    Route::delete('social/posts/{post}', [SocialPostController::class, 'destroy'])->name('social.posts.destroy');
    Route::delete('social/posts/{post}/media/{media}', [SocialPostController::class, 'destroyMedia'])->name('social.posts.media.destroy');
});

// ── Área do Assinante (assinatura ativa) ──────────────────────────────────
Route::middleware(['auth', 'subscriber'])->group(function () {
    Route::get('/assinante', [SubscriptionAreaController::class, 'home'])->name('assinante.home');
    Route::get('/assinante/certificados', [SubscriptionAreaController::class, 'certificados'])->name('assinante.certificados');
});
// Assinatura vencida/cancelada e sem minissérie comprada: só 'auth' (o controller trata os outros casos).
Route::get('/assinante/expirada', [SubscriptionAreaController::class, 'expirada'])->middleware('auth')->name('assinante.expirada');

// ── Gestão AMAI (master e pontos focais) — área separada do admin da Unyflex ──
// 'amai.papel' devolve página "indisponível" enquanto a tabela amai_vinculos não existir,
// e 404 para quem não tem vínculo ativo com o papel exigido.
Route::prefix('amai')->name('amai.')->middleware(['auth', 'amai.papel:master,ponto_focal'])->group(function () {
    Route::get('/', [\App\Http\Controllers\Amai\GestaoController::class, 'index'])->name('index');
    Route::get('/usuarios/novo', [\App\Http\Controllers\Amai\GestaoController::class, 'novoUsuario'])->name('usuarios.novo');
    Route::post('/usuarios', [\App\Http\Controllers\Amai\GestaoController::class, 'salvarUsuario'])->name('usuarios.salvar');
    Route::post('/usuarios/{id}/remover', [\App\Http\Controllers\Amai\GestaoController::class, 'removerUsuario'])->name('usuarios.remover')->whereNumber('id');
});
Route::prefix('amai')->name('amai.')->middleware(['auth', 'amai.papel:master'])->group(function () {
    Route::get('/usuarios/{id}/historico', [\App\Http\Controllers\Amai\GestaoController::class, 'historico'])->name('usuarios.historico')->whereNumber('id');
    Route::get('/focais', [\App\Http\Controllers\Amai\GestaoController::class, 'focais'])->name('focais');
    Route::post('/focais', [\App\Http\Controllers\Amai\GestaoController::class, 'salvarFocal'])->name('focais.salvar');
    Route::post('/focais/{id}/cota', [\App\Http\Controllers\Amai\GestaoController::class, 'cota'])->name('focais.cota')->whereNumber('id');
    Route::post('/focais/{id}/remover', [\App\Http\Controllers\Amai\GestaoController::class, 'removerFocal'])->name('focais.remover')->whereNumber('id');
});
