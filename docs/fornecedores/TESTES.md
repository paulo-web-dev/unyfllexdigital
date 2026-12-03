# Fornecedores — como rodar os testes

As baterias do módulo Fornecedores ficam em `tests/fornecedores/`. Elas são **testes de fumaça de ponta a ponta**: sobem o Laravel, fazem requisições às rotas reais (web e callbacks do n8n) e conferem banco, telas, permissões e regras de negócio.

> **Nunca usam o banco do `.env`, que é a produção.**
> - Ficam **fora** das suítes do `phpunit.xml`: `php artisan test` não as encontra.
> - Só rodam pelo orquestrador, que cria um banco descartável.
> - Recusam qualquer outra conexão (ver "Travas de segurança").

## Rodar

Na raiz do projeto:

```bash
# Recomendado (mesmo banco da produção): MySQL 8.4 portátil
php tests/fornecedores/rodar.php --mysql-bin="C:\Users\paulo\mysql-8.4\mysql-8.4.13.1-winx64\bin"

php tests/fornecedores/rodar.php                      # tudo, com o mysqld padrão (MariaDB do XAMPP)
php tests/fornecedores/rodar.php --banco=sqlite       # rápido, sem servidor MySQL
php tests/fornecedores/rodar.php --suite=fase2 --etapas=enriquecimento,leads
php tests/fornecedores/rodar.php --suite=fase3        # atas com IA (PNCP, n8n e Claude simulados)
php tests/fornecedores/rodar.php --suite=fase3b       # filtros/limites das atas, lead de perdedor, buscas recorrentes
php tests/fornecedores/rodar.php --suite=lp           # LP "Seja Fornecedor": pré-inscrição → CRM, lead sem empresa em todas as telas
php tests/fornecedores/rodar.php --suite=propostas    # Gerador de Propostas (008) + LP com os fatos oficiais; Gotenberg simulado
php tests/fornecedores/rodar.php --suite=pagamentos   # pagamento das propostas pelo Asaas (009); Asaas simulado com estado (Http::fake)
php tests/fornecedores/rodar.php --suite=contatos     # vários contatos por lead (010): CRUD, principal, ligação/WhatsApp por contato, LP, rota 390 px, mesclagem, CSV
php tests/fornecedores/rodar.php --suite=webhook      # regressão do webhook das minisséries: token (falha fechado, hash_equals) e fluxo antigo
php tests/fornecedores/rodar.php --suite=n8n          # só a simulação dos workflows
```

Para não repetir o caminho, defina a variável de ambiente `FORN_TESTE_MYSQL_BIN`. Ela tem prioridade sobre o XAMPP:

```bash
# Git Bash
export FORN_TESTE_MYSQL_BIN="C:\Users\paulo\mysql-8.4\mysql-8.4.13.1-winx64\bin"
# PowerShell (permanente para o usuário)
[Environment]::SetEnvironmentVariable('FORN_TESTE_MYSQL_BIN', 'C:\Users\paulo\mysql-8.4\mysql-8.4.13.1-winx64\bin', 'User')
```

### MySQL 8 portátil desta máquina

| Item | Valor |
|---|---|
| Versão | MySQL Community Server **8.4.13.1 LTS** (`mysqld` 8.4.13) |
| Origem | `https://dev.mysql.com/get/Downloads/MySQL-8.4/mysql-8.4.13.1-winx64.zip` (ZIP "Windows (x86, 64-bit)" da página oficial) |
| MD5 conferido | `d05e97a33b1bb0f49d88f09447bc3f9c` (igual ao publicado em dev.mysql.com) |
| Pasta | `C:\Users\paulo\mysql-8.4\mysql-8.4.13.1-winx64` (fora do repositório; cerca de 1,2 GB extraído) |
| Uso | Só como binário. Não foi instalado como serviço, não tem datadir próprio e não fica rodando: o `rodar.php` cria um datadir temporário a cada execução e apaga tudo no fim |

