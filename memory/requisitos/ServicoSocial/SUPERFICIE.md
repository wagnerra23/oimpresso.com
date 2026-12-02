---
name: "SUPERFÍCIE — ServicoSocial"
description: "Índice GERADO dos artefatos do módulo ServicoSocial reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: ServicoSocial
---

# 🗺️ Superfície de código — ServicoSocial

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs ServicoSocial --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/ServicoSocial/**` + `resources/js/Pages/ServicoSocial/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 51 arquivos em 14 papéis.

## Controllers — 5

- [CasoController.php](../../../Modules/ServicoSocial/Http/Controllers/CasoController.php)
- [DataController.php](../../../Modules/ServicoSocial/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/ServicoSocial/Http/Controllers/InstallController.php)
- [LaudosController.php](../../../Modules/ServicoSocial/Http/Controllers/LaudosController.php)
- [PerfisController.php](../../../Modules/ServicoSocial/Http/Controllers/PerfisController.php)

## Middleware — 1

- [ServicoSocialLiberado.php](../../../Modules/ServicoSocial/Http/Middleware/ServicoSocialLiberado.php)

## Services — 10

- [AssinaturaIcpBrasil.php](../../../Modules/ServicoSocial/Services/AssinaturaIcpBrasil.php)
- [Auditar.php](../../../Modules/ServicoSocial/Services/Auditar.php)
- [CompartimentoSigiloso.php](../../../Modules/ServicoSocial/Services/CompartimentoSigiloso.php)
- [DocumentosSociais.php](../../../Modules/ServicoSocial/Services/DocumentosSociais.php)
- [FonteFisio.php](../../../Modules/ServicoSocial/Services/Fontes/FonteFisio.php)
- [FonteTerapiaOcupacional.php](../../../Modules/ServicoSocial/Services/Fontes/FonteTerapiaOcupacional.php)
- [FontesDaSecao.php](../../../Modules/ServicoSocial/Services/FontesDaSecao.php)
- [LaudoAssinavel.php](../../../Modules/ServicoSocial/Services/LaudoAssinavel.php)
- [LaudoConjunto.php](../../../Modules/ServicoSocial/Services/LaudoConjunto.php)
- [ServicoSocialAcesso.php](../../../Modules/ServicoSocial/Services/ServicoSocialAcesso.php)

## Models / Entities — 9

- [Assinatura.php](../../../Modules/ServicoSocial/Entities/Assinatura.php)
- [Auditoria.php](../../../Modules/ServicoSocial/Entities/Auditoria.php)
- [SoInclusao.php](../../../Modules/ServicoSocial/Entities/Concerns/SoInclusao.php)
- [Documento.php](../../../Modules/ServicoSocial/Entities/Documento.php)
- [Laudo.php](../../../Modules/ServicoSocial/Entities/Laudo.php)
- [Perfil.php](../../../Modules/ServicoSocial/Entities/Perfil.php)
- [Secao.php](../../../Modules/ServicoSocial/Entities/Secao.php)
- [Sigiloso.php](../../../Modules/ServicoSocial/Entities/Sigiloso.php)
- [Transferencia.php](../../../Modules/ServicoSocial/Entities/Transferencia.php)

## Providers — 2

- [RouteServiceProvider.php](../../../Modules/ServicoSocial/Providers/RouteServiceProvider.php)
- [ServicoSocialServiceProvider.php](../../../Modules/ServicoSocial/Providers/ServicoSocialServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/ServicoSocial/Routes/web.php)

## Migrations (schema) — 1

- [2026_12_01_000100_create_servicosocial_tables.php](../../../Modules/ServicoSocial/Database/Migrations/2026_12_01_000100_create_servicosocial_tables.php)

## Config — 1

- [config.php](../../../Modules/ServicoSocial/Config/config.php)

## Telas (Inertia/React) — 3

- [Caso.tsx](../../../resources/js/Pages/ServicoSocial/Caso.tsx)
- [Index.tsx](../../../resources/js/Pages/ServicoSocial/Index.tsx)
- [Laudo.tsx](../../../resources/js/Pages/ServicoSocial/Laudo.tsx)

## Componentes / apoio de tela — 1

- [AssinarIcp.tsx](../../../resources/js/Pages/ServicoSocial/_components/AssinarIcp.tsx)

## Charters (lei da tela) — 3

- [Caso.charter.md](../../../resources/js/Pages/ServicoSocial/Caso.charter.md)
- [Index.charter.md](../../../resources/js/Pages/ServicoSocial/Index.charter.md)
- [Laudo.charter.md](../../../resources/js/Pages/ServicoSocial/Laudo.charter.md)

## Casos (contrato UC) — 3

- [Caso.casos.md](../../../resources/js/Pages/ServicoSocial/Caso.casos.md)
- [Index.casos.md](../../../resources/js/Pages/ServicoSocial/Index.casos.md)
- [Laudo.casos.md](../../../resources/js/Pages/ServicoSocial/Laudo.casos.md)

## Testes (Pest) — 5

- 4 em [Modules/ServicoSocial/Tests/Feature/](../../../Modules/ServicoSocial/Tests/Feature)
- 1 em [Modules/ServicoSocial/Tests/Support/](../../../Modules/ServicoSocial/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 6

- [FonteDaSecao.php](../../../Modules/ServicoSocial/Contracts/FonteDaSecao.php)
- [servicosocial.php](../../../Modules/ServicoSocial/Resources/lang/pt-BR/servicosocial.php)
- [composer.json](../../../Modules/ServicoSocial/composer.json)
- [module.json](../../../Modules/ServicoSocial/module.json)
- [SCOPE.md](../../../memory/requisitos/ServicoSocial/SCOPE.md)
- [tipos.ts](../../../resources/js/Pages/ServicoSocial/_components/tipos.ts)
