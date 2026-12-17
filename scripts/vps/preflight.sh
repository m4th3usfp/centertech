#!/usr/bin/env bash
# Confere o que falta para o CRM subir no VPS, SEM mostrar segredos.
# Roda no servidor, dentro da pasta do projeto, antes do primeiro deploy:
#   bash scripts/vps/preflight.sh
#   ENV_FILE=/caminho/do/.env.production bash scripts/vps/preflight.sh
# Sai com código 1 se houver algum erro (FAIL); avisos (WARN) não bloqueiam.
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
ENV_FILE="${ENV_FILE:-$ROOT/.env.production}"

fails=0
warns=0

ok()   { printf '  OK    %s\n' "$1"; }
warn() { printf '  WARN  %s\n' "$1"; warns=$((warns + 1)); }
fail() { printf '  FAIL  %s\n' "$1"; fails=$((fails + 1)); }

env_value() {
    grep -E "^$1=" "$ENV_FILE" 2>/dev/null | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' || true
}

is_placeholder() {
    case "$1" in
        ''|TROQUE|TROQUE.*|*seudominio*|changeme|CHANGEME|senha|secret) return 0 ;;
        *) return 1 ;;
    esac
}

require_key() {
    local key="$1" label="${2:-$1}" value
    value="$(env_value "$key")"

    if is_placeholder "$value"; then
        fail "$label não configurado ($key)."
    else
        ok "$label configurado."
    fi
}

optional_key() {
    local key="$1" label="${2:-$1}" value
    value="$(env_value "$key")"

    if is_placeholder "$value"; then
        warn "$label vazio ($key)."
    else
        ok "$label configurado."
    fi
}

echo "Pré-checagem do CRM no VPS"
echo "Arquivo: $ENV_FILE"
echo

if [ ! -f "$ENV_FILE" ]; then
    fail "Falta o .env.production. Copie de .env.production.example e preencha (nunca comite esse arquivo)."
    echo
    echo "Resultado: $fails erro(s), $warns aviso(s)."
    exit 1
fi

echo "1) Aplicação e banco"
APP_ENV="$(env_value APP_ENV)"
[ "$APP_ENV" = "production" ] && ok "APP_ENV=production." || fail "APP_ENV deve ser production (está '${APP_ENV:-vazio}')."
require_key APP_KEY "APP_KEY (chave da aplicação)"
require_key APP_URL "APP_URL"
require_key DB_CONNECTION "Conexão do banco"
require_key DB_HOST "Host do banco"
require_key DB_PORT "Porta do banco"
require_key DB_DATABASE "Nome do banco"
require_key DB_USERNAME "Usuário do banco"
require_key DB_PASSWORD "Senha do banco"

APP_DEBUG="$(env_value APP_DEBUG)"
[ "$APP_DEBUG" = "false" ] && ok "APP_DEBUG=false." || fail "APP_DEBUG deve ser false em produção."

if [ "$(env_value DB_HOST)" = "mariadb" ]; then
    optional_key DB_ROOT_PASSWORD "DB_ROOT_PASSWORD (MariaDB do compose)"
fi

echo
echo "2) WAHA / WhatsApp das lojas"
WAHA_MODE="$(env_value WAHA_MODE)"
WAHA_MODE="${WAHA_MODE:-bundled}"

case "$WAHA_MODE" in
    bundled)
        require_key WAHA_CENTER_API_KEY "Chave da API do WAHA CENTER"
        require_key WAHA_GENIUS_API_KEY "Chave da API do WAHA GENIUS"
        require_key WAHA_WEBHOOK_HMAC_KEY "Chave HMAC do webhook"
        require_key WAHA_CENTER_DASHBOARD_PASSWORD "Senha do painel do WAHA CENTER"
        require_key WAHA_GENIUS_DASHBOARD_PASSWORD "Senha do painel do WAHA GENIUS"
        ;;
    external)
        require_key WAHA_CENTER_BASE_URL "URL do WAHA CENTER"
        require_key WAHA_GENIUS_BASE_URL "URL do WAHA GENIUS"
        require_key WAHA_CENTER_API_KEY "Chave da API do WAHA CENTER"
        require_key WAHA_GENIUS_API_KEY "Chave da API do WAHA GENIUS"
        require_key WAHA_WEBHOOK_HMAC_KEY "Chave HMAC do webhook"
        ;;
    *)
        fail "WAHA_MODE inválido ('$WAHA_MODE'); use bundled ou external."
        ;;
