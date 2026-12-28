---
id: resources-js-pages-loja-orcamento-index-casos
casos: Orçamento de compra · /loja/orcamento
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: sem a conta, a verba da coleção só estoura depois da nota.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Orçamento de compra

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-474 (`tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php`). Aqui, o que é da tela.

## UC-ORCL-01 · Quanto ainda pode, ou quanto passou
- **Persona:** compradora
- **Aceite:** Dado 1.000,00 de verba e 780,00 usados · Quando abre · Então lê que ainda pode 220,00; passou da verba, diz quanto; e grava a verba da linha
- **Teste:** `tests/js/loja-compra-planejada.test.tsx`
- **Regressão que defende:** barra que esconde o estouro
- **Status: ⬜** (contrato nasce neste PR)
