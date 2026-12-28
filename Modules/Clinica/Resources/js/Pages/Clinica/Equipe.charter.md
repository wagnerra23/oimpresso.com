---
id: modules-clinica-pages-clinica-equipe-charter
page: /clinica/equipe
component: Modules/Clinica/Resources/js/Pages/Clinica/Equipe.tsx
related_prototype: "n/a — tela nova do PR C4"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Clinica
related_adrs: [474]
tier: B
charter_version: 1
---

# Page Charter — Equipe da clínica (DRAFT)

> Nasce no PR C4 (US-CLIN-004). Casos: [`Equipe.casos.md`](Equipe.casos.md).

## Mission

O Responsável técnico diz quem está na clínica e o que cada um pode.

## Goals — Features (faz)

- Lista da equipe com o nível de cada um (troca na hora)
- Adicionar pessoa já com nível; quem atende informa profissão e conselho; supervisionado escolhe o supervisor
- Pôr na equipe quem já entra no sistema por esta empresa, sem criar login: usuário, senha e papéis ficam iguais

## Non-Goals — Features (NÃO faz)

- Só o Responsável técnico abre (403 para os outros)
- O responsável não tira o próprio nível

## UX Targets

- Celular primeiro; seletor de nível com alvo de 44 px