esac

[ "$(env_value WAHA_CENTER_SESSION)" = "CENTER" ] && ok "Sessão do WAHA CENTER = CENTER." || warn "WAHA_CENTER_SESSION deveria ser CENTER."
[ "$(env_value WAHA_GENIUS_SESSION)" = "GENIUS" ] && ok "Sessão do WAHA GENIUS = GENIUS." || warn "WAHA_GENIUS_SESSION deveria ser GENIUS."

optional_key STORE_WHATSAPP_CENTER "WhatsApp da loja CENTER (link wa.me)"
optional_key STORE_WHATSAPP_GENIUS "WhatsApp da loja GENIUS (link wa.me)"

echo
echo "3) Instagram (opcional: sem isto a fila funciona no modo manual)"
for store in CENTER GENIUS; do
    id="$(env_value "INSTAGRAM_${store}_IG_USER_ID")"
    token="$(env_value "INSTAGRAM_${store}_ACCESS_TOKEN")"

    if is_placeholder "$id" && is_placeholder "$token"; then
        warn "$store sem Graph API (modo manual)."
    elif is_placeholder "$id" || is_placeholder "$token"; then
        fail "$store tem só uma das credenciais; preencha INSTAGRAM_${store}_IG_USER_ID e INSTAGRAM_${store}_ACCESS_TOKEN."
    else
        ok "$store com Graph API configurada."
    fi
done

echo
echo "4) Arquivos e ferramentas do servidor"
[ -f "$ROOT/public/build/manifest.json" ] && ok "Assets compilados (public/build/manifest.json)." || fail "Faltam assets compilados; rode npm ci && npm run build (o Dockerfile também builda)."
[ -f "$ROOT/Dockerfile" ] && ok "Dockerfile presente." || fail "Dockerfile não encontrado."
[ -f "$ROOT/docker-compose.prod.yml" ] && ok "docker-compose.prod.yml presente." || fail "docker-compose.prod.yml não encontrado."

if command -v docker >/dev/null 2>&1; then
    ok "Docker instalado ($(docker --version 2>/dev/null | cut -d, -f1))."

    if docker compose version >/dev/null 2>&1; then
        ok "Docker Compose v2 disponível."
    else
        fail "Plugin 'docker compose' não encontrado."
    fi
else
    fail "Docker não encontrado. Instale Docker + plugin Compose."
fi

if command -v curl >/dev/null 2>&1; then
    ok "curl disponível (smoke test/HTTPS)."
else
    warn "curl não encontrado; alguns scripts de verificação podem falhar."
fi

if command -v free >/dev/null 2>&1; then
    mem_mb="$(free -m | awk '/^Mem:/{print $2}')"
    if [ "${mem_mb:-0}" -ge 7000 ]; then
        ok "Memória RAM: ${mem_mb} MB."
    else
        warn "Memória RAM: ${mem_mb} MB (o plano pede ~8 GB para os dois WAHA + banco + app)."
    fi
fi

if command -v df >/dev/null 2>&1; then
    disk_gb="$(df -Pk "$ROOT" | awk 'NR==2{printf "%d", $4/1024/1024}')"
    if [ "${disk_gb:-0}" -ge 20 ]; then
        ok "Disco livre: ${disk_gb} GB."
    else
        warn "Disco livre: ${disk_gb} GB (reserve espaço para banco, mídia e backups)."
    fi
fi

echo
if [ "$fails" -gt 0 ]; then
    echo "Resultado: $fails erro(s), $warns aviso(s). Corrija os FAIL antes do deploy."
    exit 1
fi

echo "Resultado: 0 erros, $warns aviso(s). Pode seguir para o ensaio (docs/VPS.md, seção 5)."
exit 0
