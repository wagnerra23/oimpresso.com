"""A mesma separação, agora contra um MariaDB de verdade (as provas do SQLite rodam aqui de novo).

O SQLite do test_import_financeiro_separar não reproduz três coisas que importam para gravar certo:
- o rowcount do MySQL, que conta só a linha que MUDOU (o pymysql não liga CLIENT.FOUND_ROWS),
  e é nele que o `exige(n == 1)` da gravação se apoia;
- o ENUM de meio_pagamento lido do information_schema de verdade;
- o modo estrito, DECIMAL(22,4) e DATE.

Roda só quando há um MariaDB descartável apontado por variável de ambiente; sem ela, é pulado:
    SEPARAR_MARIADB_HOST=127.0.0.1 SEPARAR_MARIADB_PORT=3306 SEPARAR_MARIADB_USER=root \\
    SEPARAR_MARIADB_PASSWORD=... python -m unittest tests.test_import_financeiro_separar_mariadb
O teste cria e apaga a própria database (`separar_teste`): NUNCA aponte para um banco com dados.
As tabelas fin_* saem do database/schema/mysql-schema.sql (o DDL real, sem as chaves estrangeiras).
"""
import os
import re
import sys
import unittest
from datetime import date, datetime
from decimal import Decimal
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import SCHEMA  # noqa: E402
import test_import_financeiro_separar as base  # noqa: E402

HOST = os.environ.get("SEPARAR_MARIADB_HOST")
DATABASE = "separar_teste"

try:
    import pymysql
    import pymysql.cursors
except ImportError:  # pragma: no cover - só no ambiente sem o driver
    pymysql = None


def ddl_real(tabela: str) -> str:
    corpo = re.search(rf"CREATE TABLE `{tabela}` \(.*?\n\) ENGINE[^;]*;", SCHEMA.read_text(encoding="utf-8"), re.S).group(0)
    linhas = [l for l in corpo.split("\n") if "FOREIGN KEY" not in l]
    texto = "\n".join(linhas)
    return re.sub(r",(\s*\n\) ENGINE)", r"\1", texto)  # a vírgula que sobrou antes do fecha-parêntese


def _normal(v):
    if isinstance(v, Decimal):
        return float(v)
    if isinstance(v, datetime):
        return v.isoformat(sep=" ")
    if isinstance(v, date):
        return v.isoformat()
    return v


class _Execucao:
    def __init__(self, cur):
        self.cur = cur
        self.lastrowid = cur.lastrowid
        self.rowcount = cur.rowcount

    def fetchall(self):
        return self.cur.fetchall()


class _ConTeste:
    """O que os testes chamam como `self.oi.con`: SQL com `?`, como no SQLite."""

    def __init__(self, real):
        self.real = real

    def execute(self, sql, params=()):
        cur = self.real.cursor(pymysql.cursors.Cursor)
        cur.execute(sql.replace("?", "%s"), tuple(params) or None)
        return _Execucao(cur)

    def commit(self):
        self.real.commit()


class MariaDB:
    """Faz o papel do `Banco` dos testes: o importador recebe a conexão real, o teste lê tuplas."""

    def __init__(self, real):
        self.real = real
        self.con = _ConTeste(real)

    def cursor(self, *_):
        return self.real.cursor(pymysql.cursors.DictCursor)

    def ver(self, sql):
        cur = self.real.cursor(pymysql.cursors.Cursor)
        cur.execute(sql)
        return [tuple(_normal(v) for v in r) for r in cur.fetchall()]

    commit = lambda self: self.real.commit()
    rollback = lambda self: self.real.rollback()
    close = lambda self: None


