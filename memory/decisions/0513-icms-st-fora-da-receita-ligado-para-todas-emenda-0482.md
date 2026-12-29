---
slug: 0513-icms-st-fora-da-receita-ligado-para-todas-emenda-0482
number: 513
title: "ICMS-ST fora da receita da DRE ligado por padrão em todas as empresas (emenda 0482)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-29"
module: financeiro
quarter: 2026-Q4
tags: [financeiro, relatorios, dre, impostos, icms-st]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0482-regras-contabeis-dos-relatorios-nenhum-valor-se-perde
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "uma empresa ou o contador dela contestar a receita da DRE por causa do ICMS-ST"
  - "ligar por padrão outra regra da 0482 que muda valor (D2, por exemplo): exige decisão própria, esta não a cobre"
---

# ADR 0513 — ICMS-ST fora da receita da DRE ligado por padrão em todas as empresas (emenda 0482)

> **Status: proposta.** Decisão de [W], repassada em conversa por [L] em 2026-12-29. O merge do [W] confirma.

## Contexto

A [ADR 0482](./0482-regras-contabeis-dos-relatorios-nenhum-valor-se-perde.md) decidiu que o ICMS-ST cobrado na
venda não é receita (D9) e que toda mudança de valor entra desligada, por empresa, depois de uma simulação
aprovada (D-G6). A D9 foi implementada assim no
[PR 13580](https://github.com/wagnerra23/oimpresso.com/pull/13580).

O D-G6 existe para não mudar, sem aviso, um número que a empresa já usa. Segundo [W], nenhuma empresa usou a
DRE até hoje. Manter a regra desligada deixaria o número errado à espera de alguém ligar empresa por empresa.

## Decisão

1. A D9 vale **por padrão em todas as empresas**, novas e antigas. Empresa sem escolha gravada tem a regra ligada.
2. Vale para **todos os meses**, também os passados: a DRE é calculada na hora. Nenhum título, venda ou baixa é alterado.
3. A empresa ainda pode desligar: `financeiro:aplicar-regra-d9 --business=N --desligar`. A escolha gravada vence o padrão.
4. É uma exceção ao D-G6 **só para a D9**. A D2 e as outras regras que mudam valor seguem desligadas por empresa.

## Consequências

- Muda o número só da empresa que cobra ICMS-ST na venda: a receita e o resultado caem no valor do ST. Quem revende
  mercadoria com ST já recolhido não tem ST na venda, e nada muda.
- **Não foi feita simulação com os dados de produção antes desta mudança.** O comando sem `--apply` mostra antes e
  depois por empresa, só leitura, e serve de conferência depois do deploy.
- **Continua de fora:** a venda paga no caixa com a D2 desligada, porque a receita dela vem do fechamento de caixa,
  sem ligação com a venda; e a venda antiga que não tem o ST gravado em `icms_st_valor`.
