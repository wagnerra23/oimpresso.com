"""Texto maior que a coluna de contacts: corta no tamanho do banco, e o valor inteiro vai para o CSV.

O MySQL recusaria a linha inteira (o banco de mentira também recusa: ver falsos.colunas_mysql). No
enrich-contacts isso perdia o código do Delphi e o telefone de quem tinha rua ou segundo telefone comprido.
Dados fictícios.
"""
import csv
import sqlite3
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from lib.tamanhos import Cortes, tamanhos  # noqa: E402
from test_repetir_a_carga import BIZ, Base  # noqa: E402

DOC = "11111111000111"  # pii-allowlist (fictício)
RUA = "Rodovia Fictícia, quilômetro 100, " + "galpão ao lado do posto, " * 4  # 134 letras; a coluna rua guarda 80
RUA = RUA.strip()
FONES = "(00) 0000-0001 / (00) 0000-0002"  # 31 letras; tel2 guarda 20
NUMERO = "1000 FUNDOS SALA 3"  # numero guarda 10


class Tamanhos(unittest.TestCase):
    def test_o_tamanho_vem_do_banco_e_no_dry_run_do_schema(self):
        class Con:
            def cursor(self):
                return self

            __enter__ = cursor

            def __exit__(self, *_):
                return False

            def execute(self, sql):
                self.sql = sql

            def fetchall(self):
                return [{"Field": "id", "Type": "int unsigned"}, {"Field": "rua", "Type": "VARCHAR(5)"}, {"Field": "obs", "Type": "text"}]

        con = Con()
        self.assertEqual(tamanhos(con, "contacts"), {"rua": 5})
        self.assertEqual(con.sql, "SHOW COLUMNS FROM contacts")
        self.assertEqual(Cortes(con, "contacts").caber({"rua": "123456", "obs": "x" * 999, "id": 123456}, 1),
                         {"rua": "12345", "obs": "x" * 999, "id": 123456})
        self.assertEqual({c: tamanhos(None, "contacts")[c] for c in ("rua", "numero", "bairro", "tel2")},
                         {"rua": 80, "numero": 10, "bairro": 40, "tel2": 20})
        self.assertEqual(tamanhos(None, "tabela_que_nao_existe"), {})


class Contatos(Base):
    TABELAS = ("contacts",)

    def cortados(self, nome):
        arquivo = max(Path(self.dir.name).glob(f"cortados-{nome}-biz{BIZ}-*.csv"))
        with arquivo.open(encoding="utf-8") as f:
            return {r["coluna"]: (r["registro"], r["valor_inteiro"], r["gravado"]) for r in csv.DictReader(f, delimiter=";")}

    def contato(self, *colunas):
        return self.oi.ver(f"SELECT {', '.join(colunas)} FROM contacts WHERE business_id = {BIZ}")[0]

    def test_o_banco_de_mentira_recusa_texto_maior_que_a_coluna(self):
        with self.assertRaises(sqlite3.IntegrityError):
            self.gravar("contacts", business_id=BIZ, type="customer", mobile="", created_by=1, rua="x" * 81)

    def test_da_venda_a_rua_inteira_vai_para_o_endereco_vazio(self):
        self.delphi.tabela("VENDA", ["CODIGO", "RAZAOSOCIAL", "RESPONSAVEL_CNPJCPF", "RESPONSAVEL_ENDERECO", "RESPONSAVEL_NUMERO", "TELEFONE"],
                           [("1-1", "Cliente Fictício", DOC, RUA, NUMERO, "0" * 200)])
        for _ in range(2):
            saida = self.carregar("import-contacts-from-venda.py")
            self.assertEqual(self.contato("rua", "address_line_1", "numero", "mobile"), (RUA[:80], RUA, NUMERO[:10], "0" * 191))
        self.assertIn("[Cortados] 3 valor(es) maiores que a coluna de contacts", saida)
        self.assertEqual(self.cortados("contacts-from-venda"), {"rua": (DOC, RUA, RUA[:80]), "numero": (DOC, NUMERO, NUMERO[:10]),
                                                                "mobile": (DOC, "0" * 200, "0" * 191)})
        self.oi.ver("UPDATE contacts SET address_line_1 = 'Digitado aqui'")
        self.carregar("import-contacts-from-venda.py")
        self.assertEqual(self.contato("address_line_1"), ("Digitado aqui",))

    def test_do_cadastro_de_pessoas(self):
        self.delphi.tabela("PESSOAS", ["CODIGO", "RAZAOSOCIAL", "CNPJCPF", "ENDERECO", "BAIRRO", "IS_CLI"],
                           [("1", "Cliente Fictício", DOC, RUA, "b" * 50, "S")])
        self.carregar("import-contacts-from-pessoas.py")
        self.assertEqual(self.contato("rua", "address_line_1", "bairro"), (RUA[:80], RUA, "b" * 40))
        self.assertEqual(set(self.cortados("contacts-from-pessoas")), {"rua", "bairro"})

    def test_do_fornecedor_da_nota(self):
        self.delphi.tabela("NOTA_FISCAL_ENTRADA", ["CODIGO", "ATIVO", "NF_CNPJCPF_EMITENTE", "NF_RAZAOSOCIAL_EMITENTE"], [(1, "S", DOC, "f" * 200)])
        self.carregar("import-contacts-from-nfe.py")
        self.assertEqual(self.contato("name"), ("f" * 191,))
        self.assertEqual(self.cortados("contacts-from-nfe")["name"], (DOC, "f" * 200, "f" * 191))

    def test_completar_o_cadastro_nao_perde_a_linha_por_causa_da_rua_ou_do_telefone(self):
        self.delphi.tabela("PESSOAS", ["CODIGO", "RAZAOSOCIAL", "FANTASIA", "CNPJCPF", "INSCIDENT", "CONTATO", "ENDERECO", "NUMERO", "COMPLEMENTO",
                                       "BAIRRO", "CEP", "CODCIDADE", "UF", "FONE1", "FONE2", "EMAIL", "ATIVO", "CODCONDICAOPAGTO",
                                       "MENSAGEM_PARA_VENDA", "CODPESSOAS_GRUPO"],
                           [("77", "Cliente Fictício", None, DOC, None, None, RUA, NUMERO, "Fundos", "Centro", "00000-000", 4218707, "SC",
                             "0000-0001", FONES, None, "S", None, None, None)])
        self.gravar("contacts", business_id=BIZ, type="customer", mobile="", created_by=1, tax_number=DOC)
        saida = self.carregar("enrich-contacts.py")
        self.assertRegex(saida, r"errors\s+: 0")
        self.assertEqual(self.contato("officeimpresso_codigo", "mobile", "rua", "tel2", "landline"),
                         ("77", "0000-0001", RUA[:80], FONES[:20], FONES))
        self.assertEqual(self.cortados("enrich-contacts"), {"rua": ("PESSOAS 77", RUA, RUA[:80]), "tel2": ("PESSOAS 77", FONES, FONES[:20])})
        self.assertRegex(self.carregar("enrich-contacts-v2.py"), r"errors\s+: 0")
        self.assertEqual(self.contato("address_line_1", "numero", "address_line_2", "city_code"), (RUA, NUMERO[:10], "Fundos", "4218707"))


if __name__ == "__main__":
    unittest.main()
