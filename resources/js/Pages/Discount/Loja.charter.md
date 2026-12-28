---
page: /descontos/loja
component: resources/js/Pages/Discount/Loja.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Sells
related_prototype: n/a — segue Discount/Index (lista + gaveta)
tier: B
related_us: [US-SELL-076]
charter_version: 1
---

# Page Charter — Leve e pague e cupons (`/descontos/loja`)

> **Chaves por empresa:** `leve_pague` e `cupom` (nascem desligadas; com as duas desligadas a rota dá 404 e o item do menu some).
> **Permissões:** `discount.view` vê · `discount.manage` grava.

## Mission

Cadastrar os descontos que são da loja, e não da vendedora: a campanha "leve 3, pague 2" e o cupom por código.

## Regras

- R1 A cada N peças do grupo, N − M saem de graça: as mais baratas entre as que estão na venda.
- R2 O que foi pago se reparte entre todas as peças do grupo, na proporção do preço. É esse valor que a troca credita.
- R3 Campanha não soma com a promoção da mesma peça (`promocao_no_caixa`): vale o que dá a conta menor.
- R4 Cupom incide sobre os itens. Sem "soma com promoção", a cliente fica com o maior dos dois.
- R5 O uso do cupom é gasto ao salvar a venda e volta quando ela é cancelada ou excluída.
- R6 Campanha e cupom não se apagam, só desligam: as vendas apontam para eles.
- R7 Quem só vê encontra os botões desabilitados com o motivo.

## Goals — Features (faz)

- Lista de campanhas e de cupons com período, loja, situação, vendas e desconto dado.
- Criar, editar, ligar e desligar pela gaveta; erro do servidor no campo certo.
- Peças por categoria (a subcategoria conta), marca ou peças escolhidas.

## Non-Goals — Features (NÃO faz)

- ❌ Calcular desconto na tela: a conta é do servidor (`App\Services\Loja\DescontosDaLoja`).
- ❌ Aplicar em edição de venda já gravada, na Venda V3, na API ou na venda sem internet.
- ❌ Cupom por cliente ou por primeira compra.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Loja.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-200 a 214).
