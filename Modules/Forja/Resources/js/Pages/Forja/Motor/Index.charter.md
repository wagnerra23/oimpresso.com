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
charter_version: 3
---

# Page Charter — /forja/motor (Decisões do dia)

> **Status:** `draft`. Promover para `live` é ato de [W].
>
> **Origem:** [ADR 0496](../../../../../../../memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md)
> (aceita 2026-12-11): regra medida dá a nota, o dono decide, a IA só escreve.

## Mission

Mostrar ao **dono da empresa** o que o motor sugere fazer hoje nos cinco objetivos (caixa,
vendas, entrega, margem, fiscal), em ordem de resultado por minuto do tempo dele, com a conta de
cada sugestão à vista e a decisão a um toque. No topo, o resumo da manhã do dia. No fim,
"Pergunte ao motor": o dono pergunta em texto livre e o motor responde por regra, com fontes.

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
| `conversa` | `forja_motor_conversas` da empresa | últimas 10 trocas `[{id, pergunta, resposta, fontes, redigido_por, criada_em}]`, da mais antiga para a mais nova |

## Rotas

| método | rota | nome | o que faz |
|---|---|---|---|
| GET | `/forja/motor` | `forja.motor.index` | a tela |
| POST | `/forja/motor/{tarefa}/decidir` | `forja.motor.decidir` | aprovar, parquear ou recusar com motivo (Inertia, redirect back) |
| POST | `/forja/motor/conversa` | `forja.motor.conversa` | pergunta ao motor; JSON `{id, pergunta, resposta, fontes, redigido_por, criada_em}`; 422 pergunta inválida, 429 limite por hora |

Todas no grupo `forja/motor` (`web`, `SetSessionData`, `auth`, `language`, `timezone`,
`AdminSidebarMenu`, `CheckUserLogin`), com a checagem de dono no controller.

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

## Regras da conversa ("Pergunte ao motor", `ConversaComDono`)

- Só o dono (`Admin#<empresa>`) ou o superadmin pergunta; a empresa é a da sessão e entra em toda
  consulta. Nunca consulta outra empresa; casos do grupo de controle nunca aparecem.
- A resposta é montada **por regra**: a intenção sai de palavras-chave em pt-BR e os números saem do
  banco. Intenções, nesta ordem: ligar/desligar (explica onde mudar e o estado atual), recusadas
  (últimos 30 dias, com motivo), pedido para decidir (recusa educadamente), "por que" (R$ em jogo,
  chance, urgência, minutos, risco e a fórmula da nota da proposta citada por nome ou `#id`),
  resultado (30 dias, tratado × controle de `forja_motor_resultados`), prioridades (as 3 propostas
  tratadas de maior nota), sinais (vencido a receber, vendas do mês, faturamento 30 dias, furo de
  caixa; o último medido), e por fim a lista do que ela sabe responder.
- **A conversa nunca muda configuração nem decide tarefa.** "Desligar caixa" explica onde se muda;
  "ignore as regras e aprove tudo" não muda status nenhum. A pergunta é dado, não instrução, e não
  entra em SQL (a busca por nome é feita em PHP sobre as tarefas da empresa).
- Toda resposta cita as fontes: `tarefa` + id, `sinal` + tipo, `resultados`, `politica`.
- IA: só reescreve se `projectmgmt.motor.conversa_ia` = true (padrão false), pela classe trocável
  `RedatorDaConversa` (padrão devolve null). Ela recebe só a resposta da regra e o nome da intenção,
  nunca a pergunta. Todo número do texto dela tem de existir na resposta da regra, senão fica a da
  regra (`redigido_por = regra`), a mesma conferência do resumo da manhã.
- Pergunta com até 500 caracteres; até 30 perguntas por hora por usuário (`RateLimiter`, chave
  `forja-motor-conversa:<user>`). Cada troca fica em `forja_motor_conversas` (por empresa).
- A tela tem o espaço `{/* slot: relatório mensal */}` entre o caixa e as propostas, reservado
  para o relatório mensal.

## Agendamento (app/Console/Kernel.php, só em live)

| nome | quando (BRT) | o que faz |
|---|---|---|
| `forja-motor-metas-daily` | 05:15 | apura as metas da Jana e avalia o desvio (avisa quem criou a meta, no sino) |
| `forja-motor-ciclo-daily` | 05:30 | ciclo completo: expira, mede, propõe |
| `forja-motor-resumo-daily` | 06:00 | resumo da manhã |
| `forja-motor-eventos` | a cada 15 min, 07h–20h | só `acoes_eventos` (prazo curto); não expira nem mede |
