"""Bancos de mentira para testar os importadores sem Firebird e sem MySQL.

Os dois lados são SQLite em memória. As tabelas do oimpresso saem de
database/schema/mysql-schema.sql, então coluna que não existe, ou NOT NULL esquecido,
derruba o teste como derrubaria o MySQL.
"""
import importlib.util
import io
import re
import sqlite3
import sys
import types
from contextlib import contextmanager, redirect_stderr, redirect_stdout
from pathlib import Path
from unittest import mock

PASTA = Path(__file__).resolve().parents[1]
SCHEMA = PASTA.parents[1] / "database" / "schema" / "mysql-schema.sql"


def corpo_mysql(tabela: str) -> str:
    return re.search(rf"CREATE TABLE `{tabela}` \((.*?)\n\) ENGINE", SCHEMA.read_text(encoding="utf-8"), re.S).group(1)


def colunas_mysql(tabela: str) -> list[str]:
    corpo = corpo_mysql(tabela)
    cols = []
    for nome, resto in re.findall(r"^\s+`(\w+)` (.*?),?$", corpo, re.M):
        if "AUTO_INCREMENT" in resto:
            cols.append(f"{nome} INTEGER PRIMARY KEY")
            continue
        padrao = re.search(r"DEFAULT ('[^']*'|[\d.]+)", resto)
        padrao = padrao.group(1) if padrao else ("CURRENT_TIMESTAMP" if "DEFAULT current_timestamp()" in resto else None)
        tamanho = re.match(r"(?:var)?char\((\d+)\)", resto)  # texto maior que a coluna derruba, como no MySQL
        cols.append(nome + (" NOT NULL" if "NOT NULL" in resto else "") + (f" DEFAULT {padrao}" if padrao else "")
                    + (f" CHECK (LENGTH({nome}) <= {tamanho.group(1)})" if tamanho else ""))
    return cols


class Cursor:
    def __init__(self, con, traduz, dicionario):
        self.c, self.traduz, self.dicionario = con.cursor(), traduz, dicionario

    def execute(self, sql, params=()):
        self.c.execute(self.traduz(sql), tuple(params))
        return self.c.rowcount

    def _linha(self, r):
        return dict(zip([d[0] for d in self.c.description], r)) if r is not None and self.dicionario else r

    def fetchone(self):
        return self._linha(self.c.fetchone())

    def fetchall(self):
        return [self._linha(r) for r in self.c.fetchall()]

    def __iter__(self):
        return iter(self.fetchall())

    def __enter__(self):
        return self

    def __exit__(self, *_):
        return False

    def close(self):
        pass

    description = property(lambda s: s.c.description)
    rowcount = property(lambda s: s.c.rowcount)
    lastrowid = property(lambda s: s.c.lastrowid)


