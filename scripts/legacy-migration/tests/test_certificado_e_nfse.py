"""Certificado A1 direto do Delphi (sem mostrar segredo) e leitura do que o cliente emite de NFS-e."""
import base64
import contextlib
import csv
import importlib.util
import io
import json
import sys
import tempfile
import types
import unittest
from datetime import date
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).parent))
from falsos import PASTA, Banco  # noqa: E402

PFX = b"\x30\x82\x01\x02" + b"conteudo-ficticio" * 5
SENHA = "s3nha-ficticia"


def query(con, sql, params=()):
    cur = con.con.execute(con.traduz(sql), tuple(str(p) if isinstance(p, date) else p for p in params))
    return [dict(zip([d[0] for d in cur.description], r)) for r in cur.fetchall()]


def carregar(script, delphi):
    @contextlib.contextmanager
    def firebird_connect(*_a, **_k):
        yield delphi

    leitor = types.ModuleType("lib.firebird_reader")
    leitor.firebird_connect, leitor.query = firebird_connect, query
    leitor.get_column_names = lambda con, t: {r[1] for r in con.ver(f"PRAGMA table_info({t})")}
    with mock.patch.dict(sys.modules, {"lib.firebird_reader": leitor}):
        spec = importlib.util.spec_from_file_location("alvo", PASTA / script)
        modulo = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(modulo)
    return modulo


def executar(modulo, *args):
    saida = io.StringIO()
    with mock.patch.object(sys, "argv", ["x", *args]), contextlib.redirect_stdout(saida), contextlib.redirect_stderr(saida):
        try:
            codigo = modulo.main()
        except SystemExit as e:
            codigo = 1
            saida.write(str(e))
    return codigo, saida.getvalue()


class Certificado(unittest.TestCase):
    def preparar(self, linhas):
        fb = Banco(mysql=False)
        fb.tabela("EMPRESA", ["CODIGO", "CERTIFICADO", "CERTIFICADO_SENHA"], linhas)
        m = carregar("enviar-certificado.py", fb)
        self.chamadas = []
        m.subprocess = types.SimpleNamespace(run=lambda cmd, input: (  # noqa: A002
            self.chamadas.append((cmd, input)), types.SimpleNamespace(returncode=0))[1])
        return m

    def test_segredo_so_vai_pela_entrada_do_ssh(self):
        b64 = base64.b64encode(PFX).decode()
        m = self.preparar([(1, None, None), (5, b64[:30] + "\r\n" + b64[30:], SENHA)])
        codigo, saida = executar(m, "--alias", "X", "--target-business", "98")
        self.assertEqual(codigo, 0)
        cmd, entrada = self.chamadas[0]
        self.assertEqual(json.loads(entrada), {"pfx_base64": b64, "senha": SENHA})
        for texto in (saida, " ".join(cmd)):
            self.assertNotIn(SENHA, texto)
            self.assertNotIn(b64[:20], texto)
        self.assertTrue(cmd[-1].endswith("nfe:receber-certificado 98"))

    def test_so_grava_com_a_opcao(self):
        m = self.preparar([(5, base64.b64encode(PFX).decode(), SENHA)])
        executar(m, "--alias", "X", "--target-business", "98", "--gravar")
        self.assertTrue(self.chamadas[0][0][-1].endswith("98 --gravar"))

    def test_com_loja_o_servidor_recebe_a_loja(self):
        m = self.preparar([(5, base64.b64encode(PFX).decode(), SENHA)])
        _, saida = executar(m, "--alias", "X", "--target-business", "98", "--loja", "11", "--gravar")
        self.assertTrue(self.chamadas[0][0][-1].endswith("98 --loja=11 --gravar"))
        self.assertIn("loja 11", saida)

    def test_duas_empresas_pede_a_escolha(self):
        b64 = base64.b64encode(PFX).decode()
        m = self.preparar([(4, b64, SENHA), (5, b64, SENHA)])
        codigo, saida = executar(m, "--alias", "X", "--target-business", "98")
        self.assertEqual((codigo, self.chamadas), (1, []))
        self.assertIn("--codempresa", saida)
        self.assertEqual(executar(m, "--alias", "X", "--target-business", "98", "--codempresa", "4")[0], 0)

    def test_binario_e_campo_ilegivel(self):
        m = self.preparar([])
        self.assertEqual(m.em_base64(PFX), base64.b64encode(PFX).decode())
        self.assertEqual(m.em_base64(io.BytesIO(PFX)), base64.b64encode(PFX).decode())
        self.assertIsNone(m.em_base64("não é certificado"))
        self.assertIsNone(m.em_base64(base64.b64encode(b"outra coisa").decode()))


