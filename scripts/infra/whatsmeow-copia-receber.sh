#!/usr/bin/env bash
# whatsmeow-copia-receber.sh — lado HOSTINGER da cópia das sessões do WhatsApp (US-WA-338).
#
# Único comando que a chave do CT 100 roda aqui (`restrict,command="..."` no authorized_keys). Guarda arquivos
# já cifrados numa pasta fora do site; a chave que os abre não existe nem aqui nem no CT 100. Não devolve
# conteúdo, não sobrescreve e só apaga cópia antiga depois de aceitar uma nova.
# Pedidos (SSH_ORIGINAL_COMMAND): listar · guardar <nome> <sha256>   (o arquivo vem pela entrada)
# Instalação: memory/requisitos/Whatsapp/runbooks/restore-auth-state.md §Cópia fora do CT 100
set -uo pipefail
umask 077

DIR="${WM_RECEBER_DIR:-$HOME/copias-whatsmeow}"
ANOTACAO="${WM_RECEBER_ANOTACAO:-$HOME/domains/oimpresso.com/public_html/storage/app/whatsmeow-copia.txt}"
MANTER="${WM_RECEBER_MANTER:-14}"
MAXIMO="${WM_RECEBER_MAXIMO:-524288000}"   # 500 MB; em 2026-12-31 a cópia tinha 39 MB
NOME_OK='^whatsmeow-auth-[0-9]{8}-[0-9]{4}\.tar\.gz\.cms$'

negar() { echo "negado: $1" >&2; exit 126; }

mkdir -p "$DIR" && cd "$DIR" || { echo "pasta inacessivel" >&2; exit 3; }
nomes() { find . -maxdepth 1 -type f -printf '%f\n' | grep -E "$NOME_OK" | sort; }

read -r acao nome hash sobra <<< "${SSH_ORIGINAL_COMMAND:-}"
[ -z "${sobra:-}" ] || negar "argumento a mais"

case "${acao:-}" in
  listar)
    [ -z "${nome:-}" ] || negar "listar nao recebe argumento"
    nomes; exit 0
    ;;
  guardar)
    [[ "${nome:-}" =~ $NOME_OK ]] || negar "nome invalido"
    [[ "${hash:-}" =~ ^[0-9a-f]{64}$ ]] || negar "hash invalido"
    [ ! -e "$nome" ] || negar "ja existe"
    parcial=".recebendo"
    head -c "$((MAXIMO + 1))" > "$parcial" || { echo "nao gravei" >&2; exit 3; }
    [ "$(stat -c %s "$parcial")" -le "$MAXIMO" ] || { rm -f "$parcial"; negar "arquivo grande demais"; }
    [ "$(sha256sum "$parcial" | cut -d' ' -f1)" = "$hash" ] || { rm -f "$parcial"; echo "chegou diferente" >&2; exit 4; }
    mv -n "$parcial" "$nome" && [ ! -e "$parcial" ] || { echo "nao gravei" >&2; exit 3; }
    { printf '%s\n' "$nome" > "$ANOTACAO"; } 2>/dev/null || true
    # O nome começa pela data: ordem alfabética é a do tempo.
    nomes | head -n "-$MANTER" | while read -r velho; do rm -f -- "./$velho"; done
    echo guardado
    ;;
  *) negar "comando desconhecido" ;;
esac
