---
last_validated: "2026-12-12"
slug: runbook-settings
title: "RUNBOOK — /hrm/settings (Configurações do Essentials)"
type: runbook
module: Essentials
page: /hrm/settings
component: resources/js/Pages/Essentials/Settings/Index.tsx
status: rascunho
updated_at: 2026-12-12
version: 0.1
owner: W
---

# RUNBOOK — /hrm/settings (Configurações do Essentials)

> **F1 PLAN do MWART** ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) para tela(s) que
> **já estão em React**. Criado no lote de usabilidade do Essentials (2026-12-12, alvo screen-grade 98): o hook
> `block-mwart-violation` exige RUNBOOK antes de qualquer edição, e esta área não tinha.
> Telas: `Essentials/Settings/Index`.

## 1. Estrutura

- Controller: `Modules/Essentials/Http/Controllers/EssentialsSettingsController.php` (`edit` / `update`).
- A Page só mostra e envia o que o controller já define; esta onda **não** muda prop, rota, validação nem payload.

## 2. Escopo desta onda (só usabilidade)

- PageHeader canon + abas do HRM (`ModuleTabs`) no lugar do cabeçalho próprio; breadcrumb "Pessoas" em vez de "HRM".
- Erro por campo (`FieldError`) e aviso antes de enviar prefixo acima de 32 caracteres (UC-ESET-04, o servidor segue sendo quem recusa).
- Barra de salvar fixa com estado ("Há alterações não salvas" / "Tudo salvo"), "Desfazer alterações", Ctrl+S e aviso ao sair sem salvar.

Fora de escopo: contrato de dado/endpoint, cálculo de valor/estoque, Blade legado.

## 3. Multi-tenant Tier 0 ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))

O escopo por `business_id` é do controller; a Page não filtra tenant. Os testes de contrato da tela (`SettingsIndexContratoTest`)
seguem como a prova de isolamento e não mudam nesta onda.

## 4. QA (F4)

Smoke de tela em biz=1 (nunca biz=4): abrir, salvar o caminho feliz, conferir o aviso de alteração não salva e o
Ctrl+S. Scorecards em `memory/governance/scorecards/screens/essentials-*.yaml`.
