"""Rodar a mesma carga duas vezes não duplica clientes, vendas, estoque nem notas.

Cada importador roda 1x, roda igual e roda depois de uma mudança no Delphi (tudo fictício).
A empresa 99 tem registros com os mesmos códigos da 98 e não pode mudar em nenhuma rodada.
Os índices únicos do MySQL ficam de fora de propósito: quem tem de não repetir é o importador.
"""
import json
import re
import sqlite3
import sys
import tempfile
import types
import unittest
from datetime import datetime
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, Cursor, colunas_mysql, rodar  # noqa: E402

BIZ, VIZINHA = 98, 99
CHECKPOINT = ["id INTEGER PRIMARY KEY", "business_id", "sync_type", "last_sync_at", "last_status", "rows_processed",
              "last_codigo_processed", "error_msg", "created_at", "updated_at"]
DOC_A, DOC_B, DOC_C = "1" * 14, "2" * 14, "3" * 11


class ErroDeChave(Exception):
    """O pymysql.err.IntegrityError de mentira: args = (número do erro, texto)."""


class CursorMySQL(Cursor):
    def execute(self, sql, params=()):
        try:
            return super().execute(sql, params)
        except sqlite3.IntegrityError as e:
            if "UNIQUE" not in str(e):
                raise
            sys.modules["pymysql"].err = types.SimpleNamespace(IntegrityError=ErroDeChave)
            chave = "nfe_emissoes_biz_tx_unique" if "transaction_id" in str(e) else str(e)
            raise ErroDeChave(1062, f"Duplicate entry for key '{chave}'") from e

    def _linha(self, r):
        d = super()._linha(r)
        if d and isinstance(d.get("last_sync_at"), str):  # o pymysql devolve data, não texto
            d["last_sync_at"] = datetime.fromisoformat(d["last_sync_at"])
        return d


class MySQL(Banco):
    """Traduz o que o SQLite não aceita: GREATEST e o UPDATE com JOIN do import-estoque."""

    def __init__(self):
        super().__init__(mysql=True)

    def traduz(self, sql):
        if sql.startswith("SHOW TABLES LIKE"):
            sql = "SELECT name FROM sqlite_master WHERE type = 'table' AND name = " + sql.rsplit(" ", 1)[1]
        sql = re.sub(r"\bGREATEST\(", "MAX(", sql)
        m = re.fullmatch(r"UPDATE (\w+) (\w+) INNER JOIN (\w+ \w+) ON (.+?) SET (.+) WHERE (.+)", sql)
        if m:
            tabela, apelido, outra, liga, campos, filtro = m.groups()
            sql = (f"UPDATE {tabela} AS {apelido} SET {campos.replace(apelido + '.', '')} "
                   f"WHERE EXISTS (SELECT 1 FROM {outra} WHERE {liga} AND {filtro})")
        return super().traduz(sql)

    def cursor(self, *_):
        return CursorMySQL(self.con, self.traduz, True)


class Base(unittest.TestCase):
    TABELAS: tuple = ()

    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.addCleanup(self.dir.cleanup)
        self.delphi = Banco(mysql=False)
        self.oi = MySQL()
        for t in self.TABELAS:
            self.oi.tabela(t, colunas_mysql(t))

    def gravar(self, tabela, **campos):
        self.oi.con.execute(f"INSERT INTO {tabela} ({', '.join(campos)}) VALUES ({', '.join('?' * len(campos))})",
                            tuple(campos.values()))
        self.oi.con.commit()

    def carregar(self, script, *extra):
        codigo, saida = rodar(script, self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ),
                              "--target", "local", "--output-dir", self.dir.name, *extra)
        self.assertEqual(codigo, 0, saida)
        return saida

    def retrato(self, tabela, onde):
        """Todas as colunas de todas as linhas, com o id; só a hora da gravação fica de fora."""
        cur = self.oi.con.execute(f"SELECT * FROM {tabela} WHERE {onde} ORDER BY id")
        nomes = [d[0] for d in cur.description]
        linhas = []
        for valores in cur.fetchall():
            r = {k: v for k, v in zip(nomes, valores) if k not in ("created_at", "updated_at")}
            if tabela == "nfe_emissoes" and r["metadata"]:
                r["metadata"] = {k: v for k, v in json.loads(r["metadata"]).items() if k != "imported_at_iso"}
            linhas.append(r)
        return linhas

    def nossa(self, tabela):
        return self.retrato(tabela, f"business_id = {BIZ}")

    def vizinha(self, tabela):
        return self.retrato(tabela, f"business_id = {VIZINHA}")


