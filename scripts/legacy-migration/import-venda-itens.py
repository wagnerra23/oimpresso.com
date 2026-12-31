"""
Fase 5+ — Importer VENDA_PRODUTO Delphi → transaction_sell_lines UltimatePOS.

Lê itens das vendas Delphi e popula linhas em `transaction_sell_lines`. Requer
que `import-vendas.py` (cria transactions.ref_no=CODVENDA) e `import-produtos.py`
(cria products.sku=CODPRODUTO + variation default) tenham rodado antes.

Mapping:
  - VENDA_PRODUTO.CODVENDA → transactions.ref_no → transaction_id
  - VENDA_PRODUTO.CODPRODUTO → products.sku → product_id + variation_id (default)
  - VENDA_PRODUTO.QUANT → quantity
  - VENDA_PRODUTO.VALOR → unit_price (e unit_price_inc_tax — sem tax detalhado)
  - VENDA_PRODUTO.PICMS+PICMSST+IPI → item_tax (somatório simplificado)
  - VENDA_PRODUTO.CODIGO → transaction_sell_lines.legacy_codigo (o item do Delphi)
  - VENDA_PRODUTO.LARG / COMP / QTDADEPECA → sell_line_producao (largura / altura / peças)

Decisão [W] 2026-12-15 (1A e 2A, memory/decisions/proposals/
2026-12-14-mesmo-produto-repetido-na-venda-decisao-w.md):
  - O mesmo produto pode repetir na venda. Cada item do Delphi vira uma linha, reconhecida pelo
    código do item (trava `uk_tsl_legacy_item`). Nada é pulado em silêncio por ser repetido.
  - Item cujo produto não existe mais (nem pela troca de código registrada em
    product_codigos_anteriores) vai para `itens_historico_texto`, só como texto.

Idempotência: rodar de novo ATUALIZA a linha do mesmo item do Delphi no lugar (não apaga e recria),
então as medidas continuam presas à linha. Linhas de cargas antigas, gravadas antes da v0.2 sem o
código do item, são apagadas na primeira passada pela venda e regravadas com o código.

Medidas: só são gravadas quando LARG × COMP × QTDADEPECA confere com QUANT (a área que virou a
quantidade, em metros, como a Venda V3 grava). Medida que não confere fica de fora e é contada no
relatório: é o sinal de que a unidade no Delphi não é metro.

Decisão [W] 2026-12-15 (item vendido por peça traz as medidas): quando a unidade do item é de peça
(UN, PC e variantes), QUANT é o número de peças e não a área. A quantidade da linha segue em peças, e
sell_line_producao guarda peças = QUANT, a largura, o comprimento (altura) e a área LARG × COMP × peças.
Num banco de cliente real eram 1.012 itens assim (UN e PC), antes contados como medida que não confere.

Sem gravar (o padrão, sem --target): não abre MySQL. Lê só o Firebird e conta o que a carga faria
se toda venda fosse importada: produto repetido na venda, item sem produto, medidas gravadas e as
que não conferem. Produto "existe" quando está no cadastro PRODUTO do Delphi; a troca de código
registrada no HISTORICO não entra nessa conta.

Multi-tenant Tier 0 (ADR 0093): transaction_id sempre filtrado por
business_id no lookup. transaction_sell_lines não tem business_id direto.

Uso:
    python import-venda-itens.py --alias "Martinho online" --target-business 164 \\
        --start-date 2026-04-01 --end-date 2026-04-30 --target prod --confirm
"""

from __future__ import annotations

import argparse
import json
import os
import sys
from collections import Counter
from datetime import datetime, timezone
from pathlib import Path

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    sys.stderr.reconfigure(encoding="utf-8", errors="replace")

sys.path.insert(0, str(Path(__file__).parent))

try:
    from dotenv import load_dotenv
    load_dotenv()
except ImportError:
    pass

from lib.firebird_reader import firebird_connect  # noqa: E402
from lib.lojas import AJUDA_LOJAS, LojaRecusada, lojas_da_carga, mapa_de_lojas  # noqa: E402

try:
    import pymysql
    import pymysql.cursors
except ImportError:
    pymysql = None  # type: ignore

IMPORTER_VERSION = "0.3.0"
LEGACY_SOURCE = "wr-comercial-delphi"


def normalize_decimal(raw) -> float:
    if raw is None or raw == "":
        return 0.0
    try:
        return float(raw)
    except (ValueError, TypeError):
        return 0.0


UNIDADES_POR_PECA = {"UN", "UND", "UNID", "UNIDADE", "PC", "PCS", "PÇ", "PÇS", "PCA", "PÇA", "PECA", "PEÇA", "PEC"}


