---
page: /mensalidade/{empresa}/{cliente}
component: resources/js/Pages/RecurringBilling/Portal/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: RecurringBilling
related_us: [US-RB-074]
related_adrs: [93, 101, 104, 107, 110, 114]
tier: A
charter_version: 1
visual_source: nenhum  # sem desenho no protótipo: a tela reusa a família visual da Cobrança Recorrente (Faturas e Planos)
---

# Page Charter — /mensalidade/{empresa}/{cliente}

> **Status:** draft até [W] olhar a tela na empresa de demonstração.

## Mission

Deixar o cliente ver o contrato e as faturas dele e trocar a forma de pagamento, sem login e sem ligar para a empresa.

## Goals — Features (faz)

- Contratos do cliente: plano, valor, próxima fatura, licenças e forma de pagamento
- Faturas em aberto, vencidas e pagas, com o que compõe cada uma, a nota emitida e o boleto quando existe
- Troca da forma de pagamento, válida da próxima fatura
- Link assinado, com validade de 30 dias; só com a função ligada e o pacote da empresa ativo

## Non-Goals — Features (NÃO faz)

- ❌ Pagar com cartão na própria página: número de cartão nunca passa pelo sistema
- ❌ Cancelar ou trocar de plano sozinho

## Automation Anti-hooks

- ❌ Mostrar anotação, histórico interno ou outro cliente
- ❌ Enviar o link sozinho: quem cuida copia e manda

## Refs

- Casos: [`Index.casos.md`](Index.casos.md) · SPEC: [`US-RB-074`](../../../../../memory/requisitos/RecurringBilling/SPEC.md)
