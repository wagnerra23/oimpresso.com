---
id: requisitos-oficina-auto-runbook-board
title: "RUNBOOK — Quadro (Kanban) de OS de Mecânica (OficinaAuto/ServiceOrders/Board)"
module: OficinaAuto
tela: OficinaAuto/ServiceOrders/Board
owner: W
status: ativo
last_validated: "2026-12-22"
related_adrs:
  - 0194-correcao-dominio-oficinaauto-martinho-mecanica-pesada
  - 0143-fsm-pipeline-live-prod-marco-2026-05-12
  - 0129-state-machine-canonica-fsm-rbac
  - 0093-multi-tenant-isolation-tier-0
preconditions:
  - "Seeder OficinaAutoFsmSeeder rodado pro business (cria processo oficina_mecanica_os)"
  - "Migration order_type enum estendido com 'mecanica'"
  - "Pelo menos 1 OS order_type='mecanica' com pipeline iniciado (current_stage_id em etapa do board)"
steps:
  - "Acessar /oficina-auto/ordens-servico/board (aba Pátio)"
  - "Arrastar card entre colunas → confirmar no diálogo → FSM executa a transição"
  - "Clicar card → drawer ServiceOrderRichSheet (FsmActionPanel + DVI + fotos)"
  - "OS sem pipeline aparece na coluna Recepção (in_pipeline=false) — abrir e iniciar pipeline"
---

# RUNBOOK — Pátio (quadro de OS de mecânica)

> **Tipo:** RUNBOOK MWART/Cowork-port (ADR 0104 §F1 + ADR 0114). Port do protótipo
> Cowork "oficina-page.jsx" (o wow da homologação Kamila), confirmado [W] 2026-06-02.
> **NÃO confundir** com o Kanban de caçamba (`ProducaoOficina/Index`) — vertical legado
> (ADR 0194). Este é o **fluxo real do carro** (caminhão entra pra reparo/troca de peça).

> **Renomeado 2026-07-16** — era `RUNBOOK-serviceorders-board.md`. A convenção canônica
> (`proibicoes.md §MWART` + `block-mwart-violation.mjs`) é `RUNBOOK-<tela-kebab>.md`, e o
> hook resolve a Page pelo nome do arquivo (`Board.tsx` → `board`), ignorando a subpasta —
> então o nome qualificado com `serviceorders-` NUNCA era encontrado e este RUNBOOK
> (que existe e cobre a tela desde 2026-06-02) não contava: editar `Board.tsx` batia em
> bloqueio como se o F1 PLAN não existisse. O nome novo alinha aos 4 irmãos do módulo
> (`RUNBOOK-create/edit/index/show.md`, todos planos). Sem referências a atualizar
> (`grep serviceorders-board` = 0 fora deste arquivo). Rename via `git mv` (histórico
> preservado); conteúdo inalterado.

## 1. O que esta tela faz

Quadro Kanban das Ordens de Serviço de **mecânica** (`order_type='mecanica'`), com
colunas = etapas reais do processo FSM **`oficina_mecanica_os`**:

`Recepção → Diagnóstico → Aguardando aprovação → Aguardando peças → Em execução → Pronto p/ retirar`

(terminais fora do quadro: Entregue, Cancelado, Garantia acionada).

Arrastar um card entre colunas **executa a transição de etapa de verdade** via FSM —
nunca um UPDATE direto.

## 2. Arquitetura (peças e onde vivem)

| Peça | Arquivo |
|---|---|
| Página | `resources/js/Pages/OficinaAuto/ServiceOrders/Board.tsx` |
| Cartão | `…/ServiceOrders/_components/board/ServiceOrderKanbanCard.tsx` |
| Coluna data-driven | `…/ServiceOrders/_components/board/ServiceOrderKanbanColumn.tsx` |
| Cor do ponto da etapa | `…/ServiceOrders/_components/board/boardTone.ts` |
| Prazo, aviso e faixa "Agora" | `…/ServiceOrders/_components/board/patio.ts` |
| Transições oferecidas | `…/ServiceOrders/_components/board/etapas.ts` |
| Fila | `…/ServiceOrders/_components/board/BoardFila.tsx` |
| Conferência, aprovação e pagamento do cartão | `Modules/OficinaAuto/Services/SituacaoNoPatio.php` |
| Controller | `Modules/OficinaAuto/Http/Controllers/ServiceOrderController@board` |
| Rota | `GET /oficina-auto/ordens-servico/board` (name `oficinaauto.orders.board`) |
| Processo FSM | `Modules/OficinaAuto/Database/Seeders/OficinaAutoFsmSeeder@seedMecanicaOsProcess` |
| Endpoint transição | `POST /oficina-auto/service-orders/{order}/fsm/execute` (ServiceOrderFsmActionController) |
| Reuso canon | `KanbanDndProvider`, `DragConfirmDialog`, `ServiceOrderRichSheet`, `MercosulPlate` (em `ProducaoOficina/_components/`) |

