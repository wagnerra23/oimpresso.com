#!/usr/bin/env bash
# Teste dos dois lados da cópia externa do backup. `ssh` e `docker` são trocados por dublês:
# o dublê de ssh roda o backup-externo-servir.sh de verdade. Sem rede, sem container.
# Cada cenário usa uma pasta nova dentro da temporária.
set -uo pipefail
AQUI="$(cd "$(dirname "$0")" && pwd)"
T="$(mktemp -d)"; trap 'rm -rf "${T:?}"' EXIT
PY=""   # no Windows o python3 pode ser so o atalho da loja: vale o que roda
for c in python3 python; do "$c" -c '' 2>/dev/null && { PY="$(command -v "$c")"; break; }; done
[ -n "$PY" ] || { echo "sem python que rode"; exit 1; }
FALHAS=0; N=0
ok() { if [ "$1" = "$2" ]; then echo "  ok: $3"; else echo "  FALHOU: $3 (esperava '$2', veio '$1')"; FALHAS=$((FALHAS+1)); fi; }

mkdir -p "$T/bin"
cat > "$T/bin/ssh" <<EOS
#!/usr/bin/env bash
[ -f "\$CENARIO/sem-rede" ] && exit 255
while [ "\$#" -gt 0 ]; do case "\$1" in *@*) shift; break;; esac; shift; done
if [ -f "\$CENARIO/corrompe" ] && [ "\$1" = baixar ]; then cat "\$CENARIO/corrompe"; exit 0; fi
SSH_ORIGINAL_COMMAND="\$*" BACKUP_SERVIR_DIR="\$CENARIO/origem" BACKUP_SERVIR_ANOTACAO="\$CENARIO/anotacao" bash "$AQUI/backup-externo-servir.sh"
EOS
printf '#!/usr/bin/env bash\necho "$@" >> "$CENARIO/alertas"\n' > "$T/bin/docker"
printf '#!/usr/bin/env bash\nexec "%s" "$@"\n' "$PY" > "$T/bin/python3"
chmod +x "$T/bin/"*

cenario() { N=$((N+1)); export CENARIO="$T/c$N"; mkdir -p "$CENARIO/origem"; : > "$CENARIO/alertas"; }
zip_novo() { # nome horas-atras dump(inteiro|cortado|sem)
  "$PY" - "$CENARIO/origem/$1" "$3" <<'PYEOF'
import sys, zipfile
with zipfile.ZipFile(sys.argv[1], 'w') as z:
    z.writestr('public/uploads/a.txt', 'x')
    if sys.argv[2] != 'sem':
        fim = '/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n' if sys.argv[2] == 'inteiro' else ''
        z.writestr('db-dumps/mysql-x.sql', 'CREATE TABLE t (id int);\n' + fim)
PYEOF
  touch -d "@$(( $(date +%s) - $2 * 3600 ))" "$CENARIO/origem/$1"
}
rodar() { PATH="$T/bin:$PATH" BKP_DESTINO="$CENARIO/destino" BKP_ESPERA=0 BKP_FOLGA_MB="${FOLGA:-1}" \
  BKP_MANTER="${MANTER:-7}" bash "$AQUI/backup-externo-ct100.sh" > "$CENARIO/log" 2>&1; echo $?; }
copias() { ls "$CENARIO/destino" 2>/dev/null | tr '\n' ' '; }
alertas() { grep -c "veredito=$1" "$CENARIO/alertas"; }
servir() { SSH_ORIGINAL_COMMAND="$1" BACKUP_SERVIR_DIR="$CENARIO/origem" BACKUP_SERVIR_ANOTACAO="${ANOTACAO:-$CENARIO/anotacao}" bash "$AQUI/backup-externo-servir.sh" >/dev/null 2>&1; echo $?; }
HOJE=2026-12-14-01-30-04.zip; ONTEM=2026-12-13-01-30-04.zip

