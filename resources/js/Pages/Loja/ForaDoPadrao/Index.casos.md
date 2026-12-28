---
id: resources-js-pages-loja-foradopadrao-index-casos
casos: Fora do padrão · /loja/fora-do-padrao
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: sem a comparação, desconto alto em loja de liquidação parece desvio.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Fora do padrão

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-430 a 432 (`tests/Feature/Domain/Loja/ForaDoPadraoTest.php`). Aqui, o que é da tela.

## UC-FPADL-01 · O alerta diz contra quem
- **Persona:** dona da rede
- **Aceite:** Dado 15% contra 3% da rede · Quando abre · Então lê a frase com as duas contas e abre as vendas do caso
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** número sem comparação
- **Status: ⬜** (contrato nasce neste PR)
