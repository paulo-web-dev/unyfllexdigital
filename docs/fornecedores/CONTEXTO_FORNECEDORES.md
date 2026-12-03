# Fornecedores Unyflex Digital — Contexto do projeto

> Documento de contexto do ambiente **Fornecedores Unyflex Digital**, construído dentro do monolito Unyflex Digital.
> Complementa `PROJETO-COMPLETO.md` e `CLAUDE.md`. Em caso de conflito sobre convenções do repositório, valem esses dois.
> Versão 5 · 01/12/2026 (Propostas) · Responsável: Paulo Orfanelli (Diretor de Tecnologia e Crescimento)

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
- O deploy é feito com `git pull origin main` no host (`/var/www/unyfllexdigital`) e `php artisan` dentro do contêiner (`docker exec`). Nunca `docker compose up --force-recreate` (builda a imagem errada). Depois de config nova: `config:cache`.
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
- **`forn_contratacoes`**: `numero_controle_pncp` (unique), `busca_id`, `orgao_cnpj`, `orgao_nome`, `uf`, `municipio`, `codigo_ibge`, `modalidade`, `objeto` (text), `valor_estimado`, `valor_homologado`, `data_publicacao`, `situacao`, `atas_processadas` (bool), `payload` (json, original resumido). Fase 3: `atas_status` (`pendente|processando|ok|sem_ata|erro`), `atas_tentativas`, `atas_erro`, `atas_solicitado_em`, `atas_reservado_em`, `atas_processadas_em`.
- **`forn_contratacao_itens`**: `contratacao_id`, `numero_item`, `descricao`, `material_ou_servico`, `quantidade`, `valor_unitario_estimado`, `valor_total`, `tem_resultado`, `situacao`. Unique em `contratacao_id + numero_item`.
- **`forn_empresas`**: `cnpj` (unique, 14 dígitos), `razao_social`, `nome_fantasia`, `cnae_principal`, `porte`, `natureza_juridica`, `uf`, `municipio`, `data_abertura`, `telefone`, `email`, `is_mei`, `enriquecida_em`.
- **`forn_participacoes`**: `empresa_id`, `contratacao_id`, `numero_item` (null), `situacao` (`vencedor|classificado|inabilitado|desclassificado|participante`), `motivo`, `ordem_classificacao`, `valor_proposta`, `valor_homologado`, `origem` (`api_pncp|ata_ia`), `documento_id` (Fase 3, null), `revisado_por` (null). Unique em `empresa_id + contratacao_id + numero_item`.
- **`forn_leads`**: `empresa_id` (unique), `etapa` (`novo|em_rota|contatado|interessado|proposta|matriculado|perdido|opt_out`), `score`, `motivo_score`, `responsavel_id` (vendedor), `proxima_acao_em`, `motivo_perda`, `valor_potencial`.
- **`forn_lead_atividades`**: `lead_id`, `usuario_id`, `tipo` (`ligacao|whatsapp|email|nota|mudanca_etapa|tarefa`), `resultado` (`atendeu|nao_atendeu|caixa_postal|numero_invalido|retornar|sem_interesse|interessado`), `descricao`, `agendado_para`, `concluido_em`.
- **`forn_rotas`**: `vendedor_id`, `data`, `status` (`aberta|concluida`), `meta_ligacoes`.
- **`forn_rota_itens`**: `rota_id`, `lead_id`, `ordem`, `status` (`pendente|feito|pulado`), `atividade_id` (null).
- **`forn_documentos`** (Fase 3): `contratacao_id` + `sequencial_documento` (unique), `tipo_documento_id`, `tipo`, `titulo`, `url_origem`, `caminho`, `tamanho_bytes`, `hash_sha256` (unique), `duplicado_de`, `tem_texto`, `ocr_usado`, `status_extracao` (`aguardando|extraido|sem_participantes|ignorado|duplicado|erro`), `tentativas`, `erro`, `tipo_identificado`, `json_extraido`, `alteracoes` (o que a extração mudou, para desfazer), `totais`, `execucao_ia_id`, `revisao_status` (`nao_requer|pendente|aprovado|rejeitado`), `revisao_motivo`, `revisado_por`, `revisado_em`, `extraido_em`.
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
- **Fase 3 (atas):** **decidido em 29/11/2026: o n8n orquestra** (opção b), sem fila no Laravel. Ver §12.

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

---

## 12. Atas com IA (Fase 3)

