---
id: modules-clinica-pages-clinica-public-souprofissional-charter
page: /cadastro/profissional · /convite/profissional/{token}
component: Modules/Clinica/Resources/js/Pages/Clinica/Public/SouProfissional.tsx
related_prototype: "n/a — pele da entrada VivaFibro (LoginVivaFibro, prévia aprovada em 2026-12-02)"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Clinica
related_adrs: [474]
tier: B
charter_version: 1
---

# Page Charter — Sou profissional (DRAFT)

> Nasce no PR C4 (US-CLIN-001). Casos: [`SouProfissional.casos.md`](SouProfissional.casos.md).

## Mission

O profissional cria a própria clínica grátis, sozinho ou pelo convite do paciente, em 2 minutos.

## Goals — Features (faz)

- Pelo convite: mostra o primeiro nome do paciente, o que ele liberou e a validade do link
- Nome, profissão, número e UF do conselho, nome da clínica, cidade, UF, e-mail, usuário, senha e aceite
- Avisa que o conselho é conferido e que, até lá, o profissional lê mas não escreve
- Planos: Grátis (sem prazo) e Gestão "em breve", sem preço

## Non-Goals — Features (NÃO faz)

- Não mostra preço nem cobra (o preço sai do piloto)
- Não diz por que um convite não abre (usado, vencido e adulterado têm o mesmo aviso)

## UX Targets

- Celular primeiro: uma coluna, campos de 52 px, letra de 16 px, contraste AA