---
slug: 0508-governance-so-da-plataforma
number: 508
title: "Governance é só da plataforma — governance.* sai do papel Admin#{empresa} e do editor de papéis"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-22"
module: governance
tags: [permissao, multi-tenant, tier0, gate, plataforma, governance]
supersedes: []
related: ["0415-gate-before-permissoes-de-plataforma-fora-do-bypass", "0392-fronteira-governance-audiencia-enforcement-na-concessao", "0093-multi-tenant-isolation-tier-0"]
pii: false
---

# ADR 0508 — Governance é só da plataforma

## Contexto

A ADR 0415 tirou do papel `Admin#{business_id}` as permissões de plataforma, mas deixou
`governance.*` de fora: era o passo 3 da ADR 0392, decisão de produto. Medido no `main` em
2026-12-22, o dono de qualquer empresa ainda podia ler em `/governance/audit` o log MCP de todas,
ver no painel o custo de IA somado de todas e alternar políticas globais.

[W] 2026-12-22, à pergunta "o Governance é só da plataforma ou por empresa?": "Só da plataforma".

## Decisão

1. `governance.dashboard.view`, `governance.policies.edit` e `governance.audit.view` entram em
   `AuthServiceProvider::permissoesDePlataforma()`. Passa quem está em `administrator_usernames`
   ou tem a permissão concedida de verdade.
2. As três saem do editor de papéis da empresa (`Governance/DataController` deixa de declarar
   `user_permissions()`), pelo mesmo mecanismo do `jana.superadmin`. Conceder é ato da plataforma;
   concessão existente não é revogada.

## Consequências

- Medido em produção antes da mudança: só o papel `Operacional#1` tem as três, e continua com elas.
  Nenhum papel de cliente as tem. Cinco usuários internos com `Admin#1`, fora de
  `administrator_usernames`, perdem o acesso se não tiverem também aquele papel.
- `/governance/custos` não muda: lê a empresa da sessão e usa `jana.admin.custos.view`.
- O item `governance_module` continua no pacote, porque o menu do papel `Operacional#1` depende
  dele. Sozinho, o pacote não abre nenhuma dessas telas para o dono.
- Testes: `GovernanceTenantIsolationTest` (403 por HTTP com controle positivo),
  `GovernancePlataformaTest` (rota do módulo × lista) e `GateBeforePlataformaTest`.
