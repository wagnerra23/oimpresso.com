---
id: modules-nucleopaciente-pages-nucleopaciente-public-saude-exercicios-charter
page: /paciente/{token}/saude/exercicios
component: Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Exercicios.tsx
related_prototype: "prototipo-ui/cowork/Wagner/prototipos/saude/AppAssociado.dc.html (app do associado)"
owner: wagner
status: draft
last_validated: "2026-12-04"
parent_module: NucleoPaciente
related_adrs: [488, 487, 485, 450]
tier: A
charter_version: 1
---

# Page Charter — Meus exercícios (DRAFT)

> Nasce com a US-ASSOC-040 (onda B do app do associado). Casos: os UCs UC-AMB-40, UC-AMB-48 moram em
> [`Membro.casos.md`](../../../../../../../Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md)
> (onde estavam os bullets de backlog); [`Exercicios.casos.md`](./Exercicios.casos.md) aponta para eles.

## Mission

O associado faz os exercícios que o fisioterapeuta passou, e em dia ruim faz a versão leve que o próprio profissional deixou.

## Goals — Features (faz)

- Mostra o programa ativo do fisioterapeuta: nome, passos, dose e cuidados
- "Hoje está difícil" troca para a versão leve escrita pelo profissional; dia de crise ou dor alta registrada hoje já abre nela
- Sem programa, diz que os exercícios aparecem quando um fisioterapeuta montar o programa

## Non-Goals — Features (NÃO faz)

- Nada sem link válido, PIN (ou aparelho lembrado) e o consentimento de teleatendimento: a tela volta ao app
- Não monta, ajusta nem corrige treino, e não sugere exercício (ADR 0487 item 5 · ADR 0450)
- Câmera que conta repetições ainda não existe aqui (backlog, ADR 0447)
- Sem queixa, marcador de condição ou série de dor na tela

## UX Targets

- Celular primeiro: 390 px sem rolagem lateral, alvos de 44 px, letra de 16 px
- Sem jargão e sem marca de falta; "Voltar ao início" leva ao app (`/paciente/{token}`)
- A entrada na barra do app é da tela de início (onda A); esta tela só tem a volta
