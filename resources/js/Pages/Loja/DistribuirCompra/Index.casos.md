---
id: resources-js-pages-loja-distribuircompra-index-casos
casos: Dividir a compra · /loja/distribuir-compra
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: A compra que chega no centro vai para as lojas certas, no tamanho certo, de uma vez.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Dividir a compra

> Valor, estoque e separação entre empresas ficam em `tests/Feature/Domain/Loja/DistribuirCompraTest.php`, UC-VLOJ-330 a 333. Aqui, o que é da tela.

## UC-DIVCOM-01 · Dividir sem passar
- **Persona:** gerente do centro
- **Aceite:** Dado 10 peças e uma sugestão · Quando pede 11 · Então lê que passou e o botão para; com 8, gera as duas transferências
- **Teste:** `tests/js/loja-compras.test.tsx`
- **Regressão que defende:** peça prometida a duas lojas
- **Status: ⬜** (contrato nasce neste PR)
