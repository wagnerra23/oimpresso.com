"""simular-carga-completa.py: a carga inteira do Delphi sem gravar nada (P48), com dados fictícios.

O MySQL daqui recusa qualquer comando que não seja SHOW ou SELECT enquanto a simulação roda. Depois os
importadores de verdade rodam no mesmo banco, e o que gravam tem de ser o que a simulação previu.
"""
import csv
import re
import sqlite3
import sys
import tempfile
import unittest
from datetime import date, datetime
from decimal import Decimal
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from falsos import SCHEMA, Banco, colunas_mysql, rodar  # noqa: E402
from lib.replica_em_memoria import DelphiSoLeitura, ForaDaSimulacao, LeitorMySQL, Replica  # noqa: E402
from test_import_compras import COLS_ITEM, COLS_NF, item as item_compra, nota  # noqa: E402
from test_repetir_a_carga import MySQL  # noqa: E402

BIZ, VIZINHA = 98, 99
DOC_A, DOC_B, DOC_F = "1" * 14, "2" * 14, "3" * 14
DO_SCHEMA = ("contacts", "vehicles", "units", "products", "product_variations", "variations", "variation_location_details", "product_locations",
             "transactions", "transaction_sell_lines", "purchase_lines", "users", "business_locations")
# Tabelas que nasceram depois do mysql-schema.sql (migrations de 12/2026): (coluna, tipo, aceita vazio).
NOVAS = {
    "itens_historico_texto": [("id", "bigint", 0), ("business_id", "int", 0), ("transaction_id", "int", 0), ("legacy_codigo", "varchar(60)", 0),
                              ("codigo_produto", "varchar(191)", 1), ("descricao", "varchar(255)", 0), ("quantidade", "decimal(22,4)", 0),
                              ("unidade", "varchar(20)", 1), ("valor_unitario", "decimal(22,4)", 1), ("created_at", "timestamp", 1), ("updated_at", "timestamp", 1)],
    "product_codigos_anteriores": [("id", "bigint", 0), ("business_id", "int", 0), ("product_id", "int", 0), ("codigo", "varchar(191)", 0)],
}
MAIS_COLUNAS = {"transaction_sell_lines": [("legacy_codigo", "varchar(60)", 1)]}
UNICOS = {"contacts": [("uk", ("business_id", "tax_number"))], "itens_historico_texto": [("uk", ("transaction_id", "legacy_codigo"))]}
COLS_VENDA = ["CODIGO", "DT_EMISSAO", "RAZAOSOCIAL", "RESPONSAVEL_CNPJCPF", "TELEFONE", "TOTAL", "VDESC", "SITUACAOFINANCEIRA"]
COLS_VP = ["CODIGO", "CODVENDA", "CODPRODUTO", "PRODUTO", "QUANT", "VALOR", "VALOR_PRAZO", "ACRESCIMO_DESCONTO", "UNIDADE", "VICMS", "VICMSST", "IPI_VIPI"]
COLS_PESSOAS = ["CODIGO", "RAZAOSOCIAL", "FANTASIA", "CNPJCPF", "INSCIDENT", "CONTATO", "ENDERECO", "BAIRRO", "CEP", "UF", "FONE1", "FONE2",
                "EMAIL", "ATIVO", "CODCONDICAOPAGTO", "IS_CLI", "IS_FOR"]


def tipos_do_schema(tabela):
    novas = [{"Field": n, "Type": t, "Null": "YES" if vazio else "NO", "Default": None}
             for n, t, vazio in (*NOVAS.get(tabela, ()), *MAIS_COLUNAS.get(tabela, ()))]
    if tabela in NOVAS:
        return novas
    corpo = re.search(rf"CREATE TABLE `{tabela}` \((.*?)\n\) ENGINE", SCHEMA.read_text(encoding="utf-8"), re.S).group(1)
    saida = []
    for nome, resto in re.findall(r"^\s+`(\w+)` (.*?),?$", corpo, re.M):
        padrao = re.search(r"DEFAULT (?:'([^']*)'|([\d.]+)|(current_timestamp\(\)))", resto)
        saida.append({"Field": nome, "Type": re.match(r"\w+(\([^)]*\))?", resto).group(0), "Null": "NO" if "NOT NULL" in resto else "YES",
                      "Default": next((g for g in padrao.groups() if g is not None), None) if padrao else None})
    return saida + novas


