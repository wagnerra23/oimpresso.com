"""import-financeiro.py --separar-colisao --gravar-separacao: ponta a ponta com bancos de mentira (tenant 98).

A carga antiga gravou legacy_id = CODIGO e juntou linhas diferentes do Delphi num título só (Martinho,
2026-12-18: 4.464 linhas em 17 títulos). A separação devolve cada linha ao seu título, leva cada baixa
para a linha que ela paga, e a receber em aberto até 2016 entra quitado por uma baixa de perda
(decisão [W] 2026-12-18). Tudo numa transação, que só faz commit se a conferência bater.
"""
import importlib.util
import json
import sqlite3
import sys
import tempfile
import unittest
from datetime import date
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import PASTA, Banco, colunas_mysql, rodar  # noqa: E402

BIZ = 98
OUTRA = 99
COLS = ["CODIGO", "CODPEDIDO", "CODEMPRESA", "TIPO", "STATUS", "ATIVO", "VALOR", "EMISSAO DATE", "VENCTO DATE",
        "DATAPAGTO DATE", "PESSOA_RESPONSAVEL_CODIGO"]


def linha(codigo, pedido, valor, venc, pago=None, tipo="A RECEBER", status="ATIVO"):
    return (codigo, pedido, 1, tipo, status, "S", valor, venc, venc, pago, None)


# Grupo 7: perda (A), paga sem baixa (B), dona a pagar (C), cancelada que tinha a baixa antiga (D).
# Grupo 8: dona a receber em aberto de 2016 (vira perda) e uma de 2017 (fica em aberto).
# Grupo 10: dona em aberto de 2021 com a baixa da outra linha pendurada (a baixa muda de título).
DELPHI = [
    linha(7, "0", 30, "2013-03-10"),
    linha(7, "20-1", 70, "2014-05-01", pago="2014-05-30"),
    linha(7, "22-1", 40, "2015-01-05", pago="2015-01-10", tipo="A PAGAR"),
    linha(7, "23-1", 55, "2015-01-20", pago="2015-02-01", status="INATIVO CANCELADA"),
    linha(8, "30-1", 10, "2016-12-31"),
    linha(8, "31-1", 12, "2017-01-02"),
    linha(9, "40-1", 15, "2016-06-01"),
    linha(10, "50-1", 100, "2020-02-10", pago="2020-03-01"),
    linha(10, "51-1", 25, "2021-04-10"),
]