## 3. Contrato de dados (props)

O tipo é a fonte: `ServiceOrderCardData` (`ServiceOrderKanbanCard.tsx`) e `Props` (`Board.tsx`).
`process_seeded: false` mostra o aviso de quadro não configurado (rodar o seeder).

Campos que o `SituacaoNoPatio` acrescenta ao cartão:

| Campo | Vem de | Quando é `null` |
|---|---|---|
| `veiculo` | marca e modelo do veículo; sem eles, o tipo em português | OS sem veículo |
| `conferencia {feitos,total,falta[]}` | `StageGateEvaluator`, só itens que o sistema confere | etapa sem regra (Recepção, Aguardando peças) ou OS fora do fluxo |
| `aprovacao` | `ServiceOrder::approval_state` | fora de Aguardando aprovação |
| `cobranca {situacao,aberto}` | contrato `CobrancaDasVendas` (Financeiro; respeita a permissão de contas a receber) | fora de Pronto p/ retirar, ou OS sem venda |

O `kpis` continua no payload; a tela não o mostra mais ("valor em curso" vai para Ordens de serviço).

## 4. Forma aprovada ([W] 2026-12-22)

Protótipo `prototipo-ui/cowork/Wagner/oficina-page.jsx` §Patio e `oficina-fila.jsx`. Diferenças de
propósito em relação a ele:

1. **"Com a peça no balcão" fora da faixa**: não há dado de chegada de peça por OS.
2. **Lista** saiu do Pátio: a aba Ordens de serviço tem tela própria ([`RUNBOOK-index.md`](RUNBOOK-index.md)).
3. **Abas**: só Pátio, Ordens de serviço e Veículos. Aprovações, Agenda e Revisões entram com a rota.
4. **Ocupação dos boxes** no título de Em execução e **item crítico da vistoria** no cartão: já
   existiam em produção e foram mantidos.

## 5. Como rodar / validar (smoke)

```bash
# 1. Garantir processo FSM cadastrado pro business
php artisan db:seed --class="Modules\\OficinaAuto\\Database\\Seeders\\OficinaAutoFsmSeeder"

# 2. Migration enum order_type
php artisan migrate --path=Modules/OficinaAuto/Database/Migrations

# 3. Pest GUARD + smoke (MySQL — skip em SQLite por ADR 0101)
php artisan test Modules/OficinaAuto/Tests/Feature/ServiceOrderBoardTest.php
```

Smoke manual: criar OS tipo "Mecânica", abrir o card no quadro → "Iniciar pipeline" →
arrastar Recepção→Diagnóstico→…→Pronto p/ retirar, confirmando cada diálogo. Cada
transição grava `sale_stage_history` (auditável). data-testid: `so-card-{id}`,
`board-column-{stageKey}`, `board-count-{stageKey}`.

## 6. Guard rails (NÃO violar)

- **Multi-tenant Tier 0** (ADR 0093): `ServiceOrder` global scope + `SaleProcess`
  filtrado por `business_id`. Board nunca cruza tenant.
- **FSM canon** (ADR 0129/0143): transição SÓ via `ExecuteStageActionService`
  (flag-guarded). **Nunca** `update(['current_stage_id'=>…])`.
- **RBAC**: actions críticas (aprovação/conclusão/cancelamento) exigem role
  (mecanico/gerente). Fail-secure US-SELL-031.
- **Domínio**: vocabulário de **carro/reparo**, nunca caçamba/locação (m³, diária).

## 7. Pegadinhas conhecidas

- OS `order_type='mecanica'` **sem** `current_stage_id` cai na coluna Recepção com
  `in_pipeline=false` (drag desabilitado) — abrir o card e iniciar o pipeline.
- `STAGE_TRANSITIONS` em `etapas.ts` e `ACAO_DA_ETAPA` no `SituacaoNoPatio` espelham o seeder; se mudar etapas no seeder,
  atualizar o mapa (ou migrar pra derivação dinâmica de `/fsm/actions` — follow-up).
- Deploy prod + emissão fiscal real → **espera [W]** (build é reversível/autônomo CI).
