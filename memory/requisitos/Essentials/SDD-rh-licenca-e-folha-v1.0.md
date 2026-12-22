---
id: requisitos-essentials-sdd-rh-v1-0
slug: essentials-sdd-rh
title: "SDD — RH do Essentials: licença do pedido à apuração do Ponto, e a folha"
type: sdd
module: Essentials
status: ativo
owner: W
version: "1.0.0"
last_updated: "2026-12-22"
related_docs:
  - SPEC.md
  - SCOPE.md
  - BRIEFING.md
  - RUNBOOK-licencas.md
  - RUNBOOK-tipos.md
related_adrs:
  - 0014-essentials-pontowr2-integracao
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# SDD — RH do Essentials: licença e folha

> Primeiro SDD do RH. Derivado por leitura de código contra `origin/main` (`dae526b21d`, 2026-12-22).
> Âncoras são `caminho:linha` nessa árvore; se uma linha andar, re-localize pelo símbolo citado.
> Formato: [SDD-TEMPLATE](../_DesignSystem/SDD-TEMPLATE.md), o mesmo do SDD de Arquivos.

---

## §0 — Base empírica 🖐 curado (foto datada — 2026-12-22)

Fontes: (1) canon — `SPEC.md` (US-ESS-005/006/015/016/020), `SCOPE.md`, [ADR 0014](../../decisions/0014-essentials-pontowr2-integracao.md) com as emendas de 2026-09-24 e 2026-09-29, a decisão da folha em `proposals/` (§9 abaixo), `Licencas/Index.casos.md` e `Tipos.casos.md`; (2) código do módulo e do Ponto. Sem medição de produção nesta versão (volume de licenças ⬜ não-medido). O fluxo da folha → Financeiro foi procurado e **não existe** (§5.4).

---

## §1 — Visão geral ⚙️ derivado

O RH do Essentials guarda **tipos de licença, licenças, feriados e a folha gerencial**. Presença e escala são do Ponto desde 2026-09 ([SCOPE](SCOPE.md)). O Ponto **lê** a licença aprovada e o feriado na apuração; não há cópia do dado.

| Superfície | Onde |
|---|---|
| Tela de licenças | `/hrm/leave` → `EssentialsLeaveController` → `Pages/Essentials/Licencas/Index.tsx` |
| Tela de tipos | `/hrm/leave-type` → `EssentialsLeaveTypeController` → `Pages/Essentials/Tipos.tsx` |
| Saldo | `Modules/Essentials/Services/LeaveBalanceService.php` (`avaliar`, `:126`) |
| Leitura pelo Ponto | `Modules/Ponto/Services/ApuracaoService.php` (`aplicarLicencas`, `:614`) |
| Folha gerencial | `/hrm/payroll*` → `PayrollController` (Blade) + `PayrollTotalCalculator` |
| Modelo de verba CLT | tabelas `essentials_folha_*` (US-ESS-015), sem tela e sem leitor |

---

## §2 — Público-alvo e personas 🖐 curado

⬜ Não-verificado. Colaborador pede licença; admin do business aprova e cadastra tipos; quem cuida da folha usa a tela Blade. Persona formal é decisão [W].

---

## §3 — Governança aplicável ⚙️ derivado

| Tier 0 | Como morde aqui |
|---|---|
| Multi-tenant ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)) | o pedido confere que os colaboradores são do business (`EssentialsLeaveController.php:450`); o Ponto lê `EssentialsLeave`, que tem `HasBusinessScope`, e ainda filtra `business_id` (`ApuracaoService.php:620`) |
| Valor (regra mestre) | o total do contracheque é recalculado no servidor (`PayrollTotalCalculator`), nunca o do navegador |
| Teste | tenant fictício 98 contra o 99 ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)) |

---

## §4 — Design system aplicável ⚙️ derivado

Licenças e Tipos têm charter + casos ao lado do `.tsx`. A folha não tem tela Inertia nem charter (Blade). Este SDD é do fluxo; a forma fica com os charters.

---

## §5 — Arquitetura ⚙️ derivado

### 5.1 Camadas

