---
page: /loja/campanhas
component: resources/js/Pages/Loja/Campanhas/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Clientes para chamar (`/loja/campanhas`)

> **Chave por empresa:** `campanhas_da_loja` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `customer.view` ou `customer.view_own`; criar e excluir pedem `customer.update`.

## Mission

Dizer quem chamar hoje, por quê, com a mensagem pronta, e montar campanhas por segmento.

## Regras

- R1 Nada é enviado: a pessoa manda uma a uma e marca "Já chamei".
- R2 Quem recusou mensagem nunca entra; quem não respondeu só entra a pedido, e a tela diz quantas são.
- R3 Quem foi chamada sai da lista do dia por 30 dias.
- R4 A lista da campanha é refeita a cada abertura.
- R5 A conta é toda do servidor (`App\Services\Loja\CampanhasDaLoja`).

## Goals — Features (faz)

- Lista do dia: aniversário, peça nova no tamanho, crédito parado e quem sumiu.
- Segmento por tempo, valor, tamanho, categoria, coleção e loja.
- Quantas entram antes de gravar.

## Non-Goals — Features (NÃO faz)

- ❌ Envio automático ou em massa.
- ❌ Texto escrito por IA paga.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-520 a 526).
