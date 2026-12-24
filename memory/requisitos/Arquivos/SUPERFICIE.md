---
name: "SUPERFÍCIE — Arquivos"
description: "Índice GERADO dos artefatos do módulo Arquivos reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Arquivos
---

# 🗺️ Superfície de código — Arquivos

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Arquivos --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Arquivos/**` + `resources/js/Pages/Arquivos/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 100 arquivos em 17 papéis.

## Controllers — 5

- [ArquivosAdminController.php](../../../Modules/Arquivos/Http/Controllers/ArquivosAdminController.php)
- [DataController.php](../../../Modules/Arquivos/Http/Controllers/DataController.php)
- [DownloadController.php](../../../Modules/Arquivos/Http/Controllers/DownloadController.php)
- [InstallController.php](../../../Modules/Arquivos/Http/Controllers/InstallController.php)
- [RetencaoSimulacaoController.php](../../../Modules/Arquivos/Http/Controllers/RetencaoSimulacaoController.php)

## Requests (validação) — 7

- [DeleteArquivoRequest.php](../../../Modules/Arquivos/Http/Requests/DeleteArquivoRequest.php)
- [DownloadArquivoRequest.php](../../../Modules/Arquivos/Http/Requests/DownloadArquivoRequest.php)
- [ListArquivosRequest.php](../../../Modules/Arquivos/Http/Requests/ListArquivosRequest.php)
- [ReclassifyArquivoRequest.php](../../../Modules/Arquivos/Http/Requests/ReclassifyArquivoRequest.php)
- [RestoreArquivoRequest.php](../../../Modules/Arquivos/Http/Requests/RestoreArquivoRequest.php)
- [RetentionRunRequest.php](../../../Modules/Arquivos/Http/Requests/RetentionRunRequest.php)
- [UploadArquivoRequest.php](../../../Modules/Arquivos/Http/Requests/UploadArquivoRequest.php)

## Middleware — 1

- [ArquivosNoPacote.php](../../../Modules/Arquivos/Http/Middleware/ArquivosNoPacote.php)

## Services — 12

- [AnexosDoAppService.php](../../../Modules/Arquivos/Services/AnexosDoAppService.php)
- [ApagaArquivosDaPessoa.php](../../../Modules/Arquivos/Services/ApagaArquivosDaPessoa.php)
- [ArquivosRetentionService.php](../../../Modules/Arquivos/Services/ArquivosRetentionService.php)
- [ArquivosService.php](../../../Modules/Arquivos/Services/ArquivosService.php)
- [AvisoTitularCanais.php](../../../Modules/Arquivos/Services/AvisoTitularCanais.php)
- [AvisoTitularService.php](../../../Modules/Arquivos/Services/AvisoTitularService.php)
- [CofreStatsReader.php](../../../Modules/Arquivos/Services/CofreStatsReader.php)
- [CuradorEngine.php](../../../Modules/Arquivos/Services/Curador/CuradorEngine.php)
- [CuradorStatsReader.php](../../../Modules/Arquivos/Services/Curador/CuradorStatsReader.php)
- [RetencaoStatsReader.php](../../../Modules/Arquivos/Services/RetencaoStatsReader.php)
- [ValidacaoUpload.php](../../../Modules/Arquivos/Services/ValidacaoUpload.php)
- [VaultEncryptionService.php](../../../Modules/Arquivos/Services/VaultEncryptionService.php)

## Models / Entities — 2

- [Arquivo.php](../../../Modules/Arquivos/Entities/Arquivo.php)
- [EscopoDeEmpresa.php](../../../Modules/Arquivos/Entities/Concerns/EscopoDeEmpresa.php)

## Jobs — 2

- [AvisarTitularJob.php](../../../Modules/Arquivos/Jobs/AvisarTitularJob.php)
- [SimularRetencaoJob.php](../../../Modules/Arquivos/Jobs/SimularRetencaoJob.php)

## Console / Commands — 9

- [AuditLogCommand.php](../../../Modules/Arquivos/Console/Commands/AuditLogCommand.php)
- [AvisarTitularesCommand.php](../../../Modules/Arquivos/Console/Commands/AvisarTitularesCommand.php)
- [DedupeStatsCommand.php](../../../Modules/Arquivos/Console/Commands/DedupeStatsCommand.php)
- [ExportZipCommand.php](../../../Modules/Arquivos/Console/Commands/ExportZipCommand.php)
- [HealthCheckCommand.php](../../../Modules/Arquivos/Console/Commands/HealthCheckCommand.php)
- [RecalcularMetadataCommand.php](../../../Modules/Arquivos/Console/Commands/RecalcularMetadataCommand.php)
- [ReencryptVaultCommand.php](../../../Modules/Arquivos/Console/Commands/ReencryptVaultCommand.php)
- [RetentionCleanupCommand.php](../../../Modules/Arquivos/Console/Commands/RetentionCleanupCommand.php)
- [RevogarPermissoesSuperadminCommand.php](../../../Modules/Arquivos/Console/Commands/RevogarPermissoesSuperadminCommand.php)

## Providers — 1

- [ArquivosServiceProvider.php](../../../Modules/Arquivos/Providers/ArquivosServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Arquivos/Routes/web.php)

## Migrations (schema) — 11

- [2026_05_10_000001_create_arquivos_table.php](../../../Modules/Arquivos/Database/Migrations/2026_05_10_000001_create_arquivos_table.php)
- [2026_05_10_000002_create_arquivos_audit_log_table.php](../../../Modules/Arquivos/Database/Migrations/2026_05_10_000002_create_arquivos_audit_log_table.php)
- [2026_05_10_000003_create_arquivos_dedupe_table.php](../../../Modules/Arquivos/Database/Migrations/2026_05_10_000003_create_arquivos_dedupe_table.php)
- [2026_05_10_000010_backfill_nfe_xml_arquivos.php](../../../Modules/Arquivos/Database/Migrations/2026_05_10_000010_backfill_nfe_xml_arquivos.php)
- [2026_05_10_000020_backfill_consumers_arquivos.php](../../../Modules/Arquivos/Database/Migrations/2026_05_10_000020_backfill_consumers_arquivos.php)
- [2026_05_10_000030_add_metadata_recalculated_at_to_arquivos.php](../../../Modules/Arquivos/Database/Migrations/2026_05_10_000030_add_metadata_recalculated_at_to_arquivos.php)
- [2026_07_02_000001_widen_arquivos_audit_log_action_enum.php](../../../Modules/Arquivos/Database/Migrations/2026_07_02_000001_widen_arquivos_audit_log_action_enum.php)
- [2026_08_10_000001_widen_arquivos_audit_log_action_enum_exported.php](../../../Modules/Arquivos/Database/Migrations/2026_08_10_000001_widen_arquivos_audit_log_action_enum_exported.php)
- [2026_10_01_000001_add_titular_avisado_at_and_notice_to_arquivos.php](../../../Modules/Arquivos/Database/Migrations/2026_10_01_000001_add_titular_avisado_at_and_notice_to_arquivos.php)
- [2026_10_15_000001_add_legenda_etapa_to_arquivos.php](../../../Modules/Arquivos/Database/Migrations/2026_10_15_000001_add_legenda_etapa_to_arquivos.php)
- [2026_11_16_000001_audit_log_append_only_e_fk_business.php](../../../Modules/Arquivos/Database/Migrations/2026_11_16_000001_audit_log_append_only_e_fk_business.php)

## Config — 2

- [config.php](../../../Modules/Arquivos/Config/config.php)
- [retention.php](../../../Modules/Arquivos/Config/retention.php)

## Telas (Inertia/React) — 1

- [Index.tsx](../../../resources/js/Pages/Arquivos/Index.tsx)

## Componentes / apoio de tela — 2

- [ClassificarSheet.tsx](../../../resources/js/Pages/Arquivos/_components/ClassificarSheet.tsx)
- [ExcluirRestaurarSheet.tsx](../../../resources/js/Pages/Arquivos/_components/ExcluirRestaurarSheet.tsx)

## Charters (lei da tela) — 1

- [Index.charter.md](../../../resources/js/Pages/Arquivos/Index.charter.md)

## Casos (contrato UC) — 1

- [Index.casos.md](../../../resources/js/Pages/Arquivos/Index.casos.md)

## Testes (Pest) — 38

- 38 em [Modules/Arquivos/Tests/Feature/](../../../Modules/Arquivos/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 4

- [HasArquivos.php](../../../Modules/Arquivos/Concerns/HasArquivos.php)
- [AvisoTitularMail.php](../../../Modules/Arquivos/Mail/AvisoTitularMail.php)
- [module.json](../../../Modules/Arquivos/module.json)
- [SCOPE.md](../../../memory/requisitos/Arquivos/SCOPE.md)
