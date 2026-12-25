---
page: /loja/vendas-divididas
component: resources/js/Pages/Loja/VendaDividida/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033, US-VEST-022]
charter_version: 1
---

# Page Charter — Vendas divididas (`/loja/vendas-divididas`)

> **Chave por empresa:** `venda_dividida` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `commission_agent.manage` ou `essentials.access_sales_target`.

## Mission

Dividir a venda entre vendedoras e mostrar o que cada uma vendeu, inclusive em outra loja.

## Regras

- R1 As partes somam 100%.
- R2 Folha do mês já feita trava a divisão.
- R3 A folha, o relatório de comissão e as metas usam a mesma divisão.
- R4 A conta é toda do servidor (`App\Services\Loja\VendaDividida`).

## Goals — Features (faz)

- Vendido no mês por vendedora, com a parte de outra loja.
- Divisão em até 4 vendedoras, com o valor de cada parte.

## Non-Goals — Features (NÃO faz)

- ❌ Link de venda da vendedora na internet.
- ❌ A vendedora dividir a própria venda.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-425 a 428).
