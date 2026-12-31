"""
Fase 2-ter — Importer CONTACTS a partir do cadastro PESSOAS do Delphi WR Comercial.

Por que existe (gap medido em 2026-11-21, Sabor Brasil biz=199):
- `import-contacts-from-venda.py` só cria o cliente que aparece na VENDA **com
  CPF/CNPJ** (chave de dedup = documento). Quem foi cadastrado no Delphi sem
  documento fica de fora: no Sabor Brasil eram 134 dos 146 clientes que faltavam,
  e as vendas deles caíram no cliente padrão ("consumidor final").
- `import-contacts-from-nfe.py` só cria fornecedor de nota de entrada.
- Nenhum importer lia o cadastro PESSOAS diretamente.

Lógica:
- Lê PESSOAS (+ CIDADES para o nome da cidade).
- Papel → `contacts.type`: IS_CLI → customer · IS_FOR → supplier · os dois → both.
  Representante, funcionário e pessoa sem papel NÃO viram contato (o representante
  vira vendedor/usuário — outra fase). Ficam contados no relatório.
- Chave natural (`contacts.legacy_id`, varchar 32):
    * documento válido (11 ou 14 dígitos) → os dígitos, igual aos outros importers
      (então quem já entrou por eles é achado e NÃO duplica);
    * sem documento → `PES:<CODIGO>` (o CODIGO é a PK de PESSOAS). O prefixo impede
      colisão com documento e com o CODIGO da EMPRESA que o import-empresas grava.
- Idempotente: SELECT por (business_id, legacy_id) — e, com documento, também por
  tax_number. Achou → não sobrescreve cadastro; só promove o tipo
  (customer + supplier → both). Não achou → INSERT.
- Inativo no Delphi (ATIVO='N') entra como contact_status='inactive'.

FORA DE ESCOPO, de propósito (mexem em VALOR — regra mestre de proibicoes.md, exigem
dupla prova + antes→depois + ok [W] em PR próprio): % de comissão do representante,
% de desconto de pontualidade no boleto e tabela de preço do cliente. Também fora:
religar as vendas que hoje estão no cliente padrão (outro PR, depende deste).

Multi-tenant Tier 0 (ADR 0093): business_id em todo INSERT/UPDATE e em todo WHERE.
PII (LGPD): o SQL preview e o audit JSON não levam documento, telefone nem e-mail —
só o tamanho do documento e os 4 primeiros dígitos. A saída vai para output/
(gitignored).

Uso:
    # Dry-run: lê só o Firebird, gera SQL preview + audit, não toca o MySQL
    python import-contacts-from-pessoas.py --alias Camargo --target-business 199

    # Máquina sem o alias do Delphi no registry: caminho direto do banco
    python import-contacts-from-pessoas.py --target-business 199 \\
        --firebird-path "servidor-crm:D:\\DadosClientes\\Sabor Brasil\\Dados\\BANCO.FDB"

    # Só quem paga mensalidade: papel Mensalista (IS_MEN='S') OU título em
    # MENSALIDADE_FINANCEIRO vencendo entre 30 dias atrás e 45 à frente
    python import-contacts-from-pessoas.py --target-business <N> --so-mensalistas \\
        --firebird-path "servidor-crm:banco"

    # Produção (exige --confirm e aprovação [W] do dry-run)
    python import-contacts-from-pessoas.py --alias Camargo --target-business 199 \\
        --target prod --confirm

    # Teste das regras puras (sem banco)
    python import-contacts-from-pessoas.py --selftest

Refs:
    - import-contacts-from-venda.py / import-contacts-from-nfe.py — mesmo contrato de upsert
    - enrich-contacts-v2.py — mesmo mapeamento de endereço (address_line_1, CIDADES)
    - memory/research/clientes-legacy-officeimpresso/06-sabor-brasil/02-plano-migracao.md
    - ADR 0093 — Multi-tenant Tier 0
"""

from __future__ import annotations

import argparse
import json
import os
import re
import sys
from collections import Counter
from datetime import date, datetime, timedelta, timezone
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

IMPORTER_VERSION = "0.1.0"
LEGACY_PREFIX_SEM_DOC = "PES:"

# Mascarados no SQL preview: pessoa física tem nome, documento, IE/RG e endereço como
# dado pessoal, e o Delphi às vezes grava o CPF dentro da razão social.
CAMPOS_PII = {
    "name", "supplier_business_name", "cpf_cnpj", "tax_number", "ie_rg",
    "address_line_1", "rua", "numero", "address_line_2", "bairro", "zip_code",
    "email", "email_nfe", "inscricao_municipal", "mobile", "landline",
}

# Colunas lidas de PESSOAS. As ausentes nesta versão do banco viram NULL (adapter).
COLS_PESSOAS = [
    "CODIGO", "TIPO", "RAZAOSOCIAL", "FANTASIA", "CNPJCPF", "INSCIDENT", "INSC_MUNICIPAL",
    "ENDERECO", "NUMERO", "COMPLEMENTO", "BAIRRO", "CEP", "CODCIDADE", "UF",
    "EMAIL", "EMAIL_NFE", "FONE1", "FONE2", "ATIVO", "IS_CLI", "IS_FOR", "IS_REP", "IS_FUN",
    "IS_MEN",
]


