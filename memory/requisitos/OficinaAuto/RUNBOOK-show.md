# RUNBOOK — Pages OficinaAuto Show (V0 scaffold)

> **Tipo:** RUNBOOK MWART (ADR 0104 §F1 PLAN) — V0 placeholder
> **Status:** scaffold
> **Refs:** ADR 0137, SPEC.md US-OFICINA-001

## Telas cobertas

1. `resources/js/Pages/OficinaAuto/Vehicles/Show.tsx` — detalhe veículo + histórico OS
2. `resources/js/Pages/OficinaAuto/ServiceOrders/Show.tsx` — detalhe OS

> **2026-11-05:** o contrato atual de `ServiceOrders/Show.tsx` (itens, DVI, etapa, impressão,
> onde fica a entrega) está em [`RUNBOOK-service-orders-show.md`](RUNBOOK-service-orders-show.md).
> A seção `ServiceOrders/Show.tsx` abaixo é o V0 de 2026-05.

## Contrato (V0)

### Vehicles/Show.tsx (refeita em 2026-12-23)

Protótipo: `oficina-page.jsx` §VeiculoFicha. Contrato: `Show.charter.md` e `Show.casos.md` (UC-OVS-01 a 06).

- **Props:** `veiculo` (de `ListaDeVeiculos::ficha`, com `historico` de `ListaDeOrdens::doVeiculo`) e
  `pode` (`editar`, `ver_os`, `abrir_os`).
- **Forma:** serviços feitos à esquerda; próxima revisão, dono e cadastro à direita.
- **Ação principal:** "Ver OS" com OS aberta; senão "Abrir OS" (`?vehicle={id}`).
- **Valor da OS:** `null` para quem não tem `oficinaauto.service_order.view`.
- **OS do histórico:** abre na gaveta `ServiceOrderRichSheet`; ao mudar algo, recarrega só `veiculo`.

### ServiceOrders/Show.tsx
- **Props:** `order: ServiceOrder` (com `vehicle` eager loaded)
- **Layout:** card com status, datas (entered/expected/completed/delivered), notes, vehicle info linked

## Não-goals V0

- ❌ NÃO timeline visual de histórico (US-AUTO-003 — Sprint 3)
- ❌ NÃO export PDF "passaporte do veículo" (Sprint 4)
- ❌ NÃO seção de fotos antes/depois (Sprint 5)
