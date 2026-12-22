"""
Antes e depois de três cargas do WR2 (Firebird) no oimpresso (MySQL), numa tabela só — SÓ LEITURA.

  1. import-financeiro.py --so-cliente   liga cliente_id em título já migrado
  2. import-produtos.py --so-fiscal      NCM, CEST e origem do produto
  3. import-tabelas-preco.py             grupos de preço, preços e cliente ligado à tabela

Por que existe: o dry-run das duas primeiras não abre o MySQL. Ele conta o que leu do Delphi, não o
que mudaria na empresa, e sem isso não dá para aprovar (regra mestre de valor: impacto antes de
aplicar). As regras aqui são as dos próprios importadores, carregadas deles.

O MySQL abre em transação READ ONLY (o servidor recusa escrita) e o Firebird só recebe SELECT. Não há
modo de gravar: a carga aprovada roda pelo importador dela.

Terminal: só contagem. Os CSVs em output/simulacao-<biz>-<data>/ têm valores e nomes: não vão para o git.

Uso:
    python simular-cargas.py --path-override "servidor-crm:D:\\...\\BANCO.FDB" --target-business 199
"""
from __future__ import annotations

import argparse
import csv
import importlib.util
import os
import re
import sys
from collections import Counter
from datetime import date
from pathlib import Path

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

AQUI = Path(__file__).parent
sys.path.insert(0, str(AQUI))
try:
    from dotenv import load_dotenv
    load_dotenv()
except ImportError:
    pass

CAMPOS_FISCAIS = ("ncm", "cest", "origem_mercadoria")


def carregar(nome_arquivo: str):
    spec = importlib.util.spec_from_file_location(nome_arquivo.replace("-", "_")[:-3], AQUI / nome_arquivo)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)  # type: ignore[union-attr]
    return mod


def ler(con, sql: str, params=()) -> list[dict]:
    cur = con.cursor()
    cur.execute(sql, params)
    linhas = cur.fetchall()
    if linhas and not isinstance(linhas[0], dict):
        nomes = [d[0] for d in cur.description]
        linhas = [dict(zip(nomes, r)) for r in linhas]
    cur.close()
    return list(linhas)


def simular_clientes(fb, my, biz: int, imp) -> tuple[list[tuple], list[dict]]:
    contatos = {str(r["legacy_id"]): int(r["id"]) for r in ler(
        my, "SELECT id, legacy_id FROM contacts WHERE business_id=%s AND legacy_id IS NOT NULL", (biz,))}
    contatos.update(imp.cliente_por_pessoa(ler(fb, "SELECT CODIGO, CNPJCPF FROM PESSOAS"), contatos,
                                           imp._carregar_chave_legada()))
    titulos: dict[str, dict] = {}
    todos = ler(my, "SELECT id, legacy_id, tipo, status, cliente_id, deleted_at FROM fin_titulos "
                    "WHERE business_id=%s AND legacy_id IS NOT NULL ORDER BY id", (biz,))
    for t in todos:
        titulos.setdefault(str(t["legacy_id"]), t)

    cols = imp.get_existing_cols(fb, "FINANCEIRO")
    select = ", ".join(c if c in cols else f"CAST(NULL AS VARCHAR(1)) AS {c}" for c in imp.FINANCEIRO_COLS)
    financeiro = ler(fb, f"SELECT {select} FROM FINANCEIRO")
    repetidos = imp.codigos_repetidos_na_carga(financeiro)
    detalhe, motivo = [], Counter()
    for fin in financeiro:
        if not imp.entra_na_carga(fin):
            continue
        codigo, pk = str(fin["CODIGO"]).strip(), imp.legacy_id_financeiro(fin)
        acao = imp.acao_da_chave(pk in titulos, codigo in titulos, codigo in repetidos)
        if acao in ("colisao", "inserir"):
            motivo["título antigo juntou linhas (não toca)" if acao == "colisao" else "título não migrado"] += 1
            continue
        t = titulos[pk] if acao == "atualizar" else titulos[codigo]
        if t["cliente_id"] is not None or t["deleted_at"] is not None:
            continue
        cliente = contatos.get(str(fin.get("PESSOA_RESPONSAVEL_CODIGO") or "").strip())
        if cliente is None:
            motivo["cliente não cadastrado no oimpresso"] += 1
            continue
        detalhe.append({"titulo_id": t["id"], "tipo": t["tipo"], "status": t["status"],
                        "cliente_antes": "", "cliente_depois": cliente})

    vivos = [t for t in todos if t["deleted_at"] is None]
    linhas = []
    for nome, filtro in (("Títulos com cliente", lambda t: True),
                         ("  a receber em aberto", lambda t: t["tipo"] == "receber" and t["status"] in ("aberto", "parcial"))):
        antes = sum(1 for t in vivos if filtro(t) and t["cliente_id"] is not None)
        linhas.append((nome, antes, antes + sum(1 for d in detalhe if filtro(d)), sum(1 for t in vivos if filtro(t))))
    linhas += [(f"  fora: {m}", n, n, "") for m, n in sorted(motivo.items())]
    return linhas, detalhe


