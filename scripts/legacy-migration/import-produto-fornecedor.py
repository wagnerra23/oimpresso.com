"""
Importer PRODUTO_FORNECEDOR → compras_produto_fornecedor, mais o aviso de unidade de compra.

Com o vínculo gravado, a próxima nota do mesmo fornecedor já encontra o produto pelo código dele.
  - PESSOAS.CNPJCPF (do fornecedor)            → cnpj_fornecedor (só dígitos)
  - CODFABRICA_ORIGINAL, ou CODFABRICA         → codigo_fornecedor (é o código que vem no XML)
  - CODPRODUTO → products.officeimpresso_codigo → variation_id

Mesmo fornecedor e mesmo código em mais de um produto: vale o ativo, se só um estiver ativo (é o
que o Delphi faz ao ler a nota, DataModule.pas SQLProdutoBuscaPeloCodFabrica). Senão não dá para
saber qual é o certo: não grava, e cada produto recebe o aviso `codigo_fornecedor_repetido`.

Unidade de compra: o oimpresso não tem esse campo no produto. UN_PADRAO_COMPRA diferente da
unidade de estoque vira o aviso `unidade_compra_diferente`. QUANT_COMPRA NÃO é fator de conversão:
é a quantidade da última compra. Usá-la como fator multiplicaria o estoque.

Rodar DEPOIS de import-produtos.py. Vínculo e aviso que já existem ficam como estão.
Multi-tenant Tier 0 (ADR 0093).

Uso:
    python import-produto-fornecedor.py --alias X --target-business N            # só conta
    python import-produto-fornecedor.py --alias X --target-business N --target local
"""

from __future__ import annotations

import argparse
import os
import sys
from pathlib import Path

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    sys.stderr.reconfigure(encoding="utf-8", errors="replace")

sys.path.insert(0, str(Path(__file__).parent))

from lib.firebird_reader import firebird_connect  # noqa: E402

try:
    import pymysql
    import pymysql.cursors
except ImportError:
    pymysql = None  # type: ignore


def txt(raw) -> str:
    return str(raw if raw is not None else "").strip()


def colunas(con, tabela: str) -> set[str]:
    cur = con.cursor()
    try:
        cur.execute(f"SELECT FIRST 1 * FROM {tabela}")
        return {d[0] for d in cur.description or []}
    finally:
        cur.close()


def ler_vinculos(fb_con, stats: dict) -> tuple[dict, dict]:
    """Devolve ({(documento, código): produto}, {produto: detalhe do código repetido})."""
    cols = colunas(fb_con, "PRODUTO_FORNECEDOR")
    # A coluna mudou de nome entre versões do Delphi.
    pessoa = next(c for c in ("PESSOA_RESPONSAVEL_CODIGO", "PESSOA_FORNECEDOR_CODIGO") if c in cols)
    opcional = [c if c in cols else "NULL" for c in ("CODFABRICA_ORIGINAL", "CODFABRICA", "ATIVO")]
    cur = fb_con.cursor()
    cur.execute("SELECT CODIGO, CNPJCPF FROM PESSOAS")
    documentos = {txt(c): "".join(ch for ch in txt(d) if ch.isdigit()) for c, d in cur.fetchall()}
    cur.execute("SELECT CODIGO FROM PRODUTO WHERE ATIVO = 'S'")
    ativos = {txt(r[0]) for r in cur.fetchall()}
    cur.execute(f"SELECT CODPRODUTO, {pessoa}, {', '.join(opcional)} FROM PRODUTO_FORNECEDOR")
    # O índice único do MySQL não diferencia maiúsculas; aqui também não.
    grupos: dict[tuple[str, str], dict] = {}
    for produto, fornecedor, original, fabrica, ativo in cur.fetchall():
        stats["lidos"] += 1
        codigo, documento = txt(original) or txt(fabrica), documentos.get(txt(fornecedor), "")
        if txt(ativo).upper() == "N":
            stats["inativos"] += 1
        elif not codigo or len(codigo) > 60:
            stats["sem_codigo"] += 1
        elif len(documento) not in (11, 14):
            stats["sem_documento"] += 1
        else:
            g = grupos.setdefault((documento, codigo.upper()), {"codigo": codigo, "produtos": set()})
            g["produtos"].add(txt(produto))
    cur.close()
    vinculos, repetidos = {}, {}
    for (documento, _), g in grupos.items():
        candidatos = g["produtos"] if len(g["produtos"]) == 1 else g["produtos"] & ativos
        if len(candidatos) == 1:
            vinculos[(documento, g["codigo"])] = next(iter(candidatos))
            continue
        stats["codigos_repetidos"] += 1
        for p in g["produtos"]:
            repetidos.setdefault(p, f"Código {g['codigo']} do fornecedor está em {len(g['produtos'])} produtos")
    return vinculos, repetidos


