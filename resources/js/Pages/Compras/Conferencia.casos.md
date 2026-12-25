---
casos: Conferência da mercadoria · /compras/{id}/conferencia
irmaos: Conferencia.charter.md (lei) · Conferencia.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a conferência tira mercadoria do estoque e cria crédito com o fornecedor; errar a conta muda saldo e dinheiro.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "trio nasce neste PR; veredito pendente da lane PHP / Pest (Estoque · MySQL)"
---

# Casos de Uso & Aceite: Conferência da mercadoria

> **Fonte:** [US-COM-034](../../../../memory/requisitos/Compras/SPEC.md). **Status:** ✅ passa · 🧪 com teste, sem veredito da lane · ⬜ não verificado · ❌ quebrou.

## UC-CONF-01 · Falta e defeito viram devolução, uma vez só `[V0]` `[must]`
- **Aceite:** Dado 10 recebidas a 12,50 · Quando digo 7 boas e 1 amassada · Então o saldo fica 7 e a devolução em 37,50, com o motivo; mais do que 10, defeito sem motivo e segunda conferência são recusados.
- **Teste:** `tests/Feature/Estoque/CotacaoEConferenciaTest.php` (servidor) · `tests/js/compras-cotacao-e-conferencia.test.tsx` (tela)
- **Status: 🧪**

## UC-CONF-02 · Conferência cega `[should]`
- **Aceite:** Dado a regra ligada · Quando abro · Então a quantidade não vem do servidor; depois de conferir, vem.
- **Teste:** `tests/Feature/Estoque/CotacaoEConferenciaTest.php` (servidor) · `tests/js/compras-cotacao-e-conferencia.test.tsx` (tela)
- **Status: 🧪**

## UC-CONF-03 · Compra de fora, sem permissão ou desligada `[T0]` `[must]`
- **Aceite:** Não abre.
- **Teste:** `tests/Feature/Estoque/CotacaoEConferenciaTest.php` (servidor) · `tests/js/compras-cotacao-e-conferencia.test.tsx` (tela)
- **Status: 🧪**