| # | Etapa | Onde |
|---|---|---|
| 1 | Admin/gestor clica **Processar atas** (na contratação ou nas filtradas, até 200) → `atas_status = pendente`, `atas_solicitado_em` | Laravel |
| 2 | A cada 30 min (ou pelo webhook do botão): `GET /api/n8n/fornecedores/atas/pendentes` reserva até 5 contratações e abre `forn_execucoes` tipo `atas` | n8n → Laravel |
| 3 | Para cada contratação, lista os anexos: `GET https://pncp.gov.br/api/pncp/v1/orgaos/{cnpj}/compras/{ano}/{seq}/arquivos` | n8n → PNCP |
| 4 | `POST atas/arquivos`: o Laravel escolhe até 3 candidatos **pelo título** (ata, sessão, julgamento, homologação, habilitação… fora edital, TR, ARP, formulários, .docx) e cria `forn_documentos` | n8n → Laravel |
| 5 | `POST atas/documento` (um por vez, até 5 min): o Laravel baixa o PDF **só de `pncp.gov.br`** (https, sem redirecionamento, até 20 MB), confere que é PDF pelos bytes, deduplica por SHA-256, guarda em `storage/app/fornecedores/atas/` e manda à IA | n8n → Laravel → Claude |
| 6 | Grava as participações (`origem = ata_ia`, `documento_id`), recalcula o score dos leads afetados e decide a revisão | Laravel |
| 7 | `POST atas/final` fecha a execução; contratação que ficou no meio volta com erro (até 3 tentativas) | n8n → Laravel |

Confirmado na API real (29/11/2026): a lista de anexos traz `sequencialDocumento`, `titulo`, `tipoDocumentoId/Nome`, `url` e `statusAtivo`; o download (`/pncp-api/v1/.../arquivos/{n}`) responde 200 direto, `application/octet-stream`. Atas de sessão raramente estão no PNCP; o mais comum é o **Termo de Homologação** (tipo 16, "Outros Documentos"). Espere boa parte das contratações como "Sem ata no PNCP".

**Por que o Laravel baixa o PDF (e não o n8n):** evita mandar arquivos de até 20 MB em base64 pelo callback (limite de `post_max_size`) e mantém a chave da IA só no Laravel.

**IA** (`ClaudeService`, Messages API via `Http`, `anthropic-version: 2026-10-21`): PDF em base64 como bloco `document` (a IA lê texto e páginas escaneadas, sem OCR à parte) + contexto (itens e fornecedores que a API já trouxe); saída estruturada (`output_config.format` = JSON Schema de `ExtracaoAta`); `effort` configurável (padrão `medium`); fallback em recusa (`fallbacks: "default"` + beta `server-side-fallback-2026-07-01`) **desligado por padrão** (`FORNECEDORES_ANTHROPIC_FALLBACKS=false`): o parâmetro existe, mas a documentação não lista explicitamente o Sonnet 5.5 como suportado. Preço do Sonnet 5.5 conferido em platform.claude.com/docs/en/about-claude/pricing (29/11/2026): US$ 2 entrada / US$ 10 saída por milhão de tokens. Toda chamada vira `forn_execucoes` tipo `ia` com tokens e custo.

**Regras de gravação:**
- CPF / pessoa física: descartada e **não guardada** nem no `json_extraido` (LGPD). CNPJ com DV inválido: descartado e manda para revisão. Sem CNPJ: só aproveita se casar pelo nome com fornecedor que a API já trouxe.
- Linha revisada por humano nunca muda. Linha da API só muda para `inabilitado`/`desclassificado` (informação que a API não tem) ou para completar `valor_proposta`. Linha de ata anterior é atualizada.
- Item que não existe na contratação vira `numero_item = 0` (geral). Linha "geral" de quem a API já tem por item só entra se for perda.
- **Revisão** (tela Atas): vão sempre CNPJ inválido, confiança abaixo do mínimo e ata × API em conflito (vencedor × perda); além disso, uma amostra aleatória (padrão 10%). **Aprovar** marca as linhas como revisadas. **Rejeitar** desfaz o que o documento gravou (só onde a linha ainda está como ele deixou).

**Custo:** com `atas_automatico = false` (padrão) só entra na fila o que for pedido no botão. Ligado em Configurações, entram todas as contratações com resultado.

Envs: `FORNECEDORES_N8N_WEBHOOK_ATAS`, `FORNECEDORES_ATAS_LOTE`, `FORNECEDORES_ATAS_MAX_DOCUMENTOS`, `FORNECEDORES_ATAS_MAX_BYTES`, `FORNECEDORES_ANTHROPIC_*` (chave, modelo, timeout, max_tokens, effort, fallbacks, preços). SQL: `database/fornecedores/005_fase3.sql`.

---

## 13. Fase 3B — fontes de perdedores, buscas recorrentes e freios de custo

**Investigação (29/11/2026, APIs reais, amostra de 100 contratações homologadas de PR/SC, pregão e concorrência eletrônicos):**
- Só 19% das contratações têm algum anexo com cara de ata; termo de julgamento: 0%. Compras.gov.br (31% da amostra) não publica a ata no PNCP.
- De 16 documentos baixados, 6 trouxeram não vencedores (IPM "Ata total"/processo da fase externa, Betha "Ata do processo", BLL e eCustomize em .zip). Termos de homologação/adjudicação (5/5) e atas de sessão da AZ (4/4): só o vencedor.
- Perdedor localizável: documento + IA 5–7%; API do PNCP (classificados de SRP, já coletados) 8%; os dois juntos 12–14%; nada em 86–88%. Inabilitado com CNPJ e motivo: 2%.
- Dados Abertos do Compras.gov.br: **não há** propostas/participantes não vencedores (resultados 14.133 = só homologados; OCDS `tenderer` = os mesmos vencedores; legado = `fornecedor_vencedor`). Raspagem do portal: descartada.

