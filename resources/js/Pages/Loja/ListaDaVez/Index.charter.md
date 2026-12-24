---
page: /loja/lista-da-vez
component: resources/js/Pages/Loja/ListaDaVez/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Sells
related_prototype: n/a — segue Loja/ValePresente (lista + gaveta)
tier: B
related_us: [US-VEST-033, US-VEST-027]
charter_version: 1
---

# Page Charter — Lista da vez (`/loja/lista-da-vez`)

> **Chave por empresa:** `lista_da_vez` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** quem vende (`sell.create`) mexe na fila das lojas dela · `essentials.access_sales_target` ou administradora vê o resultado do período.

## Mission

Dizer de quem é a vez no balcão e descobrir por que a cliente saiu sem comprar.

## Regras

- R1 A primeira da fila atende; quem termina vai para o fim.
- R2 Se a cliente pediu outra vendedora, essa atende e não perde o lugar.
- R3 Todo atendimento termina com uma venda ou com um motivo.
- R4 Uma venda entra em um atendimento só, e tem de ser de hoje e desta loja.
- R5 A fila é do dia e da loja; no dia seguinte começa vazia.
- R6 O computador do balcão é um só: quem vende mexe na fila de todas, e fica gravado quem mexeu.

## Goals — Features (faz)

- Entrar, atender, pausar, voltar, sair e terminar.
- Anotar a peça e o tamanho que faltou, se a pessoa quiser.
- Conversão geral e por vendedora, motivos e peças que faltaram, por período.

## Non-Goals — Features (NÃO faz)

- ❌ Contar quem entrou na loja sem ser atendida.
- ❌ Mudar venda, comissão, preço ou estoque.
- ❌ Obrigar o uso da fila para vender.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado. Botões com alvo de toque, para usar no celular ou no tablet do balcão.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-231 a 234).
