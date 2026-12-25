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
> **O que isto é:** o inventário completo das raízes `Modules/Compras/**` + `resources/js/Pages/Compras/**` + `resources/js/Pages/Loja/**` (namespaces Inertia `Compras`, `Loja`, declarados em `module-surface.mjs::PAGES_NS` porque diferem do nome do módulo `Compras` — confira com `--namespaces`), separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

## Controllers

- [AlcadaDaCompraController.php](../../../Modules/Compras/Http/Controllers/AlcadaDaCompraController.php)
- [CompraPelaNotaController.php](../../../Modules/Compras/Http/Controllers/CompraPelaNotaController.php)
- [ComprasController.php](../../../Modules/Compras/Http/Controllers/ComprasController.php)
- [ConferenciaController.php](../../../Modules/Compras/Http/Controllers/ConferenciaController.php)
- [CotacaoPublicaController.php](../../../Modules/Compras/Http/Controllers/CotacaoPublicaController.php)
- [CotacoesController.php](../../../Modules/Compras/Http/Controllers/CotacoesController.php)
- [DataController.php](../../../Modules/Compras/Http/Controllers/DataController.php)
- [EntradaXmlController.php](../../../Modules/Compras/Http/Controllers/EntradaXmlController.php)
- [InstallController.php](../../../Modules/Compras/Http/Controllers/InstallController.php)
- [InsumoMetodoCustoController.php](../../../Modules/Compras/Http/Controllers/InsumoMetodoCustoController.php)
- [PrecoDaCompraController.php](../../../Modules/Compras/Http/Controllers/PrecoDaCompraController.php)
- [PropostasPrecoController.php](../../../Modules/Compras/Http/Controllers/PropostasPrecoController.php)
- [QualidadeController.php](../../../Modules/Compras/Http/Controllers/QualidadeController.php)

## Requests (validação)

- [ListarComprasRequest.php](../../../Modules/Compras/Http/Requests/ListarComprasRequest.php)

## Middleware

- [ComprasLiberado.php](../../../Modules/Compras/Http/Middleware/ComprasLiberado.php)

## Services

- [AlcadaDoPedido.php](../../../Modules/Compras/Services/AlcadaDoPedido.php)
- [AplicarCustoDoRecebimento.php](../../../Modules/Compras/Services/AplicarCustoDoRecebimento.php)
- [AvisoDeFalhaDaAgenda.php](../../../Modules/Compras/Services/AvisoDeFalhaDaAgenda.php)
- [CompraPelaNota.php](../../../Modules/Compras/Services/CompraPelaNota.php)
- [ComprasService.php](../../../Modules/Compras/Services/ComprasService.php)
- [CotacaoDeCompra.php](../../../Modules/Compras/Services/CotacaoDeCompra.php)
- [CotacaoPeloLink.php](../../../Modules/Compras/Services/CotacaoPeloLink.php)
- [CurvaAbcReposicao.php](../../../Modules/Compras/Services/CurvaAbcReposicao.php)
- [CustoDoInsumoService.php](../../../Modules/Compras/Services/CustoDoInsumoService.php)
- [CustoMedioMovel.php](../../../Modules/Compras/Services/CustoMedioMovel.php)
- [EntradaXml.php](../../../Modules/Compras/Services/EntradaXml.php)
- [InspecaoDoRecebimento.php](../../../Modules/Compras/Services/InspecaoDoRecebimento.php)
- [MetodoCustoDoProduto.php](../../../Modules/Compras/Services/MetodoCustoDoProduto.php)
- [NecessidadeDeCompra.php](../../../Modules/Compras/Services/NecessidadeDeCompra.php)
- [PainelDaCotacao.php](../../../Modules/Compras/Services/PainelDaCotacao.php)
- [PrecoPelaPolitica.php](../../../Modules/Compras/Services/PrecoPelaPolitica.php)
- [PrecosPorFornecedor.php](../../../Modules/Compras/Services/PrecosPorFornecedor.php)
- [PreencherCompraPelaNota.php](../../../Modules/Compras/Services/PreencherCompraPelaNota.php)
- [PropostasDePreco.php](../../../Modules/Compras/Services/PropostasDePreco.php)
- [QualidadeDaCompra.php](../../../Modules/Compras/Services/QualidadeDaCompra.php)
- [ReconciliacaoCustoMedio.php](../../../Modules/Compras/Services/ReconciliacaoCustoMedio.php)
- [RequisicaoEstoqueMinimoService.php](../../../Modules/Compras/Services/RequisicaoEstoqueMinimoService.php)
- [SugestaoPeloMarkup.php](../../../Modules/Compras/Services/SugestaoPeloMarkup.php)

