---
page: /loja/previsao
component: resources/js/Pages/Loja/Previsao/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033, US-VEST-031]
charter_version: 1
---

# Page Charter — Previsão de compra (`/loja/previsao`)

> **Chave por empresa:** `previsao_de_compra` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase.create` ou `purchase_requisition.create`.

## Mission

Dizer quanto comprar de cada tamanho, por loja, mostrando a conta.

## Regras

- R1 O ritmo usa só os dias em que havia peça.
- R2 A época do ano vem da categoria no ano passado, entre metade e o dobro; sem histórico vale 1, e a tela avisa.
- R3 Peça nova usa o que uma parecida vendeu nos primeiros dias (IA-G02).
- R4 É conta aberta, sem IA paga.
- R5 A conta é toda do servidor (`App\Services\Loja\PrevisaoDeCompra`).

## Goals — Features (faz)

- Comprar por loja e tamanho, com cada parte da conta.
- Requisição de compra pronta.
- Peça nova pela parecida, com ajuste.

## Non-Goals — Features (NÃO faz)

- ❌ Comprar sozinho.
- ❌ Prever por dia da semana ou clima.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-475 a 477).
