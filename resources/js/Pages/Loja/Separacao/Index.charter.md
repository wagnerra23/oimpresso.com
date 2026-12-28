---
page: /loja/separacao
component: resources/js/Pages/Loja/Separacao/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Separação (`/loja/separacao`)

> **Chave por empresa:** `peca_de_outra_loja` e `pedido_do_site_na_loja` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `sell.create` ou `direct_sell.access`.

## Mission

Separar e entregar as peças vendidas por outra loja ou pelo site.

## Regras

- R1 O saldo sai da loja onde a peça está.
- R2 Pedido do site só vai para loja que tem todas as peças; a sugerida é a que tem mais saldo.
- R3 Peça devolvida pela cliente não pode ser entregue.
- R4 "Avisar pelo WhatsApp" abre a conversa; nada é enviado sozinho.
- R5 A conta é toda do servidor (`App\Services\Loja\SeparacaoDaLoja`).

## Goals — Features (faz)

- Fila por situação: separar, pronta, entregue.
- Reservar em outra loja e vender a reserva.
- "Não achei a peça" e trocar a loja.

## Non-Goals — Features (NÃO faz)

- ❌ Mudar a situação do pedido no próprio site.
- ❌ Calcular frete.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-408 a 419).
