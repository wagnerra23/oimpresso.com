---
page: /loja/ajustes
component: resources/js/Pages/Loja/Ajustes/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Sells
related_prototype: n/a — segue Loja/ValePresente (lista + gaveta)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Ajuste e bainha (`/loja/ajustes`)

> **Chave por empresa:** `ajuste_de_peca` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** quem vende.

## Mission

Saber que peça está com a costureira, para quando, quanto custa, e quais já podem ser buscadas.

## Regras

- R1 A ordem nasce da peça de uma venda finalizada e não passa das unidades vendidas.
- R2 É a ordem do módulo Repair: quem tem o módulo vê a mesma lá, e ela não gera a venda automática da oficina.
- R3 Cobrado vira uma venda do serviço na entrega, uma vez só; cortesia não cobra.
- R4 O aviso ao cliente é texto para copiar ou abrir: nada é enviado.

## Goals — Features (faz)

- Mandar, marcar pronto, voltar para a costureira, entregar e imprimir o papel que vai na peça.
- Mostrar os atrasados primeiro.

## Non-Goals — Features (NÃO faz)

- ❌ Pagar a costureira.
- ❌ Cobrar sem um serviço cadastrado.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-358 a 362).