def simular_fiscal(fb, my, biz: int, imp) -> tuple[list[tuple], list[dict]]:
    atual = {}
    produtos = ler(my, "SELECT id, sku, ncm, cest, origem_mercadoria, is_inactive FROM products "
                       "WHERE business_id=%s ORDER BY id", (biz,))
    for p in produtos:
        atual.setdefault(str(p["sku"]).strip(), p)
    cols = imp.get_existing_cols(fb, "PRODUTO")
    onde = " WHERE ATIVO = 'S'" if "ATIVO" in cols else ""
    detalhe, fora = [], 0
    for prod in ler(fb, f"SELECT {', '.join(c for c in imp.PRODUTO_COLS if c in cols)} FROM PRODUTO{onde}"):
        data, _ = imp.map_produto(prod, biz, {}, None)
        p = atual.get(data["sku"])
        if p is None:
            fora += 1
            continue
        muda = {c: data[c] for c in CAMPOS_FISCAIS if data[c] is not None and str(data[c]) != str(p[c])}
        if muda:
            detalhe.append({"produto_id": p["id"], "sku": data["sku"],
                            **{f"{c}_antes": p[c] for c in CAMPOS_FISCAIS},
                            **{f"{c}_depois": muda.get(c, p[c]) for c in CAMPOS_FISCAIS}})
    depois = {d["produto_id"]: d for d in detalhe}
    linhas = []
    for nome, campo, valido in (("Produtos com NCM válido", "ncm", imp.ncm_valido),
                                ("Produtos com CEST", "cest", imp.cest_valido),
                                ("Produtos com origem", "origem_mercadoria", lambda v: v is not None)):
        linhas.append((nome, sum(1 for p in produtos if valido(p[campo])),
                       sum(1 for p in produtos if valido(depois.get(p["id"], {}).get(f"{campo}_depois", p[campo]))),
                       len(produtos)))
    if fora:
        linhas.append(("  fora: produto do Delphi sem par no oimpresso", fora, fora, ""))
    return linhas, detalhe


