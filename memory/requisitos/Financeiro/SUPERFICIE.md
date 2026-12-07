---
name: "SUPERFÍCIE — Financeiro"
description: "Índice GERADO dos artefatos do módulo Financeiro reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Financeiro
---

# 🗺️ Superfície de código — Financeiro

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Financeiro --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Financeiro/**` + `resources/js/Pages/Financeiro/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

<<<<<<< 6916320a88c9efe230f8eac885477c7921412a69
**Total mapeado:** 455 arquivos em 22 papéis.
=======
**Total mapeado:** 456 arquivos em 22 papéis.
>>>>>>> dd9b9838ee4740f65945b2fc8999c70de7b123da

## Controllers — 27

- [AdvisorAuthController.php](../../../Modules/Financeiro/Http/Controllers/Advisor/AdvisorAuthController.php)
- [AdvisorPortalController.php](../../../Modules/Financeiro/Http/Controllers/Advisor/AdvisorPortalController.php)
- [AdvisorAccessController.php](../../../Modules/Financeiro/Http/Controllers/AdvisorAccessController.php)
- [FinanceiroLancamentoAcoesController.php](../../../Modules/Financeiro/Http/Controllers/Api/FinanceiroLancamentoAcoesController.php)
- [AssinaturaController.php](../../../Modules/Financeiro/Http/Controllers/AssinaturaController.php)
- [CaixaController.php](../../../Modules/Financeiro/Http/Controllers/CaixaController.php)
- [CategoriaController.php](../../../Modules/Financeiro/Http/Controllers/CategoriaController.php)
- [CobrancaController.php](../../../Modules/Financeiro/Http/Controllers/CobrancaController.php)
- [ConciliacaoController.php](../../../Modules/Financeiro/Http/Controllers/ConciliacaoController.php)
- [ContaBancariaController.php](../../../Modules/Financeiro/Http/Controllers/ContaBancariaController.php)
- [ContaPagarController.php](../../../Modules/Financeiro/Http/Controllers/ContaPagarController.php)
- [ContaReceberController.php](../../../Modules/Financeiro/Http/Controllers/ContaReceberController.php)
- [CoworkSidebarController.php](../../../Modules/Financeiro/Http/Controllers/CoworkSidebarController.php)
- [CusteioRkwController.php](../../../Modules/Financeiro/Http/Controllers/CusteioRkwController.php)
- [DashboardController.php](../../../Modules/Financeiro/Http/Controllers/DashboardController.php)
- [DataController.php](../../../Modules/Financeiro/Http/Controllers/DataController.php)
- [DreController.php](../../../Modules/Financeiro/Http/Controllers/DreController.php)
- [ExportacaoContabilController.php](../../../Modules/Financeiro/Http/Controllers/ExportacaoContabilController.php)
- [ExtratoController.php](../../../Modules/Financeiro/Http/Controllers/ExtratoController.php)
- [FinanceiroController.php](../../../Modules/Financeiro/Http/Controllers/FinanceiroController.php)
- [FluxoController.php](../../../Modules/Financeiro/Http/Controllers/FluxoController.php)
- [ImpostosController.php](../../../Modules/Financeiro/Http/Controllers/ImpostosController.php)
- [InstallController.php](../../../Modules/Financeiro/Http/Controllers/InstallController.php)
- [PlanoContaController.php](../../../Modules/Financeiro/Http/Controllers/PlanoContaController.php)
- [PagamentoPublicoController.php](../../../Modules/Financeiro/Http/Controllers/Public/PagamentoPublicoController.php)
- [RelatoriosController.php](../../../Modules/Financeiro/Http/Controllers/RelatoriosController.php)
- [UnificadoController.php](../../../Modules/Financeiro/Http/Controllers/UnificadoController.php)

## Requests (validação) — 10

- [FluxoFiltroRequest.php](../../../Modules/Financeiro/Http/Requests/FluxoFiltroRequest.php)
- [StoreAccountRequest.php](../../../Modules/Financeiro/Http/Requests/StoreAccountRequest.php)
- [StoreBaixaRequest.php](../../../Modules/Financeiro/Http/Requests/StoreBaixaRequest.php)
- [StoreTituloRequest.php](../../../Modules/Financeiro/Http/Requests/StoreTituloRequest.php)
- [StoreTransactionRequest.php](../../../Modules/Financeiro/Http/Requests/StoreTransactionRequest.php)
- [UpdateAccountRequest.php](../../../Modules/Financeiro/Http/Requests/UpdateAccountRequest.php)
- [UpdateTituloRequest.php](../../../Modules/Financeiro/Http/Requests/UpdateTituloRequest.php)
- [UpdateTransactionRequest.php](../../../Modules/Financeiro/Http/Requests/UpdateTransactionRequest.php)
- [UpsertCategoriaRequest.php](../../../Modules/Financeiro/Http/Requests/UpsertCategoriaRequest.php)
- [UpsertContaBancariaRequest.php](../../../Modules/Financeiro/Http/Requests/UpsertContaBancariaRequest.php)

## Middleware — 1

- [AdvisorViewScope.php](../../../Modules/Financeiro/Http/Middleware/AdvisorViewScope.php)

## Services — 26

- [InterPagadorBanco.php](../../../Modules/Financeiro/Services/Banking/InterPagadorBanco.php)
- [BoletoOcrService.php](../../../Modules/Financeiro/Services/BoletoOcrService.php)
- [RegrasConciliacaoService.php](../../../Modules/Financeiro/Services/Conciliacao/RegrasConciliacaoService.php)
- [CusteioRkwService.php](../../../Modules/Financeiro/Services/CusteioRkwService.php)
- [DdaService.php](../../../Modules/Financeiro/Services/DdaService.php)
- [DevolucaoVendaTituloService.php](../../../Modules/Financeiro/Services/DevolucaoVendaTituloService.php)
- [DreService.php](../../../Modules/Financeiro/Services/DreService.php)
- [ExportacaoContabilService.php](../../../Modules/Financeiro/Services/ExportacaoContabilService.php)
- [ImportarExtratoOfxService.php](../../../Modules/Financeiro/Services/Extrato/ImportarExtratoOfxService.php)
- [FinanceiroAuditLogger.php](../../../Modules/Financeiro/Services/FinanceiroAuditLogger.php)
- [FluxoCaixaService.php](../../../Modules/Financeiro/Services/FluxoCaixaService.php)
- [FluxoRealizadoService.php](../../../Modules/Financeiro/Services/FluxoRealizadoService.php)
- [AsaasPixAutomaticoService.php](../../../Modules/Financeiro/Services/Integrations/AsaasPixAutomaticoService.php)
- [PluggyBankSyncService.php](../../../Modules/Financeiro/Services/Integrations/PluggyBankSyncService.php)
- [PluggyClient.php](../../../Modules/Financeiro/Services/Integrations/PluggyClient.php)
- [LancamentoDeTitulo.php](../../../Modules/Financeiro/Services/LancamentoDeTitulo.php)
- [LinhaDigitavelValidator.php](../../../Modules/Financeiro/Services/LinhaDigitavelValidator.php)
- [LinkDePagamentoDoTitulo.php](../../../Modules/Financeiro/Services/LinkDePagamentoDoTitulo.php)
- [MeioDePagarDoTitulo.php](../../../Modules/Financeiro/Services/MeioDePagarDoTitulo.php)
- [PagamentoBancoService.php](../../../Modules/Financeiro/Services/PagamentoBancoService.php)
- [RateioService.php](../../../Modules/Financeiro/Services/RateioService.php)
- [ReguaCobrancaConfig.php](../../../Modules/Financeiro/Services/ReguaCobrancaConfig.php)
- [RetencaoNfseTituloService.php](../../../Modules/Financeiro/Services/RetencaoNfseTituloService.php)
- [TituloAutoService.php](../../../Modules/Financeiro/Services/TituloAutoService.php)
- [TituloService.php](../../../Modules/Financeiro/Services/TituloService.php)
- [UnificadoService.php](../../../Modules/Financeiro/Services/UnificadoService.php)

## Strategies — 1

- [CnabDirectStrategy.php](../../../Modules/Financeiro/Strategies/CnabDirectStrategy.php)

## Models / Entities — 24

- [AccountsLegacyMap.php](../../../Modules/Financeiro/Models/AccountsLegacyMap.php)
- [Advisor.php](../../../Modules/Financeiro/Models/Advisor.php)
- [AdvisorBusinessAccess.php](../../../Modules/Financeiro/Models/AdvisorBusinessAccess.php)
- [AiUsageLog.php](../../../Modules/Financeiro/Models/AiUsageLog.php)
- [BankStatementLine.php](../../../Modules/Financeiro/Models/BankStatementLine.php)
- [BoletoRemessa.php](../../../Modules/Financeiro/Models/BoletoRemessa.php)
- [CaixaMovimento.php](../../../Modules/Financeiro/Models/CaixaMovimento.php)
- [Categoria.php](../../../Modules/Financeiro/Models/Categoria.php)
- [CentroCusto.php](../../../Modules/Financeiro/Models/CentroCusto.php)
- [AppendOnlyBuilder.php](../../../Modules/Financeiro/Models/Concerns/AppendOnlyBuilder.php)
- [BusinessScope.php](../../../Modules/Financeiro/Models/Concerns/BusinessScope.php)
- [BusinessScopeImpl.php](../../../Modules/Financeiro/Models/Concerns/BusinessScopeImpl.php)
- [ConciliacaoRegra.php](../../../Modules/Financeiro/Models/ConciliacaoRegra.php)
- [ContaBancaria.php](../../../Modules/Financeiro/Models/ContaBancaria.php)
- [ContabilConta.php](../../../Modules/Financeiro/Models/ContabilConta.php)
- [DdaBoleto.php](../../../Modules/Financeiro/Models/DdaBoleto.php)
- [ExtratoLancamento.php](../../../Modules/Financeiro/Models/ExtratoLancamento.php)
- [PagamentoBanco.php](../../../Modules/Financeiro/Models/PagamentoBanco.php)
- [PlanoConta.php](../../../Modules/Financeiro/Models/PlanoConta.php)
- [Titulo.php](../../../Modules/Financeiro/Models/Titulo.php)
- [TituloAnexo.php](../../../Modules/Financeiro/Models/TituloAnexo.php)
- [TituloBaixa.php](../../../Modules/Financeiro/Models/TituloBaixa.php)
- [TituloComment.php](../../../Modules/Financeiro/Models/TituloComment.php)
- [TituloRateio.php](../../../Modules/Financeiro/Models/TituloRateio.php)

## Observers — 4

- [CashRegisterObserver.php](../../../Modules/Financeiro/Observers/CashRegisterObserver.php)
- [NfseEmissaoRetencaoObserver.php](../../../Modules/Financeiro/Observers/NfseEmissaoRetencaoObserver.php)
- [TransactionObserver.php](../../../Modules/Financeiro/Observers/TransactionObserver.php)
- [TransactionPaymentObserver.php](../../../Modules/Financeiro/Observers/TransactionPaymentObserver.php)

## Jobs — 2

- [CriarTituloDeVendaJob.php](../../../Modules/Financeiro/Jobs/CriarTituloDeVendaJob.php)
- [ReguaCobrancaJob.php](../../../Modules/Financeiro/Jobs/ReguaCobrancaJob.php)

## Events / Listeners — 6

- [CashRegisterClosed.php](../../../Modules/Financeiro/Events/CashRegisterClosed.php)
- [TituloCriado.php](../../../Modules/Financeiro/Events/TituloCriado.php)
- [OnCashRegisterClosedCreateFinanceiroTitulo.php](../../../Modules/Financeiro/Listeners/OnCashRegisterClosedCreateFinanceiroTitulo.php)
- [OnCobrancaPagaCreateFinanceiroTitulo.php](../../../Modules/Financeiro/Listeners/OnCobrancaPagaCreateFinanceiroTitulo.php)
- [OnTituloCriadoLog.php](../../../Modules/Financeiro/Listeners/OnTituloCriadoLog.php)
- [ProcessAsaasPixWebhookListener.php](../../../Modules/Financeiro/Listeners/ProcessAsaasPixWebhookListener.php)

## Console / Commands — 18

- [BackfillExtratoOfxCommand.php](../../../Modules/Financeiro/Console/Commands/BackfillExtratoOfxCommand.php)
- [BackfillPlanoContaCommand.php](../../../Modules/Financeiro/Console/Commands/BackfillPlanoContaCommand.php)
- [BridgeExpenseToTitulosCommand.php](../../../Modules/Financeiro/Console/Commands/BridgeExpenseToTitulosCommand.php)
- [CorrigirTipoLegadoCommand.php](../../../Modules/Financeiro/Console/Commands/CorrigirTipoLegadoCommand.php)
- [CusteioRkwCommand.php](../../../Modules/Financeiro/Console/Commands/CusteioRkwCommand.php)
- [DdaSyncCommand.php](../../../Modules/Financeiro/Console/Commands/DdaSyncCommand.php)
- [DemoAcessoCommand.php](../../../Modules/Financeiro/Console/Commands/DemoAcessoCommand.php)
- [DemoLimparCommand.php](../../../Modules/Financeiro/Console/Commands/DemoLimparCommand.php)
- [DevolucoesAbaterCommand.php](../../../Modules/Financeiro/Console/Commands/DevolucoesAbaterCommand.php)
- [FinanceiroHealthCommand.php](../../../Modules/Financeiro/Console/Commands/FinanceiroHealthCommand.php)
- [ImportarExtratoOfxCommand.php](../../../Modules/Financeiro/Console/Commands/ImportarExtratoOfxCommand.php)
- [InstallCommand.php](../../../Modules/Financeiro/Console/Commands/InstallCommand.php)
- [IssRetidoAjusteCommand.php](../../../Modules/Financeiro/Console/Commands/IssRetidoAjusteCommand.php)
- [PagamentosBancoSyncCommand.php](../../../Modules/Financeiro/Console/Commands/PagamentosBancoSyncCommand.php)
- [PluggySyncCommand.php](../../../Modules/Financeiro/Console/Commands/PluggySyncCommand.php)
- [ProvisionSmokeTenantCommand.php](../../../Modules/Financeiro/Console/Commands/ProvisionSmokeTenantCommand.php)
- [ReguaCobrancaCommand.php](../../../Modules/Financeiro/Console/Commands/ReguaCobrancaCommand.php)
- [ResyncFromCoreCommand.php](../../../Modules/Financeiro/Console/Commands/ResyncFromCoreCommand.php)

## Providers — 2

- [FinanceiroServiceProvider.php](../../../Modules/Financeiro/Providers/FinanceiroServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Financeiro/Providers/RouteServiceProvider.php)

## Rotas — 2

- [api.php](../../../Modules/Financeiro/Routes/api.php)
- [web.php](../../../Modules/Financeiro/Routes/web.php)

## Migrations (schema) — 40

- [2026_04_24_140001_create_fin_planos_conta_table.php](../../../Modules/Financeiro/Database/Migrations/2026_04_24_140001_create_fin_planos_conta_table.php)
- [2026_04_24_140002_create_fin_categorias_table.php](../../../Modules/Financeiro/Database/Migrations/2026_04_24_140002_create_fin_categorias_table.php)
- [2026_04_24_140003_create_fin_contas_bancarias_table.php](../../../Modules/Financeiro/Database/Migrations/2026_04_24_140003_create_fin_contas_bancarias_table.php)
- [2026_04_24_140004_create_fin_titulos_table.php](../../../Modules/Financeiro/Database/Migrations/2026_04_24_140004_create_fin_titulos_table.php)
- [2026_04_24_140005_create_fin_titulo_baixas_table.php](../../../Modules/Financeiro/Database/Migrations/2026_04_24_140005_create_fin_titulo_baixas_table.php)
- [2026_04_24_140006_create_fin_caixa_movimentos_table.php](../../../Modules/Financeiro/Database/Migrations/2026_04_24_140006_create_fin_caixa_movimentos_table.php)
- [2026_04_25_140101_create_fin_boleto_remessas_table.php](../../../Modules/Financeiro/Database/Migrations/2026_04_25_140101_create_fin_boleto_remessas_table.php)
- [2026_05_06_000001_add_rb_gateway_credential_to_fin_contas_bancarias.php](../../../Modules/Financeiro/Database/Migrations/2026_05_06_000001_add_rb_gateway_credential_to_fin_contas_bancarias.php)
- [2026_05_06_000002_add_saldo_cached_to_fin_contas_bancarias.php](../../../Modules/Financeiro/Database/Migrations/2026_05_06_000002_add_saldo_cached_to_fin_contas_bancarias.php)
- [2026_05_07_220000_create_fin_extrato_lancamentos_table.php](../../../Modules/Financeiro/Database/Migrations/2026_05_07_220000_create_fin_extrato_lancamentos_table.php)
- [2026_05_09_210000_create_accounts_legacy_map_table.php](../../../Modules/Financeiro/Database/Migrations/2026_05_09_210000_create_accounts_legacy_map_table.php)
- [2026_05_09_210001_add_legacy_columns_to_fin_contas_bancarias.php](../../../Modules/Financeiro/Database/Migrations/2026_05_09_210001_add_legacy_columns_to_fin_contas_bancarias.php)
- [2026_05_18_180000_add_conferido_to_fin_titulos.php](../../../Modules/Financeiro/Database/Migrations/2026_05_18_180000_add_conferido_to_fin_titulos.php)
- [2026_05_18_190000_create_fin_titulo_comments_table.php](../../../Modules/Financeiro/Database/Migrations/2026_05_18_190000_create_fin_titulo_comments_table.php)
- [2026_05_19_220000_create_fin_bank_statement_lines_table.php](../../../Modules/Financeiro/Database/Migrations/2026_05_19_220000_create_fin_bank_statement_lines_table.php)
- [2026_05_19_220001_create_fin_titulo_anexos_table.php](../../../Modules/Financeiro/Database/Migrations/2026_05_19_220001_create_fin_titulo_anexos_table.php)
- [2026_05_19_220002_add_aprovacao_to_fin_titulos.php](../../../Modules/Financeiro/Database/Migrations/2026_05_19_220002_add_aprovacao_to_fin_titulos.php)
- [2026_05_20_140000_create_advisors_table.php](../../../Modules/Financeiro/Database/Migrations/2026_05_20_140000_create_advisors_table.php)
- [2026_05_20_140001_create_advisor_business_access_table.php](../../../Modules/Financeiro/Database/Migrations/2026_05_20_140001_create_advisor_business_access_table.php)
- [2026_05_20_180000_create_ai_usage_log_table.php](../../../Modules/Financeiro/Database/Migrations/2026_05_20_180000_create_ai_usage_log_table.php)
- [2026_05_20_200000_make_titulo_baixa_conta_bancaria_optional.php](../../../Modules/Financeiro/Database/Migrations/2026_05_20_200000_make_titulo_baixa_conta_bancaria_optional.php)
- [2026_05_21_220000_add_caixa_bridge_to_fin_titulos_and_contas.php](../../../Modules/Financeiro/Database/Migrations/2026_05_21_220000_add_caixa_bridge_to_fin_titulos_and_contas.php)
- [2026_05_31_230000_add_conciliacao_cols_to_fin_extrato_lancamentos.php](../../../Modules/Financeiro/Database/Migrations/2026_05_31_230000_add_conciliacao_cols_to_fin_extrato_lancamentos.php)
- [2026_06_01_000000_add_unificacao_cols_to_fin_extrato_lancamentos.php](../../../Modules/Financeiro/Database/Migrations/2026_06_01_000000_add_unificacao_cols_to_fin_extrato_lancamentos.php)
- [2026_06_01_000001_add_external_id_unique_to_fin_extrato_lancamentos.php](../../../Modules/Financeiro/Database/Migrations/2026_06_01_000001_add_external_id_unique_to_fin_extrato_lancamentos.php)
- [2026_06_03_120000_add_forma_pagamento_to_fin_titulos.php](../../../Modules/Financeiro/Database/Migrations/2026_06_03_120000_add_forma_pagamento_to_fin_titulos.php)
- [2026_06_04_120000_add_conta_bancaria_id_to_fin_titulos.php](../../../Modules/Financeiro/Database/Migrations/2026_06_04_120000_add_conta_bancaria_id_to_fin_titulos.php)
- [2026_09_23_150000_add_dre_linha_to_fin_planos_conta.php](../../../Modules/Financeiro/Database/Migrations/2026_09_23_150000_add_dre_linha_to_fin_planos_conta.php)
- [2026_10_20_120000_add_classe_custo_to_fin_planos_conta.php](../../../Modules/Financeiro/Database/Migrations/2026_10_20_120000_add_classe_custo_to_fin_planos_conta.php)
- [2026_10_20_120000_create_fin_titulo_lembretes_table.php](../../../Modules/Financeiro/Database/Migrations/2026_10_20_120000_create_fin_titulo_lembretes_table.php)
- [2026_10_20_130000_add_retencao_to_fin_titulo_baixas_meio_pagamento.php](../../../Modules/Financeiro/Database/Migrations/2026_10_20_130000_add_retencao_to_fin_titulo_baixas_meio_pagamento.php)
- [2026_10_26_120000_add_fase_to_fin_titulo_lembretes.php](../../../Modules/Financeiro/Database/Migrations/2026_10_26_120000_add_fase_to_fin_titulo_lembretes.php)
- [2026_10_27_120000_create_fin_centros_custo_table.php](../../../Modules/Financeiro/Database/Migrations/2026_10_27_120000_create_fin_centros_custo_table.php)
- [2026_10_27_120000_create_fin_conciliacao_regras_table.php](../../../Modules/Financeiro/Database/Migrations/2026_10_27_120000_create_fin_conciliacao_regras_table.php)
- [2026_10_27_120000_create_fin_contabil_contas_table.php](../../../Modules/Financeiro/Database/Migrations/2026_10_27_120000_create_fin_contabil_contas_table.php)
- [2026_10_27_120000_create_fin_dda_boletos_table.php](../../../Modules/Financeiro/Database/Migrations/2026_10_27_120000_create_fin_dda_boletos_table.php)
- [2026_10_27_120000_create_fin_titulo_links_pagamento_table.php](../../../Modules/Financeiro/Database/Migrations/2026_10_27_120000_create_fin_titulo_links_pagamento_table.php)
- [2026_10_27_120001_create_fin_titulo_rateios_table.php](../../../Modules/Financeiro/Database/Migrations/2026_10_27_120001_create_fin_titulo_rateios_table.php)
- [2026_10_27_130000_create_fin_pagamentos_banco_table.php](../../../Modules/Financeiro/Database/Migrations/2026_10_27_130000_create_fin_pagamentos_banco_table.php)
- [2026_12_01_100100_add_origem_chave_to_fin_titulos.php](../../../Modules/Financeiro/Database/Migrations/2026_12_01_100100_add_origem_chave_to_fin_titulos.php)

## Seeders — 3

- [FinanceiroDatabaseSeeder.php](../../../Modules/Financeiro/Database/Seeders/FinanceiroDatabaseSeeder.php)
- [FinanceiroDemoSeeder.php](../../../Modules/Financeiro/Database/Seeders/FinanceiroDemoSeeder.php)
- [PlanoContasBrSeeder.php](../../../Modules/Financeiro/Database/Seeders/PlanoContasBrSeeder.php)

## Config — 2

- [config.php](../../../Modules/Financeiro/Config/config.php)
- [retention.php](../../../Modules/Financeiro/Config/retention.php)

## Views (Blade) — 3

- [index.blade.php](../../../Modules/Financeiro/Resources/views/index.blade.php)
- [master.blade.php](../../../Modules/Financeiro/Resources/views/layouts/master.blade.php)
- [dre.blade.php](../../../Modules/Financeiro/Resources/views/pdf/dre.blade.php)

## Telas (Inertia/React) — 24

- [Dashboard.tsx](../../../resources/js/Pages/Financeiro/Advisor/Dashboard.tsx)
- [Login.tsx](../../../resources/js/Pages/Financeiro/Advisor/Login.tsx)
- [AssinaturaAtualizar.tsx](../../../resources/js/Pages/Financeiro/AssinaturaAtualizar.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Caixa/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Categorias/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/CategoriasDespesa/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Cobranca/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Conciliacao/Index.tsx)
- [Contador.tsx](../../../resources/js/Pages/Financeiro/Configuracoes/Contador.tsx)
- [Contabilidade.tsx](../../../resources/js/Pages/Financeiro/Contabilidade.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/ContasBancarias/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/ContasPagar/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/ContasReceber/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Dashboard/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Despesas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Dre/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Extrato/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Fluxo/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Impostos/Index.tsx)
- [PagamentoPublico.tsx](../../../resources/js/Pages/Financeiro/PagamentoPublico.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/PlanoContas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Relatorios/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Financeiro/Unificado/Index.tsx)
- [Novo.tsx](../../../resources/js/Pages/Financeiro/Unificado/Novo.tsx)

## Componentes / apoio de tela — 41

- [CategoriaSheet.tsx](../../../resources/js/Pages/Financeiro/Categorias/components/CategoriaSheet.tsx)
- [AiResumoMes.tsx](../../../resources/js/Pages/Financeiro/Cobranca/_components/AiResumoMes.tsx)
- [CheatSheet.tsx](../../../resources/js/Pages/Financeiro/Cobranca/_components/CheatSheet.tsx)
- [DrawerCobranca.tsx](../../../resources/js/Pages/Financeiro/Cobranca/_components/DrawerCobranca.tsx)
- [FunnelStrip.tsx](../../../resources/js/Pages/Financeiro/Cobranca/_components/FunnelStrip.tsx)
- [SheetNovaCobranca.tsx](../../../resources/js/Pages/Financeiro/Cobranca/_components/SheetNovaCobranca.tsx)
- [SheetRemessaRetorno.tsx](../../../resources/js/Pages/Financeiro/Cobranca/_components/SheetRemessaRetorno.tsx)
- [atoms.tsx](../../../resources/js/Pages/Financeiro/Cobranca/_components/atoms.tsx)
- [ConfigurarBoletoSheet.tsx](../../../resources/js/Pages/Financeiro/ContasBancarias/components/ConfigurarBoletoSheet.tsx)
- [ContaSheet.tsx](../../../resources/js/Pages/Financeiro/ContasBancarias/components/ContaSheet.tsx)
- [NovaDespesaSheet.tsx](../../../resources/js/Pages/Financeiro/Despesas/_components/NovaDespesaSheet.tsx)
- [BalanceteView.tsx](../../../resources/js/Pages/Financeiro/Dre/_components/BalanceteView.tsx)
- [BalancoView.tsx](../../../resources/js/Pages/Financeiro/Dre/_components/BalancoView.tsx)
- [CusteioView.tsx](../../../resources/js/Pages/Financeiro/Dre/_components/CusteioView.tsx)
- [ClienteCombobox.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/ClienteCombobox.tsx)
- [FinAgeing.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinAgeing.tsx)
- [FinAnexosPanel.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinAnexosPanel.tsx)
- [FinAnomalyDetector.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinAnomalyDetector.tsx)
- [FinAuditTrail.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinAuditTrail.tsx)
- [FinBaixaSheet.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinBaixaSheet.tsx)
- [FinChecklistFechamento.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinChecklistFechamento.tsx)
- [FinCommentsThread.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinCommentsThread.tsx)
- [FinConferidoToggle.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinConferidoToggle.tsx)
- [FinCrossLinkify.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinCrossLinkify.tsx)
- [FinEditPanel.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinEditPanel.tsx)
- [FinMonthDigest.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinMonthDigest.tsx)
- [FinMonthResume.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinMonthResume.tsx)
- [FinOcrBoletoSheet.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinOcrBoletoSheet.tsx)
- [FinPartyHistory.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinPartyHistory.tsx)
- [FinPeriodBar.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinPeriodBar.tsx)
- [FinPillContaIndefinida.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinPillContaIndefinida.tsx)
- [FinPillFrescor.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinPillFrescor.tsx)
- [FinPresentationMode.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinPresentationMode.tsx)
- [FinTranscriptPDF.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinTranscriptPDF.tsx)
- [FinTroubleshooter.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/FinTroubleshooter.tsx)
- [PlanoContaCombobox.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/PlanoContaCombobox.tsx)
- [TituloCreateSheet.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/TituloCreateSheet.tsx)
- [TituloEditSheet.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/TituloEditSheet.tsx)
- [useFinFavs.tsx](../../../resources/js/Pages/Financeiro/Unificado/_components/useFinFavs.tsx)
- [FinStatStrip.tsx](../../../resources/js/Pages/Financeiro/_shared/FinStatStrip.tsx)
- [FinanceiroSubNav.tsx](../../../resources/js/Pages/Financeiro/_shared/FinanceiroSubNav.tsx)

## Charters (lei da tela) — 24

- [Dashboard.charter.md](../../../resources/js/Pages/Financeiro/Advisor/Dashboard.charter.md)
- [Login.charter.md](../../../resources/js/Pages/Financeiro/Advisor/Login.charter.md)
- [AssinaturaAtualizar.charter.md](../../../resources/js/Pages/Financeiro/AssinaturaAtualizar.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Caixa/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Categorias/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/CategoriasDespesa/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Cobranca/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Conciliacao/Index.charter.md)
- [Contador.charter.md](../../../resources/js/Pages/Financeiro/Configuracoes/Contador.charter.md)
- [Contabilidade.charter.md](../../../resources/js/Pages/Financeiro/Contabilidade.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/ContasBancarias/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/ContasPagar/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/ContasReceber/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Dashboard/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Despesas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Dre/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Extrato/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Fluxo/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Impostos/Index.charter.md)
- [PagamentoPublico.charter.md](../../../resources/js/Pages/Financeiro/PagamentoPublico.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/PlanoContas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Relatorios/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Financeiro/Unificado/Index.charter.md)
- [Novo.charter.md](../../../resources/js/Pages/Financeiro/Unificado/Novo.charter.md)

## Casos (contrato UC) — 24

- [Dashboard.casos.md](../../../resources/js/Pages/Financeiro/Advisor/Dashboard.casos.md)
- [Login.casos.md](../../../resources/js/Pages/Financeiro/Advisor/Login.casos.md)
- [AssinaturaAtualizar.casos.md](../../../resources/js/Pages/Financeiro/AssinaturaAtualizar.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Caixa/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Categorias/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/CategoriasDespesa/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Cobranca/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Conciliacao/Index.casos.md)
- [Contador.casos.md](../../../resources/js/Pages/Financeiro/Configuracoes/Contador.casos.md)
- [Contabilidade.casos.md](../../../resources/js/Pages/Financeiro/Contabilidade.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/ContasBancarias/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/ContasPagar/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/ContasReceber/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Dashboard/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Despesas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Dre/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Extrato/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Fluxo/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Impostos/Index.casos.md)
- [PagamentoPublico.casos.md](../../../resources/js/Pages/Financeiro/PagamentoPublico.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/PlanoContas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Relatorios/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Financeiro/Unificado/Index.casos.md)
- [Novo.casos.md](../../../resources/js/Pages/Financeiro/Unificado/Novo.casos.md)

## Testes (Pest) — 122

- 115 em [Modules/Financeiro/Tests/Feature/](../../../Modules/Financeiro/Tests/Feature)
- 2 em [Modules/Financeiro/Tests/Feature/Advisor/](../../../Modules/Financeiro/Tests/Feature/Advisor)
- 5 em [Modules/Financeiro/Tests/Unit/](../../../Modules/Financeiro/Tests/Unit)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 51

- [.gitkeep](../../../Modules/Financeiro/Config/.gitkeep)
- [.gitkeep](../../../Modules/Financeiro/Console/.gitkeep)
- [BoletoStrategy.php](../../../Modules/Financeiro/Contracts/BoletoStrategy.php)
- [CriaTituloAReceber.php](../../../Modules/Financeiro/Contracts/CriaTituloAReceber.php)
- [FonteDda.php](../../../Modules/Financeiro/Contracts/FonteDda.php)
- [PagadorBanco.php](../../../Modules/Financeiro/Contracts/PagadorBanco.php)
- [.gitkeep](../../../Modules/Financeiro/Database/Migrations/.gitkeep)
- [.gitkeep](../../../Modules/Financeiro/Database/Seeders/.gitkeep)
- [.gitkeep](../../../Modules/Financeiro/Database/factories/.gitkeep)
- [BoletoDdaRecebido.php](../../../Modules/Financeiro/Dto/BoletoDdaRecebido.php)
- [NovoTituloAReceber.php](../../../Modules/Financeiro/Dto/NovoTituloAReceber.php)
- [.gitkeep](../../../Modules/Financeiro/Entities/.gitkeep)
- [DreExport.php](../../../Modules/Financeiro/Exports/DreExport.php)
- [.gitkeep](../../../Modules/Financeiro/Http/Controllers/.gitkeep)
- [.gitkeep](../../../Modules/Financeiro/Http/Middleware/.gitkeep)
- [.gitkeep](../../../Modules/Financeiro/Http/Requests/.gitkeep)
- [LembreteCobrancaMail.php](../../../Modules/Financeiro/Mail/LembreteCobrancaMail.php)
- [.gitkeep](../../../Modules/Financeiro/Providers/.gitkeep)
- [BaixaRepository.php](../../../Modules/Financeiro/Repositories/BaixaRepository.php)
- [TituloRepository.php](../../../Modules/Financeiro/Repositories/TituloRepository.php)
- [.gitkeep](../../../Modules/Financeiro/Resources/assets/.gitkeep)
- [app.js](../../../Modules/Financeiro/Resources/assets/js/app.js)
- [app.scss](../../../Modules/Financeiro/Resources/assets/sass/app.scss)
- [.gitkeep](../../../Modules/Financeiro/Resources/lang/.gitkeep)
- [financeiro.php](../../../Modules/Financeiro/Resources/lang/pt/financeiro.php)
- [topnav.php](../../../Modules/Financeiro/Resources/menus/topnav.php)
- [.gitkeep](../../../Modules/Financeiro/Resources/views/.gitkeep)
- [.gitkeep](../../../Modules/Financeiro/Routes/.gitkeep)
- [.gitkeep](../../../Modules/Financeiro/Tests/Feature/.gitkeep)
- [.gitkeep](../../../Modules/Financeiro/Tests/Unit/.gitkeep)
- [composer.json](../../../Modules/Financeiro/composer.json)
- [module.json](../../../Modules/Financeiro/module.json)
- [SCOPE.md](../../../memory/requisitos/Financeiro/SCOPE.md)
- [filtro.ts](../../../resources/js/Pages/Financeiro/Categorias/_lib/filtro.ts)
- [cobranca-shared.ts](../../../resources/js/Pages/Financeiro/Cobranca/_lib/cobranca-shared.ts)
- [total-envio.ts](../../../resources/js/Pages/Financeiro/Despesas/_lib/total-envio.ts)
- [periodo.ts](../../../resources/js/Pages/Financeiro/Extrato/_lib/periodo.ts)
- [Index.review.md](../../../resources/js/Pages/Financeiro/Unificado/Index.review.md)
- [forma-pagamento.ts](../../../resources/js/Pages/Financeiro/Unificado/_lib/forma-pagamento.ts)
- [README.md](../../../resources/js/Pages/Financeiro/_cowork-bundle/README.md)
- [financeiro-ai.jsx](../../../resources/js/Pages/Financeiro/_cowork-bundle/financeiro-ai.jsx)
- [financeiro-app.jsx](../../../resources/js/Pages/Financeiro/_cowork-bundle/financeiro-app.jsx)
- [financeiro-curation.jsx](../../../resources/js/Pages/Financeiro/_cowork-bundle/financeiro-curation.jsx)
- [financeiro-data.jsx](../../../resources/js/Pages/Financeiro/_cowork-bundle/financeiro-data.jsx)
- [financeiro-icons.jsx](../../../resources/js/Pages/Financeiro/_cowork-bundle/financeiro-icons.jsx)
- [financeiro-output.jsx](../../../resources/js/Pages/Financeiro/_cowork-bundle/financeiro-output.jsx)
- [financeiro-telas-extras.jsx](../../../resources/js/Pages/Financeiro/_cowork-bundle/financeiro-telas-extras.jsx)
- [fsm-stepper.jsx](../../../resources/js/Pages/Financeiro/_cowork-bundle/fsm-stepper.jsx)
- [shell-app.jsx](../../../resources/js/Pages/Financeiro/_cowork-bundle/shell-app.jsx)
- [shell-data.jsx](../../../resources/js/Pages/Financeiro/_cowork-bundle/shell-data.jsx)
- [financeiroMenu.ts](../../../resources/js/Pages/Financeiro/_shared/financeiroMenu.ts)
