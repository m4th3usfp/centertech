#!/usr/bin/env bash
# Restaura um dump (.sql.gz + .sql.gz.sha256) no MariaDB do VPS. Só restaura em banco VAZIO.
#
#   ./scripts/vps/restaurar-banco.sh backups/centercorp_server_AAAAMMDD_HHMMSS.sql.gz --confirmar
set -euo pipefail
. "$(dirname "$0")/comum.sh"

DUMP="${1:-}"
[ -f "$DUMP" ] || erro "informe o arquivo .sql.gz"
[ "${2:-}" = "--confirmar" ] || erro "isto grava no banco deste servidor; repita com --confirmar no final"
[ -f "$DUMP.sha256" ] || erro "falta o arquivo $DUMP.sha256 ao lado do dump"

(cd "$(dirname "$DUMP")" && sha256sum -c "$(basename "$DUMP").sha256") || erro "o sha256 não bate: arquivo corrompido ou trocado"
gzip -t "$DUMP" || erro "o gzip está corrompido"

sql() {
    compose exec -T mariadb sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -N -B "$MARIADB_DATABASE" -e "$1"' sh "$1" </dev/null
}

TABELAS="$(sql 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')" \
    || erro "não consegui consultar o banco (o serviço mariadb está no ar?)"
[ "$TABELAS" = "0" ] || erro "o banco já tem $TABELAS tabela(s). Nada foi alterado."

echo "Restaurando $DUMP ..."
gunzip -c "$DUMP" | sem_definer \
    | compose exec -T mariadb sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'

echo "Linhas por tabela (compare com o servidor de origem):"
for tabela in $(sql "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY 1"); do
    printf '  %-32s %s\n' "$tabela" "$(sql "SELECT COUNT(*) FROM \`$tabela\`")"
done
echo "Banco restaurado."
