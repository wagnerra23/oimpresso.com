---
name: "SUPERFÍCIE — LinhaCuidado"
description: "Índice GERADO dos artefatos do módulo LinhaCuidado reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: LinhaCuidado
---

# 🗺️ Superfície de código — LinhaCuidado

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs LinhaCuidado --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/LinhaCuidado/**` + `resources/js/Pages/LinhaCuidado/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 35 arquivos em 13 papéis.

## Controllers — 5

- [DataController.php](../../../Modules/LinhaCuidado/Http/Controllers/DataController.php)
- [EquipeController.php](../../../Modules/LinhaCuidado/Http/Controllers/EquipeController.php)
- [InstallController.php](../../../Modules/LinhaCuidado/Http/Controllers/InstallController.php)
- [MetasController.php](../../../Modules/LinhaCuidado/Http/Controllers/MetasController.php)
- [PlanosController.php](../../../Modules/LinhaCuidado/Http/Controllers/PlanosController.php)

## Middleware — 1

- [LinhaCuidadoLiberado.php](../../../Modules/LinhaCuidado/Http/Middleware/LinhaCuidadoLiberado.php)

## Services — 4

- [LinhaCuidadoAcesso.php](../../../Modules/LinhaCuidado/Services/LinhaCuidadoAcesso.php)
- [LinhasDeCuidado.php](../../../Modules/LinhaCuidado/Services/LinhasDeCuidado.php)
- [PacientesDaLinha.php](../../../Modules/LinhaCuidado/Services/PacientesDaLinha.php)
- [RegistroDeAcesso.php](../../../Modules/LinhaCuidado/Services/RegistroDeAcesso.php)

## Models / Entities — 5

- [Acesso.php](../../../Modules/LinhaCuidado/Entities/Acesso.php)
- [Linha.php](../../../Modules/LinhaCuidado/Entities/Linha.php)
- [Membro.php](../../../Modules/LinhaCuidado/Entities/Membro.php)
- [Meta.php](../../../Modules/LinhaCuidado/Entities/Meta.php)
- [Plano.php](../../../Modules/LinhaCuidado/Entities/Plano.php)

## Providers — 2

- [LinhaCuidadoServiceProvider.php](../../../Modules/LinhaCuidado/Providers/LinhaCuidadoServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/LinhaCuidado/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/LinhaCuidado/Routes/web.php)

## Migrations (schema) — 1

- [2026_12_01_000001_create_linhacuidado_tables.php](../../../Modules/LinhaCuidado/Database/Migrations/2026_12_01_000001_create_linhacuidado_tables.php)

## Config — 1

- [config.php](../../../Modules/LinhaCuidado/Config/config.php)

## Telas (Inertia/React) — 2

- [Index.tsx](../../../resources/js/Pages/LinhaCuidado/Index.tsx)
- [Plano.tsx](../../../resources/js/Pages/LinhaCuidado/Plano.tsx)

## Charters (lei da tela) — 2

- [Index.charter.md](../../../resources/js/Pages/LinhaCuidado/Index.charter.md)
- [Plano.charter.md](../../../resources/js/Pages/LinhaCuidado/Plano.charter.md)

## Casos (contrato UC) — 2

- [Index.casos.md](../../../resources/js/Pages/LinhaCuidado/Index.casos.md)
- [Plano.casos.md](../../../resources/js/Pages/LinhaCuidado/Plano.casos.md)

## Testes (Pest) — 4

- 4 em [Modules/LinhaCuidado/Tests/Feature/](../../../Modules/LinhaCuidado/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 5

- [linhacuidado.php](../../../Modules/LinhaCuidado/Resources/lang/pt-BR/linhacuidado.php)
- [composer.json](../../../Modules/LinhaCuidado/composer.json)
- [module.json](../../../Modules/LinhaCuidado/module.json)
- [SCOPE.md](../../../memory/requisitos/LinhaCuidado/SCOPE.md)
- [tipos.ts](../../../resources/js/Pages/LinhaCuidado/_components/tipos.ts)
