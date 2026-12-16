# Funções comuns dos scripts do VPS. Não execute direto: os outros scripts fazem "source".
RAIZ="${RAIZ:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"
PROJETO="${PROJETO:-centercorp-prod}"
# Variáveis do shell não podem redirecionar o compose para outro projeto ou arquivo.
unset COMPOSE_PROJECT_NAME COMPOSE_FILE COMPOSE_ENV_FILES COMPOSE_PROFILES

compose() {
    docker compose -p "$PROJETO" --env-file "$RAIZ/.env.production" -f "$RAIZ/docker-compose.prod.yml" "$@"
}

erro() {
    echo "ERRO: $*" >&2
    exit 1
}

# Tira o DEFINER das views: ficaria preso ao usuário de origem e quebraria a restauração.
sem_definer() {
    sed -E 's#/\*!50013 DEFINER=`[^`]*`@`[^`]*` SQL SECURITY DEFINER \*/#/*!50013 SQL SECURITY INVOKER */#'
}

# Aviso no WhatsApp pelos telefones de WAHA_ALERT_PHONES. Falhar aqui não pode esconder o erro original.
avisar() {
    compose exec -T app php artisan whatsapp:ops:alert "$1" </dev/null || echo "Aviso não enviado: $1" >&2
}
