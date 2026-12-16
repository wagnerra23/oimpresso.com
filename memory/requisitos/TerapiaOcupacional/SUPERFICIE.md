---
name: "SUPERFÍCIE — TerapiaOcupacional"
description: "Índice GERADO dos artefatos do módulo TerapiaOcupacional reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: TerapiaOcupacional
---

# 🗺️ Superfície de código — TerapiaOcupacional

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs TerapiaOcupacional --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/TerapiaOcupacional/**` + `resources/js/Pages/TerapiaOcupacional/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 55 arquivos em 14 papéis.

## Controllers — 5

- [DataController.php](../../../Modules/TerapiaOcupacional/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/TerapiaOcupacional/Http/Controllers/InstallController.php)
- [PortalPacienteController.php](../../../Modules/TerapiaOcupacional/Http/Controllers/PortalPacienteController.php)
- [ProntuarioController.php](../../../Modules/TerapiaOcupacional/Http/Controllers/ProntuarioController.php)
- [TelessaudePacingController.php](../../../Modules/TerapiaOcupacional/Http/Controllers/TelessaudePacingController.php)

## Middleware — 1

- [TerapiaOcupacionalLiberado.php](../../../Modules/TerapiaOcupacional/Http/Middleware/TerapiaOcupacionalLiberado.php)

## Services — 12

- [CatalogoFuncional.php](../../../Modules/TerapiaOcupacional/Services/Instrumentos/CatalogoFuncional.php)
- [PontuacaoFuncional.php](../../../Modules/TerapiaOcupacional/Services/Instrumentos/PontuacaoFuncional.php)
- [RespostaInvalidaException.php](../../../Modules/TerapiaOcupacional/Services/Instrumentos/RespostaInvalidaException.php)
- [MapaCif.php](../../../Modules/TerapiaOcupacional/Services/MapaCif.php)
- [DetectorPicoQueda.php](../../../Modules/TerapiaOcupacional/Services/Pacing/DetectorPicoQueda.php)
- [DiarioDePacing.php](../../../Modules/TerapiaOcupacional/Services/Pacing/DiarioDePacing.php)
- [PainelDePacing.php](../../../Modules/TerapiaOcupacional/Services/Pacing/PainelDePacing.php)
- [CartaoDiarioDePacing.php](../../../Modules/TerapiaOcupacional/Services/Portal/CartaoDiarioDePacing.php)
- [PortalDaTo.php](../../../Modules/TerapiaOcupacional/Services/Portal/PortalDaTo.php)
- [SecaoFuncionalDoLaudo.php](../../../Modules/TerapiaOcupacional/Services/SecaoFuncionalDoLaudo.php)
- [TermosDeTelessaude.php](../../../Modules/TerapiaOcupacional/Services/Telessaude/TermosDeTelessaude.php)
- [TerapiaOcupacionalAcesso.php](../../../Modules/TerapiaOcupacional/Services/TerapiaOcupacionalAcesso.php)

## Models / Entities — 7

- [Aplicacao.php](../../../Modules/TerapiaOcupacional/Entities/Aplicacao.php)
- [PacingAlerta.php](../../../Modules/TerapiaOcupacional/Entities/PacingAlerta.php)
- [PacingCota.php](../../../Modules/TerapiaOcupacional/Entities/PacingCota.php)
- [PacingRegistro.php](../../../Modules/TerapiaOcupacional/Entities/PacingRegistro.php)
- [Registro.php](../../../Modules/TerapiaOcupacional/Entities/Registro.php)
- [Termo.php](../../../Modules/TerapiaOcupacional/Entities/Termo.php)
- [TermoEvento.php](../../../Modules/TerapiaOcupacional/Entities/TermoEvento.php)

## Providers — 2

- [RouteServiceProvider.php](../../../Modules/TerapiaOcupacional/Providers/RouteServiceProvider.php)
- [TerapiaOcupacionalServiceProvider.php](../../../Modules/TerapiaOcupacional/Providers/TerapiaOcupacionalServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/TerapiaOcupacional/Routes/web.php)

## Migrations (schema) — 2

- [2026_12_01_000001_create_terapiaocupacional_tables.php](../../../Modules/TerapiaOcupacional/Database/Migrations/2026_12_01_000001_create_terapiaocupacional_tables.php)
- [2026_12_02_000001_create_terapiaocupacional_telessaude_pacing.php](../../../Modules/TerapiaOcupacional/Database/Migrations/2026_12_02_000001_create_terapiaocupacional_telessaude_pacing.php)

## Config — 1

- [config.php](../../../Modules/TerapiaOcupacional/Config/config.php)

## Telas (Inertia/React) — 3

- [Index.tsx](../../../resources/js/Pages/TerapiaOcupacional/Index.tsx)
- [ProntuarioTo.tsx](../../../resources/js/Pages/TerapiaOcupacional/ProntuarioTo.tsx)
- [Diario.tsx](../../../resources/js/Pages/TerapiaOcupacional/Public/Diario.tsx)

## Componentes / apoio de tela — 1

- [TelessaudePacing.tsx](../../../resources/js/Pages/TerapiaOcupacional/_components/TelessaudePacing.tsx)

## Charters (lei da tela) — 3

- [Index.charter.md](../../../resources/js/Pages/TerapiaOcupacional/Index.charter.md)
- [ProntuarioTo.charter.md](../../../resources/js/Pages/TerapiaOcupacional/ProntuarioTo.charter.md)
- [Diario.charter.md](../../../resources/js/Pages/TerapiaOcupacional/Public/Diario.charter.md)

## Casos (contrato UC) — 3

- [Index.casos.md](../../../resources/js/Pages/TerapiaOcupacional/Index.casos.md)
- [ProntuarioTo.casos.md](../../../resources/js/Pages/TerapiaOcupacional/ProntuarioTo.casos.md)
- [Diario.casos.md](../../../resources/js/Pages/TerapiaOcupacional/Public/Diario.casos.md)

## Testes (Pest) — 7

- 7 em [Modules/TerapiaOcupacional/Tests/Feature/](../../../Modules/TerapiaOcupacional/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 7

- [terapiaocupacional.php](../../../Modules/TerapiaOcupacional/Resources/lang/pt-BR/terapiaocupacional.php)
- [composer.json](../../../Modules/TerapiaOcupacional/composer.json)
- [module.json](../../../Modules/TerapiaOcupacional/module.json)
- [SCOPE.md](../../../memory/requisitos/TerapiaOcupacional/SCOPE.md)
- [Index.review.md](../../../resources/js/Pages/TerapiaOcupacional/Index.review.md)
- [pacing.ts](../../../resources/js/Pages/TerapiaOcupacional/_components/pacing.ts)
- [tipos.ts](../../../resources/js/Pages/TerapiaOcupacional/_components/tipos.ts)
