"""
Fase 5 — Importer FINANCEIRO Delphi WR Comercial → fin_titulos + fin_titulo_baixas.

Pattern descoberto Martinho v1404:
- FINANCEIRO (57 cols) tem A_RECEBER + A_PAGAR misturados (filtra TIPO)
- DATAPAGTO IS NULL = título em aberto → fin_titulos.status='aberto'
- DATAPAGTO != NULL = pago → fin_titulos.status='quitado' + fin_titulo_baixas row
- VALOR = valor_total (positivo)
- VENCTO = vencimento, EMISSAO = emissao
- CODPEDIDO → lookup transactions.ref_no=CODPEDIDO → origem_id

UPSERT idempotente via (business_id, legacy_id = empresa-pedido-codigo), a PK real do FINANCEIRO.
Carga antiga gravou legacy_id = CODIGO; o re-run migra essa chave sozinho quando o CODIGO é único
na origem e PARA (não grava) quando o CODIGO se repete — aí o título antigo juntou linhas e só o
backfill aprovado pelo [W] separa. Ver `acao_da_chave`.

Write-off detection (cleanup heuristic Wagner):
- TIPO='A RECEBER' AND VENCTO < (NOW - 365d) AND DATAPAGTO IS NULL
  AND BOLETO_NOSSO_NR IS NULL AND JUROS=0 AND DESCONTO=0
→ flag em metadata.is_write_off_candidate=true (UI pode filtrar)

Multi-tenant Tier 0 (ADR 0093): business_id obrigatório em TODOS INSERTs.
PII redaction (audit): RAZAOSOCIAL, DOCUMENTO, NOTAFISCAL → [REDACTED].

Uso:
    python import-financeiro.py --alias MartinhoServidor --target-business 164
    python import-financeiro.py --alias MartinhoServidor --target-business 164 --target local
    python import-financeiro.py --alias MartinhoServidor --target-business 164 --target prod --confirm
    # Só ligar o cliente aos títulos já migrados (não toca valor):
    python import-financeiro.py --alias Camargo --target-business 199 --target prod --confirm --so-cliente
    # Só a mensalidade (carga de mensalistas), com corte de vencimento decidido pelo [W]:
    python import-financeiro.py --alias X --path-override servidor-crm:banco --target-business N \
        --so-mensalidade --vencimento-ate 2026-11-30
    # Plano da troca de chave, sem MySQL (o arquivo vem de SELECT legacy_id FROM fin_titulos WHERE business_id=N):
    python import-financeiro.py --alias MartinhoServidor --target-business 164 --plano-chaves legacy-164.txt
    # Só a troca de chave da carga antiga (não toca valor, status nem baixa nova):
    python import-financeiro.py --alias MartinhoServidor --target-business 164 --target prod --confirm --so-chave
    # títulos que a carga antiga juntou (legacy_id = CODIGO): simula, ensaia (grava e desfaz), grava
    python import-financeiro.py --alias MartinhoServidor --target-business 164 --target prod --separar-colisao
    python import-financeiro.py --alias MartinhoServidor --target-business 164 --target prod --separar-colisao --ensaio
    python import-financeiro.py --alias MartinhoServidor --target-business 164 --target prod --separar-colisao \
        --gravar-separacao --confirm [--data-perda vencimento+1ano|AAAA-MM-DD]
    python import-financeiro.py --selftest

Refs: memory/reference/migracao-officeimpresso-pattern.md §Fase 5
      memory/research/relatorios-jana/01-inadimplencia.md
"""

from __future__ import annotations

import argparse
import hashlib
import json
import os
import re
import sys
from datetime import datetime, date, timedelta, timezone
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

from lib.firebird_reader import firebird_connect  # noqa: E402
from lib.lojas import AJUDA_LOJAS, LojaRecusada, lojas_da_carga, mapa_de_lojas  # noqa: E402
from lib.usuario import UsuarioForaDaEmpresa, created_by_do_ambiente, usuario_da_empresa  # noqa: E402

try:
    import pymysql
    import pymysql.cursors
except ImportError:
    pymysql = None  # type: ignore

IMPORTER_VERSION = "0.1.0"
LEGACY_SOURCE = "wr-comercial-delphi"


def _modulo_contatos():
    import importlib.util
    caminho = Path(__file__).parent / "import-contacts-from-pessoas.py"
    spec = importlib.util.spec_from_file_location("import_contacts_from_pessoas", caminho)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)  # type: ignore[union-attr]
    return mod


def pessoas_da_carga(pessoas: list[dict], marcas: dict, origem_mensalista) -> set[str]:
    """CODIGOs do Delphi que a carga de mensalistas leva (critério do import-contacts-from-pessoas).

    Decisão [W] 2026-12-18: o histórico de mensalidade entra SÓ para os clientes da carga final.
    Não há lista à mão: é a mesma origem_mensalista() do importador de contatos, sobre as mesmas
    marcas de título (_marcas_titulo_mensalidade). Título de quem não está na carga não entra.
    """
    saida = set()
    for row in pessoas:
        cod = str(row.get("CODIGO") or "").strip()
        if cod and origem_mensalista({**row, **marcas.get(cod, {})}) is not None:
            saida.add(cod)
    return saida


def _carregar_chave_legada():
    """A regra que gravou contacts.legacy_id: a MESMA função do importador de contatos.

    O contato entra com o CNPJ/CPF como chave (ou PES:<CODIGO> sem documento). O FINANCEIRO só
    traz PESSOA_RESPONSAVEL_CODIGO; sem traduzir o código pela mesma regra, nenhum título acha
    o cliente (Sabor Brasil, 2026-12-08: todos os títulos migrados ficaram sem cliente_id).
    """
    import importlib.util
    caminho = Path(__file__).parent / "import-contacts-from-pessoas.py"
    spec = importlib.util.spec_from_file_location("import_contacts_from_pessoas", caminho)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)  # type: ignore[union-attr]
    return mod.chave_legada


def cliente_por_pessoa(pessoas, contact_lookup: dict[str, int], chave_legada) -> dict[str, int]:
    """PESSOAS.CODIGO -> contacts.id, passando pela chave legada do contato."""
    saida: dict[str, int] = {}
    for row in pessoas:
        codigo = str(row.get("CODIGO") or "").strip()
        if not codigo:
            continue
        try:
            chave, _ = chave_legada(row)
        except ValueError:
            continue
        if chave in contact_lookup:
            saida[codigo] = contact_lookup[chave]
    return saida


# ---------------------------------------------------------------------------
# Modo --so-mensalidade (carga de mensalistas, 2026-12-18)
#
# O Delphi guarda a mensalidade em MENSALIDADE_FINANCEIRO (o lote gerado), mas o título de verdade,
# com pagamento e cancelamento, está no FINANCEIRO. A ponte é (DOCUMENTO, PESSOA_RESPONSAVEL_CODIGO):
# medido em 2026-12-18, 1.551 de 1.563 títulos da janela casam. Um título de mensalidade costuma ter
# várias linhas no FINANCEIRO (o cancelado e o regerado, o agrupado e o agrupador); todas entram, cada
# uma com o próprio status, e as canceladas ficam fora de todos os totais.
# ---------------------------------------------------------------------------

def chave_mensalidade(documento, pessoa) -> tuple[str, str] | None:
    doc = str(documento or "").strip()
    pes = str(pessoa or "").strip()
    if not doc or not pes:
        return None
    return (doc, pes)


def e_titulo_de_mensalidade(fin: dict, chaves: set[tuple[str, str]]) -> bool:
    """Título a receber cujo (DOCUMENTO, pessoa) está num lote de MENSALIDADE_FINANCEIRO."""
    if map_tipo(fin.get("TIPO")) != "receber":
        return False
    chave = chave_mensalidade(fin.get("DOCUMENTO"), fin.get("PESSOA_RESPONSAVEL_CODIGO"))
    return chave is not None and chave in chaves


def _como_data(valor) -> date | None:
    if valor is None:
        return None
    if isinstance(valor, datetime):
        return valor.date()
    if isinstance(valor, date):
        return valor
    return None


def faixa_vencimento(vencto, hoje: date) -> str:
    """'passado' (antes deste mês) · 'mes_corrente' · 'futuro' (depois deste mês) · 'sem_data'.

    É a separação que o [W] usa para decidir o corte: título futuro que entra como "a receber" e a
    fatura da Recorrência do mesmo mês = cliente cobrado duas vezes.
    """
    d = _como_data(vencto)
    if d is None:
        return "sem_data"
    if (d.year, d.month) < (hoje.year, hoje.month):
        return "passado"
    if (d.year, d.month) == (hoje.year, hoje.month):
        return "mes_corrente"
    return "futuro"


def gravado_por_mes_no_banco(con, business_id: int, legacy_ids: list[str]) -> dict[str, tuple[int, float]]:
    """Mês de vencimento -> (títulos, soma) do que está GRAVADO para estes legacy_id, sem cancelado."""
    por_mes: dict[str, tuple[int, float]] = {}
    with con.cursor() as c:
        for i in range(0, len(legacy_ids), 500):
            lote = legacy_ids[i:i + 500]
            marcas = ", ".join(["%s"] * len(lote))
            c.execute(f"SELECT vencimento, valor_total FROM fin_titulos WHERE business_id=%s AND legacy_id IN ({marcas})"
                      " AND status<>'cancelado'", (business_id, *lote))
            for r in c.fetchall():
                venc = r["vencimento"] if isinstance(r, dict) else r[0]
                mes = _mes(venc if isinstance(venc, date) else date.fromisoformat(str(venc)[:10]))
                n, soma = por_mes.get(mes, (0, 0.0))
                por_mes[mes] = (n + 1, soma + float(r["valor_total"] if isinstance(r, dict) else r[1]))
    return por_mes


def alem_do_corte(vencto, corte: date | None) -> bool:
    d = _como_data(vencto)
    return corte is not None and d is not None and d > corte


def grava_baixa(status: str) -> bool:
    """Título cancelado não ganha baixa, mesmo com DATAPAGTO no Delphi.

    É a regra do map_status (2026-06-03, Martinho) levada à baixa: o cancelado que tinha data de
    pagamento não é recebimento válido e não pode somar no caixa.
    """
    return status != "cancelado"


