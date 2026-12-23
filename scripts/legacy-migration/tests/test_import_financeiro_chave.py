"""import-financeiro.py: a chave do título é a PK do FINANCEIRO (empresa-pedido-codigo), com dados fictícios.

CODIGO sozinho se repete no Delphi (medido no Martinho, 2026-12-18: 17 CODIGOs, 4.481 linhas que entram).
A carga antiga gravou legacy_id = CODIGO. O re-run tem que migrar essa chave sem duplicar título nem
baixa, e não pode mexer no título antigo que juntou linhas diferentes.
"""
import json
from datetime import date, timedelta
import sqlite3
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
# Datas como DATE: o Firebird devolve date/datetime, e o importador conta com isso.
COLS = ["CODIGO", "CODPEDIDO", "CODEMPRESA", "TIPO", "STATUS", "ATIVO", "VALOR", "EMISSAO DATE", "VENCTO DATE",
        "DATAPAGTO DATE", "PESSOA_RESPONSAVEL_CODIGO"]


def linha(codigo, pedido, valor, pago=None, empresa=1, tipo="A RECEBER", status="ATIVO", ativo="S"):
    return (codigo, pedido, empresa, tipo, status, ativo, valor, "2026-11-02", "2026-11-30", pago, None)


class ChaveDoFinanceiro(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.con = sqlite3.connect(":memory:", detect_types=sqlite3.PARSE_DECLTYPES)
        self.delphi.tabela("PESSOAS", ["CODIGO", "CNPJCPF"])
        self.delphi.tabela("RDB$RELATIONS", ["RDB$RELATION_NAME"])
        self.oi = Banco(mysql=True)
        self.oi.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no"])
        self.oi.tabela("contacts", ["id INTEGER PRIMARY KEY", "business_id", "legacy_id"])
        self.oi.tabela("accounts_legacy_map", ["business_id", "legacy_source", "legacy_id", "account_id"])
        self.oi.tabela("fin_contas_bancarias", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at", "legacy_source", "legacy_id"], [(3, BIZ, None, None, None)])
        self.oi.tabela("fin_titulos", colunas_mysql("fin_titulos"))
        self.oi.tabela("activity_log", colunas_mysql("activity_log"))
        self.oi.tabela("fin_titulo_baixas", colunas_mysql("fin_titulo_baixas"))

    def tearDown(self):
        self.dir.cleanup()

    def delphi_com(self, *linhas):
        self.delphi.tabela("FINANCEIRO", COLS, linhas)

    def carga_antiga(self, legacy_id, valor, com_baixa, pedido=None):
        """Título como a carga de antes gravou: legacy_id = CODIGO e baixa leg-<biz>-<CODIGO>."""
        cur = self.oi.con.execute(
            "INSERT INTO fin_titulos (business_id, numero, tipo, status, cliente_descricao, valor_total, valor_aberto,"
            " emissao, vencimento, competencia_mes, origem, legacy_id, metadata, created_by, created_at, updated_at)"
            " VALUES (?, ?, 'receber', 'quitado', 'x', ?, 0, '2026-11-02', '2026-11-30', '2026-11', 'manual', ?, ?, 1,"
            " '2026-11-02', '2026-11-02')",
            (BIZ, f"LEG-{legacy_id}", valor, legacy_id, json.dumps({"delphi_codpedido": pedido})))
        if com_baixa:
            self.oi.con.execute(
                "INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, data_baixa,"
                " meio_pagamento, idempotency_key, created_by) VALUES (?, ?, 3, ?, '2026-11-30', 'outro', ?, 1)",
                (BIZ, cur.lastrowid, valor, f"leg-{BIZ}-{legacy_id}"))

    def rodar(self, *extra):
        codigo, saida = rodar("import-financeiro.py", self.delphi, self.oi, "--alias", "x", "--target-business",
                              str(BIZ), "--target", "local", "--output-dir", self.dir.name, *extra)
        self.assertEqual(codigo, 0, saida)
        return saida

    def titulos(self):
        return dict(self.oi.ver(f"SELECT legacy_id, valor_total FROM fin_titulos WHERE business_id={BIZ}"))

    def baixas(self):
        return sorted(self.oi.ver(f"SELECT idempotency_key, valor_baixa FROM fin_titulo_baixas WHERE business_id={BIZ}"))

    def test_empresa_nova_grava_cada_linha_do_codigo_repetido_como_um_titulo(self):
        self.delphi_com(linha(7, "0", 30), linha(7, "20-1", 70, pago="2026-11-30"))
        self.rodar()
        self.assertEqual(self.titulos(), {"1-0-7": 30, "1-20-1-7": 70})
        self.assertEqual(self.baixas(), [(f"leg-{BIZ}-1-20-1-7", 70)])

    def test_rerun_migra_a_chave_antiga_sem_duplicar_titulo_nem_baixa(self):
        self.delphi_com(linha(5, "10-1", 100, pago="2026-11-30"))
        self.carga_antiga("5", 100, com_baixa=True)
        saida = self.rodar()
        self.assertIn("migrar CODIGO->PK 1", saida)
        self.assertEqual(self.titulos(), {"1-10-1-5": 100})
        self.assertEqual(self.baixas(), [(f"leg-{BIZ}-1-10-1-5", 100)])
        self.rodar()
        self.assertEqual(self.titulos(), {"1-10-1-5": 100})
        self.assertEqual(self.baixas(), [(f"leg-{BIZ}-1-10-1-5", 100)])

    def test_troca_de_chave_so_mexe_na_baixa_da_carga_e_preserva_a_lancada_no_app(self):
        self.delphi_com(linha(5, "10-1", 100, pago="2026-11-30"))
        for modo in ((), ("--so-chave",)):
            with self.subTest(modo=modo):
                self.oi.con.execute(f"DELETE FROM fin_titulo_baixas WHERE business_id={BIZ}")
                self.oi.con.execute(f"DELETE FROM fin_titulos WHERE business_id={BIZ}")
                self.carga_antiga("5", 100, com_baixa=True)
                tid = self.oi.ver(f"SELECT id FROM fin_titulos WHERE business_id={BIZ}")[0][0]
                self.oi.con.execute(
                    "INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, data_baixa,"
                    " meio_pagamento, idempotency_key, created_by) VALUES (?, ?, 3, 7, '2026-12-01', 'pix', 'app-1', 2)",
                    (BIZ, tid))
                self.oi.con.commit()
                self.rodar(*modo)
                self.assertEqual(self.baixas(), [("app-1", 7), (f"leg-{BIZ}-1-10-1-5", 100)])

    def mensalidade(self):
        """Delphi com um lote de mensalidade vencendo hoje: a linha 5 é do lote (documento M1, pessoa 55,
        mensalista); a 6 é da mesma pessoa, fora do lote. O critério de quem entra é o do importador de
        contatos, que olha a janela em torno de hoje: por isso as datas são relativas."""
        hoje = date.today().isoformat()
        depois = (date.today() + timedelta(days=40)).isoformat()
        self.corte = (date.today() + timedelta(days=20)).isoformat()
        self.delphi.tabela("FINANCEIRO", [*COLS, "DOCUMENTO", "AGRUPADOR"], [
            (5, "10-1", 1, "A RECEBER", "ATIVO", "S", 100, hoje, hoje, hoje, "55", "M1", None),
            (6, "11-1", 1, "A RECEBER", "ATIVO", "S", 60, hoje, hoje, None, "55", "X9", None),
            # Do lote, mas vence depois do corte desta carga: fica para a Recorrência.
            (8, "12-1", 1, "A RECEBER", "ATIVO", "S", 100, hoje, depois, None, "55", "M2", None),
            # Do lote e vence NO DIA do corte: entra (o corte é inclusivo).
            (9, "14-1", 1, "A RECEBER", "ATIVO", "S", 45, hoje, self.corte, None, "55", "M3", None),
            # Do lote, cancelada: entra como título cancelado e fica fora das duas somas da conferência.
            (11, "15-1", 1, "A RECEBER", "INATIVO CANCELADA", "S", 70, hoje, hoje, None, "55", "M4", None),
        ])
        self.delphi.tabela("MENSALIDADE_FINANCEIRO", ["DOCUMENTO", "PESSOA_RESPONSAVEL_CODIGO", "DT_VENCTO DATE"],
                           [("M1", "55", hoje), ("M2", "55", depois), ("M3", "55", self.corte),
                            ("M4", "55", hoje)])
        self.delphi.con.execute("ALTER TABLE PESSOAS ADD COLUMN IS_MEN")
        self.delphi.con.execute("INSERT INTO PESSOAS (CODIGO, CNPJCPF, IS_MEN) VALUES ('55', NULL, 'S')")

    def rodar_mensalidade(self, *extra):
        return rodar("import-financeiro.py", self.delphi, self.oi, "--alias", "x", "--target-business", str(BIZ),
                     "--target", "local", "--output-dir", self.dir.name, "--so-mensalidade",
                     "--vencimento-ate", self.corte, *extra)

    def test_so_mensalidade_grava_so_o_lote_com_a_baixa_na_conta_da_empresa(self):
        self.mensalidade()
        codigo, saida = self.rodar_mensalidade()
        self.assertEqual(codigo, 0, saida)
        self.assertEqual(self.titulos(), {"1-10-1-5": 100, "1-14-1-9": 45, "1-15-1-11": 70})
        self.assertEqual(self.oi.ver(f"SELECT status FROM fin_titulos WHERE business_id={BIZ} AND legacy_id='1-15-1-11'"),
                         [("cancelado",)])
        self.assertEqual(self.oi.ver(f"SELECT idempotency_key, conta_bancaria_id FROM fin_titulo_baixas "
                                     f"WHERE business_id={BIZ}"), [(f"leg-{BIZ}-1-10-1-5", 3)])
        from test_import_financeiro_separar import carregar  # noqa: PLC0415
        chaves = carregar().CHAVES_DO_IMPORTADOR
        for (meta,) in self.oi.ver(f"SELECT metadata FROM fin_titulos WHERE business_id={BIZ}"):
            self.assertTrue(json.loads(meta)["delphi_mensalidade"])
            # A separação lê chave fora dessa lista como edição do app.
            self.assertEqual(set(json.loads(meta)) - chaves, set())
        # Por mês contra o Delphi, lido do banco: 2 não cancelados (o do dia do corte entra), sem o cancelado.
        self.assertIn("Firebird SUM x títulos no banco", saida)
        self.assertRegex(saida, r"TOTAL +2 .* 2 .* CONFERE")

    def test_so_mensalidade_com_linha_parada_na_colisao_diverge_e_sai_com_erro(self):
        # A linha 5 tem CODIGO repetido no Delphi e a carga antiga gravou o título com legacy_id = CODIGO:
        # ela fica parada na colisão. Montada não é gravada: a conferência (lida do banco) tem de divergir.
        self.mensalidade()
        self.delphi.con.execute("INSERT INTO FINANCEIRO VALUES (5, '99-1', 1, 'A RECEBER', 'ATIVO', 'S', 1, "
                                "'2026-01-01', '2026-01-01', NULL, '77', 'Z1', NULL)")
        self.carga_antiga("5", 100, com_baixa=False)
        self.oi.con.commit()
        antes = self.titulos()
        # Lote de 1: sem a transação única, cada título já sairia gravado antes da conferência.
        codigo, saida = self.rodar_mensalidade("--batch-size", "1")
        self.assertEqual(codigo, 3, saida)
        self.assertIn("DIVERGE", saida)
        self.assertIn("a conferência por mês da mensalidade DIVERGE: ROLLBACK, nada foi gravado", saida)
        self.assertEqual(self.titulos(), antes)  # a conferência decide o commit: nada ficou gravado
        auditoria = sorted(Path(self.dir.name).glob("audit-financeiro-*.json"))[-1]
        self.assertGreaterEqual(json.loads(auditoria.read_text(encoding="utf-8"))["stats"]["errors"], 1)

    def test_so_mensalidade_sem_conta_da_empresa_recusa_sem_gravar(self):
        self.mensalidade()
        self.oi.con.execute(f"UPDATE fin_contas_bancarias SET deleted_at='2026-01-01' WHERE business_id={BIZ}")
        self.oi.con.commit()
        codigo, saida = self.rodar_mensalidade()
        self.assertEqual(codigo, 3, saida)
        self.assertEqual(self.titulos(), {})
        self.assertEqual(self.baixas(), [])

    def test_titulo_antigo_que_juntou_linhas_fica_intocado_e_sem_irmao(self):
        self.delphi_com(linha(7, "0", 30), linha(7, "20-1", 70, pago="2026-11-30"), linha(9, "21-1", 15))
        self.carga_antiga("7", 70, com_baixa=True)
        saida = self.rodar()
        self.assertIn("colisão (não gravou) 2", saida)
        self.assertIn("CODIGO        7 : 2 linha(s) presas", saida)
        self.assertEqual(self.titulos(), {"7": 70, "1-21-1-9": 15})
        self.assertEqual(self.baixas(), [(f"leg-{BIZ}-7", 70)])

    def test_codigo_repetido_so_em_linha_descartada_ainda_migra(self):
        self.delphi_com(linha(8, "0", 40), linha(8, "5", 40, status="INATIVO AGRUPADO"))
        self.carga_antiga("8", 40, com_baixa=False)
        self.rodar()
        self.assertEqual(self.titulos(), {"1-0-8": 40})

    def test_so_chave_troca_a_chave_e_nao_toca_valor_nem_insere(self):
        self.delphi_com(linha(5, "10-1", 999, pago="2026-11-30"), linha(9, "21-1", 15))
        self.carga_antiga("5", 100, com_baixa=True)
        self.rodar("--so-chave")
        self.assertEqual(self.titulos(), {"1-10-1-5": 100})
        self.assertEqual(self.baixas(), [(f"leg-{BIZ}-1-10-1-5", 100)])

    def test_so_chave_em_lotes_troca_todas_e_deixa_a_colisao(self):
        self.delphi_com(linha(5, "10-1", 100, pago="2026-11-30"), linha(6, "11-1", 60),
                        linha(7, "0", 30), linha(7, "20-1", 70))
        self.carga_antiga("5", 100, com_baixa=True)
        self.carga_antiga("6", 60, com_baixa=False)
        self.carga_antiga("7", 70, com_baixa=True)
        saida = self.rodar("--so-chave", "--batch-size", "1")
        self.assertIn("migrar CODIGO->PK 2", saida)
        self.assertEqual(self.titulos(), {"1-10-1-5": 100, "1-11-1-6": 60, "7": 70})
        self.assertEqual(self.baixas(), [(f"leg-{BIZ}-1-10-1-5", 100), (f"leg-{BIZ}-7", 70)])
        self.rodar("--so-chave")
        self.assertEqual(self.titulos(), {"1-10-1-5": 100, "1-11-1-6": 60, "7": 70})

    def test_separar_colisao_so_simula_e_deixa_a_receber_em_aberto_de_fora(self):
        self.delphi_com(linha(7, "0", 30), linha(7, "20-1", 70, pago="2026-11-30"),
                        linha(7, "22-1", 40, pago="2026-11-30", tipo="A PAGAR"))
        # A carga antiga gravou o valor da linha 22-1 sobre o pedido 20-1: o dono é achado pelo pedido.
        self.carga_antiga("7", 40, com_baixa=True, pedido="20-1")
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET valor_baixa = 70 WHERE business_id = {BIZ}")
        # Outra empresa com a mesma chave antiga: não pode entrar no plano desta.
        self.oi.con.execute(
            "INSERT INTO fin_titulos (business_id, numero, tipo, status, cliente_descricao, valor_total, valor_aberto,"
            " emissao, vencimento, competencia_mes, origem, legacy_id, created_by, created_at, updated_at)"
            " VALUES (99, 'LEG-7', 'receber', 'aberto', 'x', 70, 70, '2026-11-02', '2026-11-30', '2026-11',"
            " 'manual', '7', 1, '2026-11-02', '2026-11-02')")
        antes = (self.titulos(), self.baixas())
        saida = self.rodar("--separar-colisao")
        self.assertIn("título fica com 1-20-1-7 (muda: valor) · baixas manter 1 mover 0 estornar 0 · "
                      "inserir 1 títulos e 1 baixas · fora do grupo, inseridos à parte (perda ou em aberto) 1", saida)
        self.assertEqual((self.titulos(), self.baixas()), antes)
        codigo, _ = rodar("import-financeiro.py", self.delphi, self.oi, "--alias", "x", "--target-business",
                          str(BIZ), "--target", "local", "--confirm", "--separar-colisao",
                          "--output-dir", self.dir.name)
        self.assertEqual(codigo, 2)

    def test_baixa_de_outra_empresa_com_a_mesma_chave_nao_bloqueia(self):
        self.delphi_com(linha(9, "21-1", 15, pago="2026-11-30"))
        self.oi.con.execute(
            "INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, data_baixa,"
            " meio_pagamento, idempotency_key, created_by) VALUES (99, 1, 3, 5, '2026-11-30', 'outro', ?, 1)",
            (f"leg-{BIZ}-1-21-1-9",))
        self.rodar()
        self.assertEqual(self.baixas(), [(f"leg-{BIZ}-1-21-1-9", 15)])


if __name__ == "__main__":
    unittest.main()
