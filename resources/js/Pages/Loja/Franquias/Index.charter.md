---
page: /loja/franquias
component: resources/js/Pages/Loja/Franquias/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Franquias (`/loja/franquias`)

> **Chave por empresa:** `franquia` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** a rede = `business_settings.access` com todas as lojas; o franqueado = quem tem todas as lojas dele, com `purchase_n_sell_report.view` para a conta do mês e `purchase.create` para pedir.

## Mission

Cobrar de cada franqueado o que o contrato diz, com a conta aberta para os dois lados, e atender o pedido de mercadoria dele.

## Regras

- R1 Base = vendas finalizadas menos devoluções do mês, das lojas dele e do relatório da loja de fora. Nunca menos que zero.
- R2 Royalties = o maior entre o percentual e o mínimo; o mínimo é proporcional no mês em que o contrato começa ou acaba. O fundo não tem mínimo.
- R3 Fechar congela a conta e lança uma cobrança só; desfazer cancela a cobrança, e só enquanto ninguém pagou.
- R4 Venda que muda depois do fechamento não muda a cobrança: a tela diz a diferença.
- R5 O franqueado não vê outro franqueado, nem custo e saldo da rede.
- R6 A rede aprova e separa no máximo o que foi pedido; mandar vira transferência (loja do sistema) ou venda a prazo (loja de fora).

## Goals — Features (faz)

- Contrato por franqueado, com lojas, percentuais, mínimo, vencimento e tabela de preço.
- Relatório da loja de fora digitado ou por arquivo.
- Pedido pela grade, aprovação, separação e envio.

## Non-Goals — Features (NÃO faz)

- ❌ Nota de serviço dos royalties: a cobrança sai, a nota é com a contabilidade.
- ❌ Taxa de franquia inicial e prestação de contas do fundo.
- ❌ Ligar duas empresas do sistema: a loja do franqueado é uma loja desta empresa, ou é de fora.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-688 a 697).
