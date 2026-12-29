---
page: /loja/entrada-xml
component: resources/js/Pages/Loja/EntradaXml/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Compras
related_prototype: prototipo-ui/cowork/Wagner/compras-entrada-xml-page.jsx
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Entrada pelo XML da nota (`/loja/entrada-xml`)

> **Chave por empresa:** `entrada_xml` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase.create` · peça nova: `product.create` · fornecedor novo: `supplier.create`.

## Mission

A nota do fornecedor vira compra sem ninguém digitar item por item, e sem entrar duas vezes.

## Regras

- R1 A soma das peças de cada linha é a quantidade da nota (vezes as peças da caixa, quando a nota conta caixas).
- R2 O total da compra é o total da nota: produtos, desconto, frete e as outras partes. Se não fecha, não entra.
- R3 Cada nota vira uma compra só; excluir a compra solta a nota. Número que já está em outra compra do fornecedor pede confirmação.
- R4 A peça sugerida vem com o motivo na tela (casada antes, mesmo código de barras, mesmo nome). Nada é casado escondido.
- R5 O código do fornecedor fica lembrado para a próxima nota.

## Goals — Features (faz)

- Enviar o XML e ver as notas que esperam, inclusive as que a SEFAZ entregou.
- Escolher a peça que existe ou cadastrar a nova, simples ou com grade.
- Abrir uma linha única por cor e tamanho, à mão ou pelo pack.
- Usar os vencimentos da nota nas contas a pagar.

## Non-Goals — Features (NÃO faz)

- ❌ Trocar CFOP, CST ou NCM do produto: é conversa com o contador.
- ❌ Pôr frete, seguro e outras despesas no custo da peça: entram no total da compra. O IPI e o ST entram no custo desde 2026-12-28 (UC-VLOJ-813), como na tela Nova compra.
- ❌ Manifestar a nota na SEFAZ.

## UX Targets

- Cabe em 1280px e no celular; tabela larga rola dentro dela, não a página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`, UC-VLOJ-300 a 306.