def fim_do_mes(hoje: date) -> date:
    """Último dia do mês de `hoje`: o corte padrão do --so-mensalidade."""
    m = hoje.year * 12 + hoje.month  # mês seguinte, base 0
    return date(m // 12, m % 12 + 1, 1) - timedelta(days=1)


def base_da_assinatura(titulos: list[dict]) -> dict[str, dict]:
    """Pessoa -> {valor, dia} do ÚLTIMO título não cancelado (maior vencimento; empate, maior CODIGO).

    Decisão [W] 2026-12-18: a assinatura da Recorrência de cada cliente nasce do valor e do dia de
    vencimento do último título de mensalidade que não foi cancelado.
    """
    ultimo: dict[str, dict] = {}
    for t in titulos:
        if t["status"] == "cancelado" or t.get("vencimento") is None or not t.get("pessoa"):
            continue
        atual = ultimo.get(t["pessoa"])
        chave = (t["vencimento"], t["ordem"])
        if atual is None or chave > (atual["vencimento"], atual["ordem"]):
            ultimo[t["pessoa"]] = t
    return {p: {"valor": t["valor"], "dia": t["vencimento"].day, "vencimento": t["vencimento"]}
            for p, t in ultimo.items()}


def chave_pk_financeiro(fin: dict) -> str:
    """A chave primária REAL do FINANCEIRO no Delphi: (CODEMPRESA, CODPEDIDO, CODIGO).

    CODIGO sozinho NÃO é único (medido 2026-12-18 em servidor-crm:banco: 59.246 linhas, 30.835
    CODIGOs distintos; PK_FINANCEIRO = CODPEDIDO+CODIGO+CODEMPRESA). Com legacy_id=CODIGO, o UPSERT
    juntaria títulos diferentes num só, e a baixa de um iria parar no outro.
    """
    partes = [str(fin.get(k) if fin.get(k) is not None else "").strip() for k in ("CODEMPRESA", "CODPEDIDO", "CODIGO")]
    return "-".join(partes)


def legacy_id_financeiro(fin: dict) -> str:
    """legacy_id do título, em todos os modos: a PK completa (empresa-pedido-codigo).

    Medido 2026-12-18 no Delphi do Martinho (biz 164): 17 CODIGOs se repetem entre as linhas que
    entram, e 4.464 linhas viraram 17 títulos (o UPDATE da linha seguinte sobrescreveu a anterior;
    a baixa ficou só a da primeira linha paga). A carga antiga é reconhecida por `acao_da_chave`."""
    return chave_pk_financeiro(fin)


def chave_baixa(business_id: int, legacy_id: str) -> str:
    """idempotency_key da baixa (coluna de 36). A forma curta é a de sempre; se a PK não couber,
    um hash estável dela — cortar o texto juntaria duas chaves diferentes de novo."""
    chave = f"leg-{business_id}-{legacy_id}"
    if len(chave) <= 36:
        return chave
    prefixo = f"leg-{business_id}-h"
    return prefixo + hashlib.sha1(legacy_id.encode()).hexdigest()[: 36 - len(prefixo)]


def entra_na_carga(fin: dict) -> bool:
    """As mesmas regras de descarte do laço principal (ATIVO='N', VALOR zero, status descartado)."""
    if (fin.get("ATIVO") or "S").upper() == "N":
        return False
    if normalize_decimal(fin.get("VALOR")) == 0:
        return False
    return classify_status(fin.get("STATUS"))[0] != "skip"


def codigos_repetidos_na_carga(linhas) -> dict[str, int]:
    """CODIGO que aparece em mais de uma linha QUE ENTRA, olhando a tabela inteira (sem o filtro de
    data desta carga). Linha descartada nunca gravou título, então não disputa a chave antiga:
    medido no Martinho, os CODIGOs 7 a 10 se repetem na origem com uma linha só que entra."""
    contagem: dict[str, int] = {}
    for fin in linhas:
        if entra_na_carga(fin):
            c = str(fin.get("CODIGO")).strip()
            contagem[c] = contagem.get(c, 0) + 1
    return {c: n for c, n in contagem.items() if n > 1}


def trocar_chaves(cur, business_id: int, pendentes: list[tuple[int, str, str]]) -> None:
    """--so-chave em lote: (titulo_id, CODIGO antigo, PK nova) -> troca legacy_id e a chave da baixa.

    Dois UPDATE por lote em vez de dois por linha (pelo túnel, linha a linha levava ~1,2 s). Cada
    troca só acontece se o valor gravado ainda for o antigo; outra coluna não muda.
    """
    if not pendentes:
        return
    ids = [p[0] for p in pendentes]
    marcas = ", ".join(["%s"] * len(ids))
    caso_t = " ".join(["WHEN %s THEN (CASE WHEN legacy_id = %s THEN %s ELSE legacy_id END)"] * len(pendentes))
    params_t = [v for i, velho, novo in pendentes for v in (i, velho, novo)]
    cur.execute(f"UPDATE fin_titulos SET legacy_id = CASE id {caso_t} ELSE legacy_id END "
                f"WHERE business_id = %s AND id IN ({marcas})", (*params_t, business_id, *ids))
    caso_b = " ".join(["WHEN %s THEN (CASE WHEN idempotency_key = %s THEN %s ELSE idempotency_key END)"] * len(pendentes))
    params_b = [v for i, velho, novo in pendentes
                for v in (i, chave_baixa(business_id, velho), chave_baixa(business_id, novo))]
    cur.execute(f"UPDATE fin_titulo_baixas SET idempotency_key = CASE titulo_id {caso_b} ELSE idempotency_key END "
                f"WHERE business_id = %s AND titulo_id IN ({marcas})", (*params_b, business_id, *ids))


def carga_normal_grava_baixa(args) -> bool:
    """A carga normal vai gravar baixa? Uma só condição, usada pela guarda da conta (antes de gravar
    qualquer linha) e no ponto do INSERT da baixa: um modo novo isento num lugar fica isento no outro."""
    return (args.target in ("local", "prod") and not args.separar_colisao and not args.so_chave
            and not args.skip_baixas and not args.so_cliente)


def fica_para_decisao(linha: dict) -> bool:
    """Linha do grupo que o --separar-colisao separa à parte: a receber em aberto. No Martinho são
    os 954 títulos de 2011 a 2016 que o [W] decidiu lançar como perda (2026-12-18). O
    --gravar-separacao insere o título e quita com uma baixa `perda` (ver `vai_para_perda`)."""
    return linha["tipo"] == "receber" and linha["status"] == "aberto"


# Decisão [W] 2026-12-18 (Martinho, biz 164): a receber em aberto que veio de 2011 a 2016 nos grupos
# de CODIGO repetido entra quitado por uma baixa de perda, lançada na DRE como perda com clientes.
ULTIMO_ANO_DA_PERDA = 2016
LEGACY_ID_MAX = 32  # fin_titulos.legacy_id varchar(32)
MEIO_PERDA = "perda"


def vai_para_perda(linha: dict) -> bool:
    """A receber em aberto com vencimento até ULTIMO_ANO_DA_PERDA."""
    venc = linha.get("vencimento")
    return fica_para_decisao(linha) and venc is not None and venc.year <= ULTIMO_ANO_DA_PERDA


def data_da_perda(vencimento: date, regra: str) -> date:
    """Data da baixa de perda. `vencimento+1ano`: o mesmo dia um ano depois do vencimento (29/02 vira
    28/02), a mesma régua do candidato a write-off (365 dias vencido). Ou uma data fixa AAAA-MM-DD."""
    if regra == "vencimento+1ano":
        try:
            return vencimento.replace(year=vencimento.year + 1)
        except ValueError:
            return vencimento.replace(year=vencimento.year + 1, day=28)
    return datetime.strptime(regra, "%Y-%m-%d").date()


def chave_estorno(business_id: int, legacy_id: str) -> str:
    """idempotency_key do estorno da baixa de uma linha cancelada (prefixo próprio, coluna de 36)."""
    chave = f"est-{business_id}-{legacy_id}"
    if len(chave) <= 36:
        return chave
    prefixo = f"est-{business_id}-h"
    return prefixo + hashlib.sha1(legacy_id.encode()).hexdigest()[: 36 - len(prefixo)]


def cancelar_fora_do_delphi(con, business_id: int, legacy_ids, stats: dict) -> None:
    """Título gravado por carga anterior cuja linha hoje o Delphi tem zerada, agrupada ou excluída: cancela.

    Decisão [W] 2026-12-24 (WR2, empresa 1): na cópia de 23/12/2026 eram 903 títulos da carga de 06/2026
    que a carga pulava e deixava como estavam, valendo nos totais. Cancelar não apaga (fica no filtro de
    arquivados). Título com pagamento ativo de valor não zero NÃO é cancelado: conta e fica para decisão."""
    ids = sorted(legacy_ids)
    stats.setdefault("antigos_cancelados", 0)
    stats.setdefault("antigos_com_pagamento", 0)
    with con.cursor() as c:
        for i in range(0, len(ids), 500):
            lote = ids[i:i + 500]
            c.execute(
                "SELECT t.id, EXISTS (SELECT 1 FROM fin_titulo_baixas b WHERE b.titulo_id=t.id AND b.business_id=t.business_id"
                " AND b.estorno_de_id IS NULL AND b.valor_baixa<>0 AND NOT EXISTS (SELECT 1 FROM fin_titulo_baixas e"
                " WHERE e.estorno_de_id=b.id)) pago FROM fin_titulos t WHERE t.business_id=%s AND t.status<>'cancelado'"
                f" AND t.deleted_at IS NULL AND t.legacy_id IN ({', '.join(['%s'] * len(lote))})",
                (business_id, *lote))
            for r in c.fetchall():
                if r["pago"]:
                    stats["antigos_com_pagamento"] += 1
                    continue
                c.execute("UPDATE fin_titulos SET status='cancelado', updated_at=NOW() WHERE id=%s AND business_id=%s",
                          (int(r["id"]), business_id))
                stats["antigos_cancelados"] += 1


def campos_do_update(data: dict, gravado: dict) -> dict:
    """O que o re-run grava num título que já existe.

    O Delphi manda no que ele sabe (valor, status, datas). Campo que a linha montada traz vazio não apaga o que está
    gravado: plano de contas, categoria, ligação com a fatura (`origem_id`), título pai e cliente ou vieram de outra
    carga ou foram postos no app. O plano só é preenchido quando está vazio, e o metadata é somado: as chaves de fora
    do importador (ex.: `migrado_da_empresa`, que segura o lembrete de conta antiga) continuam.
    Medido na WR2 (23/12/2026): os 38 mil títulos da carga de 06/2026 perderiam o plano de contas no re-run."""
    fora = {"business_id", "legacy_id", "numero", "tipo", "origem", "created_by"}
    campos = {k: v for k, v in data.items() if k not in fora and v is not None}
    if gravado.get("plano_conta_id") is not None:
        campos.pop("plano_conta_id", None)
    campos["metadata"] = json.dumps({**_metadata(gravado.get("metadata")), **_metadata(data["metadata"])}, ensure_ascii=False)
    return campos


# Mensalidades que o `wr2:backfill-recurring-2026` criou à frente, sem linha no Delphi (legacy_id rb-auto-<contrato>-<mês>).
PREFIXO_GERADA = "rb-auto-"
MARCA_REPETIDA = "mensalidade_repetida_de"


def casar_geradas(geradas: list[dict], do_delphi: list[dict]) -> tuple[list[tuple[dict, dict]], list[dict]]:
    """Cada mensalidade gerada no oimpresso com a do Delphi, uma para uma: mesmo cliente e mesmo mês de vencimento.
    Primeiro as de valor igual, depois as que sobram. Devolve (pares, geradas sem par)."""
    livres: dict[tuple, list[dict]] = {}
    for d in do_delphi:
        if d["cliente_id"] is not None:
            livres.setdefault((int(d["cliente_id"]), str(d["vencimento"])[:7]), []).append(d)
    pares, sobra = [], sorted(geradas, key=lambda g: int(g["id"]))
    for so_valor_igual in (True, False):
        resto = []
        for g in sobra:
            fila = livres.get((int(g["cliente_id"] or 0), str(g["vencimento"])[:7]), [])
            par = next((d for d in fila if not so_valor_igual or mesmo_valor(g, d)), None)
            if par is None:
                resto.append(g)
                continue
            fila.remove(par)
            pares.append((g, par))
        sobra = resto
    return pares, sobra


def mesmo_valor(a: dict, b: dict) -> bool:
    return abs(float(a["valor_total"]) - float(b["valor_total"])) < 0.005


def cancelar_mensalidade_gerada(con, business_id: int, legacy_ids, stats: dict) -> None:
    """A mensalidade que o oimpresso gerou à frente e o Delphi também tem fica cancelada: vale a do Delphi, que tem o
    pagamento. Não apaga (fica em Arquivados) e guarda em metadata qual título a substitui; no re-run esse título não
    casa de novo. Gerada com pagamento ativo não é cancelada, e gerada sem par fica como está: as duas saem contadas."""
    total = {"canceladas": 0, "valor_diferente": 0, "com_pagamento": 0, "sem_par": []}
    with con.cursor() as c:
        c.execute(
            "SELECT t.id, t.cliente_id, t.vencimento, t.valor_total, t.status, t.metadata, EXISTS (SELECT 1 FROM "
            "fin_titulo_baixas b WHERE b.titulo_id=t.id AND b.business_id=t.business_id AND b.estorno_de_id IS NULL AND "
            "NOT EXISTS (SELECT 1 FROM fin_titulo_baixas e WHERE e.estorno_de_id=b.id)) pago FROM fin_titulos t "
            "WHERE t.business_id=%s AND t.origem='recurring' AND t.tipo='receber' AND t.deleted_at IS NULL "
            "AND t.legacy_id LIKE %s", (business_id, PREFIXO_GERADA + "%"))
        geradas = c.fetchall()
        usados = {_metadata(g["metadata"]).get(MARCA_REPETIDA) for g in geradas}
        do_delphi, ids = [], sorted(set(legacy_ids) - usados)
        for i in range(0, len(ids), 500):
            lote = ids[i:i + 500]
            c.execute("SELECT id, legacy_id, cliente_id, vencimento, valor_total FROM fin_titulos WHERE business_id=%s "
                      "AND tipo='receber' AND status<>'cancelado' AND deleted_at IS NULL "
                      f"AND legacy_id IN ({', '.join(['%s'] * len(lote))}) ORDER BY id", (business_id, *lote))
            do_delphi += c.fetchall()
        vivas = [g for g in geradas if g["status"] != "cancelado"]
        pares, sem_par = casar_geradas(vivas, do_delphi)
        for g, d in pares:
            if g["pago"] or g["status"] != "aberto":
                total["com_pagamento"] += 1
                continue
            meta = {**_metadata(g["metadata"]), MARCA_REPETIDA: d["legacy_id"]}
            c.execute("UPDATE fin_titulos SET status='cancelado', metadata=%s, updated_at=NOW() "
                      "WHERE id=%s AND business_id=%s AND status='aberto'",
                      (json.dumps(meta, ensure_ascii=False), int(g["id"]), business_id))
            total["canceladas"] += c.rowcount
            total["valor_diferente"] += 0 if mesmo_valor(g, d) else 1
        total["sem_par"] = [int(g["id"]) for g in sem_par]
    stats["geradas"] = total


def nome_da_trava(business_id: int) -> str:
    """Nome do GET_LOCK do importador por empresa (o mesmo para carga normal e separação)."""
    return f"oimpresso-import-financeiro-{int(business_id)}"


def chave_perda(business_id: int, legacy_id: str) -> str:
    """idempotency_key da baixa de perda: prefixo próprio, para nunca colidir com a baixa do pagamento."""
    chave = f"perda-{business_id}-{legacy_id}"
    if len(chave) <= 36:
        return chave
    prefixo = f"perda-{business_id}-h"
    return prefixo + hashlib.sha1(legacy_id.encode()).hexdigest()[: 36 - len(prefixo)]


def estado_esperado(linha: dict) -> dict:
    """Como a linha do Delphi tem de ficar gravada depois da separação: status, valor em aberto,
    baixa de pagamento e baixa de perda. É o primeiro caminho da conferência. Em 4 casas, como as colunas
    gravam: o Delphi tem valor de 3 casas (meio centavo), e arredondar a 2 acusava diferença que não existe."""
    perda = vai_para_perda(linha)
    paga = linha["datapagto"] is not None and grava_baixa(linha["status"])
    return {
        "status": "quitado" if perda else linha["status"],
        "valor_aberto": 0.0 if (perda or linha["datapagto"] is not None) else round(linha["valor"], 4),
        "pago": round(linha["valor"], 4) if paga else 0.0,
        "perda": round(linha["valor"], 4) if perda else 0.0,
    }


def plano_da_colisao(linhas: list[dict], titulo: dict, baixas: list[dict]) -> dict:
    """Separa um título antigo (legacy_id = CODIGO) que juntou várias linhas do Delphi.

    linhas: {pk, pedido, tipo, status, valor, vencimento, datapagto} de cada linha do grupo que entra.
    titulo: {pedido} do título gravado (metadata.delphi_codpedido, que a carga antiga gravou junto
    com o resto da última linha); baixas: {id, valor_baixa, data_baixa}.
    Devolve dono (a linha do pedido que o título carrega), o destino de cada baixa (manter no dono,
    mover para o título de outra linha, estornar se a linha dela é cancelada), as linhas a inserir,
    as que ficam fora (fica_para_decisao) e as que ganham baixa nova. Se o dono ou uma baixa não
    casa com exatamente uma linha, o grupo inteiro fica 'indeterminado' e nada é gravado.
    """
    def mesmo_valor(a, b):
        return abs(float(a) - float(b)) < 0.005

    donos = [l for l in linhas if titulo.get("pedido") is not None
             and str(l["pedido"]).strip() == str(titulo["pedido"]).strip()]
    if len(donos) != 1:
        return {"indeterminado": f"{len(donos)} linhas casam com o título"}
    dono = donos[0]["pk"]
    por_pk = {l["pk"]: l for l in linhas}
    tomadas: set[str] = set()
    destino_baixas = []
    for b in sorted(baixas, key=lambda x: x["id"]):
        cands = sorted((l for l in linhas if l["datapagto"] == b["data_baixa"] and mesmo_valor(l["valor"], b["valor_baixa"])
                        and l["pk"] not in tomadas),
                       # Linha ativa antes de cancelada (a baixa de uma linha cancelada é estornada), depois a
                       # dona, depois a PK: duas linhas iguais na mesma data recebem sempre a mesma baixa.
                       key=lambda l: (not grava_baixa(l["status"]), l["pk"] != dono, l["pk"]))
        if not cands:
            return {"indeterminado": f"baixa {b['id']} não casa com nenhuma linha paga"}
        alvo = cands[0]
        tomadas.add(alvo["pk"])
        if not grava_baixa(alvo["status"]):
            destino_baixas.append((b["id"], "estornar", alvo["pk"]))
        else:
            destino_baixas.append((b["id"], "manter" if alvo["pk"] == dono else "mover", alvo["pk"]))
    fora = [l["pk"] for l in linhas if l["pk"] != dono and fica_para_decisao(l)]
    inserir = [l["pk"] for l in linhas if l["pk"] != dono and l["pk"] not in fora]
    baixas_novas = [pk for pk in [dono, *inserir] if por_pk[pk]["datapagto"] is not None
                    and grava_baixa(por_pk[pk]["status"]) and pk not in tomadas]
    return {"dono": dono, "baixas": destino_baixas, "inserir": inserir, "fora": fora, "baixas_novas": baixas_novas}


def imprimir_separacao(con, business_id: int, grupos: dict[str, list[dict]], planos: dict | None = None,
                       separados: list | None = None) -> dict:
    """Lê (só SELECT) o título antigo e as baixas de cada CODIGO repetido e imprime o plano.

    planos (opcional): recebe {CODIGO: (id do título antigo, plano)} dos grupos determinados, para o
    --gravar-separacao executar exatamente o que foi impresso. separados (opcional): recebe os CODIGO
    já separados (um título por linha), que a gravação e o ensaio também conferem."""
    def dia(v):
        return v if isinstance(v, date) and not isinstance(v, datetime) else (
            v.date() if isinstance(v, datetime) else date.fromisoformat(str(v)[:10]))

    tot = {"grupos": 0, "indeterminados": 0, "titulos_separados": 0, "baixas_mantidas": 0,
           "baixas_movidas": 0, "baixas_estornadas": 0, "titulos_novos": 0, "baixas_novas": 0,
           "fora": 0, "v_titulos_antes": 0.0, "v_titulos_depois": 0.0, "v_novos": 0.0, "v_baixas_novas": 0.0, "v_fora": 0.0, "v_movidas": 0.0}
    with con.cursor() as c:
        for codigo in sorted(grupos, key=lambda x: int(x) if x.isdigit() else 0):
            linhas = grupos[codigo]
            longas = [l["pk"] for l in linhas if len(l["pk"]) > LEGACY_ID_MAX]
            if longas:
                print(f"  CODIGO {codigo:>6s}: indeterminado ({len(longas)} PK maior que legacy_id) — fica fora")
                tot["indeterminados"] += 1
                continue
            c.execute("SELECT id, tipo, status, valor_total, vencimento, metadata, deleted_at, updated_by FROM fin_titulos "
                      "WHERE business_id=%s AND legacy_id=%s", (business_id, codigo))
            titulos = c.fetchall()
            if any(t["deleted_at"] is not None for t in titulos):
                # Título apagado no app (soft delete, dado antigo): decisão de gente, não da separação.
                print(f"  CODIGO {codigo:>6s}: indeterminado (título antigo apagado no app) — fica fora")
                tot["indeterminados"] += 1
                continue
            n = 0
            if not titulos:
                pks = [l["pk"] for l in linhas]
                marcas = ", ".join(["%s"] * len(pks))
                c.execute(f"SELECT legacy_id, metadata, deleted_at FROM fin_titulos "
                          f"WHERE business_id=%s AND legacy_id IN ({marcas})", (business_id, *pks))
                achados = c.fetchall()
                apagados = sum(1 for t in achados if t["deleted_at"] is not None)
                # O "restante" do pagamento parcial do app copia o legacy_id (metadata.restante_de): não conta.
                vivos = [t for t in achados if t["deleted_at"] is None and not eh_restante(t["metadata"])]
                n, distintos = len(vivos), len({str(t["legacy_id"]) for t in vivos})
                if apagados:
                    print(f"  CODIGO {codigo:>6s}: indeterminado ({apagados} título(s) das linhas apagado(s) no "
                          f"app) — fica fora")
                    tot["indeterminados"] += 1
                    continue
                if n == len(pks) and distintos == len(pks):
                    tot["ja_separados"] = tot.get("ja_separados", 0) + 1
                    if separados is not None:
                        separados.append(codigo)
                    continue
                if n > len(pks) or (n == len(pks) and distintos != n):
                    # Um título por linha, sem sobra e sem falta. Título em dobro, ou linha sem título com
                    # outra em dobro (mesma contagem), não passa calado como separado.
                    print(f"  CODIGO {codigo:>6s}: indeterminado ({n} títulos, {distintos} linhas com título, "
                          f"{len(pks)} linhas) — fica fora")
                    tot["indeterminados"] += 1
                    continue
            if len(titulos) != 1:
                dica = ""
                if not titulos:
                    dica = (f" ({n} de {len(pks)} linhas já têm título: linha nova no Delphi? rode a carga normal "
                            "antes de separar)") if n else ""
                print(f"  CODIGO {codigo:>6s}: {len(titulos)} título(s) com a chave antiga{dica} — fica fora")
                tot["indeterminados"] += 1
                continue
            t = titulos[0]
            sinais = sinais_do_app(t) + (["activity_log"] if campos_mexidos_no_app(con, business_id, [int(t["id"])])
                                         else [])
            if sinais:
                # Excluído, renegociado ou pago em parte no app: separar reescreveria a decisão de alguém
                # com o Delphi. Fica para gente decidir.
                for sinal in sinais:
                    tot.setdefault("sinais_do_app", {})[sinal] = tot.get("sinais_do_app", {}).get(sinal, 0) + 1
                print(f"  CODIGO {codigo:>6s}: indeterminado (título antigo mexido no app) — fica fora")
                print(f"                 motivo: {', '.join(sinais)}")
                tot["indeterminados"] += 1
                continue
            pks = [l["pk"] for l in linhas]
            marcas = ", ".join(["%s"] * len(pks))
            c.execute(f"SELECT COUNT(*) n FROM fin_titulos WHERE business_id=%s AND legacy_id IN ({marcas})",
                      (business_id, *pks))
            if int(c.fetchone()["n"]):
                # Alguma linha já tem título com a chave nova ao lado do antigo: separar criaria um segundo.
                print(f"  CODIGO {codigo:>6s}: indeterminado (linha já tem título próprio) — fica fora")
                tot["indeterminados"] += 1
                continue
            c.execute("SELECT COUNT(*) n FROM fin_titulo_baixas WHERE business_id=%s AND titulo_id=%s "
                      "AND estorno_de_id IS NOT NULL", (business_id, t["id"]))
            if int(c.fetchone()["n"]):
                # Estorno acompanha a baixa original; mover uma sem a outra separa o par. No Martinho não
                # há estorno (medido 2026-12-18): o grupo que tiver fica fora, para decisão à mão.
                print(f"  CODIGO {codigo:>6s}: indeterminado (título tem baixa estornada) — fica fora")
                tot["indeterminados"] += 1
                continue
            c.execute("SELECT id, valor_baixa, data_baixa FROM fin_titulo_baixas "
                      "WHERE business_id=%s AND titulo_id=%s AND estorno_de_id IS NULL", (business_id, t["id"]))
            baixas = [{"id": b["id"], "valor_baixa": float(b["valor_baixa"]), "data_baixa": dia(b["data_baixa"])}
                      for b in c.fetchall()]
            try:
                pedido = json.loads(t["metadata"] or "{}").get("delphi_codpedido")
            except (TypeError, ValueError):
                pedido = None
            plano = plano_da_colisao(linhas, {"pedido": pedido}, baixas)
            if "indeterminado" in plano:
                print(f"  CODIGO {codigo:>6s}: indeterminado ({plano['indeterminado']}) — fica fora")
                tot["indeterminados"] += 1
                continue
            if planos is not None:
                planos[codigo] = (int(t["id"]), plano)
            por_pk = {l["pk"]: l for l in linhas}
            dono = por_pk[plano["dono"]]
            perdas = [pk for pk in [plano["dono"], *plano["inserir"], *plano["fora"]] if vai_para_perda(por_pk[pk])]
            tot["perdas"] = tot.get("perdas", 0) + len(perdas)
            tot["v_perdas"] = tot.get("v_perdas", 0.0) + sum(por_pk[pk]["valor"] for pk in perdas)
            muda = [campo for campo, antes, depois in (
                ("valor", round(float(t["valor_total"]), 2), round(dono["valor"], 2)),
                ("vencimento", dia(t["vencimento"]), dono["vencimento"]),
                ("status", t["status"], dono["status"]), ("tipo", t["tipo"], dono["tipo"])) if antes != depois]
            for campo in muda:
                tot[f"dono_muda_{campo}"] = tot.get(f"dono_muda_{campo}", 0) + 1
            tot["v_titulos_antes"] += float(t["valor_total"])
            tot["v_titulos_depois"] += dono["valor"]
            valor_baixa = {b["id"]: b["valor_baixa"] for b in baixas}
            n = {k: sum(1 for d in plano["baixas"] if d[1] == k) for k in ("manter", "mover", "estornar")}
            tot["grupos"] += 1
            tot["titulos_separados"] += 1
            tot["baixas_mantidas"] += n["manter"]
            tot["baixas_movidas"] += n["mover"]
            tot["baixas_estornadas"] += n["estornar"]
            tot["v_movidas"] += sum(valor_baixa[i] for i, acao, _ in plano["baixas"] if acao == "mover")
            tot["titulos_novos"] += len(plano["inserir"])
            tot["v_novos"] += sum(por_pk[pk]["valor"] for pk in plano["inserir"])
            tot["baixas_novas"] += len(plano["baixas_novas"])
            tot["v_baixas_novas"] += sum(por_pk[pk]["valor"] for pk in plano["baixas_novas"])
            tot["fora"] += len(plano["fora"])
            tot["v_fora"] += sum(por_pk[pk]["valor"] for pk in plano["fora"])
            print(f"  CODIGO {codigo:>6s}: título fica com {plano['dono']} (muda: {', '.join(muda) or 'nada'}) · baixas manter {n['manter']} "
                  f"mover {n['mover']} estornar {n['estornar']} · inserir {len(plano['inserir'])} títulos "
                  f"e {len(plano['baixas_novas'])} baixas · fora do grupo, inseridos à parte (perda ou em aberto) {len(plano['fora'])}")
    print(f"  [separar] {tot}")
    return tot


def meio_perda_liberado(con) -> bool | None:
    """O ENUM de fin_titulo_baixas.meio_pagamento já tem 'perda'? None = não deu para ler (banco sem
    information_schema, como o de mentira dos testes). Em produção None também barra a gravação."""
    try:
        with con.cursor() as c:
            c.execute("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() "
                      "AND TABLE_NAME='fin_titulo_baixas' AND COLUMN_NAME='meio_pagamento'")
            r = c.fetchone()
    except Exception:  # noqa: BLE001 — qualquer falha de leitura vira "não sei", nunca "pode"
        return None
    if not r:
        return None
    tipo = r.get("COLUMN_TYPE") if isinstance(r, dict) else r[0]
    return f"'{MEIO_PERDA}'" in str(tipo)


def _inserir(c, tabela: str, linha: dict) -> int:
    cols = list(linha)
    c.execute(f"INSERT INTO {tabela} ({', '.join(cols)}, created_at, updated_at) "
              f"VALUES ({', '.join(['%s'] * len(cols))}, NOW(), NOW())", tuple(linha.values()))
    return c.lastrowid


def aplicar_separacao(con, business_id: int, ricos: dict[str, dict[str, dict]], planos: dict,
                      conta_baixa: int, created_by: int, regra_perda: str) -> dict:
    """Grava o plano de cada grupo (decisão [W] 2026-12-18). Não faz commit: quem chama confere e decide.

    ricos[CODIGO][PK] = {"fin": linha do Delphi, "data": fin_titulos montado, "linha": resumo do plano}.
    Por grupo: o título antigo troca para a chave da linha dona (e recebe os dados dela, como um
    re-run faria); as outras linhas viram títulos; cada baixa antiga vai para a linha que ela paga
    (ou sai, se a linha é cancelada); linha paga sem baixa ganha a sua; a receber em aberto até
    ULTIMO_ANO_DA_PERDA é quitado por uma baixa `perda` sem conta bancária.
    Toda escrita filtra business_id e confere o valor anterior; se uma não acerta 1 linha, levanta.
    O pymysql não liga CLIENT.FOUND_ROWS, então o MySQL conta só linha que MUDOU: por isso cada UPDATE
    daqui muda sempre uma coluna (legacy_id do título, idempotency_key da baixa, status da perda).
    """
    tot = {"titulos_rechaveados": 0, "titulos_inseridos": 0, "baixas_movidas": 0, "baixas_mantidas": 0,
           "baixas_estornadas": 0, "baixas_novas": 0, "baixas_perda": 0}

    def exige(n, o_que):
        if n != 1:
            raise RuntimeError(f"{o_que}: esperava 1 linha, mexeu em {n}")

    with con.cursor() as c:
        for codigo in sorted(planos, key=lambda x: int(x) if x.isdigit() else 0):
            titulo_id, plano = planos[codigo]
            grupo = ricos[codigo]
            dono = plano["dono"]
            # Trava o título antigo e as baixas dele (leitura travada vê o último commit, não o retrato da
            # transação): se outro processo baixou o título depois do plano impresso, o plano não vale mais.
            c.execute("SELECT id, metadata, updated_by, deleted_at FROM fin_titulos "
                      "WHERE id=%s AND business_id=%s AND legacy_id=%s FOR UPDATE", (titulo_id, business_id, codigo))
            travado = c.fetchall()
            exige(len(travado), f"título {codigo} (trava)")
            # A simulação só pôs no plano título sem sinal do app; se apareceu um entre o plano e a trava,
            # alguém mexeu agora (o app grava updated_by e o activity_log em toda ação): não sobrescreve.
            if (travado[0]["deleted_at"] is not None or mexido_no_app(travado[0])
                    or campos_mexidos_no_app(con, business_id, [titulo_id])):
                motivo = ", ".join(sinais_do_app(travado[0]) or ["deleted_at ou activity_log"])
                raise RuntimeError(f"título {codigo}: mexido no app depois do plano impresso ({motivo}); rode de novo")
            c.execute("SELECT id, valor_baixa FROM fin_titulo_baixas WHERE business_id=%s AND titulo_id=%s FOR UPDATE",
                      (business_id, titulo_id))
            valor_atual = {int(r["id"]): float(r["valor_baixa"]) for r in c.fetchall()}
            atuais = set(valor_atual)
            if atuais != {b[0] for b in plano["baixas"]}:
                raise RuntimeError(f"título {codigo}: as baixas mudaram depois do plano impresso; rode de novo")
            # Categoria e plano de contas não vêm do Delphi (a carga grava NULL): o título antigo fica com os
            # que tem. A categorização em lote do app e o backfill do plano gravam sem updated_by e sem
            # activity_log, então não há outro sinal de que alguém os preencheu.
            campos = {k: v for k, v in grupo[dono]["data"].items()
                      if k not in ("business_id", "numero", "origem", "origem_id", "created_by",
                                   "categoria_id", "plano_conta_id")}
            sets = ", ".join(f"{k}=%s" for k in campos)
            exige(c.execute(f"UPDATE fin_titulos SET {sets}, updated_at=NOW() "
                            f"WHERE id=%s AND business_id=%s AND legacy_id=%s",
                            (*campos.values(), titulo_id, business_id, codigo)), f"título {codigo}")
            tot["titulos_rechaveados"] += 1
            ids = {dono: titulo_id}
            for pk in [*plano["inserir"], *plano["fora"]]:
                ids[pk] = _inserir(c, "fin_titulos", grupo[pk]["data"])
                tot["titulos_inseridos"] += 1
            for baixa_id, acao, alvo in plano["baixas"]:
                fin_alvo = grupo[alvo]["fin"]
                # A baixa passa a representar a linha que ela paga: juros, desconto e observação vêm dela
                # (a carga antiga gravou os da última linha do grupo). A chave sempre muda (CODIGO → PK).
                # A conta vai para a da empresa, a mesma das baixas novas: a carga de 2026-05 gravou as
                # baixas da 164 na conta de reserva id=1, que é de outra empresa (Tier 0).
                exige(c.execute("UPDATE fin_titulo_baixas SET titulo_id=%s, idempotency_key=%s, conta_bancaria_id=%s, "
                                "juros=%s, desconto=%s, "
                                "observacoes=%s WHERE id=%s AND business_id=%s AND titulo_id=%s",
                                (ids[alvo], chave_baixa(business_id, alvo), conta_baixa,
                                 normalize_decimal(fin_alvo.get("JUROS")),
                                 normalize_decimal(fin_alvo.get("DESCONTO")),
                                 f"Importado de FINANCEIRO Delphi PK={alvo}", baixa_id, business_id, titulo_id)),
                      f"baixa {baixa_id}")
                if acao == "estornar":
                    # A linha que ela pagava está cancelada no Delphi. A regra do Financeiro é estornar, nunca
                    # apagar (decisão 2026-12-20): a baixa vai para o título dessa linha, com a chave dela, e
                    # ganha ali a linha de estorno (valor negativo, sem conta, estorno_de_id), como no app.
                    # A estornada fica na conta da empresa, como as outras (sai da reserva id=1, que pode ser
                    # de outra empresa); relatório que segue a regra do Financeiro exclui a estornada e o estorno.
                    c.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa,"
                              " juros, multa, desconto, data_baixa, meio_pagamento, idempotency_key, estorno_de_id,"
                              " observacoes, created_by) VALUES (%s, %s, NULL, %s, 0, 0, 0, %s, 'outro', %s, %s, %s, %s)",
                              (business_id, ids[alvo], -valor_atual[baixa_id], date.today().isoformat(),
                               chave_estorno(business_id, alvo), baixa_id,
                               f"Estorno: linha {alvo} cancelada no Delphi (separação da chave)", created_by))
                    tot["baixas_estornadas"] += 1
                    tot.setdefault("estornos", []).append({"baixa_id": baixa_id, "pk": alvo, "titulo_id": ids[alvo]})
                    continue
                tot["baixas_mantidas" if acao == "manter" else "baixas_movidas"] += 1
            for pk in plano["baixas_novas"]:
                baixa = map_baixa(grupo[pk]["fin"], ids[pk], business_id, conta_baixa, created_by)
                cols = list(baixa)
                c.execute(f"INSERT INTO fin_titulo_baixas ({', '.join(cols)}) VALUES ({', '.join(['%s'] * len(cols))})",
                          tuple(baixa.values()))
                tot["baixas_novas"] += 1
            for pk, tid in ids.items():
                linha = grupo[pk]["linha"]
                if not vai_para_perda(linha):
                    continue
                c.execute("INSERT INTO fin_titulo_baixas (business_id, titulo_id, conta_bancaria_id, valor_baixa, juros,"
                          " multa, desconto, data_baixa, meio_pagamento, idempotency_key, observacoes, created_by)"
                          " VALUES (%s, %s, NULL, %s, 0, 0, 0, %s, %s, %s, %s, %s)",
                          # O valor inteiro do título (4 casas, como a coluna): a 2 casas o meio centavo ficava em aberto.
                          (business_id, tid, round(linha["valor"], 4), data_da_perda(linha["vencimento"], regra_perda),
                           MEIO_PERDA, chave_perda(business_id, pk),
                           f"Perda: a receber de {linha['vencimento'].year} sem pagamento no Delphi "
                           f"(decisão [W] 2026-12-18) PK={pk}", created_by))
                exige(c.execute("UPDATE fin_titulos SET status='quitado', valor_aberto=0, updated_at=NOW() "
                                "WHERE id=%s AND business_id=%s AND status='aberto'", (tid, business_id)), f"perda {pk}")
                tot["baixas_perda"] += 1
    return tot


