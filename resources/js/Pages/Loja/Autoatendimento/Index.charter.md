---
page: /loja/autoatendimento
component: resources/js/Pages/Loja/Autoatendimento/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Vestuario
related_prototype: n/a — tela cheia de terminal, com os componentes da casa em tamanho de toque
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Autoatendimento (`/loja/autoatendimento`)

> **Chave por empresa:** `autoatendimento` (nasce desligada; desligada, nenhum terminal liga e o que estava ligado para).
> **Permissões:** nenhuma pessoa entra aqui. O aparelho se identifica pelo código que a gerente digitou nele.

## Mission

Deixar o cliente passar as próprias peças e pagar sem fila, sem abrir o sistema para ninguém.

## Regras

- R1 O terminal só alcança as rotas dele, na loja dele. Se alguém entrar no sistema neste aparelho, a sessão cai.
- R2 Preço, promoção e total são do servidor. O terminal manda só o código da peça.
- R3 Peça lida só sai da sacola com a atendente liberando da tela dela.
- R4 CPF é opcional, vai só para a venda e nunca volta para a tela. Nome de cliente nunca aparece.
- R5 Parado, a tela avisa e limpa para o próximo. O pedido fechado continua valendo no caixa até o prazo.
- R6 "Pago" só aparece quando o banco confirmou o Pix ou o caixa recebeu.

## Goals — Features (faz)

- Ler a etiqueta (leitor ou digitando), com preço, promoção e total.
- Sacola e CPF na nota, opcionais.
- Pix no terminal, ou código e QR para o caixa.
- Chamar a atendente em qualquer passo.

## Non-Goals — Features (NÃO faz)

- ❌ Dinheiro e cartão no terminal.
- ❌ Tirar o alarme da peça: a tela manda chamar a atendente depois de pago.
- ❌ Emitir nota: ela sai da venda, pelo caminho de sempre.

## UX Targets

- Botões de toque com 48 px ou mais; funciona em pé, em 1280 px e em tablet deitado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-680 a 687).