@unittest.skipUnless(HOST and pymysql, "sem MariaDB descartável (SEPARAR_MARIADB_HOST)")
class SepararNoMariaDB(base.SepararColisao):
    """Herda as fixtures e repete no MariaDB as provas que não dependem de SQL do SQLite."""

    def setUp(self):
        real = pymysql.connect(host=HOST, port=int(os.environ.get("SEPARAR_MARIADB_PORT", "3306")),
                               user=os.environ.get("SEPARAR_MARIADB_USER", "root"),
                               password=os.environ.get("SEPARAR_MARIADB_PASSWORD", ""), charset="utf8mb4",
                               autocommit=False)
        with real.cursor() as c:
            c.execute(f"DROP DATABASE IF EXISTS {DATABASE}")
            c.execute(f"CREATE DATABASE {DATABASE}")
            c.execute(f"USE {DATABASE}")
            c.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO'")
            c.execute("CREATE TABLE transactions (id INT PRIMARY KEY AUTO_INCREMENT, business_id INT, ref_no VARCHAR(64))")
            c.execute("CREATE TABLE contacts (id INT PRIMARY KEY AUTO_INCREMENT, business_id INT, legacy_id VARCHAR(64))")
            c.execute("CREATE TABLE accounts_legacy_map (business_id INT, legacy_source VARCHAR(64), "
                      "legacy_id VARCHAR(64), account_id INT)")
            c.execute("CREATE TABLE fin_contas_bancarias (id INT PRIMARY KEY, business_id INT, deleted_at TIMESTAMP NULL, legacy_source VARCHAR(50) NULL, legacy_id VARCHAR(50) NULL)")
            c.execute(f"INSERT INTO fin_contas_bancarias (id, business_id, deleted_at) VALUES (3, {base.BIZ}, NULL)")
            c.execute(ddl_real("fin_titulos"))
            c.execute(ddl_real("fin_titulo_baixas"))
            c.execute(ddl_real("activity_log"))
            # A migration do Financeiro que acrescenta 'perda' ao ENUM (o dump ainda não a tem).
            c.execute("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=%s "
                      "AND TABLE_NAME='fin_titulo_baixas' AND COLUMN_NAME='meio_pagamento'", (DATABASE,))
            self.enum_original = c.fetchone()[0]
        real.commit()
        self.real = real
        self.liberar_perda()
        # Reaproveita o setUp do SQLite para o Delphi e para a carga antiga, trocando só o banco do oimpresso.
        self._setup_com_mariadb(base.SepararColisao.setUp)

    def _setup_com_mariadb(self, super_setup):
        oi = MariaDB(self.real)
        # O setUp do SQLite cria tabelas e ATTACH no SQLite; aqui elas já existem no MariaDB.
        oi.tabela = lambda *a, **k: None
        oi.con.create_function = lambda *a, **k: None
        executa = oi.con.execute

        def execute(sql, params=()):
            if sql.startswith(("ATTACH", "CREATE TABLE information_schema", "INSERT INTO information_schema",
                               "CREATE UNIQUE INDEX uk_baixa_idempotency", "CREATE TRIGGER limite_")):
                return None  # o MariaDB já tem o índice único, o tamanho das colunas e o information_schema
            return executa(sql, params)

        oi.con.execute = execute
        original = base.Banco
        base.Banco = lambda mysql: oi if mysql else original(mysql)
        try:
            super_setup(self)
        finally:
            base.Banco = original
        oi.con.execute = executa

    def liberar_perda(self):
        tipo = self.enum_original
        if "'perda'" not in tipo:
            tipo = tipo[:-1] + ",'perda')"
        with self.real.cursor() as c:
            c.execute(f"ALTER TABLE fin_titulo_baixas MODIFY meio_pagamento {tipo} NOT NULL")
        self.real.commit()

    def tearDown(self):
        with self.real.cursor() as c:
            c.execute(f"DROP DATABASE IF EXISTS {DATABASE}")
        self.real.commit()
        self.real.close()
        super().tearDown()

    MYSQL = ("--mysql-database", DATABASE)

    def test_trava_ocupada_fecha_a_conexao_e_nao_grava(self):
        self.skipTest("a trava falsa é do SQLite; aqui a trava real é provada em "
                      "test_outra_execucao_na_mesma_empresa_faz_esta_recusar_sem_gravar")

    def rodar(self, *extra, esperado=0, target="local"):
        return super().rodar("--mysql-database", DATABASE, *extra, esperado=esperado, target=target)

    # --- só no MariaDB: o ENUM de verdade --------------------------------------------------------

    def test_enum_real_sem_perda_recusa_e_com_perda_grava(self):
        with self.real.cursor() as c:
            c.execute(f"ALTER TABLE fin_titulo_baixas MODIFY meio_pagamento {self.enum_original} "
                      "NOT NULL")
        self.real.commit()
        antes = self.estado()
        self.assertIn("não aceita 'perda'", self.gravar(esperado=3, target="prod"))
        self.assertIn("não aceita 'perda'", self.rodar("--separar-colisao", "--ensaio", esperado=3, target="prod"))
        self.assertEqual(self.estado(), antes)
        self.liberar_perda()
        self.assertIn("linha a linha e agregado conferem: COMMIT", self.gravar(target="prod"))
        self.assertEqual(self.titulos(), base.DEPOIS)
        self.assertEqual(self.baixas(), base.BAIXAS_DEPOIS)


    def test_baixa_nova_de_outra_conexao_trava_a_gravacao_em_vez_de_passar_por_baixo(self):
        # Prova com DUAS conexões que a trava (SELECT … FOR UPDATE) existe: a conexão B grava uma baixa
        # nova no título antigo do grupo 10 e segura sem commit. A gravação tem de esperar por B e
        # desistir (lock wait timeout), sem gravar nada. Sem o FOR UPDATE ela leria o retrato antigo,
        # gravaria e faria commit — e o título antigo ficaria com uma baixa que o plano não viu.
        t10 = self.id_titulo("10")
        plano = self.impressao()  # o plano aprovado, antes de B entrar
        # A gravação roda nesta mesma conexão (self.real): o tempo de espera é o da sessão dela.
        with self.real.cursor() as c:
            c.execute("SET SESSION innodb_lock_wait_timeout = 2")
        try:
            antes = self.estado()
            b = pymysql.connect(host=HOST, port=int(os.environ.get("SEPARAR_MARIADB_PORT", "3306")),
                                user=os.environ.get("SEPARAR_MARIADB_USER", "root"),
                                password=os.environ.get("SEPARAR_MARIADB_PASSWORD", ""), database=DATABASE,
                                autocommit=False)
            try:
                with b.cursor() as c:
                    c.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, "
                              "data_baixa, meio_pagamento, idempotency_key, created_by) "
                              "VALUES (%s, %s, 3, 5, '2020-03-02', 'outro', %s, 1)",
                              (base.BIZ, t10, f"leg-{base.BIZ}-concorrente-b"))
                with self.assertRaises(Exception) as erro:
                    base.rodar("import-financeiro.py", self.delphi, self.oi, "--alias", "x",
                               "--target-business", str(base.BIZ), "--target", "local",
                               "--output-dir", self.dir.name, "--mysql-database", DATABASE,
                               "--separar-colisao", "--gravar-separacao", "--confirm", "--plano-aprovado", plano)
                self.assertIn("1205", str(erro.exception))  # Lock wait timeout exceeded
            finally:
                b.rollback()
                b.close()
            self.assertEqual(self.estado(), antes)
        finally:
            with self.real.cursor() as c:
                c.execute("SET SESSION innodb_lock_wait_timeout = 50")

    def conexao_b(self):
        return pymysql.connect(host=HOST, port=int(os.environ.get("SEPARAR_MARIADB_PORT", "3306")),
                               user=os.environ.get("SEPARAR_MARIADB_USER", "root"),
                               password=os.environ.get("SEPARAR_MARIADB_PASSWORD", ""), database=DATABASE,
                               autocommit=False)

    def gravar_direto(self, plano=None):
        plano = plano or self.impressao()
        return base.rodar("import-financeiro.py", self.delphi, self.oi, "--alias", "x",
                          "--target-business", str(base.BIZ), "--target", "local",
                          "--output-dir", self.dir.name, "--mysql-database", DATABASE,
                          "--separar-colisao", "--gravar-separacao", "--confirm", "--plano-aprovado", plano)

    def test_historico_gravado_por_outra_conexao_entre_o_plano_e_a_trava_barra(self):
        # A edição do app é outra transação, com commit, no meio da gravação. Em REPEATABLE READ a leitura do
        # activity_log veria o retrato do começo e passaria; em READ COMMITTED ela vê e a gravação desiste.
        mod = base.carregar()

        def mexer(t):
            b = self.conexao_b()
            try:
                with b.cursor() as c:
                    c.execute("INSERT INTO activity_log (log_name, description, subject_id, subject_type, properties)"
                              " VALUES ('financeiro.titulo', 'updated', %s, %s, %s)",
                              (t, mod.TITULO_MORPH, '{"attributes": {"vencimento": "2033-03-03"}}'))
                b.commit()
            finally:
                b.close()
        try:
            self.injetar_antes_da_trava("10", mexer)
        finally:
            self.real.rollback()
            with self.real.cursor() as c:
                c.execute("DELETE FROM activity_log WHERE description='updated' AND log_name='financeiro.titulo'")
            self.real.commit()

    def test_conexao_pede_read_committed(self):
        self.rodar("--separar-colisao")
        with self.real.cursor() as c:
            c.execute("SELECT @@SESSION.tx_isolation")
            self.assertEqual(c.fetchone()[0], "READ-COMMITTED")

    def test_outra_execucao_na_mesma_empresa_faz_esta_recusar_sem_gravar(self):
        # Duas execuções ao mesmo tempo podiam gravar o mesmo legacy_id duas vezes (fin_titulos não tem
        # índice único nele). B segura a trava da empresa; a separação e a carga normal recusam.
        mod = base.carregar()
        b = self.conexao_b()
        try:
            with b.cursor() as c:
                c.execute(f"SELECT GET_LOCK('{mod.nome_da_trava(base.BIZ)}', 0)")
                self.assertEqual(c.fetchone()[0], 1)
            antes = self.estado()
            for extra in (("--separar-colisao", "--gravar-separacao", "--confirm", "--plano-aprovado", "qualquer"), ()):
                with self.subTest(extra=extra):
                    codigo, saida = base.rodar("import-financeiro.py", self.delphi, self.oi, "--alias", "x",
                                               "--target-business", str(base.BIZ), "--target", "local",
                                               "--output-dir", self.dir.name, "--mysql-database", DATABASE, *extra)
                    self.assertEqual(codigo, 3, saida)
                    self.assertIn("outra execução do importador está gravando", saida)
                    self.assertEqual(self.estado(), antes)
        finally:
            b.close()  # a trava cai com a conexão
        # Sem a trava de B, a gravação segue.
        codigo, saida = self.gravar_direto()
        self.assertEqual(codigo, 0, saida)

    def test_baixa_com_commit_sem_isolamento_de_retrato_e_pega_pela_conferencia_do_importador(self):
        # Como no MySQL de produção (que não tem innodb_snapshot_isolation): o banco deixa a leitura
        # travada ver o commit de B, e quem tem de abortar é o próprio importador.
        with self.real.cursor() as c:
            c.execute("SHOW VARIABLES LIKE 'innodb_snapshot_isolation'")
            if not c.fetchall():
                self.skipTest("motor sem innodb_snapshot_isolation: o teste acima já cobre este caso")
            c.execute("SET SESSION innodb_snapshot_isolation = OFF")
        try:
            self._commit_concorrente_depois_do_plano(exige_mensagem=True)
        finally:
            with self.real.cursor() as c:
                c.execute("SET SESSION innodb_snapshot_isolation = DEFAULT")

    def test_baixa_de_outra_conexao_com_commit_depois_do_plano_aborta_a_gravacao(self):
        self._commit_concorrente_depois_do_plano(exige_mensagem=False)

    def _commit_concorrente_depois_do_plano(self, exige_mensagem):
        # O plano é lido num retrato (REPEATABLE READ). Outra conexão grava E FAZ COMMIT de uma baixa no
        # título antigo do grupo 10 logo antes da trava. A gravação tem de abortar e desfazer tudo.
        t10 = self.id_titulo("10")
        b = self.conexao_b()
        cursor_original = self.oi.cursor

        def cursor(*args):
            cur = cursor_original(*args)
            executa = cur.execute

            def execute(sql, params=()):
                if "FOR UPDATE" in sql and "fin_titulo_baixas" in sql and params[1] == t10:
                    with b.cursor() as c:
                        c.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, "
                                  "valor_baixa, data_baixa, meio_pagamento, idempotency_key, created_by) "
                                  "VALUES (%s, %s, 3, 5, '2020-03-02', 'outro', %s, 1)",
                                  (base.BIZ, t10, f"leg-{base.BIZ}-concorrente-commit"))
                    b.commit()
                return executa(sql, params)
            cur.execute = execute
            return cur
        plano = self.impressao()  # simulação antes de ligar o gancho do cursor
        try:
            antes = self.estado()
            self.oi.cursor = cursor
            # MySQL (produção): a leitura travada vê o commit de B e a conferência do importador acusa.
            # MariaDB 11.6+ (innodb_snapshot_isolation=ON, o padrão): o próprio banco recusa a leitura
            # travada de linha mudada depois do retrato (erro 1020). Nos dois casos: aborta e desfaz.
            with self.assertRaises(Exception) as erro:
                self.gravar_direto(plano)
            texto = str(erro.exception)
            if exige_mensagem:
                self.assertIn("título 10: as baixas mudaram", texto)
            else:
                self.assertTrue("título 10: as baixas mudaram" in texto or "1020" in texto, texto)
        finally:
            self.oi.cursor = cursor_original
            with b.cursor() as c:
                c.execute("DELETE FROM fin_titulo_baixas WHERE idempotency_key=%s",
                          (f"leg-{base.BIZ}-concorrente-commit",))
            b.commit()
            b.close()
        self.assertEqual(self.estado(), antes)

    def test_titulo_antigo_preso_por_outra_conexao_faz_a_gravacao_esperar_e_desistir(self):
        # B altera o título antigo do grupo 10 sem commit. A gravação não pode passar por cima: espera e
        # desiste (1205), sem gravar nada. (O UPDATE do título também esperaria; este teste prova a espera,
        # não distingue a trava do título da do UPDATE.)
        t10 = self.id_titulo("10")
        with self.real.cursor() as c:
            c.execute("SET SESSION innodb_lock_wait_timeout = 2")
        plano = self.impressao()
        b = self.conexao_b()
        try:
            antes = self.estado()
            with b.cursor() as c:
                c.execute("UPDATE fin_titulos SET observacoes='b' WHERE id=%s", (t10,))
            with self.assertRaises(Exception) as erro:
                self.gravar_direto(plano)
            self.assertIn("1205", str(erro.exception))
        finally:
            b.rollback()
            b.close()
            with self.real.cursor() as c:
                c.execute("SET SESSION innodb_lock_wait_timeout = 50")
        self.assertEqual(self.estado(), antes)

    # --- as provas de defeito injetado, com TRIGGER do MariaDB (BEFORE INSERT: muda a linha antes de gravar) --

    def defeito(self, corpo):
        with self.real.cursor() as c:
            c.execute(corpo)
        self.real.commit()

    def recusa(self, trecho):
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn(trecho, saida)
        self.assertEqual(self.estado(), antes)
        return saida

    def test_uma_divergencia_sozinha_desfaz_no_mariadb(self):
        self.defeito("CREATE TRIGGER defeito BEFORE INSERT ON fin_titulos FOR EACH ROW "
                     "IF NEW.legacy_id = '1-20-1-7' THEN SET NEW.vencimento = '2014-05-02'; END IF")
        self.recusa("ROLLBACK — primeiras: ['1-20-1-7: vencimento cru', '1-20-1-7: vencimento']")
        self.rodar("--separar-colisao", "--ensaio", esperado=3)

    def test_perda_com_data_errada_desfaz_no_mariadb(self):
        self.defeito("CREATE TRIGGER defeito BEFORE INSERT ON fin_titulo_baixas FOR EACH ROW "
                     "IF NEW.meio_pagamento = 'perda' THEN SET NEW.data_baixa = NEW.data_baixa + INTERVAL 1 DAY; END IF")
        self.recusa("1-0-7: data da perda")

    def test_agregado_sozinho_no_mariadb(self):
        # DECIMAL(22,4) guarda o 0,004 que some de cada título: linha a linha passa, a soma não.
        self.defeito("CREATE TRIGGER defeito BEFORE INSERT ON fin_titulos FOR EACH ROW "
                     "SET NEW.valor_total = NEW.valor_total - 0.004")
        saida = self.recusa("'agregado valor'")
        self.assertNotIn(": valor'", saida)


