# Fornecedores Unyflex Digital — Contexto do projeto

> Documento de contexto do ambiente **Fornecedores Unyflex Digital**, construído dentro do monolito Unyflex Digital.
> Complementa `PROJETO-COMPLETO.md` e `CLAUDE.md`. Em caso de conflito sobre convenções do repositório, valem esses dois.
> Versão 2 · 27/11/2026 · Responsável: Paulo Orfanelli (Diretor de Tecnologia e Crescimento)

---

## 1. Objetivo

A Unyflex vai lançar um **curso/treinamento para fornecedores do poder público**. O ambiente Fornecedores serve para:

1. **Encontrar empresas que participam de licitações**, via API pública do PNCP e leitura de atas;
2. **Transformar essas empresas em leads**, com enriquecimento e score;
3. **Operar o comercial**: CRM, funil, rotas de ligação por vendedor, registro de atividades;
4. **Monitorar as automações**: execuções do n8n e chamadas à IA (Claude Platform), com custo e erros.

Públicos-alvo, por prioridade:

1. Empresas **inabilitadas, desclassificadas ou que perderam** licitações recentes (lead mais quente);
2. Empresas que participam muito e ganham pouco;
3. Empresas com CNAE compatível na região que nunca participaram ("Seja fornecedor").

---

## 2. Ambiente separado dentro do monolito

Mesmo repositório e mesmo deploy da Unyflex Digital, mas **isolado**: o código não toca nas tabelas legadas nem no admin atual.

| Item | Decisão |
|---|---|
| URL | Prefixo `/fornecedores` (permitir `FORNECEDORES_DOMAIN` para virar subdomínio depois) |
| Autenticação | **Guard próprio `fornecedores`**, com tabela própria `forn_usuarios`. Não usa `users.power`, porque `users` é compartilhada com unyflex.com.br |
| Papéis | `admin` (tudo), `gestor` (CRM de todos, relatórios, sem configurações), `vendedor` (só os próprios leads e rotas) |
| Layout | `resources/views/layouts/fornecedores.blade.php`, com identidade **dourada** (seção 3) |
| Código | `App\Http\Controllers\Fornecedores\*`, `App\Services\Fornecedores\*`, `App\Models\Fornecedores\*`, `App\Http\Middleware\Fornecedores\*` |
| Views | `resources/views/fornecedores/**` |
| Assets | `public/css/fornecedores/*.css`, `public/js/fornecedores/*.js` (sem Vite; CDNs com versão fixa) |
| Config | `config/fornecedores.php` |
| Banco | Prefixo **`forn_`** em todas as tabelas. DDL em `database/fornecedores/*.sql` com `CREATE TABLE IF NOT EXISTS`, rodado à mão (padrão do projeto) |
| Callbacks | `routes/api.php`, grupo `/api/n8n/fornecedores/*`, header `X-Webhook-Secret` com `hash_equals` e **falha fechado se o segredo estiver vazio** |

### Regras herdadas do projeto (obrigatórias)

- O banco do `.env` é **produção**. Nunca rodar `php artisan test`, `migrate` ou seeds contra ele. Os SQL são entregues como arquivo, e o Paulo roda manualmente.
- Não usar migration. Não alterar tabelas legadas.
- Não crescer o `AdminController`. Controllers finos e regra de negócio em Services.
- Não há filas nem jobs no projeto hoje (seção 9).
- O deploy é feito com o ZIP da main + rsync, sem `git pull` e sem `docker compose up --force-recreate`.
- Datas exibidas em dd/mm/aaaa e valores em padrão brasileiro (R$ 1.524,00).

---

## 3. Identidade visual (dourada)

Painel premium: sidebar escura e acentos dourados, com área de conteúdo clara.

| Token | Valor | Uso |
|---|---|---|
| `--forn-gold-700` | `#8A6D12` | texto sobre dourado claro, hover forte |
| `--forn-gold-500` | `#C9A227` | cor principal: botões, item ativo, destaques |
| `--forn-gold-300` | `#E6C866` | bordas de destaque, gráficos |
| `--forn-gold-100` | `#F7EFD2` | fundos de badge e realce |
| `--forn-ink-900` | `#121110` | sidebar |
| `--forn-ink-800` | `#1C1A16` | topbar e cards escuros |
| `--forn-surface` | `#FAF8F2` | fundo do conteúdo |
| `--forn-card` | `#FFFFFF` | cards |
| `--forn-text` | `#2A2620` | texto principal |
| `--forn-muted` | `#7A7266` | texto secundário |

