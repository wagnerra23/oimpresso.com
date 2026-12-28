"""import-financeiro.py --separar-colisao --gravar-separacao: ponta a ponta com bancos de mentira (tenant 98).

A carga antiga gravou legacy_id = CODIGO e juntou linhas diferentes do Delphi num título só (Martinho,
2026-12-18: 4.464 linhas em 17 títulos). A separação devolve cada linha ao seu título, leva cada baixa
para a linha que ela paga, e a receber em aberto até 2016 entra quitado por uma baixa de perda
(decisão [W] 2026-12-18). Tudo numa transação, que só faz commit se a conferência bater.
"""
import ast
import hashlib
import importlib.util
import copy
import json
import re
import sqlite3
import sys
import tempfile
import types
import unittest
from unittest import mock
from datetime import date, datetime, time
from decimal import Decimal
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from falsos import PASTA, Banco, Cursor, colunas_mysql, rodar  # noqa: E402

BIZ = 98
OUTRA = 99
COLS = ["CODIGO", "CODPEDIDO", "CODEMPRESA", "TIPO", "STATUS", "ATIVO", "VALOR", "EMISSAO DATE", "VENCTO DATE",
        "DATAPAGTO DATE", "PESSOA_RESPONSAVEL_CODIGO", "JUROS", "DESCONTO"]
COLS_INSERT = "INSERT INTO FINANCEIRO (" + ", ".join(c.split()[0] for c in COLS[:11]) + ") VALUES"
ENUM_NOVO = "enum('dinheiro','pix','boleto','transferencia','outro','retencao','perda')"
ENUM_VELHO = "enum('dinheiro','pix','boleto','transferencia','outro','retencao')"
PEDIDO_LONGO = "1234567890123456789012-1"
PK_LONGA = f"1-{PEDIDO_LONGO}-12"
PK_36 = "1-12345678901234567890-1-12"            # "perda-98-" + PK = exatamente 36: não vira hash
PEDIDO_PAGO_LONGO = "9876543210987654321098765-1"
PK_PAGA_LONGA = f"1-{PEDIDO_PAGO_LONGO}-13"      # "leg-98-" + PK passa de 36: a baixa usa a chave em hash


def linha(codigo, pedido, valor, venc, pago=None, tipo="A RECEBER", status="ATIVO", emissao=None, juros=0, desconto=0):
    return (codigo, pedido, 1, tipo, status, "S", valor, emissao or venc, venc, pago, None, juros, desconto)


# Grupo 7: perda (A), paga sem baixa (B), dona a pagar (C), cancelada que levou a baixa antiga (D, removida).
# Grupo 8: dona a receber em aberto de 2016 (perda) e uma emitida em 2016 que vence em 2017 (segue em aberto).
# Grupo 10: o título antigo tem dados que NÃO são os da dona (tipo, status, valor, vencimento) e a baixa
#           pendurada é da outra linha (muda de título).
# Grupo 11: duas linhas pagas no mesmo dia e valor; a baixa antiga fica na dona, a outra ganha baixa nova.
# Grupo 12: bordas — perda de 29/02, centavos, PK longa (chave da perda vira hash) e PK no limite de 36.
# Grupo 13: duas linhas pagas com o mesmo valor em datas diferentes; a baixa antiga é da data da outra
#           linha (o casamento olha a data, não só o valor) e a PK dela é longa (chave da baixa em hash).
# No grupo 7 há também uma a pagar em aberto de 2014 (perda é só de a receber: entra em aberto) e uma
# cancelada sem pagamento (entra cancelada, com o valor em aberto como o importador sempre gravou).
DELPHI = [
    linha(7, "0", 30, "2013-03-10", emissao="2013-01-01"),
    linha(7, "20-1", 70, "2014-05-01", pago="2014-05-30", desconto=1),
    linha(7, "22-1", 40, "2015-01-05", pago="2015-01-10", tipo="A PAGAR"),
    linha(7, "23-1", 55, "2015-01-20", pago="2015-02-01", status="INATIVO CANCELADA"),
    linha(7, "24-1", 18, "2014-03-03", tipo="A PAGAR"),
    linha(7, "25-1", 12, "2015-03-03", status="INATIVO CANCELADA"),
    linha(7, "26-1", 9, "2015-04-04", pago="2015-04-04", status="INATIVO CANCELADA"),
    linha(8, "30-1", 10, "2016-12-31"),
    linha(8, "31-1", 80, "2017-01-02", emissao="2016-11-01"),
    linha(9, "40-1", 15, "2016-06-01"),
    linha(10, "50-1", 100, "2020-02-10", pago="2020-03-01"),
    linha(10, "51-1", 25, "2021-04-10"),
    linha(11, "60-1", 20, "2018-05-01", pago="2018-05-05"),
    linha(11, "61-1", 20, "2018-05-01", pago="2018-05-05"),
    linha(12, "70-1", 33.33, "2016-02-29"),
    linha(12, PEDIDO_LONGO, 0.01, "2015-07-15"),
    linha(12, "12345678901234567890-1", 5.55, "2014-08-08"),
    linha(13, "81-1", 20, "2019-01-01", pago="2019-01-10", juros=2.5),
    linha(13, PEDIDO_PAGO_LONGO, 20, "2019-01-01", pago="2019-02-10"),
]

DEPOIS = {  # legacy_id: (tipo, status, valor_total, valor_aberto, vencimento)
    "1-0-7": ("receber", "quitado", 30, 0, "2013-03-10"),       # perda
    "1-20-1-7": ("receber", "quitado", 70, 0, "2014-05-01"),
    "1-22-1-7": ("pagar", "quitado", 40, 0, "2015-01-05"),      # dona do título antigo
    "1-23-1-7": ("receber", "cancelado", 55, 0, "2015-01-20"),
    "1-24-1-7": ("pagar", "aberto", 18, 18, "2014-03-03"),     # a pagar em aberto até 2016: não é perda
    "1-25-1-7": ("receber", "cancelado", 12, 12, "2015-03-03"),
    "1-26-1-7": ("receber", "cancelado", 9, 0, "2015-04-04"),   # cancelada paga: sem baixa nova
    "1-30-1-8": ("receber", "quitado", 10, 0, "2016-12-31"),    # dona do 8, 2016: perda
    "1-31-1-8": ("receber", "aberto", 80, 80, "2017-01-02"),    # vence em 2017: segue em aberto
    "1-40-1-9": ("receber", "aberto", 15, 15, "2016-06-01"),    # fora dos grupos: intocado
    "1-50-1-10": ("receber", "quitado", 100, 0, "2020-02-10"),  # ganhou a baixa do título antigo
    "1-51-1-10": ("receber", "aberto", 25, 25, "2021-04-10"),   # dona: os dados antigos foram trocados
    "1-60-1-11": ("receber", "quitado", 20, 0, "2018-05-01"),
    "1-61-1-11": ("receber", "quitado", 20, 0, "2018-05-01"),
    "1-70-1-12": ("receber", "quitado", 33.33, 0, "2016-02-29"),
    PK_LONGA: ("receber", "quitado", 0.01, 0, "2015-07-15"),
    PK_36: ("receber", "quitado", 5.55, 0, "2014-08-08"),
    "1-81-1-13": ("receber", "quitado", 20, 0, "2019-01-01"),
    PK_PAGA_LONGA: ("receber", "quitado", 20, 0, "2019-01-01"),
}
HASH_LONGA = "perda-98-h" + hashlib.sha1(PK_LONGA.encode()).hexdigest()[:26]
HASH_PAGA = "leg-98-h" + hashlib.sha1(PK_PAGA_LONGA.encode()).hexdigest()[:28]
BAIXAS_DEPOIS = sorted([  # (legacy_id, meio, valor, data, conta, idempotency_key)
    ("1-0-7", "perda", 30, "2014-03-10", None, "perda-98-1-0-7"),
    (PK_LONGA, "perda", 0.01, "2016-07-15", None, HASH_LONGA),
    ("1-20-1-7", "outro", 70, "2014-05-30", 3, "leg-98-1-20-1-7"),
    ("1-22-1-7", "outro", 40, "2015-01-10", 3, "leg-98-1-22-1-7"),
    ("1-30-1-8", "perda", 10, "2017-12-31", None, "perda-98-1-30-1-8"),
    ("1-50-1-10", "outro", 100, "2020-03-01", 3, "leg-98-1-50-1-10"),
    ("1-60-1-11", "outro", 20, "2018-05-05", 3, "leg-98-1-60-1-11"),
    ("1-61-1-11", "outro", 20, "2018-05-05", 3, "leg-98-1-61-1-11"),
    ("1-70-1-12", "perda", 33.33, "2017-02-28", None, "perda-98-1-70-1-12"),
    (PK_36, "perda", 5.55, "2015-08-08", None, "perda-98-" + PK_36),
    ("1-81-1-13", "outro", 20, "2019-01-10", 3, "leg-98-1-81-1-13"),
    (PK_PAGA_LONGA, "outro", 20, "2019-02-10", 3, HASH_PAGA),
    # A linha 1-23-1-7 está cancelada no Delphi: a baixa que a pagava vai para o título dela e é estornada
    # (regra do Financeiro: estornar, nunca apagar). O estorno tem a data do dia em que a separação roda.
    ("1-23-1-7", "outro", 55, "2015-02-01", 3, "leg-98-1-23-1-7"),
    ("1-23-1-7", "outro", -55, date.today().isoformat(), None, "est-98-1-23-1-7"),
])
# O plano que o [W] aprova, contado à mão a partir das fixtures (valores e contagens).
PLANO = {"grupos": 6, "indeterminados": 0, "titulos_separados": 6, "baixas_mantidas": 1, "baixas_movidas": 2,
         "baixas_estornadas": 1, "titulos_novos": 8, "baixas_novas": 4, "fora": 4, "perdas": 5,
         "v_titulos_antes": 222.33, "v_titulos_depois": 148.33, "v_novos": 304.0, "v_baixas_novas": 150.0,
         "v_fora": 115.56, "v_movidas": 120.0, "v_perdas": 78.89,
         "dono_muda_valor": 1, "dono_muda_vencimento": 1, "dono_muda_status": 1, "dono_muda_tipo": 1}


