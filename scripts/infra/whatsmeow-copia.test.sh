#!/usr/bin/env bash
# @covers-us US-WA-338
# Teste da cópia das sessões do WhatsApp para fora do CT 100 e do ensaio de restauração. O `ssh` é um dublê
# que roda o whatsmeow-copia-receber.sh de verdade; cifra, bancos SQLite e pacote são reais. Sem rede.
# Os grupos não dependem um do outro: rodam ao mesmo tempo e a saída é impressa em ordem.
set -uo pipefail
AQUI="$(cd "$(dirname "$0")" && pwd)"
T="$(mktemp -d)"; T="$(cd "$T" && { pwd -W 2>/dev/null || pwd; })"; trap 'rm -rf "${T:?}"' EXIT
PY=""   # no Windows o python3 pode ser so o atalho da loja: vale o que roda
for c in python3 python; do "$c" -c '' 2>/dev/null && { PY="$(command -v "$c")"; break; }; done
[ -n "$PY" ] || { echo "sem python que rode"; exit 1; }
FALHAS=0
export WM_SSH_ALVO=teste@destino.invalid WM_SSH_CHAVE=/nao/existe   # se o dublê falhar, não há servidor real para onde ir
ok() { if [ "$1" = "$2" ]; then echo "  ok: $3"; else echo "  FALHOU: $3 (esperava '$2', veio '$1')"; FALHAS=$((FALHAS+1)); fi; }

mkdir -p "$T/bin"; BIN="$(cd "$T/bin" && pwd)"   # no PATH, "C:/" viraria duas pastas
cat > "$T/bin/ssh" <<EOS
#!/usr/bin/env bash
[ -f "\$CENARIO/sem-rede" ] && exit 255
while [ "\$#" -gt 0 ]; do case "\$1" in *@*) shift; break;; esac; shift; done
if [ -f "\$CENARIO/corrompe" ] && [ "\$1" = guardar ]; then { cat; echo x; } > "\$CENARIO/tmp"; exec < "\$CENARIO/tmp"; fi
SSH_ORIGINAL_COMMAND="\$*" WM_RECEBER_DIR="\$CENARIO/destino" WM_RECEBER_ANOTACAO="\$CENARIO/anotacao" \
  WM_RECEBER_MANTER="\${MANTER:-14}" WM_RECEBER_MAXIMO="\${MAXIMO:-524288000}" bash "$AQUI/whatsmeow-copia-receber.sh"
codigo=\$?
[ -f "\$CENARIO/cai-depois" ] && [ "\$1" = guardar ] && exit 255
exit \$codigo
EOS
printf '#!/usr/bin/env bash\nexec "%s" "$@"\n' "$PY" > "$T/bin/python3"
chmod +x "$T/bin/"* "$AQUI"/whatsmeow-*.sh
for q in certa outra; do
  MSYS_NO_PATHCONV=1 openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=teste -keyout "$T/$q.pem" -out "$T/$q.crt" 2>/dev/null
done
[ "$(PATH="$BIN:$PATH" command -v ssh)" = "$BIN/ssh" ] || { echo "o duble de ssh nao entrou"; exit 1; }
[ -s "$T/certa.crt" ] || { echo "openssl nao gerou o certificado"; exit 1; }