**O que mudou:**
- **Filtro de títulos:** inclui ata total/final/do processo, ata de propostas, processo da fase externa, recurso/decisão e **.zip** (até 3 PDFs, teto descompactado). Homologação/adjudicação só com Configurações › "Incluir homologação e adjudicação". **Sistemas a pular** (padrão "AZ INFORMATICA", pelo `usuarioNome` do PNCP) em Configurações; contratação fica `atas_status = pulada`.
- **Buscas recorrentes:** `forn_alvos` (UF ou município + modalidades + janela em dias). Workflow `buscas-recorrentes.json` (todo dia 6h, Brasília) chama `POST /api/n8n/fornecedores/recorrentes/rodar`; o Laravel cria uma busca por alvo ativo cobrindo os últimos N dias (padrão 2) pelo endpoint **`/v1/contratacoes/atualizacao`** (pega homologações de compras antigas) e dispara o `busca-pncp` com `endpoint = atualizacao`. Chave única (alvo, período): não duplica. Buscas manuais seguem em `/publicacao`. Alvos iniciais PR e SC inteiros (6 e 4) **desativados**. Volume de cada rodada em Buscas › Recorrentes e no Dashboard.
- **Freios de custo:** limites diários (padrão 30 documentos e R$ 15,00) valem para **toda** leitura; ao atingir, `atas/pendentes` volta vazio com `motivo` e documentos ficam "adiados" (sem gastar tentativa). Custo do dia = soma das chamadas tipo `ia` de documento (inclusive as que falharam) × cotação. **Cotação do dólar vazia por padrão: sem ela o modo automático fica bloqueado** e o teto em R$ não é calculado (o de documentos continua valendo).
- **Modo automático** (desligado por padrão): além dos pedidos manuais, entram contratações homologadas (valor homologado ou item com resultado) das modalidades escolhidas (padrão 6 e 4).
- **Custo real por leitura:** `forn_documentos.custo_usd`, `tokens_entrada`, `tokens_saida` (da execução tipo `ia`); média por documento na tela Atas.
- **Perdedor recente:** `forn_empresas.ultima_perda_ata_em` = data da sessão (encerramento das propostas, senão publicação) da perda mais recente lida em ata (inabilitado/desclassificado). Selo **"Perdeu recentemente"** (janela `perdedor_recente_dias`, padrão 60) e peso **`perdeu_recente_ata` = 25** no score. **Lead automático** para esses casos (`leads_perdedor_ata`, ligado; respeita a regra de MEI), com `forn_leads.origem_documento_id`. Rejeitar a ata remove o lead se ninguém mexeu nele.
- **Dashboard › Retorno das atas** (mês corrente): documentos lidos, % com perdedor (`forn_documentos.perdedores > 0`), custo do mês, leads gerados por ata e custo por lead, mais o uso de hoje e o estado do modo automático.

SQL: `database/fornecedores/006_fase3b.sql` (idempotente). Sem envs novas: tudo em Configurações.


---

## 14. LP "Seja Fornecedor" → CRM (01/12/2026)

Imersão presencial (20 e 21/01, Curitiba). Página pública em `digital.unyflex.com.br/sejafornecedor`, fora do grupo `/fornecedores`, sem login.

| Item | Onde |
|---|---|
| Rotas | `GET /sejafornecedor` (`lp.sejafornecedor.index`), `POST /sejafornecedor` (`.enviar`, `throttle:lp-sejafornecedor` = 5/min por IP), `GET /sejafornecedor/obrigado` (`.obrigado`, noindex) |
| Código | `Lp\SejaFornecedorController`, `Requests\Lp\SejaFornecedorRequest`, `Services\Fornecedores\LpInscricaoService`, `LeadVinculoService` |
| Views / assets | `resources/views/lp/sejafornecedor/*` (layout próprio) · `public/lp/sejafornecedor/{css,js,img}` (CSS e textos idênticos ao protótipo em `docs/fornecedores/lp-sejafornecedor/`) |
| Config | `config/lp_sejafornecedor.php` (preços, datas, textos de pagamento, pixel, consentimento) · env `LP_SEJAFORNECEDOR_RESPONSAVEL_EMAIL` |
| SQL | `database/fornecedores/007_lp_sejafornecedor.sql` · conferência `Instalacao::diagnosticoLp()` |

**Rastreamento:** Meta Pixel base em todas as páginas; `fbq('track','Lead')` **só** no carregamento do obrigado. O obrigado não recebe dados pessoais na URL (flash com o primeiro nome). UTMs (6) + `fbclid` vão no POST e ficam em `forn_lp_inscricoes`.

