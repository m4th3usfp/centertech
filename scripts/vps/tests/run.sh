#!/usr/bin/env bash
# Testes dos scripts do VPS com um "docker" falso: não tocam em contêiner nenhum.
# As pastas temporárias ficam em /tmp (nada é apagado por aqui).
set -uo pipefail
ORIGEM="$(cd "$(dirname "$0")/.." && pwd)"
T="$(mktemp -d)"
mkdir -p "$T/bin" "$T/backups"
cat > "$T/bin/docker" <<'FAKE'
#!/usr/bin/env bash
echo "$*" >> "$FAKE_LOG"
case "$*" in
    *"COUNT(*) FROM information_schema"*) echo "$FAKE_TABELAS" ;;
    *" ps -q "*) echo id-falso ;;
    stats*) echo "$FAKE_MEM" ;;
    *waha:status*) echo "$FAKE_STATUS" ;;
esac
FAKE
chmod +x "$T/bin/docker"
export PATH="$T/bin:$PATH" FAKE_LOG="$T/log" FAKE_TABELAS=0 FAKE_MEM="1GiB / 1.5GiB" FAKE_STATUS=WORKING
export RAIZ="$T" LOG="$T/waha.log" PASSO=1
: > "$FAKE_LOG"

falhas=0
ok() { echo "ok    $1"; }
falha() { echo "FALHA $1"; falhas=$((falhas + 1)); }
espera() { # nome, código esperado, comando...
    local nome="$1" esperado="$2" saida codigo
    shift 2
    saida="$("$@" 2>&1)"
    codigo=$?
    if [ "$codigo" = "$esperado" ]; then ok "$nome"; else falha "$nome (saiu $codigo): $saida"; fi
}
nao_chamou() { if grep -q -- "$2" "$FAKE_LOG"; then falha "$1"; else ok "$1"; fi; }
chamou() { if grep -q -- "$2" "$FAKE_LOG"; then ok "$1"; else falha "$1"; fi; }

D="$T/backups/d.sql.gz"
echo "select 1;" | gzip > "$D"
(cd "$T/backups" && sha256sum d.sql.gz > d.sql.gz.sha256)

espera "restaurar exige --confirmar" 1 "$ORIGEM/restaurar-banco.sh" "$D"
FAKE_TABELAS=12 espera "restaurar recusa banco com tabelas" 1 "$ORIGEM/restaurar-banco.sh" "$D" --confirmar
espera "restaurar em banco vazio" 0 "$ORIGEM/restaurar-banco.sh" "$D" --confirmar
echo x >> "$D"
espera "restaurar recusa sha256 errado" 1 "$ORIGEM/restaurar-banco.sh" "$D" --confirmar

: > "$FAKE_LOG"
espera "waha abaixo do limite" 0 "$ORIGEM/waha-restart-if-needed.sh" --apply
nao_chamou "abaixo do limite não reinicia" "restart waha"
export FAKE_MEM="1.45GiB / 1.5GiB"
espera "waha em simulação" 0 "$ORIGEM/waha-restart-if-needed.sh"
nao_chamou "simulação não reinicia" "restart waha"
FAKE_STATUS=SCAN_QR_CODE espera "waha pedindo QR" 0 "$ORIGEM/waha-restart-if-needed.sh" --apply
nao_chamou "sessão caída não reinicia" "restart waha"
espera "waha reinicia e volta" 0 "$ORIGEM/waha-restart-if-needed.sh" --apply
chamou "reiniciou center" "restart waha-center"
chamou "reiniciou genius" "restart waha-genius"

echo "falhas: $falhas"
[ "$falhas" = 0 ]
