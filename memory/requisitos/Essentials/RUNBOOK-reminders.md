---
last_validated: "2026-12-22"
slug: runbook-reminders
title: "RUNBOOK — /essentials/reminder (Lembretes)"
type: runbook
module: Essentials
page: /essentials/reminder
component: resources/js/Pages/Essentials/Reminders/Index.tsx
status: rascunho
updated_at: 2026-12-22
version: 0.1
owner: W
---

# RUNBOOK — /essentials/reminder (Lembretes)

> **F1 PLAN do MWART** ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) para tela que
> **já está em React**. Criado na auditoria do Essentials (2026-12-22): a tela foi editada na onda F (#12355)
> sem RUNBOOK, e o hook `block-mwart-violation` exige um antes de qualquer edição.
> Tela: `Essentials/Reminders/Index`. Contrato: [`Index.charter.md`](../../../resources/js/Pages/Essentials/Reminders/Index.charter.md)
> + [`Index.casos.md`](../../../resources/js/Pages/Essentials/Reminders/Index.casos.md). US: US-ESS-008.

## 1. Estrutura

- Controller: `Modules/Essentials/Http/Controllers/ReminderController.php` (`index`, `store`, `update`, `destroy`; `show` não renderiza tela).
- Validação: `StoreReminderRequest` e `UpdateReminderRequest` em `Modules/Essentials/Http/Requests/`.
- Rota: `Route::resource('reminder', ...)->only([...])` em `Modules/Essentials/Routes/web.php`.
- Props: `reminders` em `Inertia::defer` (onda F-backend, #12364); `repeats` vai no primeiro render.
- Forma: grade do mês, como no protótipo. A emenda de 2026-09-09 do charter revogou a "listagem no lugar do calendário".

## 2. Regras que a tela segue

- Cada pessoa vê, edita e apaga só os próprios lembretes: filtro por `business_id` e `user_id` em `listarLembretes`, `update` e `destroy`.
- O lembrete não manda e-mail nem sincroniza com agenda externa.

Fora de escopo: lembrete para outra pessoa, notificação por e-mail ou WhatsApp.

## 3. Multi-tenant Tier 0 ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))

O escopo por `business_id` e por usuário é do controller; a Page não filtra tenant.
Prova: `tests/Feature/Essentials/RemindersIndexContratoTest.php` (UC-EREM-01..05; o UC-EREM-02 é `[T0]`).

## 4. QA (F4)

Testes no CT 100, nunca na máquina local. Smoke de tela em biz=1 (nunca biz=4): abrir, criar um lembrete,
mudar de mês na grade, editar e apagar; entrar com outro usuário do mesmo business e conferir que o lembrete não aparece.
