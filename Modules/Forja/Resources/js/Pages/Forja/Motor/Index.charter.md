---
page_id: forja-motor
page: /forja/motor
component: Modules/Forja/Resources/js/Pages/Forja/Motor/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-12"
parent_module: Forja
related_adrs: [70, 93, 496, 497, 498]
tier: B
charter_version: 4
---

# Page Charter — /forja/motor (Decisões do dia)

> **Status:** `draft`. Promover para `live` é ato de [W].
>
> **Origem:** [ADR 0496](../../../../../../../memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md)
> (aceita 2026-12-11): regra medida dá a nota, o dono decide, a IA só escreve.
> Envio ao cliente com aprovação pelo que o dono viu: [ADR 0497](../../../../../../../memory/decisions/0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440.md).
> Envio sem perguntar dentro dos limites do dono: [ADR 0498](../../../../../../../memory/decisions/0498-motor-envio-sem-perguntar-dentro-de-limites-do-dono.md).

## Mission

Mostrar ao **dono da empresa** o que o motor sugere fazer hoje nos cinco objetivos (caixa,
vendas, entrega, margem, fiscal), em ordem de resultado por minuto do tempo dele, com a conta de
cada sugestão à vista e a decisão a um toque. Quando a sugestão fala com o cliente, o cartão mostra
a mensagem exata que sai, e o dono aprova pelo que viu (sozinha ou em lote). No topo, o resumo da
manhã e o interruptor "Mensagens ao cliente" com a regra de envio sem perguntar. No fim, as regras
do dono por cliente e "Pergunte ao motor": o dono pergunta em texto livre e o motor responde por
regra, com fontes.

## Contrato de dados

| prop | origem | o que é |
|---|---|---|
| `resumo` | `forja_motor_resumos` da data de hoje (America/Sao_Paulo) | texto, `redigido_por`, `notificado_em`, `lido_em`, `novo`; `null` se ainda não saiu |
| `objetivos` | contagem de `forja_motor_tarefas` proposta/tratado por objetivo | `[{chave, rotulo, total, rs_em_jogo}]`, sempre os 5, na ordem da tela |
| `propostas` | `forja_motor_tarefas` status `proposta`, grupo `tratado` | cartões para decidir, por nota; `mensagem` = `{status, canal, destinatario{nome, celular mascarado}, texto, hash, marca_link, valores, tom, na_lista, limite}` montada agora com os dados do banco, só em ação que fala com o cliente |
| `decididas` | idem, aprovada/parqueada/recusada nos últimos 7 dias | histórico curto; `estado` = `{chave, rotulo, detalhe, proximo, valor}` (`EstadoDoCartao`) e `mensagem` guardada (`texto`, `editada`) |
| `caixa` | `forja_motor_sinais` (inadimplencia_total, faturamento_30d) | vencido a receber e desvio de 8 semanas |
| `aprendizado` | `forja_motor_resultados` | tratado × controle, medidos em 14 dias |
| `envioLigado` | `ChaveDeEnvio::ligado` | chave do sistema (`projectmgmt.motor.envio_cliente`) E chave da empresa (`forja_motor_politicas.envio_cliente`, padrão false) |
| `envio` | `ChaveDeEnvio` + config | `{ligado, sistema, empresa, acoes[{acao, rotulo}], horario, intervalo_horas, controle_percent, por_regra, min_titulos}` para o interruptor e a regra de envio |
| `regrasCliente` | `forja_motor_regras_cliente` | `[{id, contato_id, cliente, tipo (nao_cobrar, tom), valor, criada_em}]` |
| `regrasEnvio` | `forja_motor_regras_envio` | `[{id, acao, limite_valor, min_titulos_pagos, ativo, atualizada_em}]` (ADR 0498) |
| `motivosRecusa` | `DecisaoDoDono::MOTIVOS` | `[{chave, rotulo}]`: bom_pagador, ja_falei, valor_errado, nao_e_hora, outro |
| `conversa` | `forja_motor_conversas` da empresa | últimas 10 trocas `[{id, pergunta, resposta, fontes, redigido_por, criada_em}]`, da mais antiga para a mais nova |

## Rotas