def impressao_da_simulacao(delphi, oi, saida_dir, target, *extra, mysql=()) -> str:
    """Roda a simulação (só leitura) e devolve a impressão do plano que ela imprimiu."""
    _codigo, saida = rodar("import-financeiro.py", delphi, oi, "--alias", "x", "--target-business", str(BIZ),
                           "--target", target, "--output-dir", saida_dir, *mysql, "--separar-colisao", *extra)
    achou = re.search(r"\[plano\] impressão ([0-9a-f]{16})", saida)
    return achou.group(1) if achou else "sem-impressao"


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
        self.oi.tabela("fin_contas_bancarias", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at", "legacy_source", "legacy_id"], [(3, BIZ, None, None, None)])
        self.oi.tabela("fin_titulos", colunas_mysql("fin_titulos"))
        self.oi.tabela("activity_log", colunas_mysql("activity_log"))
        self.oi.tabela("fin_titulo_baixas", colunas_mysql("fin_titulo_baixas"))
        # As regras do MySQL que o importador não pode furar: chave da baixa única por empresa.
        self.oi.con.execute("CREATE UNIQUE INDEX uk_baixa_idempotency ON fin_titulo_baixas (business_id, idempotency_key)")
        for tabela, coluna, limite in (("fin_titulo_baixas", "idempotency_key", 36), ("fin_titulos", "legacy_id", 32)):
            for evento in ("INSERT", "UPDATE"):
                self.oi.con.execute(f"CREATE TRIGGER limite_{tabela}_{evento} BEFORE {evento} ON {tabela} "
                                    f"WHEN length(NEW.{coluna}) > {limite} BEGIN "
                                    f"SELECT RAISE(ABORT, '{coluna} maior que {limite}'); END")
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
        # A carga antiga deixou no 10 o cliente e a competência de outra linha: a dona não tem cliente.
        self.oi.con.execute(f"UPDATE fin_titulos SET cliente_id=555, competencia_mes='2015-01' WHERE id={t10}")
        self.baixa(t10, 100, "2020-03-01", f"leg-{BIZ}-10")              # paga a 50-1
        t11 = self.titulo_antigo("11", "receber", "quitado", 20, 0, "2018-05-01", "61-1")
        self.baixa_mantida = self.baixa(t11, 20, "2018-05-05", f"leg-{BIZ}-11")  # casa com 60-1 e 61-1
        self.titulo_antigo("12", "receber", "aberto", 33.33, 33.33, "2016-02-29", "70-1")
        t13 = self.titulo_antigo("13", "receber", "quitado", 20, 0, "2019-01-01", "81-1")
        self.baixa(t13, 20, "2019-02-10", f"leg-{BIZ}-13")              # paga a outra linha, não a dona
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

    MYSQL: tuple = ()  # o teste MariaDB aponta para o banco dele

    def impressao(self, *extra, target="local"):
        return impressao_da_simulacao(self.delphi, self.oi, self.dir.name, target, *extra, mysql=self.MYSQL)

    def gravar(self, *extra, esperado=0, target="local", plano=None):
        # Como em produção: a simulação imprime a impressão do plano, e a gravação leva essa impressão.
        if plano is None:
            plano = self.impressao(*extra, target=target)
        return self.rodar("--separar-colisao", "--gravar-separacao", "--confirm", "--plano-aprovado", plano,
                          *extra, esperado=esperado, target=target)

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
        return {k: round(v, 2) if isinstance(v, float) else v for k, v in tot.items()}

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
                                     " AND legacy_id IN ('7','8','10','11','12','13')"), [(0,)])
        # A baixa antiga do grupo 11 casava com as duas linhas: ficou na dona (mesmo id), não mudou de título.
        self.assertEqual(self.oi.ver(f"SELECT t.legacy_id FROM fin_titulo_baixas b JOIN fin_titulos t"
                                     f" ON t.id = b.titulo_id WHERE b.id={self.baixa_mantida}"), [("1-61-1-11",)])
        # A perda explica de onde veio, e a chave longa coube nos 36 caracteres.
        self.assertEqual(self.oi.ver("SELECT observacoes FROM fin_titulo_baixas WHERE idempotency_key='perda-98-1-0-7'"),
                         [("Perda: a receber de 2013 sem pagamento no Delphi (decisão [W] 2026-12-18) PK=1-0-7",)])
        self.assertEqual((len(HASH_LONGA), len(HASH_PAGA), len("perda-98-" + PK_36)), (36, 36, 36))
        self.assertLessEqual(max(len(k) for k in self.titulos()), 32)  # fin_titulos.legacy_id varchar(32)
        self.assertEqual(self.oi.ver(f"SELECT cliente_id, competencia_mes, emissao FROM fin_titulos WHERE business_id={BIZ}"
                                     " AND legacy_id IN ('1-51-1-10', '1-0-7') ORDER BY legacy_id"),
                         [(None, "2013-03", "2013-01-01"), (None, "2021-04", "2021-04-10")])
        self.assertIn("CODIGO     10: título fica com 1-51-1-10 (muda: valor, vencimento, status, tipo) · baixas "
                      "manter 0 mover 1 estornar 0 · inserir 1 títulos e 0 baixas · fora do grupo, inseridos à parte (perda ou em aberto) 0", saida)
        self.assertEqual((self.titulos(OUTRA), self.baixas(OUTRA)), outra_antes)

    def test_juros_desconto_e_autor_das_baixas_novas(self):
        self.gravar("--created-by", "7")
        self.assertEqual(self.oi.ver(f"SELECT t.legacy_id, b.juros, b.desconto, b.created_by FROM fin_titulo_baixas b"
                                     f" JOIN fin_titulos t ON t.id = b.titulo_id WHERE b.business_id={BIZ}"
                                     " AND t.legacy_id IN ('1-20-1-7', '1-81-1-13', '1-0-7') ORDER BY t.legacy_id"),
                         [("1-0-7", 0, 0, 7), ("1-20-1-7", 0, 1, 7), ("1-81-1-13", 2.5, 0, 7)])
        self.assertEqual(self.oi.ver(f"SELECT DISTINCT created_by FROM fin_titulos WHERE business_id={BIZ}"
                                     " AND legacy_id IN ('1-20-1-7', '1-23-1-7')"), [(7,)])

    def test_tipos_que_o_firebird_devolve_de_verdade(self):
        # Decimal no VALOR, data de pagamento com hora e CODPEDIDO CHAR com espaços à direita.
        self.delphi.cursor = lambda *_: CursorTiposReais(self.delphi.con, self.delphi.traduz, False)
        # A carga antiga guardou o CODPEDIDO cru, com os espaços do CHAR, no metadata do título.
        self.oi.con.execute(f"UPDATE fin_titulos SET metadata='{{\"delphi_codpedido\": \"22-1      \"}}'"
                            f" WHERE business_id={BIZ} AND legacy_id='7'")
        saida = self.gravar()
        self.assertIn("linha a linha e agregado conferem: COMMIT", saida)
        self.assertEqual(self.titulos(), DEPOIS)
        self.assertEqual(self.baixas(), BAIXAS_DEPOIS)

    def test_uma_divergencia_sozinha_tambem_desfaz(self):
        # Só o vencimento de uma linha sai errado: 1 divergência, nenhum agregado muda.
        self.oi.con.execute("CREATE TRIGGER defeito AFTER INSERT ON fin_titulos WHEN NEW.legacy_id='1-20-1-7' BEGIN"
                            " UPDATE fin_titulos SET vencimento='2014-05-02' WHERE id=NEW.id; END")
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn("ROLLBACK — primeiras: ['1-20-1-7: vencimento cru', '1-20-1-7: vencimento']", saida)
        self.assertEqual(self.estado(), antes)
        self.rodar("--separar-colisao", "--ensaio", esperado=3)
        self.assertEqual(self.estado(), antes)

    def test_empresa_sem_conta_bancaria_nao_grava(self):
        self.oi.con.execute("UPDATE fin_contas_bancarias SET business_id=777")
        self.oi.con.commit()
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn("não tem conta bancária", saida)
        self.assertEqual(self.estado(), antes)
        self.rodar("--separar-colisao", "--ensaio", esperado=3)

    def test_carga_normal_sem_conta_da_empresa_nao_grava_e_skip_baixas_grava(self):
        # Antes caía na conta de reserva id=1, que pode ser de outra empresa (Tier 0).
        self.oi.con.execute("UPDATE fin_contas_bancarias SET business_id=777")
        self.oi.con.commit()
        antes = self.estado()
        saida = self.rodar(esperado=3)
        self.assertIn("não tem conta bancária", saida)
        self.assertIn("Nada gravado", saida)
        self.assertEqual(self.estado(), antes)
        # Sem baixas não há conta envolvida: a carga dos títulos roda (exit 0) e não cria baixa.
        saida = self.rodar("--skip-baixas")
        self.assertNotIn("não tem conta bancária", saida)
        self.assertEqual(self.baixas(), antes[1])
        self.assertEqual((self.titulos(OUTRA), self.baixas(OUTRA)), antes[2:])

    def test_rodar_de_novo_nao_muda_nada_e_a_carga_normal_nao_reabre_a_perda(self):
        self.gravar()
        depois = self.estado()
        saida = self.gravar()
        self.assertEqual(self.plano_impresso(saida)["grupos"], 0)
        self.assertEqual(self.plano_impresso(saida)["ja_separados"], 6)
        self.assertEqual(self.estado(), depois)
        saida = self.rodar()  # re-run da carga normal da empresa inteira
        self.assertIn("preservados_perda  : 5", saida)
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
        self.assertEqual(sorted(b[3] for b in self.baixas() if b[1] == "perda"), ["2026-12-31"] * 5)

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
                      ["--separar-colisao", "--data-perda", "31/12/2026"],
                      # recortar a leitura gravaria um grupo pela metade
                      ["--separar-colisao", "--gravar-separacao", "--confirm", "--limit", "5"],
                      ["--separar-colisao", "--gravar-separacao", "--confirm", "--start-date", "2014-01-01"],
                      ["--separar-colisao", "--gravar-separacao", "--confirm", "--end-date", "2020-01-01"],
                      ["--separar-colisao", "--ensaio", "--vencimento-ate", "2026-12-31"],
                      ["--separar-colisao", "--gravar-separacao", "--confirm", "--skip-baixas"]):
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
        self.oi.con.commit()  # sem isso o ROLLBACK da 1ª recusa traria o ENUM de volta para o 2º caso
        antes = self.estado()
        self.gravar(esperado=3, target="prod")
        self.rodar("--separar-colisao", "--ensaio", esperado=3, target="prod")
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

    def indeterminado(self, trecho):
        """O grupo não dá para separar com segurança: nada de nenhum grupo é gravado, saída 3."""
        self.oi.con.commit()
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn(trecho, saida)
        self.assertEqual(self.estado(), antes)

    def id_titulo(self, legacy_id):
        return self.oi.ver(f"SELECT id FROM fin_titulos WHERE business_id={BIZ} AND legacy_id='{legacy_id}'")[0][0]

    def test_baixa_com_centavos_a_mais_nao_casa(self):
        self.baixa(self.id_titulo("11"), 20.01, "2018-05-05", f"leg-{BIZ}-11-b")  # um centavo
        self.indeterminado("CODIGO     11: indeterminado (baixa")

    def test_titulo_sem_linha_dona_ou_com_duas(self):
        self.oi.con.execute(f"UPDATE fin_titulos SET metadata='{{\"delphi_codpedido\": \"99-9\"}}' "
                            f"WHERE business_id={BIZ} AND legacy_id='8'")
        self.indeterminado("CODIGO      8: indeterminado (0 linhas casam")

    def test_duas_linhas_com_o_pedido_do_titulo(self):
        self.delphi.con.execute(COLS_INSERT + " (8, '30-1', 2, 'A RECEBER', 'ATIVO', 'S', 4,"
                                " '2016-01-01', '2016-01-01', NULL, NULL)")
        self.indeterminado("CODIGO      8: indeterminado (2 linhas casam")

    def test_dois_titulos_com_a_chave_antiga(self):
        self.titulo_antigo("8", "receber", "aberto", 10, 10, "2016-12-31", "30-1")
        self.indeterminado("CODIGO      8: 2 título(s) com a chave antiga")

    def test_baixa_estornada_deixa_o_grupo_de_fora(self):
        original = self.oi.ver(f"SELECT id FROM fin_titulo_baixas WHERE idempotency_key='leg-{BIZ}-10'")[0][0]
        self.oi.con.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa,"
                            " data_baixa, meio_pagamento, idempotency_key, estorno_de_id, created_by)"
                            f" VALUES ({BIZ}, {self.id_titulo('10')}, 3, -100, '2020-03-02', 'outro', 'est-1', {original}, 1)")
        self.indeterminado("CODIGO     10: indeterminado (título tem baixa estornada)")

    def test_grupo_separado_pela_metade_nao_passa_calado(self):
        self.gravar()
        self.oi.con.execute(f"DELETE FROM fin_titulo_baixas WHERE business_id={BIZ} AND idempotency_key='leg-{BIZ}-1-20-1-7'")
        self.oi.con.execute(f"DELETE FROM fin_titulos WHERE business_id={BIZ} AND legacy_id='1-20-1-7'")
        self.indeterminado("CODIGO      7: 0 título(s) com a chave antiga")

    def test_erro_no_meio_da_gravacao_desfaz_tudo(self):
        # A baixa do grupo 10 some no meio da gravação: o UPDATE dela não acerta 1 linha e a gravação para.
        self.oi.con.execute("CREATE TRIGGER some AFTER INSERT ON fin_titulos BEGIN"
                            f" DELETE FROM fin_titulo_baixas WHERE idempotency_key='leg-{BIZ}-10'; END")
        self.oi.con.commit()
        antes = self.estado()
        # A trava do grupo 10 já vê a baixa sumida; sem ela, o UPDATE da baixa não acertaria 1 linha.
        with self.assertRaisesRegex(RuntimeError, "esperava 1 linha|baixas mudaram"):
            self.gravar()
        self.oi.con.execute("DROP TRIGGER some")
        self.assertEqual(self.estado(), antes)
        self.gravar()  # sem o defeito, a mesma gravação passa inteira
        self.assertEqual(self.titulos(), DEPOIS)

    def test_ensaio_com_divergencia_sai_com_erro(self):
        self.oi.con.execute("CREATE TRIGGER defeito AFTER INSERT ON fin_titulo_baixas WHEN NEW.meio_pagamento='perda'"
                            " BEGIN UPDATE fin_titulo_baixas SET valor_baixa = valor_baixa - 0.01 WHERE id = NEW.id; END")
        antes = self.estado()
        saida = self.rodar("--separar-colisao", "--ensaio", esperado=3)
        self.assertIn("1-0-7: perda", saida)
        self.assertEqual(self.estado(), antes)

    def test_grupo_pela_metade_nao_se_esconde_atras_de_outra_empresa(self):
        self.gravar()
        self.oi.con.execute(f"DELETE FROM fin_titulo_baixas WHERE business_id={BIZ} AND idempotency_key='leg-{BIZ}-1-20-1-7'")
        self.oi.con.execute(f"DELETE FROM fin_titulos WHERE business_id={BIZ} AND legacy_id='1-20-1-7'")
        # Na outra empresa, justo a PK que falta aqui: somando as duas, a contagem "fecharia".
        self.titulo_antigo("1-20-1-7", "receber", "aberto", 1, 1, "2015-01-01", "x", biz=OUTRA)
        self.indeterminado("CODIGO      7: 0 título(s) com a chave antiga")

    def test_pk_maior_que_a_coluna_deixa_o_grupo_de_fora(self):
        self.delphi.con.execute(COLS_INSERT + " (8, '12345678901234567890123456789-1', 1, 'A RECEBER',"
                                " 'ATIVO', 'S', 4, '2016-01-01', '2016-01-01', NULL, NULL)")
        self.indeterminado("CODIGO      8: indeterminado (1 PK maior que legacy_id)")

    def test_perda_estornada_nao_trava_a_carga_normal(self):
        self.gravar()
        perda = self.oi.ver("SELECT id FROM fin_titulo_baixas WHERE idempotency_key='perda-98-1-0-7'")[0][0]
        self.oi.con.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa,"
                            " data_baixa, meio_pagamento, idempotency_key, estorno_de_id, created_by)"
                            f" VALUES ({BIZ}, {self.id_titulo('1-0-7')}, NULL, -30, '2020-01-01', 'perda', 'est-perda',"
                            f" {perda}, 1)")
        self.oi.con.commit()
        saida = self.rodar()
        self.assertIn("preservados_perda  : 4", saida)
        self.assertEqual(self.titulos()["1-0-7"], ("receber", "aberto", 30, 30, "2013-03-10"))

    def test_duas_baixas_antigas_iguais_vao_para_linhas_diferentes(self):
        self.baixa(self.id_titulo("11"), 20, "2018-05-05", f"leg-{BIZ}-11-b")
        self.oi.con.commit()
        saida = self.gravar()
        plano = self.plano_impresso(saida)
        self.assertEqual((plano["baixas_mantidas"], plano["baixas_movidas"], plano["baixas_novas"]), (1, 3, 3))
        self.assertEqual(sorted(b[:3] for b in self.baixas() if b[0].endswith("-11")),
                         [("1-60-1-11", "outro", 20), ("1-61-1-11", "outro", 20)])

    def test_ensaio_com_grupo_indeterminado_sai_com_erro(self):
        self.baixa(self.id_titulo("8"), 999, "2010-01-01", f"leg-{BIZ}-8")
        self.oi.con.commit()
        antes = self.estado()
        saida = self.rodar("--separar-colisao", "--ensaio", esperado=3)
        self.assertIn("separação recusada", saida)
        self.assertEqual(self.estado(), antes)

    def test_chaves_da_empresa_de_tres_digitos_cabem(self):
        mod = carregar()
        for pk in (PK_LONGA, PK_36, PK_PAGA_LONGA, "1-45618-1-90872"):
            self.assertLessEqual(len(mod.chave_perda(164, pk)), 36, pk)
            self.assertLessEqual(len(mod.chave_baixa(164, pk)), 36, pk)
        self.assertEqual(mod.chave_perda(164, PK_36)[:11], "perda-164-h")  # 37 com o 164: vira hash

    def test_ensaio_tambem_respeita_o_enum(self):
        self.oi.con.execute("UPDATE information_schema.COLUMNS SET COLUMN_TYPE=?", (ENUM_VELHO,))
        antes = self.estado()
        saida = self.rodar("--separar-colisao", "--ensaio", esperado=3)
        self.assertIn("não aceita 'perda'", saida)
        self.assertEqual(self.estado(), antes)

    def test_grupo_maior_que_o_lote_da_conferencia(self):
        # 1.100 linhas num CODIGO: a conferência lê em lotes de 500 e tem de somar todos.
        self.delphi.con.executemany(COLS_INSERT + " (?, ?, 1, 'A RECEBER', 'ATIVO', 'S', 2,"
                                    " '2019-01-01', '2019-01-01', '2019-01-02', NULL)",
                                    [(20, f"{i}-1") for i in range(1100)])
        self.titulo_antigo("20", "receber", "quitado", 2, 0, "2019-01-01", "0-1")
        self.oi.con.commit()
        saida = self.gravar()
        self.assertIn("títulos Delphi 1118 · gravados 1118 · divergências 0", saida)
        self.assertEqual(self.oi.ver(f"SELECT COUNT(*), SUM(valor_total) FROM fin_titulos WHERE business_id={BIZ}"
                                     " AND legacy_id LIKE '%-20'"), [(1100, 2200)])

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
               f"UPDATE fin_titulos SET valor_aberto=1 WHERE business_id={BIZ} AND legacy_id='1-22-1-7'",
               f"UPDATE fin_titulos SET status='aberto' WHERE business_id={BIZ} AND legacy_id='1-20-1-7'")
        for s in sql:
            self.oi.con.execute(s)
        divergencias, agregados = mod.conferir_separacao(self.oi, BIZ, ricos)
        for d in ("1-20-1-7: tipo", "1-20-1-7: status", "1-23-1-7: valor", "1-0-7: vencimento", "1-22-1-7: aberto",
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

    @staticmethod
    def ricos_do_grupo_7():
        ricos = {"7": {}}
        for cod, ped, emp, tipo, status, _a, valor, emissao, venc, _p, _r, juros, desconto in DELPHI:
            pk = f"{emp}-{ped}-{cod}"
            if cod == 7:
                ricos["7"][pk] = {"linha": resumo_delphi()[pk],
                                  "fin": {"VALOR": valor, "JUROS": juros, "DESCONTO": desconto, "TIPO": tipo,
                                          "STATUS": status, "VENCTO": date.fromisoformat(venc)},
                                  "data": {"cliente_id": None, "competencia_mes": venc[:7],
                                           "emissao": date.fromisoformat(emissao)}}
        return ricos

    def test_conferencia_acusa_data_conta_e_meio_das_baixas(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos, "vencimento+1ano")[0], [])
        perda, paga = f"perda-{BIZ}-1-0-7", f"leg-{BIZ}-1-20-1-7"
        for sql in (f"UPDATE fin_titulo_baixas SET data_baixa='2014-03-11', conta_bancaria_id=3 WHERE idempotency_key='{perda}'",
                    f"UPDATE fin_titulo_baixas SET data_baixa='2014-05-31' WHERE idempotency_key='{paga}'",
                    "UPDATE fin_titulo_baixas SET conta_bancaria_id=999 WHERE idempotency_key='leg-98-1-22-1-7'"):
            self.oi.con.execute(sql)
        divergencias = mod.conferir_separacao(self.oi, BIZ, ricos, "vencimento+1ano")[0]
        self.assertEqual(sorted(divergencias), ["1-0-7: conta da perda", "1-0-7: data da perda",
                                                "1-20-1-7: data da baixa", "1-22-1-7: conta da baixa"])
        # Sem a regra, a data da perda não é julgada (quem chama sem regra não sabe qual era).
        self.assertNotIn("1-0-7: data da perda", mod.conferir_separacao(self.oi, BIZ, ricos)[0])

    def test_perda_com_data_errada_desfaz_a_gravacao(self):
        self.oi.con.execute("CREATE TRIGGER defeito AFTER INSERT ON fin_titulo_baixas WHEN NEW.meio_pagamento='perda'"
                            " BEGIN UPDATE fin_titulo_baixas SET data_baixa=date(data_baixa, '+1 day') WHERE id=NEW.id; END")
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn("1-0-7: data da perda", saida)
        self.assertEqual(self.estado(), antes)

    def test_agregado_sozinho_pega_erro_abaixo_do_centavo_por_linha(self):
        # Cada título inserido perde 0,004: linha a linha passa, a soma não.
        self.oi.con.execute("CREATE TRIGGER defeito AFTER INSERT ON fin_titulos BEGIN"
                            " UPDATE fin_titulos SET valor_total = valor_total - 0.004 WHERE id=NEW.id; END")
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn("'agregado valor'", saida)
        self.assertNotIn(": valor'", saida)
        self.assertEqual(self.estado(), antes)

    def test_mesma_pk_em_outra_empresa_nao_atrapalha_a_conferencia(self):
        self.titulo_antigo("1-20-1-7", "receber", "aberto", 70, 70, "2014-05-01", "20-1", biz=OUTRA)
        self.oi.con.commit()
        outra = (self.titulos(OUTRA), self.baixas(OUTRA))
        self.assertIn("linha a linha e agregado conferem: COMMIT", self.gravar())
        self.assertEqual(self.titulos(), DEPOIS)
        self.assertEqual((self.titulos(OUTRA), self.baixas(OUTRA)), outra)

    def test_baixa_movida_leva_juros_e_observacao_da_linha_que_paga(self):
        t10 = self.id_titulo("10")
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET juros=1, desconto=2, observacoes='PK=10' WHERE titulo_id={t10}")
        self.oi.con.commit()
        self.assertIn("COMMIT", self.gravar())
        self.assertEqual(self.oi.ver(f"SELECT juros, desconto, observacoes FROM fin_titulo_baixas"
                                     f" WHERE business_id={BIZ} AND idempotency_key='leg-{BIZ}-1-50-1-10'"),
                         [(0, 0, "Importado de FINANCEIRO Delphi PK=1-50-1-10")])

    def test_baixa_gravada_por_outro_processo_depois_do_plano_desfaz_tudo(self):
        # Entre o plano impresso e a gravação, outro processo baixa o título antigo do grupo 10.
        cursor_original, t10 = self.oi.cursor, self.id_titulo("10")

        def cursor(*a):
            cur = cursor_original(*a)
            executa = cur.execute

            def execute(sql, params=()):
                if "FOR UPDATE" in sql and "fin_titulo_baixas" in sql and params[1] == t10:
                    self.baixa(t10, 5, "2020-03-02", f"leg-{BIZ}-concorrente")
                return executa(sql, params)
            cur.execute = execute
            return cur
        self.oi.cursor = cursor
        antes = self.estado()
        with self.assertRaisesRegex(RuntimeError, "título 10: as baixas mudaram"):
            self.gravar()
        self.oi.con.execute(f"DELETE FROM fin_titulo_baixas WHERE idempotency_key='leg-{BIZ}-concorrente'")
        self.assertEqual(self.estado(), antes)

    def test_baixa_antiga_na_conta_de_outra_empresa_vai_para_a_conta_da_empresa(self):
        # O caso da 164: a carga de 2026-05 gravou as baixas na conta de reserva id=1, de outra empresa.
        self.oi.con.execute(f"INSERT INTO fin_contas_bancarias (id, business_id, deleted_at) VALUES (50, {OUTRA}, NULL)")
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET conta_bancaria_id=50 WHERE business_id={BIZ}")
        # Título fora de qualquer grupo, com baixa na conta alheia: a separação não o toca.
        fora = self.titulo_antigo("1-90-1-14", "receber", "quitado", 5, 0, "2019-09-09", "90-1")
        self.baixa(fora, 5, "2019-09-10", f"leg-{BIZ}-1-90-1-14")
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET conta_bancaria_id=50 WHERE titulo_id={fora}")
        self.oi.con.commit()
        self.gravar()
        self.assertEqual(self.oi.ver(f"SELECT conta_bancaria_id FROM fin_titulo_baixas WHERE titulo_id={fora}"),
                         [(50,)])
        contas = {r[0] for r in self.oi.ver(f"SELECT DISTINCT conta_bancaria_id FROM fin_titulo_baixas "
                                            f"WHERE business_id={BIZ} AND meio_pagamento<>'perda'")}
        movidas = self.oi.ver(f"SELECT conta_bancaria_id FROM fin_titulo_baixas WHERE business_id={BIZ} "
                              f"AND idempotency_key='leg-{BIZ}-1-50-1-10'")
        self.assertEqual(movidas, [(3,)])
        self.assertIn(3, contas)

    def test_carga_normal_grava_baixa_e_uma_condicao_so(self):
        # A guarda da conta e o INSERT da baixa usam esta mesma função: isentar um modo isenta os dois.
        mod = carregar()
        base = dict(target="prod", separar_colisao=False, so_chave=False, skip_baixas=False, so_cliente=False,
                    so_mensalidade=False)
        ns = lambda **k: types.SimpleNamespace(**{**base, **k})
        self.assertTrue(mod.carga_normal_grava_baixa(ns()))
        self.assertTrue(mod.carga_normal_grava_baixa(ns(target="local")))
        self.assertTrue(mod.carga_normal_grava_baixa(ns(so_mensalidade=True)))
        for k in (dict(target="dry-run"), dict(separar_colisao=True), dict(so_chave=True),
                  dict(skip_baixas=True), dict(so_cliente=True)):
            self.assertFalse(mod.carga_normal_grava_baixa(ns(**k)), k)

    def test_carga_normal_usa_a_menor_conta_ativa_da_empresa_e_ignora_o_mapa_de_contas(self):
        # Conta 1 de outra empresa, 2 desta mas apagada, 3 e 5 desta. O mapa de CODCONTA aponta para
        # accounts.id (outra tabela): se fosse usado, a baixa iria para a 50, da outra empresa.
        self.oi.con.execute(f"INSERT INTO fin_contas_bancarias (id, business_id, deleted_at) VALUES (1, {OUTRA}, NULL)")
        self.oi.con.execute(f"INSERT INTO fin_contas_bancarias (id, business_id, deleted_at) VALUES (2, {BIZ}, '2026-01-01')")
        self.oi.con.execute(f"INSERT INTO fin_contas_bancarias (id, business_id, deleted_at) VALUES (5, {BIZ}, NULL)")
        self.oi.con.execute(f"INSERT INTO fin_contas_bancarias (id, business_id, deleted_at) VALUES (50, {OUTRA}, NULL)")
        self.oi.con.execute(f"INSERT INTO accounts_legacy_map VALUES ({BIZ}, 'wr-comercial-delphi', '9', 50)")
        self.delphi.con.execute("ALTER TABLE FINANCEIRO ADD COLUMN CODCONTA")
        self.delphi.con.execute("UPDATE FINANCEIRO SET CODCONTA='9'")
        self.delphi.con.commit()
        self.gravar()  # a carga normal só regrava as linhas depois da separação (antes, colisão)
        self.oi.con.execute(f"DELETE FROM fin_titulo_baixas WHERE business_id={BIZ} AND meio_pagamento<>'perda'")
        self.oi.con.commit()
        saida = self.rodar()
        self.assertNotIn("Baixas INSERT      : 0", saida)
        contas = self.oi.ver(f"SELECT DISTINCT conta_bancaria_id FROM fin_titulo_baixas WHERE business_id={BIZ} "
                             "AND meio_pagamento<>'perda'")
        self.assertEqual(contas, [(3,)])

    def test_carga_normal_avisa_baixa_ja_gravada_em_conta_alheia_e_nao_a_corrige(self):
        self.gravar()
        self.oi.con.execute(f"INSERT INTO fin_contas_bancarias (id, business_id, deleted_at) VALUES (50, {OUTRA}, NULL)")
        # Só as baixas pagas ativas (a carga normal procura a baixa da linha que paga; a estornada e o estorno,
        # da linha cancelada, ela não procura).
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET conta_bancaria_id=50 WHERE business_id={BIZ} "
                            "AND meio_pagamento<>'perda' AND estorno_de_id IS NULL AND id NOT IN "
                            "(SELECT estorno_de_id FROM fin_titulo_baixas WHERE estorno_de_id IS NOT NULL)")
        self.oi.con.commit()
        # Uma baixa paga sem conta nenhuma não é "conta alheia": não entra no aviso.
        sem_conta = self.oi.ver(f"SELECT MIN(id) FROM fin_titulo_baixas WHERE business_id={BIZ} AND conta_bancaria_id=50")[0][0]
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET conta_bancaria_id=NULL WHERE id={sem_conta}")
        self.oi.con.commit()
        alheias = self.oi.ver(f"SELECT COUNT(*) FROM fin_titulo_baixas WHERE business_id={BIZ} AND conta_bancaria_id=50")[0][0]
        self.assertGreater(alheias, 0)
        antes = self.estado()
        saida = self.rodar()
        self.assertIn(f"[AVISO] {alheias} baixa(s) já gravada(s) numa conta que não é desta empresa", saida)
        self.assertEqual(self.estado(), antes)

    def test_conferencia_acusa_baixa_em_conta_apagada(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        self.oi.con.execute(f"INSERT INTO fin_contas_bancarias (id, business_id, deleted_at) VALUES (4, {BIZ}, '2026-01-01')")
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET conta_bancaria_id=4 WHERE idempotency_key='leg-{BIZ}-1-20-1-7'")
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], ["1-20-1-7: conta da baixa"])

    def test_baixa_movida_leva_o_par_exato_de_juros_e_desconto_da_linha(self):
        # Juros e desconto diferentes entre si e de zero: troca ou perda de um deles aparece.
        self.delphi.con.execute("UPDATE FINANCEIRO SET JUROS=1.5, DESCONTO=0.5 WHERE CODPEDIDO='50-1'")
        self.delphi.con.commit()
        self.assertIn("COMMIT", self.gravar())
        self.assertEqual(self.oi.ver(f"SELECT juros, desconto FROM fin_titulo_baixas WHERE business_id={BIZ} "
                                     f"AND idempotency_key='leg-{BIZ}-1-50-1-10'"), [(1.5, 0.5)])

    def test_conferencia_acusa_juros_desconto_meio_multa_e_observacao_da_baixa_paga(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        chave = f"leg-{BIZ}-1-20-1-7"
        for sql, achado in ((f"desconto=9", "1-20-1-7: desconto"), (f"juros=3", "1-20-1-7: juros"),
                            ("meio_pagamento='pix'", "1-20-1-7: meio ou multa da baixa"),
                            ("multa=2", "1-20-1-7: meio ou multa da baixa"),
                            ("observacoes='outra'", "1-20-1-7: observação da baixa")):
            self.oi.con.execute("SAVEPOINT x")
            self.oi.con.execute(f"UPDATE fin_titulo_baixas SET {sql} WHERE idempotency_key='{chave}'")
            self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], [achado], sql)
            self.oi.con.execute("ROLLBACK TO x")

    def test_pagamento_tardio_sobre_perda_nao_baixa_em_dobro(self):
        self.gravar()
        # Depois da perda, o Delphi passa a ter o pagamento da linha 1-0-7.
        mudou = self.delphi.con.execute("UPDATE FINANCEIRO SET DATAPAGTO='2014-06-01' WHERE CODIGO=7 AND CODPEDIDO='0'")
        self.assertEqual(mudou.rowcount, 1)
        self.delphi.con.commit()
        antes = self.baixas()
        saida = self.rodar()
        self.assertIn("[AVISO] 1 pagamento(s) do Delphi em título já lançado como perda", saida)
        self.assertEqual(self.baixas(), antes)
        self.assertEqual([b for b in self.baixas() if b[0] == "1-0-7"],
                         [("1-0-7", "perda", 30, "2014-03-10", None, "perda-98-1-0-7")])

    def test_codempresa_fora_dos_grupos_tambem_nao_separa(self):
        self.delphi.con.execute(f"{COLS_INSERT} ('77', '1-1', 2, 'A RECEBER', 'ATIVO', 'S', 11, '2014-01-01', "
                                "'2014-01-01', NULL, NULL)")
        self.delphi.con.commit()
        antes = self.estado()
        self.assertIn("mais de uma CODEMPRESA (1, 2)", self.gravar(esperado=3))
        self.assertEqual(self.estado(), antes)

    def test_linha_que_ja_tem_titulo_proprio_e_indeterminada_ja_na_simulacao(self):
        self.titulo_antigo("1-20-1-7", "receber", "aberto", 70, 70, "2014-05-01", "20-1")
        self.oi.con.commit()
        saida = self.rodar("--separar-colisao")
        self.assertIn("CODIGO      7: indeterminado (linha já tem título próprio)", saida)
        self.assertEqual(self.plano_impresso(saida)["indeterminados"], 1)

    def test_cada_titulo_antigo_e_travado_antes_de_ser_alterado(self):
        # O SQLite apaga o FOR UPDATE (falsos.py); aqui se prova a ORDEM no SQL que o importador manda:
        # em cada grupo, a leitura travada do título antigo vem antes de qualquer UPDATE nele.
        antigos = {codigo: self.id_titulo(codigo) for codigo in ("7", "10")}
        cursor_original, enviados = self.oi.cursor, []

        def cursor(*a):
            cur = cursor_original(*a)
            executa = cur.execute

            def execute(sql, params=()):
                enviados.append((" ".join(sql.split()), tuple(params)))
                return executa(sql, params)
            cur.execute = execute
            return cur
        self.oi.cursor = cursor
        try:
            self.assertIn("COMMIT", self.gravar())
        finally:
            self.oi.cursor = cursor_original
        for codigo, titulo in antigos.items():
            trava = [i for i, (sql, p) in enumerate(enviados)
                     if sql.startswith("SELECT id, metadata, updated_by, deleted_at FROM fin_titulos") and sql.endswith("FOR UPDATE") and p and p[0] == titulo]
            alteracoes = [i for i, (sql, p) in enumerate(enviados)
                          if sql.startswith("UPDATE fin_titulos") and titulo in p]
            self.assertTrue(trava and alteracoes, codigo)
            self.assertLess(trava[0], alteracoes[0], codigo)
            # As baixas do título antigo também: travadas antes de qualquer mudança nelas (UPDATE ou remoção).
            trava_b = [i for i, (sql, p) in enumerate(enviados)
                       if sql.startswith("SELECT id") and "FROM fin_titulo_baixas" in sql and sql.endswith("FOR UPDATE")
                       and p and p[1] == titulo]
            mexe_b = [i for i, (sql, p) in enumerate(enviados)
                      if sql.split()[0] in ("UPDATE", "DELETE") and "fin_titulo_baixas" in sql.split()[:3]]
            self.assertTrue(trava_b, codigo)
            self.assertLess(trava_b[0], min([i for i in mexe_b if i > trava[0]] or [len(enviados)]), codigo)

    def test_conferencia_acusa_perda_dividida_em_duas(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        t = self.id_titulo("1-0-7")
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET valor_baixa=15 WHERE titulo_id={t}")
        self.oi.con.execute(f"INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, "
                            f"data_baixa, meio_pagamento, idempotency_key, created_by) VALUES ({BIZ}, {t}, NULL, 15, "
                            f"'2014-03-10', 'perda', 'perda-98-1-0-7-b', 1)")
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], ["1-0-7: baixas de perda", "1-0-7: chave da perda"])

    def test_valor_novo_no_delphi_nao_muda_titulo_ja_lancado_como_perda(self):
        self.gravar()
        mudou = self.delphi.con.execute("UPDATE FINANCEIRO SET VALOR=31 WHERE CODIGO=7 AND CODPEDIDO='0'")
        self.assertEqual(mudou.rowcount, 1)
        self.delphi.con.commit()
        saida = self.rodar()
        self.assertIn("[AVISO] 1 título(s) lançado(s) como perda mudaram de VALOR no Delphi", saida)
        self.assertEqual(self.oi.ver(f"SELECT valor_total, status, valor_aberto FROM fin_titulos WHERE business_id={BIZ} "
                                     "AND legacy_id='1-0-7'"), [(30, "quitado", 0)])

    def test_conferencia_acusa_chave_errada_da_baixa_paga_e_da_perda(self):
        # Com a chave errada, a próxima carga normal não acha a baixa e grava outra: pagamento em dobro.
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        for chave_certa, achado in ((f"leg-{BIZ}-1-20-1-7", "1-20-1-7: chave da baixa"),
                                    (f"perda-{BIZ}-1-0-7", "1-0-7: chave da perda")):
            self.oi.con.execute("SAVEPOINT x")
            self.oi.con.execute(f"UPDATE fin_titulo_baixas SET idempotency_key='leg-{BIZ}-7' "
                                f"WHERE idempotency_key='{chave_certa}'")
            self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], [achado], chave_certa)
            self.oi.con.execute("ROLLBACK TO x")

    def test_data_perda_fixa_antes_do_vencimento_desfaz_a_gravacao(self):
        antes = self.estado()
        saida = self.gravar("--data-perda", "2010-01-01", esperado=3)
        self.assertIn("perda antes do vencimento", saida)
        self.assertEqual(self.estado(), antes)

    def test_titulo_com_perda_cancelado_no_delphi_avisa_e_continua_quitado(self):
        self.gravar()
        mudou = self.delphi.con.execute("UPDATE FINANCEIRO SET STATUS='INATIVO CANCELADA' WHERE CODIGO=7 AND CODPEDIDO='0'")
        self.assertEqual(mudou.rowcount, 1)
        self.delphi.con.commit()
        saida = self.rodar()
        self.assertIn("[AVISO] 1 título(s) lançado(s) como perda estão CANCELADOS no Delphi", saida)
        self.assertEqual(self.oi.ver(f"SELECT status FROM fin_titulos WHERE business_id={BIZ} AND legacy_id='1-0-7'"),
                         [("quitado",)])

    def test_separar_de_novo_diz_que_nao_ha_nada_a_gravar(self):
        self.gravar()
        antes = self.estado()
        saida = self.gravar()
        self.assertIn("[gravar] nada a separar", saida)
        self.assertNotIn("conferem: COMMIT", saida)
        self.assertEqual(self.estado(), antes)

    def test_titulo_dono_e_o_inserido_herdam_historico_parcela_e_boleto_da_sua_linha(self):
        # Nas outras fixtures esses campos ficam nulos dos dois lados; aqui cada linha tem os seus.
        for col in ("HISTORICO", "PARCELA", "BOLETO_NOSSO_NR"):
            self.delphi.con.execute(f"ALTER TABLE FINANCEIRO ADD COLUMN {col}")
        for ped, hist, parc, nn in (("51-1", "hist dono", "2/3", "NN51"), ("50-1", "hist outra", "1/3", "NN50")):
            mudou = self.delphi.con.execute("UPDATE FINANCEIRO SET HISTORICO=?, PARCELA=?, BOLETO_NOSSO_NR=? "
                                            "WHERE CODIGO=10 AND CODPEDIDO=?", (hist, parc, nn, ped))
            self.assertEqual(mudou.rowcount, 1)
        self.delphi.con.commit()
        self.assertIn("COMMIT", self.gravar())
        for pk, hist, parc, nn in (("1-51-1-10", "hist dono", (2, 3), "NN51"), ("1-50-1-10", "hist outra", (1, 3), "NN50")):
            obs, pnum, ptot, meta = self.oi.ver(
                "SELECT observacoes, parcela_numero, parcela_total, metadata FROM fin_titulos "
                f"WHERE business_id={BIZ} AND legacy_id='{pk}'")[0]
            self.assertEqual((obs, (pnum, ptot), json.loads(meta)["boleto_nosso_numero"]), (hist, parc, nn), pk)

    def test_conferencia_confere_tipo_vencimento_e_cancelamento_contra_a_linha_crua(self):
        # O resumo e o estado esperado saem do mesmo mapeamento que gravou; a linha crua não. Gravado
        # trocado em tipo, vencimento ou status aparece mesmo que o mapeamento errasse dos dois lados.
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], [])
        for campo, sql in (("tipo cru", "tipo='pagar'"), ("vencimento cru", "vencimento='2014-05-02'")):
            self.oi.con.execute("SAVEPOINT x")
            self.oi.con.execute(f"UPDATE fin_titulos SET {sql} WHERE business_id={BIZ} AND legacy_id='1-20-1-7'")
            self.assertIn(f"1-20-1-7: {campo}", mod.conferir_separacao(self.oi, BIZ, ricos)[0], sql)
            self.oi.con.execute("ROLLBACK TO x")
        # Linha INATIVO no Delphi que ficou não-cancelada no banco.
        cancelada = next(pk for pk, v in ricos["7"].items() if v["fin"]["STATUS"].startswith("INATIVO"))
        self.oi.con.execute(f"UPDATE fin_titulos SET status='quitado' WHERE business_id={BIZ} AND legacy_id='{cancelada}'")
        self.assertIn(f"{cancelada}: status cru", mod.conferir_separacao(self.oi, BIZ, ricos)[0])

    def test_conferencia_acusa_metadata_adulterado(self):
        # metadata leva boleto_nosso_numero, que a baixa automática do banco usa para casar o recebimento.
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        gravado = self.oi.ver(f"SELECT metadata FROM fin_titulos WHERE business_id={BIZ} AND legacy_id='1-20-1-7'")[0][0]
        ricos["7"]["1-20-1-7"]["data"]["metadata"] = gravado
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], [])
        adulterado = json.loads(gravado)
        adulterado["boleto_nosso_numero"] = "OUTRO"
        self.oi.con.execute("UPDATE fin_titulos SET metadata=? WHERE business_id=? AND legacy_id='1-20-1-7'",
                            (json.dumps(adulterado), BIZ))
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], ["1-20-1-7: metadata"])

    def test_ja_separado_com_titulo_duplicado_fica_indeterminado(self):
        # Um título a receber em dobro não pode passar calado como "já separado".
        self.gravar()
        t = self.id_titulo("1-20-1-7")
        self.oi.con.execute(f"INSERT INTO fin_titulos (business_id, numero, tipo, status, cliente_descricao, valor_total,"
                            f" valor_aberto, emissao, vencimento, competencia_mes, origem, legacy_id, metadata, created_by,"
                            f" created_at, updated_at) SELECT business_id, numero, tipo, status, cliente_descricao,"
                            f" valor_total, valor_aberto, emissao, vencimento, competencia_mes, origem, legacy_id, metadata,"
                            f" created_by, created_at, updated_at FROM fin_titulos WHERE id={t}")
        self.oi.con.commit()
        saida = self.rodar("--separar-colisao")
        self.assertIn("CODIGO      7: indeterminado (8 títulos, 7 linhas com título, 7 linhas)", saida)
        self.assertIn("recusada", self.gravar(esperado=3))

    def test_gravar_sem_plano_aprovado_e_erro_de_uso(self):
        antes = self.estado()
        saida = self.rodar("--separar-colisao", "--gravar-separacao", "--confirm", esperado=2)
        self.assertIn("--gravar-separacao exige --plano-aprovado", saida)
        self.rodar("--separar-colisao", "--plano-aprovado", "abc", esperado=2)
        self.assertEqual(self.estado(), antes)

    def test_plano_que_mudou_depois_da_aprovacao_nao_grava(self):
        # O [W] aprovou a tabela; depois o Delphi mudou um valor do grupo. A impressão de agora é outra:
        # nada é gravado e a saída diz para simular de novo.
        aprovado = self.impressao()
        mudou = self.delphi.con.execute("UPDATE FINANCEIRO SET VALOR=41 WHERE CODIGO=7 AND CODPEDIDO='22-1'")
        self.assertEqual(mudou.rowcount, 1)
        self.delphi.con.commit()
        antes = self.estado()
        saida = self.gravar(plano=aprovado, esperado=3)
        self.assertIn(f"não é o aprovado ({aprovado})", saida)
        self.assertEqual(self.estado(), antes)

    def test_impressao_muda_com_a_data_da_perda_e_nao_com_o_relogio(self):
        a = self.impressao()
        self.assertRegex(a, r"^[0-9a-f]{16}$")
        self.assertEqual(self.impressao(), a)
        self.assertNotEqual(self.impressao("--data-perda", "2019-01-01"), a)
        self.assertIn("COMMIT", self.gravar("--data-perda", "2019-01-01"))  # a impressão casa com a data dela

    def test_json_de_auditoria_guarda_o_plano_e_os_estornos(self):
        self.gravar()
        arquivos = sorted(Path(self.dir.name).glob("audit-financeiro-biz98-*.json"))
        sep = json.loads(arquivos[-1].read_text(encoding="utf-8"))["stats"]["separacao"]
        self.assertRegex(sep["impressao"], r"^[0-9a-f]{16}$")
        self.assertEqual(sep["planos"]["7"]["baixas"][0][1:], ["estornar", "1-23-1-7"])
        self.assertEqual([e["pk"] for e in sep["gravado"]["estornos"]], ["1-23-1-7"])

    def test_autoteste_do_importador_passa(self):
        # As checagens internas (corte inclusivo, data da perda, plano da colisão...) do --selftest.
        import contextlib, io
        mod = carregar()
        saida = io.StringIO()
        with contextlib.redirect_stdout(saida):
            codigo = mod._selftest()
        self.assertEqual(codigo, 0, saida.getvalue())
        self.assertNotIn("FALHOU", saida.getvalue())

    def test_titulo_de_uma_linha_trocado_para_outra_nao_passa_como_separado(self):
        # Mesma contagem de títulos, mas a linha 25 ficou sem título e a 24 com dois.
        self.gravar()
        self.oi.con.execute(f"UPDATE fin_titulos SET legacy_id='1-24-1-7' WHERE business_id={BIZ} AND legacy_id='1-25-1-7'")
        self.oi.con.commit()
        antes = self.estado()
        saida = self.rodar("--separar-colisao", "--ensaio", esperado=3)
        self.assertIn("CODIGO      7: indeterminado (7 títulos, 6 linhas com título, 7 linhas)", saida)
        self.assertEqual(self.estado(), antes)

    def test_grupo_ja_separado_que_deixou_de_conferir_faz_a_gravacao_sair_com_erro(self):
        self.gravar()
        self.oi.con.execute(f"UPDATE fin_titulos SET valor_total=71 WHERE business_id={BIZ} AND legacy_id='1-20-1-7'")
        self.oi.con.commit()
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn("nada a separar", saida)
        self.assertIn("o que já foi separado não confere: ['1-20-1-7: valor'", saida)
        self.assertEqual(self.estado(), antes)

    def mudou_depois_da_aprovacao(self, mudar):
        """Aprova a simulação, aplica a mudança e grava com a impressão aprovada: nada pode ser gravado."""
        aprovado = self.impressao()
        mudar()
        self.delphi.con.commit()
        self.oi.con.commit()
        antes = self.estado()
        saida = self.gravar(plano=aprovado, esperado=3)
        self.assertIn(f"não é o aprovado ({aprovado})", saida)
        self.assertEqual(self.estado(), antes)

    def test_impressao_cobre_a_data_do_pagamento(self):
        # A baixa nova sai da DATAPAGTO; a conferência lê o mesmo Delphi novo, só a impressão pega.
        self.mudou_depois_da_aprovacao(lambda: self.delphi.con.execute(
            "UPDATE FINANCEIRO SET DATAPAGTO='2014-05-29' WHERE CODIGO=7 AND CODPEDIDO='20-1'"))

    def test_impressao_cobre_a_conta_das_baixas(self):
        self.mudou_depois_da_aprovacao(lambda: self.oi.con.execute(
            f"INSERT INTO fin_contas_bancarias (id, business_id, deleted_at) VALUES (2, {BIZ}, NULL)"))

    def test_impressao_cobre_baixa_nova_no_titulo_antigo(self):
        def baixa_nova():
            antigo = self.oi.ver(f"SELECT id FROM fin_titulos WHERE business_id={BIZ} AND legacy_id='7'")[0][0]
            self.oi.con.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa,"
                                " data_baixa, meio_pagamento, idempotency_key, created_by) VALUES "
                                f"({BIZ}, {antigo}, 3, 5, '2020-01-01', 'outro', 'app-x', 1)")
        self.mudou_depois_da_aprovacao(baixa_nova)

    def test_gravacao_confere_tambem_os_grupos_ja_separados(self):
        # Separa tudo; depois o grupo 8 volta ao estado da carga antiga (há o que gravar) e o grupo 7, já
        # separado, deixa de conferir. A gravação do 8 tem de desfazer por causa do 7.
        self.gravar()
        ids8 = [r[0] for r in self.oi.ver(f"SELECT id FROM fin_titulos WHERE business_id={BIZ} "
                                          "AND legacy_id IN ('1-30-1-8', '1-31-1-8')")]
        marcas = ", ".join(map(str, ids8))
        self.oi.con.execute(f"DELETE FROM fin_titulo_baixas WHERE business_id={BIZ} AND titulo_id IN ({marcas})")
        self.oi.con.execute(f"DELETE FROM fin_titulos WHERE business_id={BIZ} AND legacy_id='1-31-1-8'")
        self.oi.con.execute("UPDATE fin_titulos SET legacy_id='8', status='aberto', valor_total=10, valor_aberto=10, "
                            f"vencimento='2016-12-31', metadata=? WHERE business_id={BIZ} AND legacy_id='1-30-1-8'",
                            (json.dumps({"delphi_codpedido": "30-1"}),))
        self.oi.con.execute(f"UPDATE fin_titulos SET valor_total=71 WHERE business_id={BIZ} AND legacy_id='1-20-1-7'")
        self.oi.con.commit()
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn("CODIGO      8: título fica com 1-30-1-8", saida)
        self.assertIn("o que já foi separado não confere: ['1-20-1-7: valor'", saida)
        self.assertIn("ROLLBACK — primeiras: ['grupos já separados']", saida)
        self.assertEqual(self.estado(), antes)

    def test_impressao_muda_quando_muda_a_baixa_que_o_plano_move(self):
        # Mesmo Delphi, mesmo dono: só o id da baixa do título antigo mudou depois da aprovação.
        aprovado = self.impressao()
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET id=999 WHERE business_id={BIZ} "
                            f"AND idempotency_key='leg-{BIZ}-7'")
        self.oi.con.commit()
        antes = self.estado()
        saida = self.gravar(plano=aprovado, esperado=3)
        self.assertIn(f"não é o aprovado ({aprovado})", saida)
        self.assertEqual(self.estado(), antes)

    def test_ja_separado_com_mudanca_do_app_do_dia_e_da_versao_so_avisa(self):
        # Depois da separação: pagamento e categoria lançados no app, o "candidato a baixa" virou com o dia
        # e a versão do importador mudou. Nada disso é estrutura: avisa e segue (exit 0, nada gravado).
        self.gravar()
        t = self.id_titulo("1-60-1-11")
        self.oi.con.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa,"
                            " data_baixa, meio_pagamento, idempotency_key, created_by) VALUES "
                            f"({BIZ}, {t}, 3, 1, '2026-12-01', 'pix', 'app-1', 1)")
        meta = json.loads(self.oi.ver(f"SELECT metadata FROM fin_titulos WHERE id={t}")[0][0])
        meta["is_write_off_candidate"] = not meta.get("is_write_off_candidate")
        meta["importer_version"] = "9.9.9"
        self.oi.con.execute("UPDATE fin_titulos SET categoria_id=5, metadata=? WHERE id=?", (json.dumps(meta), t))
        self.oi.con.commit()
        antes = self.estado()
        saida = self.rodar("--separar-colisao", "--ensaio")
        self.assertIn("[AVISO] mudou depois da separação", saida)
        self.assertIn("1-60-1-11: metadata", saida)
        self.assertEqual(self.estado(), antes)

    def test_impressao_nao_muda_com_o_dia(self):
        # O "candidato a baixa" e a data do dia (linha sem VENCTO/EMISSAO) mudam com o relógio.
        mod = carregar()
        def ricos(write_off, hoje):
            return {"7": {"1-0-7": {"fin": {"VALOR": 30, "VENCTO": None, "EMISSAO": None},
                                    "data": {"valor_total": 30, "vencimento": hoje, "emissao": hoje,
                                             "competencia_mes": hoje[:7],
                                             "metadata": json.dumps({"is_write_off_candidate": write_off,
                                                                     "imported_at_iso": hoje})}}}}
        planos = {"7": (1, {"dono": "1-0-7", "baixas": []})}
        dia0 = mod.impressao_do_plano(BIZ, planos, ricos(False, "2026-12-20"), "vencimento+1ano", 3, 1)
        self.assertEqual(mod.impressao_do_plano(BIZ, planos, ricos(True, "2027-12-21"), "vencimento+1ano", 3, 1), dia0)
        self.assertNotEqual(mod.impressao_do_plano(BIZ, planos, ricos(False, "2026-12-20"), "vencimento+1ano", 3, 2),
                            dia0)

    def test_impressao_cobre_quem_grava(self):
        aprovado = self.impressao("--created-by", "7")
        antes = self.estado()
        saida = self.gravar("--created-by", "8", plano=aprovado, esperado=3)
        self.assertIn(f"não é o aprovado ({aprovado})", saida)
        self.assertEqual(self.estado(), antes)

    def test_linha_nova_no_delphi_num_grupo_ja_separado_diz_para_rodar_a_carga_normal(self):
        self.gravar()
        self.delphi.con.execute(COLS_INSERT + " (7, '27-1', 1, 'A RECEBER', 'ATIVO', 'S', 9, '2025-01-01', "
                                "'2025-02-01', NULL, NULL)")
        self.delphi.con.commit()
        saida = self.rodar("--separar-colisao", "--ensaio", esperado=3)
        self.assertIn("CODIGO      7: 0 título(s) com a chave antiga (7 de 8 linhas já têm título: linha nova no "
                      "Delphi? rode a carga normal antes de separar)", saida)

    def id_baixa(self, chave):
        return self.oi.ver(f"SELECT id FROM fin_titulo_baixas WHERE business_id={BIZ} AND idempotency_key='{chave}'")[0][0]

    def ensaio_ja_separado(self, mudar, esperado):
        """Separa, aplica a mudança e roda o ensaio de novo (nada a separar: só a conferência dos separados)."""
        self.gravar()
        mudar()
        self.oi.con.commit()
        antes = self.estado()
        saida = self.rodar("--separar-colisao", "--ensaio", esperado=esperado)
        self.assertEqual(self.estado(), antes)
        return saida

    def test_estorno_feito_no_app_num_grupo_separado_so_avisa(self):
        # O app estorna com a conta da baixa e uma chave uuid, e pode ser em linha ativa.
        def estornar():
            original = self.id_baixa(f"leg-{BIZ}-1-60-1-11")
            self.oi.con.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa,"
                                " data_baixa, meio_pagamento, idempotency_key, estorno_de_id, created_by) VALUES "
                                f"({BIZ}, {self.id_titulo('1-60-1-11')}, 3, -20, '2026-12-01', 'outro', 'uuid-a', "
                                f"{original}, 1)")
        saida = self.ensaio_ja_separado(estornar, 0)
        self.assertIn("[AVISO] mudou depois da separação", saida)
        self.assertIn("estrutura 0", saida)

    def test_pagamento_parcial_no_app_num_grupo_separado_so_avisa(self):
        # O app baixa o valor do título, guarda o de antes em metadata e cria o "restante" com o mesmo legacy_id.
        def parcial():
            t = self.id_titulo("1-31-1-8")
            valor, meta = self.oi.ver(f"SELECT valor_total, metadata FROM fin_titulos WHERE id={t}")[0]
            meta = json.loads(meta)
            restante = self.oi.con.execute(
                "INSERT INTO fin_titulos (business_id, numero, tipo, status, cliente_descricao, valor_total, valor_aberto,"
                " emissao, vencimento, competencia_mes, origem, legacy_id, metadata, created_by, created_at, updated_at)"
                " SELECT business_id, 'APP-9', tipo, 'aberto', cliente_descricao, 1, 1, emissao, vencimento,"
                f" competencia_mes, 'manual', legacy_id, ?, 1, created_at, updated_at FROM fin_titulos WHERE id={t}",
                (json.dumps({"restante_de": t}),)).lastrowid
            meta.update({"valor_antes_parcial": float(valor), "restante_id": restante})
            self.oi.con.execute("UPDATE fin_titulos SET valor_total=?, metadata=? WHERE id=?",
                                (float(valor) - 1, json.dumps(meta), t))
            self.oi.con.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa,"
                                " data_baixa, meio_pagamento, idempotency_key, created_by) VALUES "
                                f"({BIZ}, {t}, 3, {float(valor) - 1}, '2026-12-01', 'pix', 'uuid-b', 1)")
        saida = self.ensaio_ja_separado(parcial, 0)
        self.assertIn("estrutura 0", saida)
        self.assertIn("[AVISO] mudou depois da separação", saida)

    def test_baixa_do_importador_movida_de_titulo_bloqueia(self):
        saida = self.ensaio_ja_separado(lambda: self.oi.con.execute(
            f"UPDATE fin_titulo_baixas SET titulo_id={self.id_titulo('1-81-1-13')} "
            f"WHERE idempotency_key='leg-{BIZ}-1-60-1-11'"), 3)
        self.assertIn("'1-60-1-11: baixa do importador em outro título'", saida)
        auditoria = sorted(Path(self.dir.name).glob("audit-financeiro-biz98-*.json"))[-1]
        sep = json.loads(auditoria.read_text(encoding="utf-8"))["stats"]["separacao"]["ja_separados"]
        self.assertIn("1-60-1-11: baixa do importador em outro título", sep["estrutura"])

    def test_perda_movida_para_outra_linha_bloqueia(self):
        saida = self.ensaio_ja_separado(lambda: self.oi.con.execute(
            f"UPDATE fin_titulo_baixas SET titulo_id={self.id_titulo('1-31-1-8')} "
            f"WHERE idempotency_key='perda-{BIZ}-1-0-7'"), 3)
        self.assertIn("'1-0-7: perda do importador em outro título'", saida)

    def test_segunda_baixa_com_cara_de_importador_bloqueia(self):
        saida = self.ensaio_ja_separado(lambda: self.oi.con.execute(
            "INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, data_baixa,"
            " meio_pagamento, idempotency_key, observacoes, created_by) VALUES "
            f"({BIZ}, {self.id_titulo('1-60-1-11')}, 1, 20, '2018-05-05', 'outro', 'leg-velha-x',"
            " 'Importado de FINANCEIRO Delphi PK=1-60-1-11', 1)"), 3)
        self.assertIn("'1-60-1-11: baixa do importador fora da chave'", saida)

    def test_baixa_do_importador_sumida_bloqueia(self):
        saida = self.ensaio_ja_separado(lambda: self.oi.con.execute(
            f"UPDATE fin_titulo_baixas SET idempotency_key='app-z', observacoes='x' "
            f"WHERE idempotency_key='leg-{BIZ}-1-20-1-7'"), 3)
        self.assertIn("'1-20-1-7: baixa do importador faltando'", saida)

    def test_estrutura_de_grupo_separado_bate_sem_mudanca(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        self.assertEqual(mod.estrutura_ja_separados(self.oi, BIZ, ricos), [])
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET conta_bancaria_id=3 WHERE idempotency_key='est-{BIZ}-1-23-1-7'")
        self.assertEqual(mod.estrutura_ja_separados(self.oi, BIZ, ricos), ["1-23-1-7: estorno do importador"])

    def test_estrutura_de_grupo_separado_acusa_cada_campo(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        casos = (
            (f"UPDATE fin_titulos SET tipo='pagar' WHERE business_id={BIZ} AND legacy_id='1-20-1-7'", "1-20-1-7: tipo"),
            (f"UPDATE fin_titulos SET vencimento='2014-05-02' WHERE business_id={BIZ} AND legacy_id='1-20-1-7'",
             "1-20-1-7: vencimento"),
            (f"UPDATE fin_titulos SET status='quitado' WHERE business_id={BIZ} AND legacy_id='1-23-1-7'",
             "1-23-1-7: cancelamento"),
            (f"UPDATE fin_titulos SET legacy_id='1-20-1-7' WHERE business_id={BIZ} AND legacy_id='1-22-1-7'",
             "1-22-1-7: 0 títulos"),
            # Sem o estorno, a baixa da linha cancelada volta a contar como paga.
            (f"UPDATE fin_titulo_baixas SET estorno_de_id=NULL, idempotency_key='app-e' "
             f"WHERE idempotency_key='est-{BIZ}-1-23-1-7'", "1-23-1-7: baixa do importador ativa onde não devia"),
        )
        for sql, erro in casos:
            with self.subTest(erro):
                self.oi.con.execute("SAVEPOINT x")
                self.oi.con.execute(sql)
                self.assertIn(erro, mod.estrutura_ja_separados(self.oi, BIZ, ricos))
                self.oi.con.execute("ROLLBACK TO x")

    def registrar_no_app(self, legacy_id, *campos):
        """O que o model Titulo grava no activity_log quando o app muda status/valor/vencimento."""
        props = json.dumps({"attributes": {c: "x" for c in campos}, "old": {c: "y" for c in campos}})
        self.oi.con.execute("INSERT INTO activity_log (log_name, description, subject_id, subject_type, business_id,"
                            " causer_id, properties) VALUES ('financeiro.titulo', 'updated', ?, ?, NULL, 5, ?)",
                            (self.id_titulo(legacy_id), carregar().TITULO_MORPH, props))

    def test_alteracao_no_app_vencimento_e_valor_so_avisa(self):
        # "Alterar" do app: renegocia vencimento e valor; o model registra os dois campos no activity_log.
        def alterar():
            self.oi.con.execute(f"UPDATE fin_titulos SET vencimento='2030-01-10', valor_total=valor_total+5, "
                                f"updated_by=5 WHERE business_id={BIZ} AND legacy_id='1-31-1-8'")
            self.registrar_no_app("1-31-1-8", "vencimento", "valor_total")
        saida = self.ensaio_ja_separado(alterar, 0)
        self.assertIn("estrutura 0", saida)
        self.assertIn("[AVISO] mudou depois da separação", saida)

    def test_parcial_restante_apagado_e_retorno_no_app_so_avisa(self):
        # Pagamento parcial, restante apagado e "retornar": valor abaixo do Delphi, sem valor_antes_parcial.
        def retornar():
            self.oi.con.execute(f"UPDATE fin_titulos SET valor_total=valor_total-1, status='aberto', updated_by=5 "
                                f"WHERE business_id={BIZ} AND legacy_id='1-31-1-8'")
            self.registrar_no_app("1-31-1-8", "valor_total", "status")
        saida = self.ensaio_ja_separado(retornar, 0)
        self.assertIn("estrutura 0", saida)

    def copiar_titulo_apagado(self, legacy_id):
        t = self.id_titulo(legacy_id)
        self.oi.con.execute(
            "INSERT INTO fin_titulos (business_id, numero, tipo, status, cliente_descricao, valor_total, valor_aberto,"
            " emissao, vencimento, competencia_mes, origem, legacy_id, metadata, created_by, created_at, updated_at,"
            " deleted_at) SELECT business_id, 'APAG-1', tipo, status, cliente_descricao, valor_total, valor_aberto,"
            " emissao, vencimento, competencia_mes, origem, legacy_id, metadata, 1, created_at, updated_at,"
            f" '2026-01-01 00:00:00' FROM fin_titulos WHERE id={t}")

    def test_titulo_apagado_no_app_num_grupo_separado_fica_fora_com_nome(self):
        saida = self.ensaio_ja_separado(lambda: self.copiar_titulo_apagado("1-60-1-11"), 3)
        self.assertIn("CODIGO     11: indeterminado (1 título(s) das linhas apagado(s) no app) — fica fora", saida)

    def test_titulo_antigo_mexido_no_app_fica_fora_e_nada_e_gravado(self):
        # Excluído no app (cancelado + marcas + updated_by): separar reviveria o título com o Delphi.
        meta = json.dumps({"motivo_exclusao": "duplicado", "status_antes_exclusao": "aberto"})
        self.oi.con.execute(f"UPDATE fin_titulos SET status='cancelado', metadata=?, updated_by=5 "
                            f"WHERE business_id={BIZ} AND legacy_id='8'", (meta,))
        self.oi.con.commit()
        self.assertIn("CODIGO      8: indeterminado (título antigo mexido no app) — fica fora",
                      self.rodar("--separar-colisao"))
        antes = self.estado()
        self.gravar(esperado=3)
        self.assertEqual(self.estado(), antes)

    def test_titulo_antigo_com_historico_do_app_fica_fora(self):
        self.registrar_no_app("8", "vencimento")
        self.oi.con.commit()
        self.assertIn("CODIGO      8: indeterminado (título antigo mexido no app) — fica fora",
                      self.rodar("--separar-colisao"))

    def test_edicao_do_app_entre_o_plano_e_a_trava_nao_e_sobrescrita(self):
        # O plano foi impresso sem sinal do app; o usuário renegocia o título antigo antes da trava.
        cursor_original, t10 = self.oi.cursor, self.id_titulo("10")
        feito = []

        def cursor(*a):
            cur = cursor_original(*a)
            executa = cur.execute

            def execute(sql, params=()):
                if "FOR UPDATE" in sql and "FROM fin_titulos" in sql and params and params[0] == t10 and not feito:
                    feito.append(1)
                    self.oi.con.execute(f"UPDATE fin_titulos SET vencimento='2033-03-03', updated_by=5 WHERE id={t10}")
                return executa(sql, params)
            cur.execute = execute
            return cur
        plano = self.impressao()
        antes = self.oi.ver(f"SELECT COUNT(*) FROM fin_titulos WHERE business_id={BIZ}")
        self.oi.cursor = cursor
        try:
            with self.assertRaisesRegex(RuntimeError, "título 10: mexido no app depois do plano impresso"):
                self.gravar(plano=plano)
        finally:
            self.oi.cursor = cursor_original
        self.assertTrue(feito)
        # Nada da separação ficou: o título 10 segue com a chave antiga e nenhuma linha virou título.
        # (No falso a edição do app foi pela mesma conexão e saiu junto no rollback; no banco é outra transação.)
        self.assertEqual(self.oi.ver(f"SELECT COUNT(*) FROM fin_titulos WHERE business_id={BIZ}"), antes)
        self.assertEqual(self.oi.ver(f"SELECT legacy_id FROM fin_titulos WHERE id={t10}"), [("10",)])

    def injetar_antes_da_trava(self, legacy_id, mexer):
        """Roda `mexer` logo antes do SELECT … FOR UPDATE do título antigo (a janela plano × trava)."""
        cursor_original, alvo = self.oi.cursor, self.id_titulo(legacy_id)
        feito = []

        def cursor(*a):
            cur = cursor_original(*a)
            executa = cur.execute

            def execute(sql, params=()):
                if "FOR UPDATE" in sql and "FROM fin_titulos" in sql and params and params[0] == alvo and not feito:
                    feito.append(1)
                    mexer(alvo)
                return executa(sql, params)
            cur.execute = execute
            return cur
        plano = self.impressao()
        antes = self.oi.ver(f"SELECT COUNT(*) FROM fin_titulos WHERE business_id={BIZ}")
        # As leituras do teste abrem transação na conexão reaproveitada (no MariaDB, no nível que ela tinha):
        # fecha, para a gravação começar a dela em READ COMMITTED, como na conexão nova de produção.
        self.oi.con.commit()
        self.oi.cursor = cursor
        try:
            with self.assertRaisesRegex(RuntimeError, f"título {legacy_id}: mexido no app depois do plano impresso"):
                self.gravar(plano=plano)
        finally:
            self.oi.cursor = cursor_original
        self.assertTrue(feito)
        self.assertEqual(self.oi.ver(f"SELECT COUNT(*) FROM fin_titulos WHERE business_id={BIZ}"), antes)

    def test_titulo_apagado_entre_o_plano_e_a_trava_nao_e_separado(self):
        # delete() do model: só deleted_at, sem updated_by.
        self.injetar_antes_da_trava("10", lambda t: self.oi.con.execute(
            f"UPDATE fin_titulos SET deleted_at='2026-12-01 00:00:00' WHERE id={t}"))

    def test_historico_do_app_entre_o_plano_e_a_trava_barra(self):
        mod = carregar()
        self.injetar_antes_da_trava("10", lambda t: self.oi.con.execute(
            "INSERT INTO activity_log (log_name, description, subject_id, subject_type, properties) VALUES "
            "('financeiro.titulo', 'updated', ?, ?, ?)", (t, mod.TITULO_MORPH, json.dumps({"attributes": {"x": 1}}))))

    def test_separacao_guarda_categoria_e_plano_do_titulo_antigo(self):
        # Categorização em lote do app e backfill do plano: gravam sem updated_by e sem activity_log.
        t10 = self.id_titulo("10")
        self.oi.con.execute(f"UPDATE fin_titulos SET categoria_id=77, plano_conta_id=55 WHERE id={t10}")
        self.oi.con.commit()
        self.gravar()
        self.assertEqual(self.oi.ver(f"SELECT categoria_id, plano_conta_id FROM fin_titulos WHERE id={t10}"), [(77, 55)])

    def test_conexao_pede_read_committed(self):
        self.rodar("--separar-colisao")
        self.assertEqual(getattr(self.oi, "isolamento", None), "READ COMMITTED")

    def test_titulo_antigo_so_com_updated_by_fica_fora(self):
        # Recategorizado ou cancelado em lote: só updated_by, sem marca nem histórico por título.
        self.oi.con.execute(f"UPDATE fin_titulos SET updated_by=5 WHERE business_id={BIZ} AND legacy_id='8'")
        self.oi.con.commit()
        self.assertIn("CODIGO      8: indeterminado (título antigo mexido no app) — fica fora",
                      self.rodar("--separar-colisao"))

    def test_titulo_antigo_com_boleto_emitido_no_app_fica_fora(self):
        # A emissão de boleto do app só grava metadata.boleto: sem updated_by e sem activity_log.
        t = self.id_titulo("10")
        meta = json.loads(self.oi.ver(f"SELECT metadata FROM fin_titulos WHERE id={t}")[0][0])
        meta["boleto"] = {"nosso_numero": "123", "cobranca_id": 9}
        self.oi.con.execute("UPDATE fin_titulos SET metadata=? WHERE id=?", (json.dumps(meta), t))
        self.oi.con.commit()
        self.assertIn("CODIGO     10: indeterminado (título antigo mexido no app) — fica fora",
                      self.rodar("--separar-colisao"))
        antes = self.estado()
        self.gravar(esperado=3)
        self.assertEqual(self.estado(), antes)

    def test_boleto_emitido_entre_o_plano_e_a_trava_barra(self):
        def emitir(t):
            meta = json.loads(self.oi.ver(f"SELECT metadata FROM fin_titulos WHERE id={t}")[0][0])
            meta["boleto"] = {"nosso_numero": "123"}
            self.oi.con.execute("UPDATE fin_titulos SET metadata=? WHERE id=?", (json.dumps(meta), t))
        self.injetar_antes_da_trava("10", emitir)

    def test_meio_centavo_do_delphi_confere_e_a_perda_quita_o_valor_inteiro(self):
        # Produção (164, 2026-12-20): linha paga com valor de 3 casas teve a baixa movida e a conferência,
        # que arredondava o esperado a 2 casas, acusou "pago". A coluna grava 4 casas: o esperado também.
        for l in (linha(14, "0", 2318.185, "2021-02-24", pago="2021-02-22"),
                  linha(14, "90-1", 130, "2021-02-03", pago="2021-02-03"),
                  linha(15, "95-1", 10.005, "2015-03-03"),
                  linha(15, "96-1", 5, "2015-04-04")):
            self.delphi.con.execute(f"INSERT INTO FINANCEIRO VALUES ({', '.join('?' * len(l))})", l)
        self.delphi.con.commit()
        t14 = self.titulo_antigo("14", "receber", "quitado", 130, 0, "2021-02-03", "90-1")
        self.baixa(t14, 2318.185, "2021-02-22", f"leg-{BIZ}-14")
        self.titulo_antigo("15", "receber", "aberto", 10.005, 10.005, "2015-03-03", "95-1")
        self.oi.con.commit()
        self.gravar()
        self.assertEqual(self.oi.ver(f"SELECT t.legacy_id, b.valor_baixa FROM fin_titulo_baixas b JOIN fin_titulos t "
                                     f"ON t.id=b.titulo_id WHERE b.business_id={BIZ} AND t.legacy_id IN "
                                     f"('1-0-14', '1-95-1-15', '1-96-1-15') ORDER BY t.legacy_id"),
                         [("1-0-14", 2318.185), ("1-95-1-15", 10.005), ("1-96-1-15", 5)])

    def test_simulacao_diz_o_motivo_de_cada_titulo_mexido(self):
        t = self.id_titulo("10")
        meta = json.loads(self.oi.ver(f"SELECT metadata FROM fin_titulos WHERE id={t}")[0][0])
        meta["tipo_corrigido"] = {"de": "pagar", "para": "receber"}
        self.oi.con.execute("UPDATE fin_titulos SET metadata=?, updated_by=5 WHERE id=?", (json.dumps(meta), t))
        self.oi.con.commit()
        saida = self.rodar("--separar-colisao")
        self.assertIn("motivo: updated_by, metadata.tipo_corrigido", saida)
        self.assertIn("'sinais_do_app': {'updated_by': 1, 'metadata.tipo_corrigido': 1}", saida)

    def test_titulo_da_carga_antiga_com_as_chaves_de_versao_anterior_entra_no_plano(self):
        # A carga de 2026-05 gravou delphi_boleto_nosso_nr_redacted (nome antigo): é chave do importador.
        mod = carregar()
        t = self.id_titulo("10")
        meta = json.loads(self.oi.ver(f"SELECT metadata FROM fin_titulos WHERE id={t}")[0][0])
        meta["delphi_boleto_nosso_nr_redacted"] = "***"
        self.oi.con.execute("UPDATE fin_titulos SET metadata=? WHERE id=?", (json.dumps(meta), t))
        self.oi.con.commit()
        self.assertEqual(mod.sinais_do_app({"metadata": json.dumps(meta), "updated_by": None}), [])
        self.assertNotIn("CODIGO     10: indeterminado", self.rodar("--separar-colisao"))

    def test_chaves_do_importador_cobrem_o_que_ele_grava(self):
        # Chave nova no metadata do importador sem entrar na lista faria todo título parecer mexido no app.
        mod = carregar()
        self.gravar()
        for (meta,) in self.oi.ver(f"SELECT metadata FROM fin_titulos WHERE business_id={BIZ}"):
            self.assertEqual(set(json.loads(meta)) - mod.CHAVES_DO_IMPORTADOR, set())

    def test_log_binario_em_statement_para_antes_de_tudo(self):
        self.oi.log_bin = (1, "STATEMENT")
        antes = self.estado()
        saida = self.rodar("--separar-colisao", esperado=3)
        self.assertIn("log binário em STATEMENT", saida)
        self.assertEqual(self.estado(), antes)
        self.oi.log_bin = (0, "STATEMENT")  # sem log binário o InnoDB não reclama
        self.rodar("--separar-colisao")

    def test_titulo_antigo_so_com_marca_do_app_fica_fora(self):
        self.oi.con.execute(f"UPDATE fin_titulos SET metadata=? WHERE business_id={BIZ} AND legacy_id='8'",
                            (json.dumps({"valor_antes_parcial": 1.0}),))
        self.oi.con.commit()
        self.assertIn("CODIGO      8: indeterminado (título antigo mexido no app) — fica fora",
                      self.rodar("--separar-colisao"))

    def test_campos_aceitos_so_pelo_campo_certo_do_historico(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        t = self.id_titulo("1-22-1-7")
        self.oi.con.execute("SAVEPOINT x")
        self.oi.con.execute(f"UPDATE fin_titulos SET status='cancelado', valor_total=valor_total+3, updated_by=5 "
                            f"WHERE id={t}")
        # Histórico só em texto (sem attributes) não desculpa campo nenhum.
        self.oi.con.execute("INSERT INTO activity_log (log_name, description, subject_id, subject_type, properties)"
                            " VALUES ('financeiro.app', 'Alterado: descrição', ?, ?, NULL)", (t, mod.TITULO_MORPH))
        # Log de outro sistema (não é o do Financeiro) com os mesmos campos não desculpa nada.
        self.oi.con.execute("INSERT INTO activity_log (log_name, description, subject_id, subject_type, properties)"
                            " VALUES ('default', 'updated', ?, ?, ?)",
                            (t, mod.TITULO_MORPH, json.dumps({"attributes": {"status": 1, "valor_total": 1}})))
        # Mudança só de vencimento não desculpa cancelamento nem valor.
        self.registrar_no_app("1-22-1-7", "vencimento")
        self.assertEqual(mod.estrutura_ja_separados(self.oi, BIZ, ricos),
                         ["1-22-1-7: cancelamento", "1-22-1-7: valor"])
        # O cancelamento em lote só deixa o lote no activity_log (ids em properties): desculpa o status.
        self.oi.con.execute("INSERT INTO activity_log (log_name, description, business_id, properties) VALUES "
                            "('financeiro.titulo', 'bulk_cancelar', ?, ?)",
                            (BIZ, json.dumps({"action": "cancelar", "ids": [t + 1000, t], "count": 1})))
        self.assertEqual(mod.estrutura_ja_separados(self.oi, BIZ, ricos), ["1-22-1-7: valor"])
        self.oi.con.execute("ROLLBACK TO x")
        # Lote de OUTRA empresa com o mesmo id não conta.
        self.oi.con.execute("SAVEPOINT x")
        self.oi.con.execute(f"UPDATE fin_titulos SET status='cancelado', updated_by=5 WHERE id={t}")
        self.oi.con.execute("INSERT INTO activity_log (log_name, description, business_id, properties) VALUES "
                            "('financeiro.titulo', 'bulk_cancelar', ?, ?)", (BIZ + 1, json.dumps({"ids": [t]})))
        self.assertEqual(mod.estrutura_ja_separados(self.oi, BIZ, ricos), ["1-22-1-7: cancelamento"])
        self.oi.con.execute("ROLLBACK TO x")

    def test_titulo_antigo_apagado_no_app_fica_fora_com_nome(self):
        self.oi.con.execute(f"UPDATE fin_titulos SET deleted_at='2026-01-01 00:00:00' "
                            f"WHERE business_id={BIZ} AND legacy_id='11'")
        self.oi.con.commit()
        antes = self.estado()
        saida = self.rodar("--separar-colisao")  # a simulação só mostra; gravar recusa (indeterminado)
        self.assertIn("CODIGO     11: indeterminado (título antigo apagado no app) — fica fora", saida)
        self.assertEqual(self.estado(), antes)

    def test_restante_tem_a_mesma_regra_para_json_nulo(self):
        mod = carregar()
        self.assertFalse(mod.eh_restante('{"restante_de": null}'))
        self.assertFalse(mod.eh_restante(None))
        self.assertFalse(mod.eh_restante("nao e json"))
        self.assertTrue(mod.eh_restante('{"restante_de": 5}'))
        self.assertTrue(mod.eh_restante({"restante_de": 5}))

    def test_estrutura_acusa_baixa_perda_e_estorno_do_importador_tortos(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        b = f"leg-{BIZ}-1-20-1-7"
        casos = (
            (f"UPDATE fin_titulo_baixas SET valor_baixa=valor_baixa*10 WHERE idempotency_key='{b}'",
             "1-20-1-7: valor da baixa do importador"),
            (f"UPDATE fin_titulo_baixas SET data_baixa='2030-01-01' WHERE idempotency_key='{b}'",
             "1-20-1-7: data da baixa do importador"),
            (f"UPDATE fin_titulo_baixas SET valor_baixa=valor_baixa*10 WHERE idempotency_key='perda-{BIZ}-1-0-7'",
             "1-0-7: valor da perda do importador"),
            (f"UPDATE fin_titulo_baixas SET valor_baixa=-1 WHERE idempotency_key='est-{BIZ}-1-23-1-7'",
             "1-23-1-7: estorno do importador"),
            # A linha da chave do importador virou estorno de outra baixa: não é mais a baixa da linha.
            (f"UPDATE fin_titulo_baixas SET estorno_de_id=(SELECT id FROM fin_titulo_baixas WHERE "
             f"idempotency_key='perda-{BIZ}-1-0-7') WHERE idempotency_key='{b}'",
             "1-20-1-7: baixa do importador em outro título"),
            # Linha ativa cancelada sem nenhum rastro do app: é erro de carga.
            (f"UPDATE fin_titulos SET status='cancelado' WHERE business_id={BIZ} AND legacy_id='1-22-1-7'",
             "1-22-1-7: cancelamento"),
            (f"UPDATE fin_titulos SET deleted_at='2026-01-01' WHERE business_id={BIZ} AND legacy_id='1-22-1-7'",
             "1-22-1-7: título apagado no app"),
            (f"UPDATE fin_titulo_baixas SET meio_pagamento='perda' WHERE idempotency_key='{b}'",
             "1-20-1-7: meio da baixa do importador"),
            (f"UPDATE fin_titulo_baixas SET meio_pagamento='outro' WHERE idempotency_key='perda-{BIZ}-1-0-7'",
             "1-0-7: meio da perda do importador"),
            (f"UPDATE fin_titulo_baixas SET conta_bancaria_id=1 WHERE idempotency_key='{b}'",
             "1-20-1-7: conta da baixa do importador"),
            (f"UPDATE fin_titulo_baixas SET conta_bancaria_id=3 WHERE idempotency_key='perda-{BIZ}-1-0-7'",
             "1-0-7: conta da perda do importador"),
            (f"UPDATE fin_titulo_baixas SET juros=COALESCE(juros, 0)+1 WHERE idempotency_key='{b}'",
             "1-20-1-7: juros ou desconto da baixa do importador"),
            (f"UPDATE fin_titulo_baixas SET desconto=COALESCE(desconto, 0)+1 WHERE idempotency_key='{b}'",
             "1-20-1-7: juros ou desconto da baixa do importador"),
        )
        for sql, erro in casos:
            with self.subTest(erro):
                self.oi.con.execute("SAVEPOINT x")
                self.oi.con.execute(sql)
                self.assertIn(erro, mod.estrutura_ja_separados(self.oi, BIZ, ricos))
                self.oi.con.execute("ROLLBACK TO x")
        # Só updated_by (recategorização em lote também grava): não desculpa valor, vencimento nem status.
        self.oi.con.execute("SAVEPOINT x")
        self.oi.con.execute(f"UPDATE fin_titulos SET status='cancelado', vencimento='2031-01-01', "
                            f"valor_total=valor_total+3, updated_by=5 WHERE business_id={BIZ} AND legacy_id='1-22-1-7'")
        self.assertEqual(mod.estrutura_ja_separados(self.oi, BIZ, ricos),
                         ["1-22-1-7: vencimento", "1-22-1-7: cancelamento", "1-22-1-7: valor"])
        # Com o activity_log do app para cada campo, vira aviso; um campo sem registro segue bloqueando.
        self.registrar_no_app("1-22-1-7", "status", "vencimento")
        self.assertEqual(mod.estrutura_ja_separados(self.oi, BIZ, ricos), ["1-22-1-7: valor"])
        self.registrar_no_app("1-22-1-7", "valor_total")
        self.assertEqual(mod.estrutura_ja_separados(self.oi, BIZ, ricos), [])
        self.oi.con.execute("ROLLBACK TO x")
        # Registro de OUTRO model com o mesmo id (subject_id não é único entre tabelas) não desculpa nada.
        self.oi.con.execute("SAVEPOINT x")
        self.oi.con.execute(f"UPDATE fin_titulos SET valor_total=valor_total+3 WHERE business_id={BIZ} "
                            f"AND legacy_id='1-22-1-7'")
        self.oi.con.execute("INSERT INTO activity_log (log_name, description, subject_id, subject_type, properties)"
                            " VALUES ('financeiro.titulo', 'updated', ?, 'App\\Transaction', ?)",
                            (self.id_titulo("1-22-1-7"), json.dumps({"attributes": {"valor_total": 1}})))
        self.assertEqual(mod.estrutura_ja_separados(self.oi, BIZ, ricos), ["1-22-1-7: valor"])
        self.oi.con.execute("ROLLBACK TO x")
        # Estorno do importador numa linha que o Delphi diz paga: o estorno sobra.
        torto = copy.deepcopy(ricos)
        for g in torto.values():
            if "1-23-1-7" in g:
                g["1-23-1-7"]["linha"]["status"] = "quitado"
                g["1-23-1-7"]["fin"]["STATUS"] = "ATIVO"
        self.oi.con.execute("SAVEPOINT x")
        self.oi.con.execute(f"UPDATE fin_titulos SET status='quitado' WHERE business_id={BIZ} AND legacy_id='1-23-1-7'")
        self.assertEqual(mod.estrutura_ja_separados(self.oi, BIZ, torto), ["1-23-1-7: estorno do importador"])
        self.oi.con.execute("ROLLBACK TO x")

    def test_trava_ocupada_fecha_a_conexao_e_nao_grava(self):
        self.oi.trava = "0"
        antes = self.estado()
        saida = self.gravar(plano="qualquer", esperado=3)
        self.assertIn("outra execução do importador está gravando", saida)
        self.assertEqual(self.oi.fechadas, 1)
        self.assertEqual(self.estado(), antes)

    def test_linha_cancelada_que_volta_a_valer_avisa_que_a_baixa_esta_estornada(self):
        # Depois da separação a baixa da 1-23-1-7 está estornada. Se a linha voltar a ATIVO no Delphi, a
        # carga normal não relança o pagamento (o estorno fica) e avisa.
        self.gravar()
        mudou = self.delphi.con.execute("UPDATE FINANCEIRO SET STATUS='ATIVO' WHERE CODIGO=7 AND CODPEDIDO='23-1'")
        self.assertEqual(mudou.rowcount, 1)
        self.delphi.con.commit()
        baixas = self.baixas()
        saida = self.rodar()
        self.assertIn("[AVISO] 1 baixa(s) do Delphi já estão estornadas no banco", saida)
        self.assertEqual(self.baixas(), baixas)

    def test_baixa_estornada_vai_para_a_conta_da_empresa_e_fica_fora_do_pago(self):
        # Como no app: a baixa estornada fica com a conta (aqui a da empresa, saindo da reserva) e o estorno
        # não tem conta. Relatório que segue a regra exclui os dois.
        self.gravar()
        par = self.oi.ver(f"SELECT b.conta_bancaria_id, e.conta_bancaria_id, b.valor_baixa + e.valor_baixa "
                          f"FROM fin_titulo_baixas b JOIN fin_titulo_baixas e ON e.estorno_de_id=b.id "
                          f"WHERE b.business_id={BIZ}")
        self.assertEqual(par, [(3, None, 0)])

    def test_delphi_com_duas_codempresa_nao_separa(self):
        self.delphi.con.execute(f"{COLS_INSERT} ('7', '27-1', 2, 'A RECEBER', 'ATIVO', 'S', 11, '2014-01-01', "
                                "'2014-01-01', NULL, NULL)")
        self.delphi.con.commit()
        antes = self.estado()
        saida = self.gravar(esperado=3)
        self.assertIn("mais de uma CODEMPRESA (1, 2)", saida)
        self.assertEqual(self.estado(), antes)

    def test_conferencia_acusa_baixa_numa_conta_de_outra_empresa(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        self.oi.con.execute(f"INSERT INTO fin_contas_bancarias (id, business_id, deleted_at) VALUES (50, {OUTRA}, NULL)")
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET conta_bancaria_id=50 WHERE idempotency_key='leg-{BIZ}-1-20-1-7'")
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], ["1-20-1-7: conta da baixa"])

    def test_conferencia_acusa_baixa_dividida_em_duas(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        self.oi.con.execute(f"UPDATE fin_titulo_baixas SET valor_baixa=35 WHERE idempotency_key='leg-{BIZ}-1-20-1-7'")
        self.baixa(self.id_titulo("1-20-1-7"), 35, "2014-05-30", f"leg-{BIZ}-metade")
        # A baixa extra não tem a observação da carga: a conferência acusa as duas coisas.
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0],
                         ["1-20-1-7: baixas", "1-20-1-7: observação da baixa", "1-20-1-7: chave da baixa"])

    def test_enum_com_parecido_mas_sem_perda_nao_grava(self):
        self.oi.con.execute("UPDATE information_schema.COLUMNS SET COLUMN_TYPE=?",
                            (ENUM_VELHO[:-1] + ",'perda_cambial')",))
        self.oi.con.commit()
        self.assertIn("não aceita 'perda'", self.gravar(esperado=3, target="prod"))

    def test_baixa_vai_para_a_linha_ativa_e_nao_para_a_cancelada_igual(self):
        mod = carregar()
        dia = date(2018, 5, 5)
        linhas = [{"pk": "1-60-1-11", "pedido": "60-1", "tipo": "receber", "status": "cancelado", "valor": 20.0,
                   "vencimento": dia, "datapagto": dia},
                  {"pk": "1-61-1-11", "pedido": "61-1", "tipo": "receber", "status": "quitado", "valor": 20.0,
                   "vencimento": dia, "datapagto": dia}]
        plano = mod.plano_da_colisao(linhas, {"pedido": "60-1"}, [{"id": 5, "valor_baixa": 20, "data_baixa": dia}])
        self.assertEqual(plano["baixas"], [(5, "mover", "1-61-1-11")])
        self.assertEqual(plano["baixas_novas"], [])  # a dona cancelada não ganha baixa

    def test_conferencia_acusa_cliente_competencia_emissao_e_o_valor_cru_do_delphi(self):
        mod = carregar()
        self.gravar()
        ricos = self.ricos_do_grupo_7()
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], [])
        for s in (f"UPDATE fin_titulos SET cliente_id=7 WHERE business_id={BIZ} AND legacy_id='1-20-1-7'",
                  f"UPDATE fin_titulos SET competencia_mes='1999-01' WHERE business_id={BIZ} AND legacy_id='1-23-1-7'",
                  f"UPDATE fin_titulos SET emissao='2013-01-02' WHERE business_id={BIZ} AND legacy_id='1-0-7'",  # um dia
                  f"UPDATE fin_titulo_baixas SET juros=3 WHERE business_id={BIZ} AND idempotency_key='leg-{BIZ}-1-20-1-7'"):
            self.oi.con.execute(s)
        ricos["7"]["1-25-1-7"]["fin"]["VALOR"] = 13  # o Delphi diz 13; o mapeamento (e o banco) disseram 12
        divergencias = mod.conferir_separacao(self.oi, BIZ, ricos)[0]
        for d in ("1-20-1-7: cliente_id", "1-20-1-7: juros", "1-23-1-7: competencia_mes", "1-0-7: emissao",
                  "agregado valor bruto do Delphi"):
            self.assertIn(d, divergencias)

    def test_estorno_da_linha_cancelada_nao_conta_como_pago_nos_dois_caminhos(self):
        # A baixa estornada e o estorno somem do pago na conferência linha a linha E no agregado; se só um
        # caminho os tirasse, a gravação desfaria por divergência falsa (ou esconderia uma verdadeira).
        mod = carregar()
        self.gravar()
        ricos = {"7": {pk: {"linha": l} for pk, l in resumo_delphi().items() if pk.endswith("-7")}}
        self.assertEqual(self.oi.ver(f"SELECT COUNT(*) FROM fin_titulo_baixas WHERE business_id={BIZ} "
                                     "AND estorno_de_id IS NOT NULL"), [(1,)])
        self.assertEqual(mod.conferir_separacao(self.oi, BIZ, ricos)[0], [])

    def test_conferencia_acusa_estorno_adulterado(self):
        mod = carregar()
        self.gravar()
        ricos = {"7": {pk: {"linha": l} for pk, l in resumo_delphi().items() if pk.endswith("-7")}}
        outro_titulo = self.id_titulo("1-0-7")
        for sql in ("valor_baixa=-54", "conta_bancaria_id=3", "idempotency_key='est-x'", f"titulo_id={outro_titulo}"):
            self.oi.con.execute("SAVEPOINT x")
            self.oi.con.execute(f"UPDATE fin_titulo_baixas SET {sql} WHERE idempotency_key='est-{BIZ}-1-23-1-7'")
            self.assertIn("1-23-1-7: estorno", mod.conferir_separacao(self.oi, BIZ, ricos)[0], sql)
            self.oi.con.execute("ROLLBACK TO x")

    def test_conferencia_acusa_estorno_em_linha_ativa(self):
        # Só a baixa de linha cancelada pode ser estornada pela separação.
        mod = carregar()
        self.gravar()
        ricos = {"7": {pk: {"linha": l} for pk, l in resumo_delphi().items() if pk.endswith("-7")}}
        original = self.oi.ver(f"SELECT id FROM fin_titulo_baixas WHERE idempotency_key='leg-{BIZ}-1-20-1-7'")[0][0]
        self.oi.con.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa,"
                            " data_baixa, meio_pagamento, idempotency_key, estorno_de_id, created_by)"
                            f" VALUES ({BIZ}, {self.id_titulo('1-20-1-7')}, NULL, -70, '2014-06-01', 'outro',"
                            f" 'est-{BIZ}-1-20-1-7', {original}, 1)")
        divergencias = mod.conferir_separacao(self.oi, BIZ, ricos)[0]
        self.assertIn("1-20-1-7: estorno em linha ativa", divergencias)
        self.assertIn("1-20-1-7: baixas", divergencias)  # a paga dela deixou de estar ativa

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


