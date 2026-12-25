---
page: /loja/consignados
component: resources/js/Pages/Loja/Consignado/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Compras
related_prototype: n/a — segue Loja/ValePresente e Sells/Consignacao
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Consignado do fornecedor (`/loja/consignados`)

> **Chave por empresa:** `consignado_do_fornecedor` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase.create` · devolver: `purchase.update`.

## Mission

Ter a mercadoria na loja sem dever por ela: paga só o que vendeu e devolve o resto.

## Regras

- R1 A entrada soma no estoque e não gera conta a pagar.
- R2 O vendido vem do lote de cada venda, já sem o que a cliente devolveu.
- R3 O mesmo vendido não é pago duas vezes.
- R4 Peça que saiu sem venda (outra loja, perda) aparece à parte e só é paga se a pessoa somar.
- R5 Devolver tira do estoque e não gera crédito.

## Goals — Features (faz)

- Receber, acertar, devolver e ver os acertos feitos.
- Lançar o acerto nas contas a pagar em nome do fornecedor.

## Non-Goals — Features (NÃO faz)

- ❌ Emitir a nota de remessa, de devolução ou de venda à ordem: depende do contador.
- ❌ Seguir a peça depois que ela vai para outra loja: aparece em "Saiu sem venda".

## UX Targets

- Cabe em 1280px e no celular; tabela larga rola dentro dela, não a página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`, UC-VLOJ-325 a 329.
