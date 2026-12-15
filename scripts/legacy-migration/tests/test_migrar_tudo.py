import sys
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).parent))
from falsos import PASTA, Banco, colunas_mysql, rodar  # noqa: E402


class MigrarTudo(unittest.TestCase):
    def setUp(self):
        self.oi = Banco(mysql=True)
        self.oi.tabela("business_locations", ["id", "business_id", "deleted_at"],
                       [(1, 99, None), (7, 98, None), (8, 98, "2026-01-01")])

    def rodar(self, *args, falha=None):
        """Roda o orquestrador sem rodar os scripts filhos. Guarda {script: argumentos} em self.filhos."""
        self.filhos = {}

        def filho(cmd, **_):
            nome = Path(cmd[1]).name
            self.filhos[nome] = cmd[2:]
            return mock.Mock(returncode=9 if nome == falha else 0)

        with mock.patch("subprocess.run", filho):
            return rodar("migrar-tudo.py", None, self.oi, "--alias", "x", "--target-business", "98", *args)

    def test_ordem_e_local_da_propria_empresa(self):
        rc, saida = self.rodar("--target", "local")
        self.assertEqual(rc, 0, saida)
        ordem = list(self.filhos)
        esperada = ["import-contacts-from-venda.py", "import-produtos.py", "enrich-contacts.py", "enrich-contacts-v2.py",
                    "enrich-tipos.py", "enrich-mensagem-venda.py", "enrich-produtos.py", "enrich-produtos-completo.py",
                    "import-estoque.py", "import-compras.py"]
        self.assertEqual([s for s in ordem if s in esperada], esperada)
        for script, opcao in (("enrich-produtos.py", "--location-id"), ("import-estoque.py", "--location-default"),
                              ("import-compras.py", "--location-default")):
            args = self.filhos[script]
            self.assertEqual(args[args.index(opcao) + 1], "7")
        for script, args in self.filhos.items():
            self.assertTrue((PASTA / script).exists(), script)
            fonte = (PASTA / script).read_text(encoding="utf-8")
            for opcao in (a for a in args if a.startswith("--")):
                self.assertIn(f'"{opcao}"', fonte, f"{script} não aceita {opcao}")

    def test_para_se_o_local_for_de_outra_empresa_ou_houver_duvida(self):
        self.assertEqual(self.rodar("--target", "local", "--location-id", "1")[0], 5)
        self.assertNotIn("import-estoque.py", self.filhos)
        self.oi.ver("INSERT INTO business_locations VALUES (9, 98, NULL)")
        self.assertEqual(self.rodar("--target", "local")[0], 5)
        self.assertEqual(self.rodar("--target", "local", "--location-id", "9")[0], 0)

    def test_dry_run_nao_chama_quem_so_sabe_gravar(self):
        rc, saida = self.rodar()
        self.assertEqual(rc, 0, saida)
        self.assertEqual([s for s in self.filhos if s.startswith("enrich-")], [])
        self.assertIn("import-compras.py", self.filhos)

    def test_complemento_que_falha_nao_impede_os_outros_e_aparece_no_fim(self):
        rc, saida = self.rodar("--target", "local", falha="enrich-tipos.py")
        self.assertEqual(rc, 6)
        self.assertIn("import-compras.py", self.filhos)
        self.assertIn("faltou: enrich-tipos.py (rc=9)", saida)


class ComprasNaTabelaCerta(unittest.TestCase):
    def compras(self, itens):
        delphi = Banco(mysql=False)
        delphi.tabela("NOTA_FISCAL_ENTRADA", ["CODIGO", "ATIVO"], [(1, "S")])
        delphi.tabela("NF_ENTRADA", ["CODIGO"], [("20-1",), ("21-1",)])
        delphi.tabela("NF_ENTRADA_PRODUTOS", ["CODIGO", "CODNF_ENTRADA"], itens)
        oi = Banco(mysql=True)
        oi.tabela("contacts", ["id", "cpf_cnpj", "name", "business_id"])
        oi.tabela("products", ["id", "business_id", "officeimpresso_codigo", "deleted_at"])
        oi.tabela("variations", ["id", "product_id", "product_variation_id"])
        return rodar("import-compras.py", delphi, oi, "--alias", "x", "--target-business", "98", "--target", "local",
                     "--conferir-tabela")

    def test_para_quando_os_itens_sao_de_nf_entrada(self):
        rc, saida = self.compras([(1, "20-1"), (2, "21-1")])
        self.assertEqual(rc, 6)
        self.assertIn("Nada foi gravado", saida)


class Contatos(unittest.TestCase):
    def test_contato_sem_telefone_tambem_e_completado(self):
        delphi, oi = Banco(mysql=False), Banco(mysql=True)
        delphi.tabela("PESSOAS", ["CODIGO", "RAZAOSOCIAL", "FANTASIA", "CNPJCPF", "INSCIDENT", "CONTATO", "ENDERECO", "BAIRRO",
                                  "CEP", "UF", "FONE1", "FONE2", "EMAIL", "ATIVO", "CODCONDICAOPAGTO"],
                      [(5, "Razão", None, "11.111.111/1111-11") + (None,) * 9 + ("S", None)])  # pii-allowlist: fictício
        oi.tabela("contacts", colunas_mysql("contacts"))
        oi.ver("INSERT INTO contacts (business_id, type, tax_number, mobile, created_by) "
               "VALUES (98, 'customer', '11111111111111', '', 1)")
        rc, saida = rodar("enrich-contacts.py", delphi, oi, "--alias", "x", "--target-business", "98", "--target", "local")
        self.assertEqual(rc, 0, saida)
        self.assertEqual(oi.ver("SELECT officeimpresso_codigo, mobile FROM contacts"), [("5", "")])


if __name__ == "__main__":
    unittest.main()
