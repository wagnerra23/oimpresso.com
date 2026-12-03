---
id: modules-clinica-resources-js-pages-clinica-pacientes-charter
page: /clinica/pacientes
component: Modules/Clinica/Resources/js/Pages/Clinica/Pacientes.tsx
related_prototype: "n/a — padrão \"Navegação e usabilidade para todos\" da aba Comercialização (PR U2)"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Clinica
related_adrs: [474, 475]
tier: B
charter_version: 1
---

# Page Charter — Pacientes da clínica (DRAFT)

> Nasce no PR U2 (US-CLIN-007). Casos: [`Pacientes.casos.md`](Pacientes.casos.md).

## Mission

Achar um paciente da clínica pelo nome, CPF ou telefone e ir direto para o que se pode fazer com ele.

## Goals — Features (faz)

- Lista só dos pacientes desta clínica, com busca por nome, CPF ou telefone
- Mostra só o final do celular e a próxima consulta
- Quem tem nível clínico abre a ficha; quem tem agenda marca a consulta
- Tela vazia e busca sem resultado dizem o próximo passo e têm o botão

## Non-Goals — Features (NÃO faz)

> Vêm das REGRAS que [W] escreveu no pedido do PR U2 (recepção sem dado clínico, plataforma só agregado, nenhum preço inventado).

- Não mostra dado clínico (a Recepção usa a mesma lista)
- Não mostra o número inteiro do celular nem do CPF
- Não lista pessoa de outra empresa

## UX Targets

- Celular primeiro: uma coluna, letra de 16 px, alvos de 44 px
