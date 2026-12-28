---
page: /loja/devolucao-pelo-correio
component: resources/js/Pages/Loja/DevolucaoPeloCorreio/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Devolução pelo correio (`/loja/devolucao-pelo-correio`)

> **Chave por empresa:** `devolucao_pelo_correio` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `access_sell_return` ou `access_own_sell_return`.

## Mission

Autorizar, acompanhar e receber a devolução do que foi comprado no site.

## Regras

- R1 Autorizar não mexe em estoque nem em valor.
- R2 Vale o que chegou, e não o que foi autorizado.
- R3 O sistema não devolve dinheiro no canal: fica pendente até a pessoa dizer que fez.
- R4 A conta é toda do servidor (`App\Services\Loja\DevolucaoPeloCorreio`).

## Goals — Features (faz)

- Código, prazo para postar e rastreio.
- Contagem do pacote e vale ou reembolso.
- Instruções prontas para mandar pelo WhatsApp.

## Non-Goals — Features (NÃO faz)

- ❌ Gerar etiqueta do correio.
- ❌ Reembolsar no marketplace.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-440 a 443).
