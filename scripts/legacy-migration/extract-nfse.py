"""
Lê no Delphi (SÓ LEITURA) se o cliente emite NF-e, NFS-e ou as duas, e com que serviço, ISS e município.

Decisão [W] 2026-12-28: a tributação sai do Delphi, não do contador. Aqui sai o que foi emitido de
fato, por empresa do banco. Nada de cliente final nem de valor: só contagem, código e alíquota.

Uso:
    python extract-nfse.py --alias Extreme --desde 2025-12-01 --out output/extreme-nfse.csv

NFS-e emitida = VENDA com NFSE_CODIGOVERIFICACAO (o código que a prefeitura devolve). NF-e emitida =
NOTA_FISCAL com NF_CSTAT 100 ou 150. Coluna que a versão do banco não tem sai vazia no CSV e é avisada.
"""

from __future__ import annotations

import argparse
import csv
import re
import sys
from collections import Counter
from datetime import date, timedelta
from pathlib import Path

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

sys.path.insert(0, str(Path(__file__).resolve().parent))
from lib.firebird_reader import firebird_connect, get_column_names, query  # noqa: E402

# coluna do CSV → coluna da VENDA
DA_VENDA = {
    "servico": "SERVICO_CODNF_NCM",
    "tributacao_municipio": "NFSE_CODIGOTRIBUTACAOMUNICIPIO",
    "nbs": "SERVICO_COD_NBS",
    "iss_retido": "SERVICO_ISS_RETIDO",
    "natureza_iss": "SERVICO_NATUREZA_OPERACAO",
    "regime_especial": "SERVICO_REGIME_ESPECIAL_TRIBUT",
    "municipio": "SERVICO_MUNICIPIO_INCIDENCIA",
}
COLUNAS = ["empresa_delphi", *DA_VENDA, "item_lc116", "aliquota_iss", "notas"]


def item_lc116(codigo) -> str:
    """'24.01', '2401' ou '24.01.01' → '24.01' (formato do oimpresso). Fora disso, vazio: conferir."""
    d = re.sub(r"\D", "", str(codigo or ""))
    if len(d) == 3:
        d = "0" + d
    return f"{d[:2]}.{d[2:4]}" if len(d) in (4, 6) and 1 <= int(d[:2]) <= 40 else ""


def texto(v) -> str:
    return "" if v is None else str(int(v) if isinstance(v, float) and v.is_integer() else v).strip()


def ler(con, desde: date) -> tuple[Counter, Counter, list[str]]:
    """(NF-e por empresa, NFS-e por combinação, colunas ausentes)."""
    venda = {c.upper() for c in get_column_names(con, "VENDA")}
    item = {c.upper() for c in get_column_names(con, "VENDA_PRODUTO")}
    ausentes = [c for c in DA_VENDA.values() if c not in venda]

    nfe = Counter({texto(r["E"]): r["N"] for r in query(
        con, "SELECT CODEMPRESA E, COUNT(*) N FROM NOTA_FISCAL WHERE NF_CSTAT IN (100, 150) "
             "AND NF_DT_EMISSAO >= ? GROUP BY CODEMPRESA", (desde,))})
    if "NFSE_CODIGOVERIFICACAO" not in venda:
        return nfe, Counter(), ["NFSE_CODIGOVERIFICACAO", *ausentes]

    aliquotas: dict[str, set[str]] = {}
    if "NF_SERVICO_ALIQUOTA" in item:
        for r in query(con, "SELECT V.CODIGO C, P.NF_SERVICO_ALIQUOTA A FROM VENDA V JOIN VENDA_PRODUTO P "
                            "ON P.CODVENDA = V.CODIGO WHERE V.NFSE_CODIGOVERIFICACAO IS NOT NULL "
                            "AND V.DT_EMISSAO >= ? AND P.NF_SERVICO_ALIQUOTA > 0", (desde,)):
            aliquotas.setdefault(texto(r["C"]), set()).add(texto(r["A"]))
    else:
        ausentes.append("VENDA_PRODUTO.NF_SERVICO_ALIQUOTA")

    campos = ", ".join(c for c in DA_VENDA.values() if c in venda)
    nfse: Counter = Counter()
    for r in query(con, f"SELECT CODIGO, CODEMPRESA, NFSE_CODIGOVERIFICACAO{', ' + campos if campos else ''} FROM VENDA "
                        "WHERE NFSE_CODIGOVERIFICACAO IS NOT NULL AND DT_EMISSAO >= ?", (desde,)):
        if not texto(r["NFSE_CODIGOVERIFICACAO"]):
            continue
        aliquota = " | ".join(sorted(aliquotas.get(texto(r["CODIGO"]), set())))
        nfse[(texto(r["CODEMPRESA"]), *(texto(r.get(c)) for c in DA_VENDA.values()),
              item_lc116(r.get(DA_VENDA["servico"])), aliquota)] += 1
    return nfe, nfse, ausentes


def veredito(nfe: int, nfse: int) -> str:
    return {(True, True): "NF-e e NFS-e", (True, False): "só NF-e", (False, True): "só NFS-e"}.get(
        (nfe > 0, nfse > 0), "nenhuma nota no período")


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--alias", required=True)
    ap.add_argument("--path-override", help="servidor:caminho\\do\\BANCO.FDB, sem usar o registro")
    ap.add_argument("--password")
    ap.add_argument("--desde", type=date.fromisoformat, default=date.today() - timedelta(days=365))
    ap.add_argument("--out", required=True)
    a = ap.parse_args()

    with firebird_connect(a.alias, password_override=a.password, path_override=a.path_override) as con:
        nfe, nfse, ausentes = ler(con, a.desde)

    por_empresa = Counter()
    for chave, n in nfse.items():
        por_empresa[chave[0]] += n
    for e in sorted(set(nfe) | set(por_empresa)):
        print(f"empresa {e} do Delphi: {veredito(nfe[e], por_empresa[e])} · NF-e {nfe[e]} · NFS-e {por_empresa[e]}")
    if not nfe and not nfse:
        print("nenhuma nota no período")
    if ausentes:
        print("colunas que este banco não tem:", ", ".join(ausentes))

    with open(a.out, "w", newline="", encoding="utf-8") as f:
        w = csv.writer(f, lineterminator="\n")
        w.writerow(COLUNAS)
        w.writerows([*chave, n] for chave, n in nfse.most_common())
    print(f"{len(nfse)} combinações de serviço → {a.out}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
