---
slug: 0514-material-da-os-no-lucro-ligado-por-padrao-emenda-0482
number: 514
title: "Material da OS como custo no Lucro e prejuízo, ligado por padrão e desligável por empresa (emenda 0482)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-29"
accepted_via: "[W] em 2026-12-29: respondeu 'Sim e sim' à pergunta se o custo pode entrar no dia em que o material sai do estoque, mesmo com a OS faturada em outro mês, e se o PR pode ser mergeado."
module: pcp  # vocabulário fechado do adr.schema (MODULE_VALIDOS); o módulo de código é Modules/Producao
quarter: 2026-Q4
tags: [relatorios, lucro, custo, os, producao, comunicacao-visual]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0482-regras-contabeis-dos-relatorios-nenhum-valor-se-perde
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "o contador de uma empresa pedir que o material só vire custo quando a OS for faturada"
  - "uma empresa vender o mesmo material como item da venda e também dar baixa dele na OS"
---

# ADR 0514 — Material da OS como custo no Lucro e prejuízo, ligado por padrão (emenda 0482)

> **Status: aceita.** [W], em 2026-12-29: *"Pode fazer todos e ligar. Tem que ser configurável por empresa"*. No mesmo dia confirmou a regra da data: o custo entra quando o material sai do estoque.

## Contexto

A [ADR 0482](./0482-regras-contabeis-dos-relatorios-nenhum-valor-se-perde.md) decidiu que o material consumido na OS é custo das vendas (D15) e que
mudança de valor entra desligada, por empresa, depois de simulação aprovada (D-G6). O lucro bruto lia só a venda: o estoque caía com o material da
OS e o custo não aparecia em lugar nenhum. A auditoria independente de 2026-12-29 confirmou a perda.

## Decisão

1. O material que sai do estoque para uma OS reduz o lucro bruto e o líquido, **pelo custo do lote** e **no dia em que saiu**.
2. Conta só a saída marcada como consumo de OS. O consumo da Fabricação e o tecido da facção já estão no custo do produto pronto e ficam de fora.
3. A regra vem **ligada em todas as empresas**. Cada uma desliga em Regras por empresa (`material_da_os_no_lucro`). É exceção ao D-G6 só para esta regra.
4. Terceiros e horas próprias não mudam aqui: seguem o que a D15 já diz.

## Consequências

- Só muda o número de quem dá baixa de material em OS. Vale também para meses passados: o relatório é calculado na hora, e nenhuma venda ou estoque muda.
- OS começada num mês e faturada no outro tem o custo antes da receita.
- As abas do relatório por produto, dia e cliente seguem mostrando só o lucro da venda.
- **Não houve simulação com os dados de produção.** `php artisan relatorios:custo-da-os-no-lucro --de=AAAA-MM` mostra antes e depois por empresa, só leitura.
