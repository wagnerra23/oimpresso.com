---
id: resources-js-pages-loja-previsao-index-casos
casos: Previsão de compra · /loja/previsao
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: tamanho que faltou não pode parecer que não vende.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Previsão de compra

> 2026-12-25: casos relidos e testes de tela rodados de novo; o filtro só mudou de nome no código (`EscolhaDoFiltro`), a tela é a mesma.

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-475 a 477 (`tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php`). Aqui, o que é da tela.

## UC-PREVL-01 · A requisição leva só o que comprar
- **Persona:** compradora
- **Aceite:** Dado um tamanho com 0 e outro com 25 · Quando gera · Então a requisição leva só o de 25, e a tela avisa quando cortou a lista
- **Teste:** `tests/js/loja-compra-planejada.test.tsx`
- **Regressão que defende:** requisição com linha zerada
- **Status: ⬜** (contrato nasce neste PR)

## UC-PREVL-02 · Peça nova pela parecida
- **Persona:** compradora
- **Aceite:** Dado a peça parecida · Quando calcula · Então usa os dias do filtro e o ajuste
- **Teste:** `tests/js/loja-compra-planejada.test.tsx`
- **Regressão que defende:** conta com outro período
- **Status: ⬜** (contrato nasce neste PR)
