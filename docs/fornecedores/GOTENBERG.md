# Gotenberg (PDF das propostas) no servidor b2-30-gra11

> Passo a passo para o Paulo rodar. Nada aqui mexe no `docker-compose` do `unyfllexdigital`: o Gotenberg é um serviço **separado** (`/opt/gotenberg`), que só entra na rede Docker do app.
> Sem o Gotenberg, o sistema funciona no modo `navegador` (o botão "Baixar PDF" abre a versão de impressão A4 e a pessoa salva como PDF).

## 0. Disco: diagnóstico e limpeza segura

A imagem `gotenberg/gotenberg:8` ocupa cerca de 1,5 a 2 GB. Na última conferência o disco estava em 93,5%. **Só siga para o passo 1 com pelo menos 3 GB livres.**

### Diagnóstico (só leitura)

```bash
df -h /                                   # espaço livre na raiz
docker system df                          # imagens, contêineres, volumes e cache de build
docker ps -a --size --format 'table {{.Names}}\t{{.Image}}\t{{.Status}}\t{{.Size}}'
sudo du -xh --max-depth=1 /var/lib/docker 2>/dev/null | sort -h | tail -12
sudo sh -c 'du -h /var/lib/docker/containers/*/*-json.log 2>/dev/null | sort -h | tail -8'   # logs dos contêineres
du -sh /var/www/unyfllexdigital/storage/logs
ls -lhS /var/www/unyfllexdigital/storage/logs | head -15
sudo journalctl --disk-usage
```

### Limpeza segura (o que pode apagar sem risco)

```bash
docker image prune -f                     # só imagens órfãs (<none>), que nenhum contêiner usa
docker builder prune -f                   # cache de build antigo

# Logs do Laravel: apaga os diários com mais de 14 dias
cd /var/www/unyfllexdigital/storage/logs
sudo find . -maxdepth 1 -name 'laravel-*.log' -mtime +14 -print -delete
# laravel.log único muito grande: guarda uma cópia comprimida e zera
sudo sh -c 'gzip -c laravel.log > laravel-$(date +%F).log.gz && truncate -s 0 laravel.log'

sudo journalctl --vacuum-time=14d         # logs do sistema com mais de 14 dias
df -h /                                   # conferir de novo
```

**Não use** `docker system prune -a`, `docker volume prune` nem `docker compose down -v`: apagam imagens de contêineres parados e volumes (dados). Se um log `*-json.log` de contêiner estiver enorme, me mande o `du` antes de mexer.

## 1. Descobrir o contêiner e a rede do app

```bash
docker ps --format 'table {{.Names}}\t{{.Image}}\t{{.Networks}}'
```

Anote o **nome do contêiner** do app (abaixo, `APP`) e a **rede** dele (abaixo, `REDE_DO_APP`, algo como `unyfllexdigital_default`). Para conferir:

```bash
docker inspect APP --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}'
```

## 2. Serviço separado em /opt/gotenberg

```bash
sudo mkdir -p /opt/gotenberg && cd /opt/gotenberg
sudo tee docker-compose.yml > /dev/null <<'YML'
services:
  gotenberg:
    image: gotenberg/gotenberg:8
    container_name: gotenberg
    restart: unless-stopped
    command:
      - gotenberg
      - --api-timeout=60s
      - --chromium-disable-javascript=true     # o documento do PDF não usa JavaScript
      - --chromium-allow-list=file:///tmp/.*   # o Chromium só abre os arquivos enviados (sem acesso à rede)
      - --log-level=warn
    mem_limit: 1g
    logging:
      driver: json-file
      options: { max-size: "10m", max-file: "3" }
    networks: [app]
    # sem "ports": o Gotenberg não fica exposto fora do Docker
networks:
  app:
    external: true
    name: REDE_DO_APP      # troque pelo nome anotado no passo 1
YML
sudo docker compose pull
sudo docker compose up -d
sudo docker compose ps
```

Depois de funcionar, fixe a versão exata (evita atualização surpresa no próximo `pull`):

```bash
docker image inspect gotenberg/gotenberg:8 --format '{{index .RepoDigests 0}}'
# troque "image: gotenberg/gotenberg:8" pelo valor impresso (gotenberg/gotenberg@sha256:...) e rode "sudo docker compose up -d"
```

## 3. Testes a partir do contêiner do app

```bash
# saúde (pela rede interna)
docker exec APP php -r "echo file_get_contents('http://gotenberg:3000/health'), PHP_EOL;"

# conversão mínima (deve imprimir 200 e o início "%PDF")
docker exec APP php artisan tinker --execute="\$r = Http::attach('files', '<h1>teste</h1>', 'index.html')->post('http://gotenberg:3000/forms/chromium/convert/html'); echo \$r->status(), ' ', substr(\$r->body(), 0, 5), PHP_EOL;"

# o Gotenberg NÃO pode responder de fora (deve falhar)
curl -m 5 http://127.0.0.1:3000/health || echo "ok: não exposto"
```

Se o contêiner do app tiver `curl`, este teste também serve:

```bash
docker exec APP sh -c "printf '<h1>teste</h1>' > /tmp/index.html && curl -s -o /tmp/t.pdf -w '%{http_code} %{size_download}\n' --form files=@/tmp/index.html http://gotenberg:3000/forms/chromium/convert/html"
```

## 4. Ligar no Laravel

No `.env` do app:

```
FORNECEDORES_PDF_DRIVER=gotenberg
FORNECEDORES_GOTENBERG_URL=http://gotenberg:3000
```

```bash
docker exec APP php artisan config:clear
docker exec APP php artisan config:cache
```

Teste real: gere uma proposta no painel e clique em "Baixar PDF". O arquivo fica em `storage/app/fornecedores/propostas/AAAA/` (fora de `public/`). Falhas aparecem em **Execuções** (tipo `crm`, workflow `proposta-pdf`) e a tela oferece a versão de impressão.

## Voltar atrás

```bash
# no .env: FORNECEDORES_PDF_DRIVER=navegador
docker exec APP php artisan config:cache
cd /opt/gotenberg && sudo docker compose down     # remove só o contêiner do Gotenberg
```