class Clientes(Base):
    TABELAS = ("contacts",)
    PESSOAS, VENDA = "import-contacts-from-pessoas.py", "import-contacts-from-venda.py"

    def setUp(self):
        super().setUp()
        # A vizinha vem antes (id menor): sem o filtro de empresa, seria ela a achada.
        for chave, doc in ((DOC_A, DOC_A), ("PES:2", None)):
            self.gravar("contacts", business_id=VIZINHA, type="supplier", name="Vizinha Fictícia", mobile="",
                        created_by=1, legacy_id=chave, tax_number=doc)
        self.antes_vizinha = self.vizinha("contacts")

    def pessoas(self):
        self.delphi.tabela("PESSOAS", ["CODIGO", "RAZAOSOCIAL", "CNPJCPF", "FONE1", "IS_CLI", "IS_FOR"], [
            ("1", "Cliente Fictício A", DOC_A, "0000-0001", "S", None),
            ("2", "Cliente Fictício sem documento", None, None, "S", None),
            ("3", "Pessoa sem papel", None, None, None, None)])

    def vendas(self):
        # O mesmo cliente em duas grafias: o DISTINCT traz as duas linhas.
        self.delphi.tabela("VENDA", ["CODIGO", "RAZAOSOCIAL", "RESPONSAVEL_CNPJCPF", "TELEFONE"], [
            ("1-1", "Cliente Fictício A", DOC_A, "0000-0001"), ("2-1", "Cliente Fictício A Ltda", DOC_A, "0000-0001"),
            ("3-1", "Cliente Fictício C", DOC_C, None), ("4-1", "Balcão", None, None)])

    def resumo(self):
        return [(r["legacy_id"], r["name"], r["type"], r["mobile"]) for r in self.nossa("contacts")]

    def test_cadastro_repetido_nao_duplica_e_so_entra_o_novo(self):
        self.pessoas()
        self.carregar(self.PESSOAS)
        primeira = self.nossa("contacts")
        self.assertEqual(self.resumo(), [(DOC_A, "Cliente Fictício A", "customer", "0000-0001"),
                                         ("PES:2", "Cliente Fictício sem documento", "customer", "")])
        saida = self.carregar(self.PESSOAS)
        self.assertEqual(self.nossa("contacts"), primeira)
        self.assertRegex(saida, r"ja_existia\s+2\b")
        self.assertNotIn("inseridos", saida)

        # O cadastro que já existe não é sobrescrito: do cliente A só o papel novo (fornecedor) entra.
        self.delphi.ver("UPDATE PESSOAS SET RAZAOSOCIAL = 'Nome trocado', IS_FOR = 'S' WHERE CODIGO = '1'")
        self.delphi.ver(f"INSERT INTO PESSOAS VALUES ('4', 'Cliente Fictício B', '{DOC_B}', NULL, 'S', NULL)")
        saida = self.carregar(self.PESSOAS)
        self.assertRegex(saida, r"inseridos\s+1\b")
        promovido = {**primeira[0], "type": "both", "is_supplier": 1}
        self.assertEqual(self.nossa("contacts")[:2], [promovido, primeira[1]])
        self.assertEqual(self.resumo()[2:], [(DOC_B, "Cliente Fictício B", "customer", "")])
        self.assertEqual(self.vizinha("contacts"), self.antes_vizinha)

    def test_cadastro_que_entrou_por_outra_carga_e_achado_pelo_documento(self):
        self.gravar("contacts", business_id=BIZ, type="customer", name="Empresa do grupo", mobile="", created_by=1,
                    legacy_id="7", tax_number=DOC_A)
        self.pessoas()
        self.vendas()
        for _ in range(2):
            self.carregar(self.PESSOAS)
            self.carregar(self.VENDA)
            self.assertEqual([r["legacy_id"] for r in self.nossa("contacts")], ["7", "PES:2", DOC_C])
        self.assertEqual(self.vizinha("contacts"), self.antes_vizinha)

    def test_quem_ganhou_documento_no_delphi_continua_sendo_o_mesmo_cliente(self):
        self.pessoas()
        self.carregar(self.PESSOAS)
        antes = self.nossa("contacts")
        self.delphi.ver(f"UPDATE PESSOAS SET CNPJCPF = '{DOC_C}' WHERE CODIGO = '2'")
        saida = self.carregar(self.PESSOAS)
        self.assertRegex(saida, r"ganhou_documento\s+1\b")
        com_documento = {**antes[1], "legacy_id": DOC_C, "tax_number": DOC_C, "cpf_cnpj": DOC_C}
        self.assertEqual(self.nossa("contacts"), [antes[0], com_documento])
        self.carregar(self.PESSOAS)
        self.vendas()
        self.carregar(self.VENDA)  # a venda acha o mesmo cliente pelo documento
        self.assertEqual([r["id"] for r in self.nossa("contacts")], [r["id"] for r in antes])
        self.assertEqual(self.vizinha("contacts"), self.antes_vizinha)

    def test_documento_digitado_diferente_e_cadastro_ja_em_dobro_so_avisam(self):
        self.pessoas()
        self.carregar(self.PESSOAS)
        self.oi.ver(f"UPDATE contacts SET tax_number = '{DOC_B}' WHERE business_id = {BIZ} AND legacy_id = 'PES:2'")
        antes = self.nossa("contacts")
        self.delphi.ver(f"UPDATE PESSOAS SET CNPJCPF = '{DOC_C}' WHERE CODIGO = '2'")
        self.assertRegex(self.carregar(self.PESSOAS), r"conferir:documento_diferente\s+1\b")
        self.assertEqual(self.nossa("contacts"), antes)

        self.gravar("contacts", business_id=BIZ, type="customer", name="Repetido de carga antiga", mobile="", created_by=1,
                    legacy_id=DOC_C, tax_number=DOC_C)
        antes = self.nossa("contacts")
        self.assertRegex(self.carregar(self.PESSOAS), r"conferir:cadastro_em_dobro\s+1\b")
        self.assertEqual(self.nossa("contacts"), antes)
        self.assertEqual(self.vizinha("contacts"), self.antes_vizinha)

    def test_cliente_da_venda_repetido_nao_duplica_e_o_que_mudou_atualiza(self):
        self.vendas()
        self.carregar(self.VENDA)
        primeira = self.nossa("contacts")
        self.assertEqual(self.resumo(), [(DOC_A, "Cliente Fictício A Ltda", "customer", "0000-0001"),
                                         (DOC_C, "Cliente Fictício C", "customer", "")])
        self.carregar(self.VENDA)
        self.assertEqual(self.nossa("contacts"), primeira)

        # Aqui, ao contrário do cadastro, o contato que já existe é atualizado.
        self.delphi.ver("UPDATE VENDA SET TELEFONE = '0000-0003' WHERE CODIGO = '3-1'")
        self.delphi.ver(f"INSERT INTO VENDA VALUES ('5-1', 'Cliente Fictício B', '{DOC_B}', NULL)")
        self.carregar(self.VENDA)
        self.assertEqual(self.nossa("contacts")[:2], [primeira[0], {**primeira[1], "mobile": "0000-0003"}])
        self.assertEqual(self.resumo()[2:], [(DOC_B, "Cliente Fictício B", "customer", "")])
        self.assertEqual(self.vizinha("contacts"), self.antes_vizinha)


