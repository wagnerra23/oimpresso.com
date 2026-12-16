#!/usr/bin/env python3
"""Tira das COMPRAS os itens de venda que o importador antigo pendurou nelas.

Por que existe: o import-venda-itens.py procurava a venda só pelo número (`ref_no`), sem
olhar o tipo. No Delphi venda e nota de entrada têm numeração própria, então o mesmo número
existe nas duas; quando a compra era lida por último, o item da venda ia para a compra.
A busca foi corrigida (PR #12530); este script limpa o que já foi gravado.

Cada item de venda (`transaction_sell_lines`) pendurado numa compra da empresa recebe UMA
decisão:

  copia      a venda do mesmo número já tem um item igual (produto, quantidade, preço).
             É cópia: sai da compra. A venda não muda.
  mover      a venda do mesmo número não tem esse item, e o Delphi confirma que o item é
             dessa venda (VENDA_PRODUTO com o mesmo número, código do produto e quantidade).
             Vai para a venda.
  conferir   a venda não tem o item e o Delphi NÃO confirma. Fica onde está.
  sem_venda  não há venda importada com esse número. Fica onde está; só sai com
             --remover-sem-venda (o item continua no Delphi e volta quando a venda for importada).
  ambigua    mais de uma venda com o mesmo número. Fica onde está.

Nada muda no estoque, no Financeiro nem no total das vendas (`final_total`): o que muda é
onde o item está. O relatório mostra, por venda que recebe item, a soma dos itens antes e
depois contra o total gravado — é a segunda conferência do cálculo (regra mestre de valor).

Modo padrão: --target dry-run (só lê e escreve o CSV de decisões).
Com --target prod: grava um CSV de backup com as linhas inteiras e aplica tudo numa
transação; se o número de linhas alteradas não bater com o previsto, desfaz.

Uso:
  python corrigir-itens-venda-em-compra.py --alias MartinhoServidor --firebird-password ... \\
      --target-business 164 --target dry-run
"""
from __future__ import annotations

import argparse
import csv
import os
import sys
from collections import Counter, defaultdict
from datetime import datetime
from pathlib import Path

LOTE = 500


def chave(product_id, quantidade, preco) -> tuple:
    return (int(product_id), round(float(quantidade or 0), 4), round(float(preco or 0), 2))


def classificar(linhas_compra: list[dict], vendas_por_numero: dict[str, list[int]],
                itens_da_venda: dict[int, list[dict]], delphi: dict[str, list[tuple]]) -> list[dict]:
    """Uma decisão por item pendurado em compra. Função pura: o teste exercita a regra direto."""
    sobra = {}  # venda_id -> Counter das chaves ainda não casadas
    for venda_id, itens in itens_da_venda.items():
        sobra[venda_id] = Counter(chave(i["product_id"], i["quantity"], i["unit_price_inc_tax"]) for i in itens)

    # Itens do Delphi ainda livres, por número. Cada item do Delphi confirma UM item do
    # oimpresso: o que a cópia já representa na venda não pode confirmar outro de novo.
    livres = {n: list(itens) for n, itens in delphi.items()}

    def consumir_delphi(numero, l) -> bool:
        codigos = {c for c in (l.get("sku"), l.get("officeimpresso_codigo")) if c}
        for i, (cod, q) in enumerate(livres.get(numero, [])):
            if cod in codigos and abs(float(q or 0) - float(l["quantity"] or 0)) < 0.0001:
                livres[numero].pop(i)
                return True
        return False

    decisoes = []
    pendentes = []
    # 1ª passada: cópias (consomem o item da venda e o item do Delphi que ele representa).
    for l in sorted(linhas_compra, key=lambda x: x["id"]):
        numero = str(l["ref_no"])
        vendas = vendas_por_numero.get(numero, [])
        d = {"linha_id": l["id"], "compra_id": l["transaction_id"], "ref_no": numero, "venda_id": "",
             "product_id": l["product_id"], "quantidade": l["quantity"], "preco": l["unit_price_inc_tax"]}
        if not vendas:
            d["acao"], d["motivo"] = "sem_venda", "nenhuma venda importada com esse número"
        elif len(vendas) > 1:
            d["acao"], d["motivo"] = "ambigua", f"{len(vendas)} vendas com esse número"
        else:
            venda_id = vendas[0]
            d["venda_id"] = venda_id
            k = chave(l["product_id"], l["quantity"], l["unit_price_inc_tax"])
            if sobra.get(venda_id, Counter())[k] > 0:
                sobra[venda_id][k] -= 1
                consumir_delphi(numero, l)
                d["acao"], d["motivo"] = "copia", "a venda já tem esse item"
            else:
                pendentes.append((d, l))
        decisoes.append(d)
    # 2ª passada: o que falta na venda só vai se sobrar item do Delphi que o confirme.
    for d, l in pendentes:
        if consumir_delphi(d["ref_no"], l):
            d["acao"], d["motivo"] = "mover", "o Delphi confirma o item nesta venda"
        else:
            d["acao"], d["motivo"] = "conferir", "o Delphi não confirma produto e quantidade"
    return decisoes


