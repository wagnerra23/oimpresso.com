#!/usr/bin/env bash
# sonda-rota.sh: esta máquina alcança a Hostinger? Primeiro passo de rede do deploy, ANTES do maintenance.
#
# POR QUE EXISTE (medido em 2026-12-22, deploys de 2026-12-15 a 22):
#   • 24 dos 26 deploys que falharam morreram no mesmo ponto, sem tocar o site. Nos 24, os 5 GETs
#     em https://oimpresso.com/login deram 000 E o SSH deu "Connection timed out".
#   • Nos 45 deploys que passaram e tiveram o log lido, os 5 GETs deram 200.
#   • Logo não é o handshake lento do SSH: é a máquina do runner que não chega ao servidor por
#     porta nenhuma. Insistir nela queimava 17 min e o código ficava fora do ar até o próximo push.
#
# PREDICADO (os dois lados juntos, para não repetir o erro de 2026-06-11, quando uma sonda TCP
# curta sozinha reprovava rota boa): BLOQUEADA só quando TODO GET volta 000 e a porta do SSH não
# abre. Qualquer resposta HTTP (200, 403, 500, 503) é rota viva e o deploy segue como sempre.
#
# Env: SSH_HOST, SSH_PORT (obrigatórias) · SONDA_URL · SONDA_TENTATIVAS · SONDA_TIMEOUT
# Saída: 0 = rota viva · 1 = bloqueada (o deploy-reprise.yml refaz em outra máquina) · 2 = uso.
set -uo pipefail

: "${SSH_HOST:?sonda-rota: SSH_HOST ausente}" "${SSH_PORT:?sonda-rota: SSH_PORT ausente}"
URL="${SONDA_URL:-https://oimpresso.com/login}"
TENTATIVAS="${SONDA_TENTATIVAS:-4}"
TIMEOUT="${SONDA_TIMEOUT:-15}"

for i in $(seq 1 "$TENTATIVAS"); do
  CODE=$(curl -4 -s -o /dev/null -w '%{http_code}' --max-time "$TIMEOUT" "$URL" || true)
  echo "GET $i/$TENTATIVAS: HTTP ${CODE:-000}"
  if [ -n "$CODE" ] && [ "$CODE" != "000" ]; then
    echo "Rota viva: a máquina alcança o servidor."
    exit 0
  fi
done

if timeout "$((TIMEOUT * 2))" bash -c 'exec 3<>"/dev/tcp/$1/$2"' _ "$SSH_HOST" "$SSH_PORT" 2>/dev/null; then
  echo "::warning::HTTPS sem resposta, mas a porta do SSH abriu. Seguindo com o deploy."
  exit 0
fi

echo "::error::ROTA BLOQUEADA: esta máquina não alcança a Hostinger por HTTPS nem por SSH. O site não foi tocado. O deploy-reprise.yml refaz em outra máquina."
exit 1
