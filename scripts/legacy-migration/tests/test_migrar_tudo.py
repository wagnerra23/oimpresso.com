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
        self.filhos, self.chamadas = {}, []

        def filho(cmd, **_):
            nome = Path(cmd[1]).name
            self.chamadas.append((nome, cmd[2:]))
            self.filhos.pop(nome, None)  # ordem = última chamada de cada script
            self.filhos[nome] = cmd[2:]
            pedido = falha(nome, cmd[2:]) if callable(falha) else nome == falha
            return mock.Mock(returncode=9 if pedido else 0)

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

    def test_nota_aberta_sem_produto_para_tudo_antes_de_gravar(self):
        rc, saida = self.rodar("--target", "local")
        self.assertEqual(rc, 0, saida)
        self.assertEqual(self.chamadas[0][0], "import-compras.py")
        self.assertIn("--so-conferir", self.chamadas[0][1])
        rc, saida = self.rodar("--target", "local",
                               falha=lambda nome, args: nome == "import-compras.py" and "--so-conferir" in args)
        self.assertEqual(rc, 9, saida)
        self.assertEqual([n for n, _ in self.chamadas], ["import-compras.py"])
        self.assertIn("Nada foi migrado", saida)
        self.rodar("--target", "local", "--skip-compras")
        self.assertNotIn("import-compras.py", self.filhos)

    def test_para_se_o_local_for_de_outra_empresa_ou_houver_duvida(self):
        self.assertEqual(self.rodar("--target", "local", "--location-id", "1")[0], 5)
        self.assertNotIn("import-estoque.py", self.filhos)
        self.oi.ver("INSERT INTO business_locations VALUES (9, 98, NULL)")
        self.assertEqual(self.rodar("--target", "local")[0], 5)
        self.assertEqual(self.rodar("--target", "local", "--location-id", "9")[0], 0)

    def test_o_mesmo_mapa_de_lojas_vai_para_toda_carga_com_loja(self):
        self.oi.ver("INSERT INTO business_locations VALUES (9, 98, NULL)")
        rc, saida = self.rodar("--target", "local", "--lojas", "1:7,2:9")
        self.assertEqual(rc, 0, saida)
        com = {s for s, args in self.filhos.items() if "--lojas" in args}
        self.assertEqual(com, {"import-produtos.py", "import-vendas.py", "import-venda-itens.py", "import-financeiro.py", "import-notas-fiscais.py",
                               "enrich-produtos.py", "import-estoque.py", "import-compras.py", "conferir-carga.py"})
        for script, args in self.chamadas:
            if "--lojas" in args:
                self.assertEqual(args[args.index("--lojas") + 1], "1:7,2:9", script)
                self.assertIn('"--lojas"', (PASTA / script).read_text(encoding="utf-8"), script)
            self.assertFalse({"--location-default", "--location-id"} & set(args), script)
        # Clientes, produtos e contas: um cadastro só, carregado uma vez.
        nomes = [n for n, _ in self.chamadas]
        for script in ("import-contas-bancarias.py", "import-contacts-from-venda.py", "import-produtos.py"):
            self.assertEqual(nomes.count(script), 1, script)
        # A conferência das compras, que roda antes de tudo, já olha só as empresas do mapa.
        self.assertIn("--so-conferir", self.chamadas[0][1])
        self.assertIn("--lojas", self.chamadas[0][1])

    def test_loja_errada_no_mapa_para_antes_do_primeiro_passo(self):
        for mapa, motivo in (("1:7,2:1", "a loja 1 não é da empresa 98"), ("1:7,2:8", "a loja 8 foi apagada")):
            rc, saida = self.rodar("--target", "local", "--lojas", mapa)
            self.assertEqual((rc, self.chamadas), (5, []), saida)
            self.assertIn(motivo, saida)
        self.assertEqual(self.rodar("--lojas", "1:7", "--location-id", "7")[0], 2)

    def test_abertas_sem_produto_so_e_repassada_quando_pedida(self):
        self.rodar("--target", "local")
        self.assertFalse([a for _, a in self.chamadas if "--abertas-sem-produto" in a])
        self.rodar("--target", "local", "--abertas-sem-produto", "texto")
        com = [(n, "--so-conferir" in a) for n, a in self.chamadas if a[-2:] == ["--abertas-sem-produto", "texto"]]
        self.assertEqual(com, [("import-compras.py", True), ("import-compras.py", False)])

    def test_conferencia_roda_por_ultimo_e_reprova_a_carga(self):
        rc, saida = self.rodar("--target", "local")
        self.assertEqual(rc, 0, saida)
        self.assertEqual(list(self.filhos)[-1], "conferir-carga.py")
        rc, saida = self.rodar("--target", "local", falha="conferir-carga.py")
        self.assertEqual(rc, 9, saida)
        self.assertIn("não confere com o Delphi", saida)
        self.rodar()
        self.assertNotIn("conferir-carga.py", self.filhos)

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
