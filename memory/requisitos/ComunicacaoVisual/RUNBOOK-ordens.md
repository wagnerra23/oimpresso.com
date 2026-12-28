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

Avançar a etapa não muda `valor_total`. Três funções por empresa, desligadas até alguém ligar em Materiais:

- `liberar_producao`: `arte → producao` só com arte aprovada e sinal pago. O percentual fica no `config_json` (`sinal_pct`); o do cadastro do cliente vale antes. O sinal só é exigido com `saldo_da_os` ligada.
- `baixa_estoque`: o material sai ao terminar o apontamento e, o que faltar, na entrega: peça sem apontamento sai pelas chapas cobradas ou pela área com a perda; a apontada em parte, só o resto da área nessa proporção (o perdido não conta como pronto). Com trabalho em andamento a OS não é entregue: quem começou termina ou cancela na ficha. Peça que cabe em retalho marcado na OS não sai, se a OS de origem já baixou a sobra (marque o retalho antes de imprimir). Se a baixa da entrega falhar, a OS conclui e o motivo vai para o log. Conferir: `select * from comvis_consumos where os_id = ?`.
- `faturar_os`: só superadmin. Ligar cria os produtos CV-MATERIAL e CV-SERVICO. Vale da próxima entrega em diante; nada é cobrado para trás.
- `faturar_por_loja`: só superadmin, espera a regra do contador (em nome de quem cobrar). Sem ela, a OS da loja de uma campanha nunca vira venda, mesmo com `faturar_os` ligada.

Desligar qualquer uma volta ao comportamento de antes, sem apagar dado.

## 4. Padrão de Tela

PT-01 Lista: PageHeader + abas do módulo + filtro por etapa + `DataTable`. Sem protótipo próprio
(o `producao-cv-page.jsx` desenha o quadro do PCP, que vive no `Modules/Producao`).
