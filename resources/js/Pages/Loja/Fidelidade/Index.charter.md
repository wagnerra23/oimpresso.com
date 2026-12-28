---
page: /loja/fidelidade
component: resources/js/Pages/Loja/Fidelidade/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033, US-VEST-024]
charter_version: 1
---

# Page Charter — Fidelidade por nível (`/loja/fidelidade`)

> **Chave por empresa:** `fidelidade_por_nivel` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `customer.view` ou `customer.view_own`; mudar os níveis pede `business_settings.access`.

## Mission

Mostrar o nível de cada cliente e quanto cada nível multiplica os pontos.

## Regras

- R1 Nível é o comprado menos o devolvido no período da chave (12 meses, se só ligar).
- R2 Vale o nível de antes da venda: a compra que faz subir conta na próxima.
- R3 O nível fica guardado na venda, e a devolução tira os pontos que ela deu.
- R4 Teto por venda, resgate e validade são os de sempre.
- R5 A conta é toda do servidor (`App\Services\Loja\FidelidadePorNivel`).

## Goals — Features (faz)

- Níveis com nome, valor e multiplicador.
- Clientes com nível, comprado, falta para o próximo e pontos.

## Non-Goals — Features (NÃO faz)

- ❌ Benefício fora de pontos (brinde, frete).
- ❌ Mudar os pontos das vendas já feitas.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-510 a 514).
