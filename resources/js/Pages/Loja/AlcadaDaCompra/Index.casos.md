---
id: resources-js-pages-loja-alcadadacompra-index-casos
casos: Alçada da compra · /loja/alcada-da-compra
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: Pedido de compra caro só anda depois que alguém com alçada aprova.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Alçada da compra

> Valor, estoque e separação entre empresas ficam em `tests/Feature/Domain/Loja/AlcadaDaCompraTest.php`, UC-VLOJ-320 a 322. Aqui, o que é da tela.

## UC-ALCOM-01 · Aprovar o que é da alçada
- **Persona:** gerente
- **Aceite:** Dado dois pedidos, um da alçada da pessoa e outro acima · Quando abre · Então só o dela tem botão, e limite invertido não grava
- **Teste:** `tests/js/loja-compras.test.tsx`
- **Regressão que defende:** aprovação de quem não pode
- **Status: ⬜** (contrato nasce neste PR)
