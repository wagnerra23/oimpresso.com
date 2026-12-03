---
id: modules-clinica-resources-js-pages-clinica-consultas-charter
page: /clinica/consultas
component: Modules/Clinica/Resources/js/Pages/Clinica/Consultas.tsx
related_prototype: "n/a — padrão \"Navegação e usabilidade para todos\" da aba Comercialização (PR U2)"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Clinica
related_adrs: [474]
tier: B
charter_version: 1
---

# Page Charter — Agenda da clínica (DRAFT)

> Nasce no PR U2 (US-CLIN-007). Casos: [`Consultas.casos.md`](Consultas.casos.md).

## Mission

A recepção marca uma consulta em até 30 segundos e vê o dia de quem atende.

## Goals — Features (faz)

- Dia com as consultas marcadas, em ordem de hora; anterior, hoje e próximo
- Marcar consulta: paciente da lista ou novo (só nome e celular), quem atende, dia, hora e duração
- Cancelar sem "tem certeza?", com Desfazer
- Horário ocupado para a mesma pessoa é recusado com frase de gente

## Non-Goals — Features (NÃO faz)

> Vêm das REGRAS que [W] escreveu no pedido do PR U2 (recepção sem dado clínico, plataforma só agregado, nenhum preço inventado).

- Não mostra nem pede dado clínico
- O paciente marcar sozinho e o lembrete por WhatsApp são do plano de gestão (em breve), sem preço
- Não aceita profissional nem paciente de outra empresa

## UX Targets

- Celular primeiro: letra de 16 px, alvos de 44 px; o horário mais provável vem preenchido
