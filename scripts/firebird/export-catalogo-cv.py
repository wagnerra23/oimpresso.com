#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Exporta o catálogo de comunicação visual de um banco WR2 (Delphi/Firebird) para JSON.

Só LEITURA: o script faz apenas SELECT. Não grava, não altera e não apaga nada no banco.

O que sai no arquivo (sem dado de cliente, sem PII):
  - produtos ativos: código, descrição, unidade, grupo, preço de cadastro, custo, medidas;
  - uso nos últimos N meses (padrão 12): quantas linhas de venda, quantidade vendida e o
    preço unitário mediano praticado, que para produto vendido por m² é o preço por m²;
  - acabamentos (tabela ACABAMENTO): código, descrição, ativo e quantas vezes foram usados.

O arquivo tem preços reais do cliente: não commitar e não mandar por canal aberto.

USO (no servidor onde o banco do cliente está acessível):
    pip install firebird-driver          # ou: pip install fdb (servidor Firebird 2.5)
    python export-catalogo-cv.py ^
        --dsn "192.168.0.55:D:\\DadosClientes\\Extreme\\Dados\\BANCO.FDB" ^
        --user SYSDBA --password SUA_SENHA ^
        --output catalogo-extreme.json

    Variáveis de ambiente aceitas no lugar das flags: FB_DSN, FB_USER, FB_PASSWORD.
    --meses 24 muda a janela de uso. --charset WIN1252 é o padrão do WR2.

