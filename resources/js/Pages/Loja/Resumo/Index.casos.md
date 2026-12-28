---
id: resources-js-pages-loja-resumo-index-casos
casos: Resumo da loja · /loja/resumo
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: número do dia diferente do relatório tira a confiança nos dois.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Resumo da loja

> 2026-12-25: casos relidos e testes de tela rodados de novo; o filtro só mudou de nome no código (`EscolhaDoFiltro`), a tela é a mesma.

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-462 a 464. Aqui, o que é da tela.

## UC-RESL-01 · Pedir a reposição
- **Persona:** gerente
- **Aceite:** Dado dois tamanhos, um com 6 a pedir e outro com zero · Quando pede · Então a requisição leva só o primeiro, na loja da linha
- **Teste:** `tests/js/loja-resumo.test.tsx`
- **Regressão que defende:** requisição com linha zerada
- **Status: ⬜** (contrato nasce neste PR)

## UC-RESL-02 · Quem só olha
- **Persona:** vendedora responsável
- **Aceite:** Dado quem não cria requisição · Quando abre · Então vê a falta sem o botão; trocar o dia refaz a consulta
- **Teste:** `tests/js/loja-resumo.test.tsx`
- **Regressão que defende:** botão que dá erro
- **Status: ⬜** (contrato nasce neste PR)
