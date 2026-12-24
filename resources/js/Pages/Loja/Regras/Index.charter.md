---
page: /loja/regras
component: resources/js/Pages/Loja/Regras/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue Loja/Metas (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Regras da loja (`/loja/regras`)

> **Chave por empresa:** nenhuma: é a tela que liga as chaves.
> **Permissões:** `business_settings.access`; o superadmin escolhe a empresa.

## Mission

Deixar o dono ligar e desligar as funções da loja sem pedir a ninguém, sabendo o que muda e quem mexeu.

## Regras

- R1 Regra desligada não muda nada na empresa.
- R2 A gravação é a do comando `loja:regras` (`RegrasDaLoja::definir`); não há segundo caminho.
- R3 Regra que é número só liga com o número dentro do limite; o prazo da condicional é opcional.
- R4 Chave que ninguém pôs num grupo aparece em "Outras".
- R5 Desfazer volta só a última mudança de cada regra.
- R6 Com trabalho aberto na função, desligar é recusado com a conta do que falta (`OQueSeguraAChave`); vale-presente com saldo é só aviso.

## Goals — Features (faz)

- Regras em grupos, com o que muda ao ligar e o que falta (cadastro ou outra regra).
- Histórico de quem ligou o quê e quando, também do comando.
- Desfazer a última mudança.

## Non-Goals — Features (NÃO faz)

- ❌ Ligar funções fora do grupo da loja (módulos e pacotes).
- ❌ Ligar em várias empresas de uma vez.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado da página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-450 a 454, 545 e 546).
