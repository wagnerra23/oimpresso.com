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

**Total mapeado:** 368 arquivos em 19 papéis.

## Controllers — 39

- [AgendaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/AgendaController.php)
- [ApontamentoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/ApontamentoController.php)
- [AppOrcamentoRapidoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/AppOrcamentoRapidoController.php)
- [AtencaoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/AtencaoController.php)
- [CartoesDoOrcamentoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/CartoesDoOrcamentoController.php)
- [CatalogoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/CatalogoController.php)
- [ExigeRecurso.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Concerns/ExigeRecurso.php)
- [ListasDaTela.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Concerns/ListasDaTela.php)
- [DataController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/DataController.php)
- [EnvelopamentoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/EnvelopamentoController.php)
- [EquipeDeRuaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/EquipeDeRuaController.php)
- [IaDaRuaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/IaDaRuaController.php)
- [InstalacaoCampoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/InstalacaoCampoController.php)
- [InstalacaoComprovanteController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/InstalacaoComprovanteController.php)
- [InstalacaoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/InstalacaoController.php)
- [InstalacaoMudancaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/InstalacaoMudancaController.php)
- [InstallController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/InstallController.php)
- [ManutencaoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/ManutencaoController.php)
- [OrcamentoAceiteController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OrcamentoAceiteController.php)
- [OrcamentoArquivoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OrcamentoArquivoController.php)
- [OrcamentoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OrcamentoController.php)
- [OrcamentoVersaoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OrcamentoVersaoController.php)
- [OrdemController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OrdemController.php)
- [OsDiaADiaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OsDiaADiaController.php)
- [OsMudancaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OsMudancaController.php)
- [OsPosCalculoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/OsPosCalculoController.php)
- [PontoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/PontoController.php)
- [PrecoDaLinhaDaVendaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/PrecoDaLinhaDaVendaController.php)
- [ExtraPublicoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Public/ExtraPublicoController.php)
- [LinkPublicoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Public/LinkPublicoController.php)
- [OrcamentoAceitePublicoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Public/OrcamentoAceitePublicoController.php)
- [ProtocoloInstalacaoPublicoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/Public/ProtocoloInstalacaoPublicoController.php)
- [RecursosController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/RecursosController.php)
- [RedeController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/RedeController.php)
- [RegraDePrecoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/RegraDePrecoController.php)
- [RoteiroPadraoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/RoteiroPadraoController.php)
- [TerceirizadoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/TerceirizadoController.php)
- [TipoInstalacaoController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/TipoInstalacaoController.php)
- [VisitaController.php](../../../Modules/ComunicacaoVisual/Http/Controllers/VisitaController.php)

## Requests (validação) — 2

- [AgendarInstalacaoRequest.php](../../../Modules/ComunicacaoVisual/Http/Requests/AgendarInstalacaoRequest.php)
- [AprovarOrcamentoRequest.php](../../../Modules/ComunicacaoVisual/Http/Requests/AprovarOrcamentoRequest.php)

## Middleware — 1

- [ComunicacaoVisualLiberado.php](../../../Modules/ComunicacaoVisual/Http/Middleware/ComunicacaoVisualLiberado.php)

## Services — 74

