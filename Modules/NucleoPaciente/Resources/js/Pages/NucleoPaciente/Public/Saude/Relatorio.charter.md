---
id: modules-nucleopaciente-pages-nucleopaciente-public-saude-relatorio-charter
page: /paciente/{token}/saude/relatorio
component: Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Relatorio.tsx
related_prototype: "prototipo-ui/cowork/Wagner/prototipos/saude/AppAssociado.dc.html (app do associado)"
owner: wagner
status: draft
last_validated: "2026-12-04"
parent_module: NucleoPaciente
related_adrs: [488, 487, 485, 450]
tier: A
charter_version: 1
---

# Page Charter — Relatório para a consulta e meu histórico (DRAFT)

> Nasce com a US-ASSOC-043 (onda B do app do associado). Casos: os UCs UC-AMB-45, UC-AMB-46, UC-AMB-48 moram em
> [`Membro.casos.md`](../../../../../../../Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md)
> (onde estavam os bullets de backlog); [`Relatorio.casos.md`](./Relatorio.casos.md) aponta para eles.

## Mission

A pessoa leva à consulta um resumo do que registrou e pode baixar ou mandar o próprio histórico.

## Goals — Features (faz)

- PDF de 30 ou 90 dias só com contagens
- Baixar o histórico em PDF e FHIR e enviar a uma clínica pelo código (telas do portal da Fisio, mesmo link e PIN)
- Abre a Linha do tempo

## Non-Goals — Features (NÃO faz)

- Nada sem link válido, PIN (ou aparelho lembrado) e o consentimento de teleatendimento: a tela volta ao app
- Sem "melhorou", "piorou", tendência ou cor
- Sem nome, CPF ou diagnóstico no PDF

## UX Targets

- Celular primeiro: 390 px sem rolagem lateral, alvos de 44 px, letra de 16 px
- Sem jargão e sem marca de falta; "Voltar ao início" leva ao app (`/paciente/{token}`)
- A entrada na barra do app é da tela de início (onda A); esta tela só tem a volta
