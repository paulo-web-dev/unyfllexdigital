<?php

return [
    'api_key'       => env('ASAAS_API_KEY', ''),
    'base_url'      => env('ASAAS_BASE_URL', 'https://sandbox.asaas.com/api'),
    // ASAAS_WEBHOOK_TOKEN_V2 tem prioridade: em produção o container foi criado com ASAAS_WEBHOOK_TOKEN
    // vazio no ambiente, e variável de ambiente do container vence o .env (não dá para corrigir pelo .env).
    'webhook_token' => env('ASAAS_WEBHOOK_TOKEN_V2') ?: env('ASAAS_WEBHOOK_TOKEN'),
];
