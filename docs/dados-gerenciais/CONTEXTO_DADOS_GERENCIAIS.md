# Dados Gerenciais Unyflex Digital — Contexto do projeto

> Documento de contexto do ambiente **Dados Gerenciais**, construído dentro do monolito Unyflex Digital.
> Complementa `PROJETO-COMPLETO.md` e `CLAUDE.md`. Em caso de conflito sobre convenções do repositório, valem esses dois.
> Segue os mesmos padrões do ambiente Fornecedores (`docs/fornecedores/CONTEXTO_FORNECEDORES.md`), que serve de referência de arquitetura.
> Versão 2 · 02/12/2026 (testes reais na API e decisões do plano da Fase 0/1, ver seção 12) · Responsável: Paulo Orfanelli (Diretor de Tecnologia e Crescimento)

---

## 1. Objetivo

A Unyflex vende capacitação para municípios (principalmente PR e SC), em grande parte por **inexigibilidade**. O ambiente Dados Gerenciais usa a API pública do PNCP para responder, por município e por ano:

1. **Quanto o município contratou no total** e **quanto foi em capacitação** (cursos, treinamentos, inscrições em eventos, seminários, congressos);
2. **Quanto desse valor foi com a Unyflex** (pelos CNPJs próprios) e qual a nossa participação (%);
3. **Quem são os outros fornecedores de capacitação** daquele município (concorrentes);
4. **Como isso evolui ano a ano** e, numa fase seguinte, **quais municípios compram capacitação mas não compram da Unyflex**.

Exemplo de uso: abrir Medianeira-PR, coletar 2026, ver o total contratado, o total em capacitação, o total com a Unyflex, a lista de contratações de capacitação com fornecedor e valor, e marcar internamente a qual venda/turma cada contratação da Unyflex corresponde.

### O que o PNCP não responde

- O PNCP mostra **valor contratado** (homologado, contrato, empenho), **não valor pago**. Pagamento/liquidação está no portal de transparência do município ou no Tribunal de Contas. As telas devem dizer "valor contratado", nunca "valor gasto/pago".
- A API **não filtra por fornecedor** (o parâmetro `niFornecedor` é ignorado). Por isso a coleta é **por município** e o filtro por fornecedor é feito na nossa base.
- Em contratação direta, muitos municípios publicam o aviso **sem resultado por item**; o fornecedor às vezes só aparece no contrato/empenho ou no PDF anexo. A coleta precisa olhar contratação, resultados **e** contratos.
- A cobertura depende de o município publicar no PNCP (via ERP integrado ou manualmente). A tela do município deve mostrar indicadores de cobertura (quantas contratações sem fornecedor identificado, quantas sem valor).

---

## 2. Ambiente separado dentro do monolito

Mesmo repositório e mesmo deploy, **isolado** do admin atual e do ambiente Fornecedores.

| Item | Decisão |
|---|---|
| URL | Prefixo `/dados` (permitir `DADOS_DOMAIN` para virar subdomínio depois) |
| Autenticação | **Guard próprio `dados`**, tabela `dg_usuarios`. Não usa `users`/`power` nem `forn_usuarios` |
| Papéis | `admin` (tudo), `gestor` (consulta tudo, coleta, reclassifica, sem usuários/configurações), `consulta` (só leitura) |
| Layout | `resources/views/layouts/dados.blade.php`, identidade **verde** (seção 3) |
| Código | `App\Http\Controllers\DadosGerenciais\*`, `App\Services\DadosGerenciais\*`, `App\Models\DadosGerenciais\*`, `App\Http\Middleware\DadosGerenciais\*` |
| Views | `resources/views/dados/**` |
| Assets | `public/css/dados/*.css`, `public/js/dados/*.js` (sem Vite; CDNs com versão fixa) |
| Config | `config/dados_gerenciais.php` |
| Banco | Prefixo **`dg_`**. DDL em `database/dados-gerenciais/*.sql` com `CREATE TABLE IF NOT EXISTS`, rodado à mão |
| Callbacks | `routes/api.php`, grupo `/api/n8n/dados/*`, header `X-Webhook-Secret` com `hash_equals`, **falha fechado se o segredo estiver vazio** |
| Rotas web | Grupo próprio, prefixo `dados`, nomes `dg.*` |

Não ler nem gravar tabelas `forn_*`. Pode reutilizar código genérico que já esteja em `app/Rules` (ex.: `CnpjValido`) ou helpers compartilhados, sem acoplar os módulos.

### Regras herdadas do projeto (obrigatórias)

