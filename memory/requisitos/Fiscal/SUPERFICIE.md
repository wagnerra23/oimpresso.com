---
name: "SUPERFÍCIE — Fiscal"
description: "Índice GERADO dos artefatos do módulo Fiscal reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Fiscal
---

# 🗺️ Superfície de código — Fiscal

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Fiscal --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Fiscal/**` + `resources/js/Pages/Fiscal/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

## Controllers

- [AcoesController.php](../../../Modules/Fiscal/Http/Controllers/AcoesController.php)
- [AliquotaDaDasController.php](../../../Modules/Fiscal/Http/Controllers/AliquotaDaDasController.php)
- [NotasController.php](../../../Modules/Fiscal/Http/Controllers/Api/NotasController.php)
- [CockpitController.php](../../../Modules/Fiscal/Http/Controllers/CockpitController.php)
- [ConfigController.php](../../../Modules/Fiscal/Http/Controllers/ConfigController.php)
- [ContabilidadeController.php](../../../Modules/Fiscal/Http/Controllers/ContabilidadeController.php)
- [CorrecaoDaRecusaController.php](../../../Modules/Fiscal/Http/Controllers/CorrecaoDaRecusaController.php)
- [DasController.php](../../../Modules/Fiscal/Http/Controllers/DasController.php)
- [DataController.php](../../../Modules/Fiscal/Http/Controllers/DataController.php)
- [DfeController.php](../../../Modules/Fiscal/Http/Controllers/DfeController.php)
- [EmitenteController.php](../../../Modules/Fiscal/Http/Controllers/EmitenteController.php)
- [EventosController.php](../../../Modules/Fiscal/Http/Controllers/EventosController.php)
- [InstallController.php](../../../Modules/Fiscal/Http/Controllers/InstallController.php)
- [NfeCockpitController.php](../../../Modules/Fiscal/Http/Controllers/NfeCockpitController.php)
- [NfseCockpitController.php](../../../Modules/Fiscal/Http/Controllers/NfseCockpitController.php)
- [NotasDeTesteController.php](../../../Modules/Fiscal/Http/Controllers/NotasDeTesteController.php)
- [OperacoesController.php](../../../Modules/Fiscal/Http/Controllers/OperacoesController.php)
- [PaletteSearchController.php](../../../Modules/Fiscal/Http/Controllers/PaletteSearchController.php)
- [RascunhosController.php](../../../Modules/Fiscal/Http/Controllers/RascunhosController.php)
- [SpedController.php](../../../Modules/Fiscal/Http/Controllers/SpedController.php)
- [TransporteController.php](../../../Modules/Fiscal/Http/Controllers/TransporteController.php)

## Middleware

- [FiscalLiberado.php](../../../Modules/Fiscal/Http/Middleware/FiscalLiberado.php)

## Services

- [AvisoDeNota.php](../../../Modules/Fiscal/Services/AvisoDeNota.php)
- [ClienteDaNota.php](../../../Modules/Fiscal/Services/ClienteDaNota.php)
- [ConferenciaDoMesService.php](../../../Modules/Fiscal/Services/ConferenciaDoMesService.php)
- [ConferenciaSpedService.php](../../../Modules/Fiscal/Services/ConferenciaSpedService.php)
- [DifalDaCompra.php](../../../Modules/Fiscal/Services/DifalDaCompra.php)
- [FiscalPacote.php](../../../Modules/Fiscal/Services/FiscalPacote.php)
- [GuiaDeOutroEstado.php](../../../Modules/Fiscal/Services/GuiaDeOutroEstado.php)
- [ImpostoDasNotas.php](../../../Modules/Fiscal/Services/ImpostoDasNotas.php)
- [NotaContraPedido.php](../../../Modules/Fiscal/Services/NotaContraPedido.php)
- [NotaDetalheService.php](../../../Modules/Fiscal/Services/NotaDetalheService.php)
- [NotasEsperandoAPessoa.php](../../../Modules/Fiscal/Services/NotasEsperandoAPessoa.php)
- [NotasUnifiedService.php](../../../Modules/Fiscal/Services/NotasUnifiedService.php)
- [RoteiroDeTeste.php](../../../Modules/Fiscal/Services/RoteiroDeTeste.php)
- [SefazCstatService.php](../../../Modules/Fiscal/Services/SefazCstatService.php)
- [ArquivoEntregue.php](../../../Modules/Fiscal/Services/Sped/ArquivoEntregue.php)
- [EfdIcmsIpiLeiaute.php](../../../Modules/Fiscal/Services/Sped/EfdIcmsIpiLeiaute.php)
- [InventarioDoAno.php](../../../Modules/Fiscal/Services/Sped/InventarioDoAno.php)
- [MesesGuardados.php](../../../Modules/Fiscal/Services/Sped/MesesGuardados.php)
- [NotaNoSped.php](../../../Modules/Fiscal/Services/Sped/NotaNoSped.php)
- [SaldosDoBlocoK.php](../../../Modules/Fiscal/Services/Sped/SaldosDoBlocoK.php)
- [SpedContribuicoesService.php](../../../Modules/Fiscal/Services/SpedContribuicoesService.php)
- [SpedDasNotasService.php](../../../Modules/Fiscal/Services/SpedDasNotasService.php)
- [SpedIcmsIpiGeneratorService.php](../../../Modules/Fiscal/Services/SpedIcmsIpiGeneratorService.php)
- [SpedReferenciaArquivoService.php](../../../Modules/Fiscal/Services/SpedReferenciaArquivoService.php)

## Models / Entities

- [SpedEntregue.php](../../../Modules/Fiscal/Models/SpedEntregue.php)

## Events / Listeners

- [InvalidaCockpitCacheListener.php](../../../Modules/Fiscal/Listeners/InvalidaCockpitCacheListener.php)

## Console / Commands

- [CertHealthCheckCommand.php](../../../Modules/Fiscal/Console/Commands/CertHealthCheckCommand.php)
- [HabilitarBusinessCommand.php](../../../Modules/Fiscal/Console/Commands/HabilitarBusinessCommand.php)
- [RoteiroDeTesteCommand.php](../../../Modules/Fiscal/Console/Commands/RoteiroDeTesteCommand.php)

## Providers

- [FiscalServiceProvider.php](../../../Modules/Fiscal/Providers/FiscalServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Fiscal/Providers/RouteServiceProvider.php)

## Rotas

- [api.php](../../../Modules/Fiscal/Routes/api.php)
- [web.php](../../../Modules/Fiscal/Routes/web.php)

## Telas (Inertia/React)

- [Cockpit.tsx](../../../resources/js/Pages/Fiscal/Cockpit.tsx)
- [Config.tsx](../../../resources/js/Pages/Fiscal/Config.tsx)
- [Das.tsx](../../../resources/js/Pages/Fiscal/Das.tsx)
- [Dfe.tsx](../../../resources/js/Pages/Fiscal/Dfe.tsx)
- [Eventos.tsx](../../../resources/js/Pages/Fiscal/Eventos.tsx)
- [Nfe.tsx](../../../resources/js/Pages/Fiscal/Nfe.tsx)
- [Nfse.tsx](../../../resources/js/Pages/Fiscal/Nfse.tsx)
- [Rascunhos.tsx](../../../resources/js/Pages/Fiscal/Rascunhos.tsx)
- [Sped.tsx](../../../resources/js/Pages/Fiscal/Sped.tsx)
- [Transporte.tsx](../../../resources/js/Pages/Fiscal/Transporte.tsx)

## Componentes / apoio de tela

- [AcoesNota.tsx](../../../resources/js/Pages/Fiscal/_components/AcoesNota.tsx)
- [AlertasFiscais.tsx](../../../resources/js/Pages/Fiscal/_components/AlertasFiscais.tsx)
- [AliquotaDoSimples.tsx](../../../resources/js/Pages/Fiscal/_components/AliquotaDoSimples.tsx)
- [AliquotasDaDas.tsx](../../../resources/js/Pages/Fiscal/_components/AliquotasDaDas.tsx)
- [CmdKPalette.tsx](../../../resources/js/Pages/Fiscal/_components/CmdKPalette.tsx)
- [ConferirSped.tsx](../../../resources/js/Pages/Fiscal/_components/ConferirSped.tsx)
- [CorrigirRecusa.tsx](../../../resources/js/Pages/Fiscal/_components/CorrigirRecusa.tsx)
- [DadosDaEmpresa.tsx](../../../resources/js/Pages/Fiscal/_components/DadosDaEmpresa.tsx)
- [DebitosConhecidos.tsx](../../../resources/js/Pages/Fiscal/_components/DebitosConhecidos.tsx)
- [DecisaoPendente.tsx](../../../resources/js/Pages/Fiscal/_components/DecisaoPendente.tsx)
- [DensidadeToggle.tsx](../../../resources/js/Pages/Fiscal/_components/DensidadeToggle.tsx)
- [DifalDaCompra.tsx](../../../resources/js/Pages/Fiscal/_components/DifalDaCompra.tsx)
- [EnvioAoContador.tsx](../../../resources/js/Pages/Fiscal/_components/EnvioAoContador.tsx)
- [EventosDrawer.tsx](../../../resources/js/Pages/Fiscal/_components/EventosDrawer.tsx)
- [FuncoesDaNota.tsx](../../../resources/js/Pages/Fiscal/_components/FuncoesDaNota.tsx)
- [FxShell.tsx](../../../resources/js/Pages/Fiscal/_components/FxShell.tsx)
- [InutilizacaoModal.tsx](../../../resources/js/Pages/Fiscal/_components/InutilizacaoModal.tsx)
- [JanaSugere.tsx](../../../resources/js/Pages/Fiscal/_components/JanaSugere.tsx)
- [LojasQueEmitem.tsx](../../../resources/js/Pages/Fiscal/_components/LojasQueEmitem.tsx)
- [LoteSaidaModal.tsx](../../../resources/js/Pages/Fiscal/_components/LoteSaidaModal.tsx)
- [NFSeDrawer.tsx](../../../resources/js/Pages/Fiscal/_components/NFSeDrawer.tsx)
- [NotaContraPedido.tsx](../../../resources/js/Pages/Fiscal/_components/NotaContraPedido.tsx)
- [NotaDeOperacaoModal.tsx](../../../resources/js/Pages/Fiscal/_components/NotaDeOperacaoModal.tsx)
- [NotaDrawer.tsx](../../../resources/js/Pages/Fiscal/_components/NotaDrawer.tsx)
- [NotaDrawerDetalhe.tsx](../../../resources/js/Pages/Fiscal/_components/NotaDrawerDetalhe.tsx)
- [NotaDrawerV2.tsx](../../../resources/js/Pages/Fiscal/_components/NotaDrawerV2.tsx)
- [NotasDeTeste.tsx](../../../resources/js/Pages/Fiscal/_components/NotasDeTeste.tsx)
- [RecusaDoRetransmitir.tsx](../../../resources/js/Pages/Fiscal/_components/RecusaDoRetransmitir.tsx)
- [RibbonSpark.tsx](../../../resources/js/Pages/Fiscal/_components/RibbonSpark.tsx)
- [SavedViewsChips.tsx](../../../resources/js/Pages/Fiscal/_components/SavedViewsChips.tsx)
- [SeloProcedencia.tsx](../../../resources/js/Pages/Fiscal/_components/SeloProcedencia.tsx)
- [SendToContabilDrawer.tsx](../../../resources/js/Pages/Fiscal/_components/SendToContabilDrawer.tsx)
- [ServicoDaNfse.tsx](../../../resources/js/Pages/Fiscal/_components/ServicoDaNfse.tsx)
- [SpedContribuicoes.tsx](../../../resources/js/Pages/Fiscal/_components/SpedContribuicoes.tsx)
- [SpedSaldos.tsx](../../../resources/js/Pages/Fiscal/_components/SpedSaldos.tsx)
- [TransporteAcoes.tsx](../../../resources/js/Pages/Fiscal/_components/TransporteAcoes.tsx)
- [TransporteDrawer.tsx](../../../resources/js/Pages/Fiscal/_components/TransporteDrawer.tsx)
- [DrawerBase.tsx](../../../resources/js/Pages/Fiscal/_components/_shared/DrawerBase.tsx)
- [linkify.tsx](../../../resources/js/Pages/Fiscal/_lib/linkify.tsx)
- [paginas-fiscais.tsx](../../../resources/js/Pages/Fiscal/_lib/paginas-fiscais.tsx)

## Charters (lei da tela)

- [Cockpit.charter.md](../../../resources/js/Pages/Fiscal/Cockpit.charter.md)
- [Config.charter.md](../../../resources/js/Pages/Fiscal/Config.charter.md)
- [Das.charter.md](../../../resources/js/Pages/Fiscal/Das.charter.md)
- [Dfe.charter.md](../../../resources/js/Pages/Fiscal/Dfe.charter.md)
- [Eventos.charter.md](../../../resources/js/Pages/Fiscal/Eventos.charter.md)
- [Nfe.charter.md](../../../resources/js/Pages/Fiscal/Nfe.charter.md)
- [Nfse.charter.md](../../../resources/js/Pages/Fiscal/Nfse.charter.md)
- [Rascunhos.charter.md](../../../resources/js/Pages/Fiscal/Rascunhos.charter.md)
- [Sped.charter.md](../../../resources/js/Pages/Fiscal/Sped.charter.md)
- [Transporte.charter.md](../../../resources/js/Pages/Fiscal/Transporte.charter.md)

## Casos (contrato UC)

- [Cockpit.casos.md](../../../resources/js/Pages/Fiscal/Cockpit.casos.md)
- [Config.casos.md](../../../resources/js/Pages/Fiscal/Config.casos.md)
- [Das.casos.md](../../../resources/js/Pages/Fiscal/Das.casos.md)
- [Dfe.casos.md](../../../resources/js/Pages/Fiscal/Dfe.casos.md)
- [Eventos.casos.md](../../../resources/js/Pages/Fiscal/Eventos.casos.md)
- [Nfe.casos.md](../../../resources/js/Pages/Fiscal/Nfe.casos.md)
- [Nfse.casos.md](../../../resources/js/Pages/Fiscal/Nfse.casos.md)
- [Rascunhos.casos.md](../../../resources/js/Pages/Fiscal/Rascunhos.casos.md)
- [Sped.casos.md](../../../resources/js/Pages/Fiscal/Sped.casos.md)
- [Transporte.casos.md](../../../resources/js/Pages/Fiscal/Transporte.casos.md)

## Testes (Pest)

- [Modules/Fiscal/Tests/Feature/](../../../Modules/Fiscal/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc)

- [CertificadoVencendoMail.php](../../../Modules/Fiscal/Mail/CertificadoVencendoMail.php)
- [fiscal.php](../../../Modules/Fiscal/Resources/lang/pt-BR/fiscal.php)
- [fiscal.php](../../../Modules/Fiscal/Resources/lang/pt/fiscal.php)
- [sped-icms-ipi-golden.meta.md](../../../Modules/Fiscal/Tests/Fixtures/sped-icms-ipi-golden.meta.md)
- [sped-icms-ipi-golden.txt](../../../Modules/Fiscal/Tests/Fixtures/sped-icms-ipi-golden.txt)
- [composer.json](../../../Modules/Fiscal/composer.json)
- [module.json](../../../Modules/Fiscal/module.json)
- [SCOPE.md](../../../memory/requisitos/Fiscal/SCOPE.md)
- [botao-fiscal.ts](../../../resources/js/Pages/Fiscal/_lib/botao-fiscal.ts)
- [chip-filtro.ts](../../../resources/js/Pages/Fiscal/_lib/chip-filtro.ts)
- [debitos-conhecidos.ts](../../../resources/js/Pages/Fiscal/_lib/debitos-conhecidos.ts)
- [densidade-fiscal.ts](../../../resources/js/Pages/Fiscal/_lib/densidade-fiscal.ts)
- [fiscal-helpers.ts](../../../resources/js/Pages/Fiscal/_lib/fiscal-helpers.ts)
- [icones-alerta.ts](../../../resources/js/Pages/Fiscal/_lib/icones-alerta.ts)
- [jana-sugere.ts](../../../resources/js/Pages/Fiscal/_lib/jana-sugere.ts)
- [loja-emissora.ts](../../../resources/js/Pages/Fiscal/_lib/loja-emissora.ts)
- [lote-saida.ts](../../../resources/js/Pages/Fiscal/_lib/lote-saida.ts)
- [nfse-config.ts](../../../resources/js/Pages/Fiscal/_lib/nfse-config.ts)
- [nota-detalhe.ts](../../../resources/js/Pages/Fiscal/_lib/nota-detalhe.ts)
- [procedencia.ts](../../../resources/js/Pages/Fiscal/_lib/procedencia.ts)
- [recusa-da-nota.ts](../../../resources/js/Pages/Fiscal/_lib/recusa-da-nota.ts)
- [sefaz-codes.ts](../../../resources/js/Pages/Fiscal/_lib/sefaz-codes.ts)
- [validade-certificado.ts](../../../resources/js/Pages/Fiscal/_lib/validade-certificado.ts)
