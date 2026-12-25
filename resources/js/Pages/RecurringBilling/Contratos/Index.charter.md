---
page: /recurring-billing/contratos
component: resources/js/Pages/RecurringBilling/Contratos/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: RecurringBilling
related_us: [US-RB-072, US-RB-073, US-RB-079]
related_adrs: [93, 101, 104, 107, 110, 114]
tier: A
charter_version: 1
visual_source: nenhum  # sem desenho no protótipo: a tela reusa a família visual da Cobrança Recorrente (Faturas e Planos)
---

# Page Charter — /recurring-billing/contratos

> **Status:** draft até [W] olhar a tela na empresa de demonstração.

## Mission

Dizer a quem cuida das mensalidades o que vence, quem deve, como a carteira anda e o que não bate, e ligar cada função por empresa.

## Goals — Features (faz)

- Agenda: reajuste, fim de contrato, teste, cancelamento marcado, licença usada além do contratado e risco de sair
- Reajuste pelo índice de cada contrato, com teto, prévia, segunda aprovação e desfazer
- Atrasados: quem deve, por faixa de dias, com acordo parcelado (prévia antes de fechar) e o que falta no cadastro para protesto
- Números: movimento do mês, motivos, previsão com o assinado e o suposto, valor e tempo médio por cliente, quem ficou, custo de trazer um cliente, comissão e repasse
- Ajuda da IA, só no clique: explica quem pode sair e reescreve a mensagem pronta
- Conferência: contrato sem fatura, fatura sem conta a receber, acordo com a fatura antiga viva, paga sem nota
- Bloqueado por engano volta com um clique, com o aviso pronto para copiar
- Clientes de cada revenda, com situação, valor por mês e repasse
- Funções: liga e desliga por empresa; tudo nasce desligado
- Planilha: importa com conferência antes de gravar e exporta a carteira
- Cada aba carrega só o que mostra (`Inertia::defer`)

## Non-Goals — Features (NÃO faz)

- ❌ Enviar mensagem, protesto ou aviso ao cliente: o texto só fica pronto para copiar
- ❌ Percentual único para uma lista de assinaturas: é a rotina do Financeiro (US-FIN-100)
- ❌ Emitir boleto ou nota

## Automation Anti-hooks

- ❌ Ligar função sem a pessoa
- ❌ Bloquear licença fora da empresa que cobra a mensalidade do sistema
- ❌ Usar o `business_id` do pedido: sempre o da sessão

## Refs

- Casos: [`Index.casos.md`](Index.casos.md) · SPEC: [`US-RB-072, US-RB-073`](../../../../../memory/requisitos/RecurringBilling/SPEC.md)
