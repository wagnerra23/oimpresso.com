---
name: "SUPERFÍCIE — Relatorios"
description: "Índice GERADO dos artefatos do módulo Relatorios reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Relatorios
---

# 🗺️ Superfície de código — Relatorios

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Relatorios --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Relatorios/**` + `resources/js/Pages/Relatorios/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 74 arquivos em 5 papéis.

## Telas (Inertia/React) — 20

- [Index.tsx](../../../resources/js/Pages/Relatorios/Caixa/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/CompraVenda/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/ComprasProduto/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/Contatos/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/Despesas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/Estoque/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/GruposClientes/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/Impostos/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/ItensPorAtendente/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/Lotes/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/LucroAbas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/LucroPrejuizo/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/Mesas/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/PagamentosCompra/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/PagamentosVenda/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/Tendencia/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/Validade/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/VendasAgrupado/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/VendasComCompra/Index.tsx)
- [Index.tsx](../../../resources/js/Pages/Relatorios/VendasProduto/Index.tsx)

## Componentes / apoio de tela — 9

- [RastreioDoLoteSheet.tsx](../../../resources/js/Pages/Relatorios/Lotes/_components/RastreioDoLoteSheet.tsx)
- [CampoFiltro.tsx](../../../resources/js/Pages/Relatorios/_shared/CampoFiltro.tsx)
- [EstadoDaConsulta.tsx](../../../resources/js/Pages/Relatorios/_shared/EstadoDaConsulta.tsx)
- [Paginacao.tsx](../../../resources/js/Pages/Relatorios/_shared/Paginacao.tsx)
- [PeriodoRelatorio.tsx](../../../resources/js/Pages/Relatorios/_shared/PeriodoRelatorio.tsx)
- [RelatoriosColunaOrdenavel.tsx](../../../resources/js/Pages/Relatorios/_shared/RelatoriosColunaOrdenavel.tsx)
- [RelatoriosExportarCsv.tsx](../../../resources/js/Pages/Relatorios/_shared/RelatoriosExportarCsv.tsx)
- [RelatoriosTotalDoPeriodo.tsx](../../../resources/js/Pages/Relatorios/_shared/RelatoriosTotalDoPeriodo.tsx)
- [VariantesVendas.tsx](../../../resources/js/Pages/Relatorios/_shared/VariantesVendas.tsx)

## Charters (lei da tela) — 20

- [Index.charter.md](../../../resources/js/Pages/Relatorios/Caixa/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/CompraVenda/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/ComprasProduto/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/Contatos/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/Despesas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/Estoque/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/GruposClientes/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/Impostos/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/ItensPorAtendente/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/Lotes/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/LucroAbas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/LucroPrejuizo/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/Mesas/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/PagamentosCompra/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/PagamentosVenda/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/Tendencia/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/Validade/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/VendasAgrupado/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/VendasComCompra/Index.charter.md)
- [Index.charter.md](../../../resources/js/Pages/Relatorios/VendasProduto/Index.charter.md)

## Casos (contrato UC) — 20

- [Index.casos.md](../../../resources/js/Pages/Relatorios/Caixa/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/CompraVenda/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/ComprasProduto/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/Contatos/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/Despesas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/Estoque/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/GruposClientes/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/Impostos/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/ItensPorAtendente/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/Lotes/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/LucroAbas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/LucroPrejuizo/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/Mesas/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/PagamentosCompra/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/PagamentosVenda/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/Tendencia/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/Validade/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/VendasAgrupado/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/VendasComCompra/Index.casos.md)
- [Index.casos.md](../../../resources/js/Pages/Relatorios/VendasProduto/Index.casos.md)

## Demais arquivos (manifestos, docs, assets e misc) — 5

- [paginasVisiveis.ts](../../../resources/js/Pages/Relatorios/_shared/paginasVisiveis.ts)
- [participacao.ts](../../../resources/js/Pages/Relatorios/_shared/participacao.ts)
- [periodo.ts](../../../resources/js/Pages/Relatorios/_shared/periodo.ts)
- [urlDoCsv.ts](../../../resources/js/Pages/Relatorios/_shared/urlDoCsv.ts)
- [useCarregando.ts](../../../resources/js/Pages/Relatorios/_shared/useCarregando.ts)
