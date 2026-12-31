"""
Fase 5+ — Importer PRODUTO Delphi WR Comercial → products + variations.

PRODUTO Delphi tem PK alfanumérica (CODIGO VARCHAR(15) — ex: "16L24/100"). Não
existe FK FK_CODPRODUTO em VENDA_PRODUTO porque é match por string.

Mapping mínimo viable (pra demo + linkage com transaction_sell_lines):
  - PRODUTO.CODIGO → products.sku + products.officeimpresso_codigo (chave usada por
    import-estoque.py, import-compras.py e conferir-migracao.py)
  - PRODUTO.DESCRICAO → products.name
  - PRODUTO.VALOR → products.unit_price (preço default tabela)
  - PRODUTO.UNIDADE → products.unit_id (cada grafia como está; a que falta é criada)
  - PRODUTO.ATIVO='S' → products.not_for_selling=0
  - PRODUTO.CODPRODUTO_TIPO → PRODUTO_TIPO.CLASSIFICACAO → products.tipo_item, já na criação
    (o nome e o modelo do Delphi não são guardados no produto: UC-MIG-01). Na recarga o
    tipo_item não é trocado: alguém pode ter corrigido. Os avisos "a conferir" seguem no
    import-produto-tipos.py, que roda depois.

Cria também 1 default `variation` por product (DUMMY variation_id 1 padrão UltimatePOS,
mas precisa criar real per product pra FK do transaction_sell_lines funcionar).

Multi-tenant Tier 0 (ADR 0093). Idempotente via (business_id, sku).
Com --incluir-inativos, PRODUTO.ATIVO≠'S' entra com products.is_inactive=1.

Uso:
    python import-produtos.py --alias "Martinho online" --target-business 164 --target prod --confirm
"""

from __future__ import annotations

import argparse
import json
import os
import sys
from datetime import datetime, timezone
from pathlib import Path

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    sys.stderr.reconfigure(encoding="utf-8", errors="replace")

sys.path.insert(0, str(Path(__file__).parent))

try:
    from dotenv import load_dotenv
    load_dotenv()
except ImportError:
    pass

from lib.saldo_custo import controla_estoque, ler_saldos  # noqa: E402
from lib.firebird_reader import firebird_connect, sem_controles  # noqa: E402
from lib.lojas import AJUDA_LOJAS, LojaRecusada, lojas_da_carga, mapa_de_lojas  # noqa: E402
from lib.usuario import UsuarioForaDaEmpresa, created_by_do_ambiente, usuario_da_empresa  # noqa: E402
from lib.produto_tipo import campos_do_tipo, ler_tipos  # noqa: E402
from lib.unidades import garantir_unidades, ler_unidades  # noqa: E402

try:
    import pymysql
    import pymysql.cursors
except ImportError:
    pymysql = None  # type: ignore

IMPORTER_VERSION = "0.2.0"
LEGACY_SOURCE = "wr-comercial-delphi"

# Cols canônicas Martinho v1404
PRODUTO_COLS = [
    "CODIGO", "DESCRICAO", "UNIDADE", "CODPRODUTO_GRUPO", "VALOR",
    "VALOR_PRAZO", "CUSTO_LOJA", "CUSTO_FABR", "ESTOQUE", "ATIVO",
    "CODNF_NCM", "CODFABRICA",
    # Sabor Brasil 2026-11-13: NCM e origem eram lidos e nunca gravados — os 141 produtos da
    # empresa 199 ficaram com o default da coluna (ncm='0'), e a NF-e não acha regra fiscal.
    "ORIGEM_MERCADORIA",
    # Sabor Brasil 2026-11-04: código de barras e CEST vão para a NF-e (UC-FNFE-61/62).
    "CODIGOEAN", "CODNF_CEST",
    # Tipo do item já na criação (decisão [W] 2026-12-15): PRODUTO_TIPO.CLASSIFICACAO.
    "CODPRODUTO_TIPO",
]


def gtin_valido(raw) -> str | None:
    """GTIN-8/12/13/14 com dígito verificador certo; o resto (códigos internos de 16 caracteres
    do Delphi, medidos no Sabor Brasil) não é código de barras e não vai para a nota."""
    g = str(raw or "").strip()
    if not g.isdigit() or len(g) not in (8, 12, 13, 14):
        return None
    soma = sum(int(d) * (3 if i % 2 == 0 else 1) for i, d in enumerate(reversed(g[:-1])))
    return g if (10 - soma % 10) % 10 == int(g[-1]) else None


