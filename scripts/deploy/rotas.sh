#!/usr/bin/env bash
# Rotas do site antes e depois do deploy. O /login sozinho não vê uma rota pública ou a API
# que passou a dar 500. Sem login: 302 e 401 são respostas certas; o que reprova é 5xx ou
# nenhuma resposta numa rota que ANTES respondia.
#   rotas.sh mede <site>              imprime "<código> <rota>" por linha
#   rotas.sh compara <site> <antes>   sai 1 se alguma rota que respondia agora dá 5xx ou nada
set -uo pipefail
ROTAS=(/login / /home /catalogue/1/1 /api/app/inicio /nfe-brasil/tributacao)
SITE="${2:?site obrigatório}"
codigo() { curl -s -o /dev/null -w '%{http_code}' --max-time 30 -H 'Accept: text/html,application/json' "$SITE$1" || true; }
responde() { [[ "$1" =~ ^[1-4][0-9][0-9]$ ]]; }

case "${1:-}" in
  mede) for r in "${ROTAS[@]}"; do echo "$(codigo "$r") $r"; done ;;
  compara)
    ruim=0; lidas=0
    while read -r antes r; do
      [ -n "${r:-}" ] || continue
      lidas=$((lidas + 1))
      depois=$(codigo "$r")
      # Uma segunda pergunta antes de acusar: resposta perdida na rede não é rota quebrada.
      if responde "$antes" && ! responde "$depois"; then sleep "${ESPERA_ROTA:-5}"; depois=$(codigo "$r"); fi
      echo "$r: antes $antes, depois $depois"
      if responde "$antes" && ! responde "$depois"; then ruim=1; fi
    done < "${3:?arquivo com a medida de antes}"
    [ "$lidas" -gt 0 ] || echo "sem medida de antes: nada a comparar"
    exit "$ruim" ;;
  *) echo "uso: rotas.sh mede|compara <site> [antes]" >&2; exit 2 ;;
esac
