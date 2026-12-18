---
name: "SUPERFÍCIE — Restaurante"
description: "Índice GERADO dos artefatos do módulo Restaurante reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Restaurante
---

# 🗺️ Superfície de código — Restaurante

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Restaurante --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Restaurante/**` + `resources/js/Pages/Restaurante/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 40 arquivos em 12 papéis.

## Controllers — 7

- [BookingController.php](../../../Modules/Restaurante/Http/Controllers/BookingController.php)
- [DataController.php](../../../Modules/Restaurante/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/Restaurante/Http/Controllers/InstallController.php)
- [KitchenController.php](../../../Modules/Restaurante/Http/Controllers/KitchenController.php)
- [ModifierSetsController.php](../../../Modules/Restaurante/Http/Controllers/ModifierSetsController.php)
- [OrderController.php](../../../Modules/Restaurante/Http/Controllers/OrderController.php)
- [TableController.php](../../../Modules/Restaurante/Http/Controllers/TableController.php)

## Middleware — 1

- [RestauranteLiberado.php](../../../Modules/Restaurante/Http/Middleware/RestauranteLiberado.php)

## Services — 2

- [RestauranteNaJana.php](../../../Modules/Restaurante/Services/Jana/RestauranteNaJana.php)
- [RestauranteAcesso.php](../../../Modules/Restaurante/Services/RestauranteAcesso.php)

## Providers — 2

- [RestauranteServiceProvider.php](../../../Modules/Restaurante/Providers/RestauranteServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Restaurante/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Restaurante/Routes/web.php)

## Config — 1

- [config.php](../../../Modules/Restaurante/Config/config.php)

## Telas (Inertia/React) — 5

- [Index.tsx](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Cozinha/Index.tsx)
- [Index.tsx](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Mesas/Index.tsx)
- [Index.tsx](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Modificadores/Index.tsx)
- [Index.tsx](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Pedidos/Index.tsx)
- [Index.tsx](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Reservas/Index.tsx)

## Componentes / apoio de tela — 3

- [EditorMesa.tsx](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Mesas/_components/EditorMesa.tsx)
- [EditorConjunto.tsx](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Modificadores/_components/EditorConjunto.tsx)
- [GavetaReserva.tsx](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Reservas/_components/GavetaReserva.tsx)

## Charters (lei da tela) — 5

- [Index.charter.md](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Cozinha/Index.charter.md)
- [Index.charter.md](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Mesas/Index.charter.md)
- [Index.charter.md](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Modificadores/Index.charter.md)
- [Index.charter.md](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Pedidos/Index.charter.md)
- [Index.charter.md](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Reservas/Index.charter.md)

## Casos (contrato UC) — 5

- [Index.casos.md](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Cozinha/Index.casos.md)
- [Index.casos.md](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Mesas/Index.casos.md)
- [Index.casos.md](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Modificadores/Index.casos.md)
- [Index.casos.md](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Pedidos/Index.casos.md)
- [Index.casos.md](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Reservas/Index.casos.md)

## Testes (Pest) — 1

- 1 em [Modules/Restaurante/Tests/Feature/](../../../Modules/Restaurante/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 7

- [chamarMesa.ts](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Mesas/_components/chamarMesa.ts)
- [chamarConjunto.ts](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Modificadores/_components/chamarConjunto.ts)
- [precoModificador.ts](../../../Modules/Restaurante/Resources/js/Pages/Restaurante/Modificadores/_components/precoModificador.ts)
- [restaurante.php](../../../Modules/Restaurante/Resources/lang/pt-BR/restaurante.php)
- [composer.json](../../../Modules/Restaurante/composer.json)
- [module.json](../../../Modules/Restaurante/module.json)
- [SCOPE.md](../../../memory/requisitos/Restaurante/SCOPE.md)
