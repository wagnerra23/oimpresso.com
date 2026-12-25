---
page: /loja/compra-da-funcionaria
component: resources/js/Pages/Loja/CompraDaFuncionaria/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Sells
related_prototype: n/a — segue Loja/ValePresente (lista + gaveta)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Compra da funcionária (`/loja/compra-da-funcionaria`)

> **Chave por empresa:** `compra_da_funcionaria` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** quem vende registra a compra · quem altera usuário define desconto e limite.

## Mission

Registrar a compra da funcionária com o desconto dela, dentro do limite, paga na hora ou descontada na folha.

## Regras

- R1 O preço vem do servidor: o menor entre o desconto dela e a promoção do dia. Os dois não somam.
- R2 O limite vale para o que vai para a folha: o que ela já deve mais a compra.
- R3 A folha do mês traz a linha "Compras na loja"; ao virar definitiva, quita as vendas da mais antiga para a mais nova. Em rascunho, nada é quitado.
- R4 O desconto na folha quita o título e não entra no caixa.

## Goals — Features (faz)

- Registrar a compra lendo a etiqueta.
- Definir desconto e limite, ligando a pessoa a um cadastro de cliente.

## Non-Goals — Features (NÃO faz)

- ❌ Dar o desconto dela na tela comum de venda.
- ❌ Conferir o teto legal de desconto em folha: é com o contador.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-363 a 367).
