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

**Total mapeado:** 103 arquivos em 16 papéis.

## Controllers — 14

- [AssociacoesController.php](../../../Modules/Associacoes/Http/Controllers/AssociacoesController.php)
- [AssociadasController.php](../../../Modules/Associacoes/Http/Controllers/AssociadasController.php)
- [CarteirinhaController.php](../../../Modules/Associacoes/Http/Controllers/CarteirinhaController.php)
- [ConferirCarteirinhaController.php](../../../Modules/Associacoes/Http/Controllers/ConferirCarteirinhaController.php)
- [DataController.php](../../../Modules/Associacoes/Http/Controllers/DataController.php)
- [DocumentosAssociacaoController.php](../../../Modules/Associacoes/Http/Controllers/DocumentosAssociacaoController.php)
- [DossieController.php](../../../Modules/Associacoes/Http/Controllers/DossieController.php)
- [EmpresasDaRedeController.php](../../../Modules/Associacoes/Http/Controllers/EmpresasDaRedeController.php)
- [InstallController.php](../../../Modules/Associacoes/Http/Controllers/InstallController.php)
- [PacienteDossieController.php](../../../Modules/Associacoes/Http/Controllers/PacienteDossieController.php)
- [PainelDaRedeController.php](../../../Modules/Associacoes/Http/Controllers/PainelDaRedeController.php)
- [PortalAssociadaController.php](../../../Modules/Associacoes/Http/Controllers/PortalAssociadaController.php)
- [PortalLinkController.php](../../../Modules/Associacoes/Http/Controllers/PortalLinkController.php)
- [RedePrivadaController.php](../../../Modules/Associacoes/Http/Controllers/RedePrivadaController.php)

## Middleware — 1

- [AssociacoesLiberado.php](../../../Modules/Associacoes/Http/Middleware/AssociacoesLiberado.php)

## Services — 19

- [AgregadoDaRede.php](../../../Modules/Associacoes/Services/AgregadoDaRede.php)
- [AssociacoesAcesso.php](../../../Modules/Associacoes/Services/AssociacoesAcesso.php)
- [AvisosDoAssociado.php](../../../Modules/Associacoes/Services/AvisosDoAssociado.php)
- [BibliotecaDeLeis.php](../../../Modules/Associacoes/Services/BibliotecaDeLeis.php)
- [CarteirinhaConferivel.php](../../../Modules/Associacoes/Services/CarteirinhaConferivel.php)
- [CobrancaVivaFibro.php](../../../Modules/Associacoes/Services/CobrancaVivaFibro.php)
- [Consentimentos.php](../../../Modules/Associacoes/Services/Consentimentos.php)
- [DocumentosDaAssociacao.php](../../../Modules/Associacoes/Services/DocumentosDaAssociacao.php)
- [DossieDoPaciente.php](../../../Modules/Associacoes/Services/DossieDoPaciente.php)
- [EmpresaDaAssociacao.php](../../../Modules/Associacoes/Services/EmpresaDaAssociacao.php)
- [ImportarGerente.php](../../../Modules/Associacoes/Services/ImportarGerente.php)
- [MascaraCelular.php](../../../Modules/Associacoes/Services/MascaraCelular.php)
- [PedidoDeCarteirinha.php](../../../Modules/Associacoes/Services/PedidoDeCarteirinha.php)
- [PendenciaDiretoria.php](../../../Modules/Associacoes/Services/PendenciaDiretoria.php)
- [PendenciasDaRede.php](../../../Modules/Associacoes/Services/PendenciasDaRede.php)
- [PortalAssociadaService.php](../../../Modules/Associacoes/Services/PortalAssociadaService.php)
- [PortalDoAssociado.php](../../../Modules/Associacoes/Services/PortalDoAssociado.php)
- [ProntidaoDaRede.php](../../../Modules/Associacoes/Services/ProntidaoDaRede.php)
- [VinculoDaAssociacao.php](../../../Modules/Associacoes/Services/VinculoDaAssociacao.php)

## Models / Entities — 6

- [Associacao.php](../../../Modules/Associacoes/Entities/Associacao.php)
- [Associada.php](../../../Modules/Associacoes/Entities/Associada.php)
- [ConsentimentoAssociada.php](../../../Modules/Associacoes/Entities/ConsentimentoAssociada.php)
- [DocumentoAssociacao.php](../../../Modules/Associacoes/Entities/DocumentoAssociacao.php)
- [PortalAssociada.php](../../../Modules/Associacoes/Entities/PortalAssociada.php)
- [Representante.php](../../../Modules/Associacoes/Entities/Representante.php)

