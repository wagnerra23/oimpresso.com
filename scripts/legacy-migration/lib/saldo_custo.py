"""Saldo e custo do produto no Delphi, lidos do campo que o sistema atual usa."""

from __future__ import annotations


def _num(raw) -> float:
    try:
        return float(raw or 0)
    except (TypeError, ValueError):
        return 0.0


def ler_saldos(fb_con, cols_produto: set[str]) -> dict[str, float] | None:
    """CODPRODUTO → saldo somado de PRODUTO_ESTOQUE (a mesma soma de import-estoque.py).

    PRODUTO.ESTOQUE só existe em banco antigo e serve de reserva. Sem nenhum dos dois devolve
    None, e quem chama não pode tratar isso como saldo zero.
    """
    cur = fb_con.cursor()
    try:
        try:
            cur.execute("SELECT CODPRODUTO, ESTOQUE FROM PRODUTO_ESTOQUE")
            linhas = cur.fetchall()
        except Exception as e:
            print(f"[Saldo] PRODUTO_ESTOQUE não lido ({e})")
            linhas = None
        if not linhas and "ESTOQUE" in cols_produto:
            cur.execute("SELECT CODIGO, ESTOQUE FROM PRODUTO")
            linhas = cur.fetchall()
        if linhas is None:
            return None
        saldos: dict[str, float] = {}
        for cod, qtd in linhas:
            chave = str(cod or "").strip()
            if chave:
                saldos[chave] = saldos.get(chave, 0.0) + _num(qtd)
        return saldos
    finally:
        cur.close()


def controla_estoque(saldo: float) -> int:
    """Negativo também conta: sem o controle ligado ele sumiria da tela de estoque."""
    return 1 if round(saldo, 4) != 0 else 0


def custo_do_produto(prod: dict, cols_produto: set[str]) -> float:
    """PRODUTO.CUSTO é o campo vigente: a nota de entrada grava nele (Controller.NF_Entrada.pas,
    'update PRODUTO set CUSTO=:C') e o inventário do SPED lê dele. Se a coluna existe ela vale
    mesmo zerada; os campos antigos só servem para banco que ainda não a tem."""
    if "CUSTO" in cols_produto:
        return _num(prod.get("CUSTO"))
    return next((v for c in ("CUSTO_LOJA", "CUSTO_MEDIO", "CUSTO_FABR") if (v := _num(prod.get(c)))), 0.0)
