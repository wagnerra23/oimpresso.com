# RUNBOOK — Pages OficinaAuto Index (V0 scaffold)

> **Tipo:** RUNBOOK MWART (ADR 0104 §F1 PLAN) — V0 placeholder
> **Status:** scaffold — UX final entra Sprint 2+ (US-OFICINA-002 importer)
> **Refs:** ADR 0137 §"Escopo arquitetural V0", SPEC.md US-OFICINA-001

## Telas cobertas por este RUNBOOK

Hook `block-mwart-violation.mjs` matcha pelo nome do arquivo. São dois Index.tsx no módulo:

1. `resources/js/Pages/OficinaAuto/Vehicles/Index.tsx` — lista de veículos
2. `resources/js/Pages/OficinaAuto/ServiceOrders/Index.tsx` — ordens de serviço (seção própria no fim)

> **2026-12-22:** `ServiceOrders/Index.tsx` voltou como tela própria, na forma aprovada pelo [W]. Entre
> 2026-06-11 e essa data a rota `/oficina-auto/ordens-servico` abria o Pátio (`ServiceOrders/Board`,
> [`RUNBOOK-board.md`](RUNBOOK-board.md)). A seção "histórico" abaixo é da tela antiga.

## Contrato (V0 scaffold)

### Vehicles/Index.tsx

Refeita em 2026-12-23: seção própria no fim.

### ServiceOrders/Index.tsx (histórico — tela aposentada)
- **Props:** `orders: ServiceOrder[]` com `vehicle` eager loaded, `filters: { status: string }`
- **Componentes:** AppShellV2 + tabela placeholder
- **Filtro:** dropdown status (8 opções V0; FSM canônica entra US-OFICINA-003 ADR 0129)
- **Multi-tenant:** Global scope automático

## Não-goals V0

- ❌ NÃO implementar Kanban drag-drop (Sprint 4 — US-OFICINA-004 Vargas)
- ❌ NÃO implementar busca avançada / FIPE / CRLV (Sprint 5+)
- ❌ NÃO implementar export PDF "passaporte do veículo"
- ❌ NÃO implementar bulk actions

Foco V0: **arquitetura correta + multi-tenant Tier 0 enforce + Pest verde**. UX final espera primeiro cliente piloto reportar (ADR 0105 + ADR 0106).

## Pegadinhas

- Ziggy NÃO disponível — use template literal `` `/oficina-auto/veiculos/${id}` `` (skill criar-modulo §Pegadinhas)
- AppShellV2 lê shell.menu via Inertia shared props — não passar layout manual
- Status como string (não enum) — V0 deixa livre, validação no Controller via `in:` regra

## ServiceOrders/Index.tsx — Ordens de serviço (2026-12-22)

Protótipo: `prototipo-ui/cowork/Wagner/oficina-page.jsx` §Ordens. Contrato: `Index.charter.md` e
`Index.casos.md` (UC-OOS-01 a 07).

| Peça | Onde |
|---|---|
| Rota | `GET /oficina-auto/ordens-servico` → `ServiceOrderController@index` |
| Consulta, contagem e total | `Modules/OficinaAuto/Services/ListaDeOrdens.php` |
| Tabela | `…/ServiceOrders/_components/TabelaDeOrdens.tsx` |
| Gaveta da OS | `ServiceOrderRichSheet`, a mesma do Pátio |
| Testes | `ListaDeOrdensTest` (CT 100 ou lane do CI, ver `RUNBOOK-board.md` §5) · `tests/js/oficina-ordens.test.tsx` |

- **Props:** `filters` na hora; `ordens` (`pagina` + `total`), `contagens` e `mecanicos` por `Inertia::defer`.
- **Situação:** vale a etapa; OS fora do fluxo vale pelo `status`. Cancelada aparece só em Todas.
- **A receber:** OS em Pronto p/ retirar com venda em aberto, pelo contrato `CobrancaDasVendas` (uma
  pergunta por OS pronta com venda). Sem permissão, `contagens.receber` é `null` e a opção some.
- **Total:** soma no banco dos itens não excluídos do filtro inteiro. Mesma definição de
  `ServiceOrder::total_items`; o teste UC-OOS-03 confere os dois caminhos.

Diferenças de propósito em relação ao protótipo: páginas de 25, OS cancelada (o protótipo não tem) e o
mecânico em coluna curta, sem as iniciais e com travessão quando não há (nome inteiro ao passar o mouse).

## Vehicles/Index.tsx — Veículos (2026-12-23)

Protótipo: `prototipo-ui/cowork/Wagner/oficina-page.jsx` §Veiculos. Contrato: `Index.charter.md` e
`Index.casos.md` (UC-OVI-01 a 09).

| Peça | Onde |
|---|---|
| Rota | `GET /oficina-auto/veiculos` → `VehicleController@index` |
| Consulta, contagem e ficha | `Modules/OficinaAuto/Services/ListaDeVeiculos.php` (só leitura) |
| Tabela | `…/Vehicles/_components/TabelaDeVeiculos.tsx` |
| Texto da revisão | `…/Vehicles/_components/revisao.ts` |
| Testes | `ListaDeVeiculosTest` (CT 100 ou lane do CI) · `tests/js/oficina-veiculos.test.tsx` |

- **Props:** `filters` (`mostrar`, `q`) e `pode` na hora; `veiculos` e `contagens` por `Inertia::defer`.
- **Na oficina agora:** tem OS aberta. O `current_status` do cadastro não é lido.
- **Km:** o da última OS que o informou; sem nenhuma, o do cadastro.
- **Revisão:** vencida se o km ou a data marcada passou; em alerta até 3.000 km ou 30 dias antes.
- **Link antigo** com `?status=` abre em Todos.

Diferença de propósito em relação ao protótipo: páginas de 25.

**O que saiu da tela antiga e o que ficou no lugar (2026-12-23):**

| Saiu | No lugar |
|---|---|
| `KpiCard` (quatro cartões) | contagem em cada opção de "Mostrar" |
| `VehicleStatusBadge`, `pillLabel` (situação do cadastro) | coluna Agora, com a etapa da OS aberta |
| `EmptyVehicles` | vazio dentro da própria lista, com "Novo veículo" ou "Ver todos" |
| `Pagination`, `PageBtn`, `resolveMeta` | páginas no rodapé de `TabelaDeVeiculos` |
| `formatDateBR` | `diaBr` em `revisao.ts` e a data local da última visita |
| `onKey` | `tecla`, com "/" e "N" |
| `Row` (ficha) | `Dado`, que mostra "Não informado" quando falta |