## Models / Entities

- [InsumoMetodoCusto.php](../../../Modules/Compras/Entities/InsumoMetodoCusto.php)

## Observers

- [CompraRecebidaCustoMedioObserver.php](../../../Modules/Compras/Observers/CompraRecebidaCustoMedioObserver.php)
- [TransactionSellLineCustoObserver.php](../../../Modules/Compras/Observers/TransactionSellLineCustoObserver.php)

## Jobs

- [RequisicaoEstoqueMinimoJob.php](../../../Modules/Compras/Jobs/RequisicaoEstoqueMinimoJob.php)

## Console / Commands

- [CustoMedioReconciliarCommand.php](../../../Modules/Compras/Console/Commands/CustoMedioReconciliarCommand.php)
- [CustoMedioSemearCommand.php](../../../Modules/Compras/Console/Commands/CustoMedioSemearCommand.php)
- [RequisicaoEstoqueMinimoCommand.php](../../../Modules/Compras/Console/Commands/RequisicaoEstoqueMinimoCommand.php)

## Providers

- [ComprasServiceProvider.php](../../../Modules/Compras/Providers/ComprasServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Compras/Providers/RouteServiceProvider.php)

## Rotas

- [web.php](../../../Modules/Compras/Routes/web.php)

## Migrations (schema)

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
- [2026_12_24_210000_add_fator_to_compras_produto_fornecedor.php](../../../Modules/Compras/Database/Migrations/2026_12_24_210000_add_fator_to_compras_produto_fornecedor.php)
- [2026_12_24_233000_add_frete_to_compras_cotacao_fornecedores.php](../../../Modules/Compras/Database/Migrations/2026_12_24_233000_add_frete_to_compras_cotacao_fornecedores.php)

## Config

- [config.php](../../../Modules/Compras/Config/config.php)

## Views (Blade)

- [cotacao-do-fornecedor.blade.php](../../../Modules/Compras/Resources/views/cotacao-do-fornecedor.blade.php)
- [metodo_custo_produto.blade.php](../../../Modules/Compras/Resources/views/partials/metodo_custo_produto.blade.php)

## Telas (Inertia/React)

- [Conferencia.tsx](../../../resources/js/Pages/Compras/Conferencia.tsx)
- [Cotacoes.tsx](../../../resources/js/Pages/Compras/Cotacoes.tsx)
- [Index.tsx](../../../resources/js/Pages/Compras/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Ajustes/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/AlcadaDaCompra/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Atendimento/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Campanhas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Canais/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Colecao/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Comparar/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/CompraDaFuncionaria/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Consignado/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/DevolucaoPeloCorreio/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/DistribuirCompra/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/EntradaXml/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Entradas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Faccao/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Fechamento/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Fidelidade/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/ForaDoPadrao/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/FotoDaPeca/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Grupos/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Ia/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/ListaDaVez/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/MaisVendidas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Metas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/MinimoMaximo/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Orcamento/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Packs/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Pedidos/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/PrecoPorQuantidade/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Previsao/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Qualidade/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Recebimento/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Regras/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/RemarcacaoProgramada/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Repasses/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Resumo/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Salao/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/Separacao/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/TrocaDeOutraLoja/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/ValePresente/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Loja/VendaDividida/Index.tsx)

## Componentes / apoio de tela

