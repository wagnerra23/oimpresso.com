---
module: Restaurante
purpose: "Operação de restaurante: cozinha, pedidos do atendente, mesas, modificadores e reservas, liberada por empresa pelo pacote restaurante_module. Decidido pela ADR 0503 em 2026-12-17 (emenda da ADR 0277 §4, que mandava erradicar)."
migracao_ui: "telas React no módulo (Modules/Restaurante/Resources/js/Pages/Restaurante); as Blades ainda respondem com a flag desligada e saem no PR seguinte (US-REST-003)"
contains:
  - "DataController"
  - "InstallController"
  - "RestauranteAcesso + RestauranteLiberado — regra única de acesso: pacote restaurante_module e permissão restaurante.access — ADR 0503"
  - "RestauranteNaJana — conexão com a Jana sem ajustes próprios (ADR 0501)"
  - "KitchenController — cozinha (/modules/kitchen) — US-REST-002"
  - "OrderController — pedidos do atendente (/modules/orders) — US-REST-002"
  - "TableController — mesas (/modules/tables) — US-REST-002"
  - "ModifierSetsController — conjuntos de modificadores (/modules/modifiers) — US-REST-002"
  - "BookingController — reservas (/bookings) e reservas no calendário da home pelo DataController — US-REST-002"
  - "Menu Restaurante (grupo RESTAURANTE, um item por tela) com as telas ligadas em Recursos do negócio — US-REST-002"
not_contains:
  - "Endpoints que o PDV usa (mesas e garçons no PDV, PIN do atendente, modificadores do produto) → núcleo (app/Http/Controllers/Restaurant/DataController e ProductModifierSetController)"
  - "Chaves de Recursos do negócio (kitchen, tables, modifiers, booking, service_staff) → núcleo (business.enabled_modules)"
  - "Tabelas do restaurante (res_tables, bookings, colunas res_* de transactions) → núcleo; o módulo não cria nem apaga tabela"
depends_on: []
db_tables_owned: []
db_tables_consumed:
  # O módulo não tem tabela própria. As telas leem pelos Models do núcleo (ResTable, Booking, Transaction), filtrados pela empresa da sessão.
  - res_tables
  - bookings
owner: wagner
status: em construção
url_prefixes:
  - /restaurante/install (instalação 1-clique)
  - /modules/kitchen e /modules/refresh-*-list (cozinha) — US-REST-002
  - /modules/orders e /modules/print-line-order (pedidos do atendente) — US-REST-002
  - /modules/tables (mesas) — US-REST-002
  - /modules/modifiers (modificadores) — US-REST-002
  - /bookings (reservas) — US-REST-002
---

# Modules/Restaurante

## Por que existe

O [W] decidiu em 2026-12-17 manter o Restaurante como módulo, em vez de apagá-lo
([ADR 0503](../../decisions/0503-restaurante-vira-modulo-emenda-0277.md)).

## Fronteira

O módulo é dono das telas de operação de restaurante e da regra de acesso por pacote. O PDV, as chaves de
"Recursos do negócio" e as tabelas seguem no núcleo.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0503](../../decisions/0503-restaurante-vira-modulo-emenda-0277.md) · [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
