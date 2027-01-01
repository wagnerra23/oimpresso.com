import importlib.util
import sys
import types
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).parent))
from falsos import PASTA, Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
ARGS = ("--alias", "x", "--target-business", str(BIZ), "--target", "local", "--output-dir")


def funcao(script, nome):
    spec = importlib.util.spec_from_file_location("script_da_funcao", PASTA / script)
    modulo = importlib.util.module_from_spec(spec)
    leitor = types.ModuleType("lib.firebird_reader")
    leitor.firebird_connect, leitor.sem_controles = None, None
    with mock.patch.dict(sys.modules, {"lib.firebird_reader": leitor}), mock.patch.object(sys, "path", [str(PASTA), *sys.path]):
        spec.loader.exec_module(modulo)
    return getattr(modulo, nome)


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

    def test_codigo_que_so_muda_no_acento_e_outro_produto(self):
        # O MySQL acha 'AÇO' quando se procura 'ACO'. Aqui a escolha entre os achados, letra por letra.
        o_proprio = funcao("import-produtos.py", "o_proprio")
        aco, acento = {"id": 1, "sku": "ACO"}, {"id": 2, "sku": "AÇO"}
        self.assertEqual(o_proprio([aco, acento], "AÇO", {"ACO", "AÇO"}), acento)
        self.assertIsNone(o_proprio([aco], "AÇO", {"ACO", "AÇO"}))
        # Quem só trocou a grafia na tela do oimpresso continua sendo o mesmo produto.
        self.assertEqual(o_proprio([{"id": 3, "sku": "lona"}], "LONA", {"LONA"}), {"id": 3, "sku": "lona"})

    def test_migrar_tudo_pede_os_inativos(self):
        fonte = (PASTA / "migrar-tudo.py").read_text(encoding="utf-8")
        self.assertIn('run_script("import-produtos.py", base_args() + ["--incluir-inativos"] + args_lojas(args), env)', fonte)

    def test_com_lojas_cada_produto_fica_ligado_as_duas_uma_vez_so(self):
        self.oi.tabela("business_locations", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at"], [(10, BIZ, None), (11, BIZ, None), (1, 99, None)])
        self.oi.tabela("product_locations", ["product_id", "location_id"])
        self.oi.ver("INSERT INTO products (id, business_id, officeimpresso_codigo, name, sku, tax_type, created_by) "
                    "VALUES (900, 99, 'A1', 'Da vizinha', 'A1', 'exclusive', 1)")
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM product_locations"), [(0,)])  # sem o mapa nada muda
        for _ in range(2):
            self.rodar("--lojas", "1:10,2:11")
        self.assertEqual(self.oi.ver("SELECT p.sku, l.location_id FROM product_locations l JOIN products p ON p.id = l.product_id "
                                     "ORDER BY 1, 2"), [(s, loja) for s in ("A1", "A2", "A4") for loja in (10, 11)])


class TipoNaCriacao(unittest.TestCase):
    """PRODUTO.CODPRODUTO_TIPO → PRODUTO_TIPO.CLASSIFICACAO já no INSERT do produto."""

    TIPOS = [
        (1, "Serviço", "PRODUTO"),        # nome diz serviço, modelo manda: produto
        (2, "Insumos", "BEMDECONSUMO"),
        (3, "Ferramenta", "PATRIMONIO"),
        (4, "Outros", "INVENTADO"),       # fora da lista: fica vazio, sem adivinhar
    ]

    def montar(self, com_modelo=True):
        import tempfile
        self.dir = tempfile.TemporaryDirectory()
        self.addCleanup(self.dir.cleanup)
        self.delphi = Banco(mysql=False)
        self.delphi.tabela("PRODUTO_TIPO", ["CODIGO", "DESCRICAO"] + ["CLASSIFICACAO"] * com_modelo,
                           [t if com_modelo else t[:2] for t in self.TIPOS])
        self.delphi.tabela("PRODUTO", ["CODIGO", "DESCRICAO", "UNIDADE", "VALOR", "ATIVO", "CODPRODUTO_TIPO"], [
            ("A1", "Instalação", "UN", 10, "S", 1),
            ("A2", "Lixa", "UN", 1, "S", 2),
            ("A3", "Furadeira", "UN", 1, "S", 3),
            ("A4", "Coisa", "UN", 1, "S", 4),
            ("A5", "Sem tipo", "UN", 1, "S", None),
        ])
        self.delphi.tabela("UNIDADE", ["UNIDADE", "DESCRICAO", "TEM_DECIMAL"], [("UN", "Unidade", "N")])
        self.oi = Banco(mysql=True)
        self.oi.tabela("products", colunas_mysql("products") + ["tipo_item", "tipo_origem_nome", "tipo_origem_modelo"])
        for t in ("units", "product_variations", "variations"):
            self.oi.tabela(t, colunas_mysql(t))
        self.oi.ver("INSERT INTO units (id,business_id,actual_name,short_name,allow_decimal,created_by) "
                    "VALUES (2,98,'Pieces','Pc(s)',0,1)")

    def rodar(self):
        codigo, saida = rodar("import-produtos.py", self.delphi, self.oi, *ARGS, self.dir.name)
        self.assertEqual(codigo, 0, saida)
        return saida

    def test_o_produto_ja_nasce_com_o_tipo_do_modelo_e_sem_a_origem(self):
        self.montar()
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT sku, tipo_item, tipo_origem_nome, tipo_origem_modelo "
                                     "FROM products WHERE business_id=98 ORDER BY sku"), [
            ("A1", "produto", None, None),
            ("A2", "uso_consumo", None, None),
            ("A3", "patrimonio", None, None),
            ("A4", None, None, None),
            ("A5", None, None, None),
        ])

    def test_recarga_nao_troca_o_tipo_que_alguem_corrigiu(self):
        self.montar()
        self.rodar()
        self.oi.ver("UPDATE products SET tipo_item='servico' WHERE sku='A1'")
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT tipo_item FROM products WHERE sku='A1'"), [("servico",)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM products"), [(5,)])

    def test_banco_sem_o_modelo_nao_adivinha_pelo_nome(self):
        self.montar(com_modelo=False)
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT tipo_item, tipo_origem_nome FROM products WHERE sku='A1'"),
                         [(None, None)])


if __name__ == "__main__":
    unittest.main()