def cest_valido(raw) -> str | None:
    """NF_CEST.CODIGO é o próprio CEST (7 dígitos, Convênio ICMS 142/2018)."""
    c = "".join(ch for ch in str(raw or "") if ch.isdigit())
    return c if len(c) == 7 else None


def ncm_valido(raw) -> str | None:
    """NCM tem 8 dígitos (TIPI). O Delphi guarda com espaço no fim ('07129090 ') e tem lixo
    ('0', '7606', '06912', vazio). Só os 8 dígitos vão para a nota; o resto fica sem NCM e
    aparece em "Produtos ativos sem NCM válido" na Saúde fiscal, para cadastrar à mão."""
    n = "".join(ch for ch in str(raw or "") if ch.isdigit())
    return n if len(n) == 8 and n != "00000000" else None


def origem_valida(raw) -> int | None:
    """Origem da mercadoria da NF-e (0 a 8, tabela A do CST)."""
    try:
        o = int(str(raw).strip())
    except (TypeError, ValueError):
        return None
    return o if 0 <= o <= 8 else None


def get_existing_cols(con, table: str) -> set[str]:
    cur = con.cursor()
    try:
        cur.execute(f"SELECT FIRST 1 * FROM {table}")
        return {d[0] for d in cur.description or []}
    finally:
        cur.close()


def normalize_str(raw, max_len=None) -> str | None:
    if raw is None:
        return None
    s = sem_controles(str(raw)).strip()
    if not s:
        return None
    if max_len and len(s) > max_len:
        s = s[:max_len]
    return s


def normalize_decimal(raw) -> float:
    if raw is None or raw == "":
        return 0.0
    try:
        return float(raw)
    except (ValueError, TypeError):
        return 0.0


def o_proprio(achados, codigo: str, codigos_delphi: set[str]):
    """O produto deste código entre os que o MySQL achou, ou None.

    Para o MySQL, 'AÇO', 'ACO' e 'aço' são o mesmo texto; no Delphi são três produtos. Vale o igual letra por
    letra. Sem ele, vale o que só mudou de grafia no oimpresso, desde que não seja o código de outro produto.
    """
    for r in achados:
        if str(r["sku"]) == codigo:
            return r
    return next((r for r in achados if str(r["sku"]).strip() not in codigos_delphi), None)


