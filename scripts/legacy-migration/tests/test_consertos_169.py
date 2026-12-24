"""Consertos da simulação da empresa 169 (Extreme, cópia do Delphi de 11/12/2026).

1. Cliente que só existe na venda (sem cadastro em PESSOAS, ou funcionário) ganha contato pelo
   import-contacts-from-venda com --codempresa --so-novos, sem alterar quem veio do cadastro.
2. A carga não grava no nome de usuário de outra empresa (o usuário 1 é da WR2).
3. Descrição com byte que o WIN1252 não define (0x81) não para a leitura.
4. A baixa vai para a conta em que o Delphi a lançou (CODCONTA), não toda para a primeira conta.
5. Conta do Delphi sem nome (em branco, traços, asteriscos) não vira conta.

Documentos fictícios.
"""
import codecs
import sqlite3
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from falsos import Banco, colunas_mysql, rodar  # noqa: E402
from lib.texto_win1252 import sem_controles, win1252_aceita_os_5_bytes_sem_caractere  # noqa: E402
from lib.usuario import UsuarioForaDaEmpresa, usuario_da_empresa  # noqa: E402

BIZ = 98
OUTRA = 99
DOC_CAD = "11111111000111"  # já tem contato (veio do cadastro)  # pii-allowlist (fictício)
DOC_NOVO = "55555555000155"  # só existe na venda  # pii-allowlist (fictício)
DOC_OUTRA = "66666666000166"  # só a outra empresa do banco vende para ele  # pii-allowlist (fictício)

CONTATO = ["id INTEGER PRIMARY KEY", "business_id", "type", "contact_type", "name", "supplier_business_name",
           "cpf_cnpj", "tax_number", "ie_rg", "rua", "numero", "bairro", "zip_code", "city", "state", "country",
           "email", "mobile", "contact_status", "legacy_id", "created_by", "created_at", "updated_at"]