- [AceiteDoOrcamento.php](../../../Modules/ComunicacaoVisual/Services/AceiteDoOrcamento.php)
- [AgendaInstalacao.php](../../../Modules/ComunicacaoVisual/Services/AgendaInstalacao.php)
- [ApontamentoTracker.php](../../../Modules/ComunicacaoVisual/Services/ApontamentoTracker.php)
- [AtencaoDoDia.php](../../../Modules/ComunicacaoVisual/Services/AtencaoDoDia.php)
- [CampanhaEmRede.php](../../../Modules/ComunicacaoVisual/Services/CampanhaEmRede.php)
- [CampoDaInstalacao.php](../../../Modules/ComunicacaoVisual/Services/CampoDaInstalacao.php)
- [CancelarOs.php](../../../Modules/ComunicacaoVisual/Services/CancelarOs.php)
- [CatalogoInicial.php](../../../Modules/ComunicacaoVisual/Services/CatalogoInicial.php)
- [CatalogoPronto.php](../../../Modules/ComunicacaoVisual/Services/CatalogoPronto.php)
- [ComprovanteInstalacao.php](../../../Modules/ComunicacaoVisual/Services/ComprovanteInstalacao.php)
- [ConferenciaDoArquivo.php](../../../Modules/ComunicacaoVisual/Services/ConferenciaDoArquivo.php)
- [ContratosDeManutencao.php](../../../Modules/ComunicacaoVisual/Services/ContratosDeManutencao.php)
- [CustoDeCampo.php](../../../Modules/ComunicacaoVisual/Services/CustoDeCampo.php)
- [EntregasDaOs.php](../../../Modules/ComunicacaoVisual/Services/EntregasDaOs.php)
- [Envelopamento.php](../../../Modules/ComunicacaoVisual/Services/Envelopamento.php)
- [EquipeDeRua.php](../../../Modules/ComunicacaoVisual/Services/EquipeDeRua.php)
- [EsperaDoCliente.php](../../../Modules/ComunicacaoVisual/Services/EsperaDoCliente.php)
- [EstruturaEmBarras.php](../../../Modules/ComunicacaoVisual/Services/EstruturaEmBarras.php)
- [ExtrasNoLocal.php](../../../Modules/ComunicacaoVisual/Services/ExtrasNoLocal.php)
- [FichaDaOs.php](../../../Modules/ComunicacaoVisual/Services/FichaDaOs.php)
- [FotosDeCampo.php](../../../Modules/ComunicacaoVisual/Services/FotosDeCampo.php)
- [GarantiaPorParte.php](../../../Modules/ComunicacaoVisual/Services/GarantiaPorParte.php)
- [HistoricoDaOs.php](../../../Modules/ComunicacaoVisual/Services/HistoricoDaOs.php)
- [ConferenciaDaArte.php](../../../Modules/ComunicacaoVisual/Services/Ia/ConferenciaDaArte.php)
- [IaDaRua.php](../../../Modules/ComunicacaoVisual/Services/Ia/IaDaRua.php)
- [DesfazPrazoDoOrcamentoAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/DesfazPrazoDoOrcamentoAoLado.php)
- [EtapaDaOsAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/EtapaDaOsAoLado.php)
- [OrcamentoAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/OrcamentoAoLado.php)
- [OrcamentoEncontradoAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/OrcamentoEncontradoAoLado.php)
- [OrcamentoNovoAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/OrcamentoNovoAoLado.php)
- [OrcamentoNovoDaJana.php](../../../Modules/ComunicacaoVisual/Services/Jana/OrcamentoNovoDaJana.php)
- [OsAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/OsAoLado.php)
- [OsEncontradaAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/OsEncontradaAoLado.php)
- [PrazoDoOrcamentoAoLado.php](../../../Modules/ComunicacaoVisual/Services/Jana/PrazoDoOrcamentoAoLado.php)
- [RuaNaConversaDaGrafica.php](../../../Modules/ComunicacaoVisual/Services/Jana/RuaNaConversaDaGrafica.php)
- [LinksDoCliente.php](../../../Modules/ComunicacaoVisual/Services/LinksDoCliente.php)
- [Manutencao.php](../../../Modules/ComunicacaoVisual/Services/Manutencao.php)
- [MargemDoOrcamento.php](../../../Modules/ComunicacaoVisual/Services/MargemDoOrcamento.php)
- [MaterialDeCampo.php](../../../Modules/ComunicacaoVisual/Services/MaterialDeCampo.php)
- [MontagemPorModelo.php](../../../Modules/ComunicacaoVisual/Services/MontagemPorModelo.php)
- [InstalacaoEmRiscoSinal.php](../../../Modules/ComunicacaoVisual/Services/Motor/InstalacaoEmRiscoSinal.php)
- [MudancaDaInstalacao.php](../../../Modules/ComunicacaoVisual/Services/MudancaDaInstalacao.php)
- [MudancasDaFicha.php](../../../Modules/ComunicacaoVisual/Services/MudancasDaFicha.php)
- [ObraComVariasEquipes.php](../../../Modules/ComunicacaoVisual/Services/ObraComVariasEquipes.php)
- [OpcoesDaProposta.php](../../../Modules/ComunicacaoVisual/Services/OpcoesDaProposta.php)
- [OrcamentoAvulso.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoAvulso.php)
- [OrcamentoCalculator.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoCalculator.php)
- [OrcamentoGravador.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoGravador.php)
- [OrcamentoParaCliente.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoParaCliente.php)
- [OrcamentoPelaConversa.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoPelaConversa.php)
- [OrcamentoViraOs.php](../../../Modules/ComunicacaoVisual/Services/OrcamentoViraOs.php)
- [OsViraVenda.php](../../../Modules/ComunicacaoVisual/Services/OsViraVenda.php)
- [PecasDoCliente.php](../../../Modules/ComunicacaoVisual/Services/PecasDoCliente.php)
- [PendenciasDaOs.php](../../../Modules/ComunicacaoVisual/Services/PendenciasDaOs.php)
- [PlanilhaDaRede.php](../../../Modules/ComunicacaoVisual/Services/PlanilhaDaRede.php)
- [PontosInstalados.php](../../../Modules/ComunicacaoVisual/Services/PontosInstalados.php)
- [Portfolio.php](../../../Modules/ComunicacaoVisual/Services/Portfolio.php)
- [PosCalculoDaOs.php](../../../Modules/ComunicacaoVisual/Services/PosCalculoDaOs.php)
- [ProdutoSemEstoque.php](../../../Modules/ComunicacaoVisual/Services/ProdutoSemEstoque.php)
- [ProdutosDoFaturamento.php](../../../Modules/ComunicacaoVisual/Services/ProdutosDoFaturamento.php)
- [ProtocoloInstalacao.php](../../../Modules/ComunicacaoVisual/Services/ProtocoloInstalacao.php)
- [RecursosDaGrafica.php](../../../Modules/ComunicacaoVisual/Services/RecursosDaGrafica.php)
- [RegrasDePreco.php](../../../Modules/ComunicacaoVisual/Services/RegrasDePreco.php)
- [RetalhosDaGrafica.php](../../../Modules/ComunicacaoVisual/Services/RetalhosDaGrafica.php)
- [RoteiroDaVisita.php](../../../Modules/ComunicacaoVisual/Services/RoteiroDaVisita.php)
- [RoteiroPadraoDaOs.php](../../../Modules/ComunicacaoVisual/Services/RoteiroPadraoDaOs.php)
- [ServicoDeTerceiro.php](../../../Modules/ComunicacaoVisual/Services/ServicoDeTerceiro.php)
- [SugestaoDeAgenda.php](../../../Modules/ComunicacaoVisual/Services/SugestaoDeAgenda.php)
- [Terceirizados.php](../../../Modules/ComunicacaoVisual/Services/Terceirizados.php)
- [TreinamentosDaEquipe.php](../../../Modules/ComunicacaoVisual/Services/TreinamentosDaEquipe.php)
- [PrecoPorMedidaDaGrafica.php](../../../Modules/ComunicacaoVisual/Services/Venda/PrecoPorMedidaDaGrafica.php)
- [VersoesDoOrcamento.php](../../../Modules/ComunicacaoVisual/Services/VersoesDoOrcamento.php)
- [VisitaTecnica.php](../../../Modules/ComunicacaoVisual/Services/VisitaTecnica.php)
- [VisitaViraOrcamento.php](../../../Modules/ComunicacaoVisual/Services/VisitaViraOrcamento.php)

