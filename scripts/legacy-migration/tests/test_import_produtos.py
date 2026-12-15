import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import PASTA, Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
ARGS = ("--alias", "x", "--target-business", str(BIZ), "--target", "local", "--output-dir")


class ImportProdutos(unittest.TestCase):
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

    def test_codigo_do_delphi_vai_tambem_para_officeimpresso_codigo(self):
        self.rodar("--incluir-inativos")
        linhas = self.oi.ver("SELECT sku, officeimpresso_codigo, business_id FROM products ORDER BY sku")
        self.assertEqual(linhas, [(c, c, BIZ) for c in ("A1", "A2", "A3", "A4")])

    def test_inativo_so_entra_quando_pedido_e_entra_como_inativo(self):
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM products WHERE sku='A3'"), [(0,)])
        self.rodar("--incluir-inativos")
        self.assertEqual(self.oi.ver("SELECT sku FROM products WHERE is_inactive=1"), [("A3",)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM products WHERE not_for_selling=1"), [(0,)])

    def test_recarga_nao_duplica_nada(self):
        self.rodar("--incluir-inativos")
        antes = [self.oi.ver(f"SELECT COUNT(*) FROM {t}") for t in ("units", "products", "variations")]
        self.rodar("--incluir-inativos")
        self.assertEqual([self.oi.ver(f"SELECT COUNT(*) FROM {t}") for t in ("units", "products", "variations")], antes)

    def test_migrar_tudo_pede_os_inativos(self):
        fonte = (PASTA / "migrar-tudo.py").read_text(encoding="utf-8")
        self.assertIn('run_script("import-produtos.py", base_args() + ["--incluir-inativos"], env)', fonte)


if __name__ == "__main__":
    unittest.main()
