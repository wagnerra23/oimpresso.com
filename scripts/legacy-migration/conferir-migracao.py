"""
Conferência de um cliente WR2 (Firebird) × oimpresso (MySQL) — SÓ LEITURA nos dois bancos.

Roda antes da virada do cliente (Etapa 5 do plano de migração) e de novo depois de cada carga.
Quatro conferências:

  1. Títulos a receber e a pagar, um a um: PK do FINANCEIRO (empresa-pedido-codigo) × fin_titulos.legacy_id.
     Título da carga antiga (legacy_id = CODIGO) casa pelo CODIGO quando ele é único no Delphi.
     O esperado é o que o import-financeiro.py gravaria (mesmas funções, carregadas do próprio
     importador), então diferença aqui = carga faltando, velha ou alterada no oimpresso.
  2. Saldos em aberto: por tipo (receber/pagar), por dois caminhos — a soma das linhas da
     conferência 1 e uma consulta agregada direta em cada banco —, e por pessoa do Delphi.
     Também conta título aberto sem cliente ligado e cliente ligado a pessoa errada.
  3. Estoque por produto: soma de PRODUTO_ESTOQUE.ESTOQUE por CODPRODUTO × soma de
     variation_location_details.qty_available por products.officeimpresso_codigo.
     Avisa produto com saldo e enable_stock = 0 (não aparece na tela de estoque).
  4. Telas do WR2 em uso: HISTORICO (log de tela) e HISTORICO_EDITANDO (edição) agrupados por
     formulário na janela pedida, cruzados com data/telas-wr2-oimpresso.csv. Formulário fora do
     CSV sai como "sem mapeamento" — é a lista a revisar com o cliente.

Saída: resumo no terminal (contagens e totais) e CSVs com cada divergência em
output/conferencia-<biz>-<data>/. A pasta output/ não vai para o git: os CSVs têm valores e
nomes de cliente. NÃO cole valores em R$ nem nomes no PR, no commit ou em memory/.

Só leitura: o MySQL abre a sessão em `READ ONLY` (o servidor recusa qualquer escrita) e o
Firebird recebe apenas SELECT.

Uso:
    python conferir-migracao.py --alias Camargo --target-business 199
    python conferir-migracao.py --alias Camargo --target-business 199 --telas-desde 2025-11-01
    python conferir-migracao.py --selftest
"""
from __future__ import annotations

import argparse
import csv
import importlib.util
import os
import sys
from collections import defaultdict
from datetime import date, timedelta
from pathlib import Path

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

AQUI = Path(__file__).parent
sys.path.insert(0, str(AQUI))
try:
    from dotenv import load_dotenv
    load_dotenv()
except ImportError:
    pass

SITUACOES = {"existe", "parcial", "nao_existe"}  # coluna situacao de data/telas-wr2-oimpresso.csv
TOLERANCIA = 0.005  # meio centavo: abaixo disso é arredondamento de float, não divergência


def carregar(nome_arquivo: str):
    """Carrega um importador (nome com hífen) para reaproveitar as regras dele, sem copiar."""
    spec = importlib.util.spec_from_file_location(nome_arquivo.replace("-", "_")[:-3], AQUI / nome_arquivo)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)  # type: ignore[union-attr]
    return mod


# ---------------------------------------------------------------- comparação (funções puras)

def esperado_do_titulo(fin: dict, imp) -> dict | None:
    """O que o import-financeiro.py gravaria para esta linha, ou None se ele a pula."""
    if (fin.get("ATIVO") or "S").upper() == "N":
        return None
    if imp.normalize_decimal(fin.get("VALOR")) == 0:
        return None
    if imp.classify_status(fin.get("STATUS"))[0] == "skip":
        return None
    data, _ = imp.map_financeiro_to_titulo(fin, 0, {}, {}, 0, {})
    return {
        "tipo": data["tipo"], "status": data["status"],
        "valor_total": round(float(data["valor_total"]), 2),
        "valor_aberto": round(float(data["valor_aberto"]), 2),
        "pessoa": str(fin.get("PESSOA_RESPONSAVEL_CODIGO") or "").strip(),
        "codigo_wr2": str(fin["CODIGO"]).strip(),
    }