class Vendas(Base):
    TABELAS = ("contacts", "vehicles", "transactions")

    def test_venda_repetida_nao_duplica_e_o_que_mudou_atualiza(self):
        self.gravar("contacts", id=5, business_id=BIZ, type="customer", mobile="", created_by=1, legacy_id=DOC_A)
        self.gravar("contacts", id=6, business_id=BIZ, type="customer", mobile="", created_by=1, is_default=1)
        fixo = {"transaction_date": "2026-11-01", "created_by": 1, "essentials_duration": 0, "ref_no": "1-1"}
        self.gravar("transactions", business_id=VIZINHA, type="sell", status="final", final_total=777, **fixo)
        # Compra da própria empresa com o mesmo número da venda: também não pode mudar.
        self.gravar("transactions", business_id=BIZ, type="purchase", status="received", final_total=888, **fixo)
        antes_vizinha, compra = self.vizinha("transactions"), self.nossa("transactions")
        self.delphi.tabela("VENDA", ["CODIGO", "DT_EMISSAO", "RAZAOSOCIAL", "RESPONSAVEL_CNPJCPF", "TOTAL", "VDESC",
                                     "SITUACAOFINANCEIRA"], [
            ("1-1", "2026-11-02", "Cliente Fictício A", DOC_A, 100, 10, "QUITADO"),
            ("2-1", "2026-11-03", "Balcão", None, 50, 0, None),
            ("3-1", "2026-11-04", "Cliente que ainda não entrou", DOC_B, 30, 0, None)])

        def resumo():
            return self.oi.ver("SELECT ref_no, contact_id, final_total, discount_amount, payment_status "
                               f"FROM transactions WHERE business_id = {BIZ} AND type = 'sell' ORDER BY id")

        self.carregar("import-vendas.py")
        primeira = self.nossa("transactions")
        self.assertEqual(resumo(), [("1-1", 5, 100.0, 10.0, "paid"), ("2-1", 6, 50.0, 0.0, "due")])
        saida = self.carregar("import-vendas.py")
        self.assertEqual(self.nossa("transactions"), primeira)
        self.assertRegex(saida, r"Inserts dry/local : 0\n\s+Updates           : 2\n")

        self.delphi.ver("UPDATE VENDA SET TOTAL = 60 WHERE CODIGO = '2-1'")
        self.delphi.ver(f"INSERT INTO VENDA VALUES ('4-1', '2026-11-05', 'Cliente A', '{DOC_A}', 25, 0, NULL)")
        saida = self.carregar("import-vendas.py")
        self.assertRegex(saida, r"Inserts dry/local : 1\n\s+Updates           : 2\n")
        self.assertEqual(self.nossa("transactions")[:3],
                         [*primeira[:2], {**primeira[2], "final_total": 60.0, "total_before_tax": 60.0}])
        self.assertEqual(resumo()[2:], [("4-1", 5, 25.0, 0.0, "due")])
        self.assertEqual(self.nossa("transactions")[:1], compra)
        self.assertEqual(self.vizinha("transactions"), antes_vizinha)


    def test_venda_sem_data_nao_muda_de_dia_a_cada_carga(self):
        self.gravar("contacts", id=6, business_id=BIZ, type="customer", mobile="", created_by=1, is_default=1)
        self.delphi.tabela("VENDA", ["CODIGO", "DT_EMISSAO", "DT_FATURAMENTO", "RAZAOSOCIAL", "TOTAL"], [
            ("1-1", None, None, "Balcão", 10), ("2-1", "1899-12-30", "2026-11-09", "Balcão", 20)])
        self.assertRegex(self.carregar("import-vendas.py"), r"Sem data nenhuma  : 1\n")
        # Como se a primeira carga tivesse sido em outro dia.
        self.oi.ver(f"UPDATE transactions SET transaction_date = '2026-11-20 08:00:00' WHERE business_id = {BIZ} AND ref_no = '1-1'")
        self.delphi.ver("UPDATE VENDA SET TOTAL = 15 WHERE CODIGO = '1-1'")
        self.carregar("import-vendas.py")
        self.assertEqual(self.oi.ver("SELECT ref_no, transaction_date, final_total FROM transactions ORDER BY id"),
                         [("1-1", "2026-11-20 08:00:00", 15.0), ("2-1", "2026-11-09", 20.0)])


    def test_venda_recebida_aqui_e_avisada_antes_de_gravar_e_so_fica_com_a_opcao(self):
        self.gravar("contacts", id=6, business_id=BIZ, type="customer", mobile="", created_by=1, is_default=1)
        self.delphi.tabela("VENDA", ["CODIGO", "DT_EMISSAO", "TOTAL", "SITUACAOFINANCEIRA"], [
            ("1-1", "2026-11-02", 10, None), ("2-1", "2026-11-02", 20, None), ("3-1", "2026-11-02", 30, "QUITADO"),
            ("4-1", "2026-11-02", 40, None)])

        def situacoes():
            return [s for (s,) in self.oi.ver("SELECT payment_status FROM transactions ORDER BY id")]

        def receber():
            self.oi.ver("UPDATE transactions SET payment_status = 'paid' WHERE ref_no = '1-1'")
            self.oi.ver("UPDATE transactions SET payment_status = 'partial' WHERE ref_no = '2-1'")

        self.assertNotIn("ATENÇÃO", self.carregar("import-vendas.py"))
        receber()
        saida = self.carregar("import-vendas.py", "--preservar-recebidas")
        self.assertIn("[ATENÇÃO] 2 vendas recebidas no oimpresso e em aberto no Delphi continuam recebidas: 1-1, 2-1\n", saida)
        self.assertEqual(situacoes(), ["paid", "partial", "paid", "due"])
        # Sem a opção vale o Delphi, como sempre foi, e o aviso sai antes da primeira gravação.
        saida = self.carregar("import-vendas.py")
        self.assertIn("[ATENÇÃO] 2 vendas recebidas no oimpresso e em aberto no Delphi voltam a em aberto", saida)
        self.assertLess(saida.index("[ATENÇÃO]"), saida.index("[batch final]"))
        self.assertEqual(situacoes(), ["due", "due", "paid", "due"])


