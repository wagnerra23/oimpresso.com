#!/usr/bin/env bash
# self-update.sh — GitOps pull-deploy do MCP server no CT 100 (ADR 0062 + 0256).
#
# POR QUE EXISTE: o deploy.yml é Hostinger-only (ADR 0062 separa os runtimes), então
# NÃO havia caminho main→CT100-MCP. Resultado: incidente 2026-06-17 — o container
# rodou ~17 dias de código velho (imagem 29/mai, checkout 31/mai) sem ninguém notar,
# porque os DADOS (DB compartilhada) ficam frescos e mascaram o drift do CÓDIGO.
#
# COMO: o host CLONA o repo por HTTPS (origin já configurado), então o caminho mais
# simples e SEM secret novo é o host se auto-atualizar (GitOps pull) por cron. Pareado
# com a sentinela EXTERNA mcp-drift-sentinel.yml (roda no GitHub, fora do tailnet) que
# grita se este script parar de funcionar — pro drift nunca mais ser silencioso.
#
# 2 pegadinhas que o README antigo não cobria (descobertas no incidente):
#   1. main teve história reescrita → `git pull` (merge) quebra com "no common
#      ancestor". Use `fetch + reset --hard origin/main` (igual deploy.yml faz).
#   2. opcache.validate_timestamps=Off no container → código novo no bind-mount NÃO
#      sobe sem `up -d --force-recreate`. Um `git pull` sem recreate é no-op silencioso.
#
# Instalação (uma vez, no host CT 100 — única config de host permitida):
#   */15 * * * * flock -n /tmp/mcp-self-update.lock /opt/oimpresso-mcp/code/docker/oimpresso-mcp/scripts/self-update.sh >> /opt/oimpresso-mcp/logs/self-update.log 2>&1
#
# Uso manual:  bash docker/oimpresso-mcp/scripts/self-update.sh
set -uo pipefail

REPO_DIR="${MCP_CODE_DIR:-/opt/oimpresso-mcp/code}"
COMPOSE_FILE="docker/oimpresso-mcp/docker-compose.yml"
HEALTH_URL="${MCP_HEALTH_URL:-https://mcp.oimpresso.com/api/mcp/health}"
BK="${MCP_BACKUP_DIR:-/opt/oimpresso-mcp/backups}"
LOCK="${MCP_LOCK:-/tmp/mcp-self-update.lock}"

log() { echo "[$(date -Is)] [self-update] $*"; }

# Single-instance: evita a corrida de deploys concorrentes (dois recreates do mesmo
# container ~ao mesmo tempo geraram um core dump no incidente 2026-06-17).
exec 9>"$LOCK" || { log "não consegui abrir lock $LOCK"; exit 1; }
flock -n 9 || { log "outra execução em andamento — saindo"; exit 0; }

cd "$REPO_DIR" || { log "FATAL: $REPO_DIR não existe"; exit 1; }
mkdir -p "$BK"

# Retenção dos backups (roda a cada execução, ANTES de gravar qualquer coisa nova pra
# self-curar disco cheio). O deploy grava rollback-*.txt (toda tentativa de deploy) +
# dirty-*.{list,tar.gz} (quando o checkout está atrás e sujo) sem teto. Sem poda isso
# cresce sem limite — incidente 2026-07-02: 841 arquivos = 34G encheram o root do CT 100
# a 100% (0 bytes livres), ameaçando MCP server + nightlies fullsuite + langfuse + staging
# (mesmo FS). Mantém só as últimas N=$MCP_BACKUP_KEEP de cada família, poda o resto por mtime
# (mais antigos primeiro). find -printf %T@ evita parsear `ls`; rm não consome disco.
prune_backups() {
  local pattern="$1" keep="$2"
  find "$BK" -maxdepth 1 -type f -name "$pattern" -printf '%T@ %p\n' 2>/dev/null \
    | sort -rn | tail -n +"$((keep + 1))" | cut -d' ' -f2- | while IFS= read -r f; do
      rm -f -- "$f"
    done
}
MCP_BACKUP_KEEP="${MCP_BACKUP_KEEP:-48}"   # 48 ≈ 12h de histórico a */15min — suficiente pra rollback
# Os tar.gz têm teto próprio, menor: incidente 2026-12-18, 48 tarballs de ~600 MB cada (core dumps
# dentro) = 28 GB. Os .list (bytes) seguem com 48 — o histórico do que estava sujo continua.
MCP_DIRTY_TAR_KEEP="${MCP_DIRTY_TAR_KEEP:-8}"
prune_backups 'dirty-*.tar.gz'  "$MCP_DIRTY_TAR_KEEP"
prune_backups 'dirty-*.list'    "$MCP_BACKUP_KEEP"
prune_backups 'rollback-*.txt'  "$MCP_BACKUP_KEEP"

