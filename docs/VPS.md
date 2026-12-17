# Migração do CRM para um VPS próprio

Passo a passo para sair do servidor do Chico. **Nada aqui foi executado.** O provedor ainda não foi escolhido:
a compra é o último capítulo e o resto vale para qualquer um. Os scripts ficam em `scripts/vps/`.

Comando base usado abaixo (chamado de `DC`):

```bash
docker compose -p centercorp-prod --env-file .env.production -f docker-compose.prod.yml
```

## 1. O que vai para o VPS
App, queue, scheduler, Redis, MariaDB, WAHA Center, WAHA Genius, Tailscale e, se o assistente estiver configurado, o
`agent-worker` (o `deploy.sh` liga o perfil `agent` sozinho).
`evolution_api`, `postgres` e o `redis` do Chico são dele e **não** vão — o compose sobe um `redis` próprio para o CRM.

Memória estimada (confirmar no ensaio): WAHA 2 × 1,5 GB, MariaDB ~1 GB, app+queue+scheduler+Redis ~1,2 GB,
Tailscale ~0,13 GB, sistema ~0,5 GB.

## 2. Preparar o código (antes de ter o VPS)
1. Rodar os testes: `php artisan test` e `bash scripts/vps/tests/run.sh`.
2. Commit e push. O servidor atual roda uma versão antiga: sem o push, o VPS não recebe o que é novo.
   Se o repositório estiver público, torne-o privado antes.
3. Ter à mão os valores do `.env.production` (não mande senhas por chat).

## 3. Proteger o VPS
1. Criar usuário comum com `sudo`, entrar só por chave SSH, desligar login por senha e por root.
2. Firewall liberando só o SSH.
3. Instalar Docker e o plugin Compose.

## 4. Configurar
1. `git clone` do repositório e `cp .env.production.example .env.production`.
2. Banco no próprio compose: `DB_CONNECTION=mariadb`, `DB_HOST=mariadb`, `DB_ROOT_PASSWORD=...`.
3. `WAHA_MODE=bundled`, `HTTP_BIND=127.0.0.1` (painel fora da internet) e
   `COMPOSE_PROFILES=mariadb,waha,tailscale`. Mantenha `REDIS_HOST=redis` (o Redis interno sobe sem perfil; o
   `.env.production.example` já vem com `SESSION_DRIVER`, `QUEUE_CONNECTION` e `CACHE_STORE` em `redis`).
4. `TS_AUTHKEY` com uma chave nova do Tailscale, de uso único. O nó antigo se chama `crm`: remova-o do painel do
   Tailscale só na troca, para o novo ficar com o mesmo nome.
5. `WAHA_CENTER_SESSION=CENTER`, `WAHA_GENIUS_SESSION=GENIUS`, `STORE_WHATSAPP_CENTER`, `STORE_WHATSAPP_GENIUS`.
6. Conferir que o banco externo `MIX_ATACADO_DB_*` responde a partir do VPS.
7. Fixar `WAHA_IMAGE=devlikeapro/waha@sha256:...` com o mesmo digest do servidor atual (ler lá é só leitura).
8. Rodar a pré-checagem (não mostra segredos; sai com erro se faltar algo):
   ```bash
   bash scripts/vps/preflight.sh
   ```
   Ela confere app/banco, WAHA, números das lojas, credenciais opcionais do Instagram, assets e
   ferramentas do servidor. Corrija os `FAIL` antes de continuar.

## 5. Ensaio (sem desligar nada no Chico)
A ordem importa: o banco é restaurado **antes** de o app subir, porque o script só aceita banco vazio.

1. Só o banco: `DC up -d mariadb`.
2. No seu PC, `scripts/backup-servidor.sh`. Copiar o `.sql.gz` e o `.sha256` para `backups/` no VPS.
3. `./scripts/vps/restaurar-banco.sh backups/ARQUIVO.sql.gz --confirmar` e guardar as contagens.
4. No seu PC, `./scripts/vps/midias-baixar.sh` (mostra alerta e pede confirmação). Copiar o `.tar` e o `.sha256`.
5. `DC build app`, depois `./scripts/vps/midias-restaurar.sh backups/ARQUIVO.tar --confirmar`.
6. Rodar as migrations que o dump antigo não tem (figurinhas, ofertas, Instagram, códigos de vínculo,
   assistente) **antes** de subir a interface:
   ```bash
   DC run --rm app php artisan migrate --force
   ```
7. `DC up -d app queue tailscale` e abrir o painel pelo Tailscale (nome provisório, se o antigo ainda existir).
8. **Não** subir `waha-center`, `waha-genius` nem `scheduler` enquanto os do Chico estiverem no ar.
9. Anotar `docker stats --no-stream` e `free -m`.

## 6. Troca (à noite, loja fechada)
1. Avisar a equipe e ter os dois celulares à mão.
2. Parar no Chico só os contêineres `centercorp-prod` (com `stop`, nunca `down -v` nem prune).
   O MariaDB de lá precisa continuar no ar até o dump final: pare app, queue, scheduler e os dois WAHA.
