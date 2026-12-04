---
name: "SUPERFÍCIE — Clinica"
description: "Índice GERADO dos artefatos do módulo Clinica reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Clinica
---

# 🗺️ Superfície de código — Clinica

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Clinica --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Clinica/**` + `resources/js/Pages/Clinica/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 71 arquivos em 14 papéis.

## Controllers — 9

- [CadastroProfissionalController.php](../../../Modules/Clinica/Http/Controllers/CadastroProfissionalController.php)
- [ClinicaController.php](../../../Modules/Clinica/Http/Controllers/ClinicaController.php)
- [ConsultasController.php](../../../Modules/Clinica/Http/Controllers/ConsultasController.php)
- [DataController.php](../../../Modules/Clinica/Http/Controllers/DataController.php)
- [EquipeController.php](../../../Modules/Clinica/Http/Controllers/EquipeController.php)
- [InstallController.php](../../../Modules/Clinica/Http/Controllers/InstallController.php)
- [PacientesController.php](../../../Modules/Clinica/Http/Controllers/PacientesController.php)
- [PlanosController.php](../../../Modules/Clinica/Http/Controllers/PlanosController.php)
- [PlataformaController.php](../../../Modules/Clinica/Http/Controllers/PlataformaController.php)

## Middleware — 1

- [ClinicaLiberada.php](../../../Modules/Clinica/Http/Middleware/ClinicaLiberada.php)

## Services — 11

- [AgendaDaClinica.php](../../../Modules/Clinica/Services/AgendaDaClinica.php)
- [AgendaDaClinicaNoApp.php](../../../Modules/Clinica/Services/AgendaDaClinicaNoApp.php)
- [Atendimentos.php](../../../Modules/Clinica/Services/Atendimentos.php)
- [ClinicaAcesso.php](../../../Modules/Clinica/Services/ClinicaAcesso.php)
- [CriarClinica.php](../../../Modules/Clinica/Services/CriarClinica.php)
- [IndicacoesDaPlataforma.php](../../../Modules/Clinica/Services/IndicacoesDaPlataforma.php)
- [NiveisDaClinica.php](../../../Modules/Clinica/Services/NiveisDaClinica.php)
- [PacientesDaClinica.php](../../../Modules/Clinica/Services/PacientesDaClinica.php)
- [PacientesNaBusca.php](../../../Modules/Clinica/Services/PacientesNaBusca.php)
- [RascunhosDeAtendimento.php](../../../Modules/Clinica/Services/RascunhosDeAtendimento.php)
- [RegistroPeloConselho.php](../../../Modules/Clinica/Services/RegistroPeloConselho.php)

## Models / Entities — 6

- [Atendimento.php](../../../Modules/Clinica/Entities/Atendimento.php)
- [Clinica.php](../../../Modules/Clinica/Entities/Clinica.php)
- [Consulta.php](../../../Modules/Clinica/Entities/Consulta.php)
- [Interesse.php](../../../Modules/Clinica/Entities/Interesse.php)
- [Membro.php](../../../Modules/Clinica/Entities/Membro.php)
- [Rascunho.php](../../../Modules/Clinica/Entities/Rascunho.php)

## Providers — 2

- [ClinicaServiceProvider.php](../../../Modules/Clinica/Providers/ClinicaServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Clinica/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Clinica/Routes/web.php)

## Migrations (schema) — 2

- [2026_12_03_600001_create_clinica_tables.php](../../../Modules/Clinica/Database/Migrations/2026_12_03_600001_create_clinica_tables.php)
- [2026_12_04_100001_create_clinica_consultas_e_rascunhos.php](../../../Modules/Clinica/Database/Migrations/2026_12_04_100001_create_clinica_consultas_e_rascunhos.php)

## Config — 1

- [config.php](../../../Modules/Clinica/Config/config.php)

## Telas (Inertia/React) — 8

- [Consultas.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Consultas.tsx)
- [EmBreve.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/EmBreve.tsx)
- [Equipe.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Equipe.tsx)
- [Hoje.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Hoje.tsx)
- [Paciente.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Paciente.tsx)
- [Pacientes.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Pacientes.tsx)
- [Indicacoes.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Plataforma/Indicacoes.tsx)
- [SouProfissional.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Public/SouProfissional.tsx)

## Componentes / apoio de tela — 1

- [Escolha.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/_components/Escolha.tsx)

## Charters (lei da tela) — 8

- [Consultas.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Consultas.charter.md)
- [EmBreve.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/EmBreve.charter.md)
- [Equipe.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Equipe.charter.md)
- [Hoje.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Hoje.charter.md)
- [Paciente.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Paciente.charter.md)
- [Pacientes.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Pacientes.charter.md)
- [Indicacoes.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Plataforma/Indicacoes.charter.md)
- [SouProfissional.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Public/SouProfissional.charter.md)

## Casos (contrato UC) — 8

- [Consultas.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Consultas.casos.md)
- [EmBreve.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/EmBreve.casos.md)
- [Equipe.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Equipe.casos.md)
- [Hoje.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Hoje.casos.md)
- [Paciente.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Paciente.casos.md)
- [Pacientes.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Pacientes.casos.md)
- [Indicacoes.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Plataforma/Indicacoes.casos.md)
- [SouProfissional.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Public/SouProfissional.casos.md)

## Testes (Pest) — 7

- 6 em [Modules/Clinica/Tests/Feature/](../../../Modules/Clinica/Tests/Feature)
- 1 em [Modules/Clinica/Tests/Support/](../../../Modules/Clinica/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 6

- [RegistroProfissional.php](../../../Modules/Clinica/Contracts/RegistroProfissional.php)
- [api.ts](../../../Modules/Clinica/Resources/js/Pages/Clinica/_components/api.ts)
- [celular.ts](../../../Modules/Clinica/Resources/js/Pages/Clinica/_components/celular.ts)
- [composer.json](../../../Modules/Clinica/composer.json)
- [module.json](../../../Modules/Clinica/module.json)
- [SCOPE.md](../../../memory/requisitos/Clinica/SCOPE.md)