def map_produto(prod: dict, business_id: int, unit_lookup: dict[str, int],
                default_unit: int | None) -> tuple[dict, float]:
    codigo = str(prod["CODIGO"]).strip()
    descricao = normalize_str(prod.get("DESCRICAO"), 191) or f"Produto {codigo}"
    unidade_str = normalize_str(prod.get("UNIDADE"))
    unit_id = unit_lookup.get(unidade_str or "", default_unit)
    valor = normalize_decimal(prod.get("VALOR"))
    ativo = (prod.get("ATIVO") or "S").upper() == "S"

    # Idempotência via UK (business_id, sku) onde sku = CODIGO Delphi.
    # Valor default + NCM ficam pra preencher via UPDATE de campos diretos
    # (não JSON) — alert_quantity reusado pra valor_default? Não — fica em
    # observação futura.
    return {
        "business_id": business_id,
        "name": descricao,
        "type": "single",  # produto simples (sem variations reais)
        "unit_id": unit_id,
        "sku": codigo[:191],
        "officeimpresso_codigo": codigo[:255],
        # Inativo já sai da venda por is_inactive; not_for_selling=1 junto faria o produto
        # reativado na tela continuar fora da venda sem ninguém entender por quê.
        "is_inactive": 0 if ativo else 1,
        "not_for_selling": 0,
        "enable_stock": 1 if normalize_decimal(prod.get("ESTOQUE")) > 0 else 0,
        "alert_quantity": 0,
        "tax_type": "exclusive",
        "cest": cest_valido(prod.get("CODNF_CEST")),
        "ncm": ncm_valido(prod.get("CODNF_NCM")),
        "origem_mercadoria": origem_valida(prod.get("ORIGEM_MERCADORIA")),
    }, valor  # retorna (data, valor) — valor usado pro variation default sell_price


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--alias", required=True)
    parser.add_argument("--path-override", help="Caminho do .FDB quando a máquina não tem o apelido do Delphi")
    parser.add_argument("--target-business", type=int, required=True)
    parser.add_argument("--target", choices=["dry-run", "local", "prod"], default="dry-run")
    parser.add_argument("--only-ativo", action="store_true", default=True)
    # Itens de venda antigos apontam para produto que hoje está inativo; sem ele o item
    # se perde. Inativo entra com is_inactive=1.
    parser.add_argument("--incluir-inativos", dest="only_ativo", action="store_false")
    # Só NCM, CEST e origem, em produto que já existe: não toca nome, preço, unidade nem
    # variação (o que alguém já ajustou no oimpresso fica). Produto que não existe é pulado.
    parser.add_argument("--so-fiscal", action="store_true")
    parser.add_argument("--lojas", type=mapa_de_lojas,
                        help=AJUDA_LOJAS + ". Aqui: liga cada produto a todas as lojas do mapa, porque a busca da venda "
                                           "só acha o que está ligado à loja (product_locations)")
    parser.add_argument("--limit", type=int, default=0)
    parser.add_argument("--batch-size", type=int, default=500)
    parser.add_argument("--mysql-host", default=os.environ.get("MYSQL_HOST", "127.0.0.1"))
    parser.add_argument("--mysql-port", type=int, default=int(os.environ.get("MYSQL_PORT", "3306")))
    parser.add_argument("--mysql-user", default=os.environ.get("MYSQL_USER", "root"))
    parser.add_argument("--mysql-password", default=os.environ.get("MYSQL_PASSWORD", ""))
    parser.add_argument("--mysql-database", default=os.environ.get("MYSQL_DATABASE", "oimpresso"))
    parser.add_argument("--firebird-password", default=os.environ.get("FIREBIRD_PASSWORD", "masterkey"))
    parser.add_argument("--created-by", type=int, default=created_by_do_ambiente())
    parser.add_argument("--confirm", action="store_true")
    parser.add_argument("--output-dir", default="scripts/legacy-migration/output")
    args = parser.parse_args()

    if args.target == "prod" and not args.confirm:
        print("[ERRO] --target prod requer --confirm", file=sys.stderr)
        return 2

    print(f"== Importer PRODUTO v{IMPORTER_VERSION} ==")
    print(f"  Alias Firebird   : {args.alias}")
    print(f"  business_id alvo : {args.target_business}")
    print(f"  Target MySQL     : {args.target}")
    try:
        lojas = lojas_da_carga(args, pymysql)
    except LojaRecusada as e:
        print(f"[ERRO] {e}. Nada gravado.", file=sys.stderr)
        return 2

    stats = {"lidos": 0, "inativos": 0, "inserts": 0, "updates": 0, "skipped": 0, "errors": 0,
             "variations_inserts": 0, "variations_existing": 0, "ean_validos": 0, "ean_aplicados": 0, "cest": 0,
             "ncm": 0, "ncm_invalido": [], "sem_unidade": 0, "unidades_criadas": 0,
             "com_tipo": 0, "sem_tipo": 0} | ({"ligados_a_loja": 0} if lojas else {})

    with firebird_connect(args.alias, password_override=args.firebird_password,
                          path_override=args.path_override) as fb_con:
        cols_existentes = get_existing_cols(fb_con, "PRODUTO")
        cols_pedidas = [c for c in PRODUTO_COLS if c in cols_existentes]
        if len(cols_pedidas) < len(PRODUTO_COLS):
            print(f"[Adapter] cols ausentes: {set(PRODUTO_COLS) - cols_existentes}")

        # Unidades: cria antes as que faltam. Cair na "primeira da empresa" trocava metro por peça.
        unidades = ler_unidades(fb_con, cols_existentes, args.only_ativo)
        unit_lookup: dict[str, int] = {}
        default_unit: int | None = None
        # Banco do oimpresso sem a migration 2026_12_17_120000 não tem as colunas do tipo.
        tem_colunas_tipo = args.target == "dry-run"
        if args.target in ("local", "prod"):
            if pymysql is None:
                print("[ERRO] pymysql não instalado", file=sys.stderr)
                return 3
            tmp_con = pymysql.connect(
                host=args.mysql_host, port=args.mysql_port,
                user=args.mysql_user, password=args.mysql_password,
                database=args.mysql_database, charset="utf8mb4",
                cursorclass=pymysql.cursors.DictCursor,
            )
            try:
                with tmp_con.cursor() as ucur:
                    try:
                        args.created_by = usuario_da_empresa(ucur, args.target_business, args.created_by)
                    except UsuarioForaDaEmpresa as e:
                        print(f"[ERRO] {e}. Nada gravado.", file=sys.stderr)
                        return 2
                    print(f"[Usuário da carga] id={args.created_by} (empresa {args.target_business})")
                # --so-fiscal não toca unidade: só lê as que existem.
                unit_lookup, default_unit, stats["unidades_criadas"] = garantir_unidades(
                    tmp_con, args.target_business, {} if args.so_fiscal else unidades, args.created_by)
                tmp_con.commit()
                with tmp_con.cursor() as pcur:
                    try:
                        pcur.execute("SELECT tipo_item FROM products LIMIT 0")
                        tem_colunas_tipo = True
                    except Exception:
                        print("[AVISO] products sem tipo_item: rode a migration antes; o tipo não será gravado")
            finally:
                tmp_con.close()
            if default_unit is None:
                print("[ERRO] a empresa não tem nenhuma unidade cadastrada", file=sys.stderr)
                return 4
        print(f"[Unidades] {len(unidades)} grafias no Delphi · {stats['unidades_criadas']} criadas")

        # Saldo somado de PRODUTO_ESTOQUE; decide o controle de estoque mais abaixo.
        saldos = ler_saldos(fb_con, cols_existentes) or {}

        # Tipo do item: PRODUTO.CODPRODUTO_TIPO → PRODUTO_TIPO.CLASSIFICACAO.
        tipos = ler_tipos(fb_con) if "CODPRODUTO_TIPO" in cols_existentes else None
        if tipos is None:
            print("[AVISO] sem PRODUTO_TIPO ou sem PRODUTO.CODPRODUTO_TIPO: o tipo não será gravado")
        gravar_tipo = tipos is not None and tem_colunas_tipo and not args.so_fiscal

        cur = fb_con.cursor()
        cur.execute("SELECT CODIGO FROM PRODUTO")
        codigos_delphi = {str(r[0]).strip()[:191] for r in cur.fetchall() if r[0] is not None}

        # Query PRODUTO
        where_clause = "WHERE ATIVO = 'S'" if args.only_ativo and "ATIVO" in cols_existentes else ""
        select_clause = ", ".join(cols_pedidas)
        first_clause = f"FIRST {args.limit}" if args.limit > 0 else ""
        sql = f"SELECT {first_clause} {select_clause} FROM PRODUTO {where_clause} ORDER BY CODIGO"
        print(f"\n[Query PRODUTO] {sql[:200]}...")

        cur = fb_con.cursor()
        cur.execute(sql)
        col_names = [d[0] for d in cur.description]

        con = None
        if args.target in ("local", "prod"):
            con = pymysql.connect(
                host=args.mysql_host, port=args.mysql_port,
                user=args.mysql_user, password=args.mysql_password,
                database=args.mysql_database, charset="utf8mb4",
                cursorclass=pymysql.cursors.DictCursor, autocommit=False,
            )

        try:
            batch_count = 0
            for row_tuple in cur:
                stats["lidos"] += 1
                prod = dict(zip(col_names, row_tuple))
                codigo = str(prod.get("CODIGO") or "").strip()
                if not codigo:
                    stats["skipped"] += 1
                    continue
                # map_produto liga enable_stock quando ESTOQUE > 0; saldo negativo também precisa ligar.
                prod["ESTOQUE"] = controla_estoque(saldos.get(codigo, 0.0))

                data, valor = map_produto(prod, args.target_business, unit_lookup, default_unit)
                if gravar_tipo:
                    data.update(campos_do_tipo(tipos, prod.get("CODPRODUTO_TIPO")))
                    stats["com_tipo" if data["tipo_item"] else "sem_tipo"] += 1
                stats["inativos"] += data["is_inactive"]
                # O código de barras do UltimatePOS é o sub_sku da variação (é por ele que o PDV
                # lê o leitor e que a NF-e preenche o cEAN). Sem EAN válido fica o código Delphi.
                ean = gtin_valido(prod.get("CODIGOEAN"))
                stats["ean_validos"] += 1 if ean else 0
                stats["sem_unidade"] += 0 if normalize_str(prod.get("UNIDADE")) else 1
                stats["cest"] += 1 if data.get("cest") else 0
                stats["ncm"] += 1 if data.get("ncm") else 0
                if not data.get("ncm"):
                    stats["ncm_invalido"].append(f"{data['sku']}={str(prod.get('CODNF_NCM') or '').strip() or '(vazio)'}")

                if args.target == "dry-run":
                    stats["inserts"] += 1
                    continue

                assert con is not None
                with con.cursor() as wcur:
                    # Idempotência: (business_id, sku)
                    wcur.execute(
                        "SELECT id, sku FROM products WHERE business_id=%s AND sku=%s ORDER BY id",
                        (args.target_business, data["sku"]),
                    )
                    existing = o_proprio(wcur.fetchall(), data["sku"], codigos_delphi)
                    if existing:
                        product_id = int(existing["id"])
                        update_fields = {k: v for k, v in data.items()
                                          if k not in ("business_id", "sku", "type")}
                        if args.so_fiscal:
                            update_fields = {k: v for k, v in update_fields.items()
                                             if k in ("cest", "ncm", "origem_mercadoria")}
                        # Tipo já gravado não é trocado na recarga: alguém pode ter corrigido.
                        # Se estiver vazio, o import-produto-tipos.py preenche (COALESCE).
                        update_fields.pop("tipo_item", None)
                        # Saldo zero não desliga o controle que alguém ligou no oimpresso.
                        if not update_fields.get("enable_stock"):
                            update_fields.pop("enable_stock", None)
                        # CEST vazio no Delphi não apaga o que alguém cadastrou no oimpresso.
                        # Mesma regra para NCM e origem: o Delphi sem valor válido não apaga o cadastro.
                        for campo in ("cest", "ncm", "origem_mercadoria"):
                            if update_fields.get(campo) is None:
                                update_fields.pop(campo, None)
                        if update_fields:
                            set_clause = ", ".join(f"{k}=%s" for k in update_fields)
                            wcur.execute(
                                f"UPDATE products SET {set_clause}, updated_at=NOW() WHERE id=%s",
                                (*update_fields.values(), product_id),
                            )
                            stats["updates"] += 1
                        if args.so_fiscal:
                            # sem isto o commit no fim nunca roda (ele só olha batch_count)
                            batch_count += 1
                            continue
                    elif args.so_fiscal:
                        stats["skipped"] += 1
                        continue
                    else:
                        # products.ncm é NOT NULL (default '0'): sem NCM válido, deixa o default.
                        novo = {k: v for k, v in data.items()
                                if not (k in ("ncm", "origem_mercadoria") and v is None)}
                        cols = list(novo.keys()) + ["created_by"]
                        placeholders = ", ".join(["%s"] * len(cols))
                        wcur.execute(
                            f"INSERT INTO products ({', '.join(cols)}, created_at, updated_at) "
                            f"VALUES ({placeholders}, NOW(), NOW())",
                            (*novo.values(), args.created_by),
                        )
                        product_id = wcur.lastrowid
                        stats["inserts"] += 1

                    # variation default — necessária pra FK de transaction_sell_lines
                    wcur.execute(
                        "SELECT id FROM variations WHERE product_id=%s LIMIT 1",
                        (product_id,),
                    )
                    var_existing = wcur.fetchone()
                    if not var_existing:
                        # Precisa de variation_template_id default ou variation_value_id?
                        # Schema simples: só product_id + name + sub_sku + default_purchase_price/sell_price
                        # variations.product_variation_id é NOT NULL: produto simples do
                        # UltimatePOS tem 1 product_variations 'DUMMY' (is_dummy=1) e a
                        # variation pendura nele. Sem isso o INSERT falha e o item da venda
                        # fica sem variation.
                        wcur.execute(
                            "SELECT id FROM product_variations WHERE product_id=%s LIMIT 1",
                            (product_id,),
                        )
                        pv = wcur.fetchone()
                        if pv:
                            pv_id = int(pv["id"])
                        else:
                            wcur.execute(
                                "INSERT INTO product_variations (product_id, name, is_dummy, "
                                "created_at, updated_at) VALUES (%s, 'DUMMY', 1, NOW(), NOW())",
                                (product_id,),
                            )
                            pv_id = wcur.lastrowid
                        wcur.execute(
                            "INSERT INTO variations (product_id, product_variation_id, name, sub_sku, "
                            "default_purchase_price, dpp_inc_tax, profit_percent, "
                            "default_sell_price, sell_price_inc_tax, created_at, updated_at) "
                            "VALUES (%s, %s, 'DUMMY', %s, %s, %s, 0, %s, %s, NOW(), NOW())",
                            (product_id, pv_id, ean or data["sku"], 0, 0, valor, valor),
                        )
                        stats["variations_inserts"] += 1
                    else:
                        stats["variations_existing"] += 1
                        # Re-rodada: o código de barras só entra onde o sub_sku ainda é o código
                        # Delphi (o que o importer gravou) — o que alguém mudou à mão fica.
                        if ean:
                            wcur.execute(
                                "UPDATE variations SET sub_sku=%s, updated_at=NOW() "
                                "WHERE id=%s AND sub_sku=%s",
                                (ean, int(var_existing["id"]), data["sku"]),
                            )
                            stats["ean_aplicados"] += wcur.rowcount

                batch_count += 1
                if batch_count >= args.batch_size:
                    con.commit()
                    print(f"  [batch] commited {batch_count} · total lidos: {stats['lidos']}")
                    batch_count = 0
            if con and batch_count > 0:
                con.commit()
                print(f"  [batch final] commited {batch_count}")
            if con and lojas:
                with con.cursor() as wcur:
                    for loja in lojas.mapa.values():
                        wcur.execute(
                            "INSERT INTO product_locations (product_id, location_id) SELECT p.id, %s FROM products p "
                            "WHERE p.business_id=%s AND p.officeimpresso_codigo IS NOT NULL AND p.deleted_at IS NULL "
                            "AND NOT EXISTS (SELECT 1 FROM product_locations l WHERE l.product_id=p.id AND l.location_id=%s)",
                            (loja, args.target_business, loja))
                        stats["ligados_a_loja"] += wcur.rowcount
                con.commit()
                print(f"  [lojas] {stats['ligados_a_loja']} ligação(ões) de produto com loja criadas")
        except Exception as e:
            if con:
                con.rollback()
                print(f"\n[ERRO] Rollback: {e}", file=sys.stderr)
            stats["errors"] += 1
            raise
        finally:
            cur.close()
            if con:
                con.close()

    out = Path(args.output_dir)
    out.mkdir(parents=True, exist_ok=True)
    ts = datetime.now().strftime("%Y%m%d-%H%M%S")
    audit_path = out / f"audit-produtos-biz{args.target_business}-{ts}.json"
    audit_path.write_text(
        json.dumps({
            "importer_version": IMPORTER_VERSION,
            "business_id": args.target_business,
            "target": args.target,
            "stats": stats,
        }, ensure_ascii=False, indent=2, default=str),
        encoding="utf-8",
    )
    print(f"\n[Audit JSON] {audit_path}")

    print("\n== Relatório ==")
    print(f"  Lidos              : {stats['lidos']} ({stats['inativos']} inativos)")
    print(f"  Produtos INSERT    : {stats['inserts']}")
    print(f"  Produtos UPDATE    : {stats['updates']}")
    print(f"  Unidades criadas   : {stats['unidades_criadas']}")
    print(f"  Sem unidade        : {stats['sem_unidade']} (ficam com a unidade padrão da empresa)")
    print(f"  Variations INSERT  : {stats['variations_inserts']}")
    print(f"  Variations existing: {stats['variations_existing']}")
    print(f"  Skipped            : {stats['skipped']}")
    print(f"  Com tipo do item   : {stats['com_tipo']} · sem tipo: {stats['sem_tipo']}")
    print(f"  NCM válido         : {stats['ncm']}")
    print(f"  NCM inválido/vazio : {len(stats['ncm_invalido'])}"
          + (f" ({', '.join(stats['ncm_invalido'][:20])})" if stats['ncm_invalido'] else ""))
    print(f"  Errors             : {stats['errors']}")
    print(f"[OK] PRODUTO concluido (v{IMPORTER_VERSION}, target={args.target})")
    return 0


if __name__ == "__main__":
    sys.exit(main())
