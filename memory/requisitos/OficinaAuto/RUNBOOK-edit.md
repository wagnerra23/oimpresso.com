# RUNBOOK — Pages OficinaAuto Edit (V0 scaffold)

> **Tipo:** RUNBOOK MWART (ADR 0104 §F1 PLAN) — V0 placeholder
> **Status:** scaffold
> **Refs:** ADR 0137, SPEC.md US-OFICINA-001

## Telas cobertas

1. `resources/js/Pages/OficinaAuto/Vehicles/Edit.tsx` — edição de veículo
2. `resources/js/Pages/OficinaAuto/ServiceOrders/Edit.tsx` — edição de OS

## ServiceOrders/Edit.tsx (desde 2026-12-24)

O mesmo formulário da Nova OS ([RUNBOOK-create.md](RUNBOOK-create.md) tem as peças). Contrato: `Edit.charter.md` e
`Edit.casos.md` (UC-OED-01 a 27).

| Antes (gaveta de 720px) | Agora |
|---|---|
| Gaveta, fechar no X ou fora | Página no módulo, com as abas; Cancelar volta para a OS |
| Lista suspensa de veículos | Cartão do veículo com "Trocar", que abre a busca |
| Status no topo | "Situação", no grupo "Dados da OS", com as três datas |
| "Itens da OS (N)" | Grupo "Peças e serviços", o último; cada item segue gravado na hora |
| "Observações" | "Relato"; obrigatório só quando a OS já tem um |
| Combustível em % livre | Cinco leituras; a porcentagem antiga aparece como opção e não é arredondada |
| Mecânico e box fora da edição | No formulário |
| "Salvar alterações" | "Salvar" |

- **Datas:** a tela mostrava a hora em UTC e cada salvamento somava três horas (UC-OED-22). O conserto vale daqui
  para a frente; as OS já salvas pela edição antiga podem ter datas deslocadas e não foram corrigidas.
- **Vazio x ausente:** `assigned_user_id` e `box_label` vazios limpam; ausentes não mexem (UC-OED-26).

## Contrato (V0)

Mesmo contrato dos Create.tsx (mesmos campos), mas:
- Pré-preenche valores via prop `vehicle` / `order`
- Submit via PUT `/oficina-auto/veiculos/{id}` / `/oficina-auto/ordens-servico/{id}`
- Redirect on success: tela Show correspondente

## Validação backend

Igual ao Create — mesma lista de regras. Diferença: contact_id e legacy_id ausentes nas regras update (preservados).

## Não-goals V0

- ❌ NÃO audit log de mudanças (Sprint 4 — ADR 0094 §SoC brutal)
- ❌ NÃO histórico de versões
