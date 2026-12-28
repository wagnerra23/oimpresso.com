---
id: resources-js-pages-loja-precoporquantidade-index-casos
casos: Preço por quantidade · /loja/preco-por-quantidade
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: o preço de atacado não pode depender da memória da vendedora.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Preço por quantidade

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-500 a 505 (`tests/Feature/Domain/Loja/PedidoPorGradeTest.php`). Aqui, o que é da tela.

## UC-PQTDL-01 · Gravar as faixas
- **Persona:** gerente
- **Aceite:** Dado a faixa de 12 peças a 10% · Quando acrescenta outra e grava · Então vai a lista inteira, e a recusa do servidor aparece
- **Teste:** `tests/js/loja-atacado-e-clientes.test.tsx`
- **Regressão que defende:** faixa perdida ao gravar
- **Status: ⬜** (contrato nasce neste PR)
