---
name: "SUPERFÍCIE — Associacoes"
description: "Índice GERADO dos artefatos do módulo Associacoes reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Associacoes
---

# 🗺️ Superfície de código — Associacoes

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Associacoes --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Associacoes/**` + `resources/js/Pages/Associacoes/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 317 arquivos em 18 papéis.

## Controllers — 35

- [AssembleiasController.php](../../../Modules/Associacoes/Http/Controllers/AssembleiasController.php)
- [AssociacoesController.php](../../../Modules/Associacoes/Http/Controllers/AssociacoesController.php)
- [AssociadasController.php](../../../Modules/Associacoes/Http/Controllers/AssociadasController.php)
- [AtividadesController.php](../../../Modules/Associacoes/Http/Controllers/AtividadesController.php)
- [CadastroPeloLinkController.php](../../../Modules/Associacoes/Http/Controllers/CadastroPeloLinkController.php)
- [CadastroVivaFibroController.php](../../../Modules/Associacoes/Http/Controllers/CadastroVivaFibroController.php)
- [CarteirinhaController.php](../../../Modules/Associacoes/Http/Controllers/CarteirinhaController.php)
- [ConferenciaDoLaudoController.php](../../../Modules/Associacoes/Http/Controllers/ConferenciaDoLaudoController.php)
- [ConferirCarteirinhaController.php](../../../Modules/Associacoes/Http/Controllers/ConferirCarteirinhaController.php)
- [ConferirVoucherController.php](../../../Modules/Associacoes/Http/Controllers/ConferirVoucherController.php)
- [ContratoOperadorController.php](../../../Modules/Associacoes/Http/Controllers/ContratoOperadorController.php)
- [DataController.php](../../../Modules/Associacoes/Http/Controllers/DataController.php)
- [DocumentosAssociacaoController.php](../../../Modules/Associacoes/Http/Controllers/DocumentosAssociacaoController.php)
- [DossieController.php](../../../Modules/Associacoes/Http/Controllers/DossieController.php)
- [EmpresasDaRedeController.php](../../../Modules/Associacoes/Http/Controllers/EmpresasDaRedeController.php)
- [EntidadeDossieController.php](../../../Modules/Associacoes/Http/Controllers/EntidadeDossieController.php)
- [GestaoDaAssociacaoController.php](../../../Modules/Associacoes/Http/Controllers/GestaoDaAssociacaoController.php)
- [ImportarAssociadosController.php](../../../Modules/Associacoes/Http/Controllers/ImportarAssociadosController.php)
- [InicioController.php](../../../Modules/Associacoes/Http/Controllers/InicioController.php)
- [InstallController.php](../../../Modules/Associacoes/Http/Controllers/InstallController.php)
- [MensalidadesController.php](../../../Modules/Associacoes/Http/Controllers/MensalidadesController.php)
- [PacienteDossieController.php](../../../Modules/Associacoes/Http/Controllers/PacienteDossieController.php)
- [PainelController.php](../../../Modules/Associacoes/Http/Controllers/PainelController.php)
- [PainelDaParceriaController.php](../../../Modules/Associacoes/Http/Controllers/PainelDaParceriaController.php)
- [ParaOAssociadoController.php](../../../Modules/Associacoes/Http/Controllers/ParaOAssociadoController.php)
- [PortalAposentadoriaController.php](../../../Modules/Associacoes/Http/Controllers/PortalAposentadoriaController.php)
- [PortalAssociadaController.php](../../../Modules/Associacoes/Http/Controllers/PortalAssociadaController.php)
- [PortalDocumentosController.php](../../../Modules/Associacoes/Http/Controllers/PortalDocumentosController.php)
- [PortalExtrasController.php](../../../Modules/Associacoes/Http/Controllers/PortalExtrasController.php)
- [PortalLinkController.php](../../../Modules/Associacoes/Http/Controllers/PortalLinkController.php)
- [PortalProfissionaisController.php](../../../Modules/Associacoes/Http/Controllers/PortalProfissionaisController.php)
- [ProcessosController.php](../../../Modules/Associacoes/Http/Controllers/ProcessosController.php)
- [ProfissionaisDoAssociadoController.php](../../../Modules/Associacoes/Http/Controllers/ProfissionaisDoAssociadoController.php)
- [RedePrivadaController.php](../../../Modules/Associacoes/Http/Controllers/RedePrivadaController.php)
- [RelatoriosController.php](../../../Modules/Associacoes/Http/Controllers/RelatoriosController.php)

## Middleware — 1

- [AssociacoesLiberado.php](../../../Modules/Associacoes/Http/Middleware/AssociacoesLiberado.php)

## Services — 57

- [AgregadoDaPlataforma.php](../../../Modules/Associacoes/Services/AgregadoDaPlataforma.php)
- [AlcanceMrosc.php](../../../Modules/Associacoes/Services/AlcanceMrosc.php)
- [AparelhosDaAssociada.php](../../../Modules/Associacoes/Services/AparelhosDaAssociada.php)
- [AssembleiasDaAssociacao.php](../../../Modules/Associacoes/Services/AssembleiasDaAssociacao.php)
- [AssociacoesAcesso.php](../../../Modules/Associacoes/Services/AssociacoesAcesso.php)
- [AssociadosNaBusca.php](../../../Modules/Associacoes/Services/AssociadosNaBusca.php)
- [AtivarEntidade.php](../../../Modules/Associacoes/Services/AtivarEntidade.php)
- [AtividadesDaAssociacao.php](../../../Modules/Associacoes/Services/AtividadesDaAssociacao.php)
- [AulasEmGrupo.php](../../../Modules/Associacoes/Services/AulasEmGrupo.php)
- [AvisosDoAssociado.php](../../../Modules/Associacoes/Services/AvisosDoAssociado.php)
- [BibliotecaDeLeis.php](../../../Modules/Associacoes/Services/BibliotecaDeLeis.php)
- [CadastroPeloLink.php](../../../Modules/Associacoes/Services/CadastroPeloLink.php)
- [CadastroVivaFibro.php](../../../Modules/Associacoes/Services/CadastroVivaFibro.php)
- [CarteirinhaConferivel.php](../../../Modules/Associacoes/Services/CarteirinhaConferivel.php)
- [CatalogoDeDocumentos.php](../../../Modules/Associacoes/Services/CatalogoDeDocumentos.php)
- [CobrancaVivaFibro.php](../../../Modules/Associacoes/Services/CobrancaVivaFibro.php)
- [CompletarDossies.php](../../../Modules/Associacoes/Services/CompletarDossies.php)
- [ConferenciaDoLaudoDaAssociada.php](../../../Modules/Associacoes/Services/ConferenciaDoLaudoDaAssociada.php)
- [Consentimentos.php](../../../Modules/Associacoes/Services/Consentimentos.php)
- [ContratoDeOperador.php](../../../Modules/Associacoes/Services/ContratoDeOperador.php)
- [DescontosDaAssociacao.php](../../../Modules/Associacoes/Services/DescontosDaAssociacao.php)
- [DocumentosDaAssociacao.php](../../../Modules/Associacoes/Services/DocumentosDaAssociacao.php)
- [DossieDaEntidade.php](../../../Modules/Associacoes/Services/DossieDaEntidade.php)
- [EmpresaDaAssociacao.php](../../../Modules/Associacoes/Services/EmpresaDaAssociacao.php)
- [EntidadesDaPlataforma.php](../../../Modules/Associacoes/Services/EntidadesDaPlataforma.php)
- [EtapaDoLaudoDaAssociada.php](../../../Modules/Associacoes/Services/EtapaDoLaudoDaAssociada.php)
- [FichaDoAssociado.php](../../../Modules/Associacoes/Services/FichaDoAssociado.php)
- [FonteDoAssociado.php](../../../Modules/Associacoes/Services/FonteDoAssociado.php)
- [GerenteNoDossie.php](../../../Modules/Associacoes/Services/GerenteNoDossie.php)
- [ImportarAssociados.php](../../../Modules/Associacoes/Services/ImportarAssociados.php)
- [ImportarGerente.php](../../../Modules/Associacoes/Services/ImportarGerente.php)
- [ImportarPesquisaSc.php](../../../Modules/Associacoes/Services/ImportarPesquisaSc.php)
- [InicioDaAssociacao.php](../../../Modules/Associacoes/Services/InicioDaAssociacao.php)
- [LinkDoAppDaAssociada.php](../../../Modules/Associacoes/Services/LinkDoAppDaAssociada.php)
- [MascaraCelular.php](../../../Modules/Associacoes/Services/MascaraCelular.php)
- [MensalidadesDaAssociada.php](../../../Modules/Associacoes/Services/MensalidadesDaAssociada.php)
- [MinhaAposentadoria.php](../../../Modules/Associacoes/Services/MinhaAposentadoria.php)
- [MotorDeProcessos.php](../../../Modules/Associacoes/Services/MotorDeProcessos.php)
- [NegativasDosPedidos.php](../../../Modules/Associacoes/Services/NegativasDosPedidos.php)
- [PedidoDeCarteirinha.php](../../../Modules/Associacoes/Services/PedidoDeCarteirinha.php)
- [PendenciaDiretoria.php](../../../Modules/Associacoes/Services/PendenciaDiretoria.php)
- [PendenciasDaRede.php](../../../Modules/Associacoes/Services/PendenciasDaRede.php)
- [PesquisaDeNivel.php](../../../Modules/Associacoes/Services/PesquisaDeNivel.php)
- [PesquisasDaAssociacao.php](../../../Modules/Associacoes/Services/PesquisasDaAssociacao.php)
- [PlanoDaAssociacao.php](../../../Modules/Associacoes/Services/PlanoDaAssociacao.php)
- [AutorizacoesDaAssociacao.php](../../../Modules/Associacoes/Services/Portal/AutorizacoesDaAssociacao.php)
- [CartaoDaAssociacao.php](../../../Modules/Associacoes/Services/Portal/CartaoDaAssociacao.php)
- [EntradaDaAssociada.php](../../../Modules/Associacoes/Services/Portal/EntradaDaAssociada.php)
- [PortaDaAssociada.php](../../../Modules/Associacoes/Services/Portal/PortaDaAssociada.php)
- [PortalAssociadaService.php](../../../Modules/Associacoes/Services/PortalAssociadaService.php)
- [PortalDoAssociado.php](../../../Modules/Associacoes/Services/PortalDoAssociado.php)
- [PrioridadeDaEntidade.php](../../../Modules/Associacoes/Services/PrioridadeDaEntidade.php)
- [ProntidaoDaRede.php](../../../Modules/Associacoes/Services/ProntidaoDaRede.php)
- [ProntidaoDasCertidoes.php](../../../Modules/Associacoes/Services/ProntidaoDasCertidoes.php)
- [TabelaDoParceiro.php](../../../Modules/Associacoes/Services/TabelaDoParceiro.php)
- [VinculoDaAssociacao.php](../../../Modules/Associacoes/Services/VinculoDaAssociacao.php)
- [VouchersDosParceiros.php](../../../Modules/Associacoes/Services/VouchersDosParceiros.php)

## Models / Entities — 26

- [AceiteContratoOperador.php](../../../Modules/Associacoes/Entities/AceiteContratoOperador.php)
- [AparelhoDaAssociada.php](../../../Modules/Associacoes/Entities/AparelhoDaAssociada.php)
- [Aposentadoria.php](../../../Modules/Associacoes/Entities/Aposentadoria.php)
- [Assembleia.php](../../../Modules/Associacoes/Entities/Assembleia.php)
- [Associacao.php](../../../Modules/Associacoes/Entities/Associacao.php)
- [Associada.php](../../../Modules/Associacoes/Entities/Associada.php)
- [Atividade.php](../../../Modules/Associacoes/Entities/Atividade.php)
- [Aula.php](../../../Modules/Associacoes/Entities/Aula.php)
- [AulaAvaliacao.php](../../../Modules/Associacoes/Entities/AulaAvaliacao.php)
- [AulaInscricao.php](../../../Modules/Associacoes/Entities/AulaInscricao.php)
- [ConferenciaDoLaudo.php](../../../Modules/Associacoes/Entities/ConferenciaDoLaudo.php)
- [ConfirmacaoAssembleia.php](../../../Modules/Associacoes/Entities/ConfirmacaoAssembleia.php)
- [ConsentimentoAssociada.php](../../../Modules/Associacoes/Entities/ConsentimentoAssociada.php)
- [DocumentoAssociacao.php](../../../Modules/Associacoes/Entities/DocumentoAssociacao.php)
- [Lembrete.php](../../../Modules/Associacoes/Entities/Lembrete.php)
- [NegativaDoPedido.php](../../../Modules/Associacoes/Entities/NegativaDoPedido.php)
- [ParceiroExame.php](../../../Modules/Associacoes/Entities/ParceiroExame.php)
- [Pesquisa.php](../../../Modules/Associacoes/Entities/Pesquisa.php)
- [PesquisaResposta.php](../../../Modules/Associacoes/Entities/PesquisaResposta.php)
- [PortalAssociada.php](../../../Modules/Associacoes/Entities/PortalAssociada.php)
- [PresencaAssembleia.php](../../../Modules/Associacoes/Entities/PresencaAssembleia.php)
- [Processo.php](../../../Modules/Associacoes/Entities/Processo.php)
- [ProcessoEvento.php](../../../Modules/Associacoes/Entities/ProcessoEvento.php)
- [ProcessoModelo.php](../../../Modules/Associacoes/Entities/ProcessoModelo.php)
- [Representante.php](../../../Modules/Associacoes/Entities/Representante.php)
- [Voucher.php](../../../Modules/Associacoes/Entities/Voucher.php)

## Jobs — 1

- [ProcessarCadastroPeloLink.php](../../../Modules/Associacoes/Jobs/ProcessarCadastroPeloLink.php)

## Events / Listeners — 1

- [EmitirNfseDaMensalidadeVivaFibro.php](../../../Modules/Associacoes/Listeners/EmitirNfseDaMensalidadeVivaFibro.php)

## Console / Commands — 7

- [AvisosDoAssociadoCommand.php](../../../Modules/Associacoes/Console/AvisosDoAssociadoCommand.php)
- [CompletarDossiesCommand.php](../../../Modules/Associacoes/Console/CompletarDossiesCommand.php)
- [DemoRedeCommand.php](../../../Modules/Associacoes/Console/DemoRedeCommand.php)
- [ImportarDocumentosCommand.php](../../../Modules/Associacoes/Console/ImportarDocumentosCommand.php)
- [ImportarPesquisaScCommand.php](../../../Modules/Associacoes/Console/ImportarPesquisaScCommand.php)
- [SemearRedeCommand.php](../../../Modules/Associacoes/Console/SemearRedeCommand.php)
- [VivaFibroCicloCommand.php](../../../Modules/Associacoes/Console/VivaFibroCicloCommand.php)

## Providers — 2

- [AssociacoesServiceProvider.php](../../../Modules/Associacoes/Providers/AssociacoesServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Associacoes/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Associacoes/Routes/web.php)

## Migrations (schema) — 25

- [2026_11_13_000001_create_assoc_tables.php](../../../Modules/Associacoes/Database/Migrations/2026_11_13_000001_create_assoc_tables.php)
- [2026_11_13_000060_create_assoc_portal_tokens_table.php](../../../Modules/Associacoes/Database/Migrations/2026_11_13_000060_create_assoc_portal_tokens_table.php)
- [2026_12_01_000001_add_fundada_em_to_assoc_associacoes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_01_000001_add_fundada_em_to_assoc_associacoes.php)
- [2026_12_02_000001_create_assoc_dossie_tables.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000001_create_assoc_dossie_tables.php)
- [2026_12_02_000002_add_empresa_id_to_assoc_associacoes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000002_add_empresa_id_to_assoc_associacoes.php)
- [2026_12_02_000003_add_assinatura_id_to_assoc_associacoes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000003_add_assinatura_id_to_assoc_associacoes.php)
- [2026_12_02_000004_create_assoc_carteirinhas_table.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000004_create_assoc_carteirinhas_table.php)
- [2026_12_02_000005_add_adesao_to_assoc_associacoes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000005_add_adesao_to_assoc_associacoes.php)
- [2026_12_02_000006_add_mensalidade_to_assoc_associacoes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000006_add_mensalidade_to_assoc_associacoes.php)
- [2026_12_02_000007_create_assoc_assembleias_tables.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000007_create_assoc_assembleias_tables.php)
- [2026_12_02_000008_add_gestao_da_associacao_tables.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000008_add_gestao_da_associacao_tables.php)
- [2026_12_03_000001_create_assoc_avisos_table.php](../../../Modules/Associacoes/Database/Migrations/2026_12_03_000001_create_assoc_avisos_table.php)
- [2026_12_03_000101_add_ativacao_to_assoc_mapa.php](../../../Modules/Associacoes/Database/Migrations/2026_12_03_000101_add_ativacao_to_assoc_mapa.php)
- [2026_12_03_000201_add_gestao_completa_to_assoc.php](../../../Modules/Associacoes/Database/Migrations/2026_12_03_000201_add_gestao_completa_to_assoc.php)
- [2026_12_03_000301_corrige_ciclo_dos_planos_vivafibro.php](../../../Modules/Associacoes/Database/Migrations/2026_12_03_000301_corrige_ciclo_dos_planos_vivafibro.php)
- [2026_12_03_100001_add_cadastro_codigo_to_assoc_associacoes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_03_100001_add_cadastro_codigo_to_assoc_associacoes.php)
- [2026_12_03_100002_create_assoc_cadastros_pendentes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_03_100002_create_assoc_cadastros_pendentes.php)
- [2026_12_03_200001_create_assoc_atividades_table.php](../../../Modules/Associacoes/Database/Migrations/2026_12_03_200001_create_assoc_atividades_table.php)
- [2026_12_04_000001_create_assoc_portal_devices_table.php](../../../Modules/Associacoes/Database/Migrations/2026_12_04_000001_create_assoc_portal_devices_table.php)
- [2026_12_04_100001_create_assoc_aposentadoria_table.php](../../../Modules/Associacoes/Database/Migrations/2026_12_04_100001_create_assoc_aposentadoria_table.php)
- [2026_12_04_300001_create_assoc_motor_documentos_processos.php](../../../Modules/Associacoes/Database/Migrations/2026_12_04_300001_create_assoc_motor_documentos_processos.php)
- [2026_12_04_400001_add_gestao_parcerias_e_extras_to_assoc.php](../../../Modules/Associacoes/Database/Migrations/2026_12_04_400001_add_gestao_parcerias_e_extras_to_assoc.php)
- [2026_12_05_100001_add_token_app_to_assoc_portal_tokens.php](../../../Modules/Associacoes/Database/Migrations/2026_12_05_100001_add_token_app_to_assoc_portal_tokens.php)
- [2026_12_08_100001_add_vouchers_dos_parceiros_to_assoc.php](../../../Modules/Associacoes/Database/Migrations/2026_12_08_100001_add_vouchers_dos_parceiros_to_assoc.php)
- [2026_12_08_150001_add_uso_to_assoc_vouchers.php](../../../Modules/Associacoes/Database/Migrations/2026_12_08_150001_add_uso_to_assoc_vouchers.php)

## Config — 1

- [config.php](../../../Modules/Associacoes/Config/config.php)

## Views (Blade) — 8

- [conferir-carteirinha.blade.php](../../../Modules/Associacoes/Resources/views/conferir-carteirinha.blade.php)
- [conferir-voucher.blade.php](../../../Modules/Associacoes/Resources/views/conferir-voucher.blade.php)
- [painel-parceria.blade.php](../../../Modules/Associacoes/Resources/views/painel-parceria.blade.php)
- [ata-assembleia.blade.php](../../../Modules/Associacoes/Resources/views/pdf/ata-assembleia.blade.php)
- [dossie-entidade.blade.php](../../../Modules/Associacoes/Resources/views/pdf/dossie-entidade.blade.php)
- [relatorio-atividades-mes.blade.php](../../../Modules/Associacoes/Resources/views/pdf/relatorio-atividades-mes.blade.php)
- [relatorio-atividades.blade.php](../../../Modules/Associacoes/Resources/views/pdf/relatorio-atividades.blade.php)
- [voucher.blade.php](../../../Modules/Associacoes/Resources/views/voucher.blade.php)

## Telas (Inertia/React) — 28

- [Assembleias.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Assembleias.tsx)
- [Associadas.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx)
- [Atividades.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Atividades.tsx)
- [CadastroPeloLink.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/CadastroPeloLink.tsx)
- [ContratoOperador.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/ContratoOperador.tsx)
- [Documentos.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Documentos.tsx)
- [Dossie.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.tsx)
- [Empresas.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas.tsx)
- [Entidade.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Entidade.tsx)
- [EntidadeDossie.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/EntidadeDossie.tsx)
- [Importar.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Importar.tsx)
- [Index.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Index.tsx)
- [Inicio.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Inicio.tsx)
- [Leis.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Leis.tsx)
- [Lembretes.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Lembretes.tsx)
- [Mapa.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.tsx)
- [Mensalidades.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Mensalidades.tsx)
- [Paciente.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.tsx)
- [ParaOAssociado.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/ParaOAssociado.tsx)
- [Processos.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Processos.tsx)
- [Cadastro.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Cadastro.tsx)
- [DaAssociacao.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/DaAssociacao.tsx)
- [Membro.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.tsx)
- [MeusDocumentos.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusDocumentos.tsx)
- [MeusProfissionais.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusProfissionais.tsx)
- [MinhaAposentadoria.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MinhaAposentadoria.tsx)
- [Relatorios.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Relatorios.tsx)
- [Painel.tsx](../../../resources/js/Pages/Associacoes/Painel.tsx)

## Componentes / apoio de tela — 15

- [AreaDoAssociado.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/AreaDoAssociado.tsx)
- [AssociacaoHeader.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/AssociacaoHeader.tsx)
- [BuscaContatoRepresentante.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/BuscaContatoRepresentante.tsx)
- [ColarTabelaDoParceiro.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/ColarTabelaDoParceiro.tsx)
- [ConfirmarAcao.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/ConfirmarAcao.tsx)
- [ErroDaAcao.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/ErroDaAcao.tsx)
- [FichaAssociacao.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/FichaAssociacao.tsx)
- [MotorDeDocumentos.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/MotorDeDocumentos.tsx)
- [PainelDaAssociacao.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PainelDaAssociacao.tsx)
- [PedidosEConferencia.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PedidosEConferencia.tsx)
- [PesquisasEParcerias.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PesquisasEParcerias.tsx)
- [PlanoDaAssociacao.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PlanoDaAssociacao.tsx)
- [PresencaPeloCelular.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PresencaPeloCelular.tsx)
- [VaziosDaGestao.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/VaziosDaGestao.tsx)
- [mensalidade.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/mensalidade.tsx)

## Charters (lei da tela) — 28

- [Assembleias.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Assembleias.charter.md)
- [Associadas.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.charter.md)
- [Atividades.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Atividades.charter.md)
- [CadastroPeloLink.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/CadastroPeloLink.charter.md)
- [ContratoOperador.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/ContratoOperador.charter.md)
- [Documentos.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Documentos.charter.md)
- [Dossie.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.charter.md)
- [Empresas.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas.charter.md)
- [Entidade.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Entidade.charter.md)
- [EntidadeDossie.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/EntidadeDossie.charter.md)
- [Importar.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Importar.charter.md)
- [Index.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Index.charter.md)
- [Inicio.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Inicio.charter.md)
- [Leis.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Leis.charter.md)
- [Lembretes.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Lembretes.charter.md)
- [Mapa.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.charter.md)
- [Mensalidades.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Mensalidades.charter.md)
- [Paciente.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.charter.md)
- [ParaOAssociado.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/ParaOAssociado.charter.md)
- [Processos.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Processos.charter.md)
- [Cadastro.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Cadastro.charter.md)
- [DaAssociacao.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/DaAssociacao.charter.md)
- [Membro.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.charter.md)
- [MeusDocumentos.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusDocumentos.charter.md)
- [MeusProfissionais.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusProfissionais.charter.md)
- [MinhaAposentadoria.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MinhaAposentadoria.charter.md)
- [Relatorios.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Relatorios.charter.md)
- [Painel.charter.md](../../../resources/js/Pages/Associacoes/Painel.charter.md)

## Casos (contrato UC) — 28

- [Assembleias.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Assembleias.casos.md)
- [Associadas.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.casos.md)
- [Atividades.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Atividades.casos.md)
- [CadastroPeloLink.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/CadastroPeloLink.casos.md)
- [ContratoOperador.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/ContratoOperador.casos.md)
- [Documentos.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Documentos.casos.md)
- [Dossie.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.casos.md)
- [Empresas.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas.casos.md)
- [Entidade.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Entidade.casos.md)
- [EntidadeDossie.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/EntidadeDossie.casos.md)
- [Importar.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Importar.casos.md)
- [Index.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Index.casos.md)
- [Inicio.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Inicio.casos.md)
- [Leis.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Leis.casos.md)
- [Lembretes.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Lembretes.casos.md)
- [Mapa.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.casos.md)
- [Mensalidades.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Mensalidades.casos.md)
- [Paciente.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.casos.md)
- [ParaOAssociado.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/ParaOAssociado.casos.md)
- [Processos.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Processos.casos.md)
- [Cadastro.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Cadastro.casos.md)
- [DaAssociacao.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/DaAssociacao.casos.md)
- [Membro.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md)
- [MeusDocumentos.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusDocumentos.casos.md)
- [MeusProfissionais.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusProfissionais.casos.md)
- [MinhaAposentadoria.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MinhaAposentadoria.casos.md)
- [Relatorios.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Relatorios.casos.md)
- [Painel.casos.md](../../../resources/js/Pages/Associacoes/Painel.casos.md)

## Testes (Pest) — 41

- 41 em [Modules/Associacoes/Tests/Feature/](../../../Modules/Associacoes/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 12

- [dados-leis-vivafibro.php](../../../Modules/Associacoes/Resources/dados-leis-vivafibro.php)
- [buscaDescontos.ts](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/buscaDescontos.ts)
- [entidades.ts](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/entidades.ts)
- [mensalidade-formato.ts](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/mensalidade-formato.ts)
- [porParceiro.ts](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/porParceiro.ts)
- [tipos.ts](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/tipos.ts)
- [trilhaAssociacao.ts](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/trilhaAssociacao.ts)
- [useAcao.ts](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/useAcao.ts)
- [associacoes.php](../../../Modules/Associacoes/Resources/lang/pt-BR/associacoes.php)
- [composer.json](../../../Modules/Associacoes/composer.json)
- [module.json](../../../Modules/Associacoes/module.json)
- [SCOPE.md](../../../memory/requisitos/Associacoes/SCOPE.md)
