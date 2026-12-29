---
id: requisitos-repair-sdd-fluxo-os-v1-0
slug: repair-sdd-fluxo-os
title: "SDD — Fluxo da OS de reparo de ponta a ponta (domínio Repair)"
type: sdd
module: Repair
status: ativo
owner: W
version: 1.0.0
last_updated: "2026-12-22"
related_docs:
  - SPEC.md
  - SPEC-FSM-WIREUP.md
  - ARCHITECTURE.md
  - SCOPE.md
  - BRIEFING.md
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0129-state-machine-canonica-fsm-rbac
  - 0143-fsm-pipeline-live-prod-marco-2026-05-12
  - 0192-auto-faturar-os-venda-jobsheet-observer
---

# SDD — Repair: o fluxo da OS de ponta a ponta

> **Por que este doc existe:** a auditoria do Repair de 2026-12-22 achou o fluxo espalhado entre a
> ADR 0192, o SPEC-FSM-WIREUP, comentários do Observer e o BRIEFING, e achou que **as duas máquinas
> de estado da OS não se falam**. Este SDD descreve o que o código faz hoje (`main` de 2026-12-22) e
> marca onde ele diverge da ADR. Não escolhe qual das duas é a verdade: isso é a decisão **W1** do [W].

---

## §0 — Base empírica 🖐 curado (foto datada — 2026-12-22)

Lido do código, não de produção. **Não medido:** qual das duas máquinas de estado os usuários movem
em produção, e quantas OS têm `current_stage_id` preenchido.

---

## §1 — Visão geral ⚙️ derivado

| Passo | Rota / gatilho | Código | Grava |
|---|---|---|---|
| Abrir a OS | `POST /repair/job-sheet` | `JobSheetController@store` | `repair_job_sheets` com `status_id`; `current_stage_id` nasce vazio |
| Pôr no FSM (opcional) | `POST /repair/job-sheets/{id}/fsm-start-pipeline` | `RepairFsmActionController@startPipeline` | `current_stage_id` = etapa inicial |
| Avançar etapa FSM | `POST /repair/job-sheets/{id}/fsm-action` | `RepairFsmActionController@execute` → `ExecuteStageActionService` | `current_stage_id` + `sale_stage_history` |
| Mudar status legado | edição da OS, `updateStatus` ou arrasto no Kanban (`POST /repair/producao-oficina/{id}/move`) | `JobSheetController@update` / `@updateStatus` / `ProducaoOficinaController@move` | `status_id` |
| Lançar peças | `POST /repair/job-sheet/save-parts/{id}` | `JobSheetController@saveParts` | `repair_job_sheets.parts` (lista; **sem** baixa de estoque) |
| Gerar a venda | `status_id` vira um status com `is_completed_status` | `JobSheetObserver@updated` → `VendaDaOs::criar` | `transactions` (`type=sell`, `os_ref=OS-{id}`), linhas, baixa de estoque |
| Reabrir | `status_id` sai de status concluído | `JobSheetObserver` → `VendaDaOs::desfazer` | venda e título cancelados, peças voltam; na OS concluída no fluxo com reserva, a peça usada segue baixada (UC-JSP-12) |
| Cobrar | folha da OS | `JobSheetController@show` → `CobrancaDasVendas` (Financeiro) | só leitura: situação do título |
| Cliente consulta | `/consulta-os/{codigo}/buscar` | `Modules/ConsultaOs` → `RepairConsultaOsRepository` | só leitura: status legado da OS |

---

## §2 — Público-alvo e personas 🖐 curado

⬜ **Não-verificado.** Por papel, do RBAC do FSM (`FsmProcessoOsReparoPadraoSeeder`): recepção,
técnico, vendedor, estoque, logística e gerente. O cliente da oficina só aparece no portal.

---

## §3 — Governança aplicável ⚙️ derivado

| Tier 0 que morde aqui | Como |
|---|---|
| **Multi-tenant** ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)) | `JobSheet` usa `HasBusinessScope`; o Observer procura status e venda pelo `business_id` da OS; `VendaDaOs` ignora peça de outra empresa; o portal filtra pela empresa da URL |
| **FSM** ([ADR 0143](../../decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md)) | `GuardsFsmTransitions` bloqueia UPDATE direto em `current_stage_id`; só o `ExecuteStageActionService` muda a etapa |
| **Valor e estoque** (regra mestre, `proibicoes.md`) | a venda da OS mexe nos dois; mudança aqui exige dupla prova e antes → depois aprovados pelo [W] |

