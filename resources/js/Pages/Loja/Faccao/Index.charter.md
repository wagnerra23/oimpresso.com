---
page: /loja/faccao
component: resources/js/Pages/Loja/Faccao/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Confecção e facção (`/loja/faccao`)

> **Chave por empresa:** `faccao` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `manufacturing.access_production` (custo do tecido: `view_purchase_price`).

## Mission

Acompanhar a peça própria da ordem de corte até voltar da facção, com o tecido, a perda e a mão de obra certos.

## Regras

- R1 Em rascunho nada muda no estoque; mandar para a facção tira o tecido do saldo, pelo lote.
- R2 Cada retorno dá entrada só nas peças boas; o tecido da perdida pesa no custo delas.
- R3 A mão de obra vira uma conta a pagar por retorno, só das peças boas, e o reenvio não repete.
- R4 A ficha técnica é a da Fabricação, uma por tamanho. Sem ela, só quando a pessoa marca: o tecido não sai do estoque, e o custo da peça é a mão de obra, que não pode ser zero (UC-VLOJ-755 e 756).
- R5 Com tecido na facção, a chave não desliga.
- R6 As contas gravadas são do servidor (`App\Services\Loja\FaccaoDaLoja`).

## Goals — Features (faz)

- Ordem com a grade inteira de uma vez.
- Quanto de cada material vai, com o que há em estoque, e corrigir quando o corte gastou diferente.
- Retorno em partes, com perda por tamanho e a conta antes de gravar.
- Cancelar enquanto nada voltou: o tecido volta para o mesmo lote.

## Non-Goals — Features (NÃO faz)

- ❌ Nota fiscal da remessa: depende do contador.
- ❌ Desfazer um retorno já gravado.
- ❌ Sobra de tecido devolvida pela facção.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-572 a 576).