def ler_oimpresso(cur, business_id: int):
    cur.execute(
        "SELECT l.id, l.transaction_id, t.ref_no, l.product_id, l.quantity, l.unit_price_inc_tax, "
        "p.sku, p.officeimpresso_codigo "
        "FROM transaction_sell_lines l "
        "JOIN transactions t ON t.id = l.transaction_id AND t.business_id = %s AND t.type = 'purchase' "
        "LEFT JOIN products p ON p.id = l.product_id AND p.business_id = t.business_id",
        (business_id,),
    )
    linhas = list(cur.fetchall())
    numeros = sorted({str(l["ref_no"]) for l in linhas})
    vendas_por_numero: dict[str, list[int]] = defaultdict(list)
    total_venda: dict[int, float] = {}
    itens_da_venda: dict[int, list[dict]] = defaultdict(list)
    for i in range(0, len(numeros), LOTE):
        lote = numeros[i:i + LOTE]
        marcas = ",".join(["%s"] * len(lote))
        cur.execute(
            f"SELECT id, ref_no, final_total FROM transactions "
            f"WHERE business_id = %s AND type = 'sell' AND ref_no IN ({marcas})",
            (business_id, *lote),
        )
        for v in cur.fetchall():
            vendas_por_numero[str(v["ref_no"])].append(int(v["id"]))
            total_venda[int(v["id"])] = float(v["final_total"] or 0)
    ids = sorted(total_venda)
    for i in range(0, len(ids), LOTE):
        lote = ids[i:i + LOTE]
        marcas = ",".join(["%s"] * len(lote))
        cur.execute(
            f"SELECT transaction_id, product_id, quantity, unit_price_inc_tax FROM transaction_sell_lines "
            f"WHERE transaction_id IN ({marcas})",
            tuple(lote),
        )
        for it in cur.fetchall():
            itens_da_venda[int(it["transaction_id"])].append(it)
    return linhas, dict(vendas_por_numero), dict(itens_da_venda), total_venda


def ler_delphi(fb_con, numeros: set[str]) -> dict[str, list[tuple]]:
    cur = fb_con.cursor()
    cur.execute("SELECT CODVENDA, CODPRODUTO, QUANT FROM VENDA_PRODUTO")
    itens: dict[str, list[tuple]] = defaultdict(list)
    for codvenda, codproduto, quant in cur.fetchall():
        numero = str(codvenda or "").strip()
        if numero in numeros:
            itens[numero].append((str(codproduto or "").strip(), quant))
    return dict(itens)


