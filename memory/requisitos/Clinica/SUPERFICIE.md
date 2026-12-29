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

## Controllers

- [AcessoAoEstoqueClinico.php](../../../Modules/Clinica/Http/Controllers/AcessoAoEstoqueClinico.php)
- [CadastroProfissionalController.php](../../../Modules/Clinica/Http/Controllers/CadastroProfissionalController.php)
- [ClinicaController.php](../../../Modules/Clinica/Http/Controllers/ClinicaController.php)
- [ConsultasController.php](../../../Modules/Clinica/Http/Controllers/ConsultasController.php)
- [DataController.php](../../../Modules/Clinica/Http/Controllers/DataController.php)
- [EquipeController.php](../../../Modules/Clinica/Http/Controllers/EquipeController.php)
- [EstoqueClinicoAcoesController.php](../../../Modules/Clinica/Http/Controllers/EstoqueClinicoAcoesController.php)
- [EstoqueClinicoController.php](../../../Modules/Clinica/Http/Controllers/EstoqueClinicoController.php)
- [GestaoAcoesController.php](../../../Modules/Clinica/Http/Controllers/GestaoAcoesController.php)
- [GestaoController.php](../../../Modules/Clinica/Http/Controllers/GestaoController.php)
- [InstallController.php](../../../Modules/Clinica/Http/Controllers/InstallController.php)
- [PacientesController.php](../../../Modules/Clinica/Http/Controllers/PacientesController.php)
- [PlanosController.php](../../../Modules/Clinica/Http/Controllers/PlanosController.php)
- [PlataformaController.php](../../../Modules/Clinica/Http/Controllers/PlataformaController.php)
- [PortasDoPacienteController.php](../../../Modules/Clinica/Http/Controllers/PortasDoPacienteController.php)

## Middleware

- [ClinicaLiberada.php](../../../Modules/Clinica/Http/Middleware/ClinicaLiberada.php)
- [RegistraAcessoAoProntuario.php](../../../Modules/Clinica/Http/Middleware/RegistraAcessoAoProntuario.php)

## Services

- [AgendaDaClinica.php](../../../Modules/Clinica/Services/AgendaDaClinica.php)
- [AgendaDaClinicaNoApp.php](../../../Modules/Clinica/Services/AgendaDaClinicaNoApp.php)
- [Atendimentos.php](../../../Modules/Clinica/Services/Atendimentos.php)
- [BloqueioDeLote.php](../../../Modules/Clinica/Services/BloqueioDeLote.php)
- [CentralDeMarcacao.php](../../../Modules/Clinica/Services/CentralDeMarcacao.php)
- [ClinicaAcesso.php](../../../Modules/Clinica/Services/ClinicaAcesso.php)
- [ConveniosDaClinica.php](../../../Modules/Clinica/Services/ConveniosDaClinica.php)
- [CriarClinica.php](../../../Modules/Clinica/Services/CriarClinica.php)
- [DesfechoDaConsulta.php](../../../Modules/Clinica/Services/DesfechoDaConsulta.php)
- [EsperaDaClinica.php](../../../Modules/Clinica/Services/EsperaDaClinica.php)
- [HorariosDaClinica.php](../../../Modules/Clinica/Services/HorariosDaClinica.php)
- [ImportacaoDePacientes.php](../../../Modules/Clinica/Services/ImportacaoDePacientes.php)
- [IndicacoesDaPlataforma.php](../../../Modules/Clinica/Services/IndicacoesDaPlataforma.php)
- [LancamentosPorLote.php](../../../Modules/Clinica/Services/LancamentosPorLote.php)
- [LivroDeControlados.php](../../../Modules/Clinica/Services/LivroDeControlados.php)
- [LoteTiss.php](../../../Modules/Clinica/Services/LoteTiss.php)
- [MateriaisDaClinica.php](../../../Modules/Clinica/Services/MateriaisDaClinica.php)
- [NiveisDaClinica.php](../../../Modules/Clinica/Services/NiveisDaClinica.php)
- [PacientesDaClinica.php](../../../Modules/Clinica/Services/PacientesDaClinica.php)
- [PacientesNaBusca.php](../../../Modules/Clinica/Services/PacientesNaBusca.php)
- [PainelDaClinica.php](../../../Modules/Clinica/Services/PainelDaClinica.php)
- [PedidosDoTitular.php](../../../Modules/Clinica/Services/PedidosDoTitular.php)
- [RascunhoPorIa.php](../../../Modules/Clinica/Services/RascunhoPorIa.php)
- [RascunhosDeAtendimento.php](../../../Modules/Clinica/Services/RascunhosDeAtendimento.php)
- [RegistroPeloConselho.php](../../../Modules/Clinica/Services/RegistroPeloConselho.php)
- [RepassesDaClinica.php](../../../Modules/Clinica/Services/RepassesDaClinica.php)
- [SatisfacaoDaClinica.php](../../../Modules/Clinica/Services/SatisfacaoDaClinica.php)
- [SeriesDaClinica.php](../../../Modules/Clinica/Services/SeriesDaClinica.php)
- [TeleconsultaDaClinica.php](../../../Modules/Clinica/Services/TeleconsultaDaClinica.php)
- [VacinasDaClinica.php](../../../Modules/Clinica/Services/VacinasDaClinica.php)

