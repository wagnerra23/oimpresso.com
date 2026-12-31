"""
Fase 2-alt — Importer CONTACTS extraídos inline de VENDA Delphi WR Comercial.

Para clientes legacy com CRM órfão (caso Martinho v1404):
- VENDA tem dados de cliente INLINE em RAZAOSOCIAL/RESPONSAVEL_* (texto)
- Tabela CLIENTES existe mas não é populada via FK CODCLIENTE_SITE
- Não dá pra usar import-empresas.py (que lê tabela EMPRESA — entidades próprias)

Este importer extrai `SELECT DISTINCT` clientes únicos de VENDA por
`RESPONSAVEL_CNPJCPF` (chave natural de dedup) + popula `contacts` em
business alvo.

UPSERT idempotente via (business_id, legacy_id=CNPJ_normalized). Re-rodar
é no-op pra rows existentes, update pra mudanças, insert pra novos.

Pareado com import-vendas.py:
- Rodar PRIMEIRO este (Fase 2-alt) — popula contacts.legacy_id=CNPJ
- Rodar import-vendas.py depois — resolve transactions.contact_id via
  lookup CNPJ → contacts.id

Multi-tenant Tier 0 (ADR 0093): impõe business_id em todo INSERT/UPDATE.

PII redaction (audit JSON): CPFCNPJ, telefones, emails → [REDACTED].

Uso:
    # Dry-run (gera SQL preview + audit, não toca DB)
    python import-contacts-from-venda.py --alias MartinhoServidor --target-business 164

    # Local Laragon (Herd dev)
    python import-contacts-from-venda.py --alias MartinhoServidor --target-business 164 \\
        --target local

    # Hostinger prod (perigoso — exige --confirm)
    python import-contacts-from-venda.py --alias MartinhoServidor --target-business 164 \\
        --target prod --confirm

Refs:
    - memory/reference/migracao-officeimpresso-pattern.md §FK convention drift
    - memory/research/clientes-legacy-officeimpresso/_MAPPING/relacionamentos-fk-firebird.sql
    - ADR 0093 — Multi-tenant Tier 0
    - .claude/agents/migracao-firebird-versoes.md
"""

from __future__ import annotations

import argparse
import json
import os
import re
import sys
from datetime import datetime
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

from lib.firebird_reader import firebird_connect, query, has_column  # noqa: E402
from lib import sync_checkpoint as sc  # noqa: E402
from lib.tamanhos import Cortes  # noqa: E402
from lib.usuario import UsuarioForaDaEmpresa, created_by_do_ambiente, usuario_da_empresa  # noqa: E402

try:
    import pymysql
    import pymysql.cursors
except ImportError:
    pymysql = None  # type: ignore

IMPORTER_VERSION = "0.2.0"  # bump: --delta-since-last-sync support
LEGACY_SOURCE = "wr-comercial-delphi"
SYNC_TYPE_DEFAULT = "contacts"

# Colunas inline canônicas em VENDA pra extrair cliente (Martinho v1404)
# Cols ausentes em outras versões viram NULL (adapter)
COLS_CLIENTE_INLINE = [
    "RAZAOSOCIAL",                 # nome — chave secundária
    "RESPONSAVEL_CNPJCPF",         # PII — chave dedup principal
    "RESPONSAVEL_INSCIDENT",       # IE
    "RESPONSAVEL_TIPO",            # F/J
    "RESPONSAVEL_ENDERECO",
    "RESPONSAVEL_NUMERO",
    "RESPONSAVEL_BAIRRO",
    "RESPONSAVEL_CEP",
    "RESPONSAVEL_CIDADE",
    "RESPONSAVEL_UF",
    "RESPONSAVEL_EMAIL",
    "TELEFONE",
    "CONTATO",
]

PII_FIELDS = {"RESPONSAVEL_CNPJCPF", "TELEFONE", "RESPONSAVEL_EMAIL"}


def normalize_cpf_cnpj(raw) -> str | None:
    """Remove pontuação CPF/CNPJ. Retorna None se vazio."""
    if not raw:
        return None
    s = str(raw).strip()
    digits = re.sub(r"\D", "", s)
    if not digits or len(digits) not in (11, 14):
        return None
    return digits


