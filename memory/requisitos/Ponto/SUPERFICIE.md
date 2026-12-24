---
name: "SUPERFÍCIE — Ponto"
description: "Índice GERADO dos artefatos do módulo Ponto reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Ponto
---

# 🗺️ Superfície de código — Ponto

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Ponto --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Ponto/**` + `resources/js/Pages/Ponto/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 303 arquivos em 18 papéis.

## Controllers — 18

- [MobileMarcacaoController.php](../../../Modules/Ponto/Http/Controllers/Api/MobileMarcacaoController.php)
- [PushDispositivoController.php](../../../Modules/Ponto/Http/Controllers/Api/PushDispositivoController.php)
- [AppLinksController.php](../../../Modules/Ponto/Http/Controllers/AppLinksController.php)
- [AprovacaoController.php](../../../Modules/Ponto/Http/Controllers/AprovacaoController.php)
- [BancoHorasController.php](../../../Modules/Ponto/Http/Controllers/BancoHorasController.php)
- [ColaboradorController.php](../../../Modules/Ponto/Http/Controllers/ColaboradorController.php)
- [ConfiguracaoController.php](../../../Modules/Ponto/Http/Controllers/ConfiguracaoController.php)
- [ConformidadeController.php](../../../Modules/Ponto/Http/Controllers/ConformidadeController.php)
- [DashboardController.php](../../../Modules/Ponto/Http/Controllers/DashboardController.php)
- [DataController.php](../../../Modules/Ponto/Http/Controllers/DataController.php)
- [EscalaController.php](../../../Modules/Ponto/Http/Controllers/EscalaController.php)
- [EspelhoController.php](../../../Modules/Ponto/Http/Controllers/EspelhoController.php)
- [FechamentoController.php](../../../Modules/Ponto/Http/Controllers/FechamentoController.php)
- [ImportacaoController.php](../../../Modules/Ponto/Http/Controllers/ImportacaoController.php)
- [InstallController.php](../../../Modules/Ponto/Http/Controllers/InstallController.php)
- [IntercorrenciaController.php](../../../Modules/Ponto/Http/Controllers/IntercorrenciaController.php)
- [PublicoController.php](../../../Modules/Ponto/Http/Controllers/PublicoController.php)
- [RelatorioController.php](../../../Modules/Ponto/Http/Controllers/RelatorioController.php)

## Requests (validação) — 7

- [AnularMarcacaoRequest.php](../../../Modules/Ponto/Http/Requests/AnularMarcacaoRequest.php)
- [ImportacaoAfdRequest.php](../../../Modules/Ponto/Http/Requests/ImportacaoAfdRequest.php)
- [IntercorrenciaRequest.php](../../../Modules/Ponto/Http/Requests/IntercorrenciaRequest.php)
- [StoreBancoHorasMovimentoRequest.php](../../../Modules/Ponto/Http/Requests/StoreBancoHorasMovimentoRequest.php)
- [StoreEscalaRequest.php](../../../Modules/Ponto/Http/Requests/StoreEscalaRequest.php)
- [StoreIntercorrenciaRequest.php](../../../Modules/Ponto/Http/Requests/StoreIntercorrenciaRequest.php)
- [StoreMarcacaoRequest.php](../../../Modules/Ponto/Http/Requests/StoreMarcacaoRequest.php)

## Middleware — 1

- [CheckPontoAccess.php](../../../Modules/Ponto/Http/Middleware/CheckPontoAccess.php)

## Services — 33

- [AbasContadoresService.php](../../../Modules/Ponto/Services/AbasContadoresService.php)
- [AejService.php](../../../Modules/Ponto/Services/AejService.php)
- [AfdParserService.php](../../../Modules/Ponto/Services/AfdParserService.php)
- [ApuracaoAnterior.php](../../../Modules/Ponto/Services/ApuracaoAnterior.php)
- [ApuracaoAutomatica.php](../../../Modules/Ponto/Services/ApuracaoAutomatica.php)
- [ApuracaoService.php](../../../Modules/Ponto/Services/ApuracaoService.php)
- [BancoHorasService.php](../../../Modules/Ponto/Services/BancoHorasService.php)
- [ConformidadeService.php](../../../Modules/Ponto/Services/ConformidadeService.php)
- [CpfNaoCadastradoException.php](../../../Modules/Ponto/Services/CpfNaoCadastradoException.php)
- [EspelhoCienciaService.php](../../../Modules/Ponto/Services/EspelhoCienciaService.php)
- [EssentialsDisponivel.php](../../../Modules/Ponto/Services/EssentialsDisponivel.php)
- [ExportacaoFolhaService.php](../../../Modules/Ponto/Services/ExportacaoFolhaService.php)
- [FechamentoService.php](../../../Modules/Ponto/Services/FechamentoService.php)
- [FeriasService.php](../../../Modules/Ponto/Services/FeriasService.php)
- [FilaGestorDoApp.php](../../../Modules/Ponto/Services/FilaGestorDoApp.php)
- [FilaGestorRepPService.php](../../../Modules/Ponto/Services/FilaGestorRepPService.php)
- [IntercorrenciaAIClassifier.php](../../../Modules/Ponto/Services/IntercorrenciaAIClassifier.php)
- [IntercorrenciaService.php](../../../Modules/Ponto/Services/IntercorrenciaService.php)
- [JornadaDoDia.php](../../../Modules/Ponto/Services/JornadaDoDia.php)
- [JustificativasDoApp.php](../../../Modules/Ponto/Services/JustificativasDoApp.php)
- [MarcacaoService.php](../../../Modules/Ponto/Services/MarcacaoService.php)
- [MobileMarcacaoService.php](../../../Modules/Ponto/Services/MobileMarcacaoService.php)
- [FeriasVencendoSinal.php](../../../Modules/Ponto/Services/Motor/FeriasVencendoSinal.php)
- [IntercorrenciaPendenteSinal.php](../../../Modules/Ponto/Services/Motor/IntercorrenciaPendenteSinal.php)
- [MarcacaoForaDoLocalSinal.php](../../../Modules/Ponto/Services/Motor/MarcacaoForaDoLocalSinal.php)
- [PontoComDivergenciaSinal.php](../../../Modules/Ponto/Services/Motor/PontoComDivergenciaSinal.php)
- [NsrService.php](../../../Modules/Ponto/Services/NsrService.php)
- [ParametrosDaEmpresa.php](../../../Modules/Ponto/Services/ParametrosDaEmpresa.php)
- [PessoasNoPontoService.php](../../../Modules/Ponto/Services/PessoasNoPontoService.php)
- [PisNaoCadastradoException.php](../../../Modules/Ponto/Services/PisNaoCadastradoException.php)
- [PresencaDoDiaService.php](../../../Modules/Ponto/Services/PresencaDoDiaService.php)
- [FcmClient.php](../../../Modules/Ponto/Services/Push/FcmClient.php)
- [ReportService.php](../../../Modules/Ponto/Services/ReportService.php)

## Models / Entities — 14

- [ApuracaoDia.php](../../../Modules/Ponto/Entities/ApuracaoDia.php)
- [BancoHorasMovimento.php](../../../Modules/Ponto/Entities/BancoHorasMovimento.php)
- [BancoHorasSaldo.php](../../../Modules/Ponto/Entities/BancoHorasSaldo.php)
- [Colaborador.php](../../../Modules/Ponto/Entities/Colaborador.php)
- [Competencia.php](../../../Modules/Ponto/Entities/Competencia.php)
- [Configuracao.php](../../../Modules/Ponto/Entities/Configuracao.php)
- [Escala.php](../../../Modules/Ponto/Entities/Escala.php)
- [EscalaTurno.php](../../../Modules/Ponto/Entities/EscalaTurno.php)
- [EspelhoCiencia.php](../../../Modules/Ponto/Entities/EspelhoCiencia.php)
- [Importacao.php](../../../Modules/Ponto/Entities/Importacao.php)
- [Intercorrencia.php](../../../Modules/Ponto/Entities/Intercorrencia.php)
- [Marcacao.php](../../../Modules/Ponto/Entities/Marcacao.php)
- [PushDispositivo.php](../../../Modules/Ponto/Entities/PushDispositivo.php)
- [Rep.php](../../../Modules/Ponto/Entities/Rep.php)

## Jobs — 3

- [EnviarLembretePontoJob.php](../../../Modules/Ponto/Jobs/EnviarLembretePontoJob.php)
- [ProcessarImportacaoAfdJob.php](../../../Modules/Ponto/Jobs/ProcessarImportacaoAfdJob.php)
- [ReapurarDiaJob.php](../../../Modules/Ponto/Jobs/ReapurarDiaJob.php)

## Console / Commands — 11

- [AfdInspecionarCommand.php](../../../Modules/Ponto/Console/Commands/AfdInspecionarCommand.php)
- [AnuladasImpactoCommand.php](../../../Modules/Ponto/Console/Commands/AnuladasImpactoCommand.php)
- [ApurarDiasCommand.php](../../../Modules/Ponto/Console/Commands/ApurarDiasCommand.php)
- [DemoDadosCommand.php](../../../Modules/Ponto/Console/Commands/DemoDadosCommand.php)
- [DemoRevisorCommand.php](../../../Modules/Ponto/Console/Commands/DemoRevisorCommand.php)
- [DemoSmokeCommand.php](../../../Modules/Ponto/Console/Commands/DemoSmokeCommand.php)
- [DemoSmokeHttp.php](../../../Modules/Ponto/Console/Commands/DemoSmokeHttp.php)
- [ImportAfdCommand.php](../../../Modules/Ponto/Console/Commands/ImportAfdCommand.php)
- [LembretesPushCommand.php](../../../Modules/Ponto/Console/Commands/LembretesPushCommand.php)
- [PontoHealthCommand.php](../../../Modules/Ponto/Console/Commands/PontoHealthCommand.php)
- [VencerBancoHorasCommand.php](../../../Modules/Ponto/Console/Commands/VencerBancoHorasCommand.php)

## Providers — 1

- [PontoServiceProvider.php](../../../Modules/Ponto/Providers/PontoServiceProvider.php)

## Migrations (schema) — 17

- [2026_04_18_000001_create_ponto_colaborador_config_table.php](../../../Modules/Ponto/Database/Migrations/2026_04_18_000001_create_ponto_colaborador_config_table.php)
- [2026_04_18_000002_create_ponto_reps_table.php](../../../Modules/Ponto/Database/Migrations/2026_04_18_000002_create_ponto_reps_table.php)
- [2026_04_18_000003_create_ponto_escalas_table.php](../../../Modules/Ponto/Database/Migrations/2026_04_18_000003_create_ponto_escalas_table.php)
- [2026_04_18_000004_create_ponto_marcacoes_table.php](../../../Modules/Ponto/Database/Migrations/2026_04_18_000004_create_ponto_marcacoes_table.php)
- [2026_04_18_000005_create_ponto_intercorrencias_table.php](../../../Modules/Ponto/Database/Migrations/2026_04_18_000005_create_ponto_intercorrencias_table.php)
- [2026_04_18_000006_create_ponto_apuracao_dia_table.php](../../../Modules/Ponto/Database/Migrations/2026_04_18_000006_create_ponto_apuracao_dia_table.php)
- [2026_04_18_000007_create_ponto_banco_horas_table.php](../../../Modules/Ponto/Database/Migrations/2026_04_18_000007_create_ponto_banco_horas_table.php)
- [2026_04_18_000008_create_ponto_importacoes_table.php](../../../Modules/Ponto/Database/Migrations/2026_04_18_000008_create_ponto_importacoes_table.php)
- [2026_09_25_000001_create_ponto_competencias_table.php](../../../Modules/Ponto/Database/Migrations/2026_09_25_000001_create_ponto_competencias_table.php)
- [2026_09_29_000001_add_motivo_anulacao_to_ponto_marcacoes.php](../../../Modules/Ponto/Database/Migrations/2026_09_29_000001_add_motivo_anulacao_to_ponto_marcacoes.php)
- [2026_09_30_000001_add_nsr_origem_to_ponto_marcacoes.php](../../../Modules/Ponto/Database/Migrations/2026_09_30_000001_add_nsr_origem_to_ponto_marcacoes.php)
- [2026_10_01_000001_create_ponto_push_dispositivos_table.php](../../../Modules/Ponto/Database/Migrations/2026_10_01_000001_create_ponto_push_dispositivos_table.php)
- [2026_10_01_000002_create_ponto_push_envios_table.php](../../../Modules/Ponto/Database/Migrations/2026_10_01_000002_create_ponto_push_envios_table.php)
- [2026_10_08_000001_add_feriado_to_ponto_apuracao_dia.php](../../../Modules/Ponto/Database/Migrations/2026_10_08_000001_add_feriado_to_ponto_apuracao_dia.php)
- [2026_10_26_000001_create_ponto_espelho_ciencias_table.php](../../../Modules/Ponto/Database/Migrations/2026_10_26_000001_create_ponto_espelho_ciencias_table.php)
- [2026_12_15_000001_create_ponto_configuracoes_table.php](../../../Modules/Ponto/Database/Migrations/2026_12_15_000001_create_ponto_configuracoes_table.php)
- [2026_12_24_000001_add_escala_inicio_to_ponto_colaborador_config.php](../../../Modules/Ponto/Database/Migrations/2026_12_24_000001_add_escala_inicio_to_ponto_colaborador_config.php)

## Seeders — 2

- [DevPontoSeeder.php](../../../Modules/Ponto/Database/Seeders/DevPontoSeeder.php)
- [PontoWr2DatabaseSeeder.php](../../../Modules/Ponto/Database/Seeders/PontoWr2DatabaseSeeder.php)

## Config — 2

- [config.php](../../../Modules/Ponto/Config/config.php)
- [retention.php](../../../Modules/Ponto/Config/retention.php)

## Views (Blade) — 1

- [espelho-pdf.blade.php](../../../Modules/Ponto/Resources/views/reports/espelho-pdf.blade.php)

## Telas (Inertia/React) — 26

- [Index.tsx](../../../resources/js/Pages/Ponto/Aprovacoes/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/BancoHoras/Index.tsx)
- [Show.tsx](../../../resources/js/Pages/Ponto/BancoHoras/Show.tsx)
- [Edit.tsx](../../../resources/js/Pages/Ponto/Colaboradores/Edit.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/Colaboradores/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/Configuracoes/Index.tsx)
- [Reps.tsx](../../../resources/js/Pages/Ponto/Configuracoes/Reps.tsx)
- [Conformidade.tsx](../../../resources/js/Pages/Ponto/Conformidade.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/Dashboard/Index.tsx)
- [Form.tsx](../../../resources/js/Pages/Ponto/Escalas/Form.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/Escalas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/Espelho/Index.tsx)
- [Show.tsx](../../../resources/js/Pages/Ponto/Espelho/Show.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/Fechamento/Index.tsx)
- [Create.tsx](../../../resources/js/Pages/Ponto/Importacoes/Create.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/Importacoes/Index.tsx)
- [Show.tsx](../../../resources/js/Pages/Ponto/Importacoes/Show.tsx)
- [Create.tsx](../../../resources/js/Pages/Ponto/Intercorrencias/Create.tsx)
- [Edit.tsx](../../../resources/js/Pages/Ponto/Intercorrencias/Edit.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/Intercorrencias/Index.tsx)
- [Show.tsx](../../../resources/js/Pages/Ponto/Intercorrencias/Show.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/Mobile/Index.tsx)
- [Exclusao.tsx](../../../resources/js/Pages/Ponto/Publico/Exclusao.tsx)
- [Privacidade.tsx](../../../resources/js/Pages/Ponto/Publico/Privacidade.tsx)
- [Index.tsx](../../../resources/js/Pages/Ponto/Relatorios/Index.tsx)
- [Welcome.tsx](../../../resources/js/Pages/Ponto/Welcome.tsx)

## Componentes / apoio de tela — 14

- [FilaMobile.tsx](../../../resources/js/Pages/Ponto/Aprovacoes/_components/FilaMobile.tsx)
- [EditarParametros.tsx](../../../resources/js/Pages/Ponto/Configuracoes/_components/EditarParametros.tsx)
- [TurnosEditor.tsx](../../../resources/js/Pages/Ponto/Escalas/_components/TurnosEditor.tsx)
- [CienciaEspelho.tsx](../../../resources/js/Pages/Ponto/Mobile/_components/CienciaEspelho.tsx)
- [Justificar.tsx](../../../resources/js/Pages/Ponto/Mobile/_components/Justificar.tsx)
- [MeuEspelho.tsx](../../../resources/js/Pages/Ponto/Mobile/_components/MeuEspelho.tsx)
- [DocumentoPublico.tsx](../../../resources/js/Pages/Ponto/Publico/_components/DocumentoPublico.tsx)
- [ActivityFeed.tsx](../../../resources/js/Pages/Ponto/_components/ActivityFeed.tsx)
- [AlertInbox.tsx](../../../resources/js/Pages/Ponto/_components/AlertInbox.tsx)
- [MonthHeatmap.tsx](../../../resources/js/Pages/Ponto/_components/MonthHeatmap.tsx)
- [PresenceStrip.tsx](../../../resources/js/Pages/Ponto/_components/PresenceStrip.tsx)
- [PontoAreaHeader.tsx](../../../resources/js/Pages/Ponto/_shared/PontoAreaHeader.tsx)
- [PontoErroCarga.tsx](../../../resources/js/Pages/Ponto/_shared/PontoErroCarga.tsx)
- [PontoSubNav.tsx](../../../resources/js/Pages/Ponto/_shared/PontoSubNav.tsx)

## Charters (lei da tela) — 26

- [Index.charter.md](../../../resources/js/Pages/Ponto/Aprovacoes/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/BancoHoras/Index.charter.md)
- [Show.charter.md](../../../resources/js/Pages/Ponto/BancoHoras/Show.charter.md)
- [Edit.charter.md](../../../resources/js/Pages/Ponto/Colaboradores/Edit.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/Colaboradores/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/Configuracoes/Index.charter.md)
- [Reps.charter.md](../../../resources/js/Pages/Ponto/Configuracoes/Reps.charter.md)
- [Conformidade.charter.md](../../../resources/js/Pages/Ponto/Conformidade.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/Dashboard/Index.charter.md)
- [Form.charter.md](../../../resources/js/Pages/Ponto/Escalas/Form.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/Escalas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/Espelho/Index.charter.md)
- [Show.charter.md](../../../resources/js/Pages/Ponto/Espelho/Show.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/Fechamento/Index.charter.md)
- [Create.charter.md](../../../resources/js/Pages/Ponto/Importacoes/Create.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/Importacoes/Index.charter.md)
- [Show.charter.md](../../../resources/js/Pages/Ponto/Importacoes/Show.charter.md)
- [Create.charter.md](../../../resources/js/Pages/Ponto/Intercorrencias/Create.charter.md)
- [Edit.charter.md](../../../resources/js/Pages/Ponto/Intercorrencias/Edit.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/Intercorrencias/Index.charter.md)
- [Show.charter.md](../../../resources/js/Pages/Ponto/Intercorrencias/Show.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/Mobile/Index.charter.md)
- [Exclusao.charter.md](../../../resources/js/Pages/Ponto/Publico/Exclusao.charter.md)
- [Privacidade.charter.md](../../../resources/js/Pages/Ponto/Publico/Privacidade.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Ponto/Relatorios/Index.charter.md)
- [Welcome.charter.md](../../../resources/js/Pages/Ponto/Welcome.charter.md)

## Casos (contrato UC) — 26

- [Index.casos.md](../../../resources/js/Pages/Ponto/Aprovacoes/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/BancoHoras/Index.casos.md)
- [Show.casos.md](../../../resources/js/Pages/Ponto/BancoHoras/Show.casos.md)
- [Edit.casos.md](../../../resources/js/Pages/Ponto/Colaboradores/Edit.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/Colaboradores/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/Configuracoes/Index.casos.md)
- [Reps.casos.md](../../../resources/js/Pages/Ponto/Configuracoes/Reps.casos.md)
- [Conformidade.casos.md](../../../resources/js/Pages/Ponto/Conformidade.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/Dashboard/Index.casos.md)
- [Form.casos.md](../../../resources/js/Pages/Ponto/Escalas/Form.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/Escalas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/Espelho/Index.casos.md)
- [Show.casos.md](../../../resources/js/Pages/Ponto/Espelho/Show.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/Fechamento/Index.casos.md)
- [Create.casos.md](../../../resources/js/Pages/Ponto/Importacoes/Create.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/Importacoes/Index.casos.md)
- [Show.casos.md](../../../resources/js/Pages/Ponto/Importacoes/Show.casos.md)
- [Create.casos.md](../../../resources/js/Pages/Ponto/Intercorrencias/Create.casos.md)
- [Edit.casos.md](../../../resources/js/Pages/Ponto/Intercorrencias/Edit.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/Intercorrencias/Index.casos.md)
- [Show.casos.md](../../../resources/js/Pages/Ponto/Intercorrencias/Show.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/Mobile/Index.casos.md)
- [Exclusao.casos.md](../../../resources/js/Pages/Ponto/Publico/Exclusao.casos.md)
- [Privacidade.casos.md](../../../resources/js/Pages/Ponto/Publico/Privacidade.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Ponto/Relatorios/Index.casos.md)
- [Welcome.casos.md](../../../resources/js/Pages/Ponto/Welcome.casos.md)

## Testes (Pest) — 82

- 80 em [Modules/Ponto/Tests/Feature/](../../../Modules/Ponto/Tests/Feature)
- 2 em [Modules/Ponto/Tests/Unit/](../../../Modules/Ponto/Tests/Unit)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 19

- [.gitignore](../../../Modules/Ponto/.gitignore)
- [test_write.tmp](../../../Modules/Ponto/Database/Migrations/test_write.tmp)
- [ColaboradorFactory.php](../../../Modules/Ponto/Database/factories/ColaboradorFactory.php)
- [EscalaFactory.php](../../../Modules/Ponto/Database/factories/EscalaFactory.php)
- [EscalaTurnoFactory.php](../../../Modules/Ponto/Database/factories/EscalaTurnoFactory.php)
- [IntercorrenciaFactory.php](../../../Modules/Ponto/Database/factories/IntercorrenciaFactory.php)
- [MarcacaoFactory.php](../../../Modules/Ponto/Database/factories/MarcacaoFactory.php)
- [routes.php](../../../Modules/Ponto/Http/routes.php)
- [ponto.php](../../../Modules/Ponto/Resources/lang/en/ponto.php)
- [ponto.php](../../../Modules/Ponto/Resources/lang/pt-BR/ponto.php)
- [ponto.php](../../../Modules/Ponto/Resources/lang/pt/ponto.php)
- [topnav.php](../../../Modules/Ponto/Resources/menus/topnav.php)
- [composer.json](../../../Modules/Ponto/composer.json)
- [module.json](../../../Modules/Ponto/module.json)
- [start.php](../../../Modules/Ponto/start.php)
- [SCOPE.md](../../../memory/requisitos/Ponto/SCOPE.md)
- [baixarRelatorio.ts](../../../resources/js/Pages/Ponto/_shared/baixarRelatorio.ts)
- [falhaDoDeferido.ts](../../../resources/js/Pages/Ponto/_shared/falhaDoDeferido.ts)
- [filtrosNoServidor.ts](../../../resources/js/Pages/Ponto/_shared/filtrosNoServidor.ts)
