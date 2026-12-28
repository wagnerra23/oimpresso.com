---
page: /loja/entradas
component: resources/js/Pages/Loja/Entradas/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Entradas e conversão (`/loja/entradas`)

> **Chave por empresa:** `entradas_na_loja` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `sell.create` ou `purchase_n_sell_report.view`.

## Mission

Dizer, hora por hora e por loja, quantas pessoas entraram e quantas compraram.

## Regras

- R1 A mesma hora mandada de novo troca o número, não soma.
- R2 A conversão só usa as horas com contagem; a venda em hora sem contagem é dita à parte.
- R3 Pedido do site e do marketplace não entra na conta: não passou pela porta.
- R4 O contador manda pela API do Connector (`POST /connector/api/entradas-na-loja`), com o token da empresa.
- R5 As contas gravadas são do servidor (`App\Services\Loja\EntradasNaLoja`).

## Goals — Features (faz)

- Painel por hora e por loja.
- Digitar as entradas de um dia.
- Enviar o arquivo do contador, com Data, Hora e Entradas.

## Non-Goals — Features (NÃO faz)

- ❌ Equipamento de contagem.
- ❌ Saber quem entrou: é só o número.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-569 a 571).
