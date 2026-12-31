---
paths:
  - "Modules/**/*.php"
  - "app/**/*.php"
  - "**/Database/Migrations/*.php"
  - "database/migrations/**"
---

<!-- GERADO por scripts/governance/sec5-derive.mjs --write — NÃO EDITE. Fonte: memory/proibicoes.md (ADR 0512). -->

## Multi-tenant Tier 0 IRREVOGÁVEL ([ADR 0093](../../memory/decisions/0093-multi-tenant-isolation-tier-0.md))

- ⛔ **`business_id` global scope obrigatório** em toda Eloquent Model que toca dados de negócio
- ⛔ **Não usar `withoutGlobalScopes`** sem comentário `// SUPERADMIN: <razão>`
- ⛔ **Job assíncrono SEMPRE passa `$businessId`** no constructor — `session()` não funciona em fila
- ⛔ **Tabela de negócio nova obrigatoriamente** tem `business_id` indexado + FK
- ⛔ **PII reais (CPF/CNPJ cliente) NUNCA em PR/commit/log** — use `[REDACTED]` ou `PiiRedactor`
- ⛔ **NUNCA hardcode `if ($business_id === N) return` pra esconder/liberar módulo do sidebar.** Habilitar/desabilitar feature por business é SEMPRE via UI canônica (zero deploy code) — pareia conceitualmente com `business_id` global scope, Wagner 2026-05-18: *"Regra basica junto com Business_id acho que não porderia ser diferente"*. **TRÊS CAMADAS INDEPENDENTES** (todas precisam estar OK pra item aparecer no sidebar):
  - **Camada 1 — Módulos nWidart por BUSINESS** (`Modules/X/`): Financeiro/CRM/WooCommerce/Governance/etc. UI: `/superadmin/packages/{id}/edit` → marcar/desmarcar `X_module` no `package_details` + **marcar tb "Atualizar inscrições existentes"** (sem isso só pacote muda, NÃO subscription ativa). Code: `ModuleUtil::hasThePermissionInSubscription($business_id, 'X_module', 'superadmin_package')`. **Quem edita:** Superadmin (Wagner) — vê todos businesses.
  - **Camada 2 — Módulos core UltimatePOS por BUSINESS**: Despesas (`expenses`) / Pedidos (`service_staff`) / Cocina (`kitchen`) / Mesas (`tables`) / Reservas (`booking`) / etc. UI: `/business/settings` → aba "Recursos do negócio" → checkboxes. **Pegadinha:** só user DO PRÓPRIO business edita via essa rota (Wagner@biz=1 NÃO edita biz=4 por aí). Wagner afirma 2026-05-18 que existe **`/superadmin/business/{id}/settings`** (verificar próxima sessão — Claude não localizou rota; doc canon registra como afirmação). Code: `in_array('expenses', session('business.enabled_modules'))`.
  - **Camada 3 — Permissions Spatie por USER/ROLE dentro do business** (granular feature-level): `financeiro.access`, `financeiro.dashboard.view`, `financeiro.contas_receber.baixar`, `governance.dashboard.view`, `crm.access_proposal`, etc. **260+ permissions catalogadas em `/roles/{id}/edit`**. Origem: método `user_permissions()` em cada DataController do módulo. UI: `/roles/{id}/edit` → checkboxes por feature. Code: `auth()->user()->can('X.permission')`. **Quem edita:** admin do business (não superadmin necessariamente). Wagner 2026-05-18: *"tem permisões por modulos"* — verdade confirmada com 260 checkboxes em prod.
  - **Origem da regra:** Wagner IRREVOGÁVEL 2026-05-18 *"Nuca faça isso, habilitar e desabilitar é compra de pacote no modulo superadmin"* após PR #1077 reverter 6 hardcodes errados (#1073/#1074/#1076). Detalhe completo (lista 24+ chaves Camada 1 + 13 keys Camada 2 + 260+ Spatie permissions Camada 3 + checklist Wagner recorrente + pattern criar gate quando módulo não tem) em [`memory/reference/feedback-habilitar-modulo-por-business.md`](../../memory/reference/feedback-habilitar-modulo-por-business.md). Defesas: Pest global [`tests/Feature/Architecture/NoHardcodeBusinessIdInModulesTest.php`](../../tests/Feature/Architecture/NoHardcodeBusinessIdInModulesTest.php) varre 30+ files no CI; [`tests/Feature/Sidebar/Biz4RotaLivreSidebarTest.php`](../../tests/Feature/Sidebar/Biz4RotaLivreSidebarTest.php) anti-regressão dos 5 arquivos sessão 2026-05-18.
