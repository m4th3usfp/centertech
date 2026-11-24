#!/usr/bin/env python3
"""
Trava de segurança para comandos que o Claude manda para o servidor do Chico (ssh/scp/rsync/sftp).

Hook PreToolUse (matcher: Bash). Lê o JSON do Claude Code na entrada e devolve a decisão:
  - comando local (sem ssh/scp/rsync/sftp) ......... não interfere (sai sem saída)
  - remoto, somente leitura (lista fixa) ........... allow
  - remoto, destrutivo / fora do CRM ............... deny  (bloqueia, explica o motivo)
  - remoto, qualquer outra coisa ou desconhecido ... ask   (pede confirmação ao Caio)

Rede de segurança, não garantia: scripts opacos (heredoc, bash -c, sudo) sempre caem em "ask".
Quem executa nada disso é o Caio ou o Chico a mão — só vigia o que o Claude roda.
"""
import json
import re
import shlex
import sys

SSH_OPTS_WITH_ARG = set("-i -p -o -l -F -J -L -R -D -b -c -E -e -I -m -O -Q -S -W -w".split())
FLAGS = re.IGNORECASE

# ---------------------------------------------------------------- BLOQUEAR (deny)
DENY = [
    (r"\bdocker\s+(system|volume|network|image|container|builder)\s+prune", "docker prune apaga volumes/imagens/redes de TODOS os projetos do servidor"),
    (r"\bdocker\s+volume\s+(rm|remove)\b", "apagar volume Docker pode destruir o banco/arquivos de qualquer projeto dele"),
    (r"\bdocker(-|\s+)compose\b.*\bdown\b.*(\s-v\b|--volumes|--rmi)", "compose down com -v/--rmi apaga volumes e imagens"),
    (r"\bdocker\s+(rm|rmi|kill)\b", "remover/matar container ou imagem pode atingir coisas do Chico"),
    (r"\brm\s+(-[a-z]*[rf][a-z]*|--recursive|--force)\b", "rm recursivo/forçado apaga arquivos sem volta"),
    (r"\b(mkfs\S*|fdisk|parted|wipefs|shred)\b", "mexe em disco/partição"),
    (r"\bdd\s+[^|;]*\b(if|of)=", "dd pode sobrescrever disco"),
    (r"(^|[;&|\s])(reboot|shutdown|poweroff|halt)\b|\binit\s+[06]\b|systemctl\s+(reboot|poweroff|halt)", "derruba/reinicia o servidor inteiro"),
    (r"\b(systemctl|service)\b.*\b(stop|restart|disable|mask|kill|reload)\b.*\b(docker|containerd)\b|\bservice\s+docker\s+(stop|restart)", "parar/reiniciar o Docker derruba TODOS os containers dele"),
    (r"\bkill\s+-9\b|\bpkill\b|\bkillall\b", "matar processos pode atingir serviços dele"),
    (r"\b(drop|truncate)\s+(database|table|schema|user)?\b|\bdrop\s+(database|table|schema|user)\b", "DROP/TRUNCATE apaga dados"),
    (r"\bdelete\s+from\b(?!.*\bwhere\b)|\bupdate\s+\S+\s+set\b(?!.*\bwhere\b)", "DELETE/UPDATE sem WHERE altera a tabela inteira"),
    (r"\b(grant|revoke)\b.*\bon\b|\bcreate\s+user\b|\balter\s+user\b|\bset\s+password\b", "mexe em usuários/permissões do banco dele"),
    (r"\b(chmod|chown|chgrp)\s+(-[a-z]*R|--recursive)", "permissão recursiva pode quebrar o servidor"),
    (r"\b(iptables|ip6tables|nft|ufw|firewall-cmd)\b", "mexe no firewall — pode derrubar o acesso/serviços"),
    (r"\bcrontab\s+-r\b", "apaga todos os agendamentos"),
    (r"\b(userdel|usermod|passwd|visudo|deluser|adduser|useradd)\b", "mexe em usuários do sistema"),
    (r"\bgit\s+(reset\s+--hard|clean\b|checkout\s+--\s|restore\b|push\s+.*--force|push\s+-f)", "descarta/sobrescreve alterações em repositório dele"),
    (r"\b(curl|wget)\b[^;&]*\|\s*(sudo\s+)?(ba|z)?sh\b", "baixar e executar script direto é perigoso"),
    (r"--delete\b", "rsync --delete apaga arquivos no destino"),
    (r"(^|[^>])>\s*(/etc|/var/lib|/usr|/boot|/bin|/sbin|/root|~/?\.ssh|/home/[^/\s]+/\.ssh|\S*authorized_keys|\S*\.bashrc|\S*\.profile)", "sobrescreve arquivo de sistema/acesso"),
    (r"\b(apt|apt-get|yum|dnf|snap|pip|npm)\s+(remove|purge|uninstall|autoremove|upgrade|dist-upgrade|install)\b", "instalar/remover/atualizar pacote muda o servidor dele"),
]

