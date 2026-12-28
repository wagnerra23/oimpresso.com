---
id: resources-js-pages-loja-ajustes-index-casos
casos: Ajuste e bainha · /loja/ajustes
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Ajuste e bainha

> A regra de verdade está no servidor: UC-VLOJ-358 a 362 (`tests/Feature/Domain/Loja/AjusteEBainhaTest.php`). Aqui, o que é da tela.

## UC-LAJU-01 · Entregar o pronto
- **Persona:** vendedora
- **Aceite:** Dado um ajuste pronto de 20,00 · Quando entrega · Então lê quanto receber e escolhe a forma
- **Teste:** `tests/js/loja-ajustes.test.tsx`
- **Regressão que defende:** entregar sem cobrar
- **Status: ⬜** (contrato nasce neste PR)

## UC-LAJU-02 · Mandar a peça
- **Persona:** vendedora
- **Aceite:** Dado a venda · Quando escolhe a peça · Então só manda com o que fazer e prazo, e cortesia é o padrão
- **Teste:** `tests/js/loja-ajustes.test.tsx`
- **Regressão que defende:** ordem sem prazo
- **Status: ⬜** (contrato nasce neste PR)

