---
id: resources-js-pages-loja-ia-index-casos
casos: Ajuda da IA · /loja/ia
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: texto e compra errados saem com o nome da loja.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Ajuda da IA

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-455 a 459, 534 e 535. Aqui, o que é da tela.

## UC-IAL-01 · O limite acabou
- **Persona:** gerente
- **Aceite:** Dado a empresa no limite, ou sem limite · Quando abre · Então o botão está apagado e a tela diz por quê
- **Teste:** `tests/js/loja-ia.test.tsx`
- **Regressão que defende:** botão que gasta sem limite
- **Status: ⬜** (contrato nasce neste PR)

## UC-IAL-02 · A descrição é da pessoa
- **Persona:** gerente
- **Aceite:** Dado o texto da IA · Quando muda e grava · Então vai o texto que ela escreveu
- **Teste:** `tests/js/loja-ia.test.tsx`
- **Regressão que defende:** texto da IA gravado por cima da correção
- **Status: ⬜** (contrato nasce neste PR)

## UC-IAL-03 · Compra incompleta não grava
- **Persona:** compradora
- **Aceite:** Dado linha sem peça, quantidade ou custo · Quando grava · Então a tela diz o que falta e nada vai ao servidor
- **Teste:** `tests/js/loja-ia.test.tsx`
- **Regressão que defende:** compra com custo zero
- **Status: ⬜** (contrato nasce neste PR)

## UC-IAL-04 · A diferença do papel aparece
- **Persona:** compradora
- **Aceite:** Dado o total do papel diferente da soma · Quando lê · Então a tela mostra os dois e pede para conferir
- **Teste:** `tests/js/loja-ia.test.tsx`
- **Regressão que defende:** nota lida errada passando batido
- **Status: ⬜** (contrato nasce neste PR)

## UC-IAL-05 · Preencher só o vazio
- **Persona:** gerente
- **Aceite:** Dado o nome já digitado no cadastro · Quando pede pela foto · Então o nome fica e só o vazio é preenchido
- **Teste:** `tests/js/loja-ia.test.tsx`
- **Regressão que defende:** IA apagando o que a pessoa digitou
- **Status: ⬜** (contrato nasce neste PR)

## UC-IAL-06 · Nota que já foi lançada
- **Persona:** compradora
- **Aceite:** Dado a foto de uma nota que já virou compra (pelo XML, por foto ou digitada) · Quando grava · Então a tela diz em qual compra ela está e só grava se a pessoa confirmar que é outra nota
- **Teste:** `tests/js/loja-ia.test.tsx`
- **Regressão que defende:** a mesma mercadoria entrar duas vezes no estoque e nas contas a pagar
- **Status: ⬜** (contrato nasce neste PR)
