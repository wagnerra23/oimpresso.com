---
name: "SUPERFÍCIE — RecurringBilling"
description: "Índice GERADO dos artefatos do módulo RecurringBilling reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: RecurringBilling
---

# 🗺️ Superfície de código — RecurringBilling

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs RecurringBilling --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/RecurringBilling/**` + `resources/js/Pages/RecurringBilling/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

## Controllers

- [AsaasWebhookController.php](../../../Modules/RecurringBilling/Http/Controllers/AsaasWebhookController.php)
- [ExigePermissaoRb.php](../../../Modules/RecurringBilling/Http/Controllers/Concerns/ExigePermissaoRb.php)
- [LeTexto.php](../../../Modules/RecurringBilling/Http/Controllers/Concerns/LeTexto.php)
- [ConfiguracoesController.php](../../../Modules/RecurringBilling/Http/Controllers/ConfiguracoesController.php)
- [ContratosController.php](../../../Modules/RecurringBilling/Http/Controllers/ContratosController.php)
- [DataController.php](../../../Modules/RecurringBilling/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/RecurringBilling/Http/Controllers/InstallController.php)
- [InterWebhookController.php](../../../Modules/RecurringBilling/Http/Controllers/InterWebhookController.php)
- [InvoiceController.php](../../../Modules/RecurringBilling/Http/Controllers/InvoiceController.php)
- [PlanController.php](../../../Modules/RecurringBilling/Http/Controllers/PlanController.php)
- [PortalDaMensalidadeController.php](../../../Modules/RecurringBilling/Http/Controllers/Publico/PortalDaMensalidadeController.php)
- [RecurringBillingController.php](../../../Modules/RecurringBilling/Http/Controllers/RecurringBillingController.php)
- [SubscriptionEventController.php](../../../Modules/RecurringBilling/Http/Controllers/SubscriptionEventController.php)
- [SubscriptionFavoriteController.php](../../../Modules/RecurringBilling/Http/Controllers/SubscriptionFavoriteController.php)
- [SubscriptionNoteController.php](../../../Modules/RecurringBilling/Http/Controllers/SubscriptionNoteController.php)

## Requests (validação)

- [CancelInvoiceRequest.php](../../../Modules/RecurringBilling/Http/Requests/CancelInvoiceRequest.php)
- [CancelSubscriptionRequest.php](../../../Modules/RecurringBilling/Http/Requests/CancelSubscriptionRequest.php)
- [BarraSemPermissao.php](../../../Modules/RecurringBilling/Http/Requests/Concerns/BarraSemPermissao.php)
- [PauseSubscriptionRequest.php](../../../Modules/RecurringBilling/Http/Requests/PauseSubscriptionRequest.php)
- [StoreAssinaturaRequest.php](../../../Modules/RecurringBilling/Http/Requests/StoreAssinaturaRequest.php)
- [StorePlanRequest.php](../../../Modules/RecurringBilling/Http/Requests/StorePlanRequest.php)
- [UpdateAssinaturaRequest.php](../../../Modules/RecurringBilling/Http/Requests/UpdateAssinaturaRequest.php)
- [UpdatePlanRequest.php](../../../Modules/RecurringBilling/Http/Requests/UpdatePlanRequest.php)

## Middleware

- [RecurringBillingLiberado.php](../../../Modules/RecurringBilling/Http/Middleware/RecurringBillingLiberado.php)

## Services

- [AcordoDeDivida.php](../../../Modules/RecurringBilling/Services/AcordoDeDivida.php)
- [AssinaturaCobrancaService.php](../../../Modules/RecurringBilling/Services/AssinaturaCobrancaService.php)
- [AssinaturaService.php](../../../Modules/RecurringBilling/Services/AssinaturaService.php)
- [AssinaturasDoContato.php](../../../Modules/RecurringBilling/Services/AssinaturasDoContato.php)
- [C6StatementDriver.php](../../../Modules/RecurringBilling/Services/Banking/Drivers/C6StatementDriver.php)
- [CoraStatementDriver.php](../../../Modules/RecurringBilling/Services/Banking/Drivers/CoraStatementDriver.php)
- [InterPixCobDriver.php](../../../Modules/RecurringBilling/Services/Banking/Drivers/InterPixCobDriver.php)
- [InterStatementDriver.php](../../../Modules/RecurringBilling/Services/Banking/Drivers/InterStatementDriver.php)
- [OfxStatementDriver.php](../../../Modules/RecurringBilling/Services/Banking/Drivers/OfxStatementDriver.php)
- [SicrediStatementDriver.php](../../../Modules/RecurringBilling/Services/Banking/Drivers/SicrediStatementDriver.php)
- [InterBankingClient.php](../../../Modules/RecurringBilling/Services/Banking/InterBankingClient.php)
- [StatementPersister.php](../../../Modules/RecurringBilling/Services/Banking/StatementPersister.php)
- [BloqueioPorAtraso.php](../../../Modules/RecurringBilling/Services/BloqueioPorAtraso.php)
- [BoletoDaFatura.php](../../../Modules/RecurringBilling/Services/BoletoDaFatura.php)
- [CartaoSalvoService.php](../../../Modules/RecurringBilling/Services/CartaoSalvoService.php)
- [Centavos.php](../../../Modules/RecurringBilling/Services/Centavos.php)
- [ClientesDaCarteira.php](../../../Modules/RecurringBilling/Services/ClientesDaCarteira.php)
- [CobradorPixAutomatico.php](../../../Modules/RecurringBilling/Services/CobradorPixAutomatico.php)
- [CobrancaNoGateway.php](../../../Modules/RecurringBilling/Services/CobrancaNoGateway.php)
- [ContratoDaMensalidade.php](../../../Modules/RecurringBilling/Services/ContratoDaMensalidade.php)
- [ContratosParados.php](../../../Modules/RecurringBilling/Services/ContratosParados.php)
- [CrescimentoDaCarteira.php](../../../Modules/RecurringBilling/Services/CrescimentoDaCarteira.php)
- [EmpresaDeCobranca.php](../../../Modules/RecurringBilling/Services/EmpresaDeCobranca.php)
- [FaturaEmAberto.php](../../../Modules/RecurringBilling/Services/FaturaEmAberto.php)
- [FaturaEncerrada.php](../../../Modules/RecurringBilling/Services/FaturaEncerrada.php)
- [FuncoesDaMensalidade.php](../../../Modules/RecurringBilling/Services/FuncoesDaMensalidade.php)
- [GatewayBackfillService.php](../../../Modules/RecurringBilling/Services/GatewayBackfillService.php)
- [IaDaCarteira.php](../../../Modules/RecurringBilling/Services/IaDaCarteira.php)
- [IndicesDeReajuste.php](../../../Modules/RecurringBilling/Services/IndicesDeReajuste.php)
- [InvoiceGeneratorService.php](../../../Modules/RecurringBilling/Services/InvoiceGeneratorService.php)
- [AssinaturaNovaDaJana.php](../../../Modules/RecurringBilling/Services/Jana/AssinaturaNovaDaJana.php)
- [MensalidadesAoLado.php](../../../Modules/RecurringBilling/Services/Jana/MensalidadesAoLado.php)
- [MandatoPixAutomatico.php](../../../Modules/RecurringBilling/Services/MandatoPixAutomatico.php)
- [MensagensDoContrato.php](../../../Modules/RecurringBilling/Services/MensagensDoContrato.php)
- [MensalidadePagaSemNotaSinal.php](../../../Modules/RecurringBilling/Services/Motor/MensalidadePagaSemNotaSinal.php)
- [MensalidadeSemBoletoSinal.php](../../../Modules/RecurringBilling/Services/Motor/MensalidadeSemBoletoSinal.php)
- [NotaDaAssinatura.php](../../../Modules/RecurringBilling/Services/NotaDaAssinatura.php)
- [NotaDaFatura.php](../../../Modules/RecurringBilling/Services/NotaDaFatura.php)
- [NumerosDosContratos.php](../../../Modules/RecurringBilling/Services/NumerosDosContratos.php)
- [PainelDasMensalidades.php](../../../Modules/RecurringBilling/Services/PainelDasMensalidades.php)
- [PlanilhaDeContratos.php](../../../Modules/RecurringBilling/Services/PlanilhaDeContratos.php)
- [ReajusteDosContratos.php](../../../Modules/RecurringBilling/Services/ReajusteDosContratos.php)
- [ReceitaMensal.php](../../../Modules/RecurringBilling/Services/ReceitaMensal.php)
- [RegistrosDaCobrancaRecorrente.php](../../../Modules/RecurringBilling/Services/RegistrosDaCobrancaRecorrente.php)
- [RetencaoDaFatura.php](../../../Modules/RecurringBilling/Services/RetencaoDaFatura.php)
- [RotinaDosContratos.php](../../../Modules/RecurringBilling/Services/RotinaDosContratos.php)
- [TituloDaFatura.php](../../../Modules/RecurringBilling/Services/TituloDaFatura.php)
- [ValorDaFatura.php](../../../Modules/RecurringBilling/Services/ValorDaFatura.php)

## Models / Entities

- [Acordo.php](../../../Modules/RecurringBilling/Models/Acordo.php)
- [Bloqueio.php](../../../Modules/RecurringBilling/Models/Bloqueio.php)
- [CartaoSalvo.php](../../../Modules/RecurringBilling/Models/CartaoSalvo.php)
- [ChargeAttempt.php](../../../Modules/RecurringBilling/Models/ChargeAttempt.php)
- [Cupom.php](../../../Modules/RecurringBilling/Models/Cupom.php)
- [Invoice.php](../../../Modules/RecurringBilling/Models/Invoice.php)
- [Lancamento.php](../../../Modules/RecurringBilling/Models/Lancamento.php)
- [Plan.php](../../../Modules/RecurringBilling/Models/Plan.php)
- [Subscription.php](../../../Modules/RecurringBilling/Models/Subscription.php)
- [SubscriptionEvent.php](../../../Modules/RecurringBilling/Models/SubscriptionEvent.php)
- [SubscriptionFavorite.php](../../../Modules/RecurringBilling/Models/SubscriptionFavorite.php)
- [SubscriptionNote.php](../../../Modules/RecurringBilling/Models/SubscriptionNote.php)

## Observers

- [SubscriptionCachedFieldsObserver.php](../../../Modules/RecurringBilling/Observers/SubscriptionCachedFieldsObserver.php)

## Jobs

- [CancelarCobrancaAsaasJob.php](../../../Modules/RecurringBilling/Jobs/CancelarCobrancaAsaasJob.php)
- [CancelarCobrancasDaFaturaPagaJob.php](../../../Modules/RecurringBilling/Jobs/CancelarCobrancasDaFaturaPagaJob.php)
- [ProcessAsaasWebhookJob.php](../../../Modules/RecurringBilling/Jobs/ProcessAsaasWebhookJob.php)
- [ProcessInterWebhookJob.php](../../../Modules/RecurringBilling/Jobs/ProcessInterWebhookJob.php)
- [RefundCobrancaAsaasJob.php](../../../Modules/RecurringBilling/Jobs/RefundCobrancaAsaasJob.php)
- [SyncBankBalancesJob.php](../../../Modules/RecurringBilling/Jobs/SyncBankBalancesJob.php)
- [SyncBankStatementsJob.php](../../../Modules/RecurringBilling/Jobs/SyncBankStatementsJob.php)

## Events / Listeners

- [AssinaturaAtualizada.php](../../../Modules/RecurringBilling/Events/AssinaturaAtualizada.php)
- [FaturaCancelada.php](../../../Modules/RecurringBilling/Events/FaturaCancelada.php)
- [FaturaVencimentoMudou.php](../../../Modules/RecurringBilling/Events/FaturaVencimentoMudou.php)
- [InvoicePaid.php](../../../Modules/RecurringBilling/Events/InvoicePaid.php)
- [AtualizarMandatoDaAssinatura.php](../../../Modules/RecurringBilling/Listeners/AtualizarMandatoDaAssinatura.php)
- [CancelarBoletoDeFaturaPaga.php](../../../Modules/RecurringBilling/Listeners/CancelarBoletoDeFaturaPaga.php)
- [MarcarFaturaPagaDaCobranca.php](../../../Modules/RecurringBilling/Listeners/MarcarFaturaPagaDaCobranca.php)
- [MarcarFaturaPagaDoTitulo.php](../../../Modules/RecurringBilling/Listeners/MarcarFaturaPagaDoTitulo.php)
- [SalvarCartaoDaCobrancaPaga.php](../../../Modules/RecurringBilling/Listeners/SalvarCartaoDaCobrancaPaga.php)
- [SeguirFaturaNoContrato.php](../../../Modules/RecurringBilling/Listeners/SeguirFaturaNoContrato.php)

## Console / Commands

- [AtualizarIndicesCommand.php](../../../Modules/RecurringBilling/Console/Commands/AtualizarIndicesCommand.php)
- [BackfillCachedFieldsCommand.php](../../../Modules/RecurringBilling/Console/Commands/BackfillCachedFieldsCommand.php)
- [BackfillGatewayCommand.php](../../../Modules/RecurringBilling/Console/Commands/BackfillGatewayCommand.php)
- [CobrarPixAutomaticoCommand.php](../../../Modules/RecurringBilling/Console/Commands/CobrarPixAutomaticoCommand.php)
- [ConferirAssinaturasCommand.php](../../../Modules/RecurringBilling/Console/Commands/ConferirAssinaturasCommand.php)
- [ConfigurarNfseCobrancaCommand.php](../../../Modules/RecurringBilling/Console/Commands/ConfigurarNfseCobrancaCommand.php)
- [ContratosDoDiaCommand.php](../../../Modules/RecurringBilling/Console/Commands/ContratosDoDiaCommand.php)
- [CriarEmpresaDeCobrancaCommand.php](../../../Modules/RecurringBilling/Console/Commands/CriarEmpresaDeCobrancaCommand.php)
- [EmitirBoletosDaFaturaCommand.php](../../../Modules/RecurringBilling/Console/Commands/EmitirBoletosDaFaturaCommand.php)
- [FuncoesCommand.php](../../../Modules/RecurringBilling/Console/Commands/FuncoesCommand.php)
- [GenerateInvoicesCommand.php](../../../Modules/RecurringBilling/Console/Commands/GenerateInvoicesCommand.php)
- [LancarAssinaturasLegadoCommand.php](../../../Modules/RecurringBilling/Console/Commands/LancarAssinaturasLegadoCommand.php)
- [RecurringHealthCommand.php](../../../Modules/RecurringBilling/Console/Commands/RecurringHealthCommand.php)
- [RegrasNovasCommand.php](../../../Modules/RecurringBilling/Console/Commands/RegrasNovasCommand.php)
- [SyncBankBalancesCommand.php](../../../Modules/RecurringBilling/Console/Commands/SyncBankBalancesCommand.php)

## Providers

- [RecurringBillingServiceProvider.php](../../../Modules/RecurringBilling/Providers/RecurringBillingServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/RecurringBilling/Providers/RouteServiceProvider.php)

## Rotas

- [api.php](../../../Modules/RecurringBilling/Routes/api.php)
- [web.php](../../../Modules/RecurringBilling/Routes/web.php)

## Migrations (schema)

- [2026_05_06_000001_create_rb_boleto_credentials_table.php](../../../Modules/RecurringBilling/Database/Migrations/2026_05_06_000001_create_rb_boleto_credentials_table.php)
- [2026_05_06_000002_add_conta_bancaria_fk_to_rb_boleto_credentials.php](../../../Modules/RecurringBilling/Database/Migrations/2026_05_06_000002_add_conta_bancaria_fk_to_rb_boleto_credentials.php)
- [2026_05_06_000003_create_pg_webhook_events_table.php](../../../Modules/RecurringBilling/Database/Migrations/2026_05_06_000003_create_pg_webhook_events_table.php)
- [2026_05_06_001000_create_rb_plans_table.php](../../../Modules/RecurringBilling/Database/Migrations/2026_05_06_001000_create_rb_plans_table.php)
- [2026_05_06_001001_create_rb_subscriptions_table.php](../../../Modules/RecurringBilling/Database/Migrations/2026_05_06_001001_create_rb_subscriptions_table.php)
- [2026_05_06_001002_create_rb_invoices_table.php](../../../Modules/RecurringBilling/Database/Migrations/2026_05_06_001002_create_rb_invoices_table.php)
- [2026_05_06_001003_create_rb_charge_attempts_table.php](../../../Modules/RecurringBilling/Database/Migrations/2026_05_06_001003_create_rb_charge_attempts_table.php)
- [2026_05_16_120000_recurring_v975_schema.php](../../../Modules/RecurringBilling/Database/Migrations/2026_05_16_120000_recurring_v975_schema.php)
- [2026_10_26_130000_make_plan_id_nullable_on_rb_subscriptions.php](../../../Modules/RecurringBilling/Database/Migrations/2026_10_26_130000_make_plan_id_nullable_on_rb_subscriptions.php)
- [2026_10_27_100000_create_rb_cartoes_salvos_table.php](../../../Modules/RecurringBilling/Database/Migrations/2026_10_27_100000_create_rb_cartoes_salvos_table.php)
- [2026_11_19_100000_cifra_webhook_secret_rb_boleto_credentials.php](../../../Modules/RecurringBilling/Database/Migrations/2026_11_19_100000_cifra_webhook_secret_rb_boleto_credentials.php)
- [2026_11_19_110000_add_business_fk_rb_tables.php](../../../Modules/RecurringBilling/Database/Migrations/2026_11_19_110000_add_business_fk_rb_tables.php)
- [2026_11_19_110100_pg_webhook_events_idempotencia_por_empresa.php](../../../Modules/RecurringBilling/Database/Migrations/2026_11_19_110100_pg_webhook_events_idempotencia_por_empresa.php)
- [2026_11_23_100000_rb_contact_plan_fk_restrict.php](../../../Modules/RecurringBilling/Database/Migrations/2026_11_23_100000_rb_contact_plan_fk_restrict.php)
- [2026_11_24_120000_drop_rb_boleto_credentials.php](../../../Modules/RecurringBilling/Database/Migrations/2026_11_24_120000_drop_rb_boleto_credentials.php)
- [2026_12_21_180000_add_licencas_contratadas_rb_subscriptions.php](../../../Modules/RecurringBilling/Database/Migrations/2026_12_21_180000_add_licencas_contratadas_rb_subscriptions.php)
- [2026_12_24_180000_contrato_da_mensalidade.php](../../../Modules/RecurringBilling/Database/Migrations/2026_12_24_180000_contrato_da_mensalidade.php)

## Seeders

- [RecurringBillingDatabaseSeeder.php](../../../Modules/RecurringBilling/Database/Seeders/RecurringBillingDatabaseSeeder.php)
- [RecurringBillingDemoSeeder.php](../../../Modules/RecurringBilling/Database/Seeders/RecurringBillingDemoSeeder.php)

## Config

- [config.php](../../../Modules/RecurringBilling/Config/config.php)
- [retention.php](../../../Modules/RecurringBilling/Config/retention.php)

## Telas (Inertia/React)

- [Index.tsx](../../../resources/js/Pages/RecurringBilling/Configuracoes/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/RecurringBilling/Contratos/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/RecurringBilling/Faturas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/RecurringBilling/Index.tsx)
- [Create.tsx](../../../resources/js/Pages/RecurringBilling/Planos/Create.tsx)
- [Edit.tsx](../../../resources/js/Pages/RecurringBilling/Planos/Edit.tsx)
- [Index.tsx](../../../resources/js/Pages/RecurringBilling/Planos/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/RecurringBilling/Portal/Index.tsx)

## Componentes / apoio de tela

- [AcaoDoContratoDialog.tsx](../../../resources/js/Pages/RecurringBilling/_components/AcaoDoContratoDialog.tsx)
- [BuscaDoCliente.tsx](../../../resources/js/Pages/RecurringBilling/_components/BuscaDoCliente.tsx)
- [CancelarAssinaturaDialog.tsx](../../../resources/js/Pages/RecurringBilling/_components/CancelarAssinaturaDialog.tsx)
- [CartaoRecorrenteBloco.tsx](../../../resources/js/Pages/RecurringBilling/_components/CartaoRecorrenteBloco.tsx)
- [CheatSheet.tsx](../../../resources/js/Pages/RecurringBilling/_components/CheatSheet.tsx)
- [CmdPalette.tsx](../../../resources/js/Pages/RecurringBilling/_components/CmdPalette.tsx)
- [ContratoBloco.tsx](../../../resources/js/Pages/RecurringBilling/_components/ContratoBloco.tsx)
- [FiltroChip.tsx](../../../resources/js/Pages/RecurringBilling/_components/FiltroChip.tsx)
- [HistoricoPagamentos.tsx](../../../resources/js/Pages/RecurringBilling/_components/HistoricoPagamentos.tsx)
- [JanaPanel.tsx](../../../resources/js/Pages/RecurringBilling/_components/JanaPanel.tsx)
- [NotaFiscalBloco.tsx](../../../resources/js/Pages/RecurringBilling/_components/NotaFiscalBloco.tsx)
- [PixAutomaticoBloco.tsx](../../../resources/js/Pages/RecurringBilling/_components/PixAutomaticoBloco.tsx)
- [PlanoFormDrawer.tsx](../../../resources/js/Pages/RecurringBilling/_components/PlanoFormDrawer.tsx)
- [PresentationMode.tsx](../../../resources/js/Pages/RecurringBilling/_components/PresentationMode.tsx)
- [RecurringBillingSubNav.tsx](../../../resources/js/Pages/RecurringBilling/_components/RecurringBillingSubNav.tsx)
- [Sparkline.tsx](../../../resources/js/Pages/RecurringBilling/_components/Sparkline.tsx)
- [TourOnboarding.tsx](../../../resources/js/Pages/RecurringBilling/_components/TourOnboarding.tsx)
- [TroubleshooterOverlay.tsx](../../../resources/js/Pages/RecurringBilling/_components/TroubleshooterOverlay.tsx)

## Charters (lei da tela)

- [Index.charter.md](../../../resources/js/Pages/RecurringBilling/Configuracoes/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/RecurringBilling/Contratos/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/RecurringBilling/Faturas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/RecurringBilling/Index.charter.md)
- [Create.charter.md](../../../resources/js/Pages/RecurringBilling/Planos/Create.charter.md)
- [Edit.charter.md](../../../resources/js/Pages/RecurringBilling/Planos/Edit.charter.md)
- [Index.charter.md](../../../resources/js/Pages/RecurringBilling/Planos/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/RecurringBilling/Portal/Index.charter.md)

## Casos (contrato UC)

- [Index.casos.md](../../../resources/js/Pages/RecurringBilling/Configuracoes/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/RecurringBilling/Contratos/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/RecurringBilling/Faturas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/RecurringBilling/Index.casos.md)
- [Create.casos.md](../../../resources/js/Pages/RecurringBilling/Planos/Create.casos.md)
- [Edit.casos.md](../../../resources/js/Pages/RecurringBilling/Planos/Edit.casos.md)
- [Index.casos.md](../../../resources/js/Pages/RecurringBilling/Planos/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/RecurringBilling/Portal/Index.casos.md)

## Testes (Pest)

- [Modules/RecurringBilling/Tests/Feature/](../../../Modules/RecurringBilling/Tests/Feature)
- [Modules/RecurringBilling/Tests/Feature/Concerns/](../../../Modules/RecurringBilling/Tests/Feature/Concerns)
- [Modules/RecurringBilling/Tests/Support/](../../../Modules/RecurringBilling/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc)

- [ConselheiroDaCarteiraAgent.php](../../../Modules/RecurringBilling/Ai/Agents/ConselheiroDaCarteiraAgent.php)
- [.gitkeep](../../../Modules/RecurringBilling/Config/.gitkeep)
- [.gitkeep](../../../Modules/RecurringBilling/Console/.gitkeep)
- [BankStatementDriverContract.php](../../../Modules/RecurringBilling/Contracts/BankStatementDriverContract.php)
- [.gitkeep](../../../Modules/RecurringBilling/Database/Migrations/.gitkeep)
- [.gitkeep](../../../Modules/RecurringBilling/Database/Seeders/.gitkeep)
- [.gitkeep](../../../Modules/RecurringBilling/Database/factories/.gitkeep)
- [PixCobResult.php](../../../Modules/RecurringBilling/Dto/PixCobResult.php)
- [StatementLineDto.php](../../../Modules/RecurringBilling/Dto/StatementLineDto.php)
- [.gitkeep](../../../Modules/RecurringBilling/Entities/.gitkeep)
- [.gitkeep](../../../Modules/RecurringBilling/Http/Controllers/.gitkeep)
- [.gitkeep](../../../Modules/RecurringBilling/Http/Middleware/.gitkeep)
- [SubscriptionIndexPresenter.php](../../../Modules/RecurringBilling/Http/Presenters/SubscriptionIndexPresenter.php)
- [.gitkeep](../../../Modules/RecurringBilling/Http/Requests/.gitkeep)
- [SubscriptionPolicy.php](../../../Modules/RecurringBilling/Policies/SubscriptionPolicy.php)
- [.gitkeep](../../../Modules/RecurringBilling/Providers/.gitkeep)
- [InvoiceRepository.php](../../../Modules/RecurringBilling/Repositories/InvoiceRepository.php)
- [SubscriptionRepository.php](../../../Modules/RecurringBilling/Repositories/SubscriptionRepository.php)
- [.gitkeep](../../../Modules/RecurringBilling/Resources/assets/.gitkeep)
- [app.js](../../../Modules/RecurringBilling/Resources/assets/js/app.js)
- [app.scss](../../../Modules/RecurringBilling/Resources/assets/sass/app.scss)
- [.gitkeep](../../../Modules/RecurringBilling/Resources/lang/.gitkeep)
- [recurringbilling.php](../../../Modules/RecurringBilling/Resources/lang/pt-BR/recurringbilling.php)
- [recurringbilling.php](../../../Modules/RecurringBilling/Resources/lang/pt/recurringbilling.php)
- [.gitkeep](../../../Modules/RecurringBilling/Resources/views/.gitkeep)
- [.gitkeep](../../../Modules/RecurringBilling/Routes/.gitkeep)
- [CicloDaAssinatura.php](../../../Modules/RecurringBilling/Support/CicloDaAssinatura.php)
- [DiaDoVencimento.php](../../../Modules/RecurringBilling/Support/DiaDoVencimento.php)
- [DocumentoDoCliente.php](../../../Modules/RecurringBilling/Support/DocumentoDoCliente.php)
- [.gitkeep](../../../Modules/RecurringBilling/Tests/Feature/.gitkeep)
- [.gitkeep](../../../Modules/RecurringBilling/Tests/Unit/.gitkeep)
- [composer.json](../../../Modules/RecurringBilling/composer.json)
- [module.json](../../../Modules/RecurringBilling/module.json)
- [SCOPE.md](../../../memory/requisitos/RecurringBilling/SCOPE.md)
- [acoesDoContrato.ts](../../../resources/js/Pages/RecurringBilling/_components/acoesDoContrato.ts)
- [contrato.ts](../../../resources/js/Pages/RecurringBilling/_components/contrato.ts)
- [historico.ts](../../../resources/js/Pages/RecurringBilling/_components/historico.ts)
- [kpis.ts](../../../resources/js/Pages/RecurringBilling/_components/kpis.ts)
- [notaFiscal.ts](../../../resources/js/Pages/RecurringBilling/_components/notaFiscal.ts)
- [printExtractStyles.ts](../../../resources/js/Pages/RecurringBilling/_components/printExtractStyles.ts)
- [rascunhoAssinatura.ts](../../../resources/js/Pages/RecurringBilling/_components/rascunhoAssinatura.ts)
- [troubleshooters-data.ts](../../../resources/js/Pages/RecurringBilling/_components/troubleshooters-data.ts)
- [useJanaAsk.ts](../../../resources/js/Pages/RecurringBilling/_components/useJanaAsk.ts)
