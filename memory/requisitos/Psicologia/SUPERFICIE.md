---
name: "SUPERFÍCIE — Psicologia"
description: "Índice GERADO dos artefatos do módulo Psicologia reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Psicologia
---

# 🗺️ Superfície de código — Psicologia

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Psicologia --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Psicologia/**` + `resources/js/Pages/Psicologia/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 51 arquivos em 14 papéis.

## Controllers — 11

- [AutorizacoesController.php](../../../Modules/Psicologia/Http/Controllers/AutorizacoesController.php)
- [CasoDoPsicologo.php](../../../Modules/Psicologia/Http/Controllers/Concerns/CasoDoPsicologo.php)
- [DataController.php](../../../Modules/Psicologia/Http/Controllers/DataController.php)
- [DocumentosController.php](../../../Modules/Psicologia/Http/Controllers/DocumentosController.php)
- [EscalasController.php](../../../Modules/Psicologia/Http/Controllers/EscalasController.php)
- [EvolucoesController.php](../../../Modules/Psicologia/Http/Controllers/EvolucoesController.php)
- [ExportacaoController.php](../../../Modules/Psicologia/Http/Controllers/ExportacaoController.php)
- [InstallController.php](../../../Modules/Psicologia/Http/Controllers/InstallController.php)
- [PacienteController.php](../../../Modules/Psicologia/Http/Controllers/PacienteController.php)
- [PainelController.php](../../../Modules/Psicologia/Http/Controllers/PainelController.php)
- [RegistrosController.php](../../../Modules/Psicologia/Http/Controllers/RegistrosController.php)

## Middleware — 1

- [PsicologiaLiberado.php](../../../Modules/Psicologia/Http/Middleware/PsicologiaLiberado.php)

## Services — 5

- [CofreDaEmpresa.php](../../../Modules/Psicologia/Services/CofreDaEmpresa.php)
- [DocumentoPsicologicoAssinavel.php](../../../Modules/Psicologia/Services/DocumentoPsicologicoAssinavel.php)
- [PacientesDoPsicologo.php](../../../Modules/Psicologia/Services/PacientesDoPsicologo.php)
- [PsicologiaAcesso.php](../../../Modules/Psicologia/Services/PsicologiaAcesso.php)
- [RegistroDeAcesso.php](../../../Modules/Psicologia/Services/RegistroDeAcesso.php)

## Models / Entities — 7

- [Acesso.php](../../../Modules/Psicologia/Entities/Acesso.php)
- [Autorizacao.php](../../../Modules/Psicologia/Entities/Autorizacao.php)
- [Documento.php](../../../Modules/Psicologia/Entities/Documento.php)
- [Escala.php](../../../Modules/Psicologia/Entities/Escala.php)
- [Evolucao.php](../../../Modules/Psicologia/Entities/Evolucao.php)
- [Psicologo.php](../../../Modules/Psicologia/Entities/Psicologo.php)
- [Registro.php](../../../Modules/Psicologia/Entities/Registro.php)

## Providers — 2

- [PsicologiaServiceProvider.php](../../../Modules/Psicologia/Providers/PsicologiaServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Psicologia/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Psicologia/Routes/web.php)

## Migrations (schema) — 3

- [2026_12_01_000010_create_psicologia_tables.php](../../../Modules/Psicologia/Database/Migrations/2026_12_01_000010_create_psicologia_tables.php)
- [2026_12_08_000010_create_psi_escalas_table.php](../../../Modules/Psicologia/Database/Migrations/2026_12_08_000010_create_psi_escalas_table.php)
- [2026_12_08_000020_create_psi_documentos_table.php](../../../Modules/Psicologia/Database/Migrations/2026_12_08_000020_create_psi_documentos_table.php)

## Config — 1

- [config.php](../../../Modules/Psicologia/Config/config.php)

## Telas (Inertia/React) — 2

- [Index.tsx](../../../resources/js/Pages/Psicologia/Index.tsx)
- [Paciente.tsx](../../../resources/js/Pages/Psicologia/Paciente.tsx)

## Componentes / apoio de tela — 2

- [Documentos.tsx](../../../resources/js/Pages/Psicologia/_components/Documentos.tsx)
- [Escalas.tsx](../../../resources/js/Pages/Psicologia/_components/Escalas.tsx)

## Charters (lei da tela) — 2

- [Index.charter.md](../../../resources/js/Pages/Psicologia/Index.charter.md)
- [Paciente.charter.md](../../../resources/js/Pages/Psicologia/Paciente.charter.md)

## Casos (contrato UC) — 2

- [Index.casos.md](../../../resources/js/Pages/Psicologia/Index.casos.md)
- [Paciente.casos.md](../../../resources/js/Pages/Psicologia/Paciente.casos.md)

## Testes (Pest) — 5

- 4 em [Modules/Psicologia/Tests/Feature/](../../../Modules/Psicologia/Tests/Feature)
- 1 em [Modules/Psicologia/Tests/Support/](../../../Modules/Psicologia/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 7

- [CifradoPorEmpresa.php](../../../Modules/Psicologia/Casts/CifradoPorEmpresa.php)
- [psicologia.php](../../../Modules/Psicologia/Resources/lang/pt-BR/psicologia.php)
- [composer.json](../../../Modules/Psicologia/composer.json)
- [module.json](../../../Modules/Psicologia/module.json)
- [SCOPE.md](../../../memory/requisitos/Psicologia/SCOPE.md)
- [Index.review.md](../../../resources/js/Pages/Psicologia/Index.review.md)
- [tipos.ts](../../../resources/js/Pages/Psicologia/_components/tipos.ts)