def normalize_str(raw, max_len: int | None = None) -> str | None:
    if raw is None:
        return None
    s = str(raw).strip()
    if not s:
        return None
    if max_len is not None and len(s) > max_len:
        s = s[:max_len]
    return s


def redact_pii(value) -> str | None:
    if value is None or value == "":
        return None
    return "[REDACTED]"


def get_existing_cols(con, table: str) -> set[str]:
    cur = con.cursor()
    try:
        cur.execute(f"SELECT FIRST 1 * FROM {table}")
        return {d[0] for d in cur.description or []}
    finally:
        cur.close()


def build_adapted_distinct_select(cols_presentes: set[str]) -> tuple[str, list[str]]:
    """Gera SELECT DISTINCT adaptado — cols ausentes viram NULL."""
    select_parts = []
    used_cols = []
    for c in COLS_CLIENTE_INLINE:
        if c in cols_presentes:
            select_parts.append(c)
            used_cols.append(c)
        else:
            select_parts.append(f"CAST(NULL AS VARCHAR(1)) AS {c}")
            used_cols.append(c)
    return ", ".join(select_parts), used_cols


def derive_contact_type(tipo_responsavel: str | None) -> str:
    """RESPONSAVEL_TIPO Delphi (F/J) → contact.contact_type."""
    t = (tipo_responsavel or "").upper().strip()
    if t == "F":
        return "person"
    return "business"  # default J + null + outros


def map_venda_to_contact(
    row: dict, business_id: int
) -> tuple[dict, dict] | None:
    """Distinct VENDA row → linha em `contacts`. Retorna None se sem CNPJ.

    Retorna (data, audit).
    """
    cnpj = normalize_cpf_cnpj(row.get("RESPONSAVEL_CNPJCPF"))
    if not cnpj:
        return None  # sem CNPJ não dá pra dedup → skip

    razao = normalize_str(row.get("RAZAOSOCIAL"))
    contato = normalize_str(row.get("CONTATO"))
    contact_type = derive_contact_type(row.get("RESPONSAVEL_TIPO"))
    # Anti-fantasma: name NUNCA pode ficar vazio. Cadeia: RAZAOSOCIAL → CONTATO → CNPJ.
    # (incidente HEINIG id=30525: contact criado com name='' por RAZAOSOCIAL vazio)
    nome_final = razao or contato or f"Legacy CNPJ {cnpj[:6]}..."

    # Vai inteiro: quem corta o que passa da coluna é o lib/tamanhos.py, antes de gravar.
    data = {
        "business_id": business_id,
        "type": "customer",  # cliente (não fornecedor) — Martinho oficina/locação
        "contact_type": contact_type,
        "name": normalize_str(nome_final),
        "supplier_business_name": normalize_str(razao),
        "cpf_cnpj": cnpj[:20],
        "tax_number": cnpj[:20],
        "ie_rg": normalize_str(row.get("RESPONSAVEL_INSCIDENT")),
        "rua": normalize_str(row.get("RESPONSAVEL_ENDERECO")),
        "numero": normalize_str(row.get("RESPONSAVEL_NUMERO")),
        "bairro": normalize_str(row.get("RESPONSAVEL_BAIRRO")),
        "zip_code": normalize_str(row.get("RESPONSAVEL_CEP")),
        "city": normalize_str(row.get("RESPONSAVEL_CIDADE")),
        "state": normalize_str(row.get("RESPONSAVEL_UF")),
        "country": "BRASIL",
        "email": normalize_str(row.get("RESPONSAVEL_EMAIL")),
        # mobile é NOT NULL — fallback '' se vazio
        "mobile": normalize_str(row.get("TELEFONE")) or "",
        "contact_status": "active",
        "legacy_id": cnpj[:32],  # CNPJ é chave natural dedup
    }

    # Audit metadata
    pii_safe = {}
    for k in COLS_CLIENTE_INLINE:
        v = row.get(k)
        if k in PII_FIELDS:
            pii_safe[k] = redact_pii(v)
        else:
            pii_safe[k] = (str(v).strip() if v is not None else None)

    audit = {
        "legacy_source": LEGACY_SOURCE,
        "legacy_id": cnpj,
        "razaosocial_denormalized": razao,
        "contact_type_inferido": contact_type,
        "raw_delphi_pii_safe": pii_safe,
        "imported_at_iso": datetime.utcnow().isoformat() + "Z",
        "importer_version": IMPORTER_VERSION,
    }

    return data, audit