**Fluxo:** a inscrição é gravada antes de tudo (`forn_lp_inscricoes`, com consentimento: texto, data/hora, IP). Depois, numa transação: dedup do lead por (a) empresa do CNPJ, (b) WhatsApp de contato, (c) e-mail de contato (leads abertos); se (a) e (b/c) diferem, usa (a) e anota. Falha → inscrição `erro` + `forn_execucoes` tipo `lp`; a pessoa vê o obrigado mesmo assim. Honeypot `site` finge sucesso.

**Regras no CRM:**
- Lead novo: etapa `novo`, `origem = lp`, etiqueta **LP**, responsável = usuário do e-mail configurado (ignora o limite por vendedor), `plano_interesse`, tarefa "Retornar pré-inscrição da LP" agora.
- Existente: não duplica; etiqueta + nota + tarefa; responsável mantido (só preenche vazio); `perdido` → `interessado`; `matriculado` mantém; `opt_out` → só nota.
- Responsável inexistente/inativo: lead sem dono + `forn_execucoes` tipo `lp` + alerta no dashboard (admin/gestor).
- Rota: entra na posição 1 da rota de hoje do responsável (concluída volta a liberada); na geração, a faixa `lp` (pré-inscrição sem contato depois dela) vem antes de retornos e score.
- Score: peso `origem_lp` (padrão 40, Configurações). Lead sem empresa pontua só LP, proximidade pela cidade digitada (`sede_municipio_nome`) e telefone de contato.
- WhatsApp liberado desde o início para quem fez pré-inscrição (`lp_inscrito_em`). Abrir o WhatsApp pela ficha ou pela rota conta como contato (`ultimo_contato_em`): o lead sai da faixa "LP sem contato" da geração de rotas.
- CNPJ inativo em lead de origem `lp`: **não** vira perdido nem zera o score; alerta na ficha + nota.

**Lead sem empresa:** `forn_leads.empresa_id` NULL + `contato_*`, `empresa_nome_informada`, `cidade_informada`, `segmento_informado`. Telas usam `$lead->nome_exibido`, `$lead->cidade_exibida` e `Lead::telefonesDeContato()` (WhatsApp da LP primeiro, depois a empresa). Consultas de lead usam `LEFT JOIN forn_empresas`. "Número inválido" marca o telefone discado (contato, empresa ou os dois). Na ficha, o vendedor vincula o CNPJ; se já existe lead da empresa, mescla (gestor/admin quando o lead é de outro vendedor) com snapshot em `forn_execucoes` (tipo `crm`, workflow `mesclar-leads`), mostrado na ficha do lead que ficou.

**Empresa criada pela LP:** `razao_social` = empresa digitada, `razao_social_provisoria = 1`; enriquecimento e PNCP substituem pelo nome oficial. Empresa existente não é alterada.
**Excluir lead (só admin):** botão na ficha; confirma digitando o nome exibido do lead (sem diferenciar maiúsculas, acentos e espaços). Antes de apagar, grava um snapshot em `forn_execucoes` (tipo `crm`, workflow `excluir-lead`, referência `lead_excluido`): lead, etiquetas, contatos, atividades com o conteúdo, itens de rota, inscrições e empresa. Apaga atividades, etiquetas e itens de rota; as inscrições da LP ficam, com `lead_id` NULL. A empresa sai junto só se for provisória (criada pela LP), sem participações e sem outro lead. Rota liberada que fica sem pendentes é concluída.

**Protótipo:** `docs/fornecedores/lp-sejafornecedor/index.html` fica como referência de texto e visual. As imagens ficam só em `public/lp/sejafornecedor/img/`, então o protótipo aberto direto do `docs/` aparece sem fotos. A bateria `lp` compara o texto visível e o CSS da página Laravel com esse arquivo.

**Pendência (tarefa separada): TrustProxies.** `app/Http/Middleware/TrustProxies.php` confia em qualquer proxy (`$proxies = '*'`). O limite de 5 envios por minuto da LP usa `$request->ip()`, que vem do `X-Forwarded-For`, e um cliente pode forjar esse cabeçalho para burlar o limite. Restringir `$proxies` aos IPs do proxy Apache e da rede Docker de produção, e conferir o IP gravado em `forn_lp_inscricoes.ip` depois da troca.


---

## 15. Gerador de Propostas da Imersão + LP com os fatos oficiais (01/12/2026)

Fonte única dos fatos: `docs/fornecedores/FATOS_IMERSAO_SEJAFORNECEDOR.md` → `config/imersao_sejafornecedor.php` (evento, inclusos, programação, consultoria, professores, mentores, regras, prova e os **padrões comerciais**). A LP e a proposta leem desse config; `config/lp_sejafornecedor.php` ficou só com o que é da LP.

