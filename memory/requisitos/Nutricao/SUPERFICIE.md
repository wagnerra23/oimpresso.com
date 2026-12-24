---
name: "SUPERFÍCIE — Nutricao"
description: "Índice GERADO dos artefatos do módulo Nutricao reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Nutricao
---

# 🗺️ Superfície de código — Nutricao

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Nutricao --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Nutricao/**` + `resources/js/Pages/Nutricao/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 44 arquivos em 14 papéis.

## Controllers — 6

- [AlimentosController.php](../../../Modules/Nutricao/Http/Controllers/AlimentosController.php)
- [DataController.php](../../../Modules/Nutricao/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/Nutricao/Http/Controllers/InstallController.php)
- [PlanoAlimentarController.php](../../../Modules/Nutricao/Http/Controllers/PlanoAlimentarController.php)
- [ProntuarioController.php](../../../Modules/Nutricao/Http/Controllers/ProntuarioController.php)
- [TelenutricaoController.php](../../../Modules/Nutricao/Http/Controllers/TelenutricaoController.php)

## Middleware — 1

- [NutricaoLiberado.php](../../../Modules/Nutricao/Http/Middleware/NutricaoLiberado.php)

## Services — 4

- [CalculoDoPlano.php](../../../Modules/Nutricao/Services/CalculoDoPlano.php)
- [NutricaoAcesso.php](../../../Modules/Nutricao/Services/NutricaoAcesso.php)
- [PrescricaoAssinavel.php](../../../Modules/Nutricao/Services/PrescricaoAssinavel.php)
- [RegistroAssinavel.php](../../../Modules/Nutricao/Services/RegistroAssinavel.php)

## Models / Entities — 6

- [Antropometria.php](../../../Modules/Nutricao/Entities/Antropometria.php)
- [PlanoAlimentar.php](../../../Modules/Nutricao/Entities/PlanoAlimentar.php)
- [PrescricaoSuplemento.php](../../../Modules/Nutricao/Entities/PrescricaoSuplemento.php)
- [Recordatorio.php](../../../Modules/Nutricao/Entities/Recordatorio.php)
- [Registro.php](../../../Modules/Nutricao/Entities/Registro.php)
- [TermoTelenutricao.php](../../../Modules/Nutricao/Entities/TermoTelenutricao.php)

## Providers — 2

- [NutricaoServiceProvider.php](../../../Modules/Nutricao/Providers/NutricaoServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Nutricao/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Nutricao/Routes/web.php)

## Migrations (schema) — 4

- [2026_12_01_000001_create_nutricao_tables.php](../../../Modules/Nutricao/Database/Migrations/2026_12_01_000001_create_nutricao_tables.php)
- [2026_12_08_000001_create_nut_planos_recordatorios.php](../../../Modules/Nutricao/Database/Migrations/2026_12_08_000001_create_nut_planos_recordatorios.php)
- [2026_12_08_000002_create_nut_telenutricao_suplementos.php](../../../Modules/Nutricao/Database/Migrations/2026_12_08_000002_create_nut_telenutricao_suplementos.php)
- [2026_12_24_300020_create_nut_alimentos_table.php](../../../Modules/Nutricao/Database/Migrations/2026_12_24_300020_create_nut_alimentos_table.php)

## Config — 1

- [config.php](../../../Modules/Nutricao/Config/config.php)

## Telas (Inertia/React) — 2

- [Index.tsx](../../../resources/js/Pages/Nutricao/Index.tsx)
- [Prontuario.tsx](../../../resources/js/Pages/Nutricao/Prontuario.tsx)

## Componentes / apoio de tela — 2

- [PlanoAlimentar.tsx](../../../resources/js/Pages/Nutricao/_components/PlanoAlimentar.tsx)
- [Telenutricao.tsx](../../../resources/js/Pages/Nutricao/_components/Telenutricao.tsx)

## Charters (lei da tela) — 2

- [Index.charter.md](../../../resources/js/Pages/Nutricao/Index.charter.md)
- [Prontuario.charter.md](../../../resources/js/Pages/Nutricao/Prontuario.charter.md)

## Casos (contrato UC) — 2

- [Index.casos.md](../../../resources/js/Pages/Nutricao/Index.casos.md)
- [Prontuario.casos.md](../../../resources/js/Pages/Nutricao/Prontuario.casos.md)

## Testes (Pest) — 6

- 5 em [Modules/Nutricao/Tests/Feature/](../../../Modules/Nutricao/Tests/Feature)
- 1 em [Modules/Nutricao/Tests/Support/](../../../Modules/Nutricao/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 5

- [nutricao.php](../../../Modules/Nutricao/Resources/lang/pt-BR/nutricao.php)
- [composer.json](../../../Modules/Nutricao/composer.json)
- [module.json](../../../Modules/Nutricao/module.json)
- [SCOPE.md](../../../memory/requisitos/Nutricao/SCOPE.md)
- [tipos.ts](../../../resources/js/Pages/Nutricao/_components/tipos.ts)
