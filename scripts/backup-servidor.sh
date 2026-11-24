#!/usr/bin/env bash
# Backup MANUAL do banco do servidor (MariaDB do projeto centercorp-prod) para o seu PC.
# Roda no PC, não no servidor. Pede a senha do SSH uma vez só.
#
#   ./scripts/backup-servidor.sh
#
# No servidor só escreve arquivos novos em ~/crm/backups (centercorp_server_*.sql.gz e .sha256) e
# mantém os 7 mais recentes desse padrão. No PC grava em ./backups (ignorado pelo Git) e confere o sha256.
# Não altera banco, containers nem nada de fora de ~/crm/backups.
set -euo pipefail

# Endereço do servidor: defina no seu shell ou em scripts/backup-servidor.env (ignorado pelo Git), não no repositório.
[ -f "$(dirname "$0")/backup-servidor.env" ] && . "$(dirname "$0")/backup-servidor.env"
SERVER_HOST="${SERVER_HOST:?defina SERVER_HOST (ex.: em scripts/backup-servidor.env)}"
SERVER_PORT="${SERVER_PORT:?defina SERVER_PORT}"
SERVER_USER="${SERVER_USER:?defina SERVER_USER}"
KEEP="${KEEP:-7}"

cd "$(dirname "$0")/.."
OUT_DIR="./backups"
mkdir -p "$OUT_DIR"

STAMP="$(date +%Y%m%d_%H%M%S)"
SOCK_DIR="$(mktemp -d)"
SOCK="$SOCK_DIR/ssh.sock"
SSH_OPTS=(-o ControlMaster=auto -o "ControlPath=$SOCK" -o ControlPersist=120)

cleanup() {
    ssh "${SSH_OPTS[@]}" -p "$SERVER_PORT" -O exit "$SERVER_USER@$SERVER_HOST" >/dev/null 2>&1 || true
    rm -rf "$SOCK_DIR"
}
trap cleanup EXIT

echo "Conectando em $SERVER_USER@$SERVER_HOST:$SERVER_PORT (a senha é pedida uma vez)..."

# O shell do servidor é o fish, então o script remoto vai pelo stdin do bash (nada de aspas na linha de comando).
REMOTE_OUTPUT="$(ssh "${SSH_OPTS[@]}" -p "$SERVER_PORT" "$SERVER_USER@$SERVER_HOST" bash -s -- "$STAMP" "$KEEP" <<'REMOTE'
set -euo pipefail
umask 077   # o dump tem dados de clientes: só o dono do usuário lê
STAMP="$1"
KEEP="$2"
unset COMPOSE_PROJECT_NAME COMPOSE_FILE COMPOSE_ENV_FILES COMPOSE_PROFILES

cd "$HOME/crm"
mkdir -p backups
NAME="centercorp_server_${STAMP}.sql.gz"

docker compose -p centercorp-prod --env-file .env.production -f docker-compose.prod.yml \
    exec -T mariadb sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines --triggers "$MARIADB_DATABASE"' \
    | sed -E 's#/\*!50013 DEFINER=`[^`]*`@`[^`]*` SQL SECURITY DEFINER \*/#/*!50013 SQL SECURITY INVOKER */#' \
    | gzip > "backups/$NAME"

gzip -t "backups/$NAME"
(cd backups && sha256sum "$NAME" > "$NAME.sha256")

# Retenção: apaga só os dumps antigos deste mesmo padrão (nunca outros arquivos).
ls -1t backups/centercorp_server_*.sql.gz 2>/dev/null | tail -n +"$((KEEP + 1))" | while read -r old; do
    rm -f -- "$old" "$old.sha256"
done

echo "ARQUIVO=$NAME"
REMOTE
)"

NAME="$(printf '%s\n' "$REMOTE_OUTPUT" | sed -n 's/^ARQUIVO=//p' | tail -n1)"
if [ -z "$NAME" ]; then
    echo "Não consegui identificar o arquivo gerado no servidor. Saída:" >&2
    printf '%s\n' "$REMOTE_OUTPUT" >&2
    exit 1
fi

echo "Baixando $NAME..."
scp "${SSH_OPTS[@]}" -P "$SERVER_PORT" \
    "$SERVER_USER@$SERVER_HOST:crm/backups/$NAME" \
    "$SERVER_USER@$SERVER_HOST:crm/backups/$NAME.sha256" \
    "$OUT_DIR/"

(cd "$OUT_DIR" && sha256sum -c "$NAME.sha256")
gzip -t "$OUT_DIR/$NAME"

echo
echo "Backup do servidor salvo em: $OUT_DIR/$NAME ($(du -h "$OUT_DIR/$NAME" | cut -f1))"
