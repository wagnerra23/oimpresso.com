"""import-compras.py lendo NF_ENTRADA (a compra no Delphi), com dados fictícios.

NOTA_FISCAL_ENTRADA é só a caixa de XML recebidos; os itens de NF_ENTRADA_PRODUTOS
apontam para NF_ENTRADA.
"""
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
COLS_NF = ["CODIGO", "TIPO", "ATIVO", "NUN_NF", "DT_NOTA", "DATA", "TOTAL", "VDESC", "NF_VFRETE", "OBSERVACAO",
           "NF_CHAVE", "DT_ALTERACAO", "DT_FATURAMENTO", "PESSOA_RESPONSAVEL_CODIGO", "CODNOTA_FISCAL_ENTRADA",
           "NF_IPI_VIPI", "NF_VICMSST", "VOUTRO"]
COLS_ITEM = ["CODIGO", "CODNF_ENTRADA", "CODPRODUTO", "QUANT", "VALOR_COMPRA", "TOTAL_COMPRA", "DESCRICAO", "UNIDADE",
             "NF_VICMS", "NF_VIPI"]


def nota(codigo, tipo="NOTA FISCAL", ativo="S", finalizada=True, antiga=None, total=50, desconto=0, frete=0,
         ipi=None, st=None, outras=None):
    return (codigo, tipo, ativo, 100, "2026-11-02", "2026-11-03", total, desconto, frete, None, None, None,
            "2026-11-04" if finalizada else None, "21", antiga, ipi, st, outras)


def item(codigo, nota_, produto, quant, valor, descricao="Lona 440g", unidade="M2", icms=None, ipi=None):
    return (codigo, nota_, produto, quant, valor, quant * valor, descricao, unidade, icms, ipi)


def total_da_tela_de_editar(oi, ref_no):
    """A conta do Edit.tsx (totais): soma(qtd × preço c/ imposto) − desconto + imposto + frete + despesas."""
    (tx_id, desconto, imposto, frete, d1, d2, d3, d4), = oi.ver(
        "SELECT id, discount_amount, tax_amount, shipping_charges, additional_expense_value_1, "
        "additional_expense_value_2, additional_expense_value_3, additional_expense_value_4 "
        f"FROM transactions WHERE ref_no = '{ref_no}'")
    (subtotal,), = oi.ver(f"SELECT COALESCE(SUM(quantity * purchase_price_inc_tax), 0) FROM purchase_lines "
                          f"WHERE transaction_id = {tx_id}")
    return round(subtotal - desconto + imposto + frete + d1 + d2 + d3 + d4, 2)