## Models / Entities — 40

- [Acabamento.php](../../../Modules/ComunicacaoVisual/Entities/Acabamento.php)
- [Apontamento.php](../../../Modules/ComunicacaoVisual/Entities/Apontamento.php)
- [Campanha.php](../../../Modules/ComunicacaoVisual/Entities/Campanha.php)
- [Chamado.php](../../../Modules/ComunicacaoVisual/Entities/Chamado.php)
- [EscopoPorNegocioDaSessao.php](../../../Modules/ComunicacaoVisual/Entities/Concerns/EscopoPorNegocioDaSessao.php)
- [PreencheNegocio.php](../../../Modules/ComunicacaoVisual/Entities/Concerns/PreencheNegocio.php)
- [ContratoDeManutencao.php](../../../Modules/ComunicacaoVisual/Entities/ContratoDeManutencao.php)
- [Entrega.php](../../../Modules/ComunicacaoVisual/Entities/Entrega.php)
- [EntregaItem.php](../../../Modules/ComunicacaoVisual/Entities/EntregaItem.php)
- [ExtraNoLocal.php](../../../Modules/ComunicacaoVisual/Entities/ExtraNoLocal.php)
- [FotoDeCampo.php](../../../Modules/ComunicacaoVisual/Entities/FotoDeCampo.php)
- [GarantiaDaOs.php](../../../Modules/ComunicacaoVisual/Entities/GarantiaDaOs.php)
- [Instalacao.php](../../../Modules/ComunicacaoVisual/Entities/Instalacao.php)
- [InstalacaoCatalogo.php](../../../Modules/ComunicacaoVisual/Entities/InstalacaoCatalogo.php)
- [InstalacaoComprovante.php](../../../Modules/ComunicacaoVisual/Entities/InstalacaoComprovante.php)
- [ItemDoPortfolio.php](../../../Modules/ComunicacaoVisual/Entities/ItemDoPortfolio.php)
- [LinkDoCliente.php](../../../Modules/ComunicacaoVisual/Entities/LinkDoCliente.php)
- [LocalDoCliente.php](../../../Modules/ComunicacaoVisual/Entities/LocalDoCliente.php)
- [LojaDaCampanha.php](../../../Modules/ComunicacaoVisual/Entities/LojaDaCampanha.php)
- [Material.php](../../../Modules/ComunicacaoVisual/Entities/Material.php)
- [MedicaoDoContrato.php](../../../Modules/ComunicacaoVisual/Entities/MedicaoDoContrato.php)
- [ModeloDeProduto.php](../../../Modules/ComunicacaoVisual/Entities/ModeloDeProduto.php)
- [MudancaDaOs.php](../../../Modules/ComunicacaoVisual/Entities/MudancaDaOs.php)
- [Ocorrencia.php](../../../Modules/ComunicacaoVisual/Entities/Ocorrencia.php)
- [Orcamento.php](../../../Modules/ComunicacaoVisual/Entities/Orcamento.php)
- [OrcamentoItem.php](../../../Modules/ComunicacaoVisual/Entities/OrcamentoItem.php)
- [OrdemProducao.php](../../../Modules/ComunicacaoVisual/Entities/OrdemProducao.php)
- [Os.php](../../../Modules/ComunicacaoVisual/Entities/Os.php)
- [OsItem.php](../../../Modules/ComunicacaoVisual/Entities/OsItem.php)
- [Parceiro.php](../../../Modules/ComunicacaoVisual/Entities/Parceiro.php)
- [PecaDoCliente.php](../../../Modules/ComunicacaoVisual/Entities/PecaDoCliente.php)
- [PendenciaDaOs.php](../../../Modules/ComunicacaoVisual/Entities/PendenciaDaOs.php)
- [PontoInstalado.php](../../../Modules/ComunicacaoVisual/Entities/PontoInstalado.php)
- [RegraDePreco.php](../../../Modules/ComunicacaoVisual/Entities/RegraDePreco.php)
- [Retalho.php](../../../Modules/ComunicacaoVisual/Entities/Retalho.php)
- [Substrato.php](../../../Modules/ComunicacaoVisual/Entities/Substrato.php)
- [Terceiro.php](../../../Modules/ComunicacaoVisual/Entities/Terceiro.php)
- [Treinamento.php](../../../Modules/ComunicacaoVisual/Entities/Treinamento.php)
- [Visita.php](../../../Modules/ComunicacaoVisual/Entities/Visita.php)
- [VisitaMedida.php](../../../Modules/ComunicacaoVisual/Entities/VisitaMedida.php)

