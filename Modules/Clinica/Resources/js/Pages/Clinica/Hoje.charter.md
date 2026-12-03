---
id: modules-clinica-pages-clinica-hoje-charter
page: /clinica
component: Modules/Clinica/Resources/js/Pages/Clinica/Hoje.tsx
related_prototype: "n/a — padrão \"Hoje\" da aba Comercialização (navegação para todos)"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Clinica
related_adrs: [474]
tier: B
charter_version: 1
---

# Page Charter — Hoje da clínica (DRAFT)

> Nasce no PR C4 (US-CLIN-002). Casos: [`Hoje.casos.md`](Hoje.casos.md).

## Mission

Abrir a clínica pelo que fazer agora: pacientes, registros esperando aceite e o plano.

## Goals — Features (faz)

- Pacientes da clínica (indicados pelo paciente e atendidos); abre a ficha quem tem nível clínico
- Registros do supervisionado esperando o aceite de quem supervisiona, com "Aceitar"
- Plano Grátis e os recursos de gestão "em breve"; Equipe para o Responsável técnico
- PR U2: começa pelo que fazer agora — "Ficou pela metade" (rascunhos do próprio autor, sem o texto) e "Consultas de hoje" com "Marcar consulta"
- PR U2: menu do espaço da clínica pelo nível (Hoje · Pacientes · Agenda · Equipe; Financeiro só "em breve" no Hoje até existir), até 6 itens; busca de pessoas no topo

## Non-Goals — Features (NÃO faz)

- A Recepção não vê dado clínico (o servidor nem manda) e não abre a ficha
- Não lista paciente de outra clínica nem da associação

## UX Targets

- Celular primeiro: uma coluna, linhas de 48 px, letra de 16 px; tela vazia diz o próximo passo