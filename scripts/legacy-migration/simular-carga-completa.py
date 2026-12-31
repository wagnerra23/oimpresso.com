"""
Simula a carga do WR2 (Firebird) no oimpresso (MySQL) inteira, sem gravar: clientes, produtos, vendas,
itens, estoque e compras.

Mostra quanto a empresa tem hoje, quanto teria depois, o que entra, o que muda, o que sai e o que fica de
fora, com o motivo. Rodam os próprios importadores, na ordem do migrar-tudo.py, então a regra é a mesma da
carga de verdade. Eles gravam numa cópia em memória (lib/replica_em_memoria.py), que some no fim.

Não há modo de gravar. A carga aprovada roda pelo migrar-tudo.py.

Financeiro, notas fiscais, tipos, grupos e preços não entram aqui. Para clientes nos títulos, fiscal e tabelas
de preço, use o simular-cargas.py.

Terminal: só contagem. Os CSVs em output/simulacao-completa-<empresa>-<data>/ têm nomes e valores: não vão
para o git. O id de quem entra é provisório: o banco dá outro na carga de verdade.

Uso:
    python simular-carga-completa.py --path-override "servidor:D:\\...\\BANCO.FDB" --target-business 199
    python simular-carga-completa.py --alias MeuBanco --target-business 199 --clientes ambos --start-date 2026-01-01
"""
from __future__ import annotations

import argparse
import csv
import importlib.util
import json
import os
import sys
from collections import Counter
from contextlib import redirect_stderr, redirect_stdout
from datetime import datetime
from pathlib import Path
from unittest import mock

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

AQUI = Path(__file__).parent
sys.path.insert(0, str(AQUI))
try:
    from dotenv import load_dotenv
    load_dotenv()
except ImportError:
    pass

from lib.lojas import AJUDA_LOJAS, LojaRecusada, conferir_lojas, mapa_de_lojas, texto_do_mapa  # noqa: E402
from lib.replica_em_memoria import DelphiSoLeitura, LeitorMySQL, Replica, igual_no_mysql, modulos_de_simulacao  # noqa: E402
from lib.usuario import UsuarioForaDaEmpresa, usuario_da_empresa  # noqa: E402

# O que cada importador conta no próprio relatório e que a pessoa precisa saber antes de aprovar.
AVISOS = {
    "import-contacts-from-venda.py": {"skipped_no_cnpj": "cliente da venda com CPF ou CNPJ inválido (não vira cadastro)"},
    "import-contacts-from-pessoas.py": {
        "skip:sem_codigo": "pessoa sem código", "skip:documento_repetido_no_delphi": "pessoa com documento repetido no Delphi",
        "conferir:cadastro_em_dobro": "conferir: cadastro em dobro no oimpresso",
        "conferir:documento_diferente": "conferir: documento diferente no oimpresso"},
    "import-produtos.py": {"skipped": "produto sem código", "sem_unidade": "produto sem unidade (entra com a padrão)"},
    "import-vendas.py": {"skipped_no_contact": "venda sem cliente cadastrado", "sem_data": "venda sem data (entra com o dia da carga)"},
    "import-venda-itens.py": {
        "skipped_no_transaction": "item de venda que não entrou", "historico_texto": "item de venda sem produto (fica só como texto)",
        "medidas_nao_conferem": "item com medida que não confere (entra sem a medida)"},
    "import-estoque.py": {"skipped_produto_nao_encontrado": "saldo de produto que não está no oimpresso"},
    "import-compras.py": {
        "nfe_skipped_no_contact": "compra sem fornecedor cadastrado", "nfe_skipped_inativo": "compra inativa",
        "nfep_historico_texto": "item de compra sem produto (fica só como texto)"},
}

# (nome na tabela, tabela, filtro, campo somado no resumo em CSV)
QUADROS = [
    ("Clientes e fornecedores", "contacts", None, None),
    ("Produtos", "products", None, None),
    ("Vendas", "transactions", ("type", "sell"), "final_total"),
    ("Itens de venda", "transaction_sell_lines", None, "quantity"),
    ("Produtos com saldo gravado", "variation_location_details", None, "qty_available"),
    ("Compras", "transactions", ("type", "purchase"), "final_total"),
    ("Itens de compra", "purchase_lines", None, "quantity"),
]


