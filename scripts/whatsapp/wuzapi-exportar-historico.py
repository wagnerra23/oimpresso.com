"""Exporta o histórico local do WuzAPI (message_history.datajson) como JSONL na saída padrão.

Só LÊ os sqlite (modo read-only). Roda no host do CT 100, onde o volume do container fica:

    tailscale ssh root@ct100-mcp python3 - <user_id> < scripts/whatsapp/wuzapi-exportar-historico.py

A saída vai por pipe para `php artisan whatsapp:whatsmeow-importar-historico <canal>` no
Hostinger — nada é gravado em disco no caminho. O <user_id> é o id do usuário WuzAPI do canal
(coluna users.id do mesmo banco).

Chave da conversa igual à do tempo real (2026-12-10): no tempo real o oimpresso recebe a
conversa pelo identificador oculto (`<lid>@lid`) e guarda isso como chave; o histórico do
WuzAPI guarda a maioria pelo telefone (`<pn>@s.whatsapp.net`). Sem normalizar, a importação
criaria uma conversa nova para contato que já existe. Usa o mapa `whatsmeow_lid_map` do
próprio daemon:
  - chat pelo telefone com identificador no mapa -> chat vira `<lid>@lid`;
  - mensagem recebida -> `SenderAlt` leva o telefone (é de onde o oimpresso tira o número).
"""
import json
import sqlite3
import sys

PASTA = "/srv/docker/whatsapp-whatsmeow/sessions"
TEL = "@s.whatsapp.net"
LID = "@lid"

if len(sys.argv) != 2 or not sys.argv[1].strip():
    sys.exit("uso: python3 - <user_id_wuzapi>")


def ro(nome):
    return sqlite3.connect(f"file:{PASTA}/{nome}?mode=ro", uri=True)


pn_para_lid, lid_para_pn = {}, {}
for lid, pn in ro("main.db").execute("select lid, pn from whatsmeow_lid_map"):
    pn_para_lid[pn] = lid
    lid_para_pn[lid] = pn


def usuario(jid):
    return jid.split("@")[0].split(":")[0]


def normalizar(evento):
    info = evento.get("Info") or {}
    chat = info.get("Chat") or ""
    telefone = ""
    if chat.endswith(TEL) and usuario(chat) in pn_para_lid:
        telefone = usuario(chat)
        info["Chat"] = pn_para_lid[telefone] + LID
    elif chat.endswith(LID) and usuario(chat) in lid_para_pn:
        telefone = lid_para_pn[usuario(chat)]
    if telefone and not info.get("IsFromMe") and not (info.get("SenderAlt") or "").endswith(TEL):
        info["SenderAlt"] = telefone + TEL
    return evento


con = ro("users.db")
linhas = trocadas = 0
for (dado,) in con.execute(
    "select datajson from message_history where user_id = ? and datajson <> '' order by id",
    (sys.argv[1].strip(),),
):
    evento = json.loads(dado)
    antes = (evento.get("Info") or {}).get("Chat")
    evento = normalizar(evento)
    trocadas += antes != evento["Info"].get("Chat")
    sys.stdout.write(json.dumps(evento, ensure_ascii=False) + "\n")
    linhas += 1
sys.stderr.write(f"exportadas {linhas} linhas · {trocadas} com a conversa trocada para o identificador oculto\n")
