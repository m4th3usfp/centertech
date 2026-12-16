#!/usr/bin/env bash
# Coloca no VPS as mídias baixadas pelo midias-baixar.sh. Não sobrescreve arquivo que já exista.
#
#   ./scripts/vps/midias-restaurar.sh backups/midias_AAAAMMDD_HHMMSS.tar --confirmar
set -euo pipefail
. "$(dirname "$0")/comum.sh"

ARQUIVO="${1:-}"
[ -f "$ARQUIVO" ] || erro "informe o arquivo .tar"
[ "${2:-}" = "--confirmar" ] || erro "isto grava no volume de mídias deste servidor; repita com --confirmar no final"
[ -f "$ARQUIVO.sha256" ] || erro "falta o arquivo $ARQUIVO.sha256"
(cd "$(dirname "$ARQUIVO")" && sha256sum -c "$(basename "$ARQUIVO").sha256") || erro "o sha256 não bate"

LISTA="$(tar -tf "$ARQUIVO")"
if grep -qvE '^app(/|$)' <<<"$LISTA" || grep -qE '(^|/)\.\.(/|$)' <<<"$LISTA"; then
    erro "o tar tem caminhos fora de app/: não vou extrair"
fi
ESPERADOS="$(tar -tvf "$ARQUIVO" | grep -c '^-' || true)"

# Contêiner descartável sem entrypoint: não precisa do app no ar.
compose run --no-deps -T --entrypoint sh app -c 'tar -C /app/storage -xf - --skip-old-files' < "$ARQUIVO"
TOTAL="$(compose run --no-deps -T --entrypoint sh app -c 'find /app/storage/app -type f | wc -l' </dev/null | tr -d '[:space:]')"

[ "$TOTAL" -ge "$ESPERADOS" ] || erro "o volume tem $TOTAL arquivos, o tar tem $ESPERADOS"
echo "OK: $ESPERADOS arquivos no tar, $TOTAL no volume."
