import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import PASTA, Banco, colunas_mysql, rodar  # noqa: E402

NCM = "39199090"


class TiposEAvisos(unittest.TestCase):
    def montar(self, tipos, produtos, historico=(), lista=(), com_modelo=True):
        self.delphi, self.oi = Banco(mysql=False), Banco(mysql=True)
        self.delphi.tabela("PRODUTO_TIPO", ["CODIGO", "DESCRICAO"] + ["CLASSIFICACAO"] * com_modelo,
                           [t if com_modelo else t[:2] for t in tipos])
        self.delphi.tabela("PRODUTO", ["CODIGO", "DESCRICAO", "CODPRODUTO_TIPO", "CODNF_NCM"], produtos)  # NCM fica no banco: não pode gerar aviso
        self.delphi.tabela("PRODUTO_COMPOSICAO", ["CODPRODUTO"], [(c,) for c in lista])
        self.delphi.tabela("HISTORICO", ["TABELA", "OBS", "DATA", "HORA"], historico)
        self.oi.tabela("products", colunas_mysql("products") + ["tipo_item", "tipo_origem_nome", "tipo_origem_modelo"])
        self.oi.tabela("product_conferencias", [
            "business_id", "product_id", "motivo", "detalhe", "conferido_em", "created_at", "updated_at",
            "UNIQUE (business_id, product_id, motivo)"])
        self.oi.tabela("product_codigos_anteriores", [
            "business_id", "product_id", "codigo COLLATE NOCASE", "trocado_em", "created_at", "updated_at",
            "UNIQUE (business_id, product_id, codigo)"])
        for biz in (99, 98):  # 99 tem os mesmos códigos e não pode ser tocada
            for p in produtos:
                self.oi.ver("INSERT INTO products (business_id,name,unit_id,sku,officeimpresso_codigo,created_by,tax_type) "
                            f"VALUES ({biz},'P',1,'{p[0]}','{p[0]}',1,'exclusive')")

    def rodar(self, alvo="local"):
        rc, saida = rodar("import-produto-tipos.py", self.delphi, self.oi, "--alias", "x",
                          "--target-business", "98", "--target", alvo)
        self.assertEqual(rc, 0, saida)

    def tipos(self, coluna="tipo_item"):
        return dict(self.oi.ver(f"SELECT sku, {coluna} FROM products WHERE business_id=98"))

    def avisos(self):
        return set(self.oi.ver("SELECT p.sku, c.motivo FROM product_conferencias c JOIN products p ON p.id=c.product_id "
                               "AND p.business_id=c.business_id"))

    def test_cada_modelo_vira_o_tipo_combinado(self):
        esperado = {"PRODUTO": "produto", "COMPOSICAO": "produto", "PERSONALIZADO": "produto", "VARIACAO": "produto",
                    "SERVICO": "servico", "MATERIAPRIMA": "materia_prima", "USOECONSUMO": "uso_consumo",
                    "BEMDECONSUMO": "uso_consumo", "PATRIMONIO": "patrimonio"}
        self.montar([(m, "Nome livre", m) for m in esperado], [(m, "X", m, NCM) for m in esperado], lista=esperado)
        self.rodar()
        self.assertEqual(self.tipos(), esperado)
        self.assertEqual(self.avisos(), {("VARIACAO", "variacao")})
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM products WHERE business_id=99 AND tipo_origem_nome IS NOT NULL"),
                         [(0,)])

    def test_uc_mig_05_ncm_invalido_nao_gera_aviso(self):
        self.montar([(1, "Produto", "PRODUTO")], [("A", "X", 1, ""), ("B", "X", 1, "0"), ("C", "X", 1, "00000000")])
        self.rodar()
        self.assertEqual(self.avisos(), set())

    def test_um_aviso_para_cada_motivo(self):
        """Fórmula sem lista de materiais: Produto "a conferir"; com lista, sem aviso.

        @covers-us US-PROD-033
        """
        self.montar([(1, "SERVIÇO", "PRODUTO"), (2, "Fórmula", "PRODUTO"), (3, "Matéria-prima", "MATERIAPRIMA"),
                     (4, "Outro", "INVENTADO"), (5, "Kit", "COMPOSICAO")],
                    [("A", "Instalação", 1, NCM), ("B", "Tinta mista", 2, NCM), ("C", " ", 3, "0"),
                     ("D", "X", 4, NCM), ("E", "X", None, NCM), ("F", "X", 5, NCM), ("G", "Com lista", 2, NCM)], lista=["G"])
        self.rodar()
        self.assertEqual(self.avisos(), {
            ("B", "formula_sem_composicao"), ("C", "sem_nome"), ("D", "sem_tipo"), ("F", "formula_sem_composicao")})
        self.assertEqual(self.tipos()["A"], "produto")  # vale o modelo, mesmo chamado "Serviço"
        self.assertIsNone(self.tipos()["D"])

    def test_uc_mig_03_produto_sem_tipo_entra_como_produto_sem_aviso(self):
        self.montar([(1, "Outro", "INVENTADO")], [("A", "X", None, NCM), ("B", "X", 1, NCM)])
        self.rodar()
        self.assertEqual(self.tipos(), {"A": "produto", "B": None})
        self.assertEqual(self.avisos(), {("B", "sem_tipo")})

    def test_uc_mig_02_nome_de_outro_modelo_nao_gera_aviso_e_sai_na_lista_para_corrigir(self):
        self.montar([(1, "SERVIÇO", "PRODUTO"), (2, "Matéria-prima", "MATERIAPRIMA"), (3, "Kit", "PRODUTO")],
                    [("A", "X", 1, NCM), ("B", "X", 1, NCM), ("C", "X", 2, NCM), ("D", "X", 3, NCM)])
        rc, saida = rodar("import-produto-tipos.py", self.delphi, self.oi, "--alias", "x", "--target-business", "98")
        self.assertEqual(rc, 0, saida)
        self.assertIn("Tipos para corrigir no Delphi ANTES de migrar", saida)
        self.assertIn("SERVIÇO (modelo PRODUTO): 2 produto(s)", saida)
        self.assertNotIn("Matéria-prima (modelo", saida)
        self.assertNotIn("Kit (modelo", saida)
        self.rodar()
        self.assertEqual(self.tipos(), {"A": "produto", "B": "produto", "C": "materia_prima", "D": "produto"})
        self.assertEqual(self.avisos(), set())

    def test_banco_sem_o_modelo_nao_adivinha_pelo_nome(self):
        self.montar([(1, "SERVIÇO", None)], [("A", "X", 1, NCM)], com_modelo=False)
        self.rodar()
        self.assertEqual((self.tipos(), self.avisos()), ({"A": None}, {("A", "sem_tipo")}))
        self.assertEqual(self.tipos("tipo_origem_nome"), {"A": None})

    def test_uc_mig_01_tipo_do_item_e_gravado_e_a_origem_nao(self):
        # "SERVIÇO" com modelo PRODUTO: o produto fica Produto; o nome e o modelo do Delphi não vão para o produto.
        self.montar([(1, "SERVIÇO", "PRODUTO"), (2, "Insumos", "MATERIAPRIMA")], [("A", "X", 1, NCM), ("B", "X", 2, NCM)])
        self.rodar()
        self.assertEqual(self.tipos(), {"A": "produto", "B": "materia_prima"})
        self.assertEqual(self.tipos("tipo_origem_nome"), {"A": None, "B": None})
        self.assertEqual(self.tipos("tipo_origem_modelo"), {"A": None, "B": None})

    def test_uc_mig_01_tipo_nao_decidido_guarda_nome_e_modelo_no_aviso(self):
        self.montar([(1, "Outro", "INVENTADO")], [("A", "X", 1, NCM)])
        self.rodar()
        self.assertEqual(self.tipos(), {"A": None})
        self.assertEqual(self.oi.ver("SELECT detalhe FROM product_conferencias WHERE motivo='sem_tipo'"),
                         [("Tipo no Delphi: Outro; modelo: INVENTADO",)])

    def test_uc_mig_01_recarga_nao_apaga_origem_ja_gravada(self):
        # Produto que já nasceu com a origem (ex.: pelo import-produtos.py) não perde o que tem.
        self.montar([(1, "SERVIÇO", "PRODUTO")], [("A", "X", 1, NCM)])
        self.oi.ver("UPDATE products SET tipo_origem_nome='SERVIÇO', tipo_origem_modelo='PRODUTO' WHERE business_id=98")
        self.rodar()
        self.assertEqual((self.tipos("tipo_origem_nome"), self.tipos("tipo_origem_modelo")),
                         ({"A": "SERVIÇO"}, {"A": "PRODUTO"}))

    def test_uc_mig_06_troca_de_codigo_segue_a_corrente(self):
        self.montar([(1, "Produto", "PRODUTO")], [("C", "X", 1, NCM)], historico=[
            ("PRODUTO", "CODIGO||B||C", "2024-02-01", "10:00"), ("PRODUTO", "CODIGO||A||B", "2023-01-01", "10:00"),
            ("PRODUTO", "CODIGO||||C", "2022-01-01", "10:00"), ("PRODUTO", "VALOR||1||2", "2022-01-01", "10:00"),
            ("AGENDA", "CODIGO||Z||C", "2022-01-01", "10:00")])
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT p.sku, p.business_id, a.codigo, a.trocado_em FROM product_codigos_anteriores a "
                                     "JOIN products p ON p.id=a.product_id ORDER BY a.codigo"),
                         [("C", 98, "A", "2023-01-01"), ("C", 98, "B", "2024-02-01")])

    def test_recarga_respeita_correcao_e_conferencia(self):
        self.montar([(1, "Grade", "VARIACAO")], [("A", "X", 1, NCM)])
        self.rodar()
        self.oi.ver("UPDATE products SET tipo_item='servico' WHERE business_id=98")
        self.oi.ver("UPDATE product_conferencias SET conferido_em='2026-12-14'")
        self.rodar()
        self.assertEqual(self.tipos(), {"A": "servico"})
        self.assertEqual(self.oi.ver("SELECT motivo, conferido_em FROM product_conferencias"),
                         [("variacao", "2026-12-14")])

    def test_colunas_existem_na_migracao(self):
        arquivo = next((PASTA.parents[1] / "database" / "migrations").glob("*_add_campos_da_migracao_delphi_to_products.php"))
        migracao = arquivo.read_text(encoding="utf-8")
        for coluna in ("tipo_item", "tipo_origem_nome", "tipo_origem_modelo", "motivo", "detalhe", "codigo", "trocado_em"):
            self.assertIn(f"'{coluna}'", migracao)


if __name__ == "__main__":
    unittest.main()
