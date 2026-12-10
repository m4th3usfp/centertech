# CRM no Laravel Cloud (PostgreSQL)

Guia da mudança do MariaDB (servidor do Chico) para o Laravel Cloud. **Senhas e chaves ficam só no painel do Cloud ou no `.env` do seu PC: nunca no Git nem no chat.**

Regras para o servidor do Chico: nada de `docker compose down` (muito menos `down -v`), não apagar volume, não mexer no WAHA sem combinar com ele.

## 0. Antes de gastar: perguntar ao Chico

O WAHA continua no servidor dele. Para o CRM na nuvem funcionar:

- A API do WAHA (CENTER e GENIUS) pode ficar acessível pela internet **com HTTPS e chave de API**? O CRM usa isso para baixar mídia, descobrir telefone de contato `@lid`, checar a sessão e no broadcast.
- Ele aceita apontar o webhook de cada sessão para a nova URL, com a mesma chave HMAC? Isso reinicia a sessão ou pede QR code de novo na versão dele?
- Como copiar as mídias do volume `app-storage` sem pesar o servidor?

Se a resposta for não, a alternativa é um VPS (o `docker-compose.prod.yml` já serve).

## 1. No site do Laravel Cloud (você)

Os nomes de menu podem ser um pouco diferentes; este passo a passo não foi testado no painel.

1. Criar a conta/projeto no plano **Starter** e definir um **limite de gasto**.
2. Conectar o GitHub e escolher o repositório `centertechcorp/projetoCRM` (os commits precisam estar enviados).
3. Região: **US East** (não há São Paulo). App e banco **na mesma região**.
4. Criar um **Serverless Postgres** no menor tamanho, com restauração (PITR) de **7 dias**.
5. Criar um **Object Storage** **privado** e anexar ao ambiente. Anote o **nome do disco** que o painel mostrar.
6. Comando de deploy: `php artisan migrate --force` (o build padrão de Composer e `npm run build` serve).
7. Variáveis de ambiente (as do banco e do armazenamento o Cloud costuma preencher sozinho):

