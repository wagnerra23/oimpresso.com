---
last_validated: "2026-12-22"
slug: runbook-holidays
title: "RUNBOOK — /hrm/holiday (Feriados)"
type: runbook
module: Essentials
page: /hrm/holiday
component: resources/js/Pages/Essentials/Holidays/Index.tsx
status: rascunho
updated_at: 2026-12-22
version: 0.1
owner: W
---

# RUNBOOK — /hrm/holiday (Feriados)

> **F1 PLAN do MWART** ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) para tela que
> **já está em React**. Criado na auditoria do Essentials (2026-12-22): a tela foi editada na onda F (#12355)
> sem RUNBOOK, e o hook `block-mwart-violation` exige um antes de qualquer edição.
> Tela: `Essentials/Holidays/Index`. Contrato: [`Index.charter.md`](../../../resources/js/Pages/Essentials/Holidays/Index.charter.md)
> + [`Index.casos.md`](../../../resources/js/Pages/Essentials/Holidays/Index.casos.md).

## 1. Estrutura

- Controller: `Modules/Essentials/Http/Controllers/EssentialsHolidayController.php` (`index`, `store`, `update`, `destroy`; `create`, `show` e `edit` não renderizam tela).
- Validação: `Modules/Essentials/Http/Requests/StoreHolidayRequest.php` (a mesma para criar e editar).
- Rota: `Route::resource('/holiday', 'EssentialsHolidayController')` em `Modules/Essentials/Routes/web.php`.
- Props: `holidays` e `locations` em `Inertia::defer`; `filtros` e `can_manage` vão no primeiro render.
- Quem mais lê a tabela `essentials_holidays`: o Painel do RH (`DashboardController`) e o `CalendarioDaEmpresaService`, que a Produção usa para prazo em dias úteis (US-PCP-028). Mudar o formato do dado quebra esses dois.

## 2. Regras que a tela segue

- Todos do business veem a lista; só admin (`ModuleUtil::is_admin`) cria, edita e apaga.
- Quem não tem acesso a todas as localidades vê os feriados das suas lojas e os feriados sem loja (`location_id` nulo).
- O filtro De/Até roda no servidor, sobre `start_date`.

Fora de escopo: importar feriados nacionais, recorrência anual, calendário em grade.

## 3. Multi-tenant Tier 0 ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))

O escopo por `business_id` é do controller (index, update, destroy) e do `HasBusinessScope` da entidade; a Page não filtra tenant.
Prova: `Modules/Essentials/Tests/Feature/HolidaysIndexContratoTest.php` (UC-EHOL-01..05).

Ponto aberto na auditoria de 2026-12-22 (achado A2): `StoreHolidayRequest` aceita `location_id` de loja de outro business,
porque `exists:business_locations,id` não filtra por `business_id`. A correção é de código, fora deste RUNBOOK.
Antes de mexer na validação, confira no `main` se o lote de isolamento já fechou isso.

## 4. QA (F4)

Testes no CT 100, nunca na máquina local. Smoke de tela em biz=1 (nunca biz=4): abrir como admin, criar, editar e apagar um feriado;
abrir como usuário sem admin e conferir que os botões não aparecem e que o POST volta 403.
