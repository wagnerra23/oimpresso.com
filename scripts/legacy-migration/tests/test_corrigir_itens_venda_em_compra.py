"""corrigir-itens-venda-em-compra.py: tira das compras os itens de venda pendurados nelas.

Cenário fictício na empresa 98 (a 99 é "outra empresa"):
  venda 10 "500-1" já tem a Lona; a compra 20 "500-1" tem a cópia da Lona e uma Placa
  que falta na venda (o Delphi confirma a Placa na venda 500-1);
  a compra 21 "600-1" tem um item cuja venda não foi importada;
  a compra 22 "700-1" tem um item que o Delphi não confirma;
  a compra 90 é da empresa 99, com o mesmo número: não pode ser tocada.
"""
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
SCRIPT = "corrigir-itens-venda-em-compra.py"


def linha(id_, transacao, produto, qtd, preco):
    return (id_, transacao, produto, produto * 10, qtd, preco, preco, 0)


class CorrigirItensVendaEmCompra(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.tabela("VENDA_PRODUTO", ["CODVENDA", "CODPRODUTO", "QUANT"], [
            ("500-1", "LONA", 2), ("500-1", "PLACA", 1), ("600-1", "LONA", 1), ("700-1", "LONA", 9)])
        self.oi = Banco(mysql=True)
        self.oi.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no", "type", "final_total"], [
            (10, BIZ, "500-1", "sell", 50), (20, BIZ, "500-1", "purchase", 0), (21, BIZ, "600-1", "purchase", 0),
            (12, BIZ, "700-1", "sell", 30), (22, BIZ, "700-1", "purchase", 0), (90, 99, "500-1", "purchase", 0)])
        self.oi.tabela("products", ["id INTEGER PRIMARY KEY", "business_id", "sku", "officeimpresso_codigo"], [
            (1, BIZ, "LONA", None), (2, BIZ, "PLACA", None), (3, 99, "LONA", None)])
        self.oi.tabela("transaction_sell_lines", colunas_mysql("transaction_sell_lines"))
        for valores in [
            linha(1, 10, 1, 2, 10),            # a Lona, na venda
            linha(2, 20, 1, 2, 10),            # cópia da Lona, na compra
            linha(3, 20, 2, 1, 30),            # a Placa, só na compra (falta na venda)
            linha(4, 21, 1, 1, 10),            # venda 600-1 não importada
            linha(5, 22, 1, 1, 30),            # o Delphi diz 9, não 1
            linha(6, 90, 3, 2, 10),            # outra empresa
        ]:
            self.oi.ver("INSERT INTO transaction_sell_lines (id, transaction_id, product_id, variation_id, quantity, "
                        f"unit_price, unit_price_inc_tax, item_tax) VALUES {valores}")

    def tearDown(self):
        self.dir.cleanup()

    def rodar(self, *extra):
        codigo, saida = rodar(SCRIPT, self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ),
                              "--output-dir", self.dir.name, *extra)
        self.assertEqual(codigo, 0, saida)
        return saida

    def onde(self):
        return self.oi.ver("SELECT id, transaction_id FROM transaction_sell_lines ORDER BY id")

    def test_dry_run_decide_mas_nao_grava(self):
        antes = self.onde()
        saida = self.rodar()
        self.assertEqual(self.onde(), antes)
        self.assertIn("copia             : 1", saida)
        self.assertIn("mover             : 1", saida)
        self.assertIn("conferir          : 1", saida)
        self.assertIn("sem_venda         : 1", saida)
        self.assertIn("passa a bater com o total   : 1", saida)

    def test_grava_apaga_a_copia_move_o_que_falta_e_nao_toca_o_resto(self):
        self.rodar("--target", "prod")
        # 2 (cópia) saiu; 3 foi para a venda 10; 4 e 5 ficam; 6 é de outra empresa.
        self.assertEqual(self.onde(), [(1, 10), (3, 10), (4, 21), (5, 22), (6, 90)])
        self.assertEqual(len(list(Path(self.dir.name).glob("backup-*.csv"))), 1)
        # Rodar de novo não acha mais nada para mudar.
        self.rodar("--target", "prod")
        self.assertEqual(self.onde(), [(1, 10), (3, 10), (4, 21), (5, 22), (6, 90)])

    def test_sem_venda_so_sai_quando_pedido(self):
        self.rodar("--target", "prod", "--remover-sem-venda")
        self.assertEqual(self.onde(), [(1, 10), (3, 10), (5, 22), (6, 90)])

    def test_segunda_copia_do_mesmo_item_nao_vai_para_a_venda(self):
        # A compra tem a Lona duas vezes; a venda e o Delphi têm uma só. Mover a segunda
        # duplicaria a Lona na venda: ela fica para conferir.
        self.oi.ver("INSERT INTO transaction_sell_lines (id, transaction_id, product_id, variation_id, quantity, "
                    "unit_price, unit_price_inc_tax, item_tax) VALUES (7, 20, 1, 10, 2, 10, 10, 0)")
        self.rodar("--target", "prod")
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transaction_sell_lines WHERE transaction_id = 10 AND product_id = 1"),
                         [(1,)])
        self.assertEqual(self.oi.ver("SELECT transaction_id FROM transaction_sell_lines WHERE id = 7"), [(20,)])


if __name__ == "__main__":
    unittest.main()