| Item | Onde |
|---|---|
| Rotas (painel, todos os papéis) | `/fornecedores/propostas` (lista + métricas), `/propostas/nova?lead=`, `/propostas/{id}` (+ `editar`, `pdf`, `imprimir`, `enviada`, `whatsapp`, `aceita`, `paga`, `recusada`, `cancelar`); só admin: `aprovar`, `recusar-desconto`, `PUT /configuracoes/propostas` |
| Link público | `/proposta/{token}` (+ `/pdf`, `/imprimir`), fora do grupo, `throttle:60,1`, `noindex` (meta + `X-Robots-Tag`) |
| Código | `PropostaController`, `PropostaPublicaController`, `PropostaService` (regras e transições), `PropostaPrecoService` (tabela, desconto, Pix, parcelas, validade), `PropostaPdfService` (drivers), `PropostaMetricasService`, `LpSejaFornecedorConteudo` (dados da LP) |
| Views / assets | `resources/views/fornecedores/propostas/*` (`documento.blade.php` = as 7 páginas do protótipo `docs/fornecedores/proposta-prototipo/`), `public/fornecedores/proposta/{proposta.css,img/*.jpg,fonts/*.woff2}`, `public/js/fornecedores/propostas.js` |
| SQL | `database/fornecedores/008_propostas.sql` · conferência `Instalacao::diagnosticoPropostas()` |
| PDF | `FORNECEDORES_PDF_DRIVER` (`navegador` padrão, `gotenberg`) e `FORNECEDORES_GOTENBERG_URL`. Servidor: `docs/fornecedores/GOTENBERG.md` |

**Preço** (`PropostaPrecoService`, tudo em centavos): pacote 1 → 1.490, 2 → 2.190, 5 → 3.990; 3 e 4 interpolam (2.790 e 3.390); 6+ = 3.990 + 798 por pessoa extra. O preço por pessoa nunca sobe (testado de 1 a 30; Configurações recusa tabela que quebre isso). Final = tabela − desconto do vendedor (% ou R$, grava os dois). Pix = final − 10% (chave "Pix acumula com desconto do vendedor"; desligada, o Pix só vale sem desconto). Cartão 10x sem juros. Validade padrão 7 dias, nunca depois de 19/01/2027.

**Desconto:** limite de 20% para vendedor e gestor; admin sem limite. Acima do limite → `aguardando_aprovacao` (já numerada; PDF e link bloqueados). Admin aprova (→ `pronta`) ou recusa com observação (→ `rascunho`, observação visível ao vendedor). Pedidos pendentes no Dashboard e na tela Propostas do admin.

**Status:** `rascunho` (sem número) → `pronta` | `aguardando_aprovacao` → `enviada` (Copiar link ou WhatsApp) → `visualizada` (1ª abertura do link) → `aceita` → `paga`; também `recusada` (motivo; opcional lead → perdido), `expirada` (validade vencida sem aceite; atualizada no acesso e em lote na lista/dashboard; ainda pode ser marcada como paga) e `cancelada`. Edição só até `pronta`; depois de enviada, nada muda (cancela e gera outra).

**Emissão:** número `PROP-FORN-AAAA-NNNN` de `forn_proposta_sequencias` (linha do ano travada com `FOR UPDATE` na transação; testado com 4 processos simultâneos), token de 48 caracteres, **snapshot** com tudo o que o documento mostra (o documento nunca lê o config atual), atividade `proposta` na timeline, lead → `proposta` (se estava em novo/em rota/contatado/interessado) e `valor_potencial` = final. Lead em opt-out não recebe proposta; perdido precisa ser reaberto antes.

**Paga:** valor pago (padrão: final; forma Pix: valor do Pix; ou o informado). Lead → `matriculado`; `forn_leads.inscricoes_vendidas` e `valor_vendido` = **soma** das propostas pagas do lead (recalculado, nunca somado à mão).

**Visualizações:** cada abertura do link grava `forn_proposta_visualizacoes` (IP, user agent). Usuário logado no painel não grava nada. Robôs de prévia de link (WhatsApp, facebookexternalhit, Telegram, Slack, Google…) ficam com `robo = 1` e não contam nem mudam o status.

**WhatsApp da proposta:** usa a mesma regra da ficha (`AtividadeService::registrarWhatsapp`): registra atividade, conta como contato e marca a proposta como enviada. `wa.me` com mensagem curta e o link.

**Regra do WhatsApp no CRM inteiro (mudou em 01/12/2026):** liberado depois de **qualquer** ligação registrada (inclusive "não atendeu" e "caixa postal"), ou direto para lead da LP. `Lead::podeWhatsapp()` / `temLigacaoRegistrada()`. Mensagem do bloqueio: "Registre uma tentativa de ligação antes".

**PDF:** driver `gotenberg` manda o HTML do documento (modo `pdf`) e os assets no mesmo multipart (o contêiner não precisa de rede), guarda em `storage/app/fornecedores/propostas/AAAA/` e serve por rota que confere a permissão (painel) ou o token (link). Refeito quando o documento muda antes do envio; depois de enviada, não muda. Falha → Execuções (`crm`, `proposta-pdf`) e a tela oferece a impressão. Driver `navegador`: "Baixar PDF" abre a versão de impressão (`@page A4`). **Peso:** imagens em JPEG (lado maior ≤ 1200 px, qualidade 75; o Chromium regrava WebP sem compressão com perda) e fontes Sora/Inter/Instrument Serif em woff2 locais: o protótipo original impresso dava 8,9 MB; o documento do sistema dá cerca de 1,3 MB (bateria: < 3 MB).

