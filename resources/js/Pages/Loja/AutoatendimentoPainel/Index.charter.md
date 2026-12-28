---
page: /loja/autoatendimento/painel
component: resources/js/Pages/Loja/AutoatendimentoPainel/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Painel do autoatendimento (`/loja/autoatendimento/painel`)

> **Chave por empresa:** `autoatendimento` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** atender, liberar, conferir e receber = `sell.create` ou `direct_sell.access`; ligar e desligar terminal = `business_settings.access`. Só as lojas da pessoa.

## Mission

Mostrar à atendente quem precisa dela agora, e ao caixa o pedido que o cliente montou.

## Regras

- R1 O código do terminal aparece uma vez, vale 15 minutos e um uso.
- R2 Peça só sai da compra do cliente com o "Liberar" daqui, e fica escrito quem liberou.
- R3 Pedido sorteado só é recebido depois de conferido; "diferente" cancela e pede o motivo.
- R4 Com o Pix confirmado no caixa ligado, o Pix daqui também espera o banco.
- R5 Diz se o cliente pediu CPF na nota, não diz qual.

## Goals — Features (faz)

- Chamadas, retiradas e pedidos esperando, atualizados a cada 5 segundos.
- Abrir o pedido pelo QR ou código e receber em dinheiro, cartão ou Pix.
- Ligar, mudar, trocar de aparelho e desligar terminal.

## Non-Goals — Features (NÃO faz)

- ❌ Venda a prazo: o cliente sem cadastro vai ao caixa comum.
- ❌ Mudar preço ou quantidade do pedido.

## UX Targets

- Cabe em 1280px e no celular da atendente sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-680 a 687).
