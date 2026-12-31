#!/usr/bin/env python3
"""Conferência depois da carga: a venda no oimpresso bate com a venda no Delphi?

Roda no fim do migrar-tudo (UC-MIG-POS-05, scripts/legacy-migration/CASOS-DE-USO.md). Só lê.
Compara, venda a venda, o que foi gravado no oimpresso com o que está no Delphi:

  item_em_nao_venda  item de venda (`transaction_sell_lines`) pendurado numa transação da
                     empresa que não é venda. Foi o defeito da carga de junho do 164: a
                     busca pelo número não olhava o tipo.
  venda_sem_item     a venda não tem item nenhum (nem linha, nem item só texto), mas no
                     Delphi tem.
  contagem_diverge   o número de itens (linhas + só texto) é diferente do Delphi.
  soma_diverge       a soma quantidade × preço dos itens é diferente da soma no Delphi,
                     além de um centavo de arredondamento por item.
                     O total gravado da venda não entra: ele já vem do Delphi como está.

E conta, sem reprovar:
  mesmo_numero       venda e compra com o mesmo número. É normal (no Delphi venda e nota
                     de entrada têm numeração própria); serve para saber onde uma busca sem
                     tipo erraria.

Sai com 0 se está tudo certo e 7 se achou divergência. A lista vai para um CSV.

Uso:
  python conferir-carga.py --alias MartinhoServidor --target-business 164
"""
from __future__ import annotations

import argparse
import csv
import os
import sys
from collections import defaultdict
from datetime import datetime
from pathlib import Path

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    sys.stderr.reconfigure(encoding="utf-8", errors="replace")

sys.path.insert(0, str(Path(__file__).parent))
from lib.lojas import mapa_de_lojas  # noqa: E402

DIVERGENCIAS = ("item_em_nao_venda", "venda_sem_item", "contagem_diverge", "soma_diverge")


def num(v) -> float:
    try:
        return float(v or 0)
    except (TypeError, ValueError):
        return 0.0


def ler_oimpresso(cur, biz: int):
    cur.execute("SELECT id, ref_no FROM transactions WHERE business_id = %s AND type = 'sell' AND ref_no IS NOT NULL",
                (biz,))
    vendas = {int(r["id"]): str(r["ref_no"]).strip() for r in cur.fetchall()}
    itens = defaultdict(lambda: [0, 0.0])  # transaction_id -> [quantos, soma]
    cur.execute(
        "SELECT l.transaction_id, l.quantity, l.unit_price_inc_tax FROM transaction_sell_lines l "
        "JOIN transactions t ON t.id = l.transaction_id AND t.business_id = %s AND t.type = 'sell'",
        (biz,),
    )
    for r in cur.fetchall():
        i = itens[int(r["transaction_id"])]
        i[0] += 1
        i[1] += num(r["quantity"]) * num(r["unit_price_inc_tax"])
    try:
        cur.execute(
            "SELECT h.transaction_id, h.quantidade, h.valor_unitario FROM itens_historico_texto h "
            "JOIN transactions t ON t.id = h.transaction_id AND t.business_id = %s AND t.type = 'sell' "
            "WHERE h.business_id = %s",
            (biz, biz),
        )
        for r in cur.fetchall():
            i = itens[int(r["transaction_id"])]
            i[0] += 1
            i[1] += num(r["quantidade"]) * num(r["valor_unitario"])
    except Exception as e:  # tabela ainda não existe neste banco
        print(f"[AVISO] itens só texto não lidos: {e}")
    cur.execute(
        "SELECT t.type, t.id, t.ref_no FROM transaction_sell_lines l "
        "JOIN transactions t ON t.id = l.transaction_id AND t.business_id = %s AND t.type <> 'sell'",
        (biz,),
    )
    em_nao_venda = [(r["type"], int(r["id"]), str(r["ref_no"])) for r in cur.fetchall()]
    cur.execute(
        "SELECT COUNT(DISTINCT s.ref_no) n FROM transactions s JOIN transactions o "
        "ON o.business_id = s.business_id AND o.ref_no = s.ref_no AND o.type <> 'sell' "
        "WHERE s.business_id = %s AND s.type = 'sell'",
        (biz,),
    )
    mesmo_numero = int(cur.fetchone()["n"] or 0)
    return vendas, itens, em_nao_venda, mesmo_numero


def ler_delphi(fb, numeros: set[str]):
    cur = fb.cursor()
    cur.execute("SELECT CODVENDA, QUANT, VALOR FROM VENDA_PRODUTO")
    itens = defaultdict(lambda: [0, 0.0])
    for codvenda, quant, valor in cur.fetchall():
        numero = str(codvenda or "").strip()
        if numero in numeros:
            i = itens[numero]
            i[0] += 1
            i[1] += num(quant) * num(valor)
    return itens


