#!/usr/bin/env bash
# RODA NO SEU PC. Baixa as mídias do WhatsApp (/app/storage/app) do servidor atual para ./backups.
# No servidor só LÊ: o tar sai direto pela conexão SSH, sem criar arquivo lá. Não apaga nada em lugar nenhum
# (se der erro, sobra um arquivo .part em ./backups; remova-o à mão).
#
#   ./scripts/vps/midias-baixar.sh
set -euo pipefail
. "$(dirname "$0")/comum.sh"

[ -f "$RAIZ/scripts/backup-servidor.env" ] && . "$RAIZ/scripts/backup-servidor.env"
SERVER_HOST="${SERVER_HOST:?defina SERVER_HOST (ex.: em scripts/backup-servidor.env)}"
SERVER_PORT="${SERVER_PORT:?defina SERVER_PORT}"
SERVER_USER="${SERVER_USER:?defina SERVER_USER}"

echo "ALERTA DE RISCO: ler todas as mídias usa disco e um pouco de CPU/RAM do servidor por alguns minutos."
echo "Não grava nem apaga nada lá. Para desistir, é só apertar Ctrl+C."
read -r -p "Digite 'baixar' para continuar: " resposta
[ "$resposta" = "baixar" ] || erro "cancelado"

umask 077   # são arquivos de clientes
mkdir -p "$RAIZ/backups"
DESTINO="$RAIZ/backups/midias_$(date +%Y%m%d_%H%M%S).tar"
SOCK_DIR="$(mktemp -d)"
SSH_OPTS=(-o ControlMaster=auto -o "ControlPath=$SOCK_DIR/ssh.sock" -o ControlPersist=120)
trap 'ssh "${SSH_OPTS[@]}" -p "$SERVER_PORT" -O exit "$SERVER_USER@$SERVER_HOST" >/dev/null 2>&1 || true' EXIT

# O shell do servidor é o fish, por isso o script remoto vai pelo stdin do bash.
remoto() {
    ssh "${SSH_OPTS[@]}" -p "$SERVER_PORT" "$SERVER_USER@$SERVER_HOST" bash -s -- "$1" <<'REMOTO'
set -euo pipefail
unset COMPOSE_PROJECT_NAME COMPOSE_FILE COMPOSE_ENV_FILES COMPOSE_PROFILES
cd "$HOME/crm"
c() { docker compose -p centercorp-prod --env-file .env.production -f docker-compose.prod.yml exec -T app "$@" </dev/null; }
case "$1" in
    contar) c sh -c 'find /app/storage/app -type f | wc -l' ;;
    # tar sai com 1 quando um arquivo muda durante a leitura (mensagem chegando): não é falha.
    tar) c sh -c 'tar -C /app/storage -cf - app || [ $? -eq 1 ]' ;;
esac
REMOTO
}

ANTES="$(remoto contar | tr -d '[:space:]')"
echo "Arquivos no servidor: $ANTES. Baixando..."
remoto tar > "$DESTINO.part"

BAIXADOS="$(tar -tvf "$DESTINO.part" | grep -c '^-' || true)"
[ "$BAIXADOS" -ge "$ANTES" ] || erro "vieram $BAIXADOS arquivos de $ANTES; o download ficou incompleto ($DESTINO.part)"
mv "$DESTINO.part" "$DESTINO"
(cd "$RAIZ/backups" && sha256sum "$(basename "$DESTINO")" > "$(basename "$DESTINO").sha256")
echo "OK: $BAIXADOS arquivos em $DESTINO ($(du -h "$DESTINO" | cut -f1))"