# Sync da cópia do nightly full-suite (SDD FV-F3/P07): o cron do fullsuite roda
# /opt/oimpresso-fullsuite/ct100-fullsuite.sh, uma CÓPIA do versionado. O passo
# manual "atualizar a cópia após merge" (RUNBOOK-ct100-fullsuite.md) falhou 13 dias
# (18/jun→01/jul): P07 coverage nunca chegou no cron — 0 clover.xml em 4 nightlies
# com pcov JÁ na imagem. Sync mecânico aqui (roda a cada 15min): cmp evita touch
# sem mudança; mv atômico troca o inode — run em andamento segue lendo o fd antigo,
# nunca corrompe. Roda ANTES do early-exit de heartbeat de propósito: cópia driftada
# com checkout já em dia (o caso de hoje) também se cura.
FULLSUITE_SRC="$REPO_DIR/scripts/tests/ct100-fullsuite.sh"
FULLSUITE_DST="${FULLSUITE_SCRIPT:-/opt/oimpresso-fullsuite/ct100-fullsuite.sh}"
if [ -f "$FULLSUITE_SRC" ] && [ -d "$(dirname "$FULLSUITE_DST")" ]; then
  if ! cmp -s "$FULLSUITE_SRC" "$FULLSUITE_DST"; then
    install -m 0755 "$FULLSUITE_SRC" "$FULLSUITE_DST.tmp" && mv -f "$FULLSUITE_DST.tmp" "$FULLSUITE_DST" \
      && log "fullsuite: cópia do nightly sincronizada com o canônico" \
      || log "WARN: sync da cópia do fullsuite falhou (não-fatal)"
  fi
fi

# Mesmo sync anti-drift pra cópia do publish semanal do trend RAGAS real (ADR 0318 ·
# transporte pattern nightly-floor ADR 0279): o cron dom 08:30 BRT roda
# /opt/oimpresso-ragas/ct100-ragas-publish.sh. mkdir -p deliberado (dir novo — a cópia
# nasce no 1º sync sem passo manual; só a linha de crontab é manual 1×, ver header do .sh).
RAGASPUB_SRC="$REPO_DIR/scripts/tests/ct100-ragas-publish.sh"
RAGASPUB_DST="${RAGASPUB_SCRIPT:-/opt/oimpresso-ragas/ct100-ragas-publish.sh}"
if [ -f "$RAGASPUB_SRC" ]; then
  mkdir -p "$(dirname "$RAGASPUB_DST")"
  if ! cmp -s "$RAGASPUB_SRC" "$RAGASPUB_DST"; then
    install -m 0755 "$RAGASPUB_SRC" "$RAGASPUB_DST.tmp" && mv -f "$RAGASPUB_DST.tmp" "$RAGASPUB_DST" \
      && log "ragas-publish: cópia do semanal sincronizada com o canônico" \
      || log "WARN: sync da cópia do ragas-publish falhou (não-fatal)"
  fi
fi

# Mesmo sync anti-drift pra cópia do INVOCADOR dos 2 evals de staging da Jana
# (US-COPI-140): o cron dom 06:00 BRT roda /opt/oimpresso-ragas/ct100-jana-evals.sh.
# Existe porque os 2 evals declarados no Kernel com ->environments(['staging']) NUNCA
# dispararam — `schedule:run` = 0 em todo cron do CT 100 (medido 2026-07-17); o host
# invoca scripts direto, nunca o scheduler. mkdir -p deliberado (mesma home do
# ragas-publish; só a linha de crontab é manual 1×, ver header do .sh).
JANAEVAL_SRC="$REPO_DIR/scripts/tests/ct100-jana-evals.sh"
JANAEVAL_DST="${JANA_EVALS_SCRIPT:-/opt/oimpresso-ragas/ct100-jana-evals.sh}"
if [ -f "$JANAEVAL_SRC" ]; then
  mkdir -p "$(dirname "$JANAEVAL_DST")"
  if ! cmp -s "$JANAEVAL_SRC" "$JANAEVAL_DST"; then
    install -m 0755 "$JANAEVAL_SRC" "$JANAEVAL_DST.tmp" && mv -f "$JANAEVAL_DST.tmp" "$JANAEVAL_DST" \
      && log "jana-evals: cópia do invocador semanal sincronizada com o canônico" \
      || log "WARN: sync da cópia do jana-evals falhou (não-fatal)"
  fi