class SoAsMudancas(Base):
    """A hora guardada é a do Delphi, o relógio do DT_ALTERACAO, e a leitura seguinte volta um dia."""
    TABELAS = ("contacts", "vehicles", "transactions", "products", "variations", "variation_location_details",
               "purchase_lines")
    NOTA = ["CODIGO", "ATIVO", "NF_DT_EMISSAO", "DT_ALTERACAO", "NF_CNPJCPF_EMITENTE", "NF_RAZAOSOCIAL_EMITENTE"]
    CARGAS = {
        "import-vendas.py": (),
        "import-estoque.py": ("--location-default", "7"),
        "import-contacts-from-venda.py": (),
        "import-contacts-from-nfe.py": (),
        "import-compras.py": ("--location-default", "7"),
    }

    def setUp(self):
        super().setUp()
        self.oi.tabela("sync_checkpoint", CHECKPOINT)
        self.oi.tabela("itens_historico_texto", ["id INTEGER PRIMARY KEY", "business_id", "transaction_id"])
        self.oi.ver("INSERT INTO products (id, business_id, officeimpresso_codigo, name, sku, tax_type, created_by) "
                    f"VALUES (10, {BIZ}, 'LONA', 'Produto Fictício', 'LONA', 'exclusive', 1)")
        self.gravar("variations", id=100, product_id=10, product_variation_id=1, name="DUMMY")
        self.gravar("contacts", id=6, business_id=BIZ, type="customer", mobile="", created_by=1, is_default=1)
        antiga = "2026-01-01 00:00:00"
        self.delphi.tabela("VENDA", ["CODIGO", "DT_EMISSAO", "DT_ALTERACAO", "RAZAOSOCIAL", "RESPONSAVEL_CNPJCPF", "TOTAL"],
                           [("1-1", "2026-01-01", antiga, "Balcão", None, 10)])
        self.delphi.tabela("PRODUTO_ESTOQUE", ["CODIGO", "CODPRODUTO", "ESTOQUE", "DT_ALTERACAO"], [(1, "LONA", 3, antiga)])
        self.delphi.tabela("NOTA_FISCAL_ENTRADA", self.NOTA, [])
        self.delphi.tabela("NF_ENTRADA_PRODUTOS", ["CODIGO", "CODNF_ENTRADA"], [])
        self.delphi.tabela("PESSOAS", ["CODIGO", "CNPJCPF", "RAZAOSOCIAL"], [])
        self.delphi.tabela("PRODUTO", ["CODIGO"], [])
        self.lidas = []
        original = self.delphi.cursor

        def cursor(*a):
            c = original(*a)
            executar = c.execute
            c.execute = lambda sql, params=(): (self.lidas.append((sql, tuple(params))), executar(sql, params))[1]
            return c
        self.delphi.cursor = cursor

    def hora_guardada(self):
        return self.oi.ver("SELECT last_sync_at, last_status FROM sync_checkpoint")

    def test_cinco_importadores_usam_o_relogio_do_delphi_e_leem_um_dia_a_mais(self):
        for script, extra in self.CARGAS.items():
            with self.subTest(script):
                self.oi.ver("DELETE FROM sync_checkpoint")
                self.delphi.hora = "2026-12-01 10:00:00"
                self.carregar(script, *extra, "--delta-since-last-sync")
                self.assertEqual(self.hora_guardada(), [("2026-12-01 10:00:00", "success")])
                self.lidas.clear()
                self.delphi.hora = "2026-12-01 10:05:00"
                self.carregar(script, *extra, "--delta-since-last-sync")
                filtros = [p for sql, p in self.lidas if "DT_ALTERACAO > ?" in sql]
                self.assertEqual(filtros, [("2026-11-30 10:00:00",)])
                self.assertEqual(self.hora_guardada(), [("2026-12-01 10:05:00", "success")])

    def test_carga_que_deixou_linha_de_fora_nao_avanca_a_hora(self):
        self.carregar("import-vendas.py", "--delta-since-last-sync")
        self.delphi.hora = "2026-12-05 10:00:00"
        # Cliente com documento que ainda não entrou: a venda é pulada e tem de voltar na próxima.
        self.delphi.ver(f"INSERT INTO VENDA VALUES ('2-1', '2026-12-04', '2026-12-04 09:00:00', 'Cliente novo', '{DOC_A}', 20)")
        self.carregar("import-vendas.py", "--delta-since-last-sync")
        self.assertEqual(self.hora_guardada(), [("2026-12-01 10:00:00", "partial")])
        self.gravar("contacts", id=7, business_id=BIZ, type="customer", mobile="", created_by=1, legacy_id=DOC_A)
        self.delphi.hora = "2026-12-09 10:00:00"
        self.carregar("import-vendas.py", "--delta-since-last-sync")
        self.assertEqual(self.oi.ver("SELECT ref_no FROM transactions ORDER BY id"), [("1-1",), ("2-1",)])
        self.assertEqual(self.hora_guardada(), [("2026-12-09 10:00:00", "success")])


