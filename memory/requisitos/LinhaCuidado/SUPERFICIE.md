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

**Total mapeado:** 105 arquivos em 14 papéis.

## Controllers — 13

- [AssinaturasController.php](../../../Modules/LinhaCuidado/Http/Controllers/AssinaturasController.php)
- [DataController.php](../../../Modules/LinhaCuidado/Http/Controllers/DataController.php)
- [DossieController.php](../../../Modules/LinhaCuidado/Http/Controllers/DossieController.php)
- [EmpresasDoProfissionalController.php](../../../Modules/LinhaCuidado/Http/Controllers/EmpresasDoProfissionalController.php)
- [EquipeController.php](../../../Modules/LinhaCuidado/Http/Controllers/EquipeController.php)
- [EvolucoesController.php](../../../Modules/LinhaCuidado/Http/Controllers/EvolucoesController.php)
- [InstallController.php](../../../Modules/LinhaCuidado/Http/Controllers/InstallController.php)
- [MetasController.php](../../../Modules/LinhaCuidado/Http/Controllers/MetasController.php)
- [MuralController.php](../../../Modules/LinhaCuidado/Http/Controllers/MuralController.php)
- [PlanosController.php](../../../Modules/LinhaCuidado/Http/Controllers/PlanosController.php)
- [ProfissionaisController.php](../../../Modules/LinhaCuidado/Http/Controllers/ProfissionaisController.php)
- [RespostasController.php](../../../Modules/LinhaCuidado/Http/Controllers/RespostasController.php)
- [TrilhaController.php](../../../Modules/LinhaCuidado/Http/Controllers/TrilhaController.php)

## Middleware — 2

- [LinhaCuidadoLiberado.php](../../../Modules/LinhaCuidado/Http/Middleware/LinhaCuidadoLiberado.php)
- [VinculoDoProfissionalVigente.php](../../../Modules/LinhaCuidado/Http/Middleware/VinculoDoProfissionalVigente.php)

## Services — 22

- [AlcanceDaLinha.php](../../../Modules/LinhaCuidado/Services/AlcanceDaLinha.php)
- [AlvosAssinaveis.php](../../../Modules/LinhaCuidado/Services/Assinatura/AlvosAssinaveis.php)
- [AssinaturaDeDocumento.php](../../../Modules/LinhaCuidado/Services/Assinatura/AssinaturaDeDocumento.php)
- [DocumentoClinico.php](../../../Modules/LinhaCuidado/Services/Assinatura/DocumentoClinico.php)
- [AssinadorDeTeste.php](../../../Modules/LinhaCuidado/Services/Assinatura/Drivers/AssinadorDeTeste.php)
- [CmsDestacadoIcpBrasil.php](../../../Modules/LinhaCuidado/Services/Assinatura/Drivers/CmsDestacadoIcpBrasil.php)
- [NuvemSemFornecedor.php](../../../Modules/LinhaCuidado/Services/Assinatura/Drivers/NuvemSemFornecedor.php)
- [SecoesDoDossie.php](../../../Modules/LinhaCuidado/Services/Dossie/SecoesDoDossie.php)
- [DossieDoPaciente.php](../../../Modules/LinhaCuidado/Services/DossieDoPaciente.php)
- [Fiqr.php](../../../Modules/LinhaCuidado/Services/Escalas/Fiqr.php)
- [PublicacaoNaLinha.php](../../../Modules/LinhaCuidado/Services/Evolucao/PublicacaoNaLinha.php)
- [PublicacaoRecusada.php](../../../Modules/LinhaCuidado/Services/Evolucao/PublicacaoRecusada.php)
- [InstrumentosComuns.php](../../../Modules/LinhaCuidado/Services/Instrumentos/InstrumentosComuns.php)
- [LinhaCuidadoAcesso.php](../../../Modules/LinhaCuidado/Services/LinhaCuidadoAcesso.php)
- [LinhasDeCuidado.php](../../../Modules/LinhaCuidado/Services/LinhasDeCuidado.php)
- [PacientesDaLinha.php](../../../Modules/LinhaCuidado/Services/PacientesDaLinha.php)
- [ConferenciaDoConselho.php](../../../Modules/LinhaCuidado/Services/Profissional/ConferenciaDoConselho.php)
- [ConsultaDeTeste.php](../../../Modules/LinhaCuidado/Services/Profissional/Conselho/ConsultaDeTeste.php)
- [ConsultaManual.php](../../../Modules/LinhaCuidado/Services/Profissional/Conselho/ConsultaManual.php)
- [EmpresasDoProfissional.php](../../../Modules/LinhaCuidado/Services/Profissional/EmpresasDoProfissional.php)
- [VinculosDoProfissional.php](../../../Modules/LinhaCuidado/Services/Profissional/VinculosDoProfissional.php)
- [RegistroDeAcesso.php](../../../Modules/LinhaCuidado/Services/RegistroDeAcesso.php)

## Models / Entities — 13

- [Acesso.php](../../../Modules/LinhaCuidado/Entities/Acesso.php)
- [AssinaturaDocumento.php](../../../Modules/LinhaCuidado/Entities/AssinaturaDocumento.php)
- [Consentimento.php](../../../Modules/LinhaCuidado/Entities/Consentimento.php)
- [Evolucao.php](../../../Modules/LinhaCuidado/Entities/Evolucao.php)
- [LicaoConcluida.php](../../../Modules/LinhaCuidado/Entities/LicaoConcluida.php)
- [Linha.php](../../../Modules/LinhaCuidado/Entities/Linha.php)
- [Membro.php](../../../Modules/LinhaCuidado/Entities/Membro.php)
- [MensagemDoMural.php](../../../Modules/LinhaCuidado/Entities/MensagemDoMural.php)
- [Meta.php](../../../Modules/LinhaCuidado/Entities/Meta.php)
- [Plano.php](../../../Modules/LinhaCuidado/Entities/Plano.php)
- [RegistroConselho.php](../../../Modules/LinhaCuidado/Entities/RegistroConselho.php)
- [Resposta.php](../../../Modules/LinhaCuidado/Entities/Resposta.php)
- [VinculoProfissional.php](../../../Modules/LinhaCuidado/Entities/VinculoProfissional.php)