def passos(a, local: int | None) -> list[tuple[str, list[str]]]:
    datas = [x for nome in ("start_date", "end_date") if getattr(a, nome)
             for x in ("--" + nome.replace("_", "-"), getattr(a, nome))]
    limite = ["--limit", str(a.limit)] if a.limit else []
    na_loja = ["--lojas", texto_do_mapa(a.lojas)] if a.lojas else []
    no_local = na_loja or ["--location-default", str(local)]
    autor = ["--created-by", str(a.created_by)]
    lista = []
    if a.clientes in ("pessoas", "ambos"):
        lista.append(("import-contacts-from-pessoas.py", autor))
    if a.clientes in ("vendas", "ambos"):
        lista.append(("import-contacts-from-venda.py", datas + autor))
    return lista + [
        ("import-produtos.py", ["--incluir-inativos", *autor, *na_loja]),
        ("import-vendas.py", datas + limite + autor + na_loja),
        ("import-venda-itens.py", datas + limite + na_loja),
        ("enrich-contacts.py", []),  # põe o código do Delphi no cadastro, que as compras usam
        ("import-estoque.py", limite + no_local),
        ("import-compras.py", datas + limite + no_local + autor + ["--abertas-sem-produto", a.abertas_sem_produto]),
    ]


def achar_local(replica: Replica, biz: int, pedido: int | None) -> int | None:
    """Mesma regra do migrar-tudo.py: nunca o local de outra empresa."""
    cur = replica.cursor()
    cur.execute("SELECT id FROM business_locations WHERE business_id=%s AND deleted_at IS NULL", (biz,))
    locais = [r["id"] for r in cur.fetchall()]
    if pedido is not None:
        return pedido if pedido in locais else None
    return locais[0] if len(locais) == 1 else None


def rodar(script: str, extra: list[str], a, falsos: dict, pasta: Path) -> tuple[int, dict]:
    """Roda o main() do importador com a cópia no lugar do MySQL. Devolve (código, o que ele contou)."""
    pasta.mkdir(parents=True, exist_ok=True)
    # O importador usa a conexão que já está aberta; o "-" do --path-override ele recusaria sem o caminho.
    apelido = a.alias if a.alias != "-" else "simulacao"
    args = [script, "--alias", apelido, "--target-business", str(a.target_business), "--target", "local", *extra]
    if script.startswith("import-") or script == "enrich-contacts.py":
        args += ["--output-dir", str(pasta)]
    if a.codempresa and script in ("import-contacts-from-pessoas.py", "import-contacts-from-venda.py",
                                   "import-vendas.py", "import-venda-itens.py"):
        args += ["--codempresa", str(a.codempresa)]
    spec = importlib.util.spec_from_file_location("simulado_" + script[:-3].replace("-", "_"), AQUI / script)
    modulo = importlib.util.module_from_spec(spec)
    with (pasta / "terminal.txt").open("w", encoding="utf-8") as saida, mock.patch.dict(sys.modules, falsos), \
            mock.patch.object(sys, "argv", args), redirect_stdout(saida), redirect_stderr(saida):
        spec.loader.exec_module(modulo)  # type: ignore[union-attr]
        codigo = modulo.main() or 0
    contas: dict = {}
    for arquivo in pasta.glob("audit-*.json"):
        contas = json.loads(arquivo.read_text(encoding="utf-8")).get("stats") or {}
    return codigo, contas


def medir(replica: Replica, tabela: str, filtro, campo) -> list[tuple]:
    onde = f" WHERE {filtro[0]} = '{filtro[1]}'" if filtro else ""
    soma = f"COALESCE(SUM({campo}), 0)" if campo else "0"
    return [replica.sqlite.execute(f"SELECT COUNT(*), {soma} FROM {t}{onde}").fetchone() for t in (f"antes_{tabela}", tabela)]


def codigos_parecidos(delphi: DelphiSoLeitura) -> list[list[str]]:
    """Produtos cujo código só difere no acento, na maiúscula ou no espaço do fim: o MySQL os trata como iguais."""
    cur = delphi.cursor()
    cur.execute("SELECT CODIGO FROM PRODUTO")
    grupos: dict[str, set] = {}
    for (codigo,) in cur.fetchall():
        codigo = str(codigo or "").strip()
        grupos.setdefault(igual_no_mysql(codigo), set()).add(codigo)
    return sorted(sorted(g) for g in grupos.values() if len(g) > 1)


