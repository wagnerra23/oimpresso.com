---
id: resources-js-pages-loja-regras-index-casos
casos: Regras da loja · /loja/regras
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: uma chave ligada sem querer muda a venda de verdade.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): "Mostrar na venda" as peças com saldo, avisos de módulo e de cadastro, e largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome (UC-VLOJ-752, 755 e 758). -->

# Casos de Uso & Aceite — Regras da loja

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-450 a 454, 545 e 546. Aqui, o que é da tela.

## UC-REGRAL-01 · Ligar e ver o que falta
- **Persona:** dona da loja
- **Aceite:** Dado uma regra desligada que depende de cadastro · Quando abre e liga · Então lê "Antes de ligar" com o link e a tela grava a regra na empresa mostrada
- **Teste:** `tests/js/loja-regras.test.tsx`
- **Regressão que defende:** regra ligada que não faz nada sem ninguém avisar
- **Status: ⬜** (contrato nasce neste PR)

## UC-REGRAL-02 · Número da regra
- **Persona:** dona da loja
- **Aceite:** Dado o bloqueio por atraso · Quando digita 45 e salva · Então grava 45; número recusado mostra a mensagem do servidor na própria regra
- **Teste:** `tests/js/loja-regras.test.tsx`
- **Regressão que defende:** número gravado na regra errada
- **Status: ⬜** (contrato nasce neste PR)

## UC-REGRAL-03 · Desfazer
- **Persona:** dona da loja
- **Aceite:** Dado o histórico · Quando desfaz · Então pede a volta daquela mudança; mudança que já não é a última não tem botão
- **Teste:** `tests/js/loja-regras.test.tsx`
- **Regressão que defende:** desfazer que apaga uma escolha mais nova
- **Status: ⬜** (contrato nasce neste PR)

## UC-REGRAL-04 · Superadmin escolhe a empresa
- **Persona:** suporte
- **Aceite:** Dado o superadmin · Quando abre · Então vê a lista de empresas e o aviso de em qual está mexendo; a dona da loja não vê a lista
- **Teste:** `tests/js/loja-regras.test.tsx`
- **Regressão que defende:** mexer na empresa errada
- **Status: ⬜** (contrato nasce neste PR)

## UC-REGRAL-05 · Desligar com trabalho aberto
- **Persona:** dona da loja
- **Aceite:** Dado uma função com contagem, separação, reserva ou outro trabalho aberto · Quando desliga · Então lê na própria regra quantos faltam terminar, e ela segue ligada
- **Teste:** `tests/js/loja-regras.test.tsx`
- **Regressão que defende:** peça ou dinheiro preso atrás de uma tela que sumiu
- **Status: ⬜** (contrato nasce neste PR)
