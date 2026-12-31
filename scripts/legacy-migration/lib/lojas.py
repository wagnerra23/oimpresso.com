"""Duas empresas do Delphi (CODEMPRESA) numa empresa só do oimpresso, uma loja para cada.

`--lojas 1:10,2:11` diz que a CODEMPRESA 1 é a loja 10 (business_locations.id) e a 2 é a 11. O mapa é o mesmo
em todas as cargas. Sem ele nada muda. Só valem as empresas do mapa: registro com CODEMPRESA vazia ou de fora
não é gravado, é contado e listado. A CODEMPRESA do item de venda vem vazia: vale a da venda dele.

Número igual nas duas empresas: no Delphi a venda termina com o código da empresa ("12-1"), mas a nota de
entrada pode ser só o sequencial, que cada empresa conta do seu. Para esses números (e só para eles) a loja
entra na chave, senão a segunda empresa gravaria por cima da primeira. Item de número repetido só é ligado
quando diz a própria empresa.
"""
from __future__ import annotations

import argparse
import csv
import sys
from collections import Counter
from datetime import datetime
from pathlib import Path

from lib.codempresa import mesma_empresa

AJUDA_LOJAS = ("CODEMPRESA:location_id, por exemplo 1:10,2:11: cada empresa do Delphi vira uma loja da empresa "
               "alvo. Registro sem empresa ou fora do mapa não é gravado, só listado")


class LojaRecusada(RuntimeError):
    """O mapa não serve para a empresa alvo. A carga para antes de gravar."""


def mapa_de_lojas(texto: str) -> dict[str, int]:
    """'1:10,2:11' → {'1': 10, '2': 11}. É o `type=` da opção --lojas."""
    mapa: dict[str, int] = {}
    for par in texto.split(","):
        empresa, _, loja = (p.strip() for p in par.partition(":"))
        if not (empresa.isdecimal() and loja.isdecimal()):
            raise argparse.ArgumentTypeError(f"'{par.strip()}' não é CODEMPRESA:location_id (exemplo: 1:10,2:11)")
        empresa = str(int(empresa))
        if empresa in mapa:
            raise argparse.ArgumentTypeError(f"a CODEMPRESA {empresa} aparece duas vezes")
        if int(loja) in mapa.values():
            raise argparse.ArgumentTypeError(f"a loja {loja} aparece duas vezes: é uma loja por empresa do Delphi")
        mapa[empresa] = int(loja)
    return mapa


def texto_do_mapa(mapa: dict[str, int]) -> str:
    """O caminho de volta, para repassar a opção a outro script."""
    return ",".join(f"{empresa}:{loja}" for empresa, loja in mapa.items())


def conferir_lojas(cur, business_id: int, mapa: dict[str, int]) -> None:
    """Toda loja do mapa é da empresa alvo e não foi apagada; se não, LojaRecusada. `cur` devolve dict."""
    cur.execute("SELECT id, deleted_at FROM business_locations WHERE business_id=%s", (business_id,))
    dela = {int(r["id"]): r["deleted_at"] for r in cur.fetchall()}
    for empresa, loja in mapa.items():
        if loja not in dela:
            raise LojaRecusada(f"--lojas {empresa}:{loja}: a loja {loja} não é da empresa {business_id}")
        if dela[loja] is not None:
            raise LojaRecusada(f"--lojas {empresa}:{loja}: a loja {loja} foi apagada")


def lojas_da_carga(args, pymysql) -> Lojas:
    """O --lojas do importador, já conferido no banco quando a carga grava. Chamar antes de qualquer gravação."""
    if args.lojas and getattr(args, "codempresa", None) is not None:
        raise LojaRecusada("use --lojas ou --codempresa, não os dois: o mapa já diz quais empresas entram")
    if args.lojas and args.target in ("local", "prod") and pymysql is not None:
        con = pymysql.connect(host=args.mysql_host, port=args.mysql_port, user=args.mysql_user,
                              password=args.mysql_password, database=args.mysql_database, charset="utf8mb4",
                              cursorclass=pymysql.cursors.DictCursor)
        try:
            with con.cursor() as cur:
                conferir_lojas(cur, args.target_business, args.lojas)
        finally:
            con.close()
    if args.lojas:
        print(f"  Lojas (CODEMPRESA:loja): {texto_do_mapa(args.lojas)}")
    return Lojas(args.lojas)


