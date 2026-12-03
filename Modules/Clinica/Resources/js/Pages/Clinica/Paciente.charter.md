---
id: modules-clinica-pages-clinica-paciente-charter
page: /clinica/pacientes/{id}
component: Modules/Clinica/Resources/js/Pages/Clinica/Paciente.tsx
related_prototype: "n/a — ficha única da pessoa (aba Comercialização, padrão de navegação)"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Clinica
related_adrs: [474, 459]
tier: A
charter_version: 1
---

# Page Charter — Ficha do paciente na clínica (DRAFT)

> Nasce no PR C4 (US-CLIN-003). Casos: [`Paciente.casos.md`](Paciente.casos.md).

## Mission

O profissional vê o que o paciente liberou para ele e registra o atendimento no prontuário da clínica.

## Goals — Features (faz)

- "O que o paciente liberou para você": etapas do laudo, documentos e o que a equipe registrou — cada seção só com a permissão do paciente, lida na hora; sem permissão, "O paciente não liberou"
- Novo atendimento (evolução e, em psicologia e medicina, nota privada "só você lê")
- Supervisionado: registro fica "esperando aceite"; o supervisor aceita na própria lista
- Sem conselho conferido: diz o porquê e não deixa escrever
- PR U2: rascunho do atendimento salvo sozinho a cada pausa, cifrado e só do autor; volta ao reabrir; registrar apaga
- PR U2: letra de 16 px e alvos de 44 px no celular

## Non-Goals — Features (NÃO faz)

- Recepção não abre (403 também por URL)
- Nota privada de outra pessoa nunca aparece, nem para o Responsável técnico
- Nada daqui vai para a associação além do fato do atendimento, e só com `escrever_plano`

## UX Targets

- Celular primeiro: uma coluna, letra de 16 px no texto clínico, botões de 44 px