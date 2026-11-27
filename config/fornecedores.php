<?php

/*
|--------------------------------------------------------------------------
| Fornecedores Unyflex Digital
|--------------------------------------------------------------------------
| Ambiente isolado (guard próprio, tabelas forn_*). Especificação em
| docs/fornecedores/CONTEXTO_FORNECEDORES.md.
|
| SEGREDOS: todos com default vazio. Sem valor configurado, o recurso
| falha fechado (callback responde 503; disparo ao n8n não acontece).
*/

return [

    // Subdomínio opcional (ex.: fornecedores.unyflex.com.br). Vazio = prefixo /fornecedores.
    'domain' => env('FORNECEDORES_DOMAIN') ?: null,

    // Prefixo usado quando não há domínio próprio.
    'prefix' => 'fornecedores',

    'n8n' => [
        // Webhook do workflow docs/fornecedores/n8n/busca-pncp.json
        'webhook_busca_pncp' => env('FORNECEDORES_N8N_WEBHOOK_BUSCA', ''),
        // Valor do header X-Webhook-Secret (ida e volta). Vazio = tudo bloqueado.
        'secret' => env('FORNECEDORES_N8N_SECRET', ''),
        // Base pública que o n8n consegue alcançar (local: URL de túnel). Vazio = APP_URL.
        'callback_base' => env('FORNECEDORES_CALLBACK_URL', ''),
        'timeout' => (int) env('FORNECEDORES_N8N_TIMEOUT', 20),
        // Callbacks por minuto (limiter "forn-n8n", chave = hash do segredo).
        'rate_limit' => (int) env('FORNECEDORES_N8N_RATE_LIMIT', 600),
    ],

    // Enriquecimento de CNPJ (Fase 2). O n8n lê provedor, URL e intervalo daqui, via
    // GET /api/n8n/fornecedores/enriquecimento/pendentes — fonte única da configuração.
    'cnpj' => [
        'webhook' => env('FORNECEDORES_N8N_WEBHOOK_ENRIQUECIMENTO', ''),
        'provedor' => env('FORNECEDORES_CNPJ_PROVEDOR', 'brasilapi'), // brasilapi | cnpja
        'urls' => [
            'brasilapi' => env('FORNECEDORES_CNPJ_URL_BRASILAPI', 'https://brasilapi.com.br/api/cnpj/v1/{cnpj}'),
            'cnpja' => env('FORNECEDORES_CNPJ_URL_CNPJA', 'https://open.cnpja.com/office/{cnpj}'),
        ],
        'intervalo_ms' => (int) env('FORNECEDORES_CNPJ_INTERVALO_MS', 1500),
        // Piso por provedor: a CNPJá aberta permite ~5 consultas/min.
        'intervalo_minimo_ms' => ['brasilapi' => 0, 'cnpja' => 12000],
        'lote' => (int) env('FORNECEDORES_CNPJ_LOTE', 50),
        'max_tentativas' => 3,
        // Reserva "processando" sem retorno há mais que isto volta para a fila.
        'reserva_minutos' => 30,
    ],

    // Claude Platform (uso a partir da Fase 2/3 — ClaudeService).
    'anthropic' => [
        'api_key' => env('FORNECEDORES_ANTHROPIC_API_KEY', ''),
        'model' => env('FORNECEDORES_ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
        'timeout' => (int) env('FORNECEDORES_ANTHROPIC_TIMEOUT', 120),
        // Preço em US$ por milhão de tokens, para o custo estimado em forn_execucoes.
        'preco_entrada_milhao' => (float) env('FORNECEDORES_ANTHROPIC_PRECO_ENTRADA', 3.00),
        'preco_saida_milhao' => (float) env('FORNECEDORES_ANTHROPIC_PRECO_SAIDA', 15.00),
    ],

    'pncp' => [
        // Domínio "Modalidade de Contratação" — Manual PNCP API de Consultas v1.0, §5.2.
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
        // A API exige modalidade; busca "sem modalidade" percorre estas (as que têm disputa).
        'modalidades_padrao' => [4, 5, 6, 7, 8],
        // Período máximo de uma busca, em dias.
        'periodo_max_dias' => 90,
    ],

    // Busca "em_andamento" sem lote há mais que isto aparece como travada.
    'busca_travada_minutos' => 30,

    'papeis' => [
        'admin' => 'Administrador',
        'gestor' => 'Gestor',
        'vendedor' => 'Vendedor',
    ],
];
