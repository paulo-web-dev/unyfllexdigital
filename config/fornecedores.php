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

    // Claude Platform (ClaudeService). Chamada direta à Messages API via Http (sem SDK).
    // Sem api_key: nada é chamado (o documento fica com erro "IA não configurada").
    'anthropic' => [
        'api_key' => env('FORNECEDORES_ANTHROPIC_API_KEY', ''),
        'url' => env('FORNECEDORES_ANTHROPIC_URL', 'https://api.anthropic.com/v1/messages'),
        'versao_api' => '2026-10-21',
        'model' => env('FORNECEDORES_ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
        'timeout' => (int) env('FORNECEDORES_ANTHROPIC_TIMEOUT', 180),
        'max_tokens' => (int) env('FORNECEDORES_ANTHROPIC_MAX_TOKENS', 16000),
        // low | medium | high — extração de ata é tarefa objetiva; medium equilibra custo e qualidade.
        'effort' => env('FORNECEDORES_ANTHROPIC_EFFORT', 'medium'),
        // Recusa do classificador de segurança → a API refaz no modelo de reserva: parâmetro "fallbacks": "default"
        // + header anthropic-beta: server-side-fallback-2026-07-01 (docs: build-with-claude/refusals-and-fallback).
        // Desligado por padrão: a doc (29/11/2026) não lista explicitamente o claude-sonnet-5-5 como suportado.
        'fallbacks' => (bool) env('FORNECEDORES_ANTHROPIC_FALLBACKS', false),
        // Preço em US$ por milhão de tokens, para o custo estimado em forn_execucoes (Sonnet 5.5: 2 / 10).
        'preco_entrada_milhao' => (float) env('FORNECEDORES_ANTHROPIC_PRECO_ENTRADA', 2.00),
        'preco_saida_milhao' => (float) env('FORNECEDORES_ANTHROPIC_PRECO_SAIDA', 10.00),
    ],

    // Atas com IA (Fase 3). O n8n (docs/fornecedores/n8n/atas-pncp.json) pede a fila, lista os
    // anexos no PNCP e pede ao Laravel para processar cada documento escolhido. O Laravel baixa
    // o PDF (só dos hosts abaixo), chama a IA e grava as participações (origem ata_ia).
    'atas' => [
        'webhook' => env('FORNECEDORES_N8N_WEBHOOK_ATAS', ''),
        'lote' => (int) env('FORNECEDORES_ATAS_LOTE', 5),               // contratações por rodada
        'max_documentos' => (int) env('FORNECEDORES_ATAS_MAX_DOCUMENTOS', 3), // por contratação
        'max_bytes' => (int) env('FORNECEDORES_ATAS_MAX_BYTES', 20 * 1024 * 1024),
        'max_tentativas' => 3,
        'reserva_minutos' => 90,
        'download_timeout' => 60,
        'hosts_permitidos' => ['pncp.gov.br', 'www.pncp.gov.br'],
        'url_arquivos' => 'https://pncp.gov.br/api/pncp/v1/orgaos/{cnpj}/compras/{ano}/{sequencial}/arquivos',
        // Arquivos guardados fora de public/ (download só pelo painel, admin/gestor).
        'pasta' => 'fornecedores/atas',
        // Seleção pelo TÍTULO do anexo, normalizado (sem acento, minúsculo, só letras/números).
        // Palavra inteira; terminando em * = prefixo (homolog* casa homologacao/homologado).
        // Excluir vence incluir. PDF ou .zip com PDFs (a IA lê PDF, inclusive escaneado).
        // Ajustado na investigação da Fase 3B (100 contratações PR/SC): quem traz perdedores são
        // "ata total/final/do processo", "ata de propostas", o processo da fase externa e as atas em .zip.
        'incluir' => ['ata', 'atas', 'sessao', 'julgamento', 'resultado*', 'habilit*', 'inabilit*', 'desclassific*',
            'classific*', 'disputa', 'lances', 'recurso*', 'decisao*', 'relatorio final', 'mapa de apuracao',
            'propostas', 'fase externa', 'processo administrativo', 'proc administrativo'],
        // Prioridade alta (lidos primeiro quando há mais candidatos que o limite por contratação).
        'fortes' => ['ata', 'atas', 'sessao', 'julgamento', 'habilit*', 'inabilit*', 'desclassific*', 'disputa',
            'lances', 'propostas', 'fase externa', 'processo administrativo', 'proc administrativo'],
        // Termo de homologação/adjudicação: só o vencedor em 5 de 5 casos da investigação. Entram
        // apenas com Configurações › "Incluir homologação e adjudicação" ligado.
        'incluir_homologacao' => ['homolog*', 'adjudic*'],
        // .zip: até N PDFs de dentro, somando no máximo max_bytes descompactados.
        'zip_max_pdfs' => 3,
        'excluir' => ['edital', 'termo de referencia', 'estudo tecnico*', 'minuta', 'formulario*', 'declarac*',
            'parecer', 'aviso*', 'publicac*', 'registro de preco*', 'arp', 'contrato', 'empenho', 'aditivo',
            'projeto basico', 'etp', 'dfd', 'impugnac*', 'esclarecimento*', 'errata', 'revogac*', 'anulac*'],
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

    // PDF das propostas (008). "gotenberg" = Chromium em contêiner (FORNECEDORES_GOTENBERG_URL, ex.: http://gotenberg:3000);
    // "navegador" = sem servidor de PDF: o botão abre a versão de impressão e a pessoa salva como PDF.
    // Driver gotenberg sem URL configurada também cai no modo navegador.
    'pdf' => [
        'driver' => env('FORNECEDORES_PDF_DRIVER', 'navegador'),
        'gotenberg_url' => env('FORNECEDORES_GOTENBERG_URL', ''),
        'timeout' => (int) env('FORNECEDORES_GOTENBERG_TIMEOUT', 60),
        // Acima disso o PDF é guardado, mas a falha é registrada (meta: caber no WhatsApp com folga).
        'max_bytes' => 3 * 1024 * 1024,
    ],

    // Pagamento das propostas pelo Asaas (009). Usa a MESMA chave/URL de config/asaas.php e o MESMO
    // webhook (POST /webhooks/asaas). Página pública /proposta/{token}/pagar: cobrança criada sob demanda.
    'pagamentos' => [
        // false (padrão): clientes CRIADOS por nós no Asaas ganham notificationDisabled=true (a comunicação é
        // do vendedor e da secretaria). Cliente que já existia no Asaas (ex.: compra de minissérie) não é alterado.
        'notificar_cliente' => (bool) env('FORNECEDORES_ASAAS_NOTIFICAR_CLIENTE', false),
        // Boleto vence em hoje + N dias úteis (pula fins de semana e os feriados abaixo), nunca depois do limite.
        'boleto_dias_uteis' => (int) env('FORNECEDORES_ASAAS_BOLETO_DIAS_UTEIS', 3),
        // Pix e cartão vencem amanhã (o Asaas exige dueDate). Limite de todo vencimento: a "última data de
        // venda" das Configurações › Propostas (padrão 19/01/2027).
        'pix_cartao_dias' => 1,
        // Feriados nacionais fixos (dd/mm), pulados na contagem de dias úteis.
        'feriados' => ['01/01', '21/04', '01/05', '07/09', '12/10', '02/11', '15/11', '20/11', '25/12'],
        'parcelas_max' => 10,
        // POST /proposta/{token}/pagar (limiter "proposta-pagar"): por IP/minuto e por token/hora.
        'limite_ip_minuto' => (int) env('FORNECEDORES_PAGAR_LIMITE_IP', 10),
        'limite_token_hora' => (int) env('FORNECEDORES_PAGAR_LIMITE_TOKEN', 20),
    ],

    'papeis' => [
        'admin' => 'Administrador',
        'gestor' => 'Gestor',
        'vendedor' => 'Vendedor',
    ],
];
