---
page: /vendas/troca-de-presente
component: resources/js/Pages/SellReturn/Presente.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Sells
related_prototype: n/a — segue o fluxo de três passos da devolução
tier: B
related_us: [US-VEST-033, US-VEST-021]
charter_version: 1
---

# Page Charter — Troca de presente (`/vendas/troca-de-presente`)

> **Chave por empresa:** `cupom_de_presente` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** as da devolução de venda.

## Mission

Trocar a peça que alguém ganhou, sem contar quem comprou nem quanto custou.

## Regras

- R1 A tela nunca mostra comprador, preço da peça nem total da venda: o servidor não manda.
- R2 O vale vai para quem trouxe a peça, pelo valor que foi pago por ela, e nunca para o Cliente padrão.
- R3 Não volta mais do que foi comprado; o prazo de troca é o da empresa, e fora dele só a administradora.
- R4 Número de venda repetido pede o código de barras do cupom.

## Goals — Features (faz)

- Ler o código do cupom ou digitar o número da venda.
- Escolher a peça e a quantidade, ver o crédito e dizer quem trouxe.
- Dizer o valor do vale ao fim.

## Non-Goals — Features (NÃO faz)

- ❌ Devolver em dinheiro.
- ❌ Mostrar o motivo com dados da compra quando recusa.
- ❌ Trocar pela peça nova: a compra é feita na venda, com o vale.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Presente.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-215 a 219).
