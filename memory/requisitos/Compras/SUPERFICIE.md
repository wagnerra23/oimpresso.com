---
name: "SUPERFÍCIE — Compras"
description: "Índice GERADO dos artefatos do módulo Compras reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Compras
---

# 🗺️ Superfície de código — Compras

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Compras --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Compras/**` + `resources/js/Pages/Compras/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 100 arquivos em 19 papéis.

## Controllers — 9

- [AlcadaDaCompraController.php](../../../Modules/Compras/Http/Controllers/AlcadaDaCompraController.php)
- [ComprasController.php](../../../Modules/Compras/Http/Controllers/ComprasController.php)
- [DataController.php](../../../Modules/Compras/Http/Controllers/DataController.php)
- [EntradaXmlController.php](../../../Modules/Compras/Http/Controllers/EntradaXmlController.php)
- [InstallController.php](../../../Modules/Compras/Http/Controllers/InstallController.php)
- [InsumoMetodoCustoController.php](../../../Modules/Compras/Http/Controllers/InsumoMetodoCustoController.php)
- [PrecoDaCompraController.php](../../../Modules/Compras/Http/Controllers/PrecoDaCompraController.php)
- [PropostasPrecoController.php](../../../Modules/Compras/Http/Controllers/PropostasPrecoController.php)
- [QualidadeController.php](../../../Modules/Compras/Http/Controllers/QualidadeController.php)

## Requests (validação) — 1

- [ListarComprasRequest.php](../../../Modules/Compras/Http/Requests/ListarComprasRequest.php)

## Middleware — 1

- [ComprasLiberado.php](../../../Modules/Compras/Http/Middleware/ComprasLiberado.php)

## Services — 19

- [AlcadaDoPedido.php](../../../Modules/Compras/Services/AlcadaDoPedido.php)
- [AplicarCustoDoRecebimento.php](../../../Modules/Compras/Services/AplicarCustoDoRecebimento.php)
- [AvisoDeFalhaDaAgenda.php](../../../Modules/Compras/Services/AvisoDeFalhaDaAgenda.php)
- [CompraPelaNota.php](../../../Modules/Compras/Services/CompraPelaNota.php)
- [ComprasService.php](../../../Modules/Compras/Services/ComprasService.php)
- [CotacaoDeCompra.php](../../../Modules/Compras/Services/CotacaoDeCompra.php)
- [CurvaAbcReposicao.php](../../../Modules/Compras/Services/CurvaAbcReposicao.php)
- [CustoDoInsumoService.php](../../../Modules/Compras/Services/CustoDoInsumoService.php)
- [CustoMedioMovel.php](../../../Modules/Compras/Services/CustoMedioMovel.php)
- [EntradaXml.php](../../../Modules/Compras/Services/EntradaXml.php)
- [InspecaoDoRecebimento.php](../../../Modules/Compras/Services/InspecaoDoRecebimento.php)
- [MetodoCustoDoProduto.php](../../../Modules/Compras/Services/MetodoCustoDoProduto.php)
- [NecessidadeDeCompra.php](../../../Modules/Compras/Services/NecessidadeDeCompra.php)
- [PrecoPelaPolitica.php](../../../Modules/Compras/Services/PrecoPelaPolitica.php)
- [PropostasDePreco.php](../../../Modules/Compras/Services/PropostasDePreco.php)
- [QualidadeDaCompra.php](../../../Modules/Compras/Services/QualidadeDaCompra.php)
- [ReconciliacaoCustoMedio.php](../../../Modules/Compras/Services/ReconciliacaoCustoMedio.php)
- [RequisicaoEstoqueMinimoService.php](../../../Modules/Compras/Services/RequisicaoEstoqueMinimoService.php)
- [SugestaoPeloMarkup.php](../../../Modules/Compras/Services/SugestaoPeloMarkup.php)

## Models / Entities — 1

- [InsumoMetodoCusto.php](../../../Modules/Compras/Entities/InsumoMetodoCusto.php)

## Observers — 2

- [CompraRecebidaCustoMedioObserver.php](../../../Modules/Compras/Observers/CompraRecebidaCustoMedioObserver.php)
- [TransactionSellLineCustoObserver.php](../../../Modules/Compras/Observers/TransactionSellLineCustoObserver.php)

## Jobs — 1

- [RequisicaoEstoqueMinimoJob.php](../../../Modules/Compras/Jobs/RequisicaoEstoqueMinimoJob.php)

## Console / Commands — 3

- [CustoMedioReconciliarCommand.php](../../../Modules/Compras/Console/Commands/CustoMedioReconciliarCommand.php)
- [CustoMedioSemearCommand.php](../../../Modules/Compras/Console/Commands/CustoMedioSemearCommand.php)
- [RequisicaoEstoqueMinimoCommand.php](../../../Modules/Compras/Console/Commands/RequisicaoEstoqueMinimoCommand.php)

## Providers — 2

- [ComprasServiceProvider.php](../../../Modules/Compras/Providers/ComprasServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Compras/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Compras/Routes/web.php)

## Migrations (schema) — 12

- [2026_10_20_000001_create_compras_insumo_metodo_custo_table.php](../../../Modules/Compras/Database/Migrations/2026_10_20_000001_create_compras_insumo_metodo_custo_table.php)
- [2026_10_20_120000_create_compras_propostas_preco_table.php](../../../Modules/Compras/Database/Migrations/2026_10_20_120000_create_compras_propostas_preco_table.php)
- [2026_10_27_000001_create_compras_produto_fornecedor_table.php](../../../Modules/Compras/Database/Migrations/2026_10_27_000001_create_compras_produto_fornecedor_table.php)
- [2026_10_27_100000_create_compras_prazo_fornecedor_table.php](../../../Modules/Compras/Database/Migrations/2026_10_27_100000_create_compras_prazo_fornecedor_table.php)
- [2026_10_27_200000_create_compras_cotacoes_tables.php](../../../Modules/Compras/Database/Migrations/2026_10_27_200000_create_compras_cotacoes_tables.php)
- [2026_10_27_300000_create_compras_aprovacoes_pedido_table.php](../../../Modules/Compras/Database/Migrations/2026_10_27_300000_create_compras_aprovacoes_pedido_table.php)
- [2026_10_27_400000_create_compras_custo_medio_tables.php](../../../Modules/Compras/Database/Migrations/2026_10_27_400000_create_compras_custo_medio_tables.php)
- [2026_10_27_400000_create_compras_inspecoes_table.php](../../../Modules/Compras/Database/Migrations/2026_10_27_400000_create_compras_inspecoes_table.php)
- [2026_11_09_100000_add_estorno_to_compras_custo_medio_movimentos.php](../../../Modules/Compras/Database/Migrations/2026_11_09_100000_add_estorno_to_compras_custo_medio_movimentos.php)
- [2026_11_30_120000_grava_compras_version_no_system.php](../../../Modules/Compras/Database/Migrations/2026_11_30_120000_grava_compras_version_no_system.php)
- [2026_12_24_160100_add_abre_grade_to_compras_produto_fornecedor.php](../../../Modules/Compras/Database/Migrations/2026_12_24_160100_add_abre_grade_to_compras_produto_fornecedor.php)
- [2026_12_24_160103_add_amostra_to_compras_inspecoes.php](../../../Modules/Compras/Database/Migrations/2026_12_24_160103_add_amostra_to_compras_inspecoes.php)

## Config — 1

- [config.php](../../../Modules/Compras/Config/config.php)

## Views (Blade) — 1

- [metodo_custo_produto.blade.php](../../../Modules/Compras/Resources/views/partials/metodo_custo_produto.blade.php)

## Telas (Inertia/React) — 1

- [Index.tsx](../../../resources/js/Pages/Compras/Index.tsx)

## Componentes / apoio de tela — 3

- [AcoesDropdown.tsx](../../../resources/js/Pages/Compras/components/AcoesDropdown.tsx)
- [Drawer.tsx](../../../resources/js/Pages/Compras/components/Drawer.tsx)
- [VisibilidadeColunas.tsx](../../../resources/js/Pages/Compras/components/VisibilidadeColunas.tsx)

## Charters (lei da tela) — 1

- [Index.charter.md](../../../resources/js/Pages/Compras/Index.charter.md)

## Casos (contrato UC) — 1

- [Index.casos.md](../../../resources/js/Pages/Compras/Index.casos.md)

## Testes (Pest) — 37

- 37 em [Modules/Compras/Tests/Feature/](../../../Modules/Compras/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 3

- [composer.json](../../../Modules/Compras/composer.json)
- [module.json](../../../Modules/Compras/module.json)
- [SCOPE.md](../../../memory/requisitos/Compras/SCOPE.md)