def sql_value(v) -> str:
    if v is None:
        return "NULL"
    if isinstance(v, (int, float)):
        return str(v)
    s = str(v).replace("'", "''")
    return "'" + s + "'"


def emit_insert_sql(data: dict) -> str:
    cols = [c for c, v in data.items() if v is not None]
    vals = ", ".join(sql_value(data[c]) for c in cols)
    return (
        f"INSERT INTO contacts ({', '.join(cols)}, created_at, updated_at) "
        f"VALUES ({vals}, NOW(), NOW());"
    )


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--alias", default="-", help="Alias Firebird HKCU; dispensável com --path-override")
    parser.add_argument("--path-override", help="caminho do .FDB quando a máquina não tem o alias")
    parser.add_argument("--codempresa", type=int, default=None,
                        help="só as vendas desta CODEMPRESA do Delphi (banco com mais de uma empresa)")
    parser.add_argument("--so-novos", action="store_true",
                        help="só cria o contato cujo documento ainda não existe na empresa; não altera os "
                             "que já existem (rodar depois do import-contacts-from-pessoas)")
    parser.add_argument("--target-business", type=int, required=True)
    parser.add_argument(
        "--target", choices=["dry-run", "local", "prod"], default="dry-run"
    )
    parser.add_argument("--start-date", help="Filtro VENDA.DT_EMISSAO >= YYYY-MM-DD")
    parser.add_argument("--end-date", help="Filtro VENDA.DT_EMISSAO <= YYYY-MM-DD")
    parser.add_argument("--mysql-host", default=os.environ.get("MYSQL_HOST", "127.0.0.1"))
    parser.add_argument("--mysql-port", type=int, default=int(os.environ.get("MYSQL_PORT", "3306")))
    parser.add_argument("--mysql-user", default=os.environ.get("MYSQL_USER", "root"))
    parser.add_argument("--mysql-password", default=os.environ.get("MYSQL_PASSWORD", ""))
    parser.add_argument("--mysql-database", default=os.environ.get("MYSQL_DATABASE", "oimpresso"))
    parser.add_argument("--firebird-password", default=os.environ.get("FIREBIRD_PASSWORD", "masterkey"))
    parser.add_argument("--created-by", type=int, default=created_by_do_ambiente())
    parser.add_argument("--confirm", action="store_true")
    parser.add_argument("--output-dir", default="scripts/legacy-migration/output")
    parser.add_argument(
        "--delta-since-last-sync",
        action="store_true",
        help="Daemon dual-sync — lê apenas rows com DT_ALTERACAO > sync_checkpoint.last_sync_at",
    )
    parser.add_argument(
        "--sync-type",
        default=SYNC_TYPE_DEFAULT,
        help=f"Identificador sync_checkpoint (default '{SYNC_TYPE_DEFAULT}')",
    )
    args = parser.parse_args()

    if args.target == "prod" and not args.confirm:
        print("[ERRO] --target prod requer --confirm explicito (seguranca)", file=sys.stderr)
        return 2
    if args.alias == "-" and not args.path_override:
        parser.error("informe --alias ou --path-override")

    print(f"== Importer Contacts (extraidos inline de VENDA) v{IMPORTER_VERSION} ==")
    print(f"  Alias Firebird   : {args.alias}")
    print(f"  business_id alvo : {args.target_business}")
    print(f"  Target MySQL     : {args.target}")
    if args.codempresa is not None:
        print(f"  CODEMPRESA Delphi: {args.codempresa}")
    if args.so_novos:
        print("  Só novos        : sim (contato que já existe fica como está)")
    if args.start_date or args.end_date:
        print(f"  Filtro DT_EMISSAO: [{args.start_date or '-inf'} .. {args.end_date or '+inf'}]")

    stats = {
        "venda_lidos_distinct": 0,
        "skipped_no_cnpj": 0,
        "skipped_ja_existe": 0,
        "inserts": 0,
        "updates": 0,
        "errors": 0,
    }
    dry_run_lines = [
        f"-- Generated by import-contacts-from-venda v{IMPORTER_VERSION}",
        f"-- Generated at: {datetime.utcnow().isoformat()}Z",
        f"-- Target: {args.target}  business={args.target_business}  alias={args.alias}",
        f"-- Filter: VENDA.DT_EMISSAO [{args.start_date or '-inf'} .. {args.end_date or '+inf'}]",
        "",
        "-- Dedup: SELECT DISTINCT por RESPONSAVEL_CNPJCPF (normalizado digits-only).",
        "-- Idempotência: SELECT por (business_id, legacy_id=CNPJ) → UPDATE OU INSERT.",
        "",
    ]
    audit_records = []
    sample_inserts = []

    # Delta-since-last-sync — lê checkpoint MySQL ANTES de Firebird
    delta_since: datetime | None = None
    delta_active = False
    if args.delta_since_last_sync and args.target in ("local", "prod"):
        if pymysql is None:
            print("[ERRO] pymysql necessário pra --delta-since-last-sync", file=sys.stderr)
            return 3
        sc_con = pymysql.connect(
            host=args.mysql_host, port=args.mysql_port,
            user=args.mysql_user, password=args.mysql_password,
            database=args.mysql_database, charset="utf8mb4",
            cursorclass=pymysql.cursors.DictCursor,
        )
        try:
            delta_since = sc.read_last_sync_at(sc_con, args.target_business, args.sync_type)
            sc.mark_running(sc_con, args.target_business, args.sync_type)
            sc_con.commit()
        finally:
            sc_con.close()
        delta_active = delta_since is not None
        if delta_active:
            print(f"[delta] last_sync_at = {delta_since} — filtrando DT_ALTERACAO > este valor")
        else:
            print("[delta] checkpoint inexistente — FULL SYNC (próxima rodada será delta)")

    print("\n[Firebird] Conectando...")
    with firebird_connect(args.alias, password_override=args.firebird_password, path_override=args.path_override) as fb_con:
        lido_ate = sc.hora_do_delphi(fb_con) if args.delta_since_last_sync else None
        cols_existentes_venda = get_existing_cols(fb_con, "VENDA")
        cols_ausentes = [c for c in COLS_CLIENTE_INLINE if c not in cols_existentes_venda]
        print(f"[Adapter] VENDA cols presentes: {len(cols_existentes_venda)} · cliente-inline canônicas pedidas: {len(COLS_CLIENTE_INLINE)} · ausentes: {len(cols_ausentes)}")
        if cols_ausentes:
            print(f"          Ausentes (NULL): {cols_ausentes}")

        # Delta filter — DT_ALTERACAO ausente em algumas versões legacy → fallback FULL SYNC com warn
        has_dt_alteracao = "DT_ALTERACAO" in cols_existentes_venda
        if delta_active and not has_dt_alteracao:
            print(
                "[delta WARN] VENDA não tem DT_ALTERACAO nesta versão Firebird — fallback FULL SYNC",
                file=sys.stderr,
            )
            delta_active = False

        select_clause, _ = build_adapted_distinct_select(cols_existentes_venda)

        where_parts = ["RESPONSAVEL_CNPJCPF IS NOT NULL", "TRIM(RESPONSAVEL_CNPJCPF) <> ''"]
        params: list = []
        if args.start_date:
            where_parts.append("DT_EMISSAO >= ?")
            params.append(args.start_date)
        if args.end_date:
            where_parts.append("DT_EMISSAO <= ?")
            params.append(args.end_date + " 23:59:59")
        if args.codempresa is not None:
            where_parts.append("CODEMPRESA = ?")
            params.append(args.codempresa)
        if delta_active and delta_since is not None:
            where_parts.append("DT_ALTERACAO > ?")
            params.append(sc.ler_mudancas_desde(delta_since))
        where_clause = "WHERE " + " AND ".join(where_parts)

        sql = f"""
            SELECT DISTINCT {select_clause}
            FROM VENDA
            {where_clause}
            ORDER BY RESPONSAVEL_CNPJCPF, RAZAOSOCIAL
        """
        print(f"\n[Query DISTINCT VENDA] {sql.strip()[:200]}...")

        cur = fb_con.cursor()
        cur.execute(sql, tuple(params))
        col_names = [d[0] for d in cur.description]

        # MySQL writer
        con = None
        if args.target in ("local", "prod"):
            if pymysql is None:
                print("[ERRO] pymysql nao instalado: pip install pymysql", file=sys.stderr)
                return 3
            con = pymysql.connect(
                host=args.mysql_host, port=args.mysql_port,
                user=args.mysql_user, password=args.mysql_password,
                database=args.mysql_database, charset="utf8mb4",
                cursorclass=pymysql.cursors.DictCursor, autocommit=False,
            )
            with con.cursor() as ucur:
                # Documentos que já tinham contato antes desta rodada (--so-novos não os altera).
                ja_existiam: set[str] = set()
                vistos_ja_existiam: set[str] = set()
                if args.so_novos:
                    ucur.execute("SELECT legacy_id, tax_number FROM contacts WHERE business_id=%s",
                                 (args.target_business,))
                    for r in ucur.fetchall():
                        for v in (r["legacy_id"], r["tax_number"]):
                            d = re.sub(r"\D", "", str(v or ""))
                            if len(d) in (11, 14):
                                ja_existiam.add(d)
                    print(f"[Só novos] {len(ja_existiam)} documento(s) já com contato na empresa")
                try:
                    args.created_by = usuario_da_empresa(ucur, args.target_business, args.created_by)
                except UsuarioForaDaEmpresa as e:
                    print(f"[ERRO] {e}. Nada gravado.", file=sys.stderr)
                    return 2
                print(f"[Usuário da carga] id={args.created_by} (empresa {args.target_business})")

        cortes = Cortes(con, "contacts")
        try:
            for row_tuple in cur:
                stats["venda_lidos_distinct"] += 1
                row = dict(zip(col_names, row_tuple))
                result = map_venda_to_contact(row, args.target_business)
                if result is None:
                    stats["skipped_no_cnpj"] += 1
                    continue
                inteiro, audit = result
                data = cortes.caber(inteiro, inteiro["legacy_id"])
                if data["rua"] != inteiro["rua"]:  # o endereço que não coube fica inteiro no address_line_1, se vazio
                    data |= cortes.caber({"address_line_1": inteiro["rua"]}, inteiro["legacy_id"])
                if args.so_novos and con is not None and data["legacy_id"] in ja_existiam:
                    vistos_ja_existiam.add(data["legacy_id"])  # o DISTINCT traz o mesmo documento várias vezes
                    stats["skipped_ja_existe"] = len(vistos_ja_existiam)
                    continue
                audit_records.append(audit)

                if args.target == "dry-run":
                    s = emit_insert_sql(data)
                    if len(sample_inserts) < 5:
                        sample_inserts.append(s)
                    dry_run_lines.append(f"-- contact CNPJ=[REDACTED-{data['legacy_id'][:4]}...] razao=\"{(data['name'] or '')[:40]}\"")
                    dry_run_lines.append(s)
                    dry_run_lines.append("")
                    stats["inserts"] += 1
                else:
                    assert con is not None
                    data_filtered = {k: v for k, v in data.items() if v is not None}
                    with con.cursor() as wcur:
                        # Também pelo CNPJ: a empresa do grupo que compra dela mesma já entrou
                        # pelo import-empresas (legacy_id = CODIGO da EMPRESA), e o índice
                        # uk_contacts_biz_tax recusa o segundo contato com o mesmo documento.
                        wcur.execute(
                            "SELECT id FROM contacts WHERE business_id=%s AND (legacy_id=%s OR tax_number=%s) "
                            "ORDER BY legacy_id=%s DESC LIMIT 1",
                            (args.target_business, data["legacy_id"], data.get("tax_number"), data["legacy_id"]),
                        )
                        existing = wcur.fetchone()
                        if existing:
                            update_fields = {
                                k: v for k, v in data_filtered.items()
                                if k not in ("business_id", "legacy_id", "type", "contact_type")
                            }
                            so_se_vazio = {"address_line_1": "COALESCE(NULLIF(address_line_1, ''), %s)"}
                            set_clause = ", ".join(f"{k}={so_se_vazio.get(k, '%s')}" for k in update_fields)
                            wcur.execute(
                                f"UPDATE contacts SET {set_clause}, updated_at=NOW() WHERE id=%s",
                                (*update_fields.values(), existing["id"]),
                            )
                            stats["updates"] += 1
                        else:
                            cols = list(data_filtered.keys())
                            placeholders = ", ".join(["%s"] * len(cols))
                            wcur.execute(
                                f"INSERT INTO contacts ({', '.join(cols)}, created_by, created_at, updated_at) "
                                f"VALUES ({placeholders}, %s, NOW(), NOW())",
                                (*data_filtered.values(), args.created_by),
                            )
                            stats["inserts"] += 1
            if con:
                con.commit()
                print("\n[OK] Commit MySQL")
                # sync_checkpoint mark_success
                if args.delta_since_last_sync:
                    try:
                        sc.mark_success(
                            con,
                            args.target_business,
                            args.sync_type,
                            rows_processed=stats["inserts"] + stats["updates"],
                            lido_ate=lido_ate,
                        )
                        con.commit()
                    except Exception as e:
                        print(f"[sync_checkpoint] WARN mark_success falhou: {e!r}", file=sys.stderr)
        except Exception as e:
            if con:
                con.rollback()
                print("\n[ERRO] Rollback MySQL", file=sys.stderr)
                # sync_checkpoint mark_failed
                if args.delta_since_last_sync:
                    try:
                        sc.mark_failed(con, args.target_business, args.sync_type, error_msg=repr(e))
                        con.commit()
                    except Exception as e2:
                        print(f"[sync_checkpoint] WARN mark_failed falhou: {e2!r}", file=sys.stderr)
            stats["errors"] += 1
            print(f"Excecao: {e!r}", file=sys.stderr)
            raise
        finally:
            cur.close()
            if con:
                con.close()

    if cortes.relatar(args.output_dir, "contacts-from-venda", args.target_business):
        stats["campos_cortados"] = len(cortes.cortados)
    out = Path(args.output_dir)
    out.mkdir(parents=True, exist_ok=True)
    ts = datetime.now().strftime("%Y%m%d-%H%M%S")
    biz_suffix = f"biz{args.target_business}"

    if args.target == "dry-run":
        sql_path = out / f"dry-run-contacts-from-venda-{biz_suffix}-{ts}.sql"
        sql_path.write_text("\n".join(dry_run_lines), encoding="utf-8")
        print(f"\n[SQL preview] {sql_path}")

    audit_path = out / f"audit-contacts-from-venda-{biz_suffix}-{ts}.json"
    audit_summary = {
        "importer_version": IMPORTER_VERSION,
        "alias": args.alias,
        "business_id": args.target_business,
        "target": args.target,
        "filter": {"start_date": args.start_date, "end_date": args.end_date},
        "adapter": {
            "cols_canonicas_pedidas": len(COLS_CLIENTE_INLINE),
            "cols_ausentes": cols_ausentes,
        },
        "stats": stats,
        "sample_inserts": sample_inserts,
        "records_total": len(audit_records),
        "records_sample_first_500": audit_records[:500],
    }
    audit_path.write_text(
        json.dumps(audit_summary, ensure_ascii=False, indent=2, default=str),
        encoding="utf-8",
    )
    print(f"[Audit JSON] {audit_path}")

    print("\n== Relatório ==")
    print(f"  VENDA distinct (com CNPJ): {stats['venda_lidos_distinct']}")
    print(f"  Skipped (sem CNPJ valido): {stats['skipped_no_cnpj']}")
    print(f"  Já tinham contato        : {stats['skipped_ja_existe']} documento(s), não alterados")
    print(f"  Contacts INSERT          : {stats['inserts']}")
    print(f"  Contacts UPDATE          : {stats['updates']}")
    print(f"  Errors                   : {stats['errors']}")
    print(f"[OK] Contacts concluido (v{IMPORTER_VERSION}, target={args.target})")
    return 0


if __name__ == "__main__":
    sys.exit(main())