class CursorVigiado:
    """Responde SHOW COLUMNS e SHOW INDEX como o MySQL, anota tudo e recusa gravação quando travado."""

    def __init__(self, banco):
        self.banco, self.real, self.pronto = banco, MySQL.cursor(banco), None

    def execute(self, sql, params=()):
        self.pronto = None
        self.banco.comandos.append(sql)
        if self.banco.travado and not re.match(r"SHOW |SELECT |START TRANSACTION READ ONLY$", sql):
            raise AssertionError(f"a simulação mandou gravar no MySQL: {sql}")
        m = re.match(r"SHOW (COLUMNS|INDEX) FROM `(\w+)`", sql)
        if m and m.group(1) == "COLUMNS":
            self.pronto = tipos_do_schema(m.group(2))
        elif m:
            self.pronto = [{"Non_unique": 0, "Key_name": k, "Seq_in_index": n, "Column_name": c, "Sub_part": None}
                           for k, cs in UNICOS.get(m.group(2), ()) for n, c in enumerate(cs, 1)]
        else:
            return self.real.execute(sql, params)

    def fetchall(self):
        return self.real.fetchall() if self.pronto is None else self.pronto

    def __enter__(self):
        return self

    def __exit__(self, *_):
        return False

    def __iter__(self):
        return iter(self.fetchall())

    def __getattr__(self, nome):
        return getattr(self.real, nome)


class MySQLVigiado(MySQL):
    travado = False

    def __init__(self):
        super().__init__()
        self.comandos = []

    def cursor(self, *_):
        return CursorVigiado(self)

    def commit(self):
        if self.travado:
            raise AssertionError("a simulação mandou confirmar gravação no MySQL")
        super().commit()


