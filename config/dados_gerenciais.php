<?php

/*
|--------------------------------------------------------------------------
| Dados Gerenciais Unyflex Digital
|--------------------------------------------------------------------------
| Ambiente isolado (guard "dados", tabelas dg_*). Especificação em
| docs/dados-gerenciais/CONTEXTO_DADOS_GERENCIAIS.md.
|
| SEGREDOS: todos com default vazio. Sem valor configurado, o recurso
| falha fechado (callback responde 503; disparo ao n8n não acontece).
*/

return [

    // Subdomínio opcional (ex.: dados.unyflex.com.br). Vazio = prefixo /dados.
    'domain' => env('DADOS_DOMAIN') ?: null,

    // Prefixo usado quando não há domínio próprio.
    'prefix' => 'dados',

    'n8n' => [
        // Webhook do workflow docs/dados-gerenciais/n8n/coleta-municipio.json
        'webhook_coleta' => env('DADOS_N8N_WEBHOOK_COLETA', ''),
        // Webhook do workflow docs/dados-gerenciais/n8n/coleta-uf.json (coleta de mercado por UF).
        'webhook_coleta_uf' => env('DADOS_N8N_WEBHOOK_COLETA_UF', ''),
        // Valor do header X-Webhook-Secret (ida e volta). Vazio = tudo bloqueado.
        'secret' => env('DADOS_N8N_SECRET', ''),
        // Base pública que o n8n consegue alcançar (local: URL de túnel). Vazio = APP_URL.
        'callback_base' => env('DADOS_CALLBACK_URL', ''),
        'timeout' => (int) env('DADOS_N8N_TIMEOUT', 20),
        // Callbacks por minuto (limiter "dg-n8n", chave = hash do segredo).
        'rate_limit' => (int) env('DADOS_N8N_RATE_LIMIT', 600),
    ],

    // Claude Platform — Fase 2 (classificação dos ambíguos). Sem api_key: nada é chamado.
    'anthropic' => [
        'api_key' => env('DADOS_ANTHROPIC_API_KEY', ''),
        'url' => env('DADOS_ANTHROPIC_URL', 'https://api.anthropic.com/v1/messages'),
        'model' => env('DADOS_ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
        'timeout' => (int) env('DADOS_ANTHROPIC_TIMEOUT', 120),
        // US$ por milhão de tokens, para o custo estimado em dg_execucoes (Sonnet 5.5: 2 / 10).
        'preco_entrada_milhao' => (float) env('DADOS_ANTHROPIC_PRECO_ENTRADA', 2.00),
        'preco_saida_milhao' => (float) env('DADOS_ANTHROPIC_PRECO_SAIDA', 10.00),
    ],

    'pncp' => [
        'url_consulta' => 'https://pncp.gov.br/api/consulta/v1',
        'url_pncp' => 'https://pncp.gov.br/api/pncp/v1',

        // Domínio "Modalidade de Contratação" (Manual PNCP API de Consultas v1.0, §5.2).
        // A coleta anual percorre TODAS (a API exige a modalidade).
        'modalidades' => [
            1 => 'Leilão - Eletrônico',
            2 => 'Diálogo Competitivo',
            3 => 'Concurso',
            4 => 'Concorrência - Eletrônica',
            5 => 'Concorrência - Presencial',
            6 => 'Pregão - Eletrônico',
            7 => 'Pregão - Presencial',
            8 => 'Dispensa de Licitação',
            9 => 'Inexigibilidade',
            10 => 'Manifestação de Interesse',
            11 => 'Pré-qualificação',
            12 => 'Credenciamento',
            13 => 'Leilão - Presencial',
        ],

        // /v1/contratacoes/publicacao aceita no máximo 50 (51 = HTTP 400, testado em 02/12/2026).
        // 20 mantém o callback pequeno (cada contratação vai com itens e resultados).
        'tamanho_pagina_contratacoes' => 20,
        // /v1/contratos aceita até 500.
        'tamanho_pagina_contratos' => 100,

        // Etapa de contratos: ano inteiro + N primeiros meses do ano seguinte (contrato de
        // dezembro costuma ser publicado em janeiro). Decisão 12.1 do CONTEXTO.
        'contratos_meses_extra' => (int) env('DADOS_CONTRATOS_MESES_EXTRA', 3),
        // Tempo médio de /v1/contratos por órgão por mês (medido: ~35 s). Só para a estimativa na tela.
        'segundos_por_mes_orgao' => 35,

        // Tabela de domínio /v1/tipos-contratos: 7 = "Empenho" (confirmado em 02/12/2026).
        'tipo_contrato_empenho' => 7,

        // Só órgãos destas esferas entram (M = municipal). Unidades estaduais/federais situadas no
        // município (ex.: campus de universidade federal) aparecem na busca por codigoMunicipioIbge
        // e são descartadas (contadas em dg_coletas.contadores).
        'esferas' => ['M'],

        // Pausa entre chamadas ao PNCP no workflow (ms).
        'pausa_ms' => 250,

        // Links públicos do portal (CONFIRMAR no navegador: o portal responde 200 para qualquer endereço).
        'link_contratacao' => 'https://pncp.gov.br/app/editais/{cnpj}/{ano}/{sequencial}',
        'link_contrato' => 'https://pncp.gov.br/app/contratos/{cnpj}/{ano}/{sequencial}',
    ],

    // API de localidades do IBGE (comando dados:importar-municipios).
    'ibge' => [
        'url_municipios' => 'https://servicodados.ibge.gov.br/api/v1/localidades/estados/{uf}/municipios',
        'timeout' => 30,
    ],

    // Fila das coletas em lote (Fase 1.1). O dados:fila (agendador, a cada minuto) e os callbacks
    // do n8n preenchem as vagas; a concorrência é GLOBAL (todos os lotes juntos).
    'fila' => [
        'concorrencia' => (int) env('DADOS_COLETA_CONCORRENCIA', 2),
        'concorrencia_maxima' => 3,
        // 429 do PNCP: N respostas na janela → concorrência cai para 1; volta sozinha depois de
        // X minutos sem nenhum 429 (também há o botão "Voltar para N").
        'limite_429' => (int) env('DADOS_COLETA_429_LIMITE', 3),
        'janela_429_minutos' => (int) env('DADOS_COLETA_429_JANELA_MIN', 10),
        'volta_429_minutos' => (int) env('DADOS_COLETA_429_VOLTA_MIN', 120),
        // Reenvio automático das coletas de lote com erro (a partir do cursor): intervalo antes de
        // cada tentativa. Depois da última, a coleta fica "falhou" e a fila segue.
        'reenvio_minutos' => array_values(array_filter(array_map('intval', explode(',', (string) env('DADOS_COLETA_REENVIO_MIN', '15,60,180'))))),
        // Estimativa do tempo de uma coleta antes de o lote ter coletas concluídas (segundos).
        'estimativa_municipio_segundos' => 3600,
        // Janela diária (horário de Brasília, "HH:MM-HH:MM"; vazio desliga) em que a fila NÃO despacha
        // partes novas — as que estão rodando continuam. Padrão: 05:30–08:00, porque as buscas
        // recorrentes do Fornecedores consultam o PNCP às 6h.
        'pausa' => (string) env('DADOS_COLETA_PAUSA', '05:30-08:00'),
        // Tela do lote: aviso se o dados:fila (agendador) não completou uma volta há mais que isto.
        'alerta_sem_volta_minutos' => (int) env('DADOS_FILA_ALERTA_MIN', 5),
    ],

    // Espaço em disco (DiscoService): criar/retomar lote e despachar parte nova exigem espaço livre
    // acima dos DOIS mínimos. O caminho precisa estar no mesmo disco do datadir do MySQL.
    'disco' => [
        'verificar' => filter_var(env('DADOS_DISCO_VERIFICAR', true), FILTER_VALIDATE_BOOL),
        'caminho' => env('DADOS_DISCO_CAMINHO') ?: null,
        'minimo_percentual' => (float) env('DADOS_DISCO_MIN_PCT', 15),
        'minimo_gb' => (float) env('DADOS_DISCO_MIN_GB', 5),
    ],

    // Coleta de mercado por UF (modo "mercado"): só dispensa e inexigibilidade, mês a mês, sem contratos.
    'mercado' => [
        'modalidades' => [8, 9],
        // /v1/contratacoes/publicacao: o tempo da página não depende do tamanho (~36 s com 10 ou 50).
        'tamanho_pagina' => 50,
        // Estimativa de uma parte (um mês de uma UF), medida em 03/12/2026: ~2,5 h.
        'segundos_por_parte' => 9000,
        // Recálculo no fim de cada parte: tempo máximo por chamada do n8n (o n8n repete até zerar).
        'recalculo_segundos_por_chamada' => 25,
    ],

    // Coleta "em_andamento" sem lote há mais que isto aparece como travada.
    'coleta_travada_minutos' => 30,

    // O PNCP começou a operar em 2021.
    'ano_minimo' => 2021,

    // UFs atendidas (filtros e importação padrão).
    'ufs' => ['PR', 'SC'],

    'categorias' => [
        'capacitacao' => 'Capacitação',
        'consultoria' => 'Consultoria',
        'outros' => 'Outros',
    ],

    'papeis' => [
        'admin' => 'Administrador',
        'gestor' => 'Gestor',
        'consulta' => 'Consulta',
    ],
];