fi

# Mesmo sync anti-drift pra cópia do snapshot DIÁRIO do scorecard SDD (SDD P06 / GT-G7,
# ADR 0275 §1 — decisão Wagner 2026-07-01: agendar no CT 100, não Hostinger, ADR 0062).
# O cron 07:10 BRT roda /opt/oimpresso-governance/ct100-sdd-scorecard-snapshot.sh. mkdir -p
# deliberado (dir novo — a cópia nasce no 1º sync sem passo manual; só a linha de crontab
# é manual 1×, ver header do .sh + RUNBOOK-ct100-sdd-scorecard-snapshot.md).
SDDSNAP_SRC="$REPO_DIR/scripts/tests/ct100-sdd-scorecard-snapshot.sh"
SDDSNAP_DST="${SDDSNAP_SCRIPT:-/opt/oimpresso-governance/ct100-sdd-scorecard-snapshot.sh}"
if [ -f "$SDDSNAP_SRC" ]; then
  mkdir -p "$(dirname "$SDDSNAP_DST")"
  if ! cmp -s "$SDDSNAP_SRC" "$SDDSNAP_DST"; then
    install -m 0755 "$SDDSNAP_SRC" "$SDDSNAP_DST.tmp" && mv -f "$SDDSNAP_DST.tmp" "$SDDSNAP_DST" \
      && log "sdd-snapshot: cópia do diário sincronizada com o canônico" \
      || log "WARN: sync da cópia do sdd-snapshot falhou (não-fatal)"
  fi
fi

# Mesmo sync anti-drift pra cópia da guarda de disco (incidente 2026-12-18: / a 100%, CI e
# staging fora). O cron de hora em hora roda /opt/oimpresso-infra/ct100-disk-guard.sh.
DISKGUARD_SRC="$REPO_DIR/scripts/infra/ct100-disk-guard.sh"
DISKGUARD_DST="${DISKGUARD_SCRIPT:-/opt/oimpresso-infra/ct100-disk-guard.sh}"
if [ -f "$DISKGUARD_SRC" ]; then
  mkdir -p "$(dirname "$DISKGUARD_DST")"
  if ! cmp -s "$DISKGUARD_SRC" "$DISKGUARD_DST"; then
    install -m 0755 "$DISKGUARD_SRC" "$DISKGUARD_DST.tmp" && mv -f "$DISKGUARD_DST.tmp" "$DISKGUARD_DST" \
      && log "disk-guard: cópia da guarda de disco sincronizada com o canônico" \
      || log "WARN: sync da cópia do disk-guard falhou (não-fatal)"
  fi
fi
# A entrada de cron da guarda também vem do git (infra/cron/disk-guard → /etc/cron.d, 644).
# O cron relê /etc/cron.d sozinho quando o arquivo muda; não precisa reload.
DISKGUARD_CRON_SRC="$REPO_DIR/infra/cron/disk-guard"
DISKGUARD_CRON_DST="${DISKGUARD_CRON:-/etc/cron.d/disk-guard}"
if [ -f "$DISKGUARD_CRON_SRC" ] && [ -f "$DISKGUARD_DST" ] && [ -d "$(dirname "$DISKGUARD_CRON_DST")" ]; then
  if ! cmp -s "$DISKGUARD_CRON_SRC" "$DISKGUARD_CRON_DST"; then
    install -m 0644 "$DISKGUARD_CRON_SRC" "$DISKGUARD_CRON_DST.tmp" && mv -f "$DISKGUARD_CRON_DST.tmp" "$DISKGUARD_CRON_DST" \
      && log "disk-guard: entrada de cron sincronizada em $DISKGUARD_CRON_DST" \
      || log "WARN: sync do cron do disk-guard falhou (não-fatal)"
  fi
fi

git fetch --quiet origin main || { log "FATAL: git fetch falhou"; exit 1; }
LOCAL="$(git rev-parse HEAD)"
REMOTE="$(git rev-parse origin/main)"

# SHA que o CONTAINER está rodando (gravado após cada recreate OK). O trigger do recreate é
# "container != origin/main", NÃO "checkout atrás de origin" — porque o systemd
# oimpresso-git-sync já dá `git pull` e adianta o HEAD, então comparar checkout vs origin fazia
# o force-recreate NUNCA disparar (container servia código velho · incidentes 2026-06-17 e -19).
STATE="${MCP_DEPLOYED_SHA:-$BK/deployed-sha.txt}"
DEPLOYED="$(cat "$STATE" 2>/dev/null || echo none)"