---

## §4 — Design system aplicável ⚙️ derivado

Telas do fluxo e seus charters: `JobSheet/Create`, `JobSheet/Edit`, `JobSheet/Show` (painel FSM e
seção Cobrança), `JobSheet/AddParts`, `ProducaoOficina/Index` (Kanban). Cada charter declara o seu
RUNBOOK (`related_runbook`).

---

## §5 — Arquitetura ⚙️ derivado

### 5.1 As duas máquinas de estado

```
            ┌──────────── status_id (repair_statuses, por empresa) ─────────────┐
 edição ───►│ JobSheetController@update · @updateStatus                         │──► JobSheetObserver
 Kanban ───►│ ProducaoOficinaController@move                                    │      └► VendaDaOs (venda + estoque)
            └───────────────────────────────────────────────────────────────────┘    RepairStatusChanged (SMS/e-mail/WhatsApp)
                                                                                      ConsultaOs (o que o cliente vê)

            ┌──────────── current_stage_id (FSM os_reparo_padrao, 13 etapas) ───┐
 painel ───►│ RepairFsmActionController → ExecuteStageActionService             │──► sale_stage_history
 FSM        └───────────────────────────────────────────────────────────────────┘      └► IndicadoresOsService (Painel)
```

Nenhum código copia uma para a outra: `app/Domain/Fsm` não toca `status_id`, e o Observer só olha
`status_id`. A OS pode estar "Entregue ao cliente" no FSM e "Em execução" no status legado.

### 5.2 Modelo de dados

| Tabela | Papel no fluxo |
|---|---|
| `repair_job_sheets` | a OS: `status_id`, `current_stage_id`, `parts`, `estimated_cost`, `retrabalho_tipo` |
| `repair_statuses` | status legado por empresa; `is_completed_status` decide a venda |
| `sale_processes` / `sale_process_stages` / `sale_stage_history` | FSM (ADR 0143); `transaction_id` guarda o id da OS no processo do Repair |
| `transactions` | a venda da OS (`repair_job_sheet_id`, `os_ref`) |

### 5.3 A venda da OS

