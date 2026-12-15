"""
Tipo do item, avisos "a conferir" e códigos anteriores dos produtos do Delphi.

Regras: memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md
  - tipo_item sai do MODELO (PRODUTO_TIPO.CLASSIFICACAO), nunca do nome (DESCRICAO, texto livre).
  - O nome e o modelo do Delphi servem só para decidir o tipo e o aviso: este importador não os grava
    em tipo_origem_nome/tipo_origem_modelo (UC-MIG-01, em decisão). Quando o tipo não é decidido, o
    nome e o modelo seguem no detalhe do aviso sem_tipo.
  - NCM inválido não gera aviso: a lista de produtos já filtra "sem NCM válido" e corrige em lote
    (UC-PIDX-42; revisão da Maiara em 2026-12-15, UC-MIG-05).
  - O que parece errado vem como está e ganha um aviso em product_conferencias, um por motivo.
  - Banco sem CLASSIFICACAO, ou modelo desconhecido: tipo vazio e aviso, sem adivinhar.
  - Produto sem tipo no Delphi entra como Produto, sem aviso (UC-MIG-03).
  - Tipo com nome de outro modelo não gera aviso: o dry-run lista esses tipos para o cliente corrigir
    no Delphi antes da carga, e na carga vale o modelo (UC-MIG-02).
  - Troca de código (HISTORICO.OBS 'CODIGO||ANTIGO||NOVO') vai para product_codigos_anteriores, que
    só serve de de-para para a carga das vendas ligar o código antigo ao produto novo (UC-MIG-06).
    Não aparece em tela.

Rodar DEPOIS de import-produtos.py. Na recarga, tipo já preenchido e aviso já gravado ficam como
estão: alguém pode ter corrigido ou conferido. Multi-tenant Tier 0 (ADR 0093).

Uso:
    python import-produto-tipos.py --alias X --target-business N            # só conta
    python import-produto-tipos.py --alias X --target-business N --target local
"""

from __future__ import annotations

import argparse
import os
import sys
import unicodedata
from collections import Counter
from pathlib import Path

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    sys.stderr.reconfigure(encoding="utf-8", errors="replace")

sys.path.insert(0, str(Path(__file__).parent))

from lib.firebird_reader import firebird_connect  # noqa: E402

try:
    import pymysql
    import pymysql.cursors
except ImportError:
    pymysql = None  # type: ignore

TIPO_DO_MODELO = {
    "PRODUTO": "produto", "COMPOSICAO": "produto", "PERSONALIZADO": "produto", "VARIACAO": "produto",
    "SERVICO": "servico", "MATERIAPRIMA": "materia_prima",
    "USOECONSUMO": "uso_consumo", "BEMDECONSUMO": "uso_consumo", "PATRIMONIO": "patrimonio",
}


def txt(raw) -> str:
    raw = raw.read() if hasattr(raw, "read") else raw  # BLOB de texto
    return str(raw if raw is not None else "").strip()


def chave(nome: str) -> str:
    """'Matéria-prima' → 'MATERIAPRIMA'; 'Serviços' → 'SERVICO'."""
    sem_acento = unicodedata.normalize("NFD", nome.upper())
    return "".join(c for c in sem_acento if c.isascii() and c.isalnum()).removesuffix("S")


def classificar(nome: str, modelo: str, descricao: str, tem_lista: bool) -> tuple[str | None, dict[str, str]]:
    """Devolve (tipo_item, {motivo do aviso: detalhe})."""
    # UC-MIG-03 (Maiara 2026-12-15, 3A): produto sem tipo no Delphi entra como Produto, sem aviso; é
    # como o próprio Delphi o gravava na venda. Tipo com modelo desconhecido continua com aviso.
    tipo = "produto" if not nome and not modelo else TIPO_DO_MODELO.get(modelo)
    avisos: dict[str, str] = {}
    if not descricao:
        avisos["sem_nome"] = "Veio do Delphi sem descrição"
    if tipo is None:
        avisos["sem_tipo"] = f"Tipo no Delphi: {nome or '(vazio)'}; modelo: {modelo or '(vazio)'}"
    if not tem_lista and (chave(nome) == "FORMULA" or modelo in ("COMPOSICAO", "PERSONALIZADO")):
        avisos["formula_sem_composicao"] = f"Tipo {nome or modelo} sem lista de materiais"
    if modelo == "VARIACAO":
        avisos["variacao"] = "Era variação no Delphi e entrou como produto"
    # UC-MIG-02 (Maiara 2026-12-15): nome diferente do modelo não vira aviso no produto. É corrigido no
    # Delphi ANTES da carga, pela lista de tipos_para_corrigir; na carga vale o modelo.
    return tipo, avisos


