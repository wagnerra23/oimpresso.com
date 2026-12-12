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
charter_version: 2
---

# Page Charter — /forja/motor (Decisões do dia)

> **Status:** `draft`. Promover para `live` é ato de [W].
>
> **Origem:** [ADR 0496](../../../../../../../memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md)
> (aceita 2026-12-11): regra medida dá a nota, o dono decide, a IA só escreve.

## Mission

Mostrar ao **dono da empresa** o que o motor sugere fazer hoje nos cinco objetivos (caixa,
vendas, entrega, margem, fiscal), em ordem de resultado por minuto do tempo dele, com a conta de
cada sugestão à vista e a decisão a um toque. No topo, o resumo da manhã do dia.

## Contrato de dados

| prop | origem | o que é |
|---|---|---|
| `resumo` | `forja_motor_resumos` da data de hoje (America/Sao_Paulo) | texto, `redigido_por`, `notificado_em`, `lido_em`, `novo`; `null` se ainda não saiu |
| `objetivos` | contagem de `forja_motor_tarefas` proposta/tratado por objetivo | `[{chave, rotulo, total, rs_em_jogo}]`, sempre os 5, na ordem da tela |
| `propostas` | `forja_motor_tarefas` status `proposta`, grupo `tratado` | cartões para decidir, por nota |
| `decididas` | idem, aprovada/parqueada/recusada nos últimos 7 dias | histórico curto |
| `caixa` | `forja_motor_sinais` (inadimplencia_total, faturamento_30d) | vencido a receber e desvio de 8 semanas |
| `aprendizado` | `forja_motor_resultados` | tratado × controle, medidos em 14 dias |
| `envioLigado` | fixo `false` | envio ao cliente espera a ADR 0497 |

## Regras

- Empresa = `session('user.business_id')`; só o papel `Admin#<empresa>` ou superadmin entra.
- Casos do grupo de controle nunca aparecem.
- Recusar exige motivo. Aprovar grava recibo em `jana_acao_aprovacoes` e não envia nada.
- `propostas` segue uma lista só, por nota; os chips (Todos, Caixa, Vendas, Entrega, Margem,
  Fiscal) só filtram na tela, sem mudar a ordem.
- Resumo da manhã: montado por regra (`ResumoDaManha`, 06:00 BRT, um por empresa e por dia).
  A IA só reescreve se `projectmgmt.motor.resumo_ia` = true, e todo número do texto dela tem de
  existir no texto da regra, senão fica o da regra. Aviso só dentro do sistema (`notificado_em`);
  nada por WhatsApp/e-mail nesta fase (ADR 0497).
- Abrir a tela pelo dono (`Admin#<empresa>`) marca o resumo como lido; o superadmin olhando não marca.

## Agendamento (app/Console/Kernel.php, só em live)

| nome | quando (BRT) | o que faz |
|---|---|---|
| `forja-motor-metas-daily` | 05:15 | apura as metas da Jana e avalia o desvio (avisa quem criou a meta, no sino) |
| `forja-motor-ciclo-daily` | 05:30 | ciclo completo: expira, mede, propõe |
| `forja-motor-resumo-daily` | 06:00 | resumo da manhã |
| `forja-motor-eventos` | a cada 15 min, 07h–20h | só `acoes_eventos` (prazo curto); não expira nem mede |