def _mesmo_valor_gravado(obtido, quer) -> bool:
    """O que o banco devolve (Decimal, date, texto do JSON) bate com o que o importador montou?"""
    if quer is None or obtido is None:
        return quer is None and obtido is None
    if isinstance(quer, bool):
        return bool(obtido) == quer
    if isinstance(quer, (int, float)):
        try:
            return abs(float(obtido) - float(quer)) < 0.005
        except (TypeError, ValueError):
            return False
    if isinstance(quer, date):
        return str(obtido)[:10] == quer.isoformat()[:10]
    if isinstance(quer, str) and quer[:1] in "{[":
        try:
            a, b = json.loads(obtido), json.loads(quer)
        except (TypeError, ValueError):
            return False
        if isinstance(a, dict) and isinstance(b, dict):
            # A hora da carga muda a cada execução; conferir de novo o que já foi gravado não pode acusar isso.
            a, b = ({k: v for k, v in x.items() if k != "imported_at_iso"} for x in (a, b))
        return a == b
    return str(obtido) == str(quer)


def conferir_separacao(con, business_id: int, ricos: dict[str, dict[str, dict]],
                       regra_perda: str | None = None) -> tuple[list[str], dict]:
    """Os dois caminhos da conferência depois de gravar (ou da simulação de leitura, se nada foi gravado).

    Caminho 1, linha a linha: cada PK do Delphi tem exatamente um título, com valor, status e valor
    em aberto esperados, e as baixas somam o pago e a perda esperados (`estado_esperado`).
    Caminho 2, agregado: SUM/COUNT feitos pelo MySQL sobre todos os títulos dos grupos, comparados
    com a soma das linhas do Delphi. Devolve (divergências, agregados)."""
    esperado = {pk: (v["linha"], estado_esperado(v["linha"])) for g in ricos.values() for pk, v in g.items()}
    ricos_dados = {pk: v.get("data") for g in ricos.values() for pk, v in g.items()}
    ricos_fin = {pk: v.get("fin") for g in ricos.values() for pk, v in g.items()}
    juros_desconto: dict[int, tuple[float, float]] = {}
    detalhe_baixas: dict[int, list[dict]] = {}
    estornos: dict[str, list[dict]] = {}
    # Baixa ativa: não é estorno nem foi estornada (a baixa de linha cancelada fica com o par).
    ATIVA = ("b.estorno_de_id IS NULL AND NOT EXISTS (SELECT 1 FROM fin_titulo_baixas e "
             "WHERE e.business_id=b.business_id AND e.estorno_de_id=b.id) AND")
    # Terceiro caminho, só com a linha crua do Delphi: SUM(VALOR) sem passar pelo mapeamento.
    bruto = [v["fin"].get("VALOR") for g in ricos.values() for v in g.values() if v.get("fin") is not None]
    pks = list(esperado)
    divergencias: list[str] = []
    gravado: dict[str, list[dict]] = {}
    baixas: dict[int, dict[str, float]] = {}
    agg_mysql = {"titulos": 0, "valor": 0.0, "aberto": 0.0, "pago": 0.0, "perda": 0.0}
    with con.cursor() as c:
        for i in range(0, len(pks), 500):
            lote = pks[i:i + 500]
            marcas = ", ".join(["%s"] * len(lote))
            c.execute(f"SELECT * FROM fin_titulos "
                      f"WHERE business_id=%s AND legacy_id IN ({marcas})", (business_id, *lote))
            for r in c.fetchall():
                gravado.setdefault(str(r["legacy_id"]), []).append(r)
            c.execute(f"SELECT b.titulo_id, SUM(b.juros) j, SUM(b.desconto) d FROM fin_titulo_baixas b "
                      f"JOIN fin_titulos t ON t.id=b.titulo_id AND t.business_id=b.business_id "
                      f"WHERE b.business_id=%s AND b.estorno_de_id IS NULL AND NOT EXISTS (SELECT 1 FROM fin_titulo_baixas e WHERE e.business_id=b.business_id AND e.estorno_de_id=b.id) AND b.meio_pagamento<>%s "
                      f"AND t.legacy_id IN ({marcas}) GROUP BY b.titulo_id", (business_id, MEIO_PERDA, *lote))
            for r in c.fetchall():
                juros_desconto[int(r["titulo_id"])] = (float(r["j"] or 0), float(r["d"] or 0))
            c.execute(f"SELECT b.titulo_id, b.meio_pagamento, b.data_baixa, b.conta_bancaria_id, b.multa, b.observacoes, "
                      f"b.idempotency_key, "
                      f"cb.id conta_da_empresa "
                      f"FROM fin_titulo_baixas b JOIN fin_titulos t ON t.id=b.titulo_id AND t.business_id=b.business_id "
                      f"LEFT JOIN fin_contas_bancarias cb ON cb.id=b.conta_bancaria_id AND cb.business_id=b.business_id "
                      f"AND cb.deleted_at IS NULL "
                      f"WHERE b.business_id=%s AND b.estorno_de_id IS NULL AND NOT EXISTS (SELECT 1 FROM fin_titulo_baixas e WHERE e.business_id=b.business_id AND e.estorno_de_id=b.id) AND t.legacy_id IN ({marcas})",
                      (business_id, *lote))
            for r in c.fetchall():
                detalhe_baixas.setdefault(int(r["titulo_id"]), []).append(r)
            # Estornos (a baixa de linha cancelada): no mesmo título da baixa, valor exatamente oposto, sem
            # conta, um por baixa, e só em linha que não grava baixa (cancelada).
            c.execute(f"SELECT t.legacy_id pk, b.id, b.titulo_id, b.valor_baixa v, e.titulo_id et, e.valor_baixa ev, "
                      f"e.conta_bancaria_id ec, e.idempotency_key ek FROM fin_titulo_baixas e "
                      f"JOIN fin_titulo_baixas b ON b.id=e.estorno_de_id AND b.business_id=e.business_id "
                      f"JOIN fin_titulos t ON t.id=b.titulo_id AND t.business_id=b.business_id "
                      f"WHERE e.business_id=%s AND t.legacy_id IN ({marcas})", (business_id, *lote))
            for r in c.fetchall():
                estornos.setdefault(str(r["pk"]), []).append(r)
            c.execute(f"SELECT b.titulo_id, b.meio_pagamento, SUM(b.valor_baixa) s FROM fin_titulo_baixas b "
                      f"JOIN fin_titulos t ON t.id=b.titulo_id AND t.business_id=b.business_id "
                      f"WHERE b.business_id=%s AND b.estorno_de_id IS NULL AND NOT EXISTS (SELECT 1 FROM fin_titulo_baixas e WHERE e.business_id=b.business_id AND e.estorno_de_id=b.id) AND t.legacy_id IN ({marcas}) "
                      f"GROUP BY b.titulo_id, b.meio_pagamento", (business_id, *lote))
            for r in c.fetchall():
                chave = "perda" if r["meio_pagamento"] == MEIO_PERDA else "pago"
                baixas.setdefault(int(r["titulo_id"]), {"pago": 0.0, "perda": 0.0})[chave] += float(r["s"])
            # Agregado: dois SELECT separados (título e baixa) para um JOIN não multiplicar valor.
            c.execute(f"SELECT COUNT(*) n, COALESCE(SUM(valor_total),0) v, COALESCE(SUM(valor_aberto),0) a "
                      f"FROM fin_titulos WHERE business_id=%s AND legacy_id IN ({marcas})", (business_id, *lote))
            r = c.fetchone()
            agg_mysql["titulos"] += int(r["n"])
            agg_mysql["valor"] += float(r["v"])
            agg_mysql["aberto"] += float(r["a"])
            c.execute(f"SELECT COALESCE(SUM(CASE WHEN meio_pagamento<>%s THEN valor_baixa END),0) p, "
                      f"COALESCE(SUM(CASE WHEN meio_pagamento=%s THEN valor_baixa END),0) d FROM fin_titulo_baixas b "
                      f"WHERE b.business_id=%s AND {ATIVA} b.titulo_id IN "
                      f"(SELECT id FROM fin_titulos WHERE business_id=%s AND legacy_id IN ({marcas}))",
                      (MEIO_PERDA, MEIO_PERDA, business_id, business_id, *lote))
            r = c.fetchone()
            agg_mysql["pago"] += float(r["p"])
            agg_mysql["perda"] += float(r["d"])
    agg_delphi = {"titulos": len(pks), "valor": 0.0, "aberto": 0.0, "pago": 0.0, "perda": 0.0}
    for pk, (linha, est) in esperado.items():
        agg_delphi["valor"] += linha["valor"]
        agg_delphi["aberto"] += est["valor_aberto"]
        agg_delphi["pago"] += est["pago"]
        agg_delphi["perda"] += est["perda"]
        achados = gravado.get(pk, [])
        if len(achados) != 1:
            divergencias.append(f"{pk}: {len(achados)} títulos")
            continue
        t = achados[0]
        b = baixas.get(int(t["id"]), {"pago": 0.0, "perda": 0.0})
        dados = ricos_dados.get(pk)
        if dados:
            # Todo campo que o título herda da linha dele. Ficam de fora só os que o UPDATE da dona não
            # toca (o título continua sendo o mesmo registro) e os que a perda muda de propósito.
            for campo, quer in dados.items():
                if campo in ("business_id", "numero", "origem", "origem_id", "created_by", "status", "valor_aberto",
                             "tipo", "valor_total", "vencimento",  # os três últimos: comparados abaixo
                             "categoria_id", "plano_conta_id"):  # não vêm do Delphi: o antigo guarda os seus
                    continue
                if not _mesmo_valor_gravado(t.get(campo), quer):
                    divergencias.append(f"{pk}: {campo}")
        fin = ricos_fin.get(pk)
        if fin is not None:
            # Contra a linha CRUA do Delphi, sem passar pelo mapeamento do importador (o resumo e o
            # estado esperado vêm do mesmo mapeamento que gravou; isto não).
            cru_tipo = "receber" if "RECEB" in str(fin.get("TIPO") or "").upper() else "pagar"
            if t.get("tipo") != cru_tipo:
                divergencias.append(f"{pk}: tipo cru")
            cru_venc = _como_data(fin.get("VENCTO"))
            if cru_venc is not None and str(t.get("vencimento"))[:10] != cru_venc.isoformat():
                divergencias.append(f"{pk}: vencimento cru")
            if str(fin.get("STATUS") or "").upper().strip().startswith("INATIVO") and t.get("status") != "cancelado":
                divergencias.append(f"{pk}: status cru")
        if fin is not None and grava_baixa(linha["status"]) and linha["datapagto"] is not None:
            b_jd = juros_desconto.get(int(t["id"]), (0.0, 0.0))
            for campo, obtido, quer in (("juros", b_jd[0], normalize_decimal(fin.get("JUROS"))),
                                        ("desconto", b_jd[1], normalize_decimal(fin.get("DESCONTO")))):
                if abs(obtido - quer) >= 0.005:
                    divergencias.append(f"{pk}: {campo}")
        pagas = [bx for bx in detalhe_baixas.get(int(t["id"]), []) if bx["meio_pagamento"] != MEIO_PERDA]
        if len(pagas) != (1 if linha["datapagto"] is not None and grava_baixa(linha["status"]) else 0):
            divergencias.append(f"{pk}: baixas")  # ex.: duas de 35 no lugar de uma de 70 somam igual
        for e in estornos.get(pk, []):
            if (int(e["et"]) != int(e["titulo_id"]) or abs(float(e["ev"]) + float(e["v"])) >= 0.005
                    or e["ec"] is not None or e["ek"] != chave_estorno(business_id, pk)):
                divergencias.append(f"{pk}: estorno")
            if grava_baixa(linha["status"]):
                divergencias.append(f"{pk}: estorno em linha ativa")
        perdas = [bx for bx in detalhe_baixas.get(int(t["id"]), []) if bx["meio_pagamento"] == MEIO_PERDA]
        if len(perdas) != (1 if est["perda"] else 0):
            divergencias.append(f"{pk}: baixas de perda")  # idem: duas perdas de meio valor somam igual
        for bx in detalhe_baixas.get(int(t["id"]), []):
            data_bx = str(bx["data_baixa"])[:10]
            if bx["meio_pagamento"] == MEIO_PERDA:
                if bx["conta_bancaria_id"] is not None:
                    divergencias.append(f"{pk}: conta da perda")
                if regra_perda and data_bx != data_da_perda(linha["vencimento"], regra_perda).isoformat():
                    divergencias.append(f"{pk}: data da perda")
                if linha["vencimento"] is not None and data_bx < str(linha["vencimento"])[:10]:
                    divergencias.append(f"{pk}: perda antes do vencimento")  # ex.: --data-perda fixa cedo demais
                if bx["idempotency_key"] != chave_perda(business_id, pk):
                    divergencias.append(f"{pk}: chave da perda")
            else:
                if bx["conta_da_empresa"] is None:
                    divergencias.append(f"{pk}: conta da baixa")
                if bx["meio_pagamento"] != "outro" or float(bx["multa"] or 0) != 0.0:
                    divergencias.append(f"{pk}: meio ou multa da baixa")  # o Delphi não distingue o meio
                if bx["observacoes"] != f"Importado de FINANCEIRO Delphi PK={pk}":
                    divergencias.append(f"{pk}: observação da baixa")
                if linha["datapagto"] is None or data_bx != str(linha["datapagto"])[:10]:
                    divergencias.append(f"{pk}: data da baixa")
                if bx["idempotency_key"] != chave_baixa(business_id, pk):
                    # Chave errada: a próxima carga normal não acharia a baixa e gravaria outra (pagamento em dobro).
                    divergencias.append(f"{pk}: chave da baixa")
        venc = t.get("vencimento")
        venc = venc.date() if isinstance(venc, datetime) else (
            venc if isinstance(venc, date) or venc is None else date.fromisoformat(str(venc)[:10]))
        for campo, obtido, quer in (("valor", float(t["valor_total"]), linha["valor"]),
                                    ("vencimento", venc, linha["vencimento"]),
                                    ("status", t["status"], est["status"]),
                                    ("tipo", t["tipo"], linha["tipo"]),
                                    ("aberto", float(t["valor_aberto"]), est["valor_aberto"]),
                                    ("pago", b["pago"], est["pago"]), ("perda", b["perda"], est["perda"])):
            igual = obtido == quer if not isinstance(quer, float) else abs(obtido - quer) < 0.005
            if not igual:
                divergencias.append(f"{pk}: {campo}")
    for k in ("valor", "aberto", "pago", "perda"):
        if abs(round(agg_mysql[k], 2) - round(agg_delphi[k], 2)) >= 0.005:
            divergencias.append(f"agregado {k}")
    if agg_mysql["titulos"] != agg_delphi["titulos"]:
        divergencias.append("agregado titulos")
    if bruto and abs(round(sum(float(x) for x in bruto), 2) - round(agg_mysql["valor"], 2)) >= 0.005:
        divergencias.append("agregado valor bruto do Delphi")
    return divergencias, {"delphi": agg_delphi, "mysql": agg_mysql}


