---
page: /loja/alcada-da-compra
component: resources/js/Pages/Loja/AlcadaDaCompra/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Compras
related_prototype: n/a — segue Loja/ValePresente
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Alçada da compra (`/loja/alcada-da-compra`)

> **Chave por empresa:** `alcada_na_compra` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `business_settings.access` define · `compras.alcada.gerente` e `compras.alcada.diretoria` aprovam.

## Mission

Pedido de compra caro só anda depois que alguém com alçada aprova.

## Regras

- R1 Até o limite de quem compra, o pedido passa direto; dali até o do gerente, o gerente aprova; acima, só a diretoria.
- R2 O limite do gerente não pode ser menor que o de quem compra.
- R3 Não dá para ligar sem ninguém que aprove acima do gerente.
- R4 Recusar pede motivo, e o pedido recusado não é recebido.

## Goals — Features (faz)

- Definir os limites e ver quem aprova em cada nível.
- Aprovar e recusar os pedidos que esperam.

## Non-Goals — Features (NÃO faz)

- ❌ Barrar compra lançada direto, sem pedido: a alçada é do pedido de compra (decisão de 26/10/2026).
- ❌ Dar permissão a alguém: isso é em Usuários › Papéis.

## UX Targets

- Cabe em 1280px e no celular; tabela larga rola dentro dela, não a página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`, UC-VLOJ-320 a 322.
