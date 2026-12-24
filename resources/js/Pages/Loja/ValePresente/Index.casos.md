---
id: resources-js-pages-loja-valepresente-index-casos
casos: Vale-presente · /loja/vales-presente
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: o vale é dívida da loja; quem mexe na tela precisa ver o mesmo saldo que o caixa vai aceitar.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Vale-presente

> O saldo, o uso na venda e a separação entre empresas ficam em UC-VLOJ-220 a 226 (`tests/Feature/Domain/Loja/ValePresenteTest.php` e `tests/Feature/Domain/Loja/CupomEValeDoisCaixasTest.php`). Aqui, o que é da tela.

## UC-VALEP-01 · Vender e imprimir
- **Persona:** vendedora no caixa
- **Aceite:** Dado o valor e a forma de pagamento · Quando vende · Então o código inteiro aparece uma vez, com o botão de imprimir
- **Teste:** `tests/js/loja-vale-presente.test.tsx`
- **Regressão que defende:** código perdido depois de vender
- **Status: ⬜** (contrato nasce neste PR)

## UC-VALEP-02 · O que a loja deve e o saldo de um código
- **Persona:** gerente
- **Aceite:** Dado vales vendidos hoje · Quando abre a tela · Então vê o total devido, o aviso de que esse dinheiro fica fora do fechamento, e consulta o saldo pelo código
- **Teste:** `tests/js/loja-vale-presente.test.tsx`
- **Regressão que defende:** gaveta que não bate sem ninguém saber por quê
- **Status: ⬜** (contrato nasce neste PR)

## UC-VALEP-03 · Cancelar
- **Persona:** gerente
- **Aceite:** Dado um vale com saldo · Quando cancela · Então lê quanto devolver e em que forma; sem permissão, o botão fica parado com o motivo escrito
- **Teste:** `tests/js/loja-vale-presente.test.tsx`
- **Regressão que defende:** devolver o valor errado
- **Status: ⬜** (contrato nasce neste PR)
