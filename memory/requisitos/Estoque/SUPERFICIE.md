---
name: "SUPERFÍCIE — Estoque"
description: "Índice GERADO dos artefatos do módulo Estoque reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Estoque
---

# 🗺️ Superfície de código — Estoque

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Estoque --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Estoque/**` + `resources/js/Pages/Estoque/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 12 arquivos em 5 papéis.

## Telas (Inertia/React) — 2

- [Index.tsx](../../../resources/js/Pages/Estoque/Contagem/Index.tsx)
- [Show.tsx](../../../resources/js/Pages/Estoque/Contagem/Show.tsx)

## Componentes / apoio de tela — 3

- [LeituraRfid.tsx](../../../resources/js/Pages/Estoque/Contagem/_components/LeituraRfid.tsx)
- [LinhasDeEstoque.tsx](../../../resources/js/Pages/Estoque/_components/LinhasDeEstoque.tsx)
- [PendenciasDoFormulario.tsx](../../../resources/js/Pages/Estoque/_components/PendenciasDoFormulario.tsx)

## Charters (lei da tela) — 2

- [Index.charter.md](../../../resources/js/Pages/Estoque/Contagem/Index.charter.md)
- [Show.charter.md](../../../resources/js/Pages/Estoque/Contagem/Show.charter.md)

## Casos (contrato UC) — 3

- [Index.casos.md](../../../resources/js/Pages/Estoque/Contagem/Index.casos.md)
- [Show.casos.md](../../../resources/js/Pages/Estoque/Contagem/Show.casos.md)
- [Movimentacao.casos.md](../../../resources/js/Pages/Estoque/Movimentacao.casos.md)

## Demais arquivos (manifestos, docs, assets e misc) — 2

- [contagem.ts](../../../resources/js/Pages/Estoque/Contagem/_components/contagem.ts)
- [linhas-estoque-dominio.ts](../../../resources/js/Pages/Estoque/_components/linhas-estoque-dominio.ts)