Em outra máquina, baixe o ZIP do MySQL 8.4 LTS em [dev.mysql.com/downloads/mysql](https://dev.mysql.com/downloads/mysql/), confira o MD5, extraia e aponte `--mysql-bin` (ou `FORN_TESTE_MYSQL_BIN`) para a pasta `bin`. Não é preciso instalar nem configurar nada.

Validação feita em 27/11/2026: com o bug da rota reintroduzido de propósito, este MySQL 8.4 recusou a consulta com o **mesmo erro 1055** da produção. Com a correção, a bateria completa passou.

| Opção | Valores | Padrão |
|---|---|---|
| `--banco` | `ambos`, `sqlite`, `isolado` | `ambos` |
| `--suite` | `todas`, `fase1`, `fase2`, `fase3`, `fase3b`, `lp`, `propostas`, `pagamentos`, `contatos`, `webhook`, `n8n` | `todas` |
| `--etapas` | etapas da Fase 2, na ordem: `enriquecimento,leads,rotas,agenda,dashboard`. Há também `visual`, que só monta um cenário para inspeção | todas |
| `--mysql-bin` | pasta do `mysqld` (nesta máquina: `C:\Users\paulo\mysql-8.4\mysql-8.4.13.1-winx64\bin`) | `$FORN_TESTE_MYSQL_BIN`, depois `C:\xampp\mysql\bin`, depois o PATH |

A saída termina com um resumo (`OK`/`FALHOU` por suíte e banco). O código de saída é `0` quando tudo passa.

- **Bateria interrompida = FALHA.** Uma exceção não tratada no meio da suíte (o handler do Laravel imprime e podia sair com código 0) agora aparece como `*** BATERIA INTERROMPIDA ***` e a suíte conta como `FALHOU` (`register_shutdown_function` em `_bootstrap.php`). Antes da Fase 3B isso passava como OK.
- **Para guardar a saída num arquivo, use pipe** (`... 2>&1 | cat > saida.txt`). Redirecionar direto (`> saida.txt`) faz os processos das suítes sobrescreverem trechos uns dos outros no Windows.

## O que cada banco cobre

| Banco | Como é criado | Para quê |
|---|---|---|
| **SQLite** | Arquivo vazio `forn_teste_XXXXXXXX.sqlite` no diretório temporário do sistema, apagado no fim. O schema vem de `tests/fornecedores/_schema_sqlite.php` | Rodada rápida |
| **Servidor isolado** | O orquestrador **sobe um `mysqld` próprio**: datadir temporário, `127.0.0.1`, porta livre diferente de 3306. Cria um banco `forn_teste_XXXXXXXX` por suíte e desliga e apaga tudo no fim. O schema vem dos **SQL reais** de `database/fornecedores/` (via `DB::unprepared`, como em produção) | Fidelidade com a produção |

O servidor isolado roda com o `sql_mode` de produção:

```
ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION
```

Prefira um **MySQL 8**, que é o da produção. O MariaDB (por exemplo, o do XAMPP) também serve, com uma diferença: ele aplica o `ONLY_FULL_GROUP_BY` de forma mais frouxa e aceita `GROUP BY x ORDER BY y`.

### Trava ONLY_FULL_GROUP_BY (`_guarda_sql.php`)

SQLite e MariaDB aceitam consultas que o MySQL 8 recusa (erro 1055). Foi assim que o bug da geração de rota passou pelos testes. Por isso toda bateria escuta **todas as consultas executadas** (`DB::listen`) e falha se alguma agregar (`GROUP BY`, `COUNT`, `SUM`…) e ordenar por coluna fora do `GROUP BY`. A própria bateria confere que a trava reconhece a SQL do erro real de produção.

Regra de código que evita esse erro: relações `hasMany` ficam **sem `orderBy` padrão**. Para listar em ordem, use uma variante, como `Rota::itensEmOrdem()`.

## Travas de segurança

`tests/fornecedores/_bootstrap.php` aborta, com a mensagem `*** TESTE ABORTADO — nada foi executado no banco ***`, nestas situações.

**Antes de subir o Laravel** (variáveis de ambiente passadas pelo orquestrador):
- foi chamado sem o orquestrador (falta `FORN_TESTE_MODO`);
- **SQLite:** o arquivo não está no diretório temporário do sistema, não se chama `forn_teste_XXXXXXXX.sqlite`, não está vazio, ou não bate com `DB_CONNECTION`/`DB_DATABASE`;
- **servidor isolado:** host diferente de `127.0.0.1`, porta 3306 ou fora de 1024–65535, banco que não segue `forn_teste_XXXXXXXX`, chave da execução ausente, ou `DB_*` divergentes.

**Depois de subir o Laravel:**
- todas as outras conexões de `config/database.php` são apontadas para um endereço morto;
- a conexão efetiva (driver, host, porta, banco) é conferida de novo;
- no servidor isolado, o banco precisa conter a tabela `forn_teste_marcador` com a **chave aleatória daquela execução**. Isso prova que é o banco que o orquestrador acabou de criar.

## Simulação dos workflows n8n

`tests/fornecedores/n8n/simular.mjs` roda os Code nodes dos workflows **lidos direto dos JSON de `docs/fornecedores/n8n/`**, contra APIs falsas (sem rede). Precisa de `node`; sem ele, essa parte é pulada.

O que a simulação cobre:
- **busca-pncp:** retomada, paginação, 204 sem resultado e retry após 503;
- **enriquecimento-cnpj:** remoção do QSA, 404, backoff em 429 e lotes de envio;
- **atas-pncp:** listagem de anexos (200/404/503/400), campos enxutos, separação por documento, item marcador quando não há documento e fechamento da rodada;
- **busca-pncp · endpoint:** `atualizacao` vai para `/contratacoes/atualizacao`; ausente ou inválido cai em `/publicacao`;
- **buscas-recorrentes:** URL da rodada e agendamento (6h, America/Sao_Paulo).

A bateria `fase3` não usa rede: PNCP, n8n e Claude Platform são simulados com `Http::fake` e os arquivos ficam em `Storage::fake`. Ela confere o corpo enviado à IA (versão da API, saída estruturada, fallback, PDF em base64), a LGPD (CPF nunca gravado) e o desfazer da rejeição. No servidor isolado, roda o `005_fase3.sql` duas vezes para provar que é idempotente.

## Arquivos

```
tests/fornecedores/
  rodar.php            orquestrador (único ponto de entrada)
  _bootstrap.php       travas de segurança + Laravel + helpers ok()/secao() + schema
  _guarda_sql.php      trava ONLY_FULL_GROUP_BY
  _schema_sqlite.php   schema equivalente aos SQL, para o SQLite
  fase1.php            Fases 0 e 1: auth, usuários, buscas, callbacks PNCP, rate limiter…
  fase2.php            Fase 2: dados-base + etapas abaixo
  fase2/*.php          enriquecimento, leads (ficha/kanban), rotas, agenda, dashboard, visual
  fase3.php            Fase 3: fila de atas, anexos, documento + IA, revisão, falhas, integrações
  fase3b.php           Fase 3B: filtro/zip/sistemas a pular, limites diários, automático, perdedor recente, retorno, recorrentes
  lp.php               LP "Seja Fornecedor" (007): página, validação, honeypot, limite, dedup, opt-out, responsável, rota, score, WhatsApp, telas sem empresa, exportação, vínculo e mesclagem
  propostas.php        Propostas (008): tabela 1–30, desconto/limite/aprovação, validade, numeração (concorrência), snapshot, link público, visualizações,
                       status e efeitos no lead, permissões dos 3 papéis, drivers navegador e gotenberg (Http::fake), WhatsApp, métricas e comissão, LP
  contatos.php         Contatos do lead (010): SQL idempotente e migração da pré-inscrição, CRUD com os 3 papéis, um só principal (UNIQUE),
                       ordem de telefonesDeContato(), ligação e número inválido por contato, WhatsApp por contato, LP, Minha rota (HTML em
                       %TEMP%/forn_rota_390_<banco>.html para conferir em 390 px), kanban/lista, A/C e WhatsApp da proposta e do pagamento,
                       mesclagem, exclusão, CSV (regra do MEI) e lead sem empresa
  propostas/_numerar.php  processo filho do teste de concorrência da numeração (só no servidor isolado)
  n8n/simular.mjs      simulação dos workflows n8n
```

## Ao criar uma nova fase

1. Crie `tests/fornecedores/faseN.php` começando com `require __DIR__.'/_bootstrap.php';` e `forn_teste_schema(N)`. Inclua o novo SQL em `forn_teste_schema()` e em `_schema_sqlite.php`.
2. Termine com `forn_teste_fim();`.
3. Acrescente a suíte em `rodar.php` (`--suite`).
4. Antes de cada entrega, rode com `--banco=ambos` e o MySQL 8 (`--mysql-bin` ou `FORN_TESTE_MYSQL_BIN`).

## Suíte `propostas`: PDF real e conferência visual

- **Concorrência da numeração** (só no servidor isolado): 4 processos PHP (`propostas/_numerar.php`) emitem 15 números cada ao mesmo tempo; a bateria exige 60 números distintos e sem buraco.
- **Gotenberg** é simulado com `Http::fake`: a bateria confere o multipart (`index.html` + JPEGs + woff2), os campos A4/margens, a gravação em `storage/app/fornecedores/propostas/` (`Storage::fake`), o refazer antes do envio e a queda para a impressão quando o Gotenberg falha.
- **PDF real (T18):** se houver Chrome (`C:\Program Files\Google\Chrome\Application\chrome.exe` ou `FORN_TESTE_CHROME`), a bateria imprime o documento do exemplo do protótipo no Chromium headless e exige **7 páginas e menos de 3 MB**. Sem Chrome, o passo é pulado com aviso.
- `FORN_PROPOSTA_VISUAL=<pasta>` guarda nessa pasta o HTML do documento, os assets e os PDFs gerados no T18, para conferir página a página com `docs/fornecedores/proposta-prototipo/proposta.html`.
- A trava de horário: a `fase1` fixa o relógio ao meio-dia de Brasília (antes, entre 21h e 24h a bateria falhava com "data final no futuro", porque usava a data UTC).
