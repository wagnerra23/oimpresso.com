---
id: modules-nucleopaciente-pages-nucleopaciente-public-saude-documentos-charter
page: /paciente/{token}/saude/documentos
component: Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Documentos.tsx
related_prototype: "prototipo-ui/cowork/Wagner/prototipos/saude/AppAssociado.dc.html (app do associado)"
owner: wagner
status: draft
last_validated: "2026-12-04"
parent_module: NucleoPaciente
related_adrs: [488, 487, 485, 450]
tier: A
charter_version: 1
---

# Page Charter — Documentos e Meus remédios (DRAFT)

> Nasce com a US-ASSOC-041 · US-ASSOC-042 (onda B do app do associado). Casos: os UCs UC-AMB-41, UC-AMB-42, UC-AMB-43, UC-AMB-44, UC-AMB-48 moram em
> [`Membro.casos.md`](../../../../../../../Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md)
> (onde estavam os bullets de backlog); [`Documentos.casos.md`](./Documentos.casos.md) aponta para eles.

## Mission

A pessoa guarda os papéis de saúde com uma foto e mantém a lista dos remédios que toma, para levar ao médico.

## Goals — Features (faz)

- Tirar foto e escolher o tipo em um toque; foto nova de um documento soma-se e a anterior continua
- Exame: digitar nome, valor e unidade ao lado da foto, marcado "digitado por você"
- Meus remédios: nome e como toma, só da pessoa
- Ler a receita pela foto só com a leitura ligada; cada item é conferido antes de entrar

## Non-Goals — Features (NÃO faz)

- Nada sem link válido, PIN (ou aparelho lembrado) e o consentimento de teleatendimento: a tela volta ao app
- Não apaga documento nem foto anterior
- Não mostra faixa de referência, cor, "alto" ou "baixo" (ADR 0450)
- Não opina sobre dose nem interação (ADR 0487 item 1)
- A associação não vê documentos nem remédios desta tela

## UX Targets

- Celular primeiro: 390 px sem rolagem lateral, alvos de 44 px, letra de 16 px
- Sem jargão e sem marca de falta; "Voltar ao início" leva ao app (`/paciente/{token}`)
- A entrada na barra do app é da tela de início (onda A); esta tela só tem a volta
