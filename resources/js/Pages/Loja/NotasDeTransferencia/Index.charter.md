---
page: /loja/notas-de-transferencia
component: resources/js/Pages/Loja/NotasDeTransferencia/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Notas de transferência (`/loja/notas-de-transferencia`)

> **Chave por empresa:** `transferencia_com_nota` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** ver com `purchase.view`, `purchase.create` ou `purchase.update`; preparar com `purchase.create`; o valor só para `view_purchase_price`. Só as lojas da pessoa.

## Mission

Toda peça que vai para uma loja de outro CNPJ da mesma empresa sai com a nota de transferência pronta para conferir e transmitir.

## Regras

- R1 Mesmo CNPJ: sem nota. Mesma raiz, CNPJ diferente: transferência (5.152 ou 6.152), pelo custo. Raiz diferente: não é transferência, e a tela diz por quê.
- R2 Uma nota por envio. O rascunho acompanha a edição e some se a transferência volta para pendente ou é excluída.
- R3 Com a nota transmitida, a transferência não muda, não volta e não some, até a nota ser cancelada.
- R4 Quem recebe confere com a nota. A diferença fica escrita; a nota não muda sozinha.
- R5 Nada é transmitido daqui.

## Goals — Features (faz)

- Lista das transferências entre CNPJs no período, com a nota, o que falta completar e o resultado da conferência.
- "Preparar nota" para a que saiu antes da chave ou estava com cadastro incompleto.

## Non-Goals — Features (NÃO faz)

- ❌ Transmitir (é em Fiscal › Notas a transmitir).
- ❌ Nota de venda entre empresas de raiz diferente.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-660 a 667).
- Fontes fiscais: comentário de `Modules\NfeBrasil\Services\Rascunho\MontadorDeRascunho`.
