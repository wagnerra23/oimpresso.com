#!/usr/bin/env bash
# sonda-producao.sh: produção responde ao smoke pós-deploy? Se não, de quem é a falta de resposta?
#
# POR QUE EXISTE (medido em 26 a 30/12/2026, 20 falhas do passo "Health gate"):
#   • 503 (7): as 7 caíram dentro do `artisan down` de OUTRO deploy. O passo desistia em 1 min, e a
#     manutenção dura 2 min (149 janelas: mediana 125 s, p90 153 s, máximo 213 s). Aqui o 503 espera.
#   • 000 (12): a máquina do runner não teve resposta; 11 das 12 eram da AWS. Não prova produção fora
#     do ar, é NÃO MEDIDO. Mesma família do scripts/deploy/sonda-rota.sh.
#   • 403 (1): alguém respondeu e recusou. Quem recusou não foi medido: por isso os cabeçalhos no log.
#
# Env: SONDA_URL · SONDA_TENTATIVAS · SONDA_PAUSA · SONDA_TIMEOUT · SONDA_ESPERA_503 (segundos)
#      SONDA_ALERTA (prefixo da anotação quando produção respondeu errado)
# Saída: 0 = responde 200/302 · 1 = respondeu, mas não 200/302 · 2 = NÃO MEDIDO (sem resposta HTTP).
set -uo pipefail

URL="${SONDA_URL:-https://oimpresso.com/login}"
TENTATIVAS="${SONDA_TENTATIVAS:-6}"
PAUSA="${SONDA_PAUSA:-10}"
TIMEOUT="${SONDA_TIMEOUT:-20}"
ESPERA_503="${SONDA_ESPERA_503:-300}"
ALERTA="${SONDA_ALERTA:-}"

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

n=0; vistos=""; ultimo=""; inicio_503=""
while [ "$n" -lt "$TENTATIVAS" ]; do
  : > "$TMP/cab"
  # Sem `|| echo 000`: o curl já imprime 000 ao falhar, e o log saía "000000".
  MEDIDA="$(curl -4 -sSL -o /dev/null -D "$TMP/cab" --max-time "$TIMEOUT" \
    -w '%{http_code} ip=%{remote_ip} conexao=%{time_connect}s tls=%{time_appconnect}s total=%{time_total}s' \
    "$URL" 2>"$TMP/erro" || true)"
  CODE="${MEDIDA%% *}"; CODE="${CODE:-000}"
  echo "HTTP $MEDIDA $(tr '\n' ' ' < "$TMP/erro")"
  case "$CODE" in
    200|302) echo "→ prod alcançável. (curl NÃO é smoke: o render real vem a seguir.)"; exit 0 ;;
    503)
      # Manutenção de um deploy: não gasta tentativa, gasta o prazo próprio.
      inicio_503="${inicio_503:-$SECONDS}"
      if [ $((SECONDS - inicio_503)) -ge "$ESPERA_503" ]; then
        echo "::error title=503 persistente::${ALERTA}/login respondeu 503 por mais de ${ESPERA_503}s. A maior manutenção medida durou 213s: confira se um deploy deixou o site em manutenção."
        exit 1
      fi ;;
    *)
      n=$((n + 1)); inicio_503=""; ultimo="$CODE"; vistos="$vistos $CODE"
      # Só estes cabeçalhos: o resto traz cookie de sessão.
      grep -iE '^(HTTP/|server:|platform:|x-hcdn-|retry-after:)' "$TMP/cab" | tr -d '\r' | sed 's/^/    /' ;;
  esac
  [ "$n" -lt "$TENTATIVAS" ] && sleep "$PAUSA"
done

if [ -z "$(printf '%s' "$vistos" | tr -d ' 0')" ]; then
  echo "::error title=NÃO MEDIDO::esta máquina não teve resposta HTTP de /login em $TENTATIVAS tentativas (erro do curl no log). Isto não prova produção fora do ar: o caso mais medido é a máquina do runner sem rota até a Hostinger. Refaça os jobs que falharam, para cair em outra máquina."
  exit 2
fi
echo "::error title=HTTP $ultimo::${ALERTA}/login não respondeu 200/302 (respostas:$vistos). Antes de concluir que produção caiu, confira se outra máquina recebe 200."
exit 1