def casar_chave_antiga(esperados: dict[str, dict], gravados: dict[str, dict]) -> tuple[dict[str, dict], dict[str, int]]:
    """Passa o título da carga antiga (legacy_id = CODIGO) para a PK do Delphi, a chave de hoje.

    CODIGO repetido entre as linhas que entram não dá para casar: o título antigo juntou várias linhas.
    Ele fica com a chave antiga e volta no 2º retorno (CODIGO -> linhas), sem virar acerto falso.
    """
    pks: dict[str, list[str]] = defaultdict(list)
    for pk, esp in esperados.items():
        pks[esp["codigo_wr2"]].append(pk)
    saida, juntados = {}, {}
    for chave, got in gravados.items():
        donos = pks.get(chave, [])
        if chave not in esperados and len(donos) > 1:
            juntados[chave] = len(donos)
        antiga = chave not in esperados and len(donos) == 1 and donos[0] not in gravados
        saida[donos[0] if antiga else chave] = got
    return saida, juntados


def comparar_titulos(esperados: dict[str, dict], gravados: dict[str, dict]) -> list[dict]:
    """Uma linha por divergência. Chave = PK do FINANCEIRO (ver casar_chave_antiga)."""
    saida = []
    for cod, esp in esperados.items():
        got = gravados.get(cod)
        if got is None:
            saida.append({"codigo": cod, "problema": "falta no oimpresso", **esp})
            continue
        for campo in ("tipo", "status"):
            if esp[campo] != got[campo]:
                saida.append({"codigo": cod, "problema": f"{campo} diferente",
                              "wr2": esp[campo], "oimpresso": got[campo]})
        for campo in ("valor_total", "valor_aberto"):
            if abs(esp[campo] - got[campo]) > TOLERANCIA:
                saida.append({"codigo": cod, "problema": f"{campo} diferente",
                              "wr2": esp[campo], "oimpresso": got[campo]})
    for cod, got in gravados.items():
        if cod not in esperados:
            saida.append({"codigo": cod, "problema": "no oimpresso sem origem válida no WR2", **got})
    return saida


def saldo_por_chave(linhas: dict[str, dict], chave) -> dict:
    """Soma valor_aberto por chave(linha), só de título aberto ou parcial."""
    soma: dict = defaultdict(float)
    for linha in linhas.values():
        if linha["status"] in ("aberto", "parcial"):
            soma[chave(linha)] += linha["valor_aberto"]
    return {k: round(v, 2) for k, v in soma.items()}


def comparar_estoque(wr2: dict[str, float], oim: dict[str, dict]) -> list[dict]:
    """wr2: CODPRODUTO → saldo. oim: officeimpresso_codigo → {qty, enable_stock}."""
    saida = []
    for cod in sorted(set(wr2) | set(oim)):
        a, b = wr2.get(cod), oim.get(cod)
        if b is None:
            if abs(a or 0) > TOLERANCIA:
                saida.append({"produto": cod, "problema": "produto com saldo falta no oimpresso", "wr2": a})
            continue
        if a is None:
            a = 0.0
        if abs(a - b["qty"]) > TOLERANCIA:
            saida.append({"produto": cod, "problema": "saldo diferente", "wr2": a, "oimpresso": b["qty"]})
        if abs(b["qty"]) > TOLERANCIA and not b["enable_stock"]:
            saida.append({"produto": cod, "problema": "tem saldo mas enable_stock=0 (não aparece no estoque)",
                          "oimpresso": b["qty"]})
    return saida


def classificar_telas(uso: dict[str, dict], mapa: dict[str, dict]) -> list[dict]:
    """uso: FORMULARIO → {eventos, edicoes, ultimo}. Ordena pelo mais usado."""
    saida = []
    for form, u in uso.items():
        m = mapa.get(form)
        saida.append({
            "formulario": form, "eventos": u.get("eventos", 0), "edicoes": u.get("edicoes", 0),
            "ultimo_uso": u.get("ultimo"),
            "oimpresso": m["tela_oimpresso"] if m else "",
            "situacao": m["situacao"] if m else "sem mapeamento",
        })
    return sorted(saida, key=lambda r: -(r["eventos"] + r["edicoes"]))


def ler_mapa_telas(caminho: Path) -> dict[str, dict]:
    with caminho.open(encoding="utf-8") as f:
        return {r["formulario"].strip(): r for r in csv.DictReader(f) if r.get("formulario")}


# ---------------------------------------------------------------- leitura

