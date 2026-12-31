#!/usr/bin/env bash
# whatsmeow-ensaio-restauracao.sh — abre uma cópia das sessões do WhatsApp e prova que ela restaura (US-WA-338).
#
# Uso: whatsmeow-ensaio-restauracao.sh <copia.tar.gz | copia.tar.gz.cms> [--chave privada.pem] [--para pasta-vazia]
#   .cms    cópia cifrada que saiu do CT 100: pede a chave privada, que não mora no CT 100
#   --para  deixa main.db e users.db prontos na pasta (que tem de estar vazia); sem ela, só confere e apaga
#
# Nunca toca o daemon nem a pasta de sessões dele. Só imprime contagens, nunca telefone nem token.
# Saídas: 0 = restaura · 1 = não restaura · 64 = uso errado.
set -uo pipefail
umask 077

sair() { echo "[ensaio] $2" >&2; exit "$1"; }

COPIA="${1:-}"; [ -n "$COPIA" ] && shift
CHAVE=""; PARA=""
while [ "$#" -gt 0 ]; do
  case "$1" in
    --chave) CHAVE="${2:-}"; shift 2 || sair 64 "--chave precisa do arquivo" ;;
    --para)  PARA="${2:-}";  shift 2 || sair 64 "--para precisa da pasta" ;;
    *) sair 64 "opcao desconhecida: $1" ;;
  esac
done
[ -f "$COPIA" ] || sair 64 "copia nao encontrada: ${COPIA:-(vazio)}"
if [ -n "$PARA" ]; then
  [ -d "$PARA" ] && [ -z "$(ls -A "$PARA")" ] || sair 64 "a pasta de --para tem de existir e estar vazia"
fi

T="$(mktemp -d "${ENSAIO_TMP:-${TMPDIR:-/tmp}}/whatsmeow-ensaio.XXXXXX")" || sair 1 "sem pasta temporaria"
trap 'rm -rf "${T:?}"' EXIT

PACOTE="$COPIA"
if [[ "$COPIA" == *.cms ]]; then
  [ -f "$CHAVE" ] || sair 64 "copia cifrada: informe --chave"
  PACOTE="$T/pacote.tar.gz"
  openssl cms -decrypt -binary -inform DER -in "$COPIA" -inkey "$CHAVE" -out "$PACOTE" 2>/dev/null \
    || sair 1 "a chave nao abre esta copia"
fi

python3 -I - "$PACOTE" "$T" <<'PY' || exit 1
import os, sqlite3, sys, tarfile
pacote, pasta = sys.argv[1], sys.argv[2]
# Banco -> tabela que precisa ter linha: sem aparelho pareado, ou sem canal, a cópia não serve.
BANCOS = {'main.db': 'whatsmeow_device', 'users.db': 'users'}
try:
    with tarfile.open(pacote, 'r:gz') as t:
        for nome in BANCOS:   # só estes dois nomes saem do pacote
            origem = t.extractfile(nome)
            with open(os.path.join(pasta, nome), 'wb') as destino:
                while bloco := origem.read(1 << 20):
                    destino.write(bloco)
        while t.next():       # lê até o fim: pacote cortado falha aqui
            pass
    for nome, tabela in BANCOS.items():
        c = sqlite3.connect(os.path.join(pasta, nome))
        try:
            integro = c.execute('PRAGMA integrity_check').fetchone()[0]
            linhas = c.execute(f'SELECT count(*) FROM {tabela}').fetchone()[0]
        finally:
            c.close()
        if integro != 'ok':
            sys.exit(f'[ensaio] {nome}: banco corrompido')
        if linhas < 1:
            sys.exit(f'[ensaio] {nome}: {tabela} vazia')
        print(f'[ensaio] {nome}: integro, {tabela}={linhas}')
except (tarfile.TarError, sqlite3.Error, KeyError, OSError, EOFError) as e:
    sys.exit(f'[ensaio] copia nao abre: {type(e).__name__}')
PY

if [ -n "$PARA" ]; then
  mv "$T/main.db" "$T/users.db" "$PARA/" || sair 1 "nao gravei em $PARA"
  echo "[ensaio] bancos prontos em $PARA"
fi
echo "[ensaio] restaura"
