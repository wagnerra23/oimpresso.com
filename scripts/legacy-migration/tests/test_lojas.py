"""--lojas: duas empresas do mesmo Delphi viram uma empresa com duas lojas, sem repetir cadastro.

Tudo fictício. CODEMPRESA 1 é a loja 10 e 2 é a 11. O número 5-1 existe nas DUAS empresas, em venda e em
compra: uma não pode gravar por cima da outra. Registro sem empresa, ou da empresa 3, não é gravado.
"""
import argparse
import csv
import json
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from falsos import colunas_mysql, rodar  # noqa: E402
from lib.lojas import mapa_de_lojas, texto_do_mapa  # noqa: E402
from test_import_compras import COLS_ITEM, COLS_NF, item, nota  # noqa: E402
from test_repetir_a_carga import BIZ, CHECKPOINT, VIZINHA, Base  # noqa: E402

MAPA = ("--lojas", "1:10,2:11")
DOC_A, DOC_B = "11111111000111", "22222222000122"  # pii-allowlist (fictício)
CARGAS = ("import-vendas.py", "import-venda-itens.py", "import-financeiro.py", "import-notas-fiscais.py",
          "import-estoque.py", "import-compras.py")


class Mapa(unittest.TestCase):
    def test_le_o_mapa_e_escreve_de_volta(self):
        self.assertEqual(mapa_de_lojas(" 1:10, 02:11"), {"1": 10, "2": 11})
        self.assertEqual(texto_do_mapa(mapa_de_lojas("1:10,2:11")), "1:10,2:11")

    def test_formato_errado_empresa_ou_loja_repetida_recusa(self):
        for texto, motivo in (("1", "não é CODEMPRESA"), ("1:", "não é"), ("a:10", "não é"), ("1:10,", "não é"),
                              ("1:10:2", "não é"), ("1:10,1:11", "CODEMPRESA 1 aparece duas vezes"),
                              ("1:10,2:10", "loja 10 aparece duas vezes")):
            with self.subTest(texto), self.assertRaisesRegex(argparse.ArgumentTypeError, motivo):
                mapa_de_lojas(texto)


