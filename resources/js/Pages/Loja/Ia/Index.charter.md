---
page: /loja/ia
component: resources/js/Pages/Loja/Ia/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue Loja/Metas (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Ajuda da IA (`/loja/ia`)

> **Chave por empresa:** `texto_da_peca_com_ia`, `compra_pela_foto` e `resposta_sugerida`, uma por aba (nascem desligadas; todas desligadas, a rota dá 404). O cadastro de peça usa `peca_pela_foto`.
> **Permissões:** descrição: `product.create` ou `product.update` (gravar pede `product.update`) · compra: `purchase.create` · resposta: `sell.create`.

## Mission

Adiantar o que a loja digita todo dia, com a pessoa conferindo antes de gravar ou mandar.

## Regras

- R1 A IA paga só é chamada por `App\Services\Loja\Ia\IaDaLoja`, atrás do limite de IA da empresa; no limite, ou sem limite, o botão apaga e o servidor recusa.
- R2 Nada é enviado a cliente e nada é gravado sem a pessoa apertar.
- R3 Vai para a IA o cadastro da peça, a foto e a pergunta; da cliente não vai nome nem ficha, e a pergunta sai sem CPF, telefone, e-mail e CEP.
- R4 A compra nasce pendente: não mexe no estoque até alguém receber. A linha só vem casada quando sobra uma peça só.
- R5 Empresa que guarda dado de saúde não usa.
- R6 Nota com número que já está em outra compra do fornecedor só entra com a confirmação da pessoa; sem número, o clique repetido grava uma vez só.

## Goals — Features (faz)

- Descrição e legenda a partir da foto e do cadastro.
- Compra pendente a partir da foto da nota ou do pedido.
- Resposta sugerida com o que tem e o que acabou.

## Non-Goals — Features (NÃO faz)

- ❌ Publicar em rede social.
- ❌ Responder a cliente sozinha.
- ❌ Criar peça nova a partir da nota (a linha sem peça é escolhida ou retirada).

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado da página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-455 a 459).
