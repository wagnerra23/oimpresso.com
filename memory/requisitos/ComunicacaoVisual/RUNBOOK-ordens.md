---
last_validated: "2026-12-06"
slug: runbook-comunicacao-visual-ordens
title: "RUNBOOK — /comunicacao-visual/ordens (Ordens de serviço da gráfica)"
type: runbook
module: ComunicacaoVisual
page: /comunicacao-visual/ordens
component: resources/js/Pages/ComunicacaoVisual/Ordens.tsx
status: rascunho
updated_at: 2026-12-06
version: 0.1
owner: W
---

# RUNBOOK — /comunicacao-visual/ordens (Ordens de serviço da gráfica)

> **F1 PLAN do MWART** ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) para tela
> **nova**, sem Blade anterior. Nasce da auditoria de uso de 2026-12-06 (BRIEFING §Auditoria, lacuna B4).
> Charter: [`Ordens.charter.md`](../../../resources/js/Pages/ComunicacaoVisual/Ordens.charter.md) · casos:
> [`Ordens.casos.md`](../../../resources/js/Pages/ComunicacaoVisual/Ordens.casos.md).

## 1. Estrutura

- Rota `GET /comunicacao-visual/ordens?etapa=…|todas=1` → `OrdemController@index`. Sem filtro: só as abertas.
- `ordens` e `contagem` são `Inertia::defer`; `filtros` e `podeAvancar` são eager.
- Avançar: `POST /comunicacao-visual/api/os/{os}/etapa { etapa }` → 200 `{ os }` ou 422 com o próximo passo certo.

## 2. Etapas

`arte → producao → finalizando → entrega → instalacao → concluida`, mais o atalho `entrega → concluida` (sem
instalação). `concluida` aparece como **Entregue** e grava `data_conclusao`. Só para a frente; cancelar não é daqui.

A OS da CV **não é FSM** (`comvis_os.status_etapa`, sem `current_stage_id` nem `GuardsFsmTransitions`); a regra
de transição mora num lugar só, `OrdemController::proximas`.

## 3. Valor

Nenhum: avançar a etapa não muda `valor_total`. Faturamento da OS é decisão [W] pendente (BRIEFING B1).

## 4. Padrão de Tela

PT-01 Lista: PageHeader + abas do módulo + filtro por etapa + `DataTable`. Sem protótipo próprio
(o `producao-cv-page.jsx` desenha o quadro do PCP, que vive no `Modules/Producao`).