**Métricas** (`PropostaMetricasService`; tela Propostas e Dashboard): no período (data de emissão) e por vendedor (consultor): geradas, enviadas, visualizadas, aceitas, pagas, recusadas, expiradas; taxas sobre as enviadas; valor proposto e vendido; ticket e desconto médios. Na campanha inteira: inscrições vendidas × meta (60; 20 por vendedor ativo) e vagas restantes (80). **Comissão** (5% do vendido + R$ 2.000 acima de R$ 50.000): só existe no resultado do admin; gestor e vendedor não recebem nem o número. Vendedor vê as métricas em que ele é o consultor.

**Permissões:** vendedor vê e age nas propostas dos leads dele (404 nas outras), assina as próprias; gestor vê todas, cria para qualquer lead e escolhe o consultor; admin, tudo + aprovação, comissão e Configurações › Propostas (preços, Pix, limites, validade, metas, vagas, comissão; valem para as próximas propostas).

**Lead:** ficha com botão "Gerar proposta" e bloco "Propostas" (mais recente em destaque, "aberta 3x, última hoje 14:20", histórico). Lead com proposta emitida não pode ser excluído (rascunhos saem junto). Na mesclagem, as propostas vão para o lead que fica e as vendas são recalculadas.

**LP:** professores, mentores (4 cards; Gabriela também como mentora), datas, horário, endereço, consultoria, regras e preços vêm da fonte única; Pix e 10x calculados para os três planos. O protótipo `docs/fornecedores/lp-sejafornecedor/index.html` foi atualizado com os mesmos textos (a bateria `lp` compara a página inteira). Contagem regressiva até 20/01/2027 às 9h.

## 16. Variáveis de ambiente do container x `.env` (02/12/2026)

Variável que **já existia no ambiente quando o container foi criado** tem prioridade sobre o `.env` (o Laravel/phpdotenv não sobrescreve variável de ambiente já definida). Mudar o valor no `.env` não adianta: crie uma variável com **nome novo** e leia as duas no config, com a nova primeiro.

- **Caso real:** em produção o container nasceu com `ASAAS_WEBHOOK_TOKEN` vazio, e o webhook `POST /webhooks/asaas` aceitava qualquer chamada. `config/asaas.php` passou a ler `env('ASAAS_WEBHOOK_TOKEN_V2') ?: env('ASAAS_WEBHOOK_TOKEN')`. Preencha `ASAAS_WEBHOOK_TOKEN_V2` no `.env` com o mesmo token cadastrado no webhook do painel do Asaas e rode `php artisan config:cache`.
- Para conferir sem expor o valor: `php artisan tinker --execute="echo strlen(config('asaas.webhook_token'));"` (0 = vazio).
- **Falha fechado (03/12/2026):** o `WebhookController` compara o token com `hash_equals` e, se `config('asaas.webhook_token')` estiver vazio, **recusa todas as chamadas** (401), inclusive as das minisséries. Antes, token vazio = aceita qualquer chamada. Regressão: `php tests/fornecedores/rodar.php --suite=webhook`.
- **Logs do Asaas sem dados do cliente:** o `AsaasService` não grava mais o corpo das respostas (`body_raw` nem `body`). Os logs de erro levam só o status HTTP e o `code`/`description` de `errors[]`. O e-mail do cliente saiu do log de falha ao criar cliente, e as exceções não usam mais o corpo como mensagem.

## 17. Pagamento das propostas pelo Asaas (03/12/2026)

Depois de gerar a proposta, o vendedor manda ao cliente o link `/proposta/{token}/pagar`. O cliente escolhe a forma, paga na fatura do Asaas, e o webhook confirma o pagamento e atualiza a proposta e o CRM sozinho. SQL: `database/fornecedores/009_pagamentos.sql` (depois do 008). Conferência: `Instalacao::diagnosticoPagamentos()` (mostra o ambiente do Asaas, sandbox ou produção, sem expor a chave).

**Por que não um link único do Asaas.** Uma cobrança tem um só `billingType`, e o `discount` do Asaas vale para a cobrança inteira (por prazo de vencimento), não só para o Pix. Por isso a página é nossa e cada cobrança é criada **sob demanda**, na forma escolhida.

| Forma | Valor (do **snapshot**, em centavos) | No Asaas |
|---|---|---|
| Pix à vista | `valores.pix` (já segue a regra de acúmulo das Configurações) | `PIX`, vence amanhã |
| Cartão 1x a 10x sem juros | `valores.final` | `CREDIT_CARD`; 1x = `value`; 2x a 10x = `installmentCount` + `totalValue` (nunca `installmentValue` junto). O Asaas põe a diferença do arredondamento na última parcela. O cartão é digitado **na fatura do Asaas** (`invoiceUrl`): nenhum dado de cartão passa pela Unyflex |
| Boleto à vista | `valores.final` | `BOLETO`, vence em hoje + 3 dias úteis (`FORNECEDORES_ASAAS_BOLETO_DIAS_UTEIS`), pulando fins de semana e os feriados fixos de `config/fornecedores.php` |

