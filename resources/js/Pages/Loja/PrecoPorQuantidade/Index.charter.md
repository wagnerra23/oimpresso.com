---
page: /loja/preco-por-quantidade
component: resources/js/Pages/Loja/PrecoPorQuantidade/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Preço por quantidade (`/loja/preco-por-quantidade`)

> **Chave por empresa:** `pedido_por_grade` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `product.update`.

## Mission

Cadastrar quanto o preço cai conforme as peças do mesmo modelo.

## Regras

- R1 A faixa soma cores e tamanhos do modelo, na mesma venda.
- R2 Vale só no pedido digitado pela grade da Nova venda.
- R3 Parte da tabela da venda; com promoção, vale o menor preço, sem somar.
- R4 O desconto cresce com a quantidade.
- R5 A conta é toda do servidor (`App\Services\Loja\PedidoPorGrade`).

## Goals — Features (faz)

- Até 10 faixas, com o exemplo da peça de 100,00.

## Non-Goals — Features (NÃO faz)

- ❌ Faixa por peça ou categoria.
- ❌ Somar modelos diferentes.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-500 a 505).
