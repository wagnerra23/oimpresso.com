---
id: resources-js-pages-loja-separacao-index-casos
casos: Separação · /loja/separacao
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: a loja que tem a peça precisa saber que ela já foi vendida.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Separação

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-408 a 419 (`tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`). Aqui, o que é da tela.

## UC-SEPAL-01 · Mandar o pedido do site para a loja
- **Persona:** vendedora
- **Aceite:** Dado duas lojas, uma sem todas as peças · Quando manda · Então vai para a sugerida, que tem tudo
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** mandar para loja sem a peça
- **Status: ⬜** (contrato nasce neste PR)

## UC-SEPAL-02 · Entregar diz quem recebeu
- **Persona:** vendedora
- **Aceite:** Dado a peça pronta · Quando entrega · Então pede o nome, que já vem com o da cliente na retirada
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** entrega sem saber a quem
- **Status: ⬜** (contrato nasce neste PR)