- O banco do `.env` é **produção**. Nunca rodar `php artisan test`, `migrate` ou seeds contra ele. SQL entregue como arquivo; o Paulo roda manualmente.
- Não usar migration. Não alterar tabelas legadas.
- Não crescer o `AdminController`. Controllers finos e regra de negócio em Services.
- Sem filas/jobs: trabalho pesado no n8n, Laravel só recebe callbacks.
- Deploy com ZIP da main + rsync.
- Datas exibidas em dd/mm/aaaa e valores em padrão brasileiro (R$ 1.524,00).

---

## 3. Identidade visual (verde)

Mesma linguagem premium do Fornecedores (sidebar escura, conteúdo claro), com acento **verde esmeralda**. Azul = Unyflex Digital padrão; dourado = Fornecedores; verde = Dados Gerenciais.

| Token | Valor | Uso |
|---|---|---|
| `--dg-green-700` | `#0B5D3B` | texto sobre verde claro, hover forte |
| `--dg-green-500` | `#12915A` | cor principal: botões, item ativo, destaques |
| `--dg-green-300` | `#6ACB9B` | bordas de destaque, gráficos |
| `--dg-green-100` | `#E3F5EB` | fundos de badge e realce |
| `--dg-ink-900` | `#0E1512` | sidebar |
| `--dg-ink-800` | `#16211C` | topbar e cards escuros |
| `--dg-surface` | `#F4F8F5` | fundo do conteúdo |
| `--dg-card` | `#FFFFFF` | cards |
| `--dg-text` | `#1D2923` | texto principal |
| `--dg-muted` | `#647369` | texto secundário |

- Bootstrap 5.3.3 + Lucide **com versão fixa**. Tokens em `public/css/dados/tokens.css`.
- Como a marca já é verde, o status "sucesso" não pode se confundir com a cor da marca: usar badge com ícone + tom próprio (ex.: teal), alerta âmbar e erro vermelho.
- Gráficos: Chart.js com versão fixa via cdnjs. Série "Unyflex" sempre em `--dg-green-500`; concorrentes em tons neutros.

---

## 4. Menu do painel

| Item | Papéis | Conteúdo |
|---|---|---|
| Dashboard | todos | KPIs da carteira no ano selecionado: municípios clientes, total contratado em capacitação, total Unyflex, participação %, top concorrentes, coletas recentes, execuções com erro |
| Municípios | todos | Lista PR/SC com filtros (UF, cliente sim/não, coletado no ano); colunas: total capacitação, total Unyflex, %, última coleta |
| Ficha do município | todos | Ver seção 4.1 |
| Coletas | admin, gestor | Criar coleta (município + ano, ou "todos os clientes do ano"), status, progresso, retomar, reprocessar |
| Contratações | todos | Busca global com filtros: UF, município, ano, modalidade, categoria, fornecedor, só Unyflex, só sem fornecedor |
| Fornecedores | todos | Ranking de fornecedores de capacitação (por região/ano); ficha com municípios atendidos e valores; marcar como concorrente |
| Mercado | todos | **Fase 2**: municípios que compram capacitação e não compram da Unyflex; clientes que pararam de comprar |
| Execuções | admin, gestor | Log de execuções n8n e IA: status, duração, tokens, custo, erro |
| Integrações | admin | Status de n8n, PNCP e Claude Platform (teste de conexão), sem exibir segredo |
| Usuários | admin | CRUD de usuários do ambiente |
| Configurações | admin | CNPJs próprios, regras de classificação (palavras-chave), categorias |

### 4.1 Ficha do município

Cabeçalho: nome/UF, código IBGE, flag cliente (editável), seletor de ano, botão "coletar este ano", data da última coleta e indicadores de cobertura.

Abas:

1. **Resumo**: cards (total contratado, capacitação, Unyflex, % Unyflex na capacitação, nº de contratações), gráfico capacitação por fornecedor (Unyflex destacada), comparativo com anos já coletados.
2. **Capacitação**: contratações classificadas como capacitação, com fornecedor, modalidade, amparo legal, valor considerado, fonte do valor, link para o PNCP e ação "reclassificar".
3. **Unyflex**: contratações com CNPJ próprio, com campos internos editáveis (`vinculo_interno` — ex.: turma/venda/proposta — e `observacao_interna`) para a separação interna.
4. **Concorrentes**: fornecedores de capacitação no município, com total e quantidade.
5. **Todas as contratações**: tudo que foi coletado, com filtros por categoria e modalidade.
6. **Órgãos**: órgãos do município encontrados (prefeitura, câmara, autarquias, fundos, RPPS, consórcios), com total por órgão.
7. **Coletas**: histórico de coletas do município.

