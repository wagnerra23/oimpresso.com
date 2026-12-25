---
page: /loja/qualidade
component: resources/js/Pages/Loja/Qualidade/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Compras
related_prototype: n/a — segue Loja/MinimoMaximo
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Qualidade no recebimento (`/loja/qualidade`)

> **Chave por empresa:** `qualidade_no_recebimento` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase.update`.

## Mission

Achar o lote ruim na chegada, e não na mão da cliente.

## Regras

- R1 A amostra é o % da loja, com pelo menos uma peça por linha.
- R2 Acima dos defeitos aceitos a tela sugere devolver o lote inteiro; a pessoa decide.
- R3 O reprovado sai do estoque e entra na devolução da compra.
- R4 Peça já vendida não volta.
- R5 Cada linha é conferida uma vez.

## Goals — Features (faz)

- Listar as compras que faltam conferir e guardar quantas peças foram olhadas.
- Gravar o defeito, que serve para cobrar o fornecedor.

## Non-Goals — Features (NÃO faz)

- ❌ Emitir a nota de devolução: é na tela de devoluções de compra.
- ❌ Conferir consignado: ele volta pela tela dele, sem crédito.

## UX Targets

- Cabe em 1280px e no celular; tabela larga rola dentro dela, não a página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`, UC-VLOJ-335 a 338.
