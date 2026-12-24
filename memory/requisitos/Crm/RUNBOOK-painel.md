---
title: "RUNBOOK — Painel do CRM (/crm/dashboard)"
module: Crm
tela: Crm/Painel/Index
owner: W
status: ativo
last_validated: "2026-12-22"
related_adrs:
  - '0104-processo-mwart-canonico-unico-caminho'
  - '0093-multi-tenant-isolation-tier-0'
  - '0358-doutrina-de-teste-tenant-98-supersede-0101'
---

# RUNBOOK — Painel do CRM (`/crm/dashboard`)

> US-CRM-062 · thread Crm/04 (Blade → Inertia, PT-04 Dashboard).
> Charter: `Modules/Crm/Resources/js/Pages/Crm/Painel/Index.charter.md` · casos: `Index.casos.md` ao lado.
> Não confundir com o início do portal do contato (`/contact/contact-dashboard`), que tem `RUNBOOK-portal-painel.md`.

## 1. Tela
- **Inertia:** `Modules/Crm/Resources/js/Pages/Crm/Painel/Index.tsx`.
- **Controller:** `Modules\Crm\Http\Controllers\CrmDashboardController@index` → `painelInertia()`. Com `?classico=1` volta a tela Blade.
- **Rota:** `GET /crm/dashboard` (`Modules/Crm/Routes/web.php`).
- **Props:** `periodo` e `periodos` vêm direto. `pessoal` é deferida. `negocio` é deferida e só existe para Admin (`CrmUtil::is_admin`); para os outros vem `null`.
- **Período:** `?periodo=` (padrão `tudo`) recorta no servidor os números de fluxo (UC-CRMPAI-08).
- Não há gráfico: o painel tem KPIs e tabelas (`CrmMini`).

## 2. Como liberar para uma empresa
1. O módulo CRM precisa estar no pacote da empresa (`crm_module`).
2. As seções pessoais seguem a permissão: acompanhamentos com `crm.access_all_schedule` ou `crm.access_own_schedule`, leads com `crm.access_all_leads` ou `crm.access_own_leads`.
3. As chamadas dependem da config `constants.enable_crm_call_log`.
4. O quadro do negócio é só para Admin.

## 3. Testes
- `Modules/Crm/Tests/Feature/CrmPainelContratoTest.php` (UC-CRMPAI-01..08), na lane `verticais-pest` (MySQL, tenant 98 × 99).

## 4. Pegadinhas
- Toda contagem é do `business_id` da sessão (UC-CRMPAI-02/03). Quem não vê uma seção não recebe o dado: o servidor não manda, não é a tela que esconde.
- Um KPI abre a lista que ele resume (UC-CRMPAI-07). Se o link muda, muda o caso.
