---
page: /loja/repasses
component: resources/js/Pages/Loja/Repasses/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Repasse do marketplace (`/loja/repasses`)

> **Chave por empresa:** `repasse_do_marketplace` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase_n_sell_report.view` ou `business_settings.access`.

## Mission

Conferir, pelo extrato que o canal deixa baixar, o que ele pagou, o que não pagou e o que cobrou diferente.

## Regras

- R1 Só confere: nada aqui cria venda, recebimento ou lançamento no Financeiro.
- R2 As colunas do extrato são apontadas pela pessoa e ficam guardadas por canal.
- R3 A mesma linha enviada de novo não entra outra vez; coluna errada se desfaz tirando o extrato inteiro.
- R4 Um pedido pode ter várias linhas (pagamento e estorno): vale a soma.
- R5 As contas gravadas são do servidor (`App\Services\Loja\RepasseDoMarketplace`).

## Goals — Features (faz)

- Importar CSV ou Excel em dois passos, com a sugestão das colunas.
- Situação de cada pedido em uma frase: não pago, comissão diferente, valor diferente, devolvido, no prazo ou pago certo.
- O que está no extrato e não está no sistema.
- O combinado com o canal: comissão, valor fixo e prazo.

## Non-Goals — Features (NÃO faz)

- ❌ Dar baixa ou lançar o repasse no Financeiro.
- ❌ Buscar o extrato pela API do canal.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-562 a 565).
