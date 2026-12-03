---
id: modules-fisio-pages-fisio-preparo-charter
page: /fisio/agenda/atendimentos/{id}/preparo
component: Modules/Fisio/Resources/js/Pages/Fisio/Preparo.tsx
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
related_us: [US-FISIO-100]
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Fisio
related_adrs: [93, 437, 478]
alcance:
  rota: /fisio/agenda/atendimentos/{id}/preparo
  rota_nome: fisio.agenda.preparo
  permission: fisio.access
  pacote: fisio_module
tier: B
charter_version: 2
---

# Page Charter — /fisio/agenda/atendimentos/{id}/preparo (preparo da consulta)

> E1-03 / E1-07 · ADR 0478. Casos: [`Preparo.casos.md`](Preparo.casos.md).

## Mission

Antes de chamar o paciente, a fisio vê o que ele respondeu no celular, o que mudou desde a última consulta e a linha do tempo — sem digitar nada.

## Goals — Features (faz)

- Escalas de hoje, as da vez anterior e a diferença — UC-FPRP-01.
- Só números, diferença e contagem; nenhum "melhorou/piorou" — UC-FPRP-02.
- Linha do tempo com consultas realizadas, escalas e laudo — UC-FPRP-03.
- Consulta realizada avança a etapa do laudo, uma vez só — UC-FPRP-04.

## Non-Goals — Features (NÃO faz)

- Não escreve evolução nem laudo.

## Anti-hooks

- ⛔ Atendimento de outra empresa → 404 (Tier-0).
- ⛔ Sem autorização do paciente, o que veio do app não aparece.

## Refs

- ADR 0478 · `Modules/Fisio/Services/Jornada/JornadaDoPaciente.php` · `Modules/Fisio/Listeners/AvancarJornadaDaConsulta.php`