```
Colaborador ──pedido──► EssentialsLeaveController::store
                          ├─ confirma colaboradores do tenant
                          ├─ LeaveBalanceService::avaliar (limite do tipo) ── 422 se estoura
                          ├─ status = pending · ref_no
                          └─ NewLeaveNotification → admins
Admin ──aprova/rejeita──► EssentialsLeaveController::changeStatus
                          ├─ se aprovar: LeaveBalanceService::avaliar de novo ── 422 se estoura
                          ├─ grava status + status_note
                          └─ LeaveStatusNotification → colaborador
Ponto (reapuração do dia) ─► ApuracaoService::aplicarLicencas ── lê essentials_leaves approved
                          └─ zera falta/atraso do dia; não credita minuto trabalhado
Folha gerencial (Blade) ─► PayrollController ── PayrollTotalCalculator ── transactions type=payroll
Modelo de verba CLT ─────► essentials_folha_* (só contrato, flag desligada)
```

### 5.2 Modelo de dados

| Tabela | Papel | Âncora |
|---|---|---|
| `essentials_leave_types` | tipo, limite por período, `ferias_clt` | `Modules/Essentials/Database/Migrations/2019_05_17_153306_create_essentials_leave_types_table.php:16` |
| `essentials_leaves` | pedido com período, motivo, `status` pending/approved/rejected | `Modules/Essentials/Database/Migrations/2019_05_17_175921_create_essentials_leaves_table.php:16` |
| `essentials_folha_rubricas` | verba do business | `Modules/Essentials/Database/Migrations/2026_10_27_100000_create_essentials_folha_modelo_verba_tables.php:29` |
| `essentials_folha_rubrica_vigencias` | incidência INSS/IRRF/FGTS por vigência | idem `:43` |
| `essentials_folha_competencias` | competência AAAA-MM | idem `:60` |
| `essentials_folha_itens` | item com proveniência | idem `:72` |

### 5.3 Fluxos críticos

**F1 — Pedir licença.** `store` (`EssentialsLeaveController.php:434`) confirma colaboradores do tenant (`:450`), põe `status = pending` (`:459`), avalia o saldo pelo tipo (`:473`) e recusa com 422 se estoura, gera `ref_no` (`:520`), grava e notifica todos os admins (`:531-533`).

**F2 — Aprovar ou rejeitar.** `changeStatus` (`:606`) lê `status`, `leave_id`, `status_note` (`:615`). Só na aprovação avalia o saldo de novo (`:624-629`), porque outra licença pode ter sido aprovada no meio. Grava (`:647-649`) e notifica o colaborador (`:655`).

**F3 — O Ponto abona o dia.** `ApuracaoService::aplicarLicencas` (`:614`) busca licença `approved` do colaborador que cobre a data (`:620-626`). Achou: tira as divergências `falta` e `atraso_acima_tolerancia` do dia e não credita trabalho. Leitura direta, sem Intercorrência materializada: se a licença for cancelada, a próxima reapuração corrige sozinha (comentário `:590-593`).

**F4 — Folha gerencial.** Blade em `/hrm/payroll*`; o total do contracheque vem do `PayrollTotalCalculator` (US-ESS-016). Sem INSS, IRRF, FGTS e eSocial.

**F5 — Modelo de verba CLT.** Tabelas `essentials_folha_*` (US-ESS-015) com flag `essentials.folha_clt.enabled` desligada (`Modules/Essentials/Config/config.php:10-12`). Nada lê essas tabelas hoje.

### 5.4 O que não está garantido hoje (LACUNAS — não é comportamento)

- **Folha → Financeiro não existe.** `git grep -i payroll -- Modules/Financeiro app/Observers` = 0. Pagar a folha não gera título a pagar. O comportamento em runtime não foi medido.
- **Folha não lê o Ponto.** A ADR 0014 (emenda 2026-09-29, tabela de donos) registra a folha como "lê horas do Ponto — bloqueada até o motor". O fluxo original da ADR, "horas_extras → `PayrollGroupTransaction`", nunca foi implementado.
- **Licença aprovada depois de apurada.** O Ponto só corrige na próxima reapuração do dia; não há gatilho na aprovação. ⬜ não-medido quanto tempo leva.
- **Compartilhamento e localidade.** Achados C2/A2 da auditoria de 2026-12-22 (documento e feriado aceitam id de outro business) estão em conserto nos lotes 1-3; não são do fluxo de licença.

---