class Estoque(Base):
    TABELAS = ("products", "variations", "variation_location_details")
    LOCAL = 7

    def saldos(self, biz):
        return self.retrato("variation_location_details",
                            f"product_id IN (SELECT id FROM products WHERE business_id = {biz})")

    def test_saldo_repetido_nao_dobra_e_o_que_mudou_atualiza(self):
        # LONA existe nas duas empresas; TINTA ainda não tem linha de saldo (o importador cria).
        for pid, biz, codigo in ((10, BIZ, "LONA"), (11, BIZ, "TINTA"), (12, BIZ, "PLACA"), (20, VIZINHA, "LONA")):
            self.oi.ver("INSERT INTO products (id, business_id, officeimpresso_codigo, name, sku, tax_type, created_by) "
                        f"VALUES ({pid}, {biz}, '{codigo}', 'Produto Fictício', '{codigo}', 'exclusive', 1)")
            self.gravar("variations", id=pid * 10, product_id=pid, product_variation_id=pid, name="DUMMY")
        self.gravar("variation_location_details", product_id=20, product_variation_id=20, variation_id=200,
                    location_id=9, qty_available=777)
        self.gravar("variation_location_details", product_id=10, product_variation_id=10, variation_id=100,
                    location_id=self.LOCAL, qty_available=0)
        antes_vizinha = self.saldos(VIZINHA)
        # LONA em dois armazéns: a carga soma os dois.
        self.delphi.tabela("PRODUTO_ESTOQUE", ["CODIGO", "CODPRODUTO", "ESTOQUE"],
                           [(1, "LONA", 3), (2, "LONA", 4), (3, "TINTA", 2.5), (4, "SEM CADASTRO", 9)])

        def resumo():
            return [(r["product_id"], r["location_id"], r["qty_available"]) for r in self.saldos(BIZ)]

        def carregar():
            return self.carregar("import-estoque.py", "--location-default", str(self.LOCAL))

        carregar()
        primeira = self.saldos(BIZ)
        self.assertEqual(resumo(), [(10, self.LOCAL, 7.0), (11, self.LOCAL, 2.5)])
        saida = carregar()
        self.assertEqual(self.saldos(BIZ), primeira)
        self.assertRegex(saida, r"VLD defensive insert        : 0\n")

        self.delphi.ver("UPDATE PRODUTO_ESTOQUE SET ESTOQUE = 5 WHERE CODIGO = 2")
        self.delphi.ver("INSERT INTO PRODUTO_ESTOQUE VALUES (5, 'PLACA', 6)")
        carregar()
        self.assertEqual(self.saldos(BIZ)[:2], [{**primeira[0], "qty_available": 8.0}, primeira[1]])
        self.assertEqual(resumo()[2:], [(12, self.LOCAL, 6.0)])
        self.assertEqual(self.saldos(VIZINHA), antes_vizinha)


    def test_so_as_mudancas_e_carga_cortada_gravam_o_saldo_do_produto_inteiro(self):
        for pid, codigo in ((10, "LONA"), (11, "TINTA")):
            self.oi.ver("INSERT INTO products (id, business_id, officeimpresso_codigo, name, sku, tax_type, created_by) "
                        f"VALUES ({pid}, {BIZ}, '{codigo}', 'Produto Fictício', '{codigo}', 'exclusive', 1)")
            self.gravar("variations", id=pid * 10, product_id=pid, product_variation_id=pid, name="DUMMY")
        self.oi.tabela("sync_checkpoint", CHECKPOINT)
        self.delphi.tabela("PRODUTO_ESTOQUE", ["CODIGO", "CODPRODUTO", "ESTOQUE", "DT_ALTERACAO"], [
            (1, "LONA", 3, "2026-01-01 00:00:00"), (2, "LONA", 4, "2026-01-01 00:00:00"),
            (3, "TINTA", 2, "2026-01-01 00:00:00")])

        def saldos():
            return {r["product_id"]: r["qty_available"] for r in self.saldos(BIZ)}

        self.carregar("import-estoque.py", "--location-default", str(self.LOCAL), "--limit", "1")
        self.assertEqual(saldos(), {})  # leu uma das duas linhas da LONA: não grava 3 no lugar de 7
        self.carregar("import-estoque.py", "--location-default", str(self.LOCAL), "--delta-since-last-sync")
        self.assertEqual(saldos(), {10: 7.0, 11: 2.0})

        self.delphi.ver("UPDATE PRODUTO_ESTOQUE SET ESTOQUE = 5, DT_ALTERACAO = '2099-01-01 00:00:00' WHERE CODIGO = 2")
        saida = self.carregar("import-estoque.py", "--location-default", str(self.LOCAL), "--delta-since-last-sync")
        self.assertEqual(saldos(), {10: 8.0, 11: 2.0})
        self.assertIn("1 CODPRODUTO únicos", saida)  # a TINTA não mudou e nem é lida


