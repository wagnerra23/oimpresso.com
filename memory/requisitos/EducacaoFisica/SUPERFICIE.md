---
name: "SUPERFÍCIE — EducacaoFisica"
description: "Índice GERADO dos artefatos do módulo EducacaoFisica reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: EducacaoFisica
---

# 🗺️ Superfície de código — EducacaoFisica

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs EducacaoFisica --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/EducacaoFisica/**` + `resources/js/Pages/EducacaoFisica/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 43 arquivos em 14 papéis.

## Controllers — 5

- [AcompanhamentoController.php](../../../Modules/EducacaoFisica/Http/Controllers/AcompanhamentoController.php)
- [BateriasController.php](../../../Modules/EducacaoFisica/Http/Controllers/BateriasController.php)
- [DataController.php](../../../Modules/EducacaoFisica/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/EducacaoFisica/Http/Controllers/InstallController.php)
- [TurmasController.php](../../../Modules/EducacaoFisica/Http/Controllers/TurmasController.php)

## Middleware — 1

- [EducacaoFisicaLiberado.php](../../../Modules/EducacaoFisica/Http/Middleware/EducacaoFisicaLiberado.php)

## Services — 4

- [DadosDaFisio.php](../../../Modules/EducacaoFisica/Services/DadosDaFisio.php)
- [EducacaoFisicaAcesso.php](../../../Modules/EducacaoFisica/Services/EducacaoFisicaAcesso.php)
- [MotorDose.php](../../../Modules/EducacaoFisica/Services/MotorDose.php)
- [Turmas.php](../../../Modules/EducacaoFisica/Services/Turmas.php)

## Models / Entities — 7

- [AjusteDose.php](../../../Modules/EducacaoFisica/Entities/AjusteDose.php)
- [Bateria.php](../../../Modules/EducacaoFisica/Entities/Bateria.php)
- [Matricula.php](../../../Modules/EducacaoFisica/Entities/Matricula.php)
- [Passagem.php](../../../Modules/EducacaoFisica/Entities/Passagem.php)
- [PlanoIndividual.php](../../../Modules/EducacaoFisica/Entities/PlanoIndividual.php)
- [Presenca.php](../../../Modules/EducacaoFisica/Entities/Presenca.php)
- [Turma.php](../../../Modules/EducacaoFisica/Entities/Turma.php)

## Providers — 2

- [EducacaoFisicaServiceProvider.php](../../../Modules/EducacaoFisica/Providers/EducacaoFisicaServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/EducacaoFisica/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/EducacaoFisica/Routes/web.php)

## Migrations (schema) — 3

- [2026_12_01_000001_create_educacaofisica_tables.php](../../../Modules/EducacaoFisica/Database/Migrations/2026_12_01_000001_create_educacaofisica_tables.php)
- [2026_12_08_000001_create_ef_baterias_table.php](../../../Modules/EducacaoFisica/Database/Migrations/2026_12_08_000001_create_ef_baterias_table.php)
- [2026_12_08_000002_create_ef_turmas_tables.php](../../../Modules/EducacaoFisica/Database/Migrations/2026_12_08_000002_create_ef_turmas_tables.php)

## Config — 1

- [config.php](../../../Modules/EducacaoFisica/Config/config.php)

## Telas (Inertia/React) — 2

- [Acompanhamento.tsx](../../../resources/js/Pages/EducacaoFisica/Acompanhamento.tsx)
- [Index.tsx](../../../resources/js/Pages/EducacaoFisica/Index.tsx)

## Componentes / apoio de tela — 2

- [Bateria.tsx](../../../resources/js/Pages/EducacaoFisica/_components/Bateria.tsx)
- [Turmas.tsx](../../../resources/js/Pages/EducacaoFisica/_components/Turmas.tsx)

## Charters (lei da tela) — 2

- [Acompanhamento.charter.md](../../../resources/js/Pages/EducacaoFisica/Acompanhamento.charter.md)
- [Index.charter.md](../../../resources/js/Pages/EducacaoFisica/Index.charter.md)

## Casos (contrato UC) — 2

- [Acompanhamento.casos.md](../../../resources/js/Pages/EducacaoFisica/Acompanhamento.casos.md)
- [Index.casos.md](../../../resources/js/Pages/EducacaoFisica/Index.casos.md)

## Testes (Pest) — 5

- 4 em [Modules/EducacaoFisica/Tests/Feature/](../../../Modules/EducacaoFisica/Tests/Feature)
- 1 em [Modules/EducacaoFisica/Tests/Support/](../../../Modules/EducacaoFisica/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 6

- [educacaofisica.php](../../../Modules/EducacaoFisica/Resources/lang/pt-BR/educacaofisica.php)
- [composer.json](../../../Modules/EducacaoFisica/composer.json)
- [module.json](../../../Modules/EducacaoFisica/module.json)
- [SCOPE.md](../../../memory/requisitos/EducacaoFisica/SCOPE.md)
- [Index.review.md](../../../resources/js/Pages/EducacaoFisica/Index.review.md)
- [tipos.ts](../../../resources/js/Pages/EducacaoFisica/_components/tipos.ts)