# ---------------------------------------------------------------- regras puras

def digits(raw) -> str:
    return re.sub(r"\D", "", str(raw or ""))


def documento_valido(raw) -> str | None:
    d = digits(raw)
    return d if len(d) in (11, 14) else None


def norm(raw, max_len: int | None = None) -> str | None:
    if raw is None:
        return None
    s = str(raw).strip()
    if not s:
        return None
    return s[:max_len] if max_len else s


def sim(v) -> bool:
    return str(v or "").strip().upper() == "S"


JANELA_TITULO_DIAS_ANTES = 30
JANELA_TITULO_DIAS_DEPOIS = 45


MESES_TITULO_PAPEL = 6


def inicio_janela_6m(hoje: date) -> date:
    """1º dia do mês, 5 meses antes do atual: os últimos 6 meses contando o atual."""
    m = hoje.year * 12 + hoje.month - 1 - (MESES_TITULO_PAPEL - 1)
    return date(m // 12, m % 12 + 1, 1)


def titulo_cancelado(lancamentos: list[dict], status_agrupador: dict) -> bool:
    """O título de mensalidade está cancelado no FINANCEIRO?

    Um título vira várias linhas no FINANCEIRO (cancelado e regerado, agrupado e agrupador). Ele só
    está cancelado quando TODAS as linhas estão: STATUS começa com INATIVO (regra [W] 2026-06-03),
    menos 'INATIVO AGRUPADO', que vale o que vale o agrupador (FINANCEIRO.AGRUPADOR). Sem linha no
    FINANCEIRO, ou com agrupador que não se acha, não há prova de cancelamento: não conta como cancelado.
    """
    if not lancamentos:
        return False
    for lanc in lancamentos:
        st = str(lanc.get("STATUS") or "").strip().upper()
        if st == "INATIVO AGRUPADO":
            pai = status_agrupador.get(lanc.get("AGRUPADOR"))
            if pai is None or not str(pai).strip().upper().startswith("INATIVO"):
                return False
        elif not st.startswith("INATIVO"):
            return False
    return True


def origem_mensalista(row: dict) -> str | None:
    """Por que a pessoa entra em --so-mensalistas: 'papel' | 'titulo' | 'os_dois' | None.

    Decisão [W] 2026-12-18 ("135 + os 7"): UNIÃO de quem tem o papel Mensalista no Delphi
    (IS_MEN='S') com quem tem título em MENSALIDADE_FINANCEIRO vencendo entre 30 dias atrás e
    45 dias à frente. Emenda [W] 2026-12-18 (mesmo dia): título CANCELADO no FINANCEIRO não conta,
    e quem só tem o papel precisa de um título não cancelado nos últimos 6 meses.
    O main marca `_TEM_TITULO` (título não cancelado na janela) e `_TEM_TITULO_6M`.
    """
    p, t = sim(row.get("IS_MEN")), bool(row.get("_TEM_TITULO"))
    if p and t:
        return "os_dois"
    if t:
        return "titulo"
    if p and row.get("_TEM_TITULO_6M"):
        return "papel"
    return None


def motivo_fora_mensalista(row: dict) -> str | None:
    """Por que um candidato saiu da carga (só para o relatório): None quando entra ou nunca foi candidato."""
    if origem_mensalista(row) is not None:
        return None
    p, cancelado = sim(row.get("IS_MEN")), bool(row.get("_TITULO_JANELA_CANCELADO"))
    if p and cancelado:
        return "papel_e_titulo_cancelado"
    if p:
        return "papel_sem_titulo_valido_6m"
    if cancelado:
        return "titulo_cancelado"
    return None


def papel(row: dict, so_mensalistas: bool = False) -> str:
    """Papel da pessoa → 'customer' | 'supplier' | 'both' | motivo de pular.

    so_mensalistas: só entra quem paga mensalidade ({@see origem_mensalista}), e conta
    como cliente mesmo sem IS_CLI (quem paga mensalidade é cliente).
    """
    if so_mensalistas:
        if origem_mensalista(row) is None:
            return "skip:nao_mensalista"
        return "both" if sim(row.get("IS_FOR")) else "customer"
    cli, forn = sim(row.get("IS_CLI")), sim(row.get("IS_FOR"))
    if cli and forn:
        return "both"
    if cli:
        return "customer"
    if forn:
        return "supplier"
    if sim(row.get("IS_REP")):
        return "skip:representante"
    if sim(row.get("IS_FUN")):
        return "skip:funcionario"
    return "skip:sem_papel"


def chave_legada(row: dict) -> tuple[str, str | None]:
    """(legacy_id, documento|None). Sem documento: PES:<CODIGO>."""
    doc = documento_valido(row.get("CNPJCPF"))
    if doc:
        return doc[:32], doc
    codigo = norm(row.get("CODIGO"))
    if not codigo:
        raise ValueError("PESSOAS sem CODIGO")
    return chave_sem_documento(codigo), None


def chave_sem_documento(codigo) -> str:
    return f"{LEGACY_PREFIX_SEM_DOC}{norm(codigo)}"[:32]


def tipo_tela(doc: str | None, tipo_delphi) -> str:
    """contact_type: CPF → person; CNPJ → business; sem documento → TIPO F/J do Delphi."""
    if doc:
        return "person" if len(doc) == 11 else "business"
    return "person" if str(tipo_delphi or "").strip().upper() == "F" else "business"


def tipo_combinado(atual: str | None, novo: str) -> str:
    """Promove o tipo sem nunca rebaixar: customer + supplier → both."""
    if not atual or atual == novo:
        return novo
    if "both" in (atual, novo):
        return "both"
    if {atual, novo} == {"customer", "supplier"}:
        return "both"
    return atual


def email_nfe(row: dict, so_mensalistas: bool = False) -> tuple[str | None, str]:
    """(e-mail de NF-e, origem) com origem 'email_nfe' | 'email_geral' | 'nenhum'.

    EMAIL_NFE do Delphi vale quando preenchido. Na carga dos mensalistas, se ele estiver
    vazio, vai o e-mail geral (decisão [W] 2026-12-18: "Usar o e-mail geral"). Fora dessa
    carga o comportamento antigo segue: sem EMAIL_NFE, fica vazio.
    """
    proprio = norm(row.get("EMAIL_NFE"))
    if proprio:
        return proprio, "email_nfe"
    if so_mensalistas:
        geral = norm(row.get("EMAIL"))
        if geral:
            return geral, "email_geral"
    return None, "nenhum"


def papeis(tipo: str) -> dict:
    """Papéis (ADR 0188) que acompanham o `type`. As abas e os contadores da tela de Contatos leem
    `is_customer`/`is_supplier`, não o `type` (PessoaEscopo::papel): gravar só o `type` deixava o
    cadastro fora da aba Clientes (visto na carga de mensalistas da empresa de cobrança, 2026-12-20)."""
    return {
        "is_customer": 1 if tipo in ("customer", "both") else 0,
        "is_supplier": 1 if tipo in ("supplier", "both") else 0,
    }


def mapear(row: dict, business_id: int, cidade_nome: str | None, so_mensalistas: bool = False) -> dict:
    """O contato como está no Delphi: quem corta o que passa da coluna é o lib/tamanhos.py, antes de gravar."""
    legacy_id, doc = chave_legada(row)
    razao = norm(row.get("RAZAOSOCIAL"))
    fantasia = norm(row.get("FANTASIA"))
    nome = razao or fantasia or f"Cadastro Delphi {norm(row.get('CODIGO'))}"
    return {
        "business_id": business_id,
        "type": papel(row, so_mensalistas),
        **papeis(papel(row, so_mensalistas)),
        "contact_type": tipo_tela(doc, row.get("TIPO")),
        "name": nome,
        "supplier_business_name": fantasia or razao,
        "cpf_cnpj": doc,
        "tax_number": doc,
        "ie_rg": norm(row.get("INSCIDENT")),
        "inscricao_municipal": norm(row.get("INSC_MUNICIPAL")),
        "address_line_1": norm(row.get("ENDERECO")),
        "rua": norm(row.get("ENDERECO")),
        "numero": norm(row.get("NUMERO")),
        "address_line_2": norm(row.get("COMPLEMENTO")),
        "bairro": norm(row.get("BAIRRO")),
        "zip_code": norm(row.get("CEP")),
        "city": norm(cidade_nome),
        "city_code": norm(row.get("CODCIDADE")),
        "state": norm(row.get("UF")),
        "country": "BRASIL",
        "email": norm(row.get("EMAIL")),
        "email_nfe": email_nfe(row, so_mensalistas)[0],
        "mobile": norm(row.get("FONE1")) or "",  # NOT NULL no schema
        "landline": norm(row.get("FONE2")),
        "contact_status": "inactive" if str(row.get("ATIVO") or "").strip().upper() == "N" else "active",
        "legacy_id": legacy_id,
    }


def redigir_chave(legacy_id: str) -> str:
    if legacy_id.startswith(LEGACY_PREFIX_SEM_DOC):
        return legacy_id
    return f"[DOC{len(legacy_id)}-{legacy_id[:4]}...]"


# ---------------------------------------------------------------- selftest

def selftest() -> int:
    falhas = []
    contadas = [0]

    def ok(cond, msg):
        contadas[0] += 1
        if not cond:
            falhas.append(msg)

    base = {"CODIGO": "12-1", "TIPO": "O", "RAZAOSOCIAL": "MERCADO X", "ATIVO": "S"}
    ok(papel({**base, "IS_CLI": "S"}) == "customer", "cliente")
    ok(papel({**base, "IS_FOR": "S"}) == "supplier", "fornecedor")
    ok(papel({**base, "IS_CLI": "S", "IS_FOR": "S"}) == "both", "cliente e fornecedor")
    ok(papel({**base, "IS_REP": "S"}) == "skip:representante", "representante não vira contato")
    ok(papel({**base, "IS_FUN": "S"}) == "skip:funcionario", "funcionário não vira contato")
    ok(papel(base) == "skip:sem_papel", "sem papel")
    # IS_CLI nulo (cadastro antigo) não é cliente
    ok(papel({**base, "IS_CLI": None}) == "skip:sem_papel", "IS_CLI nulo")

    ok(chave_legada({**base, "CNPJCPF": "12.345.678/0001-90"}) == ("12345678000190", "12345678000190"), "CNPJ vira dígitos")  # pii-allowlist (CNPJ fictício do selftest)
    ok(chave_legada({**base, "CNPJCPF": ""}) == ("PES:12-1", None), "sem documento vira PES:<CODIGO>")
    ok(chave_legada({**base, "CNPJCPF": "123"}) == ("PES:12-1", None), "documento inválido conta como sem documento")
    try:
        chave_legada({"CODIGO": None, "CNPJCPF": None})
        falhas.append("sem CODIGO e sem documento deveria falhar")
    except ValueError:
        pass

    ok(tipo_tela("12345678901", "J") == "person", "CPF é pessoa física")
    ok(tipo_tela("12345678000190", "F") == "business", "CNPJ é empresa")
    ok(tipo_tela(None, "F") == "person", "sem doc usa TIPO F")
    ok(tipo_tela(None, "O") == "business", "sem doc e TIPO O vira empresa")

    ok(tipo_combinado("customer", "supplier") == "both", "promove para both")
    ok(tipo_combinado("both", "customer") == "both", "não rebaixa both")
    ok(tipo_combinado("customer", "customer") == "customer", "mesmo tipo")

    m = mapear({**base, "IS_CLI": "S", "ATIVO": "N", "FONE1": None}, 199, "SÃO PAULO")
    ok(m["contact_status"] == "inactive", "inativo no Delphi")
    ok(m["mobile"] == "", "mobile NOT NULL vira vazio")
    ok(m["business_id"] == 199, "business_id do alvo")
    ok(m["legacy_id"] == "PES:12-1" and m["tax_number"] is None, "sem documento não grava documento")
    ok(m["name"] == "MERCADO X", "nome pela razão social")
    ok(mapear({"CODIGO": "9", "IS_CLI": "S"}, 199, None)["name"] == "Cadastro Delphi 9", "nome nunca vazio")

    # --so-mensalistas: o papel Mensalista do Delphi (IS_MEN) decide, e quem paga é cliente
    ok(papel({**base, "IS_CLI": "S"}, True) == "skip:nao_mensalista", "cliente sem IS_MEN fica fora")
    ok(papel({**base, "IS_MEN": "S", "_TEM_TITULO_6M": True}, True) == "customer", "mensalista sem IS_CLI entra como cliente")
    ok(papel({**base, "IS_MEN": "S", "IS_FOR": "S", "_TEM_TITULO_6M": True}, True) == "both", "mensalista fornecedor vira both")
    ok(papel({**base, "IS_MEN": "S"}) == "skip:sem_papel", "sem a opção, IS_MEN sozinho não entra")
    mm = mapear({**base, "IS_MEN": "S", "_TEM_TITULO_6M": True, "EMAIL_NFE": " nf@x.test ", "INSC_MUNICIPAL": "123"}, 7, None, True)
    ok(mm["type"] == "customer" and mm["email_nfe"] == "nf@x.test", "e-mail de NF-e mapeado")
    ok(mm["inscricao_municipal"] == "123", "inscrição municipal mapeada")
    ok(mm["is_customer"] == 1 and mm["is_supplier"] == 0, "cliente grava o papel is_customer (aba Clientes lê o papel)")
    ok(papeis("both") == {"is_customer": 1, "is_supplier": 1}, "both grava os dois papéis")
    ok(papeis("supplier") == {"is_customer": 0, "is_supplier": 1}, "fornecedor grava só is_supplier")
    ok("email_nfe" in CAMPOS_PII and "inscricao_municipal" in CAMPOS_PII, "campos novos mascarados no preview")
    # união papel + título na janela (decisão [W] "135 + os 7")
    ok(origem_mensalista({**base, "IS_MEN": "S", "_TEM_TITULO_6M": True}) == "papel", "só papel, com título em 6 meses")
    ok(origem_mensalista({**base, "IS_MEN": "S"}) is None, "só papel sem título em 6 meses fica fora")
    ok(motivo_fora_mensalista({**base, "IS_MEN": "S"}) == "papel_sem_titulo_valido_6m", "motivo: papel sem título")
    # borda 1: só título, e o título da janela está cancelado -> sai
    so_cancelado = {**base, "_TEM_TITULO": False, "_TITULO_JANELA_CANCELADO": True}
    ok(origem_mensalista(so_cancelado) is None, "só-título com título cancelado sai")
    ok(motivo_fora_mensalista(so_cancelado) == "titulo_cancelado", "motivo: título cancelado")
    ok(motivo_fora_mensalista({**so_cancelado, "IS_MEN": "S"}) == "papel_e_titulo_cancelado",
       "motivo: papel com título cancelado e nada em 6 meses")
    # borda 2: mensalista com título em aberto (não cancelado) -> fica
    ok(origem_mensalista({**base, "IS_MEN": "S", "_TEM_TITULO": True, "_TEM_TITULO_6M": True}) == "os_dois",
       "mensalista com título em aberto fica")
    ok(motivo_fora_mensalista({**base, "IS_MEN": "S", "_TEM_TITULO_6M": True}) is None, "quem entra não tem motivo")
    # título cancelado no FINANCEIRO: todas as linhas INATIVO; agrupado segue o agrupador
    ok(titulo_cancelado([{"STATUS": "INATIVO CANCELADO"}, {"STATUS": "INATIVO EXCLUIDA"}], {}), "tudo INATIVO = cancelado")
    ok(not titulo_cancelado([{"STATUS": "INATIVO CANCELADO"}, {"STATUS": "ATIVO"}], {}), "regerado ATIVO = válido")
    ok(not titulo_cancelado([], {}), "sem linha no FINANCEIRO não é cancelado")
    ok(titulo_cancelado([{"STATUS": "INATIVO AGRUPADO", "AGRUPADOR": 5}], {5: "INATIVO CANCELADO"}),
       "agrupado cujo agrupador foi cancelado = cancelado")
    ok(not titulo_cancelado([{"STATUS": "INATIVO AGRUPADO", "AGRUPADOR": 5}], {5: "ATIVO AGRUPADO"}),
       "agrupado com agrupador ativo = válido")
    ok(not titulo_cancelado([{"STATUS": "INATIVO AGRUPADO", "AGRUPADOR": 6}], {}), "agrupador não achado = válido")
    ok(inicio_janela_6m(date(2026, 12, 18)) == date(2026, 7, 1), "6 meses contando o atual")
    ok(inicio_janela_6m(date(2027, 3, 2)) == date(2026, 10, 1), "6 meses atravessando o ano")
    ok(origem_mensalista({**base, "_TEM_TITULO": True}) == "titulo", "só título")
    ok(origem_mensalista({**base, "IS_MEN": "S", "_TEM_TITULO": True}) == "os_dois", "papel e título")
    ok(origem_mensalista(base) is None, "nem papel nem título")
    ok(papel({**base, "_TEM_TITULO": True}, True) == "customer", "título sem papel entra como cliente")
    # dedupe por legacy_id: mesma pessoa pelos dois critérios conta uma vez (o main usa `vistos`)
    dois = [{**base, "CNPJCPF": "11.222.333/0001-44", "IS_MEN": "S", "_TEM_TITULO": True},  # pii-allowlist (fictício)
            {**base, "CODIGO": "99", "CNPJCPF": "11222333000144", "_TEM_TITULO": True}]  # pii-allowlist (fictício)
    ok(len({mapear(r, 7, None, True)["legacy_id"] for r in dois}) == 1, "mesmo documento vira um contato só")
    # e-mail de NF-e: EMAIL_NFE vale; vazio → e-mail geral só na carga de mensalistas
    men = {**base, "IS_MEN": "S", "EMAIL": "geral@x.test"}
    ok(email_nfe({**men, "EMAIL_NFE": "nf@x.test"}, True) == ("nf@x.test", "email_nfe"), "EMAIL_NFE preenchido vale")
    ok(email_nfe(men, True) == ("geral@x.test", "email_geral"), "EMAIL_NFE vazio usa o e-mail geral")
    ok(email_nfe({**men, "EMAIL": "  "}, True) == (None, "nenhum"), "sem nenhum e-mail fica vazio")
    ok(mapear(men, 7, None, True)["email_nfe"] == "geral@x.test", "mapear grava o e-mail geral no email_nfe")
    ok(mapear({**men, "IS_CLI": "S"}, 7, None)["email_nfe"] is None, "fora da carga de mensalistas não preenche")

    ok(redigir_chave("12345678000190") == "[DOC14-1234...]", "documento redigido no audit")
    ok(redigir_chave("PES:12-1") == "PES:12-1", "código do Delphi não é PII")

    if falhas:
        print("SELFTEST FALHOU:", *falhas, sep="\n  - ")
        return 1
    print(f"SELFTEST OK ({contadas[0]} verificações)")
    return 0


# ---------------------------------------------------------------- execução

def sql_value(v) -> str:
    if v is None:
        return "NULL"
    if isinstance(v, (int, float)):
        return str(v)
    return "'" + str(v).replace("'", "''") + "'"


def _marcas_titulo_mensalidade(fb, hoje: date) -> dict[str, dict]:
    """PESSOAS.CODIGO -> marcas de título de mensalidade, lidas do Delphi (só leitura).

    _TEM_TITULO: título NÃO cancelado vencendo na janela (30 dias atrás a 45 à frente).
    _TITULO_JANELA_CANCELADO: teve título na janela, mas todos cancelados (só para o relatório).
    _TEM_TITULO_6M: título não cancelado vencendo dos últimos 6 meses até o fim da janela.
    O cancelamento vem do FINANCEIRO, casado por (DOCUMENTO, pessoa) — MENSALIDADE_FINANCEIRO.STATUS
    é 'ATIVO' em todas as linhas e não serve.
    """
    ini6 = inicio_janela_6m(hoje)
    ini_jan = hoje - timedelta(days=JANELA_TITULO_DIAS_ANTES)
    fim_jan = hoje + timedelta(days=JANELA_TITULO_DIAS_DEPOIS)
    ini = min(ini6, ini_jan)
    cur = fb.cursor()
    cur.execute("SELECT TRIM(DOCUMENTO), PESSOA_RESPONSAVEL_CODIGO, CAST(DT_VENCTO AS DATE) "
                "FROM MENSALIDADE_FINANCEIRO WHERE DT_VENCTO BETWEEN ? AND ?", (ini, fim_jan))
    titulos = cur.fetchall()
    # Regerado pode vencer em outra data: busca o FINANCEIRO com folga de 60 dias.
    folga = ini - timedelta(days=60)
    cur.execute("SELECT TRIM(DOCUMENTO), PESSOA_RESPONSAVEL_CODIGO, TRIM(STATUS), AGRUPADOR "
                "FROM FINANCEIRO WHERE VENCTO >= ?", (folga,))
    lancs: dict[tuple, list[dict]] = {}
    for doc, pes, st, agr in cur.fetchall():
        lancs.setdefault((doc, str(pes).strip()), []).append({"STATUS": st, "AGRUPADOR": agr})
    cur.execute("SELECT CODIGO, TRIM(STATUS) FROM FINANCEIRO WHERE CODIGO IN (SELECT DISTINCT AGRUPADOR "
                "FROM FINANCEIRO WHERE AGRUPADOR IS NOT NULL AND STATUS = 'INATIVO AGRUPADO' AND VENCTO >= ?)",
                (folga,))
    agrupador = {c: st for c, st in cur.fetchall()}
    cur.close()

    marcas: dict[str, dict] = {}
    for doc, pes, venc in titulos:
        if pes is None:
            continue
        cod = str(pes).strip()
        m = marcas.setdefault(cod, {"_TEM_TITULO": False, "_TITULO_JANELA_CANCELADO": False, "_TEM_TITULO_6M": False})
        cancelado = titulo_cancelado(lancs.get((doc, cod), []), agrupador)
        na_janela = ini_jan <= venc <= fim_jan
        if na_janela and not cancelado:
            m["_TEM_TITULO"] = True
        if na_janela and cancelado:
            m["_TITULO_JANELA_CANCELADO"] = True
        if venc >= ini6 and not cancelado:
            m["_TEM_TITULO_6M"] = True
    for m in marcas.values():
        if m["_TEM_TITULO"]:
            m["_TITULO_JANELA_CANCELADO"] = False
    return marcas


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("--selftest", action="store_true")
    p.add_argument("--alias", help="alias do Delphi no registry (HKCU)")
    p.add_argument("--firebird-path", help="caminho do banco, quando a máquina não tem o alias")
    p.add_argument("--codempresa", type=int, default=None,
                   help="só os contatos desta CODEMPRESA do Delphi, mais os que as vendas e os títulos dela "
                        "usam (banco com mais de uma empresa)")
    p.add_argument("--target-business", type=int)
    p.add_argument("--so-mensalistas", action="store_true",
                   help="só quem paga mensalidade: UNIÃO de quem tem o papel Mensalista no Delphi "
                        "(PESSOAS.IS_MEN='S') com quem tem título em MENSALIDADE_FINANCEIRO vencendo "
                        f"entre {JANELA_TITULO_DIAS_ANTES} dias atrás e {JANELA_TITULO_DIAS_DEPOIS} dias "
                        "à frente (decisão [W] 2026-12-18). O relatório separa papel / título / os dois.")
    p.add_argument("--target", choices=["dry-run", "local", "prod"], default="dry-run")
    p.add_argument("--mysql-host", default=os.environ.get("MYSQL_HOST", "127.0.0.1"))
    p.add_argument("--mysql-port", type=int, default=int(os.environ.get("MYSQL_PORT", "3306")))
    p.add_argument("--mysql-user", default=os.environ.get("MYSQL_USER", "root"))
    p.add_argument("--mysql-password", default=os.environ.get("MYSQL_PASSWORD", ""))
    p.add_argument("--mysql-database", default=os.environ.get("MYSQL_DATABASE", "oimpresso"))
    p.add_argument("--firebird-password", default=os.environ.get("FIREBIRD_PASSWORD", "masterkey"))
    p.add_argument("--created-by", type=int, default=int(os.environ["CREATED_BY"]) if os.environ.get("CREATED_BY", "").strip() else None,
                   help="usuário que assina a carga; tem de ser da empresa alvo (padrão: o mais antigo dela)")
    p.add_argument("--confirm", action="store_true")
    p.add_argument("--output-dir", default="scripts/legacy-migration/output")
    args = p.parse_args()

    if args.selftest:
        return selftest()
    if not args.target_business:
        p.error("--target-business é obrigatório")
    if not (args.alias or args.firebird_path):
        p.error("informe --alias ou --firebird-path")
    if args.target == "prod" and not args.confirm:
        print("[ERRO] --target prod requer --confirm explícito", file=sys.stderr)
        return 2

    from lib.firebird_reader import firebird_connect  # import tardio: o selftest não precisa do driver

    print(f"== Importer Contacts a partir de PESSOAS v{IMPORTER_VERSION} ==")
    print(f"  business_id alvo : {args.target_business}")
    print(f"  Target MySQL     : {args.target}")

    linhas = []
    with firebird_connect(
        args.alias or "-", password_override=args.firebird_password, path_override=args.firebird_path,
    ) as fb:
        cur = fb.cursor()
        cur.execute("SELECT FIRST 1 * FROM PESSOAS")
        presentes = {d[0].strip() for d in cur.description or []}
        cur.close()
        ausentes = [c for c in COLS_PESSOAS if c not in presentes]
        if "CODIGO" in ausentes:
            print("[ERRO] PESSOAS sem a coluna CODIGO — versão de banco desconhecida", file=sys.stderr)
            return 4
        sel = ", ".join(f"P.{c}" if c in presentes else f"CAST(NULL AS VARCHAR(1)) AS {c}" for c in COLS_PESSOAS)
        if args.codempresa is not None:
            if "CODEMPRESA" not in presentes:
                print("[ERRO] --codempresa: PESSOAS não tem a coluna CODEMPRESA nesta versão", file=sys.stderr)
                return 4
            sel += ", P.CODEMPRESA"

        cidade_join, cidade_sel = "", "CAST(NULL AS VARCHAR(1)) AS CIDADE_NOME"
        try:
            c2 = fb.cursor()
            c2.execute("SELECT FIRST 1 1 FROM CIDADES")
            c2.close()
            cidade_join = "LEFT JOIN CIDADES CID ON CID.CODIGO = P.CODCIDADE"
            cidade_sel = "CID.DESCRICAO AS CIDADE_NOME"
        except Exception:
            pass

        cur = fb.cursor()
        cur.execute(f"SELECT {sel}, {cidade_sel} FROM PESSOAS P {cidade_join} ORDER BY P.CODIGO")
        nomes = [d[0].strip() for d in cur.description]
        for t in cur:
            linhas.append(dict(zip(nomes, t)))
        cur.close()

        documentos_empresa: set[str] = set()
        if args.codempresa is not None:
            from lib.codempresa import documentos_da_empresa
            documentos_empresa = documentos_da_empresa(fb, args.codempresa)
            print(f"  CODEMPRESA Delphi: {args.codempresa} · {len(documentos_empresa)} documentos usados "
                  "pelas vendas e títulos dela")

        if args.so_mensalistas:
            marcas = _marcas_titulo_mensalidade(fb, date.today())
            for row in linhas:
                row.update(marcas.get(str(row.get("CODIGO") or "").strip(), {}))

    stats = Counter()
    registros, preview = [], [
        f"-- import-contacts-from-pessoas v{IMPORTER_VERSION} · {datetime.now(timezone.utc).isoformat()}",
        f"-- business={args.target_business} target={args.target}",
        "-- Dry-run: lista o que seria gravado. Não consulta o MySQL, então quem já existe",
        "-- na empresa aparece aqui e vira no-op (ou promoção de tipo) na execução real.",
        "",
    ]
    vistos = set()
    for row in linhas:
        stats["pessoas_lidas"] += 1
        if args.codempresa is not None:
            from lib.codempresa import contato_da_empresa
            motivo = contato_da_empresa(row, args.codempresa, documentos_empresa)
            if motivo is None:
                stats["skip:outra_empresa" if row.get("CODEMPRESA") is not None else "skip:sem_empresa"] += 1
                continue
            stats[f"empresa:{motivo}"] += 1
        tp = papel(row, args.so_mensalistas)
        if tp.startswith("skip:"):
            stats[tp] += 1
            if args.so_mensalistas and motivo_fora_mensalista(row):
                stats[f"fora:{motivo_fora_mensalista(row)}"] += 1
            continue
        try:
            data = mapear(row, args.target_business, row.get("CIDADE_NOME"), args.so_mensalistas)
        except ValueError:
            stats["skip:sem_codigo"] += 1
            continue
        if data["legacy_id"] in vistos:
            stats["skip:documento_repetido_no_delphi"] += 1
            continue
        vistos.add(data["legacy_id"])
        if args.so_mensalistas:
            stats[f"mensalista:{origem_mensalista(row)}"] += 1
            stats[f"email_nfe_de:{email_nfe(row, True)[1]}"] += 1
        stats[f"tipo:{data['type']}"] += 1
        stats["sem_documento" if data["tax_number"] is None else "com_documento"] += 1
        stats[f"status:{data['contact_status']}"] += 1
        registros.append((row.get("CODIGO"), data))

    con = None
    if args.target in ("local", "prod"):
        import pymysql
        import pymysql.cursors
        con = pymysql.connect(
            host=args.mysql_host, port=args.mysql_port, user=args.mysql_user,
            password=args.mysql_password, database=args.mysql_database, charset="utf8mb4",
            cursorclass=pymysql.cursors.DictCursor, autocommit=False,
        )
        from lib.usuario import UsuarioForaDaEmpresa, usuario_da_empresa
        with con.cursor() as ucur:
            try:
                args.created_by = usuario_da_empresa(ucur, args.target_business, args.created_by)
            except UsuarioForaDaEmpresa as e:
                print(f"[ERRO] {e}. Nada gravado.", file=sys.stderr)
                return 2
            print(f"[Usuário da carga] id={args.created_by} (empresa {args.target_business})")

    from lib.tamanhos import Cortes
    cortes = Cortes(con, "contacts")
    audit = []
    try:
        for codigo, data in registros:
            chave = redigir_chave(data["legacy_id"])
            if con is None:
                data = cortes.caber(data, data["legacy_id"])
                cols = [c for c, v in data.items() if v is not None]
                preview.append(f"-- {chave} tipo={data['type']} status={data['contact_status']}")
                preview.append(
                    f"INSERT INTO contacts ({', '.join(cols)}, created_by, created_at, updated_at) VALUES ("
                    + ", ".join(sql_value(chave) if c == "legacy_id"
                                else "'[PII]'" if c in CAMPOS_PII and data[c]
                                else sql_value(data[c]) for c in cols)
                    + f", {args.created_by if args.created_by is not None else 'NULL'}, NOW(), NOW());"
                )
                audit.append({"chave": chave, "acao": "insert_ou_existente", "tipo": data["type"]})
                continue
            with con.cursor() as w:
                if data["tax_number"]:
                    w.execute(
                        "SELECT id, type FROM contacts WHERE business_id=%s AND (legacy_id=%s OR tax_number=%s) "
                        "ORDER BY legacy_id=%s DESC LIMIT 1",
                        (args.target_business, data["legacy_id"], data["tax_number"], data["legacy_id"]),
                    )
                    existente = w.fetchone()
                    # Entrou sem documento (PES:<CODIGO>) e ganhou um no Delphi: é a mesma pessoa, não um
                    # cadastro novo. Se os dois já existem (carga antiga), a carga só avisa: juntar é da equipe.
                    w.execute(
                        "SELECT id, type, tax_number FROM contacts WHERE business_id=%s AND legacy_id=%s LIMIT 1",
                        (args.target_business, chave_sem_documento(codigo)),
                    )
                    sem_doc = w.fetchone()
                    if sem_doc and existente:
                        stats["conferir:cadastro_em_dobro"] += 1
                        audit.append({"chave": chave, "acao": "conferir_em_dobro", "ids": [existente["id"], sem_doc["id"]]})
                    elif sem_doc:
                        existente = sem_doc
                        digitado = documento_valido(sem_doc["tax_number"])
                        if digitado and digitado != data["tax_number"]:  # alguém digitou outro documento no oimpresso
                            stats["conferir:documento_diferente"] += 1
                            audit.append({"chave": chave, "acao": "conferir_documento", "id": sem_doc["id"]})
                        else:
                            w.execute(
                                "UPDATE contacts SET legacy_id=%s, tax_number=%s, cpf_cnpj=COALESCE(NULLIF(cpf_cnpj, ''), %s), "
                                "updated_at=NOW() WHERE id=%s AND business_id=%s",
                                (data["legacy_id"], data["tax_number"], data["cpf_cnpj"], sem_doc["id"], args.target_business),
                            )
                            stats["ganhou_documento"] += 1
                            audit.append({"chave": chave, "acao": "ganhou_documento", "id": sem_doc["id"]})
                else:
                    w.execute(
                        "SELECT id, type FROM contacts WHERE business_id=%s AND legacy_id=%s LIMIT 1",
                        (args.target_business, data["legacy_id"]),
                    )
                    existente = w.fetchone()
                if existente:
                    novo = tipo_combinado(existente["type"], data["type"])
                    if novo != existente["type"]:
                        p = papeis(novo)
                        w.execute(
                            "UPDATE contacts SET type=%s, is_customer=GREATEST(is_customer, %s), "
                            "is_supplier=GREATEST(is_supplier, %s), updated_at=NOW() WHERE id=%s AND business_id=%s",
                            (novo, p["is_customer"], p["is_supplier"], existente["id"], args.target_business),
                        )
                        stats["promovido_para_both"] += 1
                        audit.append({"chave": chave, "acao": "tipo", "de": existente["type"], "para": novo})
                    else:
                        stats["ja_existia"] += 1
                    continue
                d = {k: v for k, v in cortes.caber(data, data["legacy_id"]).items() if v is not None}
                cols = list(d)
                w.execute(
                    f"INSERT INTO contacts ({', '.join(cols)}, created_by, created_at, updated_at) "
                    f"VALUES ({', '.join(['%s'] * len(cols))}, %s, NOW(), NOW())",
                    (*d.values(), args.created_by),
                )
                stats["inseridos"] += 1
                audit.append({"chave": chave, "acao": "insert", "tipo": data["type"]})
        if con:
            con.commit()
    except Exception:
        if con:
            con.rollback()
            print("[ERRO] rollback MySQL — nada foi gravado", file=sys.stderr)
        raise
    finally:
        if con:
            con.close()

    out = Path(args.output_dir)
    out.mkdir(parents=True, exist_ok=True)
    ts = datetime.now().strftime("%Y%m%d-%H%M%S")
    suf = f"biz{args.target_business}-{ts}"
    if cortes.relatar(out, "contacts-from-pessoas", args.target_business):
        stats["campos_cortados"] = len(cortes.cortados)
    if con is None:
        (out / f"dry-run-contacts-from-pessoas-{suf}.sql").write_text("\n".join(preview), encoding="utf-8")
    (out / f"audit-contacts-from-pessoas-{suf}.json").write_text(json.dumps({
        "importer_version": IMPORTER_VERSION, "business_id": args.target_business,
        "target": args.target, "colunas_ausentes": ausentes, "stats": dict(stats), "registros": audit,
    }, ensure_ascii=False, indent=2), encoding="utf-8")

    print("\n== Relatório ==")
    for k in sorted(stats):
        print(f"  {k:40s} {stats[k]}")
    print(f"  saída em {out}/*-{suf}.*")
    return 0


if __name__ == "__main__":
    sys.exit(main())