def usuarios(banco, *linhas):
    banco.tabela("users", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at"], linhas)
    banco.con.commit()


class Usuario(unittest.TestCase):
    def setUp(self):
        self.oi = Banco(mysql=True)
        usuarios(self.oi, (1, 1, None), (303, BIZ, None), (310, BIZ, None))

    def test_sem_created_by_usa_o_mais_antigo_da_empresa(self):
        self.assertEqual(usuario_da_empresa(self.oi.cursor(), BIZ, None), 303)

    def test_created_by_da_empresa_passa(self):
        self.assertEqual(usuario_da_empresa(self.oi.cursor(), BIZ, 310), 310)

    def test_created_by_de_outra_empresa_recusa(self):
        with self.assertRaisesRegex(UsuarioForaDaEmpresa, "é da empresa 1"):
            usuario_da_empresa(self.oi.cursor(), BIZ, 1)

    def test_empresa_sem_usuario_recusa(self):
        with self.assertRaises(UsuarioForaDaEmpresa):
            usuario_da_empresa(self.oi.cursor(), OUTRA, None)


class Win1252(unittest.TestCase):
    def test_byte_0x81_nao_para_a_leitura_e_some_do_texto(self):
        win1252_aceita_os_5_bytes_sem_caractere()
        lido = codecs.decode(b"LONA GRA\x81FICA \xc1", "cp1252")
        self.assertEqual(sem_controles(lido), "LONA GRAFICA Á")
        # Os bytes que o WIN1252 define continuam iguais.
        self.assertEqual(codecs.decode(b"\x80\x9c", "cp1252"), "€œ")


class Importadores(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.delphi = Banco(mysql=False)
        self.delphi.con = sqlite3.connect(":memory:", detect_types=sqlite3.PARSE_DECLTYPES)
        self.oi = Banco(mysql=True)

    def tearDown(self):
        self.dir.cleanup()

    def rodar(self, script, *args, esperado=0):
        codigo, saida = rodar(script, self.delphi, self.oi, "--target-business", str(BIZ),
                              "--output-dir", self.dir.name, *args)
        self.assertEqual(codigo, esperado, saida)
        return saida

    # 1. Clientes que só existem na venda
    def test_contato_da_venda_so_cria_o_que_falta_e_so_da_empresa(self):
        self.delphi.tabela("VENDA", ["CODIGO", "CODEMPRESA", "DT_EMISSAO DATE", "RESPONSAVEL_CNPJCPF",
                                     "RAZAOSOCIAL", "RESPONSAVEL_TIPO"], [
            ("V1", 1, "2026-12-01", DOC_CAD, "Nome na venda", "J"),
            ("V3", 1, "2026-12-04", DOC_CAD, "Outro nome na venda", "J"),
            ("V2", 1, "2026-12-02", DOC_NOVO, "Cliente só da venda", "J"),
            ("V9", 2, "2026-12-03", DOC_OUTRA, "Cliente da irmã", "J")])
        self.oi.tabela("contacts", CONTATO)
        self.oi.con.execute("INSERT INTO contacts (id, business_id, name, tax_number, legacy_id) "
                            f"VALUES (7, {BIZ}, 'Nome do cadastro', '{DOC_CAD}', '{DOC_CAD}')")
        usuarios(self.oi, (303, BIZ, None))
        saida = self.rodar("import-contacts-from-venda.py", "--path-override", "x:banco.fdb", "--target", "local",
                           "--codempresa", "1", "--so-novos")
        self.assertIn("Já tinham contato        : 1 documento(s)", saida)
        self.assertEqual(self.oi.ver("SELECT legacy_id, name, created_by FROM contacts ORDER BY id"), [
            (DOC_CAD, "Nome do cadastro", None), (DOC_NOVO, "Cliente só da venda", 303)])

    # 2. Usuário
    def vendas(self):
        self.delphi.tabela("VENDA", ["CODIGO", "CODEMPRESA", "DT_EMISSAO DATE", "RESPONSAVEL_CNPJCPF", "TOTAL"], [
            ("V1", 1, "2026-12-01", DOC_CAD, 10)])
        self.delphi.tabela("EQUIPAMENTO_VEICULO", ["CODIGO"])
        self.oi.tabela("vehicles", ["id INTEGER PRIMARY KEY", "business_id", "legacy_id"])
        self.oi.tabela("contacts", ["id INTEGER PRIMARY KEY", "business_id", "legacy_id", "tax_number", "is_default"],
                       [(7, BIZ, DOC_CAD, DOC_CAD, 0)])
        self.oi.tabela("transactions", colunas_mysql("transactions"))

    def test_venda_recusa_usuario_de_outra_empresa(self):
        self.vendas()
        usuarios(self.oi, (1, 1, None), (303, BIZ, None))
        saida = self.rodar("import-vendas.py", "--path-override", "x:banco.fdb", "--target", "local",
                           "--created-by", "1", esperado=2)
        self.assertIn("é da empresa 1", saida)
        self.assertEqual(self.oi.ver("SELECT count(*) FROM transactions"), [(0,)])

    def test_venda_sem_created_by_fica_com_usuario_da_empresa(self):
        self.vendas()
        usuarios(self.oi, (1, 1, None), (303, BIZ, None))
        self.rodar("import-vendas.py", "--path-override", "x:banco.fdb", "--target", "local")
        self.assertEqual(self.oi.ver("SELECT ref_no, created_by FROM transactions"), [("V1", 303)])

    # 4. Baixa na conta do Delphi
    def test_baixa_vai_para_a_conta_do_delphi(self):
        cols = ["CODIGO", "CODPEDIDO", "CODEMPRESA", "TIPO", "STATUS", "ATIVO", "VALOR", "EMISSAO DATE",
                "VENCTO DATE", "DATAPAGTO DATE", "PESSOA_RESPONSAVEL_CODIGO", "CODCONTA"]
        self.delphi.tabela("FINANCEIRO", cols, [
            (1, "10-1", "1", "RECEBIDA", "ATIVO", "S", 30, "2026-11-02", "2026-11-30", "2026-11-30", None, 2),
            (2, "11-1", "1", "RECEBIDA", "ATIVO", "S", 40, "2026-11-02", "2026-11-30", "2026-11-30", None, 99),
            (3, "12-1", "1", "RECEBIDA", "ATIVO", "S", 50, "2026-11-02", "2026-11-30", "2026-11-30", None, None)])
        self.delphi.tabela("PESSOAS", ["CODIGO", "CNPJCPF"])
        self.delphi.tabela("RDB$RELATIONS", ["RDB$RELATION_NAME"])
        self.oi.tabela("transactions", ["id INTEGER PRIMARY KEY", "business_id", "ref_no"])
        self.oi.tabela("contacts", ["id INTEGER PRIMARY KEY", "business_id", "legacy_id"])
        self.oi.tabela("accounts_legacy_map", ["business_id", "legacy_source", "legacy_id", "account_id"])
        self.oi.tabela("fin_contas_bancarias", ["id INTEGER PRIMARY KEY", "business_id", "deleted_at",
                                                "legacy_source", "legacy_id"], [
            (46, BIZ, None, None, None),                        # caixa padrão da empresa
            (60, BIZ, None, "wr-comercial-delphi", "2"),        # CONTAS.CODIGO 2 do Delphi
            (70, OUTRA, None, "wr-comercial-delphi", "99")])    # outra empresa: não serve
        self.oi.tabela("fin_titulos", colunas_mysql("fin_titulos"))
        self.oi.tabela("activity_log", colunas_mysql("activity_log"))
        self.oi.tabela("fin_titulo_baixas", colunas_mysql("fin_titulo_baixas"))
        saida = self.rodar("import-financeiro.py", "--alias", "x", "--target", "local", "--codempresa", "1")
        self.assertEqual(self.oi.ver(
            "SELECT t.legacy_id, b.conta_bancaria_id FROM fin_titulo_baixas b JOIN fin_titulos t ON t.id=b.titulo_id "
            "ORDER BY t.legacy_id"), [("1-10-1-1", 60), ("1-11-1-2", 46), ("1-12-1-3", 46)])
        self.assertIn("sem conta do Delphi (foram para a conta padrão): 2", saida)


class ContasDoDelphi(unittest.TestCase):
    def test_codempresa_leva_a_conta_sem_empresa_que_ela_usa(self):
        import importlib.util
        fb = Banco(mysql=False)
        fb.tabela("CONTAS", ["CODIGO", "DESCRICAO", "CODEMPRESA", "ATIVO"], [
            (1, "CAIXA", 1, "S"), (5, "COMPARTILHADA USADA", None, "S"), (6, "COMPARTILHADA SEM USO", None, "S"),
            (7, "DA OUTRA", 2, "S")])
        fb.tabela("FINANCEIRO", ["CODEMPRESA", "CODCONTA", "DATAPAGTO"], [
            ("1", 1, "2026-11-30"), ("1", 5, "2026-11-30"), ("2", 6, "2026-11-30"), ("1", 6, None)])
        spec = importlib.util.spec_from_file_location(
            "contas", Path(__file__).resolve().parents[1] / "import-contas-bancarias.py")
        from unittest import mock
        import types
        leitor = types.ModuleType("lib.firebird_reader")
        leitor.firebird_connect = leitor.get_versao_banco = None

        def query(con, sql, params=()):
            cur = con.cursor()
            cur.execute(sql, params)
            nomes = [d[0] for d in cur.description]
            return [dict(zip(nomes, r)) for r in cur.fetchall()]
        leitor.query = query
        with mock.patch.dict(sys.modules, {"lib.firebird_reader": leitor}):
            modulo = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(modulo)
            contas = modulo.query_contas_delphi(fb, codempresa=1)
        self.assertEqual([c["CODIGO"] for c in contas], [1, 5])

    def test_conta_sem_nome_nao_vira_conta(self):
        import importlib.util
        import types
        from unittest import mock
        spec = importlib.util.spec_from_file_location(
            "contas2", Path(__file__).resolve().parents[1] / "import-contas-bancarias.py")
        leitor = types.ModuleType("lib.firebird_reader")
        leitor.firebird_connect = leitor.get_versao_banco = leitor.query = None
        with mock.patch.dict(sys.modules, {"lib.firebird_reader": leitor}):
            modulo = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(modulo)
        contas = [{"CODIGO": 1, "DESCRICAO": "CAIXA"}, {"CODIGO": 4, "DESCRICAO": "------------"},
                  {"CODIGO": 11, "DESCRICAO": " ***** "}, {"CODIGO": 12, "DESCRICAO": "BOLETOS 23 DE MAIO"},
                  {"CODIGO": 13, "DESCRICAO": None}, {"CODIGO": 14, "DESCRICAO": "-"},
                  {"CODIGO": 15, "DESCRICAO": "M. PAGO"}]
        com, sem = modulo.separar_sem_nome(contas)
        self.assertEqual([c["CODIGO"] for c in com], [1, 12, 15])
        self.assertEqual([c["CODIGO"] for c in sem], [4, 11, 13, 14])


if __name__ == "__main__":
    unittest.main()
