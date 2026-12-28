---
page: /loja/atendimento
component: resources/js/Pages/Loja/Atendimento/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue Loja/Metas (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Ajuda no atendimento (`/loja/atendimento`)

> **Chave por empresa:** `combina_com` e `tamanho_da_cliente`; nascem desligadas; as duas desligadas, 404.
> **Permissões:** `sell.create`; o tamanho da cliente pede também `customer.view` (ou `customer.view_own`, só as dela).

## Mission

Ajudar a vendedora a oferecer a segunda peça e a acertar o tamanho de primeira.

## Regras

- R1 Combina: saiu na mesma venda em 2 vendas ou mais nos últimos 6 meses e tem saldo; sem isso, a mesma coleção de outra categoria.
- R2 Tamanho: o que ela levou e não devolveu na mesma categoria em 2 anos; sem isso, o da ficha, se só um servir na grade.
- R3 Sem dado, a tela diz que não sabe.

## Goals — Features (faz)

- Escolher a peça e, se quiser, a cliente e a loja.
- Pular para a peça sugerida.

## Non-Goals — Features (NÃO faz)

- ❌ Montar a venda (é no caixa).
- ❌ Usar IA.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado da página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-466 e 467).
