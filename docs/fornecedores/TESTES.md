# Fornecedores — como rodar os testes

As baterias do módulo Fornecedores ficam em `tests/fornecedores/`. Elas são **testes de fumaça de ponta a ponta**: sobem o Laravel, fazem requisições às rotas reais (web e callbacks do n8n) e conferem banco, telas, permissões e regras de negócio.

> **Nunca usam o banco do `.env`, que é a produção.**
> - Ficam **fora** das suítes do `phpunit.xml`: `php artisan test` não as encontra.
> - Só rodam pelo orquestrador, que cria um banco descartável.
> - Recusam qualquer outra conexão (ver "Travas de segurança").

## Rodar

Na raiz do projeto:

```bash
php tests/fornecedores/rodar.php                      # tudo: SQLite + servidor isolado + simulação n8n
php tests/fornecedores/rodar.php --banco=sqlite       # rápido, sem servidor MySQL
php tests/fornecedores/rodar.php --suite=fase2 --etapas=enriquecimento,leads
php tests/fornecedores/rodar.php --mysql-bin="C:\mysql-8.4\bin"   # usar um MySQL 8
php tests/fornecedores/rodar.php --suite=n8n          # só a simulação dos workflows
```

| Opção | Valores | Padrão |
|---|---|---|
| `--banco` | `ambos`, `sqlite`, `isolado` | `ambos` |
| `--suite` | `todas`, `fase1`, `fase2`, `n8n` | `todas` |
| `--etapas` | etapas da Fase 2, na ordem: `enriquecimento,leads,rotas,agenda,dashboard`. Há também `visual`, que só monta um cenário para inspeção | todas |
| `--mysql-bin` | pasta do `mysqld` | `$FORN_TESTE_MYSQL_BIN`, depois `C:\xampp\mysql\bin`, depois o PATH |

A saída termina com um resumo (`OK`/`FALHOU` por suíte e banco). O código de saída é `0` quando tudo passa.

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
- **enriquecimento-cnpj:** remoção do QSA, 404, backoff em 429 e lotes de envio.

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
  n8n/simular.mjs      simulação dos workflows n8n
```

## Ao criar uma nova fase

1. Crie `tests/fornecedores/faseN.php` começando com `require __DIR__.'/_bootstrap.php';` e `forn_teste_schema(N)`. Inclua o novo SQL em `forn_teste_schema()` e em `_schema_sqlite.php`.
2. Termine com `forn_teste_fim();`.
3. Acrescente a suíte em `rodar.php` (`--suite`).
4. Rode com `--banco=ambos` antes de cada entrega.
