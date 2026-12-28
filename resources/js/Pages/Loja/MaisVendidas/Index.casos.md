---
id: resources-js-pages-loja-maisvendidas-index-casos
casos: Mais vendidas e encalhadas · /loja/mais-vendidas
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: comprar de novo o que está encalhado é dinheiro parado.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Mais vendidas e encalhadas

> 2026-12-25: casos relidos e testes de tela rodados de novo; o filtro só mudou de nome no código (`EscolhaDoFiltro`), a tela é a mesma.

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-460 e 461. Aqui, o que é da tela.

## UC-MAISV-01 · Encalhe com data e custo
- **Persona:** compradora
- **Aceite:** Dado uma peça parada · Quando abre Encalhadas · Então vê desde quando e quanto custa; sem permissão de custo, a coluna não existe
- **Teste:** `tests/js/loja-resumo.test.tsx`
- **Regressão que defende:** custo mostrado a quem não pode
- **Status: ⬜** (contrato nasce neste PR)
