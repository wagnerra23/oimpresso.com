"""--codempresa: banco do Delphi com duas empresas, só a escolhida entra na empresa alvo.

Dados fictícios no formato da Extreme (2026-12-22): CODEMPRESA 1 é a empresa piloto e 2 a irmã
do mesmo grupo, no mesmo banco. VENDA.CODEMPRESA é inteiro, FINANCEIRO.CODEMPRESA e
PESSOAS.CODEMPRESA são texto, e a CODEMPRESA do item (VENDA_PRODUTO) vem vazia.
"""
import sqlite3
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402
from lib.codempresa import contato_da_empresa, documentos_da_empresa, mesma_empresa  # noqa: E402

BIZ = 98
DOC_A = "11111111000111"   # cadastrado na 1, usado pela 1  # pii-allowlist (fictício)
DOC_B = "22222222000122"   # cadastrado na 2, usado pela 1 (entra por movimento)  # pii-allowlist (fictício)
DOC_C = "33333333000133"   # cadastrado na 2, só a 2 usa (fica fora)  # pii-allowlist (fictício)
DOC_D = "44444444000144"   # sem empresa no cadastro e sem movimento (fica fora)  # pii-allowlist (fictício)


class Regras(unittest.TestCase):
    def test_mesma_empresa_compara_inteiro_e_texto(self):
        self.assertTrue(mesma_empresa(1, 1))
        self.assertTrue(mesma_empresa("1 ", 1))
        self.assertFalse(mesma_empresa("2", 1))
        self.assertFalse(mesma_empresa(None, 1))

    def test_contato_entra_por_cadastro_ou_por_movimento(self):
        docs = {DOC_B}
        self.assertEqual(contato_da_empresa({"CODEMPRESA": "1", "CNPJCPF": DOC_A}, 1, docs), "cadastro")
        self.assertEqual(contato_da_empresa({"CODEMPRESA": "2", "CNPJCPF": DOC_B}, 1, docs), "movimento")
        self.assertIsNone(contato_da_empresa({"CODEMPRESA": "2", "CNPJCPF": DOC_C}, 1, docs))
        self.assertIsNone(contato_da_empresa({"CODEMPRESA": None, "CNPJCPF": DOC_D}, 1, docs))
        # Sem documento e de outra empresa: não há como a venda dela apontar para ele.
        self.assertIsNone(contato_da_empresa({"CODEMPRESA": "2", "CNPJCPF": None}, 1, docs))

    def test_documentos_da_empresa_le_venda_e_financeiro(self):
        fb = Banco(mysql=False)
        fb.tabela("VENDA", ["CODEMPRESA", "RESPONSAVEL_CNPJCPF"], [(1, "11.111.111/0001-11"), (2, DOC_C)])  # pii-allowlist (fictício)
        fb.tabela("FINANCEIRO", ["CODEMPRESA", "DOCUMENTO"], [("1", DOC_B), ("2", DOC_C), ("1", "123")])
        self.assertEqual(documentos_da_empresa(fb, 1), {DOC_A, DOC_B})


