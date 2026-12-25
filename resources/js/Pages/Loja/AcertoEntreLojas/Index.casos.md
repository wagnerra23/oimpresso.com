---
id: resources-js-pages-loja-acertoentrelojas-index-casos
casos: Acerto entre lojas · /loja/acerto-entre-lojas
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: sem o acerto, a loja que recebe pela outra parece vender mais e a outra parece ter calote.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Acerto entre lojas

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-670 a 679 (`tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`). Aqui, o que é da tela.

## UC-ACELJ-01 · Acertar mostra o tamanho antes
- **Persona:** dona da rede
- **Aceite:** Dado 2 operações, 130,00 · Quando clica em Acertar · Então a tela diz quantas, até quando e quanto, e só grava depois de confirmar, com os números que a pessoa viu
- **Teste:** `tests/js/loja-notas-e-acerto.test.tsx`
- **Regressão que defende:** fechar sem conferir
- **Status: ⬜** (contrato nasce neste PR)

## UC-ACELJ-02 · Só o último se desfaz
- **Persona:** dona da rede
- **Aceite:** Dado dois acertos · Quando abre a tela · Então só o mais novo tem Desfazer, com confirmação; quem não usa todas as lojas não fecha nem desfaz
- **Teste:** `tests/js/loja-notas-e-acerto.test.tsx`
- **Regressão que defende:** desfazer um acerto no qual o seguinte se apoia
- **Status: ⬜** (contrato nasce neste PR)

## UC-ACELJ-03 · Recusa e tela vazia explicadas
- **Persona:** dona da rede
- **Aceite:** Dado números que mudaram, ou todas as lojas com o mesmo CNPJ · Quando acerta ou abre · Então a tela diz o motivo e como ver loja por loja
- **Teste:** `tests/js/loja-notas-e-acerto.test.tsx`
- **Regressão que defende:** tela vazia sem explicação
- **Status: ⬜** (contrato nasce neste PR)
