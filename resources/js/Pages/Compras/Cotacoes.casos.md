---
casos: Cotações · /compras/cotacoes
irmaos: Cotacoes.charter.md (lei) · Cotacoes.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a cotação decide para quem vai o dinheiro da compra; comparar sem o frete ou somar errado escolhe o fornecedor errado.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "trio nasce neste PR; veredito pendente da lane PHP / Pest (Estoque · MySQL)"
---

# Casos de Uso & Aceite: Cotações

> **Fonte:** [US-COM-036](../../../../memory/requisitos/Compras/SPEC.md). **Status:** ✅ passa · 🧪 com teste, sem veredito da lane · ⬜ não verificado · ❌ quebrou.

## UC-COTA-01 · Comparar com frete e gerar um pedido por fornecedor `[V0]` `[must]`
- **Aceite:** Dado Alfa a 9,50 e 20,125 com frete 30 e Beta a 10 e 18 · Quando troco o segundo item para Alfa e fecho · Então sai um pedido para Alfa de 145,3125 mais 30; fechar de novo é recusado.
- **Teste:** `tests/Feature/Estoque/CotacaoEConferenciaTest.php` (servidor) · `tests/js/compras-cotacao-e-conferencia.test.tsx` (tela)
- **Status: 🧪**

## UC-COTA-02 · Cotação da requisição `[should]`
- **Aceite:** Dado uma requisição com 7 unidades · Quando cotar · Então a cotação traz os itens dela; sem resposta, não gera pedido e continua aberta.
- **Teste:** `tests/Feature/Estoque/CotacaoEConferenciaTest.php` (servidor) · `tests/js/compras-cotacao-e-conferencia.test.tsx` (tela)
- **Status: 🧪**

## UC-COTA-03 · O que já foi pago `[should]`
- **Aceite:** Dado compras de dois fornecedores · Quando abro a cotação · Então vejo último preço, menor e quantas compras de cada um; bonificação não conta como preço.
- **Teste:** `tests/Feature/Estoque/CotacaoEConferenciaTest.php` (servidor) · `tests/js/compras-cotacao-e-conferencia.test.tsx` (tela)
- **Status: 🧪**

## UC-COTA-04 · Fornecedor, produto, filial ou cotação de fora `[T0]` `[must]`
- **Aceite:** Nada abre nem grava.
- **Teste:** `tests/Feature/Estoque/CotacaoEConferenciaTest.php` (servidor) · `tests/js/compras-cotacao-e-conferencia.test.tsx` (tela)
- **Status: 🧪**

## UC-COTA-05 · Sem ver preço de compra `[should]`
- **Aceite:** Dado alguém sem a permissão de ver preço de compra, na empresa com `custo_so_para_quem_ve` · Quando abre a cotação · Então não vê o que já foi pago a cada fornecedor; quem cota segue vendo o que responderam, e quem só acompanha não vê valor nenhum.
- **Teste:** `tests/Feature/Estoque/CotacaoEConferenciaTest.php`
- **Status: 🧪**
