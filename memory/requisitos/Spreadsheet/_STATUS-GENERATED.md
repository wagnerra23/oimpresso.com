---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Spreadsheet · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 11 |
| CU no SDD | 9 |
| Telas (.tsx) | 2 |
| Telas com `casos.md` | 2 |
| UC declarados | 50 |
| UC com teste que os cita | 50 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `CU-PLAN-01` sem UC | caso de uso que o exercite — Ver as minhas e as recebidas, por pasta |
| `CU-PLAN-02` sem UC | caso de uso que o exercite — Criar planilha, solta ou em pasta |
| `CU-PLAN-03` sem UC | caso de uso que o exercite — Abrir, editar e gravar |
| `CU-PLAN-04` sem UC | caso de uso que o exercite — Organizar em pastas |
| `CU-PLAN-05` sem UC | caso de uso que o exercite — Compartilhar e tirar o compartilhamento |
| `CU-PLAN-07` sem UC | caso de uso que o exercite — Saber quem mexeu e quando |
| `US-SHEET-001` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — — Criar planilha |
| `US-SHEET-002` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — — Listar, abrir e editar |
| `US-SHEET-004` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — — Ver e tirar compartilhamentos |
| `US-SHEET-006` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — — Compartilhar dentro do negócio |
| `US-SHEET-007` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — — Organizar em pastas |
| `US-SHEET-011` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — — Histórico sem o conteúdo |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-SHEET-003 | `cancelled` | — Link público de leitura |
| US-SHEET-005 | `cancelled` | — Planilha embutida em outro site |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-PLAN-01 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-02 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-03 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-04 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-05 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-06 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-07 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-08 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-09 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-10 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-11 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-12 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-13 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-14 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-15 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-16 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-17 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-18 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-19 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-20 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-21 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-22 | Editor | 🧪 aguarda veredito da lane |
| UC-PLAN-23 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-24 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-25 | Index | 🧪 aguarda veredito da lane |
| UC-PLAN-26 | Index | 🧪 aguarda veredito da lane |
| UC-PLED-01 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-02 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-03 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-04 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-05 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-06 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-07 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-08 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-09 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-10 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-11 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-12 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-13 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-14 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-15 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-16 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-17 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-18 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-19 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-20 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-21 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-22 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-23 | Editor | 🧪 aguarda veredito da lane |
| UC-PLED-24 | Editor | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
