---
id: requisitos-compras-runbook-components
slug: compras-runbook-components
title: "Compras — Runbook dos componentes da lista (Pages/Compras/components/)"
type: runbook
module: Compras
owner: W
status: ativo
date: "2026-12-29"
last_validated: "2026-12-29"
---

# RUNBOOK — componentes da lista de Compras

> **Tipo:** manutenção de componente, não migração de tela. A tela tem o próprio
> [RUNBOOK-compras-index.md](RUNBOOK-compras-index.md).
> **Cobre:** `resources/js/Pages/Compras/components/**`

O hook `block-mwart-violation.mjs` isenta `_components/`, mas não `components/` sem underscore, e pede
este arquivo. É o mesmo caso de [Jana/RUNBOOK-components.md](../Jana/RUNBOOK-components.md).

## O que vive aqui

| Arquivo | Quem usa (import real, 2026-12-29) | Cuidado ao mexer |
|---|---|---|
| `AcoesDropdown.tsx` | `Compras/Index.tsx`, uma vez por linha | exclui compra e leva à devolução; Editar usa `router.visit` (charter, Anti-hooks); `visibility` vem das permissões do servidor e é obrigatória; `edicaoBloqueada` é o motivo do servidor, e bloqueio novo em `PurchaseController@edit` entra também em `ComprasService::comMotivoDoBloqueio` |
| `Drawer.tsx` | `Compras/Index.tsx` e `tests/js/producao-passagem-material.test.tsx` | o tipo `CompraDetalhe` sai daqui |
| `VisibilidadeColunas.tsx` | `Compras/Index.tsx` | a escolha fica guardada na chave `compras-cols-v1` |

## Antes de editar

1. Leia [Index.charter.md](../../../resources/js/Pages/Compras/Index.charter.md) e
   [Index.casos.md](../../../resources/js/Pages/Compras/Index.casos.md): os componentes não têm charter próprio.
2. A forma vem de `prototipo-ui/cowork/Wagner/compras-page.jsx` (ação da linha: `AcoesLinha`), e o que já
   foi medido está em [cockpit-visual-comparison.md](_telas/cockpit-visual-comparison.md).

## Depois de editar

| Passo | Prova |
|---|---|
| Teste do botão | `npx vitest run tests/js/compras-acoes-botao.test.tsx` |
| Checagens do PR | `node scripts/governance/pr-preflight.mjs` |
| Tela | abrir `/compras` nos temas claro e escuro, com o menu "⋮" aberto na última linha |

## Armadilhas

- **A caixa da tabela corta o que passa da borda** (`.tbl` tem `overflow:hidden`). Menu de linha abre por portal no
  `.cockpit`, como faz o `DropdownMenu` do DS; posicionado dentro da célula, ele some nas últimas linhas.
- **Classe de cor que não existe some sem erro.** O tema define `--color-primary`, sem a escala numerada.
  O botão "Ações" usava um tom numerado do `primary`: ficou sem fundo e, no tema claro, com texto branco
  sobre branco. Use os componentes de `@/Components/ui` ou `bg-primary text-primary-foreground`.
- **`ring-opacity-*` não existe no Tailwind 4.** O anel sai com a cor cheia. Escreva `ring-black/5`.
- **`.compras-root button { font: inherit }` vence o tamanho e o peso do texto** pedidos por classe.
