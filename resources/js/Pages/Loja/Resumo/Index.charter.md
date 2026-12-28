---
page: /loja/resumo
component: resources/js/Pages/Loja/Resumo/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue Loja/Metas (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Resumo da loja (`/loja/resumo`)

> **Chave por empresa:** `resumo_da_loja` (o dia) e `aviso_de_tamanho` (tamanhos acabando); nascem desligadas; as duas desligadas, 404.
> **Permissões:** `stock_report.view` ou `purchase_n_sell_report.view`; pedir reposição: `purchase_requisition.create`.

## Mission

Dizer em um minuto como foi o dia e que tamanho está faltando, sem abrir relatório.

## Regras

- R1 Vendido é a venda finalizada menos o devolvido no dia, a mesma conta das Metas do mês.
- R2 Compara com o mesmo dia da semana passada.
- R3 Tamanho acabando dura menos de 7 dias no ritmo dos últimos 30; tamanho que ninguém compra não entra.
- R4 A reposição desconta o saldo, o que está a caminho e o que já foi pedido.
- R5 O aviso da manhã vai no sino, um por pessoa e por dia, só com as lojas dela.

## Goals — Features (faz)

- Frase do dia, números, mais vendidas e pendências.
- Requisição de compra pronta por loja.

## Non-Goals — Features (NÃO faz)

- ❌ Mandar aviso por e-mail ou a cliente.
- ❌ Escolher fornecedor.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado da página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-462 a 464).
