---
id: requisitos-restaurante-briefing
module: Restaurante
status: deprecated
status_nota: "telas apagadas (Blade e React) por decisão [W] 2026-12-17; tabelas e dados ficam"
updated_at: "2026-12-17"
owner: W
related_adrs:
  - '0104-processo-mwart-canonico-unico-caminho'
  - '0093-multi-tenant-isolation-tier-0'
  - '0277-rota-migracao-blade-ondas-completude'
---

# BRIEFING — `Restaurante`

> **Função única:** resumo executivo e índice. O BRIEFING aponta para os donos; não recopia RUNBOOK, charter, casos ou contratos de tela.
> **Contrato:** `scripts/memory-schemas/briefing.schema.json`.

## O que é

As telas de operação de restaurante do núcleo (UltimatePOS): mesas, modificadores, reservas, cozinha e pedidos do
atendente. Não é módulo `Modules/<X>`: os controllers vivem em `app/Http/Controllers/Restaurant/` e a regra de pedido
aberto em `app/Utils/RestaurantUtil.php`.

## Estado atual

**Telas apagadas em 2026-12-17, por decisão [W].** Cozinha (`/modules/kitchen`), pedidos (`/modules/orders`), mesas
(`/modules/tables`), modificadores (`/modules/modifiers`) e reservas (`/bookings`) saíram nas duas versões, Blade e React,
com rotas, itens de menu, flags `useV2Restaurante*` e o evento "Reservas" do calendário da home. É o "erradicar, não
migrar" da [ADR 0277 §4](../../decisions/0277-rota-migracao-blade-ondas-completude.md), agora com a confirmação [W] que
ela pedia antes de apagar views.

**O que fica, e por quê:**

- **Tabelas e dados** (`res_tables`, `bookings`, colunas `res_*` de `transactions` e `transaction_sell_lines`, produtos
  `type=modifier`). Migration de drop é outra decisão [W].
- **Endpoints que o PDV chama:** `/modules/data/get-pos-details`, `/modules/data/check-staff-pin`,
  `/modules/product-modifiers/*` e `/modules/add-selected-modifiers` (`DataController` e `ProductModifierSetController`),
  mais `restaurant.partials.pos_table_dropdown` e `invoice_layout`.
- **As chaves de "Recursos do negócio"** (`kitchen`, `tables`, `booking`, `modifiers`, `service_staff`). `service_staff`
  também alimenta o relatório de atendentes e o PDV; as outras quatro seguem lidas pelo PDV antigo. Tirar as caixas da
  tela de configuração é decisão à parte.

**Medição antes de apagar** (produção, só leitura, 90 dias até 17/12, só contagem):

| O quê | Resultado |
|---|---|
| Reservas criadas | 0 (nenhuma reserva na base, em nenhuma empresa) |
| Vendas com mesa, garçom ou situação de cozinha | 0 |
| Itens com situação de cozinha ou atendente | 0 |
| Itens com modificador | 0 |
| Mesas cadastradas | 1, na biz=1 (interna) |
| Conjuntos de modificadores | 1, na biz=1, criado em 2022 |
| Empresas com alguma chave do restaurante ligada | 1, 2, 4, 5 e 43. Das que tiveram venda em 90 dias, só a 1 e a 4; a biz=4 tem só `service_staff` e 0 uso |

Censo `blade-migration-census.mjs`: híbridos **80 → 75**, endpoints Blade **291 → 281**.

## Portas canônicas

- **Herança geral:** [`../_Geral/BRIEFING.md`](../_Geral/BRIEFING.md)
- **Runbooks (arquivados, registro histórico):** [`RUNBOOK-mesas.md`](RUNBOOK-mesas.md) · [`RUNBOOK-reservas.md`](RUNBOOK-reservas.md) · [`RUNBOOK-cozinha.md`](RUNBOOK-cozinha.md) · [`RUNBOOK-pedidos.md`](RUNBOOK-pedidos.md) · [`RUNBOOK-modificadores.md`](RUNBOOK-modificadores.md)

## Próxima ação verificável

- Nenhuma tela a manter. Pendências que são decisão [W]: drop das tabelas e tirar as quatro caixas de "Recursos do negócio".

## Regra de manutenção

1. Mudou comportamento de uma tela: atualize o RUNBOOK, o charter e os casos dela; aqui só o ponteiro.
2. Tela nova do restaurante exige decisão [W] nova: a de 2026-12-17 apagou as telas.
