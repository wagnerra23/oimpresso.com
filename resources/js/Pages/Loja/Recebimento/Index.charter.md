---
page: /loja/receber-transferencias
component: resources/js/Pages/Loja/Recebimento/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Receber transferência (`/loja/receber-transferencias`)

> **Chave por empresa:** `receber_conferindo` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase.update`, e só quem usa a loja de destino.

## Mission

Contar o que chegou de outra loja e dar destino ao que faltou.

## Regras

- R1 Entra no estoque só o que foi contado; a falta fica fora das duas lojas até a decisão.
- R2 Peça sem contar, ou contada acima do enviado, não deixa receber.
- R3 Quem dá destino à falta é a gerente: voltou, se perdeu (com motivo) ou apareceu.
- R4 A conta é toda do servidor (`App\Services\Loja\RecebimentoDaTransferencia`).

## Goals — Features (faz)

- Transferências a caminho das lojas da pessoa.
- Contagem por tamanho, com "Contei e chegou tudo".
- Faltas com origem, destino, quem decidiu e quando.
- Com `transferencia_com_nota`, a nota que acompanha as peças e se a contagem confere com ela.

## Non-Goals — Features (NÃO faz)

- ❌ Criar ou enviar transferência.
- ❌ Receber por leitor de código (digita-se a quantidade).

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-400 a 403).
