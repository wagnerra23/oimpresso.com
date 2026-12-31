---
name: "SUPERFÍCIE — PaymentGateway"
description: "Índice GERADO dos artefatos do módulo PaymentGateway reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: PaymentGateway
---

# 🗺️ Superfície de código — PaymentGateway

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs PaymentGateway --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/PaymentGateway/**` + `resources/js/Pages/PaymentGateway/**` + `resources/js/Pages/Settings/**` (namespaces Inertia `PaymentGateway`, `Settings`, declarados em `module-surface.mjs::PAGES_NS` porque diferem do nome do módulo `PaymentGateway` — confira com `--namespaces`), separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

## Controllers

- [DataController.php](../../../Modules/PaymentGateway/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/PaymentGateway/Http/Controllers/InstallController.php)
- [CobrancaCnabArquivosController.php](../../../Modules/PaymentGateway/Http/Controllers/Settings/CobrancaCnabArquivosController.php)
- [InterRemessaController.php](../../../Modules/PaymentGateway/Http/Controllers/Settings/InterRemessaController.php)
- [PaymentGatewaysCnabRetornoController.php](../../../Modules/PaymentGateway/Http/Controllers/Settings/PaymentGatewaysCnabRetornoController.php)
- [PaymentGatewaysController.php](../../../Modules/PaymentGateway/Http/Controllers/Settings/PaymentGatewaysController.php)
- [TefController.php](../../../Modules/PaymentGateway/Http/Controllers/TefController.php)
- [AsaasWebhookController.php](../../../Modules/PaymentGateway/Http/Controllers/Webhooks/AsaasWebhookController.php)
- [BcbPixWebhookController.php](../../../Modules/PaymentGateway/Http/Controllers/Webhooks/BcbPixWebhookController.php)
- [C6WebhookController.php](../../../Modules/PaymentGateway/Http/Controllers/Webhooks/C6WebhookController.php)
- [CoraWebhookController.php](../../../Modules/PaymentGateway/Http/Controllers/Webhooks/CoraWebhookController.php)
- [InterPixWebhookController.php](../../../Modules/PaymentGateway/Http/Controllers/Webhooks/InterPixWebhookController.php)
- [InterWebhookController.php](../../../Modules/PaymentGateway/Http/Controllers/Webhooks/InterWebhookController.php)
- [PagarmeWebhookController.php](../../../Modules/PaymentGateway/Http/Controllers/Webhooks/PagarmeWebhookController.php)
- [SicoobApiWebhookController.php](../../../Modules/PaymentGateway/Http/Controllers/Webhooks/SicoobApiWebhookController.php)
- [SicrediApiWebhookController.php](../../../Modules/PaymentGateway/Http/Controllers/Webhooks/SicrediApiWebhookController.php)
- [WebhookProcessor.php](../../../Modules/PaymentGateway/Http/Controllers/Webhooks/WebhookProcessor.php)

## Services

- [BaixaDeBoletoMigrado.php](../../../Modules/PaymentGateway/Services/BaixaDeBoletoMigrado.php)
- [BoletoNoBanco.php](../../../Modules/PaymentGateway/Services/BoletoNoBanco.php)
- [BoletosDaVendaParaAnexo.php](../../../Modules/PaymentGateway/Services/BoletosDaVendaParaAnexo.php)
- [CnabBoletoAdapter.php](../../../Modules/PaymentGateway/Services/Cnab/CnabBoletoAdapter.php)
- [CnabRetornoLeitura.php](../../../Modules/PaymentGateway/Services/Cnab/CnabRetornoLeitura.php)
- [AilosCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/AilosCnabDriver.php)
- [BBCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/BBCnabDriver.php)
- [BanrisulCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/BanrisulCnabDriver.php)
- [BradescoCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/BradescoCnabDriver.php)
- [BtgCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/BtgCnabDriver.php)
- [CaixaCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/CaixaCnabDriver.php)
- [CresolCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/CresolCnabDriver.php)
- [InterCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/InterCnabDriver.php)
- [ItauCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/ItauCnabDriver.php)
- [SantanderCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/SantanderCnabDriver.php)
- [SicoobCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/SicoobCnabDriver.php)
- [SicrediCnabDriver.php](../../../Modules/PaymentGateway/Services/Cnab/Drivers/SicrediCnabDriver.php)
- [BoletoInterPorArquivo.php](../../../Modules/PaymentGateway/Services/Cnab/Inter/BoletoInterPorArquivo.php)
- [InterLoteRemessa.php](../../../Modules/PaymentGateway/Services/Cnab/Inter/InterLoteRemessa.php)
- [InterPassoDoDia.php](../../../Modules/PaymentGateway/Services/Cnab/Inter/InterPassoDoDia.php)
- [InterRemessa400.php](../../../Modules/PaymentGateway/Services/Cnab/Inter/InterRemessa400.php)
- [InterRetorno.php](../../../Modules/PaymentGateway/Services/Cnab/Inter/InterRetorno.php)
- [RetornoDoDia.php](../../../Modules/PaymentGateway/Services/Cnab/RetornoDoDia.php)
- [CobrancaDoAppGateway.php](../../../Modules/PaymentGateway/Services/CobrancaDoAppGateway.php)
- [CobrancaDoTesteComContrato.php](../../../Modules/PaymentGateway/Services/CobrancaDoTesteComContrato.php)
- [CobrancaVivaDaDivida.php](../../../Modules/PaymentGateway/Services/CobrancaVivaDaDivida.php)
- [ConferirEmissaoPendente.php](../../../Modules/PaymentGateway/Services/ConferirEmissaoPendente.php)
- [CopiaCredencialLegadaRb.php](../../../Modules/PaymentGateway/Services/CopiaCredencialLegadaRb.php)
- [DescontoPontualidade.php](../../../Modules/PaymentGateway/Services/DescontoPontualidade.php)
- [AsaasDriver.php](../../../Modules/PaymentGateway/Services/Drivers/AsaasDriver.php)
- [BBApiDriver.php](../../../Modules/PaymentGateway/Services/Drivers/BBApiDriver.php)
- [BcbPixDriver.php](../../../Modules/PaymentGateway/Services/Drivers/BcbPixDriver.php)
- [C6Driver.php](../../../Modules/PaymentGateway/Services/Drivers/C6Driver.php)
- [CoraDriver.php](../../../Modules/PaymentGateway/Services/Drivers/CoraDriver.php)
- [InterDriver.php](../../../Modules/PaymentGateway/Services/Drivers/InterDriver.php)
- [PagarmeDriver.php](../../../Modules/PaymentGateway/Services/Drivers/PagarmeDriver.php)
- [SicoobApiDriver.php](../../../Modules/PaymentGateway/Services/Drivers/SicoobApiDriver.php)
- [SicrediApiDriver.php](../../../Modules/PaymentGateway/Services/Drivers/SicrediApiDriver.php)
- [HealthCheckService.php](../../../Modules/PaymentGateway/Services/HealthCheckService.php)
- [HttpClientFactory.php](../../../Modules/PaymentGateway/Services/HttpClientFactory.php)
- [JurosMultaCarteira.php](../../../Modules/PaymentGateway/Services/JurosMultaCarteira.php)
- [PagadorDoBoleto.php](../../../Modules/PaymentGateway/Services/PagadorDoBoleto.php)
- [PagamentoDevolvido.php](../../../Modules/PaymentGateway/Services/PagamentoDevolvido.php)
- [PaymentGatewayService.php](../../../Modules/PaymentGateway/Services/PaymentGatewayService.php)
- [ReconciliarCobrancaService.php](../../../Modules/PaymentGateway/Services/ReconciliarCobrancaService.php)
- [StatusDaCobrancaMigrada.php](../../../Modules/PaymentGateway/Services/StatusDaCobrancaMigrada.php)
- [SimuladorTefDriver.php](../../../Modules/PaymentGateway/Services/Tef/SimuladorTefDriver.php)
- [TefService.php](../../../Modules/PaymentGateway/Services/Tef/TefService.php)
- [CobrancaWebhookResolver.php](../../../Modules/PaymentGateway/Services/Webhook/CobrancaWebhookResolver.php)
- [EnderecoWebhook.php](../../../Modules/PaymentGateway/Services/Webhook/EnderecoWebhook.php)
- [WebhookEventId.php](../../../Modules/PaymentGateway/Services/Webhook/WebhookEventId.php)

## Models / Entities

- [CnabRetornoUpload.php](../../../Modules/PaymentGateway/Models/CnabRetornoUpload.php)
- [Cobranca.php](../../../Modules/PaymentGateway/Models/Cobranca.php)
- [TrilhaDeAuditoriaBuilder.php](../../../Modules/PaymentGateway/Models/Concerns/TrilhaDeAuditoriaBuilder.php)
- [GatewayWebhookEvent.php](../../../Modules/PaymentGateway/Models/GatewayWebhookEvent.php)
- [InterWebhookLog.php](../../../Modules/PaymentGateway/Models/InterWebhookLog.php)
- [PaymentGatewayCredential.php](../../../Modules/PaymentGateway/Models/PaymentGatewayCredential.php)
- [TefTransacao.php](../../../Modules/PaymentGateway/Models/TefTransacao.php)

## Jobs

- [CancelarCobrancaDoTesteJob.php](../../../Modules/PaymentGateway/Jobs/CancelarCobrancaDoTesteJob.php)
- [CancelarCobrancasDaVendaJob.php](../../../Modules/PaymentGateway/Jobs/CancelarCobrancasDaVendaJob.php)
- [CnabRetornoProcessor.php](../../../Modules/PaymentGateway/Jobs/CnabRetornoProcessor.php)
- [ConferirCobrancaDoAvisoJob.php](../../../Modules/PaymentGateway/Jobs/ConferirCobrancaDoAvisoJob.php)
- [ProcessarWebhookBcbPixJob.php](../../../Modules/PaymentGateway/Jobs/ProcessarWebhookBcbPixJob.php)
- [ProcessarWebhookPixInterJob.php](../../../Modules/PaymentGateway/Jobs/ProcessarWebhookPixInterJob.php)
- [RetryOrphanWebhookJob.php](../../../Modules/PaymentGateway/Jobs/RetryOrphanWebhookJob.php)

## Events / Listeners

- [CobrancaCancelada.php](../../../Modules/PaymentGateway/Events/CobrancaCancelada.php)
- [CobrancaCanceladaPaga.php](../../../Modules/PaymentGateway/Events/CobrancaCanceladaPaga.php)
- [CobrancaEmitida.php](../../../Modules/PaymentGateway/Events/CobrancaEmitida.php)
- [CobrancaErro.php](../../../Modules/PaymentGateway/Events/CobrancaErro.php)
- [CobrancaPaga.php](../../../Modules/PaymentGateway/Events/CobrancaPaga.php)
- [CobrancaPagaDevolvida.php](../../../Modules/PaymentGateway/Events/CobrancaPagaDevolvida.php)
- [CobrancaVencida.php](../../../Modules/PaymentGateway/Events/CobrancaVencida.php)
- [RecorrenciaPixAtualizada.php](../../../Modules/PaymentGateway/Events/RecorrenciaPixAtualizada.php)
- [RetornoCnabAplicado.php](../../../Modules/PaymentGateway/Events/RetornoCnabAplicado.php)
- [LancarPagamentoDaCobrancaNaVenda.php](../../../Modules/PaymentGateway/Listeners/LancarPagamentoDaCobrancaNaVenda.php)

## Console / Commands

- [C6ConferirBoletosCommand.php](../../../Modules/PaymentGateway/Console/Commands/C6ConferirBoletosCommand.php)
- [CorrigirStatusVazioCobrancasCommand.php](../../../Modules/PaymentGateway/Console/Commands/CorrigirStatusVazioCobrancasCommand.php)
- [EmitTrialExpiredCobrancasCommand.php](../../../Modules/PaymentGateway/Console/Commands/EmitTrialExpiredCobrancasCommand.php)
- [InterConferirBoletosCommand.php](../../../Modules/PaymentGateway/Console/Commands/InterConferirBoletosCommand.php)
- [InterImportarRecebimentosCommand.php](../../../Modules/PaymentGateway/Console/Commands/InterImportarRecebimentosCommand.php)
- [InterReconcilePixCommand.php](../../../Modules/PaymentGateway/Console/Commands/InterReconcilePixCommand.php)
- [RegisterC6WebhookCommand.php](../../../Modules/PaymentGateway/Console/Commands/RegisterC6WebhookCommand.php)
- [RegisterCoraWebhookCommand.php](../../../Modules/PaymentGateway/Console/Commands/RegisterCoraWebhookCommand.php)
- [RegisterInterWebhookCommand.php](../../../Modules/PaymentGateway/Console/Commands/RegisterInterWebhookCommand.php)
- [RegisterPermissionsCommand.php](../../../Modules/PaymentGateway/Console/Commands/RegisterPermissionsCommand.php)
- [RegisterSicrediApiWebhookCommand.php](../../../Modules/PaymentGateway/Console/Commands/RegisterSicrediApiWebhookCommand.php)
- [RetryOrphanWebhookCommand.php](../../../Modules/PaymentGateway/Console/Commands/RetryOrphanWebhookCommand.php)
- [RewrapCredentialsCommand.php](../../../Modules/PaymentGateway/Console/Commands/RewrapCredentialsCommand.php)
- [TesteEContratoCommand.php](../../../Modules/PaymentGateway/Console/Commands/TesteEContratoCommand.php)

## Providers

- [PaymentGatewayServiceProvider.php](../../../Modules/PaymentGateway/Providers/PaymentGatewayServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/PaymentGateway/Providers/RouteServiceProvider.php)

## Rotas

- [web.php](../../../Modules/PaymentGateway/Routes/web.php)

## Migrations (schema)

- [2026_05_19_120000_create_payment_gateway_credentials_table.php](../../../Modules/PaymentGateway/Database/Migrations/2026_05_19_120000_create_payment_gateway_credentials_table.php)
- [2026_05_19_120001_create_cobrancas_table.php](../../../Modules/PaymentGateway/Database/Migrations/2026_05_19_120001_create_cobrancas_table.php)
- [2026_05_19_120002_create_gateway_webhook_events_table.php](../../../Modules/PaymentGateway/Database/Migrations/2026_05_19_120002_create_gateway_webhook_events_table.php)
- [2026_05_19_130000_add_payment_gateway_credential_id_to_fin_contas_bancarias.php](../../../Modules/PaymentGateway/Database/Migrations/2026_05_19_130000_add_payment_gateway_credential_id_to_fin_contas_bancarias.php)
- [2026_05_20_120000_create_inter_webhook_log_table.php](../../../Modules/PaymentGateway/Database/Migrations/2026_05_20_120000_create_inter_webhook_log_table.php)
- [2026_05_26_120000_expand_payment_gateway_credentials_gateway_key_for_cnab.php](../../../Modules/PaymentGateway/Database/Migrations/2026_05_26_120000_expand_payment_gateway_credentials_gateway_key_for_cnab.php)
- [2026_05_26_120100_create_cnab_retorno_uploads_table.php](../../../Modules/PaymentGateway/Database/Migrations/2026_05_26_120100_create_cnab_retorno_uploads_table.php)
- [2026_05_27_120000_add_sicoob_api_to_payment_gateway_credentials.php](../../../Modules/PaymentGateway/Database/Migrations/2026_05_27_120000_add_sicoob_api_to_payment_gateway_credentials.php)
- [2026_05_27_140000_drop_mtls_columns_sicoob_reusa_nfecertificado.php](../../../Modules/PaymentGateway/Database/Migrations/2026_05_27_140000_drop_mtls_columns_sicoob_reusa_nfecertificado.php)
- [2026_06_08_120000_add_fin_titulo_to_cobrancas_origem_type.php](../../../Modules/PaymentGateway/Database/Migrations/2026_06_08_120000_add_fin_titulo_to_cobrancas_origem_type.php)
- [2026_06_13_080000_alter_payment_gateway_credentials_config_json_to_longtext.php](../../../Modules/PaymentGateway/Database/Migrations/2026_06_13_080000_alter_payment_gateway_credentials_config_json_to_longtext.php)
- [2026_10_27_150000_create_tef_transacoes_table.php](../../../Modules/PaymentGateway/Database/Migrations/2026_10_27_150000_create_tef_transacoes_table.php)
- [2026_10_30_120000_add_cnab_ultimo_numero_to_payment_gateway_credentials.php](../../../Modules/PaymentGateway/Database/Migrations/2026_10_30_120000_add_cnab_ultimo_numero_to_payment_gateway_credentials.php)
- [2026_11_23_120000_copia_credenciais_rb_para_payment_gateway.php](../../../Modules/PaymentGateway/Database/Migrations/2026_11_23_120000_copia_credenciais_rb_para_payment_gateway.php)
- [2026_12_15_120000_add_cora_to_payment_gateway_credentials.php](../../../Modules/PaymentGateway/Database/Migrations/2026_12_15_120000_add_cora_to_payment_gateway_credentials.php)
- [2026_12_15_130000_add_sicredi_api_to_payment_gateway_credentials.php](../../../Modules/PaymentGateway/Database/Migrations/2026_12_15_130000_add_sicredi_api_to_payment_gateway_credentials.php)
- [2026_12_22_120000_add_confirmacao_to_cnab_retorno_uploads.php](../../../Modules/PaymentGateway/Database/Migrations/2026_12_22_120000_add_confirmacao_to_cnab_retorno_uploads.php)
- [2026_12_24_120000_add_inter_cnab_to_payment_gateway_credentials.php](../../../Modules/PaymentGateway/Database/Migrations/2026_12_24_120000_add_inter_cnab_to_payment_gateway_credentials.php)
- [2026_12_24_211000_add_acrescimo_centavos_to_cobrancas.php](../../../Modules/PaymentGateway/Database/Migrations/2026_12_24_211000_add_acrescimo_centavos_to_cobrancas.php)

## Config

- [config.php](../../../Modules/PaymentGateway/Config/config.php)

## Telas (Inertia/React)

- [CnabRetorno.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/CnabRetorno.tsx)
- [Index.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index.tsx)

## Componentes / apoio de tela

- [ArquivosDoInter.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/ArquivosDoInter.tsx)
- [CamposInterPorArquivo.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/CamposInterPorArquivo.tsx)
- [CheatSheetSettings.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/CheatSheetSettings.tsx)
- [ConfirmToggleModal.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/ConfirmToggleModal.tsx)
- [DrawerGateway.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/DrawerGateway.tsx)
- [PassosDoInter.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/PassosDoInter.tsx)
- [PreviaRetornoCnab.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/PreviaRetornoCnab.tsx)
- [PreviaRetornoInter.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/PreviaRetornoInter.tsx)
- [SheetNovoGateway.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/SheetNovoGateway.tsx)
- [TrazerRetornoInter.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/TrazerRetornoInter.tsx)
- [atoms-settings.tsx](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/atoms-settings.tsx)

## Charters (lei da tela)

- [CnabRetorno.charter.md](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/CnabRetorno.charter.md)
- [Index.charter.md](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index.charter.md)

## Casos (contrato UC)

- [CnabRetorno.casos.md](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/CnabRetorno.casos.md)
- [Index.casos.md](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index.casos.md)

## Testes (Pest)

- [Modules/PaymentGateway/Tests/Feature/](../../../Modules/PaymentGateway/Tests/Feature)
- [Modules/PaymentGateway/Tests/Feature/Cnab/Drivers/](../../../Modules/PaymentGateway/Tests/Feature/Cnab/Drivers)
- [Modules/PaymentGateway/Tests/Feature/Settings/](../../../Modules/PaymentGateway/Tests/Feature/Settings)
- [Modules/PaymentGateway/Tests/Support/](../../../Modules/PaymentGateway/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc)

- [CartaoNaPaginaDriver.php](../../../Modules/PaymentGateway/Contracts/CartaoNaPaginaDriver.php)
- [CobrancaRecorrenteDriver.php](../../../Modules/PaymentGateway/Contracts/CobrancaRecorrenteDriver.php)
- [LocalizaBoletoDriver.php](../../../Modules/PaymentGateway/Contracts/LocalizaBoletoDriver.php)
- [NegativacaoDriver.php](../../../Modules/PaymentGateway/Contracts/NegativacaoDriver.php)
- [PaymentDriverContract.php](../../../Modules/PaymentGateway/Contracts/PaymentDriverContract.php)
- [PaymentGatewayContract.php](../../../Modules/PaymentGateway/Contracts/PaymentGatewayContract.php)
- [TefDriver.php](../../../Modules/PaymentGateway/Contracts/TefDriver.php)
- [CardToken.php](../../../Modules/PaymentGateway/Dto/CardToken.php)
- [CobrancaEmitidaResult.php](../../../Modules/PaymentGateway/Dto/CobrancaEmitidaResult.php)
- [CobrancaStatus.php](../../../Modules/PaymentGateway/Dto/CobrancaStatus.php)
- [DriverHealth.php](../../../Modules/PaymentGateway/Dto/DriverHealth.php)
- [EmitirCobrancaInput.php](../../../Modules/PaymentGateway/Dto/EmitirCobrancaInput.php)
- [TefRespostaTerminal.php](../../../Modules/PaymentGateway/Dto/TefRespostaTerminal.php)
- [CardDeclinedException.php](../../../Modules/PaymentGateway/Exceptions/CardDeclinedException.php)
- [CobrancaJaPagaException.php](../../../Modules/PaymentGateway/Exceptions/CobrancaJaPagaException.php)
- [CredentialMisconfiguredException.php](../../../Modules/PaymentGateway/Exceptions/CredentialMisconfiguredException.php)
- [DividaJaCobradaException.php](../../../Modules/PaymentGateway/Exceptions/DividaJaCobradaException.php)
- [DriverNotSupportedException.php](../../../Modules/PaymentGateway/Exceptions/DriverNotSupportedException.php)
- [EmissaoSemRespostaException.php](../../../Modules/PaymentGateway/Exceptions/EmissaoSemRespostaException.php)
- [GatewayUnavailableException.php](../../../Modules/PaymentGateway/Exceptions/GatewayUnavailableException.php)
- [IdempotencyConflictException.php](../../../Modules/PaymentGateway/Exceptions/IdempotencyConflictException.php)
- [InvalidPayerException.php](../../../Modules/PaymentGateway/Exceptions/InvalidPayerException.php)
- [PaymentGatewayException.php](../../../Modules/PaymentGateway/Exceptions/PaymentGatewayException.php)
- [WebhookSignatureInvalidException.php](../../../Modules/PaymentGateway/Exceptions/WebhookSignatureInvalidException.php)
- [CobrancaQuery.php](../../../Modules/PaymentGateway/Repositories/CobrancaQuery.php)
- [arquivos-inter.ts](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_lib/arquivos-inter.ts)
- [gateway-shared.ts](../../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_lib/gateway-shared.ts)
- [paymentgateway.php](../../../Modules/PaymentGateway/Resources/lang/pt-BR/paymentgateway.php)
- [paymentgateway.php](../../../Modules/PaymentGateway/Resources/lang/pt/paymentgateway.php)
- [PastaDoCertificado.php](../../../Modules/PaymentGateway/Support/PastaDoCertificado.php)
- [composer.json](../../../Modules/PaymentGateway/composer.json)
- [module.json](../../../Modules/PaymentGateway/module.json)
- [SCOPE.md](../../../memory/requisitos/PaymentGateway/SCOPE.md)