Link público do PNCP: `https://pncp.gov.br/app/editais/{cnpj}/{ano}/{sequencial}` (contratação) e `https://pncp.gov.br/app/contratos/{cnpj}/{ano}/{sequencial}` (contrato). **Confirmar o formato abrindo um registro real.**

---

## 5. Fontes de dados

| Fonte | Uso | Acesso |
|---|---|---|
| **API de Consulta do PNCP** | Contratações por município, contratos/empenhos por órgão | `https://pncp.gov.br/api/consulta` · Swagger em `/api/consulta/swagger-ui/index.html` |
| **API PNCP (integração, leitura pública)** | Itens e resultados por item | base provável `https://pncp.gov.br/api/pncp` (confirmar) |
| API de localidades do IBGE | Lista de municípios PR/SC com código IBGE | `https://servicodados.ibge.gov.br/api/v1/localidades/estados/{UF}/municipios` |
| Base CNPJ da Receita | Enriquecer fornecedores (CNAE) — Fase 2 | Arquivos abertos |
| Dados abertos TCE-PR / TCE-SC | Complemento de cobertura e, se houver, valores pagos — Fase 3, **a avaliar** | A confirmar |

### 5.1 Detalhes da API do PNCP (ver também a seção 5.1 do CONTEXTO_FORNECEDORES)

**Contratações por data de publicação**
- `GET /v1/contratacoes/publicacao`
- Obrigatórios: `dataInicial`, `dataFinal` (**AAAAMMDD**), `codigoModalidadeContratacao`, `pagina`.
- Opcionais usados aqui: **`codigoMunicipioIbge`** (traz todos os órgãos do município), `uf`, `cnpj`, `tamanhoPagina`.
- Modalidade é obrigatória: para a ficha anual, fazer loop por **todas** as modalidades (1 a 13). Por município o volume é pequeno.
- Fatiar o ano por mês.
- Campos usados: `numeroControlePNCP`, `orgaoEntidade.cnpj` / `razaoSocial` / `esferaId` / `poderId`, `unidadeOrgao.codigoIbge`, `anoCompra`, `sequencialCompra`, `modalidadeId`, `objetoCompra`, `informacaoComplementar`, `amparoLegal` (código, nome), `valorTotalEstimado`, `valorTotalHomologado`, `dataPublicacaoPncp`, `situacaoCompraNome`. **Confirmar nomes no Swagger.**

**Contratos/empenhos por data de publicação**
- `GET /v1/contratos` com `dataInicial`, `dataFinal`, `cnpjOrgao`, `pagina`, `tamanhoPagina`. **Confirmar no Swagger** quais parâmetros são obrigatórios (há relato de que `cnpjOrgao` é exigido).
- Rodar para cada CNPJ de órgão descoberto na etapa de contratações.
- Campos de interesse: `numeroControlePNCP`, `numeroControlePncpCompra` (liga à contratação), `tipoContrato` (contrato, empenho etc.), `niFornecedor`, `tipoPessoa`, `nomeRazaoSocialFornecedor`, `objetoContrato`, `valorInicial`, `valorGlobal`, `dataAssinatura`, `dataVigenciaInicio`, `dataVigenciaFim`.
- **Não confiar no filtro `niFornecedor`**: ele é ignorado pela API.

**Itens e resultados**: mesmos endpoints e regras do Fornecedores (`/itens` paginado; `/resultados` só quando `temResultado = true`; valor = `quantidadeHomologada × valorUnitarioHomologado`).

**Amparo legal**: inexigibilidade para capacitação costuma vir com amparo no **art. 74, III, "f" da Lei 14.133** (treinamento e aperfeiçoamento de pessoal). É o sinal mais forte de classificação. **Confirmar o código desse amparo na tabela de domínio do PNCP** (`https://pncp.gov.br/app/entidades-dominio` ou endpoint de amparos legais) e gravar em `dg_regras_classificacao`.

---

## 6. Fluxo da coleta (Fase 1)

Uma coleta = **um município + um ano**. "Coletar todos os clientes" cria uma coleta por município e o n8n processa em sequência.

