"""
Extrai do Firebird (SÓ LEITURA) a tributação que o Delphi aplica de fato e gera o CSV aceito por
`php artisan nfe:importar-regras-csv` (ImportRegrasCsvService, colunas opcionais crt/reducao_base/mva).

Por que não a tabela REGRA_TRIBUTARIA: medido no Sabor Brasil (VERSAO_BANCO 1514, 2026-10-29), as 22
linhas dela são o modelo de fábrica — DT_ALTERACAO nula nas 22, 0 linhas em REGRA_TRIBUTARIA_IMPOSTO,
0 em PRODUTO_REGRA_TRIBUTARIA e 0 em GRUPO_REGRA_TRIBUTARIA. Nenhuma nota passou por elas. Quem decide
CST, CFOP, alíquota e redução é NF_NATUREZA_OPERACAO_PRODGRUPO (natureza de operação × grupo de
produto); o produto aponta o grupo, e a regra do oimpresso é por NCM.

Uso (o default é o que o Sabor Brasil emite hoje):
    python extract-regras-fiscais.py --alias Camargo --uf SP \
        --natureza 998:3 --natureza 999:1 \
        --out data/sabor-brasil-regras-fiscais.csv

`--natureza NAT:CRT` diz qual natureza vira regra de qual regime. É escolha fiscal, não técnica: o
relatório imprime as outras naturezas usadas desde 2024 para quem decide comparar. A mesma natureza pode
vir duas vezes, uma por regime. CRT 2 (Simples acima do sublimite) e 3 usam CST; 1 e 4 (MEI) usam CSOSN.

Natureza de fora do estado (CFOP 6xxx) sai com `uf_destino` vazio, que a emissão lê como "qualquer UF sem
regra própria". O Delphi guarda uma alíquota só por natureza, e a interestadual muda com o destino (7% ou
12%, Resolução do Senado 22/1989): o relatório avisa, e a UF que foge do valor precisa de regra própria.
"""

from __future__ import annotations

import argparse
import io
import csv
import sys
from collections import defaultdict
from pathlib import Path

sys.stdout = io.TextIOWrapper(sys.stdout.buffer, encoding="utf-8")

sys.path.insert(0, str(Path(__file__).resolve().parent / "lib"))
from firebird_reader import firebird_connect, query  # noqa: E402

CST_VALIDOS = {"00", "10", "20", "30", "40", "41", "50", "51", "60", "70", "90"}
CSOSN_VALIDOS = {"101", "102", "103", "201", "202", "203", "300", "400", "500", "900"}
COLUNAS = ["ncm", "uf_origem", "uf_destino", "cfop", "csosn", "cst", "aliquota_icms",
           "aliquota_pis", "aliquota_cofins", "aliquota_ipi", "crt", "reducao_base", "mva", "operacao",
           "cst_pis", "cst_cofins"]
# R-NFE-025b: CST de saída do PIS/COFINS que a emissão monta. PIS_ST/COFINS_ST do Delphi é esse CST.
CST_PIS_COFINS_SAIDA = {"01", "02", "04", "05", "06", "07", "08", "09", "49", "99"}


def cst_pis(v) -> str:
    c = str(v or "").strip()
    c = c.zfill(2) if c.isdigit() else c
    return c if c in CST_PIS_COFINS_SAIDA else ""


def usa_cst(crt: int) -> bool:
    """CRT 2 é Simples que passou do sublimite: recolhe o ICMS pelo regime normal e emite com CST, como o 3."""
    return crt in (2, 3)


def ler_natureza(texto: str) -> tuple[int, int, str]:
    """'998:3' ou '992:3:bonificacao' → (natureza, CRT, operação)."""
    nat, crt, operacao = (texto.split(":") + ["", ""])[:3]
    if not nat.isdecimal() or crt not in ("1", "2", "3", "4"):
        raise argparse.ArgumentTypeError(f"'{texto}' não é NAT:CRT[:operacao], com CRT de 1 a 4")
    return int(nat), int(crt), operacao


