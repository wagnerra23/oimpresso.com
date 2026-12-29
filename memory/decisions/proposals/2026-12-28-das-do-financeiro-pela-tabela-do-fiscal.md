---
title: "DAS do Financeiro pela tabela do Simples que está no Fiscal"
status: proposto
date: "2026-12-28"
owners: [W]
proposed_by: Claude Code, a pedido de [W]
parent_module: Financeiro
related_adrs: [93]
---

# O DAS do Financeiro deixa de ser 6% para todos

## Contexto

O Financeiro lança o DAS com 6% fixo sobre o recebido. O Fiscal já calcula a alíquota efetiva pela tabela do Simples
(LC 123/2006, art. 18, § 1º-A), com o anexo e a receita de 12 meses que o contador informa. São duas contas para o mesmo
imposto. O charter da tela pede ADR para mexer nos 6%. O [W] aprovou, em 2026-12-28, a troca da fonte ("pode começar
todos em ordem").

## Decisão

1. Com a receita de 12 meses informada no Fiscal, o Financeiro usa a alíquota efetiva de lá.
2. Sem ela, continua a estimativa de 6%. O anexo sozinho não conta: a tela grava "I" por padrão.
3. A base continua sendo o recebido no mês (caixa). Receita por competência é outra escolha, do contador.
4. Guia já lançada não muda. A tela segue dizendo que é estimativa.

## Consequências

- A receita de 12 meses é digitada e envelhece: quem mantém é o contador.
- Acima do sublimite, ICMS e ISS saem do DAS; a tela avisa e não desconta.