| # | Etapa | Onde |
|---|---|---|
| 1 | Usuário cria a coleta (município, ano) | Laravel |
| 2 | Grava `dg_coletas` (`pendente`) e `dg_execucoes` (tipo `n8n`) | Laravel |
| 3 | POST no webhook do n8n com `coleta_id`, `codigo_ibge`, `ano`, `callback_url` | Laravel → n8n |
| 4 | **Etapa contratações**: n8n faz mês × modalidade × página em `/contratacoes/publicacao?codigoMunicipioIbge=...`; para cada contratação busca itens e resultados | n8n |
| 5 | Callback por página: `POST /api/n8n/dados/lote` com `tipo=contratacoes` | n8n → Laravel |
| 6 | **Etapa contratos**: n8n pede `GET /api/n8n/dados/coletas/{id}/orgaos` (CNPJs descobertos) e, para cada um, pagina `/v1/contratos` no ano | n8n |
| 7 | Callback por página: `POST /api/n8n/dados/lote` com `tipo=contratos` | n8n → Laravel |
| 8 | Callback final `POST /api/n8n/dados/concluida` (ou `erro`) | n8n → Laravel |
| 9 | Ao concluir, Laravel roda (síncrono) a **classificação por regras**, identifica Unyflex e recalcula `dg_resumos_municipio_ano` | Laravel |

Regras:

- O n8n **nunca grava no MySQL**, só chama as rotas do Laravel.
- Upsert idempotente: contratação e contrato por `numero_controle_pncp`; resultado por contratação + item + fornecedor; órgão e fornecedor por CNPJ (validado).
- Status: `pendente → em_andamento → concluida | erro`; campo `etapa` (`contratacoes|contratos|classificacao`). Parada há mais de 30 min = "travada", com botão retomar (a partir de etapa, mês, modalidade e página gravados).
- Respeitar o PNCP: pausa curta entre chamadas e retry com backoff (3 tentativas) em 429/5xx.
- Reprocessar uma coleta **não apaga** classificações manuais nem campos internos.

---

## 7. Regras de negócio

### 7.1 Valor considerado (evitar contagem dupla)

Para cada contratação, o valor por fornecedor é calculado nesta ordem:

1. Se há **contratos/empenhos** ligados (`numeroControlePncpCompra`): soma de `valorGlobal` por fornecedor → `fonte_valor = contrato`;
2. senão, se há **resultados**: soma de `quantidadeHomologada × valorUnitarioHomologado` por fornecedor → `fonte_valor = resultado`;
3. senão, `valorTotalHomologado` da contratação, fornecedor desconhecido → `fonte_valor = homologado`;
4. senão, só estimado → `fonte_valor = estimado`, **fora dos totais**, mas visível com alerta.

Contratos sem contratação ligada entram por conta própria (também classificados).

Essa decomposição fica materializada em `dg_valores` (uma linha por contratação/contrato × fornecedor), que é a base de todos os totais.

### 7.2 Classificação de categoria

Categorias: `capacitacao` (cursos, treinamentos, inscrições em eventos, seminários, congressos, EAD), `consultoria`, `outros`.

1. **Amparo legal** art. 74, III, "f" → `capacitacao` (alta confiança);
2. **Regras de palavras-chave** (`dg_regras_classificacao`) sobre objeto, informação complementar e descrição dos itens, com termos de inclusão e exclusão e peso (ex.: inclui "capacitação", "treinamento", "curso", "inscrição", "seminário", "congresso"; exclui "capacitação de rede", "curso d'água" etc.);
3. Fornecedor que é CNPJ próprio → `capacitacao`;
4. **IA (Fase 2)** para os casos ambíguos, gravando custo em `dg_execucoes`;
5. **Manual** sempre vence: `categoria_origem = manual` nunca é sobrescrita por reprocessamento.

### 7.3 Unyflex

- CNPJs próprios em `dg_cnpjs_proprios` (configurável na tela). Já conhecido: UNYFLEX - UNYGOV `55.930.096/0001-89`; os demais CNPJs do grupo o Paulo cadastra.
- `is_unyflex` é derivado do fornecedor; os campos `vinculo_interno` e `observacao_interna` na contratação servem para a separação interna (turma, venda, proposta).

### 7.4 LGPD

- Fornecedor **pessoa física** (comum em inexigibilidade de instrutor): **não gravar nome nem CPF**. Gravar o valor em `dg_valores` com `tipo_pessoa = PF` e fornecedor nulo, exibido como "Pessoa física (não identificada)".
- Dados de órgão público e de PJ: uso gerencial interno.

---

## 8. Modelo de dados (prefixo `dg_`)

Todas as tabelas: InnoDB, utf8mb4, `created_at` e `updated_at`.

