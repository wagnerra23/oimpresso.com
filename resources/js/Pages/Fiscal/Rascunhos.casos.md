---
casos: Fiscal/Rascunhos — Notas a transmitir (condicional e transferência entre lojas)
irmaos: Rascunhos.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: nota transmitida não volta; por isso a pessoa confere e clica duas vezes.
owner: wagner
last_run: "2026-12-25"
related_us: [US-VEST-033]
---

# Casos de Uso & Aceite — Fiscal/Rascunhos

> O servidor está em `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php` (UC-VLOJ-650 a 659) e `TransferenciaComNotaTest.php` (UC-VLOJ-660 a 667). Aqui, o que é da tela.

## UC-FRASC-01 · Conferir não transmite
- **Persona:** quem cuida do fiscal da loja
- **Aceite:** Dado uma nota pronta · Quando abre e clica em Transmitir · Então nada vai ainda; só "Confirmar e transmitir" envia, e a tela diz o número
- **Teste:** `tests/js/loja-notas-e-acerto.test.tsx`
- **Regressão que defende:** nota transmitida por engano
- **Status: ⬜** (contrato nasce neste PR)

## UC-FRASC-02 · Pendência trava, e quem só vê não age
- **Persona:** quem cuida do fiscal da loja
- **Aceite:** Dado uma nota com pendência · Então Transmitir fica desligado · Dado quem só tem `fiscal.nfe.view` · Então não há Transmitir nem Descartar · O crédito do ICMS só vai se a pessoa marcar
- **Teste:** `tests/js/loja-notas-e-acerto.test.tsx`
- **Regressão que defende:** transmitir nota incompleta
- **Status: ⬜** (contrato nasce neste PR)