class Notas(Base):
    TABELAS = ("transactions", "nfe_emissoes")
    COLS = ["CODIGO", "CODVENDA", "NF_NUMERO", "NF_SERIE", "TIPO", "NF_CSTAT", "NF_DT_CANCELAMENTO", "VALOR_TOTAL"]

    def setUp(self):
        super().setUp()
        for tid, biz, total in ((40, BIZ, 100), (41, VIZINHA, 777)):
            self.gravar("transactions", id=tid, business_id=biz, type="sell", status="final", ref_no="1-1",
                        final_total=total, transaction_date="2026-11-01", created_by=1, essentials_duration=0)
        self.gravar("nfe_emissoes", business_id=VIZINHA, transaction_id=41, modelo="55", serie="1", numero=100,
                    status="autorizada", valor_total=777)
        self.antes_vizinha = self.vizinha("nfe_emissoes")

    def resumo(self):
        return [(r["modelo"], r["serie"], r["numero"], r["status"], r["valor_total"], r["transaction_id"])
                for r in self.nossa("nfe_emissoes")]

    def test_nota_repetida_nao_duplica_e_o_que_mudou_atualiza(self):
        # O número 100 em outra série e em outro modelo é outra nota.
        self.delphi.tabela("NOTA_FISCAL", self.COLS, [
            (1, "1-1", 100, "1", "NFe", 100, None, None), (2, None, 100, "2", "NFe", 100, None, 20),
            (3, None, 100, "1", "NFCe", 100, None, 30), (4, None, 101, "1", "NFe", 217, None, 40)])
        self.carregar("import-notas-fiscais.py")
        primeira = self.nossa("nfe_emissoes")
        self.assertEqual(self.resumo(), [("55", "1", 100, "autorizada", 100.0, 40),
                                         ("55", "2", 100, "autorizada", 20.0, None),
                                         ("65", "1", 100, "autorizada", 30.0, None)])
        saida = self.carregar("import-notas-fiscais.py")
        self.assertEqual(self.nossa("nfe_emissoes"), primeira)
        self.assertRegex(saida, r"INSERT             : 0\n\s+UPDATE             : 3\n")

        self.delphi.ver("UPDATE NOTA_FISCAL SET NF_DT_CANCELAMENTO = '2026-11-20' WHERE CODIGO = 2")
        self.delphi.ver("INSERT INTO NOTA_FISCAL VALUES (5, NULL, 102, '1', 'NFe', 100, NULL, 50)")
        saida = self.carregar("import-notas-fiscais.py")
        self.assertRegex(saida, r"INSERT             : 1\n\s+UPDATE             : 3\n")
        depois = self.nossa("nfe_emissoes")
        self.assertEqual([depois[0], depois[2]], [primeira[0], primeira[2]])
        self.assertEqual(self.resumo()[1::2], [("55", "2", 100, "cancelada", 20.0, None),
                                               ("55", "1", 102, "autorizada", 50.0, None)])
        self.assertEqual(self.vizinha("nfe_emissoes"), self.antes_vizinha)

    def test_nota_liga_so_na_venda_de_numero_exato_e_se_liga_quando_a_venda_chega(self):
        # Compra com o número da venda, e uma venda irmã ("7-1") que não é a "7-2" da nota.
        fixo = {"business_id": BIZ, "status": "final", "transaction_date": "2026-11-01", "created_by": 1, "essentials_duration": 0}
        self.gravar("transactions", id=50, type="purchase", ref_no="1-1", final_total=888, **fixo)
        self.gravar("transactions", id=51, type="sell", ref_no="7-1", final_total=70, **fixo)
        self.delphi.tabela("NOTA_FISCAL", self.COLS, [
            (1, "1-1", 100, "1", "NFe", 100, None, None), (2, "7-2", 101, "1", "NFe", 100, None, 72)])
        self.carregar("import-notas-fiscais.py")
        self.assertEqual(self.resumo(), [("55", "1", 100, "autorizada", 100.0, 40), ("55", "1", 101, "autorizada", 72.0, None)])

        # A venda chega depois; a outra nota estava presa à compra por uma carga antiga.
        self.gravar("transactions", id=52, type="sell", ref_no="7-2", final_total=75, **fixo)
        self.oi.ver(f"UPDATE nfe_emissoes SET transaction_id = 50 WHERE business_id = {BIZ} AND numero = 100")
        for _ in range(2):
            self.carregar("import-notas-fiscais.py")
            self.assertEqual(self.resumo(), [("55", "1", 100, "autorizada", 100.0, 40), ("55", "1", 101, "autorizada", 75.0, 52)])

        # Ligação feita no oimpresso não é trocada, e venda que já tem nota não ganha a segunda.
        self.gravar("transactions", id=53, type="sell_return", ref_no="D-1", final_total=5, **fixo)
        self.oi.ver(f"UPDATE nfe_emissoes SET transaction_id = 53 WHERE business_id = {BIZ} AND numero = 100")
        self.gravar("nfe_emissoes", business_id=BIZ, modelo="55", serie="1", numero=102, status="autorizada", valor_total=1)
        self.delphi.ver("INSERT INTO NOTA_FISCAL VALUES (3, '7-2', 102, '1', 'NFe', 100, NULL, NULL)")
        self.assertRegex(self.carregar("import-notas-fiscais.py"), r"a venda já tem nota: 1 \(102\)\n")
        self.assertEqual([r[5] for r in self.resumo()], [53, 52, None])
        self.assertEqual(self.vizinha("nfe_emissoes"), self.antes_vizinha)

    def test_venda_com_mais_de_uma_nota_traz_todas_e_liga_a_autorizada(self):
        # Até 2026-12-24 a segunda nota era recusada e sumia da carga, e podia ser a autorizada: a primeira
        # cancelada, a reemitida de fora. O MySQL só aceita uma nota LIGADA por venda; as outras entram sem ligação.
        self.oi.con.execute("CREATE UNIQUE INDEX biz_tx ON nfe_emissoes (business_id, transaction_id)")
        self.delphi.tabela("NOTA_FISCAL", self.COLS, [
            (1, "1-1", 100, "1", "NFe", 101, None, None), (2, "1-1", 101, "1", "NFe", 100, None, None),
            (3, "1-1", 102, "1", "NFe", 100, None, None)])
        for soltas in ("100, 102", "100, 102"):  # rodar de novo dá o mesmo resultado
            saida = self.carregar("import-notas-fiscais.py")
            self.assertIn(f"a venda já tem nota: 2 ({soltas})", saida)
            self.assertEqual(self.resumo(), [("55", "1", 100, "cancelada", 100.0, None), ("55", "1", 101, "autorizada", 100.0, 40),
                                             ("55", "1", 102, "autorizada", 100.0, None)])

        # Nota cancelada que o próprio oimpresso emitiu não perde a venda para a que veio do Delphi.
        self.oi.ver(f"UPDATE nfe_emissoes SET status = 'cancelada', metadata = NULL, numero = 900 WHERE business_id = {BIZ} AND numero = 101")
        self.delphi.ver("DELETE FROM NOTA_FISCAL WHERE CODIGO = 2")
        self.carregar("import-notas-fiscais.py")
        self.assertEqual([(r[2], r[5]) for r in self.resumo()], [(100, None), (900, 40), (102, None)])
        self.assertEqual(self.vizinha("nfe_emissoes"), self.antes_vizinha)


if __name__ == "__main__":
    unittest.main()
