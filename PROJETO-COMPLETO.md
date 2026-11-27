# Unyflex Digital — Documentação completa do projeto

> Mapa de todo o código, para organizar o que existe e planejar módulos novos.
> Gerado em 2026-11-27, a partir do commit `630a9ae`, só com leitura de código (nada foi rodado contra o banco).
> Itens marcados **(incerto)** não foram confirmados em execução.
> Complementa o `RESUMO-PROJETO.md` (foco em matrículas e cursos modulares) e o `CLAUDE.md`.

---

## Sumário

1. [Visão geral e arquitetura](#1-visão-geral-e-arquitetura)
2. [Mapa de módulos (inventário e maturidade)](#2-mapa-de-módulos-inventário-e-maturidade)
3. [Autenticação, papéis e permissões](#3-autenticação-papéis-e-permissões)
4. [Domínio central: alunos, turmas, painéis, matrículas, assinaturas](#4-domínio-central)
5. [Site público](#5-site-público)
6. [Checkout e pagamentos (Asaas)](#6-checkout-e-pagamentos-asaas)
7. [Rastreamento: referral e funil](#7-rastreamento-referral-e-funil)
8. [AVA (área do aluno)](#8-ava-área-do-aluno)
9. [Provas e certificados](#9-provas-e-certificados)
10. [Área do Assinante e catálogo](#10-área-do-assinante-e-catálogo)
11. [Vitrine pública /assinatura](#11-vitrine-pública-assinatura)
12. [Cursos Modulares (apostila → IA)](#12-cursos-modulares-apostila--ia)
13. [Admin: comercial, financeiro, analytics](#13-admin-comercial-financeiro-analytics)
14. [Blog](#14-blog)
15. [Mídias sociais (Instagram)](#15-mídias-sociais-instagram)
16. [Lead magnet: Guia de Licitações](#16-lead-magnet-guia-de-licitações)
17. [Proposta comercial](#17-proposta-comercial)
18. [AMAI (gestão de consórcio de municípios)](#18-amai)
19. [ARP (código órfão)](#19-arp-código-órfão)
20. [Integração n8n: padrão comum](#20-integração-n8n-padrão-comum)
21. [Banco de dados: tabelas e scripts SQL](#21-banco-de-dados)
22. [Configuração e variáveis de ambiente](#22-configuração-e-variáveis-de-ambiente)
23. [Front-end: layouts, CSS, JS, CDN](#23-front-end)
24. [Console e agendamentos](#24-console-e-agendamentos)
25. [Código morto e arquivos-snippet](#25-código-morto-e-arquivos-snippet)
26. [Pontos de atenção priorizados](#26-pontos-de-atenção-priorizados)
27. [Guia para adicionar um módulo novo](#27-guia-para-adicionar-um-módulo-novo)

---

## 1. Visão geral e arquitetura

| Item | Valor |
|---|---|
| Stack | Laravel 10, PHP 8.1, MySQL **8+** (o catálogo usa funções de janela) |
| Front | Blade + Bootstrap 5.3.3 + Lucide via CDN. **Sem Vite nos layouts**: CSS e JS ficam direto em `public/` |
| Dependências PHP | Só o skeleton: guzzle, laravel/framework, sanctum, tinker. **Não há lib de PDF nem de Excel.** PDFs saem de views HTML com `window.print()` |
| Banco | MySQL **de produção**, compartilhado com unyflex.com.br. Não há migrations para as tabelas legadas; as novas são criadas por `.sql` rodados à mão |
| Idioma | Código, rotas, views e textos em português |
| Auditoria | `Classes`, `Panel`, `Teacher` e `ModularCourse` gravam `log = Auth::user()->name` no create/update |
| IA | Toda geração é terceirizada para workflows **n8n** (blog, social, cursos modulares, provas de painel, WhatsApp do guia) |
| Pagamento | Asaas (cartão, PIX, boleto) |
| Arquivos | Uploads e arquivos gerados vão para `public/` via `public_path()`, sem disks do Laravel. Algumas mídias legadas vêm de domínios externos (unyflex.com.br, unygov.com.br) |

### Superfícies (um monolito, várias áreas)

| Área | Prefixo | Layout | Quem acessa |
|---|---|---|---|
| Site público | `/`, `/minisseries`, `/sobre`, `/contato`, `/lp/*`, `/view/*` | `layouts/site` | todos |
| Blog | `/blog`, `/categoria`, `/tag` | `layouts/blog` | todos |
| Vitrine da Assinatura | `/assinatura/*` | `layouts/vitrine` | todos (órgãos públicos; conversão pelo WhatsApp) |
| Lead magnet | `/guia-licitacoes` | próprio (`guia/*`) | todos |
| Checkout | `/checkout/*`, `/comprarealizada` | `layouts/site` | todos |
| Certificado público | `/certificado/validar/{token}` | `layouts/site` | todos |
| AVA (aluno) | `/dashboard/*` | `layouts/app` | logado |
| Área do Assinante | `/assinante/*` (+ player em `/dashboard/player`) | `layouts/assinante` | assinatura vigente |
| Gestão AMAI | `/amai/*` | `layouts/assinante` | vínculo AMAI master ou ponto focal |
| Admin | `/admin/*` | `layouts/admin` | `power >= 13` |
| API (callbacks) | `/api/n8n/*` | — | n8n, com header `X-Webhook-Secret` |
| Webhook | `/webhooks/asaas` | — | Asaas, com header `asaas-access-token` |

### Camadas de código

```
routes/web.php, routes/api.php           (únicos arquivos de rota carregados)
app/Http/Middleware                     TrackReferral, TrackFunnel (globais), IsAdmin, HasAdminPermission,
                                        EnsureSubscriber, AmaiPapel
app/Http/Controllers                    site público, checkout, webhook
app/Http/Controllers/Ava                AVA + assinante
app/Http/Controllers/Admin              admin (AdminController = 1126 linhas, faz quase tudo do legado)
app/Http/Controllers/Amai               gestão AMAI
app/Services                            regras de negócio (Checkout, Asaas, Funnel, AssinanteCatalogo,
                                        AssinaturaVitrine, CertificadosAluno, PanelProva, Amai)
app/Models                              Eloquent sobre o schema legado + tabelas novas
app/DTOs, Events, Listeners, Mail, Rules, Enums, Traits
database/*.sql                          DDL das tabelas novas (rodar à mão)
config/{asaas,assinante,assinatura_vitrine,cursos_modulares,blog,social,amai}.php
```

---

## 2. Mapa de módulos (inventário e maturidade)

| # | Módulo | Estado | Principais arquivos |
|---|---|---|---|
| 1 | Site público (home, minisséries, LPs, sobre, contato) | Funcionando; **o formulário de contato não envia nada** | `HomeController`, `CursoController`, `CursoLandingController`, `PageController` |
| 2 | Checkout Asaas (minissérie) | Funcionando | `CheckoutController`, `CheckoutService`, `AsaasService`, `WebhookController` |
| 3 | Referral (link do vendedor) e funil | Funcionando, com bugs nos relatórios | `TrackReferral`, `TrackFunnel`, `FunnelService` |
| 4 | AVA do aluno matriculado | Funcionando; parte das métricas é estimada ou mockada | `DashboardController`, `Ava\*` |
| 5 | Provas e certificados de painel e turma | Funcionando; **gabarito exposto no HTML** | `PlayerController`, `PanelProvaService`, `PanelProva`, `PanelCertificate`, `ClassCertificate` |
| 6 | Área do Assinante e catálogo | Funcionando | `SubscriptionAreaController`, `AssinanteCatalogoService` |
| 7 | Vitrine `/assinatura` | Funcionando; textos com [CONFIRMAR]/[PREENCHER] | `AssinaturaVitrineController/Service`, `config/assinatura_vitrine.php` |
| 8 | Cursos Modulares (apostila → IA) | Funcionando no admin; **sem venda** (só matrícula manual) | `ModularCourseController` e satélites, `ModularStudyController` |
| 9 | Admin: dashboard, alunos, matrículas, assinaturas | Funcionando | `AdminController`, `SubscriptionController`, `EnrollmentScope` |
| 10 | Admin: financeiro, analytics, referral, funil, meu link | Funcionando (com bugs pontuais) | `AdminController` |
| 11 | Admin: cursos legados (Classes, Panels, Vídeos, Materiais) | Funcionando; **"adicionar material ao painel" dá erro 500** (view inexistente) | `AdminController` |
| 12 | Admin: relatórios, vendas, cupons, certif., suporte, equipe, permissões, logs, integrações, config | **Stubs** (`em-breve.blade.php`) | `AdminController` |
| 13 | Blog + gerador IA | Funcionando; status `agendado` nunca publica | `Blog*Controller`, `BlogPost` |
| 14 | Social (Instagram): geração, aprovação e publicação | Funcionando (feed e story; reel e carrossel ainda não) | `Social*Controller`, `config/social.php` |
| 15 | Guia de Licitações (lead magnet) + leads no admin | Funcionando; WhatsApp ainda é placeholder | `GuiaLicitacoesController`, `LeadsGuiaController` |
| 16 | Proposta comercial (HTML para imprimir) | Funcionando; nada é gravado | `PropostaController` |
| 17 | AMAI (gestão de usuários por município) | Funcionando | `Amai\GestaoController`, `AmaiService` |
| 18 | ARP (riscos psicossociais) | **Órfão e quebrado**: sem rota e com dependências inexistentes | `ColaboradorArpController`, `ArpCalculationService` |

---

## 3. Autenticação, papéis e permissões

### 3.1 Login e senha (`AuthController`)

| Rota | O que faz |
|---|---|
| `GET/POST /login` | Rate limit de 5 tentativas por `email|ip` (60 s). Se houver `student_id`, grava `AccessLog::registrar('login')`. Destino: `power >= 13` → `admin.dashboard`; senão `intended(User::rotaHome())` |
| `GET/POST /esqueci-senha` | Broker padrão do Laravel (`password_reset_tokens`, 60 min) |
| `GET /redefinir-senha/{token}`, `POST /redefinir-senha` | Redefine a senha e já loga o usuário |
| `POST /logout` | Encerra a sessão |

- O e-mail de reset é a notificação **padrão do Laravel, em inglês**: `config/app.php` tem `locale='en'` e não existe pasta `lang/`.
- **`User::rotaHome()`** é a regra única de "para onde mandar":
  1. assinatura vigente → `assinante.home`;
  2. já teve assinatura, ela venceu e não tem minissérie `checked` → `assinante.expirada`;
  3. senão → `dashboard`.

### 3.2 Papéis (`users.power`, `App\Enums\AdminRole`)

| power | Papel | Acesso |
|---|---|---|
| ≥ 14 | Super Admin | tudo |
| 13 | Comercial | dashboard, alunos, matrículas e assinaturas, **filtrados pela carteira** (`wallet = users.name`) |
| ≤ 10 | Aluno | AVA e assinante |

O AMAI tem papéis próprios (`amai_vinculos.papel`), independentes do `power`. Ver §18.

### 3.3 Middleware

| Alias | Classe | Regra |
|---|---|---|
| `admin` | `IsAdmin` | 403 se não logado ou se `power < 13` |
| `admin.can:<gate>` | `HasAdminPermission` | Sem login → login; sem permissão → 403 em JSON, ou redirect para o dashboard com flash |
| `subscriber` | `EnsureSubscriber` | Sem assinatura vigente → `assinante.expirada` ou `dashboard` |
| `amai.papel:<papéis>` | `AmaiPapel` | Sem a tabela → página "indisponível"; sem vínculo → 404 |
| globais | `TrackReferral`, `TrackFunnel` | Rodam em toda requisição (ver §7) |

### 3.4 Gates (`AuthServiceProvider`)

| Gate | Regra |
|---|---|
| `admin.alunos`, `admin.matriculas` | power ≥ 13 |
| `admin.super`, `admin.blog`, `admin.social`, `admin.financeiro`, `admin.analytics`, `admin.cursos`, `admin.relatorios`, `admin.config`, `admin.equipe`, `admin.permissoes`, `admin.logs`, `admin.integ` | power ≥ 14 |
| `admin.access`, `admin.dashboard`, `admin.comercial` | Definidos, mas **não usados** |

### 3.5 Escopo de carteira (`App\Traits\EnrollmentScope`)

- `enrollmentQuery()` parte de `Enrollment::reais()`, que exclui o plano `TESTE`. Para o comercial, acrescenta `where wallet = auth()->user()->name`.
- Expõe também `isComercial()`, `isSuperAdmin()` e `carteiraAtual()`.
- **Toda consulta do admin sobre matrículas e alunos deve passar por aqui.**

> ⚠️ **Rotas do grupo `admin` sem gate**, que o comercial acessa pela URL mesmo quando o menu esconde: Assinaturas (CRUD e cancelamento de qualquer aluno), Leads do Guia (com export CSV), Proposta, Certif. e Suporte.

---

## 4. Domínio central

### 4.1 Entidades legadas

| Model | Tabela | Notas |
|---|---|---|
| `Student` | `students` | Cliente. `status` able/disabled, `minisserie='1'`, `cargo`, `entidade`. `isAssinante()`, `assinaturaVigente()`, `idsTeste()` |
| `User` | `users` | Login. `student_id`, `power`, `funcao`, `setor`, `telefone`. Helpers de assinatura e minissérie, `rotaHome()`, `avatar_url` (unyflex.com.br/storage/usuarios) |
| `Classes` | `classes` | Turma. **Minissérie** = `express='1'`. **Gravada** = `unyflex=1, express='0'`. À venda quando `status='able'`. `valor`, `photo`, `workload`, `slug` |
| `Panel` | `panels` | Módulo da turma (`classes_id`). Na UI do admin aparece como "Temporada". `content` serve de fonte da prova. `start_time` e `horario` definem a ordem. `teacher_id` |
| `VideoLesson` | `video_lessons` | "Cápsula" (`panel_id`): `titulo`, `link`, `tasting_link`, `bkp_link`, `source` (youtube) |
| `Material` | `materials` | `name`, `file_name` (arquivo em unygov.com.br/storage/materials), `type` (PDF, PODCAST, …) |
| `MaterialPanels` | `material_panels` | Pivot material ↔ painel |
| `Teacher` / `TeachersNotas` | `teachers` / `teachers_notas` | Professor do painel |
| `Question` | `questions_test` | Via `question_panels`. A relação `alternatives()` aponta para uma classe que não existe |
| `Degree`, `Token` | `degree`, `tokens_certificates` | **Mortos** (só aparecem em imports) |
| `ViewsMinisserie` | `views_minisseries` | Progresso: `id_user`, `classes_id`, `panel_id`, `video_id` |
| `ViewsMaterialsMinisserie` | `views_materials_minisseries` | Material aberto (`id_user`, `material_id`). Existe um `ViewsMaterialMinisserie` duplicado e sem uso |
| `AccessLog` | `access_logs` | `login`, `curso_view` (com `detail` "Minissérie: …", "Curso gravado: …", "Modular: …"). `registrar()` nunca lança exceção |

### 4.2 Matrícula (`enrollments`, model `Enrollment`)

- **Campos:** `student_id`, `classes_id`, `modality` (`minisserie | distance_learning | in_person | hybrid`), `value`, `discount`, `final_value`, `payment_method`, `status`, `start_date`, `end_date`, `payday`, `transaction_code` (id do Asaas), `wallet` (vendedor), `plano`, `log`, `canceledLog`, `canceledData`, `id_antiga`.
- **Status:** `checked` (pago) | `not_checked` (pendente) | `scheduled_billing` | `canceled`.
- **Scope `reais()`:** exclui `plano='TESTE'`.
- **Origens:** o checkout público (§6) e o admin manual (§13).

### 4.3 Assinatura (`subscriptions`, model `Subscription`)

- **Campos:** `student_id`, `status` (`ativo | cancelado`; "expirada" é calculado), `start_date`, `end_date`, `plano`, `observacao`, `created_by`.
- **Scopes:**
  - `vigentes()`: ativo e `end_date >= hoje`;
  - `reais()`: exclui `TESTE`, `AMAI` e `ANUAL AMAI`;
  - `amai()`.
- **Criada e renovada só pelo admin** (ou pelo AMAI). Não há venda de assinatura pelo checkout; a vitrine converte pelo WhatsApp.

### 4.4 Matrícula modular (`modular_enrollments`)

É separada de `enrollments`.

| Campo | Valores |
|---|---|
| `status` | `ativo`, `pendente`, `cancelado` |
| `source` | `manual`, `compra` |

Só existe a matrícula manual pelo admin. Não tem `wallet` e não passa pelo `EnrollmentScope`. Ver §12.

### 4.5 Usuários e contas de teste

- `Student::idsTeste()` e `userIdsTeste()` identificam contas de teste por `BINARY plano='TESTE'`. `Subscription::userIdsAmai()` faz o mesmo para os usuários AMAI.
- Os KPIs do admin excluem esses dois grupos (menos o `meuLink` e o `referralAnalytics`, ver §26).

---

## 5. Site público

| URL | Controller | Observações |
|---|---|---|
| `/` | `HomeController` | Minisséries `express='1'`, `able` e `id > 1900` (valor fixo no código) |
| `/minisseries` | `CursoController@index` | Mesma query |
| `/minisseries/{slug}` | `CursoController@show` | `->first()` **sem `firstOrFail`** (slug inválido → 500) e sem filtro de status. Exceção de slug fixa no código para "Transicao-e-Final-de-Mandato…" |
| `/minisseriespos/{slug}` | `CursoController@showPos` | Cópia literal de `show`, com outra view |
| `/view/minisseries/{slug}` | `CursoLandingController@show` | LP do curso. **Reusa o nome `curso.show`** e por isso "vence" no `route()` |
| `/lp/licitacoes/{slug}` | `CursoLandingController@showLicitacoes` | LP de licitações. Redirect automático para o checkout em 1,2 s (tráfego pago) |
| `/sobre`, `/contato` | `PageController` | `POST /contato` responde "enviado", mas **não envia** (TODO) |
| `/redirect` | `PageController@redirect` | Redirect fixo para `unyflexincompany.pages.net.br/...` |
| `/busca` | `SearchController` | JSON do dropdown do AVA. **Fica fora do grupo `auth`**: deslogado → 500 |
| `/sitemap.xml` | `SitemapController` | Inclui vitrine e blog; **não inclui** `/`, `/minisseries`, cursos, sobre, contato e guia |
| `/comprarealizada` | closure | Página pós-compra (o funil registra `converteu`) |

Menu do site (`partials/navbar`): Início, Minisséries, Sobre, Contato, Entrar e mini-carrinho. O rodapé tem vários `href="#"`.

---

## 6. Checkout e pagamentos (Asaas)

O fluxo é `CheckoutController` → `CheckoutRequest` → `CheckoutDTO::fromArray()` → `CheckoutService::processar()` → `AsaasService`.

1. Valida que a turma é uma minissérie à venda (`express='1'`, `status='able'`).
2. Resolve o aluno: procura por CPF e depois por e-mail. Se não existir, cria `Student` e `User` (`power=1`, senha = hash do CPF).
3. Bloqueia se já houver matrícula `checked` ou `scheduled_billing` na mesma turma.
4. Wallet = cookie `referral`:
   - se bater com o nome de um usuário `power=13`, usa esse nome;
   - se não bater, usa o token cru;
   - sem cookie, usa `"Matrícula automatica ASAAS"`.
5. Cria o cliente e a cobrança no Asaas e grava o `Enrollment` numa transação, com `modality='minisserie'`, `plano='Anual'`, `end_date` = hoje + 1 ano e `log='checkout_automatico'`.
6. **Cartão** aprovado (`CONFIRMED`/`RECEIVED`): matrícula `checked` e evento `PagamentoAprovado` (`EnviarAcessoListener`).
7. **PIX/Boleto**: matrícula `not_checked`. O front consulta `GET /checkout/status/{paymentId}` a cada 5 s.
8. **Webhook** `POST /webhooks/asaas`: sem CSRF, com header `asaas-access-token` comparado a `ASAAS_WEBHOOK_TOKEN`. Localiza a matrícula pelo `transaction_code`:
   - `PAYMENT_CONFIRMED`/`RECEIVED` → `checked` + `PagamentoAprovado`;
   - `PAYMENT_OVERDUE` → `not_checked`;
   - `PAYMENT_DELETED`/`REFUNDED` → `canceled`.
9. O funil registra `pagamento` e `converteu`.

O checkout **só vende `Classes` minissérie**. Curso Modular e Assinatura não são vendidos por aqui.

---

## 7. Rastreamento: referral e funil

Os dois são middleware **globais** e rodam em toda requisição.

| | `TrackReferral` | `TrackFunnel` |
|---|---|---|
| Gatilho | qualquer URL com `?ref=` | GET, exceto `admin`, `dashboard`, `api`, `webhooks` |
| Cookie | `referral` (token, 30 dias) | `_unyflex_sid` (32 hex, 1 ano) |
| Grava | `referral_clicks` (token, ip, cidade, estado, país) | `funnel_events` (session_id, etapa, origem, referral, classes_id, geo) |
| Geolocalização | `http://ip-api.com` **síncrono** (3 s) | `http://ip-api.com` **síncrono** (2 s) |

- **Etapas do funil:** `''` e `minisseries` → `visita`; `minisseries/*` → `visualizou`; `checkout` → `checkout`; `comprarealizada` → `converteu`. O `CheckoutService` também grava `pagamento` e `converteu`.
- A etapa **`carrinho`** existe no relatório, mas **nada a grava**: o `FunnelController` está sem rota.
- Os cookies estão em `EncryptCookies::$except` e ficam sem HttpOnly e sem Secure.
- **Carteira = nome do usuário comercial.** Renomear o usuário quebra a carteira, homônimos compartilham a mesma carteira e qualquer pessoa pode forjar `?ref=Nome`.

---

## 8. AVA (área do aluno)

Rotas `/dashboard/*` no grupo `auth`, com `layouts/app`. Menu: Dashboard, Minisséries, Modulares, Certificados, Perfil e Sair; a topbar tem a busca global.

| Tela | Controller | Regras |
|---|---|---|
| Dashboard | `DashboardController` | Matrículas `minisserie` do aluno, **de qualquer status**. Sequência de dias, tempo estimado (cápsulas × 12 min), "última cápsula", "em andamento", recomendados. **Certificados mockados com 0** |
| Meus cursos | `Ava\CursosAvaController` | Filtros: todos, em andamento, concluído, não iniciado. Badges por % de progresso |
| Player | `Ava\PlayerController@show` | Ver abaixo |
| Certificados | `Ava\CertificadosAvaController` | Assinante → `assinante.certificados`; senão lista via `CertificadosAlunoService` |
| Perfil | `Ava\PerfilController` | Troca a senha (exige a atual) e os dados (nome, e-mail, cargo → `funcao`, órgão → `setor`), espelhando em `students`. **Troca o e-mail sem pedir senha** |
| Modulares | `Ava\ModularStudyController` | Ver §12 |

### Player (`PlayerController`, 820 linhas)

**Regras de acesso:**

| Ação | Exige |
|---|---|
| `show` | turma `able` + (matrícula **de qualquer status** OU assinatura vigente) |
| `concluir`, prova, certificados | matrícula `checked` OU assinatura vigente |
| `registrarMaterial` | só que o material pertença à turma (**não confere matrícula**) |

**Fluxo do `show`:**
1. `AccessLog('curso_view')`.
2. Carrega painéis, vídeos e materiais.
3. Escolhe a cápsula ativa: a da URL, senão a primeira não vista, senão a primeira.
4. **Grava a view só por abrir a página.**
5. Assinante → `viewAssinante()` (player por painel, layout assinante). Aluno → `pages.ava.player`.

**Progresso:**
- O vídeo é um `<iframe>`, sem API de progresso. A cápsula conta como "vista" quando é aberta ou selecionada, não quando termina.
- O denominador do % é diferente entre `show` e `concluir`.

**Tipo de turma no player do assinante:**
- minissérie → "Curso Minissérie";
- gravada com algum painel de mais de 1 aula → "Curso Livre Aprofundado";
- demais → "Curso Modular".

**Materiais:** links fixos para `https://unygov.com.br/storage/materials/{file}`.

**Rotas duplicadas:**
- `player.concluir` está registrada duas vezes. A da linha 109 (`/dashboard/player/{id}/concluir`) é morta e quebraria com `ArgumentCountError`.
- `/dashboard/playerpos/{slug}` (`player.pos`) é mantida para links antigos.

---

## 9. Provas e certificados

### 9.1 Prova de painel

- **Geração:** admin `POST /admin/panels/{id}/prova/gerar` ou o comando `paineis:gerar-provas` → `PanelProvaService::gerar()`.
  - A fonte é `panels.content` sem HTML, com no mínimo 200 caracteres.
  - Apaga a prova anterior e cria `panel_provas` com `status='gerando'` e `version+1`.
  - Faz POST no n8n (`cursos_modulares.n8n_prova_webhook_url`), timeout de 60 s.
- **Callback:** `POST /api/n8n/paineis/prova` → `status` `pronto` ou `erro`.
- **Conteúdo:** JSON `[{enunciado, alternativas[], correta, comentario}]`.
- **Embaralhamento:** `PanelProva::questoes()` embaralha de forma determinística (md5) e remapeia `correta`.
- **Tentativas:** `panel_prova_attempts` (`score`, `total`, `answers`).

### 9.2 Certificados

| Tipo | Tabela | Horas | Critério | Para |
|---|---|---|---|---|
| Painel | `panel_certificates` | 12 h | melhor nota ≥ 70% (`NOTA_MINIMA=0.7`) | minissérie e gravada de painéis com 1 aula |
| Turma | `class_certificates` | 20 h | ≥ 70% em **todas** as provas dos painéis | "Curso Livre Aprofundado" |

- Ambos usam `firstOrCreate` com `token` de 40 caracteres. Aluno, título e nota ficam **congelados** na emissão.
- A página é HTML A4 paisagem com `window.print()` e QR code (`qrcode-generator` via cdnjs).
- A validação pública fica em `/certificado/validar/{token}` (`CertificadoController`) e procura nas duas tabelas.
- `CertificadosAlunoService::listar()` junta os dois tipos para as telas "Meus certificados".

> 🔴 **Falha de integridade:** o gabarito vai no HTML (`data-correct` em `assinante/player.blade.php:114`, `pages/ava/player.blade.php:128` e `pages/ava/modular-show.blade.php:131`), e o recálculo no servidor (`PlayerController::provaResultado`) só acontece quando `answers` vem completo. Sem ele, o servidor aceita o `score` do cliente. Resultado: qualquer aluno consegue emitir certificado. A prova modular também confia na nota do navegador.

---

## 10. Área do Assinante e catálogo

- **Rotas:**
  - `/assinante` (catálogo) e `/assinante/certificados`, com `auth` + `subscriber`;
  - `/assinante/expirada`, só com `auth`. Mostra o CTA de renovação por WhatsApp (`ASSINANTE_WHATSAPP`, com UTMs) e por e-mail, e tem uma variante para quem foi removido da AMAI.
- O player, a prova e o perfil do assinante usam as rotas `/dashboard/*`.
- **Menu:** Catálogo, Meus certificados, Meu perfil, Gestão AMAI (se for gestor) e Sair.

### `AssinanteCatalogoService` (591 linhas)

- **Fonte:** `panels` JOIN `classes`, ambos `able`. A turma precisa ser minissérie (`express='1'`) ou gravada (`unyflex=1, express='0'`), e não estar em `assinante_catalogo_ocultos`.
- **Painel exibível:** tem pelo menos 1 vídeo com link.
- **Deduplicação:** por (`course_id`, título do painel normalizado); fica a turma mais recente (`FIRST_VALUE`, MySQL 8).
- **Cards (UNION ALL):**
  - 1 por painel, tipo `minisserie` ou `gravado`;
  - 1 **adicional** do tipo `livre` por turma gravada com algum painel de mais de 1 aula;
  - 1 por `modular_courses` com `status='publicado'`, tipo `modular`.
- **Filtros:** `busca` (até 80 caracteres), `tipo`, `categoria` (slug ou `sem-categoria`), `ordem` (`recentes`, `az`, `aulas`), `assistido`. Paginação de 24.
- **Categorias:** `classes.course_id` → `category_courses` → `categories`. Ficam de fora Desativados, Minisseries, Outros e Midias.
- **Cache:**

  | Chave | TTL |
  |---|---|
  | `assinante.catalogo.meta.v5` | 10 min |
  | `assinante.catalogo.ocultos.v1` | 60 s |

  **`listar()` não tem cache.**
- **Identidade visual dos cards:** determinística, a partir do `crc32` da categoria (HSL, ângulo, padrão).

### Nomenclatura (atenção!)

O nome exibido não é o nome do banco:

| No banco | Exibido como | Tipo |
|---|---|---|
| Painel de minissérie | Curso Minissérie | `minisserie` |
| **Painel de turma gravada** | **Curso Modular** | `gravado` |
| Turma gravada com painel de mais de 1 aula (card extra) | Curso Livre Aprofundado | `livre` |
| **`modular_courses`** | **Apostilas e Materiais Pós-Graduação** | `modular` |

> No admin e no código, "ModularCourse" é o produto apostila → IA. Na vitrine do assinante, "Curso Modular" é o painel de turma gravada.

---

## 11. Vitrine pública /assinatura

- **Rotas:** `/assinatura`, `/assinatura/planos`, `/assinatura/categorias`, `/assinatura/categorias/{slug}`. Sem login, com `layouts/vitrine` (sem Bootstrap).
- **Dados:** `AssinaturaVitrineService` reaproveita `AssinanteCatalogoService::todos()` e `meta()`.
- **Cache:**

  | Chave | TTL |
  |---|---|
  | `assinatura.vitrine.meta.v1` | 60 min |
  | `assinatura.vitrine.cards.v3` | 60 min |

  O comando `vitrine:aquecer-cache` regrava esses caches a cada 50 min.
- **Planos** (`config/assinatura_vitrine.php`):

  | Plano | Preço | Preço "de" | Observação |
  |---|---|---|---|
  | Individual | R$ 2.490 | — | — |
  | Corporativo 5 | R$ 11.205 | R$ 12.450 | — |
  | Corporativo 10 | R$ 19.920 | R$ 24.900 | destaque |

  A âncora de preço é a transmissão avulsa, R$ 2.000 por servidor por curso.
- **Conversão:** só por **WhatsApp** (`VITRINE_WHATSAPP`), com mensagens por contexto (plano, curso, categoria, calculadora, sob medida). O `fbq('track','Contact')` dispara no clique.
- **Rastreamento:** GTM, Google Ads e Meta Pixel próprio (`VITRINE_*`). As UTMs e o `fbclid` são preservados nos links internos.
- **`public/js/vitrine.js`:**
  - carrosséis;
  - menu mobile;
  - busca e ordenação de categorias no cliente;
  - **calculadora** de melhor combinação de pacotes para N servidores;
  - lightbox "Por dentro da plataforma".
- **Números de marketing:** o total de cursos é arredondado ("+450"). Esse total exclui os cards `livre`, mas a contagem por categoria os inclui.
- **Pendências:** vários textos com **[CONFIRMAR]** e **[PREENCHER]** no config; a capa dos cursos ainda não é exibida.

---

## 12. Cursos Modulares (apostila → IA)

O detalhamento completo está no `RESUMO-PROJETO.md` §3.2, §4 e §6. Resumo:

- **Admin** em `/admin/cursos-modulares` (gate `admin.cursos`):
  1. upload do PDF;
  2. o n8n gera os roteiros (`resumo`, `podcast`, `video`), o media kit (`card`, `story`), o áudio do podcast (Gemini TTS), materiais (`resumo` em PDF, `cartoes`, `prova`), capa, criativos de anúncio (`feed`, `story`, `whatsapp`, `prova`) e o vídeo-resumo (.mp4 em `videos.unygov.com.br`).
- **Fluxo de revisão:** `gerando → aguardando_revisao → aprovado`. Reprovar exige feedback, incrementa a versão e regera. O curso vira `publicado` quando os 3 roteiros estão aprovados.
- **Tabelas:** `modular_courses`, `modular_course_assets`, `course_materials`, `podcast_audios`, `course_videos`, `course_covers`, `media_kit_assets`, `ad_creatives`, `modular_enrollments`, `modular_prova_attempts`.
- **Callbacks:** `/api/n8n/cursos-modulares/{assets,media-kit,podcast-audio,materiais,ads,capa,video}`.
- **Aluno:** `/dashboard/modulares` lista os cursos com matrícula `ativo`; `/dashboard/modulares/{slug}` libera com matrícula ativa **ou** assinatura vigente. A página mostra PDFs, cartões, prova, áudio e vídeo.
- **Lacunas:**
  - não existe venda (o checkout só aceita minissérie);
  - a prova confia na nota do cliente;
  - a página do aluno não checa `publicado`;
  - a matrícula não tem carteira.

---

## 13. Admin: comercial, financeiro, analytics

Grupo `/admin`, com `auth` + `admin`; alguns itens têm `admin.can:*`. Menu em `layouts/admin.blade.php`, com busca global AJAX (`/admin/busca`) e o badge "Acesso Comercial · Carteira: {nome}".

### 13.1 Dashboard (`/admin/dashboard`)

- **Para os dois perfis:** KPIs de matrículas (hoje, ontem, mês, total), receita (`checked`, `final_value`), inadimplentes e pendentes, últimas vendas, top 5 cursos e gráfico de 14 dias.
- **Só para o super:** alunos, cápsulas assistidas, usuários ativos (7 dias) e ranking de carteiras.
- **Problemas:** o ticket médio divide pela quantidade de matrículas **incluindo as não pagas**; `progressoMedio` é sempre 0.

### 13.2 Alunos (`/admin/alunos`)

- Lista Users (25 por página), com busca e ordenação. O comercial só vê alunos com matrícula na carteira dele.
- **Criar:** gera `Student` + `User` (`power=1`). Pode emendar direto em "matricular agora".
- **Editar:** o `{id}` é o **users.id**. Só o super altera `power`.
- **Autocomplete:** `/admin/alunos/busca` (JSON).

### 13.3 Matrículas (`/admin/matriculas`)

- Lista só as minisséries `able`. Filtros: status, forma de pagamento, busca. KPIs: total, hoje, checked, pendentes, scheduled e receita.
- **Criar e editar:** `final_value = valor − desconto`. O comercial tem a wallet forçada para o próprio nome e recebe 403 fora da carteira.
- ⚠️ O comercial pode criar matrícula já `checked` (paga) sem nenhuma conferência de pagamento.

### 13.4 Assinaturas (`/admin/assinaturas`, sem gate)

- Index com `reais()`: **AMAI e TESTE não aparecem na lista**, só no contador.
- **Criar:** localiza o aluno pelo e-mail do User; o padrão é de hoje até +1 ano. Também há editar e cancelar (`status='cancelado'`).
- **Acessos:** logins (`access_logs`) e cursos vistos.

### 13.5 Financeiro (`/admin/financeiro?mes=YYYY-MM`, super)

Receita bruta, pendente, descontos, vendas, canceladas, ticket médio, variação mensal, quebra por forma de pagamento, top 10 cursos, série diária e transações paginadas.

### 13.6 Analytics (`/admin/analytics`, super)

- **Dados:** `views_minisseries` sem AMAI e sem testes.
- **Métricas:** online agora (15 min), acessos, tempo estimado (× 12 min), conclusão aproximada, retenção de 30 dias e rankings.

### 13.7 Referral e funil

| Rota | Quem | O que mostra |
|---|---|---|
| `/admin/meu-link` | todo admin | links `?ref=<nome>`, cliques, conversões, receita. O gráfico provavelmente sai sempre zero, pelo cast `date` (incerto) |
| `/admin/referral` | super | cliques e conversões por vendedor, por dia, por hora |
| `/admin/funil` | super | etapas por `COUNT(DISTINCT session_id)`, orgânico × referral, top cursos, cidades. Possível erro 500 pela etapa `carrinho` ausente (incerto) |

### 13.8 Cursos legados (super, `admin.cursos`)

- **Cursos** (`/admin/cursos`): CRUD de `Classes`. A criação força `express=1`; `photo` é só um nome de arquivo, sem upload.
- **Painéis:** CRUD com vídeos aninhados (`videos[]`). `PUT /admin/videos/{id}` não tem validação. Gerar prova do painel.
- **Materiais** (`/admin/materiais`): CRUD (`file_name` é texto, sem upload), vincular e desvincular de painéis.
- 🔴 `GET /admin/panels/{id}/materiais/adicionar` → view `pages.admin.material-para-panel` **não existe** (erro 500).
- `MaterialPanels::$fillable` não inclui `course_id` e `status`, que o controller tenta gravar.

### 13.9 Stubs

Relatórios, Vendas, Cupons, Certif., Suporte, Equipe, Permissões, Logs, Integrações e Config renderizam todos `em-breve.blade.php` e aparecem no menu como se existissem. **São candidatos naturais para módulos novos.**

---

## 14. Blog

- **Público:**
  - `/blog` (9 por página, destaque = o mais visto);
  - `/blog/{slug}` (incrementa as views, 3 relacionados);
  - `/categoria/{slug}`, `/tag/{slug}` (na raiz do site, não sob `/blog`);
  - CTA para `category.minisserie_url`.
- **SEO:** meta title e description com fallback, OG, canonical, JSON-LD `Article` e `FAQPage`, sitemap.
- **Admin** (`admin.blog`, super):
  - CRUD de posts com editor Quill 2.0.3 (CDN), imagem destacada em `public/storage/blog`, FAQ, tags em CSV e preview;
  - categorias (não exclui categoria com posts) e tags.
- **Gerador IA** (`/admin/blog/gerar`):
  - 40 temas sugeridos em 8 categorias;
  - POST ao n8n com título, palavra-chave, secundárias, categoria, tamanho (800–4000) e instruções;
  - o callback `POST /api/n8n/blog/artigo` cria o post com `source='ia'` e `status='rascunho'`, criando as tags que faltarem.
- **Tabelas** (sem DDL no repositório): `blog_posts` (title, slug, excerpt, content HTML, featured_image, meta_*, focus_keyword, secondary_keywords, faq JSON, reading_time, views, status, published_at, author, source), `blog_categories` (name, slug, description, minisserie_url, color, sort_order), `blog_tags`, pivot `blog_post_tag`.
- **Status:** `rascunho | agendado | publicado`.
- **Bugs:**
  - **`agendado` nunca publica**: o `scopePublished` só aceita `publicado`. Para agendar, use "publicado" com data futura.
  - O contador de views altera `updated_at` (e com ele o `lastmod` do sitemap).
  - `str_word_count` erra com palavras acentuadas.
  - O conteúdo é renderizado com `{!! !!}`, sem sanitização.

---

## 15. Mídias sociais (Instagram)

Gate `admin.social` (super). Funciona com uma única conta Instagram (`social_accounts`).

1. **Conta** (`/admin/social/conta`):
   - `ig_user_id`, `fb_page_id` e o `access_token` colado à mão, com validade em dias;
   - `tokenStatus()` devolve `ok`, `expirando` (≤ 7 dias) ou `expirado`.
   - ⚠️ O token fica **em texto puro** no banco.
2. **Calendário** (`/admin/social/calendario?mes=Y-m`):
   - grade mensal;
   - formulário de geração do dia com 1 a 8 itens (story ou feed, pedido, horário, objetivo, estilo, foto real, categoria do banco de fotos, tom, CTA);
   - o banco de fotos vem de um CSV remoto (`SOCIAL_CATALOGO_URL`), com cache de 10 min.
3. **Gerar** (`POST /admin/social/gerar`): cria `social_art_drafts` como `gerando` e dispara o n8n. O callback `POST /api/n8n/social/artes` grava o PNG em `public/storage/social` e move o draft para `revisao`.
4. **Aprovação** (`/admin/social/aprovacao`):
   - **aprovar:** cria `social_posts` como `agendado` e `social_post_media`;
   - **descartar:** marca o draft como reprovado, sem criar post;
   - **reprovar:** exige feedback (`social_art_feedback`), incrementa a versão e regera com o histórico.
5. **Publicação automática:**
   - o n8n chama `POST /api/n8n/social/due`, que trava até 10 posts vencidos (`lockForUpdate`, só `feed_image` e `story`) e os devolve **com o token em claro**;
   - depois chama `POST /api/n8n/social/publicado`, que marca `publicado`, ou faz retry até 3 tentativas e então `falhou`.
6. **Status do post:** `rascunho | aprovado | agendado | publicando | publicado | falhou`.
   - Um post pode **ficar preso em `publicando`**: não há timeout.
   - O formulário manual permite escolher qualquer status.

---

## 16. Lead magnet: Guia de Licitações

### Público (`GuiaLicitacoesController`)

- `GET /guia-licitacoes`: landing; as UTMs passam para o formulário.
- `POST /guia-licitacoes`:
  - honeypot `lp_hp`;
  - campos obrigatórios: nome, e-mail, WhatsApp, cidade, cargo;
  - **deduplica por e-mail**, sobrescrevendo o lead existente.
- **Depois do POST:**
  1. Envia o e-mail `GuiaEnviado` (síncrono) com o link assinado `/guia-licitacoes/arquivo`, que não expira.
  2. Faz POST no n8n `webhook/guia-whatsapp` (fixo no código), que manda o guia por WhatsApp.
  3. Redireciona para `/guia-licitacoes/obrigado`.
- O link assinado marca `baixou` e redireciona para o PDF público em `storage/fav/guia-licitacoes-unyflex.pdf`.
- `WHATSAPP = '5511999999999'` no controller ainda é **placeholder**.

### Admin (`/admin/leads-guia`, sem gate)

- Filtros: novos, contatados, baixaram, busca, origem.
- Ações: alternar "contatado", observação, export CSV (`;` + BOM).

**Tabela:** `leads_guia_licitacoes` (`database/create_table_leads_guia.sql`).

---

## 17. Proposta comercial

- **Rotas:** `GET/POST /admin/proposta` (sem gate).
- **Entrada:** cliente, órgão, nº de alunos, cursos (minisséries ativas), preço cheio e final, validade (padrão 7 dias), parcelas, observações.
- **Saída:** `proposta-pdf.blade.php`, HTML A4 com `window.print()`. O número `PROP-YYYYMMDD-NNN` usa `rand()`.
- **Nada é gravado**: não existe histórico de propostas. É um bom candidato a módulo (CRM e propostas).

---

## 18. AMAI

**O que é:** consórcio de 14 municípios de SC (`AmaiService::MUNICIPIOS`). Os servidores recebem assinatura do plano `AMAI`, e a gestão fica numa área separada (`/amai`), com o layout do assinante.

### Papéis (`amai_vinculos.papel`)

| Papel | Pode |
|---|---|
| `master` | Tudo, de todos os municípios. Gerencia pontos focais e cotas, vê o histórico, cadastra sem limite de cota. **Só é criado por SQL** |
| `ponto_focal` | Um por município. Cadastra e remove só os próprios usuários (`parent_user_id`). Cota padrão de 14 vagas |
| `usuario` | Assinante AMAI |

### Rotas

- **master + ponto_focal:** `/amai`, `/amai/usuarios/novo`, `POST /amai/usuarios`, `POST /amai/usuarios/{id}/remover`.
- **só master:** `/amai/usuarios/{id}/historico`, `/amai/focais` (GET/POST), `/amai/focais/{id}/cota`, `/amai/focais/{id}/remover`.

### Regras (`AmaiService`)

- **Cadastro:** transação com lock na cota.
  - Reaproveita o `User` pelo e-mail; bloqueia `power >= 13` e CPF divergente.
  - Cria `Student` e `User` com **senha = CPF**.
  - Cria a assinatura com a validade do ponto focal, ou 1 ano. **Converte para `AMAI` uma assinatura vigente de outro plano**.
- **Remoção:** cancela a assinatura AMAI (`end_date` = hoje) e grava `removed_at`. O histórico é mantido.
- **Uso:** último login e quantidade de logins (`access_logs`), aulas distintas (`views_minisseries`).
- **Validações:** CPF por regex (sem checar dígito verificador); celular pela regra `CelularBrasil`, com DDD válido e normalização.
- **E-mail:** `AmaiNovoCadastro` para `AMAI_AVISO_CADASTRO_PARA` a cada cadastro (síncrono).

### Tabela

`database/amai_vinculos.sql`. O script também normaliza `ANUAL AMAI` → `AMAI` e semeia o master e os pontos focais.

### Riscos

- Remover da AMAI um usuário que já tinha assinatura paga **cancela essa assinatura**.
- Os usuários de um ponto focal removido ficam órfãos (só o master os alcança).
- Não há índice único "um ponto focal por município".

---

## 19. ARP (código órfão)

- **Arquivos:** `ColaboradorArpController`, `ArpCalculationService` e `views/arp/colaboradores/index.blade.php`.
- **Estado:** **sem rota**. Depende de models, service, job e layout que não existem (`ColaboradorArp`, `ConviteArp`, `Empresas`, `EnviarConviteArpJob`, `layouts.header`…). Parece copiado de outro sistema.
- **O que o service calcula:** risco psicossocial (NR-1).
  - Respostas Likert de 1 a 5 viram pesos; o score vai de 0 a 20 por categoria.
  - Há 17 categorias e as faixas Extremo, Elevado, Moderado, Baixo e Insignificante.
  - Cada nível tem texto de recomendação.
- **Decisão pendente:** apagar, ou transformar num módulo de verdade (com tabelas próprias).

---

## 20. Integração n8n: padrão comum

Usado em blog, social, todos os assets de modulares e provas de painel.

```
Admin (POST)  ──►  Laravel grava registro "gerando/processando"
                   └─► Http::withHeaders(['X-Webhook-Secret'=>...])->timeout(20..60)->post(N8N_URL, payload + callback_url)
n8n (IA)      ──►  POST /api/n8n/<feature>  (grupo api: sem CSRF, sem sessão, throttle padrão)
                   └─► validarSecret(): hash_equals(config secret, header)
                   └─► grava rascunho/arquivo → status "aguardando_revisao/revisao/pronto/erro"
Admin         ──►  aprovar / reprovar (com feedback → nova versão → dispara de novo) / editar / excluir
```

| Feature | Webhook (env) | Secret (env) | Callback base |
|---|---|---|---|
| Cursos modulares + prova de painel | `CURSOS_N8N_WEBHOOK` (+ URLs específicas no config) | `CURSOS_N8N_SECRET` | `CURSOS_PUBLIC_URL` |
| Blog | `BLOG_N8N_WEBHOOK` | `BLOG_N8N_SECRET` → `CURSOS_N8N_SECRET` | `BLOG_CALLBACK_URL` |
| Social | `SOCIAL_N8N_WEBHOOK` | `SOCIAL_N8N_SECRET` → `CURSOS_N8N_SECRET` | `SOCIAL_CALLBACK_URL` |
| Guia (WhatsApp) | fixo no controller | — | — |

- **Em ambiente local**, o n8n não alcança `localhost`. Para testar, use um túnel público nos `*_CALLBACK_URL`.
- 🔴 **`config/cursos_modulares.php:16` e `config/social.php:8` têm um valor real de segredo como default de `env()`**, versionado no git. `config/blog.php` tem o default `'TROQUE-ESTE-SECRET'`. Recomendação: trocar o segredo no n8n e no `.env` e deixar o default vazio, falhando fechado.

---

## 21. Banco de dados

### 21.1 Tabelas legadas (compartilhadas com unyflex.com.br)

`users`, `students`, `classes`, `panels`, `video_lessons`, `materials`, `material_panels`, `teachers`, `teachers_notas`, `questions_test`, `question_panels`, `enrollments`, `subscriptions`, `views_minisseries`, `views_materials_minisseries`, `access_logs`, `categories`, `category_courses`, `degree`, `tokens_certificates`, `password_reset_tokens`.

### 21.2 Tabelas novas com SQL em `database/`

| Arquivo | Tabela(s) |
|---|---|
| `funnel_events.sql` | `funnel_events` |
| `create_table_leads_guia.sql` | `leads_guia_licitacoes` |
| `panel_provas.sql` | `panel_provas`, `panel_prova_attempts` |
| `panel_certificates.sql` | `panel_certificates` (UNIQUE `student_id`+`panel_id`, `token`) |
| `class_certificates.sql` | `class_certificates` (UNIQUE `student_id`+`classes_id`, `token`) |
| `assinante_catalogo_ocultos.sql` | `assinante_catalogo_ocultos` (+ 7 ids ocultos) |
| `amai_vinculos.sql` | `amai_vinculos` (+ updates e seeds) |
| `conferencia_paineis_sem_prova.sql` | só uma consulta de conferência |

### 21.3 Tabelas novas **sem** DDL no repositório

Para recriar o schema, seria preciso exportar a estrutura delas:

- `blog_posts`, `blog_categories`, `blog_tags`, `blog_post_tag`;
- `social_accounts`, `social_posts`, `social_post_media`, `social_art_drafts`, `social_art_feedback`;
- `modular_courses`, `modular_course_assets`, `course_materials`, `podcast_audios`, `course_videos`, `course_covers`, `media_kit_assets`, `ad_creatives`, `modular_enrollments`, `modular_prova_attempts`;
- `referral_clicks` (tem migration).

---

## 22. Configuração e variáveis de ambiente

| Arquivo | Envs |
|---|---|
| `config/asaas.php` | `ASAAS_API_KEY`, `ASAAS_BASE_URL` (padrão **sandbox**), `ASAAS_WEBHOOK_TOKEN` |
| `config/assinante.php` | `ASSINANTE_WHATSAPP`, `ASSINANTE_EMAIL` |
| `config/assinatura_vitrine.php` | `VITRINE_WHATSAPP`, `VITRINE_META_PIXEL`, `VITRINE_GOOGLE_ADS`, `VITRINE_GTM`, `VITRINE_CAPA_BASE` + planos, FAQ, textos |
| `config/cursos_modulares.php` | `CURSOS_N8N_WEBHOOK`, `CURSOS_N8N_SECRET`, `CURSOS_PUBLIC_URL` (padrão `https://digital.unyflex.com.br`) |
| `config/blog.php` | `BLOG_N8N_WEBHOOK`, `BLOG_N8N_SECRET`, `BLOG_CALLBACK_URL` |
| `config/social.php` | `SOCIAL_N8N_WEBHOOK`, `SOCIAL_N8N_SECRET`, `SOCIAL_CATALOGO_URL`, `SOCIAL_CALLBACK_URL` |
| `config/amai.php` | `AMAI_AVISO_CADASTRO_PARA` |
| padrão Laravel | `APP_*`, `DB_*`, `MAIL_*`, `CACHE_DRIVER` (file), `SESSION_*`, `QUEUE_CONNECTION` |

O `.env.example` **só lista `AMAI_AVISO_CADASTRO_PARA`** entre as variáveis customizadas. Vale completá-lo com todas as da tabela acima.

URLs externas fixas no código, candidatas a ir para o config:

| URL | Onde |
|---|---|
| `https://unyflex.com.br/storage/cursos/banner/` | Dashboard, CursosAva, Search |
| `https://unygov.com.br/storage/materials/` | views do player |
| `https://unyflex.com.br/storage/usuarios/` | `User::avatar_url` |
| `https://n8n.unyflex.com.br/webhook/guia-whatsapp` | GuiaLicitacoesController |

---

## 23. Front-end

| Layout | CDN | CSS e JS locais | Tracking |
|---|---|---|---|
| `site` | Bootstrap 5.3.3, `lucide@latest`, Google Fonts | `css/colors_and_type.css`, `css/site.css`, `js/app.js` | gtag AW, Meta Pixel (site), **só o noscript do GTM, sem o script** |
| `blog` | idem site | idem site | idem site |
| `app` (AVA) | Bootstrap, Lucide | `css/unyflex/colors_and_type.css`, `css/unyflex/ava.css`, `css/ava-extras.css` | — |
| `assinante` | Bootstrap, Lucide | idem AVA + `css/assinante.css` | — |
| `admin` | Bootstrap, Lucide | `css/admin.css` (importa `admin-kit.css`) | — |
| `vitrine` | Lucide, Fonts (**sem Bootstrap**) | `css/colors_and_type.css`, `css/vitrine.css`, `js/vitrine.js` | GTM completo, Ads, Meta Pixel (outro) |

- Há **dois design systems**: `public/css/colors_and_type.css`, usado no site e na vitrine, e `public/css/unyflex/colors_and_type.css`, usado no AVA e no admin.
- `public/css/ava.css` (fora de `unyflex/`) parece sem uso.
- `lucide@latest` não tem versão fixa, então os ícones podem quebrar sem aviso.
- O JS das telas do AVA e do player fica inline nas views.
- Views aparentemente sem uso: `pages/dashboard.blade.php`, `pages/player.blade.php`, `welcome.blade.php`, `partials/popup.blade.php` (include comentado), `admin/leads/{index,login}.blade.php`.

---

## 24. Console e agendamentos

| Comando | O que faz | Agendado? |
|---|---|---|
| `vitrine:aquecer-cache` | Regrava os caches da vitrine e o meta do catálogo | Sim, a cada 50 min (exige cron `schedule:run` por minuto no servidor) |
| `paineis:gerar-provas` | Gera provas em massa para os painéis do catálogo. Opções `--ids`, `--limit`, `--sleep=8`, `--callback-base`, `--dry-run`. Pode ser retomado e aborta após 3 falhas seguidas | Não (manual) |

Não há jobs nem filas: e-mails e chamadas ao n8n e ao ip-api são **síncronos**.

---

## 25. Código morto e arquivos-snippet

| Arquivo | Situação |
|---|---|
| `routes/checkout-rotas.php`, `routes/player-rotas.php`, `routes/social.php` | Snippets já incorporados ao `web.php`; não são carregados |
| `app/Http/Controllers/Admin/metodos-curso.php`, `panel-metodos.php` | Métodos soltos fora de classe (PHP inválido se incluído) |
| `app/Services/checkout-funil-instrucao.php`, `app/Http/Middleware/LEIA-KERNEL.php` | Instruções em comentário |
| Módulo ARP inteiro | Ver §19 |
| `FunnelController` | Rota comentada |
| `Degree`, `Token`, `ViewsMaterialMinisserie` | Sem uso |
| `Question::alternatives()` | Aponta para uma classe inexistente |
| `ViewsMinisserie::user()`, `ViewsMaterialsMinisserie::user()` | Apontam para `users::class` (inexistente) |
| Gates `admin.access`, `admin.dashboard`, `admin.comercial` | Sem uso |
| `PageController::checkout()`, `login()` | Sem rota |
| Itens duplicados no menu admin (Referral, Funil) | Cosmético |
| `resources/resources/views` | Já removido (commit `b14462c`) |

---

## 26. Pontos de atenção priorizados

### 🔴 Crítico (segurança e integridade)

1. **Segredo do n8n versionado** como default em `config/cursos_modulares.php:16` e `config/social.php:8`. Ele protege todos os `/api/n8n/*`, incluindo o `due`, que devolve o token do Instagram. Trocar o segredo e remover o default.
2. **Certificados fraudáveis:** o gabarito vai no HTML (`data-correct`) e o servidor aceita o `score` do cliente quando `answers` não vem (`PlayerController::provaResultado`). A correção é não enviar `correta` ao front, sempre recalcular no servidor e exigir `answers`.
3. **Token do Instagram em texto puro** no banco e devolvido em claro pela API.
4. **O comercial acessa assinaturas, leads (com export CSV) e proposta** só pela URL, porque essas rotas não têm gate.
5. **O comercial pode lançar matrícula `checked`** sem pagamento.
6. **O player abre para matrícula `not_checked` ou `canceled`** (`PlayerController::show`).
7. **`CheckoutService` loga todos os cookies** (incluindo o de sessão) em todo checkout.

### 🟠 Alto (bugs visíveis)

8. `GET /admin/panels/{id}/materiais/adicionar` → erro 500 (view inexistente).
9. `/busca` fora do `auth` → erro 500 para visitante deslogado.
10. `/minisseries/{slug}` inexistente → erro 500 (`first()` sem `firstOrFail`).
11. Nome de rota `curso.show` duplicado: os links da home e de `/minisseries` provavelmente apontam para a LP (`/view/minisseries`) **(confirmar com `route:list`)**.
12. Formulário de contato não envia e-mail, mas responde "enviado".
13. Blog: status `agendado` nunca publica.
14. Social: post pode ficar preso em `publicando`.
15. AMAI: remover um usuário pode cancelar a assinatura paga que ele já tinha.
16. Funil: etapa `carrinho` nunca é gravada, com possível 500 em `/admin/funil` **(incerto)**.

### 🟡 Médio (qualidade de dados e performance)

17. A geolocalização síncrona no ip-api roda em toda requisição com `?ref=` e em todo evento de funil. Isso aumenta a latência e o plano grátis limita a 45 requisições por minuto.
18. Carteira por **nome** do usuário (renomear quebra; dá para forjar).
19. Métricas estimadas ou mockadas: 12 min por vídeo, `progressoMedio = 0`, certificados = 0 no dashboard do aluno, "vista" = aberta.
20. Ticket médio do dashboard admin dividido incluindo as matrículas não pagas.
21. `meuLink` e `referralAnalytics` contam contas de teste e matrículas manuais como "conversão".
22. `listar()` do catálogo sem cache (query pesada a cada página).
23. E-mail de reset de senha em inglês e com enumeração de usuários.
24. Placeholders públicos: WhatsApp do guia, [CONFIRMAR]/[PREENCHER] na vitrine, `href="#"` no rodapé.
25. `.env.example` incompleto; tabelas de blog, social e modulares sem DDL.

---

## 27. Guia para adicionar um módulo novo

Checklist, seguindo as convenções do projeto:

1. **Banco:**
   - crie `database/<modulo>.sql` com `CREATE TABLE IF NOT EXISTS` e **nunca** use migration para tabela legada;
   - rode o script à mão no banco;
   - no model, declare `protected $table` e um `$fillable` com os nomes reais das colunas;
   - se a tela precisa funcionar antes de a tabela existir, use o padrão de `AmaiService::instalado()` ou try/catch, como em `PanelProva`.
2. **Auditoria:** se fizer sentido, grave `log = Auth::user()->name` no `boot()` do model (`creating`/`updating`).
3. **Rotas:** adicione em `routes/web.php`, já que é o único arquivo de rota web carregado.
   - Admin: dentro de `prefix('admin')->name('admin.')` com `['auth','admin']`, **mais um gate** `admin.can:admin.<modulo>`.
   - Callbacks externos: em `routes/api.php`, validando o segredo com `hash_equals` e **falhando quando o segredo estiver vazio**.
   - Cuidado com nomes repetidos (`curso.show`, `player.*`) e com a ordem de rotas que têm parâmetros curinga.
4. **Permissão:** crie o gate em `AuthServiceProvider` (`power >= 14` ou `>= 13`). Se o comercial for usar, filtre os dados pela carteira (`EnrollmentScope`). Adicione o item no menu de `layouts/admin.blade.php` com o mesmo `@can`.
5. **Controller e service:** em `app/Http/Controllers/Admin/<Modulo>Controller.php` (ou `Ava/`), com a regra de negócio em `app/Services/<Modulo>Service.php`. Evite crescer o `AdminController`.
6. **Views:** coloque em `resources/views/admin/<modulo>/` (padrão novo) estendendo `layouts.admin`. Para o aluno, use `pages/ava/` (`layouts.app`) ou `assinante/` (`layouts.assinante`). Use os tokens de `public/css/unyflex/colors_and_type.css`.
7. **Assets:** edite direto em `public/css` e `public/js` (sem Vite). Fixe a versão das libs de CDN.
8. **IA:** use o padrão n8n da §20: config próprio em `config/<modulo>.php` com envs `<MODULO>_N8N_WEBHOOK`, `_SECRET` e `_CALLBACK_URL`, status `gerando → revisao → aprovado`, e reprovar com feedback e versão.
9. **Config:** documente as envs novas no `.env.example`.
10. **Tráfego público:** se o módulo for público, o `TrackFunnel` já registra visitas (exceto em `admin/`, `dashboard/`, `api/`, `webhooks/`). Inclua a página no `SitemapController`.
11. **Testes:** os feature tests rodam no banco do `.env`, que é **produção**. Não rode `php artisan test` sem um banco separado. Para teste manual, use só as contas de teste (assinante e aluno matriculado) e marque os dados de teste com `plano='TESTE'`.

### Lugares naturais para módulos novos (já previstos na UI ou no modelo)

| Ideia | Ponto de partida |
|---|---|
| Venda de Curso Modular | `ModularEnrollment.source='compra'` + estender `CheckoutService` e o webhook |
| Venda ou renovação de Assinatura online | `/assinante/expirada` e vitrine (hoje só WhatsApp) + Asaas recorrente |
| Relatórios, Vendas, Cupons | stubs `admin.relatorios` e `admin.financeiro` já no menu |
| Equipe, Permissões, Logs | stubs `admin.equipe/permissoes/logs`; os gates já existem |
| Suporte / Mensagens / Notificações | stub `admin.suporte` + botões sem ação na topbar do AVA |
| CRM de propostas e leads | `PropostaController` (não grava nada) + `leads_guia_licitacoes` |
| Certificados (admin) | stub `admin.certif` + `panel_certificates` e `class_certificates` |
| ARP / NR-1 | `ArpCalculationService` (a lógica existe; faltam tabelas, models e rotas) |
| Reels e carrossel no Instagram | `SocialPublisherController::due` (hoje só feed e story) |
