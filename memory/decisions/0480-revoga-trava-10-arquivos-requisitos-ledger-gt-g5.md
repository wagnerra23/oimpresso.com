---
slug: 0480-revoga-trava-10-arquivos-requisitos-ledger-gt-g5
number: 480
title: "Revoga a trava de >10 arquivos em memory/requisitos (ledger GT-G5): refutar lote IA vira decisão do gerente/revisor"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-03"
module: Governance
quarter: 2026-Q4
tags: [governance, gt-g5, ledger, refutador, ci, governance-gate]
supersedes: []
supersedes_partially: [0291-distiller-modulo-verdade-contrato-emenda-0270-f3]
superseded_by: []
related:
  - 0275-scorecard-sdd-canonico-10-metricas-calendario-promocoes
  - 0291-distiller-modulo-verdade-contrato-emenda-0270-f3
pii: false
review_triggers:
  - "voltar a haver lote IA grande sem refutação que envenene memory/requisitos — a decisão de refutar é do gerente/revisor; um gatilho novo precisa de predicado que não seja contagem de arquivos"
---

# ADR 0480 — Revoga a trava de >10 arquivos em memory/requisitos (ledger GT-G5)

## Contexto

O PROTOCOLO-REFUTADOR-BACKFILL (frente GT-G5, plano-mãe SDD 2026-06-12) definia "PR-de-lote" como o PR que
toca **mais de 10 arquivos em `memory/requisitos/**`** e exigia, antes do merge, uma entry válida no
`governance/sdd-verification-ledger.json` (refutação adversarial em sessão fresca, error_rate < 2%). Desde
2026-07-04 o passo `ledger-check … --enforce` rodava dentro do job required "Governance Gate (índice +
memory-health + meta-teste)".

Hoje a IA divide cada regra num arquivo próprio (melhor para o git: diff pequeno, conflito raro). Com isso
quase todo PR passa de 10 arquivos em `memory/requisitos/**`, e a contagem deixou de separar "lote IA em massa"
de "trabalho normal".

## Decisão

1. **Revogado pelo dono (2026-12-03, [W]):** a regra de >10 arquivos deixou de valer porque cada regra agora
   fica em arquivo próprio; a refutação adversarial passa a ser **decisão do gerente/revisor**, não trava
   automática do CI.
2. O passo `ledger-check … --enforce` sai do Governance Gate (`.github/workflows/governance-gate-umbrella.yml`).
   Nenhum required check aponta para ele (era um passo dentro do job umbrella, não um check próprio).
3. `scripts/governance/ledger-check.mjs` perde o gatilho por contagem (`--threshold`) e o modo `--enforce`; fica
   só como validador do formato da entry registrada voluntariamente (`--pr N`) e do `--juiz-report`.
4. O ledger segue **append-only**: nenhuma entry existente é apagada; `_meta.revogacao` registra a data.
5. O resto do protocolo (como fazer uma refutação, schema da entry, workflow `refutador-gt-g5`) fica como
   referência.

## Consequências

- PR com muitos arquivos de requisitos não fica mais vermelho por falta de entry no ledger.
- A métrica `backfill_error_rate` (ADR 0275, métrica 10) continua lendo as entries que existirem; sem
  refutações novas ela não se move.
- A ADR 0291 (D-E) cita o `ledger-check` como trava do distiller `--all`: nessa parte vale esta ADR. A 0291 não é editada (ADR é append-only); quem a lê chega aqui pelo índice (`related`).

## Verificação

`node scripts/governance/ledger-check-external.test.mjs` · `node scripts/governance/ledger-check-juiz.test.mjs` ·
`node scripts/governance/gate-selftest.mjs --only ledger-check` · `node scripts/governance/refutador-gt-g5-workflow.test.mjs`.