#!/usr/bin/env bash
# Reinicia o WAHA de uma loja só quando a memória passou do limite e a sessão está WORKING.
# Sem --apply apenas mostra o que faria. Um por vez; se um não voltar, não mexe no outro.
#
#   ./scripts/vps/waha-restart-if-needed.sh            # simulação
#   ./scripts/vps/waha-restart-if-needed.sh --apply
set -euo pipefail
. "$(dirname "$0")/comum.sh"

APLICAR=0
[ "${1:-}" = "--apply" ] && APLICAR=1
LIMITE_MIB="${LIMITE_MIB:-1350}"
ESPERA_MAX="${ESPERA_MAX:-300}"
PASSO="${PASSO:-10}"
LOG="${LOG:-$RAIZ/backups/waha-restart.log}"

mkdir -p "$(dirname "$LOG")"
exec 9>"$LOG.lock"
flock -n 9 || erro "já existe um reinício em andamento"

registrar() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*" | tee -a "$LOG"; }
artisan() { compose exec -T app php artisan "$@" </dev/null; }
situacao() { artisan whatsapp:waha:status "$1" 2>/dev/null | tr -d '[:space:]' || echo ERRO; }

# "1.35GiB / 1.5GiB" -> 1382
memoria_mib() {
    docker stats --no-stream --format '{{.MemUsage}}' "$1" | awk '{
        v = $1; u = v; sub(/[0-9.]+/, "", u); sub(/[A-Za-z]+/, "", v)
        if (u == "GiB") v *= 1024; else if (u == "KiB") v /= 1024; else if (u != "MiB") exit 1
        printf "%d\n", v
    }'
}

for loja in center genius; do
    id="$(compose ps -q "waha-$loja" </dev/null)"
    if [ -z "$id" ]; then
        registrar "$loja: contêiner não está rodando, nada a fazer"
        continue
    fi

    if ! mib="$(memoria_mib "$id")" || [ -z "$mib" ]; then
        registrar "$loja: não consegui ler a memória, nada a fazer"
        continue
    fi

    estado="$(situacao "$loja")"
    if [ "$mib" -lt "$LIMITE_MIB" ]; then
        registrar "$loja: ${mib} MiB (limite $LIMITE_MIB), sessão $estado, sem reinício"
        continue
    fi
    # Sessão caída ou pedindo QR precisa de gente; reiniciar poderia piorar.
    if [ "$estado" != "WORKING" ]; then
        registrar "$loja: ${mib} MiB, mas sessão $estado: não reinicio"
        continue
    fi
    if [ "$APLICAR" != 1 ]; then
        registrar "$loja: ${mib} MiB, REINICIARIA (simulação)"
        continue
    fi

    registrar "$loja: ${mib} MiB, reiniciando"
    artisan whatsapp:waha:maintenance "$loja" --minutes=10
    compose restart "waha-$loja" </dev/null

    esperou=0
    voltou=0
    while [ "$esperou" -lt "$ESPERA_MAX" ]; do
        sleep "$PASSO"
        esperou=$((esperou + PASSO))
        if [ "$(situacao "$loja")" = "WORKING" ]; then
            voltou=1
            break
        fi
    done
    artisan whatsapp:waha:maintenance "$loja" --clear

    if [ "$voltou" != 1 ]; then
        registrar "$loja: NÃO voltou em ${ESPERA_MAX}s; parando aqui"
        avisar "WhatsApp $loja não voltou depois do reinício programado. Abra o painel do WAHA."
        exit 1
    fi
    registrar "$loja: voltou em ${esperou}s"
done
