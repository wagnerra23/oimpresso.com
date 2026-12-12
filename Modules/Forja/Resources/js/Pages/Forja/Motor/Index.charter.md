---
page_id: forja-motor
page: /forja/motor
component: Modules/Forja/Resources/js/Pages/Forja/Motor/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-12"
parent_module: Forja
related_adrs: [70, 93, 496, 497]
tier: B
charter_version: 1
---

# Page Charter — /forja/motor (Decisões do dia)

> **Status:** `draft`. Promover para `live` é ato de [W].
>
> **Origem:** [ADR 0496](../../../../../../../memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md)
> (aceita 2026-12-11): regra medida dá a nota, o dono decide, a IA só escreve.

## Mission

Mostrar ao **dono da empresa** o que o motor sugere fazer hoje pelo caixa, em ordem de
resultado por minuto do tempo dele, com a conta de cada sugestão à vista e a decisão a um toque.

## Contrato de dados

| prop | origem | o que é |
|---|---|---|
| `propostas` | `forja_motor_tarefas` status `proposta`, grupo `tratado` | cartões para decidir, por nota |
| `decididas` | idem, aprovada/parqueada/recusada nos últimos 7 dias | histórico curto |
| `caixa` | `forja_motor_sinais` (inadimplencia_total, faturamento_30d) | vencido a receber e desvio de 8 semanas |
| `aprendizado` | `forja_motor_resultados` | tratado × controle, medidos em 14 dias |
| `envioLigado` | fixo `false` | envio ao cliente espera a ADR 0497 |

## Regras

- Empresa = `session('user.business_id')`; só o papel `Admin#<empresa>` ou superadmin entra.
- Casos do grupo de controle nunca aparecem.
- Recusar exige motivo. Aprovar grava recibo em `jana_acao_aprovacoes` e não envia nada.
