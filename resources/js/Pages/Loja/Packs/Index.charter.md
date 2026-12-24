---
page: /loja/packs
component: resources/js/Pages/Loja/Packs/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Compras
related_prototype: n/a — segue Loja/ValePresente (lista + gaveta)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Packs de fábrica (`/loja/packs`)

> **Chave por empresa:** `pack_na_compra` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase.create`.

## Mission

Dizer uma vez o que vem na caixa do fornecedor, para a compra abrir em peças sozinha.

## Regras

- R1 O pack não é produto nem tem estoque: o que entra são peças.
- R2 Tamanho repetido e caixa vazia são recusados.
- R3 Mudar ou excluir um pack não mexe em compra já lançada.
- R4 Se a peça não tem um dos tamanhos do pack, a caixa inteira é recusada.

## Goals — Features (faz)

- Cadastrar, mudar e excluir packs, começando de uma grade pronta.
- Oferecer o pack na Nova compra, na entrada pelo XML e no consignado.

## Non-Goals — Features (NÃO faz)

- ❌ Vender o pack fechado.
- ❌ Guardar preço de caixa: ele muda a cada compra e é digitado lá.

## UX Targets

- Cabe em 1280px e no celular; tabela larga rola dentro dela, não a página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`, UC-VLOJ-315 a 317.
