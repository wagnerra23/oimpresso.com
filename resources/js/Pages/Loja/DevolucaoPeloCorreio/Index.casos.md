---
id: resources-js-pages-loja-devolucaopelocorreio-index-casos
casos: Devolução pelo correio · /loja/devolucao-pelo-correio
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: peça no correio não é peça na loja.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Devolução pelo correio

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-440 a 443 (`tests/Feature/Domain/Loja/DevolucaoPeloCorreioTest.php`). Aqui, o que é da tela.

## UC-DCORL-01 · Receber contando
- **Persona:** gerente
- **Aceite:** Dado 2 autorizadas · Quando o pacote chega · Então a contagem começa vazia e só recebe com as peças e o acerto escolhidos
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** receber no automático o que não veio
- **Status: ⬜** (contrato nasce neste PR)
