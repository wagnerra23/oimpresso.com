---
page: /loja/remarcacao-programada
component: resources/js/Pages/Loja/RemarcacaoProgramada/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue Loja/Metas (cartões e lista)
tier: B
related_us: [US-VEST-033, US-VEST-032]
charter_version: 1
---

# Page Charter — Remarcação programada (`/loja/remarcacao-programada`)

> **Chave por empresa:** `remarcacao_programada` (nasce desligada; desligada, 404, e o que estava agendado não roda).
> **Permissões:** `vestuario.remarcacao.aplicar`, a mesma de remarcar preço.

## Mission

Apontar a peça parada e deixar a remarcação pronta para a pessoa aprovar, com dia marcado.

## Regras

- R1 As faixas são da loja: dias desde a última entrada, quanto vendeu do que tinha e o desconto. Sem faixa, nada é sugerido.
- R2 Vale a faixa de maior desconto que a peça alcança.
- R3 O desconto é sobre o preço cheio, nunca sobre o já remarcado.
- R4 Nada muda sem aprovação; o preço aprovado é guardado, e o tamanho cujo preço mudou depois é pulado.
- R5 A mudança é um lote da Remarcação: guarda o preço de antes e dá para reverter.
- R6 Aprovação com mais de 3 dias de atraso não roda.

## Goals — Features (faz)

- Cadastro das faixas.
- Sugestão com dias, giro, preço de agora e novo.
- Aprovar para hoje ou para um dia, e cancelar antes.

## Non-Goals — Features (NÃO faz)

- ❌ Mudar preço por loja (o preço é da empresa).
- ❌ Trocar etiqueta (é na Remarcação).
- ❌ Voltar o preço sozinho numa data.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado da página.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-470 a 473).
