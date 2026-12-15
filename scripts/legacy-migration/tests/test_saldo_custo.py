import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BASE = ("--alias", "x", "--target-business", "98", "--target", "local")


class SaldoECusto(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.addCleanup(self.dir.cleanup)
        self.oi = Banco(mysql=True)
        for t in ("units", "products", "product_variations", "variations", "variation_location_details"):
            self.oi.tabela(t, colunas_mysql(t))
        self.oi.ver("INSERT INTO units (id,business_id,actual_name,short_name,allow_decimal,created_by) "
                    "VALUES (1,98,'Peca','PC',0,1)")
        self.delphi = Banco(mysql=False)

    def produtos(self, colunas, *linhas):
        self.delphi.tabela("PRODUTO", ["CODIGO", "DESCRICAO", "UNIDADE", "VALOR", "ATIVO", *colunas],
                           [(cod, "Produto " + cod, "PC", 10, "S", *resto) for cod, *resto in linhas])

    def saldos(self, *linhas):
        self.delphi.tabela("PRODUTO_ESTOQUE", ["CODPRODUTO", "CODEMPRESA", "ESTOQUE"], linhas)

    def importar(self):
        rc, saida = rodar("import-produtos.py", self.delphi, self.oi, *BASE, "--output-dir", self.dir.name)
        self.assertEqual(rc, 0, saida)

    def enriquecer(self):
        rc, saida = rodar("enrich-produtos.py", self.delphi, self.oi, *BASE, "--location-id", "7")
        self.assertEqual(rc, 0, saida)

    def por_sku(self, coluna, tabela="products p"):
        return dict(self.oi.ver(f"SELECT p.sku, {coluna} FROM {tabela} ORDER BY p.sku"))

    def test_saldo_vem_de_produto_estoque_somando_as_linhas(self):
        self.produtos(["CUSTO"], ("A", 1), ("B", 1), ("C", 1), ("D", 1))
        self.saldos(("A", 1, 3), ("A", 2, 4), ("B", 1, -2), ("C", 1, 0))
        self.importar()
        # Negativo liga o controle; zerado e sem linha não ligam.
        self.assertEqual(self.por_sku("p.enable_stock"), {"A": 1, "B": 1, "C": 0, "D": 0})
        self.enriquecer()
        vld = "products p JOIN variation_location_details d ON d.product_id=p.id AND d.location_id=7"
        self.assertEqual(self.por_sku("d.qty_available", vld), {"A": 7, "B": -2, "C": 0, "D": 0})

    def test_saldo_zero_na_recarga_nao_desliga_o_controle_ligado_a_mao(self):
        self.produtos(["CUSTO"], ("A", 1))
        self.saldos(("A", 1, 0))
        self.importar()
        self.oi.ver("UPDATE products SET enable_stock=1")
        self.importar()
        self.assertEqual(self.por_sku("p.enable_stock"), {"A": 1})

    def test_sem_nenhuma_fonte_de_saldo_o_gravado_nao_vira_zero(self):
        self.produtos(["CUSTO"], ("A", 1))
        self.importar()
        self.oi.ver("INSERT INTO variation_location_details (product_id,product_variation_id,variation_id,location_id,"
                    "qty_available) VALUES (1,1,1,7,55)")
        self.enriquecer()
        self.assertEqual(self.oi.ver("SELECT qty_available FROM variation_location_details"), [(55,)])

    def test_custo_vem_de_CUSTO_mesmo_zerado(self):
        self.produtos(["CUSTO", "CUSTO_LOJA", "CUSTO_FABR"], ("A", 8, 5, 3), ("B", 0, 5, 3))
        self.saldos()
        self.importar()
        self.enriquecer()
        v = "products p JOIN variations v ON v.product_id=p.id"
        self.assertEqual(self.por_sku("v.default_purchase_price", v), {"A": 8, "B": 0})

    def test_banco_antigo_sem_CUSTO_segue_a_ordem_de_antes(self):
        self.produtos(["CUSTO_LOJA", "CUSTO_MEDIO", "CUSTO_FABR", "ESTOQUE"], ("A", 0, 0, 3, 9), ("B", 5, 4, 3, 0))
        self.importar()
        self.enriquecer()
        v = "products p JOIN variations v ON v.product_id=p.id"
        self.assertEqual(self.por_sku("v.default_purchase_price", v), {"A": 3, "B": 5})
        self.assertEqual(self.por_sku("p.enable_stock"), {"A": 1, "B": 0})


if __name__ == "__main__":
    unittest.main()