cenario() { N=$((${N:-0}+1)); export CENARIO="$T/$GRUPO-$N"; mkdir -p "$CENARIO/origem"; }
backup() { # nome horas-atras (inteiro|sem-aparelho|corrompido|cortado)
  "$PY" - "$CENARIO/origem/$1" "$3" "$CENARIO" <<'PYEOF'
import os, sqlite3, sys, tarfile
alvo, caso, pasta = sys.argv[1:]
for nome, tabela in (('main.db', 'whatsmeow_device'), ('users.db', 'users')):
    p = os.path.join(pasta, nome)
    if os.path.exists(p): os.remove(p)
    c = sqlite3.connect(p); c.execute(f'CREATE TABLE {tabela} (jid TEXT)')
    if not (caso == 'sem-aparelho' and nome == 'main.db'):
        c.executemany(f'INSERT INTO {tabela} VALUES (?)', [('SEGREDO-DO-TESTE' * 50,)] * 200)
    c.commit(); c.close()
if caso == 'corrompido':
    with open(os.path.join(pasta, 'main.db'), 'r+b') as f: f.seek(4096 * 3); f.write(b'\xff' * 8192)
with tarfile.open(alvo, 'w:gz') as t:
    for nome in ('main.db', 'users.db'): t.add(os.path.join(pasta, nome), nome)
if caso == 'cortado':
    with open(alvo, 'r+b') as f: f.truncate(os.path.getsize(alvo) // 2)
PYEOF
  touch -d "@$(( $(date +%s) - $2 * 3600 ))" "$CENARIO/origem/$1"
}
rodar() { PATH="$BIN:$PATH" WM_ORIGEM="$CENARIO/origem" WM_CERT="${CERT:-$T/certa.crt}" WM_ESPERA=0 \
  bash "$AQUI/whatsmeow-copia-externa.sh" > "$CENARIO/log" 2>&1; echo $?; }
ensaio() { PATH="$BIN:$PATH" bash "$AQUI/whatsmeow-ensaio-restauracao.sh" "$@" > "$CENARIO/ensaio" 2>&1; echo $?; }
levadas() { ls "$CENARIO/destino" 2>/dev/null | tr '\n' ' '; }
receber() { SSH_ORIGINAL_COMMAND="$1" WM_RECEBER_DIR="$CENARIO/destino" WM_RECEBER_ANOTACAO="$CENARIO/anotacao" \
  bash "$AQUI/whatsmeow-copia-receber.sh" < "${2:-/dev/null}" >/dev/null 2>&1; echo $?; }
HOJE=whatsmeow-auth-20261231-0600.tar.gz; ONTEM=whatsmeow-auth-20261230-0600.tar.gz

grupo_leva() {
echo "leva, cifra e restaura do outro lado"
cenario; backup "$HOJE" 1 inteiro
ok "$(rodar)" 0 "backup do dia levado"
ok "$(levadas)" "$HOJE.cms " "um arquivo no destino"
ok "$(grep -c SEGREDO-DO-TESTE "$CENARIO/destino/$HOJE.cms")" 0 "nada legivel no destino"
ok "$(gzip -t "$CENARIO/destino/$HOJE.cms" 2>/dev/null && echo abre)" "" "nem abre sem a chave"
ok "$(cat "$CENARIO/anotacao")" "$HOJE.cms" "o destino anota a ultima recebida"
mkdir "$CENARIO/novo"
ok "$(ensaio "$CENARIO/destino/$HOJE.cms" --chave "$T/certa.pem" --para "$CENARIO/novo")" 0 "a copia de fora restaura com a chave privada"
ok "$(cmp -s "$CENARIO/main.db" "$CENARIO/novo/main.db" && cmp -s "$CENARIO/users.db" "$CENARIO/novo/users.db" && echo iguais)" iguais "bancos identicos aos do backup"
ok "$(ensaio "$CENARIO/destino/$HOJE.cms" --chave "$T/outra.pem")" 1 "chave errada nao abre"
ok "$(ensaio "$CENARIO/destino/$HOJE.cms")" 64 "sem chave, pede a chave"
ok "$(ensaio "$CENARIO/origem/$HOJE" --para "$CENARIO/novo")" 64 "nao grava em pasta com arquivo"
antes="$(sha256sum "$CENARIO/destino/$HOJE.cms")"
ok "$(rodar)" 0 "rodar de novo nao quebra"
ok "$(sha256sum "$CENARIO/destino/$HOJE.cms")" "$antes" "nem reenvia"
}

grupo_ruim() {
echo "backup que nao restaura nao sai"
for caso in sem-aparelho corrompido cortado; do
  cenario; backup "$HOJE" 1 "$caso"
  ok "$(rodar)" 3 "$caso sai 3"; ok "$(grep -c "nao restaura" "$CENARIO/log")" 1 "$caso: pelo ensaio"; ok "$(levadas)" "" "$caso: nada no destino"
done
}

grupo_falhas() {
echo "falhas"
cenario; backup "$HOJE" 1 inteiro; touch "$CENARIO/sem-rede"; ok "$(rodar)" 3 "sem rede sai 3"
cenario; backup "$HOJE" 1 inteiro; touch "$CENARIO/corrompe"
ok "$(rodar)" 3 "chegou diferente sai 3"; ok "$(levadas)" "" "e nao vira copia"
cenario; backup "$HOJE" 1 inteiro; touch "$CENARIO/cai-depois"
ok "$(rodar)" 0 "conexao que cai depois de guardar conta como levada"
cenario; ok "$(rodar)" 3 "sem backup local sai 3"
cenario; backup "$HOJE" 1 inteiro; ok "$(CERT=/nao/existe rodar)" 3 "sem certificado sai 3"; ok "$(levadas)" "" "e nada sai em claro"
cenario; backup "$ONTEM" 50 inteiro; ok "$(rodar)" 2 "backup local velho sai 2"; ok "$(levadas)" "$ONTEM.cms " "mas vai assim mesmo"
export MAXIMO=10; cenario; backup "$HOJE" 1 inteiro; ok "$(rodar)" 3 "acima do teto o destino recusa"; unset MAXIMO
}

grupo_retencao() {
echo "retencao"
cenario; export MANTER=2
for d in 28 29 30 31; do backup "whatsmeow-auth-202612$d-0600.tar.gz" $((32 - d)) inteiro; rodar >/dev/null; done
unset MANTER
ok "$(levadas)" "$ONTEM.cms $HOJE.cms " "ficam as 2 mais novas"
}

grupo_chave() {
echo "a chave do CT 100 so guarda"
cenario; h="$(printf x | sha256sum | cut -d' ' -f1)"; printf x > "$CENARIO/x"
ok "$(receber "guardar $HOJE.cms $h" "$CENARIO/x")" 0 "guardar pode"
ok "$(receber listar)" 0 "listar pode"
for ruim in "" bash "baixar $HOJE.cms" "rm $HOJE.cms" "guardar ../fora.cms $h" "guardar $HOJE $h" "guardar $HOJE.cms $h" \
            "guardar whatsmeow-auth-20270101-0600.tar.gz.cms" "guardar whatsmeow-auth-20270101-0600.tar.gz.cms $h x" "listar /etc"; do
  ok "$(receber "$ruim" "$CENARIO/x")" 126 "nega: '$ruim'"
done
}

GRUPOS="leva ruim falhas retencao chave"
for g in $GRUPOS; do
  ( GRUPO="$g"; "grupo_$g"; [ "$FALHAS" -eq 0 ] && : > "$T/$g.passou" ) > "$T/$g.saida" 2>&1 &
done
wait
for g in $GRUPOS; do cat "$T/$g.saida"; [ -f "$T/$g.passou" ] || FALHAS=$((FALHAS+1)); done

[ "$FALHAS" -eq 0 ] && echo "tudo certo" || { echo "$FALHAS grupo(s) com falha"; exit 1; }
