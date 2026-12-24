---
page: /loja/distribuir-compra
component: resources/js/Pages/Loja/DistribuirCompra/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Compras
related_prototype: n/a — segue Loja/MinimoMaximo
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Dividir a compra (`/loja/distribuir-compra`)

> **Chave por empresa:** `distribuir_compra` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase.create`.

## Mission

A compra que chega no centro vai para as lojas certas, no tamanho certo, de uma vez.

## Regras

- R1 Só divide o que a compra trouxe e ainda está livre no lugar que a recebeu.
- R2 A soma das lojas nunca passa do que há; se passar, nada é gerado.
- R3 As transferências nascem pendentes, todas ou nenhuma.
- R4 A mesma compra não é dividida duas vezes: o que já foi desconta.

## Goals — Features (faz)

- Sugerir pela venda de cada loja em 60 dias ou completando o mínimo e máximo.
- Deixar a pessoa mudar cada célula e ver o que fica.

## Non-Goals — Features (NÃO faz)

- ❌ Mandar a mercadoria: concluir é na tela de transferências.
- ❌ Dividir compra que ainda não chegou.

## UX Targets

- Cabe em 1280px e no celular; tabela larga rola dentro dela, não a página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`, UC-VLOJ-330 a 333.
