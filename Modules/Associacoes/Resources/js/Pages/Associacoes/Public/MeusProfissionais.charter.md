---
id: modules-associacoes-pages-associacoes-public-meusprofissionais-charter
page: /associacoes/m/{token}/profissionais
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusProfissionais.tsx
related_prototype: "n/a — visual da área do associado (Membro.tsx)"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_adrs: [474, 451]
tier: A
charter_version: 1
---

# Page Charter — Meus profissionais (DRAFT)

> Nasce no PR C4 (US-ASSOC-029). Casos: [`MeusProfissionais.casos.md`](MeusProfissionais.casos.md).

## Mission

O associado convida quem cuida dele e decide, profissional por profissional, o que cada um vê.

## Goals — Features (faz)

- Convidar por WhatsApp ou e-mail, já marcando as 4 permissões; se não sair sozinho, mostra o link para copiar
- Cada profissional: etapa ("Aceitou", "Em atendimento"), as 4 permissões em chaves, "Retirar o acesso" e "Quem abriu o quê"
- Convites em aberto com "Cancelar"; "No meu plano": o que os profissionais registraram (só o fato)

## Non-Goals — Features (NÃO faz)

- Nada sem o PIN (volta para a tela do PIN)
- Nenhum texto clínico da clínica aparece aqui

## UX Targets

- Celular primeiro: 390 px sem rolagem lateral, alvos de 44 px, letra de 16 px