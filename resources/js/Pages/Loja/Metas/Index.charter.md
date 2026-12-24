---
page: /loja/metas
component: resources/js/Pages/Loja/Metas/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Essentials
related_prototype: n/a — segue Discount/Loja (cartões e lista)
tier: B
related_us: [US-VEST-033, US-VEST-022]
charter_version: 1
---

# Page Charter — Metas do mês (`/loja/metas`)

> **Chave por empresa:** `metas_da_loja` (nasce desligada; desligada, a rota dá 404, o item do menu some e a folha calcula como antes).
> **Permissões:** a vendedora vê a linha dela · `essentials.access_sales_target` ou administradora vê todas e grava a meta da loja.

## Mission

Mostrar quanto cada vendedora e cada loja vendeu no mês, quanto falta e quanto isso dá de comissão.

## Regras

- R1 Vendido é a venda finalizada menos o que foi devolvido no mês.
- R2 A venda é da vendedora escolhida nela; sem vendedora, aparece à parte e não conta na meta de ninguém.
- R3 A meta da vendedora é o começo da faixa mais alta dela; a comissão da tela é a mesma da folha.
- R4 Quanto falta por dia divide pelos dias que restam no mês, contando hoje.
- R5 A conta é toda do servidor (`App\Services\Loja\MetasDaLoja`).

## Goals — Features (faz)

- Vendido, % da meta, falta por dia, ticket médio, peças por venda, comissão e próxima faixa.
- Meta por loja e mês, gravada na linha da loja; zero apaga.
- Trocar de mês.

## Non-Goals — Features (NÃO faz)

- ❌ Cadastrar faixa de comissão (é em Metas de venda, no módulo de pessoas).
- ❌ Descontar folga e feriado dos dias que restam.
- ❌ Mostrar às vendedoras o número das colegas.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-227 a 230).