- **Limite de vencimento:** nunca depois da "última data de venda" (Configurações › Propostas, padrão 19/01/2027). Depois dela, nenhuma cobrança é criada.
- **Depósito** continua no "Marcar como paga" manual.
- **Status que aceitam pagamento:** pronta, enviada, visualizada, aceita e **expirada**. Rascunho, aguardando aprovação e cancelada dão página neutra (404); paga e recusada mostram aviso e não criam cobrança. Snapshot zerado ou divergente das colunas da proposta → erro, nada é cobrado. Nada que venha do navegador define valor.
- **Pagador:** nome ou razão social, CPF ou CNPJ (dígitos verificadores conferidos), e-mail e telefone. Vem pré-preenchido com a empresa do lead (ou com o último pagador usado na proposta) e pode ser trocado.
- **Cliente no Asaas:** usa o `asaas_customer_id` guardado no lead ou na empresa (se ainda existir e for do mesmo documento); senão procura por `cpfCnpj` (o Asaas permite duplicados); só então cria. O id fica no lead e, quando o documento é o CNPJ da empresa do lead, na empresa também. Cliente **criado por nós** recebe `notificationDisabled = !FORNECEDORES_ASAAS_NOTIFICAR_CLIENTE` (padrão: notificações desligadas). Cliente que já existia (ex.: comprou minissérie com o mesmo CPF) **não é alterado**.
- **`externalReference`:** `PROP-FORN-2026-0007-P12` (número da proposta + `-P` + id local; só letras, números e hífen).
- **Idempotência:** mesma forma, parcelas, valor e pagador, com cobrança pendente e não vencida → reaproveita. Outra escolha → cria outra e deixa a anterior pendente. A linha da proposta fica travada (`FOR UPDATE`) durante a criação, então dois cliques não criam duas cobranças.
- **Limite:** `POST /proposta/{token}/pagar` tem o limiter `proposta-pagar`, com 10 por minuto por IP e 20 por hora por proposta.

**Webhook (o mesmo `POST /webhooks/asaas`).** Depois da checagem do token, se o `payment.id` ou o `payment.installment` estiver em `forn_pagamentos`, ou se o `externalReference` começar com `PROP-FORN-`, o evento vai para `PagamentoPropostaService::processarEvento()`. Senão, segue **exatamente** o fluxo das minisséries. O caminho das propostas grava o evento em `forn_asaas_eventos` (`event_id` UNIQUE: evento repetido é ignorado) e responde **sempre 200**. Uma falha fica no evento (`processado_em` vazio) e em `forn_execucoes` (tipo `pagamento`), e aparece no dashboard do admin. Nunca devolve erro ao Asaas: 15 falhas seguidas pausariam a fila, **inclusive a das minisséries**.

| Evento | Efeito |
|---|---|
| `PAYMENT_CONFIRMED` / `PAYMENT_RECEIVED` | Cobrança paga. Proposta paga (`PropostaService::pagar`, origem "via Asaas"): lead matriculado, inscrições e valor vendido recalculados. `valor_pago` = valor efetivamente pago (no parcelado, a soma das parcelas do `installment`). Atividade "Pagamento confirmado: Pix R$ X / Cartão 10x / Boleto". As outras cobranças pendentes da proposta são removidas no Asaas (o parcelamento inteiro, no cartão parcelado). No parcelado, só a **1ª** confirmação marca a proposta; as seguintes não duplicam |
| `PAYMENT_OVERDUE` | Cobrança vencida + alerta ao vendedor (dashboard). A proposta não muda |
| `PAYMENT_REFUNDED`, `PAYMENT_PARTIALLY_REFUNDED`, `PAYMENT_REFUND_IN_PROGRESS` | Alerta de estorno ao admin. **Não** desfaz a venda |
| `PAYMENT_CHARGEBACK_REQUESTED`, `_DISPUTE`, `PAYMENT_AWAITING_CHARGEBACK_REVERSAL` | Alerta de chargeback ao admin. **Não** desfaz a venda |
| `PAYMENT_DELETED` | De cobrança que nós cancelamos: esperado, sem alerta. De outra: cancelada + alerta "removida no Asaas" |
| Pagamento com a proposta já paga, cancelada ou recusada | Cobrança paga + alerta "duplicidade"/"fora do fluxo" ao admin, que decide (estorno ou nova inscrição) |

**Painel.** A ficha da proposta e o bloco "Propostas" da ficha do lead têm:
- "Copiar link de pagamento" (marca a proposta como enviada se estava pronta);
- "Enviar pagamento pelo WhatsApp", com a mesma regra de liberação do WhatsApp e contando como contato;
- a lista de cobranças (forma, parcelas, valor, status no Asaas, fatura e datas), com os botões "Atualizar status" (consulta o Asaas e aplica a mesma regra do webhook) e "Cancelar cobrança" (gestor e admin).

