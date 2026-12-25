---
id: resources-js-pages-loja-remarcacaoprogramada-index-casos
casos: Remarcação programada · /loja/remarcacao-programada
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: preço errado na etiqueta é dinheiro perdido ou cliente brava.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Remarcação programada

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-470 a 473. Aqui, o que é da tela.

## UC-REMPL-01 · Aprovar
- **Persona:** dona da loja
- **Aceite:** Dado a sugestão · Quando marca, dá nome e escolhe o dia · Então vai o desconto da faixa e o dia; sem peça ou nome, o botão fica apagado; a já agendada não entra
- **Teste:** `tests/js/loja-remarcacao-programada.test.tsx`
- **Regressão que defende:** mudar preço sem querer
- **Status: ⬜** (contrato nasce neste PR)

## UC-REMPL-02 · Cancelar
- **Persona:** dona da loja
- **Aceite:** Dado uma agendada e uma feita · Quando olha · Então só a agendada pode ser cancelada, e a feita diz quantas foram puladas
- **Teste:** `tests/js/loja-remarcacao-programada.test.tsx`
- **Regressão que defende:** achar que cancelou o que já mudou
- **Status: ⬜** (contrato nasce neste PR)
