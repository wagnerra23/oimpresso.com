---
id: requisitos-ponto-wr2-readme
module: PontoWr2
alias: pontowr2
status: historical
migration_target: react
migration_priority: baixa (grande, fazer por último ou dividir)
risk: alto
areas: [Aprovacao, Banco Horas, Colaborador, Configuracao, Core, Escala, Espelho, Importacao, Intercorrencia, Relatorio]
last_generated: 2026-04-22
scale:
  routes: 41
  controllers: 12
  views: 26
  entities: 10
  permissions: 5
---

> 🪦 **Histórico desde 2026-12-22.** A pasta `PontoWr2` foi fundida em `memory/requisitos/Ponto/` e o módulo de código é `Modules/Ponto`. O que está abaixo descreve o estado de 2026-04 a 2026-06 (Blade servido, API mobile em `abort(501)`, módulo `PontoWr2`) e não vale mais. Estado vivo: [`../Ponto/SPEC.md`](../Ponto/SPEC.md), [`../Ponto/BRIEFING.md`](../Ponto/BRIEFING.md) e os `RUNBOOK-*.md` de `../Ponto/`.


# PontoWr2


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
