---
name: "SUPERFÍCIE — OficinaAuto"
description: "Índice GERADO dos artefatos do módulo OficinaAuto reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: OficinaAuto
---

# 🗺️ Superfície de código — OficinaAuto

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs OficinaAuto --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/OficinaAuto/**` + `resources/js/Pages/OficinaAuto/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 383 arquivos em 19 papéis.

## Controllers — 22

- [AgendaController.php](../../../Modules/OficinaAuto/Http/Controllers/AgendaController.php)
- [AprovacoesController.php](../../../Modules/OficinaAuto/Http/Controllers/AprovacoesController.php)
- [AssistenteController.php](../../../Modules/OficinaAuto/Http/Controllers/Automacao/AssistenteController.php)
- [AutomacaoController.php](../../../Modules/OficinaAuto/Http/Controllers/Automacao/AutomacaoController.php)
- [LeTexto.php](../../../Modules/OficinaAuto/Http/Controllers/Concerns/LeTexto.php)
- [DataController.php](../../../Modules/OficinaAuto/Http/Controllers/DataController.php)
- [DviInspectionController.php](../../../Modules/OficinaAuto/Http/Controllers/DviInspectionController.php)
- [InstallController.php](../../../Modules/OficinaAuto/Http/Controllers/InstallController.php)
- [PecaCompativelController.php](../../../Modules/OficinaAuto/Http/Controllers/PecaCompativelController.php)
- [ProducaoOficinaController.php](../../../Modules/OficinaAuto/Http/Controllers/ProducaoOficinaController.php)
- [AcompanhamentoController.php](../../../Modules/OficinaAuto/Http/Controllers/Public/AcompanhamentoController.php)
- [AprovacaoOsController.php](../../../Modules/OficinaAuto/Http/Controllers/Public/AprovacaoOsController.php)
- [FuncoesPorEmpresaController.php](../../../Modules/OficinaAuto/Http/Controllers/Recursos/FuncoesPorEmpresaController.php)
- [GestaoOficinaController.php](../../../Modules/OficinaAuto/Http/Controllers/Recursos/GestaoOficinaController.php)
- [ItemRecursosController.php](../../../Modules/OficinaAuto/Http/Controllers/Recursos/ItemRecursosController.php)
- [OsRecursosController.php](../../../Modules/OficinaAuto/Http/Controllers/Recursos/OsRecursosController.php)
- [RecursoController.php](../../../Modules/OficinaAuto/Http/Controllers/Recursos/RecursoController.php)
- [ServiceOrderAssinaturaController.php](../../../Modules/OficinaAuto/Http/Controllers/ServiceOrderAssinaturaController.php)
- [ServiceOrderController.php](../../../Modules/OficinaAuto/Http/Controllers/ServiceOrderController.php)
- [ServiceOrderItemController.php](../../../Modules/OficinaAuto/Http/Controllers/ServiceOrderItemController.php)
- [ServiceOrderPhotoController.php](../../../Modules/OficinaAuto/Http/Controllers/ServiceOrderPhotoController.php)
- [VehicleController.php](../../../Modules/OficinaAuto/Http/Controllers/VehicleController.php)

## Requests (validação) — 11

- [StoreDviRequest.php](../../../Modules/OficinaAuto/Http/Requests/StoreDviRequest.php)
- [StoreServiceOrderItemRequest.php](../../../Modules/OficinaAuto/Http/Requests/StoreServiceOrderItemRequest.php)
- [StoreServiceOrderPhotoRequest.php](../../../Modules/OficinaAuto/Http/Requests/StoreServiceOrderPhotoRequest.php)
- [StoreServiceOrderRequest.php](../../../Modules/OficinaAuto/Http/Requests/StoreServiceOrderRequest.php)
- [StoreVehicleRequest.php](../../../Modules/OficinaAuto/Http/Requests/StoreVehicleRequest.php)
- [UpdateDviRequest.php](../../../Modules/OficinaAuto/Http/Requests/UpdateDviRequest.php)
- [UpdateServiceOrderItemRequest.php](../../../Modules/OficinaAuto/Http/Requests/UpdateServiceOrderItemRequest.php)
- [UpdateServiceOrderPhotoLabelRequest.php](../../../Modules/OficinaAuto/Http/Requests/UpdateServiceOrderPhotoLabelRequest.php)
- [UpdateServiceOrderRequest.php](../../../Modules/OficinaAuto/Http/Requests/UpdateServiceOrderRequest.php)
- [UpdateVehicleRequest.php](../../../Modules/OficinaAuto/Http/Requests/UpdateVehicleRequest.php)
- [UploadDviPhotoRequest.php](../../../Modules/OficinaAuto/Http/Requests/UploadDviPhotoRequest.php)

## Middleware — 2

- [OficinaAutoLiberado.php](../../../Modules/OficinaAuto/Http/Middleware/OficinaAutoLiberado.php)
- [RecursoLigado.php](../../../Modules/OficinaAuto/Http/Middleware/RecursoLigado.php)

## Services — 62

- [AcoesOsDoApp.php](../../../Modules/OficinaAuto/Services/AcoesOsDoApp.php)
- [AgendaDaOficina.php](../../../Modules/OficinaAuto/Services/AgendaDaOficina.php)
- [AprovacaoDosItens.php](../../../Modules/OficinaAuto/Services/AprovacaoDosItens.php)
- [AprovacaoOsService.php](../../../Modules/OficinaAuto/Services/AprovacaoOsService.php)
- [AprovacoesDaOficina.php](../../../Modules/OficinaAuto/Services/AprovacoesDaOficina.php)
- [AssinaturaEntrega.php](../../../Modules/OficinaAuto/Services/AssinaturaEntrega.php)
- [AssistenteDaOs.php](../../../Modules/OficinaAuto/Services/Automacao/AssistenteDaOs.php)
- [ChamadaDeIa.php](../../../Modules/OficinaAuto/Services/Automacao/ChamadaDeIa.php)
- [HorariosDaOficina.php](../../../Modules/OficinaAuto/Services/Automacao/HorariosDaOficina.php)
- [MensagensProntas.php](../../../Modules/OficinaAuto/Services/Automacao/MensagensProntas.php)
- [PrevisaoDeManutencao.php](../../../Modules/OficinaAuto/Services/Automacao/PrevisaoDeManutencao.php)
- [VigiaDaOficina.php](../../../Modules/OficinaAuto/Services/Automacao/VigiaDaOficina.php)
- [CatalogoDePecas.php](../../../Modules/OficinaAuto/Services/CatalogoDePecas.php)
- [DviInspectionService.php](../../../Modules/OficinaAuto/Services/DviInspectionService.php)
- [EtapasDaOs.php](../../../Modules/OficinaAuto/Services/EtapasDaOs.php)
- [FormularioDaOs.php](../../../Modules/OficinaAuto/Services/FormularioDaOs.php)
- [LembreteDeRevisao.php](../../../Modules/OficinaAuto/Services/LembreteDeRevisao.php)
- [ListaDeOrdens.php](../../../Modules/OficinaAuto/Services/ListaDeOrdens.php)
- [ListaDeVeiculos.php](../../../Modules/OficinaAuto/Services/ListaDeVeiculos.php)
- [OrcamentoEsperandoClienteSinal.php](../../../Modules/OficinaAuto/Services/Motor/OrcamentoEsperandoClienteSinal.php)
- [OficinaAutoAcesso.php](../../../Modules/OficinaAuto/Services/OficinaAutoAcesso.php)
- [OsDeGarantiaDaDevolucao.php](../../../Modules/OficinaAuto/Services/OsDeGarantiaDaDevolucao.php)
- [HttpPlacaProvider.php](../../../Modules/OficinaAuto/Services/PlacaLookup/HttpPlacaProvider.php)
- [PlacaLookupException.php](../../../Modules/OficinaAuto/Services/PlacaLookup/PlacaLookupException.php)
- [PlacaLookupResult.php](../../../Modules/OficinaAuto/Services/PlacaLookup/PlacaLookupResult.php)
- [PlacaProvider.php](../../../Modules/OficinaAuto/Services/PlacaLookup/PlacaProvider.php)
- [StubPlacaProvider.php](../../../Modules/OficinaAuto/Services/PlacaLookup/StubPlacaProvider.php)
- [PrevisaoDaCobranca.php](../../../Modules/OficinaAuto/Services/PrevisaoDaCobranca.php)
- [CapacidadeService.php](../../../Modules/OficinaAuto/Services/Producao/CapacidadeService.php)
- [AcompanhamentoDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/AcompanhamentoDaOs.php)
- [AntesDeLigar.php](../../../Modules/OficinaAuto/Services/Recursos/AntesDeLigar.php)
- [AvisosDaAbertura.php](../../../Modules/OficinaAuto/Services/Recursos/AvisosDaAbertura.php)
- [CicloDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/CicloDaOs.php)
- [CobrancaDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/CobrancaDaOs.php)
- [ComissaoDoMecanico.php](../../../Modules/OficinaAuto/Services/Recursos/ComissaoDoMecanico.php)
- [DesfazerCobrancaDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/DesfazerCobrancaDaOs.php)
- [EntregaDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/EntregaDaOs.php)
- [EquipeDaOficina.php](../../../Modules/OficinaAuto/Services/Recursos/EquipeDaOficina.php)
- [EstoqueDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/EstoqueDaOs.php)
- [EtapaDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/EtapaDaOs.php)
- [ExtrasDaImpressao.php](../../../Modules/OficinaAuto/Services/Recursos/ExtrasDaImpressao.php)
- [FichaDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/FichaDaOs.php)
- [FrotaDaOficina.php](../../../Modules/OficinaAuto/Services/Recursos/FrotaDaOficina.php)
- [GanchosDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/GanchosDaOs.php)
- [GarantiaDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/GarantiaDaOs.php)
- [LeiturasDaFrota.php](../../../Modules/OficinaAuto/Services/Recursos/LeiturasDaFrota.php)
- [OpcoesDaOficina.php](../../../Modules/OficinaAuto/Services/Recursos/OpcoesDaOficina.php)
- [OrcamentoDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/OrcamentoDaOs.php)
- [PecasDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/PecasDaOs.php)
- [PlanosDeManutencao.php](../../../Modules/OficinaAuto/Services/Recursos/PlanosDeManutencao.php)
- [RecursosDaOficina.php](../../../Modules/OficinaAuto/Services/Recursos/RecursosDaOficina.php)
- [TemposDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/TemposDaOs.php)
- [UnidadesDaOficina.php](../../../Modules/OficinaAuto/Services/Recursos/UnidadesDaOficina.php)
- [ValoresDaOs.php](../../../Modules/OficinaAuto/Services/Recursos/ValoresDaOs.php)
- [VendaDaOsOficina.php](../../../Modules/OficinaAuto/Services/Recursos/VendaDaOsOficina.php)
- [ServiceOrderItemService.php](../../../Modules/OficinaAuto/Services/ServiceOrderItemService.php)
- [ServiceOrderPipelineStarter.php](../../../Modules/OficinaAuto/Services/ServiceOrderPipelineStarter.php)
- [ServiceOrderSummaryService.php](../../../Modules/OficinaAuto/Services/ServiceOrderSummaryService.php)
- [SituacaoNoPatio.php](../../../Modules/OficinaAuto/Services/SituacaoNoPatio.php)
- [StageGateEvaluator.php](../../../Modules/OficinaAuto/Services/StageGateEvaluator.php)
- [VehicleLookupService.php](../../../Modules/OficinaAuto/Services/VehicleLookupService.php)
- [VehicleQueryService.php](../../../Modules/OficinaAuto/Services/VehicleQueryService.php)

## Models / Entities — 7

- [Agendamento.php](../../../Modules/OficinaAuto/Entities/Agendamento.php)
- [EscopoPorNegocioDaSessao.php](../../../Modules/OficinaAuto/Entities/Concerns/EscopoPorNegocioDaSessao.php)
- [OaInspectionItem.php](../../../Modules/OficinaAuto/Entities/OaInspectionItem.php)
- [OsAssinatura.php](../../../Modules/OficinaAuto/Entities/OsAssinatura.php)
- [ServiceOrder.php](../../../Modules/OficinaAuto/Entities/ServiceOrder.php)
- [ServiceOrderItem.php](../../../Modules/OficinaAuto/Entities/ServiceOrderItem.php)
- [Vehicle.php](../../../Modules/OficinaAuto/Entities/Vehicle.php)

## Observers — 3

- [ServiceOrderItemObserver.php](../../../Modules/OficinaAuto/Observers/ServiceOrderItemObserver.php)
- [ServiceOrderObserver.php](../../../Modules/OficinaAuto/Observers/ServiceOrderObserver.php)
- [VehicleObserver.php](../../../Modules/OficinaAuto/Observers/VehicleObserver.php)

## Jobs — 2

- [EnviarLinkAprovacaoWhatsappJob.php](../../../Modules/OficinaAuto/Jobs/EnviarLinkAprovacaoWhatsappJob.php)
- [MarcarLinkEnviadoJob.php](../../../Modules/OficinaAuto/Jobs/MarcarLinkEnviadoJob.php)

## Console / Commands — 8

- [ImportFirebirdMartinhoCommand.php](../../../Modules/OficinaAuto/Console/Commands/ImportFirebirdMartinhoCommand.php)
- [OficinaAutoCleanupMigratedClientCommand.php](../../../Modules/OficinaAuto/Console/Commands/OficinaAutoCleanupMigratedClientCommand.php)
- [OficinaAutoMigrationReportCommand.php](../../../Modules/OficinaAuto/Console/Commands/OficinaAutoMigrationReportCommand.php)
- [OficinaAutoSanityCheckCommand.php](../../../Modules/OficinaAuto/Console/Commands/OficinaAutoSanityCheckCommand.php)
- [OficinaBoardDemoCommand.php](../../../Modules/OficinaAuto/Console/Commands/OficinaBoardDemoCommand.php)
- [OficinaEntregaAssinaturaCommand.php](../../../Modules/OficinaAuto/Console/Commands/OficinaEntregaAssinaturaCommand.php)
- [OficinaLembreteRevisaoCommand.php](../../../Modules/OficinaAuto/Console/Commands/OficinaLembreteRevisaoCommand.php)
- [OficinaRecursosCommand.php](../../../Modules/OficinaAuto/Console/Commands/OficinaRecursosCommand.php)

## Providers — 2

- [OficinaAutoServiceProvider.php](../../../Modules/OficinaAuto/Providers/OficinaAutoServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/OficinaAuto/Providers/RouteServiceProvider.php)

## Rotas — 2

- [recursos.php](../../../Modules/OficinaAuto/Routes/recursos.php)
- [web.php](../../../Modules/OficinaAuto/Routes/web.php)

## Migrations (schema) — 32

- [2026_05_11_000010_create_vehicles_table.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_11_000010_create_vehicles_table.php)
- [2026_05_11_000020_create_service_orders_table.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_11_000020_create_service_orders_table.php)
- [2026_05_12_220001_add_cacamba_fields_to_vehicles.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_12_220001_add_cacamba_fields_to_vehicles.php)
- [2026_05_12_220002_add_rental_fields_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_12_220002_add_rental_fields_to_service_orders.php)
- [2026_05_12_230001_add_transaction_sell_line_id_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_12_230001_add_transaction_sell_line_id_to_service_orders.php)
- [2026_05_13_010001_add_current_stage_id_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_13_010001_add_current_stage_id_to_service_orders.php)
- [2026_05_13_010002_add_contact_id_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_13_010002_add_contact_id_to_service_orders.php)
- [2026_05_17_000010_create_oficina_service_order_items_table.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_17_000010_create_oficina_service_order_items_table.php)
- [2026_05_26_120001_add_box_and_assigned_user_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_26_120001_add_box_and_assigned_user_to_service_orders.php)
- [2026_05_26_120002_create_oa_inspection_items_table.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_26_120002_create_oa_inspection_items_table.php)
- [2026_05_27_000010_add_client_decision_to_oa_inspection_items.php](../../../Modules/OficinaAuto/Database/Migrations/2026_05_27_000010_add_client_decision_to_oa_inspection_items.php)
- [2026_06_02_000001_add_mecanica_to_service_orders_order_type.php](../../../Modules/OficinaAuto/Database/Migrations/2026_06_02_000001_add_mecanica_to_service_orders_order_type.php)
- [2026_06_02_000010_add_checkin_fields_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_06_02_000010_add_checkin_fields_to_service_orders.php)
- [2026_06_09_000001_erradica_locacao_from_order_type.php](../../../Modules/OficinaAuto/Database/Migrations/2026_06_09_000001_erradica_locacao_from_order_type.php)
- [2026_06_09_000002_backfill_order_type_mecanica_legacy.php](../../../Modules/OficinaAuto/Database/Migrations/2026_06_09_000002_backfill_order_type_mecanica_legacy.php)
- [2026_06_09_000003_rename_cacamba_locacao_stage_labels.php](../../../Modules/OficinaAuto/Database/Migrations/2026_06_09_000003_rename_cacamba_locacao_stage_labels.php)
- [2026_06_09_130001_add_approval_tracking_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_06_09_130001_add_approval_tracking_to_service_orders.php)
- [2026_06_10_000000_seed_oficina_mecanica_os_process_existing_businesses.php](../../../Modules/OficinaAuto/Database/Migrations/2026_06_10_000000_seed_oficina_mecanica_os_process_existing_businesses.php)
- [2026_06_10_000001_repoint_orphan_service_orders_from_legacy_pipelines.php](../../../Modules/OficinaAuto/Database/Migrations/2026_06_10_000001_repoint_orphan_service_orders_from_legacy_pipelines.php)
- [2026_06_10_000002_rename_cacamba_locacao_action_labels.php](../../../Modules/OficinaAuto/Database/Migrations/2026_06_10_000002_rename_cacamba_locacao_action_labels.php)
- [2026_10_06_120000_add_next_service_km_to_vehicles.php](../../../Modules/OficinaAuto/Database/Migrations/2026_10_06_120000_add_next_service_km_to_vehicles.php)
- [2026_10_06_180000_create_oficina_agendamentos_table.php](../../../Modules/OficinaAuto/Database/Migrations/2026_10_06_180000_create_oficina_agendamentos_table.php)
- [2026_10_21_120000_create_oficina_os_assinaturas_table.php](../../../Modules/OficinaAuto/Database/Migrations/2026_10_21_120000_create_oficina_os_assinaturas_table.php)
- [2026_10_26_300000_create_oficina_lembretes_revisao.php](../../../Modules/OficinaAuto/Database/Migrations/2026_10_26_300000_create_oficina_lembretes_revisao.php)
- [2026_10_27_100000_create_oficina_pecas_compativeis.php](../../../Modules/OficinaAuto/Database/Migrations/2026_10_27_100000_create_oficina_pecas_compativeis.php)
- [2026_11_05_120000_add_approval_pin_attempts_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_11_05_120000_add_approval_pin_attempts_to_service_orders.php)
- [2026_12_07_120000_conclusao_da_os_pelo_fluxo.php](../../../Modules/OficinaAuto/Database/Migrations/2026_12_07_120000_conclusao_da_os_pelo_fluxo.php)
- [2026_12_09_120000_add_garantia_da_devolucao_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_12_09_120000_add_garantia_da_devolucao_to_service_orders.php)
- [2026_12_22_190000_add_confirmado_em_to_oficina_agendamentos.php](../../../Modules/OficinaAuto/Database/Migrations/2026_12_22_190000_add_confirmado_em_to_oficina_agendamentos.php)
- [2026_12_24_140000_add_approval_items_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_12_24_140000_add_approval_items_to_service_orders.php)
- [2026_12_24_150000_create_oficina_recursos_tables.php](../../../Modules/OficinaAuto/Database/Migrations/2026_12_24_150000_create_oficina_recursos_tables.php)
- [2026_12_24_220000_add_approval_link_sent_at_to_service_orders.php](../../../Modules/OficinaAuto/Database/Migrations/2026_12_24_220000_add_approval_link_sent_at_to_service_orders.php)

## Seeders — 4

- [OficinaAutoDatabaseSeeder.php](../../../Modules/OficinaAuto/Database/Seeders/OficinaAutoDatabaseSeeder.php)
- [OficinaAutoDemoSeeder.php](../../../Modules/OficinaAuto/Database/Seeders/OficinaAutoDemoSeeder.php)
- [OficinaAutoFsmSeeder.php](../../../Modules/OficinaAuto/Database/Seeders/OficinaAutoFsmSeeder.php)
- [RepairSettingsSeeder.php](../../../Modules/OficinaAuto/Database/Seeders/RepairSettingsSeeder.php)

## Config — 2

- [config.php](../../../Modules/OficinaAuto/Config/config.php)
- [retention.php](../../../Modules/OficinaAuto/Config/retention.php)

## Telas (Inertia/React) — 17

- [AcompanhamentoPublico.tsx](../../../resources/js/Pages/OficinaAuto/AcompanhamentoPublico.tsx)
- [Agenda.tsx](../../../resources/js/Pages/OficinaAuto/Agenda.tsx)
- [AprovacaoPublica.tsx](../../../resources/js/Pages/OficinaAuto/AprovacaoPublica.tsx)
- [Aprovacoes.tsx](../../../resources/js/Pages/OficinaAuto/Aprovacoes.tsx)
- [FrotaPublica.tsx](../../../resources/js/Pages/OficinaAuto/FrotaPublica.tsx)
- [Funcoes.tsx](../../../resources/js/Pages/OficinaAuto/Funcoes.tsx)
- [Gestao.tsx](../../../resources/js/Pages/OficinaAuto/Gestao.tsx)
- [HorarioPublico.tsx](../../../resources/js/Pages/OficinaAuto/HorarioPublico.tsx)
- [Board.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Board.tsx)
- [Create.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Create.tsx)
- [Edit.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Edit.tsx)
- [Index.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Index.tsx)
- [Show.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Show.tsx)
- [Create.tsx](../../../resources/js/Pages/OficinaAuto/Vehicles/Create.tsx)
- [Edit.tsx](../../../resources/js/Pages/OficinaAuto/Vehicles/Edit.tsx)
- [Index.tsx](../../../resources/js/Pages/OficinaAuto/Vehicles/Index.tsx)
- [Show.tsx](../../../resources/js/Pages/OficinaAuto/Vehicles/Show.tsx)

## Componentes / apoio de tela — 53

- [DragConfirmDialog.tsx](../../../resources/js/Pages/OficinaAuto/ProducaoOficina/_components/DragConfirmDialog.tsx)
- [DviInlineEditor.tsx](../../../resources/js/Pages/OficinaAuto/ProducaoOficina/_components/DviInlineEditor.tsx)
- [DviPhotoGrid.tsx](../../../resources/js/Pages/OficinaAuto/ProducaoOficina/_components/DviPhotoGrid.tsx)
- [KanbanDndProvider.tsx](../../../resources/js/Pages/OficinaAuto/ProducaoOficina/_components/KanbanDndProvider.tsx)
- [LaudoPhotoSection.tsx](../../../resources/js/Pages/OficinaAuto/ProducaoOficina/_components/LaudoPhotoSection.tsx)
- [ServiceOrderRichSheet.tsx](../../../resources/js/Pages/OficinaAuto/ProducaoOficina/_components/ServiceOrderRichSheet.tsx)
- [ApprovalGateCard.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/ApprovalGateCard.tsx)
- [CampoCliente.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/CampoCliente.tsx)
- [CobrancaOficina.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/CobrancaOficina.tsx)
- [EntryCheckinFields.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/EntryCheckinFields.tsx)
- [FiscalSplitCard.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/FiscalSplitCard.tsx)
- [ServiceOrderFsmActionPanel.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderFsmActionPanel.tsx)
- [ServiceOrderItemFormSheet.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderItemFormSheet.tsx)
- [ServiceOrderItemRow.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderItemRow.tsx)
- [ServiceOrderSignaturePad.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderSignaturePad.tsx)
- [ServiceOrderStageGate.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderStageGate.tsx)
- [ServiceOrderStatusBadge.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderStatusBadge.tsx)
- [ServiceOrderTimeline.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderTimeline.tsx)
- [TabelaDeOrdens.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/TabelaDeOrdens.tsx)
- [BoardFila.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/board/BoardFila.tsx)
- [PlacaVeiculo.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/board/PlacaVeiculo.tsx)
- [ServiceOrderKanbanCard.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/board/ServiceOrderKanbanCard.tsx)
- [ServiceOrderKanbanColumn.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/board/ServiceOrderKanbanColumn.tsx)
- [AbaAprovacao.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/detalhe/AbaAprovacao.tsx)
- [EntradaDoVeiculo.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/detalhe/EntradaDoVeiculo.tsx)
- [FatosDaOs.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/detalhe/FatosDaOs.tsx)
- [PassosDaOs.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/detalhe/PassosDaOs.tsx)
- [PecasEServicos.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/detalhe/PecasEServicos.tsx)
- [Secao.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/detalhe/Secao.tsx)
- [CampoDeData.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/CampoDeData.tsx)
- [EscolhaDoVeiculo.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/EscolhaDoVeiculo.tsx)
- [ItensDaOs.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/ItensDaOs.tsx)
- [PaginaDoFormulario.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/PaginaDoFormulario.tsx)
- [QuemEPrazo.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/QuemEPrazo.tsx)
- [Quilometragem.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/Quilometragem.tsx)
- [RelatoDoCliente.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/RelatoDoCliente.tsx)
- [partes.tsx](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/partes.tsx)
- [RetornoConsultaPlaca.tsx](../../../resources/js/Pages/OficinaAuto/Vehicles/_components/RetornoConsultaPlaca.tsx)
- [TabelaDeVeiculos.tsx](../../../resources/js/Pages/OficinaAuto/Vehicles/_components/TabelaDeVeiculos.tsx)
- [ConfirmarAcaoDialog.tsx](../../../resources/js/Pages/OficinaAuto/_components/ConfirmarAcaoDialog.tsx)
- [AssistenteDaOs.tsx](../../../resources/js/Pages/OficinaAuto/_components/automacao/AssistenteDaOs.tsx)
- [Automacao.tsx](../../../resources/js/Pages/OficinaAuto/_components/automacao/Automacao.tsx)
- [RelatorioDaFrota.tsx](../../../resources/js/Pages/OficinaAuto/_components/automacao/RelatorioDaFrota.tsx)
- [TextoSugerido.tsx](../../../resources/js/Pages/OficinaAuto/_components/automacao/TextoSugerido.tsx)
- [EmpresaDasFuncoes.tsx](../../../resources/js/Pages/OficinaAuto/_components/funcoes/EmpresaDasFuncoes.tsx)
- [Lista.tsx](../../../resources/js/Pages/OficinaAuto/_components/gestao/Lista.tsx)
- [ServicosProntos.tsx](../../../resources/js/Pages/OficinaAuto/_components/gestao/ServicosProntos.tsx)
- [partes.tsx](../../../resources/js/Pages/OficinaAuto/_components/gestao/partes.tsx)
- [AcaoDialog.tsx](../../../resources/js/Pages/OficinaAuto/_components/recursos/AcaoDialog.tsx)
- [AvisosDaAbertura.tsx](../../../resources/js/Pages/OficinaAuto/_components/recursos/AvisosDaAbertura.tsx)
- [ConfirmarKm.tsx](../../../resources/js/Pages/OficinaAuto/_components/recursos/ConfirmarKm.tsx)
- [EscolhaRemota.tsx](../../../resources/js/Pages/OficinaAuto/_components/recursos/EscolhaRemota.tsx)
- [RecursosDaOs.tsx](../../../resources/js/Pages/OficinaAuto/_components/recursos/RecursosDaOs.tsx)

## Charters (lei da tela) — 17

- [AcompanhamentoPublico.charter.md](../../../resources/js/Pages/OficinaAuto/AcompanhamentoPublico.charter.md)
- [Agenda.charter.md](../../../resources/js/Pages/OficinaAuto/Agenda.charter.md)
- [AprovacaoPublica.charter.md](../../../resources/js/Pages/OficinaAuto/AprovacaoPublica.charter.md)
- [Aprovacoes.charter.md](../../../resources/js/Pages/OficinaAuto/Aprovacoes.charter.md)
- [FrotaPublica.charter.md](../../../resources/js/Pages/OficinaAuto/FrotaPublica.charter.md)
- [Funcoes.charter.md](../../../resources/js/Pages/OficinaAuto/Funcoes.charter.md)
- [Gestao.charter.md](../../../resources/js/Pages/OficinaAuto/Gestao.charter.md)
- [HorarioPublico.charter.md](../../../resources/js/Pages/OficinaAuto/HorarioPublico.charter.md)
- [Board.charter.md](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Board.charter.md)
- [Create.charter.md](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Create.charter.md)
- [Edit.charter.md](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Edit.charter.md)
- [Index.charter.md](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Index.charter.md)
- [Show.charter.md](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Show.charter.md)
- [Create.charter.md](../../../resources/js/Pages/OficinaAuto/Vehicles/Create.charter.md)
- [Edit.charter.md](../../../resources/js/Pages/OficinaAuto/Vehicles/Edit.charter.md)
- [Index.charter.md](../../../resources/js/Pages/OficinaAuto/Vehicles/Index.charter.md)
- [Show.charter.md](../../../resources/js/Pages/OficinaAuto/Vehicles/Show.charter.md)

## Casos (contrato UC) — 17

- [AcompanhamentoPublico.casos.md](../../../resources/js/Pages/OficinaAuto/AcompanhamentoPublico.casos.md)
- [Agenda.casos.md](../../../resources/js/Pages/OficinaAuto/Agenda.casos.md)
- [AprovacaoPublica.casos.md](../../../resources/js/Pages/OficinaAuto/AprovacaoPublica.casos.md)
- [Aprovacoes.casos.md](../../../resources/js/Pages/OficinaAuto/Aprovacoes.casos.md)
- [FrotaPublica.casos.md](../../../resources/js/Pages/OficinaAuto/FrotaPublica.casos.md)
- [Funcoes.casos.md](../../../resources/js/Pages/OficinaAuto/Funcoes.casos.md)
- [Gestao.casos.md](../../../resources/js/Pages/OficinaAuto/Gestao.casos.md)
- [HorarioPublico.casos.md](../../../resources/js/Pages/OficinaAuto/HorarioPublico.casos.md)
- [Board.casos.md](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Board.casos.md)
- [Create.casos.md](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Create.casos.md)
- [Edit.casos.md](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Edit.casos.md)
- [Index.casos.md](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Index.casos.md)
- [Show.casos.md](../../../resources/js/Pages/OficinaAuto/ServiceOrders/Show.casos.md)
- [Create.casos.md](../../../resources/js/Pages/OficinaAuto/Vehicles/Create.casos.md)
- [Edit.casos.md](../../../resources/js/Pages/OficinaAuto/Vehicles/Edit.casos.md)
- [Index.casos.md](../../../resources/js/Pages/OficinaAuto/Vehicles/Index.casos.md)
- [Show.casos.md](../../../resources/js/Pages/OficinaAuto/Vehicles/Show.casos.md)

## Testes (Pest) — 82

- 68 em [Modules/OficinaAuto/Tests/Feature/](../../../Modules/OficinaAuto/Tests/Feature)
- 14 em [Modules/OficinaAuto/Tests/Feature/Casos/](../../../Modules/OficinaAuto/Tests/Feature/Casos)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 38

- [LeitorDaOficinaAgent.php](../../../Modules/OficinaAuto/Ai/Agents/LeitorDaOficinaAgent.php)
- [RedatorDaOficinaAgent.php](../../../Modules/OficinaAuto/Ai/Agents/RedatorDaOficinaAgent.php)
- [AssinaturaImutavelException.php](../../../Modules/OficinaAuto/Exceptions/AssinaturaImutavelException.php)
- [RegraDaOficina.php](../../../Modules/OficinaAuto/Exceptions/RegraDaOficina.php)
- [ServiceOrderPolicy.php](../../../Modules/OficinaAuto/Policies/ServiceOrderPolicy.php)
- [VehiclePolicy.php](../../../Modules/OficinaAuto/Policies/VehiclePolicy.php)
- [oficina-auto.php](../../../Modules/OficinaAuto/Resources/lang/pt-BR/oficina-auto.php)
- [topnav.php](../../../Modules/OficinaAuto/Resources/menus/topnav.php)
- [ConcluirOsOficina.php](../../../Modules/OficinaAuto/SideEffects/ConcluirOsOficina.php)
- [EntregarOsOficina.php](../../../Modules/OficinaAuto/SideEffects/EntregarOsOficina.php)
- [composer.json](../../../Modules/OficinaAuto/composer.json)
- [module.json](../../../Modules/OficinaAuto/module.json)
- [SCOPE.md](../../../memory/requisitos/OficinaAuto/SCOPE.md)
- [acoesDaOs.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/acoesDaOs.ts)
- [avisoDaCobranca.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/avisoDaCobranca.ts)
- [avisoNovoSim.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/avisoNovoSim.ts)
- [boardTone.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/board/boardTone.ts)
- [etapas.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/board/etapas.ts)
- [patio.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/board/patio.ts)
- [tipos.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/detalhe/tipos.ts)
- [clienteDoVeiculo.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/clienteDoVeiculo.ts)
- [combustivel.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/combustivel.ts)
- [conferencia.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/conferencia.ts)
- [tipos.ts](../../../resources/js/Pages/OficinaAuto/ServiceOrders/_components/formulario/tipos.ts)
- [revisao.ts](../../../resources/js/Pages/OficinaAuto/Vehicles/_components/revisao.ts)
- [rotulosVeiculo.ts](../../../resources/js/Pages/OficinaAuto/Vehicles/_components/rotulosVeiculo.ts)
- [useConsultaPlaca.ts](../../../resources/js/Pages/OficinaAuto/Vehicles/_components/useConsultaPlaca.ts)
- [avisoDoLimite.ts](../../../resources/js/Pages/OficinaAuto/_components/automacao/avisoDoLimite.ts)
- [copiar.ts](../../../resources/js/Pages/OficinaAuto/_components/automacao/copiar.ts)
- [useDitado.ts](../../../resources/js/Pages/OficinaAuto/_components/automacao/useDitado.ts)
- [meses.ts](../../../resources/js/Pages/OficinaAuto/_components/gestao/meses.ts)
- [useLeitura.ts](../../../resources/js/Pages/OficinaAuto/_components/gestao/useLeitura.ts)
- [acoesDaOs.ts](../../../resources/js/Pages/OficinaAuto/_components/recursos/acoesDaOs.ts)
- [api.ts](../../../resources/js/Pages/OficinaAuto/_components/recursos/api.ts)
- [campos.ts](../../../resources/js/Pages/OficinaAuto/_components/recursos/campos.ts)
- [textos.ts](../../../resources/js/Pages/OficinaAuto/_components/recursos/textos.ts)
- [tipos.ts](../../../resources/js/Pages/OficinaAuto/_components/recursos/tipos.ts)
- [useRecursosDaOs.ts](../../../resources/js/Pages/OficinaAuto/_components/recursos/useRecursosDaOs.ts)
