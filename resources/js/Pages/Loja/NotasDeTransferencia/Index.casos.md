---
id: resources-js-pages-loja-notasdetransferencia-index-casos
casos: Notas de transferência · /loja/notas-de-transferencia
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: peça na estrada entre dois CNPJs sem nota é apreensão.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Notas de transferência

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-660 a 667 (`tests/Feature/Domain/Loja/TransferenciaComNotaTest.php`). Aqui, o que é da tela.

## UC-NTRAN-01 · A nota de cada uma, e só o botão que adianta
- **Persona:** gerente
- **Aceite:** Dado transferências com nota pronta, incompleta, transmitida, sem nota e de outra empresa · Quando abre a tela · Então cada uma diz a situação e o que falta, a conferência aparece por extenso, e "Preparar nota" só existe na que está sem nota ou incompleta
- **Teste:** `tests/js/loja-notas-e-acerto.test.tsx`
- **Regressão que defende:** oferecer nota onde não há transferência
- **Status: ⬜** (contrato nasce neste PR)

## UC-NTRAN-02 · Custo e Fiscal só para quem pode
- **Persona:** vendedora
- **Aceite:** Dado quem não vê custo nem o Fiscal · Quando abre a tela · Então não há valor, nem atalho, nem botão de preparar
- **Teste:** `tests/js/loja-notas-e-acerto.test.tsx`
- **Regressão que defende:** custo à vista
- **Status: ⬜** (contrato nasce neste PR)