class Importadores(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.con = sqlite3.connect(":memory:", detect_types=sqlite3.PARSE_DECLTYPES)
        self.oi = Banco(mysql=True)

    def tearDown(self):
        self.dir.cleanup()

    def rodar(self, script, *args):
        codigo, saida = rodar(script, self.delphi, self.oi, "--target-business", str(BIZ),
                              "--output-dir", self.dir.name, *args)
        self.assertEqual(codigo, 0, saida)
        return saida

    def vendas(self):
        self.delphi.tabela("VENDA", ["CODIGO", "CODEMPRESA", "DT_EMISSAO DATE", "RESPONSAVEL_CNPJCPF"], [
            ("V1", 1, "2026-12-01", DOC_A), ("V2", 1, "2026-12-02", DOC_B), ("V9", 2, "2026-12-03", DOC_C)])
        self.delphi.tabela("EQUIPAMENTO_VEICULO", ["CODIGO"])

    def test_vendas_so_da_empresa_escolhida(self):
        self.vendas()
        saida = self.rodar("import-vendas.py", "--path-override", "x:banco.fdb", "--codempresa", "1")
        self.assertIn("VENDA lidos       : 2", saida)
        saida = self.rodar("import-vendas.py", "--path-override", "x:banco.fdb")
        self.assertIn("VENDA lidos       : 3", saida)

    def test_vendas_sem_alias_nem_caminho_recusa(self):
        self.vendas()
        with self.assertRaises(SystemExit):
            rodar("import-vendas.py", self.delphi, self.oi, "--target-business", str(BIZ),
                  "--output-dir", self.dir.name)

    def test_itens_pela_empresa_da_venda(self):
        self.vendas()
        cols = ["CODIGO", "CODVENDA", "CODEMPRESA", "CODPRODUTO", "PRODUTO", "QUANT", "VALOR", "UNIDADE"]
        self.delphi.tabela("VENDA_PRODUTO", cols, [
            (1, "V1", None, "P1", "Lona", 1, 10, "UN"), (2, "V2", None, "P1", "Lona", 2, 10, "UN"),
            (3, "V9", None, "P1", "Lona", 3, 10, "UN")])
        self.delphi.tabela("PRODUTO", ["CODIGO"], [("P1",)])
        saida = self.rodar("import-venda-itens.py", "--path-override", "x:banco.fdb", "--codempresa", "1")
        self.assertIn("pela empresa da venda", saida)
        self.assertRegex(saida, r"lidos\s*:?\s*2\b")
        self.assertNotRegex(saida, r"lidos\s*:?\s*3\b")

    def test_contatos_por_cadastro_e_por_movimento(self):
        self.vendas()
        self.delphi.tabela("FINANCEIRO", ["CODEMPRESA", "DOCUMENTO"], [("1", DOC_B), ("2", DOC_C)])
        self.delphi.tabela("PESSOAS", ["CODIGO", "TIPO", "RAZAOSOCIAL", "CNPJCPF", "ATIVO", "IS_CLI", "CODEMPRESA"], [
            (1, "J", "Cliente A", DOC_A, "S", "S", "1"),
            (2, "J", "Cliente B", DOC_B, "S", "S", "2"),
            (3, "J", "Cliente C", DOC_C, "S", "S", "2"),
            (4, "J", "Cliente D", DOC_D, "S", "S", None)])
        saida = self.rodar("import-contacts-from-pessoas.py", "--firebird-path", "x:banco.fdb", "--codempresa", "1")
        self.assertRegex(saida, r"empresa:cadastro\s+1\b")
        self.assertRegex(saida, r"empresa:movimento\s+1\b")
        self.assertRegex(saida, r"skip:outra_empresa\s+1\b")
        self.assertRegex(saida, r"skip:sem_empresa\s+1\b")

    def test_financeiro_so_da_empresa_escolhida(self):
        cols = ["CODIGO", "CODPEDIDO", "CODEMPRESA", "TIPO", "STATUS", "ATIVO", "VALOR", "EMISSAO DATE",
                "VENCTO DATE", "DATAPAGTO DATE", "PESSOA_RESPONSAVEL_CODIGO"]
        self.delphi.tabela("FINANCEIRO", cols, [
            (1, "10-1", "1", "A RECEBER", "ATIVO", "S", 30, "2026-11-02", "2026-11-30", None, None),
            (2, "11-1", "2", "A RECEBER", "ATIVO", "S", 70, "2026-11-02", "2026-11-30", None, None)])
        self.delphi.tabela("PESSOAS", ["CODIGO", "CNPJCPF"])
        self.delphi.tabela("RDB$RELATIONS", ["RDB$RELATION_NAME"])
        self.oi.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no"])
        self.oi.tabela("contacts", ["id INTEGER PRIMARY KEY", "business_id", "legacy_id"])
        self.oi.tabela("accounts_legacy_map", ["business_id", "legacy_source", "legacy_id", "account_id"])
        self.oi.tabela("fin_contas_bancarias", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at", "legacy_source", "legacy_id"])
        self.oi.tabela("fin_titulos", colunas_mysql("fin_titulos"))
        self.oi.tabela("activity_log", colunas_mysql("activity_log"))
        self.oi.tabela("fin_titulo_baixas", colunas_mysql("fin_titulo_baixas"))
        self.rodar("import-financeiro.py", "--alias", "x", "--target", "local", "--skip-baixas", "--codempresa", "1")
        self.assertEqual(self.oi.ver(f"SELECT legacy_id, valor_total FROM fin_titulos WHERE business_id={BIZ}"),
                         [("1-10-1-1", 30)])


if __name__ == "__main__":
    unittest.main()
