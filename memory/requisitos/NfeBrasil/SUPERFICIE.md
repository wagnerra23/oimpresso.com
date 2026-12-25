---
name: "SUPERFÍCIE — NfeBrasil"
description: "Índice GERADO dos artefatos do módulo NfeBrasil reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: NfeBrasil
---

# 🗺️ Superfície de código — NfeBrasil

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs NfeBrasil --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/NfeBrasil/**` + `resources/js/Pages/NfeBrasil/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 466 arquivos em 20 papéis.

## Controllers — 18

- [CertificadoController.php](../../../Modules/NfeBrasil/Http/Controllers/CertificadoController.php)
- [ConfigDefaultController.php](../../../Modules/NfeBrasil/Http/Controllers/ConfigDefaultController.php)
- [ContingenciaController.php](../../../Modules/NfeBrasil/Http/Controllers/ContingenciaController.php)
- [DanfePublicaController.php](../../../Modules/NfeBrasil/Http/Controllers/DanfePublicaController.php)
- [DataController.php](../../../Modules/NfeBrasil/Http/Controllers/DataController.php)
- [EmpresaFiscalLookupController.php](../../../Modules/NfeBrasil/Http/Controllers/EmpresaFiscalLookupController.php)
- [ImportRegrasController.php](../../../Modules/NfeBrasil/Http/Controllers/ImportRegrasController.php)
- [InstallController.php](../../../Modules/NfeBrasil/Http/Controllers/InstallController.php)
- [ManifestacaoController.php](../../../Modules/NfeBrasil/Http/Controllers/ManifestacaoController.php)
- [NaturezaOperacaoController.php](../../../Modules/NfeBrasil/Http/Controllers/NaturezaOperacaoController.php)
- [NfeEmissaoController.php](../../../Modules/NfeBrasil/Http/Controllers/NfeEmissaoController.php)
- [NfeInutilizacaoController.php](../../../Modules/NfeBrasil/Http/Controllers/NfeInutilizacaoController.php)
- [NfeLoteController.php](../../../Modules/NfeBrasil/Http/Controllers/NfeLoteController.php)
- [NfeStatusController.php](../../../Modules/NfeBrasil/Http/Controllers/NfeStatusController.php)
- [RevisaoContadorController.php](../../../Modules/NfeBrasil/Http/Controllers/RevisaoContadorController.php)
- [RevisaoContadorLinkController.php](../../../Modules/NfeBrasil/Http/Controllers/RevisaoContadorLinkController.php)
- [SugestaoFiscalController.php](../../../Modules/NfeBrasil/Http/Controllers/SugestaoFiscalController.php)
- [TributacaoController.php](../../../Modules/NfeBrasil/Http/Controllers/TributacaoController.php)

## Requests (validação) — 12

- [AtivarContingenciaRequest.php](../../../Modules/NfeBrasil/Http/Requests/AtivarContingenciaRequest.php)
- [CancelarNfeRequest.php](../../../Modules/NfeBrasil/Http/Requests/CancelarNfeRequest.php)
- [DestroyRegraTributariaRequest.php](../../../Modules/NfeBrasil/Http/Requests/DestroyRegraTributariaRequest.php)
- [ImportRegrasCsvRequest.php](../../../Modules/NfeBrasil/Http/Requests/ImportRegrasCsvRequest.php)
- [RevisaoContadorRequest.php](../../../Modules/NfeBrasil/Http/Requests/RevisaoContadorRequest.php)
- [SimularTributacaoRequest.php](../../../Modules/NfeBrasil/Http/Requests/SimularTributacaoRequest.php)
- [StoreEmissaoRequest.php](../../../Modules/NfeBrasil/Http/Requests/StoreEmissaoRequest.php)
- [SugestaoFiscalRequest.php](../../../Modules/NfeBrasil/Http/Requests/SugestaoFiscalRequest.php)
- [UploadCertificadoRequest.php](../../../Modules/NfeBrasil/Http/Requests/UploadCertificadoRequest.php)
- [UpsertConfigDefaultRequest.php](../../../Modules/NfeBrasil/Http/Requests/UpsertConfigDefaultRequest.php)
- [UpsertNaturezaRequest.php](../../../Modules/NfeBrasil/Http/Requests/UpsertNaturezaRequest.php)
- [UpsertRegraTributariaRequest.php](../../../Modules/NfeBrasil/Http/Requests/UpsertRegraTributariaRequest.php)

## Middleware — 1

- [PermissaoNfe.php](../../../Modules/NfeBrasil/Http/Middleware/PermissaoNfe.php)

## Services — 69

- [CancelamentoFiscalNfeBrasil.php](../../../Modules/NfeBrasil/Services/CancelamentoFiscalNfeBrasil.php)
- [CertificadoService.php](../../../Modules/NfeBrasil/Services/CertificadoService.php)
- [ResolveUfEmitente.php](../../../Modules/NfeBrasil/Services/Concerns/ResolveUfEmitente.php)
- [ContingenciaService.php](../../../Modules/NfeBrasil/Services/ContingenciaService.php)
- [DanfeService.php](../../../Modules/NfeBrasil/Services/DanfeService.php)
- [EmissaoSemRepetir.php](../../../Modules/NfeBrasil/Services/Devolucao/EmissaoSemRepetir.php)
- [LeituraDaNotaDeOrigem.php](../../../Modules/NfeBrasil/Services/Devolucao/LeituraDaNotaDeOrigem.php)
- [DevolucaoCompraService.php](../../../Modules/NfeBrasil/Services/DevolucaoCompraService.php)
- [DevolucaoService.php](../../../Modules/NfeBrasil/Services/DevolucaoService.php)
- [EmpresaFiscalLookupService.php](../../../Modules/NfeBrasil/Services/EmpresaFiscalLookupService.php)
- [EntradaXmlRecusadaException.php](../../../Modules/NfeBrasil/Services/Entrada/EntradaXmlRecusadaException.php)
- [ImportarXmlEntradaService.php](../../../Modules/NfeBrasil/Services/Entrada/ImportarXmlEntradaService.php)
- [LeitorNfeEntrada.php](../../../Modules/NfeBrasil/Services/Entrada/LeitorNfeEntrada.php)
- [FatorRService.php](../../../Modules/NfeBrasil/Services/FatorRService.php)
- [AvisosDaCarta.php](../../../Modules/NfeBrasil/Services/Funcoes/AvisosDaCarta.php)
- [FuncoesDoFiscal.php](../../../Modules/NfeBrasil/Services/Funcoes/FuncoesDoFiscal.php)
- [DistribuicaoDfeService.php](../../../Modules/NfeBrasil/Services/Manifestacao/DistribuicaoDfeService.php)
- [ManifestacaoService.php](../../../Modules/NfeBrasil/Services/Manifestacao/ManifestacaoService.php)
- [ModoContingencia.php](../../../Modules/NfeBrasil/Services/ModoContingencia.php)
- [NotaRecebidaSemManifestacaoSinal.php](../../../Modules/NfeBrasil/Services/Motor/NotaRecebidaSemManifestacaoSinal.php)
- [MotorTributarioService.php](../../../Modules/NfeBrasil/Services/MotorTributarioService.php)
- [NfeCartaCorrecaoService.php](../../../Modules/NfeBrasil/Services/NfeCartaCorrecaoService.php)
- [NfeInutilizacaoService.php](../../../Modules/NfeBrasil/Services/NfeInutilizacaoService.php)
- [NfeService.php](../../../Modules/NfeBrasil/Services/NfeService.php)
- [DpsXml.php](../../../Modules/NfeBrasil/Services/Nfse/DpsXml.php)
- [ListaServicoNacional.php](../../../Modules/NfeBrasil/Services/Nfse/ListaServicoNacional.php)
- [NfseCancelService.php](../../../Modules/NfeBrasil/Services/NfseCancelService.php)
- [AbrasfV204CancelDriver.php](../../../Modules/NfeBrasil/Services/NfseDrivers/AbrasfV204CancelDriver.php)
- [NotaDaVendaNfeBrasil.php](../../../Modules/NfeBrasil/Services/NotaDaVendaNfeBrasil.php)
- [CatalogoDeOperacoes.php](../../../Modules/NfeBrasil/Services/Operacoes/CatalogoDeOperacoes.php)
- [CorrecaoDaRecusa.php](../../../Modules/NfeBrasil/Services/Operacoes/CorrecaoDaRecusa.php)
- [NotaDeOperacao.php](../../../Modules/NfeBrasil/Services/Operacoes/NotaDeOperacao.php)
- [OperacaoEspecial.php](../../../Modules/NfeBrasil/Services/Operacoes/OperacaoEspecial.php)
- [PacoteXmlContadorService.php](../../../Modules/NfeBrasil/Services/PacoteXmlContadorService.php)
- [RetencoesNfseService.php](../../../Modules/NfeBrasil/Services/RetencoesNfseService.php)
- [RetransmissaoNfeBrasil.php](../../../Modules/NfeBrasil/Services/RetransmissaoNfeBrasil.php)
- [SefazConsultaCadastroService.php](../../../Modules/NfeBrasil/Services/SefazConsultaCadastroService.php)
- [SefazStatusRecorder.php](../../../Modules/NfeBrasil/Services/SefazStatusRecorder.php)
- [SeparacaoNotasDaVenda.php](../../../Modules/NfeBrasil/Services/SeparacaoNotasDaVenda.php)
- [CteDoFrete.php](../../../Modules/NfeBrasil/Services/Transporte/CteDoFrete.php)
- [CteEmissao.php](../../../Modules/NfeBrasil/Services/Transporte/CteEmissao.php)
- [DocumentoDeTransporte.php](../../../Modules/NfeBrasil/Services/Transporte/DocumentoDeTransporte.php)
- [MdfeEmissao.php](../../../Modules/NfeBrasil/Services/Transporte/MdfeEmissao.php)
- [TransporteRascunhoService.php](../../../Modules/NfeBrasil/Services/Transporte/TransporteRascunhoService.php)
- [ApuracaoDasService.php](../../../Modules/NfeBrasil/Services/Tributacao/ApuracaoDasService.php)
- [CoerenciaFiscalDoItem.php](../../../Modules/NfeBrasil/Services/Tributacao/CoerenciaFiscalDoItem.php)
- [ConferenciaNaturezaService.php](../../../Modules/NfeBrasil/Services/Tributacao/ConferenciaNaturezaService.php)
- [ContadorService.php](../../../Modules/NfeBrasil/Services/Tributacao/ContadorService.php)
- [FechamentoContadorService.php](../../../Modules/NfeBrasil/Services/Tributacao/FechamentoContadorService.php)
- [GtinCest.php](../../../Modules/NfeBrasil/Services/Tributacao/GtinCest.php)
- [IbsCbsDoItem.php](../../../Modules/NfeBrasil/Services/Tributacao/IbsCbsDoItem.php)
- [ImportRegrasCsvConferencia.php](../../../Modules/NfeBrasil/Services/Tributacao/ImportRegrasCsvConferencia.php)
- [ImportRegrasCsvService.php](../../../Modules/NfeBrasil/Services/Tributacao/ImportRegrasCsvService.php)
- [MudancasDeRegra.php](../../../Modules/NfeBrasil/Services/Tributacao/MudancasDeRegra.php)
- [NaturezaDoProdutoConsulta.php](../../../Modules/NfeBrasil/Services/Tributacao/NaturezaDoProdutoConsulta.php)
- [NaturezaFiscalService.php](../../../Modules/NfeBrasil/Services/Tributacao/NaturezaFiscalService.php)
- [NcmOficial.php](../../../Modules/NfeBrasil/Services/Tributacao/NcmOficial.php)
- [PrecoNaReforma.php](../../../Modules/NfeBrasil/Services/Tributacao/PrecoNaReforma.php)
- [PreviaTributariaDoItem.php](../../../Modules/NfeBrasil/Services/Tributacao/PreviaTributariaDoItem.php)
- [ProdutoFiscalContext.php](../../../Modules/NfeBrasil/Services/Tributacao/ProdutoFiscalContext.php)
- [RevisaoContadorService.php](../../../Modules/NfeBrasil/Services/Tributacao/RevisaoContadorService.php)
- [SaudeFiscalService.php](../../../Modules/NfeBrasil/Services/Tributacao/SaudeFiscalService.php)
- [SimplesNaReforma.php](../../../Modules/NfeBrasil/Services/Tributacao/SimplesNaReforma.php)
- [SugestaoFiscalService.php](../../../Modules/NfeBrasil/Services/Tributacao/SugestaoFiscalService.php)
- [TributacaoTemplateService.php](../../../Modules/NfeBrasil/Services/Tributacao/TributacaoTemplateService.php)
- [TributoCalculado.php](../../../Modules/NfeBrasil/Services/Tributacao/TributoCalculado.php)
- [AvisosAntesDeEmitir.php](../../../Modules/NfeBrasil/Services/Venda/AvisosAntesDeEmitir.php)
- [ComplementosDaNota.php](../../../Modules/NfeBrasil/Services/Venda/ComplementosDaNota.php)
- [DadosDaVendaNaNota.php](../../../Modules/NfeBrasil/Services/Venda/DadosDaVendaNaNota.php)

## Models / Entities — 25

- [NfeBusinessConfig.php](../../../Modules/NfeBrasil/Models/NfeBusinessConfig.php)
- [NfeCertificado.php](../../../Modules/NfeBrasil/Models/NfeCertificado.php)
- [NfeContador.php](../../../Modules/NfeBrasil/Models/NfeContador.php)
- [NfeContadorLink.php](../../../Modules/NfeBrasil/Models/NfeContadorLink.php)
- [NfeCte.php](../../../Modules/NfeBrasil/Models/NfeCte.php)
- [NfeCteRecebido.php](../../../Modules/NfeBrasil/Models/NfeCteRecebido.php)
- [NfeDfeEvento.php](../../../Modules/NfeBrasil/Models/NfeDfeEvento.php)
- [NfeDfeItem.php](../../../Modules/NfeBrasil/Models/NfeDfeItem.php)
- [NfeDfeNsuState.php](../../../Modules/NfeBrasil/Models/NfeDfeNsuState.php)
- [NfeDfeRecebido.php](../../../Modules/NfeBrasil/Models/NfeDfeRecebido.php)
- [NfeEmissao.php](../../../Modules/NfeBrasil/Models/NfeEmissao.php)
- [NfeEvento.php](../../../Modules/NfeBrasil/Models/NfeEvento.php)
- [NfeFiscalRule.php](../../../Modules/NfeBrasil/Models/NfeFiscalRule.php)
- [NfeIcmsUf.php](../../../Modules/NfeBrasil/Models/NfeIcmsUf.php)
- [NfeInutilizacao.php](../../../Modules/NfeBrasil/Models/NfeInutilizacao.php)
- [NfeLocalEmissor.php](../../../Modules/NfeBrasil/Models/NfeLocalEmissor.php)
- [NfeMdfe.php](../../../Modules/NfeBrasil/Models/NfeMdfe.php)
- [NfeNaturezaProduto.php](../../../Modules/NfeBrasil/Models/NfeNaturezaProduto.php)
- [NfeOperacaoFiscal.php](../../../Modules/NfeBrasil/Models/NfeOperacaoFiscal.php)
- [NfeRevisaoContador.php](../../../Modules/NfeBrasil/Models/NfeRevisaoContador.php)
- [NfeSefazStatus.php](../../../Modules/NfeBrasil/Models/NfeSefazStatus.php)
- [NfeSugestaoFiscal.php](../../../Modules/NfeBrasil/Models/NfeSugestaoFiscal.php)
- [NfeTransporteEvento.php](../../../Modules/NfeBrasil/Models/NfeTransporteEvento.php)
- [NfseEmissao.php](../../../Modules/NfeBrasil/Models/NfseEmissao.php)
- [NfseEventoCancelamento.php](../../../Modules/NfeBrasil/Models/NfseEventoCancelamento.php)

## Jobs — 6

- [BuscarDfesRecebidosJob.php](../../../Modules/NfeBrasil/Jobs/BuscarDfesRecebidosJob.php)
- [CancelarNfeJob.php](../../../Modules/NfeBrasil/Jobs/CancelarNfeJob.php)
- [CancelarNfseJob.php](../../../Modules/NfeBrasil/Jobs/CancelarNfseJob.php)
- [EmitirNFSeJob.php](../../../Modules/NfeBrasil/Jobs/EmitirNFSeJob.php)
- [EmitirNfceJob.php](../../../Modules/NfeBrasil/Jobs/EmitirNfceJob.php)
- [RetentarContingenciaJob.php](../../../Modules/NfeBrasil/Jobs/RetentarContingenciaJob.php)

## Events / Listeners — 10

- [FiscalRuleCreated.php](../../../Modules/NfeBrasil/Events/FiscalRuleCreated.php)
- [FiscalRuleDeleted.php](../../../Modules/NfeBrasil/Events/FiscalRuleDeleted.php)
- [FiscalRuleUpdated.php](../../../Modules/NfeBrasil/Events/FiscalRuleUpdated.php)
- [NFCeAutorizada.php](../../../Modules/NfeBrasil/Events/NFCeAutorizada.php)
- [NFeAutorizada.php](../../../Modules/NfeBrasil/Events/NFeAutorizada.php)
- [EmitirNFeAoReceberPagamento.php](../../../Modules/NfeBrasil/Listeners/EmitirNFeAoReceberPagamento.php)
- [EmitirNfceAoFinalizarVenda.php](../../../Modules/NfeBrasil/Listeners/EmitirNfceAoFinalizarVenda.php)
- [EnviarDanfeNFCePorEmail.php](../../../Modules/NfeBrasil/Listeners/EnviarDanfeNFCePorEmail.php)
- [EnviarDanfePorEmail.php](../../../Modules/NfeBrasil/Listeners/EnviarDanfePorEmail.php)
- [SyncFiscalRuleToTaxRate.php](../../../Modules/NfeBrasil/Listeners/SyncFiscalRuleToTaxRate.php)

## Console / Commands — 10

- [AcertarContadorNfceCommand.php](../../../Modules/NfeBrasil/Console/Commands/AcertarContadorNfceCommand.php)
- [AtualizarNcmCommand.php](../../../Modules/NfeBrasil/Console/Commands/AtualizarNcmCommand.php)
- [EnviarXmlContadorCommand.php](../../../Modules/NfeBrasil/Console/Commands/EnviarXmlContadorCommand.php)
- [FuncoesDoFiscalCommand.php](../../../Modules/NfeBrasil/Console/Commands/FuncoesDoFiscalCommand.php)
- [ImportarRegrasCsvCommand.php](../../../Modules/NfeBrasil/Console/Commands/ImportarRegrasCsvCommand.php)
- [MigrateCertFromBusiness.php](../../../Modules/NfeBrasil/Console/Commands/MigrateCertFromBusiness.php)
- [MoverArquivosFiscaisCommand.php](../../../Modules/NfeBrasil/Console/Commands/MoverArquivosFiscaisCommand.php)
- [NfeHealthCommand.php](../../../Modules/NfeBrasil/Console/Commands/NfeHealthCommand.php)
- [PuxarDfesRecebidosCommand.php](../../../Modules/NfeBrasil/Console/Commands/PuxarDfesRecebidosCommand.php)
- [RetentarContingenciaCommand.php](../../../Modules/NfeBrasil/Console/Commands/RetentarContingenciaCommand.php)

## Providers — 2

- [NfeBrasilServiceProvider.php](../../../Modules/NfeBrasil/Providers/NfeBrasilServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/NfeBrasil/Providers/RouteServiceProvider.php)

## Rotas — 2

- [api.php](../../../Modules/NfeBrasil/Routes/api.php)
- [web.php](../../../Modules/NfeBrasil/Routes/web.php)

## Migrations (schema) — 51

- [2026_05_06_002000_create_nfe_certificados_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_06_002000_create_nfe_certificados_table.php)
- [2026_05_06_002001_create_nfe_emissoes_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_06_002001_create_nfe_emissoes_table.php)
- [2026_05_06_002002_create_nfe_eventos_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_06_002002_create_nfe_eventos_table.php)
- [2026_05_06_002003_create_nfe_inutilizacoes_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_06_002003_create_nfe_inutilizacoes_table.php)
- [2026_05_06_010000_create_nfe_fiscal_rules_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_06_010000_create_nfe_fiscal_rules_table.php)
- [2026_05_06_010001_create_nfe_business_configs_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_06_010001_create_nfe_business_configs_table.php)
- [2026_05_06_020000_create_nfe_fiscal_rule_tax_rate_links_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_06_020000_create_nfe_fiscal_rule_tax_rate_links_table.php)
- [2026_05_08_000000_add_auto_emission_enabled_to_nfe_business_configs.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_08_000000_add_auto_emission_enabled_to_nfe_business_configs.php)
- [2026_05_09_100000_create_nfe_dfe_recebidos_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_09_100000_create_nfe_dfe_recebidos_table.php)
- [2026_05_09_100001_create_nfe_dfe_itens_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_09_100001_create_nfe_dfe_itens_table.php)
- [2026_05_09_100002_create_nfe_dfe_eventos_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_09_100002_create_nfe_dfe_eventos_table.php)
- [2026_05_09_100003_create_nfe_dfe_nsu_state_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_09_100003_create_nfe_dfe_nsu_state_table.php)
- [2026_05_10_120000_alter_nfe_emissoes_status_enum_add_enviando_erro_envio.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_10_120000_alter_nfe_emissoes_status_enum_add_enviando_erro_envio.php)
- [2026_05_11_150001_create_nfse_emissoes_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_11_150001_create_nfse_emissoes_table.php)
- [2026_05_12_120000_create_nfse_eventos_cancelamento_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_12_120000_create_nfse_eventos_cancelamento_table.php)
- [2026_05_26_000001_add_ibs_cbs_to_nfe_fiscal_rules.php](../../../Modules/NfeBrasil/Database/Migrations/2026_05_26_000001_add_ibs_cbs_to_nfe_fiscal_rules.php)
- [2026_07_03_000000_add_reforma_tributaria_modo_to_nfe_business_configs.php](../../../Modules/NfeBrasil/Database/Migrations/2026_07_03_000000_add_reforma_tributaria_modo_to_nfe_business_configs.php)
- [2026_09_01_000000_add_contingencia_to_nfe_business_configs.php](../../../Modules/NfeBrasil/Database/Migrations/2026_09_01_000000_add_contingencia_to_nfe_business_configs.php)
- [2026_09_01_000001_add_contingencia_to_nfe_emissoes.php](../../../Modules/NfeBrasil/Database/Migrations/2026_09_01_000001_add_contingencia_to_nfe_emissoes.php)
- [2026_09_01_000002_create_nfe_sefaz_status_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_09_01_000002_create_nfe_sefaz_status_table.php)
- [2026_10_07_000001_create_nfe_operacoes_fiscais_e_vigencia.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_07_000001_create_nfe_operacoes_fiscais_e_vigencia.php)
- [2026_10_07_000002_seed_operacao_venda_padrao.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_07_000002_seed_operacao_venda_padrao.php)
- [2026_10_07_000003_create_nfe_icms_uf_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_07_000003_create_nfe_icms_uf_table.php)
- [2026_10_07_000004_create_nfe_sugestoes_fiscais_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_07_000004_create_nfe_sugestoes_fiscais_table.php)
- [2026_10_07_000005_create_nfe_revisoes_contador_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_07_000005_create_nfe_revisoes_contador_table.php)
- [2026_10_07_000006_create_nfe_contador_links_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_07_000006_create_nfe_contador_links_table.php)
- [2026_10_07_000007_create_nfe_contadores_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_07_000007_create_nfe_contadores_table.php)
- [2026_10_13_000001_add_retencoes_federais_to_nfse_emissoes.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_13_000001_add_retencoes_federais_to_nfse_emissoes.php)
- [2026_10_13_000002_add_ctrib_nac_to_nfse_emissoes.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_13_000002_add_ctrib_nac_to_nfse_emissoes.php)
- [2026_10_14_000001_add_beneficio_fiscal_to_nfe_fiscal_rules.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_14_000001_add_beneficio_fiscal_to_nfe_fiscal_rules.php)
- [2026_10_14_000002_create_nfe_locais_emissores_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_14_000002_create_nfe_locais_emissores_table.php)
- [2026_10_14_000003_create_nfe_naturezas_produto_e_difal_simples.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_14_000003_create_nfe_naturezas_produto_e_difal_simples.php)
- [2026_10_20_000001_add_valor_iss_retido_to_nfse_emissoes.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_20_000001_add_valor_iss_retido_to_nfse_emissoes.php)
- [2026_10_21_000000_add_contingencia_modo_to_nfe_business_configs.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_21_000000_add_contingencia_modo_to_nfe_business_configs.php)
- [2026_10_26_000001_create_nfe_envios_contador_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_26_000001_create_nfe_envios_contador_table.php)
- [2026_10_27_000001_add_entrada_compra_to_nfe_dfe_tables.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_27_000001_add_entrada_compra_to_nfe_dfe_tables.php)
- [2026_10_29_000001_add_crt_to_nfe_locais_emissores.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_29_000001_add_crt_to_nfe_locais_emissores.php)
- [2026_10_29_000002_add_crt_to_nfe_fiscal_rules.php](../../../Modules/NfeBrasil/Database/Migrations/2026_10_29_000002_add_crt_to_nfe_fiscal_rules.php)
- [2026_11_04_000001_add_cnpj_destinatario_to_nfe_dfe_recebidos.php](../../../Modules/NfeBrasil/Database/Migrations/2026_11_04_000001_add_cnpj_destinatario_to_nfe_dfe_recebidos.php)
- [2026_11_10_000001_add_proxima_consulta_em_to_nfe_dfe_nsu_state.php](../../../Modules/NfeBrasil/Database/Migrations/2026_11_10_000001_add_proxima_consulta_em_to_nfe_dfe_nsu_state.php)
- [2026_11_10_000001_grant_nfebrasil_emit_manage_to_sellers.php](../../../Modules/NfeBrasil/Database/Migrations/2026_11_10_000001_grant_nfebrasil_emit_manage_to_sellers.php)
- [2026_11_13_000001_add_cst_pis_cofins_to_nfe_fiscal_rules.php](../../../Modules/NfeBrasil/Database/Migrations/2026_11_13_000001_add_cst_pis_cofins_to_nfe_fiscal_rules.php)
- [2026_11_15_000001_add_campos_da_tela_naturezas_to_nfe_operacoes_fiscais.php](../../../Modules/NfeBrasil/Database/Migrations/2026_11_15_000001_add_campos_da_tela_naturezas_to_nfe_operacoes_fiscais.php)
- [2026_11_15_000002_add_config_tela_to_nfe_operacoes_fiscais.php](../../../Modules/NfeBrasil/Database/Migrations/2026_11_15_000002_add_config_tela_to_nfe_operacoes_fiscais.php)
- [2026_11_19_000001_add_email_danfe_por_empresa_to_nfe_business_configs.php](../../../Modules/NfeBrasil/Database/Migrations/2026_11_19_000001_add_email_danfe_por_empresa_to_nfe_business_configs.php)
- [2026_12_17_000000_liga_reforma_tributaria_para_todas_as_empresas.php](../../../Modules/NfeBrasil/Database/Migrations/2026_12_17_000000_liga_reforma_tributaria_para_todas_as_empresas.php)
- [2026_12_21_000001_create_nfe_transporte_tables.php](../../../Modules/NfeBrasil/Database/Migrations/2026_12_21_000001_create_nfe_transporte_tables.php)
- [2026_12_22_000000_segura_reforma_tributaria_ate_marco.php](../../../Modules/NfeBrasil/Database/Migrations/2026_12_22_000000_segura_reforma_tributaria_ate_marco.php)
- [2026_12_24_180000_create_nfe_ncm_oficial_table.php](../../../Modules/NfeBrasil/Database/Migrations/2026_12_24_180000_create_nfe_ncm_oficial_table.php)
- [2026_12_24_210000_add_inss_irrf_e_declarado_to_nfse_emissoes.php](../../../Modules/NfeBrasil/Database/Migrations/2026_12_24_210000_add_inss_irrf_e_declarado_to_nfse_emissoes.php)
- [2026_12_25_010000_add_transmissao_to_nfe_transporte.php](../../../Modules/NfeBrasil/Database/Migrations/2026_12_25_010000_add_transmissao_to_nfe_transporte.php)

## Seeders — 2

- [NfeBrasilDatabaseSeeder.php](../../../Modules/NfeBrasil/Database/Seeders/NfeBrasilDatabaseSeeder.php)
- [NfeIcmsUfSeeder.php](../../../Modules/NfeBrasil/Database/Seeders/NfeIcmsUfSeeder.php)

## Config — 2

- [config.php](../../../Modules/NfeBrasil/Config/config.php)
- [retention.php](../../../Modules/NfeBrasil/Config/retention.php)

## Views (Blade) — 3

- [revisao.blade.php](../../../Modules/NfeBrasil/Resources/views/contador/revisao.blade.php)
- [danfe-html.blade.php](../../../Modules/NfeBrasil/Resources/views/mail/danfe-html.blade.php)
- [danfe-text.blade.php](../../../Modules/NfeBrasil/Resources/views/mail/danfe-text.blade.php)

## Telas (Inertia/React) — 6

- [Index.tsx](../../../resources/js/Pages/NfeBrasil/Manifestacao/Index.tsx)
- [NfceStatus.tsx](../../../resources/js/Pages/NfeBrasil/Transactions/NfceStatus.tsx)
- [ConfigDefault.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/ConfigDefault.tsx)
- [ImportCsv.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/ImportCsv.tsx)
- [Index.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/Index.tsx)
- [RegraForm.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/RegraForm.tsx)

## Componentes / apoio de tela — 11

- [LinkedFornecedor.tsx](../../../resources/js/Pages/NfeBrasil/Manifestacao/_components/LinkedFornecedor.tsx)
- [LinkedHistorico.tsx](../../../resources/js/Pages/NfeBrasil/Manifestacao/_components/LinkedHistorico.tsx)
- [LinkedItens.tsx](../../../resources/js/Pages/NfeBrasil/Manifestacao/_components/LinkedItens.tsx)
- [ConfigurarPeloCertificado.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/ConfigurarPeloCertificado.tsx)
- [ComoFicaNoLancamento.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/Naturezas/ComoFicaNoLancamento.tsx)
- [EditorCampos.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/Naturezas/EditorCampos.tsx)
- [ImportarNota.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/Naturezas/ImportarNota.tsx)
- [NaturezaEditor.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/Naturezas/NaturezaEditor.tsx)
- [NaturezasSecao.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/Naturezas/NaturezasSecao.tsx)
- [SaudeFiscal.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/SaudeFiscal.tsx)
- [SimuladorNota.tsx](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/SimuladorNota.tsx)

## Charters (lei da tela) — 6

- [Index.charter.md](../../../resources/js/Pages/NfeBrasil/Manifestacao/Index.charter.md)
- [NfceStatus.charter.md](../../../resources/js/Pages/NfeBrasil/Transactions/NfceStatus.charter.md)
- [ConfigDefault.charter.md](../../../resources/js/Pages/NfeBrasil/Tributacao/ConfigDefault.charter.md)
- [ImportCsv.charter.md](../../../resources/js/Pages/NfeBrasil/Tributacao/ImportCsv.charter.md)
- [Index.charter.md](../../../resources/js/Pages/NfeBrasil/Tributacao/Index.charter.md)
- [RegraForm.charter.md](../../../resources/js/Pages/NfeBrasil/Tributacao/RegraForm.charter.md)

## Casos (contrato UC) — 6

- [Index.casos.md](../../../resources/js/Pages/NfeBrasil/Manifestacao/Index.casos.md)
- [NfceStatus.casos.md](../../../resources/js/Pages/NfeBrasil/Transactions/NfceStatus.casos.md)
- [ConfigDefault.casos.md](../../../resources/js/Pages/NfeBrasil/Tributacao/ConfigDefault.casos.md)
- [ImportCsv.casos.md](../../../resources/js/Pages/NfeBrasil/Tributacao/ImportCsv.casos.md)
- [Index.casos.md](../../../resources/js/Pages/NfeBrasil/Tributacao/Index.casos.md)
- [RegraForm.casos.md](../../../resources/js/Pages/NfeBrasil/Tributacao/RegraForm.casos.md)

## Testes (Pest) — 157

- 156 em [Modules/NfeBrasil/Tests/Feature/](../../../Modules/NfeBrasil/Tests/Feature)
- 1 em [Modules/NfeBrasil/Tests/Support/](../../../Modules/NfeBrasil/Tests/Support)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 67

- [.gitkeep](../../../Modules/NfeBrasil/Config/.gitkeep)
- [.gitkeep](../../../Modules/NfeBrasil/Console/.gitkeep)
- [NfseCancelDriverInterface.php](../../../Modules/NfeBrasil/Contracts/NfseCancelDriverInterface.php)
- [.gitkeep](../../../Modules/NfeBrasil/Database/Migrations/.gitkeep)
- [.gitkeep](../../../Modules/NfeBrasil/Database/Seeders/.gitkeep)
- [.gitkeep](../../../Modules/NfeBrasil/Database/factories/.gitkeep)
- [.gitkeep](../../../Modules/NfeBrasil/Entities/.gitkeep)
- [AliquotaInternaNaoCadastradaException.php](../../../Modules/NfeBrasil/Exceptions/AliquotaInternaNaoCadastradaException.php)
- [ContingenciaException.php](../../../Modules/NfeBrasil/Exceptions/ContingenciaException.php)
- [NaturezaDoLancamentoInvalidaException.php](../../../Modules/NfeBrasil/Exceptions/NaturezaDoLancamentoInvalidaException.php)
- [NcmObrigatorioException.php](../../../Modules/NfeBrasil/Exceptions/NcmObrigatorioException.php)
- [NcmPadraoAusenteException.php](../../../Modules/NfeBrasil/Exceptions/NcmPadraoAusenteException.php)
- [TributacaoNaoConfiguradaException.php](../../../Modules/NfeBrasil/Exceptions/TributacaoNaoConfiguradaException.php)
- [VendaNaoFechadaException.php](../../../Modules/NfeBrasil/Exceptions/VendaNaoFechadaException.php)
- [.gitkeep](../../../Modules/NfeBrasil/Http/Controllers/.gitkeep)
- [.gitkeep](../../../Modules/NfeBrasil/Http/Middleware/.gitkeep)
- [.gitkeep](../../../Modules/NfeBrasil/Http/Requests/.gitkeep)
- [DanfeNotaFiscalMail.php](../../../Modules/NfeBrasil/Mail/DanfeNotaFiscalMail.php)
- [PacoteXmlContadorMail.php](../../../Modules/NfeBrasil/Mail/PacoteXmlContadorMail.php)
- [RevisaoContadorMail.php](../../../Modules/NfeBrasil/Mail/RevisaoContadorMail.php)
- [.gitkeep](../../../Modules/NfeBrasil/Providers/.gitkeep)
- [.gitkeep](../../../Modules/NfeBrasil/Resources/assets/.gitkeep)
- [app.js](../../../Modules/NfeBrasil/Resources/assets/js/app.js)
- [app.scss](../../../Modules/NfeBrasil/Resources/assets/sass/app.scss)
- [lista-servico-nacional-v1.01.json](../../../Modules/NfeBrasil/Resources/data/nfse/lista-servico-nacional-v1.01.json)
- [.gitkeep](../../../Modules/NfeBrasil/Resources/lang/.gitkeep)
- [nfebrasil.php](../../../Modules/NfeBrasil/Resources/lang/pt-BR/nfebrasil.php)
- [DPS_v1.01.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.01/DPS_v1.01.xsd)
- [README.md](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.01/README.md)
- [pedRegEvento_v1.01.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.01/pedRegEvento_v1.01.xsd)
- [tiposComplexos_v1.01.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.01/tiposComplexos_v1.01.xsd)
- [tiposEventos_v1.01.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.01/tiposEventos_v1.01.xsd)
- [tiposSimples_v1.01.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.01/tiposSimples_v1.01.xsd)
- [xmldsig-core-schema.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.01/xmldsig-core-schema.xsd)
- [DPS_v1.02.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.02/DPS_v1.02.xsd)
- [README.md](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.02/README.md)
- [pedRegEvento_v1.02.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.02/pedRegEvento_v1.02.xsd)
- [tiposComplexos_v1.02.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.02/tiposComplexos_v1.02.xsd)
- [tiposEventos_v1.02.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.02/tiposEventos_v1.02.xsd)
- [tiposSimples_v1.02.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.02/tiposSimples_v1.02.xsd)
- [xmldsig-core-schema.xsd](../../../Modules/NfeBrasil/Resources/schemas/nfse/v1.02/xmldsig-core-schema.xsd)
- [comercio-atacado-simples-sp.php](../../../Modules/NfeBrasil/Resources/templates/comercio-atacado-simples-sp.php)
- [comercio-varejo-presumido-sp.php](../../../Modules/NfeBrasil/Resources/templates/comercio-varejo-presumido-sp.php)
- [comercio-varejo-real-sp.php](../../../Modules/NfeBrasil/Resources/templates/comercio-varejo-real-sp.php)
- [comercio-varejo-simples-mg.php](../../../Modules/NfeBrasil/Resources/templates/comercio-varejo-simples-mg.php)
- [comercio-varejo-simples-rj.php](../../../Modules/NfeBrasil/Resources/templates/comercio-varejo-simples-rj.php)
- [comercio-varejo-simples-rs.php](../../../Modules/NfeBrasil/Resources/templates/comercio-varejo-simples-rs.php)
- [comercio-varejo-simples-sc.php](../../../Modules/NfeBrasil/Resources/templates/comercio-varejo-simples-sc.php)
- [comercio-varejo-simples-sp.php](../../../Modules/NfeBrasil/Resources/templates/comercio-varejo-simples-sp.php)
- [industria-grafica-presumido-sp.php](../../../Modules/NfeBrasil/Resources/templates/industria-grafica-presumido-sp.php)
- [industria-grafica-simples-sp.php](../../../Modules/NfeBrasil/Resources/templates/industria-grafica-simples-sp.php)
- [mei-varejo-sp.php](../../../Modules/NfeBrasil/Resources/templates/mei-varejo-sp.php)
- [.gitkeep](../../../Modules/NfeBrasil/Resources/views/.gitkeep)
- [revisao.charter.md](../../../Modules/NfeBrasil/Resources/views/contador/revisao.charter.md)
- [.gitkeep](../../../Modules/NfeBrasil/Routes/.gitkeep)
- [AmbienteDoEmitente.php](../../../Modules/NfeBrasil/Support/AmbienteDoEmitente.php)
- [ArquivoFiscal.php](../../../Modules/NfeBrasil/Support/ArquivoFiscal.php)
- [CnpjDoEmitente.php](../../../Modules/NfeBrasil/Support/CnpjDoEmitente.php)
- [NotaDeTeste.php](../../../Modules/NfeBrasil/Support/NotaDeTeste.php)
- [.gitkeep](../../../Modules/NfeBrasil/Tests/Feature/.gitkeep)
- [.gitkeep](../../../Modules/NfeBrasil/Tests/Unit/.gitkeep)
- [composer.json](../../../Modules/NfeBrasil/composer.json)
- [module.json](../../../Modules/NfeBrasil/module.json)
- [SCOPE.md](../../../memory/requisitos/NfeBrasil/SCOPE.md)
- [importarXml.ts](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/Naturezas/importarXml.ts)
- [lancamento.ts](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/Naturezas/lancamento.ts)
- [natureza.ts](../../../resources/js/Pages/NfeBrasil/Tributacao/_components/Naturezas/natureza.ts)
