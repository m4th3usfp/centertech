#!/usr/bin/env bash
# Backup criptografado do VPS: banco + mídias. NÃO apaga nada: no fim, lista os backups mais antigos que os
# últimos $KEEP para você remover à mão (e copiar os novos para fora do VPS).
#
#   ./scripts/vps/backup.sh
#
# Configuração em scripts/vps/backup.env (fora do Git), veja backup.env.example.
# Para abrir um arquivo: gpg -d --batch --pinentry-mode loopback --passphrase-file SENHA arquivo.gpg > arquivo
set -euo pipefail
. "$(dirname "$0")/comum.sh"

[ -f "$RAIZ/scripts/vps/backup.env" ] && . "$RAIZ/scripts/vps/backup.env"
SENHA="${BACKUP_PASSPHRASE_FILE:?defina BACKUP_PASSPHRASE_FILE em scripts/vps/backup.env}"
DESTINO="${BACKUP_DIR:-$RAIZ/backups}"
KEEP="${KEEP:-7}"
[ -s "$SENHA" ] || erro "arquivo de senha vazio ou inexistente: $SENHA"
[[ "$KEEP" =~ ^[1-9][0-9]*$ ]] || erro "KEEP precisa ser um número maior que zero"

umask 077
mkdir -p "$DESTINO"
exec 9>"$DESTINO/.backup.lock"
flock -n 9 || erro "já existe um backup rodando"

STAMP="$(date +%Y%m%d_%H%M%S)"
BANCO="centercorp_vps_db_${STAMP}.sql.gz.gpg"
MIDIAS="centercorp_vps_midias_${STAMP}.tar.gpg"

terminou=0
ao_sair() {
    if [ "$terminou" != 1 ]; then
        avisar "Backup do VPS FALHOU em $(date '+%d/%m %H:%M'). Confira o servidor (sobras .part em $DESTINO)."
    fi
}
trap ao_sair EXIT

cifrar() { gpg --batch --yes --pinentry-mode loopback --passphrase-file "$SENHA" --symmetric --cipher-algo AES256 -o "$1"; }
abrir() { gpg --batch --quiet --pinentry-mode loopback --passphrase-file "$SENHA" -d "$1"; }

compose exec -T mariadb sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines --triggers "$MARIADB_DATABASE"' </dev/null \
    | sem_definer | gzip | cifrar "$DESTINO/$BANCO.part"
abrir "$DESTINO/$BANCO.part" | gzip -t

compose exec -T app sh -c 'tar -C /app/storage -cf - app || [ $? -eq 1 ]' </dev/null | cifrar "$DESTINO/$MIDIAS.part"
abrir "$DESTINO/$MIDIAS.part" | tar -tf - >/dev/null

for nome in "$BANCO" "$MIDIAS"; do
    mv "$DESTINO/$nome.part" "$DESTINO/$nome"
    (cd "$DESTINO" && sha256sum "$nome" > "$nome.sha256")
done

terminou=1
echo "Backup OK: $DESTINO/$BANCO e $DESTINO/$MIDIAS"

for padrao in 'centercorp_vps_db_*.sql.gz.gpg' 'centercorp_vps_midias_*.tar.gpg'; do
    antigos="$(find "$DESTINO" -maxdepth 1 -type f -name "$padrao" | sort -r | tail -n +"$((KEEP + 1))")"
    [ -z "$antigos" ] || { echo "Mais antigos que os últimos $KEEP (remova à mão, junto do .sha256):"; echo "$antigos"; }
done
