---
id: resources-js-pages-comunicacao-visual-andamento-publico-charter
page: /andamento-cv/{token}
component: resources/js/Pages/ComunicacaoVisual/AndamentoPublico.tsx
runbook: memory/requisitos/ComunicacaoVisual/RUNBOOK-andamento-publico.md
related_us: [US-COMVIS-049]
related_prototype: n/a (tela pública; segue Pages/ComunicacaoVisual/AceitePublico.tsx)
status: draft
---

# Charter — Pages/ComunicacaoVisual/AndamentoPublico.tsx

## Persona-alvo

Cliente da gráfica, no celular, com o link que a gráfica mandou.

## Objetivo desta página

1. **Ver a etapa** — os passos do pedido, com o de agora marcado.
2. **Ver o prazo** — combinado ou a data em que foi entregue.
3. **Saber que depende dele** — quando o pedido está parado esperando uma resposta.

Contrato comportamental: [`AndamentoPublico.casos.md`](AndamentoPublico.casos.md).

## Non-Goals

- ❌ Valor, nome, telefone, endereço ou quem produz: o link pode ser repassado.
- ❌ Mandar mensagem: quem envia o link é a pessoa da gráfica.
