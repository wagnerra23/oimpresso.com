"""Unidades do Delphi → `units` do oimpresso, cada grafia como está ('ML' metro linear ≠ 'ml' mililitro)."""

from __future__ import annotations


def ler_unidades(fb_con, cols_produto: set[str], so_ativos: bool) -> dict[str, dict]:
    """Grafia usada em PRODUTO → {nome, decimal}. Descrição e decimal vêm da tabela UNIDADE."""
    cur = fb_con.cursor()
    filtro = "WHERE ATIVO = 'S'" if so_ativos and "ATIVO" in cols_produto else ""
    cur.execute(f"SELECT DISTINCT UNIDADE FROM PRODUTO {filtro}")
    usadas = {str(r[0]).strip() for r in cur if r[0] is not None and str(r[0]).strip()}
    cadastro: dict[str, tuple] = {}
    try:
        cur.execute("SELECT UNIDADE, DESCRICAO, TEM_DECIMAL FROM UNIDADE")
        cadastro = {str(u or "").strip(): (d, t) for u, d, t in cur}
    except Exception as e:  # banco antigo sem a tabela ou sem a coluna: a grafia vira o nome
        print(f"[Unidades] cadastro UNIDADE não lido ({e}); o nome fica igual à grafia")
    finally:
        cur.close()
    out = {}
    for grafia in sorted(usadas):
        descricao, decimal = cadastro.get(grafia, (None, None))
        # Sem informação, aceita decimal: recusar perderia a fração de uma quantidade que já existe.
        out[grafia] = {"nome": str(descricao or "").strip() or grafia,
                       "decimal": 0 if str(decimal or "").strip().upper() == "N" else 1}
    return out


def garantir_unidades(con, business_id: int, unidades: dict[str, dict], created_by: int) -> tuple[dict[str, int], int | None, int]:
    """Cria o que falta. Devolve (grafia → id, unidade padrão da empresa, quantas criou).

    A comparação é feita aqui, e não no SQL, porque o MySQL trata 'ML' e 'ml' como iguais.
    """
    with con.cursor() as cur:
        cur.execute("SELECT id, short_name FROM units WHERE business_id=%s AND deleted_at IS NULL ORDER BY id",
                    (business_id,))
        linhas = cur.fetchall()
        lookup: dict[str, int] = {}
        for r in linhas:
            lookup.setdefault(str(r["short_name"] or "").strip(), int(r["id"]))
        padrao = int(linhas[0]["id"]) if linhas else None
        criadas = 0
        for grafia, u in unidades.items():
            if grafia in lookup:
                continue
            cur.execute(
                "INSERT INTO units (business_id, actual_name, short_name, allow_decimal, created_by, created_at, updated_at) "
                "VALUES (%s, %s, %s, %s, %s, NOW(), NOW())",
                (business_id, u["nome"][:191], grafia[:191], u["decimal"], created_by),
            )
            lookup[grafia] = int(cur.lastrowid)
            padrao = padrao or lookup[grafia]
            criadas += 1
    return lookup, padrao, criadas
