---
page: /loja/pedidos
component: resources/js/Pages/Loja/Pedidos/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Sells
related_prototype: n/a — segue Loja/ValePresente (lista + gaveta)
tier: B
related_us: [US-VEST-033, US-VEST-030]
charter_version: 1
---

# Page Charter — Reservas e pedidos (`/loja/pedidos`)

> **Chave por empresa:** `reserva_com_sinal` (balcão) e `pedido_online` (WhatsApp, Instagram, catálogo) (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** quem vende reserva, separa, conclui e cancela deixando o sinal de crédito · quem pode excluir venda devolve ou retém o sinal e desfaz a venda.

## Mission

Guardar a peça para um cliente, com sinal e prazo, e levar o pedido da conversa até a entrega.

## Regras

- R1 A peça reservada sai do saldo de venda na hora; volta ao cancelar ou vencer.
- R2 O sinal entra no saldo do cliente e a venda o consome: nunca vira venda antes da retirada.
- R3 Ao cancelar, a loja escolhe: fica de crédito, devolve ou retém. Vencida sozinha, fica de crédito até alguém decidir.
- R6 O sinal em dinheiro passa pelo turno aberto de quem recebeu ou devolveu; o retido vira receita do dia, uma vez só.
- R4 O mesmo envio repetido não reserva nem cobra o sinal duas vezes.
- R5 Mensagem ao cliente é texto para copiar ou abrir: nada é enviado.
- R7 O link da vendedora leva só um código sorteado: a página pública não recebe nome nem número dela. Trocado ou desligado, o antigo para de valer (UC-VLOJ-560 e 561).

## Goals — Features (faz)

- Reservar com sinal, separar, concluir, entregar, cancelar, desfazer e imprimir o comprovante (80 mm e A4).
- Achar as peças pelos códigos da mensagem colada e cadastrar o cliente só com nome e celular.
- Link do catálogo de cada vendedora: a gerente cuida de todos, a vendedora só do dela.

## Non-Goals — Features (NÃO faz)

- ❌ Concluir só parte da reserva.
- ❌ Abrir turno de caixa: o sinal recebido sem turno aberto fica fora do fechamento, e a tela mostra quanto foi.
- ❌ Enviar mensagem.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-350 a 357).
