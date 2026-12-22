# Runbook · Repair

> Reescrito em 2026-12-22 a partir do código (lote 4.2 da auditoria do Repair). A versão anterior
> ensinava a depurar o portal `/repair-status`, que saiu em 2026-10-27, e citava um comando
> (`repair:sla-breach`) e uma config (`repair.enforce_state_transitions`) que não existem.

## Problema: cliente não consegue consultar a OS

**Sintoma**: o cliente abre o link e não acha a OS, ou `/repair-status` dá 404.

**Onde mora**: a consulta pública saiu do Repair. `/repair-status` só redireciona para
`/consulta-os` (`CustomerRepairStatusController::index`); se o módulo ConsultaOs estiver desligado,
responde 404.

**Correção**:
- Conferir se o ConsultaOs está ligado para a empresa.
- A busca é por empresa (o código da empresa vai na URL `/consulta-os/{codigo}/buscar`) e tem
  `throttle:30,1`; muitas tentativas do mesmo IP recebem 429. Detalhe e regras no módulo ConsultaOs.

## Problema: cliente não recebe aviso ao mudar o status

Há dois avisos, por caminhos diferentes. Os dois saem da troca do **status legado** (`status_id`)
pela edição da OS (`JobSheetController@update`). Mover a etapa no painel FSM não avisa ninguém.

**SMS e e-mail** — só quando quem edita marca a caixa de notificação e o status tem modelo de
SMS/e-mail. O SMS usa as `sms_settings` da empresa e exige celular no cadastro do cliente
(`RepairUtil::sendJobSheetUpdateSmsNotification`).
- Sem `sms_settings` na empresa, sem celular ou sem modelo no status: não envia, sem erro.
- Com tudo preenchido e falha: verificar o painel do provedor de SMS configurado na empresa.

**WhatsApp** — `RepairStatusChanged` → `Modules/Whatsapp/Listeners/NotifyRepairCustomer`. Só avisa
se o status novo tiver a marca `whatsapp_template_aviso` = `ready` ou `waiting_parts`, e a empresa
tiver WhatsApp configurado. Fora disso é no-op silencioso.
- O envio vai para a fila: se nada sai, `php artisan queue:restart` e conferir o worker.

## Problema: a OS foi concluída e a venda não apareceu

**Causa**: a venda nasce do `JobSheetObserver` quando o `status_id` muda para um status marcado
`is_completed_status`. Concluir pela etapa FSM não gera venda (decisão W1 pendente com o [W]; a
ADR 0192 descreve o gatilho pela etapa FSM).

**Correção**: conferir se o status de destino tem `is_completed_status` ligado em
`/repair/status`.

## Problema: OS parada há muitos dias aguardando peça

Processo, não sistema: contatar o fornecedor, trocar por peça equivalente ou devolver ao cliente.
O Painel do Repair (`/repair/dashboard`) mostra quantas OS estão com a entrega vencida (KPI `overdue`).
