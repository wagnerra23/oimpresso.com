#!/usr/bin/env bash
# Chama o scripts/deploy/janela-remota.sh no servidor e traduz a saída dele para os passos
# seguintes do deploy.yml (volta automática e Failsafe).
#
# Ambiente: SSH_EXEC, RDIR, SITE, SHA, SEGREDO, MIGRA (sim|nao), INSTALA (sim|nao), EXTRA.
# Escreve em GITHUB_OUTPUT:
#   entrou  sim | nao   o site chegou a ser fechado. "nao" = nada foi tocado
#   migrou  sim | nao   o migrate começou. Só diz "nao" quando o servidor afirmou
#   subiu   sim | nao   o `artisan up` passou
#   parou   etapa em que parou, ou vazio
# Sai com o código do servidor.
set -uo pipefail
LOG=$(mktemp)
CMD=$(printf 'cd %q && bash -s -- %q %q %q %q %q %q' "$RDIR" "$SHA" "$SEGREDO" "$MIGRA" "$INSTALA" "$SITE" "${EXTRA:-}")
"$SSH_EXEC" "$CMD" < "$(dirname "$0")/janela-remota.sh" | tee "$LOG"
RC=${PIPESTATUS[0]}

FIM=$(grep -E '^FIM rc=' "$LOG" | tail -1)
ULTIMA=$(awk '/^ETAPA /{e=$2} END{print e}' "$LOG")
FECHOU=$(awk '$1=="ETAPA" && $2=="fecha"{print $3; exit}' "$LOG")
ABRIU=$(awk '$1=="ABERTO"{print $2; exit}' "$LOG")

entrou=nao
if [ -n "$FECHOU" ]; then
  entrou=sim
elif [ "$RC" != 0 ] && [ -z "$FIM" ]; then
  # Conexão que caiu sem dizer nada: pergunta ao site em vez de supor.
  CODE=$(curl -s -o /dev/null -w '%{http_code}' --max-time 30 "$SITE/login") || true
  echo "a conexão caiu antes da primeira etapa; /login responde $CODE"
  if [ "$CODE" = 503 ]; then entrou=sim; fi
fi
migrou=sim
if [[ "$FIM" == *" migrou=nao" ]]; then migrou=nao; fi
subiu=nao
if [ -n "$ABRIU" ]; then subiu=sim; fi
parou=""
if [ "$RC" != 0 ]; then parou="${ULTIMA:-antes-de-fechar}"; fi
{ echo "entrou=$entrou"; echo "migrou=$migrou"; echo "subiu=$subiu"; echo "parou=$parou"; } >> "${GITHUB_OUTPUT:-/dev/null}"

if [ -n "$FECHOU" ] && [ -n "$ABRIU" ]; then
  echo "site fechado por $((ABRIU - FECHOU)) s"
  awk '$1=="ETAPA"||$1=="ABERTO"{t=($1=="ABERTO")?$2:$3; if (n) printf "  %-9s %3d s\n", n, t-a; n=($1=="ABERTO")?"":$2; a=t}' "$LOG"
  echo "Site fechado por $((ABRIU - FECHOU)) s neste deploy." >> "${GITHUB_STEP_SUMMARY:-/dev/null}"
fi
if [ "$RC" != 0 ]; then echo "::error::a troca parou na etapa '$parou' (código $RC; site fechado: $entrou)"; fi
rm -f "$LOG"
exit "$RC"