Formato do arquivo: meta.formato = "oimpresso-cv-catalogo", meta.versao = 1.
"""

from __future__ import annotations

import argparse
import datetime as dt
import json
import os
import statistics
import sys
from pathlib import Path

SCRIPT_VERSION = "1.0.0"
FORMATO = "oimpresso-cv-catalogo"

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

# Colunas lidas de PRODUTO quando existem nesta versão do banco (o schema muda entre versões).
PRODUTO_COLS = [
    "CODIGO", "DESCRICAO", "UNIDADE", "CODPRODUTO_GRUPO", "VALOR", "CUSTO",
    "VALOR_COMPRA", "COMP", "LARG", "ESPESSURA", "TIPO_PRECO", "ATIVO",
    "PODE_SER_VENDIDO", "TEM_SERVICO", "TEM_MATERIAPRIMA",
]


# --------------------------------------------------------------------------- funções puras

def texto(v, maximo: int | None = None) -> str | None:
    if v is None:
        return None
    s = str(v).strip()
    if not s:
        return None
    return s[:maximo] if maximo else s


def numero(v) -> float | None:
    if v is None or v == "":
        return None
    try:
        return round(float(v), 4)
    except (TypeError, ValueError):
        return None


def unidade_cv(unidade: str | None) -> str:
    """Unidade do WR2 → unidade do catálogo oimpresso: m2, metro_linear ou unidade."""
    u = (unidade or "").strip().upper().replace("²", "2").replace(" ", "").replace(".", "")
    if u in {"M2", "MT2", "MQ", "MTS2", "METRO2", "METROQUADRADO"}:
        return "m2"
    if u in {"M", "ML", "MT", "MTL", "MTS", "METRO", "METROLINEAR"}:
        return "metro_linear"
    return "unidade"


def sim(v, padrao: bool = True) -> bool:
    if v is None or str(v).strip() == "":
        return padrao
    return str(v).strip().upper() in {"S", "1", "T", "TRUE", "Y"}


def mediana(valores: list[float]) -> float | None:
    positivos = [v for v in valores if v is not None and v > 0]
    return round(statistics.median(positivos), 4) if positivos else None


def resumo_uso(linhas: list[dict]) -> dict[str, dict]:
    """Linhas de VENDA_PRODUTO (CODPRODUTO, QUANT, VALOR) → uso por produto."""
    por_produto: dict[str, dict] = {}
    for ln in linhas:
        cod = texto(ln.get("CODPRODUTO"))
        if not cod:
            continue
        p = por_produto.setdefault(cod, {"linhas": 0, "quantidade": 0.0, "_valores": []})
        p["linhas"] += 1
        p["quantidade"] += numero(ln.get("QUANT")) or 0.0
        p["_valores"].append(numero(ln.get("VALOR")))
    for p in por_produto.values():
        p["quantidade"] = round(p["quantidade"], 4)
        p["preco_unitario_mediano"] = mediana(p.pop("_valores"))
    return por_produto


# --------------------------------------------------------------------------- banco

def conectar(dsn: str, user: str, password: str, charset: str):
    try:
        import firebird.driver as fb  # type: ignore
        return fb.connect(database=dsn, user=user, password=password, charset=charset)
    except ImportError:
        pass
    try:
        import fdb  # type: ignore
    except ImportError:
        sys.exit("Instale o driver: pip install firebird-driver (ou pip install fdb).")
    return fdb.connect(dsn=dsn, user=user, password=password, charset=charset)


def consultar(con, sql: str, params: tuple = ()) -> list[dict]:
    cur = con.cursor()
    try:
        cur.execute(sql, params)
        nomes = [d[0].strip() for d in cur.description or []]
        return [dict(zip(nomes, r)) for r in cur.fetchall()]
    finally:
        cur.close()


def colunas(con, tabela: str) -> set[str]:
    linhas = consultar(
        con,
        "SELECT TRIM(RDB$FIELD_NAME) AS C FROM RDB$RELATION_FIELDS WHERE RDB$RELATION_NAME = ?",
        (tabela.upper(),),
    )
    return {str(l["C"]).strip().upper() for l in linhas}


def versao_banco(con) -> str | None:
    try:
        r = consultar(con, "SELECT VALOR FROM CONFIGURACOES WHERE CONFIG = 'VERSAO_BANCO'")
        return texto(r[0]["VALOR"]) if r else None
    except Exception:
        return None


def exportar(con, meses: int) -> dict:
    desde = dt.date.today() - dt.timedelta(days=round(meses * 30.44))

    cols_prod = colunas(con, "PRODUTO")
    if not {"CODIGO", "DESCRICAO"} <= cols_prod:
        sys.exit("A tabela PRODUTO não tem CODIGO e DESCRICAO: este banco não parece do WR2.")
    lidas = [c for c in PRODUTO_COLS if c in cols_prod]
    produtos_raw = consultar(con, f"SELECT {', '.join(lidas)} FROM PRODUTO ORDER BY CODIGO")

    grupos: dict[str, str] = {}
    if colunas(con, "PRODUTO_GRUPO") >= {"CODIGO", "DESCRICAO"}:
        for g in consultar(con, "SELECT CODIGO, DESCRICAO FROM PRODUTO_GRUPO"):
            grupos[str(g["CODIGO"]).strip()] = texto(g["DESCRICAO"]) or ""

    # Uso: só vendas de verdade (não orçamento, não inativa) a partir da data.
    cols_venda = colunas(con, "VENDA")
    cols_vp = colunas(con, "VENDA_PRODUTO")
    uso: dict[str, dict] = {}
    uso_acab: dict[str, int] = {}
    data_col = "DT_EMISSAO" if "DT_EMISSAO" in cols_venda else None
    if data_col and {"CODVENDA", "CODPRODUTO", "QUANT", "VALOR"} <= cols_vp:
        filtros = [f"V.{data_col} >= ?"]
        if "IS_ORCAMENTO" in cols_venda:
            filtros.append("COALESCE(V.IS_ORCAMENTO, 'N') <> 'S'")
        if "ATIVO" in cols_venda:
            filtros.append("COALESCE(V.ATIVO, 'S') <> 'N'")
        extra = ", VP.CODACABAMENTO" if "CODACABAMENTO" in cols_vp else ""
        linhas = consultar(
            con,
            f"SELECT VP.CODPRODUTO, VP.QUANT, VP.VALOR{extra} FROM VENDA_PRODUTO VP "
            f"JOIN VENDA V ON V.CODIGO = VP.CODVENDA WHERE {' AND '.join(filtros)}",
            (desde,),
        )
        uso = resumo_uso(linhas)
        for ln in linhas:
            cod = texto(ln.get("CODACABAMENTO"))
            if cod:
                uso_acab[cod] = uso_acab.get(cod, 0) + 1

    produtos = []
    for p in produtos_raw:
        cod = texto(p.get("CODIGO"))
        if not cod:
            continue
        grupo_cod = texto(p.get("CODPRODUTO_GRUPO"))
        produtos.append({
            "codigo": cod,
            "descricao": texto(p.get("DESCRICAO"), 150),
            "unidade_wr2": texto(p.get("UNIDADE")),
            "unidade": unidade_cv(texto(p.get("UNIDADE"))),
            "grupo": grupos.get(grupo_cod or "", None) or grupo_cod,
            "preco_venda": numero(p.get("VALOR")),
            "custo": numero(p.get("CUSTO")) or numero(p.get("VALOR_COMPRA")),
            "comprimento": numero(p.get("COMP")),
            "largura": numero(p.get("LARG")),
            "espessura": numero(p.get("ESPESSURA")),
            "tipo_preco": texto(p.get("TIPO_PRECO")),
            "servico": sim(p.get("TEM_SERVICO"), False),
            "materia_prima": sim(p.get("TEM_MATERIAPRIMA"), False),
            "ativo": sim(p.get("ATIVO")) and sim(p.get("PODE_SER_VENDIDO")),
            "uso": uso.get(cod, {"linhas": 0, "quantidade": 0.0, "preco_unitario_mediano": None}),
        })

    acabamentos = []
    if colunas(con, "ACABAMENTO") >= {"CODIGO", "DESCRICAO"}:
        tem_ativo = "ATIVO" in colunas(con, "ACABAMENTO")
        sel = "CODIGO, DESCRICAO" + (", ATIVO" if tem_ativo else "")
        for a in consultar(con, f"SELECT {sel} FROM ACABAMENTO ORDER BY CODIGO"):
            cod = texto(a.get("CODIGO"))
            acabamentos.append({
                "codigo": cod,
                "descricao": texto(a.get("DESCRICAO"), 150),
                "ativo": sim(a.get("ATIVO")),
                "uso_linhas": uso_acab.get(cod or "", 0),
            })

    return {
        "meta": {
            "formato": FORMATO,
            "versao": 1,
            "script_version": SCRIPT_VERSION,
            "exportado_em": dt.datetime.now().astimezone().isoformat(timespec="seconds"),
            "versao_banco": versao_banco(con),
            "uso_desde": desde.isoformat(),
            "uso_meses": meses,
            "colunas_produto_lidas": lidas,
            "total_produtos": len(produtos),
            "total_produtos_ativos": sum(1 for p in produtos if p["ativo"]),
            "total_produtos_m2": sum(1 for p in produtos if p["unidade"] == "m2"),
            "total_produtos_vendidos": sum(1 for p in produtos if p["uso"]["linhas"] > 0),
            "total_acabamentos": len(acabamentos),
        },
        "produtos": produtos,
        "acabamentos": acabamentos,
    }


def main() -> int:
    ap = argparse.ArgumentParser(description="Exporta o catálogo de comunicação visual de um banco WR2 (só leitura).")
    ap.add_argument("--dsn", default=os.environ.get("FB_DSN"), help='ex.: "192.168.0.55:D:\\DadosClientes\\Extreme\\Dados\\BANCO.FDB"')
    ap.add_argument("--user", default=os.environ.get("FB_USER", "SYSDBA"))
    ap.add_argument("--password", default=os.environ.get("FB_PASSWORD"))
    ap.add_argument("--charset", default="WIN1252")
    ap.add_argument("--meses", type=int, default=12, help="janela de uso das vendas (padrão 12)")
    ap.add_argument("--output", required=True, help="arquivo JSON de saída")
    a = ap.parse_args()
    if not a.dsn or not a.password:
        ap.error("informe --dsn e --password (ou FB_DSN e FB_PASSWORD)")

    con = conectar(a.dsn, a.user, a.password, a.charset)
    try:
        dados = exportar(con, max(1, a.meses))
    finally:
        con.close()

    saida = Path(a.output)
    saida.parent.mkdir(parents=True, exist_ok=True)
    saida.write_text(json.dumps(dados, ensure_ascii=False, indent=2, default=str), encoding="utf-8")
    m = dados["meta"]
    print(f"Pronto: {saida}")
    print(f"  versão do banco: {m['versao_banco']}")
    print(f"  produtos: {m['total_produtos']} ({m['total_produtos_ativos']} ativos, "
          f"{m['total_produtos_m2']} por m², {m['total_produtos_vendidos']} vendidos desde {m['uso_desde']})")
    print(f"  acabamentos: {m['total_acabamentos']}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