class Lojas:
    """O mapa durante uma carga. Sem mapa ele é falso e todos os métodos devolvem o que já valia antes."""

    def __init__(self, mapa: dict[str, int] | None):
        self.mapa = mapa or {}
        self.repetidos: set[str] = set()
        self.fora: dict[tuple[str, str], str] = {}  # (tabela, registro) -> por que não foi gravado

    def __bool__(self) -> bool:
        return bool(self.mapa)

    def loja(self, codempresa) -> int | None:
        return self.mapa.get(str(codempresa).strip()) if codempresa is not None else None

    # -- o que entra ----------------------------------------------------------------------------
    def falta_coluna(self, colunas, tabela: str) -> bool:
        """Avisa e devolve True quando a tabela não diz a empresa: sem isso o mapa não tem como valer."""
        if not self or "CODEMPRESA" in colunas:
            return False
        print(f"[ERRO] --lojas: {tabela} não tem a coluna CODEMPRESA nesta versão do Delphi. Nada gravado.",
              file=sys.stderr)
        return True

    def linhas(self, linhas, nomes: list[str], tabela: str, coluna: str = "CODEMPRESA", registro: str = "CODIGO"):
        """Só as linhas das empresas do mapa; as outras vão para `fora`. Sem mapa, as mesmas linhas."""
        return self._filtrar(linhas, nomes.index(coluna), nomes.index(registro), tabela) if self else linhas

    def _filtrar(self, linhas, empresa: int, registro: int, tabela: str):
        for linha in linhas:
            if self.loja(linha[empresa]) is not None:
                yield linha
                continue
            valor = str(linha[empresa] if linha[empresa] is not None else "").strip()
            self.deixar_fora(tabela, linha[registro], f"CODEMPRESA {valor} fora do mapa" if valor else "CODEMPRESA vazia")

    def deixar_fora(self, tabela: str, registro, motivo: str) -> None:
        self.fora[(tabela, str(registro).strip())] = motivo

    # -- número igual nas duas empresas -----------------------------------------------------------
    def ler_repetidos(self, fb_con, *tabelas: str) -> None:
        """Números (CODIGO) que mais de uma empresa do Delphi usa. Lê a tabela inteira, sem o filtro da carga."""
        for tabela in tabelas if self else ():
            cur = fb_con.cursor()
            try:
                cur.execute(f"SELECT CODIGO, CODEMPRESA FROM {tabela}")
                empresas: dict[str, set] = {}
                for codigo, empresa in cur.fetchall():
                    empresas.setdefault(str(codigo).strip(), set()).add(str(empresa).strip())
            finally:
                cur.close()
            repetidos = {codigo for codigo, quais in empresas.items() if len(quais) > 1}
            if repetidos:
                print(f"[Lojas] {len(repetidos)} número(s) de {tabela} em mais de uma empresa: a loja entra na chave")
            self.repetidos |= repetidos

    def repetido(self, numero) -> bool:
        return str(numero).strip() in self.repetidos

    def chave(self, numero, loja) -> str:
        """Como guardar uma transação num dicionário: pelo número, ou pelo número e a loja se ele se repete."""
        numero = str(numero)
        return f"{numero} (loja {loja})" if self.repetido(numero) else numero

    def filtro(self, numero, loja) -> tuple[str, tuple]:
        """(pedaço do WHERE, parâmetros) para achar a transação do número repetido na loja certa. A que ainda
        não tem loja (carga de antes do mapa) serve se não houver outra."""
        if not self.repetido(numero):
            return "", ()
        return " AND (location_id=%s OR location_id IS NULL) ORDER BY location_id IS NULL", (loja,)

    def so_desta(self, por_chave: dict, numero, loja) -> dict:
        """O mesmo dicionário, ou só a entrada da loja quando o número se repete."""
        if numero is None or not self.repetido(numero):
            return por_chave
        achado = por_chave.get(self.chave(str(numero).strip(), loja))
        return {} if achado is None else {str(numero).strip(): achado}

    def item_e_do_documento(self, tabela: str, item, numero, empresa_do_item, empresa_do_documento) -> bool:
        """O item aponta o documento só pelo número. Se ele se repete, vale a empresa escrita no item."""
        if not self.repetido(numero):
            return True
        if empresa_do_item is None or not str(empresa_do_item).strip():
            self.deixar_fora(tabela, item, f"número em mais de uma empresa, e o item não diz a dele: {str(numero).strip()}")
            return False
        return mesma_empresa(empresa_do_item, empresa_do_documento)

    # -- o relatório ------------------------------------------------------------------------------
    def relatar(self, stats: dict, output_dir, nome: str, business_id: int) -> None:
        """Conta em stats['fora_do_mapa'], mostra na tela e lista no CSV do --output-dir."""
        if not self:
            return
        stats["fora_do_mapa"] = len(self.fora)
        if not self.fora:
            return
        pasta = Path(output_dir)
        pasta.mkdir(parents=True, exist_ok=True)
        arquivo = pasta / f"fora-do-mapa-{nome}-biz{business_id}-{datetime.now():%Y%m%d-%H%M%S}.csv"
        with arquivo.open("w", encoding="utf-8", newline="") as f:
            w = csv.writer(f, delimiter=";")
            w.writerow(["tabela", "registro", "motivo"])
            w.writerows((tabela, registro, motivo) for (tabela, registro), motivo in self.fora.items())
        print(f"\n[Lojas] {len(self.fora)} registro(s) NÃO gravados. Lista: {arquivo}")
        motivos = Counter(m.split(":")[0] for m in self.fora.values())
        for motivo, n in motivos.most_common():
            print(f"        {motivo}: {n}")
