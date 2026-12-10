---
slug: 0494-financeiro-relatorios-e-categorias-agrupados-caixa-do-pdv
number: 494
title: "Financeiro — Relatórios e Categorias agrupados, e \"Caixa do PDV\" na sidebar (emenda à 0493)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
decided_by: [W]
decided_at: "2026-12-10"
module: financeiro
quarter: 2026-Q4
tags: [ux, navigation, subnav, sidebar, financeiro, prototipo-cowork]
supersedes: []
supersedes_partially: []
amends: ["0493-financeiro-abas-por-assunto"]
superseded_by: []
related:
  - "0493-financeiro-abas-por-assunto"
  - "0313-financeiro-subnav-unificada-fidelidade-prototipo"
pii: false
review_triggers:
  - "Quem abre o DRE todo dia reclamar do clique a mais → reavaliar DRE como aba própria"
  - "Despesas ligada para todas as empresas → avaliar juntar fin_categorias e expense_categories numa tabela só"
---

# 0494 — Financeiro: Relatórios e Categorias agrupados, "Caixa do PDV"

## Contexto

Depois da [ADR 0493](0493-financeiro-abas-por-assunto.md), três coisas seguiam confusas na
navegação do Financeiro:

1. **"Caixa" tinha três sentidos:** a entrada da sidebar (a gaveta do PDV), a aba "Fluxo de
   caixa" e a lente "Caixa" da Unificada.
2. **A barra do Financeiro tinha 9 abas** e, a 1280px, parte delas caía no `⋯`. Três eram de
   análise e se sobrepunham: Fluxo de caixa, DRE e Relatórios (cuja tela tem a própria aba de
   fluxo de caixa e um aviso que manda para a DRE).
3. **O Configurar listava duas categorias:** "Categorias" (`fin_categorias`) e "Categorias de
   despesa" (`expense_categories`, só com a flag `useV2FinanceiroDespesas`).

[W] 2026-12-10 aprovou as três correções ("Sim, aplique").

## Decisão

1. **A entrada da sidebar vira "Caixa do PDV".** O atalho `G C` e a rota `/financeiro/caixa` não
   mudam. O `SIDEBAR_GROUPS` aceita os dois rótulos, porque empresas com o menu antigo em cache
   ainda mandam "Caixa".
2. **Grupos.** Uma aba da barra (ou um item do Configurar) pode juntar telas do mesmo tema:
   - **Relatórios** = Fluxo de caixa · DRE · Resumo do período (`/financeiro/relatorios`);
   - **Categorias** (no Configurar) = Financeiras · De despesa.

   O grupo aparece quando a pessoa abre ao menos uma tela dele, e leva à primeira que ela abre.
   Numa tela do grupo, uma segunda linha abaixo da barra leva às outras (só quando há mais de
   uma). O servidor continua mandando cada tela com a sua permissão. O agrupamento é só do
   frontend, em `financeiroMenu.ts` (`TELAS_RELATORIOS`, `TELAS_CATEGORIAS`, `telasDoGrupo`).
3. **A barra do Financeiro fica com 6 abas:** Lançamentos · Cobrança · Despesas (só com a flag)
   · Relatórios · Impostos e obrigações · Contabilidade.
4. O protótipo (`prototipo-ui/cowork/Wagner/data.jsx` e `app.jsx`) muda junto (UI-0029).

## Fora desta decisão

- **Juntar as tabelas de categoria.** `expense_categories` é tabela core do UltimatePOS, com
  subcategorias, e é usada pelas despesas. `fin_categorias` são as etiquetas do Financeiro.
  Esta ADR junta só a entrada no menu; juntar os dados é migração à parte, com decisão própria.
- **A aba "Fluxo de Caixa" dentro de Resumo do período e o aviso da DRE** continuam (UC-REL-01
  e UC-REL-05 têm teste). Tirar os dois é outra mudança.
- **A lente "Caixa" da Unificada** mantém o nome.

## Consequências

- A barra cabe a 1280px sem o `⋯` para quem tem todas as permissões.
- O DRE passa a precisar de um clique a mais quando a pessoa entra por outra aba (a aba
  Relatórios abre o Fluxo de caixa). Ver o primeiro review trigger.
