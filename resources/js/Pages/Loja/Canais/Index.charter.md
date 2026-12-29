---
page: /loja/canais
component: resources/js/Pages/Loja/Canais/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Estoque na internet (`/loja/canais`)

> **Chave por empresa:** `estoque_de_seguranca` e `saldo_no_mercado_livre` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `business_settings.access`.

## Mission

Escolher quanto do estoque a loja virtual e o marketplace podem vender.

## Regras

- R1 O canal vê o saldo menos as guardadas e as reservadas, tamanho por tamanho, e nunca negativo.
- R2 No anúncio do Mercado Livre só a quantidade muda.
- R3 Anúncio do Full, de outro vendedor ou sem SKU não é tocado.
- R4 A conta é toda do servidor (`App\Services\Loja\SaldoDoCanal`).

## Goals — Features (faz)

- Peças a guardar por canal e soma das lojas.
- Ligar anúncio a produto, enviar agora e desligar.

## Non-Goals — Features (NÃO faz)

- ❌ Criar anúncio.
- ❌ Mudar preço no canal.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-435 a 439).
