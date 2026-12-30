---
last_validated: "2026-12-06"
slug: runbook-comunicacao-visual-ordens
title: "RUNBOOK — /comunicacao-visual/ordens (Ordens de serviço da gráfica)"
type: runbook
module: ComunicacaoVisual
page: /comunicacao-visual/ordens
component: resources/js/Pages/ComunicacaoVisual/Ordens.tsx
status: rascunho
updated_at: 2026-12-30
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

Avançar a etapa não muda `valor_total`. Funções por empresa. Desde 2026-12-30 nascem ligadas em quem tem o pacote e nunca escolheu (US-COMVIS-088, decisão [W]); cada empresa desliga em Materiais, e para todas de uma vez vale `php artisan comunicacao-visual:funcoes todas --desligar=<chave>` (ou o workflow `grafica-funcoes.yml`, campo `desligar`):

- `liberar_producao`: `arte → producao` só com arte aprovada e sinal pago. O percentual fica no `config_json` (`sinal_pct`); o do cadastro do cliente vale antes. O sinal só é exigido com `saldo_da_os` ligada. Com a função ligada, toda OS nova nasce parada esperando a arte; quem aprova é a equipe, na ficha. Desligar devolve ao trabalho a OS parada por arte ou sinal na etapa Arte, com o prazo andando os dias parados (UC-CVLIB-07).
- `baixa_estoque`: o material sai ao terminar o apontamento e, o que faltar, na entrega: peça sem apontamento sai pelas chapas cobradas ou pela área com a perda; a apontada em parte, só o resto da área nessa proporção (o perdido não conta como pronto). Com trabalho em andamento a OS não é entregue: quem começou termina ou cancela na ficha. Peça que cabe em retalho marcado na OS não sai, se a OS de origem já baixou a sobra (marque o retalho antes de imprimir). Se a baixa da entrega falhar, a OS conclui e o motivo vai para o log. Conferir: `select * from comvis_consumos where os_id = ?`.
- `reserva_material` (exige `baixa_estoque`): aprovar guarda o material da OS inteira, mesmo sem saldo; a falta aparece na ficha e na lista de compras. A fila é por ordem de chegada, e "Passar a vez" põe a OS no fim. Ir para a produção e iniciar o apontamento são recusados só quando outra OS na frente tem o material guardado. A OS aprovada antes de ligar guarda pelo botão ou ao ir para a produção. Desligar esta ou `baixa_estoque` solta tudo. Conferir: `select * from stock_reservations where transaction_id = ? and subject_type like '%Os'`.
- `metro_da_bobina` (exige `baixa_estoque`): vale para material com largura da bobina, sem chapa e com produto que controla estoque. O apontamento deixa de baixar esse material na hora: sai quando alguém confirma os metros na ficha ou, se ninguém confirmar, na entrega. Com arranjo aceito no PCP, o metro se divide entre as OS abertas dele. Digitou errado: "Desfazer" antes da entrega. Conferir: `comvis_bobina_usos` e `comvis_bobina_usos_os`.
- `faturar_os`: só superadmin liga e desliga na tela. Os produtos CV-MATERIAL e CV-SERVICO nascem ao ligar pela tela ou, na empresa que recebeu a função já ligada, na primeira venda (UC-CVFEC-08 e 10). Vale da próxima entrega em diante; nada é cobrado para trás, e a OS entregue antes de ligar não vira venda nem pelo botão (UC-CVFEC-09). Gráfica que lança a venda à mão: pare de lançar ou peça para desligar, senão a OS fica com duas vendas.
- `faturar_por_loja`: só superadmin. Nasce ligada desde 2026-12-30; a regra do contador (em nome de quem cobrar) segue sem resposta. Desligada, a OS da loja de uma campanha nunca vira venda, mesmo com `faturar_os` ligada.
- `terceiros`, `pecas_do_cliente` e `entregas`: cada uma segura a etapa só enquanto está ligada. Serviço que ainda está com o terceiro segura a entrega, a instalação e a conclusão; peça do cliente na gráfica e entrega faltando seguram a conclusão. Desligou com algo em aberto: a OS segue, porque a tela de dar baixa some junto, e o registro fica; ligando de novo, a trava volta pelo mesmo registro (UC-CVMUD-24..26). Conferir o que ficou: `select * from comvis_terceiros where os_id = ?`, e o mesmo em `comvis_pecas_do_cliente` e `comvis_entregas`.

Desligar qualquer uma volta ao comportamento de antes, sem apagar dado.

## 4. Padrão de Tela

PT-01 Lista: PageHeader + abas do módulo + filtro por etapa + `DataTable`. Sem protótipo próprio
(o `producao-cv-page.jsx` desenha o quadro do PCP, que vive no `Modules/Producao`).
