#!/usr/bin/env bash
# backup-externo-servir.sh — lado HOSTINGER da cópia externa do backup (DR-01).
#
# É o ÚNICO comando que a chave do CT 100 consegue rodar aqui: entra como comando forçado
# (`command="..."`, `restrict`) no authorized_keys. Só lê; não apaga, não grava, não abre shell.
# Pedidos aceitos (SSH_ORIGINAL_COMMAND): listar · hash <zip> · baixar <zip>
# Instalação: memory/requisitos/Infra/RUNBOOK-backup-restauracao.md §5
set -uo pipefail

DIR="${BACKUP_SERVIR_DIR:-$HOME/domains/oimpresso.com/public_html/public/uploads/UltimatePOS}"
NOME_OK='^[0-9]{4}(-[0-9]{2}){5}\.zip$'   # nome do spatie: AAAA-MM-DD-HH-MM-SS.zip

negar() { echo "negado: $1" >&2; exit 126; }

cd "$DIR" 2>/dev/null || { echo "pasta de backup inacessivel" >&2; exit 3; }

read -r acao nome sobra <<< "${SSH_ORIGINAL_COMMAND:-}"
[ -z "${sobra:-}" ] || negar "argumento a mais"

case "${acao:-}" in
  listar)
    [ -z "${nome:-}" ] || negar "listar nao recebe argumento"
    for f in *.zip; do
      [[ "$f" =~ $NOME_OK ]] && [ -f "$f" ] && [ ! -L "$f" ] && stat -c '%Y %s %n' -- "$f"
    done
    exit 0
    ;;
  hash|baixar)
    [[ "${nome:-}" =~ $NOME_OK ]] || negar "nome invalido"
    [ -f "$nome" ] && [ ! -L "$nome" ] || negar "arquivo nao existe"
    if [ "$acao" = hash ]; then sha256sum -- "$nome" | cut -d' ' -f1; else cat -- "$nome"; fi
    ;;
  *) negar "comando desconhecido" ;;
esac