## Events / Listeners — 3

- [InstalacaoAgendada.php](../../../Modules/ComunicacaoVisual/Events/InstalacaoAgendada.php)
- [InstalacaoConcluida.php](../../../Modules/ComunicacaoVisual/Events/InstalacaoConcluida.php)
- [OsPronta.php](../../../Modules/ComunicacaoVisual/Events/OsPronta.php)

## Console / Commands — 5

- [ComvisHealthCommand.php](../../../Modules/ComunicacaoVisual/Console/Commands/ComvisHealthCommand.php)
- [DemoSeedCommand.php](../../../Modules/ComunicacaoVisual/Console/Commands/DemoSeedCommand.php)
- [FuncoesCommand.php](../../../Modules/ComunicacaoVisual/Console/Commands/FuncoesCommand.php)
- [ManhaCommand.php](../../../Modules/ComunicacaoVisual/Console/Commands/ManhaCommand.php)
- [PrepararFaturamentoCommand.php](../../../Modules/ComunicacaoVisual/Console/Commands/PrepararFaturamentoCommand.php)

## Providers — 2

- [ComunicacaoVisualServiceProvider.php](../../../Modules/ComunicacaoVisual/Providers/ComunicacaoVisualServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/ComunicacaoVisual/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/ComunicacaoVisual/Routes/web.php)