| Variável | Valor |
|---|---|
| `APP_NAME` | `CENTER TECH CRM` |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_KEY` | **a mesma da produção atual** |
| `APP_URL` | a URL que o Cloud der |
| `DB_CONNECTION` | `pgsql` |
| `DB_TIMEZONE` | `America/Sao_Paulo` |
| `SESSION_DRIVER`, `QUEUE_CONNECTION`, `CACHE_STORE` | `database` |
| `SESSION_SECURE_COOKIE` | `true` |
| `FILESYSTEM_DISK` | o nome do disco do Object Storage (ex.: `s3`) |
| `AI_DRIVER` | `off` |
| `LOG_LEVEL` | `warning` |

**Durante o teste, não preencha nada de WAHA (`WAHA_*`), não ligue o agendador e não crie a fila.** Assim o CRM de teste não fala com o WhatsApp.

Só na troca (fase 4): `WAHA_CENTER_BASE_URL`, `WAHA_GENIUS_BASE_URL`, `WAHA_CENTER_API_KEY`, `WAHA_GENIUS_API_KEY`, `WAHA_CENTER_SESSION`, `WAHA_GENIUS_SESSION`, `WAHA_WEBHOOK_HMAC_KEY` (obrigatória: sem ela o webhook recusa tudo), e se usados `WAHA_ALERT_PHONES`, `WHATSAPP_FOLLOWUP_*`, `WHATSAPP_LEAD_KEYWORDS`, `MIX_ATACADO_DB_*` (copiar da produção atual).

O banco `MIX_ATACADO_DB_*` é externo: confira se ele aceita conexão vinda da nuvem.

## 2. Ensaio com os dados reais (no seu PC)

São dados de clientes: só com o seu ok.

1. `./scripts/backup-servidor.sh` — cria um dump **no servidor** (usa um pouco de RAM/CPU, mantém os 7 mais recentes). Fora do pico e com o Chico avisado.
2. Restaurar num banco **descartável** do MariaDB local (nunca por cima do `crm`):

```bash
docker compose up -d mariadb laravel.test
docker compose exec -T mariadb sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "create database producao_ensaio"'
gunzip -c backups/ARQUIVO.sql.gz | docker compose exec -T mariadb sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" producao_ensaio'
```

3. No `.env` **local**, preencher com os dados do Postgres do Cloud (o painel precisa permitir conexão externa): `PGSQL_TARGET_HOST`, `PGSQL_TARGET_PORT`, `PGSQL_TARGET_DATABASE`, `PGSQL_TARGET_USERNAME`, `PGSQL_TARGET_PASSWORD`, `PGSQL_TARGET_SSLMODE=require`.
4. Simular e depois copiar (o esquema já foi criado pelo deploy):

```bash
S="-e DB_DATABASE=producao_ensaio -e DB_USERNAME=root -e DB_PASSWORD=SENHA_ROOT_LOCAL"
docker compose exec -T $S laravel.test php artisan db:copy-mariadb-to-pg --dry-run
docker compose exec -T $S laravel.test php artisan db:copy-mariadb-to-pg
```

O comando recusa destino com dados, desfaz tudo se contagem ou conteúdo não baterem e acerta os contadores de id.

5. **Conferir o horário:** abra no CRM novo uma conversa cujo horário você conhece. Se estiver adiantada ou atrasada em horas, **pare**: o fuso do banco restaurado é diferente do servidor.
6. Conferir login, abas do painel, Relatório e Boletos.
7. Duplicatas antigas de conversa, apontando para o banco novo (`-e DB_CONNECTION=pgsql_target`): `php artisan whatsapp:chats:merge-duplicates` (simulação); só depois de ler a lista, `--apply`.

Antes da troca, o banco de teste do Cloud precisa ser **recriado vazio** (a cópia não roda sobre dados).

## 3. Mídias

Os arquivos precisam estar no PC (em `storage/app/private/`, mantendo `whatsapp-media/` e `broadcasts/`). Com as variáveis `AWS_*` do bucket no `.env` local:

```bash
docker compose exec -T -e DB_CONNECTION=pgsql_target laravel.test php artisan whatsapp:media:upload --to=s3            # simulação
docker compose exec -T -e DB_CONNECTION=pgsql_target laravel.test php artisan whatsapp:media:upload --to=s3 --apply
```

`--to` tem que ser o **mesmo nome de disco** que o app usa na nuvem, e esse disco precisa existir em `config/filesystems.php`. O comando não apaga nada na origem e pode ser repetido.

**Não use o `whatsapp:broadcast` na nuvem antes de enviar a pasta `broadcasts/`:** ela é a lista de quem já recebeu.

## 4. Dia da troca (fora do horário das lojas)

Os comandos exatos do servidor serão escritos depois de ver o `docker ps` de lá (o WAHA pode estar no **mesmo grupo** do CRM, e um `down` o derrubaria).

- [ ] Backup do servidor feito e conferido
- [ ] Parar **só** `queue` e `scheduler` antigos, pelo nome
- [ ] Dump final → banco descartável novo → copiar para o Postgres **vazio** do Cloud
- [ ] Horário e contagens conferidos
- [ ] Mídias e `broadcasts/` enviadas
- [ ] No Cloud: variáveis do WAHA, agendador ligado, processo de fila `php artisan queue:work --sleep=1 --tries=3 --max-time=3600`, **hibernação desligada** (job em fila não acorda o ambiente)
- [ ] Webhook das duas sessões apontando para `https://SUA-URL/api/whatsapp/waha/center` e `/genius`
- [ ] `php artisan whatsapp:waha:check` no Cloud
- [ ] Parar `app` e `mariadb` antigos (**WAHA continua no ar**)
- [ ] Mensagem de teste nas duas lojas; conferir no WhatsApp o que chegou durante a janela

**Voltar atrás:** antes de chegarem dados novos, basta apontar o webhook de volta e religar o antigo. Depois disso, o que entrou no Cloud precisaria ser copiado de volta. Rodar `scripts/deploy.sh` no servidor antigo religa o CRM de lá.

## 5. Depois

- Manter o servidor antigo parado e intacto por alguns dias.
- Criar um `pg_dump` periódico guardado **fora** do Cloud (o `backup-servidor.sh` só sabe fazer MariaDB).
- O CRM passa a ser público na internet: usar senhas fortes. O login limita 5 tentativas por e-mail e IP, e 30 por e-mail a cada 15 minutos.
