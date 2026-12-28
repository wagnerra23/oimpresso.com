---
page: /loja/tendencias
component: resources/js/Pages/Loja/Tendencias/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Tendências pelas fotos (`/loja/tendencias`)

> **Chave por empresa:** `tendencia_por_foto` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase.create`. Conta no limite de IA da empresa.

## Mission

Mostrar à compradora o que se repete nas fotos que ela separou, e se a loja já tem, vende ou não tem.

## Regras

- R1 Nada é buscado em rede social: só entra a foto que a pessoa envia.
- R2 A IA descreve só as roupas, com palavras de uma lista fechada. O que vier fora dela é descartado e não é guardado.
- R3 Cada foto é uma resposta da IA, lida uma vez; a tela diz quantas vai gastar antes de ler.
- R4 Tendência é a mesma combinação em duas fotos ou mais, com as fotos que a sustentam ao lado.
- R5 Foto no disco privado, sem os dados do aparelho, vista só pela empresa e apagada depois de 90 dias.
- R6 O cruzamento é conta do servidor, sem IA (`App\Services\Loja\TendenciasNaLoja`).

## Goals — Features (faz)

- Enviar até 20 fotos, ler, tirar foto e excluir a leitura.
- Dizer se falta, acabou, vende bem, tem ou está parado.
- Levar à verba da coleção ou à previsão da categoria.

## Non-Goals — Features (NÃO faz)

- ❌ Entrar em rede social ou seguir perfil.
- ❌ Prever o que vai vender: diz o que se repete nas suas fotos, e só.
- ❌ Reconhecer a peça parecida pela foto do cadastro: compara o texto.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-698 a 706).
