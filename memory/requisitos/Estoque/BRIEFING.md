---
id: requisitos-estoque-briefing
module: Estoque
status: producao
updated_at: "2026-12-30"
---

# BRIEFING — Estoque · 🧭 porta (domínio cross-cutting)

> Domínio **cross-cutting** de estoque (núcleo). Estado: porta leve.
> - Fonte canônica: `SPEC.md` + DOC-RAIZ (2026-06-04).
> - Consolidação de `Inventory`/`StockAdjustment`/`StockTransfer` em Estoque está **ADIADA** (E1 P6/P7) — onda futura.
> - Local que não vende (US-ESTOQUE-020): o depósito de defeito conta no saldo e no valor, mas não vende nem é reposto. Regra `local_que_nao_vende`, desligada por padrão.
> - Decisão E1 (frente KL · 2026-06-15): GENUÍNO — porta cross-cutting.

**Tipo:** porta leve (KL-E2). Repartição do cluster Inventory adiada.
**Fechar o mês (US-ESTOQUE-080):** a própria empresa fecha e reabre o mês do estoque em `/suprimentos/custos/fechamento`, vendo antes o que falta. Desligado por empresa (`fechar_o_mes`); a data da plataforma continua valendo.
**Regras de venda (por empresa, desligadas):** lista de quem espera um tamanho (US-ESTOQUE-090), validade mínima por cliente (US-ESTOQUE-091) e caixa fechada (US-ESTOQUE-093), em `/suprimentos/vendas`. Lá também fica a lista de pedidos a entregar, que abre a Nova venda já preenchida (US-ESTOQUE-094). O pedido de venda faturado em partes fecha a conta ao cancelar, copiar e excluir (US-ESTOQUE-092).
**Conferências diárias (US-ESTOQUE-097):** `estoque:conferir-filiais` (4h45) e `estoque:conferir-dobro` (4h50, últimos dois dias) avisam a equipe da plataforma quando acham algo. Só leitura. Desligadas até `ESTOQUE_CONFERENCIA_DIARIA_ENABLED=true`.