def vendido_por_peca(item: dict) -> bool:
    """A unidade do item no Delphi é de peça: QUANT conta peças, não metros."""
    unidade = str(item.get("UNIDADE") or "").strip().upper().rstrip(".")
    return unidade in UNIDADES_POR_PECA


def medidas_do_item(item: dict, quantity: float) -> tuple[dict | None, bool]:
    """Medidas de VENDA_PRODUTO para `sell_line_producao`.

    Devolve (medidas, nao_conferiu). Sem medida, ou com o padrão do cadastro do Delphi
    (LARG = COMP = 1), não há o que gravar. Item vendido por peça grava as medidas com
    peças = QUANT e a área calculada. Nos outros, quando largura × comprimento × peças não dá a
    quantidade do item, a unidade não é a esperada (metro): não grava e avisa.
    """
    larg = normalize_decimal(item.get("LARG"))
    comp = normalize_decimal(item.get("COMP"))
    pecas = normalize_decimal(item.get("QTDADEPECA")) or 1.0
    if larg <= 0 or comp <= 0 or (larg == 1 and comp == 1):
        return None, False
    if vendido_por_peca(item):
        n = max(1, int(round(quantity)))
        return {"pecas": n, "altura": comp, "largura": larg, "area": round(larg * comp * n, 4),
                "por_peca": True}, False
    if abs(larg * comp * pecas - quantity) > max(0.01, 0.001 * abs(quantity)):
        return None, True
    return {"pecas": max(1, int(round(pecas))), "altura": comp, "largura": larg, "area": quantity}, False


def medir_sem_gravar(itens, produtos: set[str]) -> dict:
    """Dry-run: o que a carga faria se toda venda fosse importada, lendo só o Firebird.

    Segue as mesmas regras do laço que grava: item sem código de produto ou sem código do item
    é pulado; produto fora do cadastro vira texto; medida passa por `medidas_do_item`.
    """
    m: Counter = Counter()
    por_par: Counter = Counter()
    sem_cadastro: set[str] = set()
    for item in itens:
        m["lidos"] += 1
        codvenda = str(item.get("CODVENDA") or "").strip()
        codproduto = str(item.get("CODPRODUTO") or "").strip()
        if not codproduto:
            m["sem_codigo_produto"] += 1
            continue
        por_par[(codvenda, codproduto)] += 1
        if not str(item.get("CODIGO") or "").strip():
            m["sem_codigo_item"] += 1
            continue
        if codproduto not in produtos:
            m["historico_texto"] += 1
            sem_cadastro.add(codproduto)
            continue
        m["inserts"] += 1
        # Mesma quantidade que a carga grava: zero fica zero (ver o laço de gravação).
        medidas, nao_conferiu = medidas_do_item(item, normalize_decimal(item.get("QUANT")))
        if medidas:
            m["medidas"] += 1
            m["medidas_por_peca"] += 1 if medidas.get("por_peca") else 0
        elif nao_conferiu:
            m["medidas_nao_conferem"] += 1
            unidade = str(item.get("UNIDADE") or "").strip().upper().replace("²", "2")
            tipo = "peca" if vendido_por_peca(item) else "m2" if unidade == "M2" else "outra"
            m[f"nao_conferem_{tipo}"] += 1
    repetidos = {par: n for par, n in por_par.items() if n > 1}
    m["repetidos_vendas"] = len({venda for venda, _ in repetidos})
    m["repetidos_pares"] = len(repetidos)
    m["repetidos_linhas"] = sum(repetidos.values())
    m["produtos_sem_cadastro"] = len(sem_cadastro)
    return dict(m)


def itens_das_lojas(linhas, nomes: list[str], lojas):
    """Itens das vendas das empresas do mapa. Com o número repetido, a junção traz o item uma vez por venda:
    fica a da empresa escrita no item; item que não diz a sua fica de fora e é listado."""
    codigo, venda, da_venda, do_item = (nomes.index(c) for c in ("CODIGO", "CODVENDA", "EMPRESA_DA_VENDA", "EMPRESA_DO_ITEM"))
    for r in lojas.linhas(linhas, nomes, "VENDA_PRODUTO", coluna="EMPRESA_DA_VENDA"):
        if lojas.item_e_do_documento("VENDA_PRODUTO", r[codigo], r[venda], r[do_item], r[da_venda]):
            yield r


def ler_lista_de_vendas(caminho: str) -> set[int]:
    """Ids de venda: o CSV do conferir-carga (coluna 'transacao') ou um id por linha."""
    linhas = Path(caminho).read_text(encoding="utf-8").splitlines()
    if linhas and "transacao" in linhas[0]:
        cab = linhas[0].split(";")
        i = cab.index("transacao")
        return {int(x.split(";")[i]) for x in linhas[1:] if x.strip()}
    return {int(x) for x in linhas if x.strip()}