class ImportCompras(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.tabela("NOTA_FISCAL_ENTRADA", ["CODIGO", "ATIVO", "CODNF_ENTRADA"], [(7, "S", None)])
        # PS2 existe no Delphi; o que falta no oimpresso é outra coisa (ver o teste do histórico).
        self.delphi.tabela("PRODUTO", ["CODIGO"], [("LONA",), ("PS2",)])
        self.delphi.tabela("PESSOAS", ["CODIGO", "CNPJCPF", "RAZAOSOCIAL"], [(21, None, "Fornecedor Fictício")])
        self.oi = Banco(mysql=True)
        self.oi.tabela("contacts", ["id INTEGER PRIMARY KEY", "business_id", "cpf_cnpj", "name", "officeimpresso_codigo"],
                       [(5, BIZ, None, "Fornecedor Fictício", "21"), (6, 99, None, "Outra empresa", "22")])
        self.oi.tabela("products", ["id INTEGER PRIMARY KEY", "business_id", "officeimpresso_codigo", "deleted_at"],
                       [(10, BIZ, "LONA", None), (20, 99, "PS2", None)])
        self.oi.tabela("variations", ["id INTEGER PRIMARY KEY", "product_id", "product_variation_id"],
                       [(100, 10, 1), (200, 20, 1)])
        self.oi.tabela("transactions", colunas_mysql("transactions"))
        self.oi.tabela("purchase_lines", colunas_mysql("purchase_lines"))
        self.oi.tabela("itens_historico_texto", [
            "id INTEGER PRIMARY KEY", "business_id NOT NULL", "transaction_id NOT NULL", "legacy_codigo NOT NULL",
            "codigo_produto", "descricao NOT NULL", "quantidade NOT NULL DEFAULT 0", "unidade", "valor_unitario",
            "created_at", "updated_at", "UNIQUE(transaction_id, legacy_codigo)"])

    def tearDown(self):
        self.dir.cleanup()

    def banco(self, notas, itens):
        # Caso antigo sem as colunas de imposto: elas vêm vazias, como num banco que não as preenche.
        self.delphi.tabela("NF_ENTRADA", COLS_NF, [n + (None,) * (len(COLS_NF) - len(n)) for n in notas])
        self.delphi.tabela("NF_ENTRADA_PRODUTOS", COLS_ITEM, [i + (None,) * (len(COLS_ITEM) - len(i)) for i in itens])

    def rodar(self, *extra):
        codigo, saida = rodar("import-compras.py", self.delphi, self.oi, "--alias", "x", "--target-business",
                              str(BIZ), "--target", "local", "--output-dir", self.dir.name, *extra)
        self.assertEqual(codigo, 0, saida)
        return saida

    def test_toda_nota_entra_como_esta_com_tipo_e_situacao(self):
        self.banco([nota("1-1"), nota("2-1", finalizada=False), nota("3-1", tipo="CONHECIMENTO DE TRANSPORTE"),
                    nota("4-1", ativo="N"), nota("5-1", tipo="SAÍDA DE MERCADORIA"), nota("6-1", tipo="TIPO NOVO")],
                   [(1, "1-1", "LONA", 2, 10, 20, "Lona 440g", "M2"), (2, "3-1", "LONA", 1, 5, 5, "Frete", "UN")])
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT ref_no, sub_type, status, invoiced_at, contact_id FROM transactions "
                                     "WHERE business_id = 98 AND type = 'purchase' ORDER BY ref_no"),
                         [("1-1", "nota_fiscal", "received", "2026-11-04", 5), ("2-1", "nota_fiscal", "pending", None, 5),
                          ("3-1", "cte", "received", "2026-11-04", 5), ("4-1", "nota_fiscal", "draft", "2026-11-04", 5),
                          ("5-1", "saida", "received", "2026-11-04", 5), ("6-1", "TIPO NOVO", "received", "2026-11-04", 5)])
        self.assertEqual(self.oi.ver("SELECT product_id, variation_id, quantity FROM purchase_lines ORDER BY id"),
                         [(10, 100, 2.0), (10, 100, 1.0)])
        self.assertIn("Fonte                   : NF_ENTRADA", saida)
        self.assertIn("tipo CONHECIMENTO DE TRANSPORTE: 1", saida)
        self.assertIn("inativas (entram como draft): 1", saida)

    def test_item_sem_produto_vai_para_o_historico_e_rodar_de_novo_nao_duplica(self):
        # PS2 existe só em OUTRA empresa: não pode ser usado aqui.
        self.banco([nota("1-1")], [(1, "1-1", "LONA", 2, 10, 20, "Lona 440g", "M2"),
                                   (2, "1-1", "PS2", 3, 4, 12, "Placa PS 2mm", "UN"),
                                   (3, "1-1", None, 1, 7, 7, None, None),
                                   (4, "1-1", "LONA", 0, 10, 0, "Lona 440g", "M2")])
        saida = self.rodar()
        self.assertIn("só texto (sem produto)  : 2", saida)
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transactions"), [(1,)])
        # Quantidade zero no Delphi vai como está.
        self.assertEqual(self.oi.ver("SELECT quantity FROM purchase_lines ORDER BY id"), [(2.0,), (0.0,)])
        self.assertEqual(self.oi.ver("SELECT business_id, legacy_codigo, codigo_produto, descricao, quantidade, unidade "
                                     "FROM itens_historico_texto ORDER BY legacy_codigo"),
                         [(BIZ, "2", "PS2", "Placa PS 2mm", 3.0, "UN"), (BIZ, "3", None, "", 1.0, None)])

    # Casos de uso do item de compra cujo produto não está cadastrado (regra 5 + decisão [W] 2A).

    def test_caso_produto_apagado_sem_troca_fica_so_texto_e_a_compra_mantem_o_total(self):
        self.banco([nota("1-1")], [(1, "1-1", "LONA", 2, 10, 20, "Lona 440g", "M2"),
                                   (2, "1-1", "APAGADO", 3, 4, 12, "Placa PS 2mm", "UN")])
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT codigo_produto, descricao, quantidade, unidade, valor_unitario "
                                     "FROM itens_historico_texto"), [("APAGADO", "Placa PS 2mm", 3.0, "UN", 4.0)])
        # Não vira linha da compra: não mexe em estoque nem em custo.
        self.assertEqual(self.oi.ver("SELECT product_id, quantity FROM purchase_lines"), [(10, 2.0)])
        # O total é o da nota do Delphi, não a soma das linhas.
        self.assertEqual(self.oi.ver("SELECT final_total FROM transactions"), [(50.0,)])

    def test_caso_codigo_trocado_com_troca_registrada_liga_ao_produto_novo(self):
        self.oi.tabela("product_codigos_anteriores", ["business_id", "product_id", "codigo"],
                       [(BIZ, 10, "LN10"), (99, 20, "PS-VELHO")])
        self.banco([nota("1-1")], [(1, "1-1", "LN10", 2, 10, 20, "Lona 440g", "M2"),
                                   (2, "1-1", "PS-VELHO", 1, 4, 4, "Placa PS 2mm", "UN")])
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT product_id, variation_id, quantity FROM purchase_lines"), [(10, 100, 2.0)])
        # A troca registrada em outra empresa não vale aqui.
        self.assertEqual(self.oi.ver("SELECT codigo_produto FROM itens_historico_texto"), [("PS-VELHO",)])

    def test_caso_item_digitado_sem_codigo_fica_so_texto_com_a_descricao(self):
        self.banco([nota("1-1")], [(1, "1-1", None, 5, 2, 10, "Diesel comum", "L")])
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT legacy_codigo, codigo_produto, descricao, quantidade, unidade "
                                     "FROM itens_historico_texto"), [("1", None, "Diesel comum", 5.0, "L")])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM purchase_lines"), [(0,)])

    def test_caso_produto_cadastrado_depois_sai_do_texto_na_rodada_seguinte(self):
        self.banco([nota("1-1")], [(1, "1-1", "NOVO", 1, 4, 4, "Placa PS 2mm", "UN")])
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(1,)])
        self.oi.ver("INSERT INTO products (id, business_id, officeimpresso_codigo) VALUES (30, 98, 'NOVO')")
        self.oi.ver("INSERT INTO variations (id, product_id, product_variation_id) VALUES (300, 30, 1)")
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(0,)])
        self.assertEqual(self.oi.ver("SELECT product_id FROM purchase_lines"), [(30,)])

    def test_compra_gravada_antes_pela_tabela_antiga_e_reaproveitada(self):
        self.oi.ver("INSERT INTO transactions (id, business_id, location_id, type, status, payment_status, ref_no, "
                    "transaction_date, created_by, final_total, essentials_duration) VALUES (40, 98, 1, 'purchase', 'received', 'due', '7', "
                    "'2026-11-02', 1, 50, 0)")
        self.banco([nota("1-1", antiga=7)], [(1, "1-1", "LONA", 2, 10, 20, "Lona 440g", "M2")])
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT id, ref_no FROM transactions"), [(40, "1-1")])
        self.assertIn("NFE reaproveitada (tabela antiga): 1", saida)

    def test_banco_com_itens_na_tabela_antiga_continua_lendo_a_antiga(self):
        self.banco([nota("1-1")], [(1, "7", "LONA", 2, 10, 20, "Lona 440g", "M2")])
        saida = self.rodar()
        self.assertIn("Fonte                   : NOTA_FISCAL_ENTRADA", saida)
        self.assertEqual(self.oi.ver("SELECT ref_no FROM transactions"), [])  # sem fornecedor: pulada, como antes


    def test_nota_aberta_com_item_sem_produto_bloqueia_e_nao_grava_nada(self):
        # 2-1 aberta: um item sem código e um com código que não existe na PRODUTO.
        # 3-1 aberta mas inativa e 1-1 finalizada não entram na trava.
        self.banco([nota("1-1"), nota("2-1", finalizada=False), nota("3-1", ativo="N", finalizada=False)],
                   [(1, "1-1", "SUMIU", 1, 5, 5, "Item antigo", "UN"),
                    (2, "2-1", "LONA", 2, 10, 20, "Lona 440g", "M2"),
                    (3, "2-1", None, 1, 7, 7, "Parafuso novo", "UN"),
                    (4, "2-1", "XPTO", 1, 7, 7, "Tinta nova", "UN"),
                    (5, "3-1", None, 1, 7, 7, "Descartada", "UN")])
        codigo, saida = rodar("import-compras.py", self.delphi, self.oi, "--alias", "x", "--target-business",
                              str(BIZ), "--target", "local", "--output-dir", self.dir.name)
        self.assertEqual(codigo, 6, saida)
        self.assertIn("[BLOQUEADO] 2 item(ns) sem produto em 1 nota(s) ABERTA(s)", saida)
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transactions"), [(0,)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(0,)])
        csv = next(Path(self.dir.name).glob("pendencias-compras-abertas-biz98-*.csv")).read_text(encoding="utf-8")
        self.assertEqual(csv.splitlines(), ["nota;item;codigo_produto;descricao;quantidade",
                                            "2-1;3;;Parafuso novo;1", "2-1;4;XPTO;Tinta nova;1"])

    def test_com_a_opcao_texto_a_nota_aberta_entra_pendente_e_o_item_fica_so_texto(self):
        self.banco([nota("1-1"), nota("2-1", finalizada=False), nota("3-1", finalizada=False)],
                   [(1, "1-1", "SUMIU", 1, 5, 5, "Item antigo", "UN"),
                    (2, "2-1", "LONA", 2, 10, 20, "Lona 440g", "M2"),
                    (3, "2-1", None, 1, 7, 7, "Parafuso novo", "UN"),
                    (4, "2-1", "XPTO", 1, 7, 7, "Tinta nova", "UN"),
                    (5, "3-1", None, 1, 7, 7, "Cola", "UN")])
        codigo, saida = rodar("import-compras.py", self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ),
                              "--target", "local", "--output-dir", self.dir.name, "--so-conferir", "--abertas-sem-produto", "texto")
        self.assertEqual(codigo, 0, saida)
        self.assertIn("3 item(ns) sem produto em 2 nota(s) ABERTA(s)", saida)
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transactions"), [(0,)])
        for _ in range(2):
            saida = self.rodar("--abertas-sem-produto", "texto")
            self.assertEqual(self.oi.ver("SELECT ref_no, status FROM transactions ORDER BY ref_no"),
                             [("1-1", "received"), ("2-1", "pending"), ("3-1", "pending")])
            self.assertEqual(self.oi.ver("SELECT legacy_codigo, descricao FROM itens_historico_texto ORDER BY legacy_codigo"),
                             [("1", "Item antigo"), ("3", "Parafuso novo"), ("4", "Tinta nova"), ("5", "Cola")])
            self.assertEqual(self.oi.ver("SELECT product_id, quantity FROM purchase_lines"), [(10, 2.0)])
        self.assertIn("só texto (sem produto)  : 4", saida)
        self.assertIn("delas, em nota aberta : 3 item(ns) em 2 nota(s)", saida)
        # A lista para resolver depois no Delphi sai do mesmo jeito.
        csv = next(Path(self.dir.name).glob("pendencias-compras-abertas-biz98-*.csv")).read_text(encoding="utf-8")
        self.assertEqual(len(csv.splitlines()), 4)

    def test_so_conferir_nao_grava_e_diz_ok_quando_nao_ha_pendencia(self):
        self.banco([nota("2-1", finalizada=False)], [(1, "2-1", "LONA", 2, 10, 20, "Lona 440g", "M2")])
        saida = self.rodar("--so-conferir")
        self.assertIn("[OK] nenhuma nota aberta com item sem produto", saida)
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transactions"), [(0,)])

    def test_nota_aberta_com_todos_os_produtos_migra_como_pendente(self):
        self.banco([nota("2-1", finalizada=False)], [(1, "2-1", "LONA", 2, 10, 20, "Lona 440g", "M2")])
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT ref_no, status FROM transactions"), [("2-1", "pending")])
        self.assertEqual(self.oi.ver("SELECT product_id, quantity FROM purchase_lines"), [(10, 2.0)])

    # Decisão 2026-12-16 (memory/decisions/proposals/2026-12-16-compra-importada-impostos-no-total-decisao-w.md).

    def test_ipi_e_st_vao_no_imposto_e_outras_no_despesa_adicional_e_a_edicao_fecha_o_total(self):
        # itens 10 × 100,00 = 1.000,00 · desconto 20,00 · frete 50,00 · IPI 100,00 · ST 15,00 · outras 30,00
        self.banco([nota("1-1", total=1175, desconto=20, frete=50, ipi=100, st=15, outras=30)],
                   [item(1, "1-1", "LONA", 10, 100, icms=180, ipi=100)])
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT final_total, tax_amount, additional_expense_key_1, "
                                     "additional_expense_value_1 FROM transactions"),
                         [(1175.0, 115.0, "Outras despesas", 30.0)])
        # Caminho 2: a conta que a tela de editar faz com o que foi gravado chega ao total do Delphi.
        self.assertEqual(total_da_tela_de_editar(self.oi, "1-1"), 1175.0)

    def test_nota_sem_ipi_st_nem_outras_fica_como_antes(self):
        self.banco([nota("1-1", total=70, frete=50)], [item(1, "1-1", "LONA", 2, 10)])
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT tax_amount, additional_expense_key_1, additional_expense_value_1 "
                                     "FROM transactions"), [(0.0, None, 0.0)])
        self.assertEqual(total_da_tela_de_editar(self.oi, "1-1"), 70.0)

    def test_item_grava_imposto_zero_e_preco_sem_desconto(self):
        # ICMS 18,00 e IPI 10,00 na linha ficavam no item_tax e a tela os somava por unidade (380,00).
        self.banco([nota("1-1", total=110, ipi=10)], [item(1, "1-1", "LONA", 10, 10, icms=18, ipi=10)])
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT quantity, pp_without_discount, purchase_price, purchase_price_inc_tax, "
                                     "item_tax FROM purchase_lines"), [(10.0, 10.0, 10.0, 10.0, 0.0)])
        # Redigitar o preço na edição: pp × (1 − 0%) + item_tax = 10,00 → linha 100,00.
        (pp, tax), = self.oi.ver("SELECT pp_without_discount, item_tax FROM purchase_lines")
        self.assertEqual(10 * (pp * (1 - 0) + tax), 100.0)
        self.assertEqual(total_da_tela_de_editar(self.oi, "1-1"), 110.0)

    def test_rodar_de_novo_regrava_o_imposto_da_nota(self):
        self.banco([nota("1-1", total=110, ipi=10)], [item(1, "1-1", "LONA", 10, 10)])
        self.rodar()
        self.delphi.ver("UPDATE NF_ENTRADA SET TOTAL = 112, NF_IPI_VIPI = 12 WHERE CODIGO = '1-1'")
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*), MAX(tax_amount), MAX(final_total) FROM transactions"),
                         [(1, 12.0, 112.0)])


if __name__ == "__main__":
    unittest.main()
