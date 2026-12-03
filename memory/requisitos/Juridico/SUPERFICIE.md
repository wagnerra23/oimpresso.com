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

**Total mapeado:** 80 arquivos em 14 papéis.

## Controllers — 9

- [AutorizacoesController.php](../../../Modules/Juridico/Http/Controllers/AutorizacoesController.php)
- [CasosController.php](../../../Modules/Juridico/Http/Controllers/CasosController.php)
- [CnisController.php](../../../Modules/Juridico/Http/Controllers/CnisController.php)
- [DataController.php](../../../Modules/Juridico/Http/Controllers/DataController.php)
- [DocumentosController.php](../../../Modules/Juridico/Http/Controllers/DocumentosController.php)
- [EscritorioController.php](../../../Modules/Juridico/Http/Controllers/EscritorioController.php)
- [EscritorioProvasController.php](../../../Modules/Juridico/Http/Controllers/EscritorioProvasController.php)
- [InstallController.php](../../../Modules/Juridico/Http/Controllers/InstallController.php)
- [PrazosController.php](../../../Modules/Juridico/Http/Controllers/PrazosController.php)

## Middleware — 1

- [JuridicoLiberado.php](../../../Modules/Juridico/Http/Middleware/JuridicoLiberado.php)

## Services — 12

- [AcoesDoCaso.php](../../../Modules/Juridico/Services/AcoesDoCaso.php)
- [AssinaturasDoCaso.php](../../../Modules/Juridico/Services/AssinaturasDoCaso.php)
- [Autorizacoes.php](../../../Modules/Juridico/Services/Autorizacoes.php)
- [CalculadoraDePrazo.php](../../../Modules/Juridico/Services/CalculadoraDePrazo.php)
- [LeitorCnis.php](../../../Modules/Juridico/Services/Cnis/LeitorCnis.php)
- [DossieDoCaso.php](../../../Modules/Juridico/Services/DossieDoCaso.php)
- [ExportacaoParaCalculo.php](../../../Modules/Juridico/Services/ExportacaoParaCalculo.php)
- [JuridicoAcesso.php](../../../Modules/Juridico/Services/JuridicoAcesso.php)
- [ModelosJuridicos.php](../../../Modules/Juridico/Services/ModelosJuridicos.php)
- [PainelDoCaso.php](../../../Modules/Juridico/Services/PainelDoCaso.php)
- [RegistroDeAcesso.php](../../../Modules/Juridico/Services/RegistroDeAcesso.php)
- [SimulacaoDoCaso.php](../../../Modules/Juridico/Services/SimulacaoDoCaso.php)

## Models / Entities — 14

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
- [Prazo.php](../../../Modules/Juridico/Entities/Prazo.php)
- [Prova.php](../../../Modules/Juridico/Entities/Prova.php)
- [ProvaQuesito.php](../../../Modules/Juridico/Entities/ProvaQuesito.php)
- [Quesito.php](../../../Modules/Juridico/Entities/Quesito.php)

## Providers — 2

- [JuridicoServiceProvider.php](../../../Modules/Juridico/Providers/JuridicoServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Juridico/Providers/RouteServiceProvider.php)

## Rotas — 6

- [casos.php](../../../Modules/Juridico/Routes/escritorio/casos.php)
- [dossie.php](../../../Modules/Juridico/Routes/escritorio/dossie.php)
- [provas.php](../../../Modules/Juridico/Routes/escritorio/provas.php)
- [quesitos.php](../../../Modules/Juridico/Routes/escritorio/quesitos.php)
- [recebimento.php](../../../Modules/Juridico/Routes/escritorio/recebimento.php)
- [web.php](../../../Modules/Juridico/Routes/web.php)

## Migrations (schema) — 4

- [2026_12_02_000100_create_juridico_tables.php](../../../Modules/Juridico/Database/Migrations/2026_12_02_000100_create_juridico_tables.php)
- [2026_12_03_000100_create_juridico_escritorio_tables.php](../../../Modules/Juridico/Database/Migrations/2026_12_03_000100_create_juridico_escritorio_tables.php)
- [2026_12_03_000200_seed_juridico_quesitos_guia.php](../../../Modules/Juridico/Database/Migrations/2026_12_03_000200_seed_juridico_quesitos_guia.php)
- [2026_12_03_000300_add_sha256_to_jr_provas.php](../../../Modules/Juridico/Database/Migrations/2026_12_03_000300_add_sha256_to_jr_provas.php)

## Config — 1

- [config.php](../../../Modules/Juridico/Config/config.php)

## Telas (Inertia/React) — 5

- [Autorizacoes.tsx](../../../resources/js/Pages/Juridico/Autorizacoes.tsx)
- [CasoDoAssociado.tsx](../../../resources/js/Pages/Juridico/CasoDoAssociado.tsx)
- [Escritorio.tsx](../../../resources/js/Pages/Juridico/Escritorio.tsx)
- [EscritorioCaso.tsx](../../../resources/js/Pages/Juridico/EscritorioCaso.tsx)
- [Index.tsx](../../../resources/js/Pages/Juridico/Index.tsx)

## Componentes / apoio de tela — 3

- [AcoesDoCaso.tsx](../../../resources/js/Pages/Juridico/_components/AcoesDoCaso.tsx)
- [MatrizDoCaso.tsx](../../../resources/js/Pages/Juridico/_components/MatrizDoCaso.tsx)
- [ProvasDoCaso.tsx](../../../resources/js/Pages/Juridico/_components/ProvasDoCaso.tsx)

## Charters (lei da tela) — 5

- [Autorizacoes.charter.md](../../../resources/js/Pages/Juridico/Autorizacoes.charter.md)
- [CasoDoAssociado.charter.md](../../../resources/js/Pages/Juridico/CasoDoAssociado.charter.md)
- [Escritorio.charter.md](../../../resources/js/Pages/Juridico/Escritorio.charter.md)
- [EscritorioCaso.charter.md](../../../resources/js/Pages/Juridico/EscritorioCaso.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Juridico/Index.charter.md)

## Casos (contrato UC) — 5

- [Autorizacoes.casos.md](../../../resources/js/Pages/Juridico/Autorizacoes.casos.md)
- [CasoDoAssociado.casos.md](../../../resources/js/Pages/Juridico/CasoDoAssociado.casos.md)
- [Escritorio.casos.md](../../../resources/js/Pages/Juridico/Escritorio.casos.md)
- [EscritorioCaso.casos.md](../../../resources/js/Pages/Juridico/EscritorioCaso.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Juridico/Index.casos.md)

## Testes (Pest) — 7

- 5 em [Modules/Juridico/Tests/Feature/](../../../Modules/Juridico/Tests/Feature)
- 2 em [Modules/Juridico/Tests/Support/](../../../Modules/Juridico/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 6

- [quesitos-guia-v1.php](../../../Modules/Juridico/Database/Data/quesitos-guia-v1.php)
- [juridico.php](../../../Modules/Juridico/Resources/lang/pt-BR/juridico.php)
- [composer.json](../../../Modules/Juridico/composer.json)
- [module.json](../../../Modules/Juridico/module.json)
- [SCOPE.md](../../../memory/requisitos/Juridico/SCOPE.md)
- [tipos.ts](../../../resources/js/Pages/Juridico/_components/tipos.ts)
