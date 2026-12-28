---
title: "RUNBOOK — Leads, lista e kanban (/crm/leads)"
module: Crm
tela: Crm/Leads/Index
owner: W
status: ativo
last_validated: "2026-12-22"
related_adrs:
  - '0104-processo-mwart-canonico-unico-caminho'
  - '0093-multi-tenant-isolation-tier-0'
  - '0358-doutrina-de-teste-tenant-98-supersede-0101'
---

# RUNBOOK — Leads (`/crm/leads`)

> US-CRM-060 · thread Crm/02 (Blade → Inertia) e CRM-23/25 (kanban e conversão na tela nova).
> Charter: `Modules/Crm/Resources/js/Pages/Crm/Leads/Index.charter.md` (status `draft`) · casos: `Index.casos.md` ao lado.
> "Lead" aqui é `contacts.type = 'lead'`. Não é o lead do Funil (`crm_deals` na etapa Lead, US-CRM-092/096). Hoje são dois conceitos sem documento que os reconcilie, e a reconciliação é decisão do [W].

## 1. Tela
- **Inertia:** `Modules/Crm/Resources/js/Pages/Crm/Leads/Index.tsx`, com `_components/LeadsKanban.tsx` (quadro por estágio) e `_components/ConverterLead.tsx` (janela de conversão).
- **Controller:** `Modules\Crm\Http\Controllers\LeadController`. `index` monta a lista, e `postLifeStage` e `convertToCustomer` atendem o arraste e a conversão.
- **Rotas** (`Modules/Crm/Routes/web.php`): `Route::resource('leads', …)`, `GET lead/{id}/post-life-stage`, `GET lead/{id}/convert`.
- **Vistas:** a lista paginada (25), `?vista=kanban` (o mesmo escopo em quadro, prop `kanban`), `?classico=1` e `?lead_view=kanban` (tela Blade antiga, que ainda hospeda o formulário legado).
- **Criar e editar** abrem `Cliente/Create` e `Cliente/Edit` (`LeadController@create/edit`), não uma tela própria de lead.

## 2. Como liberar para uma empresa
1. O módulo CRM precisa estar no pacote da empresa (`crm_module`, camada 1).
2. Em `/roles/{id}/edit`, marque `crm.access_all_leads` (vê todos) ou `crm.access_own_leads` (vê só os seus). Sem uma das duas a rota responde 403.

## 3. Testes
- `Modules/Crm/Tests/Feature/CrmLeadsContratoTest.php` (UC-CRMLD-01..18), `CrmLeadsListQueryTest.php` e `CrmLeadShowEscopoTest.php`, na lane `verticais-pest` (MySQL, tenant 98 × 99). Em SQLite pulam: leia as *assertions*, não o "0 failed".

## 4. Pegadinhas
- O Inertia manda `X-Requested-With` junto do `X-Inertia`. Com `ajax()` sozinho, a visita cai no DataTables (§5 2026-09-08), e o controller testa os dois cabeçalhos.
- Arrastar ou converter só alcança lead que o usuário vê (`leadQuery`) e estágio da própria empresa (UC-CRMLD-16/17).
- Converter é só trocar `type` para `customer` (`convertToCustomer`). Não cria venda nem inicia a FSM: a US-CRM-020 é proposta.