- **`dg_usuarios`**: `nome`, `email` (unique), `password`, `papel` (`admin|gestor|consulta`), `ativo`, `remember_token`, `ultimo_login_em`.
- **`dg_municipios`**: `codigo_ibge` (unique), `nome`, `uf`, `cliente` (bool), `cliente_desde` (null), `observacoes`, `ultima_coleta_em`.
- **`dg_orgaos`**: `cnpj` (unique), `razao_social`, `esfera`, `poder`, `codigo_ibge`, `tipo` (`prefeitura|camara|autarquia|fundo|consorcio|rpps|outro`, inferido pelo nome e editável).
- **`dg_coletas`**: `usuario_id`, `codigo_ibge`, `ano`, `status`, `etapa`, `cursor` (json: mês, modalidade, página, órgão atual), `erro_mensagem`, `total_contratacoes`, `total_contratos`, `total_orgaos`, `iniciada_em`, `concluida_em`, `lote_recebido_em`.
- **`dg_contratacoes`**: `numero_controle_pncp` (unique), `coleta_id`, `orgao_id`, `codigo_ibge`, `ano_compra`, `sequencial_compra`, `modalidade_id`, `objeto` (text), `informacao_complementar` (text), `amparo_legal_codigo`, `amparo_legal_nome`, `valor_estimado`, `valor_homologado`, `data_publicacao`, `situacao`, `categoria`, `categoria_origem` (`amparo|regra|proprio|ia|manual`), `categoria_confianca`, `revisado_por` (null), `vinculo_interno`, `observacao_interna`, `payload` (json resumido).
- **`dg_contratacao_itens`**: `contratacao_id`, `numero_item`, `descricao`, `material_ou_servico`, `quantidade`, `valor_unitario_estimado`, `valor_total`, `tem_resultado`, `situacao`. Unique `contratacao_id + numero_item`.
- **`dg_resultados`**: `item_id`, `fornecedor_id` (null se PF/PE), `tipo_pessoa`, `quantidade_homologada`, `valor_unitario_homologado`, `valor_total` (calculado), `data_resultado`, `situacao`. Unique `item_id + fornecedor_id + tipo_pessoa` (tratar null com chave técnica).
- **`dg_contratos`**: `numero_controle_pncp` (unique), `numero_controle_compra` (null), `contratacao_id` (null), `orgao_id`, `fornecedor_id` (null se PF), `tipo_pessoa`, `tipo_contrato`, `objeto`, `valor_inicial`, `valor_global`, `data_assinatura`, `vigencia_inicio`, `vigencia_fim`, `categoria`, `categoria_origem`, `payload`.
- **`dg_fornecedores`**: `cnpj` (unique), `razao_social`, `porte`, `natureza_juridica`, `uf`, `municipio`, `cnae_principal` (Fase 2), `marcado_concorrente` (bool).
- **`dg_cnpjs_proprios`**: `cnpj` (unique), `nome`, `ativo`.
- **`dg_valores`**: `origem_tipo` (`contratacao|contrato`), `origem_id`, `codigo_ibge`, `orgao_id`, `ano`, `fornecedor_id` (null), `tipo_pessoa`, `categoria`, `valor`, `fonte_valor`, `is_unyflex`. Recalculada por contratação/contrato; índice em `codigo_ibge + ano + categoria`.
- **`dg_resumos_municipio_ano`**: `codigo_ibge`, `ano` (unique juntos), `total_contratado`, `total_capacitacao`, `total_unyflex`, `qtd_contratacoes`, `qtd_capacitacao`, `qtd_sem_fornecedor`, `qtd_so_estimado`, `recalculado_em`.
- **`dg_regras_classificacao`**: `tipo` (`amparo|inclui|exclui`), `termo`, `campo` (`objeto|item|amparo`), `categoria`, `peso`, `ativo`.
- **`dg_execucoes`**: mesma estrutura de `forn_execucoes` (`tipo`, `referencia_tipo`, `referencia_id`, `workflow`, `status`, tempos, `modelo_ia`, tokens, `custo_estimado`, `resumo`, `erro`).

---

## 9. Integração com a Claude Platform (Fase 2)

- `App\Services\DadosGerenciais\ClaudeService` via `Http` do Laravel, envs `DADOS_ANTHROPIC_API_KEY`, `DADOS_ANTHROPIC_MODEL` (padrão `claude-sonnet-5-5`), `DADOS_ANTHROPIC_TIMEOUT`.
- Uso: classificar contratações ambíguas em lote (objeto + itens → categoria + confiança + justificativa curta). Toda chamada grava `dg_execucoes` com tokens e custo.

---

## 10. Fases