def ler_firebird(fb, imp, desde: date) -> dict:
    cols = imp.get_existing_cols(fb, "FINANCEIRO")
    select = ", ".join(c if c in cols else f"CAST(NULL AS VARCHAR(1)) AS {c}" for c in imp.FINANCEIRO_COLS)
    cur = fb.cursor()
    cur.execute(f"SELECT {select} FROM FINANCEIRO")
    nomes = [d[0] for d in cur.description]
    titulos = {}
    for row in cur:
        fin = dict(zip(nomes, row))
        esp = esperado_do_titulo(fin, imp)
        if esp is not None:
            titulos[imp.legacy_id_financeiro(fin)] = esp
    # 2º caminho: agregado direto no Firebird, sem as funções do importador.
    cur.execute(
        "SELECT CASE WHEN UPPER(TIPO) CONTAINING 'RECEB' THEN 'receber' ELSE 'pagar' END, COUNT(*), SUM(VALOR) "
        "FROM FINANCEIRO WHERE DATAPAGTO IS NULL AND COALESCE(VALOR,0)<>0 AND COALESCE(UPPER(ATIVO),'S')<>'N' "
        "AND UPPER(TRIM(COALESCE(STATUS,'ATIVO'))) IN ('ATIVO','ATIVO EM ESPERA','ATIVO AGRUPADO','ATIVO PREVISAO') "
        "GROUP BY 1")
    agregado = {r[0]: (int(r[1]), round(float(r[2] or 0), 2)) for r in cur.fetchall()}
    cur.execute("SELECT CODIGO, CNPJCPF FROM PESSOAS")
    pessoas = [{"CODIGO": r[0], "CNPJCPF": r[1]} for r in cur.fetchall()]
    estoque: dict[str, float] = defaultdict(float)
    cur.execute("SELECT CODPRODUTO, ESTOQUE FROM PRODUTO_ESTOQUE WHERE CODPRODUTO IS NOT NULL")
    for cod, qtd in cur.fetchall():
        estoque[str(cod).strip()] += float(qtd or 0)
    uso: dict[str, dict] = defaultdict(dict)
    for tabela, campo in (("HISTORICO", "eventos"), ("HISTORICO_EDITANDO", "edicoes")):
        if "FORMULARIO" not in imp.get_existing_cols(fb, tabela):
            continue
        cur.execute(f"SELECT TRIM(FORMULARIO), COUNT(*), MAX(DATA) FROM {tabela} "
                    "WHERE DATA >= ? AND FORMULARIO IS NOT NULL GROUP BY 1", (desde,))
        for form, n, ultimo in cur.fetchall():
            u = uso[form]
            u[campo] = int(n)
            u["ultimo"] = max(filter(None, [u.get("ultimo"), ultimo]), default=None)
    cur.close()
    return {"titulos": titulos, "agregado": agregado, "pessoas": pessoas, "estoque": dict(estoque), "uso": dict(uso)}


def ler_mysql(my, biz: int) -> dict:
    with my.cursor() as cur:
        cur.execute("SET SESSION TRANSACTION READ ONLY")
        cur.execute("START TRANSACTION READ ONLY")
        cur.execute(
            "SELECT legacy_id AS codigo, tipo, status, valor_total, valor_aberto, cliente_id "
            "FROM fin_titulos WHERE business_id=%s AND numero LIKE 'LEG-%%' AND deleted_at IS NULL", (biz,))
        titulos = {str(r["codigo"]): {"tipo": r["tipo"], "status": r["status"],
                                 "valor_total": round(float(r["valor_total"]), 2),
                                 "valor_aberto": round(float(r["valor_aberto"]), 2),
                                 "cliente_id": r["cliente_id"]} for r in cur.fetchall()}
        cur.execute(
            "SELECT tipo, COUNT(*) AS n, SUM(valor_aberto) AS s FROM fin_titulos WHERE business_id=%s "
            "AND numero LIKE 'LEG-%%' AND deleted_at IS NULL AND status IN ('aberto','parcial') GROUP BY tipo", (biz,))
        agregado = {r["tipo"]: (int(r["n"]), round(float(r["s"] or 0), 2)) for r in cur.fetchall()}
        cur.execute("SELECT COUNT(*) AS n FROM fin_titulos WHERE business_id=%s AND numero NOT LIKE 'LEG-%%' "
                    "AND deleted_at IS NULL", (biz,))
        novos = int(cur.fetchone()["n"])
        cur.execute("SELECT id, legacy_id FROM contacts WHERE business_id=%s AND legacy_id IS NOT NULL", (biz,))
        contatos = {str(r["legacy_id"]): int(r["id"]) for r in cur.fetchall()}
        cur.execute(
            "SELECT p.officeimpresso_codigo AS cod, MAX(p.enable_stock) AS es, COALESCE(SUM(vld.qty_available),0) AS q "
            "FROM products p JOIN variations v ON v.product_id=p.id "
            "LEFT JOIN variation_location_details vld ON vld.variation_id=v.id "
            "WHERE p.business_id=%s AND p.officeimpresso_codigo IS NOT NULL AND p.deleted_at IS NULL "
            "GROUP BY p.officeimpresso_codigo", (biz,))
        estoque = {str(r["cod"]).strip(): {"qty": float(r["q"]), "enable_stock": bool(r["es"])} for r in cur.fetchall()}
        my.rollback()
    return {"titulos": titulos, "agregado": agregado, "novos": novos, "contatos": contatos, "estoque": estoque}