def diverge(nome: str, modelo: str) -> bool:
    """O nome do tipo é o de outro modelo ('SERVIÇO' com modelo PRODUTO)."""
    return bool(TIPO_DO_MODELO.get(modelo)) and chave(nome) in TIPO_DO_MODELO and chave(nome) != modelo


def tipos_para_corrigir(produtos: dict) -> list[tuple[str, str, int]]:
    """UC-MIG-02: [(nome, modelo, quantos produtos)] dos tipos cujo nome é o de outro modelo."""
    conta = Counter((nome, modelo) for nome, modelo, _, _ in produtos.values() if diverge(nome, modelo))
    return [(n, m, q) for (n, m), q in sorted(conta.items(), key=lambda x: -x[1])]


def codigos_anteriores(trocas: list[tuple[str, str, object]]) -> dict[str, dict[str, object]]:
    """Trocas em ordem de data → {código atual: {código antigo: data}}. Segue a corrente A→B→C."""
    atual: dict[str, dict[str, object]] = {}
    for antigo, novo, data in trocas:
        herdados = atual.pop(antigo, {})
        atual.setdefault(novo, {}).update({**herdados, antigo: data})
        atual[novo].pop(novo, None)  # voltou a um código que já tinha usado
    return atual


def ler(fb_con) -> tuple[dict, dict]:
    cur = fb_con.cursor()

    def linhas(sql: str) -> list:
        cur.execute(sql)
        return cur.fetchall()

    cur.execute("SELECT FIRST 1 * FROM PRODUTO_TIPO")
    modelo = "CLASSIFICACAO" if "CLASSIFICACAO" in {d[0] for d in cur.description} else "NULL"
    if modelo == "NULL":
        print("[AVISO] este banco não tem PRODUTO_TIPO.CLASSIFICACAO: nenhum tipo será preenchido")
    tipos = {txt(c): (txt(d), txt(m).upper()) for c, d, m in linhas(f"SELECT CODIGO, DESCRICAO, {modelo} FROM PRODUTO_TIPO")}
    com_lista = {txt(r[0]) for r in linhas("SELECT DISTINCT CODPRODUTO FROM PRODUTO_COMPOSICAO")}
    produtos = {}
    for cod, desc, tipo in linhas("SELECT CODIGO, DESCRICAO, CODPRODUTO_TIPO FROM PRODUTO"):
        nome, mod = tipos.get(txt(tipo), ("", ""))
        produtos[txt(cod)] = (nome, mod, *classificar(nome, mod, txt(desc), txt(cod) in com_lista))
    trocas = []
    for obs, data in linhas("SELECT OBS, DATA FROM HISTORICO WHERE TABELA = 'PRODUTO' ORDER BY DATA, HORA"):
        for linha in txt(obs).splitlines():
            p = [x.strip() for x in linha.split("||")]
            if len(p) == 3 and p[0] == "CODIGO" and p[1] and p[2] and p[1] != p[2]:
                trocas.append((p[1], p[2], data))
    cur.close()
    return produtos, codigos_anteriores(trocas)


