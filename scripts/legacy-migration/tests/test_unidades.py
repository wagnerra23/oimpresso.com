import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
ARGS = ("--alias", "x", "--target-business", str(BIZ), "--target", "local", "--output-dir")


class UnidadesDoDelphi(unittest.TestCase):
    def setUp(self):
        import tempfile
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.tabela("PRODUTO", ["CODIGO", "DESCRICAO", "UNIDADE", "VALOR", "ATIVO"], [
            ("A1", "Lona 440g", "ML", 10, "S"),
            ("A2", "Tinta", "ml", 5, "S"),
            ("A3", "Ilhós antigo", "QT", 1, "N"),
            ("A4", "Sem unidade", None, 1, "S"),
        ])
        self.delphi.tabela("UNIDADE", ["UNIDADE", "DESCRICAO", "TEM_DECIMAL"],
                           [("ML", "Metro Linear", "S"), ("ml", "Mililitro", "N")])
        self.oi = Banco(mysql=True)
        for t in ("units", "products", "product_variations", "variations"):
            self.oi.tabela(t, colunas_mysql(t))
        # id 1 é de OUTRA empresa: o padrão antigo (unit_id=1) apontava para ela.
        self.oi.ver("INSERT INTO units (id,business_id,actual_name,short_name,allow_decimal,created_by) "
                    "VALUES (1,99,'Alheia','ML',0,1),(2,98,'Pieces','Pc(s)',0,1)")

    def tearDown(self):
        self.dir.cleanup()

    def rodar(self, *extra):
        codigo, saida = rodar("import-produtos.py", self.delphi, self.oi, *ARGS, self.dir.name, *extra)
        self.assertEqual(codigo, 0, saida)
        return saida

    def test_cada_grafia_de_unidade_como_esta_e_so_na_empresa(self):
        self.rodar("--incluir-inativos")
        porproduto = self.oi.ver("SELECT p.sku, u.short_name, u.actual_name, u.allow_decimal, u.business_id "
                                 "FROM products p JOIN units u ON u.id=p.unit_id ORDER BY p.sku")
        self.assertEqual(porproduto, [
            ("A1", "ML", "Metro Linear", 1, BIZ), ("A2", "ml", "Mililitro", 0, BIZ),
            ("A3", "QT", "QT", 1, BIZ), ("A4", "Pc(s)", "Pieces", 0, BIZ)])

    def test_recarga_nao_duplica_nada(self):
        self.rodar("--incluir-inativos")
        antes = [self.oi.ver(f"SELECT COUNT(*) FROM {t}") for t in ("units", "products", "variations")]
        self.rodar("--incluir-inativos")
        self.assertEqual([self.oi.ver(f"SELECT COUNT(*) FROM {t}") for t in ("units", "products", "variations")], antes)

    def test_so_fiscal_nao_cria_unidade(self):
        self.rodar("--so-fiscal")
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM units"), [(2,)])



if __name__ == "__main__":
    unittest.main()
