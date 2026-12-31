"""Cópia em memória das tabelas de UMA empresa, para rodar os importadores sem gravar no oimpresso.

Do MySQL só saem SHOW e SELECT, numa conexão READ ONLY, e quem fala com ela é só o `LeitorMySQL`, que não
tem como mandar outra coisa. O importador recebe a `Replica`: um SQLite em memória, que some no fim. Ele
nunca recebe a conexão do MySQL, então não existe caminho de gravação, nem com erro no importador.

A cópia repete do banco real o que recusa linha: NOT NULL, índice único, tamanho do texto e lista do ENUM.
"""
from __future__ import annotations

import re
import sqlite3
import types
import unicodedata
from collections import Counter
from contextlib import contextmanager
from datetime import date, datetime, timedelta
from decimal import Decimal

# Tabela sem business_id: por onde ela chega na empresa. Tabela fora daqui e sem business_id é recusada.
PELO_PAI = {
    "variations": ("product_id", "products"),
    "product_variations": ("product_id", "products"),
    "variation_location_details": ("product_id", "products"),
    "product_locations": ("product_id", "products"),
    "transaction_sell_lines": ("transaction_id", "transactions"),
    "purchase_lines": ("transaction_id", "transactions"),
}
# Colunas por onde os importadores procuram uma linha de cada vez: sem índice, a simulação grande não acaba.
BUSCA_RAPIDA = {"transactions": ("ref_no",), "products": ("sku", "officeimpresso_codigo"), "contacts": ("legacy_id", "tax_number")}
# Onde o acento aparece numa procura. Nas outras o NOCASE do SQLite basta, e é bem mais rápido.
TEXTO_LIVRE = {"sku", "sub_sku", "officeimpresso_codigo", "codigo", "name", "short_name"}
SEM_COMPARAR = {"created_at", "updated_at"}
SO_ESTAS_COLUNAS = {"users": ("id", "business_id", "deleted_at")}  # senha de ninguém sai do banco


class ForaDaSimulacao(RuntimeError):
    """O importador pediu algo que a simulação não sabe repetir. Melhor parar do que dar número errado."""


def valor(v):
    """Como o SQLite guarda o que o pymysql e o Firebird entregam."""
    if isinstance(v, Decimal):
        return float(v)
    if isinstance(v, datetime):
        return v.strftime("%Y-%m-%d %H:%M:%S")
    if isinstance(v, date):
        return v.isoformat()
    if isinstance(v, timedelta):
        return str(v)
    return int(v) if isinstance(v, bool) else v


def igual_no_mysql(texto: str) -> str:
    """Dois textos com o mesmo resultado aqui são iguais para o MySQL (utf8mb4_unicode_ci)."""
    if texto.isascii():
        return texto.rstrip(" ").lower()
    solto = unicodedata.normalize("NFKD", texto.rstrip(" "))
    return "".join(c for c in solto if not unicodedata.combining(c)).casefold()


def _comparar(a: str, b: str) -> int:
    x, y = igual_no_mysql(a), igual_no_mysql(b)
    return (x > y) - (x < y)


def aspas(nomes) -> str:
    return ", ".join(f'"{n}"' for n in nomes)


