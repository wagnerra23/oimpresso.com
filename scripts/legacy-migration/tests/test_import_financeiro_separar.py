"""import-financeiro.py --separar-colisao --gravar-separacao: ponta a ponta com bancos de mentira (tenant 98).

A carga antiga gravou legacy_id = CODIGO e juntou linhas diferentes do Delphi num título só (Martinho,
2026-12-18: 4.464 linhas em 17 títulos). A separação devolve cada linha ao seu título, leva cada baixa
para a linha que ela paga, e a receber em aberto até 2016 entra quitado por uma baixa de perda
(decisão [W] 2026-12-18). Tudo numa transação, que só faz commit se a conferência bater.
"""
import ast
import hashlib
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
ENUM_NOVO = "enum('dinheiro','pix','boleto','transferencia','outro','retencao','perda')"
ENUM_VELHO = "enum('dinheiro','pix','boleto','transferencia','outro','retencao')"
PEDIDO_LONGO = "1234567890123456789012-1"
PK_LONGA = f"1-{PEDIDO_LONGO}-12"


def linha(codigo, pedido, valor, venc, pago=None, tipo="A RECEBER", status="ATIVO", emissao=None):
    return (codigo, pedido, 1, tipo, status, "S", valor, emissao or venc, venc, pago, None)


# Grupo 7: perda (A), paga sem baixa (B), dona a pagar (C), cancelada que levou a baixa antiga (D, removida).
# Grupo 8: dona a receber em aberto de 2016 (perda) e uma emitida em 2016 que vence em 2017 (segue em aberto).
# Grupo 10: o título antigo tem dados que NÃO são os da dona (tipo, status, valor, vencimento) e a baixa
#           pendurada é da outra linha (muda de título).
# Grupo 11: duas linhas pagas no mesmo dia e valor; a baixa antiga fica na dona, a outra ganha baixa nova.
# Grupo 12: bordas — perda de 29/02, centavos, PK longa (chave da perda vira hash de 36 caracteres).
DELPHI = [
    linha(7, "0", 30, "2013-03-10"),
    linha(7, "20-1", 70, "2014-05-01", pago="2014-05-30"),
    linha(7, "22-1", 40, "2015-01-05", pago="2015-01-10", tipo="A PAGAR"),
    linha(7, "23-1", 55, "2015-01-20", pago="2015-02-01", status="INATIVO CANCELADA"),
    linha(8, "30-1", 10, "2016-12-31"),
    linha(8, "31-1", 80, "2017-01-02", emissao="2016-11-01"),
    linha(9, "40-1", 15, "2016-06-01"),
    linha(10, "50-1", 100, "2020-02-10", pago="2020-03-01"),
    linha(10, "51-1", 25, "2021-04-10"),
    linha(11, "60-1", 20, "2018-05-01", pago="2018-05-05"),
    linha(11, "61-1", 20, "2018-05-01", pago="2018-05-05"),
    linha(12, "70-1", 33.33, "2016-02-29"),
    linha(12, PEDIDO_LONGO, 0.01, "2015-07-15"),
]

