---
page: /loja/troca-de-outra-loja
component: resources/js/Pages/Loja/TrocaDeOutraLoja/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Troca de outra loja (`/loja/troca-de-outra-loja`)

> **Chave por empresa:** `troca_de_outra_loja` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `access_sell_return` ou `access_own_sell_return`.

## Mission

Achar pelo número a venda feita em outra loja da rede e receber a troca aqui.

## Regras

- R1 A busca é pelo número exato do papel; não há lista de vendas da outra loja.
- R2 A peça entra no estoque da loja que recebe: a única da pessoa ou, com mais de uma, a que ela escolhe antes de abrir a devolução (UC-VLOJ-753).
- R3 Depois de achar, segue na tela de devolução de sempre.
- R4 A conta é toda do servidor (`App\Services\Loja\TrocaDeOutraLoja`).

## Goals — Features (faz)

- Busca pelo número do cupom ou da nota.
- Data e loja da venda achada.

## Non-Goals — Features (NÃO faz)

- ❌ Procurar por nome ou CPF da cliente.
- ❌ Devolver no estoque da loja que vendeu.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-405 a 407).