def acao_da_chave(existe_pk: bool, existe_codigo: bool, codigo_repetido_na_origem: bool) -> str:
    """O que o re-run faz com a linha, olhando o que já está gravado.

    - atualizar: já existe título com a PK completa.
    - migrar:    só existe o título antigo (legacy_id = CODIGO) e o CODIGO é único na origem — o
                 título é desta linha; troca a chave dele (e a da baixa) e segue como UPDATE.
    - colisao:   existe o título antigo, mas o CODIGO se repete na origem — ele juntou linhas
                 diferentes. Não grava nada: separar é o backfill (valor + baixa), com o sim do [W].
    - inserir:   nada gravado para esta linha.
    """
    if existe_pk:
        return "atualizar"
    if existe_codigo:
        return "colisao" if codigo_repetido_na_origem else "migrar"
    return "inserir"


def _mes(vencto) -> str:
    d = _como_data(vencto)
    return d.strftime("%Y-%m") if d else "sem-data"


def conferencia_por_mes(agregado_firebird: dict, gravado: dict) -> tuple[list[tuple], bool]:
    """Junta os dois caminhos por mês: (mes, n_fb, soma_fb, n_grava, soma_grava, confere).

    agregado_firebird vem do SUM/COUNT feito no próprio Firebird; gravado vem da soma das linhas
    que o importador montou. Os dois contam só título não cancelado.
    """
    linhas = []
    tudo_confere = True
    for mes in sorted(set(agregado_firebird) | set(gravado)):
        n_fb, s_fb = agregado_firebird.get(mes, (0, 0.0))
        n_gr, s_gr = gravado.get(mes, (0, 0.0))
        confere = n_fb == n_gr and abs(round(s_fb, 2) - round(s_gr, 2)) < 0.005
        tudo_confere = tudo_confere and confere
        linhas.append((mes, n_fb, s_fb, n_gr, s_gr, confere))
    return linhas, tudo_confere


def _selftest() -> int:
    chave_legada = _carregar_chave_legada()
    contatos = {"12345678000199": 10, "PES:7": 20, "98765432100": 30}
    pessoas = [
        {"CODIGO": 1, "CNPJCPF": "12.345.678/0001-99"},  # CNPJ com máscara (fictício) # pii-allowlist
        {"CODIGO": 7, "CNPJCPF": None},                   # sem documento
        {"CODIGO": 8, "CNPJCPF": "987.654.321-00"},       # CPF (fictício) # pii-allowlist
        {"CODIGO": 9, "CNPJCPF": "11111111000111"},       # documento sem contato
        {"CODIGO": 10, "CNPJCPF": "123"},                 # documento inválido, sem contato PES:10
        {"CODIGO": None, "CNPJCPF": "12345678000199"},    # sem código
    ]
    got = cliente_por_pessoa(pessoas, contatos, chave_legada)
    esperado = {"1": 10, "7": 20, "8": 30}
    if got != esperado:
        print(f"[selftest] FALHOU: {got} != {esperado}", file=sys.stderr)
        return 1
    print("[selftest] OK: 3 pessoas ligadas, 3 sem contato ficam sem cliente")

    falhas: list[str] = []

    def conferir(nome, obtido, esperado):
        if obtido != esperado:
            falhas.append(f"{nome}: {obtido!r} != {esperado!r}")

    chaves = {("123/1", "50"), ("77", "51")}
    conferir("mensalidade casa doc+pessoa", e_titulo_de_mensalidade(
        {"TIPO": "A RECEBER", "DOCUMENTO": " 123/1 ", "PESSOA_RESPONSAVEL_CODIGO": 50}, chaves), True)
    conferir("RECEBIDA também é receber", e_titulo_de_mensalidade(
        {"TIPO": "RECEBIDA", "DOCUMENTO": "77", "PESSOA_RESPONSAVEL_CODIGO": "51"}, chaves), True)
    conferir("mesmo documento de outra pessoa não casa", e_titulo_de_mensalidade(
        {"TIPO": "A RECEBER", "DOCUMENTO": "123/1", "PESSOA_RESPONSAVEL_CODIGO": 51}, chaves), False)
    conferir("a pagar nunca é mensalidade", e_titulo_de_mensalidade(
        {"TIPO": "A PAGAR", "DOCUMENTO": "77", "PESSOA_RESPONSAVEL_CODIGO": 51}, chaves), False)
    conferir("sem documento não casa", e_titulo_de_mensalidade(
        {"TIPO": "A RECEBER", "DOCUMENTO": None, "PESSOA_RESPONSAVEL_CODIGO": 50}, chaves), False)

    hoje = date(2026, 12, 18)
    conferir("faixa passado", faixa_vencimento(date(2026, 11, 30), hoje), "passado")
    conferir("faixa mês corrente (dia anterior)", faixa_vencimento(date(2026, 12, 1), hoje), "mes_corrente")
    conferir("faixa mês corrente (dia posterior)", faixa_vencimento(datetime(2026, 12, 31, 10), hoje), "mes_corrente")
    conferir("faixa futuro", faixa_vencimento(date(2027, 1, 1), hoje), "futuro")
    conferir("faixa sem data", faixa_vencimento(None, hoje), "sem_data")
    conferir("corte: depois sai", alem_do_corte(date(2027, 1, 10), date(2026, 12, 31)), True)
    conferir("corte: no dia fica", alem_do_corte(date(2026, 12, 31), date(2026, 12, 31)), False)
    conferir("sem corte nada sai", alem_do_corte(date(2030, 1, 1), None), False)

    # Cancelado vence pagamento: status cancelado e sem baixa, mesmo com DATAPAGTO.
    status_cancelado_pago = map_status("INATIVO CANCELADO", date(2026, 5, 10), "unknown:INATIVO CANCELADO")
    conferir("INATIVO com DATAPAGTO é cancelado", status_cancelado_pago, "cancelado")
    conferir("cancelado não grava baixa", grava_baixa(status_cancelado_pago), False)
    conferir("quitado grava baixa", grava_baixa(map_status("ATIVO", date(2026, 5, 10), "real")), True)
    conferir("agrupado filho fica fora", classify_status("INATIVO AGRUPADO"), ("skip", "skip_filha_agrupada"))

    linhas, ok = conferencia_por_mes({"2026-11": (2, 30.0)}, {"2026-11": (2, 30.0)})
    conferir("conferência igual confere", (ok, linhas[0][5]), (True, True))
    linhas, ok = conferencia_por_mes({"2026-11": (2, 30.0)}, {"2026-11": (2, 30.01), "2026-12": (1, 5.0)})
    conferir("conferência acusa diferença de centavo e mês a mais", (ok, [l[5] for l in linhas]), (False, [False, False]))

    def origem_fake(row):
        return "x" if row.get("IS_MEN") == "S" and row.get("_TEM_TITULO_6M") else None
    carga = pessoas_da_carga(
        [{"CODIGO": 50, "IS_MEN": "S"}, {"CODIGO": 51, "IS_MEN": "S"}, {"CODIGO": 52}, {"CODIGO": None, "IS_MEN": "S"}],
        {"50": {"_TEM_TITULO_6M": True}, "52": {"_TEM_TITULO_6M": True}}, origem_fake)
    conferir("carga usa a regra dos contatos com as marcas", carga, {"50"})
    a = {"CODEMPRESA": 1, "CODPEDIDO": 10, "CODIGO": 3}
    b = {"CODEMPRESA": 1, "CODPEDIDO": 11, "CODIGO": 3}
    conferir("PK completa separa CODIGO repetido", legacy_id_financeiro(a) != legacy_id_financeiro(b), True)
    conferir("PK completa no formato empresa-pedido-codigo", legacy_id_financeiro(a), "1-10-3")
    # Fora do --so-mensalidade também: a carga do Martinho juntou 4.464 linhas em 17 títulos.
    conferir("todo modo usa a PK (não só a mensalidade)", legacy_id_financeiro({"CODEMPRESA": 1, "CODPEDIDO": "46466-1", "CODIGO": 96147}), "1-46466-1-96147")
    conferir("baixa de linhas irmãs tem chaves diferentes", chave_baixa(164, legacy_id_financeiro(a)) != chave_baixa(164, legacy_id_financeiro(b)), True)
    conferir("chave da baixa curta segue legível", chave_baixa(164, "1-10-3"), "leg-164-1-10-3")
    longa1, longa2 = "1-" + "9" * 30 + "-1", "1-" + "9" * 30 + "-2"
    conferir("chave da baixa longa cabe em 36", len(chave_baixa(164, longa1)) <= 36, True)
    conferir("chave da baixa longa não junta duas PKs", chave_baixa(164, longa1) != chave_baixa(164, longa2), True)
    conferir("re-run: PK já gravada atualiza", acao_da_chave(True, True, True), "atualizar")
    conferir("re-run: CODIGO único da carga antiga migra", acao_da_chave(False, True, False), "migrar")
    conferir("re-run: CODIGO repetido da carga antiga para", acao_da_chave(False, True, True), "colisao")
    conferir("re-run: sem nada gravado insere", acao_da_chave(False, False, True), "inserir")
    linhas_origem = [
        {"CODIGO": 1, "VALOR": 10, "STATUS": "ATIVO", "CODPEDIDO": 100},
        {"CODIGO": 1, "VALOR": 20, "STATUS": "ATIVO", "CODPEDIDO": 101},
        {"CODIGO": 7, "VALOR": 30, "STATUS": "ATIVO", "CODPEDIDO": 0},
        {"CODIGO": 7, "VALOR": 30, "STATUS": "INATIVO AGRUPADO", "CODPEDIDO": 5},
        {"CODIGO": 8, "VALOR": 0, "STATUS": "ATIVO", "CODPEDIDO": 0},
        {"CODIGO": 8, "VALOR": 40, "STATUS": "ATIVO", "CODPEDIDO": 9, "ATIVO": "N"},
        {"CODIGO": 8, "VALOR": 40, "STATUS": "ATIVO", "CODPEDIDO": 6},
    ]
    conferir("repetido só conta linha que entra", codigos_repetidos_na_carga(linhas_origem), {"1": 2})
    d1, d2 = date(2013, 3, 10), date(2013, 4, 10)
    grupo = [
        {"pk": "1-A-1", "tipo": "receber", "status": "quitado", "valor": 100.0, "vencimento": d1, "datapagto": d1},
        {"pk": "1-B-1", "tipo": "receber", "status": "quitado", "valor": 80.0, "vencimento": d2, "datapagto": d2},
        {"pk": "1-C-1", "tipo": "receber", "status": "aberto", "valor": 50.0, "vencimento": d2, "datapagto": None},
        {"pk": "1-D-1", "tipo": "receber", "status": "cancelado", "valor": 70.0, "vencimento": d2, "datapagto": d1},
        {"pk": "1-E-1", "tipo": "pagar", "status": "aberto", "valor": 30.0, "vencimento": d2, "datapagto": None},
    ]
    for l, ped in zip(grupo, "ABCDE"):
        l["pedido"] = ped
    plano = plano_da_colisao(grupo, {"pedido": "A"},
                             [{"id": 2, "valor_baixa": 80.0, "data_baixa": d2},
                              {"id": 3, "valor_baixa": 70.0, "data_baixa": d1}])
    conferir("colisão: título fica com a linha que ele carrega", plano["dono"], "1-A-1")
    conferir("colisão: baixa de outra linha muda de título; a de cancelada é estornada",
             plano["baixas"], [(2, "mover", "1-B-1"), (3, "estornar", "1-D-1")])
    conferir("colisão: a receber em aberto fica fora; a pagar em aberto entra",
             (plano["inserir"], plano["fora"]), (["1-B-1", "1-D-1", "1-E-1"], ["1-C-1"]))
    conferir("colisão: dono pago sem baixa ganha a dele; a já movida não duplica", plano["baixas_novas"], ["1-A-1"])
    conferir("colisão: dois donos possíveis não grava",
             "indeterminado" in plano_da_colisao(grupo + [dict(grupo[0], pk="2-A-1")], {"pedido": "A"}, []), True)
    conferir("colisão: título sem pedido no metadata não grava",
             "indeterminado" in plano_da_colisao(grupo, {"pedido": None}, []), True)
    conferir("colisão: baixa sem linha paga não grava",
             "indeterminado" in plano_da_colisao(grupo, {"pedido": "A"},
                                                  [{"id": 9, "valor_baixa": 999.0, "data_baixa": d1}]), True)
    conferir("pedido nulo não quebra", chave_pk_financeiro({"CODEMPRESA": 4, "CODPEDIDO": None, "CODIGO": 9}), "4--9")
    conferir("fim do mês", fim_do_mes(date(2026, 12, 18)), date(2026, 12, 31))
    conferir("fim de fevereiro", fim_do_mes(date(2028, 2, 3)), date(2028, 2, 29))
    base = base_da_assinatura([
        {"pessoa": "50", "status": "quitado", "vencimento": date(2026, 11, 10), "ordem": 1, "valor": 90.0},
        {"pessoa": "50", "status": "cancelado", "vencimento": date(2026, 12, 10), "ordem": 2, "valor": 99.0},
        {"pessoa": "50", "status": "aberto", "vencimento": date(2026, 12, 15), "ordem": 3, "valor": 95.0},
        {"pessoa": "51", "status": "cancelado", "vencimento": date(2026, 12, 5), "ordem": 4, "valor": 10.0},
        {"pessoa": "52", "status": "quitado", "vencimento": date(2026, 10, 20), "ordem": 5, "valor": 40.0},
        {"pessoa": "52", "status": "quitado", "vencimento": date(2026, 10, 20), "ordem": 6, "valor": 45.0},
    ])
    conferir("assinatura: último não cancelado", (base["50"]["valor"], base["50"]["dia"]), (95.0, 15))
    conferir("assinatura: só cancelado não gera", "51" in base, False)
    conferir("assinatura: empate pega o maior CODIGO", base["52"]["valor"], 45.0)

    if falhas:
        for f in falhas:
            print(f"[selftest] FALHOU {f}", file=sys.stderr)
        return 1
    print("[selftest] OK: modo mensalidade (casamento, faixas, corte, cancelado sem baixa, conferência)")
    return 0

# Cols canônicas FINANCEIRO (Martinho v1404). Adapter detecta ausentes.
FINANCEIRO_COLS = [
    "CODIGO", "CODPEDIDO", "CODEMPRESA", "RAZAOSOCIAL", "DOCUMENTO",
    "NOTAFISCAL", "HISTORICO", "EMISSAO", "VENCTO", "DATAPAGTO",
    "VALOR", "JUROS", "DESCONTO", "CODPLANOCONTAS", "TIPOPAGTO",
    "CONDICAOPAGTO", "PARCELA", "TIPO", "STATUS",
    "BOLETO_NOSSO_NR", "DT_COMPETENCIA", "CODCONTA", "ATIVO",
    "PESSOA_RESPONSAVEL_CODIGO",
]

# BOLETO_NOSSO_NR saiu da lista (2026-11-04): é a referência do banco para baixar o boleto
# pago (sem ela o título migrado nunca casa com o recebimento no Inter/BB). Não identifica
# pessoa — é um número sequencial da carteira. Fica em metadata.boleto_nosso_numero.
PII_FIELDS = {"RAZAOSOCIAL", "DOCUMENTO", "NOTAFISCAL"}

WRITE_OFF_AGE_DAYS = 365

STATUS_FILTERS = {
    "ATIVO*": "skip_saldo_virtual",
    "INATIVO AGRUPADO": "skip_filha_agrupada",
    "INATIVO EXCLUIDO": "skip_venda_cancelada",
    "INATIVO EXCLUIDA": "skip_venda_cancelada",
    "INATIVO EXCULIDO": "skip_venda_cancelada",
    "INATIVO EXC.AGRUPADO": "skip_lixo",
    "INATIVO PREVISÃO": "skip_previsao_cancelada",
    "INATIVO PREVISAO": "skip_previsao_cancelada",
    "ATIVO": "real",
    "ATIVO EM ESPERA": "real_em_espera",
    "ATIVO AGRUPADO": "real_agrupador",
    "ATIVO PREVISAO": "real_previsao",
    "INATIVO CANCELADA": "real_cancelado",
}


def classify_status(raw_status):
    s = (raw_status or "ATIVO").upper().strip()
    kind = STATUS_FILTERS.get(s)
    if kind is None:
        return ("import", f"unknown:{raw_status}")
    if kind.startswith("skip_"):
        return ("skip", kind)
    return ("import", kind)


def get_existing_cols(con, table: str) -> set[str]:
    cur = con.cursor()
    try:
        cur.execute(f"SELECT FIRST 1 * FROM {table}")
        return {d[0] for d in cur.description or []}
    finally:
        cur.close()


def _tem_tabela(con, table: str) -> bool:
    cur = con.cursor()
    cur.execute("SELECT COUNT(*) FROM RDB$RELATIONS WHERE RDB$RELATION_NAME = ?", (table,))
    return cur.fetchone()[0] > 0


def normalize_str(raw, max_len=None) -> str | None:
    if raw is None: return None
    s = str(raw).strip()
    if not s: return None
    if max_len and len(s) > max_len: s = s[:max_len]
    return s


def normalize_decimal(raw) -> float:
    if raw is None or raw == "": return 0.0
    try: return float(raw)
    except (ValueError, TypeError): return 0.0


def redact_pii(v):
    if v is None or v == "": return None
    return "[REDACTED]"


def parse_parcela(raw) -> tuple[int | None, int | None]:
    """'1/3' → (1, 3) · '5' → (5, None) · None → (None, None)."""
    if not raw: return None, None
    s = str(raw).strip()
    if "/" in s:
        try:
            a, b = s.split("/", 1)
            return int(a.strip()), int(b.strip())
        except (ValueError, TypeError):
            return None, None
    try: return int(s), None
    except (ValueError, TypeError): return None, None


def map_tipo(raw: str) -> str:
    """FINANCEIRO.TIPO Delphi → fin_titulos.tipo enum.

    O Delphi grava 4 valores: 'A RECEBER' e 'RECEBIDA' (receber), 'A PAGAR' e 'PAGA' (pagar).
    Mesma regra do caminho SQL do Martinho (sql-martinho-financeiro/03-load-csv-to-staging.sql:
    LIKE '%RECEBER%' OR LIKE 'RECEBIDA%').

    Bug corrigido em 2026-11-13: só 'RECEBER' era testado, e 'RECEBIDA' não contém 'RECEBER'.
    Todo título já recebido caía em 'pagar'. Na empresa 199 (Sabor Brasil) foram 2.099 títulos
    (1.959 quitados, 139 cancelados, 1 aberto), medidos por metadata.delphi_tipo_raw.
    O UPSERT deste importador não atualiza `tipo` de linha existente: rodar de novo NÃO corrige
    o que já foi gravado — isso pede correção de dados à parte, com antes→depois aprovado.
    """
    s = (raw or "").upper().strip()
    if "RECEBER" in s or s.startswith("RECEBIDA"): return "receber"
    return "pagar"


def map_status(raw_status, datapagto, kind) -> str:
    """FINANCEIRO.STATUS + DATAPAGTO + kind → fin_titulos.status enum.

    Regra Wagner 2026-06-03: STATUS que começa com "INATIVO" = lançamento
    NÃO-VÁLIDO → 'cancelado' (escondido do financeiro; só visível no filtro
    "Arquivados"). Tem PRECEDÊNCIA sobre DATAPAGTO — um título cancelado que
    tinha data de pagamento (pago e depois cancelado no WR) NÃO é um recebimento
    válido e não pode somar no caixa. Bug catalogado: 2.683 títulos "INATIVO
    CANCELADA" de biz=164 (Martinho) vinham como 'quitado' (~R$ [redacted Tier 0]M indevidos).
    """
    s = (raw_status or "").upper().strip()
    if s.startswith("INATIVO") or kind == "real_cancelado":
        return "cancelado"
    if datapagto is not None:
        return "quitado"
    return "aberto"


def is_write_off_candidate(row: dict) -> bool:
    """Cleanup heuristic Wagner: >365d vencido sem boleto sem mov."""
    tipo = (row.get("TIPO") or "").upper()
    if "RECEBER" not in tipo:
        return False
    if row.get("DATAPAGTO") is not None:
        return False
    vencto = row.get("VENCTO")
    if vencto is None:
        return False
    try:
        dias = (date.today() - (vencto if isinstance(vencto, date) else vencto.date())).days
    except (AttributeError, TypeError):
        return False
    if dias < WRITE_OFF_AGE_DAYS:
        return False
    if row.get("BOLETO_NOSSO_NR"):
        return False
    if normalize_decimal(row.get("JUROS")) > 0:
        return False
    if normalize_decimal(row.get("DESCONTO")) > 0:
        return False
    return True


