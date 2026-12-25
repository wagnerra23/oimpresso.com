---
id: resources-js-pages-loja-packs-index-casos
casos: Packs de fábrica · /loja/packs
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: Dizer uma vez o que vem na caixa do fornecedor, para a compra abrir em peças sozinha.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Packs de fábrica

> Valor, estoque e separação entre empresas ficam em `tests/Feature/Domain/Loja/PackNaCompraTest.php`, UC-VLOJ-315 a 317. Aqui, o que é da tela.

## UC-PACKS-01 · Cadastrar a caixa
- **Persona:** compradora
- **Aceite:** Dado P, M e um tamanho zerado · Quando grava · Então a tela soma as peças e manda só os tamanhos com peça
- **Teste:** `tests/js/loja-compras.test.tsx`
- **Regressão que defende:** caixa com conta errada
- **Status: ⬜** (contrato nasce neste PR)