def ler_unidades_de_compra(fb_con) -> dict[str, str]:
    if "UN_PADRAO_COMPRA" not in colunas(fb_con, "PRODUTO"):
        return {}
    cur = fb_con.cursor()
    cur.execute("SELECT CODIGO, UNIDADE, UN_PADRAO_COMPRA FROM PRODUTO")
    linhas = cur.fetchall()
    cur.close()
    return {txt(c): f"Compra em {txt(compra)}; estoque em {txt(un) or '(sem unidade)'}"
            for c, un, compra in linhas if txt(compra) and txt(compra) != txt(un)}


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--alias", required=True)
    p.add_argument("--target-business", type=int, required=True)
    p.add_argument("--target", choices=["dry-run", "local", "prod"], default="dry-run")
    p.add_argument("--created-by", type=int, default=int(os.environ.get("CREATED_BY", "1")))
    p.add_argument("--confirm", action="store_true")
    args = p.parse_args()
    if args.target == "prod" and not args.confirm:
        print("[ERRO] --target prod requer --confirm", file=sys.stderr)
        return 2

    stats = dict.fromkeys(("lidos", "inativos", "sem_codigo", "sem_documento", "codigos_repetidos",
                           "vinculos_gravados", "vinculos_ja_existiam", "avisos_gravados", "sem_produto"), 0)
    with firebird_connect(args.alias, password_override=os.environ.get("FIREBIRD_PASSWORD", "masterkey")) as fb_con:
        vinculos, repetidos = ler_vinculos(fb_con, stats)
        unidades = ler_unidades_de_compra(fb_con)
    print(f"== PRODUTO_FORNECEDOR biz={args.target_business} target={args.target} ==")
    print(f"  Vínculos sem dúvida: {len(vinculos)} · unidade de compra diferente: {len(unidades)}")

    if args.target != "dry-run":
        if pymysql is None:
            print("[ERRO] pymysql não instalado", file=sys.stderr)
            return 3
        con = pymysql.connect(
            host=os.environ.get("MYSQL_HOST", "127.0.0.1"), port=int(os.environ.get("MYSQL_PORT", "3306")),
            user=os.environ.get("MYSQL_USER", "root"), password=os.environ.get("MYSQL_PASSWORD", ""),
            database=os.environ.get("MYSQL_DATABASE", "oimpresso"), charset="utf8mb4",
            cursorclass=pymysql.cursors.DictCursor, autocommit=False)
        try:
            gravar(con, args.target_business, args.created_by, vinculos,
                   [("codigo_fornecedor_repetido", repetidos), ("unidade_compra_diferente", unidades)], stats)
            con.commit()
        except Exception:
            con.rollback()
            raise
        finally:
            con.close()
    for k, v in stats.items():
        print(f"  {k:22}: {v}")
    return 0


def gravar(con, biz: int, criado_por: int, vinculos: dict, avisos: list, stats: dict) -> None:
    with con.cursor() as cur:
        cur.execute(
            "SELECT p.id AS pid, MIN(v.id) AS vid, COALESCE(NULLIF(p.officeimpresso_codigo, ''), p.sku) AS cod "
            "FROM products p INNER JOIN variations v ON v.product_id = p.id AND v.deleted_at IS NULL "
            "WHERE p.business_id=%s AND p.deleted_at IS NULL GROUP BY p.id, p.officeimpresso_codigo, p.sku", (biz,))
        produtos = {txt(r["cod"]): (int(r["pid"]), int(r["vid"])) for r in cur.fetchall()}
        cur.execute("SELECT cnpj_fornecedor AS d, codigo_fornecedor AS c FROM compras_produto_fornecedor "
                    "WHERE business_id=%s", (biz,))
        ja = {(txt(r["d"]), txt(r["c"]).upper()) for r in cur.fetchall()}
        for (documento, codigo), produto in vinculos.items():
            if produto not in produtos:
                stats["sem_produto"] += 1
            elif (documento, codigo.upper()) in ja:
                stats["vinculos_ja_existiam"] += 1
            else:
                cur.execute(
                    "INSERT INTO compras_produto_fornecedor (business_id, cnpj_fornecedor, codigo_fornecedor, "
                    "variation_id, created_by, created_at, updated_at) VALUES (%s, %s, %s, %s, %s, NOW(), NOW())",
                    (biz, documento, codigo, produtos[produto][1], criado_por))
                stats["vinculos_gravados"] += 1
        for motivo, por_produto in avisos:
            cur.execute("SELECT product_id FROM product_conferencias WHERE business_id=%s AND motivo=%s", (biz, motivo))
            avisados = {int(r["product_id"]) for r in cur.fetchall()}
            for produto, detalhe in por_produto.items():
                if produto in produtos and produtos[produto][0] not in avisados:
                    cur.execute(
                        "INSERT INTO product_conferencias (business_id, product_id, motivo, detalhe, created_at, "
                        "updated_at) VALUES (%s, %s, %s, %s, NOW(), NOW())",
                        (biz, produtos[produto][0], motivo, detalhe[:255]))
                    stats["avisos_gravados"] += 1


if __name__ == "__main__":
    sys.exit(main())