class LeitorMySQL:
    """O único que toca no MySQL. Monta os próprios SELECT: nunca recebe SQL de fora."""

    def __init__(self, con, business_id: int):
        self._con, self.biz = con, int(business_id)
        self._linhas("START TRANSACTION READ ONLY")

    def _linhas(self, sql: str, params=()) -> list[dict]:
        cur = self._con.cursor()
        cur.execute(sql, params)
        linhas = list(cur.fetchall())
        cur.close()
        return linhas

    def existe(self, tabela: str) -> bool:
        return bool(self._linhas("SHOW TABLES LIKE %s", (tabela,)))

    def colunas(self, tabela: str) -> list[dict]:
        todas = self._linhas(f"SHOW COLUMNS FROM `{self._nome(tabela)}`")
        return [c for c in todas if c["Field"] in SO_ESTAS_COLUNAS.get(tabela, (c["Field"],))]

    def indices(self, tabela: str) -> list[tuple[bool, list[str]]]:
        """[(é único, colunas)]: o único recusa repetido como no MySQL, e todos mantêm a busca rápida."""
        nomes: dict[str, list] = {}
        for i in self._linhas(f"SHOW INDEX FROM `{self._nome(tabela)}`"):
            if i["Key_name"] != "PRIMARY":
                nomes.setdefault(i["Key_name"], []).append(i)
        saida = []
        for partes in nomes.values():
            partes.sort(key=lambda i: int(i["Seq_in_index"]))
            colunas = [i["Column_name"] for i in partes]
            if all(colunas) and tabela not in SO_ESTAS_COLUNAS:
                saida.append((not int(partes[0]["Non_unique"]) and not any(i.get("Sub_part") for i in partes), colunas))
        return saida

    def registros(self, tabela: str, colunas: list[str]) -> list[dict]:
        t = self._nome(tabela)
        if tabela == "business":
            onde = "t.id=%s"
        elif "business_id" in colunas:
            onde = "t.business_id=%s"
        elif tabela in PELO_PAI:
            coluna, pai = PELO_PAI[tabela]
            onde = f"t.{coluna} IN (SELECT id FROM {pai} WHERE business_id=%s)"
        else:
            raise ForaDaSimulacao(f"a tabela {tabela} não tem business_id: não dá para ler só a empresa {self.biz}")
        return self._linhas(f"SELECT {', '.join(f't.`{c}`' for c in colunas)} FROM `{t}` t WHERE {onde}", (self.biz,))

    @staticmethod
    def _nome(tabela: str) -> str:
        if not re.fullmatch(r"\w+", tabela):
            raise ForaDaSimulacao(f"nome de tabela estranho: {tabela!r}")
        return tabela

    def fechar(self) -> None:
        self._con.rollback()
        self._con.close()


class Cursor:
    def __init__(self, replica: "Replica"):
        self._r, self._c = replica, replica.sqlite.cursor()

    def execute(self, sql, params=()):
        self._r.executar(self._c, sql, params or ())
        return self._c.rowcount

    def _linha(self, linha):
        return None if linha is None else dict(zip([d[0] for d in self._c.description], linha))

    def fetchone(self):
        return self._linha(self._c.fetchone())

    def fetchall(self):
        return [self._linha(l) for l in self._c.fetchall()]

    def __iter__(self):
        return iter(self.fetchall())

    def __enter__(self):
        return self

    def __exit__(self, *_):
        return False

    def close(self):
        pass

    description = property(lambda s: s._c.description)
    rowcount = property(lambda s: s._c.rowcount)
    lastrowid = property(lambda s: s._c.lastrowid)