| Fase | Entrega |
|---|---|
| **0 — Fundação** | Config, guard e `dg_usuarios`, login, layout verde, menu com placeholders, dashboard inicial, CRUD de usuários, importação de municípios PR/SC (IBGE), CNPJs próprios, SQL da fase |
| **1 — Coleta e ficha do município** | Coletas município+ano (contratações, itens, resultados, contratos), callbacks, valor considerado, classificação por amparo + regras, identificação Unyflex, resumo anual, ficha do município com todas as abas, contratações, fornecedores, execuções, workflow n8n em JSON |
| **1.1 — Lote e mercado** | Coleta em lote (UF, meso/microrregião, filtro) com fila de concorrência global configurável, pausar/retomar/cancelar, reenvio automático (15 min, 1 h, 3 h → "falhou"), redução por 429 com volta automática, comando `dados:fila` no agendador; coleta de mercado por UF (dispensa e inexigibilidade, mês a mês), cobertura parcial nos resumos, ficha e painel. Ver §13 |
| **2 — Mercado e IA** | Classificação por IA dos ambíguos, aba Mercado (municípios que compram capacitação sem Unyflex, clientes que pararam), ranking regional de concorrentes, CNAE dos fornecedores, exportação CSV/XLSX da ficha |
| **3 — Cobertura** | Avaliar dados abertos TCE-PR/TCE-SC para preencher lacunas e valores pagos; leitura de PDF anexo quando não houver fornecedor |

---

## 11. API do PNCP — confirmado em chamadas reais (02/12/2026)

Prevalece sobre a seção 5.1 onde houver diferença.

- **Amparo legal**: art. 74, III, "f" da Lei 14.133 = **código 13** (`/api/pncp/v1/amparos-legais`). Também entra o **110** (Lei 13.303, art. 30, II, "f"), com o mesmo texto, para estatais.
- `/v1/contratacoes/publicacao`: obrigatórios `dataInicial`, `dataFinal` (yyyyMMdd), `codigoModalidadeContratacao`, `pagina`; `tamanhoPagina` **máximo 50** (51 dá HTTP 400). A lista **não** traz `temResultado`; só o item traz.
- `/v1/contratos`: obrigatórios só `dataInicial`, `dataFinal`, `pagina`; `cnpjOrgao` opcional; **sem filtro por município** (busca por órgão); **não existe `niFornecedor`**; `tamanhoPagina` até 500. **Lento**: ~35 s por mês de um órgão; janela de 3 meses estourou 60 s. Fatiar por mês, timeout de 120 s.
- `tipoContrato` vem como objeto `{id, nome}`; o contrato traz `anoContrato` e `sequencialContrato`.
- Itens aceitam `tamanhoPagina=500`.
- Teste em Medianeira-PR: inexigibilidade com amparo 13, resultado CEAP BRASIL, 2 × R$ 2.897,00 = R$ 5.794,00.
- Links do portal (`/app/editais/...`, `/app/contratos/...`): o portal responde 200 para qualquer endereço; confirmar abrindo um registro real no navegador.

---

## 12. Decisões (02/12/2026)

1. **Ano de referência**: contratação pelo ano da publicação no PNCP (`ano`); contrato ligado herda o ano da contratação; contrato sem contratação ligada usa o ano da `dataAssinatura`. A etapa de contratos busca o ano inteiro **mais os 3 primeiros meses do ano seguinte** (configurável). Quando um contrato cai em outro ano, o resumo **daquele ano** também é recalculado (se o município/ano já existir).
2. **Contrato × empenho da mesma compra**: por contratação e fornecedor, somar os contratos que não são empenho; só se não houver nenhum, somar os empenhos. Confirmar o id de "empenho" em `tipoContrato` na tabela de domínio (o plano usa 7).
3. **Totais Unyflex**: gravar `total_unyflex` (qualquer categoria) e `total_unyflex_capacitacao` (base do % sobre a capacitação).
4. **Etapa de contratos**: dois modos na criação da coleta — **completa** (padrão: todos os órgãos do município, necessária para "total contratado" e para contratos sem contratação ligada) e **rápida** (só órgãos com contratação de capacitação no ano). "Todos os clientes" usa o modo escolhido; a fila roda em sequência e pode levar horas, rodar fora do horário comercial.
5. **Exportação CSV**: fica para a Fase 2.
6. **Regras de exclusão adicionais**: `concurso público`, `processo seletivo`, `transporte escolar`, `transporte universitário` (evitam falso positivo com "inscrição" e "curso").

---

## 13. Fase 1.1 — Coleta em lote e coleta de mercado (03/12/2026)

SQL: `database/dados-gerenciais/003_fase1_1.sql` (idempotente; roda depois do 001 e do 002). Sem ele, tudo continua como na Fase 1 (`Instalacao::fase11()`).

### 13.1 Lotes e fila

