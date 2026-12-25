---
page: /loja/fechamento
component: resources/js/Pages/Loja/Fechamento/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Fechamento do dia (`/loja/fechamento`)

> **Chave por empresa:** `fechamento_da_rede` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `close_cash_register`; cada pessoa vê as próprias lojas.

## Mission

Ver o dia de todas as lojas numa tela e dizer quem conferiu.

## Regras

- R1 Fechar com pendência pede o motivo.
- R2 Venda lançada depois do fechamento aparece como "Mudou depois de fechada".
- R3 O fechamento não trava venda nem caixa: é conferência.
- R4 A conta é toda do servidor (`App\Services\Loja\FechamentoDaRede`).

## Goals — Features (faz)

- Vendido e recebido por loja.
- Pendências de caixa, transferência e venda sem receber, com o caminho para resolver.

## Non-Goals — Features (NÃO faz)

- ❌ Fechar o caixa (é na tela do caixa).
- ❌ Impedir lançamento em dia fechado.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-420 a 422).
