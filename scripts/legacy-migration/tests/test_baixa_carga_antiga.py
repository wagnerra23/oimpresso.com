"""import-financeiro.py: título que já tem baixa de outra carga não ganha uma segunda.

Medido na simulação da WR2 (empresa 1, cópia de 23/12/2026): as 35.361 baixas da carga de 06/2026
têm idempotency_key em formato UUID, não `leg-<biz>-<pk>`. O re-run não as achava pela chave e
gravava outra baixa em cada título pago: o recebido de jan–mai saía em dobro. Dados fictícios.
"""
import json
import sqlite3
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
COLS = ["CODIGO", "CODPEDIDO", "CODEMPRESA", "TIPO", "STATUS", "ATIVO", "VALOR", "EMISSAO DATE", "VENCTO DATE",
        "DATAPAGTO DATE", "PESSOA_RESPONSAVEL_CODIGO"]
UUID = "f3e4c643-61fe-11f1-a48c-837adad6a3ac"


def linha(codigo, pedido, valor, pago=None):
    return (codigo, pedido, 1, "A RECEBER", "ATIVO", "S", valor, "2026-11-02", "2026-11-30", pago, None)


class BaixaDeOutraCarga(unittest.TestCase):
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
        self.oi.tabela("fin_contas_bancarias", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at",
                                                "legacy_source", "legacy_id"], [(3, BIZ, None, None, None)])
        self.oi.tabela("fin_titulos", colunas_mysql("fin_titulos"))
        self.oi.tabela("activity_log", colunas_mysql("activity_log"))
        self.oi.tabela("fin_titulo_baixas", colunas_mysql("fin_titulo_baixas"))

    def tearDown(self):
        self.dir.cleanup()

    def titulo_ja_carregado(self, legacy_id, valor, baixa=None):
        """Título com a chave de hoje (empresa-pedido-codigo); a baixa, se houver, com chave de outra carga."""
        cur = self.oi.con.execute(
            "INSERT INTO fin_titulos (business_id, numero, tipo, status, cliente_descricao, valor_total, valor_aberto,"
            " emissao, vencimento, competencia_mes, origem, legacy_id, metadata, created_by, created_at, updated_at)"
            " VALUES (?, ?, 'receber', 'quitado', 'x', ?, 0, '2026-11-02', '2026-11-30', '2026-11', 'manual', ?, ?, 1,"
            " '2026-11-02', '2026-11-02')",
            (BIZ, f"LEG-{legacy_id}", valor, legacy_id, json.dumps({})))
        if baixa:
            chave, valor_baixa, data = baixa
            self.oi.con.execute(
                "INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, data_baixa,"
                " meio_pagamento, idempotency_key, created_by) VALUES (?, ?, 3, ?, ?, 'outro', ?, 1)",
                (BIZ, cur.lastrowid, valor_baixa, data, chave))
        self.oi.con.commit()

    def rodar(self):
        codigo, saida = rodar("import-financeiro.py", self.delphi, self.oi, "--alias", "x", "--target-business",
                              str(BIZ), "--target", "local", "--output-dir", self.dir.name)
        self.assertEqual(codigo, 0, saida)
        return saida

    def baixas(self):
        return sorted(self.oi.ver(
            "SELECT t.legacy_id, b.idempotency_key, b.valor_baixa FROM fin_titulo_baixas b "
            f"JOIN fin_titulos t ON t.id=b.titulo_id WHERE b.business_id={BIZ}"))

    def test_baixa_da_carga_antiga_com_outra_chave_nao_duplica(self):
        self.delphi.tabela("FINANCEIRO", COLS, [linha(5, "10-1", 100, pago="2026-11-30")])
        self.titulo_ja_carregado("1-10-1-5", 100, baixa=(UUID, 100, "2026-11-30"))
        saida = self.rodar()
        self.assertEqual(self.baixas(), [("1-10-1-5", UUID, 100)])
        self.assertIn("já tinham baixa de outra carga (não gravou outra): 1", saida)
        self.rodar()
        self.assertEqual(self.baixas(), [("1-10-1-5", UUID, 100)])

    def test_baixa_existente_diferente_do_delphi_tambem_nao_duplica_e_e_contada(self):
        self.delphi.tabela("FINANCEIRO", COLS, [linha(6, "11-1", 100, pago="2026-11-30")])
        self.titulo_ja_carregado("1-11-1-6", 100, baixa=("app-7", 40, "2026-12-01"))
        saida = self.rodar()
        self.assertEqual(self.baixas(), [("1-11-1-6", "app-7", 40)])
        self.assertIn("com valor ou data diferente do Delphi: 1", saida)

    def test_titulo_pago_sem_baixa_ainda_ganha_a_baixa(self):
        self.delphi.tabela("FINANCEIRO", COLS, [linha(7, "12-1", 80, pago="2026-11-30"), linha(8, "13-1", 50)])
        self.titulo_ja_carregado("1-12-1-7", 80)
        self.rodar()
        self.assertEqual(self.baixas(), [("1-12-1-7", f"leg-{BIZ}-1-12-1-7", 80)])


    def status(self):
        return dict(self.oi.ver(f"SELECT legacy_id, status FROM fin_titulos WHERE business_id={BIZ}"))

    def test_titulo_da_carga_antiga_que_o_delphi_zerou_agrupou_ou_excluiu_fica_cancelado(self):
        """Decisão [W] 2026-12-24 (WR2): os 903 títulos antigos que hoje o Delphi tem zerados,
        agrupados ou excluídos ficam cancelados. Com pagamento ativo, não cancela e avisa."""
        zerado = (1, "20-1", 1, "A RECEBER", "ATIVO", "S", 0, "2026-11-02", "2026-11-30", None, None)
        agrupado = (2, "21-1", 1, "A RECEBER", "INATIVO AGRUPADO", "S", 30, "2026-11-02", "2026-11-30", None, None)
        excluido = (3, "22-1", 1, "A PAGAR", "INATIVO EXCLUIDO", "S", 40, "2026-11-02", "2026-11-30", None, None)
        pago = (4, "23-1", 1, "A RECEBER", "INATIVO EXCLUIDO", "S", 50, "2026-11-02", "2026-11-30", None, None)
        self.delphi.tabela("FINANCEIRO", COLS, [zerado, agrupado, excluido, pago, linha(9, "24-1", 70)])
        for pk, valor in (("1-20-1-1", 10), ("1-21-1-2", 30), ("1-22-1-3", 40), ("1-24-1-9", 70)):
            self.titulo_ja_carregado(pk, valor)
        self.titulo_ja_carregado("1-23-1-4", 50, baixa=(UUID, 50, "2026-11-30"))
        saida = self.rodar()
        self.assertEqual(self.status(), {"1-20-1-1": "cancelado", "1-21-1-2": "cancelado", "1-22-1-3": "cancelado",
                                         "1-23-1-4": "quitado", "1-24-1-9": "aberto"})
        self.assertIn("Títulos antigos cancelados (zerados, agrupados ou excluídos no Delphi): 3", saida)
        self.assertIn("com pagamento ativo, não cancelados: 1", saida)
        saida = self.rodar()
        self.assertIn("Títulos antigos cancelados (zerados, agrupados ou excluídos no Delphi): 0", saida)


if __name__ == "__main__":
    unittest.main()