class SimularCargaCompleta(unittest.TestCase):
    maxDiff = None

    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.addCleanup(self.dir.cleanup)
        self.oi = MySQLVigiado()
        for t in DO_SCHEMA:
            self.oi.tabela(t, colunas_mysql(t) + [n for n, _, _ in MAIS_COLUNAS.get(t, ())])
        for t, cols in NOVAS.items():
            self.oi.tabela(t, ["id INTEGER PRIMARY KEY" if n == "id" else n + ("" if v else " NOT NULL") for n, _, v in cols])
        for t, chaves in UNICOS.items():
            for k, cs in chaves:
                self.oi.con.execute(f"CREATE UNIQUE INDEX {k}_{t} ON {t} ({', '.join(cs)})")
        for biz, n in ((VIZINHA, 0), (BIZ, 100)):  # a vizinha vem antes: sem o filtro, seria ela a achada
            self.gravar("users", id=n + 1, business_id=biz, username=f"u{biz}", password="segredo", first_name="Fictício")
            self.gravar("business_locations", id=n + 1, business_id=biz, name="Loja", landmark="", country="BR", state="SC", city="Teste",
                        zip_code="0", invoice_scheme_id=1, invoice_layout_id=1)
            self.gravar("contacts", id=n + 1, business_id=biz, type="customer", name="Consumidor", mobile="", created_by=n + 1, is_default=1)
        # A vizinha tem os mesmos códigos: não pode ser lida nem mudar.
        self.gravar("contacts", business_id=VIZINHA, type="customer", name="Vizinha", mobile="", created_by=1, tax_number=DOC_A, legacy_id=DOC_A)
        self.gravar("products", id=5, business_id=VIZINHA, name="Vizinho", sku="LONA", officeimpresso_codigo="LONA", tax_type="exclusive", created_by=1)
        self.gravar("transactions", id=5, business_id=VIZINHA, type="sell", status="final", ref_no="1-1", final_total=777,
                    transaction_date="2026-11-01", created_by=1, essentials_duration=0)
        self.delphi = Banco(mysql=False)
        d = self.delphi.tabela
        d("PESSOAS", COLS_PESSOAS, [
            ("20", "Cliente Fictício A", "Fantasia A", DOC_A, None, None, None, None, None, "SC", "0000-0001", None, None, "S", None, "S", None),
            ("21", "Fornecedor Fictício", None, DOC_F, None, None, None, None, None, "SC", None, None, None, "S", None, None, "S")])
        d("PRODUTO", ["CODIGO", "DESCRICAO", "UNIDADE", "VALOR", "ATIVO", "ESTOQUE"],
          [("LONA", "Lona 440g", "M2", 40, "S", 7), ("PS2", "Placa PS", "UN", 15, "N", 0)])
        d("UNIDADE", ["UNIDADE", "DESCRICAO", "TEM_DECIMAL"], [("M2", "Metro quadrado", "S"), ("UN", "Unidade", "N")])
        d("PRODUTO_ESTOQUE", ["CODIGO", "CODPRODUTO", "ESTOQUE"], [(1, "LONA", 7), (2, "SUMIU", 3)])
        d("VENDA", COLS_VENDA, [
            ("1-1", "2026-11-02", "Cliente Fictício A", DOC_A, "0000-0001", 100, 10, "QUITADO"),
            ("2-1", "2026-11-03", "Balcão", None, None, 50, 0, None),
            ("3-1", "2026-11-04", "Cliente Fictício B", DOC_B, None, 30, 0, None)])
        d("VENDA_PRODUTO", COLS_VP, [
            (1, "1-1", "LONA", "Lona 440g", 2.5, 40, None, None, "M2", 0, 0, 0),
            (2, "2-1", "PS2", "Placa PS", 1, 50, None, None, "UN", 0, 0, 0),
            (3, "3-1", "ANTIGO", "Produto que não existe mais", 1, 30, None, None, "UN", 0, 0, 0)])
        d("NOTA_FISCAL_ENTRADA", ["CODIGO", "ATIVO", "CODNF_ENTRADA"], [])
        d("NF_ENTRADA", COLS_NF, [nota("1-1", total=200)])
        d("NF_ENTRADA_PRODUTOS", COLS_ITEM, [item_compra(1, "1-1", "LONA", 10, 20)])

    def gravar(self, tabela, **campos):
        self.oi.con.execute(f"INSERT INTO {tabela} ({', '.join(campos)}) VALUES ({', '.join('?' * len(campos))})", tuple(campos.values()))
        self.oi.con.commit()

    def tudo(self):
        return {t: self.oi.ver(f"SELECT * FROM {t}") for t in (*DO_SCHEMA, *NOVAS)}

    def simular(self, *extra, codigo=0):
        antes, self.oi.travado, self.oi.comandos = self.tudo(), True, []
        try:
            saiu, texto = rodar("simular-carga-completa.py", self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ),
                                "--output-dir", self.dir.name, *extra)
        finally:
            self.oi.travado = False
        self.assertEqual(saiu, codigo, texto)
        self.assertEqual(self.tudo(), antes, "a simulação mudou o banco")
        self.texto = texto
        return {m[0]: tuple(map(int, m[1:])) for m in re.findall(r"^\| ([^|]+) \| (\d+) \| (\d+) \| (\d+) \| (\d+) \| (\d+) \|", texto, re.M)}

    def carregar_de_verdade(self):
        """A mesma ordem do migrar-tudo.py, gravando."""
        base = ("--alias", "x", "--target-business", str(BIZ), "--target", "local")
        saida, no_local = ("--output-dir", self.dir.name), ("--location-default", "101")
        for script, extra in (("import-contacts-from-venda.py", saida), ("import-produtos.py", (*saida, "--incluir-inativos")),
                              ("import-vendas.py", saida), ("import-venda-itens.py", saida), ("enrich-contacts.py", ()),
                              ("import-estoque.py", (*saida, *no_local)), ("import-compras.py", (*saida, *no_local, "--created-by", "101"))):
            codigo, texto = rodar(script, self.delphi, self.oi, *base, *extra)
            self.assertEqual(codigo, 0, texto)

    def pasta(self):
        return max(p for p in Path(self.dir.name).glob("simulacao-completa-*"))

    def csv(self, nome):
        with (self.pasta() / nome).open(encoding="utf-8") as f:
            return list(csv.DictReader(f))

    def test_empresa_nova_mostra_o_que_entra_e_o_que_fica_de_fora(self):
        s = self.simular()
        self.assertEqual(s, {  # hoje, depois, entram, mudam, saem
            "Clientes e fornecedores": (1, 3, 2, 0, 0), "Produtos": (0, 2, 2, 0, 0), "Vendas": (0, 3, 3, 0, 0),
            "Itens de venda": (0, 2, 2, 0, 0), "Produtos com saldo gravado": (0, 1, 1, 0, 0),
            "Compras": (0, 0, 0, 0, 0), "Itens de compra": (0, 0, 0, 0, 0)})
        for aviso in ("1 · venda sem cliente identificado (entra no cliente padrão)", "1 · item de venda sem produto", "1 · saldo de produto que não está",
                      "1 · compra sem fornecedor cadastrado"):
            self.assertIn(aviso, self.texto)
        soma = {r["o_que"]: (float(r["soma_hoje"] or 0), float(r["soma_depois"] or 0)) for r in self.csv("resumo.csv")}
        self.assertEqual((soma["Vendas"], soma["Produtos com saldo gravado"]), ((0, 180), (0, 7)))
        self.assertEqual({r["tax_number"] for r in self.csv("clientes-e-fornecedores-entram.csv")}, {DOC_A, DOC_B})
        # O terminal só conta: nome e documento ficam no CSV.
        for dado in ("Fictício", DOC_A):
            self.assertNotIn(dado, self.texto)

    def test_com_o_cadastro_de_pessoas_o_fornecedor_entra_e_a_compra_tambem(self):
        s = self.simular("--clientes", "ambos")
        self.assertEqual(s["Clientes e fornecedores"], (1, 4, 3, 0, 0))
        self.assertEqual((s["Compras"], s["Itens de compra"]), ((0, 1, 1, 0, 0), (0, 1, 1, 0, 0)))
        self.assertNotIn("compra sem fornecedor", self.texto)

    def test_o_mysql_so_recebe_leitura_da_propria_empresa(self):
        self.simular("--clientes", "ambos")
        self.assertEqual(self.oi.comandos[0], "START TRANSACTION READ ONLY")
        for sql in self.oi.comandos[1:]:
            self.assertRegex(sql, r"^SHOW |^SELECT .* WHERE t\.(business_id|id)=%s$|^SELECT .* IN \(SELECT id FROM \w+ WHERE business_id=%s\)$")
        self.assertNotIn("password", " ".join(self.oi.comandos))  # a senha de ninguém é lida

    def test_o_previsto_e_o_que_a_carga_grava_e_repetir_nao_muda_nada(self):
        previsto = self.simular()
        vizinha = {t: self.oi.ver(f"SELECT * FROM {t} WHERE business_id = {VIZINHA}") for t in ("contacts", "products", "transactions")}
        linhas = {n: self.csv(f"{n}-entram.csv") for n in ("vendas", "itens-de-venda", "produtos-com-saldo-gravado")}
        self.carregar_de_verdade()
        depois = self.simular()
        for nome, numeros in depois.items():
            self.assertEqual(numeros, (previsto[nome][1], previsto[nome][1], 0, 0, 0), nome)
        for t, antes in vizinha.items():
            self.assertEqual(self.oi.ver(f"SELECT * FROM {t} WHERE business_id = {VIZINHA}"), antes)
        # Conferência direta no banco, sem passar pela simulação.
        self.assertEqual([(l["ref_no"], float(l["final_total"]), l["payment_status"]) for l in linhas["vendas"]],
                         self.oi.ver(f"SELECT ref_no, final_total, payment_status FROM transactions WHERE business_id = {BIZ} ORDER BY id"))
        self.assertEqual([float(l["quantity"]) for l in linhas["itens-de-venda"]],
                         [q for (q,) in self.oi.ver("SELECT quantity FROM transaction_sell_lines ORDER BY id")])
        self.assertEqual([float(l["qty_available"]) for l in linhas["produtos-com-saldo-gravado"]],
                         [q for (q,) in self.oi.ver("SELECT qty_available FROM variation_location_details")])

    def test_mostra_o_que_a_carga_mudaria_em_registro_que_ja_existe(self):
        self.carregar_de_verdade()
        self.oi.ver(f"UPDATE transactions SET payment_status = 'paid' WHERE business_id = {BIZ} AND ref_no = '2-1'")  # recebida aqui
        self.delphi.ver("UPDATE VENDA SET TOTAL = 120 WHERE CODIGO = '1-1'")
        self.delphi.ver("UPDATE PRODUTO_ESTOQUE SET ESTOQUE = 4 WHERE CODPRODUTO = 'LONA'")
        self.oi.con.commit()
        s = self.simular()
        self.assertEqual((s["Vendas"], s["Produtos com saldo gravado"]), ((3, 3, 0, 2, 0), (1, 1, 0, 1, 0)))
        self.assertIn("1 · Vendas: payment_status", self.texto)
        mudam = {(r["campo"], float(r["antes"]), float(r["depois"])) for r in self.csv("vendas-mudam.csv") if r["campo"] == "final_total"}
        self.assertEqual(mudam, {("final_total", 100.0, 120.0)})
        self.assertEqual([(r["campo"], r["antes"], r["depois"]) for r in self.csv("produtos-com-saldo-gravado-mudam.csv")],
                         [("qty_available", "7", "4")])

    def test_codigo_que_so_muda_no_acento_entra_separado_e_e_avisado(self):
        self.delphi.ver("INSERT INTO PRODUTO VALUES ('ACO', 'Chapa lisa', 'UN', 10, 'S', 2)")
        self.delphi.ver("INSERT INTO PRODUTO VALUES ('AÇO', 'Chapa xadrez', 'UN', 20, 'S', 3)")
        self.delphi.ver("INSERT INTO PRODUTO VALUES ('aço', 'Chapa antiga', 'UN', 30, 'N', 0)")
        for n, c in enumerate(("ACO", "AÇO"), 5):
            self.delphi.ver(f"INSERT INTO PRODUTO_ESTOQUE VALUES ({n}, '{c}', {n})")
        s = self.simular()
        self.assertEqual((s["Produtos"], s["Produtos com saldo gravado"]), ((0, 5, 5, 0, 0), (0, 3, 3, 0, 0)))
        self.assertIn("1 · grupo de produtos com código que só difere no acento", self.texto)
        self.assertEqual([r["codigos"] for r in self.csv("produtos-com-codigo-parecido.csv")], ["ACO | AÇO | aço"])
        nomes = {l["sku"]: l["name"] for l in self.csv("produtos-entram.csv")}
        self.assertEqual((nomes["ACO"], nomes["AÇO"], nomes["aço"]), ("Chapa lisa", "Chapa xadrez", "Chapa antiga"))

    def test_item_de_compra_regravado_igual_nao_conta_como_mudanca(self):
        self.gravar("contacts", business_id=BIZ, type="supplier", name="F", mobile="", created_by=101, tax_number=DOC_F, legacy_id=DOC_F,
                    officeimpresso_codigo="21")
        self.delphi.ver("INSERT INTO NF_ENTRADA SELECT '2-1', " + ", ".join(COLS_NF[1:]) + " FROM NF_ENTRADA")
        self.delphi.con.execute(f"INSERT INTO NF_ENTRADA_PRODUTOS VALUES ({','.join('?' * len(COLS_ITEM))})", item_compra(2, "2-1", "LONA", 3, 20))
        self.carregar_de_verdade()
        s = self.simular()
        self.assertEqual((s["Compras"], s["Itens de compra"]), ((2, 2, 0, 0, 0), (2, 2, 0, 0, 0)))
        self.assertIn("2 · Itens de compra: apagado e posto de volta igual", self.texto)
        self.delphi.ver("UPDATE NF_ENTRADA_PRODUTOS SET QUANT = 4 WHERE CODIGO = 2")
        self.assertEqual(self.simular()["Itens de compra"], (2, 2, 1, 0, 1))

    def test_importador_que_para_vira_aviso_e_nao_numero_errado(self):
        self.delphi.ver("DROP TABLE VENDA_PRODUTO")
        s = self.simular(codigo=1)
        self.assertEqual(s["Itens de venda"], (0, 0, 0, 0, 0))
        self.assertIn("[PAROU] em import-venda-itens.py", self.texto)

    def test_local_e_usuario_tem_de_ser_da_empresa(self):
        self.simular("--location-id", "1", codigo=5)
        self.simular("--created-by", "1", codigo=2)
        self.gravar("business_locations", business_id=BIZ, name="Loja 2", landmark="", country="BR", state="SC", city="Teste", zip_code="0",
                    invoice_scheme_id=1, invoice_layout_id=1)
        self.simular(codigo=5)  # com dois locais, tem de dizer qual
        self.simular("--location-id", "101")

    def test_so_com_o_caminho_do_banco_sem_apelido(self):
        com_apelido = self.simular("--clientes", "ambos")
        antes, self.oi.travado = self.tudo(), True
        try:
            codigo, texto = rodar("simular-carga-completa.py", self.delphi, self.oi, "--path-override", "servidor:banco.fdb",
                                  "--target-business", str(BIZ), "--output-dir", self.dir.name, "--clientes", "ambos")
        finally:
            self.oi.travado = False
        self.assertEqual((codigo, self.tudo()), (0, antes), texto)
        for nome, (hoje, depois, *_) in com_apelido.items():
            self.assertIn(f"| {nome} | {hoje} | {depois} |", texto)

    def test_duas_empresas_do_delphi_em_duas_lojas(self):
        self.gravar("business_locations", id=102, business_id=BIZ, name="Loja 2", landmark="", country="BR", state="SC", city="Teste",
                    zip_code="0", invoice_scheme_id=1, invoice_layout_id=1)
        for t in ("VENDA", "PRODUTO_ESTOQUE", "NF_ENTRADA"):
            self.delphi.ver(f"ALTER TABLE {t} ADD COLUMN CODEMPRESA")
            self.delphi.ver(f"UPDATE {t} SET CODEMPRESA = 1")
        self.delphi.ver("UPDATE VENDA SET CODEMPRESA = 2 WHERE CODIGO = '3-1'")
        self.delphi.ver("UPDATE VENDA SET CODEMPRESA = NULL WHERE CODIGO = '2-1'")
        self.delphi.ver("INSERT INTO PRODUTO_ESTOQUE VALUES (3, 'LONA', 9, 2)")
        self.simular("--lojas", "101:101", codigo=0)  # empresa que não existe no Delphi: nada entra, tudo é avisado
        self.assertIn("3 · registro sem loja (CODEMPRESA vazia ou fora do --lojas) em import-vendas.py", self.texto)
        s = self.simular("--lojas", "1:101,2:102")
        self.assertEqual((s["Vendas"], s["Produtos com saldo gravado"]), ((0, 2, 2, 0, 0), (0, 2, 2, 0, 0)))
        self.assertEqual([(r["ref_no"], r["location_id"]) for r in self.csv("vendas-entram.csv")], [("1-1", "101"), ("3-1", "102")])
        self.assertEqual([(r["location_id"], r["qty_available"]) for r in self.csv("produtos-com-saldo-gravado-entram.csv")],
                         [("101", "7"), ("102", "9")])
        self.simular("--lojas", "1:101,2:1", codigo=5)  # a loja 1 é da vizinha

    def test_compra_aberta_sem_produto_para_ou_entra_como_texto(self):
        self.delphi.ver("UPDATE NF_ENTRADA SET DT_FATURAMENTO = NULL")
        self.delphi.ver("UPDATE NF_ENTRADA_PRODUTOS SET CODPRODUTO = NULL")
        self.simular("--clientes", "ambos", codigo=1)
        self.assertIn("[PAROU] em import-compras.py: o importador parou com o código 6", self.texto)
        s = self.simular("--clientes", "ambos", "--abertas-sem-produto", "texto")
        self.assertEqual((s["Compras"], s["Itens de compra"]), ((0, 1, 1, 0, 0), (0, 0, 0, 0, 0)))

    def test_endereco_maior_que_a_coluna_e_avisado_e_a_carga_nao_para(self):
        self.delphi.ver(f"UPDATE PESSOAS SET ENDERECO = '{'Rua ' + 'x' * 100}' WHERE CODIGO = '20'")
        self.simular("--clientes", "ambos")
        self.assertIn("1 · valor maior que a coluna, cortado (o inteiro está no CSV) em import-contacts-from-pessoas.py", self.texto)
        self.assertNotIn("O banco recusaria", self.texto)