def simular_tabelas(fb, my, biz: int, imp, chave_legada) -> tuple[list[tuple], list[dict], list[dict]]:
    """Espelha import-tabelas-preco.py: tabela ativa, linha com %, cliente ativo casado pelo documento."""
    tabelas = {str(r["CODIGO"]): imp.norm(r["DESCRICAO"], 191) or f"Tabela {r['CODIGO']}"
               for r in ler(fb, "SELECT CODIGO, DESCRICAO FROM PRODUTO_TABELA WHERE ATIVO='S' ORDER BY CODIGO")}
    grupos = {r["name"].upper(): r["id"] for r in ler(
        my, "SELECT id, name FROM selling_price_groups WHERE business_id=%s AND deleted_at IS NULL", (biz,))}
    grupos_cli = {r["name"].upper(): r["id"] for r in ler(
        my, "SELECT id, name FROM customer_groups WHERE business_id=%s", (biz,))}
    base = {str(r["sku"]).strip(): r for r in ler(
        my, "SELECT p.sku, v.id AS vid, v.sell_price_inc_tax AS preco FROM products p "
            "JOIN variations v ON v.product_id=p.id WHERE p.business_id=%s", (biz,)) if r["sku"]}
    # Chave (variação, NOME do grupo): duas tabelas do Delphi com o mesmo nome caem no mesmo grupo.
    precos = {(r["variation_id"], r["name"].upper()): r for r in ler(
        my, "SELECT g.variation_id, g.price_inc_tax, g.price_type, s.name FROM variation_group_prices g "
            "JOIN selling_price_groups s ON s.id=g.price_group_id WHERE s.business_id=%s AND s.deleted_at IS NULL", (biz,))}
    final = set(precos)
    det_precos, motivo, divergentes = [], Counter(), 0
    for r in ler(fb, imp.SQL_PRECOS):
        nome, sku = tabelas.get(str(r["CODPRODUTO_TABELA"])), str(r["CODPRODUTO"]).strip()
        if nome is None or sku not in base:
            motivo["tabela inativa ou produto fora do oimpresso"] += 1
            continue
        p = base[sku]
        regra = (r["VALOR"], r["PERC_DESCONTO"], r["PERC_ACRESCIMO"], r["TEM_MARGEM_FIXA_CONTIBUICAO"])
        acao, tipo, preco, porque = imp.classificar(*regra)
        chave = (p["vid"], nome.upper())
        final.discard(chave)  # a carga apaga a linha antiga antes de regravar
        if acao != "gravar":
            motivo["sem %, vale o preço base" if acao == "sem_tabela" else f"decisão [W]: {porque}"] += 1
            if chave not in precos:
                continue  # sem preço antes nem depois; com preço antigo, ele volta ao base e aparece abaixo
        else:
            final.add(chave)
        # Dois caminhos: a conta do Delphi e a conta do oimpresso sobre o preço base do oimpresso.
        delphi, oimpresso = (round(imp.preco_delphi(p["preco"], *regra), 2),
                             round(imp.preco_oimpresso(p["preco"], tipo, preco), 2))
        divergentes += acao == "gravar" and abs(delphi - oimpresso) > 0.005
        velho = precos.get(chave)
        det_precos.append({"tabela": nome, "sku": sku, "tipo": tipo or "preço base", "confere_delphi": delphi,
                           "cobrado_antes": round(imp.preco_oimpresso(
                               p["preco"], *((velho["price_type"], velho["price_inc_tax"]) if velho else (None, None))), 2),
                           "cobrado_depois": oimpresso})

    contatos = ler(my, "SELECT id, tax_number, legacy_id, customer_group_id FROM contacts "
                       "WHERE business_id=%s AND deleted_at IS NULL", (biz,))
    legados = {str(c["legacy_id"]) for c in contatos if c["legacy_id"]}
    por_doc, sem_doc = {}, Counter()
    for r in ler(fb, "SELECT CODIGO, CNPJCPF, CODPRODUTO_TABELA FROM PESSOAS "
                     "WHERE ATIVO='S' AND CODPRODUTO_TABELA IS NOT NULL"):
        nome, doc = tabelas.get(str(r["CODPRODUTO_TABELA"])), re.sub(r"\D", "", r["CNPJCPF"] or "")
        if nome and doc:
            por_doc[doc] = nome
        elif nome:
            try:
                cadastrado = chave_legada(r)[0] in legados
            except ValueError:
                cadastrado = False
            sem_doc["cadastrado" if cadastrado else "não cadastrado"] += 1
    det_cli, achados = [], set()
    for c in contatos:
        doc = re.sub(r"\D", "", c["tax_number"] or "")
        if doc in por_doc:
            achados.add(doc)
            nome = por_doc[doc]
            if c["customer_group_id"] is None or c["customer_group_id"] != grupos_cli.get(nome.upper()):
                det_cli.append({"contato_id": c["id"], "grupo_antes": c["customer_group_id"], "tabela_depois": nome})

    nomes = {n.upper() for n in tabelas.values()}
    com_grupo = sum(1 for c in contatos if c["customer_group_id"] is not None)
    linhas = [
        ("Tabelas de preço", len(grupos), len(set(grupos) | nomes), ""),
        ("Preços de produto em tabela", len(precos), len(final), ""),
        ("  preços cobrados que mudam", 0, sum(1 for d in det_precos if abs(d["cobrado_antes"] - d["cobrado_depois"]) > 0.005), len(det_precos)),
        ("  conta do Delphi diferente da do oimpresso", divergentes, divergentes, ""),
        *[(f"  fora: {m}", n, n, "") for m, n in sorted(motivo.items())],
        ("Clientes ligados a uma tabela", com_grupo, com_grupo + sum(1 for d in det_cli if d["grupo_antes"] is None), len(contatos)),
        ("  clientes que trocam de tabela", 0, sum(1 for d in det_cli if d["grupo_antes"] is not None), ""),
    ]
    faltam = len(set(por_doc) - achados) + sem_doc["não cadastrado"]
    if faltam:
        linhas.append(("  fora: tem tabela no Delphi e não está cadastrado", faltam, faltam, ""))
    if sem_doc["cadastrado"]:
        n = sem_doc["cadastrado"]
        linhas.append(("  fora: cadastrado sem CPF/CNPJ (fica no preço base)", n, n, ""))
    return linhas, det_precos, det_cli


