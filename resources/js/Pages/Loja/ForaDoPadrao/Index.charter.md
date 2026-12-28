---
page: /loja/fora-do-padrao
component: resources/js/Pages/Loja/ForaDoPadrao/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Fora do padrão (`/loja/fora-do-padrao`)

> **Chave por empresa:** `fora_do_padrao` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `sales_representative.view`; só as lojas da pessoa.

## Mission

Mostrar desconto, cancelamento e devolução muito acima do normal.

## Regras

- R1 Compara com o resto da rede e com o período anterior da própria pessoa.
- R2 Só avisa com 3 casos ou mais.
- R3 Campanha, cupom e promoção não contam como desconto da vendedora.
- R4 É pista para conversar, não prova.
- R5 A conta é toda do servidor (`App\Services\Loja\ForaDoPadrao`).

## Goals — Features (faz)

- Alertas em frase, com as duas contas.
- Vendas de cada caso, da maior para a menor.
- Quantas vezes o normal dispara o aviso.

## Non-Goals — Features (NÃO faz)

- ❌ Bloquear venda.
- ❌ Mostrar o painel à vendedora.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-430 a 432).
