---
id: requisitos-oficina-auto-runbook-service-orders-show
title: "RUNBOOK — Detalhe da OS (OficinaAuto/ServiceOrders/Show)"
module: OficinaAuto
tela: OficinaAuto/ServiceOrders/Show
owner: W
status: ativo
last_validated: "2026-12-22"
related_adrs:
  - "0093-multi-tenant-isolation-tier-0"
  - "0143-fsm-pipeline-live-prod-marco-2026-05-12"
  - "0194-correcao-dominio-oficinaauto-martinho-mecanica-pesada"
preconditions:
  - "Ler Show.charter.md e Show.casos.md ao lado do .tsx"
steps:
  - "Gaveta, Fila e página usam o mesmo corpo (ServiceOrderRichBody): mexeu num, confira nos três"
  - "Itens, vistoria, fotos e etapa mudam por endpoint próprio; depois a tela relê a OS"
---

# RUNBOOK — Detalhe da OS (`/oficina-auto/ordens-servico/{order}`)

> Descreve a forma aprovada pelo [W] em 2026-12-22. Substitui, para esta tela, a seção
> `ServiceOrders/Show.tsx` do [`RUNBOOK-show.md`](RUNBOOK-show.md) (V0 de 2026-05).

## Peças

| Peça | Path (em `resources/js/Pages/OficinaAuto/`) |
|---|---|
| Página (casca: cabeçalho, abas do módulo) | `ServiceOrders/Show.tsx` |
| Corpo e gaveta | `ProducaoOficina/_components/ServiceOrderRichSheet.tsx` (`ServiceOrderRichBody`, `modo` gaveta, fila ou pagina) |
| Passos, topo, seções e abas | `ServiceOrders/_components/detalhe/` |
| Próximo passo e conferência | `ServiceOrders/_components/ServiceOrderStageGate.tsx` |
| Demais ações da etapa | `ServiceOrders/_components/ServiceOrderFsmActionPanel.tsx` |
| Vistoria e fotos | `ProducaoOficina/_components/DviInlineEditor.tsx`, `LaudoPhotoSection.tsx` |
| Payload | `ServiceOrderController@show` → `payloadDoDetalhe` (`Modules/OficinaAuto/Http/Controllers/`) |
| Etapas | `Modules/OficinaAuto/Services/EtapasDaOs.php` |
| Impressão A4 | `resources/js/Lib/printServiceOrder.ts` → `GET ordens-servico/{order}/print` |

## Contrato

- **Payload único:** a mesma rota responde JSON para a gaveta e Inertia (`order`) para a página, com
  as mesmas chaves (UC-OSH-30). A cobrança vem dentro de `order.cobranca`.
- **Venda derivada** só aparece se for da mesma empresa da OS (#10146, UC-OSH-11).
- **Etapa:** muda só pelo `ExecuteStageActionService`. O gate manda `forward_action.can_execute`; sem
  ele a tela mostra a conferência sem botão (UC-OSH-32).
- **Total:** `items_total` do servidor. Depois de mexer em item a tela relê, não soma por conta própria.
- **Entrega:** foto e assinatura são regra do servidor (`StageGateEvaluator`, ação `entregar`). O
  checklist e o quadro de assinatura aparecem no próximo passo, na gaveta e na página. Detalhe em
  [`RUNBOOK-fsm-pipeline.md`](RUNBOOK-fsm-pipeline.md).

## Testes

`DetalheDaOsTest`, `CobrancaDaOsContratoTest`, `ServiceOrderItemHttpIntegrationTest`, `ServiceOrderPrintTest`, `ServiceOrderEntregaFotoTest`,
`ServiceOrderEntregaAssinaturaTest`, `ServiceOrderStagePipelineTest` em
`Modules/OficinaAuto/Tests/Feature/`. Rodam no CT 100 ou na lane `oficinaauto-pest`.

## Pegadinhas

- Itens mexem em VALOR (total da OS e da venda derivada): regra mestre de cálculo em
  `memory/proibicoes.md`.
- O select de status fica no `Edit`, não aqui; ele é o que dispara a venda derivada
  (`status = concluida`). Decisão D1 do [W] aberta.
