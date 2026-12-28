#!/usr/bin/env bash
# Volta automática do deploy: roda na máquina do deploy quando a conferência depois da
# publicação falhou. Decide se deve voltar, manda o servidor voltar (volta-remota.sh), abre o
# site e confere por HTTP. O deploy continua VERMELHO: a volta devolve o site, não o commit.
#
# Ambiente (tudo vem do deploy.yml):
#   SSH_EXEC   comando que roda no servidor (/tmp/ssh_exec.sh)
#   RDIR       checkout de produção         SITE   https://oimpresso.com
#   ANTERIOR   commit que estava no ar      NOVO   commit deste deploy
#   SADIO_ANTES  sim se /login respondia antes do deploy
#   MIGROU     sim | nao                    SUBIU  sim se o passo "Maintenance mode OFF" passou
#   MANIFEST_NOVO  manifest do build deste deploy      ROTAS_ANTES  saída do rotas.sh mede
#   LIGADA     vazio ou 1 = ligada; "nao" = desligada (variável do repo DEPLOY_VOLTA_AUTOMATICA)
#   ESPERA     segundos entre as reconferências (15)
# Escreve em GITHUB_OUTPUT: volta=feita|desnecessaria|recusada|falhou
set -uo pipefail
AQUI=$(cd "$(dirname "$0")" && pwd)
SITE="${SITE:-https://oimpresso.com}"
ESPERA="${ESPERA:-15}"

fim() { # resultado, mensagem
  echo "volta=$1" >> "${GITHUB_OUTPUT:-/dev/null}"
  { echo "### Volta automática: $1"; echo "$2"; } >> "${GITHUB_STEP_SUMMARY:-/dev/null}"
  case "$1" in feita|desnecessaria) echo "::warning::$2" ;; *) echo "::error::$2" ;; esac
  exit 0 # quem deixa o job vermelho são os passos que já falharam e o passo final
}

login() { curl -sL -o "${1:-/dev/null}" -w '%{http_code}' --max-time 30 "$SITE/login" || true; }

zera_opcache() {
  local token resp
  token=$("$SSH_EXEC" "cat $RDIR/storage/app/opcache_reset_token 2>/dev/null" | tr -d '\r\n') || true
  [ -n "$token" ] || { echo "sem token de OPcache"; return 1; }
  echo "::add-mask::$token"
  resp=$(curl -fsS --max-time 30 "$SITE/_ops_opcache_reset.php?token=$token" 2>&1) || true
  # 501 = extensão ausente nesta SAPI: não há cache para zerar.
  if grep -qE 'OPCACHE_RESET_OK|OPCACHE_UNAVAILABLE|error: 501' <<< "$resp"; then echo "OPcache zerado"; return 0; fi
  echo "OPcache NÃO confirmado"; return 1
}

serve() { node "$AQUI/smoke-bundle.mjs" --manifest "$1" --html "$TMP/login.html"; } # os assets do manifest?
rotas_ok() { [ ! -s "${ROTAS_ANTES:-}" ] || bash "$AQUI/rotas.sh" compara "$SITE" "$ROTAS_ANTES"; }

TMP=$(mktemp -d)

[ "${LIGADA:-1}" != nao ] || fim recusada "Volta automática desligada pela variável DEPLOY_VOLTA_AUTOMATICA."
[[ "${ANTERIOR:-}" =~ ^[0-9a-f]{40}$ ]] || fim recusada "Não sei qual commit estava no ar antes deste deploy."
[ "$ANTERIOR" != "$NOVO" ] || fim recusada "O commit no ar já era este; não há para onde voltar."
[ "${SADIO_ANTES:-}" = sim ] || fim recusada "O /login já não respondia antes deste deploy; voltar não traria o site de volta."

# Falha passageira (rede, OPcache que não respondeu) não pode derrubar um código bom. Só vale
# quando o site já tinha saído de maintenance: aí dá para perguntar a ele.
if [ "${SUBIU:-}" = sim ]; then
  for i in 1 2 3; do
    CODE=$(login "$TMP/login.html")
    echo "reconferência $i: /login HTTP $CODE"
    if [[ "$CODE" = 200 || "$CODE" = 302 ]] && zera_opcache && serve "$MANIFEST_NOVO" \
       && rotas_ok && "$SSH_EXEC" "cd $RDIR && php artisan about >/dev/null 2>&1"; then
      fim desnecessaria "A falha foi passageira: o site responde com o código novo. Não voltei nada."
    fi
    [ "$i" = 3 ] || sleep "$ESPERA"
  done
fi

echo "voltando de $NOVO para $ANTERIOR"
RC=1
for i in 1 2; do # o servidor derruba conexão no meio; o script remoto pode ser repetido do começo
  "$SSH_EXEC" "cd $RDIR && bash -s -- $ANTERIOR $NOVO $MIGROU" < "$AQUI/volta-remota.sh" | tee "$TMP/remota.txt"
  RC=${PIPESTATUS[0]}
  [ "$RC" = 0 ] || [ "$RC" = 3 ] && break
  echo "volta remota saiu com $RC (tentativa $i)"
done
[ "$RC" != 3 ] || fim recusada "Não voltei sozinho: $(sed -n 's/^VOLTA RECUSADA: //p' "$TMP/remota.txt" | tail -1) Uma pessoa precisa decidir."
[ "$RC" = 0 ] || fim falhou "A volta começou e não terminou (código $RC). O site pode estar em manutenção; precisa de uma pessoa agora."

zera_opcache || true
"$SSH_EXEC" "cd $RDIR && php artisan up" || fim falhou "O código anterior está no lugar, mas o site não saiu da manutenção."
zera_opcache || true
"$SSH_EXEC" "cat $RDIR/public/build-inertia/manifest.json" > "$TMP/manifest.json" || true
for i in 1 2 3; do
  CODE=$(login "$TMP/login.html")
  echo "conferência $i depois da volta: /login HTTP $CODE"
  if [[ "$CODE" = 200 || "$CODE" = 302 ]] && serve "$TMP/manifest.json" && rotas_ok; then
    fim feita "A publicação de ${NOVO:0:9} falhou e o site voltou sozinho para ${ANTERIOR:0:9}. O commit continua no main: o próximo merge tenta publicá-lo de novo, então conserte ou reverta antes."
  fi
  sleep "$ESPERA"
done
fim falhou "O código anterior está no lugar, mas o /login não passou na conferência (HTTP $CODE). Precisa de uma pessoa agora."