if [ "$LOCAL" = "$REMOTE" ] && [ "$REMOTE" = "$DEPLOYED" ]; then
  log "já em origin/main (${REMOTE:0:9}) e container em dia — heartbeat ok"
  exit 0
fi

log "deploy: checkout ${LOCAL:0:9} · container ${DEPLOYED:0:9} -> origin/main ${REMOTE:0:9}"
TS="$(date +%Y%m%d-%H%M%S)"
printf 'OLD_HEAD=%s\nNEW_HEAD=%s\nDEPLOYED=%s\nWHEN=%s\n' "$LOCAL" "$REMOTE" "$DEPLOYED" "$TS" > "$BK/rollback-$TS.txt"

# Sincroniza o checkout só se atrás (o git-sync pode já ter puxado). Backup dos dirty antes do reset.
if [ "$LOCAL" != "$REMOTE" ]; then
  git status --porcelain | sed 's/^...//' > "$BK/dirty-$TS.list"
  # O tar leva só arquivo de código: fica de fora core dump e qualquer arquivo > 50 MB (o .list
  # registra todos). Um core de 1,5 GB levava 4 min de gzip e 600 MB por deploy (2026-12-18).
  TARLIST="$(mktemp)"
  while IFS= read -r f; do
    case "$f" in core|core.[0-9]*|*/core.[0-9]*) continue ;; esac
    if [ -f "$f" ] && [ -n "$(find "$f" -maxdepth 0 -size +50M 2>/dev/null)" ]; then
      log "backup: $f > 50 MB — fora do tar (fica só no .list)"; continue
    fi
    printf '%s\n' "$f" >> "$TARLIST"
  done < "$BK/dirty-$TS.list"
  if [ -s "$TARLIST" ]; then
    tar czf "$BK/dirty-$TS.tar.gz" -T "$TARLIST" 2>/dev/null \
      && log "backup dos dirty files em $BK/dirty-$TS.tar.gz" \
      || log "WARN: backup parcial dos dirty files (não-fatal)"
  fi
  unlink "$TARLIST" 2>/dev/null
  git reset --hard origin/main || { log "FATAL: reset --hard falhou"; exit 1; }
fi

# Diff base = o SHA que o container roda (DEPLOYED), não o HEAD local. Fallback p/ LOCAL se sem estado.
DIFFBASE="$DEPLOYED"; [ "$DIFFBASE" = "none" ] && DIFFBASE="$LOCAL"

# composer install só se composer.lock/json mudou (host não tem composer → via container).
if ! git diff --quiet "$DIFFBASE" "$REMOTE" -- composer.lock composer.json; then
  log "composer.lock/json mudou — composer install via container composer:2"
  docker run --rm -v "$REPO_DIR":/var/www/html -w /var/www/html composer:2 \
    install --no-interaction --optimize-autoloader --ignore-platform-reqs 2>&1 | tail -5 \
    || log "WARN: composer install falhou (segue — recreate ainda aplica código)"
fi

# rebuild da imagem só se docker/oimpresso-mcp mudou (Dockerfile/compose/entrypoint).
if ! git diff --quiet "$DIFFBASE" "$REMOTE" -- docker/oimpresso-mcp/; then
  log "docker/oimpresso-mcp mudou — rebuild da imagem"
  docker compose -f "$COMPOSE_FILE" build 2>&1 | tail -5 \
    || log "WARN: build falhou (segue com imagem atual; recreate aplica código novo)"
fi

# SEMPRE force-recreate: opcache.validate_timestamps=Off → sem recreate o código não sobe.
log "recreate (busta opcache frozen)"
docker compose -f "$COMPOSE_FILE" up -d --force-recreate 2>&1 | tail -5

# Smoke: caminho completo Traefik→container, espera o JSON status:ok.
ok=""
for i in $(seq 1 15); do
  sleep 4
  if curl -fsS --max-time 6 "$HEALTH_URL" 2>/dev/null | grep -q '"status":"ok"'; then ok=1; break; fi
done
if [ -n "$ok" ]; then
  echo "$REMOTE" > "$STATE"
  log "OK: deploy ${REMOTE:0:9} saudável ($HEALTH_URL) — SHA gravado em $STATE"
  exit 0
fi
log "ALARME: smoke falhou após deploy ${REMOTE:0:9} — ver 'docker logs oimpresso-mcp'."
log "        rollback: cd $REPO_DIR && git reset --hard $LOCAL && docker compose -f $COMPOSE_FILE up -d --force-recreate"
exit 1
