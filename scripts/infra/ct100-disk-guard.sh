#!/bin/sh
# ct100-disk-guard.sh — guarda do disco do CT 100 (roda de hora em hora no host).
#
# POR QUE EXISTE: em 2026-12-18 o / do CT 100 chegou a 100% (186 de 197 GB). Caíram os runners
# do CI, o container oimpresso-staging (Pest/PHPStan) e o growthbook-mongo. O que encheu:
#   - core dumps do FrankenPHP (~1,5 GB cada) gravados na raiz do checkout do MCP;
#   - os backups dirty-*.tar.gz do self-update.sh, que levavam esses dumps junto (28 GB);
#   - checkouts temporários de sessões Claude em /tmp do container oimpresso-staging (19 GB).
# O compose (ulimits core: 0), o .gitignore e o self-update.sh fecham as duas primeiras
# fontes. Esta guarda cobre o resto: apaga só o que é comprovadamente descartável, registra
# no log o que ficou e por quê, e grita quando o disco passa do limite.
#
# O QUE ELA APAGA:
#   1. core dumps (core / core.N) na raiz dos checkouts do MCP e do staging, com mais de 10 min;
#   2. em /tmp do host e do container oimpresso-staging, diretório de primeiro nível que é cópia
#      do repo (tem .git ou artisan) e não teve arquivo alterado há GUARD_DIAS dias:
#        - worktree órfão (o .git aponta para metadado que não existe mais): ninguém consegue
#          mais commitar ali;
#        - worktree vivo ou clone: só sem alteração fora de vendor/node_modules E com o HEAD
#          já em algum branch remoto;
#        - cópia sem .git (tem artisan): só depois de GUARD_DIAS_SEM_GIT dias;
#   3. com o disco acima de GUARD_PODA_PCT, cache de build do Docker com mais de 72 h.
# O QUE ELA NUNCA TOCA: volumes, imagens, containers, bancos, .env, os checkouts canônicos.
#
# Instalação: nenhuma à mão. O self-update.sh do MCP copia este script para
# /opt/oimpresso-infra/ e a entrada de cron (infra/cron/disk-guard, de hora em hora) para
# /etc/cron.d/disk-guard. Log em /opt/oimpresso-infra/disk-guard.log.
#
# Uso:        sh scripts/infra/ct100-disk-guard.sh [--dry-run]
# Auto-teste: sh scripts/infra/ct100-disk-guard.sh --selftest
# Saída:      0 = disco abaixo do alarme · 2 = disco em ou acima de GUARD_ALARME_PCT
set -u

GUARD_DIAS="${GUARD_DIAS:-3}"
GUARD_DIAS_SEM_GIT="${GUARD_DIAS_SEM_GIT:-7}"
GUARD_ALARME_PCT="${GUARD_ALARME_PCT:-85}"
GUARD_PODA_PCT="${GUARD_PODA_PCT:-80}"
GUARD_STATUS="${GUARD_STATUS:-/opt/oimpresso-infra/disk-guard-status.json}"
GUARD_STAGING_CT="${GUARD_STAGING_CT:-oimpresso-staging}"
GUARD_CORE_DIRS="${GUARD_CORE_DIRS:-/opt/oimpresso-mcp/code /opt/oimpresso-staging/code}"
DRY=""

log() { echo "[$(date -Is 2>/dev/null || date)] [disk-guard] $*"; }

apagar() { # caminho motivo
  if [ -n "$DRY" ]; then log "dry-run: apagaria $1 ($2)"; return 0; fi
  rm -rf -- "$1" && log "apagado $1 ($2)" || log "AVISO: não consegui apagar $1"
}

recente() { # dir dias → 0 se algum arquivo (fora de vendor/node_modules) mudou há menos de N dias
  [ -n "$(find "$1" \( -name node_modules -o -name vendor \) -prune -o -type f -mtime -"$2" -print 2>/dev/null | head -n 1)" ]
}

varrer_tmp() { # dir-base — sh puro: roda no host e dentro do container (busybox)
  for d in "$1"/*/; do
    d="${d%/}"; [ -d "$d" ] || continue
    if [ ! -e "$d/.git" ] && [ ! -f "$d/artisan" ]; then continue; fi
    if [ ! -e "$d/.git" ]; then
      if recente "$d" "$GUARD_DIAS_SEM_GIT"; then log "mantido $d (cópia sem git, mexida há < ${GUARD_DIAS_SEM_GIT}d)"; continue; fi
      apagar "$d" "cópia sem git parada há ${GUARD_DIAS_SEM_GIT}d"; continue
    fi
    if recente "$d" "$GUARD_DIAS"; then log "mantido $d (mexido há < ${GUARD_DIAS}d)"; continue; fi
    if [ -f "$d/.git" ]; then
      meta="$(sed -n 's/^gitdir: *//p' "$d/.git")"
      if [ -n "$meta" ] && [ ! -d "$meta" ]; then apagar "$d" "worktree órfão: $meta não existe"; continue; fi
    fi
    if ! git -C "$d" rev-parse --verify -q HEAD >/dev/null 2>&1; then log "mantido $d (git não responde: não dá para conferir)"; continue; fi
    sujo="$(git -C "$d" status --porcelain 2>/dev/null | grep -v -E '^.. (vendor|node_modules)(/|$)' | head -n 1)"
    if [ -n "$sujo" ]; then log "mantido $d (alteração sem commit: $sujo)"; continue; fi
    fora="$(git -C "$d" rev-list -n 1 HEAD --not --remotes 2>/dev/null)"
    if [ -n "$fora" ]; then log "mantido $d (commit $fora não está em branch remoto)"; continue; fi
    if [ -f "$d/.git" ] && [ -z "$DRY" ] && git -C "$d" worktree remove --force "$d" >/dev/null 2>&1; then
      log "apagado $d (worktree limpo, HEAD publicado)"; continue
    fi
    apagar "$d" "limpo e com HEAD publicado"
  done
}