| método | rota | nome | o que faz |
|---|---|---|---|
| GET | `/forja/motor` | `forja.motor.index` | a tela |
| POST | `/forja/motor/{tarefa}/decidir` | `forja.motor.decidir` | aprovar (`preparado_hash`, `mensagem` editada opcional), parquear ou recusar (`motivo_tipo` + `motivo`) (Inertia, redirect back) |
| POST | `/forja/motor/lote` | `forja.motor.lote` | `itens[{tarefa, preparado_hash, mensagem?}]`, até 50; cada item conferido sozinho; sucesso parcial no flash e erros em `errors.lote` |
| POST | `/forja/motor/envio` | `forja.motor.envio` | `ligado` (bool): liga ou desliga o envio ao cliente da empresa |
| POST | `/forja/motor/regras-cliente` | `forja.motor.regras-cliente.salvar` | `contato_id`, `tipo` (nao_cobrar, tom), `valor` (formal, amigavel, padrao = tira o tom) |
| DELETE | `/forja/motor/regras-cliente/{regra}` | `forja.motor.regras-cliente.remover` | tira a regra (de outra empresa = 404) |
| POST | `/forja/motor/regras-envio` | `forja.motor.regras-envio.salvar` | `acao`, `limite_valor`, `min_titulos_pagos` (≥ 3), `ativo` (ADR 0498) |
| POST | `/forja/motor/conversa` | `forja.motor.conversa` | pergunta ao motor; JSON `{id, pergunta, resposta, fontes, redigido_por, criada_em}`; 422 pergunta inválida, 429 limite por hora |

Todas no grupo `forja/motor` (`web`, `SetSessionData`, `auth`, `language`, `timezone`,
`AdminSidebarMenu`, `CheckUserLogin`), com a checagem de dono no controller.

## Regras

- Empresa = `session('user.business_id')`; só o papel `Admin#<empresa>` ou superadmin entra.
- Casos do grupo de controle nunca aparecem.
- Recusar exige um motivo rápido (cliente bom pagador, já falei com ele, valor errado, não é a hora)
  ou "outro" com texto. Todo motivo fica em `explicacao.recusa` e no `motivo` da tarefa. "Já falei"
  tira o cliente daquela ação por `silencio_ja_falei_dias` (14). "Valor errado" marca os títulos para
  conferência (`DecisaoDoDono::marcarTitulosParaConferencia`, gravado na decisão).
- Aprovar grava recibo em `jana_acao_aprovacoes` com `aprovador = dono:<id>`. Em ação que fala com o
  cliente, exige o `preparado_hash` do que o cartão mostrou; se a mensagem mudou (um título foi pago),
  nada é aprovado: "A mensagem mudou desde que você viu. Confira de novo.". O recibo guarda o
  `preparado_hash` do texto final e, se editado, `mensagem_aprovada`.
- O dono pode editar o texto. Valor e destinatário vêm do banco e não se editam. Edição que tira
  `[link de pagamento]`, põe link próprio ou cita R$ que não é dos títulos é recusada. O texto editado
  é o que sai, exatamente.
- A mensagem só sai com: chave do sistema, chave da empresa (o interruptor, desligado por padrão),
  ação na lista `envio_cliente_acoes` (cobrar_cliente, lembrar_antes_vencimento), horário comercial
  seg a sex 08h às 18h, no máximo 1 por cliente a cada 48 h, opt-out e regra "não cobrar"
  respeitados; o grupo de controle (10%) nunca recebe. O flash e a tela dizem a verdade sobre isso.
- Lote: os cartões com mensagem pronta têm caixinha; "Aprovar as N" manda cada um com o seu hash.
- Estado do cartão decidido: "Esperando o cliente" (enviada), "Resolvido: entrou R$ X" (baixa no
  título depois do envio, sem estorno), "Parado" com o motivo (horário, 48 h, opt-out, envio
  desligado, fora da lista, mensagem mudou), com o próximo passo.
- Regras do dono por cliente: `nao_cobrar` (as fontes de cobrança pulam o cliente e as propostas
  abertas dele são encerradas) e `tom` (formal, amigavel: muda o texto, nunca os números). Cria no
  cartão ou na conversa ("não cobra mais o João"); vê e tira na tela.
- Regra de envio sem perguntar (ADR 0498): por ação, com valor máximo por título e mínimo de títulos
  pagos (≥ 3). Roda antes do executor (`forja:motor:executar`); dentro de todos os limites, aprova com
  `aprovador = regra:<id>`; fora, o cartão espera o dono. Chave de emergência
  `projectmgmt.motor.envio_por_regra`. Desligada por padrão.
- `propostas` segue uma lista só, por nota; os chips (Todos, Caixa, Vendas, Entrega, Margem,
  Fiscal) só filtram na tela, sem mudar a ordem.
- Resumo da manhã: montado por regra (`ResumoDaManha`, 06:00 BRT, um por empresa e por dia).
  A IA só reescreve se `projectmgmt.motor.resumo_ia` = true, e todo número do texto dela tem de
  existir no texto da regra, senão fica o da regra. Aviso ao dono só dentro do sistema
  (`notificado_em`).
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
- **A conversa nunca muda configuração nem decide tarefa.** A única regra que ela cria é "não cobrar
  o <cliente>", dita pelo dono (`RegrasDoDono::naoCobrarPeloNome`; nome ambíguo ou inexistente
  pergunta qual, sem chutar; fonte `regra` + id). "Desligar caixa" explica onde se muda;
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
| `forja-motor-executar` | a cada 15 min | aplica a regra de envio do dono (ADR 0498) e executa as aprovadas |
