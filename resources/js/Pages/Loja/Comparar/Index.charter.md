---
page: /loja/comparar
component: resources/js/Pages/Loja/Comparar/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Comparar lojas (`/loja/comparar`)

> **Chave por empresa:** `comparar_lojas` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase_n_sell_report.view`; só as lojas da pessoa.

## Mission

Comparar as lojas com o mesmo período do ano passado, na mesma base.

## Regras

- R1 Loja que não vendia no começo do período do ano passado fica à parte e fora do crescimento.
- R2 Vendido já sai sem o devolvido.
- R3 Margem só aparece quando todas as peças têm o lote amarrado, e para quem pode ver custo.
- R4 A conta é toda do servidor (`App\Services\Loja\CompararLojas`).

## Goals — Features (faz)

- Vendido, ticket, peças por venda, margem e meta.
- Crescimento da rede na mesma base.

## Non-Goals — Features (NÃO faz)

- ❌ Comparar períodos livres (é sempre o mesmo do ano passado).
- ❌ Ranking de vendedoras.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-481 e 482).