class Replica:
    """Faz o papel da conexão do pymysql para o importador."""

    def __init__(self, leitor: LeitorMySQL):
        self.leitor = leitor
        self.sqlite = sqlite3.connect(":memory:")
        self.sqlite.create_collation("MYSQL", _comparar)
        self.tipos: dict[str, dict[str, str]] = {}  # tabela copiada -> coluna -> tipo no MySQL
        self._ausentes: set[str] = set()

    # -- o que o importador usa -----------------------------------------------------------------
    def cursor(self, *_):
        return Cursor(self)

    def commit(self):
        self.sqlite.commit()

    def rollback(self):
        self.sqlite.rollback()

    def close(self):
        pass  # o próximo importador continua de onde este parou

    # -- por dentro -----------------------------------------------------------------------------
    def traduzir(self, sql: str) -> str:
        s = " ".join(sql.split())
        s = re.sub(r"\bNOW\(\)", "CURRENT_TIMESTAMP", s).replace(" FOR UPDATE", "")
        s = re.sub(r"\bGREATEST\(", "MAX(", s)
        m = re.fullmatch(r"UPDATE (\w+) (\w+) INNER JOIN (\w+ \w+) ON (.+?) SET (.+) WHERE (.+)", s)
        if m:
            tabela, apelido, outra, liga, campos, filtro = m.groups()
            s = (f"UPDATE {tabela} AS {apelido} SET {campos.replace(apelido + '.', '')} "
                 f"WHERE EXISTS (SELECT 1 FROM {outra} WHERE {liga} AND {filtro})")
        return s.replace("%s", "?").replace("%%", "%")

    def executar(self, cur, sql: str, params) -> None:
        m = re.fullmatch(r"\s*SHOW TABLES LIKE '(\w+)'\s*", sql)
        if m:
            cur.execute("SELECT ? AS nome WHERE ?", (m.group(1), self.leitor.existe(m.group(1))))
            return
        m = re.fullmatch(r"SHOW COLUMNS FROM (\w+)", sql)
        if m:  # o tamanho das colunas (lib/tamanhos.py), pedido ao leitor: a cópia não guarda varchar(n)
            colunas = [(c["Field"], c["Type"]) for c in self.leitor.colunas(m.group(1))]
            cur.execute(" UNION ALL ".join(["SELECT ? AS Field, ? AS Type"] * len(colunas)), [v for c in colunas for v in c])
            return
        traduzido, valores = self.traduzir(sql), tuple(valor(p) for p in params)
        for _ in range(12):  # cada volta copia uma tabela que o comando cita pela primeira vez
            try:
                cur.execute(traduzido, valores)
                return
            except sqlite3.OperationalError as e:
                falta = re.fullmatch(r"no such table: (?:main\.)?(\w+)", str(e))
                if not falta or falta.group(1) in self._ausentes:
                    raise
                self.copiar(falta.group(1))
        raise ForaDaSimulacao(f"comando cita tabelas demais: {sql[:80]}")

    def copiar(self, tabela: str) -> None:
        if tabela in self.tipos:
            return
        if not self.leitor.existe(tabela):
            self._ausentes.add(tabela)
            raise sqlite3.OperationalError(f"no such table: {tabela}")  # no MySQL também daria erro
        colunas = self.leitor.colunas(tabela)
        nomes = [c["Field"] for c in colunas]
        registros = self.leitor.registros(tabela, nomes)
        self.tipos[tabela] = {c["Field"]: str(c["Type"]).lower() for c in colunas}
        self.sqlite.execute(f"CREATE TABLE {tabela} ({', '.join(map(self._coluna, colunas))})")
        # business_id e a coluna juntas: só com ela, o SQLite prefere varrer a empresa inteira.
        buscas = [(False, ["business_id", c]) for c in BUSCA_RAPIDA.get(tabela, ()) if c in nomes]
        for n, (unico, cols) in enumerate(self.leitor.indices(tabela) + buscas):
            self.sqlite.execute(f"CREATE {'UNIQUE ' if unico else ''}INDEX i{n}_{tabela} ON {tabela} ({aspas(cols)})")
        self.sqlite.executemany(f"INSERT INTO {tabela} ({aspas(nomes)}) VALUES ({', '.join('?' * len(nomes))})",
                                [tuple(valor(r[n]) for n in nomes) for r in registros])
        self.sqlite.execute(f"CREATE TABLE antes_{tabela} AS SELECT * FROM {tabela}")
        if "id" in nomes:
            self.sqlite.execute(f"CREATE INDEX antes_id_{tabela} ON antes_{tabela} (id)")

    @staticmethod
    def _coluna(c: dict) -> str:
        nome, tipo = c["Field"], str(c["Type"]).lower()
        if nome == "id":
            return "id INTEGER PRIMARY KEY AUTOINCREMENT"  # id apagado não volta, como no MySQL
        nome = f'"{nome}"'
        if re.match(r"(tiny|small|medium|big)?int|decimal|double|float", tipo):
            sql = f"{nome} NUMERIC"
        else:
            sql = f"{nome} TEXT COLLATE {'MYSQL' if c['Field'] in TEXTO_LIVRE else 'NOCASE'}"
        if str(c["Null"]).upper() == "NO":
            sql += " NOT NULL"
        padrao = c["Default"]
        if padrao is not None and str(padrao).upper() != "NULL":
            texto = str(padrao).strip("'").replace("'", "''")
            sql += " DEFAULT CURRENT_TIMESTAMP" if "current_timestamp" in texto.lower() else f" DEFAULT '{texto}'"
        return sql

    # -- o resultado ----------------------------------------------------------------------------
    def diferenca(self, tabela: str) -> dict:
        """O que os importadores mudaram: {entram, saem: [linha], mudam: [(antes, depois, campos)], regravados: n}.

        Regravada é a linha que o importador apaga e põe de volta igual (itens de compra): só o id troca.
        """
        self.copiar(tabela)
        nomes = list(self.tipos[tabela])

        def linhas(sql):
            return [dict(zip(nomes, l)) for l in self.sqlite.execute(sql)]

        entram = linhas(f"SELECT * FROM {tabela} WHERE id NOT IN (SELECT id FROM antes_{tabela}) ORDER BY id")
        saem = linhas(f"SELECT * FROM antes_{tabela} WHERE id NOT IN (SELECT id FROM {tabela}) ORDER BY id")
        mudam, difere = [], " OR ".join(f'a."{n}" IS NOT d."{n}"' for n in nomes if n not in SEM_COMPARAR)
        for l in self.sqlite.execute(f"SELECT a.*, d.* FROM antes_{tabela} a JOIN {tabela} d ON d.id = a.id "
                                     f"WHERE {difere} ORDER BY a.id"):
            antes, depois = dict(zip(nomes, l)), dict(zip(nomes, l[len(nomes):]))
            campos = [n for n in nomes if n not in SEM_COMPARAR
                      and self._igualar(tabela, n, antes[n]) != self._igualar(tabela, n, depois[n])]
            if campos:
                mudam.append((antes, depois, campos))
        def conteudo(l):
            return tuple(self._igualar(tabela, n, l[n]) for n in nomes if n != "id" and n not in SEM_COMPARAR)

        iguais = Counter(map(conteudo, entram)) & Counter(map(conteudo, saem)) if saem else Counter()
        regravados = sum(iguais.values())
        if regravados:
            def sem_os_iguais(linhas):
                falta = iguais.copy()
                sobra = []
                for l in linhas:
                    c = conteudo(l)
                    if falta[c] > 0:
                        falta[c] -= 1
                    else:
                        sobra.append(l)
                return sobra

            entram, saem = sem_os_iguais(entram), sem_os_iguais(saem)
        return {"entram": entram, "saem": saem, "mudam": mudam, "regravados": regravados}

    def _igualar(self, tabela, coluna, v):
        """O mesmo valor escrito de dois jeitos não é mudança: 10 e 10.0000, a data com e sem hora."""
        tipo = self.tipos[tabela][coluna]
        casas = re.match(r"decimal\(\d+,(\d+)\)", tipo)
        if v is None or v == "":
            return v
        if casas:
            return round(float(v), int(casas.group(1)))
        if tipo.startswith(("datetime", "timestamp")):
            return str(v) if len(str(v)) > 10 else f"{v} 00:00:00"
        if tipo == "date":
            return str(v)[:10]
        return v

    def nao_cabem(self, tabela: str, linhas: list[dict]) -> Counter:
        """Valor que o MySQL recusaria: texto maior que o campo, ou fora da lista do ENUM."""
        motivos: Counter = Counter()
        for coluna, tipo in self.tipos[tabela].items():
            tamanho = re.match(r"(?:var)?char\((\d+)\)", tipo)
            lista = re.findall(r"'((?:[^']|'')*)'", tipo) if tipo.startswith("enum") else None
            for l in linhas if tamanho or lista else ():
                v = l[coluna]
                if v is not None and (len(str(v)) > int(tamanho.group(1)) if tamanho else str(v).lower() not in lista):
                    motivos[f"{tabela}.{coluna}: " + (f"maior que {tamanho.group(1)} letras" if tamanho else "valor fora da lista")] += 1
        return motivos


