---
name: "SUPERFÍCIE — Woocommerce"
description: "Índice GERADO dos artefatos do módulo Woocommerce reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Woocommerce
---

# 🗺️ Superfície de código — Woocommerce

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Woocommerce --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Woocommerce/**` + `resources/js/Pages/Woocommerce/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

## Controllers

- [DataController.php](../../../Modules/Woocommerce/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/Woocommerce/Http/Controllers/InstallController.php)
- [WoocommerceController.php](../../../Modules/Woocommerce/Http/Controllers/WoocommerceController.php)
- [WoocommerceWebhookController.php](../../../Modules/Woocommerce/Http/Controllers/WoocommerceWebhookController.php)

## Requests (validação)

- [MapTaxRatesRequest.php](../../../Modules/Woocommerce/Http/Requests/MapTaxRatesRequest.php)
- [UpdateApiSettingsRequest.php](../../../Modules/Woocommerce/Http/Requests/UpdateApiSettingsRequest.php)

## Services

- [WoocommerceAuthorizationService.php](../../../Modules/Woocommerce/Services/WoocommerceAuthorizationService.php)
- [WoocommerceResetService.php](../../../Modules/Woocommerce/Services/WoocommerceResetService.php)
- [WoocommerceSyncService.php](../../../Modules/Woocommerce/Services/WoocommerceSyncService.php)

## Models / Entities

- [WoocommerceSyncLog.php](../../../Modules/Woocommerce/Entities/WoocommerceSyncLog.php)

## Jobs

- [EnviarEstoqueWooJob.php](../../../Modules/Woocommerce/Jobs/EnviarEstoqueWooJob.php)

## Events / Listeners

- [EstoqueMudouParaWoo.php](../../../Modules/Woocommerce/Listeners/EstoqueMudouParaWoo.php)

## Console / Commands

- [WoocommerceHealthCommand.php](../../../Modules/Woocommerce/Console/Commands/WoocommerceHealthCommand.php)
- [WoocommerceSyncAutomaticoCommand.php](../../../Modules/Woocommerce/Console/Commands/WoocommerceSyncAutomaticoCommand.php)
- [WooCommerceSyncOrder.php](../../../Modules/Woocommerce/Console/WooCommerceSyncOrder.php)
- [WoocommerceSyncProducts.php](../../../Modules/Woocommerce/Console/WoocommerceSyncProducts.php)

## Providers

- [RouteServiceProvider.php](../../../Modules/Woocommerce/Providers/RouteServiceProvider.php)
- [WoocommerceServiceProvider.php](../../../Modules/Woocommerce/Providers/WoocommerceServiceProvider.php)

## Rotas

- [api.php](../../../Modules/Woocommerce/Routes/api.php)
- [web.php](../../../Modules/Woocommerce/Routes/web.php)

## Migrations (schema)

- [2018_10_10_110400_add_module_version_to_system_table.php](../../../Modules/Woocommerce/Database/Migrations/2018_10_10_110400_add_module_version_to_system_table.php)
- [2018_10_10_122845_add_woocommerce_api_settings_to_business_table.php](../../../Modules/Woocommerce/Database/Migrations/2018_10_10_122845_add_woocommerce_api_settings_to_business_table.php)
- [2018_10_10_162041_add_woocommerce_category_id_to_categories_table.php](../../../Modules/Woocommerce/Database/Migrations/2018_10_10_162041_add_woocommerce_category_id_to_categories_table.php)
- [2018_10_11_173839_create_woocommerce_sync_logs_table.php](../../../Modules/Woocommerce/Database/Migrations/2018_10_11_173839_create_woocommerce_sync_logs_table.php)
- [2018_10_16_123522_add_woocommerce_tax_rate_id_column_to_tax_rates_table.php](../../../Modules/Woocommerce/Database/Migrations/2018_10_16_123522_add_woocommerce_tax_rate_id_column_to_tax_rates_table.php)
- [2018_10_23_111555_add_woocommerce_attr_id_column_to_variation_templates_table.php](../../../Modules/Woocommerce/Database/Migrations/2018_10_23_111555_add_woocommerce_attr_id_column_to_variation_templates_table.php)
- [2018_12_03_163945_add_woocommerce_permissions.php](../../../Modules/Woocommerce/Database/Migrations/2018_12_03_163945_add_woocommerce_permissions.php)
- [2019_02_18_154414_change_woocommerce_sync_logs_table.php](../../../Modules/Woocommerce/Database/Migrations/2019_02_18_154414_change_woocommerce_sync_logs_table.php)
- [2019_04_19_174129_add_disable_woocommerce_sync_column_to_products_table.php](../../../Modules/Woocommerce/Database/Migrations/2019_04_19_174129_add_disable_woocommerce_sync_column_to_products_table.php)
- [2019_06_08_132440_add_woocommerce_wh_oc_secret_column_to_business_table.php](../../../Modules/Woocommerce/Database/Migrations/2019_06_08_132440_add_woocommerce_wh_oc_secret_column_to_business_table.php)
- [2019_10_01_171828_add_woocommerce_media_id_columns.php](../../../Modules/Woocommerce/Database/Migrations/2019_10_01_171828_add_woocommerce_media_id_columns.php)
- [2020_09_07_124952_add_woocommerce_skipped_orders_fields_to_business_table.php](../../../Modules/Woocommerce/Database/Migrations/2020_09_07_124952_add_woocommerce_skipped_orders_fields_to_business_table.php)
- [2021_02_16_190608_add_woocommerce_module_indexing.php](../../../Modules/Woocommerce/Database/Migrations/2021_02_16_190608_add_woocommerce_module_indexing.php)

## Seeders

- [AddDummySyncLogTableSeeder.php](../../../Modules/Woocommerce/Database/Seeders/AddDummySyncLogTableSeeder.php)
- [WoocommerceDatabaseSeeder.php](../../../Modules/Woocommerce/Database/Seeders/WoocommerceDatabaseSeeder.php)

## Config

- [config.php](../../../Modules/Woocommerce/Config/config.php)
- [retention.php](../../../Modules/Woocommerce/Config/retention.php)

## Views (Blade)

- [master.blade.php](../../../Modules/Woocommerce/Resources/views/layouts/master.blade.php)
- [nav.blade.php](../../../Modules/Woocommerce/Resources/views/layouts/nav.blade.php)
- [sidebar.blade.php](../../../Modules/Woocommerce/Resources/views/layouts/partials/sidebar.blade.php)
- [api_settings.blade.php](../../../Modules/Woocommerce/Resources/views/woocommerce/api_settings.blade.php)
- [index.blade.php](../../../Modules/Woocommerce/Resources/views/woocommerce/index.blade.php)
- [api_instructions.blade.php](../../../Modules/Woocommerce/Resources/views/woocommerce/partials/api_instructions.blade.php)
- [api_settings.blade.php](../../../Modules/Woocommerce/Resources/views/woocommerce/partials/api_settings.blade.php)
- [log_details.blade.php](../../../Modules/Woocommerce/Resources/views/woocommerce/partials/log_details.blade.php)
- [order_sync_settings.blade.php](../../../Modules/Woocommerce/Resources/views/woocommerce/partials/order_sync_settings.blade.php)
- [product_form_part.blade.php](../../../Modules/Woocommerce/Resources/views/woocommerce/partials/product_form_part.blade.php)
- [product_sync_settings.blade.php](../../../Modules/Woocommerce/Resources/views/woocommerce/partials/product_sync_settings.blade.php)
- [webhook_settings.blade.php](../../../Modules/Woocommerce/Resources/views/woocommerce/partials/webhook_settings.blade.php)
- [sync_log.blade.php](../../../Modules/Woocommerce/Resources/views/woocommerce/sync_log.blade.php)

## Telas (Inertia/React)

- [Index.tsx](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/Configuracao/Index.tsx)
- [Index.tsx](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/Log/Index.tsx)
- [Index.tsx](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/Painel/Index.tsx)

## Componentes / apoio de tela

- [MapaImpostos.tsx](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/_components/MapaImpostos.tsx)
- [SincronizarLoja.tsx](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/_components/SincronizarLoja.tsx)
- [WoocommerceAbas.tsx](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/_components/WoocommerceAbas.tsx)

## Charters (lei da tela)

- [Index.charter.md](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/Configuracao/Index.charter.md)
- [Index.charter.md](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/Log/Index.charter.md)
- [Index.charter.md](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/Painel/Index.charter.md)

## Casos (contrato UC)

- [Index.casos.md](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/Configuracao/Index.casos.md)
- [Index.casos.md](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/Log/Index.casos.md)
- [Index.casos.md](../../../Modules/Woocommerce/Resources/js/Pages/Woocommerce/Painel/Index.casos.md)

## Testes (Pest)

- [Modules/Woocommerce/Tests/Feature/](../../../Modules/Woocommerce/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc)

- [.gitkeep](../../../Modules/Woocommerce/Config/.gitkeep)
- [.gitkeep](../../../Modules/Woocommerce/Console/.gitkeep)
- [.gitkeep](../../../Modules/Woocommerce/Database/Migrations/.gitkeep)
- [.gitkeep](../../../Modules/Woocommerce/Database/Seeders/.gitkeep)
- [.gitkeep](../../../Modules/Woocommerce/Database/factories/.gitkeep)
- [.gitkeep](../../../Modules/Woocommerce/Entities/.gitkeep)
- [WooCommerceError.php](../../../Modules/Woocommerce/Exceptions/WooCommerceError.php)
- [.gitkeep](../../../Modules/Woocommerce/Http/Controllers/.gitkeep)
- [.gitkeep](../../../Modules/Woocommerce/Http/Middleware/.gitkeep)
- [.gitkeep](../../../Modules/Woocommerce/Http/Requests/.gitkeep)
- [SyncOrdersNotification.php](../../../Modules/Woocommerce/Notifications/SyncOrdersNotification.php)
- [.gitkeep](../../../Modules/Woocommerce/Providers/.gitkeep)
- [WoocommerceSyncLogRepository.php](../../../Modules/Woocommerce/Repositories/WoocommerceSyncLogRepository.php)
- [.gitkeep](../../../Modules/Woocommerce/Resources/assets/.gitkeep)
- [app.js](../../../Modules/Woocommerce/Resources/assets/js/app.js)
- [app.scss](../../../Modules/Woocommerce/Resources/assets/sass/app.scss)
- [.gitkeep](../../../Modules/Woocommerce/Resources/lang/.gitkeep)
- [lang.php](../../../Modules/Woocommerce/Resources/lang/ar/lang.php)
- [lang.php](../../../Modules/Woocommerce/Resources/lang/ce/lang.php)
- [lang.php](../../../Modules/Woocommerce/Resources/lang/de/lang.php)
- [lang.php](../../../Modules/Woocommerce/Resources/lang/en/lang.php)
- [lang.php](../../../Modules/Woocommerce/Resources/lang/es/lang.php)
- [lang.php](../../../Modules/Woocommerce/Resources/lang/fr/lang.php)
- [lang.php](../../../Modules/Woocommerce/Resources/lang/hi/lang.php)
- [lang.php](../../../Modules/Woocommerce/Resources/lang/nl/lang.php)
- [lang.php](../../../Modules/Woocommerce/Resources/lang/sq/lang.php)
- [lang.php](../../../Modules/Woocommerce/Resources/lang/tr/lang.php)
- [.gitkeep](../../../Modules/Woocommerce/Resources/views/.gitkeep)
- [.gitkeep](../../../Modules/Woocommerce/Tests/.gitkeep)
- [ClienteWoo.php](../../../Modules/Woocommerce/Utils/ClienteWoo.php)
- [WoocommerceUtil.php](../../../Modules/Woocommerce/Utils/WoocommerceUtil.php)
- [composer.json](../../../Modules/Woocommerce/composer.json)
- [module.json](../../../Modules/Woocommerce/module.json)
- [SCOPE.md](../../../memory/requisitos/Woocommerce/SCOPE.md)
