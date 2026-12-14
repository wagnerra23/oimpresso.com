---
id: modules-nucleopaciente-pages-nucleopaciente-public-saude-linha-charter
page: /paciente/{token}/saude/linha
component: Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Linha.tsx
related_prototype: "prototipo-ui/cowork/Wagner/prototipos/saude/AppAssociado.dc.html (app do associado)"
owner: wagner
status: draft
last_validated: "2026-12-04"
parent_module: NucleoPaciente
related_adrs: [488, 487, 485, 450]
tier: A
charter_version: 1
---

# Page Charter — Linha do tempo (DRAFT)

> Nasce com a US-ASSOC-043 (onda B do app do associado). Casos: os UCs UC-AMB-47, UC-AMB-48 moram em
> [`Membro.casos.md`](../../../../../../../Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md)
> (onde estavam os bullets de backlog); [`Linha.casos.md`](./Linha.casos.md) aponta para eles.

## Mission

A pessoa vê, em ordem de data, o que registrou e enviou.

## Goals — Features (faz)

- Diário, crises, documentos e próximas consultas, do mais recente para o mais antigo

## Non-Goals — Features (NÃO faz)

- Nada sem link válido, PIN (ou aparelho lembrado) e o consentimento de teleatendimento: a tela volta ao app
- Só o que é da própria pessoa
- Sem interpretação

## UX Targets

- Celular primeiro: 390 px sem rolagem lateral, alvos de 44 px, letra de 16 px
- Sem jargão e sem marca de falta; "Voltar ao início" leva ao app (`/paciente/{token}`)
- A entrada na barra do app é da tela de início (onda A); esta tela só tem a volta