def map_financeiro_to_titulo(
    fin: dict,
    business_id: int,
    transaction_lookup: dict[str, int],
    contact_lookup: dict[str, int],
    created_by: int,
    boleto_banco: dict[str, str] | None = None,
) -> tuple[dict, dict]:
    """FINANCEIRO Delphi → fin_titulos row."""
    legacy_id = legacy_id_financeiro(fin)
    valor = normalize_decimal(fin.get("VALOR"))
    datapagto = fin.get("DATAPAGTO")

    # Lookup transactions via ref_no = CODPEDIDO Delphi.
    # IMPORTANTE: fin_titulos tem UK (business_id, origem, origem_id, parcela_numero).
    # Múltiplos FINANCEIRO Delphi apontam pra mesma venda (parcelas) com parcela_numero
    # NULL ou colidente → UK trigger. Solução: sempre origem='manual' + origem_id=NULL,
    # link Delphi guardado em metadata.delphi_codpedido + metadata.transaction_id_resolved.
    cod_pedido = fin.get("CODPEDIDO")
    origem_id = None
    origem = "manual"
    transaction_id_resolved = None
    if cod_pedido is not None:
        cp = str(cod_pedido).strip()
        if cp in transaction_lookup:
            transaction_id_resolved = transaction_lookup[cp]

    # Lookup cliente via PESSOA_RESPONSAVEL_CODIGO → contacts.legacy_id.
    # FINANCEIRO não traz CNPJ direto — PESSOA_RESPONSAVEL_CODIGO é o CODIGO Delphi
    # da PESSOA. Mas contact_lookup neste pipeline é montado com legacy_id=CNPJ
    # (import-contacts-from-venda usa CNPJ como dedup). Pra resolver cliente_id
    # precisaria um segundo lookup PESSOAS.CODIGO→PESSOAS.CNPJCPF, custoso.
    # Compromisso: tenta lookup direto (legacy_id=PESSOA.CODIGO) se contact_lookup
    # tiver populado nesse formato (ex: import-contacts.py por CODIGO Delphi).
    # Caso contrário fica NULL e cliente_descricao carrega RAZAOSOCIAL.
    razao = normalize_str(fin.get("RAZAOSOCIAL"), 255)
    cliente_id = None
    pessoa_cod = fin.get("PESSOA_RESPONSAVEL_CODIGO")
    if pessoa_cod is not None:
        pc = str(pessoa_cod).strip()
        if pc and pc in contact_lookup:
            cliente_id = contact_lookup[pc]

    parcela_num, parcela_total = parse_parcela(fin.get("PARCELA"))

    tipo = map_tipo(fin.get("TIPO"))
    decision, kind = classify_status(fin.get("STATUS"))
    status = map_status(fin.get("STATUS"), datapagto, kind)

    # Valor aberto = total - se pago
    valor_aberto = 0.0 if datapagto else valor

    emissao = fin.get("EMISSAO")
    vencto = fin.get("VENCTO")
    if vencto is None:
        vencto = emissao or date.today()
    if emissao is None:
        emissao = vencto

    # Competência (formato YYYY-MM)
    dt_comp = fin.get("DT_COMPETENCIA")
    competencia = None
    if dt_comp:
        try:
            competencia = (dt_comp if isinstance(dt_comp, date) else dt_comp.date()).strftime("%Y-%m")
        except (AttributeError, TypeError):
            pass
    if not competencia:
        try:
            competencia = (vencto if isinstance(vencto, date) else vencto.date()).strftime("%Y-%m")
        except (AttributeError, TypeError):
            competencia = "1900-01"

    # Number único per business: legacy_<CODIGO>
    numero = f"LEG-{legacy_id}"[:20]

    write_off = is_write_off_candidate(fin)

    data = {
        "business_id": business_id,
        "numero": numero,
        "legacy_id": legacy_id,
        "tipo": tipo,
        "status": status,
        "cliente_id": cliente_id,
        "cliente_descricao": razao,
        "valor_total": valor,
        "valor_aberto": valor_aberto,
        "moeda": "BRL",
        # datetime é subclasse de date: testar datetime primeiro, senão a hora vai junto para a coluna DATE.
        "emissao": emissao.date() if isinstance(emissao, datetime) else (emissao or date.today()),
        "vencimento": vencto.date() if isinstance(vencto, datetime) else (vencto or date.today()),
        "competencia_mes": competencia,
        "origem": origem,
        "origem_id": origem_id,
        "parcela_numero": parcela_num,
        "parcela_total": parcela_total,
        "titulo_pai_id": None,
        "plano_conta_id": None,
        "categoria_id": None,
        "observacoes": normalize_str(fin.get("HISTORICO"), 500),
        "forma_pagamento": "boleto" if fin.get("BOLETO_NOSSO_NR") else None,
        "metadata": json.dumps({
            "legacy_source": LEGACY_SOURCE,
            "legacy_id": legacy_id,
            "delphi_status_raw": normalize_str(fin.get("STATUS")),
            "delphi_tipo_raw": normalize_str(fin.get("TIPO")),
            "delphi_codpedido": cod_pedido,
            "delphi_status_kind": kind,
            "delphi_codfinanceiro_grupo": fin.get("CODFINANCEIRO_GRUPO"),
            "delphi_agrupador": normalize_str(fin.get("AGRUPADOR")),
            "is_agrupador_pai": kind == "real_agrupador",
            "is_em_espera": kind == "real_em_espera",
            "is_previsao_cheque": kind == "real_previsao",
            "transaction_id_resolved": transaction_id_resolved,
            "delphi_notafiscal_redacted": redact_pii(fin.get("NOTAFISCAL")),
            # Referência do boleto para a baixa automática (paymentgateway:inter-importar-recebimentos
            # casa o recebimento do banco com o título migrado). Banco = BOLETOS.CODBANCO (077 Inter, 001 BB).
            "boleto_nosso_numero": normalize_str(fin.get("BOLETO_NOSSO_NR"), 30),
            "boleto_banco": (boleto_banco or {}).get(str(fin["CODIGO"]).strip()),
            "delphi_documento_redacted": redact_pii(fin.get("DOCUMENTO")),
            "delphi_juros": normalize_decimal(fin.get("JUROS")),
            "delphi_desconto": normalize_decimal(fin.get("DESCONTO")),
            "delphi_tipopagto": normalize_str(fin.get("TIPOPAGTO")),
            "delphi_condicaopagto": normalize_str(fin.get("CONDICAOPAGTO")),
            "is_write_off_candidate": write_off,
            "imported_at_iso": datetime.now(timezone.utc).isoformat(),
            "importer_version": IMPORTER_VERSION,
        }, ensure_ascii=False),
        "created_by": created_by,
    }

    audit = {
        "legacy_id": legacy_id,
        "tipo": tipo,
        "status": status,
        "kind": kind,
        "is_write_off_candidate": write_off,
        "origem": origem,
        "origem_id_resolved": origem_id,
        "transaction_id_resolved": transaction_id_resolved,
        "delphi_status_raw": fin.get("STATUS"),
        "delphi_codfinanceiro_grupo": fin.get("CODFINANCEIRO_GRUPO"),
        "vencto": str(vencto) if vencto else None,
        "datapagto": str(datapagto) if datapagto else None,
        "valor": valor,
    }

    return data, audit


def map_baixa(
    fin: dict, titulo_id: int, business_id: int, conta_default: int,
    created_by: int, conta_legacy_map: dict[str, int] | None = None,
    conta_por_codconta: dict[str, int] | None = None,
) -> dict | None:
    """Se DATAPAGTO != NULL, gera fin_titulo_baixas row.

    conta_bancaria_id: SEMPRE fin_contas_bancarias.id do biz alvo (FK obrigatório).
    NÃO usar accounts_legacy_map.account_id aqui — aquele bridge mapeia pra
    UltimatePOS accounts.id, não pra fin_contas_bancarias.id. FK quebraria.
    Param conta_legacy_map mantido pra compat de assinatura mas ignorado.

    conta_por_codconta: {CONTAS.CODIGO do Delphi → fin_contas_bancarias.id desta empresa}, montado
    pelo legacy_id que o import-contas-bancarias grava. A baixa vai para a conta em que o Delphi a
    lançou (caixa, banco, Mercado Pago...); sem correspondência, fica na conta_default.
    """
    datapagto = fin.get("DATAPAGTO")
    if datapagto is None:
        return None
    valor = normalize_decimal(fin.get("VALOR"))
    juros = normalize_decimal(fin.get("JUROS"))
    desconto = normalize_decimal(fin.get("DESCONTO"))
    if valor == 0:
        return None
    legacy_id = legacy_id_financeiro(fin)
    codconta = fin.get("CODCONTA")
    conta_id = conta_default  # sempre fallback safe (fin_contas_bancarias.id válido)
    if conta_por_codconta and codconta is not None:
        conta_id = conta_por_codconta.get(str(codconta).strip(), conta_default)

    return {
        "business_id": business_id,
        "titulo_id": titulo_id,
        "conta_bancaria_id": conta_id,
        "valor_baixa": valor,
        "juros": juros,
        "multa": 0,
        "desconto": desconto,
        "data_baixa": datapagto.date() if isinstance(datapagto, datetime) else datapagto,
        "meio_pagamento": "outro",  # Delphi não distingue
        "idempotency_key": chave_baixa(business_id, legacy_id),
        "observacoes": f"Importado de FINANCEIRO Delphi PK={legacy_id}",
        "created_by": created_by,
    }


def _agregado_mensalidade_firebird(fb_con, cols, chaves, corte, start_date, end_date, codempresa=None) -> dict:
    """Segundo caminho da conferência: COUNT/SUM feitos pelo Firebird, não pelas linhas montadas.

    Agrupa no banco por (documento, pessoa, tipo, status, mês de vencimento) e só depois filtra em
    Python os pares de mensalidade (o IN com subconsulta estoura o tempo neste banco). Fora: a pagar,
    status INATIVO* (cancelado ou filha agrupada/excluída), ATIVO*, ATIVO='N', VALOR=0, e o que passa
    do corte. As mesmas regras do classify_status/map_status, aplicadas a outro dado.
    """
    filtros = ["VALOR <> 0"]
    params: list = []
    if "ATIVO" in cols:
        filtros.append("(ATIVO IS NULL OR ATIVO <> 'N')")
    if start_date:
        filtros.append("EMISSAO >= ?")
        params.append(start_date)
    if end_date:
        filtros.append("EMISSAO <= ?")
        params.append(end_date + " 23:59:59")
    if codempresa is not None:
        filtros.append("TRIM(CODEMPRESA) = ?")
        params.append(str(codempresa))
    sql = (
        "SELECT TRIM(DOCUMENTO), PESSOA_RESPONSAVEL_CODIGO, TRIM(TIPO), UPPER(TRIM(STATUS)), "
        "CAST(VENCTO AS DATE), COUNT(*), SUM(VALOR) FROM FINANCEIRO WHERE " + " AND ".join(filtros) +
        " GROUP BY TRIM(DOCUMENTO), PESSOA_RESPONSAVEL_CODIGO, TRIM(TIPO), UPPER(TRIM(STATUS)), "
        "CAST(VENCTO AS DATE)"
    )
    cur = fb_con.cursor()
    cur.execute(sql, tuple(params))
    saida: dict[str, tuple[int, float]] = {}
    for doc, pes, tipo, status, venc, n, soma in cur.fetchall():
        if map_tipo(tipo) != "receber":
            continue
        if chave_mensalidade(doc, pes) not in chaves:
            continue
        st = status or "ATIVO"
        if st.startswith("INATIVO") or st == "ATIVO*":
            continue
        if alem_do_corte(venc, corte):
            continue
        mes = _mes(venc)
        n0, s0 = saida.get(mes, (0, 0.0))
        saida[mes] = (n0 + int(n), s0 + float(soma or 0))
    cur.close()
    return saida


OBS_IMPORTADOR = "Importado de FINANCEIRO Delphi PK="
# As chaves de metadata que o PRÓPRIO importador grava (esta versão e as anteriores). Qualquer outra é
# do app: boleto emitido, reemissão, exclusão, pagamento parcial, retorno. Lista do importador, não do app,
# para que a próxima funcionalidade do app que grave metadata (sem updated_by nem activity_log) já conte.
CHAVES_DO_IMPORTADOR = frozenset({
    "legacy_source", "legacy_id", "delphi_status_raw", "delphi_tipo_raw", "delphi_codpedido",
    "delphi_status_kind", "delphi_codfinanceiro_grupo", "delphi_agrupador", "is_agrupador_pai",
    "is_em_espera", "is_previsao_cheque", "transaction_id_resolved", "delphi_notafiscal_redacted",
    "boleto_nosso_numero", "boleto_banco", "delphi_documento_redacted", "delphi_juros", "delphi_desconto",
    "delphi_tipopagto", "delphi_condicaopagto", "is_write_off_candidate", "imported_at_iso",
    "importer_version", "delphi_mensalidade",
    "delphi_boleto_nosso_nr_redacted",  # versões antigas do importador
})


def _metadata(valor) -> dict:
    try:
        meta = json.loads(valor) if isinstance(valor, (str, bytes)) else (valor or {})
    except ValueError:
        return {}
    return meta if isinstance(meta, dict) else {}


def eh_restante(metadata) -> bool:
    """O "restante" do pagamento parcial do app: cópia do título com o mesmo legacy_id e metadata.restante_de.
    A mesma regra no SQL e no Python (JSON null não conta), por isso a contagem é feita aqui."""
    return bool(_metadata(metadata).get("restante_de"))


# O model Titulo registra no activity_log (log 'financeiro.titulo', properties.attributes) cada mudança de
# status, valor e vencimento feita pelo app. O importador grava por SQL e nunca passa por lá.
TITULO_MORPH = chr(92).join(("Modules", "Financeiro", "Models", "Titulo"))


def campos_mexidos_no_app(con, business_id: int, titulo_ids: list[int]) -> dict[int, set[str]]:
    """Por título: os campos que o app mudou, segundo o activity_log. Linha de histórico só em texto
    ("Alterado: ...", log financeiro.app) marca o título como mexido ("?"), mas não desculpa campo nenhum.
    O cancelamento em lote do app (UnificadoController, update sem o model) só deixa uma linha
    'bulk_cancelar' com os ids em properties.ids: conta como status mudado nesses ids."""
    campos: dict[int, set[str]] = {}
    alvo = set(titulo_ids)
    with con.cursor() as c:
        if alvo:
            c.execute("SELECT properties FROM activity_log WHERE business_id=%s AND log_name='financeiro.titulo' "
                      "AND description='bulk_cancelar'", (business_id,))
            for a in c.fetchall():
                ids = _metadata(a["properties"]).get("ids") or []
                for i in ids if isinstance(ids, list) else []:
                    if str(i).isdigit() and int(i) in alvo:
                        campos.setdefault(int(i), set()).add("status")
        for i in range(0, len(titulo_ids), 300):
            lote = titulo_ids[i:i + 300]
            if not lote:
                continue
            marcas = ", ".join(["%s"] * len(lote))
            c.execute(f"SELECT subject_id, properties FROM activity_log WHERE subject_type=%s "
                      f"AND log_name IN ('financeiro.titulo', 'financeiro.app') AND subject_id IN ({marcas})",
                      (TITULO_MORPH, *lote))
            for a in c.fetchall():
                atributos = _metadata(a["properties"]).get("attributes")
                mudou = set(atributos) if isinstance(atributos, dict) else set()
                campos.setdefault(int(a["subject_id"]), set()).update(mudou or {"?"})
    return campos


def mexido_no_app(titulo: dict) -> bool:
    """Sinal largo (para NÃO mexer): o importador nunca grava updated_by nem chave de metadata fora de
    CHAVES_DO_IMPORTADOR; o app faz um dos dois em toda ação (a emissão de boleto só grava metadata).
    Para ACEITAR uma diferença num grupo já separado vale só o campo no activity_log."""
    meta = _metadata(titulo.get("metadata"))
    return bool(sinais_do_app(titulo))


def sinais_do_app(titulo: dict) -> list[str]:
    """O que faz o título parecer mexido no app, para a simulação dizer o PORQUÊ (uma lista de chaves
    esquecida aparece como o mesmo motivo repetido, não como uma parede de linhas iguais)."""
    sinais = ["updated_by"] if titulo.get("updated_by") is not None else []
    return sinais + [f"metadata.{k}" for k in sorted(_metadata(titulo.get("metadata"))) if k not in CHAVES_DO_IMPORTADOR]


def estrutura_ja_separados(con, business_id: int, ricos: dict[str, dict[str, dict]]) -> list[str]:
    """Erros de ESTRUTURA num grupo já separado, pelas chaves do próprio importador.

    Bloqueia sempre: título que não é um por linha (o "restante" do app não conta; título apagado no app é
    nomeado); tipo diferente da linha crua; baixa ou perda do importador no título de outra linha, faltando,
    ativa onde não devia, ou com valor/data diferente do Delphi (o app não edita baixa); baixa com a
    observação do importador e chave de fora; estorno do importador torto.
    Também sempre: meio, conta (da empresa; perda sem conta) e juros/desconto da baixa do importador.
    Vencimento, valor e cancelamento diferentes do Delphi bloqueiam, a não ser que o activity_log mostre o
    app mudando AQUELE campo (renegociação, pagamento parcial, exclusão, retorno): aí vira aviso, que a
    conferência completa imprime. updated_by sozinho não basta (a recategorização em lote também grava).
    A data da perda fica de aviso: --data-perda pode mudar de uma execução para outra."""
    linhas = {pk: v for g in ricos.values() for pk, v in g.items()}
    pks = list(linhas)
    erros: list[str] = []
    titulos: dict[str, list[dict]] = {}
    apagados: dict[str, int] = {}
    baixas: dict[int, dict] = {}
    with con.cursor() as c:
        for i in range(0, len(pks), 300):
            lote = pks[i:i + 300]
            marcas = ", ".join(["%s"] * len(lote))
            c.execute(f"SELECT id, legacy_id, tipo, status, valor_total, vencimento, metadata, updated_by, deleted_at "
                      f"FROM fin_titulos WHERE business_id=%s AND legacy_id IN ({marcas})", (business_id, *lote))
            for t in c.fetchall():
                if t["deleted_at"] is not None:
                    apagados[str(t["legacy_id"])] = apagados.get(str(t["legacy_id"]), 0) + 1
                elif not eh_restante(t["metadata"]):
                    titulos.setdefault(str(t["legacy_id"]), []).append(t)
            chaves = [f(business_id, pk) for pk in lote for f in (chave_baixa, chave_perda, chave_estorno)]
            marcas_k = ", ".join(["%s"] * len(chaves))
            c.execute(f"SELECT b.id, b.titulo_id, b.idempotency_key, b.observacoes, b.estorno_de_id, b.valor_baixa, "
                      f"b.data_baixa, b.conta_bancaria_id, b.meio_pagamento, b.juros, b.desconto, cb.id conta_da_empresa, "
                      f"EXISTS (SELECT 1 FROM fin_titulo_baixas e WHERE "
                      f"e.business_id=b.business_id AND e.estorno_de_id=b.id) estornada FROM fin_titulo_baixas b "
                      f"LEFT JOIN fin_contas_bancarias cb ON cb.id=b.conta_bancaria_id AND cb.business_id=b.business_id "
                      f"WHERE b.business_id=%s AND (b.idempotency_key IN ({marcas_k}) OR b.titulo_id IN "
                      f"(SELECT id FROM fin_titulos WHERE business_id=%s AND legacy_id IN ({marcas})))",
                      (business_id, *chaves, business_id, *lote))
            for b in c.fetchall():
                baixas[int(b["id"])] = b  # a mesma baixa pode voltar em dois lotes: uma vez só
    mexidos = campos_mexidos_no_app(con, business_id, [int(t["id"]) for ts in titulos.values() for t in ts])
    por_chave = {str(b["idempotency_key"]): b for b in baixas.values()}
    por_titulo: dict[int, list[dict]] = {}
    for b in baixas.values():
        por_titulo.setdefault(int(b["titulo_id"]), []).append(b)
    vistas: set[int] = set()
    for pk, v in linhas.items():
        linha, fin = v["linha"], v.get("fin") or {}
        achados = titulos.get(pk, [])
        if apagados.get(pk):
            erros.append(f"{pk}: título apagado no app")
        if len(achados) != 1:
            erros.append(f"{pk}: {len(achados)} títulos")
            continue
        t = achados[0]
        tid = int(t["id"])
        app = mexidos.get(tid, set())
        meta = _metadata(t.get("metadata"))
        cru_tipo = "receber" if "RECEB" in str(fin.get("TIPO") or linha["tipo"]).upper() else "pagar"
        if fin and t["tipo"] != cru_tipo:
            erros.append(f"{pk}: tipo")
        cru_venc = _como_data(fin.get("VENCTO"))
        if "vencimento" not in app and cru_venc is not None and str(t["vencimento"])[:10] != cru_venc.isoformat():
            erros.append(f"{pk}: vencimento")
        inativo = str(fin.get("STATUS") or "").upper().strip().startswith("INATIVO")
        if "status" not in app and inativo != (t["status"] == "cancelado"):
            erros.append(f"{pk}: cancelamento")
        antes = meta.get("valor_antes_parcial")
        if "valor_total" not in app and all(x is None or abs(float(x) - linha["valor"]) >= 0.005
                                            for x in (t["valor_total"], antes)):
            erros.append(f"{pk}: valor")
        paga = linha["datapagto"] is not None and grava_baixa(linha["status"])
        perda = estado_esperado(linha)["perda"] > 0
        for chave, deve, nome in ((chave_baixa(business_id, pk), paga, "baixa"),
                                  (chave_perda(business_id, pk), perda, "perda")):
            b = por_chave.get(chave)
            if b is None:
                if deve:
                    erros.append(f"{pk}: {nome} do importador faltando")
                continue
            vistas.add(int(b["id"]))
            if int(b["titulo_id"]) != tid or b["estorno_de_id"] is not None:
                erros.append(f"{pk}: {nome} do importador em outro título")
                continue
            if not deve and not int(b["estornada"] or 0):
                erros.append(f"{pk}: {nome} do importador ativa onde não devia")
            if abs(float(b["valor_baixa"]) - linha["valor"]) >= 0.005:
                erros.append(f"{pk}: valor da {nome} do importador")
            # Meio e conta decidem a DRE e o tenant; o app não edita baixa, então diferença é erro de carga.
            if (b["meio_pagamento"] == MEIO_PERDA) != (nome == "perda"):
                erros.append(f"{pk}: meio da {nome} do importador")
            if nome == "perda" and b["conta_bancaria_id"] is not None:
                erros.append(f"{pk}: conta da perda do importador")
            if nome == "baixa" and b["conta_da_empresa"] is None:
                erros.append(f"{pk}: conta da baixa do importador")
            if nome == "baixa" and fin and any(
                    abs(float(b[campo] or 0) - normalize_decimal(fin.get(cru))) >= 0.005
                    for campo, cru in (("juros", "JUROS"), ("desconto", "DESCONTO"))):
                erros.append(f"{pk}: juros ou desconto da baixa do importador")
            if (nome == "baixa" and linha["datapagto"] is not None
                    and str(b["data_baixa"])[:10] != str(linha["datapagto"])[:10]):
                erros.append(f"{pk}: data da baixa do importador")
        e = por_chave.get(chave_estorno(business_id, pk))
        if e is not None:
            vistas.add(int(e["id"]))
            alvo = baixas.get(int(e["estorno_de_id"] or 0))
            if (alvo is None or str(alvo["idempotency_key"]) != chave_baixa(business_id, pk)
                    or int(e["titulo_id"]) != tid or e["conta_bancaria_id"] is not None
                    or abs(float(e["valor_baixa"]) + float(alvo["valor_baixa"])) >= 0.005 or paga):
                erros.append(f"{pk}: estorno do importador")
        for b in por_titulo.get(tid, []):
            if (int(b["id"]) not in vistas and b["estorno_de_id"] is None
                    and str(b["observacoes"] or "").startswith(OBS_IMPORTADOR)):
                erros.append(f"{pk}: baixa do importador fora da chave")
    return erros


