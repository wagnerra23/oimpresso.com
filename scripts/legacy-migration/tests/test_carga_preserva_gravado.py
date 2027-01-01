"""import-financeiro.py: repetir a carga não apaga o que o Delphi não sabe, e a mensalidade que o oimpresso gerou à
frente não vale em dobro com a do Delphi.

Lido no código em 01/01/2027, antes da carga da WR2: o re-run gravava NULL em plano_conta_id, categoria_id e origem_id
e trocava o metadata inteiro. Dados fictícios, empresa 98 contra a 99.
"""
import json
import sqlite3
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402

BIZ, OUTRA = 98, 99
COLS = ["CODIGO", "CODPEDIDO", "CODEMPRESA", "TIPO", "STATUS", "ATIVO", "VALOR", "EMISSAO DATE", "VENCTO DATE",
        "DATAPAGTO DATE", "PESSOA_RESPONSAVEL_CODIGO", "DOCUMENTO", "CODPLANOCONTAS"]


def linha(codigo, valor, venc="2026-08-10", pago=None, pessoa=7, doc="7/AGO/2026", plano="1.2.1"):
    return (codigo, "10-1", 4, "A RECEBER", "ATIVO", "S", valor, "2026-07-01", venc, pago, pessoa, doc, plano)


class CargaPreservaOGravado(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.con = sqlite3.connect(":memory:", detect_types=sqlite3.PARSE_DECLTYPES)
        self.delphi.tabela("PESSOAS", ["CODIGO", "CNPJCPF"])
        self.delphi.tabela("RDB$RELATIONS", ["RDB$RELATION_NAME"])
        self.delphi.tabela("MENSALIDADE_FINANCEIRO", ["DOCUMENTO", "PESSOA_RESPONSAVEL_CODIGO"],
                           [("7/AGO/2026", 7), ("8/AGO/2026", 8)])
        self.oi = Banco(mysql=True)
        self.oi.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no"])
        self.oi.tabela("contacts", ["id INTEGER PRIMARY KEY", "business_id", "legacy_id"],
                       [(70, BIZ, "7"), (80, BIZ, "8"), (90, OUTRA, "7")])
        self.oi.tabela("accounts_legacy_map", ["business_id", "legacy_source", "legacy_id", "account_id"])
        self.oi.tabela("fin_contas_bancarias", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at",
                                                "legacy_source", "legacy_id"], [(3, BIZ, None, None, None)])
        self.oi.tabela("fin_planos_conta", ["id INTEGER PRIMARY KEY", "business_id", "codigo", "deleted_at"],
                       [(332, BIZ, "1.2.1", None), (400, BIZ, "2.1", None), (999, OUTRA, "1.2.1", None)])
        for t in ("fin_titulos", "activity_log", "fin_titulo_baixas"):
            self.oi.tabela(t, colunas_mysql(t))

    def tearDown(self):
        self.dir.cleanup()

    def titulo(self, legacy_id, valor, biz=BIZ, cliente=70, venc="2026-08-10", origem="recurring", **campos):
        dados = {"business_id": biz, "numero": f"N-{legacy_id}"[:20], "tipo": "receber", "status": "aberto",
                 "cliente_id": cliente, "cliente_descricao": "x", "valor_total": valor, "valor_aberto": valor,
                 "emissao": "2026-07-01", "vencimento": venc, "competencia_mes": venc[:7], "origem": origem,
                 "legacy_id": legacy_id, "metadata": "{}", "created_by": 1, **campos}
        cur = self.oi.con.execute(f"INSERT INTO fin_titulos ({', '.join(dados)}) VALUES ({', '.join('?' * len(dados))})",
                                  tuple(dados.values()))
        self.oi.con.commit()
        return cur.lastrowid

    def rodar(self, *extras, codigo=0):
        saiu, saida = rodar("import-financeiro.py", self.delphi, self.oi, "--alias", "x", "--target-business",
                            str(BIZ), "--target", "local", "--output-dir", self.dir.name, *extras)
        self.assertEqual(saiu, codigo, saida)
        return saida

    def campos(self, legacy_id, colunas, biz=BIZ):
        return self.oi.ver(f"SELECT {colunas} FROM fin_titulos WHERE business_id={biz} AND legacy_id='{legacy_id}'")

    def soma_viva(self):
        return self.oi.ver(f"SELECT COUNT(*), SUM(valor_total) FROM fin_titulos WHERE business_id={BIZ} "
                           "AND status<>'cancelado'")[0]

    def test_repetir_a_carga_nao_apaga_plano_categoria_fatura_cliente_nem_marca(self):
        meta = {"migrado_da_empresa": 1, "ligacao_desfeita": 55, "delphi_status_raw": "velho"}
        self.titulo("4-10-1-5", 90, plano_conta_id=400, categoria_id=12, origem_id=777, titulo_pai_id=None,
                    metadata=json.dumps(meta))
        # A pessoa 9 não tem contato: a carga não acha o cliente e não pode soltar o que já estava ligado.
        self.delphi.tabela("FINANCEIRO", COLS, [linha(5, 100, pago="2026-08-12", pessoa=9)])
        for _ in range(2):
            saida = self.rodar("--plano-por-codigo")
            self.assertEqual(self.campos("4-10-1-5", "plano_conta_id, categoria_id, origem_id, cliente_id, origem"),
                             [(400, 12, 777, 70, "recurring")])
            # O que o Delphi sabe continua mandando.
            self.assertEqual(self.campos("4-10-1-5", "valor_total, valor_aberto, status"), [(100, 0, "quitado")])
            gravado = json.loads(self.campos("4-10-1-5", "metadata")[0][0])
            self.assertEqual((gravado["migrado_da_empresa"], gravado["ligacao_desfeita"], gravado["delphi_status_raw"]),
                             (1, 55, "ATIVO"))
            self.assertIn("Plano de contas que já estava gravado e continua: 1", saida)

    def test_plano_por_codigo_preenche_so_o_vazio_e_so_com_a_opcao(self):
        self.titulo("4-10-1-5", 100)
        self.delphi.tabela("FINANCEIRO", COLS, [linha(5, 100), linha(6, 50, plano="9.9")])
        self.rodar()
        self.assertEqual(self.campos("4-10-1-5", "plano_conta_id"), [(None,)])
        self.rodar("--plano-por-codigo")
        self.assertEqual(self.campos("4-10-1-5", "plano_conta_id"), [(332,)])  # da 98, nunca o 999 da outra empresa
        self.assertEqual(self.campos("4-10-1-6", "plano_conta_id"), [(None,)])  # código que a empresa não tem

    def test_mensalidade_gerada_a_frente_sai_quando_o_delphi_tem_a_mesma(self):
        self.titulo("rb-auto-1-2026-08", 100, metadata=json.dumps({"cycle_month": "2026-08"}))
        self.titulo("rb-auto-2-2026-08", 120, cliente=80)                       # valor diferente do Delphi
        sem_par = self.titulo("rb-auto-1-2026-09", 100, venc="2026-09-10")       # o Delphi não tem setembro
        self.titulo("rb-auto-9-2026-08", 100, biz=OUTRA, cliente=90)
        self.delphi.tabela("FINANCEIRO", COLS, [
            linha(5, 100, pago="2026-08-12"), linha(6, 130, pessoa=8, doc="8/AGO/2026"),
            linha(7, 100, venc="2026-09-10", doc="avulso")])                     # não é mensalidade: não casa
        saida = self.rodar("--cancelar-mensalidade-gerada")
        for texto in ("canceladas (o Delphi tem a mesma): 2", "com valor diferente do Delphi: 1",
                      f"ficam como estão: 1 (títulos {sem_par})"):
            self.assertIn(texto, saida)
        self.assertEqual(self.campos("rb-auto-1-2026-08", "status"), [("cancelado",)])
        self.assertEqual(json.loads(self.campos("rb-auto-1-2026-08", "metadata")[0][0]),
                         {"cycle_month": "2026-08", "mensalidade_repetida_de": "4-10-1-5"})
        self.assertEqual(self.campos("rb-auto-1-2026-09", "status"), [("aberto",)])
        self.assertEqual(self.campos("rb-auto-9-2026-08", "status", OUTRA), [("aberto",)])
        # Dois caminhos: o que vale é o Delphi (100 + 130 + 100) mais a gerada sem par (100).
        self.assertEqual(self.soma_viva(), (4, 430))
        self.assertIn("canceladas (o Delphi tem a mesma): 0", self.rodar("--cancelar-mensalidade-gerada"))
        self.assertEqual(self.soma_viva(), (4, 430))

    def test_duas_do_mesmo_cliente_e_mes_casam_uma_para_uma(self):
        self.titulo("rb-auto-1-2026-08", 50)
        sobra = self.titulo("rb-auto-2-2026-08", 100)
        self.delphi.tabela("FINANCEIRO", COLS, [linha(5, 100)])
        self.rodar("--cancelar-mensalidade-gerada")
        # Uma só no Delphi cancela uma só, a de valor igual; repetir não usa o mesmo título do Delphi outra vez.
        for _ in range(2):
            self.assertEqual(self.campos("rb-auto-1-2026-08", "status") + self.campos("rb-auto-2-2026-08", "status"),
                             [("aberto",), ("cancelado",)])
            self.rodar("--cancelar-mensalidade-gerada")
        self.assertTrue(sobra)

    def test_gerada_com_pagamento_nao_e_cancelada(self):
        gerada = self.titulo("rb-auto-1-2026-08", 100)
        self.oi.con.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, data_baixa,"
                            " meio_pagamento, idempotency_key, created_by) VALUES (?, ?, 3, 100, '2026-08-11', 'pix', 'app', 1)",
                            (BIZ, gerada))
        self.oi.con.commit()
        self.delphi.tabela("FINANCEIRO", COLS, [linha(5, 100)])
        self.assertIn("com pagamento ativo, não canceladas: 1", self.rodar("--cancelar-mensalidade-gerada"))
        self.assertEqual(self.campos("rb-auto-1-2026-08", "status"), [("aberto",)])

    def test_sem_a_opcao_a_gerada_fica_e_sem_banco_a_opcao_e_recusada(self):
        self.titulo("rb-auto-1-2026-08", 100)
        self.delphi.tabela("FINANCEIRO", COLS, [linha(5, 100)])
        self.assertNotIn("geradas à frente", self.rodar())
        self.assertEqual(self.soma_viva(), (2, 200))  # o defeito: a mesma mensalidade duas vezes
        self.rodar("--cancelar-mensalidade-gerada", "--skip-baixas", codigo=2)


if __name__ == "__main__":
    unittest.main()