- **Lote** (`dg_coleta_lotes`): criado pela prévia em Coletas → "Coletar em lote" (UF, mesorregião, microrregião do IBGE, filtro *todos / só clientes / só não coletados no ano*, ano, modo) ou "Coleta de mercado" (UF + ano). Gera uma coleta `na_fila` por município (ou por mês, no mercado).
- **Pular / forçar**: sempre pula quem tem coleta ativa (na fila, pendente, em andamento) no ano — "forçar" **nunca** duplica coleta ativa. Sem forçar, pula quem já tem coleta concluída no mesmo modo; a **completa concluída também cobre a rápida**.
- **"Todos os clientes"** virou atalho do lote com filtro *só clientes* (sem o 003, segue a fila sequencial antiga por `grupo`).
- **Concorrência global** (`FilaService`): no máximo `DADOS_COLETA_CONCORRENCIA` (padrão 2, máximo 3) coletas pendentes/em andamento ao mesmo tempo, somando todos os lotes e as avulsas. Coleta travada (sem sinal há 30 min) não segura vaga. A linha única de `dg_fila_estado` é travada (`FOR UPDATE`) ao pegar uma vaga.
- As vagas são preenchidas a cada callback de concluída/erro/cancelada e pelo **`dados:fila`** (agendador, a cada minuto, `withoutOverlapping(10)`). Se o disparo no n8n falhar, a fila para naquela volta (não queima o lote inteiro com o n8n fora do ar).
- **Pausar** = não dispara novas (as que rodam terminam). **Cancelar** = as da fila e as com erro viram `cancelada`; as que rodam também (o n8n recebe 409 no próximo lote e para).
- **Reenvio automático**: coleta de lote com erro (callback de erro ou travada) volta para a fila **a partir do cursor** depois de 15 min, 1 h e 3 h (`DADOS_COLETA_REENVIO_MIN`). Depois da 3ª, status **`falhou`** + registro em Execuções (tipo *Fila de coletas*, workflow `coleta-falhou`, ligado ao lote); a fila segue. O botão **"Reenviar as com erro"** devolve as com erro **e as que falharam** (tentativas zeradas) e reabre o lote, se estava concluído.
- **Tela do lote**: total, concluídas, rodando, na fila, com erro, falharam, canceladas; tempo restante e **previsão de término (dd/mm/aaaa hh:mm)** = ⌈restantes ÷ concorrência⌉ × média das concluídas do lote (antes da primeira: estimativa por órgãos, ou ~2,5 h por mês no mercado).

### 13.2 429 do PNCP

- Os workflows contam as respostas HTTP 429 e mandam o número no campo `pncp_429` do callback seguinte (`dg_pncp_429`).
- **3 respostas em 10 min** (`DADOS_COLETA_429_LIMITE`, `DADOS_COLETA_429_JANELA_MIN`), ou uma coleta que falha por 429, reduzem a concorrência para **1**. A queda é registrada em Execuções (workflow `concorrencia`).
- Volta **sozinha** ao valor configurado depois de **2 h sem nenhum 429** (`DADOS_COLETA_429_VOLTA_MIN`, contadas da queda ou do último 429), ou pelo botão **"Voltar para N"** (registra quem clicou). As duas voltas também vão para Execuções.

### 13.3 Coleta de mercado por UF

- Uma coleta = **UF + mês** (`modo = mercado`, `codigo_ibge` nulo, `uf`, `mes`). O lote cria as 12 partes do ano (até o mês corrente no ano atual), na mesma fila.
- Workflow **`coleta-uf`** (`docs/dados-gerenciais/n8n/coleta-uf.json`, env `DADOS_N8N_WEBHOOK_COLETA_UF`): `/v1/contratacoes/publicacao` com `uf=`, modalidades **8 (dispensa) e 9 (inexigibilidade)**, 50 por página, com itens e resultados das contratações municipais da UF; **sem etapa de contratos**.
- O Laravel distribui cada contratação pelo `unidadeOrgao.codigoIbge`, mantém o filtro de esfera municipal e descarta (contadores): outra esfera, outra UF, município fora de `dg_municipios`.
- Depois das páginas, o n8n chama `POST /api/n8n/dados/coletas/{id}/recalcular` até `restantes = 0`: classificação, valores e resumo de um bloco de municípios por chamada (~25 s, `recalculo_segundos_por_chamada`). Depois, `concluida`.
- **Estimativa** (medida em 03/12/2026): ~36 s por página (o tamanho não muda o tempo) + ~1,4 s por contratação municipal. PR ≈ 58 mil contratações/ano (73% municipais) → ~29 h em fila de 1, **~15 h com 2**. SC ≈ 57 mil (87% municipais) → ~31 h, **~16 h com 2**. Nenhum 429 com 4 chamadas paralelas.