- [AcoesDropdown.tsx](../../../resources/js/Pages/Compras/components/AcoesDropdown.tsx)
- [Drawer.tsx](../../../resources/js/Pages/Compras/components/Drawer.tsx)
- [VisibilidadeColunas.tsx](../../../resources/js/Pages/Compras/components/VisibilidadeColunas.tsx)
- [MandarPeca.tsx](../../../resources/js/Pages/Loja/Ajustes/_components/MandarPeca.tsx)
- [NovaCampanha.tsx](../../../resources/js/Pages/Loja/Campanhas/_components/NovaCampanha.tsx)
- [Desempenho.tsx](../../../resources/js/Pages/Loja/Colecao/_components/Desempenho.tsx)
- [RegrasDela.tsx](../../../resources/js/Pages/Loja/CompraDaFuncionaria/_components/RegrasDela.tsx)
- [Acerto.tsx](../../../resources/js/Pages/Loja/Consignado/_components/Acerto.tsx)
- [Dividir.tsx](../../../resources/js/Pages/Loja/DistribuirCompra/_components/Dividir.tsx)
- [LinhaDaNota.tsx](../../../resources/js/Pages/Loja/EntradaXml/_components/LinhaDaNota.tsx)
- [NovaOrdem.tsx](../../../resources/js/Pages/Loja/Faccao/_components/NovaOrdem.tsx)
- [OrdemAberta.tsx](../../../resources/js/Pages/Loja/Faccao/_components/OrdemAberta.tsx)
- [Sortimento.tsx](../../../resources/js/Pages/Loja/Grupos/_components/Sortimento.tsx)
- [CompraPelaFoto.tsx](../../../resources/js/Pages/Loja/Ia/_components/CompraPelaFoto.tsx)
- [RespostaParaCliente.tsx](../../../resources/js/Pages/Loja/Ia/_components/RespostaParaCliente.tsx)
- [TextoDaPeca.tsx](../../../resources/js/Pages/Loja/Ia/_components/TextoDaPeca.tsx)
- [ResultadoDoPeriodo.tsx](../../../resources/js/Pages/Loja/ListaDaVez/_components/ResultadoDoPeriodo.tsx)
- [TerminarAtendimento.tsx](../../../resources/js/Pages/Loja/ListaDaVez/_components/TerminarAtendimento.tsx)
- [ComprasSugeridas.tsx](../../../resources/js/Pages/Loja/MinimoMaximo/_components/ComprasSugeridas.tsx)
- [Definir.tsx](../../../resources/js/Pages/Loja/MinimoMaximo/_components/Definir.tsx)
- [DetalheDoPedido.tsx](../../../resources/js/Pages/Loja/Pedidos/_components/DetalheDoPedido.tsx)
- [LinksDasVendedoras.tsx](../../../resources/js/Pages/Loja/Pedidos/_components/LinksDasVendedoras.tsx)
- [NovoPedido.tsx](../../../resources/js/Pages/Loja/Pedidos/_components/NovoPedido.tsx)
- [Conferir.tsx](../../../resources/js/Pages/Loja/Qualidade/_components/Conferir.tsx)
- [ImportarExtrato.tsx](../../../resources/js/Pages/Loja/Repasses/_components/ImportarExtrato.tsx)
- [ReservarPeca.tsx](../../../resources/js/Pages/Loja/Separacao/_components/ReservarPeca.tsx)
- [AvisoDaIa.tsx](../../../resources/js/Pages/Loja/_shared/AvisoDaIa.tsx)
- [BuscaDePeca.tsx](../../../resources/js/Pages/Loja/_shared/BuscaDePeca.tsx)
- [EscolherCliente.tsx](../../../resources/js/Pages/Loja/_shared/EscolherCliente.tsx)
- [EscolherPecas.tsx](../../../resources/js/Pages/Loja/_shared/EscolherPecas.tsx)
- [Filtros.tsx](../../../resources/js/Pages/Loja/_shared/Filtros.tsx)
- [MensagemPronta.tsx](../../../resources/js/Pages/Loja/_shared/MensagemPronta.tsx)
- [NotaJaLancada.tsx](../../../resources/js/Pages/Loja/_shared/NotaJaLancada.tsx)
- [Tabela.tsx](../../../resources/js/Pages/Loja/_shared/Tabela.tsx)
- [TransferenciasSugeridas.tsx](../../../resources/js/Pages/Loja/_shared/TransferenciasSugeridas.tsx)

## Charters (lei da tela)