def impressao_do_plano(business_id: int, planos: dict, ricos: dict, data_perda: str,
                       conta=None, created_by=None) -> str:
    """Impressão digital do plano impresso: muda se mudar qualquer baixa, título, linha do Delphi que o
    plano grava ou a data da perda. O [W] aprova a tabela da simulação; --gravar-separacao só grava se a
    impressão do plano daquela hora for a mesma (--plano-aprovado)."""
    def sem_relogio(data: dict) -> dict:
        d = dict(data)
        meta = d.get("metadata")
        if isinstance(meta, str):
            try:
                meta = json.loads(meta)
            except ValueError:
                pass
        if isinstance(meta, dict):
            # A hora da carga e o "candidato a baixa" (vencido há mais de 365 dias) mudam com o relógio.
            meta = {k: v for k, v in meta.items() if k not in ("imported_at_iso", "is_write_off_candidate")}
        d["metadata"] = meta
        return d

    def sem_hoje(data: dict, fin: dict) -> dict:
        # Sem VENCTO/EMISSAO no Delphi o título usa a data do dia; a impressão olha a linha crua.
        d = sem_relogio(data)
        if not (fin or {}).get("VENCTO"):
            d.pop("vencimento", None)
            d.pop("competencia_mes", None)
        if not (fin or {}).get("EMISSAO"):
            d.pop("emissao", None)
        return d
    corpo = {"business_id": business_id, "data_perda": data_perda, "conta": conta, "created_by": created_by,
             # A linha crua inteira (DATAPAGTO, JUROS, DESCONTO...): a baixa nova sai dela, e a conferência
             # compara com a mesma leitura, então só a impressão pega mudança depois da aprovação.
             "fin": {c: {pk: ricos[c][pk].get("fin") or {} for pk in sorted(ricos[c])} for c in sorted(planos)},
             "planos": {c: list(planos[c]) for c in sorted(planos)},
             "delphi": {c: {pk: sem_hoje(ricos[c][pk].get("data") or {}, ricos[c][pk].get("fin"))
                            for pk in sorted(ricos[c])}
                        for c in sorted(planos)}}
    texto = json.dumps(corpo, sort_keys=True, default=str, ensure_ascii=False)
    return hashlib.sha256(texto.encode()).hexdigest()[:16]


def erro_de_flags(args) -> str | None:
    """Combinação de flags que não pode rodar (mensagem do erro), ou None. Nada foi lido ainda."""
    if args.so_chave and (args.so_cliente or args.so_mensalidade):
        return "--so-chave não combina com --so-cliente nem --so-mensalidade"
    if args.separar_colisao and (args.target == "dry-run" or args.so_chave
                                 or args.so_cliente or args.so_mensalidade):
        return "--separar-colisao: use --target prod|local e nenhum outro modo"
    recorte = [nome for nome, v in (("--limit", args.limit), ("--start-date", args.start_date),
                                    ("--end-date", args.end_date), ("--vencimento-ate", args.vencimento_ate),
                                    ("--skip-baixas", args.skip_baixas), ("--plano-chaves", args.plano_chaves)) if v]
    if args.separar_colisao and recorte:
        # Recortar a leitura deixaria um grupo com parte das linhas: o grupo seria gravado pela metade e
        # o re-run completo não conseguiria mais separá-lo.
        return f"--separar-colisao lê a empresa inteira; tire {', '.join(recorte)}"
    if args.cancelar_mensalidade_gerada and not carga_normal_grava_baixa(args):
        return "--cancelar-mensalidade-gerada só vale na carga normal, com --target prod|local"
    if args.separar_colisao and args.confirm != args.gravar_separacao:
        return ("--separar-colisao simula sem --confirm; para gravar use --gravar-separacao --confirm "
                "(os dois juntos, depois do sim do [W])")
    if (args.gravar_separacao or args.ensaio) and not args.separar_colisao:
        return "--gravar-separacao e --ensaio exigem --separar-colisao"
    if args.lojas and (args.separar_colisao or args.so_mensalidade):
        return "--lojas não combina com --separar-colisao nem --so-mensalidade: rode uma empresa por vez com --codempresa"
    if args.gravar_separacao and args.ensaio:
        return "escolha --ensaio (sempre desfaz) ou --gravar-separacao (grava)"
    if args.gravar_separacao and not args.plano_aprovado:
        return ("--gravar-separacao exige --plano-aprovado <impressão>: a impressão do plano que a simulação "
                "mostrou e o [W] aprovou")
    if args.plano_aprovado and not args.gravar_separacao:
        return "--plano-aprovado só vale com --gravar-separacao"
    try:
        data_da_perda(date(2015, 2, 28), args.data_perda)
    except ValueError:
        return "--data-perda: use 'vencimento+1ano' ou AAAA-MM-DD"

    if args.target == "prod" and not args.confirm and not args.separar_colisao:
        return "--target prod requer --confirm"
    return None


def conferir_ja_separados(con, args, ricos: dict, separados: list, stats: dict) -> bool:
    """Confere os grupos já separados. Estrutura (estrutura_ja_separados): erro, devolve False. O que a
    conferência completa ainda achar além disso (app, dia, versão): aviso. As duas listas vão inteiras
    para o JSON de auditoria."""
    ricos_sep = {c: ricos[c] for c in separados}
    estruturais = estrutura_ja_separados(con, args.target_business, ricos_sep)
    avisos, _ = conferir_separacao(con, args.target_business, ricos_sep, args.data_perda)
    stats.setdefault("separacao", {})["ja_separados"] = {"grupos": len(separados), "estrutura": estruturais,
                                                         "avisos": avisos}
    print(f"  [conferência] grupos já separados {len(separados)} · estrutura {len(estruturais)} · "
          f"avisos {len(avisos)}")
    if avisos:
        print(f"  [AVISO] mudou depois da separação (app, dia ou versão; não bloqueia): {avisos[:10]}")
    if estruturais:
        print(f"  [ERRO] o que já foi separado não confere: {estruturais[:10]}", file=sys.stderr)
    return not estruturais  # quem chama conta o erro (uma vez)


def executar_separacao(con, args, grupos: dict, ricos: dict, empresas_delphi: set, conta_da_empresa,
                       conta_default, stats: dict) -> int:
    """--separar-colisao depois da leitura: imprime o plano e, com --ensaio ou --gravar-separacao, recusa
    ou grava numa transação e só faz commit se a conferência linha a linha e agregada não divergir.
    Devolve o código de saída: 0, ou 3 quando recusou ou desfez."""
    codigo = 0
    planos: dict = {}
    separados: list = []
    tot_sep = imprimir_separacao(con, args.target_business, grupos, planos, separados)
    impressao = impressao_do_plano(args.target_business, planos, ricos, args.data_perda,
                                   conta_default, args.created_by)
    print(f"  [plano] impressão {impressao}  (para gravar este plano: --gravar-separacao --confirm "
          f"--plano-aprovado {impressao})")
    # Vai para o JSON de auditoria: o plano de cada grupo (que baixa fica, muda de título ou é estornada).
    stats["separacao"] = {"impressao": impressao, "totais": tot_sep, "data_perda": args.data_perda,
                          "planos": {c: {"titulo_antigo_id": planos[c][0], **planos[c][1]} for c in sorted(planos)}}
    recusa = None
    if args.gravar_separacao or args.ensaio:
        liberado = meio_perda_liberado(con)
        if len(empresas_delphi) > 1:
            # Sem --codempresa a leitura não filtra: com mais de uma, títulos de outra empresa do
            # Delphi entrariam nesta, e a conferência (mesma leitura) não veria.
            recusa = (f"o Delphi tem mais de uma CODEMPRESA ({', '.join(sorted(empresas_delphi))}): "
                      "a separação só roda com uma empresa; escolha qual com --codempresa")
        elif args.gravar_separacao and args.plano_aprovado != impressao:
            recusa = (f"o plano de agora (impressão {impressao}) não é o aprovado ({args.plano_aprovado}): "
                      "rode a simulação de novo e leve a tabela nova ao [W]")
        elif tot_sep["indeterminados"]:
            recusa = f"{tot_sep['indeterminados']} grupo(s) indeterminado(s): nada gravado"
        elif not conta_da_empresa:
            recusa = (f"a empresa {args.target_business} não tem conta bancária (fin_contas_bancarias): "
                      "a baixa nova iria para a conta de reserva id=1, que pode ser de outra empresa")
        elif liberado is False or (liberado is None and args.target == "prod"):
            recusa = ("fin_titulo_baixas.meio_pagamento não aceita 'perda' (ou não deu para ler o "
                      "ENUM): a migration do Financeiro tem de estar em produção antes")
        if recusa:
            con.rollback()
            print(f"  [ERRO] separação recusada: {recusa}", file=sys.stderr)
            stats["errors"] += 1
            codigo = 3
    if (args.gravar_separacao or args.ensaio) and not recusa and not planos:
        print("  [gravar] nada a separar: os grupos já estão separados ou ficaram de fora")
        if separados and not conferir_ja_separados(con, args, ricos, separados, stats):
            stats["errors"] += 1
            codigo = 3
    elif (args.gravar_separacao or args.ensaio) and not recusa:
        ricos_plano = {c: ricos[c] for c in planos}
        feito = aplicar_separacao(con, args.target_business, ricos_plano, planos, conta_default,
                                  args.created_by, args.data_perda)
        print(f"  [gravar] {feito}")
        stats["separacao"]["gravado"] = feito
        divergencias, agregados = conferir_separacao(con, args.target_business, ricos_plano, args.data_perda)
        # O que já estava separado também confere (só a estrutura bloqueia; ver estrutura_ja_separados).
        if separados and not conferir_ja_separados(con, args, ricos, separados, stats):
            divergencias.append("grupos já separados")
        print(f"  [conferência] títulos Delphi {agregados['delphi']['titulos']} · gravados "
              f"{agregados['mysql']['titulos']} · divergências {len(divergencias)}")
        if args.ensaio:
            con.rollback()
            print(f"  [ensaio] ROLLBACK (nada ficou gravado) · divergências {divergencias[:10]}")
            print(f"  [ensaio] agregados {agregados}")
            if divergencias:
                stats["errors"] += 1
                codigo = 3
        elif divergencias:
            con.rollback()
            print(f"  [conferência] ROLLBACK — primeiras: {divergencias[:10]}", file=sys.stderr)
            stats["errors"] += 1
            codigo = 3
        else:
            con.commit()
            print("  [conferência] linha a linha e agregado conferem: COMMIT")
    return codigo