def gravar_csv(pasta: Path, nome: str, linhas: list[dict]) -> None:
    if linhas:
        with (pasta / nome).open("w", encoding="utf-8", newline="") as f:
            w = csv.DictWriter(f, fieldnames=list(linhas[0]))
            w.writeheader()
            w.writerows(linhas)


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("--alias", default="-", help="apelido do banco no Delphi (dispensável com --path-override)")
    p.add_argument("--path-override", help="caminho do .FDB quando a máquina não tem o apelido")
    p.add_argument("--target-business", type=int, required=True)
    p.add_argument("--mysql-host", default=os.environ.get("MYSQL_HOST", "127.0.0.1"))
    p.add_argument("--mysql-port", type=int, default=int(os.environ.get("MYSQL_PORT", "3306")))
    p.add_argument("--mysql-user", default=os.environ.get("MYSQL_USER", "root"))
    p.add_argument("--mysql-password", default=os.environ.get("MYSQL_PASSWORD", ""))
    p.add_argument("--mysql-database", default=os.environ.get("MYSQL_DATABASE", "oimpresso"))
    p.add_argument("--firebird-password", default=os.environ.get("FIREBIRD_PASSWORD", "masterkey"))
    p.add_argument("--output-dir", default=str(AQUI / "output"))
    a = p.parse_args()
    if a.alias == "-" and not a.path_override:
        p.error("informe --alias ou --path-override")

    import pymysql
    import pymysql.cursors
    from lib.firebird_reader import firebird_connect

    fin, prod, tab = (carregar(f"import-{n}.py") for n in ("financeiro", "produtos", "tabelas-preco"))
    biz = a.target_business
    my = pymysql.connect(host=a.mysql_host, port=a.mysql_port, user=a.mysql_user, password=a.mysql_password,
                         database=a.mysql_database, charset="utf8mb4", cursorclass=pymysql.cursors.DictCursor)
    try:
        ler(my, "START TRANSACTION READ ONLY")
        with firebird_connect(a.alias, password_override=a.firebird_password, path_override=a.path_override) as fb:
            clientes, d1 = simular_clientes(fb, my, biz, fin)
            fiscal, d2 = simular_fiscal(fb, my, biz, prod)
            tabelas, d3, d4 = simular_tabelas(fb, my, biz, tab, fin._carregar_chave_legada())
    finally:
        my.rollback()
        my.close()

    pasta = Path(a.output_dir) / f"simulacao-{biz}-{date.today().isoformat()}"
    pasta.mkdir(parents=True, exist_ok=True)
    for nome, det in (("1-clientes.csv", d1), ("2-fiscal.csv", d2), ("3-precos.csv", d3), ("4-clientes-tabela.csv", d4)):
        gravar_csv(pasta, nome, det)

    print(f"== Antes e depois das cargas, empresa {biz} (só leitura, nada gravado) ==\n")
    print("| Carga | O quê | Antes | Depois | De |\n|---|---|---:|---:|---:|")
    for carga, linhas in (("Clientes nos títulos", clientes), ("Fiscal dos produtos", fiscal), ("Tabelas de preço", tabelas)):
        for nome, antes, depois, total in linhas:
            print(f"| {carga} | {nome} | {antes} | {depois} | {total} |")
    print(f"\nLinha a linha em {pasta} (tem valores: não vai para o git).")
    return 0


if __name__ == "__main__":
    sys.exit(main())