DEPOIS = {  # legacy_id: (tipo, status, valor_total, valor_aberto, vencimento)
    "1-0-7": ("receber", "quitado", 30, 0, "2013-03-10"),       # perda
    "1-20-1-7": ("receber", "quitado", 70, 0, "2014-05-01"),
    "1-22-1-7": ("pagar", "quitado", 40, 0, "2015-01-05"),      # dona do título antigo
    "1-23-1-7": ("receber", "cancelado", 55, 0, "2015-01-20"),
    "1-30-1-8": ("receber", "quitado", 10, 0, "2016-12-31"),    # dona do 8, 2016: perda
    "1-31-1-8": ("receber", "aberto", 80, 80, "2017-01-02"),    # vence em 2017: segue em aberto
    "1-40-1-9": ("receber", "aberto", 15, 15, "2016-06-01"),    # fora dos grupos: intocado
    "1-50-1-10": ("receber", "quitado", 100, 0, "2020-02-10"),  # ganhou a baixa do título antigo
    "1-51-1-10": ("receber", "aberto", 25, 25, "2021-04-10"),   # dona: os dados antigos foram trocados
    "1-60-1-11": ("receber", "quitado", 20, 0, "2018-05-01"),
    "1-61-1-11": ("receber", "quitado", 20, 0, "2018-05-01"),
    "1-70-1-12": ("receber", "quitado", 33.33, 0, "2016-02-29"),
    PK_LONGA: ("receber", "quitado", 0.01, 0, "2015-07-15"),
}
HASH_LONGA = "perda-98-h" + hashlib.sha1(PK_LONGA.encode()).hexdigest()[:26]
BAIXAS_DEPOIS = [  # (legacy_id, meio, valor, data, conta, idempotency_key)
    ("1-0-7", "perda", 30, "2014-03-10", None, "perda-98-1-0-7"),
    (PK_LONGA, "perda", 0.01, "2016-07-15", None, HASH_LONGA),
    ("1-20-1-7", "outro", 70, "2014-05-30", 3, "leg-98-1-20-1-7"),
    ("1-22-1-7", "outro", 40, "2015-01-10", 3, "leg-98-1-22-1-7"),
    ("1-30-1-8", "perda", 10, "2017-12-31", None, "perda-98-1-30-1-8"),
    ("1-50-1-10", "outro", 100, "2020-03-01", 3, "leg-98-1-50-1-10"),
    ("1-60-1-11", "outro", 20, "2018-05-05", 3, "leg-98-1-60-1-11"),
    ("1-61-1-11", "outro", 20, "2018-05-05", 3, "leg-98-1-61-1-11"),
    ("1-70-1-12", "perda", 33.33, "2017-02-28", None, "perda-98-1-70-1-12"),
]
PLANO = {"grupos": 5, "indeterminados": 0, "baixas_mantidas": 1, "baixas_movidas": 1, "baixas_removidas": 1,
         "titulos_novos": 4, "baixas_novas": 3, "fora": 3, "perdas": 4}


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
        # O ENUM do banco, lido pelo importador antes de gravar: por padrão a migration do 'perda' já rodou.
        self.oi.con.create_function("DATABASE", 0, lambda: "oimpresso")
        self.oi.con.execute("ATTACH DATABASE ':memory:' AS information_schema")
        self.oi.con.execute("CREATE TABLE information_schema.COLUMNS (TABLE_SCHEMA, TABLE_NAME, COLUMN_NAME, COLUMN_TYPE)")
        self.oi.con.execute("INSERT INTO information_schema.COLUMNS VALUES "
                            "('oimpresso', 'fin_titulo_baixas', 'meio_pagamento', ?)", (ENUM_NOVO,))
        # Carga antiga (legacy_id = CODIGO): cada título carrega os dados de uma linha e baixas de outras.
        t7 = self.titulo_antigo("7", "pagar", "quitado", 40, 0, "2015-01-05", "22-1")
        self.baixa(t7, 55, "2015-02-01", f"leg-{BIZ}-7")                 # paga a cancelada 23-1
        self.titulo_antigo("8", "receber", "aberto", 10, 10, "2016-12-31", "30-1")
        self.titulo_antigo("1-40-1-9", "receber", "aberto", 15, 15, "2016-06-01", "40-1")
        t10 = self.titulo_antigo("10", "pagar", "quitado", 99, 0, "2019-01-01", "51-1")
        self.baixa(t10, 100, "2020-03-01", f"leg-{BIZ}-10")              # paga a 50-1
        t11 = self.titulo_antigo("11", "receber", "quitado", 20, 0, "2018-05-01", "61-1")
        self.baixa_mantida = self.baixa(t11, 20, "2018-05-05", f"leg-{BIZ}-11")  # casa com 60-1 e 61-1
        self.titulo_antigo("12", "receber", "aberto", 33.33, 33.33, "2016-02-29", "70-1")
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

    def baixa(self, titulo_id, valor, dia, chave, biz=BIZ, meio="outro"):
        return self.oi.con.execute(
            "INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, data_baixa,"
            " meio_pagamento, idempotency_key, created_by) VALUES (?, ?, 3, ?, ?, ?, ?, 1)",
            (biz, titulo_id, valor, dia, meio, chave)).lastrowid

    def rodar(self, *extra, esperado=0, target="local"):
        codigo, saida = rodar("import-financeiro.py", self.delphi, self.oi, "--alias", "x", "--target-business",
                              str(BIZ), "--target", target, "--output-dir", self.dir.name, *extra)
        self.assertEqual(codigo, esperado, saida)
        return saida

    def gravar(self, *extra, esperado=0, target="local"):
        return self.rodar("--separar-colisao", "--gravar-separacao", "--confirm", *extra,
                          esperado=esperado, target=target)

    def titulos(self, biz=BIZ):
        return {r[0]: r[1:] for r in self.oi.ver(
            "SELECT legacy_id, tipo, status, valor_total, valor_aberto, vencimento FROM fin_titulos"
            f" WHERE business_id={biz}")}

    def baixas(self, biz=BIZ):
        return sorted(self.oi.ver(
            "SELECT t.legacy_id, b.meio_pagamento, b.valor_baixa, b.data_baixa, b.conta_bancaria_id, b.idempotency_key"
            f" FROM fin_titulo_baixas b JOIN fin_titulos t ON t.id = b.titulo_id WHERE b.business_id={biz}"))

    def estado(self):
        return self.titulos(), self.baixas(), self.titulos(OUTRA), self.baixas(OUTRA)

    @staticmethod
    def plano_impresso(saida):
        texto = saida.split("[separar] ", 1)[1].split("\n", 1)[0]
        tot = ast.literal_eval(texto)
        return {k: tot.get(k, 0) for k in PLANO}

    # --- o caminho feliz, de ponta a ponta -------------------------------------------------------

    def test_separa_os_grupos_leva_cada_baixa_ao_seu_titulo_e_lanca_a_perda(self):
        outra_antes = (self.titulos(OUTRA), self.baixas(OUTRA))
        saida = self.gravar()
        self.assertEqual(self.plano_impresso(saida), PLANO)
        self.assertIn("linha a linha e agregado conferem: COMMIT", saida)
        self.assertEqual(self.titulos(), DEPOIS)
        self.assertEqual(self.baixas(), BAIXAS_DEPOIS)
        # Os títulos antigos viraram os das donas (nenhum ficou com a chave antiga, nenhum duplicou).
        self.assertEqual(self.oi.ver(f"SELECT COUNT(*) FROM fin_titulos WHERE business_id={BIZ}"
                                     " AND legacy_id IN ('7','8','10','11','12')"), [(0,)])
        # A baixa antiga do grupo 11 casava com as duas linhas: ficou na dona (mesmo id), não mudou de título.
        self.assertEqual(self.oi.ver(f"SELECT t.legacy_id FROM fin_titulo_baixas b JOIN fin_titulos t"
                                     f" ON t.id = b.titulo_id WHERE b.id={self.baixa_mantida}"), [("1-61-1-11",)])
        # A perda explica de onde veio, e a chave longa coube nos 36 caracteres.
        self.assertEqual(self.oi.ver("SELECT observacoes FROM fin_titulo_baixas WHERE idempotency_key='perda-98-1-0-7'"),
                         [("Perda: a receber de 2013 sem pagamento no Delphi (decisão [W] 2026-12-18) PK=1-0-7",)])
        self.assertEqual(len(HASH_LONGA), 36)
        self.assertEqual((self.titulos(OUTRA), self.baixas(OUTRA)), outra_antes)

    def test_rodar_de_novo_nao_muda_nada_e_a_carga_normal_nao_reabre_a_perda(self):
        self.gravar()
        depois = self.estado()
        saida = self.gravar()
        self.assertEqual(self.plano_impresso(saida)["grupos"], 0)
        self.assertEqual(self.estado(), depois)
        saida = self.rodar()  # re-run da carga normal da empresa inteira
        self.assertIn("preservados_perda  : 4", saida)
        self.assertEqual(self.estado(), depois)

    def test_perda_de_outra_empresa_nao_protege_titulo_desta(self):
        # A empresa 99 tem uma baixa de perda apontando para o id de um título da 98 (o caso adversário
        # do filtro por empresa). A carga normal da 98 tem de reabrir esse título como está no Delphi.
        tid = self.oi.ver(f"SELECT id FROM fin_titulos WHERE business_id={BIZ} AND legacy_id='1-40-1-9'")[0][0]
        self.oi.con.execute(f"UPDATE fin_titulos SET status='quitado', valor_aberto=0 WHERE id={tid}")
        self.baixa(tid, 15, "2017-06-01", "perda-99-x", biz=OUTRA, meio="perda")
        self.oi.con.commit()
        self.rodar()
        self.assertEqual(self.titulos()["1-40-1-9"], ("receber", "aberto", 15, 15, "2016-06-01"))

    def test_data_da_perda_fixa(self):
        self.gravar("--data-perda", "2026-12-31")
        self.assertEqual(sorted(b[3] for b in self.baixas() if b[1] == "perda"), ["2026-12-31"] * 4)

    # --- sem gravar -------------------------------------------------------------------------------

    def test_simulacao_e_ensaio_nao_deixam_nada_gravado(self):
        antes = self.estado()
        saida = self.rodar("--separar-colisao")
        self.assertEqual(self.plano_impresso(saida), PLANO)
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

    # --- recusas: nada gravado, saída 3 -----------------------------------------------------------

    def test_enum_sem_perda_nao_grava(self):
        self.oi.con.execute("UPDATE information_schema.COLUMNS SET COLUMN_TYPE=?", (ENUM_VELHO,))
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn("não aceita 'perda'", saida)
        self.assertEqual(self.estado(), antes)

    def test_enum_ilegivel_barra_producao_e_libera_banco_local(self):
        self.oi.con.execute("DELETE FROM information_schema.COLUMNS WHERE TABLE_NAME='fin_titulo_baixas'")
        antes = self.estado()
        self.gravar(esperado=3, target="prod")
        self.assertEqual(self.estado(), antes)
        self.gravar(target="local")
        self.assertEqual(self.titulos(), DEPOIS)

    def test_grupo_indeterminado_nao_grava_nenhum_grupo(self):
        t8 = self.oi.ver(f"SELECT id FROM fin_titulos WHERE business_id={BIZ} AND legacy_id='8'")[0][0]
        self.baixa(t8, 999, "2010-01-01", f"leg-{BIZ}-8")  # não casa com nenhuma linha paga
        self.oi.con.commit()
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn("CODIGO      8: indeterminado", saida)
        self.assertEqual(self.estado(), antes)

    def test_conferencia_divergente_desfaz_tudo(self):
        # Defeito injetado no banco: toda baixa de perda grava 1 centavo a menos.
        self.oi.con.execute("CREATE TRIGGER defeito AFTER INSERT ON fin_titulo_baixas WHEN NEW.meio_pagamento='perda'"
                            " BEGIN UPDATE fin_titulo_baixas SET valor_baixa = valor_baixa - 0.01 WHERE id = NEW.id; END")
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn("[conferência] ROLLBACK", saida)
        self.assertIn("1-0-7: perda", saida)
        self.assertEqual(self.estado(), antes)

    # --- a conferência, direto ----------------------------------------------------------------------

    def test_conferencia_acusa_cada_campo_e_o_agregado(self):
        mod = carregar()
        self.gravar()
        ricos = {"7": {pk: {"linha": l} for pk, l in resumo_delphi().items() if pk.endswith("-7")}}
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], [])
        sql = (f"UPDATE fin_titulos SET tipo='pagar' WHERE business_id={BIZ} AND legacy_id='1-20-1-7'",
               f"UPDATE fin_titulos SET valor_total=56 WHERE business_id={BIZ} AND legacy_id='1-23-1-7'",
               f"UPDATE fin_titulos SET vencimento='2013-03-11' WHERE business_id={BIZ} AND legacy_id='1-0-7'",
               f"UPDATE fin_titulos SET valor_aberto=1 WHERE business_id={BIZ} AND legacy_id='1-22-1-7'")
        for s in sql:
            self.oi.con.execute(s)
        divergencias, agregados = mod.conferir_separacao(self.oi, BIZ, ricos)
        for d in ("1-20-1-7: tipo", "1-23-1-7: valor", "1-0-7: vencimento", "1-22-1-7: aberto",
                  "agregado valor", "agregado aberto"):
            self.assertIn(d, divergencias)
        self.assertEqual(agregados["mysql"]["valor"] - agregados["delphi"]["valor"], 1)

    def test_conferencia_acusa_titulo_a_mais_e_baixa_no_titulo_errado(self):
        mod = carregar()
        self.gravar()
        ricos = {"7": {pk: {"linha": l} for pk, l in resumo_delphi().items() if pk.endswith("-7")}}
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET titulo_id = (SELECT id FROM fin_titulos WHERE business_id={BIZ}"
                            f" AND legacy_id='1-0-7') WHERE idempotency_key='leg-{BIZ}-1-20-1-7'")
        self.titulo_antigo("1-23-1-7", "receber", "cancelado", 55, 0, "2015-01-20", "23-1")
        divergencias, _ = mod.conferir_separacao(self.oi, BIZ, ricos)
        for d in ("1-0-7: pago", "1-20-1-7: pago", "1-23-1-7: 2 títulos", "agregado titulos", "agregado valor"):
            self.assertIn(d, divergencias)

    def test_leitura_do_enum(self):
        mod = carregar()
        self.assertIs(mod.meio_perda_liberado(self.oi), True)
        self.oi.con.execute("UPDATE information_schema.COLUMNS SET COLUMN_TYPE=?", (ENUM_VELHO,))
        self.assertIs(mod.meio_perda_liberado(self.oi), False)
        self.oi.con.execute("DELETE FROM information_schema.COLUMNS")
        self.assertIsNone(mod.meio_perda_liberado(self.oi))
        self.oi.con.commit()
        self.oi.con.execute("DETACH DATABASE information_schema")
        self.assertIsNone(mod.meio_perda_liberado(self.oi))  # erro de leitura vira "não sei", nunca "pode"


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
    """O resumo de cada linha (o mesmo formato que o importador passa ao plano), montado à parte."""
    tipos = {"A RECEBER": "receber", "A PAGAR": "pagar"}
    saida = {}
    for cod, ped, emp, tipo, status, _ativo, valor, _emissao, venc, pago, _p in DELPHI:
        st = "cancelado" if status.startswith("INATIVO") else ("quitado" if pago else "aberto")
        saida[f"{emp}-{ped}-{cod}"] = {"pk": f"{emp}-{ped}-{cod}", "pedido": ped, "tipo": tipos[tipo],
                                       "status": st, "valor": float(valor), "vencimento": date.fromisoformat(venc),
                                       "datapagto": date.fromisoformat(pago) if pago else None}
    return saida


if __name__ == "__main__":
    unittest.main()