def main() -> int:
    if "--selftest" in sys.argv:
        return _selftest()
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--alias", required=True)
    parser.add_argument("--target-business", type=int, required=True)
    parser.add_argument("--target", choices=["dry-run", "local", "prod"], default="dry-run")
    parser.add_argument("--start-date", help="EMISSAO >= YYYY-MM-DD")
    parser.add_argument("--end-date", help="EMISSAO <= YYYY-MM-DD")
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
    parser.add_argument("--skip-baixas", action="store_true", help="Importa só fin_titulos (sem baixas)")
    parser.add_argument("--so-cliente", action="store_true",
                        help="Só liga cliente_id em título JÁ migrado e sem cliente; não insere, "
                             "não grava baixa e não toca valor, vencimento nem status")
    parser.add_argument("--so-mensalidade", action="store_true",
                        help="Só títulos a receber de mensalidade: (DOCUMENTO, pessoa) presentes em "
                             "MENSALIDADE_FINANCEIRO. Mostra faixas de vencimento e a conferência mês a "
                             "mês (soma no Firebird x soma do que seria gravado)")
    parser.add_argument("--vencimento-ate",
                        help="YYYY-MM-DD: título com vencimento depois desta data NÃO entra. Com "
                             "--so-mensalidade o padrão é o último dia do mês atual (decisão [W] "
                             "2026-12-18: daí em diante a Recorrência cobra)")
    parser.add_argument("--path-override", help="Caminho Firebird host:alias (ex.: servidor-crm:banco)")
    parser.add_argument("--codempresa", type=int, default=None,
                        help="só os títulos desta CODEMPRESA do Delphi (banco com mais de uma empresa); "
                             "com ela a --separar-colisao roda num banco de várias empresas")
    parser.add_argument("--lojas", type=mapa_de_lojas,
                        help=AJUDA_LOJAS + ". O título não tem coluna de loja: a empresa fica no começo do legacy_id")
    parser.add_argument("--plano-por-codigo", action="store_true",
                        help="Preenche o plano de contas vazio pelo CODPLANOCONTAS do Delphi, quando a empresa tem conta com "
                             "o mesmo código. Só para empresa cujo plano veio do Delphi: num plano padrão o mesmo código "
                             "pode ser outra conta")
    parser.add_argument("--cancelar-mensalidade-gerada", action="store_true",
                        help="Cancela a mensalidade que o oimpresso gerou à frente (legacy_id rb-auto-...) quando o Delphi "
                             "tem a do mesmo cliente e mês, para ela não valer em dobro")
    parser.add_argument("--so-chave", action="store_true",
                        help="Só migra a chave da carga antiga (legacy_id CODIGO -> PK e a idempotency_key "
                             "da baixa) quando o CODIGO é único. Não insere, não atualiza valor, status "
                             "nem baixa; a colisão fica intocada")
    parser.add_argument("--plano-chaves", metavar="ARQUIVO",
                        help="Só com --target dry-run: arquivo com os fin_titulos.legacy_id já gravados no "
                             "business alvo (um por linha, de um SELECT só de leitura). Mostra o que o "
                             "re-run faria com cada chave: atualizar, migrar CODIGO->PK, inserir ou parar "
                             "na colisão. Não conecta no MySQL e não grava nada")
    parser.add_argument("--separar-colisao", action="store_true",
                        help="Simula a separação dos títulos antigos que juntaram linhas do mesmo CODIGO: "
                             "o título fica com a linha cujo dado ele carrega, cada baixa vai para a linha "
                             "que ela paga, as outras linhas entram como títulos novos e a receber em aberto "
                             "é lançada como perda (decisão [W] 2026-12-18). Sem --gravar-separacao só lê o MySQL")
    parser.add_argument("--gravar-separacao", action="store_true",
                        help="Com --separar-colisao e --confirm: grava o plano impresso numa transação só, "
                             "confere linha a linha e pelo agregado e faz commit só se tudo bater")
    parser.add_argument("--ensaio", action="store_true",
                        help="Com --separar-colisao: grava o plano numa transação, roda a conferência e faz "
                             "ROLLBACK sempre. Mostra o depois real sem deixar nada gravado")
    parser.add_argument("--plano-aprovado", default=None,
                        help="Com --gravar-separacao: a impressão do plano que a simulação imprimiu e o [W] "
                             "aprovou. Se o plano de agora for outro, nada é gravado")
    parser.add_argument("--data-perda", default="vencimento+1ano",
                        help="Data da baixa de perda: 'vencimento+1ano' (padrão) ou uma data AAAA-MM-DD")
    args = parser.parse_args()

    corte = None
    if args.vencimento_ate:
        corte = datetime.strptime(args.vencimento_ate, "%Y-%m-%d").date()
    elif args.so_mensalidade:
        # Decisão [W] 2026-12-18: --vencimento-ate 2026-12-31; a Recorrência cobra a partir de jan/2027.
        # O corte é EXPLÍCITO de propósito: um padrão "fim do mês atual" mudaria sozinho se a carga
        # rodasse em janeiro, e a mensalidade de janeiro entraria duas vezes.
        print("[ERRO] --so-mensalidade exige --vencimento-ate (decisão [W]: 2026-12-31)", file=sys.stderr)
        return 2

    erro = erro_de_flags(args)
    if erro:
        print(f"[ERRO] {erro}", file=sys.stderr)
        return 2

    print(f"== Importer FINANCEIRO v{IMPORTER_VERSION} ==")
    print(f"  Alias Firebird: {args.alias}")
    print(f"  business_id alvo: {args.target_business}")
    print(f"  Target MySQL: {args.target}")
    if args.start_date or args.end_date:
        print(f"  Filtro EMISSAO: [{args.start_date or '-inf'} .. {args.end_date or '+inf'}]")
    try:
        lojas = lojas_da_carga(args, pymysql)
    except LojaRecusada as e:
        print(f"[ERRO] {e}. Nada gravado.", file=sys.stderr)
        return 2

    stats = {
        "lidos": 0, "inserts_titulos": 0, "updates_titulos": 0,
        "inserts_baixas": 0, "skipped": 0, "errors": 0,
        "write_off_candidates": 0,
        "a_receber": 0, "a_pagar": 0,
        "quitados": 0, "abertos": 0, "cancelados": 0, "parciais": 0,
        "is_agrupador_pai": 0, "is_em_espera": 0, "is_previsao_cheque": 0,
        "skip_by_status": {}, "skip_valor_zero": 0, "skip_ativo_n": 0,
        "clientes_ligados": 0, "so_cliente_sem_alvo": 0,
        "planos_mantidos": 0, "skip_nao_mensalidade": 0, "skip_alem_do_corte": 0, "baixas_negadas_cancelado": 0,
        "baixas_de_outra_carga": 0, "baixas_de_outra_carga_diferentes": 0,
        "baixas_previstas": 0, "baixas_em_conta_alheia": 0, "baixas_ja_estornadas": 0, "baixas_puladas_perda": 0, "baixas_na_conta_padrao": 0, "perda_valor_mudou": 0, "perda_cancelada": 0,
        "chave_atualizar": 0, "chave_migrar": 0, "chave_inserir": 0, "chave_colisao": 0,
    }
    # Faixa de vencimento x status (contagem) e conferência por mês (não cancelado).
    faixas: dict[str, int] = {}
    gravado_por_mes: dict[str, tuple[int, float]] = {}
    gravado_no_banco: dict[str, tuple[int, float]] | None = None
    mensalidade_desfeita = False
    futuros_fora: dict[str, int] = {}
    titulos_assinatura: list[dict] = []
    ids_vistos: dict[str, int] = {}
    numeros_vistos: dict[str, int] = {}
    codigos_vistos: dict[str, int] = {}

    audit_records = []
    sample_titulos = []
    sample_baixas = []

    print("\n[Firebird] Conectando...")
    with firebird_connect(args.alias, password_override=args.firebird_password,
                          path_override=args.path_override) as fb_con:
        cols_existentes = get_existing_cols(fb_con, "FINANCEIRO")
        if lojas.falta_coluna(cols_existentes, "FINANCEIRO"):
            return 2
        # O CODPEDIDO do título é o número da venda ou da compra.
        lojas.ler_repetidos(fb_con, *(t for t in ("VENDA", "NF_ENTRADA") if lojas and _tem_tabela(fb_con, t)
                                      and "CODEMPRESA" in get_existing_cols(fb_con, t)))
        cols_ausentes = [c for c in FINANCEIRO_COLS if c not in cols_existentes]
        print(f"[Adapter] FINANCEIRO cols presentes: {len(cols_existentes)} · canônicas pedidas: {len(FINANCEIRO_COLS)} · ausentes: {len(cols_ausentes)}")
        if cols_ausentes:
            print(f"          Ausentes (NULL): {cols_ausentes}")

        # Lookup transactions biz=N pra resolver origem_id via ref_no=CODPEDIDO
        transaction_lookup: dict[str, int] = {}
        contact_lookup: dict[str, int] = {}
        # CODCONTA Delphi → fin_contas_bancarias.id via accounts_legacy_map
        # (mapping populado por import-contas-bancarias.py — fonte de verdade)
        conta_legacy_map: dict[str, int] = {}
        conta_default = 1  # fallback: primeira conta bancária biz alvo
        conta_da_empresa = False  # a separação só grava baixa com conta desta empresa (Tier 0)
        plano_por_codigo: dict[str, int] = {}  # CODPLANOCONTAS Delphi → fin_planos_conta.id (--plano-por-codigo)
        conta_por_codconta: dict[str, int] = {}  # CONTAS.CODIGO Delphi → fin_contas_bancarias.id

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
                with tmp_con.cursor() as cur:
                    try:
                        args.created_by = usuario_da_empresa(cur, args.target_business, args.created_by)
                    except UsuarioForaDaEmpresa as e:
                        print(f"[ERRO] {e}. Nada gravado.", file=sys.stderr)
                        return 2
                    print(f"[Usuário da carga] id={args.created_by} (empresa {args.target_business})")
                    cur.execute(
                        f"SELECT id, ref_no{', location_id' if lojas else ''} FROM transactions "
                        "WHERE business_id=%s AND ref_no IS NOT NULL",
                        (args.target_business,),
                    )
                    for r in cur.fetchall():
                        # ref_no Delphi é "CODIGO-1" ou "CODIGO" — guardar ambos formatos
                        ref = str(r["ref_no"])
                        transaction_lookup[lojas.chave(ref, r.get("location_id"))] = int(r["id"])
                        # Strip -N suffix. Com --lojas não: "1-1" e "1-2" são vendas de empresas diferentes.
                        if "-" in ref and not lojas:
                            transaction_lookup[ref.split("-")[0]] = int(r["id"])
                    cur.execute(
                        "SELECT id, legacy_id FROM contacts WHERE business_id=%s AND legacy_id IS NOT NULL",
                        (args.target_business,),
                    )
                    for r in cur.fetchall():
                        contact_lookup[str(r["legacy_id"])] = int(r["id"])
                    # CODCONTA Delphi → account no oimpresso via accounts_legacy_map
                    # (ADR 0118 — bridge table sem mexer no schema UltimatePOS core)
                    try:
                        cur.execute(
                            "SELECT legacy_id, account_id FROM accounts_legacy_map "
                            "WHERE business_id=%s AND legacy_source=%s",
                            (args.target_business, LEGACY_SOURCE),
                        )
                        for r in cur.fetchall():
                            conta_legacy_map[str(r["legacy_id"])] = int(r["account_id"])
                    except pymysql.err.ProgrammingError:
                        # Tabela accounts_legacy_map pode não existir em ambientes antigos
                        pass
                    # Conta bancária default (primeira ativa) — fallback se CODCONTA não mapeada
                    cur.execute(
                        "SELECT id FROM fin_contas_bancarias WHERE business_id=%s AND deleted_at IS NULL ORDER BY id LIMIT 1",
                        (args.target_business,),
                    )
                    row = cur.fetchone()
                    if row:
                        conta_default = int(row["id"])
                        conta_da_empresa = True
                    cur.execute(
                        "SELECT id, legacy_id FROM fin_contas_bancarias WHERE business_id=%s "
                        "AND legacy_source=%s AND legacy_id IS NOT NULL AND deleted_at IS NULL",
                        (args.target_business, LEGACY_SOURCE),
                    )
                    for r in cur.fetchall():
                        conta_por_codconta[str(r["legacy_id"]).strip()] = int(r["id"])
                    if args.plano_por_codigo:
                        cur.execute("SELECT id, codigo FROM fin_planos_conta WHERE business_id=%s AND deleted_at IS NULL",
                                    (args.target_business,))
                        plano_por_codigo = {str(r["codigo"]).strip(): int(r["id"]) for r in cur.fetchall()}
                        print(f"[Plano de contas] {len(plano_por_codigo)} contas com código nesta empresa")
            finally:
                tmp_con.close()
            print(f"[Transactions lookup] {len(transaction_lookup)} entries")
            print(f"[Contacts lookup] {len(contact_lookup)} entries")
            pcur = fb_con.cursor()
            pcur.execute("SELECT CODIGO, CNPJCPF FROM PESSOAS")
            pnomes = [d[0] for d in pcur.description]
            pessoas = [dict(zip(pnomes, r)) for r in pcur.fetchall()]
            pcur.close()
            por_pessoa = cliente_por_pessoa(pessoas, contact_lookup, _carregar_chave_legada())
            contact_lookup.update(por_pessoa)
            print(f"[Clientes por PESSOAS.CODIGO] {len(por_pessoa)} de {len(pessoas)} pessoas ligadas a um contato")
            print(f"[Accounts legacy map] {len(conta_legacy_map)} CODCONTA Delphi → account_id mapeados")
            print(f"[Conta bancária default] id={conta_default} (fallback)")
            print(f"[Contas do Delphi] {len(conta_por_codconta)} CONTAS.CODIGO com conta nesta empresa "
                  "(a baixa vai para a conta em que o Delphi a lançou)")
        else:
            print("[Lookups] dry-run · vazio (origem_id e cliente_id ficarão NULL)")

        # A carga normal grava baixa com conta_default. Sem conta desta empresa ele fica no id=1 de
        # reserva, que pode ser conta de OUTRA empresa (Tier 0): recusa antes de gravar qualquer linha.
        if carga_normal_grava_baixa(args) and not conta_da_empresa:
            print(f"[ERRO] a empresa {args.target_business} não tem conta bancária (fin_contas_bancarias): "
                  "as baixas iriam para a conta de reserva id=1, que pode ser de outra empresa. "
                  "Cadastre a conta da empresa ou rode com --skip-baixas. Nada gravado.", file=sys.stderr)
            return 3

        # Query FINANCEIRO com filtro
        where_parts = []
        params: list = []
        if args.start_date:
            where_parts.append("EMISSAO >= ?")
            params.append(args.start_date)
        if args.end_date:
            where_parts.append("EMISSAO <= ?")
            params.append(args.end_date + " 23:59:59")
        if args.codempresa is not None:
            # FINANCEIRO.CODEMPRESA é texto ('1'); a mesma condição vale para a leitura da separação.
            where_parts.append("TRIM(CODEMPRESA) = ?")
            params.append(str(args.codempresa))
        where_clause = ("WHERE " + " AND ".join(where_parts)) if where_parts else ""

        # SELECT adaptado
        select_parts = []
        for c in FINANCEIRO_COLS:
            if c in cols_existentes:
                select_parts.append(c)
            else:
                select_parts.append(f"CAST(NULL AS VARCHAR(1)) AS {c}")
        select_clause = ", ".join(select_parts)
        first_clause = f"FIRST {args.limit}" if args.limit > 0 else ""
        sql = f"SELECT {first_clause} {select_clause} FROM FINANCEIRO {where_clause} ORDER BY CODIGO"
        print(f"\n[Query FINANCEIRO] {sql[:200]}...")

        # Banco de cada boleto (BOLETOS.CODBANCO por CODFINANCEIRO): 077 Inter, 001 BB, 033 Santander.
        # Versão sem a tabela segue sem banco (a baixa casa pelo nosso número/valor do mesmo jeito).
        boleto_banco: dict[str, str] = {}
        if _tem_tabela(fb_con, "BOLETOS") and "CODBANCO" in get_existing_cols(fb_con, "BOLETOS"):
            bcur = fb_con.cursor()
            bcur.execute("SELECT CODFINANCEIRO, CODBANCO FROM BOLETOS WHERE CODFINANCEIRO IS NOT NULL")
            for cod_fin, cod_banco in bcur.fetchall():
                if cod_banco is not None:
                    boleto_banco[str(cod_fin).strip()] = str(cod_banco).strip().zfill(3)
            print(f"[BOLETOS] {len(boleto_banco)} boletos com banco")

        chaves_mens: set[tuple[str, str]] = set()
        mensalidades_lidas: set[str] = set()  # legacy_id das que entram, para --cancelar-mensalidade-gerada
        agregado_fb: dict[str, tuple[int, float]] = {}
        if args.so_mensalidade or args.cancelar_mensalidade_gerada:
            mcur = fb_con.cursor()
            mcur.execute("SELECT DOCUMENTO, PESSOA_RESPONSAVEL_CODIGO FROM MENSALIDADE_FINANCEIRO")
            for doc, pes in mcur.fetchall():
                chave = chave_mensalidade(doc, pes)
                if chave:
                    chaves_mens.add(chave)
            mcur.close()
            print(f"[MENSALIDADE_FINANCEIRO] {len(chaves_mens)} pares (documento, pessoa)")
        if args.so_mensalidade:
            contatos = _modulo_contatos()
            pcur = fb_con.cursor()
            pcur.execute("SELECT CODIGO, IS_MEN FROM PESSOAS")
            pessoas_carga = pessoas_da_carga(
                [{"CODIGO": c, "IS_MEN": m} for c, m in pcur.fetchall()],
                contatos._marcas_titulo_mensalidade(fb_con, date.today()), contatos.origem_mensalista)
            pcur.close()
            print(f"[Carga de mensalistas] {len(pessoas_carga)} pessoas (critério do import-contacts-from-pessoas)")
            # Ex-cliente e não-mensalidade saem no filtro do laço, por estas chaves.
            chaves_mens = {c for c in chaves_mens if c[1] in pessoas_carga}
            agregado_fb = _agregado_mensalidade_firebird(
                fb_con, cols_existentes, chaves_mens, corte, args.start_date, args.end_date, args.codempresa)

        # CODIGO repetido entre as linhas que entram, na tabela INTEIRA (sem o filtro de data desta
        # carga): o título antigo com legacy_id = CODIGO pode ter vindo de qualquer uma delas.
        rcols = [c for c in ("CODIGO", "ATIVO", "VALOR", "STATUS") if c in cols_existentes]
        rcur = fb_con.cursor()
        if args.codempresa is not None:
            rcur.execute(f"SELECT {', '.join(rcols)} FROM FINANCEIRO WHERE TRIM(CODEMPRESA) = ?",
                         (str(args.codempresa),))
        else:
            rcur.execute(f"SELECT {', '.join(rcols)} FROM FINANCEIRO")
        codigos_repetidos = codigos_repetidos_na_carga(dict(zip(rcols, r)) for r in rcur.fetchall())
        rcur.close()
        print(f"[Chave] {len(codigos_repetidos)} CODIGO repetidos entre as linhas que entram "
              f"({sum(codigos_repetidos.values())} linhas)")
        colisoes: dict[str, int] = {}
        ja_gravados: set[str] | None = None
        if args.plano_chaves:
            ja_gravados = {l.strip() for l in Path(args.plano_chaves).read_text(encoding="utf-8").splitlines() if l.strip()}
            print(f"[Plano de chaves] {len(ja_gravados)} legacy_id já gravados (arquivo)")

        cur = fb_con.cursor()
        cur.execute(sql, tuple(params))
        col_names = [d[0] for d in cur.description]

        # MySQL writer
        con = None
        if args.target in ("local", "prod"):
            con = pymysql.connect(
                host=args.mysql_host, port=args.mysql_port,
                user=args.mysql_user, password=args.mysql_password,
                database=args.mysql_database, charset="utf8mb4",
                cursorclass=pymysql.cursors.DictCursor, autocommit=False,
            )
            # READ COMMITTED antes da primeira transação: a leitura sem trava (activity_log, conferência) vê o
            # que o app gravou depois do plano. Em REPEATABLE READ ela leria o retrato do primeiro SELECT da
            # execução, e a reconferência depois da trava não enxergaria a edição feita nesse intervalo.
            with con.cursor() as icur:
                # Com log binário em STATEMENT o InnoDB recusa gravar em READ COMMITTED: pára antes, com aviso.
                icur.execute("SELECT @@log_bin AS log_bin, @@binlog_format AS formato")
                binlog = icur.fetchone()
                binlog = binlog if isinstance(binlog, dict) else {"log_bin": binlog[0], "formato": binlog[1]}
                if int(binlog["log_bin"] or 0) == 1 and str(binlog["formato"]).upper() == "STATEMENT":
                    print("[ERRO] o servidor grava o log binário em STATEMENT, que não aceita READ COMMITTED; "
                          "nada foi feito (peça binlog_format=ROW ou MIXED)", file=sys.stderr)
                    con.close()
                    return 3
                icur.execute("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED")
            # (É o primeiro comando da conexão nova; o nível vale a partir da transação seguinte, a primeira.)
            # Uma execução por empresa: duas cargas ao mesmo tempo (ou carga e separação) podem gravar o mesmo
            # legacy_id duas vezes, e fin_titulos não tem índice único nele. A trava cai junto com a conexão.
            with con.cursor() as lcur:
                lcur.execute(f"SELECT GET_LOCK('{nome_da_trava(args.target_business)}', 0) l")
                travou = lcur.fetchone()
            if int((travou["l"] if isinstance(travou, dict) else travou[0]) or 0) != 1:
                print(f"[ERRO] outra execução do importador está gravando na empresa {args.target_business}; "
                      "nada foi feito", file=sys.stderr)
                con.close()
                return 3
        grupos: dict[str, list[dict]] = {}
        codigo_saida = 0  # 3 = a separação recusou gravar ou desfez (conferência divergente)
        ricos: dict[str, dict[str, dict]] = {}
        com_perda: dict[int, float] = {}  # título -> valor lançado como perda
        if con is not None:
            with con.cursor() as pcur:
                # Perda estornada (o cliente pagou depois) não protege mais o título.
                pcur.execute("SELECT b.titulo_id, SUM(b.valor_baixa) valor FROM fin_titulo_baixas b WHERE b.business_id=%s "
                             "AND b.meio_pagamento=%s AND b.estorno_de_id IS NULL AND NOT EXISTS (SELECT 1 FROM "
                             "fin_titulo_baixas e WHERE e.business_id=b.business_id AND e.estorno_de_id=b.id) "
                             "GROUP BY b.titulo_id", (args.target_business, MEIO_PERDA))
                com_perda = {int(r["titulo_id"]): float(r["valor"]) for r in pcur.fetchall()}
        gravados: dict[str, int] = {}
        pendentes: list[tuple[int, str, str]] = []
        if con is not None and args.so_chave:
            with con.cursor() as gcur:
                gcur.execute("SELECT id, legacy_id FROM fin_titulos WHERE business_id=%s AND legacy_id IS NOT NULL",
                             (args.target_business,))
                gravados = {str(r["legacy_id"]): int(r["id"]) for r in gcur.fetchall()}
            print(f"[--so-chave] {len(gravados)} legacy_id já gravados")

        empresas_delphi: set[str] = set()
        fora_no_delphi: set[str] = set()  # linha pulada (zerada, agrupada, excluída...): legacy_id
        validas_no_delphi: set[str] = set()
        try:
            batch_count = 0
            for row_tuple in lojas.linhas(cur, col_names, "FINANCEIRO"):
                stats["lidos"] += 1
                fin = dict(zip(col_names, row_tuple))
                empresas_delphi.add(str(fin.get("CODEMPRESA") or "").strip())

                if args.so_mensalidade and not e_titulo_de_mensalidade(fin, chaves_mens):
                    stats["skipped"] += 1
                    stats["skip_nao_mensalidade"] += 1
                    continue
                if alem_do_corte(fin.get("VENCTO"), corte):
                    stats["skipped"] += 1
                    stats["skip_alem_do_corte"] += 1
                    _, kind_fut = classify_status(fin.get("STATUS"))
                    st_fut = map_status(fin.get("STATUS"), fin.get("DATAPAGTO"), kind_fut)
                    futuros_fora[st_fut] = futuros_fora.get(st_fut, 0) + 1
                    continue

                # Filter inactive (ATIVO col é vestigial em Martinho v1404)
                ativo = (fin.get("ATIVO") or "S").upper()
                if ativo == "N":
                    fora_no_delphi.add(legacy_id_financeiro(fin))
                    stats["skipped"] += 1
                    stats["skip_ativo_n"] += 1
                    continue

                # Filter valor=0
                if normalize_decimal(fin.get("VALOR")) == 0:
                    fora_no_delphi.add(legacy_id_financeiro(fin))
                    stats["skipped"] += 1
                    stats["skip_valor_zero"] += 1
                    continue

                # Filter by STATUS — descobertas Wagner 2026-05-14:
                # ATIVO*, AGRUPADO filhos, EXCLUIDO (venda cancelada) etc = lixo/duplicação
                status_decision, status_kind = classify_status(fin.get("STATUS"))
                if status_decision == "skip":
                    fora_no_delphi.add(legacy_id_financeiro(fin))
                    stats["skipped"] += 1
                    stats["skip_by_status"][status_kind] = stats["skip_by_status"].get(status_kind, 0) + 1
                    continue

                validas_no_delphi.add(legacy_id_financeiro(fin))
                data, audit = map_financeiro_to_titulo(
                    fin, args.target_business,
                    lojas.so_desta(transaction_lookup, fin.get("CODPEDIDO"), lojas.loja(fin.get("CODEMPRESA"))),
                    contact_lookup, args.created_by,
                    boleto_banco,
                )

                data["plano_conta_id"] = plano_por_codigo.get(str(fin.get("CODPLANOCONTAS") or "").strip())
                if (args.cancelar_mensalidade_gerada and data["status"] != "cancelado"
                        and e_titulo_de_mensalidade(fin, chaves_mens)):
                    mensalidades_lidas.add(data["legacy_id"])

                if args.so_mensalidade:
                    meta = json.loads(data["metadata"])
                    meta["delphi_mensalidade"] = True
                    data["metadata"] = json.dumps(meta, ensure_ascii=False)
                if fin.get("DATAPAGTO") is not None:
                    if grava_baixa(data["status"]):
                        stats["baixas_previstas"] += 1
                    else:
                        stats["baixas_negadas_cancelado"] += 1
                faixa = faixa_vencimento(fin.get("VENCTO"), date.today())
                faixas[f"{faixa}:{data['status']}"] = faixas.get(f"{faixa}:{data['status']}", 0) + 1
                if args.so_mensalidade:
                    ids_vistos[data["legacy_id"]] = ids_vistos.get(data["legacy_id"], 0) + 1
                    numeros_vistos[data["numero"]] = numeros_vistos.get(data["numero"], 0) + 1
                    codigos_vistos[str(fin.get("CODIGO")).strip()] = codigos_vistos.get(str(fin.get("CODIGO")).strip(), 0) + 1
                    titulos_assinatura.append({
                        "pessoa": str(fin.get("PESSOA_RESPONSAVEL_CODIGO") or "").strip(),
                        "status": data["status"], "vencimento": _como_data(fin.get("VENCTO")),
                        "ordem": fin.get("CODIGO") or 0, "valor": float(data["valor_total"]),
                    })
                if data["status"] != "cancelado":
                    mes = _mes(fin.get("VENCTO"))
                    n, soma = gravado_por_mes.get(mes, (0, 0.0))
                    gravado_por_mes[mes] = (n + 1, soma + float(data["valor_total"]))

                # Update stats
                if data["tipo"] == "receber": stats["a_receber"] += 1
                else: stats["a_pagar"] += 1
                if data["status"] == "quitado": stats["quitados"] += 1
                elif data["status"] == "aberto": stats["abertos"] += 1
                elif data["status"] == "cancelado": stats["cancelados"] += 1
                elif data["status"] == "parcial": stats["parciais"] += 1
                if audit["is_write_off_candidate"]: stats["write_off_candidates"] += 1
                if audit["kind"] == "real_agrupador": stats["is_agrupador_pai"] += 1
                if audit["kind"] == "real_em_espera": stats["is_em_espera"] += 1
                if audit["kind"] == "real_previsao": stats["is_previsao_cheque"] += 1

                if len(audit_records) < 500: audit_records.append(audit)
                if len(sample_titulos) < 5 and args.target == "dry-run":
                    sample_titulos.append({k: str(v)[:80] for k, v in data.items() if k != "metadata"})

                codigo = str(fin["CODIGO"]).strip()
                repetido = codigo in codigos_repetidos
                if args.separar_colisao:
                    if repetido:
                        resumo = {
                            "pk": data["legacy_id"], "pedido": str(fin.get("CODPEDIDO") or "").strip(),
                            "tipo": data["tipo"], "status": data["status"],
                            "valor": float(data["valor_total"]), "vencimento": _como_data(data["vencimento"]),
                            "datapagto": _como_data(fin.get("DATAPAGTO")),
                        }
                        grupos.setdefault(codigo, []).append(resumo)
                        ricos.setdefault(codigo, {})[data["legacy_id"]] = {"fin": fin, "data": data, "linha": resumo}
                    continue
                if args.target == "dry-run":
                    stats["inserts_titulos"] += 1
                    if ja_gravados is not None:
                        acao = acao_da_chave(data["legacy_id"] in ja_gravados, codigo in ja_gravados, repetido)
                        stats[f"chave_{acao}"] += 1
                        if acao == "colisao":
                            colisoes[codigo] = colisoes.get(codigo, 0) + 1
                elif args.so_chave:
                    assert con is not None
                    acao = acao_da_chave(data["legacy_id"] in gravados, codigo in gravados, repetido)
                    stats[f"chave_{acao}"] += 1
                    if acao == "colisao":
                        colisoes[codigo] = colisoes.get(codigo, 0) + 1
                    elif acao == "migrar":
                        pendentes.append((gravados[codigo], codigo, data["legacy_id"]))
                    if len(pendentes) >= args.batch_size:
                        with con.cursor() as wcur:
                            trocar_chaves(wcur, args.target_business, pendentes)
                        con.commit()
                        print(f"  [--so-chave] {stats['chave_migrar']} chaves trocadas")
                        pendentes = []
                else:
                    assert con is not None
                    with con.cursor() as wcur:
                        sel_titulo = ("SELECT id, plano_conta_id, metadata FROM fin_titulos "
                                      "WHERE business_id=%s AND legacy_id=%s LIMIT 1")
                        wcur.execute(sel_titulo, (args.target_business, data["legacy_id"]))
                        existing = wcur.fetchone()
                        antigo = None
                        if not existing:
                            wcur.execute(sel_titulo, (args.target_business, codigo))
                            antigo = wcur.fetchone()
                        acao = acao_da_chave(bool(existing), bool(antigo), repetido)
                        stats[f"chave_{acao}"] += 1
                        if acao == "colisao":
                            # O título antigo juntou linhas diferentes: não toca nele nem cria irmão.
                            colisoes[codigo] = colisoes.get(codigo, 0) + 1
                            continue
                        if acao == "migrar" and not args.so_cliente:
                            wcur.execute(
                                "UPDATE fin_titulos SET legacy_id=%s WHERE id=%s AND business_id=%s AND legacy_id=%s",
                                (data["legacy_id"], int(antigo["id"]), args.target_business, codigo),
                            )
                            wcur.execute(
                                "UPDATE fin_titulo_baixas SET idempotency_key=%s "
                                "WHERE business_id=%s AND titulo_id=%s AND idempotency_key=%s",
                                (chave_baixa(args.target_business, data["legacy_id"]), args.target_business,
                                 int(antigo["id"]), chave_baixa(args.target_business, codigo)),
                            )
                        if acao == "migrar":
                            existing = antigo
                        if args.so_cliente:
                            if existing and data.get("cliente_id"):
                                wcur.execute(
                                    "UPDATE fin_titulos SET cliente_id=%s, updated_at=NOW() "
                                    "WHERE id=%s AND business_id=%s AND cliente_id IS NULL",
                                    (data["cliente_id"], int(existing["id"]), args.target_business),
                                )
                                stats["clientes_ligados"] += wcur.rowcount
                            else:
                                stats["so_cliente_sem_alvo"] += 1
                        elif existing:
                            titulo_id = int(existing["id"])
                            update_fields = campos_do_update(data, existing)
                            if existing.get("plano_conta_id") is not None:
                                stats["planos_mantidos"] += 1
                            if titulo_id in com_perda:
                                # Lançado como perda (decisão [W] 2026-12-18): no Delphi segue em aberto,
                                # mas o re-run não pode reabrir o título nem devolver o valor em aberto.
                                update_fields.pop("status", None)
                                update_fields.pop("valor_aberto", None)
                                # O valor também fica: a perda quitou aquele valor. Se o Delphi mudou o VALOR
                                # depois, gravar o novo deixaria o título quitado por uma baixa de outro valor.
                                novo_valor = update_fields.pop("valor_total", None)
                                if novo_valor is not None and abs(float(novo_valor) - com_perda[titulo_id]) >= 0.005:
                                    stats["perda_valor_mudou"] += 1
                                if data.get("status") == "cancelado":
                                    stats["perda_cancelada"] += 1
                                stats["preservados_perda"] = stats.get("preservados_perda", 0) + 1
                            set_clause = ", ".join(f"{k}=%s" for k in update_fields)
                            wcur.execute(
                                f"UPDATE fin_titulos SET {set_clause}, updated_at=NOW() WHERE id=%s AND business_id=%s",
                                (*update_fields.values(), titulo_id, args.target_business),
                            )
                            stats["updates_titulos"] += 1
                        else:
                            cols = list(data.keys())
                            placeholders = ", ".join(["%s"] * len(cols))
                            wcur.execute(
                                f"INSERT INTO fin_titulos ({', '.join(cols)}, created_at, updated_at) "
                                f"VALUES ({placeholders}, NOW(), NOW())",
                                tuple(data.values()),
                            )
                            titulo_id = wcur.lastrowid
                            stats["inserts_titulos"] += 1

                        # Baixa (se pago)
                        if carga_normal_grava_baixa(args):
                            baixa = map_baixa(
                                fin, titulo_id, args.target_business, conta_default,
                                args.created_by, conta_legacy_map=conta_legacy_map,
                                conta_por_codconta=conta_por_codconta,
                            )
                            if baixa and not grava_baixa(data["status"]):
                                baixa = None
                            if baixa and titulo_id in com_perda:
                                # O título já foi quitado pela baixa de perda: gravar o pagamento que o
                                # Delphi passou a ter quitaria duas vezes. Pula e avisa; estornar a perda
                                # e lançar o pagamento é decisão à parte.
                                stats["baixas_puladas_perda"] += 1
                                baixa = None
                            if baixa:
                                # Idempotência via idempotency_key
                                wcur.execute(
                                    "SELECT b.id, b.conta_bancaria_id, cb.id conta_ok, EXISTS (SELECT 1 FROM "
                                    "fin_titulo_baixas e WHERE e.business_id=b.business_id AND e.estorno_de_id=b.id) "
                                    "estornada FROM fin_titulo_baixas b "
                                    "LEFT JOIN fin_contas_bancarias cb ON cb.id=b.conta_bancaria_id "
                                    "AND cb.business_id=b.business_id AND cb.deleted_at IS NULL "
                                    "WHERE b.business_id=%s AND b.idempotency_key=%s LIMIT 1",
                                    (args.target_business, baixa["idempotency_key"]),
                                )
                                existente = wcur.fetchone()
                                if existente and existente["conta_bancaria_id"] is not None \
                                        and existente["conta_ok"] is None:
                                    # Já gravada numa conta que não é desta empresa (a carga de 2026-05 da
                                    # 164 usou a reserva id=1). Não corrige aqui: conta e avisa no fim.
                                    stats["baixas_em_conta_alheia"] += 1
                                if existente and int(existente["estornada"] or 0):
                                    # A linha voltou a valer no Delphi, mas a baixa dela foi estornada (a
                                    # separação estorna a baixa de linha cancelada). Não relança: avisa.
                                    stats["baixas_ja_estornadas"] += 1
                                if not existente:
                                    # Baixa viva do título com OUTRA chave (outra carga, ou lançada no app):
                                    # gravar a do Delphi pagaria o título de novo. Medido na WR2 (biz 1,
                                    # 23/12/2026): as 35.361 baixas da carga de 06/2026 têm chave UUID.
                                    wcur.execute(
                                        "SELECT b.valor_baixa, b.data_baixa FROM fin_titulo_baixas b "
                                        "WHERE b.business_id=%s AND b.titulo_id=%s AND b.estorno_de_id IS NULL "
                                        # Estorno pela FK estorno_de_id (b já é desta empresa): com business_id
                                        # na subconsulta o MySQL pega o índice da empresa e varre ~18 mil linhas
                                        # por título (medido no simwr2b, 23/12/2026).
                                        "AND NOT EXISTS (SELECT 1 FROM fin_titulo_baixas e WHERE e.estorno_de_id=b.id)",
                                        (args.target_business, titulo_id),
                                    )
                                    outras = wcur.fetchall()
                                    if outras:
                                        stats["baixas_de_outra_carga"] += 1
                                        soma = sum(float(o["valor_baixa"] or 0) for o in outras)
                                        datas = {str(o["data_baixa"])[:10] for o in outras}
                                        if abs(soma - float(baixa["valor_baixa"] or 0)) >= 0.005 \
                                                or datas != {str(baixa["data_baixa"])[:10]}:
                                            stats["baixas_de_outra_carga_diferentes"] += 1
                                        existente = True
                                if not existente:
                                    cols_b = list(baixa.keys())
                                    placeholders_b = ", ".join(["%s"] * len(cols_b))
                                    wcur.execute(
                                        f"INSERT INTO fin_titulo_baixas ({', '.join(cols_b)}) "
                                        f"VALUES ({placeholders_b})",
                                        tuple(baixa.values()),
                                    )
                                    stats["inserts_baixas"] += 1
                                    if baixa["conta_bancaria_id"] == conta_default and not (
                                            conta_por_codconta.get(str(fin.get("CODCONTA") or "").strip())
                                            == conta_default):
                                        stats["baixas_na_conta_padrao"] += 1
                                    if len(sample_baixas) < 3:
                                        sample_baixas.append({k: str(v)[:60] for k, v in baixa.items()})

                    batch_count += 1
                    # --so-mensalidade grava numa transação só: o commit depende da conferência por mês.
                    if batch_count >= args.batch_size and not args.so_mensalidade:
                        con.commit()
                        print(f"  [batch] commited {batch_count} · total lidos: {stats['lidos']}")
                        batch_count = 0

                if stats["lidos"] % 5000 == 0:
                    print(f"  ... lidos {stats['lidos']}")

            if args.separar_colisao:
                assert con is not None
                codigo_saida = executar_separacao(con, args, grupos, ricos, empresas_delphi, conta_da_empresa,
                                                  conta_default, stats)
            if con and pendentes:
                with con.cursor() as wcur:
                    trocar_chaves(wcur, args.target_business, pendentes)
                con.commit()
                print(f"  [--so-chave] {stats['chave_migrar']} chaves trocadas (final)")
            if con and args.so_mensalidade:
                # O lado gravado da conferência por mês vem do BANCO, não do que o laço montou (linha parada na
                # colisão não aparece como gravada), e é lido ANTES do commit: divergiu, nada fica gravado.
                gravado_no_banco = gravado_por_mes_no_banco(con, args.target_business, list(ids_vistos))
                if not conferencia_por_mes(agregado_fb, gravado_no_banco)[1]:
                    con.rollback()
                    mensalidade_desfeita = True
                    stats["errors"] += 1
                    batch_count = 0
            if (con and carga_normal_grava_baixa(args) and not args.so_mensalidade
                    and not stats.get("errors")):
                cancelar_fora_do_delphi(con, args.target_business, fora_no_delphi - validas_no_delphi, stats)
                if args.cancelar_mensalidade_gerada:
                    cancelar_mensalidade_gerada(con, args.target_business, mensalidades_lidas, stats)
                batch_count += 1
            if con and batch_count > 0:
                con.commit()
                print(f"  [batch final] commited {batch_count}")
        except Exception as e:
            if con:
                con.rollback()
                print(f"\n[ERRO] Rollback: {e}", file=sys.stderr)
            stats["errors"] += 1
            raise
        finally:
            cur.close()
            if con: con.close()

    lojas.relatar(stats, args.output_dir, "financeiro", args.target_business)
    out = Path(args.output_dir)
    out.mkdir(parents=True, exist_ok=True)
    ts = datetime.now().strftime("%Y%m%d-%H%M%S")
    audit_path = out / f"audit-financeiro-biz{args.target_business}-{ts}.json"
    audit_path.write_text(
        json.dumps({
            "importer_version": IMPORTER_VERSION,
            "alias": args.alias,
            "business_id": args.target_business,
            "target": args.target,
            "stats": stats,
            "sample_titulos": sample_titulos,
            "sample_baixas": sample_baixas,
            "records_total": len(audit_records),
            "records_sample_first_500": audit_records[:500],
        }, ensure_ascii=False, indent=2, default=str),
        encoding="utf-8",
    )
    print(f"\n[Audit JSON] {audit_path}")

    print("\n== Relatório ==")
    print(f"  Lidos              : {stats['lidos']}")
    print(f"  Skipped TOTAL      : {stats['skipped']}")
    for k, v in sorted(stats["skip_by_status"].items(), key=lambda x: -x[1]):
        print(f"    {k:30s} : {v}")
    if stats["skip_valor_zero"]: print(f"    skip_valor_zero               : {stats['skip_valor_zero']}")
    if stats["skip_ativo_n"]: print(f"    skip_ativo_n                  : {stats['skip_ativo_n']}")
    print(f"  Agrupadores pais   : {stats['is_agrupador_pai']}")
    print(f"  Em espera          : {stats['is_em_espera']}")
    print(f"  Cheques previsão   : {stats['is_previsao_cheque']}")
    print(f"  Titulos INSERT     : {stats['inserts_titulos']}")
    print(f"  Titulos UPDATE     : {stats['updates_titulos']}")
    print(f"  Baixas INSERT      : {stats['inserts_baixas']}")
    print(f"    sem conta do Delphi (foram para a conta padrão): {stats['baixas_na_conta_padrao']}")
    print(f"  Plano de contas que já estava gravado e continua: {stats['planos_mantidos']}")
    if "geradas" in stats:
        g = stats["geradas"]
        print(f"  Mensalidades geradas à frente e canceladas (o Delphi tem a mesma): {g['canceladas']}")
        print(f"    com valor diferente do Delphi: {g['valor_diferente']}")
        print(f"    com pagamento ativo, não canceladas: {g['com_pagamento']}")
        print(f"    sem par no Delphi, ficam como estão: {len(g['sem_par'])}"
              + (f" (títulos {', '.join(map(str, g['sem_par'][:50]))}{' …' if len(g['sem_par']) > 50 else ''})" if g["sem_par"] else ""))
    if "antigos_cancelados" in stats:
        print(f"  Títulos antigos cancelados (zerados, agrupados ou excluídos no Delphi): {stats['antigos_cancelados']}")
        print(f"    com pagamento ativo, não cancelados: {stats['antigos_com_pagamento']}")
    if stats.get("baixas_de_outra_carga"):
        print(f"    já tinham baixa de outra carga (não gravou outra): {stats['baixas_de_outra_carga']}")
        print(f"      com valor ou data diferente do Delphi: {stats['baixas_de_outra_carga_diferentes']}")
    if stats["perda_cancelada"]:
        print(f"  [AVISO] {stats['perda_cancelada']} título(s) lançado(s) como perda estão CANCELADOS no Delphi: "
              "continuam quitados pela perda (a DRE mostra a perda). Estornar a perda é decisão à parte.")
    if stats["perda_valor_mudou"]:
        print(f"  [AVISO] {stats['perda_valor_mudou']} título(s) lançado(s) como perda mudaram de VALOR no Delphi: "
              "valor NÃO atualizado (a baixa de perda quitou o valor antigo). Ajuste é decisão à parte.")
    if stats["baixas_puladas_perda"]:
        print(f"  [AVISO] {stats['baixas_puladas_perda']} pagamento(s) do Delphi em título já lançado como perda: "
              "baixa NÃO gravada (seria quitar duas vezes). Estornar a perda e lançar o pagamento é decisão à parte.")
    if stats["baixas_ja_estornadas"]:
        print(f"  [AVISO] {stats['baixas_ja_estornadas']} baixa(s) do Delphi já estão estornadas no banco (linha que "
              "estava cancelada e voltou a valer?). A carga não relança o pagamento: é decisão à parte.")
    if stats["baixas_em_conta_alheia"]:
        print(f"  [AVISO] {stats['baixas_em_conta_alheia']} baixa(s) já gravada(s) numa conta que não é desta "
              "empresa (ex.: a reserva id=1). A carga não as corrige: é decisão à parte.")
    print(f"  A receber          : {stats['a_receber']}")
    print(f"  A pagar            : {stats['a_pagar']}")
    print(f"  Status quitado     : {stats['quitados']}")
    print(f"  Status aberto      : {stats['abertos']}")
    print(f"  Status cancelado   : {stats['cancelados']}")
    print(f"  Write-off candidatos: {stats['write_off_candidates']}")
    if args.plano_chaves or args.target != "dry-run":
        print(f"  Chave: atualizar {stats['chave_atualizar']} · migrar CODIGO->PK {stats['chave_migrar']} · "
              f"inserir {stats['chave_inserir']} · colisão (não gravou) {stats['chave_colisao']}")
        for cod in sorted(colisoes, key=lambda c: -colisoes[c]):
            print(f"    CODIGO {cod:>8s} : {colisoes[cod]} linha(s) presas — backfill com o sim do [W]")
    if args.so_cliente:
        print(f"  Clientes ligados   : {stats['clientes_ligados']}")
        print(f"  Sem alvo (--so-cliente): {stats['so_cliente_sem_alvo']}")
    if args.so_mensalidade or corte:
        print(f"  Fora: não mensalidade : {stats['skip_nao_mensalidade']}")
        print(f"  Fora: depois do corte ({corte}) : {stats['skip_alem_do_corte']} linhas")
        for k in sorted(futuros_fora):
            print(f"    futuro fora, status {k:12s} : {futuros_fora[k]}")
        print(f"  Baixas previstas (pago não cancelado): {stats['baixas_previstas']}")
        print(f"  Baixa negada (cancelado com DATAPAGTO): {stats['baixas_negadas_cancelado']}")
        print("  Faixa de vencimento x status (contagem):")
        for k in sorted(faixas):
            print(f"    {k:30s} : {faixas[k]}")
    if args.so_mensalidade:
        rep_id = sum(1 for n in ids_vistos.values() if n > 1)
        rep_num = sum(1 for n in numeros_vistos.values() if n > 1)
        rep_cod = sum(n - 1 for n in codigos_vistos.values() if n > 1)
        print(f"  Chave do título: {len(ids_vistos)} legacy_id distintos (repetidos: {rep_id}) · "
              f"numero repetido: {rep_num} · linhas que só CODIGO juntaria: {rep_cod}")
        base = base_da_assinatura(titulos_assinatura)
        dias: dict[int, int] = {}
        for b in base.values():
            dias[b["dia"]] = dias.get(b["dia"], 0) + 1
        recentes = sum(1 for b in base.values() if b["vencimento"] >= date.today() - timedelta(days=183))
        print(f"  Base da assinatura (último título não cancelado): {len(base)} pessoas "
              f"({recentes} com vencimento nos últimos 6 meses)")
        print("    dia de vencimento -> pessoas: " + ", ".join(f"{d}:{n}" for d, n in sorted(dias.items())))
        primeira = fim_do_mes(corte) + timedelta(days=1)
        print(f"    1ª cobrança da assinatura: {primeira:%Y-%m} (mês seguinte ao corte; nunca o mês do corte)")
        # Valores só no terminal: NUNCA copiar para arquivo versionado, PR ou commit (regra BRL Tier 0).
        lado = "linhas montadas (dry-run)"
        if gravado_no_banco is not None:
            gravado_por_mes, lado = gravado_no_banco, "títulos no banco"
        linhas, tudo_confere = conferencia_por_mes(agregado_fb, gravado_por_mes)
        print(f"  Conferência por mês de vencimento (não cancelado) — Firebird SUM x {lado}:")
        print(f"    {'mes':8s} {'n_fb':>5s} {'soma_fb':>14s} {'n_grava':>7s} {'soma_grava':>14s}  ok")
        for mes, n_fb, s_fb, n_gr, s_gr, ok in linhas:
            print(f"    {mes:8s} {n_fb:5d} {s_fb:14.2f} {n_gr:7d} {s_gr:14.2f}  {'sim' if ok else 'NAO'}")
        tot = [sum(l[i] for l in linhas) for i in (1, 2, 3, 4)]
        print(f"    {'TOTAL':8s} {tot[0]:5d} {tot[1]:14.2f} {tot[2]:7d} {tot[3]:14.2f}  "
              f"{'CONFERE' if tudo_confere else 'DIVERGE'}")
        if not tudo_confere:
            print("[ERRO] a conferência por mês da mensalidade DIVERGE: "
                  + ("ROLLBACK, nada foi gravado" if mensalidade_desfeita else "confira antes de seguir")
                  + ". Confira antes de seguir com a Recorrência", file=sys.stderr)
            if not mensalidade_desfeita:
                stats["errors"] += 1  # na gravação já foi contado antes do JSON de auditoria
            codigo_saida = codigo_saida or 3
    if stats.get("preservados_perda"):
        print(f"  preservados_perda  : {stats['preservados_perda']} (lançados como perda: status e valor em aberto mantidos)")
    print(f"  Errors             : {stats['errors']}")
    if codigo_saida:
        o_que = "separação não gravada" if args.separar_colisao else "carga não concluída"
        print(f"[FALHOU] {o_que} (v{IMPORTER_VERSION}, target={args.target})")
        return codigo_saida
    print(f"[OK] FINANCEIRO concluido (v{IMPORTER_VERSION}, target={args.target})")
    return 0


if __name__ == "__main__":
    sys.exit(main())