As permissões são as da proposta. O admin vê, na tela Propostas, o recebido por forma, o tempo médio entre o envio e o pagamento e as cobranças pendentes e vencidas. O "vendido" já usa o `valor_pago`, que, com o Asaas, é o valor recebido.

**Eventos a ligar no webhook do painel do Asaas:**
- os da cobrança: `PAYMENT_CONFIRMED`, `PAYMENT_RECEIVED`, `PAYMENT_OVERDUE`, `PAYMENT_DELETED`, `PAYMENT_RESTORED`;
- os de estorno: `PAYMENT_REFUNDED`, `PAYMENT_PARTIALLY_REFUNDED`, `PAYMENT_REFUND_IN_PROGRESS`;
- os de chargeback: `PAYMENT_CHARGEBACK_REQUESTED`, `PAYMENT_CHARGEBACK_DISPUTE`, `PAYMENT_AWAITING_CHARGEBACK_REVERSAL`.

**Segurança:**
- usa a mesma chave e URL de `config/asaas.php` e o mesmo `AsaasService`, sem segundo cliente HTTP;
- os métodos novos nunca logam o corpo da resposta nem a chave;
- o payload gravado passa por `semCartao()`, que remove número e token do cartão;
- testes: `php tests/fornecedores/rodar.php --suite=pagamentos`, com o Asaas simulado.

## 18. Vários contatos por lead (03/12/2026)

Pedido do comercial. SQL: `database/fornecedores/010_contatos.sql` (depois do 009; idempotente). Conferência: `Instalacao::diagnosticoContatos()`. **Sem o 010 a ficha e o resto do CRM funcionam como antes** (`Instalacao::contatos()` desliga tudo).

- **Tabela `forn_lead_contatos`** (vale para lead com e sem empresa): nome (obrigatório), cargo (texto livre com sugestões: Diretor, Sócio, Comercial, Licitações, Financeiro, RH, Contabilidade), telefone (só dígitos), `tem_whatsapp`, e-mail, observação, `principal`, `telefone_invalido`, `criado_por`. Exige telefone **ou** e-mail; telefone repetido no mesmo lead é recusado.
- **Um só principal:** coluna gerada `principal_lead = IF(principal=1, lead_id, NULL)` com UNIQUE (o banco recusa o 2º). O 1º contato vira principal; remover o principal promove o mais antigo.
- **Migração (no próprio SQL):** o contato da pré-inscrição da LP (`contato_nome/whatsapp/email`) vira o principal, com WhatsApp e a marca de inválido. Os telefones da Receita **não** viram contato: ficam no bloco "Telefones da empresa (Receita)".
- **`contato_*` do lead ficam congelados** como registro da pré-inscrição: bloco "Pré-inscrição LP" (só leitura) na ficha e dedup da LP. A LP nova cria/completa um contato (`LeadContatoService::daPreInscricao`) e deduplica também pelos contatos.
- **`Lead::telefonesDeContato()`:** principal → outros contatos com telefone válido → telefones válidos da empresa, sem repetir. A condição SQL de "tem telefone" (rota, filtro da lista, score) segue a mesma regra.
- **Ficha:** uma linha por pessoa (`Nome · Cargo · telefone`, selo principal, ícone de WhatsApp) com Copiar, Ligar, WhatsApp, E-mail, Editar, Tornar principal e Remover; "+ Adicionar contato" e "Copiar todos". Vendedor edita os contatos dos próprios leads; gestor e admin, de todos.
- **Ligação:** "Com quem falou?" (contato ou telefone da empresa; principal pré-selecionado). A atividade grava `contato_id`, `telefone` e `contato_rotulo` ("Ligação para Hellen (RH): não atendeu"). "Número inválido" marca aquele número em todo o lead (contatos e empresa), não o lead.
- **WhatsApp por contato:** mesma regra de liberação (ligação antes, exceto LP; opt-out bloqueia), registra a atividade com o contato e conta como contato.
- **Minha rota:** um cartão por pessoa (nome e cargo em destaque) com botões grandes de Ligar/WhatsApp; conferido em 390 px.
- **Kanban e lista** mostram o principal (nome · cargo); a busca acha por nome, e-mail e telefone dos contatos.
- **Propostas:** A/C é um seletor dos contatos (padrão: principal) com "Outro… (digitar)"; `forn_propostas.contato_id`. O WhatsApp da proposta e o do link de pagamento abrem para o contato escolhido (padrão: o do A/C).
- **Mesclar:** os contatos vão para o lead que fica sem duplicar telefone (o que já existe só recebe campos vazios); fica um só principal; snapshot com `pessoas`. **Excluir:** contatos no snapshot e apagados.
- **CSV:** colunas do principal (nome, cargo, telefone, e-mail) + "Outros contatos". MEI: só telefone e e-mail do principal (e os da empresa), sem nome, cargo e outros.
- Testes: `php tests/fornecedores/rodar.php --suite=contatos`.
