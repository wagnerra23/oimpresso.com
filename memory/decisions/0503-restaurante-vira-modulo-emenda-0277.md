---
slug: 0503-restaurante-vira-modulo-emenda-0277
number: 503
title: "Restaurante vira módulo liberado por pacote (emenda da ADR 0277 §4, que mandava erradicar)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-17"
module: null
quarter: 2026-Q4
tags: [restaurante, modulo, pacote, blade, migracao]
supersedes: []
supersedes_partially:
  - "0277-rota-migracao-blade-ondas-completude"
superseded_by: []
related:
  - "0277-rota-migracao-blade-ondas-completude"
  - "0093-multi-tenant-isolation-tier-0"
  - "0501-jana-modulo-nucleo-todo-modulo-se-conecta"
  - "0358-doutrina-de-teste-tenant-98-supersede-0101"
pii: false
review_triggers:
  - "Uma empresa real passar a usar cozinha, pedidos, mesas, modificadores ou reservas"
  - "Alguém propor apagar as tabelas do restaurante (res_tables, bookings, colunas res_* das vendas)"
---

# ADR 0503 — Restaurante vira módulo liberado por pacote

## Contexto

A [ADR 0277](0277-rota-migracao-blade-ondas-completude.md) §4 mandou **erradicar** o Restaurante (mesas,
modificadores, cozinha, pedidos e reservas): herança do UltimatePOS fora do domínio. Em 2026-12-17 uma
sessão mediu o uso em produção (90 dias, só contagem) e achou zero em todas as empresas, e abriu um PR que
apagava as duas versões de cada tela (Blade e React).

Antes do merge o [W] mudou a decisão, textual: *"restaurante eu gostaria de deixar como um modulo"*. O PR
de deleção ficou em rascunho e foi fechado.

## Decisão

1. **O Restaurante é `Modules/Restaurante`**, criado pelo RUNBOOK de módulo novo e conectado à Jana
   ([ADR 0501](0501-jana-modulo-nucleo-todo-modulo-se-conecta.md)).
2. **Liberação por empresa só pela Camada 1:** pacote `restaurante_module` no superadmin + permissão
   `restaurante.access` do papel (`RestauranteAcesso`). Zero `if` de `business_id` no código. As chaves de
   "Recursos do negócio" (`kitchen`, `tables`, `modifiers`, `booking`, `service_staff`) continuam valendo
   por cima, tela a tela, e continuam lidas pelo PDV e pelos relatórios do núcleo.
3. **As 5 telas React e os controllers delas mudam para o módulo com as URLs de hoje** (`/modules/kitchen`,
   `/modules/orders`, `/modules/tables`, `/modules/modifiers`, `/bookings`). Os endpoints que o PDV usa
   (`/modules/data/*`, modificadores do produto) ficam no núcleo.
4. **As Blades dessas 5 telas saem**; a versão React é a única.
5. **Tabelas e dados não mudam.** Apagar tabela seria outra decisão.

Ordem: esqueleto do módulo → mover telas → apagar Blades, um PR cada.

## Consequências

- O §4 da ADR 0277 deixa de valer só para o Restaurante; o resto da 0277 segue como está.
- Empresas que hoje têm as chaves de restaurante ligadas (medidas na sessão: 1, 2, 5 e 43; a 4 só com a de
  atendente) perdem as telas do Restaurante quando elas forem para trás do pacote, até o superadmin
  incluir `restaurante_module` no pacote delas. Nenhuma usou as telas em 90 dias.

## Alternativas rejeitadas

- **Erradicar (ADR 0277 §4)** — revogada pelo [W] em 2026-12-17.
- **Manter as telas no núcleo atrás das chaves de "Recursos do negócio"** — o [W] pediu módulo; e a chave do
  núcleo não é vendável por pacote.