- [Conferencia.charter.md](../../../resources/js/Pages/Compras/Conferencia.charter.md)
- [Cotacoes.charter.md](../../../resources/js/Pages/Compras/Cotacoes.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Compras/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Ajustes/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/AlcadaDaCompra/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Atendimento/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Campanhas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Canais/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Colecao/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Comparar/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/CompraDaFuncionaria/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Consignado/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/DevolucaoPeloCorreio/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/DistribuirCompra/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/EntradaXml/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Entradas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Faccao/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Fechamento/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Fidelidade/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/ForaDoPadrao/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/FotoDaPeca/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Grupos/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Ia/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/ListaDaVez/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/MaisVendidas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Metas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/MinimoMaximo/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Orcamento/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Packs/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Pedidos/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/PrecoPorQuantidade/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Previsao/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Qualidade/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Recebimento/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Regras/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/RemarcacaoProgramada/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Repasses/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Resumo/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Salao/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/Separacao/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/TrocaDeOutraLoja/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/ValePresente/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Loja/VendaDividida/Index.charter.md)

## Casos (contrato UC)

- [Conferencia.casos.md](../../../resources/js/Pages/Compras/Conferencia.casos.md)
- [Cotacoes.casos.md](../../../resources/js/Pages/Compras/Cotacoes.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Compras/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Ajustes/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/AlcadaDaCompra/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Atendimento/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Campanhas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Canais/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Colecao/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Comparar/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/CompraDaFuncionaria/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Consignado/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/DevolucaoPeloCorreio/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/DistribuirCompra/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/EntradaXml/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Entradas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Faccao/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Fechamento/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Fidelidade/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/ForaDoPadrao/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/FotoDaPeca/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Grupos/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Ia/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/ListaDaVez/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/MaisVendidas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Metas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/MinimoMaximo/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Orcamento/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Packs/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Pedidos/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/PrecoPorQuantidade/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Previsao/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Qualidade/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Recebimento/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Regras/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/RemarcacaoProgramada/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Repasses/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Resumo/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Salao/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/Separacao/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/TrocaDeOutraLoja/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/ValePresente/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Loja/VendaDividida/Index.casos.md)

## Testes (Pest)

- [Modules/Compras/Tests/Feature/](../../../Modules/Compras/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc)

- [composer.json](../../../Modules/Compras/composer.json)
- [module.json](../../../Modules/Compras/module.json)
- [SCOPE.md](../../../memory/requisitos/Compras/SCOPE.md)
- [desempenho-dados.ts](../../../resources/js/Pages/Loja/Colecao/_components/desempenho-dados.ts)
- [divisao.ts](../../../resources/js/Pages/Loja/DistribuirCompra/_components/divisao.ts)
- [conferencia.ts](../../../resources/js/Pages/Loja/EntradaXml/_components/conferencia.ts)
- [horas.ts](../../../resources/js/Pages/Loja/Entradas/_components/horas.ts)
- [ordem.ts](../../../resources/js/Pages/Loja/Faccao/_components/ordem.ts)
- [foto.ts](../../../resources/js/Pages/Loja/FotoDaPeca/_components/foto.ts)
- [compra.ts](../../../resources/js/Pages/Loja/Ia/_components/compra.ts)
- [celulas.ts](../../../resources/js/Pages/Loja/MinimoMaximo/_components/celulas.ts)
- [compra.ts](../../../resources/js/Pages/Loja/MinimoMaximo/_components/compra.ts)
- [pedido.ts](../../../resources/js/Pages/Loja/Pedidos/_components/pedido.ts)
- [resultado.ts](../../../resources/js/Pages/Loja/Qualidade/_components/resultado.ts)
- [contagem.ts](../../../resources/js/Pages/Loja/Recebimento/_components/contagem.ts)
- [explicar.ts](../../../resources/js/Pages/Loja/Repasses/_components/explicar.ts)
- [divisao.ts](../../../resources/js/Pages/Loja/VendaDividida/_components/divisao.ts)
- [markup.ts](../../../resources/js/Pages/Loja/_shared/markup.ts)
- [pecasEscolhidas.ts](../../../resources/js/Pages/Loja/_shared/pecasEscolhidas.ts)
- [texto.ts](../../../resources/js/Pages/Loja/_shared/texto.ts)
- [transferencia.ts](../../../resources/js/Pages/Loja/_shared/transferencia.ts)
