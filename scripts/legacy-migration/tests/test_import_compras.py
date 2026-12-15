"""import-compras.py lendo NF_ENTRADA (a compra no Delphi), com dados fictícios.

NOTA_FISCAL_ENTRADA é só a caixa de XML recebidos; os itens de NF_ENTRADA_PRODUTOS
apontam para NF_ENTRADA.
"""
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
COLS_NF = ["CODIGO", "TIPO", "ATIVO", "NUN_NF", "DT_NOTA", "DATA", "TOTAL", "VDESC", "NF_VFRETE", "OBSERVACAO",
           "NF_CHAVE", "DT_ALTERACAO", "DT_FATURAMENTO", "PESSOA_RESPONSAVEL_CODIGO", "CODNOTA_FISCAL_ENTRADA"]
COLS_ITEM = ["CODIGO", "CODNF_ENTRADA", "CODPRODUTO", "QUANT", "VALOR_COMPRA", "TOTAL_COMPRA", "DESCRICAO", "UNIDADE"]


def nota(codigo, tipo="NOTA FISCAL", ativo="S", finalizada=True, antiga=None):
    return (codigo, tipo, ativo, 100, "2026-11-02", "2026-11-03", 50, 0, 0, None, None, None,
            "2026-11-04" if finalizada else None, "21", antiga)


