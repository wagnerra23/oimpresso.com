---
id: resources-js-pages-comunicacao-visual-pedido-publico-charter
page: /pedido-cv/{codigo}
component: resources/js/Pages/ComunicacaoVisual/PedidoPublico.tsx
runbook: memory/requisitos/ComunicacaoVisual/RUNBOOK-pedido-publico.md
related_us: [US-COMVIS-053]
related_prototype: n/a (tela pública; segue Pages/ComunicacaoVisual/AceitePublico.tsx)
status: draft
---

# Charter — Pages/ComunicacaoVisual/PedidoPublico.tsx

## Persona-alvo

Quem quer comprar da gráfica, no celular ou no computador, pelo link do site dela, sem cadastro.

## Objetivo desta página

1. **Escolher e medir** — produto da lista da gráfica, largura, altura e quantidade.
2. **Ver o preço na hora** — por item e no total, sempre calculado no servidor.
3. **Pedir** — com nome e telefone; a gráfica confere antes de produzir. A página avisa o que é à parte e, no fim, repete os itens e o total (UC-CVPED-05).

Contrato comportamental: [`PedidoPublico.casos.md`](PedidoPublico.casos.md).

## Non-Goals

- ❌ Calcular preço na tela ou aceitar preço do navegador.
- ❌ Mostrar custo, estoque, regra de preço ou material que a gráfica não escolheu.
- ❌ Cobrar, criar OS ou mandar mensagem.