def gravar_csv(caminho: Path, cabecalho: list[str], linhas: list) -> None:
    with caminho.open("w", encoding="utf-8", newline="") as f:
        w = csv.writer(f)
        w.writerow(cabecalho)
        w.writerows(linhas)


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("--alias", default="-", help="apelido do banco no Delphi (dispensável com --path-override)")
    p.add_argument("--path-override", help="caminho do .FDB quando a máquina não tem o apelido")
    p.add_argument("--target-business", type=int, required=True)
    p.add_argument("--clientes", choices=["vendas", "pessoas", "ambos"], default="vendas",
                   help="de onde sai o cadastro: quem está nas vendas (como o migrar-tudo.py), PESSOAS, ou os dois")
    p.add_argument("--codempresa", type=int, help="só as vendas e os clientes desta empresa do Delphi")
    p.add_argument("--location-id", type=int, help="local do estoque e das compras (obrigatório com mais de um)")
    p.add_argument("--lojas", type=mapa_de_lojas, help=AJUDA_LOJAS + " (no lugar do --location-id e do --codempresa)")
    p.add_argument("--abertas-sem-produto", choices=["bloquear", "texto"], default="bloquear",
                   help="compra aberta com item sem produto: para (padrão) ou o item entra só como texto")
    p.add_argument("--created-by", type=int, help="usuário que assinaria a carga")
    p.add_argument("--start-date", help="vendas e compras desde AAAA-MM-DD")
    p.add_argument("--end-date", help="vendas e compras até AAAA-MM-DD")
    p.add_argument("--limit", type=int, default=0, help="corta a leitura de cada passo (0 = tudo)")
    p.add_argument("--mysql-host", default=os.environ.get("MYSQL_HOST", "127.0.0.1"))
    p.add_argument("--mysql-port", type=int, default=int(os.environ.get("MYSQL_PORT", "3306")))
    p.add_argument("--mysql-user", default=os.environ.get("MYSQL_USER", "root"))
    p.add_argument("--mysql-password", default=os.environ.get("MYSQL_PASSWORD", ""))
    p.add_argument("--mysql-database", default=os.environ.get("MYSQL_DATABASE", "oimpresso"))
    p.add_argument("--firebird-password", default=os.environ.get("FIREBIRD_PASSWORD", "masterkey"))
    p.add_argument("--output-dir", default=str(AQUI / "output"))
    a = p.parse_args()
    if a.alias == "-" and not a.path_override:
        p.error("informe --alias ou --path-override")
    if a.lojas and (a.location_id is not None or a.codempresa is not None):
        p.error("--lojas não combina com --location-id nem com --codempresa")

    import pymysql
    import pymysql.cursors
    import lib.firebird_reader as leitor_firebird

    biz = a.target_business
    pasta = Path(a.output_dir) / f"simulacao-completa-{biz}-{datetime.now():%Y-%m-%d-%H%M%S}"
    leitor = LeitorMySQL(pymysql.connect(
        host=a.mysql_host, port=a.mysql_port, user=a.mysql_user, password=a.mysql_password,
        database=a.mysql_database, charset="utf8mb4", cursorclass=pymysql.cursors.DictCursor), biz)
    parou, avisos, parecidos = None, [], []
    try:
        replica = Replica(leitor)
        for _, tabela, _, _ in QUADROS:
            replica.copiar(tabela)
        try:
            conferir_lojas(replica.cursor(), biz, a.lojas or {})
        except LojaRecusada as e:
            print(f"[ERRO] {e}", file=sys.stderr)
            return 5
        local = achar_local(replica, biz, a.location_id)
        if local is None and not a.lojas:
            print("[ERRO] informe --location-id com um local desta empresa (estoque e compras)", file=sys.stderr)
            return 5
        try:
            a.created_by = usuario_da_empresa(replica.cursor(), biz, a.created_by)
        except UsuarioForaDaEmpresa as e:
            print(f"[ERRO] {e}", file=sys.stderr)
            return 2
        with leitor_firebird.firebird_connect(a.alias, password_override=a.firebird_password, path_override=a.path_override) as fb:
            delphi = DelphiSoLeitura(fb)
            falsos = modulos_de_simulacao(replica, delphi, leitor_firebird)
            parecidos = codigos_parecidos(delphi)
            for n, (script, extra) in enumerate(passos(a, local), 1):
                try:
                    codigo, contas = rodar(script, extra, a, falsos, pasta / f"{n}-{script[:-3]}")
                except Exception as e:  # noqa: BLE001 — a carga de verdade pararia aqui; o relatório diz onde
                    parou = (script, f"{type(e).__name__}: {e}")
                    break
                if codigo:
                    parou = (script, f"o importador parou com o código {codigo}")
                    break
                for chave, texto in AVISOS.get(script, {}).items():
                    if contas.get(chave):
                        avisos.append((texto, contas[chave]))
                if contas.get("fora_do_mapa"):
                    avisos.append((f"registro sem loja (CODEMPRESA vazia ou fora do --lojas) em {script}", contas["fora_do_mapa"]))
                if contas.get("campos_cortados"):
                    avisos.append((f"valor maior que a coluna, cortado (o inteiro está no CSV) em {script}", contas["campos_cortados"]))
                if contas.get("errors"):
                    avisos.append((f"erro em {script}", contas["errors"]))
    finally:
        leitor.fechar()

    print(f"== Simulação da carga, empresa {biz} (nada foi gravado) ==\n")
    print("| O quê | Hoje | Depois | Entram | Mudam | Saem |\n|---|---:|---:|---:|---:|---:|")
    resumo, campos_que_mudam, recusas = [], Counter(), Counter()
    diferencas = {t: replica.diferenca(t) for t in dict.fromkeys(q[1] for q in QUADROS)}
    for nome, tabela, filtro, campo in QUADROS:
        d = diferencas[tabela]
        e_deste = lambda l: not filtro or l[filtro[0]] == filtro[1]  # noqa: E731
        entram, saem = [l for l in d["entram"] if e_deste(l)], [l for l in d["saem"] if e_deste(l)]
        mudam = [m for m in d["mudam"] if e_deste(m[1])]
        (hoje, soma_hoje), (depois, soma_depois) = medir(replica, tabela, filtro, campo)
        print(f"| {nome} | {hoje} | {depois} | {len(entram)} | {len(mudam)} | {len(saem)} |")
        resumo.append((nome, hoje, depois, len(entram), len(mudam), len(saem), campo or "",
                       round(soma_hoje, 2) if campo else "", round(soma_depois, 2) if campo else ""))
        if d["regravados"] and filtro is None:
            avisos.append((f"{nome}: apagado e posto de volta igual (só o número interno troca)", d["regravados"]))
        for _, _, campos in mudam:
            campos_que_mudam.update((nome, c) for c in campos)
        recusas += replica.nao_cabem(tabela, entram + [m[1] for m in mudam])
        arquivo = nome.lower().replace(" ", "-")
        colunas = list(replica.tipos[tabela])
        gravar_csv(pasta / f"{arquivo}-entram.csv", colunas, [[l[c] for c in colunas] for l in entram])
        gravar_csv(pasta / f"{arquivo}-saem.csv", colunas, [[l[c] for c in colunas] for l in saem])
        gravar_csv(pasta / f"{arquivo}-mudam.csv", ["id", "campo", "antes", "depois"],
                   [(antes["id"], c, antes[c], dep[c]) for antes, dep, campos in mudam for c in campos])
    gravar_csv(pasta / "resumo.csv", ["o_que", "hoje", "depois", "entram", "mudam", "saem", "campo_somado", "soma_hoje", "soma_depois"], resumo)

    padrao, = replica.sqlite.execute(
        "SELECT COUNT(*) FROM transactions t JOIN contacts c ON c.id = t.contact_id WHERE t.type = 'sell' AND c.is_default = 1 "
        "AND t.id NOT IN (SELECT id FROM antes_transactions)").fetchone()
    if parecidos:
        avisos.append(("grupo de produtos com código que só difere no acento ou na maiúscula (cada um entra separado; "
                       "a busca do oimpresso mostra todos)", len(parecidos)))
        gravar_csv(pasta / "produtos-com-codigo-parecido.csv", ["codigos"], [[" | ".join(g)] for g in parecidos])
    if padrao:
        avisos.append(("venda sem cliente identificado (entra no cliente padrão)", padrao))

    for titulo, linhas in (("Campos que mudam em registro que já existe", [(f"{n}: {c}", q) for (n, c), q in campos_que_mudam.most_common(15)]),
                           ("Fica de fora ou pede conferência", avisos),
                           ("O banco recusaria (a carga de verdade pararia)", sorted(recusas.items()))):
        if linhas:
            print(f"\n{titulo}:")
            for texto, quantos in linhas:
                print(f"  {quantos} · {texto}")
    print(f"\nLinha a linha em {pasta} (tem nomes e valores: não vai para o git).")
    if parou:
        print(f"\n[PAROU] em {parou[0]}: {parou[1]}\nA carga de verdade pararia no mesmo ponto; os números acima vão só até ali.", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