`VendaDaOs::calcular` soma o serviço (`estimated_cost`) e as peças de `parts`, cada peça pelo preço do
grupo do cliente, senão do grupo do local, senão o preço de venda. OS de garantia
(`retrabalho_tipo = garantia`) baixa a peça e não cobra. Falta de saldo não trava: o saldo fica negativo.
Decisão [W] de 2026-12-21, [#12936](https://github.com/wagnerra23/oimpresso.com/pull/12936).

Idempotência: o Observer não cria se já houver venda ativa da OS (por `repair_job_sheet_id` **ou**
`os_ref`, sempre no `business_id` da OS). Por isso a venda aberta à mão no PDV
(`/pos/create?sub_type=repair&job_sheet_id=`) impede a segunda.

Reabrir desfaz pelo cancelamento do núcleo (`CancelamentoDaVenda`): venda e título cancelados, peças
de volta. Venda com dinheiro recebido não cancela (`VendaNaoCancelavelException`) e fica.

Falha ao criar a venda é logada e **não** desfaz a troca de status.

### 5.4 Onde o código diverge da ADR 0192 — decisão W1 pendente

| | ADR 0192 (aceita, 2026-05-25) | Código (`JobSheetObserver`, 2026-12-22) |
|---|---|---|
| Gatilho | `wasChanged('current_stage_id')` e a etapa `entregue_completo` | `wasChanged('status_id')` e status com `is_completed_status` |
| Efeito | concluir pelo painel FSM gera a venda | concluir pelo painel FSM **não** gera venda; só a edição, o `updateStatus` e o Kanban geram |

O docblock do Observer cita a ADR 0192 para o gatilho por `status_id`, e a ADR descreve o outro. Este
SDD não escolhe. **Decisão W1, do [W]:** qual campo é a verdade da OS, e se um deve seguir o outro.
Até lá, nenhum documento deve afirmar que o FSM fatura a OS.

---

## §6 — Casos de uso ⚙️ derivado + 🖐 [W] confere

> Derivados do código. A coluna Teste cita o arquivo em `Modules/Repair/Tests/Feature/`; nenhum
> `casos.md` cita estes CU ainda.

#### CU-REPA-01 — Abrir a OS

Recepção abre a OS com cliente, aparelho, defeito e tipo de atendimento. Nasce com `status_id` e sem
etapa FSM. Teste: `JobSheetCreateContratoTest`.

#### CU-REPA-02 — Mover a OS pelo status legado

Pela edição, pelo `updateStatus` ou pelo arrasto no Kanban. Dispara `RepairStatusChanged` na edição,
e o aviso ao cliente sai por SMS/e-mail (se marcado) e WhatsApp (se o status tiver a marca).
Testes: `JobSheetEditContratoTest`, `ProducaoOficinaRefactorTest`, `ClienteAcompanhaStatusContratoTest`.

#### CU-REPA-03 — Mover a OS pelas etapas FSM

Iniciar o pipeline e executar ações com permissão por papel; tudo no `sale_stage_history`. Não muda
`status_id` nem gera venda (ver §5.4). Testes: `RepairFsmActionControllerTest`, `Wave25RepairFsmCanonExpandedTest`.

#### CU-REPA-04 — Lançar as peças da OS

As peças ficam na OS e só baixam o estoque quando a venda nasce. Teste: `JobSheetAddPartsContratoTest`
(UC-JSP-*).

#### CU-REPA-05 — Gerar a venda ao concluir

Status legado concluído → venda com serviço e peças, baixa de estoque, uma só por OS. Testes:
`JobSheetObserverTest`, `VendaDaOsContratoTest`.

#### CU-REPA-06 — Reabrir a OS concluída

Desfaz a venda e devolve as peças, salvo dinheiro recebido. Teste: `VendaDaOsContratoTest`.

#### CU-REPA-07 — Ver a cobrança na folha da OS

Situação do título e caminho até ele; quem não vê contas a receber não vê valor. Teste:
`JobSheetShowContratoTest` (UC-JSS-08/09).

#### CU-REPA-08 — O cliente consulta a OS

No portal do ConsultaOs, por empresa na URL; vê o **status legado**. Testes no módulo ConsultaOs.

#### CU-REPA-09 — OS de garantia a partir da devolução

A devolução de venda abre a OS de garantia (`OsDeGarantiaDaDevolucao`), cujas peças não são cobradas.
Teste: `OsDeGarantiaDaDevolucaoTest`.

---

## §7 — Requisitos não-funcionais ⚙️ derivado

- Criação da venda síncrona, dentro do `updated` do Observer; falha não reverte o status.
- `Inertia::defer` nas props pesadas da folha (peças, anexos, atividades). A cobrança vem junto com a página.

---

## §8 — Estratégia de qualidade ⚙️ derivado

Os testes do fluxo estão em `Modules/Repair/Tests/Feature/`, na lane Verticais · Pest (MySQL) e no
job `Pest Repair` da `modules-pest.yml`. **Lacuna:** nenhum teste prova o que acontece quando as duas
máquinas discordam (OS entregue no FSM e aberta no status legado).

---

## §9 — Riscos e dívidas 🖐 curado

| # | Dívida | Severidade |
|---|---|---|
| 1 | Duas máquinas de estado sem sincronia; o gatilho da venda diverge da ADR 0192 (W1) | alta |
| 2 | OS sem valor gera título zerado (US-REPA-007, decisão [W]) | média |
| 3 | `repair:fsm:bulk-start` não existe: OS antigas não entram no FSM (SPEC-FSM-WIREUP Fase F) | média |
| 4 | O portal mostra o status legado; quem só usa o FSM mostra ao cliente um status parado | média |

---

## §10 — Roadmap 🖐 [W] prioriza

1. Decidir W1 e alinhar ADR (nova, com `supersedes`), Observer, SPEC e este SDD.
2. Decidir o que fazer com a OS sem valor.
3. Fase F do SPEC-FSM-WIREUP, se o FSM for a verdade.

---

## §11 — Referências ⚙️ derivado

- [SPEC.md](SPEC.md) (US-REPA-007) · [SPEC-FSM-WIREUP.md](SPEC-FSM-WIREUP.md) · [ARCHITECTURE.md](ARCHITECTURE.md) · [SCOPE.md](SCOPE.md)
- [ADR 0192](../../decisions/0192-auto-faturar-os-venda-jobsheet-observer.md) · [ADR 0143](../../decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md) · [ADR 0129](../../decisions/0129-state-machine-canonica-fsm-rbac.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
