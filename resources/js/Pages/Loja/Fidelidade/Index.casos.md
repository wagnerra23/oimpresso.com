---
id: resources-js-pages-loja-fidelidade-index-casos
casos: Fidelidade por nível · /loja/fidelidade
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: ponto vale dinheiro: a conta tem de ser a mesma na tela e na venda.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Fidelidade por nível

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-510 a 514 (`tests/Feature/Domain/Loja/FidelidadePorNivelTest.php`). Aqui, o que é da tela.

## UC-FIDEL-01 · Quanto falta para subir
- **Persona:** dona da loja
- **Aceite:** Dado 820,50 comprados e Ouro em 1.000,00 · Quando abre · Então lê que faltam 179,50, e quem não gere vê os níveis sem botão de gravar
- **Teste:** `tests/js/loja-atacado-e-clientes.test.tsx`
- **Regressão que defende:** botão que dá erro ao clicar
- **Status: ⬜** (contrato nasce neste PR)
