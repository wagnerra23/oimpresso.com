#!/usr/bin/env bash
# backup-externo-ct100.sh — traz o backup de produção da Hostinger para o CT 100 (DR-01).
#
# POR QUE EXISTE: o backup diário mora no mesmo disco da produção. Se a conta da Hostinger
# cair, ele cai junto (memory/requisitos/Infra/AUDITORIA-OPS-DR-2026-07.md §3.1).
#
# O CT 100 PUXA (a Hostinger não ganha acesso a ele). A chave só consegue rodar o
# backup-externo-servir.sh, que só lê. Um zip só vira cópia depois de três provas:
# mesmo sha256 da origem · todos os arquivos do zip abrem (CRC) · o dump do banco chega
# ao fim. Cópia antiga só é apagada DEPOIS de uma cópia nova aprovada.
#
# Saídas: 0 = cópia em dia · 2 = a ORIGEM está velha (o backup de produção não rodou) ·
#         3 = a cópia falhou. Em 2 e 3 grava alerta em mcp_alertas_eventos.
# Cron e instalação: memory/requisitos/Infra/RUNBOOK-backup-restauracao.md §5
set -uo pipefail
umask 077   # o zip tem dado de cliente: só root lê

DESTINO="${BKP_DESTINO:-/srv/backup/hostinger}"
SSH_ALVO="${BKP_SSH_ALVO:-u906587222@148.135.133.115}"
SSH_PORTA="${BKP_SSH_PORTA:-65002}"
SSH_CHAVE="${BKP_SSH_CHAVE:-/root/.ssh/backup_externo}"
MANTER="${BKP_MANTER:-7}"
# O backup roda 01:30 e este script 04:15: em dia, a origem tem ~3h. Acima de 26h, uma noite falhou.
IDADE_MAX_H="${BKP_IDADE_MAX_H:-26}"
FOLGA_MB="${BKP_FOLGA_MB:-5120}"          # espaço que precisa SOBRAR no CT 100 depois da cópia
MCP_CONTAINER="${MCP_CONTAINER:-oimpresso-mcp}"
NOME_OK='^[0-9]{4}(-[0-9]{2}){5}\.zip$'

log() { echo "[$(date -Is)] [backup-externo] $*"; }

remoto() {
  ssh -4 -i "$SSH_CHAVE" -p "$SSH_PORTA" -o BatchMode=yes -o IdentitiesOnly=yes \
    -o ConnectTimeout=60 -o ServerAliveInterval=15 -o ServerAliveCountMax=8 "$SSH_ALVO" "$@"
}

# Tenta 3x: a Hostinger recusa a primeira conexão de vez em quando.
remoto_curto() {
  local saida
  for _ in 1 2 3; do
    if saida="$(remoto "$@")"; then printf '%s\n' "$saida"; return 0; fi
    sleep "${BKP_ESPERA:-20}"
  done
  return 1
}

encerrar() { # codigo veredito motivo [arquivo]
  log "$2: $3 ${4:-}"
  printf '{"em":"%s","veredito":"%s","motivo":"%s","arquivo":"%s"}\n' \
    "$(date -Is)" "$2" "$3" "${4:-}" > "$DESTINO/.status.json"
  if [ "$1" -ne 0 ]; then
    if docker exec "$MCP_CONTAINER" php artisan governance:backup-externo-alert \
      --veredito="$2" --motivo="$3" --arquivo="${4:-}" >/dev/null 2>&1; then
      log "alerta gravado em mcp_alertas_eventos"
    else
      log "AVISO: alerta NAO gravado; este log e a saida $1 sao o sinal"
    fi
  fi
  exit "$1"
}

# Lê o zip inteiro (o CRC de cada arquivo é conferido) e exige o dump completo até o fim.
conferir_zip() {
  python3 -I - "$1" <<'PY'
import sys, zipfile
try:
    z = zipfile.ZipFile(sys.argv[1])
    dump_ok = False
    for info in z.infolist():
        fim = b''
        with z.open(info) as f:
            while True:
                bloco = f.read(1 << 20)
                if not bloco:
                    break
                fim = (fim + bloco)[-4096:]
        if info.filename.startswith('db-dumps/') and info.filename.endswith('.sql'):
            # ultimo bloco que o mysqldump/mariadb-dump escreve; dump cortado nao tem
            dump_ok = dump_ok or b'SQL_MODE=@OLD_SQL_MODE' in fim
except Exception as e:
    print(f'zip nao abre inteiro: {type(e).__name__}')
    sys.exit(1)
if not dump_ok:
    print('dump do banco ausente ou cortado')
    sys.exit(1)
PY
}

mkdir -p "$DESTINO" || { log "nao criei $DESTINO"; exit 3; }

lista="$(remoto_curto listar)" || encerrar 3 falhou "sem conexao com a Hostinger"
ultimo="$(printf '%s\n' "$lista" | sort -n | tail -1)"
read -r quando tamanho nome <<< "$ultimo"
[[ "${nome:-}" =~ $NOME_OK && "${quando:-}" =~ ^[0-9]+$ && "${tamanho:-}" =~ ^[0-9]+$ ]] \
  || encerrar 3 falhou "a Hostinger nao listou nenhum backup"

alvo="$DESTINO/$nome"
parcial="$DESTINO/.baixando"   # nome fixo: um download interrompido é sobrescrito no seguinte
if [ ! -f "$alvo" ]; then
  livre_mb="$(( $(df -Pk "$DESTINO" | awk 'NR==2{print $4}') / 1024 ))"
  [ "$livre_mb" -ge "$(( tamanho / 1048576 + FOLGA_MB ))" ] \
    || encerrar 3 falhou "pouco espaco no CT 100 (${livre_mb} MB livres)" "$nome"

  hash_origem="$(remoto_curto hash "$nome")" || encerrar 3 falhou "nao li o hash da origem" "$nome"
  remoto baixar "$nome" > "$parcial" || encerrar 3 falhou "download interrompido" "$nome"
  hash_copia="$(sha256sum "$parcial" | cut -d' ' -f1)"
  [ -n "$hash_origem" ] && [ "$hash_origem" = "$hash_copia" ] \
    || encerrar 3 falhou "a copia ficou diferente da origem" "$nome"
  defeito="$(conferir_zip "$parcial")" || encerrar 3 falhou "${defeito:-zip invalido}" "$nome"
  mv "$parcial" "$alvo" || encerrar 3 falhou "nao gravei a copia" "$nome"
  touch -d "@$quando" "$alvo"
  log "copiado e conferido: $nome ($tamanho bytes)"

  # Só nomes no formato do backup, dentro da pasta. Começam pela data: ordem alfabética = do tempo.
  find "$DESTINO" -maxdepth 1 -type f -name '*.zip' -printf '%f\n' | grep -E "$NOME_OK" | sort -r \
    | tail -n "+$((MANTER + 1))" \
    | while read -r velho; do rm -f -- "${DESTINO:?}/${velho:?}" && log "removida copia antiga: $velho"; done
fi

idade_h="$(( ($(date +%s) - quando) / 3600 ))"
[ "$idade_h" -le "$IDADE_MAX_H" ] || encerrar 2 origem-velha "o ultimo backup de producao tem ${idade_h}h" "$nome"
encerrar 0 em-dia "copia conferida, origem com ${idade_h}h" "$nome"