- Bootstrap 5.3.3 + Lucide **com versão fixa**. Tokens em `public/css/fornecedores/tokens.css`.
- Status com cores semânticas próprias (sucesso, alerta, erro), não dourado.
- Gráficos: Chart.js com versão fixa via cdnjs.

---

## 4. Menu do painel

| Item | Papéis | Conteúdo |
|---|---|---|
| Dashboard | todos | KPIs: empresas, leads por etapa, ligações do dia vs meta, buscas recentes, execuções com erro |
| Buscas | admin, gestor | Criar e acompanhar buscas no PNCP (status, progresso, totais) |
| Contratações | admin, gestor | Contratações coletadas, filtros por órgão, cidade, modalidade e período |
| Empresas | todos (vendedor: só leitura) | Base de empresas com histórico de participações |
| Leads (CRM) | todos | Lista e **kanban** por etapa; ficha do lead com timeline de atividades |
| Rotas de ligação | todos | Rotas diárias por vendedor: fila de ligação, registrar resultado, próxima ação |
| Agenda | todos | Retornos e tarefas agendadas |
| Execuções | admin, gestor | Log de cada execução n8n e chamada à IA: status, duração, tokens, custo, erro, reprocessar |
| Integrações | admin | Status de n8n, Claude Platform e PNCP (teste de conexão); nada de segredo exibido |
| Usuários | admin | Cadastro de admins, gestores e vendedores; meta diária por vendedor |
| Configurações | admin | Etapas do funil, pesos do score, motivos de perda |

---

## 5. Fontes de dados

| Fonte | Uso | Acesso |
|---|---|---|
| **API de Consulta do PNCP** | Contratações, itens, resultados por item (fornecedor, valor homologado, classificação), anexos | `https://pncp.gov.br/api/consulta` · Swagger em `/api/consulta/swagger-ui/index.html` (**confirmar nomes de parâmetros e formatos de data no Swagger**) |
| API Dados Abertos Compras.gov.br | Complemento federal | `https://dadosabertos.compras.gov.br/swagger-ui/index.html` |
| Base CNPJ da Receita | Enriquecimento: CNAE, porte, cidade, contato | Arquivos abertos (Fase 2) |
| Atas em PDF | Quem perdeu, foi inabilitado ou desclassificado, e o motivo | Anexos do PNCP (Fase 3) |

Referência útil: o código IBGE de Curitiba é `4106902`.

### 5.1 Detalhes confirmados da API do PNCP (27/11/2026)

**Contratações por data de publicação** (manual da API de Consultas v1.0)
- `GET https://pncp.gov.br/api/consulta/v1/contratacoes/publicacao`
- Obrigatórios: `dataInicial` e `dataFinal` (formato **AAAAMMDD**), **`codigoModalidadeContratacao`** e `pagina`.
- Opcionais: `uf`, `codigoMunicipioIbge`, `cnpj`, `codigoUnidadeAdministrativa`, `codigoModoDisputa`, `idUsuario`, `tamanhoPagina` (padrão 50, máximo 500).
- O manual não fala em limite de período. Mesmo assim, fatiar por mês, para manter as respostas pequenas e poder retomar.
- O envelope de paginação esperado é `data`, `totalRegistros`, `totalPaginas`, `numeroPagina`, `paginasRestantes` e `empty`. Confirmar com uma chamada real.
- Campos de identificação: `numeroControlePNCP`, `orgaoEntidade.cnpj`, `anoCompra`, `sequencialCompra`, `unidadeOrgao.codigoIbge`.
- **A modalidade é obrigatória.** Quando a busca não define modalidade, o n8n faz um loop pelos códigos padrão do módulo: 6 Pregão eletrônico, 4 Concorrência eletrônica, 8 Dispensa, 7 Pregão presencial, 5 Concorrência presencial e 9 Inexigibilidade.
- Tabela de modalidades: 1 Leilão eletrônico, 2 Diálogo competitivo, 3 Concurso, 4 Concorrência eletrônica, 5 Concorrência presencial, 6 Pregão eletrônico, 7 Pregão presencial, 8 Dispensa, 9 Inexigibilidade, 10 Manifestação de interesse, 11 Pré-qualificação, 12 Credenciamento, 13 Leilão presencial.

**Itens e resultados** (manual de integração; base provável `https://pncp.gov.br/api/pncp`, confirmar com uma chamada real)
- Itens: `GET /v1/orgaos/{cnpj}/compras/{ano}/{sequencial}/itens`, **paginado** (`pagina`, `tamanhoPagina`; o limite máximo não está documentado).
  - Campos: `numeroItem`, `descricao`, `materialOuServico`, `quantidade`, `unidadeMedida`, `valorUnitarioEstimado`, `valorTotal`, `orcamentoSigiloso`, **`temResultado`**, `situacaoCompraItemId` e `situacaoCompraItemNome`.
  - **Só buscar resultados quando `temResultado = true`.**