class DelphiSoLeitura:
    """O banco do Delphi para o importador: só passa SELECT."""

    def __init__(self, con):
        self._con = con

    def cursor(self, *a):
        return _CursorSoLeitura(self._con.cursor(*a))


class _CursorSoLeitura:
    def __init__(self, cur):
        self._cur = cur

    def execute(self, sql, *params):
        if not re.match(r"\s*SELECT\b", sql, re.I):
            raise ForaDaSimulacao(f"o importador tentou gravar no Delphi: {sql[:60]}")
        return self._cur.execute(sql, *params)

    def __iter__(self):
        return iter(self._cur)

    def __enter__(self):
        return self

    def __exit__(self, *_):
        self._cur.close()
        return False

    def __getattr__(self, nome):  # fetchone, fetchall, description, close
        if nome.startswith("execut") or nome == "callproc":
            raise ForaDaSimulacao(f"{nome} não existe na simulação")
        return getattr(self._cur, nome)


def modulos_de_simulacao(replica: Replica, delphi: DelphiSoLeitura, leitor_firebird) -> dict:
    """O que o importador recebe quando faz `import pymysql` e `from lib.firebird_reader import ...`."""
    @contextmanager
    def firebird_connect(*_a, **_k):
        yield delphi

    firebird = types.ModuleType("lib.firebird_reader")
    firebird.__dict__.update({k: v for k, v in vars(leitor_firebird).items() if not k.startswith("__")})
    firebird.firebird_connect = firebird_connect
    cursores, erros, pymysql = (types.ModuleType(n) for n in ("pymysql.cursors", "pymysql.err", "pymysql"))
    cursores.DictCursor = object
    erros.IntegrityError, erros.OperationalError = sqlite3.IntegrityError, sqlite3.OperationalError
    pymysql.cursors, pymysql.err, pymysql.connect = cursores, erros, lambda **_: replica
    return {"pymysql": pymysql, "pymysql.cursors": cursores, "pymysql.err": erros, "lib.firebird_reader": firebird}
