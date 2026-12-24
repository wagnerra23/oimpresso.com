---
name: "SUPERFÍCIE — Juridico"
description: "Índice GERADO dos artefatos do módulo Juridico reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Juridico
---

# 🗺️ Superfície de código — Juridico

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Juridico --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Juridico/**` + `resources/js/Pages/Juridico/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 209 arquivos em 18 papéis.

## Controllers — 20

- [AutorizacoesController.php](../../../Modules/Juridico/Http/Controllers/AutorizacoesController.php)
- [CalculoController.php](../../../Modules/Juridico/Http/Controllers/CalculoController.php)
- [CasosController.php](../../../Modules/Juridico/Http/Controllers/CasosController.php)
- [CnisController.php](../../../Modules/Juridico/Http/Controllers/CnisController.php)
- [DataController.php](../../../Modules/Juridico/Http/Controllers/DataController.php)
- [DocumentosController.php](../../../Modules/Juridico/Http/Controllers/DocumentosController.php)
- [EscritorioAcoesController.php](../../../Modules/Juridico/Http/Controllers/EscritorioAcoesController.php)
- [EscritorioController.php](../../../Modules/Juridico/Http/Controllers/EscritorioController.php)
- [EscritorioDossieController.php](../../../Modules/Juridico/Http/Controllers/EscritorioDossieController.php)
- [EscritorioEncerramentoController.php](../../../Modules/Juridico/Http/Controllers/EscritorioEncerramentoController.php)
- [EscritorioGestaoController.php](../../../Modules/Juridico/Http/Controllers/EscritorioGestaoController.php)
- [EscritorioPainelController.php](../../../Modules/Juridico/Http/Controllers/EscritorioPainelController.php)
- [EscritorioProvasController.php](../../../Modules/Juridico/Http/Controllers/EscritorioProvasController.php)
- [EscritorioQuesitosController.php](../../../Modules/Juridico/Http/Controllers/EscritorioQuesitosController.php)
- [EscritorioRecebimentoController.php](../../../Modules/Juridico/Http/Controllers/EscritorioRecebimentoController.php)
- [InstallController.php](../../../Modules/Juridico/Http/Controllers/InstallController.php)
- [PortalAssociadoController.php](../../../Modules/Juridico/Http/Controllers/PortalAssociadoController.php)
- [PortasDoEscritorioController.php](../../../Modules/Juridico/Http/Controllers/PortasDoEscritorioController.php)
- [PrazosController.php](../../../Modules/Juridico/Http/Controllers/PrazosController.php)
- [RelatorioController.php](../../../Modules/Juridico/Http/Controllers/RelatorioController.php)

## Middleware — 1

- [JuridicoLiberado.php](../../../Modules/Juridico/Http/Middleware/JuridicoLiberado.php)

## Services — 57

- [AcoesDoCaso.php](../../../Modules/Juridico/Services/AcoesDoCaso.php)
- [AgendaDaAssociacao.php](../../../Modules/Juridico/Services/AgendaDaAssociacao.php)
- [AssinaturasDoCaso.php](../../../Modules/Juridico/Services/AssinaturasDoCaso.php)
- [Autorizacoes.php](../../../Modules/Juridico/Services/Autorizacoes.php)
- [AvisosDePrazo.php](../../../Modules/Juridico/Services/AvisosDePrazo.php)
- [CalculadoraDePrazo.php](../../../Modules/Juridico/Services/CalculadoraDePrazo.php)
- [CalculadoraPrevidenciaria.php](../../../Modules/Juridico/Services/Calculo/CalculadoraPrevidenciaria.php)
- [CalculoDoCaso.php](../../../Modules/Juridico/Services/Calculo/CalculoDoCaso.php)
- [ConferenciaDoCnis.php](../../../Modules/Juridico/Services/Calculo/ConferenciaDoCnis.php)
- [DadoOficialAusente.php](../../../Modules/Juridico/Services/Calculo/DadoOficialAusente.php)
- [FatorPrevidenciario.php](../../../Modules/Juridico/Services/Calculo/FatorPrevidenciario.php)
- [RegrasDeAposentadoria.php](../../../Modules/Juridico/Services/Calculo/RegrasDeAposentadoria.php)
- [RendaMensalInicial.php](../../../Modules/Juridico/Services/Calculo/RendaMensalInicial.php)
- [SalarioDeBeneficio.php](../../../Modules/Juridico/Services/Calculo/SalarioDeBeneficio.php)
- [Tabelas.php](../../../Modules/Juridico/Services/Calculo/Tabelas.php)
- [Tempo.php](../../../Modules/Juridico/Services/Calculo/Tempo.php)
- [ValidadeDosDados.php](../../../Modules/Juridico/Services/Calculo/ValidadeDosDados.php)
- [LeitorCnis.php](../../../Modules/Juridico/Services/Cnis/LeitorCnis.php)
- [LeitorRemuneracoesCnis.php](../../../Modules/Juridico/Services/Cnis/LeitorRemuneracoesCnis.php)
- [GeradorDoDossie.php](../../../Modules/Juridico/Services/Dossie/GeradorDoDossie.php)
- [MontadorDoDossie.php](../../../Modules/Juridico/Services/Dossie/MontadorDoDossie.php)
- [DossieDoCaso.php](../../../Modules/Juridico/Services/DossieDoCaso.php)
- [EncerramentoDoCaso.php](../../../Modules/Juridico/Services/Encerramento/EncerramentoDoCaso.php)
- [AgendaDoEscritorio.php](../../../Modules/Juridico/Services/Escritorio/AgendaDoEscritorio.php)
- [AndamentoDoCaso.php](../../../Modules/Juridico/Services/Escritorio/AndamentoDoCaso.php)
- [EquipeDoEscritorio.php](../../../Modules/Juridico/Services/Escritorio/EquipeDoEscritorio.php)
- [HonorariosDoCaso.php](../../../Modules/Juridico/Services/Escritorio/HonorariosDoCaso.php)
- [LinksDoEscritorio.php](../../../Modules/Juridico/Services/Escritorio/LinksDoEscritorio.php)
- [NumeroCnj.php](../../../Modules/Juridico/Services/Escritorio/NumeroCnj.php)
- [PainelDoEscritorio.php](../../../Modules/Juridico/Services/Escritorio/PainelDoEscritorio.php)
- [PecasDoEscritorio.php](../../../Modules/Juridico/Services/Escritorio/PecasDoEscritorio.php)
- [PrazosDoEscritorio.php](../../../Modules/Juridico/Services/Escritorio/PrazosDoEscritorio.php)
- [ProcessosDoCaso.php](../../../Modules/Juridico/Services/Escritorio/ProcessosDoCaso.php)
- [PublicacoesDoDiario.php](../../../Modules/Juridico/Services/Escritorio/PublicacoesDoDiario.php)
- [ExportacaoParaCalculo.php](../../../Modules/Juridico/Services/ExportacaoParaCalculo.php)
- [JuridicoAcesso.php](../../../Modules/Juridico/Services/JuridicoAcesso.php)
- [LacunasDoCaso.php](../../../Modules/Juridico/Services/Lacunas/LacunasDoCaso.php)
- [ModelosDeSolicitacao.php](../../../Modules/Juridico/Services/Lacunas/ModelosDeSolicitacao.php)
- [PedidoDaLacuna.php](../../../Modules/Juridico/Services/Lacunas/PedidoDaLacuna.php)
- [ModelosJuridicos.php](../../../Modules/Juridico/Services/ModelosJuridicos.php)
- [PainelDoCaso.php](../../../Modules/Juridico/Services/PainelDoCaso.php)
- [PecasDoCaso.php](../../../Modules/Juridico/Services/PecasDoCaso.php)
- [CartaoMeuAdvogado.php](../../../Modules/Juridico/Services/Portal/CartaoMeuAdvogado.php)
- [PortalDoAssociado.php](../../../Modules/Juridico/Services/Portal/PortalDoAssociado.php)
- [LeitorDeProvaAgent.php](../../../Modules/Juridico/Services/Provas/LeitorDeProvaAgent.php)
- [LeituraDaProva.php](../../../Modules/Juridico/Services/Provas/LeituraDaProva.php)
- [CatalogoDeQuesitos.php](../../../Modules/Juridico/Services/Quesitos/CatalogoDeQuesitos.php)
- [CompletudePorBeneficio.php](../../../Modules/Juridico/Services/Quesitos/CompletudePorBeneficio.php)
- [SugestaoDaMatriz.php](../../../Modules/Juridico/Services/Quesitos/SugestaoDaMatriz.php)
- [SugestaoMatrizAgent.php](../../../Modules/Juridico/Services/Quesitos/SugestaoMatrizAgent.php)
- [SugestoesDaMatriz.php](../../../Modules/Juridico/Services/Quesitos/SugestoesDaMatriz.php)
- [MaterializadorDoRecebimento.php](../../../Modules/Juridico/Services/Recebimento/MaterializadorDoRecebimento.php)
- [RecebimentosDoCaso.php](../../../Modules/Juridico/Services/Recebimento/RecebimentosDoCaso.php)
- [ResumoDoPacote.php](../../../Modules/Juridico/Services/Recebimento/ResumoDoPacote.php)
- [RegistroDeAcesso.php](../../../Modules/Juridico/Services/RegistroDeAcesso.php)
- [RelatorioDaAssociacao.php](../../../Modules/Juridico/Services/RelatorioDaAssociacao.php)
- [SimulacaoDoCaso.php](../../../Modules/Juridico/Services/SimulacaoDoCaso.php)

## Models / Entities — 15

- [Acesso.php](../../../Modules/Juridico/Entities/Acesso.php)
- [Advogado.php](../../../Modules/Juridico/Entities/Advogado.php)
- [Assinatura.php](../../../Modules/Juridico/Entities/Assinatura.php)
- [Autorizacao.php](../../../Modules/Juridico/Entities/Autorizacao.php)
- [Caso.php](../../../Modules/Juridico/Entities/Caso.php)
- [Cnis.php](../../../Modules/Juridico/Entities/Cnis.php)
- [SoInclusao.php](../../../Modules/Juridico/Entities/Concerns/SoInclusao.php)
- [Documento.php](../../../Modules/Juridico/Entities/Documento.php)
- [Dossie.php](../../../Modules/Juridico/Entities/Dossie.php)
- [EventoFuncional.php](../../../Modules/Juridico/Entities/EventoFuncional.php)
- [PedidoAviso.php](../../../Modules/Juridico/Entities/PedidoAviso.php)
- [Prazo.php](../../../Modules/Juridico/Entities/Prazo.php)
- [Prova.php](../../../Modules/Juridico/Entities/Prova.php)
- [ProvaQuesito.php](../../../Modules/Juridico/Entities/ProvaQuesito.php)
- [Quesito.php](../../../Modules/Juridico/Entities/Quesito.php)

## Jobs — 1

- [LerProvaPorOcr.php](../../../Modules/Juridico/Jobs/LerProvaPorOcr.php)

## Events / Listeners — 1

- [MaterializarRecebimentoAceito.php](../../../Modules/Juridico/Listeners/MaterializarRecebimentoAceito.php)

## Console / Commands — 3

- [AvisarPrazosCommand.php](../../../Modules/Juridico/Console/AvisarPrazosCommand.php)
- [RotinaDoEscritorioCommand.php](../../../Modules/Juridico/Console/RotinaDoEscritorioCommand.php)
- [VerificarDadosDoCalculoCommand.php](../../../Modules/Juridico/Console/VerificarDadosDoCalculoCommand.php)

## Providers — 2

- [JuridicoServiceProvider.php](../../../Modules/Juridico/Providers/JuridicoServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Juridico/Providers/RouteServiceProvider.php)

## Rotas — 8

- [casos.php](../../../Modules/Juridico/Routes/escritorio/casos.php)
- [dossie.php](../../../Modules/Juridico/Routes/escritorio/dossie.php)
- [gestao.php](../../../Modules/Juridico/Routes/escritorio/gestao.php)
- [painel.php](../../../Modules/Juridico/Routes/escritorio/painel.php)
- [provas.php](../../../Modules/Juridico/Routes/escritorio/provas.php)
- [quesitos.php](../../../Modules/Juridico/Routes/escritorio/quesitos.php)
- [recebimento.php](../../../Modules/Juridico/Routes/escritorio/recebimento.php)
- [web.php](../../../Modules/Juridico/Routes/web.php)

## Migrations (schema) — 9

- [2026_12_02_000100_create_juridico_tables.php](../../../Modules/Juridico/Database/Migrations/2026_12_02_000100_create_juridico_tables.php)
- [2026_12_03_000100_create_juridico_escritorio_tables.php](../../../Modules/Juridico/Database/Migrations/2026_12_03_000100_create_juridico_escritorio_tables.php)
- [2026_12_03_000200_seed_juridico_quesitos_guia.php](../../../Modules/Juridico/Database/Migrations/2026_12_03_000200_seed_juridico_quesitos_guia.php)
- [2026_12_03_000300_add_sha256_to_jr_provas.php](../../../Modules/Juridico/Database/Migrations/2026_12_03_000300_add_sha256_to_jr_provas.php)
- [2026_12_03_100000_j2_provas_ocr.php](../../../Modules/Juridico/Database/Migrations/2026_12_03_100000_j2_provas_ocr.php)
- [2026_12_03_110000_j2_matriz_lacunas.php](../../../Modules/Juridico/Database/Migrations/2026_12_03_110000_j2_matriz_lacunas.php)
- [2026_12_04_000100_j1_associado_avisos_relatorio.php](../../../Modules/Juridico/Database/Migrations/2026_12_04_000100_j1_associado_avisos_relatorio.php)
- [2026_12_04_140000_j1_aviso_prazo_vespera.php](../../../Modules/Juridico/Database/Migrations/2026_12_04_140000_j1_aviso_prazo_vespera.php)
- [2026_12_24_300200_create_juridico_gestao_do_escritorio_tables.php](../../../Modules/Juridico/Database/Migrations/2026_12_24_300200_create_juridico_gestao_do_escritorio_tables.php)

## Config — 1

- [config.php](../../../Modules/Juridico/Config/config.php)

## Views (Blade) — 2

- [dossie.blade.php](../../../Modules/Juridico/Resources/views/pdf/dossie.blade.php)
- [porta.blade.php](../../../Modules/Juridico/Resources/views/porta.blade.php)

## Telas (Inertia/React) — 14

- [Autorizacoes.tsx](../../../resources/js/Pages/Juridico/Autorizacoes.tsx)
- [CasoDoAssociado.tsx](../../../resources/js/Pages/Juridico/CasoDoAssociado.tsx)
- [Escritorio.tsx](../../../resources/js/Pages/Juridico/Escritorio.tsx)
- [EscritorioAuditoria.tsx](../../../resources/js/Pages/Juridico/EscritorioAuditoria.tsx)
- [EscritorioCaso.tsx](../../../resources/js/Pages/Juridico/EscritorioCaso.tsx)
- [EscritorioDossie.tsx](../../../resources/js/Pages/Juridico/EscritorioDossie.tsx)
- [EscritorioEquipe.tsx](../../../resources/js/Pages/Juridico/EscritorioEquipe.tsx)
- [EscritorioImportar.tsx](../../../resources/js/Pages/Juridico/EscritorioImportar.tsx)
- [EscritorioPlano.tsx](../../../resources/js/Pages/Juridico/EscritorioPlano.tsx)
- [EscritorioProva.tsx](../../../resources/js/Pages/Juridico/EscritorioProva.tsx)
- [EscritorioQuesitos.tsx](../../../resources/js/Pages/Juridico/EscritorioQuesitos.tsx)
- [Index.tsx](../../../resources/js/Pages/Juridico/Index.tsx)
- [MeuAdvogado.tsx](../../../resources/js/Pages/Juridico/Public/MeuAdvogado.tsx)
- [Relatorio.tsx](../../../resources/js/Pages/Juridico/Relatorio.tsx)

## Componentes / apoio de tela — 6

- [AcoesDoCaso.tsx](../../../resources/js/Pages/Juridico/_components/AcoesDoCaso.tsx)
- [EncerramentoDoCaso.tsx](../../../resources/js/Pages/Juridico/_components/EncerramentoDoCaso.tsx)
- [LacunasDoCaso.tsx](../../../resources/js/Pages/Juridico/_components/LacunasDoCaso.tsx)
- [LinhaDoTempo.tsx](../../../resources/js/Pages/Juridico/_components/LinhaDoTempo.tsx)
- [MatrizDoCaso.tsx](../../../resources/js/Pages/Juridico/_components/MatrizDoCaso.tsx)
- [ProvasDoCaso.tsx](../../../resources/js/Pages/Juridico/_components/ProvasDoCaso.tsx)

## Charters (lei da tela) — 14

- [Autorizacoes.charter.md](../../../resources/js/Pages/Juridico/Autorizacoes.charter.md)
- [CasoDoAssociado.charter.md](../../../resources/js/Pages/Juridico/CasoDoAssociado.charter.md)
- [Escritorio.charter.md](../../../resources/js/Pages/Juridico/Escritorio.charter.md)
- [EscritorioAuditoria.charter.md](../../../resources/js/Pages/Juridico/EscritorioAuditoria.charter.md)
- [EscritorioCaso.charter.md](../../../resources/js/Pages/Juridico/EscritorioCaso.charter.md)
- [EscritorioDossie.charter.md](../../../resources/js/Pages/Juridico/EscritorioDossie.charter.md)
- [EscritorioEquipe.charter.md](../../../resources/js/Pages/Juridico/EscritorioEquipe.charter.md)
- [EscritorioImportar.charter.md](../../../resources/js/Pages/Juridico/EscritorioImportar.charter.md)
- [EscritorioPlano.charter.md](../../../resources/js/Pages/Juridico/EscritorioPlano.charter.md)
- [EscritorioProva.charter.md](../../../resources/js/Pages/Juridico/EscritorioProva.charter.md)
- [EscritorioQuesitos.charter.md](../../../resources/js/Pages/Juridico/EscritorioQuesitos.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Juridico/Index.charter.md)
- [MeuAdvogado.charter.md](../../../resources/js/Pages/Juridico/Public/MeuAdvogado.charter.md)
- [Relatorio.charter.md](../../../resources/js/Pages/Juridico/Relatorio.charter.md)

## Casos (contrato UC) — 14

- [Autorizacoes.casos.md](../../../resources/js/Pages/Juridico/Autorizacoes.casos.md)
- [CasoDoAssociado.casos.md](../../../resources/js/Pages/Juridico/CasoDoAssociado.casos.md)
- [Escritorio.casos.md](../../../resources/js/Pages/Juridico/Escritorio.casos.md)
- [EscritorioAuditoria.casos.md](../../../resources/js/Pages/Juridico/EscritorioAuditoria.casos.md)
- [EscritorioCaso.casos.md](../../../resources/js/Pages/Juridico/EscritorioCaso.casos.md)
- [EscritorioDossie.casos.md](../../../resources/js/Pages/Juridico/EscritorioDossie.casos.md)
- [EscritorioEquipe.casos.md](../../../resources/js/Pages/Juridico/EscritorioEquipe.casos.md)
- [EscritorioImportar.casos.md](../../../resources/js/Pages/Juridico/EscritorioImportar.casos.md)
- [EscritorioPlano.casos.md](../../../resources/js/Pages/Juridico/EscritorioPlano.casos.md)
- [EscritorioProva.casos.md](../../../resources/js/Pages/Juridico/EscritorioProva.casos.md)
- [EscritorioQuesitos.casos.md](../../../resources/js/Pages/Juridico/EscritorioQuesitos.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Juridico/Index.casos.md)
- [MeuAdvogado.casos.md](../../../resources/js/Pages/Juridico/Public/MeuAdvogado.casos.md)
- [Relatorio.casos.md](../../../resources/js/Pages/Juridico/Relatorio.casos.md)

## Testes (Pest) — 26

- 11 em [Modules/Juridico/Tests/Feature/](../../../Modules/Juridico/Tests/Feature)
- 7 em [Modules/Juridico/Tests/Feature/Escritorio/](../../../Modules/Juridico/Tests/Feature/Escritorio)
- 3 em [Modules/Juridico/Tests/Support/](../../../Modules/Juridico/Tests/Support)
- 5 em [Modules/Juridico/Tests/Unit/Calculo/](../../../Modules/Juridico/Tests/Unit/Calculo)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 15

- [RascunhoDaPecaAgent.php](../../../Modules/Juridico/Ai/Agents/RascunhoDaPecaAgent.php)
- [correcao_oficial.php](../../../Modules/Juridico/Database/Data/calculo/correcao_oficial.php)
- [indices_correcao.php](../../../Modules/Juridico/Database/Data/calculo/indices_correcao.php)
- [regras_ec103.php](../../../Modules/Juridico/Database/Data/calculo/regras_ec103.php)
- [tabuas_mortalidade.php](../../../Modules/Juridico/Database/Data/calculo/tabuas_mortalidade.php)
- [teto_e_minimo.php](../../../Modules/Juridico/Database/Data/calculo/teto_e_minimo.php)
- [quesitos-guia-v1.php](../../../Modules/Juridico/Database/Data/quesitos-guia-v1.php)
- [PrazoDoEscritorio.php](../../../Modules/Juridico/Notifications/PrazoDoEscritorio.php)
- [juridico.php](../../../Modules/Juridico/Resources/lang/pt-BR/juridico.php)
- [composer.json](../../../Modules/Juridico/composer.json)
- [module.json](../../../Modules/Juridico/module.json)
- [SCOPE.md](../../../memory/requisitos/Juridico/SCOPE.md)
- [gestao.ts](../../../resources/js/Pages/Juridico/_components/gestao.ts)
- [portal.ts](../../../resources/js/Pages/Juridico/_components/portal.ts)
- [tipos.ts](../../../resources/js/Pages/Juridico/_components/tipos.ts)
