---
name: "SUPERFÍCIE — Connector"
description: "Índice GERADO dos artefatos do módulo Connector reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Connector
---

# 🗺️ Superfície de código — Connector

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Connector --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Connector/**` + `resources/js/Pages/Connector/**` + `resources/js/Pages/Api/**` (namespaces Inertia `Connector`, `Api`, declarados em `module-surface.mjs::PAGES_NS` porque diferem do nome do módulo `Connector` — confira com `--namespaces`), separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

## Controllers

- [ApiController.php](../../../Modules/Connector/Http/Controllers/Api/ApiController.php)
- [AttendanceController.php](../../../Modules/Connector/Http/Controllers/Api/AttendanceController.php)
- [BaseApiController.php](../../../Modules/Connector/Http/Controllers/Api/BaseApiController.php)
- [BrandController.php](../../../Modules/Connector/Http/Controllers/Api/BrandController.php)
- [BusinessController.php](../../../Modules/Connector/Http/Controllers/Api/BusinessController.php)
- [BusinessLocationController.php](../../../Modules/Connector/Http/Controllers/Api/BusinessLocationController.php)
- [CashRegisterController.php](../../../Modules/Connector/Http/Controllers/Api/CashRegisterController.php)
- [CategoryController.php](../../../Modules/Connector/Http/Controllers/Api/CategoryController.php)
- [CheckUpdateController.php](../../../Modules/Connector/Http/Controllers/Api/CheckUpdateController.php)
- [CommonResourceController.php](../../../Modules/Connector/Http/Controllers/Api/CommonResourceController.php)
- [ContactController.php](../../../Modules/Connector/Http/Controllers/Api/ContactController.php)
- [CallLogsController.php](../../../Modules/Connector/Http/Controllers/Api/Crm/CallLogsController.php)
- [FollowUpController.php](../../../Modules/Connector/Http/Controllers/Api/Crm/FollowUpController.php)
- [EntradasNaLojaController.php](../../../Modules/Connector/Http/Controllers/Api/EntradasNaLojaController.php)
- [ExpenseController.php](../../../Modules/Connector/Http/Controllers/Api/ExpenseController.php)
- [LicencaComputadorController.php](../../../Modules/Connector/Http/Controllers/Api/LicencaComputadorController.php)
- [MensalidadeController.php](../../../Modules/Connector/Http/Controllers/Api/MensalidadeController.php)
- [OImpressoRegistroController.php](../../../Modules/Connector/Http/Controllers/Api/OImpressoRegistroController.php)
- [ProductController.php](../../../Modules/Connector/Http/Controllers/Api/ProductController.php)
- [ProductSellController.php](../../../Modules/Connector/Http/Controllers/Api/ProductSellController.php)
- [SellController.php](../../../Modules/Connector/Http/Controllers/Api/SellController.php)
- [SuperadminController.php](../../../Modules/Connector/Http/Controllers/Api/SuperadminController.php)
- [TableController.php](../../../Modules/Connector/Http/Controllers/Api/TableController.php)
- [TaxController.php](../../../Modules/Connector/Http/Controllers/Api/TaxController.php)
- [TypesOfServiceController.php](../../../Modules/Connector/Http/Controllers/Api/TypesOfServiceController.php)
- [UnitController.php](../../../Modules/Connector/Http/Controllers/Api/UnitController.php)
- [UserController.php](../../../Modules/Connector/Http/Controllers/Api/UserController.php)
- [ClientController.php](../../../Modules/Connector/Http/Controllers/ClientController.php)
- [DataController.php](../../../Modules/Connector/Http/Controllers/DataController.php)
- [DocumentacaoController.php](../../../Modules/Connector/Http/Controllers/DocumentacaoController.php)
- [InstallController.php](../../../Modules/Connector/Http/Controllers/InstallController.php)
- [WebhookDestinoController.php](../../../Modules/Connector/Http/Controllers/WebhookDestinoController.php)

## Requests (validação)

- [AcceptDelphiTokenHandshakeRequest.php](../../../Modules/Connector/Http/Requests/AcceptDelphiTokenHandshakeRequest.php)
- [RegisterUserRequest.php](../../../Modules/Connector/Http/Requests/RegisterUserRequest.php)
- [StoreAttendanceApiRequest.php](../../../Modules/Connector/Http/Requests/StoreAttendanceApiRequest.php)
- [StoreCashRegisterApiRequest.php](../../../Modules/Connector/Http/Requests/StoreCashRegisterApiRequest.php)
- [StoreContactApiRequest.php](../../../Modules/Connector/Http/Requests/StoreContactApiRequest.php)
- [StoreExpenseApiRequest.php](../../../Modules/Connector/Http/Requests/StoreExpenseApiRequest.php)
- [StoreFollowUpRequest.php](../../../Modules/Connector/Http/Requests/StoreFollowUpRequest.php)
- [StoreLicencaComputadorRequest.php](../../../Modules/Connector/Http/Requests/StoreLicencaComputadorRequest.php)
- [StoreNotificationDeliveryRequest.php](../../../Modules/Connector/Http/Requests/StoreNotificationDeliveryRequest.php)
- [StoreOauthClientRequest.php](../../../Modules/Connector/Http/Requests/StoreOauthClientRequest.php)
- [StoreProductApiRequest.php](../../../Modules/Connector/Http/Requests/StoreProductApiRequest.php)
- [StoreSellPosApiRequest.php](../../../Modules/Connector/Http/Requests/StoreSellPosApiRequest.php)
- [StoreSyncRequest.php](../../../Modules/Connector/Http/Requests/StoreSyncRequest.php)
- [StoreWebhookDestinoRequest.php](../../../Modules/Connector/Http/Requests/StoreWebhookDestinoRequest.php)
- [UpdateContactApiRequest.php](../../../Modules/Connector/Http/Requests/UpdateContactApiRequest.php)
- [UpdateExpenseApiRequest.php](../../../Modules/Connector/Http/Requests/UpdateExpenseApiRequest.php)
- [UpdateFollowUpRequest.php](../../../Modules/Connector/Http/Requests/UpdateFollowUpRequest.php)

## Middleware

- [CheckDemo.php](../../../Modules/Connector/Http/Middleware/CheckDemo.php)
- [LimitaChamadaSemLogin.php](../../../Modules/Connector/Http/Middleware/LimitaChamadaSemLogin.php)
- [RepeticaoSegura.php](../../../Modules/Connector/Http/Middleware/RepeticaoSegura.php)
- [SemPrecoDeCusto.php](../../../Modules/Connector/Http/Middleware/SemPrecoDeCusto.php)

## Services

- [ContactPayloadValidatorService.php](../../../Modules/Connector/Services/ContactPayloadValidatorService.php)
- [DelphiSyncService.php](../../../Modules/Connector/Services/DelphiSyncService.php)
- [DelphiVinculoService.php](../../../Modules/Connector/Services/DelphiVinculoService.php)
- [DocumentacaoDaApi.php](../../../Modules/Connector/Services/DocumentacaoDaApi.php)
- [DisparadorWebhookSaida.php](../../../Modules/Connector/Services/WebhookSaida/DisparadorWebhookSaida.php)
- [PainelWebhooks.php](../../../Modules/Connector/Services/WebhookSaida/PainelWebhooks.php)
- [ResolvedorDns.php](../../../Modules/Connector/Services/WebhookSaida/ResolvedorDns.php)
- [UrlDestinoRecusada.php](../../../Modules/Connector/Services/WebhookSaida/UrlDestinoRecusada.php)
- [ValidadorUrlDestino.php](../../../Modules/Connector/Services/WebhookSaida/ValidadorUrlDestino.php)

## Models / Entities

- [WebhookDestino.php](../../../Modules/Connector/Entities/WebhookDestino.php)
- [WebhookEntrega.php](../../../Modules/Connector/Entities/WebhookEntrega.php)

## Jobs

- [EnviarWebhookSaidaJob.php](../../../Modules/Connector/Jobs/EnviarWebhookSaidaJob.php)

## Events / Listeners

- [ConversaParaWebhookSaida.php](../../../Modules/Connector/Listeners/ConversaParaWebhookSaida.php)
- [MensalidadeParaWebhookSaida.php](../../../Modules/Connector/Listeners/MensalidadeParaWebhookSaida.php)
- [VendaFinalizadaParaWebhookSaida.php](../../../Modules/Connector/Listeners/VendaFinalizadaParaWebhookSaida.php)

## Console / Commands

- [AuditoriaEnviarCommand.php](../../../Modules/Connector/Console/Commands/AuditoriaEnviarCommand.php)
- [ConnectorHealthCommand.php](../../../Modules/Connector/Console/Commands/ConnectorHealthCommand.php)

## Providers

- [AuthConnectorServiceProvider.php](../../../Modules/Connector/Providers/AuthConnectorServiceProvider.php)
- [ConnectorServiceProvider.php](../../../Modules/Connector/Providers/ConnectorServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Connector/Providers/RouteServiceProvider.php)

## Rotas

- [api.php](../../../Modules/Connector/Routes/api.php)
- [web.php](../../../Modules/Connector/Routes/web.php)

## Migrations (schema)

- [2020_08_18_123107_add_connector_module_version_to_system_table.php](../../../Modules/Connector/Database/Migrations/2020_08_18_123107_add_connector_module_version_to_system_table.php)
- [2026_10_26_000001_create_connector_webhooks_saida_tables.php](../../../Modules/Connector/Database/Migrations/2026_10_26_000001_create_connector_webhooks_saida_tables.php)
- [2026_12_22_120000_add_chave_unica_to_connector_webhook_entregas.php](../../../Modules/Connector/Database/Migrations/2026_12_22_120000_add_chave_unica_to_connector_webhook_entregas.php)

## Seeders

- [ConnectorDatabaseSeeder.php](../../../Modules/Connector/Database/Seeders/ConnectorDatabaseSeeder.php)

## Config

- [config.php](../../../Modules/Connector/Config/config.php)
- [documentacao.php](../../../Modules/Connector/Config/documentacao.php)

## Telas (Inertia/React)

- [Avisos.tsx](../../../Modules/Connector/Resources/js/Pages/Api/Avisos.tsx)
- [Documentacao.tsx](../../../Modules/Connector/Resources/js/Pages/Api/Documentacao.tsx)
- [Index.tsx](../../../Modules/Connector/Resources/js/Pages/Api/Index.tsx)

## Componentes / apoio de tela

- [ConnectorAbas.tsx](../../../Modules/Connector/Resources/js/Pages/Api/_components/ConnectorAbas.tsx)
- [QuemUsa.tsx](../../../Modules/Connector/Resources/js/Pages/Api/_components/QuemUsa.tsx)
- [RegrasDaCredencial.tsx](../../../Modules/Connector/Resources/js/Pages/Api/_components/RegrasDaCredencial.tsx)
- [WebhooksAba.tsx](../../../Modules/Connector/Resources/js/Pages/Api/_components/WebhooksAba.tsx)

## Charters (lei da tela)

- [Avisos.charter.md](../../../Modules/Connector/Resources/js/Pages/Api/Avisos.charter.md)
- [Documentacao.charter.md](../../../Modules/Connector/Resources/js/Pages/Api/Documentacao.charter.md)
- [Index.charter.md](../../../Modules/Connector/Resources/js/Pages/Api/Index.charter.md)

## Casos (contrato UC)

- [Avisos.casos.md](../../../Modules/Connector/Resources/js/Pages/Api/Avisos.casos.md)
- [Documentacao.casos.md](../../../Modules/Connector/Resources/js/Pages/Api/Documentacao.casos.md)
- [Index.casos.md](../../../Modules/Connector/Resources/js/Pages/Api/Index.casos.md)

## Testes (Pest)

- [Modules/Connector/Tests/Feature/](../../../Modules/Connector/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc)

- [.gitkeep](../../../Modules/Connector/Config/.gitkeep)
- [.gitkeep](../../../Modules/Connector/Console/.gitkeep)
- [.gitkeep](../../../Modules/Connector/Database/Migrations/.gitkeep)
- [.gitkeep](../../../Modules/Connector/Database/Seeders/.gitkeep)
- [.gitkeep](../../../Modules/Connector/Database/factories/.gitkeep)
- [.gitkeep](../../../Modules/Connector/Entities/.gitkeep)
- [.gitkeep](../../../Modules/Connector/Http/Controllers/.gitkeep)
- [.gitkeep](../../../Modules/Connector/Http/Middleware/.gitkeep)
- [.gitkeep](../../../Modules/Connector/Http/Requests/.gitkeep)
- [NewPassword.php](../../../Modules/Connector/Notifications/NewPassword.php)
- [.gitkeep](../../../Modules/Connector/Providers/.gitkeep)
- [.gitkeep](../../../Modules/Connector/Resources/assets/.gitkeep)
- [quemUsaTexto.ts](../../../Modules/Connector/Resources/js/Pages/Api/_components/quemUsaTexto.ts)
- [regrasTexto.ts](../../../Modules/Connector/Resources/js/Pages/Api/_components/regrasTexto.ts)
- [tabela.ts](../../../Modules/Connector/Resources/js/Pages/Api/_components/tabela.ts)
- [.gitkeep](../../../Modules/Connector/Resources/lang/.gitkeep)
- [lang.php](../../../Modules/Connector/Resources/lang/ar/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/ce/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/de/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/en/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/es/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/fr/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/hi/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/id/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/lo/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/nl/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/ps/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/pt/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/ro/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/sq/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/tr/lang.php)
- [lang.php](../../../Modules/Connector/Resources/lang/vi/lang.php)
- [.gitkeep](../../../Modules/Connector/Resources/views/.gitkeep)
- [.gitkeep](../../../Modules/Connector/Tests/.gitkeep)
- [BusinessLocationResource.php](../../../Modules/Connector/Transformers/BusinessLocationResource.php)
- [BusinessResource.php](../../../Modules/Connector/Transformers/BusinessResource.php)
- [CommonResource.php](../../../Modules/Connector/Transformers/CommonResource.php)
- [ExpenseResource.php](../../../Modules/Connector/Transformers/ExpenseResource.php)
- [NewContactResource.php](../../../Modules/Connector/Transformers/NewContactResource.php)
- [NewProductResource.php](../../../Modules/Connector/Transformers/NewProductResource.php)
- [NewSellResource.php](../../../Modules/Connector/Transformers/NewSellResource.php)
- [ProductResource.php](../../../Modules/Connector/Transformers/ProductResource.php)
- [SellResource.php](../../../Modules/Connector/Transformers/SellResource.php)
- [SellTransactionResource.php](../../../Modules/Connector/Transformers/SellTransactionResource.php)
- [TypesOfServiceResource.php](../../../Modules/Connector/Transformers/TypesOfServiceResource.php)
- [VariationResource.php](../../../Modules/Connector/Transformers/VariationResource.php)
- [composer.json](../../../Modules/Connector/composer.json)
- [module.json](../../../Modules/Connector/module.json)
- [SCOPE.md](../../../memory/requisitos/Connector/SCOPE.md)
