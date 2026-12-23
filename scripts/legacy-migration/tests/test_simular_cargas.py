"""simular-cargas.py: o "depois" que ele mostra é o que os importadores gravam, com dados fictícios.

Dois caminhos: a simulação diz o depois, os importadores de verdade rodam nos mesmos bancos de mentira
e a simulação roda de novo. O "antes" da segunda tem de ser o "depois" da primeira.
"""
import re
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
TABELAS = ("contacts", "fin_titulos", "products", "variations", "selling_price_groups", "customer_groups",
           "variation_group_prices")


class Simulacao(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        d = self.delphi = Banco(mysql=False)
        d.tabela("PESSOAS", ["CODIGO", "CNPJCPF", "ATIVO", "CODPRODUTO_TABELA"], [
            ("55", "11.222.333/0001-81", "S", 1), ("56", None, "S", 1), ("57", None, "S", 2), ("58", "11444777000161", "S", 1)])  # pii-allowlist (CNPJ fictício)
        d.tabela("RDB$RELATIONS", ["RDB$RELATION_NAME"])
        d.tabela("FINANCEIRO", ["CODIGO", "CODPEDIDO", "CODEMPRESA", "TIPO", "STATUS", "ATIVO", "VALOR", "EMISSAO",
                                "VENCTO", "DATAPAGTO", "PESSOA_RESPONSAVEL_CODIGO"], [
            (c, p, 1, "A RECEBER", st, "S", 10, None, None, None, pes) for c, p, st, pes in (
                (5, "10", "ATIVO", "55"), (6, "11", "ATIVO", "56"), (7, "12", "ATIVO", "55"), (7, "13", "ATIVO", "55"),
                (8, "14", "ATIVO", "58"), (9, "15", "ATIVO", "55"), (10, "16", "INATIVO EXCLUIDO", "55"))])
        d.tabela("PRODUTO", ["CODIGO", "DESCRICAO", "UNIDADE", "VALOR", "ATIVO", "CODNF_NCM", "CODNF_CEST", "ORIGEM_MERCADORIA"], [
            ("A1", "Tempero", "UN", 10, "S", "21039021 ", "1703100", 0), ("A2", "Alho", "UN", 20, "S", "0", None, 0),
            ("A3", "Inativo", "UN", 5, "N", "07032090", None, 0)])
        d.tabela("UNIDADE", ["UNIDADE", "DESCRICAO", "TEM_DECIMAL"], [("UN", "Unidade", "N")])
        d.tabela("PRODUTO_TABELA", ["CODIGO", "DESCRICAO", "ATIVO"], [(1, "Rede", "S"), (2, "Velha", "N"), (3, "Vazia", "S")])
        d.tabela("PRODUTO_TABELA_PRECO", ["CODPRODUTO_TABELA", "CODPRODUTO", "VALOR", "PERC_DESCONTO", "PERC_ACRESCIMO",
                                          "TEM_MARGEM_FIXA_CONTIBUICAO"], [
            (1, "A1", 9, 10, 0, "N"), (1, "A2", 0, 0, 0, "N"), (1, "A3", 0, 5, 0, "N"), (2, "A1", 1, 90, 0, "N")])

        o = self.oi = Banco(mysql=True)
        o.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no"])
        o.tabela("accounts_legacy_map", ["business_id", "legacy_source", "legacy_id", "account_id"])
        o.tabela("fin_contas_bancarias", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at", "legacy_source", "legacy_id"], [(3, BIZ, None, None, None)])
        o.tabela("units", colunas_mysql("units"))
        o.ver(f"INSERT INTO units (id,business_id,actual_name,short_name,allow_decimal,created_by) VALUES (1,{BIZ},'Un','UN',0,1)")
        for t in ("fin_titulos", "fin_titulo_baixas", "product_variations", "variations", "activity_log"):
            o.tabela(t, colunas_mysql(t))
        for t, cols in (("contacts", "business_id legacy_id tax_number customer_group_id deleted_at updated_at"),
                        ("products", "business_id sku ncm cest origem_mercadoria is_inactive updated_at "
                                     "tipo_item tipo_origem_nome tipo_origem_modelo"),
                        ("selling_price_groups", "name business_id deleted_at created_at updated_at"),
                        ("customer_groups", "business_id name amount price_calculation_type selling_price_group_id "
                                            "created_by created_at updated_at"),
                        ("variation_group_prices", "variation_id price_group_id price_inc_tax price_type created_at updated_at")):
            o.tabela(t, ["id INTEGER PRIMARY KEY", *cols.split()])
        # Empresa 99 tem os mesmos códigos e documento: nada dela pode contar nem mudar.
        for n, biz in ((0, BIZ), (100, 99)):
            o.con.execute("INSERT INTO contacts (id,business_id,legacy_id,tax_number) VALUES (?,?,?,?)", (n + 1, biz, "11222333000181", "11.222.333/0001-81"))  # pii-allowlist (CNPJ fictício)
            o.con.execute("INSERT INTO contacts (id,business_id,legacy_id) VALUES (?,?,'PES:56')", (n + 2, biz))
            for i, sku in enumerate(("A1", "A2", "A3")):
                o.con.execute("INSERT INTO products (id,business_id,sku,ncm) VALUES (?,?,?,'0')", (n + 10 + i, biz, sku))
                o.con.execute("INSERT INTO variations (id,product_id,product_variation_id,name,sub_sku,sell_price_inc_tax) VALUES (?,?,1,'DUMMY',?,?)",
                              (n + 20 + i, n + 10 + i, sku, (10, 20, 5)[i]))
            # 5 e 6: chave antiga; 7: juntou duas linhas; 8: sem cadastro do cliente; 9: já na chave nova.
            for i, leg in enumerate(("5", "6", "7", "8", "1-15-9")):
                o.con.execute("INSERT INTO fin_titulos (id,business_id,numero,tipo,status,cliente_descricao,valor_total,valor_aberto,emissao,vencimento,"
                              "competencia_mes,origem,legacy_id,created_by) VALUES (?,?,?,'receber','aberto','x',10,10,'2026-01-01','2026-01-01','2026-01','manual',?,1)",
                              (n + 30 + i, biz, f"LEG-{leg}", leg))
        # Preço de uma carga anterior para A2, que hoje está sem % no Delphi: a carga apaga e volta ao base.
        o.con.execute("INSERT INTO selling_price_groups (id,name,business_id) VALUES (1,'REDE',?)", (BIZ,))
        o.con.execute("INSERT INTO variation_group_prices (variation_id,price_group_id,price_inc_tax,price_type) VALUES (21,1,15,'fixed')")
        o.con.commit()

    def tearDown(self):
        self.dir.cleanup()

    def tudo(self, onde=""):
        return {t: self.oi.ver(f"SELECT * FROM {t} {onde if t not in ('variations', 'variation_group_prices') else ''}") for t in TABELAS}

    def simular(self):
        codigo, saida = rodar("simular-cargas.py", self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ),
                              "--output-dir", self.dir.name)
        self.assertEqual(codigo, 0, saida)
        return {m[0].strip(): (int(m[1]), int(m[2])) for m in re.findall(r"^\| [^|]+ \| ([^|]+) \| (\d+) \| (\d+) \|", saida, re.M)}

    def test_so_le(self):
        antes = self.tudo()
        self.simular()
        self.assertTrue(self.oi.so_leitura)
        self.assertEqual(self.tudo(), antes)

    def test_numeros_da_simulacao(self):
        s = self.simular()
        self.assertEqual(s["Títulos com cliente"], (0, 3))  # 5, 6 e 9
        self.assertEqual(s["fora: título antigo juntou linhas (não toca)"], (2, 2))
        self.assertEqual(s["fora: cliente não cadastrado no oimpresso"], (1, 1))
        self.assertEqual(s["Produtos com NCM válido"], (0, 1))  # A2 tem NCM lixo, A3 é inativo
        self.assertEqual(s["Produtos com CEST"], (0, 1))
        self.assertEqual(s["Preços de produto em tabela"], (1, 1))
        self.assertEqual(s["preços cobrados que mudam"], (0, 2))
        self.assertEqual(s["conta do Delphi diferente da do oimpresso"], (0, 0))
        self.assertEqual(s["fora: tem tabela no Delphi e não está cadastrado"], (1, 1))
        self.assertEqual(s["fora: cadastrado sem CPF/CNPJ (fica no preço base)"], (1, 1))

    def test_o_depois_e_o_que_os_importadores_gravam(self):
        previsto, alheia = self.simular(), self.tudo("WHERE business_id=99")
        base = ("--alias", "x", "--target-business", str(BIZ), "--target", "local")
        for script, extra in (("import-financeiro.py", ("--so-cliente", "--output-dir", self.dir.name)),
                              ("import-produtos.py", ("--so-fiscal", "--output-dir", self.dir.name)),
                              ("import-tabelas-preco.py", ())):
            codigo, saida = rodar(script, self.delphi, self.oi, *base, *extra)
            self.assertEqual(codigo, 0, saida)
        gravado = self.simular()
        for nome in ("Títulos com cliente", "a receber em aberto", "Produtos com NCM válido", "Produtos com CEST",
                     "Produtos com origem", "Tabelas de preço", "Preços de produto em tabela", "Clientes ligados a uma tabela"):
            self.assertEqual(gravado[nome][0], previsto[nome][1], nome)
            self.assertEqual(gravado[nome][0], gravado[nome][1], f"{nome}: rodar de novo não muda nada")
        self.assertEqual(gravado["preços cobrados que mudam"], (0, 0))
        # Conferência direta no banco, sem passar pela simulação; valor do título intocado.
        self.assertEqual(self.oi.ver(f"SELECT cliente_id, valor_aberto FROM fin_titulos WHERE business_id={BIZ} ORDER BY id"),
                         [(1, 10), (2, 10), (None, 10), (None, 10), (1, 10)])
        self.assertEqual(self.oi.ver("SELECT variation_id, price_inc_tax FROM variation_group_prices"), [(20, 9)])
        depois = self.tudo("WHERE business_id=99")
        for t in ("contacts", "fin_titulos", "products"):
            self.assertEqual(depois[t], alheia[t])


if __name__ == "__main__":
    unittest.main()
