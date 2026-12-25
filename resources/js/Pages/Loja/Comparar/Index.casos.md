---
id: resources-js-pages-loja-comparar-index-casos
casos: Comparar lojas · /loja/comparar
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: abrir loja não é vender mais.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Comparar lojas

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-481 e 482 (`tests/Feature/Domain/Loja/GruposEComparacaoTest.php`). Aqui, o que é da tela.

## UC-COMPL-01 · A loja nova fica à parte
- **Persona:** dona da rede
- **Aceite:** Dado uma loja aberta este ano · Quando compara · Então ela aparece separada, com o porquê, e margem e meta só quando existem; em rede sem ano passado, as lojas ficam lado a lado neste período, sem total zerado em cima
- **Teste:** `tests/js/loja-grupos.test.tsx`
- **Regressão que defende:** crescimento inflado
- **Status: ⬜** (contrato nasce neste PR)
