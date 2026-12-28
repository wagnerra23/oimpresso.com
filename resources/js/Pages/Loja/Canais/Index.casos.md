---
id: resources-js-pages-loja-canais-index-casos
casos: Estoque na internet · /loja/canais
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: a última peça da vitrine não pode ser vendida no site.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Estoque na internet

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-435 a 439 (`tests/Feature/Domain/Loja/SaldoDoCanalTest.php`). Aqui, o que é da tela.

## UC-CANIL-01 · Guardar peças da internet
- **Persona:** quem cuida do site
- **Aceite:** Dado 5 na loja · Quando guarda 2 · Então a tela diz que o canal vê 3 e grava a conta daquele canal
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** número sem mostrar o efeito
- **Status: ⬜** (contrato nasce neste PR)