## Console / Commands — 4

- [AvisosDoAssociadoCommand.php](../../../Modules/Associacoes/Console/AvisosDoAssociadoCommand.php)
- [DemoRedeCommand.php](../../../Modules/Associacoes/Console/DemoRedeCommand.php)
- [ImportarDocumentosCommand.php](../../../Modules/Associacoes/Console/ImportarDocumentosCommand.php)
- [SemearRedeCommand.php](../../../Modules/Associacoes/Console/SemearRedeCommand.php)

## Providers — 2

- [AssociacoesServiceProvider.php](../../../Modules/Associacoes/Providers/AssociacoesServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Associacoes/Providers/RouteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/Associacoes/Routes/web.php)

## Migrations (schema) — 9

- [2026_11_13_000001_create_assoc_tables.php](../../../Modules/Associacoes/Database/Migrations/2026_11_13_000001_create_assoc_tables.php)
- [2026_11_13_000060_create_assoc_portal_tokens_table.php](../../../Modules/Associacoes/Database/Migrations/2026_11_13_000060_create_assoc_portal_tokens_table.php)
- [2026_12_01_000001_add_fundada_em_to_assoc_associacoes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_01_000001_add_fundada_em_to_assoc_associacoes.php)
- [2026_12_02_000001_create_assoc_dossie_tables.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000001_create_assoc_dossie_tables.php)
- [2026_12_02_000002_add_empresa_id_to_assoc_associacoes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000002_add_empresa_id_to_assoc_associacoes.php)
- [2026_12_02_000003_add_assinatura_id_to_assoc_associacoes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000003_add_assinatura_id_to_assoc_associacoes.php)
- [2026_12_02_000004_create_assoc_carteirinhas_table.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000004_create_assoc_carteirinhas_table.php)
- [2026_12_02_000005_add_adesao_to_assoc_associacoes.php](../../../Modules/Associacoes/Database/Migrations/2026_12_02_000005_add_adesao_to_assoc_associacoes.php)
- [2026_12_03_000001_create_assoc_avisos_table.php](../../../Modules/Associacoes/Database/Migrations/2026_12_03_000001_create_assoc_avisos_table.php)

## Config — 1

- [config.php](../../../Modules/Associacoes/Config/config.php)

## Views (Blade) — 1

- [conferir-carteirinha.blade.php](../../../Modules/Associacoes/Resources/views/conferir-carteirinha.blade.php)

## Telas (Inertia/React) — 9

- [Associadas.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx)
- [Dossie.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.tsx)
- [Empresas.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas.tsx)
- [Index.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Index.tsx)
- [Leis.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Leis.tsx)
- [Mapa.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.tsx)
- [Paciente.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.tsx)
- [Membro.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.tsx)
- [Painel.tsx](../../../resources/js/Pages/Associacoes/Painel.tsx)

## Componentes / apoio de tela — 2

- [AreaDoAssociado.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/AreaDoAssociado.tsx)
- [FichaAssociacao.tsx](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/FichaAssociacao.tsx)

## Charters (lei da tela) — 9

- [Associadas.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.charter.md)
- [Dossie.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.charter.md)
- [Empresas.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas.charter.md)
- [Index.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Index.charter.md)
- [Leis.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Leis.charter.md)
- [Mapa.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.charter.md)
- [Paciente.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.charter.md)
- [Membro.charter.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.charter.md)
- [Painel.charter.md](../../../resources/js/Pages/Associacoes/Painel.charter.md)

## Casos (contrato UC) — 9

- [Associadas.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.casos.md)
- [Dossie.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.casos.md)
- [Empresas.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas.casos.md)
- [Index.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Index.casos.md)
- [Leis.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Leis.casos.md)
- [Mapa.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.casos.md)
- [Paciente.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.casos.md)
- [Membro.casos.md](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md)
- [Painel.casos.md](../../../resources/js/Pages/Associacoes/Painel.casos.md)

## Testes (Pest) — 11

- 11 em [Modules/Associacoes/Tests/Feature/](../../../Modules/Associacoes/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 5

- [tipos.ts](../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/tipos.ts)
- [associacoes.php](../../../Modules/Associacoes/Resources/lang/pt-BR/associacoes.php)
- [composer.json](../../../Modules/Associacoes/composer.json)
- [module.json](../../../Modules/Associacoes/module.json)
- [SCOPE.md](../../../memory/requisitos/Associacoes/SCOPE.md)
