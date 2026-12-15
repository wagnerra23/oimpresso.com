"""import-venda-itens.py depois da decisão [W] 2026-12-15 (1A e 2A).

Exemplo fictício: a mesma Lona 440g em duas medidas na mesma venda.
  2 peças de 1,20 × 0,80 = 1,92 m² · 1 peça de 3,00 × 1,00 = 3,00 m².
"""
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
ARGS = ("--alias", "x", "--target-business", str(BIZ), "--target", "local", "--output-dir")
COLS_VP = ["CODIGO", "CODVENDA", "CODPRODUTO", "PRODUTO", "QUANT", "VALOR", "VALOR_PRAZO",
           "ACRESCIMO_DESCONTO", "UNIDADE", "VICMS", "VICMSST", "IPI_VIPI", "LARG", "COMP", "QTDADEPECA"]


def item(codigo, produto, descricao, quant, larg=None, comp=None, pecas=None):
    return (codigo, "V1", produto, descricao, quant, 10, None, None, "M2", 0, 0, 0, larg, comp, pecas)


class ImportVendaItens(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.tabela("VENDA", ["CODIGO", "DT_EMISSAO"], [("V1", "2026-12-01")])
        self.oi = Banco(mysql=True)
        self.oi.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no"], [(1, BIZ, "V1")])
        self.oi.tabela("products", ["id INTEGER PRIMARY KEY", "business_id", "sku"],
                       [(10, BIZ, "LONA"), (11, BIZ, "PS3"), (20, 99, "PS2")])
        self.oi.tabela("variations", ["id INTEGER PRIMARY KEY", "product_id"], [(100, 10), (110, 11), (200, 20)])
        # PS1 foi trocado por PS3 no Delphi, com a troca registrada.
        self.oi.tabela("product_codigos_anteriores", ["business_id", "product_id", "codigo"], [(BIZ, 11, "PS1")])
        self.oi.tabela("transaction_sell_lines", colunas_mysql("transaction_sell_lines")
                       + ["legacy_codigo", "UNIQUE(transaction_id, legacy_codigo)"])
        self.oi.tabela("itens_historico_texto", [
            "id INTEGER PRIMARY KEY", "business_id NOT NULL", "transaction_id NOT NULL", "legacy_codigo NOT NULL",
            "codigo_produto", "descricao NOT NULL", "quantidade NOT NULL DEFAULT 0", "unidade", "valor_unitario",
            "created_at", "updated_at", "UNIQUE(transaction_id, legacy_codigo)"])
        self.oi.tabela("sell_line_producao", [
            "id INTEGER PRIMARY KEY", "business_id NOT NULL", "transaction_id NOT NULL",
            "transaction_sell_line_id NOT NULL UNIQUE", "pecas NOT NULL DEFAULT 1", "altura", "largura", "area",
            "tipo_impressao", "local_aplicacao", "funcionario_id", "created_at", "updated_at"])

    def tearDown(self):
        self.dir.cleanup()

    def itens(self, *linhas):
        self.delphi.tabela("VENDA_PRODUTO", COLS_VP, linhas)

    def rodar(self):
        codigo, saida = rodar("import-venda-itens.py", self.delphi, self.oi, *ARGS, self.dir.name)
        self.assertEqual(codigo, 0, saida)
        return saida

    def test_mesmo_produto_em_duas_medidas_vira_duas_linhas_com_as_medidas(self):
        self.itens(item(1, "LONA", "Lona 440g", 1.92, 0.8, 1.2, 2), item(2, "LONA", "Lona 440g", 3, 1, 3, 1))
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT legacy_codigo, product_id, quantity FROM transaction_sell_lines ORDER BY id"),
                         [("1", 10, 1.92), ("2", 10, 3.0)])
        self.assertEqual(self.oi.ver("SELECT business_id, pecas, altura, largura, area FROM sell_line_producao ORDER BY id"),
                         [(BIZ, 2, 1.2, 0.8, 1.92), (BIZ, 1, 3.0, 1.0, 3.0)])

    def test_rodar_de_novo_atualiza_no_lugar_e_a_medida_segue_presa_a_linha(self):
        self.itens(item(1, "LONA", "Lona 440g", 1.92, 0.8, 1.2, 2), item(2, "LONA", "Lona 440g", 3, 1, 3, 1))
        self.rodar()
        antes = self.oi.ver("SELECT id, legacy_codigo FROM transaction_sell_lines ORDER BY id")
        medidas = self.oi.ver("SELECT transaction_sell_line_id, area FROM sell_line_producao ORDER BY id")
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT id, legacy_codigo FROM transaction_sell_lines ORDER BY id"), antes)
        self.assertEqual(self.oi.ver("SELECT transaction_sell_line_id, area FROM sell_line_producao ORDER BY id"), medidas)

    def test_linha_de_carga_antiga_sem_codigo_sai_e_volta_com_ele(self):
        self.oi.ver("INSERT INTO transaction_sell_lines (transaction_id, product_id, variation_id, quantity, "
                    "unit_price, unit_price_inc_tax, item_tax) VALUES (1, 10, 100, 1.92, 10, 10, 0)")
        self.itens(item(1, "LONA", "Lona 440g", 1.92))
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT legacy_codigo FROM transaction_sell_lines"), [("1",)])
        self.assertIn("Cargas antigas removidas : 1", saida)

    def test_produto_que_nao_existe_mais_fica_so_como_texto(self):
        # PS2 existe só em OUTRA empresa: não pode ser usado aqui.
        self.itens(item(1, "PS2", "Placa PS 2mm", 3), item(2, "PS1", "Placa PS antiga", 2))
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT business_id, transaction_id, legacy_codigo, codigo_produto, descricao, quantidade "
                                     "FROM itens_historico_texto"), [(BIZ, 1, "1", "PS2", "Placa PS 2mm", 3.0)])
        # O código trocado com registro vai para o produto novo.
        self.assertEqual(self.oi.ver("SELECT legacy_codigo, product_id FROM transaction_sell_lines"), [("2", 11)])
        self.assertIn("Só texto (sem produto)   : 1", saida)
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(1,)])

    def cadastro_completo(self):
        """products/variations com as colunas reais, para o importador poder criar cadastro."""
        for t in ("products", "variations"):
            self.oi.ver(f"ALTER TABLE {t} RENAME TO {t}_minima")
        self.oi.tabela("products", colunas_mysql("products") + ["tipo_item"])
        self.oi.tabela("variations", colunas_mysql("variations"))
        self.oi.tabela("product_variations", colunas_mysql("product_variations"))
        self.oi.tabela("units", colunas_mysql("units"))
        self.oi.ver("INSERT INTO units (id, business_id, actual_name, short_name, allow_decimal, created_by) "
                    "VALUES (4, 98, 'Hora', 'H', 1, 1)")
        for pid, biz, sku in ((10, BIZ, "LONA"), (11, BIZ, "PS3"), (20, 99, "PS2")):
            self.oi.ver(f"INSERT INTO products (id, business_id, name, type, sku, tax_type, created_by) "
                        f"VALUES ({pid}, {biz}, '{sku}', 'single', '{sku}', 'exclusive', 1)")
            self.oi.ver(f"INSERT INTO variations (id, product_id, product_variation_id, name) "
                        f"VALUES ({pid * 10}, {pid}, 1, 'DUMMY')")

    def test_uc_mig_15_item_sem_produto_vira_cadastro_inativo_e_linha_normal(self):
        self.cadastro_completo()
        self.delphi.tabela("PRODUTO_TIPO", ["CODIGO", "DESCRICAO", "CLASSIFICACAO"], [(5, "Serviços", "SERVICO")])
        self.delphi.tabela("VENDA_PRODUTO", COLS_VP + ["CODPRODUTO_TIPO"], [
            item(1, "LONA", "Lona 440g", 2) + (None,),
            item(2, "PS2", "Placa PS 2mm", 3) + (None,),       # PS2 só existe em outra empresa
            item(3, "PS1", "Placa PS antiga", 1) + (None,),    # troca registrada: vai para PS3
            item(4, None, "Arte final", 1) + (5,),             # sem código no Delphi
            item(5, "", "arte final", 2) + (5,),               # a mesma descrição: o mesmo cadastro
            item(6, "PS2", "Placa PS 2mm", 1) + (None,)])
        codigo, saida = rodar("import-venda-itens.py", self.delphi, self.oi, *ARGS, self.dir.name,
                              "--item-sem-produto", "produto-inativo")
        self.assertEqual(codigo, 0, saida)
        self.assertIn("Item no cadastro inativo : 4 (2 cadastro(s) criado(s))", saida)
        novos = self.oi.ver("SELECT name, sku, officeimpresso_codigo, is_inactive, enable_stock, tipo_item "
                            "FROM products WHERE business_id = 98 AND id NOT IN (10, 11) ORDER BY id")
        self.assertEqual([n[:3] for n in novos][0], ("Placa PS 2mm", "PS2", "PS2"))
        self.assertEqual([n[0] for n in novos], ["Placa PS 2mm", "Arte final"])
        self.assertEqual({(n[3], n[4]) for n in novos}, {(1, 0)})  # inativo e sem estoque
        self.assertEqual([n[5] for n in novos], ["produto", "servico"])
        self.assertIsNone(novos[1][2])
        # Toda linha entra com produto, quantidade e preço: o total por produto fecha com a venda.
        self.assertEqual(self.oi.ver("SELECT COUNT(*), SUM(quantity * unit_price) FROM transaction_sell_lines"),
                         [(6, 100.0)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(0,)])
        rodar("import-venda-itens.py", self.delphi, self.oi, *ARGS, self.dir.name, "--item-sem-produto", "produto-inativo")
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM products"), [(5,)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transaction_sell_lines"), [(6,)])

    def test_uc_mig_15_sem_a_opcao_segue_a_regra_atual(self):
        self.cadastro_completo()
        self.itens(item(1, "PS2", "Placa PS 2mm", 3), item(2, None, "Arte final", 1))
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM products"), [(3,)])
        self.assertEqual(self.oi.ver("SELECT codigo_produto FROM itens_historico_texto"), [("PS2",)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transaction_sell_lines"), [(0,)])
        self.assertIn("Skipped (sem transaction): 1", saida)  # sem código, o item segue de fora

    def test_medida_que_nao_confere_com_a_quantidade_nao_e_gravada_e_e_contada(self):
        # Em centímetros, 80 × 120 × 2 não dá 1,92: não é metro.
        self.itens(item(1, "LONA", "Lona 440g", 1.92, 80, 120, 2), item(2, "LONA", "Lona 440g", 1, 1, 1, 1))
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transaction_sell_lines"), [(2,)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM sell_line_producao"), [(0,)])
        # O padrão do cadastro (1 × 1) não é medida e não conta como erro.
        self.assertIn("Medidas que não conferem : 1", saida)


if __name__ == "__main__":
    unittest.main()
