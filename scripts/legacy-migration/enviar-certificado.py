"""
Copia o certificado A1 do Delphi (EMPRESA.CERTIFICADO) direto para o cofre do oimpresso.

Decisão [W] 2026-12-28: direto para produção, sem ninguém ler. O .pfx e a senha saem do Firebird para
a memória deste processo e daí para a entrada padrão do SSH; quem valida, criptografa e grava é o
`php artisan nfe:receber-certificado` no servidor. Nada vai para arquivo, argumento, log ou tela: aqui
só se imprime o código da empresa no Delphi e a resposta do servidor (validade e resultado).

Uso (o padrão só confere; --gravar grava):
    python enviar-certificado.py --alias Camargo --target-business 199 --codempresa 5
    python enviar-certificado.py --alias Camargo --target-business 199 --codempresa 5 --gravar

Banco com mais de uma empresa com certificado exige --codempresa; o servidor recusa certificado vencido ou
de outro CNPJ. Empresas do Delphi que viram lojas de uma empresa só: o certificado de cada loja vai com
--loja (business_locations.id), depois de `php artisan nfe:loja-emissora`.
"""

from __future__ import annotations

import argparse
import base64
import json
import os
import subprocess
import sys
from pathlib import Path

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    sys.stderr.reconfigure(encoding="utf-8", errors="replace")

sys.path.insert(0, str(Path(__file__).resolve().parent))
from lib.firebird_reader import firebird_connect, query  # noqa: E402

# Acesso canônico: memory/reference/hostinger.md
SERVIDOR = os.environ.get("OIMPRESSO_SSH", "u906587222@148.135.133.115")
PORTA = os.environ.get("OIMPRESSO_SSH_PORTA", "65002")
CHAVE = os.environ.get("OIMPRESSO_SSH_CHAVE", str(Path.home() / ".ssh" / "id_ed25519_oimpresso"))
PASTA = "domains/oimpresso.com/public_html"


def em_base64(bruto) -> str | None:
    """O campo guarda o .pfx em base64 (texto) ou, em banco antigo, o binário. Devolve base64 limpo."""
    if bruto is None:
        return None
    if hasattr(bruto, "read"):
        bruto = bruto.read()
    dados = bruto.encode("latin-1", "ignore") if isinstance(bruto, str) else bytes(bruto)
    if dados[:1] == b"\x30":  # DER: já é o PKCS#12
        return base64.b64encode(dados).decode("ascii")
    try:
        pfx = base64.b64decode(b"".join(dados.split()), validate=True)
    except ValueError:
        return None
    return base64.b64encode(pfx).decode("ascii") if pfx[:1] == b"\x30" else None


def escolher(linhas: list[dict], codempresa: int | None) -> dict:
    if codempresa is not None:
        linhas = [r for r in linhas if int(r["CODIGO"]) == codempresa]
    if not linhas:
        raise SystemExit("Nenhuma empresa com certificado neste banco (ou o --codempresa não tem).")
    if len(linhas) > 1:
        codigos = ", ".join(str(r["CODIGO"]) for r in linhas)
        raise SystemExit(f"Mais de uma empresa com certificado ({codigos}). Escolha com --codempresa.")
    return linhas[0]


def comando(business: int, gravar: bool, loja: int | None = None) -> list[str]:
    remoto = (f"cd {PASTA} && php artisan nfe:receber-certificado {business}"
              + (f" --loja={loja}" if loja is not None else "") + (" --gravar" if gravar else ""))
    return ["ssh", "-4", "-o", "BatchMode=yes", "-o", "ConnectTimeout=900", "-o", "ServerAliveInterval=3",
            "-o", "ServerAliveCountMax=200", "-o", "ConnectionAttempts=5", "-i", CHAVE, "-p", PORTA, SERVIDOR, remoto]


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--alias", required=True)
    ap.add_argument("--path-override", help="servidor:caminho\\do\\BANCO.FDB, sem usar o registro")
    ap.add_argument("--password", help="senha do Firebird; sem ela usa o registro ou FIREBIRD_PASSWORD")
    ap.add_argument("--target-business", type=int, required=True)
    ap.add_argument("--codempresa", type=int, help="EMPRESA.CODIGO dona do certificado")
    ap.add_argument("--loja", type=int, help="business_locations.id da loja emissora dona do certificado; sem isto é o da empresa")
    ap.add_argument("--gravar", action="store_true", help="grava no cofre; sem isto só confere")
    a = ap.parse_args()

    with firebird_connect(a.alias, password_override=a.password, path_override=a.path_override) as con:
        linha = escolher(query(con, "SELECT CODIGO, CERTIFICADO, CERTIFICADO_SENHA FROM EMPRESA "
                                    "WHERE CERTIFICADO IS NOT NULL ORDER BY CODIGO"), a.codempresa)
        pfx = em_base64(linha["CERTIFICADO"])  # BLOB: lido com a conexão aberta

    if pfx is None:
        print(f"Empresa {linha['CODIGO']} do Delphi: o campo CERTIFICADO não tem um .pfx legível.", file=sys.stderr)
        return 1
    senha = linha["CERTIFICADO_SENHA"]
    if not senha:
        print(f"Empresa {linha['CODIGO']} do Delphi: certificado sem senha gravada.", file=sys.stderr)
        return 1

    print(f"Empresa {linha['CODIGO']} do Delphi → empresa {a.target_business} do oimpresso"
          f"{f', loja {a.loja}' if a.loja is not None else ''}"
          f" ({'GRAVA' if a.gravar else 'só confere'})")
    entrada = json.dumps({"pfx_base64": pfx, "senha": senha}).encode("ascii")
    return subprocess.run(comando(a.target_business, a.gravar, a.loja), input=entrada).returncode


if __name__ == "__main__":
    sys.exit(main())
