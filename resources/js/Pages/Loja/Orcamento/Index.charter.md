---
page: /loja/orcamento
component: resources/js/Pages/Loja/Orcamento/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Orçamento de compra (`/loja/orcamento`)

> **Chave por empresa:** `orcamento_de_compra` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase.create`, e só quem enxerga todas as lojas.

## Mission

Dizer quanto ainda dá para comprar de cada coleção.

## Regras

- R1 Só a verba é digitada; recebido e comprometido saem das compras.
- R2 Requisição não conta: ainda não é compromisso com o fornecedor.
- R3 Tudo pelo custo com imposto.
- R4 A conta é toda do servidor (`App\Services\Loja\OrcamentoDeCompra`).

## Goals — Features (faz)

- Verba, recebido, comprometido e quanto ainda pode, por coleção.
- Aviso quando passou da verba.
- Abrir com a coleção já preenchida (`?colecao=`), vindo de Tendências pelas fotos; a verba continua sendo digitada.

## Non-Goals — Features (NÃO faz)

- ❌ Bloquear a compra que passa da verba.
- ❌ Verba por loja.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-474).