- Resultados: `GET /v1/orgaos/{cnpj}/compras/{ano}/{sequencial}/itens/{numeroItem}/resultados`. Ao que tudo indica é uma lista simples, sem paginação.
  - Campos: `niFornecedor` (CNPJ/CPF), `tipoPessoa` (PJ, PF ou PE), `nomeRazaoSocialFornecedor`, `porteFornecedorId` e `porteFornecedorNome`, `naturezaJuridicaId` e `naturezaJuridicaNome`, `quantidadeHomologada`, `valorUnitarioHomologado`, `percentualDesconto`, `ordemClassificacaoSrp`, `dataResultado`, `situacaoCompraItemResultadoId` e `situacaoCompraItemResultadoNome`, `aplicacaoBeneficioMeEpp`, `numeroControlePNCPCompra`.
  - **Não existe `valorTotalHomologado`**: calcular `quantidadeHomologada × valorUnitarioHomologado`.
  - `tipoPessoa = PF`: **não gravar como empresa**, só contar, por causa da LGPD. `PE` (estrangeiro) também não entra.
  - Porte e natureza jurídica já vêm no resultado: gravar em `forn_empresas` antes do enriquecimento pela Receita.

---

## 6. Fluxo da busca no PNCP (Fase 1)

| # | Etapa | Onde |
|---|---|---|
| 1 | Usuário cria a busca (UF, município, período, modalidade opcional) | Laravel |
| 2 | Grava `forn_buscas` com status `pendente` e cria `forn_execucoes` (tipo `n8n`) | Laravel |
| 3 | POST no webhook do n8n com `busca_id`, filtros e `callback_url` | Laravel → n8n |
| 4 | n8n pagina a API do PNCP e, por contratação, busca itens e resultados | n8n |
| 5 | **Callback por página**: `POST /api/n8n/fornecedores/lote` | n8n → Laravel |
| 6 | Upsert idempotente: contratação por `numero_controle_pncp`, empresa por CNPJ (validado), participação por empresa + contratação + item | Laravel |
| 7 | Atualiza `ultima_pagina_processada` e os totais | Laravel |
| 8 | Callback final `POST /api/n8n/fornecedores/concluida` (ou `erro`), que fecha a busca e a execução | n8n → Laravel |

Regras:

- **O n8n nunca grava no MySQL**, só chama as rotas do Laravel.
- Reenviar o mesmo lote não duplica nada.
- Status da busca: `pendente → em_andamento → concluida | erro`. Busca parada há mais de 30 min sem lote aparece como "travada" no painel, com botão de retomar a partir da última página.

---

## 7. Modelo de dados (prefixo `forn_`)

Todas as tabelas: InnoDB, utf8mb4, `created_at` e `updated_at`.

