---
name: "SUPERFÍCIE — DiagnosticoFibro"
description: "Índice GERADO dos artefatos do módulo DiagnosticoFibro reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: DiagnosticoFibro
---

# 🗺️ Superfície de código — DiagnosticoFibro

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs DiagnosticoFibro --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/DiagnosticoFibro/**` + `resources/js/Pages/DiagnosticoFibro/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 27 arquivos em 10 papéis.

## Controllers — 3

- [DataController.php](../../../Modules/DiagnosticoFibro/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/DiagnosticoFibro/Http/Controllers/InstallController.php)
- [PainelController.php](../../../Modules/DiagnosticoFibro/Http/Controllers/PainelController.php)

## Middleware — 1

- [DfibLiberado.php](../../../Modules/DiagnosticoFibro/Http/Middleware/DfibLiberado.php)

## Services — 1

- [DfibModos.php](../../../Modules/DiagnosticoFibro/Services/DfibModos.php)

## Models / Entities — 1

- [ModoTroca.php](../../../Modules/DiagnosticoFibro/Entities/ModoTroca.php)

## Providers — 2

- [DiagnosticoFibroServiceProvider.php](../../../Modules/DiagnosticoFibro/Providers/DiagnosticoFibroServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/DiagnosticoFibro/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/DiagnosticoFibro/Routes/web.php)

## Migrations (schema) — 1

- [2026_11_28_000001_create_dfib_modo_trocas.php](../../../Modules/DiagnosticoFibro/Database/Migrations/2026_11_28_000001_create_dfib_modo_trocas.php)

## Config — 1

- [config.php](../../../Modules/DiagnosticoFibro/Config/config.php)

## Testes (Pest) — 6

- 2 em [Modules/DiagnosticoFibro/Tests/Feature/](../../../Modules/DiagnosticoFibro/Tests/Feature)
- 4 em [Modules/DiagnosticoFibro/Tests/Unit/](../../../Modules/DiagnosticoFibro/Tests/Unit)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 10

- [AreasAcr2016.php](../../../Modules/DiagnosticoFibro/Core/AreasAcr2016.php)
- [CASOS-REFERENCIA.sha256](../../../Modules/DiagnosticoFibro/Core/CASOS-REFERENCIA.sha256)
- [CalculoAcr2016.php](../../../Modules/DiagnosticoFibro/Core/CalculoAcr2016.php)
- [EntradaInvalida.php](../../../Modules/DiagnosticoFibro/Core/EntradaInvalida.php)
- [ResultadoAcr2016.php](../../../Modules/DiagnosticoFibro/Core/ResultadoAcr2016.php)
- [VersaoNucleo.php](../../../Modules/DiagnosticoFibro/Core/VersaoNucleo.php)
- [diagnosticofibro.php](../../../Modules/DiagnosticoFibro/Resources/lang/pt-BR/diagnosticofibro.php)
- [composer.json](../../../Modules/DiagnosticoFibro/composer.json)
- [module.json](../../../Modules/DiagnosticoFibro/module.json)
- [SCOPE.md](../../../memory/requisitos/DiagnosticoFibro/SCOPE.md)