def imprimir_antes_depois(lookup, antes, antigas, depois, qtd_antes, qtd_depois, out, biz, ts) -> None:
    """Antes -> depois das vendas do arquivo (dry-run). Linha e valor contam só item ligado a produto;
    item só texto não entra no valor nem no estoque."""
    linhas_a = sum(v[0] for v in antes.values())
    valor_a = sum(v[1] for v in antes.values())
    linhas_d = valor_d = texto = 0
    arq = out / f"antes-depois-venda-itens-biz{biz}-{ts}.csv"
    with arq.open("w", encoding="utf-8", newline="") as f:
        f.write("transacao;numero;linhas_antes;linhas_depois;itens_so_texto;valor_antes;valor_depois\n")
        for numero, tid in sorted(lookup.items(), key=lambda x: x[1]):
            a = antes.get(tid, [0, 0.0])
            sai = antigas.get(tid, [0, 0.0])
            d = depois.get(tid, [0, 0.0, 0])
            ld = a[0] - sai[0] + d[0]
            vd = a[1] - sai[1] + d[1]
            linhas_d += ld
            valor_d += vd
            texto += d[2]
            f.write(f"{tid};{numero};{a[0]};{ld};{d[2]};{a[1]:.2f};{vd:.2f}\n")
    produtos = set(qtd_antes) | set(qtd_depois)
    mudam = [p for p in produtos if round(qtd_antes.get(p, 0.0) - qtd_depois.get(p, 0.0), 4) != 0]
    print("\n== Antes -> depois (dry-run) ==")
    print(f"  Linhas de item           : {linhas_a} -> {linhas_d}")
    print(f"  Valor dos itens          : {valor_a:.2f} -> {valor_d:.2f}")
    print(f"  Itens só texto novos     : {texto}")
    print(f"  Produtos com quantidade vendida diferente: {len(mudam)} de {len(produtos)}"
          f" (soma {sum(qtd_antes.values()):.4f} -> {sum(qtd_depois.values()):.4f})")
    print(f"  Lista por venda          : {arq}")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--alias", default="-", help="alias do Delphi; dispensável com --path-override")
    parser.add_argument("--path-override", help="caminho do .FDB quando a máquina não tem o alias")
    parser.add_argument("--codempresa", type=int, default=None,
                        help="só os itens das vendas desta CODEMPRESA do Delphi (a do item vem vazia)")
    parser.add_argument("--lojas", type=mapa_de_lojas, help=AJUDA_LOJAS)
    parser.add_argument("--target-business", type=int, required=True)
    parser.add_argument("--target", choices=["dry-run", "local", "prod"], default="dry-run")
    parser.add_argument("--start-date", help="VENDA.DT_EMISSAO >= YYYY-MM-DD")
    parser.add_argument("--end-date", help="VENDA.DT_EMISSAO <= YYYY-MM-DD")
    parser.add_argument("--limit", type=int, default=0)
    parser.add_argument("--mysql-host", default=os.environ.get("MYSQL_HOST", "127.0.0.1"))
    parser.add_argument("--mysql-port", type=int, default=int(os.environ.get("MYSQL_PORT", "3306")))
    parser.add_argument("--mysql-user", default=os.environ.get("MYSQL_USER", "root"))
    parser.add_argument("--mysql-password", default=os.environ.get("MYSQL_PASSWORD", ""))
    parser.add_argument("--mysql-database", default=os.environ.get("MYSQL_DATABASE", "oimpresso"))
    parser.add_argument("--firebird-password", default=os.environ.get("FIREBIRD_PASSWORD", "masterkey"))
    parser.add_argument("--confirm", action="store_true")
    parser.add_argument("--so-vendas-sem-itens", action="store_true",
                        help="só preenche vendas que estão sem nenhum item; as outras nem são visitadas "
                             "(nada é apagado nem regravado nelas). Lê o banco também no dry-run.")
    parser.add_argument("--so-vendas-do-arquivo", metavar="ARQUIVO",
                        help="só regrava as vendas listadas (id da venda, um por linha, ou o CSV do "
                             "conferir-carga, coluna 'transacao'). Lê o banco também no dry-run e mostra "
                             "o antes -> depois de cada venda.")
    parser.add_argument("--output-dir", default="scripts/legacy-migration/output")
    args = parser.parse_args()
    vendas_do_arquivo = ler_lista_de_vendas(args.so_vendas_do_arquivo) if args.so_vendas_do_arquivo else None
    filtro = args.so_vendas_sem_itens or vendas_do_arquivo is not None

    if args.target == "prod" and not args.confirm:
        print("[ERRO] --target prod requer --confirm", file=sys.stderr)
        return 2
    if args.alias == "-" and not args.path_override:
        parser.error("informe --alias ou --path-override")

    print(f"== Importer VENDA_PRODUTO → transaction_sell_lines v{IMPORTER_VERSION} ==")
    print(f"  Alias Firebird   : {args.alias}")
    print(f"  business_id alvo : {args.target_business}")
    print(f"  Target MySQL     : {args.target}")
    if args.codempresa is not None:
        print(f"  CODEMPRESA Delphi: {args.codempresa} (pela empresa da venda)")
    if args.start_date or args.end_date:
        print(f"  Filtro VENDA.DT_EMISSAO: [{args.start_date or '-inf'} .. {args.end_date or '+inf'}]")

    try:
        lojas = lojas_da_carga(args, pymysql)
    except LojaRecusada as e:
        print(f"[ERRO] {e}. Nada gravado.", file=sys.stderr)
        return 2

    stats = {
        "lidos": 0, "inserts": 0, "skipped_no_transaction": 0,
        "skipped_no_product": 0, "transactions_processadas": 0, "errors": 0,
        "atualizados": 0, "historico_texto": 0, "antigas_removidas": 0,
        "medidas": 0, "medidas_por_peca": 0, "medidas_nao_conferem": 0, "quantidade_zero": 0, "fora_do_filtro": 0,
    }
    sem_venda: list[str] = []  # amostra de CODVENDA sem venda importada, para o relatório

    if args.target == "dry-run" and not filtro:
        print("\n[Dry-run — não abre MySQL; mede só pelo Firebird, como se toda venda fosse importada]")

    with firebird_connect(args.alias, password_override=args.firebird_password, path_override=args.path_override) as fb_con:
        lojas.ler_repetidos(fb_con, "VENDA")
        # Lookups MySQL (pre-load CODVENDA→transaction_id + CODPRODUTO→(product_id, variation_id))
        transaction_lookup: dict[str, int] = {}
        product_lookup: dict[str, tuple[int, int]] = {}

        antes: dict[int, list] = {}  # venda -> [linhas, valor] hoje no banco (só com --so-vendas-do-arquivo)
        antigas: dict[int, list] = {}  # venda -> [linhas, valor] sem código do Delphi, que saem
        codificadas: dict[tuple, float] = {}  # (venda, código do item) -> valor da linha que seria atualizada
        qtd_antes: dict[int, float] = {}  # produto -> quantidade vendida nas linhas que saem ou são atualizadas
        qtd_depois: dict[int, float] = {}
        depois: dict[int, list] = {}  # venda -> [linhas, valor, só texto] depois da carga
        if args.target in ("local", "prod") or filtro:
            if pymysql is None:
                print("[ERRO] pymysql não instalado", file=sys.stderr)
                return 3
            tmp_con = pymysql.connect(
                host=args.mysql_host, port=args.mysql_port,
                user=args.mysql_user, password=args.mysql_password,
                database=args.mysql_database, charset="utf8mb4",
                cursorclass=pymysql.cursors.DictCursor,
            )
            try:
                with tmp_con.cursor() as cur:
                    so_vazias = (
                        " AND NOT EXISTS (SELECT 1 FROM transaction_sell_lines l WHERE l.transaction_id = transactions.id)"
                        if args.so_vendas_sem_itens else ""
                    )
                    cur.execute(
                        # Só venda: compra com o mesmo número não pode receber item de venda.
                        f"SELECT id, ref_no{', location_id' if lojas else ''} FROM transactions "
                        "WHERE business_id=%s AND ref_no IS NOT NULL AND type='sell'" + so_vazias,
                        (args.target_business,),
                    )
                    for r in cur.fetchall():
                        if vendas_do_arquivo is not None and int(r["id"]) not in vendas_do_arquivo:
                            continue
                        ref = lojas.chave(r["ref_no"], r.get("location_id"))
                        transaction_lookup[ref] = int(r["id"])
                    if vendas_do_arquivo is not None:
                        alvo = set(transaction_lookup.values())
                        cur.execute(
                            "SELECT l.transaction_id, l.legacy_codigo, l.product_id, l.quantity, l.unit_price_inc_tax "
                            "FROM transaction_sell_lines l JOIN transactions t ON t.id = l.transaction_id "
                            "WHERE t.business_id=%s AND t.type='sell'",
                            (args.target_business,),
                        )
                        for r in cur.fetchall():
                            tid = int(r["transaction_id"])
                            if tid not in alvo:
                                continue
                            valor = normalize_decimal(r["quantity"]) * normalize_decimal(r["unit_price_inc_tax"])
                            a = antes.setdefault(tid, [0, 0.0])
                            a[0] += 1
                            a[1] += valor
                            if r["legacy_codigo"] is None:
                                v = antigas.setdefault(tid, [0, 0.0])
                                v[0] += 1
                                v[1] += valor
                                pid = int(r["product_id"])
                                qtd_antes[pid] = qtd_antes.get(pid, 0.0) + normalize_decimal(r["quantity"])
                            else:
                                codificadas[(tid, str(r["legacy_codigo"]))] = valor
                    # Products + 1 variation default por product
                    cur.execute(
                        "SELECT p.id AS product_id, p.sku, v.id AS variation_id "
                        "FROM products p "
                        "LEFT JOIN variations v ON v.product_id = p.id "
                        "WHERE p.business_id=%s",
                        (args.target_business,),
                    )
                    for r in cur.fetchall():
                        sku = str(r["sku"] or "").strip()
                        if sku and r["variation_id"]:
                            # Primeira variation por product (default)
                            if sku not in product_lookup:
                                product_lookup[sku] = (int(r["product_id"]), int(r["variation_id"]))
                    # Regra 5: código trocado no Delphi, com a troca registrada, aponta para o produto novo.
                    try:
                        cur.execute(
                            "SELECT a.codigo, a.product_id, MIN(v.id) AS variation_id "
                            "FROM product_codigos_anteriores a "
                            "JOIN variations v ON v.product_id = a.product_id "
                            "WHERE a.business_id=%s GROUP BY a.codigo, a.product_id",
                            (args.target_business,),
                        )
                        for r in cur.fetchall():
                            antigo = str(r["codigo"] or "").strip()
                            if antigo and antigo not in product_lookup:
                                product_lookup[antigo] = (int(r["product_id"]), int(r["variation_id"]))
                    except Exception as e:  # tabela ainda não migrada: segue sem as trocas
                        print(f"[AVISO] trocas de código não lidas: {e}", flush=True)
            finally:
                tmp_con.close()
            print(f"[Transactions lookup] {len(transaction_lookup)} entries")
            print(f"[Products+Variation lookup] {len(product_lookup)} entries")

        # Query VENDA_PRODUTO JOIN VENDA pra filtro de data
        where_parts = []
        params: list = []
        if args.start_date:
            where_parts.append("V.DT_EMISSAO >= ?")
            params.append(args.start_date)
        if args.end_date:
            where_parts.append("V.DT_EMISSAO <= ?")
            params.append(args.end_date + " 23:59:59")
        if args.codempresa is not None:
            # VENDA_PRODUTO.CODEMPRESA vem vazia: a empresa do item é a da venda.
            where_parts.append("V.CODEMPRESA = ?")
            params.append(args.codempresa)
        where_clause = ("WHERE " + " AND ".join(where_parts)) if where_parts else ""

        first_clause = f"FIRST {args.limit}" if args.limit > 0 else ""
        # Adapter: detecta colunas reais de VENDA_PRODUTO (versões variam — PRODUTO
        # desnormalizado às vezes ausente em Martinho v1404; VALOR_PRAZO opcional)
        vp_cols_existentes = set()
        try:
            adapter_cur = fb_con.cursor()
            adapter_cur.execute("SELECT FIRST 1 * FROM VENDA_PRODUTO")
            vp_cols_existentes = {d[0] for d in adapter_cur.description or []}
            adapter_cur.close()
        except Exception:
            pass

        # Cols canônicas que tentamos pegar — substitui por NULL quando ausente
        wanted = ["CODIGO", "CODVENDA", "CODPRODUTO", "PRODUTO", "QUANT", "VALOR",
                  "VALOR_PRAZO", "ACRESCIMO_DESCONTO", "UNIDADE",
                  "VICMS", "VICMSST", "IPI_VIPI", "LARG", "COMP", "QTDADEPECA"]
        select_parts = []
        for c in wanted:
            if not vp_cols_existentes or c in vp_cols_existentes:
                select_parts.append(f"VP.{c}")
            else:
                select_parts.append(f"CAST(NULL AS VARCHAR(1)) AS {c}")
        if lojas:
            do_item = "VP.CODEMPRESA" if "CODEMPRESA" in vp_cols_existentes else "CAST(NULL AS VARCHAR(1))"
            select_parts += ["V.CODEMPRESA AS EMPRESA_DA_VENDA", f"{do_item} AS EMPRESA_DO_ITEM"]
        select_clause = ", ".join(select_parts)
        sql = (
            f"SELECT {first_clause} {select_clause}, V.DT_EMISSAO "
            f"FROM VENDA_PRODUTO VP "
            f"INNER JOIN VENDA V ON V.CODIGO = VP.CODVENDA "
            f"{where_clause} "
            f"ORDER BY VP.CODVENDA, VP.CODIGO"
        )
        print(f"\n[Query VENDA_PRODUTO] {sql[:240]}...")

        cur = fb_con.cursor()
        cur.execute(sql, tuple(params))
        col_names = [d[0] for d in cur.description]

        linhas = itens_das_lojas(cur, col_names, lojas) if lojas else cur
        if args.target == "dry-run" and not filtro:
            prod_cur = fb_con.cursor()
            prod_cur.execute("SELECT CODIGO FROM PRODUTO")
            produtos = {str(r[0] or "").strip() for r in prod_cur.fetchall()}
            prod_cur.close()
            stats.update(medir_sem_gravar((dict(zip(col_names, r)) for r in linhas), produtos))
            linhas = ()

        con = None
        if args.target in ("local", "prod"):
            con = pymysql.connect(
                host=args.mysql_host, port=args.mysql_port,
                user=args.mysql_user, password=args.mysql_password,
                database=args.mysql_database, charset="utf8mb4",
                cursorclass=pymysql.cursors.DictCursor, autocommit=False,
            )

        try:
            # Agrupa items por venda pra fazer DELETE prévio (replace set-based)
            current_codvenda = None
            current_transaction_id = None
            already_cleared = set()
            batch_count = 0
            BATCH_SIZE = 1000

            for row_tuple in linhas:
                stats["lidos"] += 1
                if stats["lidos"] % 1000 == 0:
                    print(f"  ... lidos {stats['lidos']} · INSERTs {stats['inserts']}", flush=True)
                item = dict(zip(col_names, row_tuple))
                codvenda = str(item.get("CODVENDA") or "").strip()
                codproduto = str(item.get("CODPRODUTO") or "").strip()
                if not codvenda or not codproduto:
                    stats["skipped_no_transaction"] += 1
                    continue

                # Resolve transaction_id
                # Só pelo código exato, como o Delphi liga (VENDA.CODIGO = VENDA_PRODUTO.CODVENDA).
                # Tirar o "-N" e tentar de novo pendurava o item numa venda que não é a dele.
                tx_id = transaction_lookup.get(lojas.chave(codvenda, lojas.loja(item.get("EMPRESA_DA_VENDA"))))
                if tx_id is None and filtro:
                    stats["fora_do_filtro"] += 1  # venda fora do filtro: não é visitada
                    continue
                if tx_id is None:
                    stats["skipped_no_transaction"] += 1
                    if len(sem_venda) < 20:
                        sem_venda.append(codvenda)
                    continue

                legacy = str(item.get("CODIGO") or "").strip()
                if not legacy:
                    stats["skipped_no_transaction"] += 1
                    continue

                prod = product_lookup.get(codproduto)
                # Quantidade vem como está: zero no Delphi é zero aqui. Virar 1 inventava uma
                # unidade vendida (valor e estoque) que não houve. Só é contada no relatório.
                quantity = normalize_decimal(item.get("QUANT"))
                stats["quantidade_zero"] += 1 if quantity == 0 else 0
                unit_price = normalize_decimal(item.get("VALOR"))
                # item_tax simplificado: somatório dos impostos do item / quantidade
                item_tax = (
                    normalize_decimal(item.get("VICMS"))
                    + normalize_decimal(item.get("VICMSST"))
                    + normalize_decimal(item.get("IPI_VIPI"))
                ) / max(quantity, 1)
                medidas, nao_conferiu = medidas_do_item(item, quantity) if prod else (None, False)
                if nao_conferiu:
                    stats["medidas_nao_conferem"] += 1

                if args.target == "dry-run":
                    d = depois.setdefault(tx_id, [0, 0.0, 0])
                    if prod is None:
                        stats["historico_texto"] += 1
                        d[2] += 1
                    else:
                        stats["inserts"] += 1
                        stats["medidas"] += 1 if medidas else 0
                        stats["medidas_por_peca"] += 1 if medidas and medidas.get("por_peca") else 0
                        d[0] += 1
                        d[1] += quantity * (unit_price + item_tax)
                        qtd_depois[prod[0]] = qtd_depois.get(prod[0], 0.0) + quantity
                        if (tx_id, legacy) in codificadas:  # atualizada no lugar, não somada de novo
                            v = codificadas.pop((tx_id, legacy))
                            a = antigas.setdefault(tx_id, [0, 0.0])
                            a[0] += 1
                            a[1] += v
                    continue

                assert con is not None
                with con.cursor() as wcur:
                    if tx_id not in already_cleared:
                        # Cargas antigas (antes da v0.2) não guardavam o código do item: saem e
                        # voltam com ele. As da v0.2 em diante são atualizadas no lugar, abaixo.
                        wcur.execute(
                            "DELETE FROM transaction_sell_lines WHERE transaction_id=%s AND legacy_codigo IS NULL",
                            (tx_id,),
                        )
                        stats["antigas_removidas"] += max(0, wcur.rowcount)
                        already_cleared.add(tx_id)
                        stats["transactions_processadas"] += 1

                    if prod is None:
                        # Regra 5 (2A): produto que não existe mais fica só como texto.
                        descricao = str(item.get("PRODUTO") or "").strip() or codproduto
                        unidade = str(item.get("UNIDADE") or "").strip() or None
                        wcur.execute(
                            "SELECT id FROM itens_historico_texto WHERE transaction_id=%s AND legacy_codigo=%s",
                            (tx_id, legacy),
                        )
                        existente = wcur.fetchone()
                        if existente:
                            wcur.execute(
                                "UPDATE itens_historico_texto SET codigo_produto=%s, descricao=%s, "
                                "quantidade=%s, unidade=%s, valor_unitario=%s, updated_at=NOW() WHERE id=%s",
                                (codproduto, descricao[:255], quantity, unidade, unit_price, existente["id"]),
                            )
                        else:
                            wcur.execute(
                                "INSERT INTO itens_historico_texto (business_id, transaction_id, legacy_codigo, "
                                "codigo_produto, descricao, quantidade, unidade, valor_unitario, created_at, updated_at) "
                                "VALUES (%s, %s, %s, %s, %s, %s, %s, %s, NOW(), NOW())",
                                (args.target_business, tx_id, legacy, codproduto, descricao[:255],
                                 quantity, unidade, unit_price),
                            )
                        stats["historico_texto"] += 1
                    else:
                        product_id, variation_id = prod
                        # O produto voltou a existir (troca registrada depois): sai do histórico.
                        wcur.execute(
                            "DELETE FROM itens_historico_texto WHERE transaction_id=%s AND legacy_codigo=%s",
                            (tx_id, legacy),
                        )
                        wcur.execute(
                            "SELECT id FROM transaction_sell_lines WHERE transaction_id=%s AND legacy_codigo=%s",
                            (tx_id, legacy),
                        )
                        existente = wcur.fetchone()
                        if existente:
                            linha_id = int(existente["id"])
                            wcur.execute(
                                "UPDATE transaction_sell_lines SET product_id=%s, variation_id=%s, quantity=%s, "
                                "unit_price=%s, unit_price_inc_tax=%s, item_tax=%s, updated_at=NOW() WHERE id=%s",
                                (product_id, variation_id, quantity, unit_price,
                                 unit_price + item_tax, item_tax, linha_id),
                            )
                            stats["atualizados"] += 1
                        else:
                            wcur.execute(
                                "INSERT INTO transaction_sell_lines "
                                "(transaction_id, product_id, variation_id, quantity, "
                                " unit_price, unit_price_inc_tax, item_tax, legacy_codigo, created_at, updated_at) "
                                "VALUES (%s, %s, %s, %s, %s, %s, %s, %s, NOW(), NOW())",
                                (tx_id, product_id, variation_id, quantity,
                                 unit_price, unit_price + item_tax, item_tax, legacy),
                            )
                            linha_id = int(wcur.lastrowid)
                            stats["inserts"] += 1

                        if medidas:
                            wcur.execute(
                                "SELECT id FROM sell_line_producao WHERE transaction_sell_line_id=%s",
                                (linha_id,),
                            )
                            existente = wcur.fetchone()
                            valores = (medidas["pecas"], medidas["altura"], medidas["largura"], medidas["area"])
                            if existente:
                                wcur.execute(
                                    "UPDATE sell_line_producao SET pecas=%s, altura=%s, largura=%s, area=%s, "
                                    "updated_at=NOW() WHERE id=%s",
                                    (*valores, existente["id"]),
                                )
                            else:
                                wcur.execute(
                                    "INSERT INTO sell_line_producao (business_id, transaction_id, "
                                    "transaction_sell_line_id, pecas, altura, largura, area, created_at, updated_at) "
                                    "VALUES (%s, %s, %s, %s, %s, %s, %s, NOW(), NOW())",
                                    (args.target_business, tx_id, linha_id, *valores),
                                )
                            stats["medidas"] += 1
                            stats["medidas_por_peca"] += 1 if medidas.get("por_peca") else 0

                batch_count += 1
                if batch_count >= BATCH_SIZE:
                    # Retry on deadlock (MySQL 1213)
                    for attempt in range(3):
                        try:
                            con.commit()
                            break
                        except pymysql.err.OperationalError as e:
                            if e.args[0] == 1213 and attempt < 2:
                                print(f"  [deadlock retry {attempt+1}/3]", flush=True)
                                import time; time.sleep(0.5 * (attempt + 1))
                                continue
                            raise
                    print(f"  [batch commit] lidos={stats['lidos']} inserts={stats['inserts']} transactions_clr={stats['transactions_processadas']}", flush=True)
                    batch_count = 0

            if con:
                con.commit()
                print("[OK] Commit MySQL final", flush=True)
        except Exception as e:
            if con:
                con.rollback()
                print(f"\n[ERRO] Rollback: {e}", file=sys.stderr)
            stats["errors"] += 1
            raise
        finally:
            cur.close()
            if con:
                con.close()

    lojas.relatar(stats, args.output_dir, "venda-itens", args.target_business)
    out = Path(args.output_dir)
    out.mkdir(parents=True, exist_ok=True)
    ts = datetime.now().strftime("%Y%m%d-%H%M%S")
    audit_path = out / f"audit-venda-itens-biz{args.target_business}-{ts}.json"
    audit_path.write_text(
        json.dumps({
            "importer_version": IMPORTER_VERSION,
            "business_id": args.target_business,
            "target": args.target,
            "filter": {"start_date": args.start_date, "end_date": args.end_date},
            "stats": stats,
        }, ensure_ascii=False, indent=2, default=str),
        encoding="utf-8",
    )
    print(f"\n[Audit JSON] {audit_path}")

    print("\n== Relatório ==")
    print(f"  Lidos                    : {stats['lidos']}")
    print(f"  Transactions processadas : {stats['transactions_processadas']}")
    print(f"  Items INSERT             : {stats['inserts']}")
    print(f"  Skipped (sem transaction): {stats['skipped_no_transaction']}"
          + (f" (ex.: {', '.join(sem_venda)})" if sem_venda else ""))
    print(f"  Items atualizados        : {stats['atualizados']}")
    print(f"  Cargas antigas removidas : {stats['antigas_removidas']}")
    print(f"  Só texto (sem produto)   : {stats['historico_texto']}")
    print(f"  Medidas gravadas         : {stats['medidas']}")
    print(f"  Delas, de item por peça  : {stats['medidas_por_peca']}")
    print(f"  Medidas que não conferem : {stats['medidas_nao_conferem']}")
    print(f"  Quantidade zero (como está): {stats['quantidade_zero']}")
    if args.so_vendas_sem_itens:
        print(f"  Vendas sem itens no alvo  : {len(transaction_lookup)}")
        print(f"  Fora do filtro (já têm itens): {stats['fora_do_filtro']}")
    if vendas_do_arquivo is not None:
        print(f"  Vendas do arquivo        : {len(vendas_do_arquivo)} (achadas no alvo: {len(transaction_lookup)})")
        print(f"  Fora do filtro           : {stats['fora_do_filtro']}")
        if args.target == "dry-run":
            imprimir_antes_depois(transaction_lookup, antes, antigas, depois, qtd_antes, qtd_depois, out,
                                  args.target_business, ts)
    print(f"  Errors                   : {stats['errors']}")
    if args.target == "dry-run" and not filtro:
        print("\n== Medição sem gravar (só Firebird) ==")
        print(f"  Itens lidos                  : {stats['lidos']}")
        print(f"  Vendas com produto repetido  : {stats.get('repetidos_vendas', 0)}"
              f" ({stats.get('repetidos_pares', 0)} pares venda+produto, {stats.get('repetidos_linhas', 0)} linhas)")
        print(f"  Itens que virariam linha     : {stats['inserts']}")
        print(f"  Itens só texto (sem produto) : {stats['historico_texto']}"
              f" ({stats.get('produtos_sem_cadastro', 0)} produtos fora do cadastro)")
        print(f"  Itens sem código de produto  : {stats.get('sem_codigo_produto', 0)}")
        print(f"  Itens sem código do item     : {stats.get('sem_codigo_item', 0)}")
        print(f"  Medidas que seriam gravadas  : {stats['medidas']}")
        print(f"  Delas, de item por peça      : {stats.get('medidas_por_peca', 0)}")
        print(f"  Medidas que não conferem     : {stats['medidas_nao_conferem']}"
              f" (por peça UN/PC: {stats.get('nao_conferem_peca', 0)} · M2: {stats.get('nao_conferem_m2', 0)}"
              f" · outra unidade: {stats.get('nao_conferem_outra', 0)})")
    print(f"[OK] VENDA_PRODUTO concluido (v{IMPORTER_VERSION}, target={args.target})")
    return 0


if __name__ == "__main__":
    sys.exit(main())