### 13.4 Cobertura parcial

- `dg_resumos_municipio_ano.cobertura`: `completa` / `rapida` (coleta do município concluída) ou `mercado` (só a coleta de mercado da UF no ano). O mercado **nunca rebaixa** uma completa/rápida.
- Com `mercado`, o **total contratado é parcial** (só dispensa e inexigibilidade, sem contratos): selo "parcial" na lista de municípios e no KPI da ficha, aviso no topo da ficha, asterisco no histórico e contagem no painel.

### 13.5 Regiões do IBGE

- `dg_municipios` ganhou `mesorregiao_id/mesorregiao/microrregiao_id/microrregiao`. São preenchidas por `php artisan dados:importar-municipios PR SC` (a mesma API do IBGE; não mexe em cliente nem observações).

### 13.6 Disco, janela de pausa e vigia do agendador (aprovação de 04/12/2026)

- **Disco** (`DiscoService`): criar lote (prévia, "Todos os clientes", mercado), **retomar** lote e **"Reenviar as com erro"** são recusados se o espaço livre ficar abaixo de **15%** (`DADOS_DISCO_MIN_PCT`) **ou** de **5 GB** (`DADOS_DISCO_MIN_GB`). A fila também não despacha parte nova nessa situação (as que rodam terminam). Sem conseguir medir, recusa (falha fechada); `DADOS_DISCO_VERIFICAR=false` desliga.
- O caminho medido é `DADOS_DISCO_CAMINHO` (vazio = pasta da aplicação). **Precisa estar no mesmo disco do datadir do MySQL**; se o MySQL mudar de disco/servidor, aponte para lá.
- A tela Coletas mostra o espaço livre, os mínimos e o **tamanho atual de cada tabela `dg_`** (information_schema, estatística atualizada na hora; linhas do InnoDB aproximadas). A prévia avisa quando a criação vai ser recusada.
- **Janela de pausa** `DADOS_COLETA_PAUSA` (padrão **05:30-08:00**, horário de Brasília; vazio desliga; aceita janela que passa da meia-noite): a fila não despacha partes novas, porque as buscas recorrentes do Fornecedores consultam o PNCP às 6h. As que estão rodando continuam. Aviso nas telas Coletas e do lote, e o `dados:fila` imprime o motivo.
- **Estimativa de disco da coleta de mercado** (amostra real de 04/12/2026: junho/2025, 7 páginas sorteadas por UF — 4 de dispensa, 3 de inexigibilidade, 350 contratações por UF — gravadas pelo `ColetaLoteService` com recálculo num MySQL 8 descartável e extrapoladas para 12 meses). Só as contratações **municipais** são gravadas (PR ~57%, SC ~84% das publicadas):

  | UF / ano | Contratações | Itens | Resultados | Valores | Tabelas (dados + índices) | Binlog do MySQL |
  |---|---|---|---|---|---|---|
  | PR | ~35 mil (de ~62 mil publicadas) | ~125 mil | ~49 mil | ~36 mil | **~190 MB** (contratações 124, itens 48, resultados 12, valores 9) | ~235 MB |
  | SC | ~59 mil (de ~71 mil) | ~174 mil | ~141 mil | ~61 mil | **~325 MB** (210, 56, 44, 14) | ~390 MB |

  ~5,6 KB por contratação municipal, dos quais ~2,4 KB são o `payload` JSON. Órgãos, fornecedores e resumos somam poucos MB. O binlog (ativo por padrão no MySQL 8, `binlog_expire_logs_seconds` = 30 dias) cresce ~6,8 KB por contratação gravada e **de novo a cada regravação** (reenvio, forçar). Pico de um ano de PR + SC: **~0,5 GB de tabelas + ~0,6 GB de binlog**. Margem de erro: um mês × 12 (sazonalidade) e ~7% das páginas do mês.
- **Vigia do agendador**: cada volta completa do `dados:fila` grava `dg_fila_estado.ultima_volta_em`. Na tela de um lote ativo ou pausado, aviso vermelho se não houve volta nos últimos **5 min** (`DADOS_FILA_ALERTA_MIN`) ou nunca houve.

### 13.7 Testes

`php tests/dados-gerenciais/rodar.php` sobe um MySQL 8 descartável e roda `fase1.php` (001 + 002, sem o 003: comportamento antigo), `fase1_1.php` (001 + 002 + 003) e as simulações dos dois workflows do n8n (`tests/dados-gerenciais/n8n/simular.mjs` e `simular-uf.mjs`).
