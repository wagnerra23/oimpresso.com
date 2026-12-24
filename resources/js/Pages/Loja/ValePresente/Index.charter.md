---
page: /loja/vales-presente
component: resources/js/Pages/Loja/ValePresente/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Sells
related_prototype: n/a — segue Discount/Loja (lista + gaveta)
tier: B
related_us: []
charter_version: 1
---

# Page Charter — Vale-presente (`/loja/vales-presente`)

> **Chave por empresa:** `vale_presente` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** quem vende, vende vale · quem pode excluir venda, cancela.
> **Do contador, em aberto:** conta do passivo, momento da nota e o que fazer com o saldo vencido.

## Mission

Vender um valor para presente, saber quanto a loja ainda deve e consultar o saldo de um código.

## Regras

- R1 Vender o vale não é venda: não entra em faturamento, meta nem estoque. Vira venda quando é usado.
- R2 O código é sorteado e só aparece inteiro logo depois de vender e no papel; a lista mostra o final.
- R3 O saldo é a soma do extrato; o mesmo saldo não paga duas vendas.
- R4 Cancelar devolve só o que sobrou.
- R5 O dinheiro do vale não está no fechamento do caixa: a tela diz isso e mostra o recebido hoje por forma.

## Goals — Features (faz)

- Vender, imprimir (80 mm e A4), consultar saldo, buscar, abrir o extrato e cancelar.
- Mostrar o que a loja deve em vales e o que venceu sem uso.

## Non-Goals — Features (NÃO faz)

- ❌ Recarregar um vale já vendido.
- ❌ Lançar o vale na contabilidade.
- ❌ Mandar o código para alguém: a pessoa imprime e entrega.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-220 a 226).
