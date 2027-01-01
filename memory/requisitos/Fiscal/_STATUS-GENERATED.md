---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Fiscal · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 30 |
| CU no SDD | 16 |
| Telas (.tsx) | 10 |
| Telas com `casos.md` | 12 |
| UC declarados | 399 |
| UC com teste que os cita | 392 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

_Nenhuma lacuna: toda tela tem caso **com UC**, todo CU é citado, e toda US **entregue** tem contrato._

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-FISCAL-001 | `pr` | Cockpit NF-e · NFC-e (sub-página 2) |
| US-FISCAL-003 | `desconhecido` | ⌘K palette cross-fiscal — **backlog PR #3** |
| US-FISCAL-004 | `desconhecido` | Ações de mutação — **backlog PR #4** |
| US-FISCAL-006 | `desconhecido` | Manifesto DF-e (sub-página 4) — **backlog PR #6** |
| US-FISCAL-013 | `desconhecido` | CC-e (Carta de Correção) + Inutilização faixa — ✅ PR #5 Wave |
| US-FISCAL-015 | `desconhecido` | ⌘K palette cross-fiscal — ✅ PR #7 Wave |
| US-FISCAL-016 | `desconhecido` | Gerador SPED EFD-ICMS/IPI MVP — ✅ PR #8 Wave |
| US-FISCAL-017 | `desconhecido` | SPED EFD-ICMS/IPI Bloco E + Bloco H — ✅ PR #9 Wave |
| US-FISCAL-011 | `desconhecido` | SPED Fiscal complete + PIS/COFINS — **backlog PR #10** |
| US-FISCAL-018 | `desconhecido` | Habilitar cockpit Fiscal Larissa biz=4 + canary 7d smoke |
| US-FISCAL-021 | `desconhecido` | IBS/CBS cálculo no MotorTributarioService (Onda 6 — sair do scaffold) |
| US-FISCAL-024 | `todo` | IBS/CBS — split UF/Município na régua fiscal (coluna de schema) |
| US-FISCAL-025 | `desconhecido` | IBS/CBS na NF-e de todo emissor do regime normal — **Legal** |
| US-FISCAL-026 | `todo` | IBS/CBS na DPS da NFS-e nacional — **Legal** |
| US-FISCAL-027 | `todo` | NFS-e em município fora do padrão nacional — **Legal** |
| US-FISCAL-028 | `todo` | SPED EFD-ICMS/IPI blocos D e K — **P2** |
| US-FISCAL-031 | `todo` | Split payment (LC 214/2025) e EFD-Reinf — **P3** |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-01 | apuracao-das (blade) | 🧪 aguarda veredito da lane |
| UC-06 | Dfe | 🧪 aguarda veredito da lane |
| UC-07 | Dfe | 🧪 aguarda veredito da lane |
| UC-10 | Dfe | 🧪 aguarda veredito da lane |
| UC-18 | Dfe | 📝 sem_teste |
| UC-CIDX-57 | Nfe | 🧪 aguarda veredito da lane |
| UC-DAS-01 | apuracao-das (blade) | 🧪 aguarda veredito da lane |
| UC-DAS-02 | apuracao-das (blade) | 🧪 aguarda veredito da lane |
| UC-DAS-03 | apuracao-das (blade) | 🧪 aguarda veredito da lane |
| UC-DAS-04 | apuracao-das (blade) | 🧪 aguarda veredito da lane |
| UC-DAS-05 | apuracao-das (blade) | 🧪 aguarda veredito da lane |
| UC-DAS-06 | apuracao-das (blade) | 🧪 aguarda veredito da lane |
| UC-FCERT-01 | cert-health-check (blade) | 🧪 aguarda veredito da lane |
| UC-FCERT-02 | cert-health-check (blade) | 🧪 aguarda veredito da lane |
| UC-FCERT-03 | cert-health-check (blade) | 🧪 aguarda veredito da lane |
| UC-FCERT-04 | cert-health-check (blade) | 🧪 aguarda veredito da lane |
| UC-FCERT-05 | cert-health-check (blade) | 🧪 aguarda veredito da lane |
| UC-FCERT-06 | cert-health-check (blade) | 🧪 aguarda veredito da lane |
| UC-FCERT-07 | cert-health-check (blade) | 🧪 aguarda veredito da lane |
| UC-FCERT-08 | cert-health-check (blade) | 🧪 aguarda veredito da lane |
| UC-FCFG-01 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-02 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-03 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-04 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-05 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-06 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-07 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-08 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-09 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-10 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-11 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-12 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-13 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-14 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-15 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-16 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-17 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-18 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-19 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-20 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-21 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-22 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-23 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-24 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-25 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-26 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-27 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-28 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-29 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-30 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-31 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-32 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-33 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-34 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-35 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-36 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-37 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-38 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-39 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-40 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-41 | Config | 🧪 aguarda veredito da lane |
| UC-FCFG-42 | Config | 🧪 aguarda veredito da lane |
| UC-FCKP-01 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-02 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-03 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-04 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-05 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-06 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-07 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-08 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-09 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-10 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-11 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-12 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-13 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-14 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-15 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-16 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-17 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-18 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-19 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-20 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-21 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-22 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-23 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-24 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-25 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-26 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-27 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-28 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-29 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-30 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-31 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-32 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-33 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-34 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FCKP-35 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FDAS-01 | Das | 🧪 aguarda veredito da lane |
| UC-FDAS-02 | Das | 🧪 aguarda veredito da lane |
| UC-FDAS-03 | Das | 🧪 aguarda veredito da lane |
| UC-FDAS-04 | Das | 🧪 aguarda veredito da lane |
| UC-FDFE-01 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-02 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-03 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-04 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-05 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-06 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-07 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-08 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-09 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-10 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-11 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-12 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-13 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FDFE-14 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-15 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-16 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-17 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-18 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-19 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-20 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-21 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-22 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-23 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-24 | Dfe | 🧪 aguarda veredito da lane |
| UC-FDFE-25 | Dfe | 🧪 aguarda veredito da lane |
| UC-FEVT-01 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-02 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-03 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-04 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-05 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-06 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-07 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-08 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-09 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-10 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-11 | Eventos | 🧪 aguarda veredito da lane |
| UC-FEVT-12 | Eventos | 🧪 aguarda veredito da lane |
| UC-FLX-26 | Nfe | 🧪 aguarda veredito da lane |
| UC-FLX-27 | Nfse | 🧪 aguarda veredito da lane |
| UC-FLX-31 | Nfse | 🧪 aguarda veredito da lane |
| UC-FLX-32 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-01 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-02 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-03 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-04 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-05 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-06 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-07 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-08 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-09 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-10 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-100 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-101 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-102 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-103 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-104 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-105 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-106 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-107 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-108 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-109 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-11 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-110 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-111 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-112 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-113 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-114 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-115 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-116 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-117 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-118 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-119 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-12 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-120 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-121 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-122 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-123 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-124 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-125 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-126 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-127 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-128 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-129 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-130 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-131 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-132 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-133 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-134 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-135 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-136 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-137 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-138 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-139 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-14 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-140 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-141 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-142 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-143 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-144 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-145 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-146 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-147 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-148 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-149 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-15 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-150 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-151 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-152 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-153 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-154 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-155 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-156 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-157 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-158 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-159 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-16 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-160 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-17 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-18 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-19 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-20 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-21 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-22 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-23 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-30 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-31 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-32 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-33 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-34 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-35 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-36 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-37 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-38 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-39 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-40 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-41 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-42 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-43 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-47 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-48 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-49 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-50 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-51 | Cockpit | 🧪 aguarda veredito da lane |
| UC-FNFE-52 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-53 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-54 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-55 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-56 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-57 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-58 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-59 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-60 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-61 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-62 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-63 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-64 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-65 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-66 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-73 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-74 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-75 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-76 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-77 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-78 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-79 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-80 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-81 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-82 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-83 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-84 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-85 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-86 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-87 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-88 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-89 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-90 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-91 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-92 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-93 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-94 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-95 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-96 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-97 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-98 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFE-99 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFSE-01 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-02 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-03 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-04 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-05 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-06 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-07 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-08 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-09 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-10 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-11 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-12 | Nfe | 🧪 aguarda veredito da lane |
| UC-FNFSE-13 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-14 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-15 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-16 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-17 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-18 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-19 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-20 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-21 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-22 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-23 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-24 | Nfse | 🧪 aguarda veredito da lane |
| UC-FNFSE-25 | Nfse | 🧪 aguarda veredito da lane |
| UC-FRASC-01 | Rascunhos | 🧪 aguarda veredito da lane |
| UC-FRASC-02 | Rascunhos | 🧪 aguarda veredito da lane |
| UC-FSF1-01 | Sped | 🧪 aguarda veredito da lane |
| UC-FSF1-02 | Sped | 🧪 aguarda veredito da lane |
| UC-FSF1-03 | Sped | 🧪 aguarda veredito da lane |
| UC-FSF1-04 | Sped | 🧪 aguarda veredito da lane |
| UC-FSF1-05 | Sped | 🧪 aguarda veredito da lane |
| UC-FSF1-06 | Sped | 🧪 aguarda veredito da lane |
| UC-FSF1-07 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-01 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-02 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-03 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-04 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-05 | Config | 🧪 aguarda veredito da lane |
| UC-FSPED-06 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-07 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-08 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-09 | Config | 🧪 aguarda veredito da lane |
| UC-FSPED-10 | Config | 🧪 aguarda veredito da lane |
| UC-FSPED-11 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-12 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-13 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-14 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-15 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-16 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-17 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-18 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-19 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-20 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-21 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-22 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-23 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-24 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-25 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-26 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-27 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-28 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-29 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-30 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-31 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-32 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-33 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-34 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-35 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-36 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-37 | Sped | 🧪 aguarda veredito da lane |
| UC-FSPED-38 | Sped | 🧪 aguarda veredito da lane |
| UC-FTX-01 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-02 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-03 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-04 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-10 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-11 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-12 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-13 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-14 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-15 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-20 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-21 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-22 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-23 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-24 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-25 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-26 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-27 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-28 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-29 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-30 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-31 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-32 | Transporte | 🧪 aguarda veredito da lane |
| UC-FTX-33 | Transporte | 🧪 aguarda veredito da lane |
| UC-IMP-12 | Config | 🧪 aguarda veredito da lane |
| UC-MOTOR-377 | Dfe | 🧪 aguarda veredito da lane |
| UC-NFMA-08 | Dfe | 🧪 aguarda veredito da lane |
| UC-NFSEM-17 | Nfse | 🧪 aguarda veredito da lane |
| UC-NFSEM-20 | Nfse | 🧪 aguarda veredito da lane |
| UC-PEDIT-44 | Config | 🧪 aguarda veredito da lane |
| UC-SIDX-13 | Nfe | 🧪 aguarda veredito da lane |
| UC-SIDX-14 | Nfe | 🧪 aguarda veredito da lane |
| UC-TRB-05 | Nfe | 📝 sem_teste |
| UC-TRB-13 | Nfe | 📝 sem_teste |
| UC-TRB-16 | Nfe | 📝 sem_teste |
| UC-TRB-23 | Nfe | 📝 sem_teste |
| UC-TRB-24 | Nfe | 📝 sem_teste |
| UC-TRB-33 | Nfe | 📝 sem_teste |
| UC-VLOJ-650 | Rascunhos | 🧪 aguarda veredito da lane |
| UC-VLOJ-660 | Rascunhos | 🧪 aguarda veredito da lane |
| UC-VSHOW-45 | Nfe | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
