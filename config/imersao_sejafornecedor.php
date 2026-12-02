<?php

/*
|--------------------------------------------------------------------------
| Imersão "Seja Fornecedor para o Poder Público" — fonte única de conteúdo
|--------------------------------------------------------------------------
| Compartilhado pela LP (/sejafornecedor) e pelo Gerador de Propostas do painel Fornecedores.
| Os fatos vêm de docs/fornecedores/FATOS_IMERSAO_SEJAFORNECEDOR.md: se algum dado mudar,
| atualize o FATOS primeiro e depois este arquivo.
|
| "comercial" são os PADRÕES do gerador de propostas. O admin pode sobrescrever esses
| valores em Configurações › Propostas (forn_config, chave "propostas"); veja
| ConfigService::comercial(). Uma proposta já gerada guarda tudo no próprio snapshot e
| nunca muda quando este arquivo (ou as Configurações) mudar.
|
| Sem env() aqui: nada deste arquivo depende do ambiente.
| Depois de alterar em produção: php artisan config:cache.
*/

return [

    'nome' => 'Imersão Seja Fornecedor',
    'titulo' => 'Seja Fornecedor para o Poder Público',

    // ------------------------------------------------------------------ evento
    'evento' => [
        'inicio' => '2027-01-20T09:00:00-03:00',
        'datas_curtas' => '20 e 21/01/2027',
        'datas_extenso' => '20 e 21 de janeiro de 2027',
        'datas' => '20 e 21 de janeiro',
        'dias_semana' => 'quarta e quinta-feira',
        'dia1' => ['rotulo' => 'Dia 1 · Quarta-feira', 'curto' => 'Dia 1 · quarta-feira', 'data' => '20 de janeiro', 'tema' => 'Entrando no mercado governamental'],
        'dia2' => ['rotulo' => 'Dia 2 · Quinta-feira', 'curto' => 'Dia 2 · quinta-feira', 'data' => '21 de janeiro', 'tema' => 'Como participar e vencer'],
        'horario' => '9h às 17h',
        'almoco' => 'almoço livre das 12h às 14h',
        'almoco_intervalo' => 'intervalo de almoço das 12h às 14h',
        'horario_completo' => '9h às 17h, almoço livre das 12h às 14h',
        'carga_horaria' => 16,
        'cidade' => 'Curitiba',
        'uf' => 'PR',
        'local_nome' => 'Sede Unyflex',
        'endereco' => 'Rua Voluntários da Pátria, 547 · Centro · Curitiba/PR',
        'endereco_texto' => 'Rua Voluntários da Pátria, 547, Centro, Curitiba/PR',
        'estacionamento' => 'Não temos estacionamento no local. O acesso por Uber ou táxi é fácil: a sede fica no centro de Curitiba.',
        'vagas' => 80,
        'ultima_data_venda' => '2027-01-19',
    ],

    // ------------------------------------------------------------------ incluso (página "A imersão" da proposta)
    'incluso' => [
        ['titulo' => '16 horas de imersão presencial', 'texto' => 'com aula prática e casos reais'],
        ['titulo' => 'Consultoria individual de 1 hora', 'texto' => 'para a empresa, com o especialista escolhido'],
        ['titulo' => 'Simulação de pregão eletrônico', 'texto' => 'ao vivo, demonstrada no telão'],
        ['titulo' => 'Materiais práticos e checklists', 'texto' => 'de documentação e proposta'],
        ['titulo' => 'Coffee break', 'texto' => 'pela manhã e à tarde, nos dois dias'],
        ['titulo' => 'Coquetel de encerramento', 'texto' => 'com networking entre empresários'],
        ['titulo' => 'Certificado de extensão universitária', 'texto' => 'de 16 horas, instituição credenciada pelo MEC'],
        ['titulo' => 'Gravação das aulas', 'texto' => 'para quem precisar rever ou faltar a um dos dias'],
    ],

    // ------------------------------------------------------------------ programação (6 módulos)
    'programacao' => [
        'dia1' => [
            ['hora' => '09h00', 'tipo' => 'modulo', 'titulo' => 'Módulo 1 · Como o Governo compra', 'texto' => 'A lógica da Lei nº 14.133/2021, quem compra dentro dos órgãos, as modalidades e as oportunidades reservadas a micro e pequenas empresas.'],
            ['hora' => 'manhã', 'tipo' => 'intervalo', 'titulo' => 'Coffee break'],
            ['hora' => '', 'tipo' => 'modulo', 'titulo' => 'Módulo 2 · Encontrando oportunidades', 'texto' => 'Onde procurar editais, como ler os requisitos, identificar riscos e avaliar a viabilidade antes de participar.'],
            ['hora' => '12h00', 'tipo' => 'intervalo', 'titulo' => 'Intervalo de almoço (livre)'],
            ['hora' => '14h00', 'tipo' => 'modulo', 'titulo' => 'Módulo 3 · Credenciamento e sistemas oficiais', 'texto' => 'Oficina no Compras.gov.br: credenciamento, cadastro da empresa e documentação, com demonstração de tela.'],
            ['hora' => 'tarde', 'tipo' => 'intervalo', 'titulo' => 'Coffee break'],
        ],
        'dia2' => [
            ['hora' => '09h00', 'tipo' => 'modulo', 'titulo' => 'Módulo 4 · Construção da proposta', 'texto' => 'Documentação exigida, formação de preço, competitividade e os erros que eliminam fornecedores antes da disputa.'],
            ['hora' => 'manhã', 'tipo' => 'intervalo', 'titulo' => 'Coffee break'],
            ['hora' => '', 'tipo' => 'modulo', 'titulo' => 'Módulo 5 · Pregão e dispensa eletrônica', 'texto' => 'Disputa, envio de propostas, fase de lances e estratégia, com simulação de pregão eletrônico ao vivo.'],
            ['hora' => '12h00', 'tipo' => 'intervalo', 'titulo' => 'Intervalo de almoço (livre)'],
            ['hora' => '14h00', 'tipo' => 'modulo', 'titulo' => 'Módulo 6 · Habilitação e contrato', 'texto' => 'Certidões, regularidade fiscal, habilitação, execução contratual e relacionamento com o órgão.'],
            ['hora' => '17h00', 'tipo' => 'coquetel', 'titulo' => 'Coquetel de encerramento e networking', 'texto' => 'Com professores, especialistas e empresários da turma.'],
        ],
        'nota' => 'Ao final, sua empresa sai cadastrada e orientada no Compras.gov.br. Horários dos módulos podem ser ajustados pela coordenação.',
    ],

    // ------------------------------------------------------------------ consultoria
    'consultoria' => [
        'duracao' => '1 hora por empresa',
        'prazo_dias' => 60,
        'prazo' => 'até 60 dias depois do evento, ou antes, se você já tiver uma licitação em vista',
        'formato' => 'presencial ou online',
        'analise' => [
            'O que a empresa vende e quais órgãos compram isso',
            'Em quais portais e modalidades procurar primeiro',
            'O que falta na documentação para ser habilitada',
            'Por qual oportunidade faz sentido começar',
        ],
        'como' => [
            ['titulo' => '60 dias', 'texto' => 'para agendar depois do evento, ou antes, se a empresa já tiver uma licitação em vista'],
            ['titulo' => 'Presencial ou online', 'texto' => 'na sede da Unyflex ou por videochamada, agendada com a nossa secretaria'],
            ['titulo' => '1 hora por empresa', 'texto' => 'com o especialista que a empresa escolher entre professores e mentores'],
        ],
    ],

    // ------------------------------------------------------------------ pessoas
    // Fotos em public/lp/sejafornecedor/img/pessoas (LP) e public/fornecedores/proposta/img/pessoas (PDF, JPEG).
    'professores' => [
        'rafael' => [
            'nome' => 'Rafael Costa',
            'foto' => 'prof-rafael',
            'cargo' => 'Procurador-Chefe da Procuradoria Consultiva de Obras e Serviços de Engenharia · PGE/PR',
            'cargo_lp' => 'Procurador-Chefe da Procuradoria Consultiva de Obras e Serviços de Engenharia, PGE/PR',
            'resumo' => 'Procurador-Chefe na PGE/PR, obras e engenharia',
            'cv_lp' => 'Há mais de oito anos na PGE/PR. Doutorando e Mestre em Direito pela UFPR. Presidiu os grupos que elaboraram o regulamento paranaense da Lei nº 14.133/2021 para obras, serviços de engenharia e convênios, e é membro da comissão de padronização de minutas de editais da PGE/PR. Autor pela Editora Fórum.',
            'cv' => 'Há mais de oito anos na Procuradoria-Geral do Estado do Paraná. Doutorando e Mestre em Direito pela UFPR, especialista em Direito Administrativo pela PUC Minas e bacharel pela UFMG. Presidiu os grupos que elaboraram o regulamento paranaense da Lei nº 14.133/2021 para obras, serviços de engenharia, convênios e termos de cooperação, e é membro fixo da comissão de padronização de minutas de editais da PGE/PR. Autor de "Convênios Administrativos" e coautor de "Contrato Público Built to Suit" (Editora Fórum).',
            'tags' => ['Lei 14.133/2021', 'Obras e engenharia', 'Editais'],
            'rotulo' => 'Professor',
        ],
        'jose_augusto' => [
            'nome' => 'José Augusto',
            'foto' => 'prof-jose-augusto',
            'cargo' => 'Procurador da Câmara Municipal de Curitiba',
            'cargo_lp' => 'Procurador da Câmara Municipal de Curitiba',
            'resumo' => 'Procurador da Câmara Municipal de Curitiba',
            'cv_lp' => 'Atua na área de licitações e contratos administrativos. Pós-graduado em Direito Público, Direito do Trabalho e Direito Previdenciário pela Universidade Anhanguera-Uniderp, com graduação em Direito pela Universidade de Cuiabá.',
            'cv' => 'Atua na área de licitações e contratos administrativos. Pós-graduado em Direito Público, Direito do Trabalho e Direito Previdenciário pela Universidade Anhanguera-Uniderp, com graduação em Direito pela Universidade de Cuiabá.',
            'tags' => ['Licitações', 'Contratos administrativos', 'Poder Legislativo'],
            'rotulo' => 'Professor',
        ],
        'gabriela' => [
            'nome' => 'Gabriela Lira',
            'foto' => 'prof-gabriela',
            'cargo' => 'Consultora Jurídica e Parecerista',
            'cargo_lp' => 'Consultora Jurídica e Parecerista',
            'resumo' => 'Consultora jurídica e parecerista, ex-Procuradora do Estado do Acre',
            'cv_lp' => 'Mestre em Governança e Planejamento Público (UTFPR), especialista em Direito Constitucional e Tributário, com experiência em licitações, contratos e atuação como Procuradora do Estado do Acre.',
            'cv' => 'Mestre em Governança e Planejamento Público pela UTFPR e especialista em Direito Constitucional e Tributário, com experiência em licitações e contratos e atuação como Procuradora do Estado do Acre.',
            'tags' => ['Governança pública', 'Pareceres', 'Contratos'],
            'rotulo' => 'Professora',
        ],
    ],

    // Mentores da consultoria. Na LP, Gabriela Lira também aparece aqui (4 cards, decisão de 01/12/2026);
    // na proposta, a lista de especialistas = 3 professores + os mentores com 'proposta' => true.
    'mentores' => [
        'vicente' => [
            'nome' => 'Vicente Natalino Silva',
            'nome_completo' => 'Vicente Natalino Silva',
            'foto' => 'mentor-vicente',
            'area' => 'Licitações e compliance',
            'resumo' => 'Advogado, mais de 20 anos em licitações e contratos',
            'cv_lp' => 'Advogado especialista em licitações e contratos administrativos, com mais de 20 anos de experiência em órgãos públicos e empresas privadas. Docente da Unyflex e da pós-graduação da Faculdade Unypública.',
            'proposta' => true,
        ],
        'fernanda' => [
            'nome' => 'Fernanda Cersósimo',
            'nome_completo' => 'Fernanda Sibeli Sotelo Teixeira Cersósimo',
            'foto' => 'mentor-fernanda',
            'area' => 'Regulamentos e processos',
            'resumo' => 'Advogada, credenciada no Sebrae/MS em compras',
            'cv_lp' => 'Advogada, mestranda em Administração Pública pela UFGD e especialista em licitações e contratos. Autora de regulamentos da Nova Lei de Licitações e credenciada no Sebrae/MS para consultoria em compras.',
            'proposta' => true,
        ],
        'gabriela' => [
            'nome' => 'Gabriela Lira',
            'nome_completo' => 'Gabriela Lira',
            'foto' => 'mentor-gabriela',
            'area' => 'Licitações e contratos',
            'resumo' => 'Consultora jurídica e parecerista, ex-Procuradora do Estado do Acre',
            'cv_lp' => 'Consultora jurídica e parecerista. Mestre em Governança e Planejamento Público (UTFPR), com experiência em licitações e contratos e atuação como Procuradora do Estado do Acre.',
            'proposta' => false, // na proposta ela já entra pela lista de professores
        ],
        'giovani' => [
            'nome' => 'Giovani Piovan',
            'nome_completo' => 'Giovani Piovan',
            'foto' => 'mentor-giovani',
            'area' => 'Pregão e Compras.gov.br',
            'resumo' => 'Agente de Contratação e Pregoeiro municipal',
            'cv_lp' => 'Agente de Contratação e Pregoeiro da Prefeitura de Formosa do Oeste (PR). MBA em Licitações e Contratos (Lei 14.133/2021), com prática diária de pregão eletrônico no Compras.gov.br.',
            'proposta' => true,
        ],
    ],

    // ------------------------------------------------------------------ prova
    'prova' => [
        'servidores' => '+40 mil',
        'servidores_texto' => 'servidores públicos capacitados',
        'municipios' => '+600',
        'municipios_texto' => 'municípios atendidos pela Unyflex',
        'mec' => 'Faculdade Unypública, instituição credenciada',
    ],

    // ------------------------------------------------------------------ regras
    'regras' => [
        'cancelamento' => 'Reembolso integral até 7 dias antes do evento; depois disso, reembolso de 30% do valor.',
        'transferencia' => 'A vaga pode ser transferida para outra pessoa da empresa.',
        'ausencia' => 'Quem não comparecer pode participar da próxima edição sem custo.',
        'vaga_garantida' => 'A vaga fica garantida com a assinatura do contrato e o pagamento da inscrição.',
    ],

    // ------------------------------------------------------------------ comercial (padrões do gerador de propostas)
    // Valores em reais. Tabela: preço do PACOTE por número de participantes; 3 e 4 interpolam entre 2 e 5;
    // de 6 em diante, o pacote de 5 + 'pessoa_extra' por participante. O preço por pessoa nunca sobe.
    'comercial' => [
        'tabela' => [1 => 1490.00, 2 => 2190.00, 5 => 3990.00],
        'pessoa_extra' => 798.00,
        'pix_percentual' => 10,
        'pix_acumula_desconto' => true, // false: Pix só quando não houver desconto do vendedor
        'parcelas' => 10,
        'desconto_max_vendedor' => 20,
        'desconto_max_gestor' => 20,
        'validade_dias' => 7,
        'ultima_data_venda' => '2027-01-19',
        'meta_total' => 60,
        'meta_por_vendedor' => 20,
        'vagas' => 80,
        'comissao_percentual' => 5,
        'bonus_valor' => 2000.00,
        'bonus_acima_de' => 50000.00,
        'formas_pagamento' => ['pix' => 'Pix', 'cartao' => 'Cartão de crédito', 'boleto' => 'Boleto ou depósito'],
    ],
];
