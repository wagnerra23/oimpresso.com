---
id: resources-js-pages-loja-grupos-index-casos
casos: Grupos de lojas · /loja/grupos
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: escolher peça loja por loja faz uma loja ficar para trás.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Grupos de lojas

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-478 a 480 (`tests/Feature/Domain/Loja/GruposEComparacaoTest.php`). Aqui, o que é da tela.

## UC-GRUPL-01 · Grava só o que mudou
- **Persona:** dona da rede
- **Aceite:** Dado marcas mudadas e uma desfeita · Quando grava · Então vai só o que mudou
- **Teste:** `tests/js/loja-grupos.test.tsx`
- **Regressão que defende:** regravar o sortimento inteiro
- **Status: ⬜** (contrato nasce neste PR)

## UC-GRUPL-02 · A sugestão não grava sozinha
- **Persona:** dona da rede
- **Aceite:** Dado a sugestão · Quando usa · Então o formulário abre preenchido e avisa de que grupo a loja sai
- **Teste:** `tests/js/loja-grupos.test.tsx`
- **Regressão que defende:** loja trocada de grupo sem querer
- **Status: ⬜** (contrato nasce neste PR)
