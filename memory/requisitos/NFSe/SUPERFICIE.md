---
name: "SUPERFÍCIE — NFSe"
description: "Índice GERADO dos artefatos do módulo NFSe reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: NFSe
---

# 🗺️ Superfície de código — NFSe

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs NFSe --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/NFSe/**` + `resources/js/Pages/Nfse/**` (namespace Inertia `Nfse`, declarado em `module-surface.mjs::PAGES_NS` porque difere do nome do módulo `NFSe` — confira com `--namespaces`), separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

## Controllers

- [DataController.php](../../../Modules/NFSe/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/NFSe/Http/Controllers/InstallController.php)
- [NfseConfiguracaoController.php](../../../Modules/NFSe/Http/Controllers/NfseConfiguracaoController.php)
- [NfseController.php](../../../Modules/NFSe/Http/Controllers/NfseController.php)

## Requests (validação)

- [CancelarNfseRequest.php](../../../Modules/NFSe/Http/Requests/CancelarNfseRequest.php)
- [IndexNfseRequest.php](../../../Modules/NFSe/Http/Requests/IndexNfseRequest.php)
- [StoreNfseRequest.php](../../../Modules/NFSe/Http/Requests/StoreNfseRequest.php)

## Services

- [CancelamentoFiscalNfse.php](../../../Modules/NFSe/Services/CancelamentoFiscalNfse.php)
- [DadosDaObra.php](../../../Modules/NFSe/Services/DadosDaObra.php)
- [Danfse.php](../../../Modules/NFSe/Services/Danfse.php)
- [NfseDeTeste.php](../../../Modules/NFSe/Services/NfseDeTeste.php)
- [NfseEmissaoService.php](../../../Modules/NFSe/Services/NfseEmissaoService.php)
- [NotaDaVendaNfse.php](../../../Modules/NFSe/Services/NotaDaVendaNfse.php)
- [PresetsServico.php](../../../Modules/NFSe/Services/PresetsServico.php)
- [RecusasDoEmitirNfse.php](../../../Modules/NFSe/Services/RecusasDoEmitirNfse.php)
- [SaidaDaNfseRecusada.php](../../../Modules/NFSe/Services/SaidaDaNfseRecusada.php)
- [SubstituicaoNfse.php](../../../Modules/NFSe/Services/SubstituicaoNfse.php)

## Models / Entities

- [NfseBusinessScope.php](../../../Modules/NFSe/Models/Concerns/NfseBusinessScope.php)
- [NfseCertificado.php](../../../Modules/NFSe/Models/NfseCertificado.php)
- [NfseEmissao.php](../../../Modules/NFSe/Models/NfseEmissao.php)
- [NfseProviderConfig.php](../../../Modules/NFSe/Models/NfseProviderConfig.php)

## Observers

- [NfseEmissaoEnvioObserver.php](../../../Modules/NFSe/Observers/NfseEmissaoEnvioObserver.php)
- [TransactionNfseObserver.php](../../../Modules/NFSe/Observers/TransactionNfseObserver.php)

## Jobs

- [EmitirNfseJob.php](../../../Modules/NFSe/Jobs/EmitirNfseJob.php)
- [EnviarNfseAoTomadorJob.php](../../../Modules/NFSe/Jobs/EnviarNfseAoTomadorJob.php)

## Events / Listeners

- [EmitirNfseDaFaturaRecorrente.php](../../../Modules/NFSe/Listeners/EmitirNfseDaFaturaRecorrente.php)

## Console / Commands

- [FaturaRecorrentePendentesCommand.php](../../../Modules/NFSe/Console/Commands/FaturaRecorrentePendentesCommand.php)
- [ImportarCertificadoCommand.php](../../../Modules/NFSe/Console/Commands/ImportarCertificadoCommand.php)
- [NfseHealthCommand.php](../../../Modules/NFSe/Console/Commands/NfseHealthCommand.php)

## Providers

- [NfseServiceProvider.php](../../../Modules/NFSe/Providers/NfseServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/NFSe/Providers/RouteServiceProvider.php)

## Rotas

- [api.php](../../../Modules/NFSe/Routes/api.php)
- [web.php](../../../Modules/NFSe/Routes/web.php)

## Migrations (schema)

- [2026_05_01_000001_create_nfe_certificados_table.php](../../../Modules/NFSe/Database/Migrations/2026_05_01_000001_create_nfe_certificados_table.php)
- [2026_05_01_000002_create_nfse_provider_configs_table.php](../../../Modules/NFSe/Database/Migrations/2026_05_01_000002_create_nfse_provider_configs_table.php)
- [2026_05_01_000003_create_nfse_emissoes_table.php](../../../Modules/NFSe/Database/Migrations/2026_05_01_000003_create_nfse_emissoes_table.php)
- [2026_05_01_000004_add_prestador_cnpj_to_nfse_provider_configs.php](../../../Modules/NFSe/Database/Migrations/2026_05_01_000004_add_prestador_cnpj_to_nfse_provider_configs.php)
- [2026_05_03_000001_add_transaction_id_to_nfse_emissoes.php](../../../Modules/NFSe/Database/Migrations/2026_05_03_000001_add_transaction_id_to_nfse_emissoes.php)
- [2026_11_30_000001_add_rtc_classificacao_to_nfse_provider_configs.php](../../../Modules/NFSe/Database/Migrations/2026_11_30_000001_add_rtc_classificacao_to_nfse_provider_configs.php)
- [2026_12_21_000001_add_aliquota_simples_nacional_to_nfse_provider_configs.php](../../../Modules/NFSe/Database/Migrations/2026_12_21_000001_add_aliquota_simples_nacional_to_nfse_provider_configs.php)
- [2026_12_24_190000_add_substitui_id_to_nfse_emissoes.php](../../../Modules/NFSe/Database/Migrations/2026_12_24_190000_add_substitui_id_to_nfse_emissoes.php)
- [2026_12_28_000001_add_aliquota_simples_confirmada_em_to_nfse_provider_configs.php](../../../Modules/NFSe/Database/Migrations/2026_12_28_000001_add_aliquota_simples_confirmada_em_to_nfse_provider_configs.php)
- [2026_12_31_110000_add_aliquotas_por_servico_to_nfse_provider_configs.php](../../../Modules/NFSe/Database/Migrations/2026_12_31_110000_add_aliquotas_por_servico_to_nfse_provider_configs.php)

## Seeders

- [NfseSeeder.php](../../../Modules/NFSe/Database/Seeders/NfseSeeder.php)

## Config

- [config.php](../../../Modules/NFSe/Config/config.php)
- [retention.php](../../../Modules/NFSe/Config/retention.php)

## Views (Blade)

- [nota.blade.php](../../../Modules/NFSe/Resources/views/danfse/nota.blade.php)
- [pessoa.blade.php](../../../Modules/NFSe/Resources/views/danfse/pessoa.blade.php)

## Telas (Inertia/React)

- [Emitir.tsx](../../../resources/js/Pages/Nfse/Emitir.tsx)
- [Index.tsx](../../../resources/js/Pages/Nfse/Index.tsx)
- [Show.tsx](../../../resources/js/Pages/Nfse/Show.tsx)

## Componentes / apoio de tela

- [NfseMoldura.tsx](../../../resources/js/Pages/Nfse/_components/NfseMoldura.tsx)
- [RetencoesEObra.tsx](../../../resources/js/Pages/Nfse/_components/RetencoesEObra.tsx)
- [SubstituirNfse.tsx](../../../resources/js/Pages/Nfse/_components/SubstituirNfse.tsx)

## Charters (lei da tela)

- [Emitir.charter.md](../../../resources/js/Pages/Nfse/Emitir.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Nfse/Index.charter.md)
- [Show.charter.md](../../../resources/js/Pages/Nfse/Show.charter.md)

## Casos (contrato UC)

- [Emitir.casos.md](../../../resources/js/Pages/Nfse/Emitir.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Nfse/Index.casos.md)
- [Show.casos.md](../../../resources/js/Pages/Nfse/Show.casos.md)

## Testes (Pest)

- [Modules/NFSe/Tests/Feature/](../../../Modules/NFSe/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc)

- [SnNfseAdapter.php](../../../Modules/NFSe/Adapters/SnNfseAdapter.php)
- [NfseCancelaComCertificado.php](../../../Modules/NFSe/Contracts/NfseCancelaComCertificado.php)
- [NfseProviderInterface.php](../../../Modules/NFSe/Contracts/NfseProviderInterface.php)
- [NfseEmissaoPayload.php](../../../Modules/NFSe/DTO/NfseEmissaoPayload.php)
- [NfseResultado.php](../../../Modules/NFSe/DTO/NfseResultado.php)
- [CertificadoInvalidoException.php](../../../Modules/NFSe/Exceptions/CertificadoInvalidoException.php)
- [CodigoServicoInvalidoException.php](../../../Modules/NFSe/Exceptions/CodigoServicoInvalidoException.php)
- [IssInvalidoException.php](../../../Modules/NFSe/Exceptions/IssInvalidoException.php)
- [NfseException.php](../../../Modules/NFSe/Exceptions/NfseException.php)
- [NfseJaCanceladaException.php](../../../Modules/NFSe/Exceptions/NfseJaCanceladaException.php)
- [PrestadorNaoAutorizadoException.php](../../../Modules/NFSe/Exceptions/PrestadorNaoAutorizadoException.php)
- [ProviderTimeoutException.php](../../../Modules/NFSe/Exceptions/ProviderTimeoutException.php)
- [RpsDuplicadoException.php](../../../Modules/NFSe/Exceptions/RpsDuplicadoException.php)
- [TomadorInvalidoException.php](../../../Modules/NFSe/Exceptions/TomadorInvalidoException.php)
- [NfseAutorizadaMail.php](../../../Modules/NFSe/Mail/NfseAutorizadaMail.php)
- [topnav.php](../../../Modules/NFSe/Resources/menus/topnav.php)
- [permissions.php](../../../Modules/NFSe/Resources/permissions.php)
- [composer.json](../../../Modules/NFSe/composer.json)
- [module.json](../../../Modules/NFSe/module.json)
- [SCOPE.md](../../../memory/requisitos/NFSe/SCOPE.md)
- [retencoesDeclaradas.ts](../../../resources/js/Pages/Nfse/_components/retencoesDeclaradas.ts)