3. Gerar o dump final e as mídias.
4. No VPS, o banco ainda tem os dados do ensaio, e a restauração exige banco vazio. Confira que você está no **VPS
   novo** (`hostname`), pare o app e a fila (`DC stop app queue`) e, dentro de `DC exec mariadb mariadb -uroot -p`,
   apague e crie de novo só o banco do CRM (`DROP DATABASE nome; CREATE DATABASE nome CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`).
   Depois restaure como no ensaio. Nunca faça isso no servidor do Chico.
5. Rodar as migrations finais e subir tudo:
   ```bash
   DC run --rm app php artisan migrate --force
   DC up -d --build
   ```
   (O `./scripts/deploy.sh` já faz backup + migrations + subida; use-o se preferir.)
6. No dashboard de cada WAHA (túnel SSH), criar a sessão com o nome exato `CENTER` e `GENIUS` e ler o QR.
7. `DC exec app php artisan whatsapp:waha:check --webhook-url=http://app`. As duas devem estar `WORKING`.
   O aviso de "webhook não aponta" é esperado, porque o webhook é definido no contêiner inteiro.
8. Mandar um "teste" do seu celular para cada loja e ver se aparece no painel.

## 7. Voltar atrás
Parar os contêineres do VPS e religar os do Chico, que continuam com os volumes intactos. Será preciso conferir as
sessões do WhatsApp lá. Mensagens recebidas no VPS depois da troca não voltam sozinhas para o banco antigo.

## 8. Rotina
- Backup: `./scripts/vps/backup.sh` (ver `backup.env.example`). Copie para fora do VPS e guarde a senha em outro lugar.
- WAHA com memória alta: `./scripts/vps/waha-restart-if-needed.sh` (simula) ou `--apply`.
- Agendamentos em `scripts/vps/systemd/`, desligados: ajustar o caminho, copiar para `/etc/systemd/system/` e ativar.

## 9. Assistente do painel (opcional, desligado)
O `deploy.sh` inclui o perfil `agent` e sobe o `agent-worker` automaticamente quando o provedor está
configurado (Claude com `AI_DRIVER=claude` + `ANTHROPIC_API_KEY`, ou Muse com `MUSE_API_KEY`).
Escolha quem responde:
- **Muse:** `AI_AGENT_PROVIDER=muse`, `MUSE_API_KEY=...`. Antes, confirmar que a conta da Meta Model API funciona no
  Brasil. Modelos `-contributor` são recusados pelo código, porque a Meta treina com os dados.
- **Claude:** `AI_AGENT_PROVIDER=claude`, `AI_DRIVER=claude`, `ANTHROPIC_API_KEY=...`.

Só lê dados e só propõe rascunhos. Os trechos consultados em cada pergunta são enviados ao provedor e as
ferramentas usadas ficam registradas em `agent_runs.tool_calls` (sem argumentos nem dados de clientes).

## 10. Instagram das lojas (Graph API, opcional)
Passo a passo detalhado da Meta (IG User ID, token, permissões e erros): `docs/INSTAGRAM.md`.

A aba **Instagram** funciona em dois modos:
- **Manual (padrão):** o vendedor digita o @, o comentário e a oferta; o sistema só sugere a resposta.
- **Graph API:** com credenciais das contas Business/Creator, o comando `php artisan instagram:sync`
  (agendado a cada 10 min no `scheduler`) lê posts, **comentários**, **curtidas** e **métricas
  agregadas** (alcance, visualizações, salvos, compartilhamentos). O botão "Sincronizar Instagram"
  no painel enfileira a mesma leitura.

Configurar no `.env.production` do servidor (segredos nunca no Git nem no chat):
```dotenv
INSTAGRAM_CENTER_IG_USER_ID=
INSTAGRAM_CENTER_ACCESS_TOKEN=
INSTAGRAM_GENIUS_IG_USER_ID=
INSTAGRAM_GENIUS_ACCESS_TOKEN=
# opcionais: INSTAGRAM_SYNC_POSTS_LIMIT=6, INSTAGRAM_SYNC_MAX_PAGES=3
```
Requisitos na Meta: contas do Instagram **Business/Creator** ligadas a Páginas do Facebook, app na
Meta for Developers com as permissões `instagram_basic`, `instagram_manage_comments`,
`pages_show_list`, `pages_read_engagement` e, para métricas, `instagram_manage_insights`; token de
longa duração ou System User. Sem as credenciais, a sincronização avisa e a fila manual continua.

Limites da API (não contornamos com raspagem/scraping):
- **Quem visualizou** post/story não é listado pela API; só chegam números agregados de alcance/visualizações.
- A API entrega `@username` e o texto do comentário/curtida, não a bio ou dados pessoais do perfil.
  O vendedor pode anotar uma observação pública no card ("Oferta e observação da pessoa") para personalizar a sugestão.
- **Nada é enviado automaticamente:** o sistema gera a sugestão (com produto do post e, se houver, oferta
  confirmada), o humano aprova, copia e envia pelo Instagram; só depois marca "Já enviei".
  Sem oferta ativa e confirmada com preço, a sugestão não cita valores e pergunta o que a pessoa procura.

## 11. Escolher e comprar o VPS (por último)
Requisitos: **8 GB de RAM**, 2 vCPU, ~100 GB de disco, Debian ou Ubuntu LTS com acesso root, IPv4 e datacenter
perto do Brasil. No checkout, conferir o preço total, o valor da renovação e o prazo de reembolso.
