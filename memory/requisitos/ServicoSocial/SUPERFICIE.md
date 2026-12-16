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

**Total mapeado:** 75 arquivos em 15 papéis.

## Controllers — 6

- [CasoController.php](../../../Modules/ServicoSocial/Http/Controllers/CasoController.php)
- [DataController.php](../../../Modules/ServicoSocial/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/ServicoSocial/Http/Controllers/InstallController.php)
- [LaudosController.php](../../../Modules/ServicoSocial/Http/Controllers/LaudosController.php)
- [PerfisController.php](../../../Modules/ServicoSocial/Http/Controllers/PerfisController.php)
- [RascunhoJanaController.php](../../../Modules/ServicoSocial/Http/Controllers/RascunhoJanaController.php)

## Middleware — 1

- [ServicoSocialLiberado.php](../../../Modules/ServicoSocial/Http/Middleware/ServicoSocialLiberado.php)

## Services — 15

- [AssinaturaIcpBrasil.php](../../../Modules/ServicoSocial/Services/AssinaturaIcpBrasil.php)
- [Auditar.php](../../../Modules/ServicoSocial/Services/Auditar.php)
- [CompartimentoSigiloso.php](../../../Modules/ServicoSocial/Services/CompartimentoSigiloso.php)
- [DocumentosSociais.php](../../../Modules/ServicoSocial/Services/DocumentosSociais.php)
- [Encaminhamentos.php](../../../Modules/ServicoSocial/Services/Encaminhamentos.php)
- [EstadoDoLaudo.php](../../../Modules/ServicoSocial/Services/EstadoDoLaudo.php)
- [FichasSocioeconomicas.php](../../../Modules/ServicoSocial/Services/FichasSocioeconomicas.php)
- [FonteFisio.php](../../../Modules/ServicoSocial/Services/Fontes/FonteFisio.php)
- [FonteTerapiaOcupacional.php](../../../Modules/ServicoSocial/Services/Fontes/FonteTerapiaOcupacional.php)
- [FontesDaSecao.php](../../../Modules/ServicoSocial/Services/FontesDaSecao.php)
- [LaudoAssinavel.php](../../../Modules/ServicoSocial/Services/LaudoAssinavel.php)
- [LaudoConjunto.php](../../../Modules/ServicoSocial/Services/LaudoConjunto.php)
- [LinguagemDoRascunho.php](../../../Modules/ServicoSocial/Services/LinguagemDoRascunho.php)
- [RascunhoDaJana.php](../../../Modules/ServicoSocial/Services/RascunhoDaJana.php)
- [ServicoSocialAcesso.php](../../../Modules/ServicoSocial/Services/ServicoSocialAcesso.php)

## Models / Entities — 12

- [Assinatura.php](../../../Modules/ServicoSocial/Entities/Assinatura.php)
- [Auditoria.php](../../../Modules/ServicoSocial/Entities/Auditoria.php)
- [SoInclusao.php](../../../Modules/ServicoSocial/Entities/Concerns/SoInclusao.php)
- [Documento.php](../../../Modules/ServicoSocial/Entities/Documento.php)
- [Encaminhamento.php](../../../Modules/ServicoSocial/Entities/Encaminhamento.php)
- [FichaSocioeconomica.php](../../../Modules/ServicoSocial/Entities/FichaSocioeconomica.php)
- [Laudo.php](../../../Modules/ServicoSocial/Entities/Laudo.php)
- [Perfil.php](../../../Modules/ServicoSocial/Entities/Perfil.php)
- [RascunhoIa.php](../../../Modules/ServicoSocial/Entities/RascunhoIa.php)
- [Secao.php](../../../Modules/ServicoSocial/Entities/Secao.php)
- [Sigiloso.php](../../../Modules/ServicoSocial/Entities/Sigiloso.php)
- [Transferencia.php](../../../Modules/ServicoSocial/Entities/Transferencia.php)

## Events / Listeners — 2

- [LaudoConjuntoConcluido.php](../../../Modules/ServicoSocial/Events/LaudoConjuntoConcluido.php)
- [AvisarLaudoPronto.php](../../../Modules/ServicoSocial/Listeners/AvisarLaudoPronto.php)

## Providers — 2