class SepararColisao(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.con = sqlite3.connect(":memory:", detect_types=sqlite3.PARSE_DECLTYPES)
        self.delphi.tabela("PESSOAS", ["CODIGO", "CNPJCPF"])
        self.delphi.tabela("RDB$RELATIONS", ["RDB$RELATION_NAME"])
        self.delphi.tabela("FINANCEIRO", COLS, DELPHI)
        self.oi = Banco(mysql=True)
        self.oi.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no"])
        self.oi.tabela("contacts", ["id INTEGER PRIMARY KEY", "business_id", "legacy_id"])
        self.oi.tabela("accounts_legacy_map", ["business_id", "legacy_source", "legacy_id", "account_id"])
        self.oi.tabela("fin_contas_bancarias", ["id INTEGER PRIMARY KEY", "business_id"], [(3, BIZ)])
        self.oi.tabela("fin_titulos", colunas_mysql("fin_titulos"))
        self.oi.tabela("fin_titulo_baixas", colunas_mysql("fin_titulo_baixas"))
        # Carga antiga: o título 7 carrega os dados da linha 22-1 (a pagar) e a baixa da cancelada 23-1;
        # o título 8 carrega a linha 30-1; o 9 já foi migrado com a chave nova.
        t7 = self.titulo_antigo("7", "pagar", "quitado", 40, 0, "2015-01-05", "22-1")
        self.baixa(t7, 55, "2015-02-01", f"leg-{BIZ}-7")
        self.titulo_antigo("8", "receber", "aberto", 10, 10, "2016-12-31", "30-1")
        self.titulo_antigo("1-40-1-9", "receber", "aberto", 15, 15, "2016-06-01", "40-1")
        t10 = self.titulo_antigo("10", "receber", "aberto", 25, 25, "2021-04-10", "51-1")
        self.baixa(t10, 100, "2020-03-01", f"leg-{BIZ}-10")
        # Outra empresa com a mesma chave antiga: não pode ser tocada.
        t99 = self.titulo_antigo("7", "receber", "aberto", 70, 70, "2014-05-01", "20-1", biz=OUTRA)
        self.baixa(t99, 70, "2014-05-30", f"leg-{OUTRA}-7", biz=OUTRA)
        self.oi.con.commit()

    def tearDown(self):
        self.dir.cleanup()

    def titulo_antigo(self, legacy_id, tipo, status, valor, aberto, venc, pedido, biz=BIZ):
        return self.oi.con.execute(
            "INSERT INTO fin_titulos (business_id, numero, tipo, status, cliente_descricao, valor_total, valor_aberto,"
            " emissao, vencimento, competencia_mes, origem, legacy_id, metadata, created_by, created_at, updated_at)"
            " VALUES (?, ?, ?, ?, 'x', ?, ?, ?, ?, '2015-01', 'manual', ?, ?, 1, '2026-05-14', '2026-05-14')",
            (biz, f"LEG-{legacy_id}", tipo, status, valor, aberto, venc, venc, legacy_id,
             json.dumps({"delphi_codpedido": pedido}))).lastrowid

    def baixa(self, titulo_id, valor, dia, chave, biz=BIZ):
        self.oi.con.execute(
            "INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, data_baixa,"
            " meio_pagamento, idempotency_key, created_by) VALUES (?, ?, 3, ?, ?, 'outro', ?, 1)",
            (biz, titulo_id, valor, dia, chave))

    def rodar(self, *extra, esperado=0):
        codigo, saida = rodar("import-financeiro.py", self.delphi, self.oi, "--alias", "x", "--target-business",
                              str(BIZ), "--target", "local", "--output-dir", self.dir.name, *extra)
        self.assertEqual(codigo, esperado, saida)
        return saida

    def gravar(self, *extra):
        return self.rodar("--separar-colisao", "--gravar-separacao", "--confirm", *extra)

    def titulos(self, biz=BIZ):
        return {r[0]: r[1:] for r in self.oi.ver(
            f"SELECT legacy_id, tipo, status, valor_total, valor_aberto FROM fin_titulos WHERE business_id={biz}")}

    def baixas(self, biz=BIZ):
        return sorted(self.oi.ver(
            "SELECT t.legacy_id, b.meio_pagamento, b.valor_baixa, b.data_baixa, b.conta_bancaria_id, b.idempotency_key"
            f" FROM fin_titulo_baixas b JOIN fin_titulos t ON t.id = b.titulo_id WHERE b.business_id={biz}"))

    def estado(self):
        return self.titulos(), self.baixas(), self.titulos(OUTRA), self.baixas(OUTRA)

    # --- o caminho feliz, de ponta a ponta -------------------------------------------------------

    def test_separa_os_grupos_leva_cada_baixa_ao_seu_titulo_e_lanca_a_perda(self):
        outra_antes = (self.titulos(OUTRA), self.baixas(OUTRA))
        saida = self.gravar()
        self.assertIn("linha a linha e agregado conferem: COMMIT", saida)
        self.assertEqual(self.titulos(), {
            "1-0-7": ("receber", "quitado", 30, 0),      # perda
            "1-20-1-7": ("receber", "quitado", 70, 0),
            "1-22-1-7": ("pagar", "quitado", 40, 0),     # dona do título antigo
            "1-23-1-7": ("receber", "cancelado", 55, 0),
            "1-30-1-8": ("receber", "quitado", 10, 0),   # dona do 8, 2016: perda
            "1-31-1-8": ("receber", "aberto", 12, 12),   # 2017: fora da decisão, segue em aberto
            "1-40-1-9": ("receber", "aberto", 15, 15),   # fora dos grupos: intocado
            "1-50-1-10": ("receber", "quitado", 100, 0),  # ganhou a baixa que estava no título antigo
            "1-51-1-10": ("receber", "aberto", 25, 25),   # dona do 10, 2021: segue em aberto
        })
        self.assertEqual(self.baixas(), [
            ("1-0-7", "perda", 30, "2014-03-10", None, f"perda-{BIZ}-1-0-7"),
            ("1-20-1-7", "outro", 70, "2014-05-30", 3, f"leg-{BIZ}-1-20-1-7"),
            ("1-22-1-7", "outro", 40, "2015-01-10", 3, f"leg-{BIZ}-1-22-1-7"),
            ("1-30-1-8", "perda", 10, "2017-12-31", None, f"perda-{BIZ}-1-30-1-8"),
            ("1-50-1-10", "outro", 100, "2020-03-01", 3, f"leg-{BIZ}-1-50-1-10"),
        ])
        # A baixa antiga pagava a linha cancelada: saiu. O título antigo virou o da dona, sem duplicar.
        self.assertEqual(self.oi.ver(f"SELECT COUNT(*) FROM fin_titulos WHERE business_id={BIZ} AND legacy_id IN ('7','8','10')"),
                         [(0,)])
        self.assertEqual((self.titulos(OUTRA), self.baixas(OUTRA)), outra_antes)

    def test_rodar_de_novo_nao_muda_nada_e_a_carga_normal_nao_reabre_a_perda(self):
        self.gravar()
        depois = self.estado()
        saida = self.gravar()
        self.assertIn("[separar] {'grupos': 0", saida)
        self.assertEqual(self.estado(), depois)
        saida = self.rodar()  # re-run da carga normal da empresa inteira
        self.assertIn("preservados_perda", saida)
        self.assertEqual(self.estado(), depois)

    def test_data_da_perda_fixa(self):
        self.gravar("--data-perda", "2026-12-31")
        perdas = [b for b in self.baixas() if b[1] == "perda"]
        self.assertEqual([b[3] for b in perdas], ["2026-12-31", "2026-12-31"])

    # --- sem gravar -------------------------------------------------------------------------------

    def test_simulacao_e_ensaio_nao_deixam_nada_gravado(self):
        antes = self.estado()
        saida = self.rodar("--separar-colisao")
        self.assertIn("'perdas': 2", saida)
        self.assertEqual(self.estado(), antes)
        saida = self.rodar("--separar-colisao", "--ensaio")
        self.assertIn("[ensaio] ROLLBACK (nada ficou gravado) · divergências []", saida)
        self.assertEqual(self.estado(), antes)

    def test_flags_que_nao_combinam_param_antes_de_ler(self):
        for extra in (["--separar-colisao", "--confirm"],                  # gravar sem pedir
                      ["--separar-colisao", "--gravar-separacao"],         # pedir sem --confirm
                      ["--gravar-separacao", "--confirm"],                 # sem --separar-colisao
                      ["--separar-colisao", "--ensaio", "--gravar-separacao", "--confirm"],
                      ["--separar-colisao", "--data-perda", "31/12/2026"]):
            self.rodar(*extra, esperado=2)

    # --- a conferência morde ----------------------------------------------------------------------

    def test_conferencia_divergente_desfaz_tudo(self):
        # Defeito injetado no banco: toda baixa de perda grava 1 centavo a menos.
        self.oi.con.execute("CREATE TRIGGER defeito AFTER INSERT ON fin_titulo_baixas WHEN NEW.meio_pagamento='perda'"
                            " BEGIN UPDATE fin_titulo_baixas SET valor_baixa = valor_baixa - 0.01 WHERE id = NEW.id; END")
        antes = self.estado()
        saida = self.gravar()
        self.assertIn("[conferência] ROLLBACK", saida)
        self.assertIn("1-0-7: perda", saida)
        self.assertEqual(self.estado(), antes)

    def test_conferencia_acusa_titulo_a_mais_e_baixa_movida_para_o_lugar_errado(self):
        mod = carregar()
        self.gravar()
        ricos = {"7": {pk: {"linha": l} for pk, l in resumo_delphi().items() if pk.endswith("-7")}}
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], [])
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET titulo_id = (SELECT id FROM fin_titulos WHERE business_id={BIZ}"
                            f" AND legacy_id='1-0-7') WHERE idempotency_key='leg-{BIZ}-1-20-1-7'")
        self.titulo_antigo("1-23-1-7", "receber", "cancelado", 55, 0, "2015-01-20", "23-1")
        divergencias, _ = mod.conferir_separacao(self.oi, BIZ, ricos)
        self.assertIn("1-0-7: pago", divergencias)
        self.assertIn("1-20-1-7: pago", divergencias)
        self.assertIn("1-23-1-7: 2 títulos", divergencias)
        self.assertIn("agregado titulos", divergencias)

    def test_sem_enum_de_perda_em_producao_nao_grava(self):
        mod = carregar()

        class Con:
            def __init__(self, linha):
                self.linha = linha

            def cursor(self):
                con = self

                class C:
                    def __enter__(self):
                        return self

                    def __exit__(self, *_):
                        return False

                    def execute(self, *_):
                        if con.linha == "erro":
                            raise RuntimeError("sem information_schema")

                    def fetchone(self):
                        return con.linha
                return C()

        enum_antigo = "enum('dinheiro','pix','outro','retencao')"
        self.assertIs(mod.meio_perda_liberado(Con({"COLUMN_TYPE": enum_antigo})), False)
        self.assertIs(mod.meio_perda_liberado(Con({"COLUMN_TYPE": enum_antigo[:-1] + ",'perda')"})), True)
        self.assertIsNone(mod.meio_perda_liberado(Con("erro")))
        self.assertIsNone(mod.meio_perda_liberado(Con(None)))


def carregar():
    spec = importlib.util.spec_from_file_location("import_financeiro_testado", PASTA / "import-financeiro.py")
    mod = importlib.util.module_from_spec(spec)
    sys.path.insert(0, str(PASTA))
    try:
        spec.loader.exec_module(mod)
    finally:
        sys.path.remove(str(PASTA))
    return mod


def resumo_delphi():
    """O resumo que o importador monta de cada linha (o mesmo que vai para o plano)."""
    mod = carregar()
    saida = {}
    for cod, ped, emp, tipo, status, _ativo, valor, venc, _v, pago, _p in DELPHI:
        st = mod.map_status(status, pago, mod.classify_status(status)[1])
        saida[f"{emp}-{ped}-{cod}"] = {"pk": f"{emp}-{ped}-{cod}", "pedido": ped, "tipo": mod.map_tipo(tipo),
                                       "status": st, "valor": float(valor), "vencimento": date.fromisoformat(venc),
                                       "datapagto": date.fromisoformat(pago) if pago else None}
    return saida


if __name__ == "__main__":
    unittest.main()
