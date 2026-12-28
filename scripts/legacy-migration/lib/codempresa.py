"""Filtro de empresa do Delphi (CODEMPRESA) para os importadores.

Um banco do WR Comercial pode ter mais de uma empresa (tabela EMPRESA). A Extreme tem duas no
mesmo banco: CODEMPRESA 1 (EXTREME DESIGN, empresa 169) e 2 (EXTREMA LED, empresa 196). Sem
filtro, o importador leva as duas para a empresa alvo.

Onde está a empresa de cada registro:
  VENDA          CODEMPRESA (inteiro)
  VENDA_PRODUTO  a CODEMPRESA do item vem vazia: vale a da VENDA do item
  FINANCEIRO     CODEMPRESA (texto, '1')
  PESSOAS        CODEMPRESA (texto); o contato também entra quando a venda ou o título da empresa
                 aponta para ele pelo documento (ver contato_da_empresa)
"""
from __future__ import annotations

import re


def mesma_empresa(valor, codempresa) -> bool:
    """CODEMPRESA do Delphi (inteiro ou texto) é a empresa pedida."""
    if valor is None or codempresa is None:
        return False
    return str(valor).strip() == str(codempresa).strip()


def _documento(raw) -> str | None:
    d = re.sub(r"\D", "", str(raw or ""))
    return d if len(d) in (11, 14) else None


def documentos_da_empresa(fb_con, codempresa) -> set[str]:
    """CPF/CNPJ (só dígitos) que as vendas e os títulos da empresa usam.

    VENDA aponta o cliente por RESPONSAVEL_CNPJCPF e FINANCEIRO por DOCUMENTO, os mesmos campos
    que o import-vendas e o import-financeiro usam para achar o contato.
    """
    docs: set[str] = set()
    for sql in ("SELECT CODEMPRESA, RESPONSAVEL_CNPJCPF FROM VENDA",
                "SELECT CODEMPRESA, DOCUMENTO FROM FINANCEIRO"):
        cur = fb_con.cursor()
        try:
            cur.execute(sql)
            for emp, doc in cur.fetchall():
                d = _documento(doc)
                if d and mesma_empresa(emp, codempresa):
                    docs.add(d)
        finally:
            cur.close()
    return docs


def contato_da_empresa(row: dict, codempresa, documentos: set[str]) -> str | None:
    """Por que a pessoa entra na empresa pedida, ou None se fica de fora.

    'cadastro'  : PESSOAS.CODEMPRESA é a empresa pedida
    'movimento' : cadastrada em outra empresa (ou sem empresa), mas uma venda ou título da empresa
                  pedida aponta para ela; sem ela a venda e o título ficariam sem cliente
    """
    if mesma_empresa(row.get("CODEMPRESA"), codempresa):
        return "cadastro"
    if _documento(row.get("CNPJCPF")) in documentos:
        return "movimento"
    return None