# As provas do SQLite que dependem de SQL próprio dele (TRIGGER do SQLite, ATTACH, função DATABASE)
# ficam só lá: o MariaDB não as executa, e aqui o que se quer é o rowcount, o ENUM e o modo estrito.
_SO_SQLITE = {
    "test_uma_divergencia_sozinha_tambem_desfaz", "test_perda_com_data_errada_desfaz_a_gravacao",
    "test_agregado_sozinho_pega_erro_abaixo_do_centavo_por_linha", "test_enum_sem_perda_nao_grava",
    "test_enum_ilegivel_barra_producao_e_libera_banco_local", "test_ensaio_tambem_respeita_o_enum",
    "test_leitura_do_enum", "test_enum_com_parecido_mas_sem_perda_nao_grava", "test_ensaio_com_divergencia_sai_com_erro", "test_conferencia_divergente_desfaz_tudo",
    "test_erro_no_meio_da_gravacao_desfaz_tudo",
    "test_log_binario_em_statement_para_antes_de_tudo",  # a resposta do @@binlog_format é a do falso
}
for _nome in _SO_SQLITE:
    setattr(SepararNoMariaDB, _nome, unittest.skip("usa SQL do SQLite")(getattr(base.SepararColisao, _nome)))


if __name__ == "__main__":
    unittest.main()
