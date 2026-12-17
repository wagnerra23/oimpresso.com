---
name: "SUPERFÍCIE — NucleoPaciente"
description: "Índice GERADO dos artefatos do módulo NucleoPaciente reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: NucleoPaciente
---

# 🗺️ Superfície de código — NucleoPaciente

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs NucleoPaciente --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/NucleoPaciente/**` + `resources/js/Pages/NucleoPaciente/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 133 arquivos em 16 papéis.

## Controllers — 8

- [AppDoPacienteController.php](../../../Modules/NucleoPaciente/Http/Controllers/App/AppDoPacienteController.php)
- [HojeDoAppController.php](../../../Modules/NucleoPaciente/Http/Controllers/App/HojeDoAppController.php)
- [SaudeDoAppController.php](../../../Modules/NucleoPaciente/Http/Controllers/App/SaudeDoAppController.php)
- [ConviteController.php](../../../Modules/NucleoPaciente/Http/Controllers/ConviteController.php)
- [DataController.php](../../../Modules/NucleoPaciente/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/NucleoPaciente/Http/Controllers/InstallController.php)
- [PacientesController.php](../../../Modules/NucleoPaciente/Http/Controllers/PacientesController.php)
- [RecebimentoController.php](../../../Modules/NucleoPaciente/Http/Controllers/RecebimentoController.php)

## Services — 14

- [AcessoDoPortal.php](../../../Modules/NucleoPaciente/Services/Portal/AcessoDoPortal.php)
- [AgendaDoApp.php](../../../Modules/NucleoPaciente/Services/Portal/AgendaDoApp.php)
- [AparelhosDoPortal.php](../../../Modules/NucleoPaciente/Services/Portal/AparelhosDoPortal.php)
- [AutorizacoesDasOrigens.php](../../../Modules/NucleoPaciente/Services/Portal/AutorizacoesDasOrigens.php)
- [ConsentimentosDoApp.php](../../../Modules/NucleoPaciente/Services/Portal/ConsentimentosDoApp.php)
- [DiarioDoApp.php](../../../Modules/NucleoPaciente/Services/Portal/DiarioDoApp.php)
- [ExtensoesDoPortal.php](../../../Modules/NucleoPaciente/Services/Portal/ExtensoesDoPortal.php)
- [LembretesDoApp.php](../../../Modules/NucleoPaciente/Services/Portal/LembretesDoApp.php)
- [MarcaDoApp.php](../../../Modules/NucleoPaciente/Services/Portal/MarcaDoApp.php)
- [SessaoDoPortal.php](../../../Modules/NucleoPaciente/Services/Portal/SessaoDoPortal.php)
- [DocumentosDeSaude.php](../../../Modules/NucleoPaciente/Services/Saude/DocumentosDeSaude.php)
- [FontesDeSaude.php](../../../Modules/NucleoPaciente/Services/Saude/FontesDeSaude.php)
- [RelatorioDoApp.php](../../../Modules/NucleoPaciente/Services/Saude/RelatorioDoApp.php)
- [RemediosDoApp.php](../../../Modules/NucleoPaciente/Services/Saude/RemediosDoApp.php)

## Models / Entities — 18

- [Auditoria.php](../../../Modules/NucleoPaciente/Entities/Auditoria.php)
- [Compartilhamento.php](../../../Modules/NucleoPaciente/Entities/Compartilhamento.php)
- [Consentimento.php](../../../Modules/NucleoPaciente/Entities/Consentimento.php)
- [ConsentimentoDoApp.php](../../../Modules/NucleoPaciente/Entities/ConsentimentoDoApp.php)
- [Contribuicao.php](../../../Modules/NucleoPaciente/Entities/Contribuicao.php)
- [Convite.php](../../../Modules/NucleoPaciente/Entities/Convite.php)
- [ConviteProfissional.php](../../../Modules/NucleoPaciente/Entities/ConviteProfissional.php)
- [DiarioDoDia.php](../../../Modules/NucleoPaciente/Entities/DiarioDoDia.php)
- [DocumentoDeSaude.php](../../../Modules/NucleoPaciente/Entities/DocumentoDeSaude.php)
- [Envio.php](../../../Modules/NucleoPaciente/Entities/Envio.php)
- [Importacao.php](../../../Modules/NucleoPaciente/Entities/Importacao.php)
- [LembreteDoApp.php](../../../Modules/NucleoPaciente/Entities/LembreteDoApp.php)
- [Paciente.php](../../../Modules/NucleoPaciente/Entities/Paciente.php)
- [PortalDevice.php](../../../Modules/NucleoPaciente/Entities/PortalDevice.php)
- [PortalToken.php](../../../Modules/NucleoPaciente/Entities/PortalToken.php)
- [Recebimento.php](../../../Modules/NucleoPaciente/Entities/Recebimento.php)
- [RecursoFhir.php](../../../Modules/NucleoPaciente/Entities/RecursoFhir.php)
- [Remedio.php](../../../Modules/NucleoPaciente/Entities/Remedio.php)

## Jobs — 2

- [EnviarLembretesDoAppJob.php](../../../Modules/NucleoPaciente/Jobs/EnviarLembretesDoAppJob.php)
- [TransferenciaPorConsentimento.php](../../../Modules/NucleoPaciente/Jobs/TransferenciaPorConsentimento.php)

## Console / Commands — 2

- [AcessoRevisorCommand.php](../../../Modules/NucleoPaciente/Console/AcessoRevisorCommand.php)
- [LembretesDoAppCommand.php](../../../Modules/NucleoPaciente/Console/LembretesDoAppCommand.php)

## Providers — 2

- [NucleoPacienteServiceProvider.php](../../../Modules/NucleoPaciente/Providers/NucleoPacienteServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/NucleoPaciente/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/NucleoPaciente/Routes/web.php)

## Migrations (schema) — 15

- [2026_11_28_000001_create_np_auditoria.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_11_28_000001_create_np_auditoria.php)
- [2026_11_29_000001_create_np_convites.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_11_29_000001_create_np_convites.php)
- [2026_11_29_000002_create_np_consentimentos.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_11_29_000002_create_np_consentimentos.php)
- [2026_11_29_400001_create_np_envios.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_11_29_400001_create_np_envios.php)
- [2026_11_29_400002_create_np_recebimentos.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_11_29_400002_create_np_recebimentos.php)
- [2026_11_30_100001_create_np_recursos_fhir.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_11_30_100001_create_np_recursos_fhir.php)
- [2026_12_03_100001_create_np_importacoes.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_12_03_100001_create_np_importacoes.php)
- [2026_12_03_500001_create_np_compartilhamentos.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_12_03_500001_create_np_compartilhamentos.php)
- [2026_12_04_000001_create_np_pacientes.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_12_04_000001_create_np_pacientes.php)
- [2026_12_04_700001_create_np_saude_documentos.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_12_04_700001_create_np_saude_documentos.php)
- [2026_12_04_700002_create_np_remedios.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_12_04_700002_create_np_remedios.php)
- [2026_12_05_100001_create_np_diario.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_12_05_100001_create_np_diario.php)
- [2026_12_05_100002_create_np_lembretes.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_12_05_100002_create_np_lembretes.php)
- [2026_12_05_100003_add_ver_diario_to_np_compartilhamentos.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_12_05_100003_add_ver_diario_to_np_compartilhamentos.php)
- [2026_12_08_200001_add_horario_to_np_lembretes.php](../../../Modules/NucleoPaciente/Database/Migrations/2026_12_08_200001_add_horario_to_np_lembretes.php)

## Config — 1

- [config.php](../../../Modules/NucleoPaciente/Config/config.php)

## Views (Blade) — 1

- [relatorio-saude.blade.php](../../../Modules/NucleoPaciente/Resources/views/pdf/relatorio-saude.blade.php)

## Telas (Inertia/React) — 7

- [Index.tsx](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Pacientes/Index.tsx)
- [App.tsx](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/App.tsx)
- [Documentos.tsx](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Documentos.tsx)
- [Exercicios.tsx](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Exercicios.tsx)
- [Linha.tsx](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Linha.tsx)
- [Relatorio.tsx](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Relatorio.tsx)
- [Index.tsx](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Recebimentos/Index.tsx)

## Componentes / apoio de tela — 2

- [MolduraSaude.tsx](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/_components/MolduraSaude.tsx)
- [Hoje.tsx](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/_components/Hoje.tsx)

## Charters (lei da tela) — 7

- [Index.charter.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Pacientes/Index.charter.md)
- [App.charter.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/App.charter.md)
- [Documentos.charter.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Documentos.charter.md)
- [Exercicios.charter.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Exercicios.charter.md)
- [Linha.charter.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Linha.charter.md)
- [Relatorio.charter.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Relatorio.charter.md)
- [Index.charter.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Recebimentos/Index.charter.md)

## Casos (contrato UC) — 7

- [Index.casos.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Pacientes/Index.casos.md)
- [App.casos.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/App.casos.md)
- [Documentos.casos.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Documentos.casos.md)
- [Exercicios.casos.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Exercicios.casos.md)
- [Linha.casos.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Linha.casos.md)
- [Relatorio.casos.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Relatorio.casos.md)
- [Index.casos.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Recebimentos/Index.casos.md)

## Testes (Pest) — 18

- 18 em [Modules/NucleoPaciente/Tests/Feature/](../../../Modules/NucleoPaciente/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 28

- [AdaptadorFhir.php](../../../Modules/NucleoPaciente/Contracts/AdaptadorFhir.php)
- [AlcanceDosPacientes.php](../../../Modules/NucleoPaciente/Contracts/AlcanceDosPacientes.php)
- [AutorizacoesDoPortal.php](../../../Modules/NucleoPaciente/Contracts/AutorizacoesDoPortal.php)
- [CartaoDoPortal.php](../../../Modules/NucleoPaciente/Contracts/CartaoDoPortal.php)
- [FonteDeAgendaDoPortal.php](../../../Modules/NucleoPaciente/Contracts/FonteDeAgendaDoPortal.php)
- [FonteDeAutoria.php](../../../Modules/NucleoPaciente/Contracts/FonteDeAutoria.php)
- [FonteDeSaudeDoApp.php](../../../Modules/NucleoPaciente/Contracts/FonteDeSaudeDoApp.php)
- [FonteDoPaciente.php](../../../Modules/NucleoPaciente/Contracts/FonteDoPaciente.php)
- [LeitorDeReceita.php](../../../Modules/NucleoPaciente/Contracts/LeitorDeReceita.php)
- [ConviteProfissionalMail.php](../../../Modules/NucleoPaciente/Mail/ConviteProfissionalMail.php)
- [saude.ts](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/_components/saude.ts)
- [Index.review.md](../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Recebimentos/Index.review.md)
- [nucleopaciente.php](../../../Modules/NucleoPaciente/Resources/lang/pt-BR/nucleopaciente.php)
- [CaixaEntrada.php](../../../Modules/NucleoPaciente/Support/CaixaEntrada.php)
- [Compartilhamentos.php](../../../Modules/NucleoPaciente/Support/Compartilhamentos.php)
- [ConferenciaRecurso.php](../../../Modules/NucleoPaciente/Support/ConferenciaRecurso.php)
- [ConsentimentosEnvio.php](../../../Modules/NucleoPaciente/Support/ConsentimentosEnvio.php)
- [Convites.php](../../../Modules/NucleoPaciente/Support/Convites.php)
- [ConvitesProfissionais.php](../../../Modules/NucleoPaciente/Support/ConvitesProfissionais.php)
- [HistoricoLegivel.php](../../../Modules/NucleoPaciente/Support/HistoricoLegivel.php)
- [LeituraCompartilhada.php](../../../Modules/NucleoPaciente/Support/LeituraCompartilhada.php)
- [MontadorBundle.php](../../../Modules/NucleoPaciente/Support/MontadorBundle.php)
- [ProntuarioPortatil.php](../../../Modules/NucleoPaciente/Support/ProntuarioPortatil.php)
- [RevogacaoConsentimento.php](../../../Modules/NucleoPaciente/Support/RevogacaoConsentimento.php)
- [historico-fisio-exemplo.json](../../../Modules/NucleoPaciente/Tests/Fixtures/historico-fisio-exemplo.json)
- [composer.json](../../../Modules/NucleoPaciente/composer.json)
- [module.json](../../../Modules/NucleoPaciente/module.json)
- [SCOPE.md](../../../memory/requisitos/NucleoPaciente/SCOPE.md)