class ImportCompras(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.tabela("NOTA_FISCAL_ENTRADA", ["CODIGO", "ATIVO", "CODNF_ENTRADA"], [(7, "S", None)])
        self.delphi.tabela("PESSOAS", ["CODIGO", "CNPJCPF", "RAZAOSOCIAL"], [(21, None, "Fornecedor Fictício")])
        self.oi = Banco(mysql=True)
        self.oi.tabela("contacts", ["id INTEGER PRIMARY KEY", "business_id", "cpf_cnpj", "name", "officeimpresso_codigo"],
                       [(5, BIZ, None, "Fornecedor Fictício", "21"), (6, 99, None, "Outra empresa", "22")])
        self.oi.tabela("products", ["id INTEGER PRIMARY KEY", "business_id", "officeimpresso_codigo", "deleted_at"],
                       [(10, BIZ, "LONA", None), (20, 99, "PS2", None)])
        self.oi.tabela("variations", ["id INTEGER PRIMARY KEY", "product_id", "product_variation_id"],
                       [(100, 10, 1), (200, 20, 1)])
        self.oi.tabela("transactions", colunas_mysql("transactions"))
        self.oi.tabela("purchase_lines", colunas_mysql("purchase_lines"))
        self.oi.tabela("itens_historico_texto", [
            "id INTEGER PRIMARY KEY", "business_id NOT NULL", "transaction_id NOT NULL", "legacy_codigo NOT NULL",
            "codigo_produto", "descricao NOT NULL", "quantidade NOT NULL DEFAULT 0", "unidade", "valor_unitario",
            "tipo_item", "created_at", "updated_at", "UNIQUE(transaction_id, legacy_codigo)"])

    def tearDown(self):
        self.dir.cleanup()

    def banco(self, notas, itens):
        self.delphi.tabela("NF_ENTRADA", COLS_NF, notas)
        self.delphi.tabela("NF_ENTRADA_PRODUTOS", COLS_ITEM, itens)

    def rodar(self, *extra):
        codigo, saida = rodar("import-compras.py", self.delphi, self.oi, "--alias", "x", "--target-business",
                              str(BIZ), "--target", "local", "--output-dir", self.dir.name, *extra)
        self.assertEqual(codigo, 0, saida)
        return saida

    def test_toda_nota_entra_como_esta_com_tipo_e_situacao(self):
        self.banco([nota("1-1"), nota("2-1", finalizada=False), nota("3-1", tipo="CONHECIMENTO DE TRANSPORTE"),
                    nota("4-1", ativo="N"), nota("5-1", tipo="SAÍDA DE MERCADORIA"), nota("6-1", tipo="TIPO NOVO")],
                   [(1, "1-1", "LONA", 2, 10, 20, "Lona 440g", "M2"), (2, "3-1", "LONA", 1, 5, 5, "Frete", "UN")])
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT ref_no, sub_type, status, invoiced_at, contact_id FROM transactions "
                                     "WHERE business_id = 98 AND type = 'purchase' ORDER BY ref_no"),
                         [("1-1", "nota_fiscal", "received", "2026-11-04", 5), ("2-1", "nota_fiscal", "pending", None, 5),
                          ("3-1", "cte", "received", "2026-11-04", 5), ("4-1", "nota_fiscal", "draft", "2026-11-04", 5),
                          ("5-1", "saida", "received", "2026-11-04", 5), ("6-1", "TIPO NOVO", "received", "2026-11-04", 5)])
        self.assertEqual(self.oi.ver("SELECT product_id, variation_id, quantity FROM purchase_lines ORDER BY id"),
                         [(10, 100, 2.0), (10, 100, 1.0)])
        self.assertIn("Fonte                   : NF_ENTRADA", saida)
        self.assertIn("tipo CONHECIMENTO DE TRANSPORTE: 1", saida)
        self.assertIn("inativas (entram como draft): 1", saida)

    def test_item_sem_produto_vai_para_o_historico_e_rodar_de_novo_nao_duplica(self):
        # PS2 existe só em OUTRA empresa: não pode ser usado aqui.
        self.banco([nota("1-1")], [(1, "1-1", "LONA", 2, 10, 20, "Lona 440g", "M2"),
                                   (2, "1-1", "PS2", 3, 4, 12, "Placa PS 2mm", "UN"),
                                   (3, "1-1", None, 1, 7, 7, None, None),
                                   (4, "1-1", "LONA", 0, 10, 0, "Lona 440g", "M2")])
        saida = self.rodar()
        self.assertIn("só texto (sem produto)  : 2", saida)
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transactions"), [(1,)])
        # Quantidade zero no Delphi vai como está.
        self.assertEqual(self.oi.ver("SELECT quantity FROM purchase_lines ORDER BY id"), [(2.0,), (0.0,)])
        self.assertEqual(self.oi.ver("SELECT business_id, legacy_codigo, codigo_produto, descricao, quantidade, unidade "
                                     "FROM itens_historico_texto ORDER BY legacy_codigo"),
                         [(BIZ, "2", "PS2", "Placa PS 2mm", 3.0, "UN"), (BIZ, "3", None, "", 1.0, None)])

    def itens_com_tipo(self):
        self.delphi.tabela("PRODUTO_TIPO", ["CODIGO", "DESCRICAO", "CLASSIFICACAO"],
                           [(1, "Matéria-prima", "MATERIAPRIMA"), (2, "Uso e consumo", "USOECONSUMO"),
                            (3, "SERVIÇO", "PRODUTO"), (4, "Outro", "INVENTADO")])
        self.delphi.tabela("NF_ENTRADA", COLS_NF, [nota("1-1")])
        self.delphi.tabela("NF_ENTRADA_PRODUTOS", COLS_ITEM + ["CODPRODUTO_TIPO"], [
            (1, "1-1", "LONA", 2, 10, 20, "Lona 440g", "M2", 1),
            (2, "1-1", "X1", 1, 5, 5, "Tinta solvente", "L", 1),
            (3, "1-1", "X2", 1, 5, 5, "Papel toalha", "UN", 2),
            (4, "1-1", "X3", 1, 5, 5, "Placa", "UN", 3),
            (5, "1-1", "X5", 1, 5, 5, "Sem tipo", "UN", None),
            (6, "1-1", "X6", 1, 5, 5, "Modelo estranho", "UN", 4)])

    def test_uc_mig_11_item_sem_produto_guarda_o_tipo_com_que_foi_comprado(self):
        self.itens_com_tipo()
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT legacy_codigo, tipo_item FROM itens_historico_texto ORDER BY legacy_codigo"),
                         [("2", "materia_prima"), ("3", "uso_consumo"), ("4", "produto"), ("5", "produto"),
                          ("6", None)])
        # Item com produto segue na linha da compra, que não tem tipo: vale o do produto.
        self.assertEqual(self.oi.ver("SELECT product_id FROM purchase_lines"), [(10,)])
        self.assertIn("com o tipo da compra  : 4", saida)

    def oimpresso_sem_atualizar(self, tabela_existe):
        self.oi.ver("ALTER TABLE itens_historico_texto RENAME TO itens_historico_texto_atual")
        if tabela_existe:
            self.oi.tabela("itens_historico_texto", [
                "id INTEGER PRIMARY KEY", "business_id NOT NULL", "transaction_id NOT NULL",
                "legacy_codigo NOT NULL", "codigo_produto", "descricao NOT NULL", "quantidade NOT NULL DEFAULT 0",
                "unidade", "valor_unitario", "created_at", "updated_at", "UNIQUE(transaction_id, legacy_codigo)"])
        self.itens_com_tipo()
        return rodar("import-compras.py", self.delphi, self.oi, "--alias", "x", "--target-business",
                     str(BIZ), "--target", "local", "--output-dir", self.dir.name)

    def test_uc_mig_13_falta_a_coluna_do_tipo_para_sem_gravar_nada(self):
        codigo, saida = self.oimpresso_sem_atualizar(tabela_existe=True)
        self.assertNotEqual(codigo, 0, saida)
        self.assertIn("falta a coluna itens_historico_texto.tipo_item: rode as migrations antes", saida)
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transactions"), [(0,)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(0,)])

    def test_uc_mig_13_falta_a_tabela_para_sem_gravar_nada(self):
        codigo, saida = self.oimpresso_sem_atualizar(tabela_existe=False)
        self.assertNotEqual(codigo, 0, saida)
        self.assertIn("falta a tabela itens_historico_texto: rode as migrations antes", saida)
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transactions"), [(0,)])

    def cadastro_completo(self):
        """products/variations com as colunas reais, para o importador poder criar cadastro."""
        for t in ("products", "variations"):
            self.oi.ver(f"ALTER TABLE {t} RENAME TO {t}_minima")
        self.oi.tabela("products", colunas_mysql("products") + ["tipo_item"])
        self.oi.tabela("variations", colunas_mysql("variations"))
        self.oi.tabela("product_variations", colunas_mysql("product_variations"))
        self.oi.tabela("units", colunas_mysql("units"), [])
        self.oi.ver("INSERT INTO units (id, business_id, actual_name, short_name, allow_decimal, created_by) "
                    "VALUES (3, 98, 'Litro', 'L', 1, 1)")
        self.oi.ver("INSERT INTO products (id, business_id, name, type, sku, officeimpresso_codigo, tax_type, created_by) "
                    "VALUES (10, 98, 'Lona 440g', 'single', 'LONA', 'LONA', 'exclusive', 1)")
        self.oi.ver("INSERT INTO variations (id, product_id, product_variation_id, name) VALUES (100, 10, 1, 'DUMMY')")

    def test_uc_mig_14_item_sem_produto_vira_cadastro_inativo_e_linha_normal(self):
        self.cadastro_completo()
        self.delphi.tabela("PRODUTO_TIPO", ["CODIGO", "DESCRICAO", "CLASSIFICACAO"],
                           [(1, "Matéria-prima", "MATERIAPRIMA"), (2, "Uso e consumo", "USOECONSUMO")])
        self.delphi.tabela("NF_ENTRADA", COLS_NF, [nota("1-1"), nota("2-1")])
        self.delphi.tabela("NF_ENTRADA_PRODUTOS", COLS_ITEM + ["CODPRODUTO_TIPO"], [
            (1, "1-1", "LONA", 2, 10, 20, "Lona 440g", "M2", 1),
            (2, "1-1", "X1", 3, 5, 15, "Tinta solvente", "L", 1),
            (3, "2-1", "X1", 1, 6, 6, "Tinta solvente", "L", 1),
            (4, "1-1", None, 2, 4, 8, "Papel toalha", "UN", 2),
            (5, "2-1", None, 1, 4, 4, "papel toalha", "UN", 2),
            (6, "2-1", None, 1, 9, 9, "Copo descartável", "UN", None)])
        saida = self.rodar("--item-sem-produto", "produto-inativo")
        self.assertIn("item no cadastro inativo: 5 (3 cadastro(s) criado(s))", saida)
        novos = self.oi.ver("SELECT name, sku, officeimpresso_codigo, is_inactive, enable_stock, tipo_item, unit_id "
                            "FROM products WHERE id <> 10 ORDER BY id")
        self.assertEqual([n[:3] for n in novos][0], ("Tinta solvente", "X1", "X1"))
        self.assertEqual([n[0] for n in novos], ["Tinta solvente", "Papel toalha", "Copo descartável"])
        self.assertEqual({(n[3], n[4]) for n in novos}, {(1, 0)})  # inativo e sem estoque
        self.assertEqual([n[5] for n in novos], ["materia_prima", "uso_consumo", "produto"])
        self.assertEqual(novos[0][6], 3)
        self.assertIsNone(novos[1][2])  # sem código no Delphi: não volta a ser achado por código
        # Toda linha da nota entra com produto, quantidade e preço do Delphi: o total por produto fecha.
        self.assertEqual(self.oi.ver("SELECT SUM(quantity * purchase_price) FROM purchase_lines"), [(62.0,)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM purchase_lines"), [(6,)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(0,)])
        self.rodar("--item-sem-produto", "produto-inativo")
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM products"), [(4,)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM purchase_lines"), [(6,)])

    def test_uc_mig_14_sem_a_opcao_segue_a_regra_atual_so_texto(self):
        self.cadastro_completo()
        self.itens_com_tipo()
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM products"), [(1,)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(5,)])

    def test_compra_gravada_antes_pela_tabela_antiga_e_reaproveitada(self):
        self.oi.ver("INSERT INTO transactions (id, business_id, location_id, type, status, payment_status, ref_no, "
                    "transaction_date, created_by, final_total, essentials_duration) VALUES (40, 98, 1, 'purchase', 'received', 'due', '7', "
                    "'2026-11-02', 1, 50, 0)")
        self.banco([nota("1-1", antiga=7)], [(1, "1-1", "LONA", 2, 10, 20, "Lona 440g", "M2")])
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT id, ref_no FROM transactions"), [(40, "1-1")])
        self.assertIn("NFE reaproveitada (tabela antiga): 1", saida)

    def test_banco_com_itens_na_tabela_antiga_continua_lendo_a_antiga(self):
        self.banco([nota("1-1")], [(1, "7", "LONA", 2, 10, 20, "Lona 440g", "M2")])
        saida = self.rodar()
        self.assertIn("Fonte                   : NOTA_FISCAL_ENTRADA", saida)
        self.assertEqual(self.oi.ver("SELECT ref_no FROM transactions"), [])  # sem fornecedor: pulada, como antes


if __name__ == "__main__":
    unittest.main()
