---
page: /loja/mais-vendidas
component: resources/js/Pages/Loja/MaisVendidas/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue Loja/Metas (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Mais vendidas e encalhadas (`/loja/mais-vendidas`)

> **Chave por empresa:** `mais_vendidas_por_tamanho` e `veste_diferente`; nascem desligadas; as duas desligadas, 404.
> **Permissões:** `stock_report.view`; o custo parado só com `view_purchase_price`.

## Mission

Mostrar o tamanho e a cor que vendem e os que estão parados, por loja e período.

## Regras

- R1 Vendida já sem a devolução; rascunho e cancelada não contam.
- R2 Encalhada tem saldo, não vendeu no período e chegou antes de ele começar.
- R3 Veste diferente: 3 trocas de tamanho ou mais, 70% para o mesmo lado, só com cliente identificada.

## Goals — Features (faz)

- Abas: mais vendidas, encalhadas, por tamanho, por cor e veste diferente.
- Filtro por período, loja e categoria.

## Non-Goals — Features (NÃO faz)

- ❌ Remarcar (é na Remarcação).
- ❌ Transferir (é em Coleção nas lojas).

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado da página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-460 e 461).
