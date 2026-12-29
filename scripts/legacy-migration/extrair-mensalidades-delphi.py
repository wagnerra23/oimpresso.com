"""
Extrai a mensalidade em vigor de cada cliente do Delphi (só leitura), para o comando
`php artisan rb:lancar-assinaturas-legado` ([W] 2026-12-21, "lance as assinaturas da 247 com simulação").

De onde vem o valor:
- PESSOAS.MENSALIDADE_VALOR / MENSALIDADE_DIA_VENCTO estão vazios na base da WR2 (medido 2026-12-21):
  não servem.
- A fonte é o título de MENSALIDADE_FINANCEIRO que vence no mês de referência (--mes): o valor e o dia
  do vencimento dele são a mensalidade em vigor.
- Conferência, por outro caminho: o mesmo título no FINANCEIRO (casado por DOCUMENTO + pessoa, só as
  linhas não canceladas). Quando os dois valores diferem, a linha vai para a lista de divergências.

Saídas (em output/, fora do git — têm documento e valor):
- mensalidades-<mes>.json: lista {documento, codigo, valor, dia, confere} — a entrada do comando. Só entra
  quem tem exatamente 1 título no mês e documento de 11 ou 14 dígitos. `confere` = o valor bate com o
  FINANCEIRO (dupla prova); o comando com --so-conferidos só lança esses.
- mensalidades-<mes>-conferencia.json: por cliente, o valor das duas fontes, os meses anteriores e os
  motivos de quem ficou de fora (sem título no mês, mais de um título, documento repetido).

Uso:
    python extrair-mensalidades-delphi.py --firebird-path "servidor-crm:banco" --mes 2026-12
    python extrair-mensalidades-delphi.py --selftest
"""

from __future__ import annotations

import argparse
import json
import os
import re
import sys
from collections import defaultdict
from datetime import date
from decimal import Decimal
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))

DUAS_CASAS = Decimal("0.01")


def digitos(raw) -> str:
    return re.sub(r"\D", "", str(raw or ""))


def dinheiro(raw) -> Decimal:
    return Decimal(str(raw or 0)).quantize(DUAS_CASAS)


def cancelado(status) -> bool:
    return str(status or "").strip().upper().startswith("INATIVO")


def montar(pessoas: dict[str, str], titulos: list[dict], financeiro: dict[tuple, list[dict]],
           anteriores: dict[str, list[Decimal]]) -> tuple[list[dict], list[dict]]:
    """Regras puras. pessoas: CODIGO -> documento. titulos: do mês de referência.

    Devolve (entrada do comando, conferência por cliente).
    """
    por_pessoa: dict[str, list[dict]] = defaultdict(list)
    for t in titulos:
        if t["pessoa"] in pessoas:
            por_pessoa[t["pessoa"]].append(t)

    por_doc: dict[str, list[str]] = defaultdict(list)
    for cod in por_pessoa:
        por_doc[pessoas[cod]].append(cod)

    entrada, conferencia = [], []
    for cod in sorted(por_pessoa):
        doc = pessoas[cod]
        ts = por_pessoa[cod]
        linha = {"codigo": cod, "documento": doc, "titulos_no_mes": len(ts)}
        if len(ts) != 1:
            linha["fora"] = "mais_de_um_titulo_no_mes"
        elif len(doc) not in (11, 14):
            linha["fora"] = "documento_invalido"
        elif len(por_doc[doc]) > 1:
            linha["fora"] = "documento_em_mais_de_uma_pessoa"
        t = ts[0]
        fin = [f for f in financeiro.get((t["documento"], cod), []) if not cancelado(f["status"])]
        linha.update({
            "valor_mensalidade": str(t["valor"]),
            "dia": t["vencimento"].day,
            "valor_financeiro": [str(f["valor"]) for f in fin],
            "confere": bool(fin) and all(f["valor"] == t["valor"] for f in fin),
            "meses_anteriores_iguais": all(v == t["valor"] for v in anteriores.get(cod, [])),
        })
        conferencia.append(linha)
        if "fora" not in linha:
            entrada.append({"documento": doc, "codigo": cod, "valor": str(t["valor"]), "dia": t["vencimento"].day,
                            "confere": linha["confere"]})
    return entrada, conferencia