def conferir(vendas, itens_oi, em_nao_venda, itens_delphi, tolerancia: float) -> list[dict]:
    """Uma linha por divergência. Função pura: os testes exercitam a regra direto."""
    achados = [{"tipo": "item_em_nao_venda", "transacao": tid, "numero": numero,
                "detalhe": f"item de venda numa transação '{tipo}'"} for tipo, tid, numero in em_nao_venda]
    for tid, numero in sorted(vendas.items()):
        q_oi, s_oi = itens_oi.get(tid, (0, 0.0))
        q_de, s_de = itens_delphi.get(numero, (0, 0.0))
        if q_de == 0:
            continue
        base = {"transacao": tid, "numero": numero}
        if q_oi == 0:
            achados.append({**base, "tipo": "venda_sem_item", "detalhe": f"{q_de} itens no Delphi"})
            continue
        if q_oi != q_de:
            achados.append({**base, "tipo": "contagem_diverge", "detalhe": f"oimpresso {q_oi} · Delphi {q_de}"})
        if round(abs(s_oi - s_de), 2) > round(tolerancia * max(q_oi, q_de), 2):  # centavo de arredondamento por item
            achados.append({**base, "tipo": "soma_diverge", "detalhe": f"diferença {s_oi - s_de:+.2f}"})
    return achados


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--alias", required=True)
    parser.add_argument("--firebird-password", default=os.environ.get("FIREBIRD_PASSWORD"))
    parser.add_argument("--target-business", type=int, required=True)
    parser.add_argument("--target", choices=["dry-run", "local", "prod"], default="prod",
                        help="aceito para o migrar-tudo passar os mesmos argumentos; a conferência só lê")
    parser.add_argument("--confirm", action="store_true", help="aceito e ignorado (só lê)")
    parser.add_argument("--tolerancia", type=float, default=0.01, help="diferença de soma aceita por item da venda (arredondamento)")
    parser.add_argument("--lojas", type=mapa_de_lojas, help="o mesmo mapa da carga: venda de número igual em mais de "
                        "uma empresa do Delphi sai da comparação e é contada, para conferir à mão")
    parser.add_argument("--output-dir", default=str(Path(__file__).parent / "output"))
    parser.add_argument("--mysql-host", default=os.environ.get("MYSQL_HOST", "127.0.0.1"))
    parser.add_argument("--mysql-port", type=int, default=int(os.environ.get("MYSQL_PORT", "3306")))
    parser.add_argument("--mysql-user", default=os.environ.get("MYSQL_USER", "root"))
    parser.add_argument("--mysql-password", default=os.environ.get("MYSQL_PASSWORD", ""))
    parser.add_argument("--mysql-database", default=os.environ.get("MYSQL_DATABASE", "oimpresso"))
    args = parser.parse_args()

    import pymysql
    import pymysql.cursors
    from lib.firebird_reader import firebird_connect
    from lib.lojas import Lojas

    biz = args.target_business
    con = pymysql.connect(host=args.mysql_host, port=args.mysql_port, user=args.mysql_user,
                          password=args.mysql_password, database=args.mysql_database, charset="utf8mb4",
                          cursorclass=pymysql.cursors.DictCursor)
    try:
        with con.cursor() as cur:
            vendas, itens_oi, em_nao_venda, mesmo_numero = ler_oimpresso(cur, biz)
    finally:
        con.close()
    with firebird_connect(args.alias, password_override=args.firebird_password) as fb:
        lojas = Lojas(args.lojas)
        lojas.ler_repetidos(fb, "VENDA")
        a_mao = {t for t, numero in vendas.items() if lojas.repetido(numero)}
        vendas = {t: numero for t, numero in vendas.items() if t not in a_mao}
        itens_delphi = ler_delphi(fb, set(vendas.values()))

    achados = conferir(vendas, itens_oi, em_nao_venda, itens_delphi, args.tolerancia)
    conta = defaultdict(int)
    for a in achados:
        conta[a["tipo"]] += 1

    print(f"\n== Conferência depois da carga · empresa {biz} ==")
    print(f"  Vendas conferidas            : {len(vendas)}")
    if a_mao:
        print(f"  Número igual em 2 empresas   : {len(a_mao)} venda(s) fora da comparação: confira à mão")
    print(f"  Item de venda fora de venda  : {conta['item_em_nao_venda']}")
    print(f"  Venda sem item (Delphi tem)  : {conta['venda_sem_item']}")
    print(f"  Quantidade de itens diverge  : {conta['contagem_diverge']}")
    print(f"  Soma dos itens diverge       : {conta['soma_diverge']}")
    print(f"  Venda e compra com mesmo nº  : {mesmo_numero} (normal no Delphi; não reprova)")

    if not achados:
        print("[OK] a carga confere com o Delphi")
        return 0
    saida = Path(args.output_dir)
    saida.mkdir(parents=True, exist_ok=True)
    arq = saida / f"conferencia-carga-biz{biz}-{datetime.now().strftime('%Y%m%d-%H%M%S')}.csv"
    with arq.open("w", encoding="utf-8", newline="") as f:
        w = csv.DictWriter(f, delimiter=";", fieldnames=["tipo", "transacao", "numero", "detalhe"])
        w.writeheader()
        w.writerows(achados)
    print(f"[DIVERGE] {len(achados)} achados. Lista: {arq}")
    return 7


if __name__ == "__main__":
    sys.exit(main())
