---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Autopecas · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 19 |
| CU no SDD | 0 |
| Telas (.tsx) | 0 |
| Telas com `casos.md` | 0 |
| UC declarados | 0 |
| UC com teste que os cita | 0 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `US-AP-016` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Falta a peça, a venda oferece a similar |
| `US-AP-017` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Achar a peça pelo carro no balcão |
| `US-AP-018` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Casco cobrado na venda e devolvido quando o cliente traz a p |
| `US-AP-019` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Venda perdida entra na sugestão de compra |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-AP-001 | `desconhecido` | Catálogo SKU + tabela aplicação por veículo (chassis/ano/modelo/montadora) — **P |
| US-AP-002 | `desconhecido` | Venda balcão rápida (p95<1500ms, 1 tela 1 atalho) — **P0** |
| US-AP-003 | `desconhecido` | Tabela preço por categoria/montadora (markup configurável) — **P0** |
| US-AP-004 | `desconhecido` | Controle estoque mínimo + alertas reposição — **P0** |
| US-AP-005 | `desconhecido` | Devolução com motivo + impacto em estoque — **P0** |
| US-AP-006 | `desconhecido` | Garantia loja vs fabricante (registro + lookup + RMA) — **P0** |
| US-AP-007 | `desconhecido` | NFC-e ágil (modelo 65) + NFe-de-boleto-pago automática — **P1** |
| US-AP-008 | `desconhecido` | Cotação fornecedores (RFQ multi-fornecedor) — **P1** |
| US-AP-009 | `desconhecido` | Multi-depósito (loja matriz + filial + estoque consignado) — **P1** |
| US-AP-010 | `desconhecido` | Crediário interno (limite cliente + parcelamento + boleto) — **P1** |
| US-AP-011 | `desconhecido` | WhatsApp consulta peça (Jana bot consulta catálogo) — **P1** |
| US-AP-012 | `desconhecido` | App balconista mobile (PWA — busca peça + reserva) — **P1** |
| US-AP-013 | `desconhecido` | Diagnóstico assistido Jana IA ("qual peça pra Civic 2015 freio dianteiro?") — ** |
| US-AP-014 | `desconhecido` | Cupom fiscal SAT (SP) — **P2** |
| US-AP-015 | `desconhecido` | E-commerce mini-loja (catálogo digital + pedido online) — **P2** |

## UC por status

| UC | Tela | Status |
|---|---|---|

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