## Migrations (schema) — 30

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
- [2026_12_24_180000_create_comvis_visitas_e_campo.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_180000_create_comvis_visitas_e_campo.php)
- [2026_12_24_181000_add_componentes_e_opcoes_ao_orcamento.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_181000_add_componentes_e_opcoes_ao_orcamento.php)
- [2026_12_24_182000_add_vistoria_e_vaga_as_pecas_do_cliente.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_182000_add_vistoria_e_vaga_as_pecas_do_cliente.php)
- [2026_12_24_190000_create_comvis_rede_e_manutencao.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_190000_create_comvis_rede_e_manutencao.php)
- [2026_12_24_200000_add_medida_estimada_ao_orcamento_cv.php](../../../Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_200000_add_medida_estimada_ao_orcamento_cv.php)

## Seeders — 3

- [GraficaExtremeFicticiaSeeder.php](../../../Modules/ComunicacaoVisual/Database/Seeders/GraficaExtremeFicticiaSeeder.php)
- [MaterialSeeder.php](../../../Modules/ComunicacaoVisual/Database/Seeders/MaterialSeeder.php)
- [RepairSettingsSeeder.php](../../../Modules/ComunicacaoVisual/Database/Seeders/RepairSettingsSeeder.php)

## Config — 2

- [config.php](../../../Modules/ComunicacaoVisual/Config/config.php)
- [retention.php](../../../Modules/ComunicacaoVisual/Config/retention.php)

## Views (Blade) — 6

