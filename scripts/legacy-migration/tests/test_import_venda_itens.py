"""import-venda-itens.py depois da decisão [W] 2026-12-15 (1A e 2A).

Exemplo fictício: a mesma Lona 440g em duas medidas na mesma venda.
  2 peças de 1,20 × 0,80 = 1,92 m² · 1 peça de 3,00 × 1,00 = 3,00 m².
"""
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
ARGS = ("--alias", "x", "--target-business", str(BIZ), "--target", "local", "--output-dir")
COLS_VP = ["CODIGO", "CODVENDA", "CODPRODUTO", "PRODUTO", "QUANT", "VALOR", "VALOR_PRAZO",
           "ACRESCIMO_DESCONTO", "UNIDADE", "VICMS", "VICMSST", "IPI_VIPI", "LARG", "COMP", "QTDADEPECA"]


def item(codigo, produto, descricao, quant, larg=None, comp=None, pecas=None, unidade="M2"):
    return (codigo, "V1", produto, descricao, quant, 10, None, None, unidade, 0, 0, 0, larg, comp, pecas)


class ImportVendaItens(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.tabela("VENDA", ["CODIGO", "DT_EMISSAO"], [("V1", "2026-12-01")])
        self.oi = Banco(mysql=True)
        self.oi.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no", "type"], [(1, BIZ, "V1", "sell")])
        self.oi.tabela("products", ["id INTEGER PRIMARY KEY", "business_id", "sku"],
                       [(10, BIZ, "LONA"), (11, BIZ, "PS3"), (20, 99, "PS2")])
        self.oi.tabela("variations", ["id INTEGER PRIMARY KEY", "product_id"], [(100, 10), (110, 11), (200, 20)])
        # PS1 foi trocado por PS3 no Delphi, com a troca registrada.
        self.oi.tabela("product_codigos_anteriores", ["business_id", "product_id", "codigo"], [(BIZ, 11, "PS1")])
        self.oi.tabela("transaction_sell_lines", colunas_mysql("transaction_sell_lines")
                       + ["legacy_codigo", "UNIQUE(transaction_id, legacy_codigo)"])
        self.oi.tabela("itens_historico_texto", [
            "id INTEGER PRIMARY KEY", "business_id NOT NULL", "transaction_id NOT NULL", "legacy_codigo NOT NULL",
            "codigo_produto", "descricao NOT NULL", "quantidade NOT NULL DEFAULT 0", "unidade", "valor_unitario",
            "created_at", "updated_at", "UNIQUE(transaction_id, legacy_codigo)"])
        self.oi.tabela("sell_line_producao", [
            "id INTEGER PRIMARY KEY", "business_id NOT NULL", "transaction_id NOT NULL",
            "transaction_sell_line_id NOT NULL UNIQUE", "pecas NOT NULL DEFAULT 1", "altura", "largura", "area",
            "tipo_impressao", "local_aplicacao", "funcionario_id", "created_at", "updated_at"])

    def tearDown(self):
        self.dir.cleanup()

    def itens(self, *linhas):
        self.delphi.tabela("VENDA_PRODUTO", COLS_VP, linhas)

    def rodar(self):
        codigo, saida = rodar("import-venda-itens.py", self.delphi, self.oi, *ARGS, self.dir.name)
        self.assertEqual(codigo, 0, saida)
        return saida

    def test_mesmo_produto_em_duas_medidas_vira_duas_linhas_com_as_medidas(self):
        self.itens(item(1, "LONA", "Lona 440g", 1.92, 0.8, 1.2, 2), item(2, "LONA", "Lona 440g", 3, 1, 3, 1))
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT legacy_codigo, product_id, quantity FROM transaction_sell_lines ORDER BY id"),
                         [("1", 10, 1.92), ("2", 10, 3.0)])
        self.assertEqual(self.oi.ver("SELECT business_id, pecas, altura, largura, area FROM sell_line_producao ORDER BY id"),
                         [(BIZ, 2, 1.2, 0.8, 1.92), (BIZ, 1, 3.0, 1.0, 3.0)])

    def test_rodar_de_novo_atualiza_no_lugar_e_a_medida_segue_presa_a_linha(self):
        self.itens(item(1, "LONA", "Lona 440g", 1.92, 0.8, 1.2, 2), item(2, "LONA", "Lona 440g", 3, 1, 3, 1))
        self.rodar()
        antes = self.oi.ver("SELECT id, legacy_codigo FROM transaction_sell_lines ORDER BY id")
        medidas = self.oi.ver("SELECT transaction_sell_line_id, area FROM sell_line_producao ORDER BY id")
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT id, legacy_codigo FROM transaction_sell_lines ORDER BY id"), antes)
        self.assertEqual(self.oi.ver("SELECT transaction_sell_line_id, area FROM sell_line_producao ORDER BY id"), medidas)

    def test_linha_de_carga_antiga_sem_codigo_sai_e_volta_com_ele(self):
        self.oi.ver("INSERT INTO transaction_sell_lines (transaction_id, product_id, variation_id, quantity, "
                    "unit_price, unit_price_inc_tax, item_tax) VALUES (1, 10, 100, 1.92, 10, 10, 0)")
        self.itens(item(1, "LONA", "Lona 440g", 1.92))
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT legacy_codigo FROM transaction_sell_lines"), [("1",)])
        self.assertIn("Cargas antigas removidas : 1", saida)

    def test_produto_que_nao_existe_mais_fica_so_como_texto(self):
        # PS2 existe só em OUTRA empresa: não pode ser usado aqui.
        self.itens(item(1, "PS2", "Placa PS 2mm", 3), item(2, "PS1", "Placa PS antiga", 2))
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT business_id, transaction_id, legacy_codigo, codigo_produto, descricao, quantidade "
                                     "FROM itens_historico_texto"), [(BIZ, 1, "1", "PS2", "Placa PS 2mm", 3.0)])
        # O código trocado com registro vai para o produto novo.
        self.assertEqual(self.oi.ver("SELECT legacy_codigo, product_id FROM transaction_sell_lines"), [("2", 11)])
        self.assertIn("Só texto (sem produto)   : 1", saida)
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(1,)])

    def test_medida_que_nao_confere_com_a_quantidade_nao_e_gravada_e_e_contada(self):
        # Em centímetros, 80 × 120 × 2 não dá 1,92: não é metro.
        self.itens(item(1, "LONA", "Lona 440g", 1.92, 80, 120, 2), item(2, "LONA", "Lona 440g", 1, 1, 1, 1))
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transaction_sell_lines"), [(2,)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM sell_line_producao"), [(0,)])
        # O padrão do cadastro (1 × 1) não é medida e não conta como erro.
        self.assertIn("Medidas que não conferem : 1", saida)

    def test_quantidade_zero_vai_como_esta_e_e_contada(self):
        # Antes virava 1: inventava uma unidade vendida.
        self.itens(item(1, "LONA", "Lona 440g", 0), item(2, "PS2", "Placa PS 2mm", 0), item(3, "LONA", "Lona 440g", 2))
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT legacy_codigo, quantity FROM transaction_sell_lines ORDER BY legacy_codigo"),
                         [("1", 0.0), ("3", 2.0)])
        self.assertEqual(self.oi.ver("SELECT legacy_codigo, quantidade FROM itens_historico_texto"), [("2", 0.0)])
        self.assertIn("Quantidade zero (como está): 2", saida)

    def test_item_sem_a_venda_dele_nao_cai_na_venda_de_codigo_parecido(self):
        # A venda 1-2 não foi importada; existe a "1". O item da 1-2 não pode ir para a "1".
        self.oi.ver("INSERT INTO transactions (id, business_id, ref_no, type) VALUES (2, 98, '1', 'sell')")
        self.itens(item(1, "LONA", "Lona 440g", 2))
        self.delphi.ver("INSERT INTO VENDA_PRODUTO (CODIGO, CODVENDA, CODPRODUTO, PRODUTO, QUANT, VALOR, UNIDADE) "
                        "VALUES (2, '1-2', 'LONA', 'Lona 440g', 5, 10, 'M2')")
        self.delphi.ver("INSERT INTO VENDA (CODIGO, DT_EMISSAO) VALUES ('1-2', '2026-12-01')")
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT transaction_id, legacy_codigo FROM transaction_sell_lines"), [(1, "1")])
        self.assertIn("Skipped (sem transaction): 1 (ex.: 1-2)", saida)

    def test_compra_com_o_mesmo_numero_nao_recebe_item_de_venda(self):
        # No Delphi venda e compra têm numeração própria: o mesmo número pode existir nas duas.
        self.oi.ver("INSERT INTO transactions (id, business_id, ref_no, type) VALUES (2, 98, 'V1', 'purchase')")
        self.itens(item(1, "LONA", "Lona 440g", 2))
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT transaction_id FROM transaction_sell_lines"), [(1,)])

    def test_so_vendas_sem_itens_nao_toca_venda_que_ja_tem_item(self):
        # V1 já tem uma linha antiga (sem código); V2 está vazia. Só a V2 é preenchida, e a
        # linha antiga da V1 não é apagada nem regravada.
        self.oi.ver("INSERT INTO transactions (id, business_id, ref_no, type) VALUES (2, 98, 'V2', 'sell')")
        self.oi.ver("INSERT INTO transaction_sell_lines (transaction_id, product_id, variation_id, quantity, "
                    "unit_price, unit_price_inc_tax, item_tax) VALUES (1, 10, 100, 7, 10, 10, 0)")
        self.delphi.ver("INSERT INTO VENDA (CODIGO, DT_EMISSAO) VALUES ('V2', '2026-12-01')")
        self.itens(item(1, "LONA", "Lona 440g", 2))
        self.delphi.ver("INSERT INTO VENDA_PRODUTO (CODIGO, CODVENDA, CODPRODUTO, PRODUTO, QUANT, VALOR, UNIDADE) "
                        "VALUES (2, 'V2', 'LONA', 'Lona 440g', 3, 10, 'M2')")
        codigo, saida = rodar("import-venda-itens.py", self.delphi, self.oi, *ARGS, self.dir.name, "--so-vendas-sem-itens")
        self.assertEqual(codigo, 0, saida)
        self.assertEqual(self.oi.ver("SELECT transaction_id, legacy_codigo, quantity FROM transaction_sell_lines ORDER BY id"),
                         [(1, None, 7.0), (2, "2", 3.0)])
        self.assertIn("Fora do filtro (já têm itens): 1", saida)

    def test_so_vendas_sem_itens_no_dry_run_le_o_banco_e_nao_grava(self):
        self.oi.ver("INSERT INTO transactions (id, business_id, ref_no, type) VALUES (2, 98, 'V2', 'sell')")
        self.oi.ver("INSERT INTO transaction_sell_lines (transaction_id, product_id, variation_id, quantity, "
                    "unit_price, unit_price_inc_tax, item_tax) VALUES (1, 10, 100, 7, 10, 10, 0)")
        self.delphi.ver("INSERT INTO VENDA (CODIGO, DT_EMISSAO) VALUES ('V2', '2026-12-01')")
        self.itens(item(1, "LONA", "Lona 440g", 2))
        self.delphi.ver("INSERT INTO VENDA_PRODUTO (CODIGO, CODVENDA, CODPRODUTO, PRODUTO, QUANT, VALOR, UNIDADE) "
                        "VALUES (2, 'V2', 'LONA', 'Lona 440g', 3, 10, 'M2')")
        args = ["--alias", "x", "--target-business", str(BIZ), "--target", "dry-run", "--output-dir", self.dir.name,
                "--so-vendas-sem-itens"]
        codigo, saida = rodar("import-venda-itens.py", self.delphi, self.oi, *args)
        self.assertEqual(codigo, 0, saida)
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transaction_sell_lines"), [(1,)])
        self.assertIn("Items INSERT             : 1", saida)

    def cenario_do_arquivo(self):
        """V1 (no arquivo) tem 1 linha de junho, sem código: 7 de LONA a 10. No Delphi ela tem LONA 2
        e a linha "DIF", que não é produto. V2 (fora do arquivo) tem 1 linha de junho que fica."""
        self.oi.ver("INSERT INTO transactions (id, business_id, ref_no, type) VALUES (2, 98, 'V2', 'sell')")
        for tid, qtd in ((1, 7), (2, 5)):
            self.oi.ver("INSERT INTO transaction_sell_lines (transaction_id, product_id, variation_id, quantity, "
                        f"unit_price, unit_price_inc_tax, item_tax) VALUES ({tid}, 10, 100, {qtd}, 10, 10, 0)")
        self.delphi.ver("INSERT INTO VENDA (CODIGO, DT_EMISSAO) VALUES ('V2', '2026-12-01')")
        self.itens(item(1, "LONA", "Lona 440g", 2), item(2, "DIF", "Diferença.", 1))
        self.delphi.ver("INSERT INTO VENDA_PRODUTO (CODIGO, CODVENDA, CODPRODUTO, PRODUTO, QUANT, VALOR, UNIDADE) "
                        "VALUES (3, 'V2', 'LONA', 'Lona 440g', 9, 10, 'M2')")
        arquivo = Path(self.dir.name) / "conferencia.csv"
        arquivo.write_text("tipo;transacao;numero;detalhe\ncontagem_diverge;1;V1;x\nsoma_diverge;1;V1;x\n",
                           encoding="utf-8")
        return str(arquivo)

    def test_so_vendas_do_arquivo_regrava_so_as_listadas(self):
        arquivo = self.cenario_do_arquivo()
        codigo, saida = rodar("import-venda-itens.py", self.delphi, self.oi, *ARGS, self.dir.name,
                              "--so-vendas-do-arquivo", arquivo)
        self.assertEqual(codigo, 0, saida)
        self.assertEqual(self.oi.ver("SELECT transaction_id, legacy_codigo, quantity FROM transaction_sell_lines "
                                     "ORDER BY transaction_id, id"), [(1, "1", 2.0), (2, None, 5.0)])
        self.assertEqual(self.oi.ver("SELECT transaction_id, codigo_produto FROM itens_historico_texto"), [(1, "DIF")])
        self.assertIn("Fora do filtro           : 1", saida)

    def test_so_vendas_do_arquivo_no_dry_run_mostra_antes_e_depois_sem_gravar(self):
        arquivo = self.cenario_do_arquivo()
        args = ["--alias", "x", "--target-business", str(BIZ), "--target", "dry-run", "--output-dir", self.dir.name,
                "--so-vendas-do-arquivo", arquivo]
        codigo, saida = rodar("import-venda-itens.py", self.delphi, self.oi, *args)
        self.assertEqual(codigo, 0, saida)
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM transaction_sell_lines"), [(2,)])
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(0,)])
        self.assertIn("Linhas de item           : 1 -> 1", saida)
        self.assertIn("Valor dos itens          : 70.00 -> 20.00", saida)
        self.assertIn("Itens só texto novos     : 1", saida)
        self.assertIn("(soma 7.0000 -> 2.0000)", saida)
        csv = next(Path(self.dir.name).glob("antes-depois-venda-itens-*.csv")).read_text(encoding="utf-8")
        self.assertIn("1;V1;1;1;1;70.00;20.00", csv)
        self.assertNotIn(";V2;", csv)

    def test_item_vendido_por_peca_traz_as_medidas_com_a_quantidade_em_pecas(self):
        # Decisão [W] 2026-12-15. 4 placas PS de 0,50 × 0,30 vendidas em UN: 0,6 m² ao todo.
        self.itens(item(1, "PS3", "Placa PS 3mm", 4, 0.5, 0.3, 1, unidade="UN"),
                   item(2, "PS3", "Placa PS 3mm", 2, 1.2, 0.8, None, unidade="pç"))
        saida = self.rodar()
        self.assertEqual(self.oi.ver("SELECT legacy_codigo, quantity FROM transaction_sell_lines ORDER BY id"),
                         [("1", 4.0), ("2", 2.0)])
        self.assertEqual(self.oi.ver("SELECT business_id, pecas, altura, largura, area FROM sell_line_producao ORDER BY id"),
                         [(BIZ, 4, 0.3, 0.5, 0.6), (BIZ, 2, 0.8, 1.2, 1.92)])
        self.assertIn("Delas, de item por peça  : 2", saida)
        self.assertIn("Medidas que não conferem : 0", saida)

    def test_item_por_peca_sem_medida_ou_com_o_padrao_1_por_1_segue_sem_medida(self):
        self.itens(item(1, "PS3", "Placa PS 3mm", 4, None, None, None, unidade="UN"),
                   item(2, "PS3", "Placa PS 3mm", 4, 1, 1, 1, unidade="PC"))
        self.rodar()
        self.assertEqual(self.oi.ver("SELECT COUNT(*) FROM sell_line_producao"), [(0,)])


