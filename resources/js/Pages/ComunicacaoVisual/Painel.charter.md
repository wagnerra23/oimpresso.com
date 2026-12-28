---
id: resources-js-pages-comunicacao-visual-painel-charter
page: /comunicacao-visual/painel
component: resources/js/Pages/ComunicacaoVisual/Painel.tsx
runbook: memory/requisitos/ComunicacaoVisual/RUNBOOK-painel.md
related_us: [US-COMVIS-039, US-COMVIS-040, US-COMVIS-041, US-COMVIS-042, US-COMVIS-043, US-COMVIS-047, US-COMVIS-050, US-COMVIS-051, US-COMVIS-052, US-COMVIS-053, US-COMVIS-054, US-COMVIS-055, US-COMVIS-056, US-COMVIS-057, US-COMVIS-058, US-COMVIS-059]
related_prototype: n/a (segue Pages/ComunicacaoVisual/Ordens.tsx e Agenda.tsx)
status: draft
---

# Charter — Pages/ComunicacaoVisual/Painel.tsx

## Persona-alvo

Quem coordena a produção de uma gráfica com vários operadores e muitas OS ao mesmo tempo. Monitor 1280px, aberto o dia todo.

## Objetivo desta página

1. **Fila de impressão** — peça por peça, na ordem do prazo, com o que falta, a previsão e quem vai atrasar; passar na frente mostra antes quem atrasa.
2. **O que comprar** — por material, somando as OS abertas.
3. **Rota do dia** — entregas e instalações com horário e endereço.
4. **Como foi o mês** — pontualidade, perda por motivo, m² por hora e lote misturado.
5. **Manutenção** — parada marcada que segura a agenda da máquina.
6. **Combinado com cada cliente** — quem aprova e padrão de cor com prova.
7. **Lucro** — por cliente, vendedor e tipo, para quem vê custo.
8. **Equipes, empenhos e pedido pela internet** — meta e comissão do supervisor, saldo por material (com correção, reforço, anulação e histórico) e o link da gráfica.
9. **Precisa de atenção** — avisos do dia, ritmo aprendido, juntar material e texto de retorno para copiar.

Contrato comportamental: [`Painel.casos.md`](Painel.casos.md).

## Non-Goals

- ❌ Bloco com a função desligada na empresa.
- ❌ Calcular na tela: ordem, previsão, compra e porcentagem vêm do servidor.
- ❌ Produção por pessoa sem a permissão `producao.desempenho.ver`.
- ❌ Lucro ou custo sem a permissão de ver custo; pagar comissão.
- ❌ Criar pedido de compra ou mexer no estoque.
