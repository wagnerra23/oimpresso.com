---
id: resources-js-pages-recurring-billing-portal-index-casos
casos: Página do cliente da mensalidade · /mensalidade/{empresa}/{cliente}
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é a única tela sem login do módulo — o link errado mostraria a dívida de outro.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-25 (PR #13440, contrato da mensalidade) — Pest EXECUTADO em MySQL 8 e vitest EXECUTADO, os dois fora da CI; o Status segue do manifesto G-7. ---- REGISTRO ANTERIOR: 2026-12-24 (PR do contrato da mensalidade) — Pest EXECUTADO em MySQL 8 e vitest EXECUTADO, os dois fora da CI; o Status segue 🧪 até o manifesto G-7."
---

# Casos de Uso & Aceite — Página do cliente (`/mensalidade/{empresa}/{cliente}`)

> **Âncora:** US-RB-074 do [SPEC](../../../../../memory/requisitos/RecurringBilling/SPEC.md).

## UC-RBPOR-01 · Sem link válido, nada aparece · `must` `[T0]`
- **Aceite:** Dado a função desligada, o pacote da empresa sem a Cobrança Recorrente, o link sem assinatura, com número trocado ou vencido, Então a página diz que o link não vale e não mostra dado nenhum.
- **Teste:** [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) — `UC-RBPOR-01`.
- **Regressão que defende:** ver a conta de outro cliente trocando o número.
- **Status: 🧪**

## UC-RBPOR-02 · O cliente vê só o que é dele · `must` `[T0]` `[V0]`
- **Aceite:** Então vê os contratos dele, as faturas, o que compõe cada uma e a nota emitida; cancelada, anotação e dado interno não saem.
- **Teste:** [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) — `UC-RBPOR-02`.
- **Regressão que defende:** vazar anotação ou fatura de outro.
- **Status: 🧪**

## UC-RBPOR-03 · O cliente troca a forma de pagamento · `must` `[T0]` `[V0]`
- **Aceite:** Quando escolhe boleto, Pix ou cartão no próprio contrato, Então vale da próxima fatura e fica registrado que foi o cliente; contrato de outro não existe (404) e forma fora da lista é recusada.
- **Teste:** [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) — `UC-RBPOR-03`.
- **Regressão que defende:** trocar a forma de outro cliente.
- **Status: 🧪**

## UC-RBPOR-04 · A troca só acontece no botão · `must`
- **Aceite:** Então escolher na lista não envia nada; o botão Trocar envia pelo link assinado que veio do servidor; link vencido diz o que fazer.
- **Teste:** [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBPOR-04`.
- **Regressão que defende:** troca por toque sem querer no celular.
- **Status: 🧪**

## UC-RBPOR-05 · A segunda via do boleto que já saiu · `must`
- **Aceite:** Dado um boleto já emitido, Então ele aparece na fatura dele com a linha digitável, sem depender de variável do servidor.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBPOR-05`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** cliente sem a segunda via de um boleto que existe.
- **Status: 🧪**

---

## Refs

- Charter (lei): [`Index.charter.md`](Index.charter.md)
- Símbolo: `PortalDaMensalidadeController`
- Gate: `scripts/casos-coverage-guard.mjs` ([ADR 0264](../../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md))