- [etiquetas-loja.blade.php](../../../Modules/ComunicacaoVisual/Resources/views/pdf/etiquetas-loja.blade.php)
- [etiquetas-ponto.blade.php](../../../Modules/ComunicacaoVisual/Resources/views/pdf/etiquetas-ponto.blade.php)
- [etiquetas-volume.blade.php](../../../Modules/ComunicacaoVisual/Resources/views/pdf/etiquetas-volume.blade.php)
- [orcamento.blade.php](../../../Modules/ComunicacaoVisual/Resources/views/pdf/orcamento.blade.php)
- [protocolo-instalacao.blade.php](../../../Modules/ComunicacaoVisual/Resources/views/pdf/protocolo-instalacao.blade.php)
- [relatorio-campanha.blade.php](../../../Modules/ComunicacaoVisual/Resources/views/pdf/relatorio-campanha.blade.php)

## Telas (Inertia/React) — 19

- [AceitePublico.tsx](../../../resources/js/Pages/ComunicacaoVisual/AceitePublico.tsx)
- [Agenda.tsx](../../../resources/js/Pages/ComunicacaoVisual/Agenda.tsx)
- [Atencao.tsx](../../../resources/js/Pages/ComunicacaoVisual/Atencao.tsx)
- [Campanha.tsx](../../../resources/js/Pages/ComunicacaoVisual/Campanha.tsx)
- [Dia.tsx](../../../resources/js/Pages/ComunicacaoVisual/Dia.tsx)
- [ExtraPublico.tsx](../../../resources/js/Pages/ComunicacaoVisual/ExtraPublico.tsx)
- [Frota.tsx](../../../resources/js/Pages/ComunicacaoVisual/Frota.tsx)
- [Index.tsx](../../../resources/js/Pages/ComunicacaoVisual/Index.tsx)
- [Instalacao.tsx](../../../resources/js/Pages/ComunicacaoVisual/Instalacao.tsx)
- [LinkPublico.tsx](../../../resources/js/Pages/ComunicacaoVisual/LinkPublico.tsx)
- [Manutencao.tsx](../../../resources/js/Pages/ComunicacaoVisual/Manutencao.tsx)
- [Materiais.tsx](../../../resources/js/Pages/ComunicacaoVisual/Materiais.tsx)
- [Ordem.tsx](../../../resources/js/Pages/ComunicacaoVisual/Ordem.tsx)
- [Ordens.tsx](../../../resources/js/Pages/ComunicacaoVisual/Ordens.tsx)
- [Pontos.tsx](../../../resources/js/Pages/ComunicacaoVisual/Pontos.tsx)
- [Rede.tsx](../../../resources/js/Pages/ComunicacaoVisual/Rede.tsx)
- [Terceirizados.tsx](../../../resources/js/Pages/ComunicacaoVisual/Terceirizados.tsx)
- [Visita.tsx](../../../resources/js/Pages/ComunicacaoVisual/Visita.tsx)
- [Visitas.tsx](../../../resources/js/Pages/ComunicacaoVisual/Visitas.tsx)

## Componentes / apoio de tela — 17

- [AcoesDoOrcamento.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/AcoesDoOrcamento.tsx)
- [CatalogoPronto.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/CatalogoPronto.tsx)
- [DiaADiaDaOs.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/DiaADiaDaOs.tsx)
- [Formulario.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/Formulario.tsx)
- [FotoComCotas.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/FotoComCotas.tsx)
- [FuncoesDaGraficaCard.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/FuncoesDaGraficaCard.tsx)
- [LeiturasComIa.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/LeiturasComIa.tsx)
- [MudancasDaOs.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/MudancasDaOs.tsx)
- [NaOrdem.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/NaOrdem.tsx)
- [NoLocal.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/NoLocal.tsx)
- [PlanilhaDeLojas.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/PlanilhaDeLojas.tsx)
- [RegrasDePrecoCard.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/RegrasDePrecoCard.tsx)
- [RegrasNaCalculadora.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/RegrasNaCalculadora.tsx)
- [RoteiroPadraoCard.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/RoteiroPadraoCard.tsx)
- [SimularNaFoto.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/SimularNaFoto.tsx)
- [Veiculo.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/Veiculo.tsx)
- [campo.tsx](../../../resources/js/Pages/ComunicacaoVisual/_components/campo.tsx)

