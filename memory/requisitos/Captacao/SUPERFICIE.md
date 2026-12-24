---
name: "SUPERFÍCIE — Captacao"
description: "Índice GERADO dos artefatos do módulo Captacao reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Captacao
---

# 🗺️ Superfície de código — Captacao

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Captacao --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Captacao/**` + `resources/js/Pages/Captacao/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 93 arquivos em 16 papéis.

## Controllers — 11

- [AportesController.php](../../../Modules/Captacao/Http/Controllers/AportesController.php)
- [CatalogoDeEditaisController.php](../../../Modules/Captacao/Http/Controllers/CatalogoDeEditaisController.php)
- [DataController.php](../../../Modules/Captacao/Http/Controllers/DataController.php)
- [EmendasController.php](../../../Modules/Captacao/Http/Controllers/EmendasController.php)
- [FontesController.php](../../../Modules/Captacao/Http/Controllers/FontesController.php)
- [GestaoCaptacaoController.php](../../../Modules/Captacao/Http/Controllers/GestaoCaptacaoController.php)
- [GestaoDoProjetoController.php](../../../Modules/Captacao/Http/Controllers/GestaoDoProjetoController.php)
- [InstallController.php](../../../Modules/Captacao/Http/Controllers/InstallController.php)
- [PrestacaoController.php](../../../Modules/Captacao/Http/Controllers/PrestacaoController.php)
- [ProjetosController.php](../../../Modules/Captacao/Http/Controllers/ProjetosController.php)
- [RubricaTecnologiaController.php](../../../Modules/Captacao/Http/Controllers/RubricaTecnologiaController.php)

## Middleware — 1

- [CaptacaoLiberado.php](../../../Modules/Captacao/Http/Middleware/CaptacaoLiberado.php)

## Services — 12

- [CaptacaoAcesso.php](../../../Modules/Captacao/Services/CaptacaoAcesso.php)
- [DeclaracaoArt39.php](../../../Modules/Captacao/Services/DeclaracaoArt39.php)
- [DespesasDoProjeto.php](../../../Modules/Captacao/Services/DespesasDoProjeto.php)
- [ExecucaoDoProjeto.php](../../../Modules/Captacao/Services/ExecucaoDoProjeto.php)
- [GestaoDoProjeto.php](../../../Modules/Captacao/Services/GestaoDoProjeto.php)
- [LeitorDeEditais.php](../../../Modules/Captacao/Services/LeitorDeEditais.php)
- [PrecosDaVivaFibro.php](../../../Modules/Captacao/Services/PrecosDaVivaFibro.php)
- [PrestacaoDeContas.php](../../../Modules/Captacao/Services/PrestacaoDeContas.php)
- [ProjetosParaAssociacao.php](../../../Modules/Captacao/Services/ProjetosParaAssociacao.php)
- [RascunhoDoProjeto.php](../../../Modules/Captacao/Services/RascunhoDoProjeto.php)
- [RelatorioPrestacaoPdf.php](../../../Modules/Captacao/Services/RelatorioPrestacaoPdf.php)
- [RubricaDeTecnologia.php](../../../Modules/Captacao/Services/RubricaDeTecnologia.php)

## Models / Entities — 11

- [Aporte.php](../../../Modules/Captacao/Entities/Aporte.php)
- [Comprovante.php](../../../Modules/Captacao/Entities/Comprovante.php)
- [EditalDoCatalogo.php](../../../Modules/Captacao/Entities/EditalDoCatalogo.php)
- [Emenda.php](../../../Modules/Captacao/Entities/Emenda.php)
- [EmendaPendencia.php](../../../Modules/Captacao/Entities/EmendaPendencia.php)
- [Etapa.php](../../../Modules/Captacao/Entities/Etapa.php)
- [Exigencia.php](../../../Modules/Captacao/Entities/Exigencia.php)
- [Fonte.php](../../../Modules/Captacao/Entities/Fonte.php)
- [PaginaDeEditais.php](../../../Modules/Captacao/Entities/PaginaDeEditais.php)
- [PlanoItem.php](../../../Modules/Captacao/Entities/PlanoItem.php)
- [Projeto.php](../../../Modules/Captacao/Entities/Projeto.php)

## Events / Listeners — 2

- [AporteLancado.php](../../../Modules/Captacao/Events/AporteLancado.php)
- [AporteViraTitulo.php](../../../Modules/Captacao/Listeners/AporteViraTitulo.php)

## Console / Commands — 1

- [LerEditaisCommand.php](../../../Modules/Captacao/Console/LerEditaisCommand.php)

## Providers — 2

- [CaptacaoServiceProvider.php](../../../Modules/Captacao/Providers/CaptacaoServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Captacao/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Captacao/Routes/web.php)

## Migrations (schema) — 8

- [2026_11_14_000001_create_captacao_tables.php](../../../Modules/Captacao/Database/Migrations/2026_11_14_000001_create_captacao_tables.php)
- [2026_12_01_000001_create_captacao_emendas_tables.php](../../../Modules/Captacao/Database/Migrations/2026_12_01_000001_create_captacao_emendas_tables.php)
- [2026_12_01_000002_create_captacao_prestacao_tables.php](../../../Modules/Captacao/Database/Migrations/2026_12_01_000002_create_captacao_prestacao_tables.php)
- [2026_12_02_000001_add_fonte_id_to_captacao_projetos.php](../../../Modules/Captacao/Database/Migrations/2026_12_02_000001_add_fonte_id_to_captacao_projetos.php)
- [2026_12_02_000002_add_mrosc_e_gestao_de_projetos_to_captacao.php](../../../Modules/Captacao/Database/Migrations/2026_12_02_000002_add_mrosc_e_gestao_de_projetos_to_captacao.php)
- [2026_12_03_100001_add_rubrica_tecnologia_to_captacao_plano_itens.php](../../../Modules/Captacao/Database/Migrations/2026_12_03_100001_add_rubrica_tecnologia_to_captacao_plano_itens.php)
- [2026_12_18_000001_create_captacao_editais_tables.php](../../../Modules/Captacao/Database/Migrations/2026_12_18_000001_create_captacao_editais_tables.php)
- [2026_12_24_300150_create_captacao_execucao_tables.php](../../../Modules/Captacao/Database/Migrations/2026_12_24_300150_create_captacao_execucao_tables.php)

## Config — 1

- [config.php](../../../Modules/Captacao/Config/config.php)

## Telas (Inertia/React) — 7

- [Aportes.tsx](../../../Modules/Captacao/Resources/js/Pages/Captacao/Aportes.tsx)
- [Editais.tsx](../../../Modules/Captacao/Resources/js/Pages/Captacao/Editais.tsx)
- [Emendas.tsx](../../../Modules/Captacao/Resources/js/Pages/Captacao/Emendas.tsx)
- [Fontes.tsx](../../../Modules/Captacao/Resources/js/Pages/Captacao/Fontes.tsx)
- [Prestacao.tsx](../../../Modules/Captacao/Resources/js/Pages/Captacao/Prestacao.tsx)
- [Projeto.tsx](../../../Modules/Captacao/Resources/js/Pages/Captacao/Projeto.tsx)
- [Projetos.tsx](../../../Modules/Captacao/Resources/js/Pages/Captacao/Projetos.tsx)

## Componentes / apoio de tela — 2

- [CaptacaoHeader.tsx](../../../Modules/Captacao/Resources/js/Pages/Captacao/_components/CaptacaoHeader.tsx)
- [RubricaTecnologia.tsx](../../../Modules/Captacao/Resources/js/Pages/Captacao/_components/RubricaTecnologia.tsx)

## Charters (lei da tela) — 7

- [Aportes.charter.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Aportes.charter.md)
- [Editais.charter.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Editais.charter.md)
- [Emendas.charter.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Emendas.charter.md)
- [Fontes.charter.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Fontes.charter.md)
- [Prestacao.charter.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Prestacao.charter.md)
- [Projeto.charter.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Projeto.charter.md)
- [Projetos.charter.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Projetos.charter.md)

## Casos (contrato UC) — 7

- [Aportes.casos.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Aportes.casos.md)
- [Editais.casos.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Editais.casos.md)
- [Emendas.casos.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Emendas.casos.md)
- [Fontes.casos.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Fontes.casos.md)
- [Prestacao.casos.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Prestacao.casos.md)
- [Projeto.casos.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Projeto.casos.md)
- [Projetos.casos.md](../../../Modules/Captacao/Resources/js/Pages/Captacao/Projetos.casos.md)

## Testes (Pest) — 11

- 11 em [Modules/Captacao/Tests/Feature/](../../../Modules/Captacao/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 9

- [ExtrairEditaisAgent.php](../../../Modules/Captacao/Ai/Agents/ExtrairEditaisAgent.php)
- [RascunhoDoProjetoAgent.php](../../../Modules/Captacao/Ai/Agents/RascunhoDoProjetoAgent.php)
- [TabelaDePrecosAprovada.php](../../../Modules/Captacao/Contracts/TabelaDePrecosAprovada.php)
- [rotulos.ts](../../../Modules/Captacao/Resources/js/Pages/Captacao/_components/rotulos.ts)
- [trilhaCaptacao.ts](../../../Modules/Captacao/Resources/js/Pages/Captacao/_components/trilhaCaptacao.ts)
- [captacao.php](../../../Modules/Captacao/Resources/lang/pt-BR/captacao.php)
- [composer.json](../../../Modules/Captacao/composer.json)
- [module.json](../../../Modules/Captacao/module.json)
- [SCOPE.md](../../../memory/requisitos/Captacao/SCOPE.md)