def selftest() -> int:
    d = date(2026, 12, 10)
    pessoas = {"1-1": "11222333000181", "2-1": "22333444000155", "3-1": "22333444000155", "4-1": "123"}  # pii-allowlist
    titulos = [
        {"pessoa": "1-1", "valor": dinheiro("150.5"), "vencimento": d, "documento": "M1"},
        {"pessoa": "2-1", "valor": dinheiro(80), "vencimento": d, "documento": "M2"},
        {"pessoa": "3-1", "valor": dinheiro(80), "vencimento": d, "documento": "M3"},
        {"pessoa": "4-1", "valor": dinheiro(10), "vencimento": d, "documento": "M4"},
        {"pessoa": "9-9", "valor": dinheiro(10), "vencimento": d, "documento": "M9"},
    ]
    fin = {("M1", "1-1"): [{"valor": dinheiro("150.50"), "status": "ATIVO"}, {"valor": dinheiro(1), "status": "INATIVO CANCELADO"}]}
    entrada, conf = montar(pessoas, titulos, fin, {"1-1": [dinheiro("150.50")] * 3})
    assert entrada == [{"documento": "11222333000181", "codigo": "1-1", "valor": "150.50", "dia": 10, "confere": True}], entrada  # pii-allowlist
    por = {c["codigo"]: c for c in conf}
    assert por["1-1"]["confere"] and por["1-1"]["meses_anteriores_iguais"]
    assert por["2-1"]["fora"] == por["3-1"]["fora"] == "documento_em_mais_de_uma_pessoa"
    assert por["4-1"]["fora"] == "documento_invalido" and not por["4-1"]["confere"]
    assert "9-9" not in por
    print("selftest ok")
    return 0


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("--firebird-path", help="caminho do banco, ex.: servidor-crm:banco")
    p.add_argument("--alias", help="alias do Delphi no registry (alternativa ao --firebird-path)")
    p.add_argument("--firebird-password", default=os.environ.get("FIREBIRD_PASSWORD", "masterkey"))
    p.add_argument("--mes", help="mês de referência, AAAA-MM")
    p.add_argument("--output-dir", default="scripts/legacy-migration/output")
    p.add_argument("--selftest", action="store_true")
    a = p.parse_args()
    if a.selftest:
        return selftest()
    if not (a.firebird_path or a.alias) or not re.fullmatch(r"\d{4}-(0[1-9]|1[0-2])", a.mes or ""):
        p.error("informe --firebird-path (ou --alias) e --mes AAAA-MM")

    from lib.firebird_reader import firebird_connect  # import tardio: o selftest não precisa do driver

    ano, mes = map(int, a.mes.split("-"))
    ini = date(ano, mes, 1)
    fim = date(ano + (mes == 12), mes % 12 + 1, 1)
    ini_ant = date(ano - (mes <= 3), (mes - 4) % 12 + 1, 1)
    with firebird_connect(a.alias or "-", password_override=a.firebird_password, path_override=a.firebird_path) as fb:
        cur = fb.cursor()
        cur.execute("SELECT TRIM(CODIGO), CNPJCPF FROM PESSOAS")
        pessoas = {cod: digitos(doc) for cod, doc in cur.fetchall()}
        cur.execute("SELECT TRIM(PESSOA_RESPONSAVEL_CODIGO), VALOR, CAST(DT_VENCTO AS DATE), TRIM(DOCUMENTO) "
                    "FROM MENSALIDADE_FINANCEIRO WHERE DT_VENCTO >= ? AND DT_VENCTO < ?", (ini, fim))
        titulos = [{"pessoa": p_, "valor": dinheiro(v), "vencimento": dt, "documento": doc} for p_, v, dt, doc in cur.fetchall()]
        cur.execute("SELECT TRIM(PESSOA_RESPONSAVEL_CODIGO), VALOR FROM MENSALIDADE_FINANCEIRO "
                    "WHERE DT_VENCTO >= ? AND DT_VENCTO < ?", (ini_ant, ini))
        anteriores: dict[str, list[Decimal]] = defaultdict(list)
        for p_, v in cur.fetchall():
            anteriores[p_].append(dinheiro(v))
        cur.execute("SELECT TRIM(DOCUMENTO), TRIM(PESSOA_RESPONSAVEL_CODIGO), VALOR, TRIM(STATUS) "
                    "FROM FINANCEIRO WHERE VENCTO >= ? AND VENCTO < ?", (ini, fim))
        financeiro: dict[tuple, list[dict]] = defaultdict(list)
        for doc, p_, v, st in cur.fetchall():
            financeiro[(doc, p_)].append({"valor": dinheiro(v), "status": st})
        cur.close()

    entrada, conferencia = montar(pessoas, titulos, financeiro, anteriores)
    out = Path(a.output_dir)
    out.mkdir(parents=True, exist_ok=True)
    (out / f"mensalidades-{a.mes}.json").write_text(json.dumps(entrada, indent=1), encoding="utf-8")
    (out / f"mensalidades-{a.mes}-conferencia.json").write_text(json.dumps(conferencia, indent=1), encoding="utf-8")
    fora = defaultdict(int)
    for c in conferencia:
        fora[c.get("fora", "entra")] += 1
    print(f"clientes com título no mês: {len(conferencia)} · {dict(fora)}")
    print(f"conferem com o FINANCEIRO: {sum(1 for c in conferencia if c['confere'])}")
    print(f"saída: {out}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
