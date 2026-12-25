---
id: resources-js-pages-loja-tendencias-index-casos
casos: Tendências pelas fotos · /loja/tendencias
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Tendências pelas fotos

> A regra de verdade está no servidor: UC-VLOJ-698 a 706 (`tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php`). Aqui, o que é da tela.

## UC-LTEND-01 · Ver o gasto antes e ler uma por uma
- **Persona:** compradora
- **Aceite:** Dado 3 fotos por ler e 100 respostas no mês · Quando manda ler · Então a tela já disse que gasta 3, e pede uma foto por vez até acabar
- **Teste:** `tests/js/loja-tendencias.test.tsx`
- **Regressão que defende:** gastar a IA sem avisar, ou parar no meio
- **Status: ⬜** (contrato nasce neste PR)

## UC-LTEND-02 · Do que se repete para a compra
- **Persona:** compradora
- **Aceite:** Dado uma tendência que falta na loja e outra que vende bem · Quando abre · Então vê as fotos de cada uma, a situação, e o botão leva à verba da coleção e à previsão da categoria
- **Teste:** `tests/js/loja-tendencias.test.tsx`
- **Regressão que defende:** botão para tela que a pessoa não abre
- **Status: ⬜** (contrato nasce neste PR)
