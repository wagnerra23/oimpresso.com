---
id: resources-js-pages-loja-fotodapeca-index-casos
casos: Arrumar foto da peça · /loja/foto-da-peca
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Arrumar foto da peça

> A regra de verdade está no servidor: UC-VLOJ-579 a 581 (`tests/Feature/Domain/Loja/FotoDaPecaTest.php`). Aqui, o que é da tela.

## UC-LFOTO-01 · Recorte
- **Persona:** vendedora
- **Aceite:** Dado foto de 800 × 600 · Quando escolhe quadrada, 2 vezes mais perto, no meio · Então o recorte é de 300 × 300 no centro
- **Teste:** `tests/js/loja-foto-da-peca.test.tsx`
- **Regressão que defende:** peça cortada fora do lugar
- **Status: ⬜** (contrato nasce neste PR)

## UC-LFOTO-02 · Fundo branco
- **Persona:** vendedora
- **Aceite:** Dado parede lisa com luz de um lado e sombra da peça · Quando liga o fundo branco · Então a parede e a sombra ficam brancas e a peça fica igual; em fundo estampado, ou peça da cor do fundo, a tela avisa
- **Teste:** `tests/js/loja-foto-da-peca.test.tsx`
- **Regressão que defende:** peça comida pelo fundo sem aviso
- **Status: ⬜** (contrato nasce neste PR)

## UC-LFOTO-03 · Clareza
- **Persona:** vendedora
- **Aceite:** Dado foto escura · Quando acerta a luz sozinha · Então o mais claro vira branco e o mais escuro, preto; foto de uma cor só não muda
- **Teste:** `tests/js/loja-foto-da-peca.test.tsx`
- **Regressão que defende:** granulado
- **Status: ⬜** (contrato nasce neste PR)