## Models / Entities

- [Atendimento.php](../../../Modules/Clinica/Entities/Atendimento.php)
- [Clinica.php](../../../Modules/Clinica/Entities/Clinica.php)
- [Consulta.php](../../../Modules/Clinica/Entities/Consulta.php)
- [Interesse.php](../../../Modules/Clinica/Entities/Interesse.php)
- [Membro.php](../../../Modules/Clinica/Entities/Membro.php)
- [Rascunho.php](../../../Modules/Clinica/Entities/Rascunho.php)

## Providers

- [ClinicaServiceProvider.php](../../../Modules/Clinica/Providers/ClinicaServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Clinica/Providers/RouteServiceProvider.php)

## Rotas

- [web.php](../../../Modules/Clinica/Routes/web.php)

## Migrations (schema)

- [2026_12_03_600001_create_clinica_tables.php](../../../Modules/Clinica/Database/Migrations/2026_12_03_600001_create_clinica_tables.php)
- [2026_12_04_100001_create_clinica_consultas_e_rascunhos.php](../../../Modules/Clinica/Database/Migrations/2026_12_04_100001_create_clinica_consultas_e_rascunhos.php)
- [2026_12_24_300001_create_clinica_gestao_tables.php](../../../Modules/Clinica/Database/Migrations/2026_12_24_300001_create_clinica_gestao_tables.php)
- [2026_12_29_030001_create_clinica_controlados_vacinas_e_lote_recolhido.php](../../../Modules/Clinica/Database/Migrations/2026_12_29_030001_create_clinica_controlados_vacinas_e_lote_recolhido.php)
- [2026_12_29_030002_add_permissoes_de_lote_controlado_e_vacina.php](../../../Modules/Clinica/Database/Migrations/2026_12_29_030002_add_permissoes_de_lote_controlado_e_vacina.php)

## Config

- [config.php](../../../Modules/Clinica/Config/config.php)

## Views (Blade)

- [porta.blade.php](../../../Modules/Clinica/Resources/views/porta.blade.php)

## Telas (Inertia/React)

- [Consultas.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Consultas.tsx)
- [EmBreve.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/EmBreve.tsx)
- [Equipe.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Equipe.tsx)
- [Hoje.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Hoje.tsx)
- [Paciente.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Paciente.tsx)
- [Pacientes.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Pacientes.tsx)
- [Indicacoes.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Plataforma/Indicacoes.tsx)
- [SouProfissional.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/Public/SouProfissional.tsx)

## Componentes / apoio de tela

- [Escolha.tsx](../../../Modules/Clinica/Resources/js/Pages/Clinica/_components/Escolha.tsx)

## Charters (lei da tela)

- [Consultas.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Consultas.charter.md)
- [EmBreve.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/EmBreve.charter.md)
- [Equipe.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Equipe.charter.md)
- [Hoje.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Hoje.charter.md)
- [Paciente.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Paciente.charter.md)
- [Pacientes.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Pacientes.charter.md)
- [Indicacoes.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Plataforma/Indicacoes.charter.md)
- [SouProfissional.charter.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Public/SouProfissional.charter.md)

## Casos (contrato UC)

- [Consultas.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Consultas.casos.md)
- [EmBreve.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/EmBreve.casos.md)
- [Equipe.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Equipe.casos.md)
- [Hoje.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Hoje.casos.md)
- [Paciente.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Paciente.casos.md)
- [Pacientes.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Pacientes.casos.md)
- [Indicacoes.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Plataforma/Indicacoes.casos.md)
- [SouProfissional.casos.md](../../../Modules/Clinica/Resources/js/Pages/Clinica/Public/SouProfissional.casos.md)

## Testes (Pest)

- [Modules/Clinica/Tests/Feature/](../../../Modules/Clinica/Tests/Feature)
- [Modules/Clinica/Tests/Support/](../../../Modules/Clinica/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc)

- [RascunhoDaEvolucaoAgent.php](../../../Modules/Clinica/Ai/Agents/RascunhoDaEvolucaoAgent.php)
- [RegistroProfissional.php](../../../Modules/Clinica/Contracts/RegistroProfissional.php)
- [api.ts](../../../Modules/Clinica/Resources/js/Pages/Clinica/_components/api.ts)
- [celular.ts](../../../Modules/Clinica/Resources/js/Pages/Clinica/_components/celular.ts)
- [ufs.ts](../../../Modules/Clinica/Resources/js/Pages/Clinica/_components/ufs.ts)
- [composer.json](../../../Modules/Clinica/composer.json)
- [module.json](../../../Modules/Clinica/module.json)
- [SCOPE.md](../../../memory/requisitos/Clinica/SCOPE.md)