def gravar(con, biz: int, produtos: dict, anteriores: dict, stats: Counter) -> None:
    with con.cursor() as cur:
        cur.execute("SELECT id, COALESCE(NULLIF(officeimpresso_codigo, ''), sku) AS cod FROM products "
                    "WHERE business_id=%s AND deleted_at IS NULL", (biz,))
        ids = {txt(r["cod"]): int(r["id"]) for r in cur.fetchall()}
        cur.execute("SELECT product_id, motivo FROM product_conferencias WHERE business_id=%s", (biz,))
        avisados = {(int(r["product_id"]), r["motivo"]) for r in cur.fetchall()}
        cur.execute("SELECT product_id, codigo FROM product_codigos_anteriores WHERE business_id=%s", (biz,))
        ja = {(int(r["product_id"]), txt(r["codigo"]).upper()) for r in cur.fetchall()}
        for cod, (_nome, _modelo, tipo, avisos) in produtos.items():
            pid = ids.get(cod)
            if pid is None:
                stats["sem produto no oimpresso"] += 1
                continue
            # UC-MIG-01: tipo_origem_* não são tocados (nem gravados, nem apagados).
            cur.execute("UPDATE products SET tipo_item=COALESCE(tipo_item, %s), updated_at=NOW() "
                        "WHERE id=%s AND business_id=%s", (tipo, pid, biz))
            for motivo, detalhe in avisos.items():
                if (pid, motivo) not in avisados:
                    cur.execute("INSERT INTO product_conferencias (business_id, product_id, motivo, detalhe, "
                                "created_at, updated_at) VALUES (%s, %s, %s, %s, NOW(), NOW())",
                                (biz, pid, motivo, detalhe[:255]))
                    stats["avisos gravados"] += 1
        for cod, antigos in anteriores.items():
            pid = ids.get(cod)
            for antigo, data in antigos.items() if pid else ():
                # O MySQL não diferencia maiúsculas no índice único.
                if (pid, antigo.upper()) not in ja:
                    ja.add((pid, antigo.upper()))
                    cur.execute("INSERT INTO product_codigos_anteriores (business_id, product_id, codigo, trocado_em, "
                                "created_at, updated_at) VALUES (%s, %s, %s, %s, NOW(), NOW())",
                                (biz, pid, antigo[:191], data))
                    stats["códigos anteriores gravados"] += 1


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--alias", required=True)
    p.add_argument("--target-business", type=int, required=True)
    p.add_argument("--target", choices=["dry-run", "local", "prod"], default="dry-run")
    p.add_argument("--confirm", action="store_true")
    args = p.parse_args()
    if args.target == "prod" and not args.confirm:
        print("[ERRO] --target prod requer --confirm", file=sys.stderr)
        return 2
    with firebird_connect(args.alias, password_override=os.environ.get("FIREBIRD_PASSWORD", "masterkey")) as fb_con:
        produtos, anteriores = ler(fb_con)

    stats: Counter = Counter()
    for _, _, tipo, avisos in produtos.values():
        stats[f"tipo {tipo or '(vazio)'}"] += 1
        stats.update(f"aviso {m}" for m in avisos)
    stats["trocas de código lidas"] = sum(len(a) for a in anteriores.values())
    if args.target != "dry-run":
        if pymysql is None:
            print("[ERRO] pymysql não instalado", file=sys.stderr)
            return 3
        con = pymysql.connect(
            host=os.environ.get("MYSQL_HOST", "127.0.0.1"), port=int(os.environ.get("MYSQL_PORT", "3306")),
            user=os.environ.get("MYSQL_USER", "root"), password=os.environ.get("MYSQL_PASSWORD", ""),
            database=os.environ.get("MYSQL_DATABASE", "oimpresso"), charset="utf8mb4",
            cursorclass=pymysql.cursors.DictCursor, autocommit=False)
        try:
            gravar(con, args.target_business, produtos, anteriores, stats)
            con.commit()
        except Exception:
            con.rollback()
            raise
        finally:
            con.close()
    print(f"== Tipos e avisos biz={args.target_business} target={args.target} · {len(produtos)} produtos ==")
    for k, v in sorted(stats.items()):
        print(f"  {k:32}: {v}")
    corrigir = tipos_para_corrigir(produtos)
    if corrigir:
        print("== Tipos para corrigir no Delphi ANTES de migrar (nome de um modelo, modelo de outro) ==")
        for nome, modelo, qtd in corrigir:
            print(f"  {nome} (modelo {modelo}): {qtd} produto(s)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
