---
id: resources-js-pages-loja-autoatendimento-index-casos
casos: Autoatendimento · /loja/autoatendimento
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Autoatendimento

> A regra de verdade está no servidor: UC-VLOJ-680 a 687 (`tests/Feature/Domain/Loja/AutoatendimentoTest.php`). Aqui, o que é da tela.

## UC-LAUTO-01 · Passar a peça e pagar
- **Persona:** cliente da loja
- **Aceite:** Dado o terminal ligado · Quando passa a peça, escolhe duas sacolas e fecha · Então manda o total que está na tela, e mostra o código para o caixa
- **Teste:** `tests/js/loja-autoatendimento.test.tsx`
- **Regressão que defende:** total calculado na tela diferente do que o servidor cobra
- **Status: ⬜** (contrato nasce neste PR)

## UC-LAUTO-02 · Tirar peça espera a atendente
- **Persona:** cliente da loja
- **Aceite:** Dado uma peça na sacola · Quando toca em Tirar · Então a peça continua lá, diz que espera a atendente, e Terminei fica parado
- **Teste:** `tests/js/loja-autoatendimento.test.tsx`
- **Regressão que defende:** cliente tirar da conta a peça que ficou na mão
- **Status: ⬜** (contrato nasce neste PR)

## UC-LAUTO-03 · A tela limpa para o próximo
- **Persona:** cliente seguinte
- **Aceite:** Dado uma sacola largada · Quando passam dois minutos sem toque · Então a tela avisa, limpa, e não mostra nada do anterior
- **Teste:** `tests/js/loja-autoatendimento.test.tsx`
- **Regressão que defende:** compra de um cliente aparecendo para outro
- **Status: ⬜** (contrato nasce neste PR)
