---
id: resources-js-pages-loja-qualidade-index-casos
casos: Qualidade no recebimento · /loja/qualidade
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: Achar o lote ruim na chegada, e não na mão da cliente.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Qualidade no recebimento

> Valor, estoque e separação entre empresas ficam em `tests/Feature/Domain/Loja/QualidadeNoRecebimentoTest.php`, UC-VLOJ-335 a 338. Aqui, o que é da tela.

## UC-QUALI-01 · Conferir por amostra
- **Persona:** estoquista
- **Aceite:** Dado 20 peças e 1 defeito em 2 olhadas · Quando grava · Então a tela sugere devolver as 20, exige o motivo e pede confirmação
- **Teste:** `tests/js/loja-compras.test.tsx`
- **Regressão que defende:** lote ruim no salão
- **Status: ⬜** (contrato nasce neste PR)