- [RouteServiceProvider.php](../../../Modules/ServicoSocial/Providers/RouteServiceProvider.php)
- [ServicoSocialServiceProvider.php](../../../Modules/ServicoSocial/Providers/ServicoSocialServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/ServicoSocial/Routes/web.php)

## Migrations (schema) — 5

- [2026_12_01_000100_create_servicosocial_tables.php](../../../Modules/ServicoSocial/Database/Migrations/2026_12_01_000100_create_servicosocial_tables.php)
- [2026_12_03_100001_create_ss_rascunhos_ia_e_avisos.php](../../../Modules/ServicoSocial/Database/Migrations/2026_12_03_100001_create_ss_rascunhos_ia_e_avisos.php)
- [2026_12_03_600001_amplia_texto_do_rascunho_ia_cifrado.php](../../../Modules/ServicoSocial/Database/Migrations/2026_12_03_600001_amplia_texto_do_rascunho_ia_cifrado.php)
- [2026_12_08_000001_create_ss_encaminhamentos.php](../../../Modules/ServicoSocial/Database/Migrations/2026_12_08_000001_create_ss_encaminhamentos.php)
- [2026_12_08_000002_create_ss_fichas_socioeconomicas.php](../../../Modules/ServicoSocial/Database/Migrations/2026_12_08_000002_create_ss_fichas_socioeconomicas.php)

## Config — 1

- [config.php](../../../Modules/ServicoSocial/Config/config.php)

## Telas (Inertia/React) — 3

- [Caso.tsx](../../../resources/js/Pages/ServicoSocial/Caso.tsx)
- [Index.tsx](../../../resources/js/Pages/ServicoSocial/Index.tsx)
- [Laudo.tsx](../../../resources/js/Pages/ServicoSocial/Laudo.tsx)

## Componentes / apoio de tela — 5

- [AssinarIcp.tsx](../../../resources/js/Pages/ServicoSocial/_components/AssinarIcp.tsx)
- [Encaminhamentos.tsx](../../../resources/js/Pages/ServicoSocial/_components/Encaminhamentos.tsx)
- [EstadoDoLaudoConjunto.tsx](../../../resources/js/Pages/ServicoSocial/_components/EstadoDoLaudoConjunto.tsx)
- [FichaSocioeconomica.tsx](../../../resources/js/Pages/ServicoSocial/_components/FichaSocioeconomica.tsx)
- [RascunhoDaJana.tsx](../../../resources/js/Pages/ServicoSocial/_components/RascunhoDaJana.tsx)

## Charters (lei da tela) — 3

- [Caso.charter.md](../../../resources/js/Pages/ServicoSocial/Caso.charter.md)
- [Index.charter.md](../../../resources/js/Pages/ServicoSocial/Index.charter.md)
- [Laudo.charter.md](../../../resources/js/Pages/ServicoSocial/Laudo.charter.md)

## Casos (contrato UC) — 3

- [Caso.casos.md](../../../resources/js/Pages/ServicoSocial/Caso.casos.md)
- [Index.casos.md](../../../resources/js/Pages/ServicoSocial/Index.casos.md)
- [Laudo.casos.md](../../../resources/js/Pages/ServicoSocial/Laudo.casos.md)

## Testes (Pest) — 8

- 7 em [Modules/ServicoSocial/Tests/Feature/](../../../Modules/ServicoSocial/Tests/Feature)
- 1 em [Modules/ServicoSocial/Tests/Support/](../../../Modules/ServicoSocial/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 8

- [RascunhoDaSecaoAgent.php](../../../Modules/ServicoSocial/Ai/Agents/RascunhoDaSecaoAgent.php)
- [FonteDaSecao.php](../../../Modules/ServicoSocial/Contracts/FonteDaSecao.php)
- [servicosocial.php](../../../Modules/ServicoSocial/Resources/lang/pt-BR/servicosocial.php)
- [composer.json](../../../Modules/ServicoSocial/composer.json)
- [module.json](../../../Modules/ServicoSocial/module.json)
- [SCOPE.md](../../../memory/requisitos/ServicoSocial/SCOPE.md)
- [Index.review.md](../../../resources/js/Pages/ServicoSocial/Index.review.md)
- [tipos.ts](../../../resources/js/Pages/ServicoSocial/_components/tipos.ts)