## Charters (lei da tela) — 19

- [AceitePublico.charter.md](../../../resources/js/Pages/ComunicacaoVisual/AceitePublico.charter.md)
- [Agenda.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Agenda.charter.md)
- [Atencao.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Atencao.charter.md)
- [Campanha.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Campanha.charter.md)
- [Dia.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Dia.charter.md)
- [ExtraPublico.charter.md](../../../resources/js/Pages/ComunicacaoVisual/ExtraPublico.charter.md)
- [Frota.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Frota.charter.md)
- [Index.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Index.charter.md)
- [Instalacao.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Instalacao.charter.md)
- [LinkPublico.charter.md](../../../resources/js/Pages/ComunicacaoVisual/LinkPublico.charter.md)
- [Manutencao.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Manutencao.charter.md)
- [Materiais.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Materiais.charter.md)
- [Ordem.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Ordem.charter.md)
- [Ordens.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Ordens.charter.md)
- [Pontos.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Pontos.charter.md)
- [Rede.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Rede.charter.md)
- [Terceirizados.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Terceirizados.charter.md)
- [Visita.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Visita.charter.md)
- [Visitas.charter.md](../../../resources/js/Pages/ComunicacaoVisual/Visitas.charter.md)

## Casos (contrato UC) — 19

- [AceitePublico.casos.md](../../../resources/js/Pages/ComunicacaoVisual/AceitePublico.casos.md)
- [Agenda.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Agenda.casos.md)
- [Atencao.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Atencao.casos.md)
- [Campanha.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Campanha.casos.md)
- [Dia.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Dia.casos.md)
- [ExtraPublico.casos.md](../../../resources/js/Pages/ComunicacaoVisual/ExtraPublico.casos.md)
- [Frota.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Frota.casos.md)
- [Index.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Index.casos.md)
- [Instalacao.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Instalacao.casos.md)
- [LinkPublico.casos.md](../../../resources/js/Pages/ComunicacaoVisual/LinkPublico.casos.md)
- [Manutencao.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Manutencao.casos.md)
- [Materiais.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Materiais.casos.md)
- [Ordem.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Ordem.casos.md)
- [Ordens.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Ordens.casos.md)
- [Pontos.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Pontos.casos.md)
- [Rede.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Rede.casos.md)
- [Terceirizados.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Terceirizados.casos.md)
- [Visita.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Visita.casos.md)
- [Visitas.casos.md](../../../resources/js/Pages/ComunicacaoVisual/Visitas.casos.md)

## Testes (Pest) — 78

- 77 em [Modules/ComunicacaoVisual/Tests/Feature/](../../../Modules/ComunicacaoVisual/Tests/Feature)
- 1 em [Modules/ComunicacaoVisual/Tests/Support/](../../../Modules/ComunicacaoVisual/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 8

- [AtencaoDoDiaNotification.php](../../../Modules/ComunicacaoVisual/Notifications/AtencaoDoDiaNotification.php)
- [comunicacao-visual.php](../../../Modules/ComunicacaoVisual/Resources/lang/pt-BR/comunicacao-visual.php)
- [composer.json](../../../Modules/ComunicacaoVisual/composer.json)
- [module.json](../../../Modules/ComunicacaoVisual/module.json)
- [SCOPE.md](../../../memory/requisitos/ComunicacaoVisual/SCOPE.md)
- [parteDoOrcamento.ts](../../../resources/js/Pages/ComunicacaoVisual/_components/parteDoOrcamento.ts)
- [campo.ts](../../../resources/js/Pages/ComunicacaoVisual/_lib/campo.ts)
- [perspectiva.ts](../../../resources/js/Pages/ComunicacaoVisual/_lib/perspectiva.ts)
