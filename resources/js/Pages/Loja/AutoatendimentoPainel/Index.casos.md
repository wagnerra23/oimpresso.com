---
id: resources-js-pages-loja-autoatendimentopainel-index-casos
casos: Painel do autoatendimento · /loja/autoatendimento/painel
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Painel do autoatendimento

> A regra de verdade está no servidor: UC-VLOJ-680 a 687 (`tests/Feature/Domain/Loja/AutoatendimentoTest.php`). Aqui, o que é da tela.

## UC-LAUPA-01 · Liberar e atender
- **Persona:** atendente
- **Aceite:** Dado um cliente que chamou e outro que quer tirar uma peça · Quando toca em Liberar · Então manda a liberação daquela peça
- **Teste:** `tests/js/loja-autoatendimento.test.tsx`
- **Regressão que defende:** liberar a peça de outro terminal
- **Status: ⬜** (contrato nasce neste PR)

## UC-LAUPA-02 · Sorteado só recebe depois de conferir
- **Persona:** caixa
- **Aceite:** Dado um pedido sorteado · Quando abre · Então não há botão de receber até dizer que está certo, e "diferente" pede o motivo
- **Teste:** `tests/js/loja-autoatendimento.test.tsx`
- **Regressão que defende:** pular a conferência no caixa
- **Status: ⬜** (contrato nasce neste PR)

## UC-LAUPA-03 · O código do terminal aparece uma vez
- **Persona:** gerente
- **Aceite:** Dado um terminal novo · Quando grava · Então o código aparece com onde digitar, e some em "Já digitei"
- **Teste:** `tests/js/loja-autoatendimento.test.tsx`
- **Regressão que defende:** terminal criado sem ninguém ver o código
- **Status: ⬜** (contrato nasce neste PR)