# ---------------------------------------------------------------- relatório

def gravar_csv(pasta: Path, nome: str, linhas: list[dict]) -> None:
    if not linhas:
        return
    campos = sorted({k for linha in linhas for k in linha})
    with (pasta / nome).open("w", encoding="utf-8", newline="") as f:
        w = csv.DictWriter(f, fieldnames=campos)
        w.writeheader()
        w.writerows(linhas)


def contar(linhas: list[dict]) -> dict[str, int]:
    c: dict[str, int] = defaultdict(int)
    for linha in linhas:
        c[linha["problema"]] += 1
    return dict(c)


def main() -> int:
    if "--selftest" in sys.argv:
        return _selftest()
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("--alias", required=True, help="apelido do banco no Delphi (Sabor Brasil = Camargo)")
    p.add_argument("--path", help="caminho do .FDB quando a máquina não tem o apelido")
    p.add_argument("--target-business", type=int, required=True)
    p.add_argument("--telas-desde", default=str(date.today() - timedelta(days=365)), help="AAAA-MM-DD")
    p.add_argument("--mysql-host", default=os.environ.get("MYSQL_HOST", "127.0.0.1"))
    p.add_argument("--mysql-port", type=int, default=int(os.environ.get("MYSQL_PORT", "3306")))
    p.add_argument("--mysql-user", default=os.environ.get("MYSQL_USER", "root"))
    p.add_argument("--mysql-password", default=os.environ.get("MYSQL_PASSWORD", ""))
    p.add_argument("--mysql-database", default=os.environ.get("MYSQL_DATABASE", "oimpresso"))
    p.add_argument("--firebird-password", default=os.environ.get("FIREBIRD_PASSWORD", "masterkey"))
    a = p.parse_args()

    import pymysql
    import pymysql.cursors
    from lib.firebird_reader import firebird_connect

    imp = carregar("import-financeiro.py")
    biz = a.target_business
    with firebird_connect(a.alias, password_override=a.firebird_password, path_override=a.path) as fb:
        wr2 = ler_firebird(fb, imp, date.fromisoformat(a.telas_desde))
    my = pymysql.connect(host=a.mysql_host, port=a.mysql_port, user=a.mysql_user, password=a.mysql_password,
                         database=a.mysql_database, charset="utf8mb4", cursorclass=pymysql.cursors.DictCursor)
    try:
        oim = ler_mysql(my, biz)
    finally:
        my.close()

    oim["titulos"], juntados = casar_chave_antiga(wr2["titulos"], oim["titulos"])

    pasta = AQUI / "output" / f"conferencia-{biz}-{date.today().isoformat()}"
    pasta.mkdir(parents=True, exist_ok=True)
    print(f"== Conferência WR2 ({a.alias}) × oimpresso (empresa {biz}) — só leitura ==")

    div_tit = comparar_titulos(wr2["titulos"], oim["titulos"])
    gravar_csv(pasta, "1-titulos.csv", div_tit)
    print(f"\n[1] Títulos: {len(wr2['titulos'])} esperados · {len(oim['titulos'])} migrados (LEG-) · "
          f"{oim['novos']} lançados direto no oimpresso (fora da conferência)")
    print(f"    divergências: {contar(div_tit) or 'nenhuma'}")

    if juntados:
        print(f"    {len(juntados)} título(s) da carga antiga juntaram {sum(juntados.values())} linhas do Delphi com o "
              "mesmo CODIGO: saem acima como falta/sem origem; separar é o import-financeiro.py --separar-colisao")

    print("\n[2] Saldo em aberto (quantidade · total)")
    soma_linhas = {k: (sum(1 for t in wr2['titulos'].values() if t['tipo'] == k and t['status'] in ('aberto', 'parcial')),
                       saldo_por_chave(wr2["titulos"], lambda t: t["tipo"]).get(k, 0.0)) for k in ("receber", "pagar")}
    for k in ("receber", "pagar"):
        print(f"    {k:8} WR2 linha a linha {soma_linhas[k]} · WR2 agregado {wr2['agregado'].get(k, (0, 0.0))} · "
              f"oimpresso {oim['agregado'].get(k, (0, 0.0))}")
    esp_p = saldo_por_chave(wr2["titulos"], lambda t: (t["tipo"], t["pessoa"]))
    got_p = saldo_por_chave({c: {**t, "pessoa": wr2["titulos"].get(c, {}).get("pessoa", "?")}
                             for c, t in oim["titulos"].items()}, lambda t: (t["tipo"], t["pessoa"]))
    div_p = [{"tipo": k[0], "pessoa_wr2": k[1], "wr2": esp_p.get(k, 0.0), "oimpresso": got_p.get(k, 0.0),
              "problema": "saldo da pessoa diferente"}
             for k in sorted(set(esp_p) | set(got_p)) if abs(esp_p.get(k, 0.0) - got_p.get(k, 0.0)) > TOLERANCIA]
    cliente_certo = imp.cliente_por_pessoa(wr2["pessoas"], oim["contatos"], imp._carregar_chave_legada())
    for cod, t in oim["titulos"].items():
        pessoa = wr2["titulos"].get(cod, {}).get("pessoa")
        if not pessoa or t["status"] not in ("aberto", "parcial"):
            continue
        if t["cliente_id"] is None:
            div_p.append({"codigo": cod, "pessoa_wr2": pessoa, "problema": "título aberto sem cliente"})
        elif cliente_certo.get(pessoa) not in (None, t["cliente_id"]):
            div_p.append({"codigo": cod, "pessoa_wr2": pessoa, "problema": "título aberto ligado a outro cliente"})
    gravar_csv(pasta, "2-saldos.csv", div_p)
    print(f"    divergências por pessoa: {contar(div_p) or 'nenhuma'}")

    div_est = comparar_estoque(wr2["estoque"], oim["estoque"])
    gravar_csv(pasta, "3-estoque.csv", div_est)
    print(f"\n[3] Estoque: {len(wr2['estoque'])} produtos no WR2 · {len(oim['estoque'])} no oimpresso")
    print(f"    divergências: {contar(div_est) or 'nenhuma'}")

    telas = classificar_telas(wr2["uso"], ler_mapa_telas(AQUI / "data" / "telas-wr2-oimpresso.csv"))
    gravar_csv(pasta, "4-telas.csv", telas)
    por_situacao: dict[str, int] = defaultdict(int)
    for t in telas:
        por_situacao[t["situacao"]] += 1
    print(f"\n[4] Telas do WR2 usadas desde {a.telas_desde}: {len(telas)} · {dict(por_situacao)}")
    for t in telas[:15]:
        print(f"    {t['eventos'] + t['edicoes']:>6}  {t['formulario']:<40} {t['situacao']:<16} {t['oimpresso']}")

    print(f"\nCSVs em {pasta} (têm valores e nomes: não vão para o git).")
    return 0


