---
id: requisitos-crm-relatorios-parity
titulo: Paridade de migração — /crm/reports (Relatórios do CRM) Blade↔React
tipo: parity
status: active
owner: W
criado: '2026-10-13'
tela: /crm/reports
related:
  - ../_DesignSystem/PARITY-TEMPLATE.md
  - ./RUNBOOK-relatorios.md
related_adrs:
  - '0104-processo-mwart-canonico-unico-caminho'
  - '0093-multi-tenant-isolation-tier-0'
---

# Paridade — Relatórios do CRM (`/crm/reports`)

## Metadados

- **Tela React:** `Modules/Crm/Resources/js/Pages/Crm/Relatorios/Index.tsx` (F3 — ainda não existe)
- **Blade legado:** `Modules/Crm/Resources/views/reports/index.blade.php` + `report_javascripts.blade.php` + `leads_to_customer_details.blade.php`
- **Controller:** `Modules\Crm\Http\Controllers\ReportController`
- **Protótipo:** `prototipo-ui/cowork/Wagner/crm-blade-telas.jsx` → `Relatorios()`
- **Auditado em:** `2026-10-13` · **por:** [CL]

## Mapa campo-a-campo

| # | Feature do Blade | Na F3? | Evidência | Severidade se perdido | Defendido por |
|---|---|---|---|---|---|
| 1 | Sem `is_admin` → 403 | ✅ mesmo método | `index()` | **alta** | F2 baseline |
| 2 | Matriz "Acompanhamentos por usuário": usuário × status + Outros + total | ✅ | `followUpsByUser()` | **alta** | F2 baseline |
| 3 | Por usuário: só usuários do negócio da sessão, sem comissionado | ✅ mesma consulta | `users.business_id` + `is_cmmsn_agnt = 0` | **alta** | F2 baseline (T0) |
| 4 | Por usuário: filtro intervalo de datas (`start_datetime`) e categoria | ✅ | `start_date`/`end_date`/`followup_category_id` | média | F2 baseline |
| 5 | Por usuário: link "Ver" para a lista de acompanhamentos filtrada | ✅ | `editColumn('count_*')` | média | UC da F3 |
| 6 | Matriz "Acompanhamentos por contatos": contato (+ empresa) × status + Outros + total | ✅ | `followUpsContact()` | **alta** | F2 baseline (T0) |
| 7 | "Leads convertidos em cliente": usuário × total | ✅ | `leadToCustomerConversion()` | média | F2 baseline (T0) |
| 8 | Detalhe da conversão: contatos convertidos pelo usuário, mais recente primeiro | ✅ drawer PT-02 | `showLeadToCustomerConversionDetails()` | média | F2 baseline (T0) |
| 9 | Busca por nome nas matrizes | ✅ | `filterColumn` | baixa | UC da F3 |
| 10 | Protótipo: filtros no topo da página | ✅ (aplicados à matriz por usuário) | `Relatorios()` | baixa | UC da F3 |

## Achados (não corrigidos neste PR)

- **C1.** Os 4 endpoints ajax (`followUpsByUser`, `followUpsContact`, `leadToCustomerConversion`, `showLeadToCustomerConversionDetails`) não checam permissão: basta estar logado e mandar `X-Requested-With`. O `is_admin` do `index` só protege a casca. Ficam dentro do negócio da sessão.
- **C2.** A matriz por contato e a de conversão ignoram os filtros de data/categoria (a Blade só tem filtro na de usuário).
- **C3.** O protótipo pede `crm.view_reports`; o código usa `is_admin`. Escolher uma é decisão [W]; a F3 mantém `is_admin`.

## Fora de escopo da F3
Nenhuma escrita: a tela é só leitura.

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Crm/Relatorios/Index` → `prototipo-ui/cowork/Wagner/crm-blade-telas.jsx`, rota `crm-relatorios` do `app.jsx` (override `governance/design/targets/roles/Crm--Relatorios--Index.json`).
- **Vivo:** staging `345ac23a25`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=1. D0: contrato `governance/design/contracts/crm-relatorios.contract.json` (copy casou nos dois lados).
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Crm--Relatorios--Index/`): prod `0ede3f33835d` · design `cd7e21abb570` (sha256, 12 primeiros). Método e canário: [chamadas-parity.md](chamadas-parity.md#método-e-canário-da-sonda-2026-12-22).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D4 título · D6 cor (escuro, 3 marcas) | igual | título 22px / 600 | título 22px / 600 |
| D7 respiro acima do conteúdo | **diferente** | 20,5px | 36px |
| Tabela: `table-layout` | **diferente** | auto | fixed |
| Cabeçalho da tabela: tamanho · peso · espaçamento | **diferente** | 10,5px · 700 · 0,63px | 10px · 600 · 0,5px |
| Células | não medido | só a linha de vazio | linhas de exemplo |
| D9 seções do contrato · barra lateral · D1/D3/D5 | não medido | contrato: protótipo sem `data-contract` · shell: 0 elementos nos seletores · D1/D3/D5: não mecanizados | — |

O cabeçalho e o `table-layout` existem com a tabela vazia, por isso contam. As células, não: O tenant 98 do staging não tem registro nesta tela; a produção mostra só a linha "nenhum registro", e a sonda compara essa linha com as linhas de exemplo do protótipo. Os `DIVERGE` de coluna/célula do `--check` vêm daí e não contam como diferença.
