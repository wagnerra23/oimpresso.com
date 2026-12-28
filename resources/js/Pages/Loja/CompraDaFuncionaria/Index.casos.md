---
id: resources-js-pages-loja-compradafuncionaria-index-casos
casos: Compra da funcionária · /loja/compra-da-funcionaria
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Compra da funcionária

> A regra de verdade está no servidor: UC-VLOJ-363 a 367 (`tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php`). Aqui, o que é da tela.

## UC-LFUN-01 · Limite na hora
- **Persona:** vendedora
- **Aceite:** Dado limite livre de 150,00 · Quando soma três peças de 70,00 para a folha · Então lê quanto passa e o botão para; com duas, registra
- **Teste:** `tests/js/loja-compra-da-funcionaria.test.tsx`
- **Regressão que defende:** descobrir o limite só depois
- **Status: ⬜** (contrato nasce neste PR)

