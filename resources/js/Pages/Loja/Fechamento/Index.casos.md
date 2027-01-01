---
id: resources-js-pages-loja-fechamento-index-casos
casos: Fechamento do dia · /loja/fechamento
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: quem tem mais de uma loja abre uma tela só no fim do dia.
owner: wagner
last_run: "2026-12-31"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Fechamento do dia

> 2026-12-31: recebido também com o que entrou em Lançamentos (UC-VLOJ-822). Muda só o servidor.

> 2026-12-25: vendido e recebido já sem o devolvido do dia, como no Resumo e no Comparar (UC-VLOJ-742).

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-420 a 422 (`tests/Feature/Domain/Loja/FechamentoDaRedeTest.php`). Aqui, o que é da tela.

## UC-FECHL-01 · Com pendência, só com o motivo
- **Persona:** gerente
- **Aceite:** Dado loja com caixa aberto · Quando tenta fechar · Então o botão só libera com o motivo escrito, e ele vai junto
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** fechar o dia sem dizer por quê
- **Status: ⬜** (contrato nasce neste PR)