class CursorTiposReais(Cursor):
    def _linha(self, r):
        if r is None:
            return r
        r = list(r)
        for i, nome in enumerate(d[0] for d in self.c.description):
            if nome in ("VALOR", "JUROS", "DESCONTO") and r[i] is not None:
                r[i] = Decimal(str(r[i]))
            elif nome == "DATAPAGTO" and r[i]:
                r[i] = datetime.combine(r[i], time(14, 30))
            elif nome == "CODPEDIDO" and r[i] is not None:
                r[i] = str(r[i]).ljust(30)
        return tuple(r)


def carregar():
    spec = importlib.util.spec_from_file_location("import_financeiro_testado", PASTA / "import-financeiro.py")
    mod = importlib.util.module_from_spec(spec)
    # O leitor do Firebird importa winreg (só Windows); as funções testadas aqui não o usam.
    leitor = types.ModuleType("lib.firebird_reader")
    leitor.firebird_connect = None
    sys.path.insert(0, str(PASTA))
    try:
        with mock.patch.dict(sys.modules, {"lib.firebird_reader": leitor}):
            spec.loader.exec_module(mod)
    finally:
        sys.path.remove(str(PASTA))
    return mod


def resumo_delphi():
    """O resumo de cada linha (o mesmo formato que o importador passa ao plano), montado à parte."""
    tipos = {"A RECEBER": "receber", "A PAGAR": "pagar"}
    saida = {}
    for cod, ped, emp, tipo, status, _ativo, valor, _emissao, venc, pago, _p, _j, _d in DELPHI:
        st = "cancelado" if status.startswith("INATIVO") else ("quitado" if pago else "aberto")
        saida[f"{emp}-{ped}-{cod}"] = {"pk": f"{emp}-{ped}-{cod}", "pedido": ped, "tipo": tipos[tipo],
                                       "status": st, "valor": float(valor), "vencimento": date.fromisoformat(venc),
                                       "datapagto": date.fromisoformat(pago) if pago else None}
    return saida


if __name__ == "__main__":
    unittest.main()