## §6 — Casos de uso ⚙️ derivado + 🖐 [W] confere

> Ids de teste (UC-*) moram nos `casos.md`; aqui não se cria UC novo.

| CU | Ator · gatilho | Passos | Âncora |
|---|---|---|---|
| **CU-RH-01** Pedir licença | colaborador · tela de licenças | confere tenant → avalia saldo → `pending` → avisa admins | `EssentialsLeaveController.php:434-533` · `Licencas/Index.casos.md` |
| **CU-RH-02** Pedido que estoura o limite é recusado | colaborador | `LeaveBalanceService::avaliar` → 422 com a mensagem | `:473` · `HrmLicencaTest` UC-HRM-03 |
| **CU-RH-03** Aprovar com saldo reconferido | admin | reavalia saldo → grava → avisa colaborador | `:606-655` · `HrmLicencaTest` UC-HRM-09 |
| **CU-RH-04** Licença aprovada abona o dia no Ponto `[T0]` | apuração do Ponto | lê `approved` do mesmo business → tira falta/atraso | `ApuracaoService.php:614-640` · `LicencaAbonaDiaContratoTest` |
| **CU-RH-05** Tipo marca "conta como férias" | admin · tela de tipos | grava `ferias_clt`; o Ponto usa nas férias CLT (US-PONTO-018) | `EssentialsLeaveTypeController.php:339` |
| **CU-RH-06** Contracheque somado no servidor | quem cuida da folha · Blade | total recalculado, valor do navegador ignorado | `PayrollTotalCalculator` · `CalculoValorPayrollTest` |

---

## §7 — Requisitos não-funcionais ⚙️ derivado

Listas de licença e tipos usam `Inertia::defer`. Sem meta de tempo medida (⬜).

## §8 — Estratégia de qualidade ⚙️ derivado

Testes no CT 100, tenant 98 contra 99: `HrmLicencaTest`, `MultiTenantLeaveTest`, `HrmTiposIndexTest`, `FolhaModeloVerbaContratoTest`, `CalculoValorPayrollTest`, e no Ponto `LicencaAbonaDiaContratoTest`.

## §9 — Riscos e dívidas 🖐 curado

- **A decisão da folha não tem número de ADR.** `proposals/2026-09-05-folha-com-encargos-modelo-e-fronteira.md` está com `status: aceito` e `decided_at: '2026-09-05'`, mas mora em `proposals/`. Decide cálculo in-house e a fronteira (não declara ao eSocial). Promover a ADR numerada é decisão [W].
- **Pergunta repetida.** `proposals/2026-10-26-ponto-rh-decisoes-legais.md` (`status: proposal`) pergunta de novo se a folha para em F0 ou segue para F1/F2. Isso conflita com a decisão aceita de 2026-09-05. Cabe ao [W] fechar a pergunta.
- **Pendência caduca na ADR 0014.** A linha "Pendente: observer EssentialsLeave → Intercorrencia" (`0014-essentials-pontowr2-integracao.md:83`) caducou: o Ponto lê a licença direto (F3), por escolha registrada no comentário de `ApuracaoService.php:590-593`. A ADR é aceita e append-only; não foi editada. O registro fica aqui até uma emenda datada.
- **Dado de presença e turno no Essentials.** `essentials_attendances` e `essentials_shifts` ainda não migraram para o Ponto (PR próprio, ver SCOPE).

## §10 — Roadmap 🖐 [W] prioriza

1. Promover a decisão da folha a ADR numerada e fechar a pergunta F0/F1/F2.
2. Motor CLT (lê `essentials_folha_*` e as horas do Ponto).
3. Ponte folha → título a pagar no Financeiro (US própria, com dupla prova de valor).

## §11 — Referências ⚙️ derivado

[SPEC](SPEC.md) · [SCOPE](SCOPE.md) · [BRIEFING](BRIEFING.md) · [ADR 0014](../../decisions/0014-essentials-pontowr2-integracao.md) · [decisão da folha](../../decisions/proposals/2026-09-05-folha-com-encargos-modelo-e-fronteira.md) · [decisões legais do Ponto e RH](../../decisions/proposals/2026-10-26-ponto-rh-decisoes-legais.md) · [SDD do Ponto](../Ponto/SDD-espelho-e-jornada-v1.0.md)