selftest() {
  base="$(mktemp -d)"; falhas=0
  velho() { find "$1" -exec touch -d '30 days ago' {} + ; }
  commit() { git -C "$1" -c user.email=t@t -c user.name=t commit -qm a; }
  mkdir -p "$base/orfao" && printf 'gitdir: %s/nao-existe\n' "$base" > "$base/orfao/.git" && velho "$base/orfao"
  mkdir -p "$base/orfao-novo" && printf 'gitdir: %s/nao-existe\n' "$base" > "$base/orfao-novo/.git"
  mkdir -p "$base/copia" && : > "$base/copia/artisan" && velho "$base/copia"
  mkdir -p "$base/outra" && : > "$base/outra/x" && velho "$base/outra"
  git init -q "$base/sujo" && : > "$base/sujo/a" && git -C "$base/sujo" add a && commit "$base/sujo" && echo b > "$base/sujo/a" && velho "$base/sujo"
  git init -q "$base/nao-publicado" && : > "$base/nao-publicado/a" && git -C "$base/nao-publicado" add a && commit "$base/nao-publicado" && velho "$base/nao-publicado"
  git clone -q "$base/nao-publicado" "$base/publicado" && velho "$base/publicado"
  varrer_tmp "$base" >/dev/null
  confere() {
    if [ "$2" = sai ] && [ -e "$base/$1" ]; then echo "FALHA: $1 devia sair"; falhas=1; fi
    if [ "$2" = fica ] && [ ! -e "$base/$1" ]; then echo "FALHA: $1 devia ficar"; falhas=1; fi
  }
  confere orfao sai; confere copia sai; confere publicado sai
  confere orfao-novo fica; confere outra fica; confere sujo fica; confere nao-publicado fica
  rm -rf -- "$base"
  [ "$falhas" = 0 ] && echo "selftest ok (7 casos)"
  return "$falhas"
}

pct() { df -P / | awk 'NR==2 {sub("%","",$5); print $5}'; }

case "${1:-}" in
  --selftest) selftest; exit $? ;;
  --sweep-tmp) DRY="${3:-}"; varrer_tmp "$2"; exit 0 ;;
  --dry-run) DRY=1 ;;
esac

antes="$(pct)"
log "início: / em ${antes}%"

for dir in $GUARD_CORE_DIRS; do
  [ -d "$dir" ] || continue
  for f in $(find "$dir" -maxdepth 1 -type f \( -name core -o -name 'core.[0-9]*' \) -mmin +10 2>/dev/null); do
    apagar "$f" "core dump"
  done
done

varrer_tmp /tmp
if docker ps --format '{{.Names}}' 2>/dev/null | grep -qx "$GUARD_STAGING_CT"; then
  docker exec -i "$GUARD_STAGING_CT" sh -s -- --sweep-tmp /tmp "$DRY" < "$0" 2>&1 | sed "s/^/[$GUARD_STAGING_CT] /"
fi

if [ "$(pct)" -ge "$GUARD_PODA_PCT" ] && [ -z "$DRY" ]; then
  log "disco acima de ${GUARD_PODA_PCT}%: podando cache de build do Docker com mais de 72 h"
  docker builder prune -f --filter until=72h 2>&1 | tail -n 1
fi

depois="$(pct)"
veredito=ok; [ "$depois" -ge "$GUARD_ALARME_PCT" ] && veredito=alarme
mkdir -p "$(dirname "$GUARD_STATUS")" 2>/dev/null
printf '{"em":"%s","antes_pct":%s,"depois_pct":%s,"alarme_pct":%s,"veredito":"%s"}\n' \
  "$(date -Is)" "$antes" "$depois" "$GUARD_ALARME_PCT" "$veredito" > "$GUARD_STATUS" 2>/dev/null
if [ "$veredito" = alarme ]; then
  log "ALARME: / em ${depois}% (limite ${GUARD_ALARME_PCT}%) depois da limpeza — ver 'du -xh --max-depth=2 /opt /var/lib'"
  exit 2
fi
log "fim: / em ${depois}%"
exit 0
