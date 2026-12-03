---
id: modules-fisio-pages-fisio-public-escalas-charter
page: /fisio/consulta/{consulta}/escalas
component: Modules/Fisio/Resources/js/Pages/Fisio/Public/Escalas.tsx
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
related_us: [US-FISIO-100]
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Fisio
related_adrs: [93, 437, 478]
alcance:
  rota: /fisio/consulta/{consulta}/escalas
  rota_nome: fisio.escalas.show
  permission: n/a (pública, sem login e sem PIN — link assinado de um atendimento, vence no fim dele)
  pacote: fisio_module
tier: B
charter_version: 2
---

# Page Charter — /fisio/consulta/{consulta}/escalas ("Como você está?")

> E1-03 · ADR 0478. Casos: [`Escalas.casos.md`](Escalas.casos.md). O convite sai na confirmação da consulta (WhatsApp).

## Mission

Antes da consulta o paciente diz, em três toques, como está a dor, o cansaço e a função — e a fisio chega sabendo.

## Goals — Features (faz)

- Três perguntas de 0 a 10, um toque cada, botões grandes, as duas pontas escritas — UC-FESC-01.
- Uma resposta por atendimento; responder de novo não muda nada; entra na linha do tempo — UC-FESC-02.
- Sem a autorização de teleatendimento do paciente, não grava nada (LGPD) — UC-FESC-03.

## Non-Goals — Features (NÃO faz)

- Não mostra respostas anteriores, gráfico nem nome do paciente.
- Não interpreta os números (RDC 657/2022).

## Anti-hooks

- ⛔ Abrir (GET) não grava; link sem assinatura ou adulterado → 403.
- ⛔ Valor fora de 0–10 não grava.

## Refs

- ADR 0478 · `Modules/Fisio/Services/Jornada/EscalasPreConsulta.php`