class Replicas(unittest.TestCase):
    """As recusas: do lado do MySQL, do Delphi e da cópia."""

    def replica(self):
        oi = MySQLVigiado()
        oi.tabela("users", colunas_mysql("users"))
        oi.tabela("units", colunas_mysql("units"))
        oi.tabela("migrations", ["id INTEGER PRIMARY KEY"])
        oi.travado = True
        return Replica(LeitorMySQL(oi, BIZ))

    def test_tabela_sem_dono_conhecido_nao_e_lida(self):
        r = self.replica()
        r.leitor.colunas = lambda _t: [{"Field": "id", "Type": "int", "Null": "NO", "Default": None}]
        with self.assertRaisesRegex(ForaDaSimulacao, "business_id"):
            r.cursor().execute("SELECT * FROM migrations")

    def test_nao_ha_como_mandar_sql_de_fora_pelo_leitor(self):
        publicos = {n for n in dir(LeitorMySQL) if not n.startswith("_")}
        self.assertEqual(publicos, {"existe", "colunas", "indices", "registros", "fechar"})
        with self.assertRaises(ForaDaSimulacao):
            self.replica().leitor.colunas("units`; DROP TABLE units; --")

    def test_o_delphi_so_aceita_select(self):
        delphi = Banco(mysql=False)
        delphi.tabela("VENDA", ["CODIGO"], [("1-1",)])
        cur = DelphiSoLeitura(delphi).cursor()
        cur.execute("SELECT CODIGO FROM VENDA")
        self.assertEqual(cur.fetchall(), [("1-1",)])
        with self.assertRaisesRegex(ForaDaSimulacao, "gravar no Delphi"):
            cur.execute("UPDATE VENDA SET CODIGO = '2'")
        with self.assertRaises(ForaDaSimulacao):
            cur.executemany("DELETE FROM VENDA", [()])

    def test_o_que_o_mysql_recusaria_aparece(self):
        r = self.replica()
        cur = r.cursor()
        campos = "INSERT INTO units (business_id, actual_name, short_name, allow_decimal, created_by) VALUES (%s, %s, %s, 1, 1)"
        with self.assertRaises(sqlite3.IntegrityError):
            cur.execute(campos, (BIZ, None, "x"))  # NOT NULL
        cur.execute(campos, (BIZ, "n" * 192, "x"))
        self.assertEqual(dict(r.nao_cabem("units", r.diferenca("units")["entram"])), {"units.actual_name: maior que 191 letras": 1})

    def test_o_mesmo_valor_escrito_de_dois_jeitos_nao_e_mudanca(self):
        r = self.replica()
        r.tipos["t"] = {"d": "decimal(22,4)", "h": "datetime", "s": "varchar(9)"}
        self.assertEqual(r._igualar("t", "d", 1.00004), r._igualar("t", "d", 1))
        self.assertEqual(r._igualar("t", "h", "2026-11-02"), r._igualar("t", "h", "2026-11-02 00:00:00"))
        self.assertNotEqual(r._igualar("t", "s", "a"), r._igualar("t", "s", "b"))
        from lib.replica_em_memoria import valor
        self.assertEqual([valor(Decimal("1.5")), valor(date(2026, 1, 2)), valor(datetime(2026, 1, 2, 3))], [1.5, "2026-01-02", "2026-01-02 03:00:00"])


if __name__ == "__main__":
    unittest.main()
