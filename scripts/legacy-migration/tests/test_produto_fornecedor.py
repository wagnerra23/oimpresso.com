import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

ARGS = ("--alias", "x", "--target-business", "98", "--target")


class ProdutoFornecedor(unittest.TestCase):
    def setUp(self):
        self.delphi = Banco(mysql=False)
        self.delphi.tabela("PRODUTO", ["CODIGO", "UNIDADE", "UN_PADRAO_COMPRA", "QUANT_COMPRA", "ATIVO"], [
            ("A", "M", "RL", 50, "S"), ("B", "PC", "PC", 1, "S"), ("C", "PC", None, 1, "S"), ("D", "PC", None, 1, "S")])
        # Documentos fictícios: dígitos repetidos.
        self.delphi.tabela("PESSOAS", ["CODIGO", "CNPJCPF"],
                           [(1, "11.111.111/1111-11"), (2, None)])  # pii-allowlist: fictício
        self.delphi.tabela("PRODUTO_FORNECEDOR", [
            "CODPRODUTO", "PESSOA_RESPONSAVEL_CODIGO", "CODFABRICA_ORIGINAL", "CODFABRICA", "ATIVO"], [
            ("A", 1, "X-100/A", "X100", None), ("B", 1, "R7", "R7", "S"), ("C", 1, "r7", "r7", "S"),
            ("D", 2, "Z", "Z", "S"), ("D", 1, None, None, "S"), ("D", 1, "Q", "Q", "N")])
        self.oi = Banco(mysql=True)
        for t in ("products", "variations"):
            self.oi.tabela(t, colunas_mysql(t))
        self.oi.tabela("compras_produto_fornecedor", [
            "business_id", "cnpj_fornecedor", "codigo_fornecedor COLLATE NOCASE", "variation_id", "created_by",
            "created_at", "updated_at", "UNIQUE (business_id, cnpj_fornecedor, codigo_fornecedor)"])
        self.oi.tabela("product_conferencias", [
            "business_id", "product_id", "motivo", "detalhe", "created_at", "updated_at",
            "UNIQUE (business_id, product_id, motivo)"])
        # O produto A da empresa 99 existe para provar que ninguém atravessa a empresa.
        for pid, (biz, cod) in enumerate([(99, "A"), (98, "A"), (98, "B"), (98, "C"), (98, "D")], 1):
            self.oi.ver("INSERT INTO products (id,business_id,name,unit_id,sku,officeimpresso_codigo,created_by,tax_type) "
                        f"VALUES ({pid},{biz},'P',1,'{cod}','{cod}',1,'exclusive')")
            self.oi.ver("INSERT INTO variations (id,product_id,product_variation_id,name) "
                        f"VALUES ({pid * 10},{pid},1,'DUMMY')")

    def rodar(self, alvo="local"):
        rc, saida = rodar("import-produto-fornecedor.py", self.delphi, self.oi, *ARGS, alvo)
        self.assertEqual(rc, 0, saida)

    def vinculos(self):
        return self.oi.ver("SELECT business_id, cnpj_fornecedor, codigo_fornecedor, variation_id "
                           "FROM compras_produto_fornecedor")

    def avisos(self):
        return self.oi.ver("SELECT product_id, motivo, detalhe FROM product_conferencias ORDER BY product_id, motivo")

    def test_grava_so_o_vinculo_sem_duvida_e_avisa_o_resto(self):
        self.rodar()
        self.assertEqual(self.vinculos(), [(98, "11111111111111", "X-100/A", 20)])
        self.assertEqual([a[:2] for a in self.avisos()], [
            (2, "unidade_compra_diferente"), (3, "codigo_fornecedor_repetido"), (4, "codigo_fornecedor_repetido")])
        self.assertEqual(self.avisos()[0][2], "Compra em RL; estoque em M")

    def test_codigo_repetido_com_um_so_ativo_fica_com_o_ativo(self):
        self.delphi.ver("UPDATE PRODUTO SET ATIVO='N' WHERE CODIGO='B'")
        self.rodar()
        self.assertIn((98, "11111111111111", "R7", 40), self.vinculos())
        self.assertEqual([a[1] for a in self.avisos()], ["unidade_compra_diferente"])

    def test_recarga_respeita_o_que_alguem_corrigiu(self):
        self.rodar()
        self.oi.ver("UPDATE compras_produto_fornecedor SET variation_id=50")
        avisos = self.avisos()
        self.rodar()
        self.assertEqual(self.vinculos(), [(98, "11111111111111", "X-100/A", 50)])
        self.assertEqual(self.avisos(), avisos)

    def test_dry_run_nao_grava(self):
        self.rodar("dry-run")
        self.assertEqual((self.vinculos(), self.avisos()), ([], []))


if __name__ == "__main__":
    unittest.main()