echo "copia"
cenario; zip_novo "$HOJE" 3 inteiro
ok "$(rodar)" 0 "backup em dia e copiado"
ok "$(cmp -s "$CENARIO/origem/$HOJE" "$CENARIO/destino/$HOJE" && echo igual)" igual "identica a origem"
ok "$(rodar)" 0 "rodar de novo nao quebra"
ok "$(copias)" "$HOJE " "nem duplica"
ok "$(alertas .)" 0 "sem alerta quando da certo"
ok "$(cat "$CENARIO/anotacao")" "$HOJE" "e o lado de origem anota qual foi levada"

echo "origem velha"
cenario; zip_novo "$ONTEM" 50 inteiro
ok "$(rodar)" 2 "backup de producao parado sai 2"
ok "$(copias)" "$ONTEM " "mesmo velho, e copiado"
ok "$(alertas origem-velha)" 1 "e alerta"

echo "nada ruim vira copia, e a copia boa fica"
for caso in cortado sem; do
  cenario; zip_novo "$ONTEM" 25 inteiro
  ok "$(rodar)" 0 "dump $caso: a copia de ontem entra"
  zip_novo "$HOJE" 3 "$caso"
  ok "$(MANTER=1 rodar)" 3 "dump $caso sai 3"
  ok "$(copias)" "$ONTEM " "dump $caso: sobra so a copia boa"
  ok "$(alertas falhou)" 1 "dump $caso: alerta"
done
# chega um zip VALIDO, mas que nao e o da origem: so o sha256 pega
cenario; zip_novo "$ONTEM" 27 inteiro; mv "$CENARIO/origem/$ONTEM" "$CENARIO/corrompe"; zip_novo "$HOJE" 3 inteiro
printf 'x' >> "$CENARIO/corrompe"
ok "$(rodar)" 3 "download corrompido sai 3"; ok "$(copias)" "" "e nao vira copia"
cenario; touch "$CENARIO/sem-rede"
ok "$(rodar)" 3 "sem rede sai 3"; ok "$(alertas falhou)" 1 "e alerta"
cenario; ok "$(rodar)" 3 "origem vazia sai 3"
cenario; zip_novo "$HOJE" 3 inteiro
ok "$(FOLGA=999999999 rodar)" 3 "sem espaco sai 3"; ok "$(copias)" "" "e nao baixa"

echo "retencao"
cenario
for d in 10 11 12 13; do zip_novo "2026-12-$d-01-30-04.zip" $(( (14 - d) * 24 + 3 )) inteiro; MANTER=2 rodar >/dev/null; done
ok "$(copias)" "2026-12-12-01-30-04.zip $ONTEM " "ficam as 2 mais novas"

echo "a chave so le backup"
ok "$(servir listar)" 0 "listar pode"
ok "$(servir "baixar $ONTEM")" 0 "baixar um backup pode"
ok "$(cat "$CENARIO/anotacao")" "$ONTEM" "baixar anota"
rm -f "$CENARIO/anotacao"; servir listar >/dev/null; servir "hash $ONTEM" >/dev/null
ok "$([ -e "$CENARIO/anotacao" ] && echo anotou)" "" "listar e hash nao anotam"
ok "$(ANOTACAO=/nao/existe/x servir "baixar $ONTEM")" 0 "sem poder anotar, a copia sai do mesmo jeito"
# os alvos existem de verdade: sem a regra de nome, sairiam
echo segredo > "$CENARIO/fora.zip"; echo segredo > "$CENARIO/origem/.env"
for ruim in "" "bash" "rm $ONTEM" "baixar ../fora.zip" "baixar /etc/passwd" "baixar .env" \
            "baixar $ONTEM;id" "baixar $ONTEM x" "listar /etc"; do
  ok "$(servir "$ruim")" 126 "nega: '$ruim'"
done
ln -s "$CENARIO/fora.zip" "$CENARIO/origem/2026-01-01-00-00-00.zip"
if [ -L "$CENARIO/origem/2026-01-01-00-00-00.zip" ]; then   # no Windows o ln -s copia
  ok "$(servir 'baixar 2026-01-01-00-00-00.zip')" 126 "nega atalho para fora"
fi

[ "$FALHAS" -eq 0 ] && echo "tudo certo" || { echo "$FALHAS falha(s)"; exit 1; }
