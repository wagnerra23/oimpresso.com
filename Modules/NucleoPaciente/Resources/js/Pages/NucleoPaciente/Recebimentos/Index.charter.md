---
id: modules-nucleopaciente-pages-nucleopaciente-recebimentos-index-charter
page: /nucleo-paciente/recebimentos
component: Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Recebimentos/Index.tsx
related_prototype: "n/a (herda PT-07 Feed/Timeline; segue o Padrão de Tela)"
runbook: memory/requisitos/NucleoPaciente/RUNBOOK-recebimentos.md
owner: wagner
status: draft
last_validated: "2026-11-30"
parent_module: NucleoPaciente
related_adrs: [93, 358, 459]
alcance:
  rota: /nucleo-paciente/recebimentos
  rota_nome: nucleopaciente.recebimentos.index
  permission: np.recebimento.decidir
  menu_hook: Modules/NucleoPaciente/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: nucleopaciente_module
tier: B
charter_version: 1
---

# Page Charter — /nucleo-paciente/recebimentos (DRAFT · caixa de entrada do destino)

> Nasce na US-NP-008 (ADR 0459 D2, D10 PR 8). Casos: [`Index.casos.md`](Index.casos.md).
> Non-Goals e Anti-hooks além dos abaixo são de [W] — não se inferem aqui.

## Mission

Mostrar ao destino os históricos que pacientes mandaram de outra clínica, para alguém daqui aceitar (vinculando a um paciente desta clínica) ou recusar.

## Goals — Features (faz)

- Listar só os pacotes pendentes da própria empresa, com a origem, os tipos e a pessoa do `Patient` — UC-NPR-02, UC-NPR-03.
- Aceitar escolhendo um paciente desta clínica; materializa em `np_recursos_fhir` com `Provenance` — UC-NPR-04, UC-NPR-05.
- Recusar; nada é materializado — UC-NPR-06.
- Pacote cujo sha256 não confere é recusado com auditoria — UC-NPR-07.

## Non-Goals (não faz)

- Casar paciente sozinho por CPF, CNS ou nome (ADR 0459 D2).
- Revogar ou cancelar pacote: é do paciente, no portal (US-NP-009).

## Automation Anti-hooks

- A lista nunca leva o pacote inteiro à tela: só o resumo — UC-NPR-02.
