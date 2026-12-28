---
id: requisitos-repair-architecture
---

# Arquitetura — Repair

> Reescrito em 2026-12-22 a partir do código do `main` (lote 4.2 da auditoria do Repair).
> Substitui o scaffold de 2026-04-22, que tinha todas as descrições em `[TODO]`.
> O fluxo da OS de ponta a ponta mora no SDD do módulo; aqui fica o mapa das peças.

## 1. Objetivo

Ordem de serviço de assistência técnica (aparelho, número de série, defeito, técnico, prazo)
e a venda de reparo que ela gera. O schema é neutro (`device`/`serial_no`), sem placa nem veículo.

## 2. Áreas funcionais

| Área | Controller | O que faz |
|---|---|---|
| Folha da OS | `JobSheetController` | Lista (triple-mode: DataTables JSON · Inertia · Blade), abre, edita, mostra, imprime, peças (`addParts`/`saveParts`), anexos. Ao mudar o status legado, dispara `RepairStatusChanged` e as notificações por SMS e e-mail do status |
| Etapas (FSM) | `RepairFsmActionController` | `actions` lista as ações da etapa, `execute` roda uma ação pelo `ExecuteStageActionService`, `startPipeline` põe a OS no processo FSM (ADR 0143) |
| Kanban | `ProducaoOficinaController` | Quadro `/repair/producao-oficina`; `move` grava o `status_id` da coluna de destino |
| Venda de reparo | `RepairController` | Fila `/repair/repair` e detalhe das vendas `sub_type=repair`; etiqueta e via do cliente. A venda nasce no PDV (`/pos/create?sub_type=repair`) |
| Painel | `DashboardController` | KPIs de operação e a prop adiada `indicadores` (`IndicadoresOsService`) |
| Cadastros | `RepairStatusController`, `DeviceModelController` | Status da OS por empresa e modelos de aparelho com checklist |
| Configurações | `RepairSettingsController` | Padrões da folha (`repair_settings`) e impressão/etiqueta (`repair_jobsheet_settings`) |
| Portal antigo | `CustomerRepairStatusController` | Só redireciona `/repair-status` para `/consulta-os` (404 se o ConsultaOs estiver desligado) |
| Integração UltimatePOS | `DataController` | Hooks de menu, pacote, permissões, tela do PDV e `after_sale_saved` |
| Instalação | `InstallController` | Instala, atualiza e remove o módulo |

## 3. Serviços, observer e evento

| Peça | Papel |
|---|---|
| `Services/VendaDaOs` | Calcula e cria a venda da OS concluída (serviço + peças, com baixa de estoque) e a desfaz ao reabrir (#12936) |
| `Observers/JobSheetObserver` | Em `updated`, quando `status_id` muda para um status de conclusão, chama `VendaDaOs::criar`; ao reabrir, `VendaDaOs::desfazer` |
| `Services/OsDeGarantiaDaDevolucao` | Abre, cancela e consulta a OS de garantia pedida pela devolução de venda (`app/Domain/Devolucao`, #12169) |
| `Services/IndicadoresOsService` | Tempo por etapa, OS paradas com prazo vencido, taxa de garantia e produtividade, lidos do `sale_stage_history` |
| `Services/KanbanProductionService` | Mapeia os status da empresa para as 5 colunas fixas do Kanban |
| `Events/RepairStatusChanged` | Emitido por `JobSheetController@update`; o listener `Modules/Whatsapp/Listeners/NotifyRepairCustomer` avisa o cliente |

## 4. Duas máquinas de estado

A OS tem dois campos de estado, e eles não se sincronizam:

- **`status_id`** — status legado, configurável por empresa (`repair_statuses`). É o que o Kanban e
  o formulário de edição gravam, e é o que dispara a venda (`JobSheetObserver`).
- **`current_stage_id`** — etapa FSM (ADR 0143). Só muda pelo `ExecuteStageActionService`; a trait
  `GuardsFsmTransitions` em `Entities/JobSheet.php` bloqueia o UPDATE direto. É o que os indicadores leem.

A ADR 0192 descreve o gatilho da venda pela etapa FSM. O código usa o status legado. Qual das
duas é a verdade é a decisão **W1**, pendente com o [W].

## 5. Dados

| Modelo | Tabela | Finalidade |
|---|---|---|
| `JobSheet` | `repair_job_sheets` | A OS. `HasBusinessScope` (ADR 0093), `GuardsFsmTransitions`, `HasArquivos` (fotos), `LogsActivity` |
| `RepairStatus` | `repair_statuses` | Status legado por empresa, com cor, ordem, `is_completed_status` e modelos de SMS/e-mail |
| `DeviceModel` | `repair_device_models` | Modelo de aparelho e checklist de recepção |
| — | `transactions` (`sub_type=repair`) | A venda de reparo, do núcleo |

## 6. Quem usa o Repair

Medido com `git grep 'Modules\\Repair'` em 2026-12-22, fora do próprio módulo:

| Consumidor | Usa |
|---|---|
| `Modules/ConsultaOs` | `RepairConsultaOsRepository` lê `JobSheet` para o portal público |
| `Modules/Whatsapp` | `NotifyRepairCustomer` escuta `RepairStatusChanged` |
| `Modules/Auditoria` | `RevertService` reverte alterações de `JobSheet` |
| `Modules/Arquivos` | testes de dono múltiplo usam `JobSheet` |
| Núcleo (`app/`) | PDV (`SellPosController`, `OpcoesReparo`), `TransactionUtil` (status e modelo na venda), devolução (`RefacaoDaDevolucao` → OS de garantia), `TransactionFsmObserver` |
| `Pages/Sells/Index.tsx` | link `OS-{id}` leva ao Kanban do Repair |

OficinaAuto, ComunicacaoVisual e Vestuario **não** importam o Repair.

## 7. Histórico

- **2026-12-22** — reescrito do código (lote 4.2 da auditoria). Saíram as `[TODO]` e o link ao MemCofre (SRS, deprecado).
- **2026-04-22** — scaffold gerado por `module:requirements`.
