---
page: /loja/salao
component: resources/js/Pages/Loja/Salao/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Repor o salão (`/loja/salao`)

> **Chave por empresa:** `reposicao_do_salao` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `sell.create`.

## Mission

Mostrar o tamanho que está no depósito da loja e falta no salão.

## Regras

- R1 Nada aqui muda estoque: o saldo da loja continua um só.
- R2 A venda sai do salão sozinha.
- R3 Quantas expor de cada tamanho é o número da chave, ou o da própria peça.
- R4 A conta é toda do servidor (`App\Services\Loja\ReposicaoDoSalao`).

## Goals — Features (faz)

- Lista do que levar, primeiro o que não tem nenhuma exposta.
- "Levei" num toque e contagem do salão.

## Non-Goals — Features (NÃO faz)

- ❌ Separar saldo de depósito e salão no estoque.
- ❌ Endereço de prateleira.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-445 a 447).
