---
last_validated: "2026-12-12"
slug: runbook-messages
title: "RUNBOOK — /essentials/messages (Mensagens)"
type: runbook
module: Essentials
page: /essentials/messages
component: resources/js/Pages/Essentials/Messages/Index.tsx
status: rascunho
updated_at: 2026-12-12
version: 0.1
owner: W
---

# RUNBOOK — /essentials/messages (Mensagens)

> **F1 PLAN do MWART** ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) para tela(s) que
> **já estão em React**. Criado no lote de usabilidade do Essentials (2026-12-12, alvo screen-grade 98): o hook
> `block-mwart-violation` exige RUNBOOK antes de qualquer edição, e esta área não tinha.
> Telas: `Essentials/Messages/Index`.

## 1. Estrutura

- Controller: `Modules/Essentials/Http/Controllers/EssentialsMessageController.php` (`index`, `store`, `destroy`, `getNewMessages`).
- A Page só mostra e envia o que o controller já define; esta onda **não** muda prop, rota, validação nem payload.

## 2. Escopo desta onda (só usabilidade)

- Falha da atualização automática deixa de ser silenciosa: aviso com "Tentar agora"; aba em segundo plano não consulta o servidor.
- Envio que falha mantém o texto no campo (antes era apagado no `onFinish`).
- Rótulos acessíveis no campo, na localidade e no remover; dica de Enter/Shift+Enter.

Fora de escopo: contrato de dado/endpoint, cálculo de valor/estoque, Blade legado.

## 3. Multi-tenant Tier 0 ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))

O escopo por `business_id` é do controller; a Page não filtra tenant. Os testes de contrato da tela (`MessagesIndexTest`)
seguem como a prova de isolamento e não mudam nesta onda.

## 4. QA (F4)

Smoke de tela em biz=1 (nunca biz=4): abrir, salvar o caminho feliz, conferir a falha de conexão (DevTools offline) e o reenvio. Scorecards em `memory/governance/scorecards/screens/essentials-*.yaml`.