def _selftest() -> int:
    falhas = []
    esp = {"1": {"tipo": "receber", "status": "aberto", "valor_total": 10.0, "valor_aberto": 10.0, "pessoa": "7"},
           "2": {"tipo": "pagar", "status": "quitado", "valor_total": 5.0, "valor_aberto": 0.0, "pessoa": ""},
           "3": {"tipo": "receber", "status": "aberto", "valor_total": 1.0, "valor_aberto": 1.0, "pessoa": "7"}}
    got = {"1": {"tipo": "receber", "status": "aberto", "valor_total": 10.001, "valor_aberto": 10.0},
           "2": {"tipo": "receber", "status": "quitado", "valor_total": 5.0, "valor_aberto": 0.0},
           "9": {"tipo": "pagar", "status": "aberto", "valor_total": 3.0, "valor_aberto": 3.0}}
    probs = sorted((d["codigo"], d["problema"]) for d in comparar_titulos(esp, got))
    if probs != [("2", "tipo diferente"), ("3", "falta no oimpresso"), ("9", "no oimpresso sem origem válida no WR2")]:
        falhas.append(f"titulos: {probs}")
    pk = {"1-10-5": {"codigo_wr2": "5"}, "1-11-6": {"codigo_wr2": "6"}, "1-12-6": {"codigo_wr2": "6"},
          "1-13-7": {"codigo_wr2": "7"}}
    casados = casar_chave_antiga(pk, {"5": {"n": 1}, "6": {"n": 2}, "1-13-7": {"n": 3}, "99": {"n": 4}})
    if casados != ({"1-10-5": {"n": 1}, "6": {"n": 2}, "1-13-7": {"n": 3}, "99": {"n": 4}}, {"6": 2}):
        falhas.append(f"chave antiga: {casados}")
    if saldo_por_chave(esp, lambda t: t["pessoa"]) != {"7": 11.0}:
        falhas.append("saldo por pessoa")
    est = comparar_estoque({"A": 5.0, "B": 0.0, "C": 2.0}, {"A": {"qty": 5.0, "enable_stock": False},
                                                            "D": {"qty": 1.0, "enable_stock": True}})
    probs = sorted((d["produto"], d["problema"]) for d in est)
    if probs != [("A", "tem saldo mas enable_stock=0 (não aparece no estoque)"),
                 ("C", "produto com saldo falta no oimpresso"), ("D", "saldo diferente")]:
        falhas.append(f"estoque: {probs}")
    telas = classificar_telas({"TFrmA": {"eventos": 2}, "TFrmB": {"eventos": 1, "edicoes": 9}},
                              {"TFrmA": {"tela_oimpresso": "Sells/Index", "situacao": "existe"}})
    if [(t["formulario"], t["situacao"]) for t in telas] != [("TFrmB", "sem mapeamento"), ("TFrmA", "existe")]:
        falhas.append(f"telas: {telas}")
    # O mapa versionado: toda tela citada tem de existir no repositório e a situação é uma das três.
    paginas = AQUI.parent.parent / "resources" / "js" / "Pages"
    for form, linha in ler_mapa_telas(AQUI / "data" / "telas-wr2-oimpresso.csv").items():
        if linha["situacao"] not in SITUACOES:
            falhas.append(f"mapa: {form} com situação {linha['situacao']!r}")
        if linha["tela_oimpresso"] and not (paginas / linha["tela_oimpresso"]).exists():
            falhas.append(f"mapa: {form} aponta para {linha['tela_oimpresso']}, que não existe")
    # As regras de pular/mapear vêm do próprio importador: o esperado muda junto com ele.
    # O leitor Firebird exige Windows e o driver; o selftest não abre banco, então usa um leitor vazio.
    import types
    if "lib.firebird_reader" not in sys.modules:
        leitor = types.ModuleType("lib.firebird_reader")
        leitor.firebird_connect = leitor.query = None  # type: ignore[attr-defined]
        sys.modules["lib.firebird_reader"] = leitor
    imp = carregar("import-financeiro.py")
    base = {"CODIGO": 1, "VALOR": 10, "ATIVO": "S", "PESSOA_RESPONSAVEL_CODIGO": "7",
            "EMISSAO": date(2026, 1, 1), "VENCTO": date(2026, 2, 1)}
    casos = [
        ({"TIPO": "RECEBIDA", "STATUS": "ATIVO", "DATAPAGTO": date(2026, 2, 1)}, ("receber", "quitado", 0.0)),
        ({"TIPO": "A PAGAR", "STATUS": "ATIVO", "DATAPAGTO": None}, ("pagar", "aberto", 10.0)),
        ({"TIPO": "A RECEBER", "STATUS": "INATIVO CANCELADA", "DATAPAGTO": None}, ("receber", "cancelado", 10.0)),
        ({"TIPO": "A RECEBER", "STATUS": "INATIVO EXCLUIDO", "DATAPAGTO": None}, None),
        ({"TIPO": "A RECEBER", "STATUS": "ATIVO", "DATAPAGTO": None, "VALOR": 0}, None),
    ]
    for extra, quer in casos:
        r = esperado_do_titulo({**base, **extra}, imp)
        tem = None if r is None else (r["tipo"], r["status"], r["valor_aberto"])
        if tem != quer:
            falhas.append(f"esperado_do_titulo {extra}: {tem} != {quer}")
    print("selftest:", "OK" if not falhas else falhas)
    return 0 if not falhas else 1


if __name__ == "__main__":
    sys.exit(main())
