---
name: "SUPERFÍCIE — ComunicacaoVisual"
description: "Índice GERADO dos artefatos do módulo ComunicacaoVisual reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: ComunicacaoVisual
---

# 🗺️ Superfície de código — ComunicacaoVisual

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs ComunicacaoVisual --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/ComunicacaoVisual/**` + `resources/js/Pages/ComunicacaoVisual/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 295 arquivos em 19 papéis.

## Controllers — 32

- [AgendaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/AgendaController.php)
- [ApontamentoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/ApontamentoController.php)
- [AppOrcamentoRapidoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/AppOrcamentoRapidoController.php)
- [AutomacaoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/AutomacaoController.php)
- [CartoesDoOrcamentoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/CartoesDoOrcamentoController.php)
- [CatalogoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/CatalogoController.php)
- [ExigeRecurso.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Concerns/ExigeRecurso.php)
- [DataController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/DataController.php)
- [InstalacaoCampoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/InstalacaoCampoController.php)
- [InstalacaoComprovanteController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/InstalacaoComprovanteController.php)
- [InstalacaoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/InstalacaoController.php)
- [InstalacaoMudancaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/InstalacaoMudancaController.php)
- [InstallController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/InstallController.php)
- [OrcamentoAceiteController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OrcamentoAceiteController.php)
- [OrcamentoArquivoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OrcamentoArquivoController.php)
- [OrcamentoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OrcamentoController.php)
- [OrcamentoVersaoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OrcamentoVersaoController.php)
- [OrdemController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OrdemController.php)
- [OsCombinadoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OsCombinadoController.php)
- [OsDiaADiaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OsDiaADiaController.php)
- [OsMudancaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OsMudancaController.php)
- [OsPosCalculoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OsPosCalculoController.php)
- [PainelController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/PainelController.php)
- [PrecoDaLinhaDaVendaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/PrecoDaLinhaDaVendaController.php)
- [AndamentoPublicoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Public/AndamentoPublicoController.php)
- [OrcamentoAceitePublicoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Public/OrcamentoAceitePublicoController.php)
- [PedidoPublicoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Public/PedidoPublicoController.php)
- [ProtocoloInstalacaoPublicoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Public/ProtocoloInstalacaoPublicoController.php)
- [RecursosController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/RecursosController.php)
- [RegraDePrecoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/RegraDePrecoController.php)
- [RoteiroPadraoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/RoteiroPadraoController.php)
- [TipoInstalacaoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/TipoInstalacaoController.php)

## Requests (validação) — 2

- [AgendarInstalacaoRequest.php](../../../Modules/ComunicacaoVisual/Http/Requests/AgendarInstalacaoRequest.php)
- [AprovarOrcamentoRequest.php](../../../Modules/ComunicacaoVisual/Http/Requests/AprovarOrcamentoRequest.php)

## Middleware — 1

- [ComunicacaoVisualLiberado.php](../../../Modules/ComunicacaoVisual/Http/Middleware/ComunicacaoVisualLiberado.php)

## Services — 65

- [AceiteDoOrcamento.php](../../../Modules/ComunicacaoVisual/Services/AceiteDoOrcamento.php)
- [AgendaInstalacao.php](../../../Modules/ComunicacaoVisual/Services/AgendaInstalacao.php)
- [AndamentoDaOs.php](../../../Modules/ComunicacaoVisual/Services/AndamentoDaOs.php)
- [ApontamentoTracker.php](../../../Modules/ComunicacaoVisual/Services/ApontamentoTracker.php)
- [AvisosDoDia.php](../../../Modules/ComunicacaoVisual/Services/Automacao/AvisosDoDia.php)
- [LeituraComIa.php](../../../Modules/ComunicacaoVisual/Services/Automacao/LeituraComIa.php)
- [MenosTrocas.php](../../../Modules/ComunicacaoVisual/Services/Automacao/MenosTrocas.php)
- [PrecoParecido.php](../../../Modules/ComunicacaoVisual/Services/Automacao/PrecoParecido.php)
- [RitmoDaMaquina.php](../../../Modules/ComunicacaoVisual/Services/Automacao/RitmoDaMaquina.php)
- [TextoDeRetorno.php](../../../Modules/ComunicacaoVisual/Services/Automacao/TextoDeRetorno.php)
- [CancelarOs.php](../../../Modules/ComunicacaoVisual/Services/CancelarOs.php)
- [CatalogoInicial.php](../../../Modules/ComunicacaoVisual/Services/CatalogoInicial.php)
- [CatalogoPronto.php](../../../Modules/ComunicacaoVisual/Services/CatalogoPronto.php)
- [CombinadoComCliente.php](../../../Modules/ComunicacaoVisual/Services/CombinadoComCliente.php)
- [ComprovanteInstalacao.php](../../../Modules/ComunicacaoVisual/Services/ComprovanteInstalacao.php)
- [ConferenciaDoArquivo.php](../../../Modules/ComunicacaoVisual/Services/ConferenciaDoArquivo.php)
- [DadoVariavel.php](../../../Modules/ComunicacaoVisual/Services/DadoVariavel.php)
- [DuasAprovacoes.php](../../../Modules/ComunicacaoVisual/Services/DuasAprovacoes.php)
- [EmpenhoDoGoverno.php](../../../Modules/ComunicacaoVisual/Services/EmpenhoDoGoverno.php)
- [EntregasDaOs.php](../../../Modules/ComunicacaoVisual/Services/EntregasDaOs.php)
- [EsperaDoCliente.php](../../../Modules/ComunicacaoVisual/Services/EsperaDoCliente.php)
- [FaturaPorEntrega.php](../../../Modules/ComunicacaoVisual/Services/FaturaPorEntrega.php)
- [FichaDaOs.php](../../../Modules/ComunicacaoVisual/Services/FichaDaOs.php)
- [FilaDaProducao.php](../../../Modules/ComunicacaoVisual/Services/FilaDaProducao.php)
- [DesfazPrazoDoOrcamentoAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/DesfazPrazoDoOrcamentoAoLado.php)
- [EtapaDaOsAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/EtapaDaOsAoLado.php)
- [OrcamentoAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/OrcamentoAoLado.php)
- [OrcamentoEncontradoAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/OrcamentoEncontradoAoLado.php)
- [OrcamentoNovoAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/OrcamentoNovoAoLado.php)
- [OrcamentoNovoDaJana.php](../../../Modules/ComunicacaoVisual/Services/Jana/OrcamentoNovoDaJana.php)
- [OsAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/OsAoLado.php)
- [OsEncontradaAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/OsEncontradaAoLado.php)
- [PrazoDoOrcamentoAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/PrazoDoOrcamentoAoLado.php)
- [LaudoDaOs.php](../../../Modules/ComunicacaoVisual/Services/LaudoDaOs.php)
- [LimiteDoCliente.php](../../../Modules/ComunicacaoVisual/Services/LimiteDoCliente.php)
- [LucroDaGrafica.php](../../../Modules/ComunicacaoVisual/Services/LucroDaGrafica.php)
- [MargemDoOrcamento.php](../../../Modules/ComunicacaoVisual/Services/MargemDoOrcamento.php)
- [MaterialParaComprar.php](../../../Modules/ComunicacaoVisual/Services/MaterialParaComprar.php)
- [MetaDaEquipe.php](../../../Modules/ComunicacaoVisual/Services/MetaDaEquipe.php)
- [MontagemPorModelo.php](../../../Modules/ComunicacaoVisual/Services/MontagemPorModelo.php)
- [InstalacaoEmRiscoSinal.php](../../../Modules/ComunicacaoVisual/Services/Motor/InstalacaoEmRiscoSinal.php)
- [MudancaDaInstalacao.php](../../../Modules/ComunicacaoVisual/Services/MudancaDaInstalacao.php)
- [MudancasDaFicha.php](../../../Modules/ComunicacaoVisual/Services/MudancasDaFicha.php)
- [NumerosDaProducao.php](../../../Modules/ComunicacaoVisual/Services/NumerosDaProducao.php)
- [OrcamentoCalculator.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoCalculator.php)
- [OrcamentoGravador.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoGravador.php)
- [OrcamentoParaCliente.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoParaCliente.php)
- [OrcamentoPelaConversa.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoPelaConversa.php)
- [OrcamentoViraOs.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoViraOs.php)
- [OsViraVenda.php](../../../Modules/ComunicacaoVisual/Services/OsViraVenda.php)
- [PecasDoCliente.php](../../../Modules/ComunicacaoVisual/Services/PecasDoCliente.php)
- [PedidoPelaInternet.php](../../../Modules/ComunicacaoVisual/Services/PedidoPelaInternet.php)
- [PendenciasDaOs.php](../../../Modules/ComunicacaoVisual/Services/PendenciasDaOs.php)
- [PosCalculoDaOs.php](../../../Modules/ComunicacaoVisual/Services/PosCalculoDaOs.php)
- [ProdutoSemEstoque.php](../../../Modules/ComunicacaoVisual/Services/ProdutoSemEstoque.php)
- [ProdutosDoFaturamento.php](../../../Modules/ComunicacaoVisual/Services/ProdutosDoFaturamento.php)
- [ProtocoloInstalacao.php](../../../Modules/ComunicacaoVisual/Services/ProtocoloInstalacao.php)
- [RecursosDaGrafica.php](../../../Modules/ComunicacaoVisual/Services/RecursosDaGrafica.php)
- [RegrasDePreco.php](../../../Modules/ComunicacaoVisual/Services/RegrasDePreco.php)
- [RetalhosDaGrafica.php](../../../Modules/ComunicacaoVisual/Services/RetalhosDaGrafica.php)
- [RotaDoDia.php](../../../Modules/ComunicacaoVisual/Services/RotaDoDia.php)
- [RoteiroPadraoDaOs.php](../../../Modules/ComunicacaoVisual/Services/RoteiroPadraoDaOs.php)
- [ServicoDeTerceiro.php](../../../Modules/ComunicacaoVisual/Services/ServicoDeTerceiro.php)
- [PrecoPorMedidaDaGrafica.php](../../../Modules/ComunicacaoVisual/Services/Venda/PrecoPorMedidaDaGrafica.php)
- [VersoesDoOrcamento.php](../../../Modules/ComunicacaoVisual/Services/VersoesDoOrcamento.php)

## Models / Entities — 22

- [Acabamento.php](../../../Modules/ComunicacaoVisual/Entities/Acabamento.php)
- [Apontamento.php](../../../Modules/ComunicacaoVisual/Entities/Apontamento.php)
- [EscopoPorNegocioDaSessao.php](../../../Modules/ComunicacaoVisual/Entities/Concerns/EscopoPorNegocioDaSessao.php)
- [Entrega.php](../../../Modules/ComunicacaoVisual/Entities/Entrega.php)
- [EntregaItem.php](../../../Modules/ComunicacaoVisual/Entities/EntregaItem.php)
- [Instalacao.php](../../../Modules/ComunicacaoVisual/Entities/Instalacao.php)
- [InstalacaoCatalogo.php](../../../Modules/ComunicacaoVisual/Entities/InstalacaoCatalogo.php)
- [InstalacaoComprovante.php](../../../Modules/ComunicacaoVisual/Entities/InstalacaoComprovante.php)
- [Material.php](../../../Modules/ComunicacaoVisual/Entities/Material.php)
- [ModeloDeProduto.php](../../../Modules/ComunicacaoVisual/Entities/ModeloDeProduto.php)
- [MudancaDaOs.php](../../../Modules/ComunicacaoVisual/Entities/MudancaDaOs.php)
- [Orcamento.php](../../../Modules/ComunicacaoVisual/Entities/Orcamento.php)
- [OrcamentoItem.php](../../../Modules/ComunicacaoVisual/Entities/OrcamentoItem.php)
- [OrdemProducao.php](../../../Modules/ComunicacaoVisual/Entities/OrdemProducao.php)
- [Os.php](../../../Modules/ComunicacaoVisual/Entities/Os.php)
- [OsItem.php](../../../Modules/ComunicacaoVisual/Entities/OsItem.php)
- [PecaDoCliente.php](../../../Modules/ComunicacaoVisual/Entities/PecaDoCliente.php)
- [PendenciaDaOs.php](../../../Modules/ComunicacaoVisual/Entities/PendenciaDaOs.php)
- [RegraDePreco.php](../../../Modules/ComunicacaoVisual/Entities/RegraDePreco.php)
- [Retalho.php](../../../Modules/ComunicacaoVisual/Entities/Retalho.php)
- [Substrato.php](../../../Modules/ComunicacaoVisual/Entities/Substrato.php)
- [Terceiro.php](../../../Modules/ComunicacaoVisual/Entities/Terceiro.php)

## Events / Listeners — 3

- [InstalacaoAgendada.php](../../../Modules/ComunicacaoVisual/Events/InstalacaoAgendada.php)
- [InstalacaoConcluida.php](../../../Modules/ComunicacaoVisual/Events/InstalacaoConcluida.php)
- [OsPronta.php](../../../Modules/ComunicacaoVisual/Events/OsPronta.php)

## Console / Commands — 5

- [AvisosDoDiaCommand.php](../../../Modules/ComunicacaoVisual/Console/Commands/AvisosDoDiaCommand.php)
- [ComvisHealthCommand.php](../../../Modules/ComunicacaoVisual/Console/Commands/ComvisHealthCommand.php)
- [DemoSeedCommand.php](../../../Modules/ComunicacaoVisual/Console/Commands/DemoSeedCommand.php)
- [FuncoesCommand.php](../../../Modules/ComunicacaoVisual/Console/Commands/FuncoesCommand.php)
- [PrepararFaturamentoCommand.php](../../../Modules/ComunicacaoVisual/Console/Commands/PrepararFaturamentoCommand.php)

## Providers — 2

- [ComunicacaoVisualServiceProvider.php](../../../Modules/ComunicacaoVisual/Providers/ComunicacaoVisualServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/ComunicacaoVisual/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/ComunicacaoVisual/Routes/web.php)

## Migrations (schema) — 28

- [2026_05_10_000040_create_comvis_materiais_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_05_10_000040_create_comvis_materiais_table.php)
- [2026_05_10_000041_create_comvis_orcamentos_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_05_10_000041_create_comvis_orcamentos_table.php)
- [2026_05_10_000042_create_comvis_os_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_05_10_000042_create_comvis_os_table.php)
- [2026_05_10_000043_create_comvis_apontamentos_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_05_10_000043_create_comvis_apontamentos_table.php)
- [2026_05_12_000010_create_cv_substratos_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_05_12_000010_create_cv_substratos_table.php)
- [2026_05_12_000011_create_cv_acabamentos_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_05_12_000011_create_cv_acabamentos_table.php)
- [2026_05_12_000012_create_cv_instalacoes_catalogo_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_05_12_000012_create_cv_instalacoes_catalogo_table.php)
- [2026_05_12_000013_create_cv_ordens_producao_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_05_12_000013_create_cv_ordens_producao_table.php)
- [2026_05_12_000014_create_cv_instalacoes_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_05_12_000014_create_cv_instalacoes_table.php)
- [2026_10_19_210000_add_custo_previsto_to_comvis_orcamento_itens.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_10_19_210000_add_custo_previsto_to_comvis_orcamento_itens.php)
- [2026_10_20_100000_add_custo_maquina_previsto_to_comvis_orcamento_itens.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_10_20_100000_add_custo_maquina_previsto_to_comvis_orcamento_itens.php)
- [2026_10_20_200000_create_comvis_os_itens_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_10_20_200000_create_comvis_os_itens_table.php)
- [2026_10_20_300000_add_agenda_to_cv_instalacoes.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_10_20_300000_add_agenda_to_cv_instalacoes.php)
- [2026_10_26_100000_add_minimo_e_acabamentos_ao_orcamento_cv.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_10_26_100000_add_minimo_e_acabamentos_ao_orcamento_cv.php)
- [2026_10_26_110000_add_perda_e_emenda_to_comvis_materiais.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_10_26_110000_add_perda_e_emenda_to_comvis_materiais.php)
- [2026_10_26_200000_create_comvis_orcamento_aceites_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_10_26_200000_create_comvis_orcamento_aceites_table.php)
- [2026_11_10_100000_add_retrato_ao_comvis_orcamento_aceites.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_11_10_100000_add_retrato_ao_comvis_orcamento_aceites.php)
- [2026_11_18_120000_create_cv_instalacao_comprovantes_table.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_11_18_120000_create_cv_instalacao_comprovantes_table.php)
- [2026_11_21_100000_add_itens_verificacao_ao_cv_instalacoes_catalogo.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_11_21_100000_add_itens_verificacao_ao_cv_instalacoes_catalogo.php)
- [2026_12_06_100000_add_transaction_id_to_comvis_os.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_06_100000_add_transaction_id_to_comvis_os.php)
- [2026_12_07_100000_add_data_prazo_to_comvis_orcamentos.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_07_100000_add_data_prazo_to_comvis_orcamentos.php)
- [2026_12_21_100000_add_product_id_to_comvis_materiais.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_21_100000_add_product_id_to_comvis_materiais.php)
- [2026_12_24_150000_create_comvis_mudancas_do_combinado.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_150000_create_comvis_mudancas_do_combinado.php)
- [2026_12_24_160000_create_comvis_regras_de_preco.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_160000_create_comvis_regras_de_preco.php)
- [2026_12_24_170000_create_comvis_dia_a_dia_da_os.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_170000_create_comvis_dia_a_dia_da_os.php)
- [2026_12_24_180000_create_comvis_media_e_grande.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_180000_create_comvis_media_e_grande.php)
- [2026_12_24_200000_create_comvis_equipes_e_empenhos.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_200000_create_comvis_equipes_e_empenhos.php)
- [2026_12_24_210000_create_comvis_leituras_ia.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_210000_create_comvis_leituras_ia.php)

## Seeders — 3

- [GraficaExtremeFicticiaSeeder.php](../../../Modules/ComunicacaoVisual/Database/Seeders/GraficaExtremeFicticiaSeeder.php)
- [MaterialSeeder.php](../../../Modules/ComunicacaoVisual/Database/Seeders/MaterialSeeder.php)
- [RepairSettingsSeeder.php](../../../Modules/ComunicacaoVisual/Database/Seeders/RepairSettingsSeeder.php)

## Config — 2

- [config.php](../../../Modules/ComunicacaoVisual/Config/config.php)
- [retention.php](../../../Modules/ComunicacaoVisual/Config/retention.php)

## Views (Blade) — 4

- [etiquetas-volume.blade.php](../../../Modules/ComunicacaoVisual/Resources/views/pdf/etiquetas-volume.blade.php)
- [laudo.blade.php](../../../Modules/ComunicacaoVisual/Resources/views/pdf/laudo.blade.php)
- [orcamento.blade.php](../../../Modules/ComunicacaoVisual/Resources/views/pdf/orcamento.blade.php)
- [protocolo-instalacao.blade.php](../../../Modules/ComunicacaoVisual/Resources/views/pdf/protocolo-instalacao.blade.php)

## Telas (Inertia/React) — 10

- [AceitePublico.tsx](../../../resources/js/Pages/ComunicacaoVisual/AceitePublico.tsx)
- [Agenda.tsx](../../../resources/js/Pages/ComunicacaoVisual/Agenda.tsx)
- [AndamentoPublico.tsx](../../../resources/js/Pages/ComunicacaoVisual/AndamentoPublico.tsx)
- [Index.tsx](../../../resources/js/Pages/ComunicacaoVisual/Index.tsx)
- [Instalacao.tsx](../../../resources/js/Pages/ComunicacaoVisual/Instalacao.tsx)
- [Materiais.tsx](../../../resources/js/Pages/ComunicacaoVisual/Materiais.tsx)
- [Ordem.tsx](../../../resources/js/Pages/ComunicacaoVisual/Ordem.tsx)
- [Ordens.tsx](../../../resources/js/Pages/ComunicacaoVisual/Ordens.tsx)
- [Painel.tsx](../../../resources/js/Pages/ComunicacaoVisual/Painel.tsx)
- [PedidoPublico.tsx](../../../resources/js/Pages/ComunicacaoVisual/PedidoPublico.tsx)

## Componentes / apoio de tela — 11

- [AcoesDoOrcamento.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/AcoesDoOrcamento.tsx)
- [Automacao.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/Automacao.tsx)
- [CatalogoPronto.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/CatalogoPronto.tsx)
- [DiaADiaDaOs.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/DiaADiaDaOs.tsx)
- [FuncoesDaGraficaCard.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/FuncoesDaGraficaCard.tsx)
- [GraficaGrande.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/GraficaGrande.tsx)
- [MediaEGrandeDaOs.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/MediaEGrandeDaOs.tsx)
- [MudancasDaOs.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/MudancasDaOs.tsx)
- [RegrasDePrecoCard.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/RegrasDePrecoCard.tsx)
- [RegrasNaCalculadora.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/RegrasNaCalculadora.tsx)
- [RoteiroPadraoCard.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/RoteiroPadraoCard.tsx)

## Charters (lei da tela) — 10

- [AceitePublico.charter.md](../../../resources/js/Pages/ComunicacaoVisual/AceitePublico.charter.md)
- [Agenda.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Agenda.charter.md)
- [AndamentoPublico.charter.md](../../../resources/js/Pages/ComunicacaoVisual/AndamentoPublico.charter.md)
- [Index.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Index.charter.md)
- [Instalacao.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Instalacao.charter.md)
- [Materiais.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Materiais.charter.md)
- [Ordem.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Ordem.charter.md)
- [Ordens.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Ordens.charter.md)
- [Painel.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Painel.charter.md)
- [PedidoPublico.charter.md](../../../resources/js/Pages/ComunicacaoVisual/PedidoPublico.charter.md)

## Casos (contrato UC) — 10

- [AceitePublico.casos.md](../../../resources/js/Pages/ComunicacaoVisual/AceitePublico.casos.md)
- [Agenda.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Agenda.casos.md)
- [AndamentoPublico.casos.md](../../../resources/js/Pages/ComunicacaoVisual/AndamentoPublico.casos.md)
- [Index.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Index.casos.md)
- [Instalacao.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Instalacao.casos.md)
- [Materiais.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Materiais.casos.md)
- [Ordem.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Ordem.casos.md)
- [Ordens.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Ordens.casos.md)
- [Painel.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Painel.casos.md)
- [PedidoPublico.casos.md](../../../resources/js/Pages/ComunicacaoVisual/PedidoPublico.casos.md)

## Testes (Pest) — 73

- 73 em [Modules/ComunicacaoVisual/Tests/Feature/](../../../Modules/ComunicacaoVisual/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 11

- [LeitorDePedidoAgent.php](../../../Modules/ComunicacaoVisual/Ai/LeitorDePedidoAgent.php)
- [RevisorDeArteAgent.php](../../../Modules/ComunicacaoVisual/Ai/RevisorDeArteAgent.php)
- [AvisoDoDiaNotification.php](../../../Modules/ComunicacaoVisual/Notifications/AvisoDoDiaNotification.php)
- [comunicacao-visual.php](../../../Modules/ComunicacaoVisual/Resources/lang/pt-BR/comunicacao-visual.php)
- [composer.json](../../../Modules/ComunicacaoVisual/composer.json)
- [module.json](../../../Modules/ComunicacaoVisual/module.json)
- [SCOPE.md](../../../memory/requisitos/ComunicacaoVisual/SCOPE.md)
- [chamarDaGrafica.ts](../../../resources/js/Pages/ComunicacaoVisual/_components/chamarDaGrafica.ts)
- [linhasDe.ts](../../../resources/js/Pages/ComunicacaoVisual/_components/linhasDe.ts)
- [parteDoOrcamento.ts](../../../resources/js/Pages/ComunicacaoVisual/_components/parteDoOrcamento.ts)
- [rotulos.ts](../../../resources/js/Pages/ComunicacaoVisual/_components/rotulos.ts)
