---
id: requisitos-crm-readme
module: Crm
alias: crm
status: ativo
migration_target: react
migration_priority: baixa (grande, fazer por último ou dividir)
risk: alto
areas: [Call Log, Campaign, Contact Booking, Contact Login, Core, Lead, Ledger, Manage Profile, Marketplace, Order Request, Proposal, Proposal Template, Purchase, Report, Schedule, Schedule Log, Sell, Settings]
last_generated: 2026-04-22
# Contagens medidas à mão em 2026-12-22 (find/grep na árvore). Elas envelhecem: a lista viva de
# arquivos do módulo é `node scripts/governance/module-surface.mjs Crm` (→ SUPERFICIE.md), e a
# de telas é `npm run screen-coverage:report`.
scale:
  routes: 82          # 81 em Routes/web.php + 1 em Routes/api.php (linhas Route::verbo/resource)
  controllers: 29
  views: 64           # .blade.php em Resources/views
  pages_inertia: 15   # Modules/Crm/Resources/js/Pages, sem _components (+ 8 em resources/js/Pages/Cliente)
  entities: 14
---


# Crm


1. [Objetivo](#1-objetivo)
2. [Áreas funcionais](#2-áreas-funcionais)
3. [User stories](#3-user-stories)
4. [Regras de negócio (Gherkin)](#4-regras-de-negócio-gherkin)
5. [Integrações](#5-integrações)
6. [Dados e entidades](#6-dados-e-entidades)
7. [Decisões em aberto](#7-decisões-em-aberto)
8. [Histórico e notas](#8-histórico-e-notas)

---

## Índice

- **[ARCHITECTURE.md](ARCHITECTURE.md)** — camadas, modelos, áreas funcionais
- **[SPEC.md](SPEC.md)** — user stories e regras Gherkin
- **[CHANGELOG.md](CHANGELOG.md)** — histórico de mudanças
- **[adr/](adr/)** — decisões arquiteturais numeradas