class ComLojas(Base):
    TABELAS = ("contacts", "vehicles", "products", "product_variations", "variations", "variation_location_details", "transactions",
               "purchase_lines", "nfe_emissoes", "fin_titulos", "fin_titulo_baixas", "activity_log", "units")

    def setUp(self):
        super().setUp()
        criar = self.oi.tabela
        criar("business_locations", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at"],
              [(1, VIZINHA, None), (10, BIZ, None), (11, BIZ, None), (12, BIZ, "2026-01-01")])
        criar("transaction_sell_lines", colunas_mysql("transaction_sell_lines") + ["legacy_codigo"])
        criar("itens_historico_texto", ["id INTEGER PRIMARY KEY", "business_id", "transaction_id", "legacy_codigo", "codigo_produto",
                                        "descricao", "quantidade", "unidade", "valor_unitario", "created_at", "updated_at"])
        criar("sync_checkpoint", CHECKPOINT)
        criar("accounts_legacy_map", ["business_id", "legacy_source", "legacy_id", "account_id"])
        criar("fin_contas_bancarias", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at", "legacy_source", "legacy_id"],
              [(46, BIZ, None, None, None)])
        self.oi.con.execute("ALTER TABLE nfe_emissoes ADD COLUMN location_id")  # migration 2026_10_14_000002
        self.oi.con.execute("CREATE UNIQUE INDEX numero ON nfe_emissoes (business_id, modelo, serie, numero)")
        self.oi.con.execute("CREATE UNIQUE INDEX documento ON contacts (business_id, tax_number)")
        self.gravar("contacts", id=5, business_id=BIZ, type="both", name="Os dois compram", mobile="", created_by=1,
                    legacy_id=DOC_A, tax_number=DOC_A, officeimpresso_codigo="21")
        self.gravar("contacts", id=6, business_id=BIZ, type="customer", mobile="", created_by=1, is_default=1)
        for pid, codigo in ((100, "LONA"), (101, "TINTA")):
            self.oi.ver("INSERT INTO products (id, business_id, officeimpresso_codigo, name, sku, tax_type, created_by) "
                        f"VALUES ({pid}, {BIZ}, '{codigo}', 'Produto Fictício', '{codigo}', 'exclusive', 1)")
            self.gravar("variations", id=pid * 10, product_id=pid, product_variation_id=pid, name="DUMMY")
        d = self.delphi.tabela
        d("RDB$RELATIONS", ["RDB$RELATION_NAME"], [("VENDA",), ("NF_ENTRADA",)])
        d("PESSOAS", ["CODIGO", "CNPJCPF", "RAZAOSOCIAL", "IS_CLI", "IS_FOR", "CODEMPRESA"],
          [("21", DOC_A, "Os dois compram", "S", "S", "1"), ("22", DOC_A, "Os dois compram", "S", None, "2"),
           ("23", DOC_B, "Sem empresa", "S", None, None)])
        d("PRODUTO", ["CODIGO", "DESCRICAO", "UNIDADE", "VALOR", "ATIVO"], [("LONA", "Lona", "UN", 10, "S"), ("TINTA", "Tinta", "UN", 5, "S")])
        d("UNIDADE", ["UNIDADE", "DESCRICAO", "TEM_DECIMAL"], [("UN", "Unidade", "N")])
        # CODEMPRESA é inteiro na VENDA e texto no FINANCEIRO.
        d("VENDA", ["CODIGO", "CODEMPRESA", "DT_EMISSAO", "DT_ALTERACAO", "RAZAOSOCIAL", "RESPONSAVEL_CNPJCPF", "TOTAL", "SITUACAOFINANCEIRA"], [
            ("1-1", 1, "2026-12-01", "2026-12-01", "Os dois compram", DOC_A, 10, None),
            ("1-2", 2, "2026-12-01", "2026-12-01", "Os dois compram", DOC_A, 20, None),
            ("5-1", 1, "2026-12-02", "2026-12-02", "Os dois compram", DOC_A, 51, "QUITADO"),
            ("5-1", 2, "2026-12-02", "2026-12-02", "Os dois compram", DOC_A, 52, None),
            ("8-1", None, "2026-12-03", "2026-12-03", "Balcão", None, 80, None),
            ("9-3", 3, "2026-12-03", "2026-12-03", "Balcão", None, 90, None)])
        d("VENDA_PRODUTO", ["CODIGO", "CODVENDA", "CODEMPRESA", "CODPRODUTO", "PRODUTO", "QUANT", "VALOR", "UNIDADE"], [
            (1, "1-1", None, "LONA", "Lona", 1, 10, "UN"), (2, "1-2", None, "LONA", "Lona", 2, 10, "UN"),
            (3, "5-1", 1, "LONA", "Lona", 3, 17, "UN"), (4, "5-1", "2", "LONA", "Lona", 4, 13, "UN"),
            (5, "5-1", None, "TINTA", "Tinta", 5, 1, "UN"), (6, "8-1", None, "LONA", "Lona", 8, 10, "UN")])
        d("PRODUTO_ESTOQUE", ["CODIGO", "CODPRODUTO", "CODEMPRESA", "ESTOQUE", "DT_ALTERACAO"], [
            (1, "LONA", 1, 3, "2026-01-01"), (2, "LONA", 1, 4, "2026-01-01"), (3, "LONA", 2, 20, "2026-01-01"),
            (4, "TINTA", 2, 6, "2026-01-01"), (5, "TINTA", None, 99, "2026-01-01"), (6, "LONA", 3, 500, "2026-01-01")])
        d("NOTA_FISCAL_ENTRADA", ["CODIGO", "ATIVO", "CODNF_ENTRADA"])
        d("NF_ENTRADA", COLS_NF + ["CODEMPRESA"], [
            nota("1", total=10) + (1,), nota("2", total=20) + (2,), nota("5-1", total=51) + (1,), nota("5-1", total=52) + (2,),
            nota("8", total=80) + (None,), nota("9", total=90, finalizada=False) + (3,)])
        d("NF_ENTRADA_PRODUTOS", COLS_ITEM + ["CODEMPRESA"], [
            item(1, "1", "LONA", 1, 10) + (None,), item(2, "2", "LONA", 2, 10) + (None,), item(3, "5-1", "LONA", 3, 17) + (1,),
            item(4, "5-1", "LONA", 4, 13) + (2,), item(5, "5-1", "TINTA", 5, 1) + (None,), item(6, "9", None, 1, 90) + (None,)])
        d("FINANCEIRO", ["CODIGO", "CODPEDIDO", "CODEMPRESA", "TIPO", "STATUS", "ATIVO", "VALOR", "EMISSAO", "VENCTO", "DATAPAGTO",
                         "PESSOA_RESPONSAVEL_CODIGO"], [
            (1, "5-1", "1", "A RECEBER", "ATIVO", "S", 51, "2026-12-02", "2026-12-30", None, "21"),
            (1, "5-1", "2", "A RECEBER", "ATIVO", "S", 52, "2026-12-02", "2026-12-30", None, "22"),
            (2, "8-1", None, "A RECEBER", "ATIVO", "S", 80, "2026-12-02", "2026-12-30", None, None)])
        d("NOTA_FISCAL", ["CODIGO", "CODEMPRESA", "CODVENDA", "NF_NUMERO", "NF_SERIE", "TIPO", "NF_CSTAT", "VALOR_TOTAL"], [
            (1, 1, "5-1", 700, "1", "NFe", 100, None), (2, 2, "5-1", 900, "1", "NFe", 100, None),
            (3, 2, "1-2", 700, "1", "NFe", 100, None), (4, 2, "1-2", 700, "2", "NFe", 100, None)])

    def gravadas(self, tipo="sell"):
        return self.oi.ver(f"SELECT ref_no, location_id, final_total FROM transactions WHERE type = '{tipo}' ORDER BY ref_no, location_id")

    def saldos(self):
        return self.oi.ver("SELECT product_id, location_id, qty_available FROM variation_location_details ORDER BY 1, 2")

    def fora(self, nome):
        arquivo = max(Path(self.dir.name).glob(f"fora-do-mapa-{nome}-biz{BIZ}-*.csv"))
        with arquivo.open(encoding="utf-8") as f:
            return {(r["registro"], r["motivo"]) for r in csv.DictReader(f, delimiter=";")}

    # -- recusas ---------------------------------------------------------------------------------
    def test_loja_de_outra_empresa_ou_apagada_recusa_antes_de_gravar(self):
        for script in CARGAS:
            for mapa, motivo in (("1:10,2:1", f"a loja 1 não é da empresa {BIZ}"), ("1:12", "a loja 12 foi apagada")):
                with self.subTest(script=script, mapa=mapa):
                    delta = ("--delta-since-last-sync",) if script in ("import-vendas.py", "import-estoque.py", "import-compras.py") else ()
                    codigo, saida = rodar(script, self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ), "--target", "local",
                                          "--output-dir", self.dir.name, "--lojas", mapa, *delta)
                    self.assertEqual(codigo, 2, saida)
                    self.assertIn(motivo, saida)
        for tabela in ("transactions", "transaction_sell_lines", "fin_titulos", "nfe_emissoes", "variation_location_details",
                       "purchase_lines", "sync_checkpoint"):
            self.assertEqual(self.oi.ver(f"SELECT COUNT(*) FROM {tabela}"), [(0,)], tabela)

    def test_lojas_e_codempresa_juntos_recusam(self):
        for script in ("import-vendas.py", "import-venda-itens.py", "import-financeiro.py"):
            codigo, saida = rodar(script, self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ), *MAPA, "--codempresa", "1")
            self.assertEqual(codigo, 2, saida)
            self.assertIn("--lojas ou --codempresa", saida)

    def test_banco_sem_a_coluna_da_empresa_recusa(self):
        self.delphi.ver("ALTER TABLE PRODUTO_ESTOQUE DROP COLUMN CODEMPRESA")
        codigo, saida = rodar("import-estoque.py", self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ), "--target",
                              "local", "--output-dir", self.dir.name, *MAPA)
        self.assertEqual(codigo, 2, saida)
        self.assertIn("PRODUTO_ESTOQUE não tem a coluna CODEMPRESA", saida)

    # -- vendas ----------------------------------------------------------------------------------
    def test_venda_vai_para_a_loja_da_empresa_e_numero_igual_nao_sobrescreve(self):
        for _ in range(2):
            saida = self.carregar("import-vendas.py", *MAPA)
            self.assertEqual(self.gravadas(), [("1-1", 10, 10.0), ("1-2", 11, 20.0), ("5-1", 10, 51.0), ("5-1", 11, 52.0)])
        self.assertRegex(saida, r"Inserts dry/local : 0\n\s+Updates           : 4\n")
        self.assertIn("CODEMPRESA vazia: 1", saida)
        self.assertIn("CODEMPRESA 3 fora do mapa: 1", saida)
        self.assertEqual(self.fora("vendas"), {("8-1", "CODEMPRESA vazia"), ("9-3", "CODEMPRESA 3 fora do mapa")})
        self.assertEqual(self.oi.ver("SELECT DISTINCT contact_id FROM transactions"), [(5,)])  # um cliente só para as duas

    def test_recebida_numa_loja_nao_mexe_na_de_numero_igual_da_outra(self):
        self.carregar("import-vendas.py", *MAPA)
        self.oi.ver("UPDATE transactions SET payment_status = 'paid' WHERE ref_no = '5-1' AND location_id = 11")
        saida = self.carregar("import-vendas.py", *MAPA, "--preservar-recebidas")
        self.assertIn("1 vendas recebidas no oimpresso e em aberto no Delphi continuam recebidas: 5-1 (loja 11)", saida)
        self.assertEqual(self.oi.ver("SELECT payment_status FROM transactions WHERE ref_no = '5-1'"), [("paid",), ("paid",)])

    def test_carga_antiga_sem_loja_ganha_a_loja_e_nao_duplica(self):
        self.delphi.ver("DELETE FROM VENDA WHERE CODIGO = '5-1' AND CODEMPRESA = 2")
        self.carregar("import-vendas.py")
        self.assertEqual({r[1] for r in self.gravadas()}, {None})  # sem o mapa, como sempre foi
        self.carregar("import-vendas.py", *MAPA)
        self.assertEqual([r[:2] for r in self.gravadas()], [("1-1", 10), ("1-2", 11), ("5-1", 10), ("8-1", None), ("9-3", None)])
        # O número passa a existir na outra empresa: entra separado.
        self.delphi.ver("INSERT INTO VENDA VALUES ('5-1', 2, '2026-12-02', '2026-12-02', 'Balcão', NULL, 52, NULL)")
        self.carregar("import-vendas.py", *MAPA)
        self.assertEqual([r for r in self.gravadas() if r[0] == "5-1"], [("5-1", 10, 51.0), ("5-1", 11, 52.0)])

    def test_so_as_mudancas_com_registro_fora_do_mapa_nao_avanca_a_hora(self):
        self.carregar("import-vendas.py", *MAPA, "--delta-since-last-sync")
        self.assertEqual(self.oi.ver("SELECT last_status FROM sync_checkpoint"), [("partial",)])
        self.delphi.ver("DELETE FROM VENDA WHERE CODEMPRESA IS NULL OR CODEMPRESA = 3")
        self.carregar("import-vendas.py", *MAPA, "--delta-since-last-sync")
        self.assertEqual(self.oi.ver("SELECT last_status FROM sync_checkpoint"), [("success",)])

    def itens(self):
        return self.oi.ver("SELECT t.ref_no, t.location_id, l.legacy_codigo, l.quantity FROM transaction_sell_lines l "
                           "JOIN transactions t ON t.id = l.transaction_id ORDER BY l.legacy_codigo")

    def test_item_vai_para_a_venda_da_propria_empresa(self):
        self.carregar("import-vendas.py", *MAPA)
        for _ in range(2):
            self.carregar("import-venda-itens.py", *MAPA)
            self.assertEqual(self.itens(), [("1-1", 10, "1", 1.0), ("1-2", 11, "2", 2.0), ("5-1", 10, "3", 3.0), ("5-1", 11, "4", 4.0)])
        # O item 5 não diz de qual das duas vendas 5-1 ele é: não se adivinha.
        self.assertEqual(self.fora("venda-itens"), {("5", "número em mais de uma empresa, e o item não diz a dele: 5-1"),
                                                    ("6", "CODEMPRESA vazia")})

    def test_dry_run_dos_itens_conta_so_os_das_lojas(self):
        codigo, saida = rodar("import-venda-itens.py", self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ),
                              "--output-dir", self.dir.name, *MAPA)
        self.assertEqual(codigo, 0, saida)
        self.assertIn("Itens que virariam linha     : 4\n", saida)

    # -- financeiro e notas ----------------------------------------------------------------------
    def test_titulo_aponta_para_a_venda_da_propria_empresa(self):
        self.carregar("import-vendas.py", *MAPA)
        vendas = dict(self.oi.ver("SELECT location_id, id FROM transactions WHERE ref_no = '5-1'"))
        for _ in range(2):
            self.carregar("import-financeiro.py", *MAPA)
            titulos = self.oi.ver("SELECT legacy_id, valor_total, cliente_id, metadata FROM fin_titulos ORDER BY legacy_id")
            self.assertEqual([(t[0], t[1], t[2], json.loads(t[3])["transaction_id_resolved"]) for t in titulos],
                             [("1-5-1-1", 51.0, 5, vendas[10]), ("2-5-1-1", 52.0, 5, vendas[11])])
        self.assertEqual(self.fora("financeiro"), {("2", "CODEMPRESA vazia")})

    def test_nota_fiscal_fica_na_loja_e_numero_da_outra_loja_nao_e_trocado(self):
        self.carregar("import-vendas.py", *MAPA)
        for _ in range(2):
            self.carregar("import-notas-fiscais.py", *MAPA)
            self.assertEqual(self.oi.ver("SELECT n.location_id, n.serie, n.numero, t.ref_no, t.location_id, n.valor_total FROM nfe_emissoes n "
                                         "JOIN transactions t ON t.id = n.transaction_id ORDER BY n.id"),
                             [(10, "1", 700, "5-1", 10, 51.0), (11, "1", 900, "5-1", 11, 52.0), (11, "2", 700, "1-2", 11, 20.0)])
            # O banco aceita um número por série na empresa inteira: a 700/1 da loja 11 fica de fora e é listada.
            self.assertEqual(self.fora("notas-fiscais"),
                             {("3", "a outra loja já tem nota com este número: modelo 55 série 1 número 700")})

    def test_nota_de_carga_sem_o_mapa_ganha_a_loja_pela_empresa_gravada_no_metadata(self):
        self.delphi.ver("DELETE FROM NOTA_FISCAL WHERE CODIGO IN (1, 4)")  # sobra a 700/1 da empresa 2
        self.carregar("import-notas-fiscais.py")
        self.delphi.ver("INSERT INTO NOTA_FISCAL VALUES (0, 1, NULL, 700, '1', 'NFe', 100, NULL)")  # vem antes, da empresa 1
        self.carregar("import-notas-fiscais.py", *MAPA)
        self.assertEqual(self.oi.ver("SELECT location_id, numero FROM nfe_emissoes ORDER BY numero"), [(11, 700), (11, 900)])
        self.assertEqual({r for r, _ in self.fora("notas-fiscais")}, {"0"})

    # -- estoque ---------------------------------------------------------------------------------
    def test_produto_comum_tem_um_saldo_em_cada_loja(self):
        for _ in range(2):
            self.carregar("import-estoque.py", *MAPA)
            self.assertEqual(self.saldos(), [(100, 10, 7.0), (100, 11, 20.0), (101, 11, 6.0)])
        self.assertEqual(self.fora("estoque"), {("5", "CODEMPRESA vazia"), ("6", "CODEMPRESA 3 fora do mapa")})
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM products"), [(2,)])

    def test_saldo_somado_por_carga_sem_o_mapa_e_refeito_por_loja(self):
        self.carregar("import-estoque.py", "--location-default", "10")
        self.assertEqual(self.saldos(), [(100, 10, 527.0), (101, 10, 105.0)])  # sem o mapa: tudo junto, como sempre foi
        self.carregar("import-estoque.py", *MAPA)
        self.assertEqual(self.saldos(), [(100, 10, 7.0), (100, 11, 20.0), (101, 10, 0.0), (101, 11, 6.0)])

    def test_so_as_mudancas_e_carga_cortada_por_loja(self):
        self.delphi.ver("DELETE FROM PRODUTO_ESTOQUE WHERE CODEMPRESA IS NULL OR CODEMPRESA = 3")
        self.carregar("import-estoque.py", *MAPA, "--limit", "3")
        self.assertEqual(self.saldos(), [])  # a LONA veio pela metade
        self.carregar("import-estoque.py", *MAPA, "--delta-since-last-sync")
        self.delphi.ver("UPDATE PRODUTO_ESTOQUE SET ESTOQUE = 5, DT_ALTERACAO = '2099-01-01' WHERE CODIGO = 2")
        saida = self.carregar("import-estoque.py", *MAPA, "--delta-since-last-sync")
        self.assertIn("1 CODPRODUTO únicos", saida)
        self.assertEqual(self.saldos(), [(100, 10, 8.0), (100, 11, 20.0), (101, 11, 6.0)])

    def test_enrich_produtos_com_o_mapa_nao_mexe_no_saldo(self):
        self.carregar("import-estoque.py", *MAPA)
        antes = self.saldos()
        codigo, saida = rodar("enrich-produtos.py", self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ), "--target", "local", *MAPA)
        self.assertEqual(codigo, 0, saida)
        self.assertRegex(saida, r"Variation_locations  : 0\n")
        self.assertEqual(self.saldos(), antes)

    # -- compras ---------------------------------------------------------------------------------
    def compradas(self):
        return self.oi.ver("SELECT t.ref_no, t.location_id, t.final_total, l.quantity FROM transactions t LEFT JOIN purchase_lines l "
                           "ON l.transaction_id = t.id WHERE t.type = 'purchase' ORDER BY t.ref_no, t.location_id")

    def test_compra_vai_para_a_loja_e_a_nota_aberta_de_fora_do_mapa_nao_bloqueia(self):
        for _ in range(2):
            self.carregar("import-compras.py", *MAPA)
            self.assertEqual(self.compradas(), [("1", 10, 10.0, 1.0), ("2", 11, 20.0, 2.0), ("5-1", 10, 51.0, 3.0), ("5-1", 11, 52.0, 4.0)])
        self.assertEqual(self.fora("compras"), {("8", "CODEMPRESA vazia"), ("9", "CODEMPRESA 3 fora do mapa"),
                                                ("5", "número em mais de uma empresa, e o item não diz a dele: 5-1")})
        # Sem o mapa, ou com a empresa 3 nele, a nota aberta sem produto bloqueia como sempre.
        for extra in ((), ("--lojas", "1:10,3:11")):
            codigo, saida = rodar("import-compras.py", self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ),
                                  "--output-dir", self.dir.name, *extra)
            self.assertEqual(codigo, 6, saida)

    # -- um cadastro só --------------------------------------------------------------------------
    def test_a_carga_inteira_duas_vezes_nao_repete_cliente_nem_produto(self):
        for _ in range(2):
            self.carregar("import-contacts-from-pessoas.py")
            self.carregar("import-contacts-from-venda.py")
            self.carregar("import-produtos.py", "--incluir-inativos")
            for script in CARGAS:
                self.carregar(script, *MAPA)
            self.assertEqual(self.oi.ver(f"SELECT id, legacy_id FROM contacts WHERE business_id = {BIZ} ORDER BY id"),
                             [(5, DOC_A), (6, None), (7, DOC_B)])
            self.assertEqual(self.oi.ver("SELECT id, sku FROM products ORDER BY id"), [(100, "LONA"), (101, "TINTA")])
        self.assertEqual(self.oi.ver("SELECT DISTINCT contact_id FROM transactions"), [(5,)])

    def test_conferencia_tira_o_numero_repetido_e_avisa(self):
        self.oi.tabela("sell_line_producao", ["id INTEGER PRIMARY KEY"])
        self.carregar("import-vendas.py", *MAPA)
        self.carregar("import-venda-itens.py", *MAPA)
        saida = self.carregar("conferir-carga.py", *MAPA)
        self.assertIn("Vendas conferidas            : 2\n", saida)
        self.assertIn("Número igual em 2 empresas   : 2 venda(s)", saida)


if __name__ == "__main__":
    unittest.main()
