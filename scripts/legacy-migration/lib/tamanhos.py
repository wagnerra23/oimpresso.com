"""Texto maior que a coluna do MySQL: o banco recusaria a linha inteira.

O tamanho vem do próprio banco (SHOW COLUMNS); no dry-run, que não conecta, do database/schema/mysql-schema.sql.
O valor é cortado no tamanho da coluna, e o inteiro vai para um CSV no --output-dir (tem dado pessoal: não vai
para o git).
"""
from __future__ import annotations

import csv
import re
from collections import Counter
from datetime import datetime
from pathlib import Path

SCHEMA = Path(__file__).resolve().parents[3] / "database" / "schema" / "mysql-schema.sql"


def tipos_do_schema(tabela: str) -> list[tuple[str, str]]:
    """[(coluna, tipo)] pelo schema versionado, na ordem da tabela. Vazio se ela não está lá."""
    achado = SCHEMA.exists() and re.search(rf"CREATE TABLE `{tabela}` \((.*?)\n\) ENGINE", SCHEMA.read_text(encoding="utf-8"), re.S)
    return re.findall(r"^\s+`(\w+)` (\w+(?:\([^)]*\))?)", achado.group(1), re.M) if achado else []


def tamanhos(con, tabela: str) -> dict[str, int]:
    """Coluna de texto → quantas letras cabem. `con` é a conexão do MySQL, ou None no dry-run."""
    if con is None:
        tipos = tipos_do_schema(tabela)
    else:
        with con.cursor() as cur:
            cur.execute(f"SHOW COLUMNS FROM {tabela}")
            tipos = [(r["Field"], r["Type"]) for r in cur.fetchall()]
    achados = ((coluna, re.match(r"(?:var)?char\((\d+)\)", str(tipo).lower())) for coluna, tipo in tipos)
    return {coluna: int(m.group(1)) for coluna, m in achados if m}


class Cortes:
    """Faz o texto caber na tabela e guarda o que foi cortado."""

    def __init__(self, con, tabela: str):
        self.tabela, self.cabe = tabela, tamanhos(con, tabela)
        self.cortados: dict[tuple[str, str], str] = {}  # (registro, coluna) -> valor inteiro

    def passa(self, coluna: str, valor) -> bool:
        return isinstance(valor, str) and len(valor) > self.cabe.get(coluna, len(valor))

    def caber(self, dados: dict, registro) -> dict:
        """Os mesmos dados, com o texto grande demais cortado. `registro` identifica a linha no CSV."""
        for coluna, valor in dados.items():
            if self.passa(coluna, valor):
                self.cortados[(str(registro), coluna)] = valor
        return {c: v[: self.cabe[c]] if self.passa(c, v) else v for c, v in dados.items()}

    def relatar(self, output_dir, nome: str, business_id: int) -> int:
        """Mostra na tela quantos por coluna e lista no CSV. Devolve quantos valores foram cortados."""
        if not self.cortados:
            return 0
        pasta = Path(output_dir)
        pasta.mkdir(parents=True, exist_ok=True)
        arquivo = pasta / f"cortados-{nome}-biz{business_id}-{datetime.now():%Y%m%d-%H%M%S}.csv"
        with arquivo.open("w", encoding="utf-8", newline="") as f:
            w = csv.writer(f, delimiter=";")
            w.writerow(["registro", "coluna", "cabe", "valor_inteiro", "gravado"])
            w.writerows((r, c, self.cabe[c], v, v[: self.cabe[c]]) for (r, c), v in self.cortados.items())
        por_coluna = ", ".join(f"{c} {n}" for c, n in Counter(c for _, c in self.cortados).most_common())
        print(f"\n[Cortados] {len(self.cortados)} valor(es) maiores que a coluna de {self.tabela} ({por_coluna}). "
              f"O inteiro está em {arquivo}")
        return len(self.cortados)