# ---------------------------------------------------------------- LIBERAR (somente leitura)
ALLOW_SEGMENT = [
    # inspect/config/env/printenv ficam de fora de propósito: imprimem variáveis de ambiente (senhas).
    r"docker\s+(ps|logs|version|info|images|top|port|stats\s+--no-stream)\b",
    r"docker\s+(volume|network|image)\s+(ls|list|inspect)\b",
    r"docker\s+container\s+(ls|list)\b",
    r"docker\s+system\s+df\b",
    r"docker(-|\s+)compose\s+(version|ps|logs|ls|images|top)\b",
    r"docker(-|\s+)compose\s+(-f\s+\S+\s+|--env-file\s+\S+\s+|-p\s+\S+\s+)*(version|ps|logs|ls|images|top)\b",
    r"(ls|cat|head|tail|grep|egrep|wc|sort|uniq|df|du|free|uname|uptime|whoami|id|pwd|hostname|date|stat|file|which|echo|ps|lsof|ss|netstat|nproc|lscpu|lsblk|locale|realpath|readlink|basename|dirname|true)\b",
    r"command\s+-v\b",
    r"cd\s+\S+",
    r"(systemctl\s+(status|is-active|is-enabled|list-units|list-unit-files|show)|journalctl)\b",
    r"git\s+(status|log|diff|remote\s+-v|branch|rev-parse|show|describe|config\s+--get)\b",
    r"(php|node|python3?|mariadb|mysql|mariadbd|mysqld|nginx|apache2|httpd)\s+(-v|--version|-V)\b",
    r"find\b(?!.*(-delete|-exec|-ok|-fprint))",
    r"(cat|head|tail|less|more)\s+/etc/os-release\b",
]
# Leitura que expõe segredo: nunca liberar sozinho (a senha iria parar no chat).
SECRET = re.compile(r"(\bprintenv\b|(^|[;&|]\s*)env\s*($|[;&|])|docker\s+(container\s+)?inspect|compose\b.*\bconfig\b|\.env\b|\.env\.|id_rsa|id_ed25519|\.pem\b|\.key\b|/etc/shadow|\.ssh/|credentials|secrets?\b|htpasswd|\.pgpass|\.my\.cnf)", FLAGS)
OPAQUE = re.compile(r"\b(sudo|su|bash|sh|zsh|eval|source|xargs|nohup|screen|tmux)\b|<<|\$\(|`|\bexec\b", FLAGS)
SPLIT = re.compile(r"\|\||&&|;|\||\n")
REDIRECT = re.compile(r"(^|[^2&<])>{1,2}|\btee\b")

WRAPPERS = (
    r"(?:(?:\w+=\S*|sudo|env|nohup|time|nice|exec|command|setsid|stdbuf\s+\S+"
    r"|timeout(?:\s+-\S+)*\s+\S+)\s+|(?:ba|z)?sh\s+-c\s+['\"]\s*)"
)
REMOTE_START = re.compile(
    r"(?:^|[;&|(]\s*|\n\s*)(?:" + WRAPPERS + r")*(?:sshpass\s+(?:-\w+\s+\S+\s+)?)?(ssh|scp|sftp|rsync|autossh|mosh)\b"
)
# Scripts locais que conectam no servidor por dentro (não aparecem como "ssh" no comando).
LOCAL_SERVER_SCRIPTS = re.compile(r"backup-servidor\.sh")