class Banco:
    """Conexão que não fecha de verdade: o teste ainda vai olhar o que ficou gravado."""

    def __init__(self, mysql: bool):
        self.con = sqlite3.connect(":memory:")
        self.mysql = mysql
        self.trava = "1"     # resposta do GET_LOCK ("0" = outra execução segura a empresa)
        self.fechadas = 0    # quantas vezes o importador fechou esta conexão depois do GET_LOCK

    hora = "2026-12-01 10:00:00"  # o relógio do servidor do Delphi de mentira
    log_bin = (0, "ROW")  # (@@log_bin, @@binlog_format) que o servidor de mentira responde

    def traduz(self, sql):
        if self.mysql:
            # O SQLite não tem leitura travada: numa conexão só, o FOR UPDATE não muda o resultado. A trava
            # é provada no MariaDB, com uma segunda conexão (test_import_financeiro_separar_mariadb.py).
            # GET_LOCK (uma execução por empresa) só existe no MySQL; o teste da trava roda no MariaDB.
            if sql.startswith("SELECT @@log_bin"):
                return f"SELECT {self.log_bin[0]} AS log_bin, '{self.log_bin[1]}' AS formato"
            if sql.startswith("SET SESSION TRANSACTION ISOLATION LEVEL"):
                self.isolamento = sql.rsplit("LEVEL ", 1)[1]  # o SQLite não tem; o teste confere o pedido
                return "SELECT 1"
            if sql == "START TRANSACTION READ ONLY":  # o SQLite não tem; o teste confere que pediu e que nada mudou
                self.so_leitura = True
                return "SELECT 1"
            if sql.startswith("SHOW COLUMNS FROM "):  # o tamanho das colunas, do mesmo schema das tabelas
                tipos = re.findall(r"^\s+`(\w+)` (\w+(?:\([^)]*\))?)", corpo_mysql(sql.split()[-1]), re.M)
                return " UNION ALL ".join(f"""SELECT '{c}' AS Field, '{t.replace("'", "''")}' AS Type""" for c, t in tipos)
            if "GET_LOCK" in sql:
                self.fechadas = 0  # conta só o que fecha depois de pedir a trava
            sql = re.sub(r"GET_LOCK\('[^']*', 0\)", self.trava, sql)
            return sql.replace("%s", "?").replace("NOW()", "CURRENT_TIMESTAMP").replace(" FOR UPDATE", "")
        if "'NOW'" in sql:
            return f"SELECT '{self.hora}'"
        # Firebird: CAST(x AS DATE) devolve data; no SQLite viraria número. A coluna já é DATE aqui.
        sql = re.sub(r"CAST\((\w+) AS DATE\)", r"\1", sql)
        m = re.search(r"SELECT\s+FIRST\s+(\d+)", sql)
        return sql if not m else re.sub(r"FIRST\s+\d+", "", sql, count=1) + f" LIMIT {m.group(1)}"

    def cursor(self, *_):
        return Cursor(self.con, self.traduz, self.mysql)

    def tabela(self, nome, colunas, linhas=()):
        self.con.execute(f"CREATE TABLE {nome} ({', '.join(colunas)})")
        for linha in linhas:
            self.con.execute(f"INSERT INTO {nome} VALUES ({','.join('?' * len(linha))})", linha)

    def ver(self, sql):
        return self.con.execute(sql).fetchall()

    commit = lambda self: self.con.commit()
    rollback = lambda self: self.con.rollback()
    def close(self):
        self.fechadas += 1


def rodar(script: str, delphi: Banco, oimpresso: Banco, *args: str) -> tuple[int, str]:
    """Roda o main() do script com os dois bancos de mentira. Devolve (código, texto impresso)."""
    @contextmanager
    def firebird_connect(*_a, **_k):
        yield delphi

    leitor = types.ModuleType("lib.firebird_reader")
    leitor.firebird_connect = firebird_connect
    leitor.query = lambda *_a, **_k: []  # o import-vendas importa, mas o main() não usa
    leitor.has_column = lambda *_a, **_k: True  # o import-contacts-from-venda importa, o main() não usa
    leitor.sem_controles = lambda t: "".join(c for c in t if not 0x80 <= ord(c) <= 0x9F) if isinstance(t, str) else t
    # A carga confere que o autor (created_by) é usuário da empresa alvo (lib/usuario.py). O teste que
    # não monta a tabela users ganha os usuários 1 a 9, todos da empresa do --target-business; quem testa essa
    # regra monta a tabela antes.
    if oimpresso is not None and oimpresso.mysql and "--target-business" in args and not oimpresso.ver(
            "SELECT name FROM sqlite_master WHERE type='table' AND name='users'"):
        biz = args[args.index("--target-business") + 1]
        oimpresso.tabela("users", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at"], [(i, int(biz), None) for i in range(1, 10)])
        oimpresso.con.commit()  # o rollback do importador não pode levar os usuários junto
    cursores = types.ModuleType("pymysql.cursors")
    cursores.DictCursor = object
    pymysql = types.ModuleType("pymysql")
    pymysql.cursors, pymysql.connect = cursores, lambda **_: oimpresso
    falsos = {"lib.firebird_reader": leitor, "pymysql": pymysql, "pymysql.cursors": cursores}
    saida = io.StringIO()
    with mock.patch.dict(sys.modules, falsos), mock.patch.object(sys, "argv", [script, *args]), \
            mock.patch.object(sys, "path", [str(PASTA), *sys.path]), redirect_stdout(saida), redirect_stderr(saida):
        spec = importlib.util.spec_from_file_location("script_testado", PASTA / script)
        modulo = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(modulo)
        codigo = modulo.main()
    return codigo, saida.getvalue()
