---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Estoque · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 7 |
| CU no SDD | 0 |
| Telas (.tsx) | 0 |
| Telas com `casos.md` | 1 |
| UC declarados | 45 |
| UC com teste que os cita | 44 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `US-ESTOQUE-002` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Contagem de inventário: abrir, contar com coletor, ver diver |
| `US-ESTOQUE-006` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O servidor confere filial, produto, quantidade e total antes |
| `US-ESTOQUE-007` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Pedido, transferência e ordem de fabricação fecham a conta,  |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-ESTOQUE-001 | `todo` | Toda transferência cai pendente na requisição e só move o estoque quando aprovad |
| US-ESTOQUE-003 | `desconhecido` | Sugestão de reposição e curva ABC por produto |
| US-ESTOQUE-004 | `desconhecido` | Reserva da venda sem mexer na tela de Venda, encerrada quando a saída é efetivad |
| US-ESTOQUE-005 | `todo` | Tela de Movimentação de estoque: pendências, empenhos e reservas, movimentos — o |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-EST-01 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-02 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-02B | Movimentacao | 📝 sem_teste |
| UC-EST-03 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-04 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-05 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-06 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-07 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-08 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-08B | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-09 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-20 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-21 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-22 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-23 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-24 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-25 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-26 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-27 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-28 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-29 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-30 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-31 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-32 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-33 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-34 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-35 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-36 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-37 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-38 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-39 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-40 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-41 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-42 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-43 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-44 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-45 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-46 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-47 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-48 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-49 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-INV-02 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-INV-03 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-INV-05 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-INV-06 | Movimentacao | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