def emit(decision, reason):
    print(json.dumps({"hookSpecificOutput": {
        "hookEventName": "PreToolUse",
        "permissionDecision": decision,
        "permissionDecisionReason": reason,
    }}, ensure_ascii=False))
    sys.exit(0)


def is_remote(command):
    m = REMOTE_START.search(command)
    if not m:
        return None
    tool = m.group(1)
    if tool in ("scp", "rsync", "sftp"):
        # só é remoto se houver host:caminho ou user@host
        if not re.search(r"(^|\s)[\w.-]*@?[\w.-]+:[^\s]|(^|\s)[\w.-]+@[\w.-]+", command[m.end():]):
            return None
    return tool


def remote_command(command):
    """Devolve (host, comando_remoto) de um 'ssh [opções] host cmd...'. None se não der para entender."""
    try:
        tokens = shlex.split(command)
    except ValueError:
        return None
    try:
        i = next(k for k, t in enumerate(tokens) if t.split("/")[-1] == "ssh")
    except StopIteration:
        return None
    i += 1
    host = None
    while i < len(tokens):
        t = tokens[i]
        if t in SSH_OPTS_WITH_ARG:
            i += 2
            continue
        if t.startswith("-"):
            i += 1
            continue
        host = t
        i += 1
        break
    return host, " ".join(tokens[i:])


def readonly(segment):
    seg = segment.strip()
    if not seg:
        return True
    return any(re.match(p, seg, FLAGS) for p in ALLOW_SEGMENT)


def main():
    try:
        data = json.load(sys.stdin)
    except Exception:
        sys.exit(0)  # entrada estranha: não atrapalha o resto
    if data.get("tool_name") != "Bash":
        sys.exit(0)
    command = (data.get("tool_input") or {}).get("command", "")
    prefix = "TRAVA DO SERVIDOR DO CHICO: "

    tool = is_remote(command)
    if not tool and LOCAL_SERVER_SCRIPTS.search(command):
        emit("ask", prefix + "este script conecta no servidor dele (dump do banco + escreve em ~/crm/backups). Confirme com o Caio antes de rodar.")
    if not tool:
        sys.exit(0)

    for pattern, why in DENY:
        if re.search(pattern, command, FLAGS | re.DOTALL):
            emit("deny", prefix + f"BLOQUEADO — {why}. Mostre o ALERTA DE RISCO ao Caio no chat e não tente outra forma de fazer o mesmo.")

    if tool != "ssh":
        emit("ask", prefix + f"{tool} copia arquivos de/para o servidor dele. Confirme com o Caio no chat (origem, destino, o que será sobrescrito).")

    parsed = remote_command(command)
    if parsed is None:
        emit("ask", prefix + "não consegui entender o comando remoto; confirme com o Caio.")
    host, remote = parsed
    if not remote.strip():
        emit("ask", prefix + "sessão ssh interativa não dá para vigiar; confirme com o Caio.")
    if OPAQUE.search(remote):
        emit("ask", prefix + "comando remoto opaco (sudo/bash -c/heredoc/subshell/xargs): não dá para garantir que é só leitura. Explique ao Caio o que ele faz.")
    if REDIRECT.search(remote):
        emit("ask", prefix + "o comando escreve em arquivo no servidor dele; confirme com o Caio qual arquivo.")
    if SECRET.search(remote):
        emit("ask", prefix + "ia ler arquivo com segredo (.env/chave/senha) — o conteúdo cairia no chat; confirme com o Caio.")

    segments = SPLIT.split(remote)
    if all(readonly(s) for s in segments):
        emit("allow", prefix + "somente leitura, liberado.")
    emit("ask", prefix + "comando que pode alterar algo (ou que não reconheço como somente leitura). Mostre ao Caio o que faz, o risco e como desfazer, e espere o 'pode'.")


if __name__ == "__main__":
    main()
