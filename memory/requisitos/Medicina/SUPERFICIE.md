---
name: "SUPERFÍCIE — Medicina"
description: "Índice GERADO dos artefatos do módulo Medicina reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Medicina
---

# 🗺️ Superfície de código — Medicina

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Medicina --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Medicina/**` + `resources/js/Pages/Medicina/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 59 arquivos em 14 papéis.

## Controllers — 11

- [AlergiasMedicamentosController.php](../../../Modules/Medicina/Http/Controllers/AlergiasMedicamentosController.php)
- [DataController.php](../../../Modules/Medicina/Http/Controllers/DataController.php)
- [DocumentosController.php](../../../Modules/Medicina/Http/Controllers/DocumentosController.php)
- [EscoresController.php](../../../Modules/Medicina/Http/Controllers/EscoresController.php)
- [InstallController.php](../../../Modules/Medicina/Http/Controllers/InstallController.php)
- [MedicinaController.php](../../../Modules/Medicina/Http/Controllers/MedicinaController.php)
- [MedicosController.php](../../../Modules/Medicina/Http/Controllers/MedicosController.php)
- [ProntuarioController.php](../../../Modules/Medicina/Http/Controllers/ProntuarioController.php)
- [PublicacaoController.php](../../../Modules/Medicina/Http/Controllers/PublicacaoController.php)
- [ReceitaController.php](../../../Modules/Medicina/Http/Controllers/ReceitaController.php)
- [VerificacaoController.php](../../../Modules/Medicina/Http/Controllers/VerificacaoController.php)

## Middleware — 1

- [MedicinaLiberado.php](../../../Modules/Medicina/Http/Middleware/MedicinaLiberado.php)

## Services — 9

- [AvaliacaoAcrAssinada.php](../../../Modules/Medicina/Services/AvaliacaoAcrAssinada.php)
- [DocumentoAssinavel.php](../../../Modules/Medicina/Services/DocumentoAssinavel.php)
- [LaudoMedico.php](../../../Modules/Medicina/Services/LaudoMedico.php)
- [MedicinaAcesso.php](../../../Modules/Medicina/Services/MedicinaAcesso.php)
- [PacienteDoPlano.php](../../../Modules/Medicina/Services/PacienteDoPlano.php)
- [Questionarios.php](../../../Modules/Medicina/Services/Questionarios.php)
- [RegistroAssinavel.php](../../../Modules/Medicina/Services/RegistroAssinavel.php)
- [RegistroDeAcessoMedico.php](../../../Modules/Medicina/Services/RegistroDeAcessoMedico.php)
- [SecaoMedicaDoLaudo.php](../../../Modules/Medicina/Services/SecaoMedicaDoLaudo.php)

## Models / Entities — 8

- [Acesso.php](../../../Modules/Medicina/Entities/Acesso.php)
- [Alergia.php](../../../Modules/Medicina/Entities/Alergia.php)
- [Documento.php](../../../Modules/Medicina/Entities/Documento.php)
- [Escore.php](../../../Modules/Medicina/Entities/Escore.php)
- [Medicamento.php](../../../Modules/Medicina/Entities/Medicamento.php)
- [Medico.php](../../../Modules/Medicina/Entities/Medico.php)
- [Registro.php](../../../Modules/Medicina/Entities/Registro.php)
- [SoInclusao.php](../../../Modules/Medicina/Entities/SoInclusao.php)

## Providers — 2

- [MedicinaServiceProvider.php](../../../Modules/Medicina/Providers/MedicinaServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Medicina/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Medicina/Routes/web.php)

## Migrations (schema) — 2

- [2026_12_01_200001_create_medicina_tables.php](../../../Modules/Medicina/Database/Migrations/2026_12_01_200001_create_medicina_tables.php)
- [2026_12_08_200001_create_med_documentos_table.php](../../../Modules/Medicina/Database/Migrations/2026_12_08_200001_create_med_documentos_table.php)

## Config — 1

- [config.php](../../../Modules/Medicina/Config/config.php)

## Telas (Inertia/React) — 2

- [Index.tsx](../../../resources/js/Pages/Medicina/Index.tsx)
- [Prontuario.tsx](../../../resources/js/Pages/Medicina/Prontuario.tsx)

## Componentes / apoio de tela — 2

- [DocumentosMedicos.tsx](../../../resources/js/Pages/Medicina/_components/DocumentosMedicos.tsx)
- [PublicarNaEquipe.tsx](../../../resources/js/Pages/Medicina/_components/PublicarNaEquipe.tsx)

## Charters (lei da tela) — 2

- [Index.charter.md](../../../resources/js/Pages/Medicina/Index.charter.md)
- [Prontuario.charter.md](../../../resources/js/Pages/Medicina/Prontuario.charter.md)

## Casos (contrato UC) — 2

- [Index.casos.md](../../../resources/js/Pages/Medicina/Index.casos.md)
- [Prontuario.casos.md](../../../resources/js/Pages/Medicina/Prontuario.casos.md)

## Testes (Pest) — 9

- 8 em [Modules/Medicina/Tests/Feature/](../../../Modules/Medicina/Tests/Feature)
- 1 em [Modules/Medicina/Tests/Unit/](../../../Modules/Medicina/Tests/Unit)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 7

- [PrescricaoEletronica.php](../../../Modules/Medicina/Contracts/PrescricaoEletronica.php)
- [medicina.php](../../../Modules/Medicina/Resources/lang/pt-BR/medicina.php)
- [composer.json](../../../Modules/Medicina/composer.json)
- [module.json](../../../Modules/Medicina/module.json)
- [SCOPE.md](../../../memory/requisitos/Medicina/SCOPE.md)
- [Index.review.md](../../../resources/js/Pages/Medicina/Index.review.md)
- [tipos.ts](../../../resources/js/Pages/Medicina/_components/tipos.ts)