## Providers — 2

- [LinhaCuidadoServiceProvider.php](../../../Modules/LinhaCuidado/Providers/LinhaCuidadoServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/LinhaCuidado/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/LinhaCuidado/Routes/web.php)

## Migrations (schema) — 6

- [2026_12_01_000001_create_linhacuidado_tables.php](../../../Modules/LinhaCuidado/Database/Migrations/2026_12_01_000001_create_linhacuidado_tables.php)
- [2026_12_03_000001_create_lc_profissionais_tables.php](../../../Modules/LinhaCuidado/Database/Migrations/2026_12_03_000001_create_lc_profissionais_tables.php)
- [2026_12_08_000001_create_lc_respostas_table.php](../../../Modules/LinhaCuidado/Database/Migrations/2026_12_08_000001_create_lc_respostas_table.php)
- [2026_12_08_000002_create_lc_evolucoes_consentimentos_tables.php](../../../Modules/LinhaCuidado/Database/Migrations/2026_12_08_000002_create_lc_evolucoes_consentimentos_tables.php)
- [2026_12_08_000003_create_lc_mural_table.php](../../../Modules/LinhaCuidado/Database/Migrations/2026_12_08_000003_create_lc_mural_table.php)
- [2026_12_08_000004_create_lc_trilha_table.php](../../../Modules/LinhaCuidado/Database/Migrations/2026_12_08_000004_create_lc_trilha_table.php)

## Config — 1

- [config.php](../../../Modules/LinhaCuidado/Config/config.php)

## Telas (Inertia/React) — 4

- [Dossie.tsx](../../../resources/js/Pages/LinhaCuidado/Dossie.tsx)
- [Index.tsx](../../../resources/js/Pages/LinhaCuidado/Index.tsx)
- [Plano.tsx](../../../resources/js/Pages/LinhaCuidado/Plano.tsx)
- [Profissionais.tsx](../../../resources/js/Pages/LinhaCuidado/Profissionais.tsx)

## Componentes / apoio de tela — 5

- [Compartilhar.tsx](../../../resources/js/Pages/LinhaCuidado/_components/Compartilhar.tsx)
- [GraficoEvolucao.tsx](../../../resources/js/Pages/LinhaCuidado/_components/GraficoEvolucao.tsx)
- [Instrumentos.tsx](../../../resources/js/Pages/LinhaCuidado/_components/Instrumentos.tsx)
- [Mural.tsx](../../../resources/js/Pages/LinhaCuidado/_components/Mural.tsx)
- [Trilha.tsx](../../../resources/js/Pages/LinhaCuidado/_components/Trilha.tsx)

## Charters (lei da tela) — 4

- [Dossie.charter.md](../../../resources/js/Pages/LinhaCuidado/Dossie.charter.md)
- [Index.charter.md](../../../resources/js/Pages/LinhaCuidado/Index.charter.md)
- [Plano.charter.md](../../../resources/js/Pages/LinhaCuidado/Plano.charter.md)
- [Profissionais.charter.md](../../../resources/js/Pages/LinhaCuidado/Profissionais.charter.md)

## Casos (contrato UC) — 4

- [Dossie.casos.md](../../../resources/js/Pages/LinhaCuidado/Dossie.casos.md)
- [Index.casos.md](../../../resources/js/Pages/LinhaCuidado/Index.casos.md)
- [Plano.casos.md](../../../resources/js/Pages/LinhaCuidado/Plano.casos.md)
- [Profissionais.casos.md](../../../resources/js/Pages/LinhaCuidado/Profissionais.casos.md)

## Testes (Pest) — 17

- 15 em [Modules/LinhaCuidado/Tests/Feature/](../../../Modules/LinhaCuidado/Tests/Feature)
- 1 em [Modules/LinhaCuidado/Tests/Support/](../../../Modules/LinhaCuidado/Tests/Support)
- 1 em [Modules/LinhaCuidado/Tests/Unit/](../../../Modules/LinhaCuidado/Tests/Unit)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 11

- [AssinadorIcpBrasil.php](../../../Modules/LinhaCuidado/Contracts/AssinadorIcpBrasil.php)
- [ConsultaDoConselho.php](../../../Modules/LinhaCuidado/Contracts/ConsultaDoConselho.php)
- [DocumentoAssinavel.php](../../../Modules/LinhaCuidado/Contracts/DocumentoAssinavel.php)
- [SecaoDoDossie.php](../../../Modules/LinhaCuidado/Contracts/SecaoDoDossie.php)
- [linhacuidado.php](../../../Modules/LinhaCuidado/Resources/lang/pt-BR/linhacuidado.php)
- [composer.json](../../../Modules/LinhaCuidado/composer.json)
- [module.json](../../../Modules/LinhaCuidado/module.json)
- [SCOPE.md](../../../memory/requisitos/LinhaCuidado/SCOPE.md)
- [Index.review.md](../../../resources/js/Pages/LinhaCuidado/Index.review.md)
- [dossie.ts](../../../resources/js/Pages/LinhaCuidado/_components/dossie.ts)
- [tipos.ts](../../../resources/js/Pages/LinhaCuidado/_components/tipos.ts)
