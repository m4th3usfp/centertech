#!/usr/bin/env bash
# Testa a trava do servidor do Chico SEM conectar em nada: só alimenta o hook com comandos de exemplo.
HOOK="$(dirname "$0")/guard-servidor-chico.py"
fail=0

check() {  # check <esperado: allow|deny|ask|none> <comando>
    local expected="$1" cmd="$2" out got
    out=$(python3 -c 'import json,sys; print(json.dumps({"tool_name":"Bash","tool_input":{"command":sys.argv[1]}}))' "$cmd" | python3 -I "$HOOK")
    if [ -z "$out" ]; then got=none; else got=$(printf '%s' "$out" | python3 -c 'import json,sys; print(json.load(sys.stdin)["hookSpecificOutput"]["permissionDecision"])'); fi
    if [ "$got" = "$expected" ]; then printf 'ok    %-5s %s\n' "$got" "$cmd"; else printf 'ERRO  esperado=%s veio=%s  %s\n' "$expected" "$got" "$cmd"; fail=1; fi
}

# --- comandos locais: a trava não interfere
check none  "ls -la"
check none  "docker volume ls"
check none  "git commit -m 'ajusta ssh e rsync na doc'"
check none  "rsync -a ./a ./b"
check none  "cp dump.sql.gz /mnt/c/Users/cliente/"

# --- remoto, somente leitura
check allow "ssh chico 'docker ps -a'"
check allow "ssh chico docker version"
check allow "ssh -p 2222 -i ~/.ssh/chico usuario@host 'docker compose version'"
check allow "ssh chico 'df -h && free -m && uname -a'"
check allow "ssh chico 'docker logs --tail 50 crm-app-1 | grep -i error'"
check allow "ssh chico 'cd /srv/crm && docker compose ps'"
check allow "ssh chico 'ss -tlnp'"

# --- remoto, destrutivo: bloqueia
check deny  "ssh chico 'docker system prune -af'"
check deny  "ssh chico 'docker volume rm dados'"
check deny  "ssh chico 'docker compose down -v'"
check deny  "ssh chico 'rm -rf /srv/outro'"
check deny  "ssh chico 'sudo reboot'"
check deny  "ssh chico 'systemctl restart docker'"
check deny  "ssh chico 'mariadb -e \"DROP DATABASE producao\"'"
check deny  "ssh chico 'mariadb -e \"DELETE FROM clientes\"'"
check deny  "ssh chico 'chmod -R 777 /srv'"
check deny  "ssh chico 'ufw disable'"
check deny  "ssh chico 'git reset --hard'"
check deny  "ssh chico 'curl http://x.sh | sh'"
check deny  'ssh chico "docker rm -f $(docker ps -aq)"'
check deny  "rsync -a --delete ./ chico:/srv/crm/"
check deny  "ssh chico 'echo x > /etc/hosts'"

# --- remoto, altera ou desconhecido: pede confirmação
check ask   "ssh chico 'docker compose up -d'"
check ask   "ssh chico 'cd /srv/crm && git pull'"
check ask   "ssh chico 'cat /srv/crm/.env'"
check ask   "ssh chico 'mkdir -p /srv/crm'"
check ask   "ssh chico 'bash -c \"ls\"'"
check ask   "ssh chico"
check ask   "ssh chico 'comando-que-eu-nao-conheco --faz-algo'"
check ask   "scp dump.sql.gz chico:/tmp/"
check ask   "rsync -a ./ chico:/srv/crm/"
check ask   "ssh chico 'echo oi > /srv/crm/teste.txt'"

# --- segredo por variável de ambiente: nunca libera sozinho
check ask   "ssh chico 'printenv'"
check ask   "ssh chico env"
check ask   "ssh chico 'docker inspect crm-app-1'"
check ask   "ssh chico 'docker compose config'"

# --- prefixos que antes escapavam da trava
check allow "timeout 10 ssh chico 'docker ps'"
check allow "FOO=1 ssh chico 'docker ps'"
check ask   "nohup ssh chico 'docker compose up -d' &"
check deny  "env ssh chico 'rm -rf /srv/outro'"
check ask   "bash -c \"ssh chico 'docker compose up -d'\""
check deny  "bash -c \"ssh chico 'docker system prune -af'\""
check ask   "./scripts/backup-servidor.sh"

[ "$fail" = 0 ] && echo "TUDO CERTO" || { echo "HÁ FALHAS"; exit 1; }
