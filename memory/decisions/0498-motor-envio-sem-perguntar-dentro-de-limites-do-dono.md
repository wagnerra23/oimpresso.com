---
slug: 0498-motor-envio-sem-perguntar-dentro-de-limites-do-dono
number: 498
title: "Motor manda cobrança sem perguntar, só dentro dos limites que o dono põe (extensão da ADR 0497)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-12"
module: projectmgmt
quarter: 2026-Q4
tags: [forja, motor, whatsapp, cobranca, envio-a-terceiro, aprovacao-humana, regra-do-dono, multi-tenant]
supersedes: []
supersedes_partially: []
amends: ["0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440"]
superseded_by: []
related:
  - "0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440"
  - "0496-motor-de-decisao-regra-medida-ia-so-escreve"
  - "0440-jana-propoe-acao-usuario-confirma"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
review_triggers:
  - "Mensagem enviada por regra fora de um dos limites do dono → violação, desligar envio_por_regra"
  - "Reclamação de cliente final por mensagem enviada por regra → rever limites padrão"
  - "Envio por regra para cliente com regra nao_cobrar ou opt-out → violação, parar o envio"
  - "Pedido para mandar por regra ação que não seja cobrança → ADR própria"
---

# ADR 0498 — Motor manda cobrança sem perguntar, só dentro dos limites que o dono põe (extensão da ADR 0497)

## Contexto

A ADR 0497 (item 3) exige aprovação do dono por mensagem ou por lote exibido, e lista "envio sem
aprovação (automático)" como gatilho de ADR própria. Com o envio ligado, o dono aprova todo dia as
mesmas cobranças pequenas para clientes que sempre pagam. Em 2026-12-12 o [W] decidiu, nas palavras
dele: "pode mandar sem perguntar sim eu quero". Esta é a ADR própria que a 0497 pede.

## Decisão

1. **Regra do dono.** O dono de uma empresa pode criar uma regra permanente que deixa o motor mandar
   mensagem de cobrança sem a aprovação de cada mensagem. A regra é por empresa e por ação
   (`forja_motor_regras_envio`: `business_id`, `acao`, `limite_valor`, `min_titulos_pagos`, `ativo`,
   `criado_por`). Nasce desligada; sem regra, nada muda.
2. **Só dentro dos limites que o dono põe**, todos ao mesmo tempo:
   - valor máximo por título (nenhum título da mensagem passa do limite);
   - só cliente com 3 ou mais títulos já pagos (o dono pode pedir mais, nunca menos);
   - só as ações da lista do sistema (`envio_cliente_acoes`);
   - horário comercial, no máximo 1 mensagem por cliente a cada 48 h, opt-out respeitado, regra
     `nao_cobrar` e "já falei com ele" respeitadas;
   - grupo de controle mantido (caso de controle nunca é aprovado pela regra);
   - chave de envio da empresa ligada.
   Fora de qualquer limite, o cartão continua esperando o dono, como na 0497.
3. **A regra vale como a aprovação do dono.** O recibo em `jana_acao_aprovacoes` registra
   `aprovador = regra:<id>`, o dono que criou a regra e o `preparado_hash` do texto exato. O executor
   só manda o texto com esse hash e confere de novo, na hora, que a regra continua ligada.
4. **Chave de emergência.** `projectmgmt.motor.envio_por_regra` desligada faz toda regra parar de
   aprovar e de valer na execução; os cartões voltam a esperar o dono.
5. **Auditoria por empresa:** criar, mudar e desligar a regra, e cada aprovação por regra, ficam
   registrados com `business_id`.

## Justificativa

O dono continua decidindo: ele escreve a regra e os limites, vê o que ela permite em palavras simples
e desliga quando quiser. Os riscos caros da 0497 continuam fechados (valor e destinatário vêm do
banco, o hash prende o texto, os limites de frequência valem igual). A regra só tira o clique
repetido nos casos pequenos e de cliente bom pagador.

Reabrir se os gatilhos acenderem ou se o dono pedir regra para ação que não seja cobrança.

## Consequências

**Positivas:** cobrança pequena de cliente bom pagador sai no horário certo sem esperar o dono;
o dono gasta o tempo dele só nos casos grandes ou duvidosos.

**Negativas / Trade-offs:** uma mensagem pode sair num dia em que o dono preferia segurar; ele
precisa desligar a regra ou pôr o cliente em "não cobrar". A contagem de títulos pagos usa o status
`quitado`; cliente que paga sempre em parcelas pode demorar a entrar.

**Riscos mitigados:** envio automático sem limite, envio para cliente novo ou que contesta, envio
fora de hora, envio com a chave da empresa desligada, envio sem registro.

## Referências

- ADR 0497 — envio ao cliente com aprovação do dono (item 3 estendido aqui)
- ADR 0496 — motor de decisão
- `Modules/Forja/Services/Motor/RegraDeEnvioDoDono.php`, `Modules/Forja/Services/Motor/Acoes/ExecutorDeAcoes.php`
