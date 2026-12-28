---
slug: 0510-mdfe-cte-em-dev-master-fixado-emenda-0444
number: 510
title: "MDF-e e CT-e usam as bibliotecas em dev-master com o commit fixado (emenda à 0444)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-24"
module: nfebrasil
quarter: 2026-Q4
tags: [fiscal, mdfe, cte, dependencia]
supersedes: []
supersedes_partially: []
amends: ["0444-mdfe-cte-entram-por-sped-mdfe-e-sped-cte-no-nfebrasil"]
superseded_by: []
related:
  - "0444-mdfe-cte-entram-por-sped-mdfe-e-sped-cte-no-nfebrasil"
  - "0321-pin-sped-nfe-dev-master-ibs-cbs"
pii: false
review_triggers:
  - "sair versão marcada da sped-cte com o IBS e a CBS, ou da sped-mdfe com os esquemas 3.00b"
---

# ADR 0510 · MDF-e e CT-e usam as bibliotecas em dev-master com o commit fixado

## Contexto

A ADR 0444 mandava usar versões marcadas. [W] autorizou as duas bibliotecas em 2026-12-24. Conferidas no Packagist no mesmo
dia, as versões marcadas não cobrem mais o leiaute vigente, que é o gatilho de revisão dela:

- `sped-cte` v5.0.1 (2025-06) não monta o IBS e a CBS do CT-e (NT 2025.001), nem o total com os dois, que a SEFAZ exige
  quando o grupo existe.
- `sped-mdfe` V4.2.0 (2025-05) não traz os esquemas 3.00b.

## Decisão

1. As duas entram como `dev-master`, com o commit fixado no `composer.lock`, igual à `sped-nfe` na
   [ADR 0321](0321-pin-sped-nfe-dev-master-ibs-cbs.md). Muda o item 1 da 0444.
2. A trava de produção é `fiscal.transporte_producao` (padrão `false`), e quem liga por empresa são as funções `mdfe`, `cte` e
   `cte_do_frete`, desligadas de fábrica. Muda os nomes do item 4 da 0444.
3. As referências passam a ser o MOC MDF-e 3.00b e a NT 2025.001 do CT-e. Muda o item 6 da 0444.

O resto da 0444 continua valendo.

## Consequências

- O commit só muda quando alguém roda `composer update` nas duas, e a mudança aparece no `composer.lock`.
- Quando sair versão marcada que cubra o leiaute, volta para ela.
