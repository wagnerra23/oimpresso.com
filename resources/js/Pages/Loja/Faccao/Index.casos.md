---
id: resources-js-pages-loja-faccao-index-casos
casos: Confecção e facção · /loja/faccao
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): ordem sem ficha técnica e aviso do módulo que falta (UC-VLOJ-755 e 756). -->

# Casos de Uso & Aceite — Confecção e facção

> A regra de verdade está no servidor: UC-VLOJ-572 a 576 (`tests/Feature/Domain/Loja/FaccaoTest.php`). Aqui, o que é da tela.

## UC-LFACC-01 · A conta do retorno antes de gravar
- **Persona:** dona da confecção
- **Aceite:** Dado 10 M a 8,00 de mão de obra · Quando marca 6 boas e 1 perdida · Então lê 6 peças e 48,00 a pagar, e envia exatamente isso
- **Teste:** `tests/js/loja-ultimos-casos.test.tsx`
- **Regressão que defende:** pagar por peça perdida
- **Status: ⬜** (contrato nasce neste PR)

## UC-LFACC-02 · Não recebe mais do que falta
- **Persona:** dona da confecção
- **Aceite:** Dado 4 M com a facção · Quando digita 5 · Então avisa e não deixa gravar
- **Teste:** `tests/js/loja-ultimos-casos.test.tsx`
- **Regressão que defende:** estoque de peça que não existe
- **Status: ⬜** (contrato nasce neste PR)

## UC-LFACC-03 · Material em falta
- **Persona:** dona da confecção
- **Aceite:** Dado a ficha pedindo 25 m e 15 m em casa · Quando abre a ordem · Então diz o que falta e não deixa mandar
- **Teste:** `tests/js/loja-ultimos-casos.test.tsx`
- **Regressão que defende:** tecido negativo
- **Status: ⬜** (contrato nasce neste PR)
