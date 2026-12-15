"""
Tipo do item a partir do MODELO do Delphi (PRODUTO_TIPO.CLASSIFICACAO), nunca do nome.
Regras: memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md

Usado por import-produtos.py (grava o tipo na criação) e import-produto-tipos.py (avisos,
códigos anteriores e o tipo de quem foi criado antes). Uma tabela só, para os dois não divergirem.
"""
from __future__ import annotations

TIPO_DO_MODELO = {
    "PRODUTO": "produto", "COMPOSICAO": "produto", "PERSONALIZADO": "produto", "VARIACAO": "produto",
    "SERVICO": "servico", "MATERIAPRIMA": "materia_prima",
    "USOECONSUMO": "uso_consumo", "BEMDECONSUMO": "uso_consumo", "PATRIMONIO": "patrimonio",
}


def _txt(raw) -> str:
    raw = raw.read() if hasattr(raw, "read") else raw  # BLOB de texto
    return str(raw if raw is not None else "").strip()


def ler_tipos(fb_con) -> dict[str, tuple[str, str]] | None:
    """{PRODUTO_TIPO.CODIGO: (DESCRICAO, CLASSIFICACAO em maiúsculas)}.

    None quando o banco não tem PRODUTO_TIPO. Banco antigo sem CLASSIFICACAO devolve o
    modelo vazio: o tipo fica nulo, sem adivinhar pelo nome.
    """
    cur = fb_con.cursor()
    try:
        try:
            cur.execute("SELECT FIRST 1 * FROM PRODUTO_TIPO")
        except Exception:
            return None
        modelo = "CLASSIFICACAO" if "CLASSIFICACAO" in {d[0] for d in cur.description or []} else "NULL"
        cur.execute(f"SELECT CODIGO, DESCRICAO, {modelo} FROM PRODUTO_TIPO")
        return {_txt(c): (_txt(d), _txt(m).upper()) for c, d, m in cur.fetchall()}
    finally:
        cur.close()


def campos_do_tipo(tipos: dict[str, tuple[str, str]], codproduto_tipo) -> dict[str, str | None]:
    """Colunas de products que dizem o tipo: tipo_item + nome e modelo originais, sem tradução."""
    nome, modelo = tipos.get(_txt(codproduto_tipo), ("", ""))
    return {
        "tipo_item": TIPO_DO_MODELO.get(modelo),
        "tipo_origem_nome": nome[:60] or None,
        "tipo_origem_modelo": modelo[:50] or None,
    }
