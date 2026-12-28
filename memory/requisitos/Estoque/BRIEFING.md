---
id: requisitos-estoque-briefing
---

# BRIEFING — Estoque · 🧭 porta (domínio cross-cutting)

> Domínio **cross-cutting** de estoque (núcleo). Estado: porta leve.
> - Fonte canônica: `SPEC.md` + DOC-RAIZ (2026-06-04).
> - Consolidação de `Inventory`/`StockAdjustment`/`StockTransfer` em Estoque está **ADIADA** (E1 P6/P7) — onda futura.
> - Decisão E1 (frente KL · 2026-06-15): GENUÍNO — porta cross-cutting.

**Tipo:** porta leve (KL-E2). Repartição do cluster Inventory adiada.

**Regras de venda (por empresa, desligadas):** lista de quem espera um tamanho (US-ESTOQUE-090), validade mínima por cliente (US-ESTOQUE-091) e caixa fechada (US-ESTOQUE-093), em `/suprimentos/vendas`. Lá também fica a lista de pedidos a entregar, que abre a Nova venda já preenchida (US-ESTOQUE-094). O pedido de venda faturado em partes fecha a conta ao cancelar, copiar e excluir (US-ESTOQUE-092).