class Nfse(unittest.TestCase):
    def banco(self, completo=True):
        fb = Banco(mysql=False)
        fb.tabela("NOTA_FISCAL", ["CODEMPRESA", "NF_CSTAT", "NF_DT_EMISSAO"],
                  [(1, 100, "2026-06-01"), (1, 217, "2026-06-01"), (1, 100, "2020-01-01")])
        cols = ["CODIGO", "CODEMPRESA", "DT_EMISSAO", "NFSE_CODIGOVERIFICACAO", "SERVICO_CODNF_NCM", "SERVICO_ISS_RETIDO"]
        linhas = [("10", 1, "2026-06-01", "ABC", "2401", 2), ("11", 1, "2026-06-02", "DEF", "24.01", 2),
                  ("12", 1, "2026-06-03", None, "24.01", 2), ("13", 2, "2026-06-03", "GHI", "13.05", 1),
                  ("14", 2, "2020-06-03", "JKL", "13.05", 1)]
        if not completo:
            cols, linhas = cols[:3], [r[:3] for r in linhas]
        fb.tabela("VENDA", cols, linhas)
        fb.tabela("VENDA_PRODUTO", ["CODVENDA", "NF_SERVICO_ALIQUOTA"], [("10", 3.0), ("11", 3.0), ("13", 2.5)])
        return fb

    def test_separa_o_que_cada_empresa_emite(self):
        with tempfile.TemporaryDirectory() as d:
            alvo = Path(d) / "s.csv"
            codigo, saida = executar(carregar("extract-nfse.py", self.banco()), "--alias", "X", "--desde", "2026-01-01", "--out", str(alvo))
            linhas = list(csv.DictReader(alvo.open(encoding="utf-8")))
        self.assertEqual(codigo, 0)
        self.assertIn("empresa 1 do Delphi: NF-e e NFS-e · NF-e 1 · NFS-e 2", saida)
        self.assertIn("empresa 2 do Delphi: só NFS-e", saida)
        self.assertEqual({(r["empresa_delphi"], r["item_lc116"], r["aliquota_iss"], r["iss_retido"], r["notas"]) for r in linhas},
                         {("1", "24.01", "3", "2", "1"), ("2", "13.05", "2.5", "1", "1")})
        self.assertIn("SERVICO_COD_NBS", saida)  # coluna ausente é avisada, não escondida

    def test_versao_antiga_sem_nfse_avisa(self):
        with tempfile.TemporaryDirectory() as d:
            codigo, saida = executar(carregar("extract-nfse.py", self.banco(False)), "--alias", "X", "--desde", "2026-01-01", "--out", str(Path(d) / "s.csv"))
        self.assertEqual(codigo, 0)
        self.assertIn("NFSE_CODIGOVERIFICACAO", saida)

    def test_item_da_lista(self):
        f = carregar("extract-nfse.py", self.banco()).item_lc116
        self.assertEqual([f("2401"), f("24.01.01"), f("1.05"), f("49019900"), f(None)], ["24.01", "24.01", "01.05", "", ""])


if __name__ == "__main__":
    unittest.main()
