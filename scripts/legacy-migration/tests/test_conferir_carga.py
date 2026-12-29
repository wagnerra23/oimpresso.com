"""conferir-carga.py (UC-MIG-POS-05): a venda gravada bate com a venda no Delphi?

Cenário fictício na empresa 98 (a 99 é "outra empresa"):
  venda 1 "100-1": 2 itens no Delphi e 2 no oimpresso, mesma soma.
  venda 2 "200-1": 1 item no Delphi, gravado como só texto.
  compra 9 "100-1": mesmo número da venda 1 (normal; não reprova).
"""
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98


class ConferirCarga(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.tabela("VENDA_PRODUTO", ["CODVENDA", "QUANT", "VALOR"],
                           [("100-1", 2, 10), ("100-1", 1, 5), ("200-1", 3, 4)])
        self.oi = Banco(mysql=True)
        self.oi.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no", "type"], [
            (1, BIZ, "100-1", "sell"), (2, BIZ, "200-1", "sell"), (9, BIZ, "100-1", "purchase"),
            (50, 99, "100-1", "sell")])
        self.oi.tabela("transaction_sell_lines", colunas_mysql("transaction_sell_lines"))
        self.linha(1, 2, 10)
        self.linha(1, 1, 5)
        self.linha(50, 1, 1)  # outra empresa: não entra na conta
        self.oi.tabela("itens_historico_texto", ["id INTEGER PRIMARY KEY", "business_id", "transaction_id",
                                                 "quantidade", "valor_unitario"], [(1, BIZ, 2, 3, 4)])

    def tearDown(self):
        self.dir.cleanup()

    def linha(self, transacao, qtd, preco):
        self.oi.ver("INSERT INTO transaction_sell_lines (transaction_id, product_id, variation_id, quantity, "
                    f"unit_price, unit_price_inc_tax, item_tax) VALUES ({transacao}, 1, 1, {qtd}, {preco}, {preco}, 0)")

    def rodar(self):
        return rodar("conferir-carga.py", self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ),
                     "--output-dir", self.dir.name)

    def test_carga_que_confere_passa_e_mesmo_numero_nao_reprova(self):
        codigo, saida = self.rodar()
        self.assertEqual(codigo, 0, saida)
        self.assertIn("Venda e compra com mesmo nº  : 1", saida)

    def test_item_de_venda_numa_compra_reprova(self):
        self.linha(9, 1, 5)
        codigo, saida = self.rodar()
        self.assertEqual(codigo, 7, saida)
        self.assertIn("Item de venda fora de venda  : 1", saida)

    def test_venda_sem_item_que_tem_item_no_delphi_reprova(self):
        self.oi.ver("DELETE FROM itens_historico_texto")
        codigo, saida = self.rodar()
        self.assertEqual(codigo, 7, saida)
        self.assertIn("Venda sem item (Delphi tem)  : 1", saida)

    def test_item_a_menos_reprova_pela_contagem_e_pela_soma(self):
        self.oi.ver("DELETE FROM transaction_sell_lines WHERE transaction_id = 1 AND quantity = 1")
        codigo, saida = self.rodar()
        self.assertEqual(codigo, 7, saida)
        self.assertIn("Quantidade de itens diverge  : 1", saida)
        self.assertIn("Soma dos itens diverge       : 1", saida)

    def test_quantidade_inventada_reprova_pela_soma(self):
        # A quantidade zero que virava 1: mesma contagem, soma diferente.
        self.delphi.ver("UPDATE VENDA_PRODUTO SET QUANT = 0 WHERE CODVENDA = '100-1' AND VALOR = 5")
        codigo, saida = self.rodar()
        self.assertEqual(codigo, 7, saida)
        self.assertIn("Quantidade de itens diverge  : 0", saida)
        self.assertIn("Soma dos itens diverge       : 1", saida)
        self.assertEqual(len(list(Path(self.dir.name).glob("conferencia-carga-*.csv"))), 1)

    def test_centavo_de_arredondamento_por_item_nao_reprova(self):
        # Venda 1 tem 2 itens: até 0,02 de diferença é arredondamento; 0,03 já não é.
        self.delphi.ver("UPDATE VENDA_PRODUTO SET VALOR = 4.98 WHERE CODVENDA = '100-1' AND VALOR = 5")
        self.assertEqual(self.rodar()[0], 0)
        self.delphi.ver("UPDATE VENDA_PRODUTO SET VALOR = 4.97 WHERE CODVENDA = '100-1' AND VALOR = 4.98")
        codigo, saida = self.rodar()
        self.assertEqual(codigo, 7, saida)
        self.assertIn("Soma dos itens diverge       : 1", saida)

    def test_item_de_venda_em_compra_de_outra_empresa_nao_entra(self):
        self.oi.ver("INSERT INTO transactions (id, business_id, ref_no, type) VALUES (60, 99, '100-1', 'purchase')")
        self.linha(60, 1, 5)
        codigo, saida = self.rodar()
        self.assertEqual(codigo, 0, saida)

    def test_venda_vazia_tambem_no_delphi_nao_reprova(self):
        self.oi.ver("INSERT INTO transactions (id, business_id, ref_no, type) VALUES (3, 98, '300-1', 'sell')")
        codigo, saida = self.rodar()
        self.assertEqual(codigo, 0, saida)


if __name__ == "__main__":
    unittest.main()