def frac(v) -> str:
    return "" if v in (None, 0) else f"{float(v) / 100:.4f}"


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--alias", required=True)
    ap.add_argument("--password", default="masterkey")
    ap.add_argument("--uf", default="SP")
    ap.add_argument("--natureza", action="append", required=True, type=ler_natureza, help="NAT:CRT[:operacao], ex 998:3 ou 992:3:bonificacao")
    ap.add_argument("--out", required=True)
    a = ap.parse_args()

    with firebird_connect(a.alias, password_override=a.password) as con:
        inertes = query(con, "SELECT (SELECT COUNT(*) FROM REGRA_TRIBUTARIA) R, "
                             "(SELECT COUNT(*) FROM REGRA_TRIBUTARIA WHERE DT_ALTERACAO IS NOT NULL) E, "
                             "(SELECT COUNT(*) FROM REGRA_TRIBUTARIA_IMPOSTO) I, "
                             "(SELECT COUNT(*) FROM PRODUTO_REGRA_TRIBUTARIA) P, "
                             "(SELECT COUNT(*) FROM GRUPO_REGRA_TRIBUTARIA) G FROM RDB$DATABASE")[0]
        print(f"REGRA_TRIBUTARIA: {inertes['R']} linhas · {inertes['E']} editadas · impostos {inertes['I']}"
              f" · vínculos produto {inertes['P']} · grupo {inertes['G']}  → não carregadas")
        usadas = query(con, "SELECT NF_CODNATUREZA_OPERACAO NAT, COUNT(*) N FROM VENDA "
                            "WHERE DT_EMISSAO >= '2024-01-01' AND NF_STATUS IN ('Confirmada','Autorizada') "
                            "GROUP BY 1 ORDER BY 2 DESC")
        print("naturezas com nota desde 2024:", ", ".join(f"{u['NAT']}={u['N']}" for u in usadas))

        ncms = defaultdict(set)
        for r in query(con, "SELECT TRIM(CODPRODUTO_GRUPO) G, TRIM(CODNF_NCM) NCM FROM PRODUTO "
                            "WHERE CODNF_NCM IS NOT NULL AND CHAR_LENGTH(TRIM(CODNF_NCM)) = 8"):
            ncms[r["NCM"]].add(r["G"])

        linhas, vistos = [], {}
        for nat, crt, operacao in a.natureza:
            for r in query(con, "SELECT TRIM(CODPRODUTO_GRUPO) G, TRIM(CODNF_CST) CST, TRIM(CODNF_CFOP) CFOP, "
                                "PREDBC, PICMS, CALCULA_ICMS, CALCULA_ICMS_ST, PMVAST, PIS_PPIS, COFINS_PCOFINS, IPI_PIPI, PIS_ST, COFINS_ST FROM NF_NATUREZA_OPERACAO_PRODGRUPO "
                                "WHERE CODNF_NATUREZA_OPERACAO = ? AND ATIVO = 'S'", (nat,)):
                codigo, cfop = r["CST"] or "", r["CFOP"] or ""
                valido = codigo in (CST_VALIDOS if usa_cst(crt) else CSOSN_VALIDOS)
                if not valido or len(cfop) != 4:
                    print(f"  pulado nat {nat} grupo {r['G']}: código {codigo or '-'} / CFOP {cfop or '-'} fora do regime {crt}")
                    continue
                for ncm in sorted(n for n, gs in ncms.items() if r["G"] in gs):
                    destino = "" if cfop.startswith("6") else a.uf
                    chave = (ncm, crt, operacao, destino)
                    if chave in vistos:
                        print(f"  CONFLITO NCM {ncm} regime {crt}: grupo {vistos[chave]} e {r['G']} — mantido o 1º")
                        continue
                    vistos[chave] = r["G"]
                    st = r["CALCULA_ICMS_ST"] == "S"
                    sem_icms = r["CALCULA_ICMS"] == "N"  # o Delphi não calcula ICMS nesta natureza × grupo
                    linhas.append({
                        "ncm": ncm, "uf_origem": a.uf, "uf_destino": destino, "cfop": cfop,
                        "csosn": "" if usa_cst(crt) else codigo, "cst": codigo if usa_cst(crt) else "",
                        "aliquota_icms": "0" if sem_icms else (frac(r["PICMS"]) or "0"), "aliquota_pis": frac(r["PIS_PPIS"]) or "0",
                        "aliquota_cofins": frac(r["COFINS_PCOFINS"]) or "0", "aliquota_ipi": frac(r["IPI_PIPI"]) or "0", "crt": str(crt), "reducao_base": "" if sem_icms else frac(r["PREDBC"]),
                        "mva": frac(r["PMVAST"]) if st else "", "operacao": operacao,
                        "cst_pis": cst_pis(r["PIS_ST"]), "cst_cofins": cst_pis(r["COFINS_ST"]),
                    })
                    if (r["PIS_ST"] or r["COFINS_ST"]) and not (linhas[-1]["cst_pis"] and linhas[-1]["cst_cofins"]):
                        print(f"  nat {nat} grupo {r['G']}: CST PIS/COFINS {r['PIS_ST']}/{r['COFINS_ST']} fora da saída — vai vazio (07)")

    fora = [(x["ncm"], x["crt"], x["operacao"]) for x in linhas if not x["uf_destino"]]
    if fora:
        aliquotas = sorted({x["aliquota_icms"] for x in linhas if not x["uf_destino"]})
        print(f"CONFERIR {len(fora)} regra(s) interestadual(is), alíquota(s) {', '.join(aliquotas)}: valem para toda UF "
              "sem regra própria. Destino com outra alíquota interestadual precisa de regra da UF.")
        so_fora = sorted(set(fora) - {(x["ncm"], x["crt"], x["operacao"]) for x in linhas if x["uf_destino"]})
        for ncm, crt, _ in so_fora:
            print(f"  NCM {ncm} regime {crt}: sem regra de dentro de {a.uf}, a venda no estado sairia com CFOP 6")
    if any(crt == 4 for _, crt, _ in a.natureza):
        print("CONFERIR: o nfe:importar-regras-csv ainda recusa crt 4 (aceita 1, 2 e 3)")

    with open(a.out, "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=COLUNAS, lineterminator="\n")
        w.writeheader()
        w.writerows(sorted(linhas, key=lambda x: (x["crt"], x["ncm"])))
    print(f"{len(linhas)} regras → {a.out}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
