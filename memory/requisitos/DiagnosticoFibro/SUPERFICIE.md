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

**Total mapeado:** 65 arquivos em 13 papéis.

## Controllers — 6

- [ConfirmacaoController.php](../../../Modules/DiagnosticoFibro/Http/Controllers/ConfirmacaoController.php)
- [DataController.php](../../../Modules/DiagnosticoFibro/Http/Controllers/DataController.php)
- [FichaTecnicaController.php](../../../Modules/DiagnosticoFibro/Http/Controllers/FichaTecnicaController.php)
- [InstallController.php](../../../Modules/DiagnosticoFibro/Http/Controllers/InstallController.php)
- [MedicoController.php](../../../Modules/DiagnosticoFibro/Http/Controllers/MedicoController.php)
- [PainelController.php](../../../Modules/DiagnosticoFibro/Http/Controllers/PainelController.php)

## Middleware — 2

- [DfibLiberado.php](../../../Modules/DiagnosticoFibro/Http/Middleware/DfibLiberado.php)
- [DfibMedico.php](../../../Modules/DiagnosticoFibro/Http/Middleware/DfibMedico.php)

## Services — 7

- [CrmDeclaradoManual.php](../../../Modules/DiagnosticoFibro/Services/Crm/CrmDeclaradoManual.php)
- [VerificaCrm.php](../../../Modules/DiagnosticoFibro/Services/Crm/VerificaCrm.php)
- [DfibAssinatura.php](../../../Modules/DiagnosticoFibro/Services/DfibAssinatura.php)
- [DfibAvaliacaoParaLaudo.php](../../../Modules/DiagnosticoFibro/Services/DfibAvaliacaoParaLaudo.php)
- [DfibConfirmacao.php](../../../Modules/DiagnosticoFibro/Services/DfibConfirmacao.php)
- [DfibFichaTecnica.php](../../../Modules/DiagnosticoFibro/Services/DfibFichaTecnica.php)
- [DfibModos.php](../../../Modules/DiagnosticoFibro/Services/DfibModos.php)

## Models / Entities — 7

- [Assinatura.php](../../../Modules/DiagnosticoFibro/Entities/Assinatura.php)
- [Avaliacao.php](../../../Modules/DiagnosticoFibro/Entities/Avaliacao.php)
- [CrmDeclaracao.php](../../../Modules/DiagnosticoFibro/Entities/CrmDeclaracao.php)
- [Encerramento.php](../../../Modules/DiagnosticoFibro/Entities/Encerramento.php)
- [ModoTroca.php](../../../Modules/DiagnosticoFibro/Entities/ModoTroca.php)
- [Registro.php](../../../Modules/DiagnosticoFibro/Entities/Registro.php)
- [SoInclusao.php](../../../Modules/DiagnosticoFibro/Entities/SoInclusao.php)

## Providers — 2

- [DiagnosticoFibroServiceProvider.php](../../../Modules/DiagnosticoFibro/Providers/DiagnosticoFibroServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/DiagnosticoFibro/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/DiagnosticoFibro/Routes/web.php)

## Migrations (schema) — 4

- [2026_11_28_000001_create_dfib_modo_trocas.php](../../../Modules/DiagnosticoFibro/Database/Migrations/2026_11_28_000001_create_dfib_modo_trocas.php)
- [2026_11_28_000002_create_dfib_avaliacoes_e_registros.php](../../../Modules/DiagnosticoFibro/Database/Migrations/2026_11_28_000002_create_dfib_avaliacoes_e_registros.php)
- [2026_11_29_000003_create_dfib_crm_declaracoes_e_encerramentos.php](../../../Modules/DiagnosticoFibro/Database/Migrations/2026_11_29_000003_create_dfib_crm_declaracoes_e_encerramentos.php)
- [2026_11_29_300001_create_dfib_assinaturas.php](../../../Modules/DiagnosticoFibro/Database/Migrations/2026_11_29_300001_create_dfib_assinaturas.php)

## Config — 1

- [config.php](../../../Modules/DiagnosticoFibro/Config/config.php)

## Telas (Inertia/React) — 1

- [Confirmacao.tsx](../../../Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.tsx)

## Charters (lei da tela) — 1

- [Confirmacao.charter.md](../../../Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.charter.md)

## Casos (contrato UC) — 1

- [Confirmacao.casos.md](../../../Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.casos.md)

## Testes (Pest) — 19

- 10 em [Modules/DiagnosticoFibro/Tests/Feature/](../../../Modules/DiagnosticoFibro/Tests/Feature)
- 1 em [Modules/DiagnosticoFibro/Tests/Support/](../../../Modules/DiagnosticoFibro/Tests/Support)
- 8 em [Modules/DiagnosticoFibro/Tests/Unit/](../../../Modules/DiagnosticoFibro/Tests/Unit)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 13

- [AreasAcr2016.php](../../../Modules/DiagnosticoFibro/Core/AreasAcr2016.php)
- [CASOS-REFERENCIA.sha256](../../../Modules/DiagnosticoFibro/Core/CASOS-REFERENCIA.sha256)
- [CalculoAcr2016.php](../../../Modules/DiagnosticoFibro/Core/CalculoAcr2016.php)
- [EntradaInvalida.php](../../../Modules/DiagnosticoFibro/Core/EntradaInvalida.php)
- [ResultadoAcr2016.php](../../../Modules/DiagnosticoFibro/Core/ResultadoAcr2016.php)
- [VersaoNucleo.php](../../../Modules/DiagnosticoFibro/Core/VersaoNucleo.php)
- [ConfirmacaoItens.tsx](../../../Modules/DiagnosticoFibro/Resources/js/Regulado/ConfirmacaoItens.tsx)
- [DEPENDENCIAS-CONGELADAS.txt](../../../Modules/DiagnosticoFibro/Resources/js/Regulado/DEPENDENCIAS-CONGELADAS.txt)
- [limites-criterio.json](../../../Modules/DiagnosticoFibro/Resources/js/Regulado/limites-criterio.json)
- [diagnosticofibro.php](../../../Modules/DiagnosticoFibro/Resources/lang/pt-BR/diagnosticofibro.php)
- [composer.json](../../../Modules/DiagnosticoFibro/composer.json)
- [module.json](../../../Modules/DiagnosticoFibro/module.json)
- [SCOPE.md](../../../memory/requisitos/DiagnosticoFibro/SCOPE.md)
