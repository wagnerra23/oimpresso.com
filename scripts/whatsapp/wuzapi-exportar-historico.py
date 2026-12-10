"""Exporta o histórico local do WuzAPI (message_history.datajson) como JSONL na saída padrão.

Só LÊ o sqlite (modo read-only). Roda no host do CT 100, onde o volume do container fica:

    tailscale ssh root@ct100-mcp python3 - <user_id> < scripts/whatsapp/wuzapi-exportar-historico.py

A saída vai por pipe para `php artisan whatsapp:whatsmeow-importar-historico <canal>` no
Hostinger — nada é gravado em disco no caminho. O <user_id> é o id do usuário WuzAPI do canal
(coluna users.id do mesmo banco).
"""
import sqlite3
import sys

BANCO = "/srv/docker/whatsapp-whatsmeow/sessions/users.db"

if len(sys.argv) != 2 or not sys.argv[1].strip():
    sys.exit("uso: python3 - <user_id_wuzapi>")

con = sqlite3.connect(f"file:{BANCO}?mode=ro", uri=True)
linhas = 0
for (dado,) in con.execute(
    "select datajson from message_history where user_id = ? and datajson <> '' order by id",
    (sys.argv[1].strip(),),
):
    sys.stdout.write(dado.replace("\n", " ") + "\n")
    linhas += 1
sys.stderr.write(f"exportadas {linhas} linhas\n")