- **`forn_usuarios`**: `nome`, `email` (unique), `password`, `papel` (`admin|gestor|vendedor`), `telefone`, `ramal`, `meta_ligacoes_dia`, `ativo`, `remember_token`, `ultimo_login_em`.
- **`forn_buscas`**: `usuario_id`, `fonte` (`pncp`), `uf`, `codigo_ibge`, `municipio_nome`, `data_inicial`, `data_final`, `modalidade` (null), `status`, `erro_mensagem`, `ultima_pagina_processada`, `total_paginas`, `total_contratacoes`, `total_empresas_novas`, `iniciada_em`, `concluida_em`.
- **`forn_contratacoes`**: `numero_controle_pncp` (unique), `busca_id`, `orgao_cnpj`, `orgao_nome`, `uf`, `municipio`, `codigo_ibge`, `modalidade`, `objeto` (text), `valor_estimado`, `valor_homologado`, `data_publicacao`, `situacao`, `atas_processadas` (bool), `payload` (json, original resumido).
- **`forn_contratacao_itens`**: `contratacao_id`, `numero_item`, `descricao`, `material_ou_servico`, `quantidade`, `valor_unitario_estimado`, `valor_total`, `tem_resultado`, `situacao`. Unique em `contratacao_id + numero_item`.
- **`forn_empresas`**: `cnpj` (unique, 14 dígitos), `razao_social`, `nome_fantasia`, `cnae_principal`, `porte`, `natureza_juridica`, `uf`, `municipio`, `data_abertura`, `telefone`, `email`, `is_mei`, `enriquecida_em`.
- **`forn_participacoes`**: `empresa_id`, `contratacao_id`, `numero_item` (null), `situacao` (`vencedor|classificado|inabilitado|desclassificado|participante`), `motivo`, `ordem_classificacao`, `valor_proposta`, `valor_homologado`, `origem` (`api_pncp|ata_ia`), `revisado_por` (null). Unique em `empresa_id + contratacao_id + numero_item`.
- **`forn_leads`**: `empresa_id` (unique), `etapa` (`novo|em_rota|contatado|interessado|proposta|matriculado|perdido|opt_out`), `score`, `motivo_score`, `responsavel_id` (vendedor), `proxima_acao_em`, `motivo_perda`, `valor_potencial`.
- **`forn_lead_atividades`**: `lead_id`, `usuario_id`, `tipo` (`ligacao|whatsapp|email|nota|mudanca_etapa|tarefa`), `resultado` (`atendeu|nao_atendeu|caixa_postal|numero_invalido|retornar|sem_interesse|interessado`), `descricao`, `agendado_para`, `concluido_em`.
- **`forn_rotas`**: `vendedor_id`, `data`, `status` (`aberta|concluida`), `meta_ligacoes`.
- **`forn_rota_itens`**: `rota_id`, `lead_id`, `ordem`, `status` (`pendente|feito|pulado`), `atividade_id` (null).
- **`forn_documentos`** (Fase 3): `contratacao_id`, `tipo`, `url_origem`, `caminho`, `hash_sha256` (unique), `tem_texto`, `ocr_usado`, `status_extracao`, `json_extraido`.
- **`forn_execucoes`**: `tipo` (`n8n|ia|pncp|import`), `referencia_tipo` + `referencia_id` (ex.: busca 12), `workflow`, `status` (`rodando|sucesso|erro`), `iniciada_em`, `finalizada_em`, `duracao_ms`, `modelo_ia`, `tokens_entrada`, `tokens_saida`, `custo_estimado`, `resumo`, `erro`.

---

## 8. Integração com a Claude Platform (API da Anthropic)

- Chamadas via `Http` do Laravel (sem SDK novo), em `App\Services\Fornecedores\ClaudeService`.
- Envs: `FORNECEDORES_ANTHROPIC_API_KEY`, `FORNECEDORES_ANTHROPIC_MODEL` (padrão `claude-sonnet-5-5`), `FORNECEDORES_ANTHROPIC_TIMEOUT`.
- **Toda chamada grava `forn_execucoes`** com modelo, tokens, custo estimado (preços por milhão de tokens configuráveis em `config/fornecedores.php`), duração e erro.
- Usos previstos: extração de participantes das atas (Fase 3), resumo do lead para o vendedor e sugestão de abordagem (Fase 2+).
- A tela Integrações tem um botão "testar conexão" que faz uma chamada mínima e mostra o resultado.

---

## 9. Filas e processamento pesado

O projeto não tem filas hoje. Por isso:

- **Fases 1 e 2:** o trabalho pesado fica no n8n, e o Laravel só recebe callbacks. Nenhuma fila é necessária.
- **Fase 3 (atas):** decidir entre (a) `QUEUE_CONNECTION=database` com worker no container, que exige ajuste de infra, ou (b) n8n orquestrando o processamento das atas e chamando o Laravel. **Decisão pendente.**

---

## 10. LGPD e contato

- Dados de empresa e CNPJ: prospecção B2B por **legítimo interesse**, com finalidade clara e opt-out sempre honrado (etapa `opt_out` bloqueia qualquer contato).
- Cuidado com pessoa física: **MEI** (`is_mei`) e sócios. Não perfilar pessoa física.
- Ordem de contato: **ligação → e-mail → WhatsApp** só depois do primeiro contato (marketing no WhatsApp exige opt-in).

---

## 11. Fases

| Fase | Entrega |
|---|---|
| **0 — Fundação** | Config, guard e `forn_usuarios`, login, layout dourado, menu com telas placeholder, dashboard inicial, CRUD de usuários, SQL da fase |
| **1 — Coleta PNCP** | Buscas, callbacks do n8n, contratações, empresas, participações, execuções, workflow n8n exportado em JSON |
| **2 — CRM** | Leads, kanban, ficha com timeline, atividades, rotas de ligação por vendedor, agenda, metas, score inicial, importação da Receita |
| **3 — Atas com IA** | Documentos, extração (texto/OCR), ClaudeService, validação de CNPJ, revisão por amostra |
| **4 — Inteligência** | Score refinado, relatórios, resumo do lead por IA, exportações |