def vp(codigo, venda, produto, quant, unidade="M2", larg=None, comp=None, pecas=None):
    return (codigo, venda, produto, "Item", quant, 10, None, None, unidade, 0, 0, 0, larg, comp, pecas)


class DryRunMedeSemMysql(unittest.TestCase):
    """Dry-run mede só pelo Firebird, como se toda venda fosse importada.

    @covers-us US-OI-025
    """

    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.tabela("VENDA", ["CODIGO", "DT_EMISSAO"], [("V1", "2026-12-01"), ("V2", "2026-12-02"), ("V3", "2026-12-03")])
        self.delphi.tabela("PRODUTO", ["CODIGO"], [("LONA",), ("PLACA",), ("ADESIVO",)])
        self.delphi.tabela("VENDA_PRODUTO", COLS_VP, [
            # V1: LONA 3× e PLACA 2× (2 pares repetidos, 5 linhas).
            vp(1, "V1", "LONA", 1.92, "M2", 0.8, 1.2, 2),       # medida confere
            vp(2, "V1", "LONA", 3, "M2", 1, 3, 1),              # medida confere
            vp(3, "V1", "LONA", 1, "M2", 1, 1, 1),              # padrão 1 × 1: não é medida
            vp(4, "V1", "PLACA", 4, "UN", 0.5, 0.5, 4),         # por peça: grava, peças = 4
            vp(5, "V1", "PLACA", 1.92, "M2", 80, 120, 2),       # em cm: não fecha em M2
            # V2: ADESIVO 2× (1 par, 2 linhas); medida em outra unidade.
            vp(6, "V2", "ADESIVO", 2, "RL", 3, 3, 1),
            vp(7, "V2", "ADESIVO", 1),
            # V3: SUMIU 2× (1 par, 2 linhas) fora do cadastro, mais 1 de outro produto, e itens sem código.
            vp(8, "V3", "SUMIU", 1, "M2", 2, 2, 1),             # sem cadastro: medida não é olhada
            vp(9, "V3", "SUMIU", 1),
            vp(10, "V3", "OUTRO", 1),
            vp(11, "V3", None, 1),                               # sem código de produto
            vp(None, "V3", "PLACA", 1),                          # sem código do item
        ])

    def tearDown(self):
        self.dir.cleanup()

    def test_dry_run_conta_tudo_sem_abrir_mysql(self):
        # connect devolve None: qualquer uso do MySQL derruba o teste.
        codigo, saida = rodar("import-venda-itens.py", self.delphi, None,
                              "--alias", "x", "--target-business", str(BIZ), "--output-dir", self.dir.name)
        self.assertEqual(codigo, 0, saida)
        for linha in [
            "Itens lidos                  : 12",
            "Vendas com produto repetido  : 3 (4 pares venda+produto, 9 linhas)",
            "Itens que virariam linha     : 7",
            "Itens só texto (sem produto) : 3 (2 produtos fora do cadastro)",
            "Itens sem código de produto  : 1",
            "Itens sem código do item     : 1",
            "Medidas que seriam gravadas  : 3",
            "Delas, de item por peça      : 1",
            "Medidas que não conferem     : 2 (por peça UN/PC: 0 · M2: 1 · outra unidade: 1)",
        ]:
            self.assertIn(linha, saida)
        self.assertNotIn("Transactions lookup", saida)

    def test_gravando_o_resultado_bate_com_o_dry_run(self):
        """O caminho que grava (o mesmo de --target prod) não mudou: grava o que o dry-run previu."""
        oi = Banco(mysql=True)
        oi.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no", "type"],
                  [(1, BIZ, "V1", "sell"), (2, BIZ, "V2", "sell"), (3, BIZ, "V3", "sell")])
        oi.tabela("products", ["id INTEGER PRIMARY KEY", "business_id", "sku"],
                  [(10, BIZ, "LONA"), (11, BIZ, "PLACA"), (12, BIZ, "ADESIVO")])
        oi.tabela("variations", ["id INTEGER PRIMARY KEY", "product_id"], [(100, 10), (110, 11), (120, 12)])
        oi.tabela("product_codigos_anteriores", ["business_id", "product_id", "codigo"])
        oi.tabela("transaction_sell_lines", colunas_mysql("transaction_sell_lines")
                  + ["legacy_codigo", "UNIQUE(transaction_id, legacy_codigo)"])
        oi.tabela("itens_historico_texto", [
            "id INTEGER PRIMARY KEY", "business_id", "transaction_id", "legacy_codigo", "codigo_produto",
            "descricao", "quantidade", "unidade", "valor_unitario", "created_at", "updated_at"])
        oi.tabela("sell_line_producao", [
            "id INTEGER PRIMARY KEY", "business_id", "transaction_id", "transaction_sell_line_id UNIQUE",
            "pecas", "altura", "largura", "area", "created_at", "updated_at"])
        codigo, saida = rodar("import-venda-itens.py", self.delphi, oi, *ARGS, self.dir.name)
        self.assertEqual(codigo, 0, saida)
        self.assertEqual(oi.ver("SELECT COUNT(*) FROM transaction_sell_lines"), [(7,)])
        self.assertEqual(oi.ver("SELECT COUNT(*) FROM itens_historico_texto"), [(3,)])
        self.assertEqual(oi.ver("SELECT COUNT(*) FROM sell_line_producao"), [(3,)])
        self.assertIn("Delas, de item por peça  : 1", saida)
        self.assertIn("Medidas que não conferem : 2", saida)
        self.assertIn("Skipped (sem transaction): 2", saida)
        self.assertNotIn("Medição sem gravar", saida)


if __name__ == "__main__":
    unittest.main()
