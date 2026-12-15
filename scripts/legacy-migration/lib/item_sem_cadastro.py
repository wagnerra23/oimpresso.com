"""
Item de compra ou venda do Delphi cujo produto não existe: o tipo com que foi comprado/vendido e o
cadastro inativo que o representa (UC-MIG-11 e UC-MIG-14, memory/requisitos/Produto/MIGRACAO-DELPHI-casos.md).

Usado por import-compras.py e import-venda-itens.py: uma regra só para as duas cargas.
"""
from __future__ import annotations

import functools
import hashlib
import importlib.util
from pathlib import Path


def _txt(raw, max_len: int | None = None) -> str | None:
    raw = raw.read() if hasattr(raw, "read") else raw  # BLOB de texto
    s = str(raw).strip() if raw is not None else ""
    if not s:
        return None
    return s[:max_len] if max_len else s


@functools.lru_cache(maxsize=1)
def _regra_do_tipo():
    """A tabela modelo → tipo do import-produto-tipos.py: a mesma regra para produto, compra e venda."""
    spec = importlib.util.spec_from_file_location(
        "import_produto_tipos", Path(__file__).parents[1] / "import-produto-tipos.py")
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod.TIPO_DO_MODELO


def ler_modelos_de_tipo(con) -> dict[str, str]:
    """PRODUTO_TIPO.CODIGO → CLASSIFICACAO em maiúsculas; vazio se o banco não tem a tabela ou o modelo."""
    cur = con.cursor()
    try:
        try:
            cur.execute("SELECT FIRST 1 * FROM PRODUTO_TIPO")
        except Exception:  # sem PRODUTO_TIPO nesta versão
            return {}
        if "CLASSIFICACAO" not in {d[0] for d in cur.description or []}:
            return {}
        cur.execute("SELECT CODIGO, CLASSIFICACAO FROM PRODUTO_TIPO")
        return {str(c).strip(): str(m or "").strip().upper() for c, m in cur.fetchall()}
    finally:
        cur.close()


def tipo_do_item(codproduto_tipo, modelos: dict[str, str]) -> str | None:
    """UC-MIG-11: o tipo do item pelo modelo do tipo (vale o modelo, UC-MIG-02).

    Item sem tipo no Delphi entra como Produto, como o produto sem tipo (UC-MIG-03, Maiara
    2026-12-15). Tipo com modelo desconhecido fica vazio, sem adivinhar.
    """
    codigo = _txt(codproduto_tipo)
    if not codigo:
        return "produto"
    return _regra_do_tipo().get(modelos.get(codigo, ""))


def chave_do_item_sem_cadastro(codigo, descricao) -> tuple[str, str | None, str]:
    """UC-MIG-14: (sku, officeimpresso_codigo, nome) do cadastro inativo.

    Com o código do Delphi, o cadastro leva esse código e a próxima carga o encontra pelo caminho
    normal. Sem código, a chave é a descrição: o mesmo item em várias notas ou vendas vira um
    cadastro só (maiúsculas e minúsculas contam como iguais).
    """
    codigo, descricao = _txt(codigo), _txt(descricao, 191)
    if codigo:
        return codigo[:191], codigo[:255], descricao or f"Item sem cadastro {codigo}"
    nome = descricao or "Item sem cadastro"
    return "SEMCAD-" + hashlib.sha1(nome.upper().encode("utf-8")).hexdigest()[:10], None, nome


def ler_unidades(wcur, business_id: int) -> dict[str, int]:
    """Nome ou sigla da unidade (maiúsculas) → units.id da empresa. Vazio se não der para ler."""
    try:
        wcur.execute("SELECT id, actual_name, short_name FROM units WHERE business_id=%s ORDER BY id",
                     (business_id,))
        unidades: dict[str, int] = {}
        for r in wcur.fetchall():
            for nome in (r["short_name"], r["actual_name"]):
                unidades.setdefault(str(nome or "").strip().upper(), int(r["id"]))
        return unidades
    except Exception:  # sem a tabela de unidades: o cadastro fica sem unidade
        return {}


def produto_inativo_do_item(wcur, business_id: int, created_by: int, codigo, descricao, unidade,
                            tipo: str | None, unidades: dict[str, int],
                            criados: dict[str, dict]) -> tuple[str, dict, bool]:
    """UC-MIG-14: acha ou cria o cadastro inativo do item sem produto. Devolve (sku, lookup, criou).

    O cadastro nasce inativo (fora da venda e da compra) e sem controle de estoque: não mexe em saldo.
    """
    sku, oi_codigo, nome = chave_do_item_sem_cadastro(codigo, descricao)
    if sku in criados:
        return sku, criados[sku], False
    wcur.execute("SELECT id FROM products WHERE business_id=%s AND sku=%s LIMIT 1", (business_id, sku))
    existente = wcur.fetchone()
    criou = existente is None
    if existente:
        product_id = int(existente["id"])
    else:
        wcur.execute(
            "INSERT INTO products (business_id, name, type, unit_id, sku, officeimpresso_codigo, is_inactive, "
            "not_for_selling, enable_stock, alert_quantity, tax_type, tipo_item, created_by, created_at, updated_at) "
            "VALUES (%s, %s, 'single', %s, %s, %s, 1, 0, 0, 0, 'exclusive', %s, %s, NOW(), NOW())",
            (business_id, nome, unidades.get((_txt(unidade) or "").upper()), sku, oi_codigo, tipo, created_by),
        )
        product_id = wcur.lastrowid
    wcur.execute("SELECT id, product_variation_id FROM variations WHERE product_id=%s LIMIT 1", (product_id,))
    var = wcur.fetchone()
    if var:
        variation_id, pv_id = int(var["id"]), int(var["product_variation_id"])
    else:
        wcur.execute("INSERT INTO product_variations (product_id, name, is_dummy, created_at, updated_at) "
                     "VALUES (%s, 'DUMMY', 1, NOW(), NOW())", (product_id,))
        pv_id = wcur.lastrowid
        wcur.execute("INSERT INTO variations (product_id, product_variation_id, name, sub_sku, default_purchase_price, "
                     "dpp_inc_tax, profit_percent, default_sell_price, sell_price_inc_tax, created_at, updated_at) "
                     "VALUES (%s, %s, 'DUMMY', %s, 0, 0, 0, 0, 0, NOW(), NOW())", (product_id, pv_id, sku))
        variation_id = wcur.lastrowid
    criados[sku] = {"product_id": product_id, "variation_id": variation_id, "product_variation_id": pv_id}
    return sku, criados[sku], criou
