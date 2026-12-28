---
id: resources-js-pages-loja-entradas-index-casos
casos: Entradas e conversão · /loja/entradas
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Entradas e conversão

> A regra de verdade está no servidor: UC-VLOJ-569 a 571 (`tests/Feature/Domain/Loja/EntradasNaLojaTest.php`). Aqui, o que é da tela.

## UC-LENTR-01 · Digitar o dia
- **Persona:** gerente
- **Aceite:** Dado 10h com 20 já gravado · Quando troca para 25 e deixa 11h vazia · Então envia 25 nas 10h e as horas vazias sem número
- **Teste:** `tests/js/loja-ultimos-casos.test.tsx`
- **Regressão que defende:** hora vazia gravada como zero
- **Status: ⬜** (contrato nasce neste PR)

## UC-LENTR-02 · Conta impossível avisa
- **Persona:** gerente
- **Aceite:** Dado mais vendas do que entradas · Quando abre · Então a tela pede para conferir o contador
- **Teste:** `tests/js/loja-ultimos-casos.test.tsx`
- **Regressão que defende:** conversão acima de 100% passando por boa
- **Status: ⬜** (contrato nasce neste PR)
