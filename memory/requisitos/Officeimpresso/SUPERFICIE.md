---
name: "SUPERFÍCIE — Officeimpresso"
description: "Índice GERADO dos artefatos do módulo Officeimpresso reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Officeimpresso
---

# 🗺️ Superfície de código — Officeimpresso

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Officeimpresso --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Officeimpresso/**` + `resources/js/Pages/Officeimpresso/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

## Controllers

- [AuditController.php](../../../Modules/Officeimpresso/Http/Controllers/AuditController.php)
- [ClientController.php](../../../Modules/Officeimpresso/Http/Controllers/ClientController.php)
- [DataController.php](../../../Modules/Officeimpresso/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/Officeimpresso/Http/Controllers/InstallController.php)
- [LicencaComputadorController.php](../../../Modules/Officeimpresso/Http/Controllers/LicencaComputadorController.php)
- [LicencaLogController.php](../../../Modules/Officeimpresso/Http/Controllers/LicencaLogController.php)
- [OfficeimpressoController.php](../../../Modules/Officeimpresso/Http/Controllers/OfficeimpressoController.php)

## Requests (validação)

- [BulkRevokeLicencaRequest.php](../../../Modules/Officeimpresso/Http/Requests/BulkRevokeLicencaRequest.php)
- [RevokeLicencaRequest.php](../../../Modules/Officeimpresso/Http/Requests/RevokeLicencaRequest.php)
- [StoreDesktopAuditRequest.php](../../../Modules/Officeimpresso/Http/Requests/StoreDesktopAuditRequest.php)
- [StoreLicencaRequest.php](../../../Modules/Officeimpresso/Http/Requests/StoreLicencaRequest.php)
- [UpdateEmpresaConfigRequest.php](../../../Modules/Officeimpresso/Http/Requests/UpdateEmpresaConfigRequest.php)
- [UpdateLicencaRequest.php](../../../Modules/Officeimpresso/Http/Requests/UpdateLicencaRequest.php)

## Middleware

- [CheckDemo.php](../../../Modules/Officeimpresso/Http/Middleware/CheckDemo.php)
- [LogDelphiAccess.php](../../../Modules/Officeimpresso/Http/Middleware/LogDelphiAccess.php)
- [LogDesktopAccess.php](../../../Modules/Officeimpresso/Http/Middleware/LogDesktopAccess.php)

## Services

- [AcessoOperador.php](../../../Modules/Officeimpresso/Services/AcessoOperador.php)
- [FirebirdConnector.php](../../../Modules/Officeimpresso/Services/FirebirdImporter/FirebirdConnector.php)
- [OfficeimpressoImporterService.php](../../../Modules/Officeimpresso/Services/FirebirdImporter/OfficeimpressoImporterService.php)
- [LicencaAuditService.php](../../../Modules/Officeimpresso/Services/LicencaAuditService.php)
- [LicencaService.php](../../../Modules/Officeimpresso/Services/LicencaService.php)
- [LicencasContratadas.php](../../../Modules/Officeimpresso/Services/LicencasContratadas.php)
- [SituacaoPagamento.php](../../../Modules/Officeimpresso/Services/SituacaoPagamento.php)
- [VersoesInstaladas.php](../../../Modules/Officeimpresso/Services/VersoesInstaladas.php)

## Models / Entities

- [LicencaLog.php](../../../Modules/Officeimpresso/Entities/LicencaLog.php)
- [Licenca_Computador.php](../../../Modules/Officeimpresso/Entities/Licenca_Computador.php)

## Events / Listeners

- [LogPassportAccessToken.php](../../../Modules/Officeimpresso/Listeners/LogPassportAccessToken.php)

## Console / Commands

- [ActivityLogSemCopiaCommand.php](../../../Modules/Officeimpresso/Console/Commands/ActivityLogSemCopiaCommand.php)
- [AlinharPacotesCatalogoCommand.php](../../../Modules/Officeimpresso/Console/Commands/AlinharPacotesCatalogoCommand.php)
- [ImportOfficeimpressoCommand.php](../../../Modules/Officeimpresso/Console/Commands/ImportOfficeimpressoCommand.php)
- [OfficeimpressoHealthCommand.php](../../../Modules/Officeimpresso/Console/Commands/OfficeimpressoHealthCommand.php)
- [InspectDelphiApiCommand.php](../../../Modules/Officeimpresso/Console/InspectDelphiApiCommand.php)
- [ParseLicencaLogCommand.php](../../../Modules/Officeimpresso/Console/ParseLicencaLogCommand.php)

## Providers

- [OfficeimpressoServiceProvider.php](../../../Modules/Officeimpresso/Providers/OfficeimpressoServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Officeimpresso/Providers/RouteServiceProvider.php)

## Rotas

- [api.php](../../../Modules/Officeimpresso/Routes/api.php)
- [web.php](../../../Modules/Officeimpresso/Routes/web.php)

## Migrations (schema)

- [2024_11_05_101935_create_licenca_computador_table.php](../../../Modules/Officeimpresso/Database/Migrations/2024_11_05_101935_create_licenca_computador_table.php)
- [2024_11_07_083505_update_licenca_computador_table.php](../../../Modules/Officeimpresso/Database/Migrations/2024_11_07_083505_update_licenca_computador_table.php)
- [2025_02_07_184909_add_officeimpresso_version.php](../../../Modules/Officeimpresso/Database/Migrations/2025_02_07_184909_add_officeimpresso_version.php)
- [2026_04_23_200000_create_licenca_log_table.php](../../../Modules/Officeimpresso/Database/Migrations/2026_04_23_200000_create_licenca_log_table.php)
- [2026_04_23_200100_create_licenca_log_triggers.php](../../../Modules/Officeimpresso/Database/Migrations/2026_04_23_200100_create_licenca_log_triggers.php)
- [2026_04_23_200200_add_indexes_to_licenca_computador.php](../../../Modules/Officeimpresso/Database/Migrations/2026_04_23_200200_add_indexes_to_licenca_computador.php)
- [2026_04_24_000000_drop_licenca_log_triggers.php](../../../Modules/Officeimpresso/Database/Migrations/2026_04_24_000000_drop_licenca_log_triggers.php)
- [2026_04_24_100500_add_business_location_id_to_licenca_log.php](../../../Modules/Officeimpresso/Database/Migrations/2026_04_24_100500_add_business_location_id_to_licenca_log.php)

## Seeders

- [OfficeimpressoDatabaseSeeder.php](../../../Modules/Officeimpresso/Database/Seeders/OfficeimpressoDatabaseSeeder.php)

## Config

- [config.php](../../../Modules/Officeimpresso/Config/config.php)
- [retention.php](../../../Modules/Officeimpresso/Config/retention.php)

## Views (Blade)

- [index.blade.php](../../../Modules/Officeimpresso/Resources/views/clients/index.blade.php)
- [nav.blade.php](../../../Modules/Officeimpresso/Resources/views/layouts/nav.blade.php)
- [design-system.blade.php](../../../Modules/Officeimpresso/Resources/views/layouts/partials/design-system.blade.php)

## Telas (Inertia/React)

- [Index.tsx](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Clientes/Index.tsx)
- [Show.tsx](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Empresa/Show.tsx)
- [Index.tsx](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Empresas/Index.tsx)
- [Index.tsx](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Licencas/Index.tsx)
- [Index.tsx](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Logs/Index.tsx)
- [Timeline.tsx](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Logs/Timeline.tsx)

## Componentes / apoio de tela

- [LicencaDrawer.tsx](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Licencas/_components/LicencaDrawer.tsx)
- [MaquinasTable.tsx](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Logs/_components/MaquinasTable.tsx)
- [OfficeimpressoSubNav.tsx](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/_shared/OfficeimpressoSubNav.tsx)

## Charters (lei da tela)

- [Index.charter.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Clientes/Index.charter.md)
- [Show.charter.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Empresa/Show.charter.md)
- [Index.charter.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Empresas/Index.charter.md)
- [Index.charter.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Licencas/Index.charter.md)
- [Index.charter.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Logs/Index.charter.md)
- [Timeline.charter.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Logs/Timeline.charter.md)

## Casos (contrato UC)

- [Index.casos.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Clientes/Index.casos.md)
- [Show.casos.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Empresa/Show.casos.md)
- [Index.casos.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Empresas/Index.casos.md)
- [Index.casos.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Licencas/Index.casos.md)
- [Index.casos.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Logs/Index.casos.md)
- [Timeline.casos.md](../../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Logs/Timeline.casos.md)

## Testes (Pest)

- [Modules/Officeimpresso/Tests/Feature/](../../../Modules/Officeimpresso/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc)

- [.gitkeep](../../../Modules/Officeimpresso/Config/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Console/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Database/Migrations/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Database/Seeders/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Database/factories/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Entities/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Http/Controllers/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Http/Middleware/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Http/Requests/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Providers/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Resources/assets/.gitkeep)
- [easy.qrcode.min.js](../../../Modules/Officeimpresso/Resources/assets/plugins/easy.qrcode.min.js)
- [app.scss](../../../Modules/Officeimpresso/Resources/assets/sass/app.scss)
- [.gitkeep](../../../Modules/Officeimpresso/Resources/lang/.gitkeep)
- [lang.php](../../../Modules/Officeimpresso/Resources/lang/en/lang.php)
- [lang.php](../../../Modules/Officeimpresso/Resources/lang/pt/lang.php)
- [topnav.php](../../../Modules/Officeimpresso/Resources/menus/topnav.php)
- [.gitkeep](../../../Modules/Officeimpresso/Resources/views/.gitkeep)
- [.gitkeep](../../../Modules/Officeimpresso/Tests/.gitkeep)
- [composer.json](../../../Modules/Officeimpresso/composer.json)
- [module.json](../../../Modules/Officeimpresso/module.json)
- [SCOPE.md](../../../memory/requisitos/Officeimpresso/SCOPE.md)
