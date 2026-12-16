---
name: "SUPERFÍCIE — Direitos"
description: "Índice GERADO dos artefatos do módulo Direitos reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Direitos
---

# 🗺️ Superfície de código — Direitos

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Direitos --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Direitos/**` + `resources/js/Pages/Direitos/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 62 arquivos em 15 papéis.

## Controllers — 7

- [DataController.php](../../../Modules/Direitos/Http/Controllers/DataController.php)
- [DocumentosController.php](../../../Modules/Direitos/Http/Controllers/DocumentosController.php)
- [DossieController.php](../../../Modules/Direitos/Http/Controllers/DossieController.php)
- [GuiaController.php](../../../Modules/Direitos/Http/Controllers/GuiaController.php)
- [InstallController.php](../../../Modules/Direitos/Http/Controllers/InstallController.php)
- [PedidosController.php](../../../Modules/Direitos/Http/Controllers/PedidosController.php)
- [SimuladorController.php](../../../Modules/Direitos/Http/Controllers/SimuladorController.php)

## Middleware — 1

- [DireitosLiberado.php](../../../Modules/Direitos/Http/Middleware/DireitosLiberado.php)

## Services — 11

- [AcompanhamentoDePedido.php](../../../Modules/Direitos/Services/AcompanhamentoDePedido.php)
- [ChecklistDireitos.php](../../../Modules/Direitos/Services/ChecklistDireitos.php)
- [DireitosAcesso.php](../../../Modules/Direitos/Services/DireitosAcesso.php)
- [ExportacaoDoDossie.php](../../../Modules/Direitos/Services/ExportacaoDoDossie.php)
- [GuiaDireitos.php](../../../Modules/Direitos/Services/GuiaDireitos.php)
- [LaudosDoDossie.php](../../../Modules/Direitos/Services/LaudosDoDossie.php)
- [LembretesDePedido.php](../../../Modules/Direitos/Services/LembretesDePedido.php)
- [ModelosDeDocumento.php](../../../Modules/Direitos/Services/ModelosDeDocumento.php)
- [AutorizacaoDoDossie.php](../../../Modules/Direitos/Services/Portal/AutorizacaoDoDossie.php)
- [SecaoDireitosDoDossie.php](../../../Modules/Direitos/Services/SecaoDireitosDoDossie.php)
- [SimuladorLc142.php](../../../Modules/Direitos/Services/SimuladorLc142.php)

## Models / Entities — 3

- [Documento.php](../../../Modules/Direitos/Entities/Documento.php)
- [Evento.php](../../../Modules/Direitos/Entities/Evento.php)
- [Pedido.php](../../../Modules/Direitos/Entities/Pedido.php)

## Console / Commands — 1

- [LembretesCommand.php](../../../Modules/Direitos/Console/LembretesCommand.php)

## Providers — 2

- [DireitosServiceProvider.php](../../../Modules/Direitos/Providers/DireitosServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Direitos/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Direitos/Routes/web.php)

## Migrations (schema) — 1

- [2026_12_02_000001_create_direitos_tables.php](../../../Modules/Direitos/Database/Migrations/2026_12_02_000001_create_direitos_tables.php)

## Config — 1

- [config.php](../../../Modules/Direitos/Config/config.php)

## Views (Blade) — 2

- [documento.blade.php](../../../Modules/Direitos/Resources/views/pdf/documento.blade.php)
- [dossie.blade.php](../../../Modules/Direitos/Resources/views/pdf/dossie.blade.php)

## Telas (Inertia/React) — 5

- [Documento.tsx](../../../resources/js/Pages/Direitos/Documento.tsx)
- [Dossie.tsx](../../../resources/js/Pages/Direitos/Dossie.tsx)
- [Index.tsx](../../../resources/js/Pages/Direitos/Index.tsx)
- [Guia.tsx](../../../resources/js/Pages/Direitos/Public/Guia.tsx)
- [Simulador.tsx](../../../resources/js/Pages/Direitos/Simulador.tsx)

## Charters (lei da tela) — 5

- [Documento.charter.md](../../../resources/js/Pages/Direitos/Documento.charter.md)
- [Dossie.charter.md](../../../resources/js/Pages/Direitos/Dossie.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Direitos/Index.charter.md)
- [Guia.charter.md](../../../resources/js/Pages/Direitos/Public/Guia.charter.md)
- [Simulador.charter.md](../../../resources/js/Pages/Direitos/Simulador.charter.md)

## Casos (contrato UC) — 5

- [Documento.casos.md](../../../resources/js/Pages/Direitos/Documento.casos.md)
- [Dossie.casos.md](../../../resources/js/Pages/Direitos/Dossie.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Direitos/Index.casos.md)
- [Guia.casos.md](../../../resources/js/Pages/Direitos/Public/Guia.casos.md)
- [Simulador.casos.md](../../../resources/js/Pages/Direitos/Simulador.casos.md)

## Testes (Pest) — 10

- 9 em [Modules/Direitos/Tests/Feature/](../../../Modules/Direitos/Tests/Feature)
- 1 em [Modules/Direitos/Tests/Support/](../../../Modules/Direitos/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 7

- [direitos.php](../../../Modules/Direitos/Resources/lang/pt-BR/direitos.php)
- [composer.json](../../../Modules/Direitos/composer.json)
- [module.json](../../../Modules/Direitos/module.json)
- [SCOPE.md](../../../memory/requisitos/Direitos/SCOPE.md)
- [Index.review.md](../../../resources/js/Pages/Direitos/Index.review.md)
- [checklist.ts](../../../resources/js/Pages/Direitos/_components/checklist.ts)
- [tipos.ts](../../../resources/js/Pages/Direitos/_components/tipos.ts)
