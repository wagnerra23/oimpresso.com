"""extract-regras-fiscais.py: código do ICMS pelo regime (CRT) e regra de fora do estado. Dados fictícios."""
import csv
import importlib.util
import io
import sys
import tempfile
import types
import unittest
from contextlib import contextmanager
from pathlib import Path
from unittest import mock

SCRIPT = Path(__file__).resolve().parents[1] / "extract-regras-fiscais.py"
NCM = "00000001"


def regra(cst, cfop, icms):
    return {"G": "1", "CST": cst, "CFOP": cfop, "PREDBC": None, "PICMS": icms, "CALCULA_ICMS": "S", "CALCULA_ICMS_ST": "N", "PMVAST": None,
            "PIS_PPIS": None, "COFINS_PCOFINS": None, "IPI_PIPI": None, "PIS_ST": None, "COFINS_ST": None}


NATUREZAS = {10: regra("00", "5102", 17), 20: regra("102", "5102", None), 30: regra("00", "6102", 12)}


class RegrasFiscais(unittest.TestCase):
    def extrair(self, *naturezas):
        """({(crt, uf_destino): linha do CSV}, texto impresso)."""
        @contextmanager
        def firebird_connect(*_a, **_k):
            yield None

        def query(_con, sql, params=()):
            if "RDB$DATABASE" in sql:
                return [dict.fromkeys("REIPG", 0)]
            if "FROM VENDA" in sql:
                return []
            return [{"G": "1", "NCM": NCM}] if "FROM PRODUTO" in sql else [NATUREZAS[params[0]]]

        leitor = types.ModuleType("firebird_reader")
        leitor.firebird_connect, leitor.query = firebird_connect, query
        saida = io.TextIOWrapper(io.BytesIO(), encoding="utf-8")
        with tempfile.TemporaryDirectory() as pasta:
            args = ["x", "--alias", "x", "--uf", "SC", "--out", f"{pasta}/regras.csv"]
            for n in naturezas:
                args += ["--natureza", n]
            with mock.patch.dict(sys.modules, {"firebird_reader": leitor}), mock.patch.object(sys, "argv", args), \
                    mock.patch.object(sys, "stdout", saida):
                spec = importlib.util.spec_from_file_location("regras_testado", SCRIPT)
                modulo = importlib.util.module_from_spec(spec)
                spec.loader.exec_module(modulo)
                self.assertEqual(modulo.main(), 0)
                sys.stdout.flush()
                texto = sys.stdout.buffer.getvalue().decode()
            with open(f"{pasta}/regras.csv", encoding="utf-8") as f:
                return {(r["crt"], r["uf_destino"]): r for r in csv.DictReader(f)}, texto

    def test_crt_2_usa_cst_como_o_3_e_1_e_4_usam_csosn(self):
        # A mesma natureza em dois regimes: as duas lojas podem ter regimes diferentes.
        regras, texto = self.extrair("10:2", "10:3", "20:1", "20:4")
        self.assertEqual({crt: (r["cst"], r["csosn"], r["aliquota_icms"]) for (crt, _), r in regras.items()},
                         {"2": ("00", "", "0.1700"), "3": ("00", "", "0.1700"), "1": ("", "102", "0"), "4": ("", "102", "0")})
        self.assertNotIn("pulado", texto)
        self.assertIn("ainda recusa crt 4", texto)

    def test_codigo_do_outro_regime_continua_pulado(self):
        regras, texto = self.extrair("20:2", "10:1")
        self.assertEqual(regras, {})
        self.assertEqual(texto.count("pulado nat"), 2)

    def test_natureza_de_fora_do_estado_vale_para_qualquer_outra_uf(self):
        regras, texto = self.extrair("10:3", "30:3")
        self.assertEqual({uf: (r["cfop"], r["aliquota_icms"]) for (_, uf), r in regras.items()},
                         {"SC": ("5102", "0.1700"), "": ("6102", "0.1200")})
        self.assertIn("CONFERIR 1 regra(s) interestadual(is), alíquota(s) 0.1200", texto)
        self.assertNotIn("CONFLITO", texto)
        self.assertNotIn("sairia com CFOP 6", texto)
        self.assertIn("sairia com CFOP 6", self.extrair("30:3")[1])

    def test_regime_que_nao_existe_e_recusado(self):
        for errada in ("10:5", "10", "x:3"):
            with self.subTest(errada), mock.patch.object(sys, "stderr", io.StringIO()), self.assertRaises(SystemExit):
                self.extrair(errada)


if __name__ == "__main__":
    unittest.main()