def conferencia_de_valor(decisoes, itens_da_venda, total_venda):
    """Por venda que recebe item: soma dos itens antes e depois contra o total gravado."""
    recebe = defaultdict(float)
    for d in decisoes:
        if d["acao"] == "mover":
            recebe[int(d["venda_id"])] += float(d["quantidade"] or 0) * float(d["preco"] or 0)
    faixas = Counter()
    for venda_id, acrescimo in recebe.items():
        antes = sum(float(i["quantity"] or 0) * float(i["unit_price_inc_tax"] or 0) for i in itens_da_venda.get(venda_id, []))
        depois = antes + acrescimo
        total = total_venda.get(venda_id, 0.0)
        dif_antes, dif_depois = abs(total - antes), abs(total - depois)
        if dif_depois <= 0.05:
            faixas["passa a bater com o total"] += 1
        elif dif_depois < dif_antes:
            faixas["chega mais perto do total"] += 1
        else:
            faixas["se afasta do total"] += 1
    return len(recebe), faixas


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--alias", required=True)
    parser.add_argument("--firebird-password", default=os.environ.get("FIREBIRD_PASSWORD"))
    parser.add_argument("--target-business", type=int, required=True)
    parser.add_argument("--target", choices=["dry-run", "local", "prod"], default="dry-run")
    parser.add_argument("--remover-sem-venda", action="store_true",
                        help="também tira da compra o item cuja venda não foi importada")
    parser.add_argument("--output-dir", default=str(Path(__file__).parent / "_saida"))
    parser.add_argument("--mysql-host", default=os.environ.get("MYSQL_HOST", "127.0.0.1"))
    parser.add_argument("--mysql-port", type=int, default=int(os.environ.get("MYSQL_PORT", "3306")))
    parser.add_argument("--mysql-user", default=os.environ.get("MYSQL_USER", "root"))
    parser.add_argument("--mysql-password", default=os.environ.get("MYSQL_PASSWORD", ""))
    parser.add_argument("--mysql-database", default=os.environ.get("MYSQL_DATABASE", "oimpresso"))
    args = parser.parse_args()

    import pymysql
    import pymysql.cursors
    from lib.firebird_reader import firebird_connect

    biz = args.target_business
    saida = Path(args.output_dir)
    saida.mkdir(parents=True, exist_ok=True)
    carimbo = datetime.now().strftime("%Y%m%d-%H%M%S")

    con = pymysql.connect(host=args.mysql_host, port=args.mysql_port, user=args.mysql_user,
                          password=args.mysql_password, database=args.mysql_database, charset="utf8mb4",
                          cursorclass=pymysql.cursors.DictCursor, autocommit=False)
    try:
        with con.cursor() as cur:
            linhas, vendas_por_numero, itens_da_venda, total_venda = ler_oimpresso(cur, biz)
        print(f"[oimpresso] empresa {biz}: {len(linhas)} itens de venda pendurados em compras")
        if not linhas:
            print("[OK] nada a corrigir")
            return 0

        with firebird_connect(args.alias, password_override=args.firebird_password) as fb:
            delphi = ler_delphi(fb, {str(l["ref_no"]) for l in linhas})

        decisoes = classificar(linhas, vendas_por_numero, itens_da_venda, delphi)
        if args.remover_sem_venda:
            for d in decisoes:
                if d["acao"] == "sem_venda":
                    d["acao"] = "remover_sem_venda"

        arq = saida / f"correcao-itens-venda-em-compra-biz{biz}-{carimbo}.csv"
        with arq.open("w", encoding="utf-8", newline="") as f:
            w = csv.DictWriter(f, delimiter=";", fieldnames=[
                "linha_id", "compra_id", "ref_no", "acao", "venda_id", "product_id", "quantidade", "preco", "motivo"])
            w.writeheader()
            w.writerows(decisoes)

        conta = Counter(d["acao"] for d in decisoes)
        vendas_recebem, faixas = conferencia_de_valor(decisoes, itens_da_venda, total_venda)
        sai = conta["copia"] + conta["remover_sem_venda"]
        print("\n=== Decisão por item ===")
        for acao in ("copia", "mover", "conferir", "sem_venda", "remover_sem_venda", "ambigua"):
            if conta[acao]:
                print(f"  {acao:<18}: {conta[acao]}")
        print("\n=== Antes -> depois ===")
        print(f"  Itens de venda pendurados em compras : {len(linhas)} -> {len(linhas) - sai - conta['mover']}")
        print(f"  Itens apagados (cópia de item da venda): {conta['copia']}")
        print(f"  Itens que vão para a venda certa      : {conta['mover']} (em {vendas_recebem} vendas)")
        print("\n=== Conferência de valor das vendas que recebem item ===")
        for faixa, n in sorted(faixas.items()):
            print(f"  {faixa:<28}: {n}")
        print("  (o total gravado da venda não muda; só a soma dos itens)")
        print(f"\n  Decisões item a item: {arq}")

        if args.target == "dry-run":
            print("\n[dry-run] nada foi gravado")
            return 0

        apagar = [d for d in decisoes if d["acao"] in ("copia", "remover_sem_venda")]
        mover = [d for d in decisoes if d["acao"] == "mover"]
        ids = sorted(int(d["linha_id"]) for d in apagar + mover)
        backup = saida / f"backup-itens-venda-em-compra-biz{biz}-{carimbo}.csv"
        with con.cursor() as cur, backup.open("w", encoding="utf-8", newline="") as f:
            w = None
            for i in range(0, len(ids), LOTE):
                lote = ids[i:i + LOTE]
                cur.execute(f"SELECT * FROM transaction_sell_lines WHERE id IN ({','.join(['%s'] * len(lote))})", tuple(lote))
                for r in cur.fetchall():
                    if w is None:
                        w = csv.DictWriter(f, delimiter=";", fieldnames=list(r.keys()))
                        w.writeheader()
                    w.writerow(r)
        print(f"\n  Backup das linhas antes de gravar: {backup}")

        feitos = 0
        with con.cursor() as cur:
            for i in range(0, len(apagar), LOTE):
                lote = [int(d["linha_id"]) for d in apagar[i:i + LOTE]]
                cur.execute(
                    f"DELETE FROM transaction_sell_lines WHERE id IN ({','.join(['%s'] * len(lote))}) "
                    "AND transaction_id IN (SELECT id FROM transactions WHERE business_id = %s AND type = 'purchase')",
                    (*lote, biz),
                )
                feitos += cur.rowcount
            for d in mover:
                cur.execute(
                    "UPDATE transaction_sell_lines SET transaction_id = %s, updated_at = NOW() "
                    "WHERE id = %s AND transaction_id = %s "
                    "AND transaction_id IN (SELECT id FROM transactions WHERE business_id = %s AND type = 'purchase')",
                    (int(d["venda_id"]), int(d["linha_id"]), int(d["compra_id"]), biz),
                )
                feitos += cur.rowcount
        if feitos != len(apagar) + len(mover):
            con.rollback()
            print(f"[DESFEITO] previsto {len(apagar) + len(mover)} linhas, alteradas {feitos}. Nada gravado.")
            return 5
        con.commit()
        print(f"\n[GRAVADO] {len(apagar)} apagados · {len(mover)} movidos para a venda")
        return 0
    finally:
        con.close()


if __name__ == "__main__":
    sys.exit(main())
