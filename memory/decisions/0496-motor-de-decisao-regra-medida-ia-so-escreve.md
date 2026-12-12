---
slug: 0496-motor-de-decisao-regra-medida-ia-so-escreve
number: 496
title: "Motor de decisão do oimpresso — decide por regra medida, a IA só escreve, e nada roda sem o dono"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-12"
module: projectmgmt
quarter: 2026-Q4
tags: [forja, jana, ia, motor-de-decisao, proativo, aprovacao-humana, multi-tenant, aprendizado]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - "0070-jira-style-task-management-current-md-removed"
  - "0440-jana-propoe-acao-usuario-confirma"
  - "0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440"
  - "0141-agents-tool-use-pattern-claude-code"
  - "0093-multi-tenant-isolation-tier-0"
  - "0252-provider-llm-default-openai-camada-a"
  - "0062-separacao-runtime-hostinger-ct100"
pii: false
review_triggers:
  - "O dono marca como útil menos da metade das tarefas do resumo em 30 dias → rever os sinais antes de crescer"
  - "Os casos tratados não superam o grupo de controle em 60 dias → rever as ações, não os avisos"
  - "Qualquer ação executada sem aprovação → violação desta ADR, parar e investigar"
  - "Pedido de modo automático para alguma ação → exige ADR própria"
---

# ADR 0496 — Motor de decisão do oimpresso: decide por regra medida, a IA só escreve, e nada roda sem o dono

## Contexto

O oimpresso tem funções boas e soltas: régua de cobrança (`ReguaCobrancaJob`, desligada por padrão),
metas com apuração e farol (`jana_metas`, `ApuracaoService`), alerta de desvio (`AlertaService`),
painel da produção com atrasos (`PainelDaProducao`), oportunidades de venda (`OportunidadesTool`) e o
brief diário da Jana. Nenhuma camada junta esses sinais, decide o que importa hoje e avisa o dono.
Duas peças existentes nem rodam sozinhas: a apuração das metas do cliente só roda ao criar a meta ou
no backfill, e `AlertaService::avaliar` não tem chamador agendado.

O Wagner pediu um motor que pense, agrupe as tarefas por objetivo e seja proativo, mas que **crie o
meio de pensar corretamente** em vez de sair fazendo. O desenho completo está no Claude Doc "Motor de
decisão do oimpresso: desenho completo" (2026-12-12). O Wagner aceitou esta regra-mãe em 2026-12-12.

Alternativa descartada: deixar um modelo de linguagem escolher e ordenar as ações. Varia entre
execuções, custa por chamada, não se explica em números e pode ser desviado por texto de cliente
(injeção).

## Decisão

1. **O motor é a camada acima das funções.** Ele roda o ciclo observar → medir → agrupar → ranquear →
   avisar → propor → aprender, por empresa. Cobrança, orçamento, produção, estoque e fiscal entram
   como **ferramentas** do motor, não como produtos separados. O motor mora na Forja
   (pastas `Motor` dentro de `Modules/Forja/{Services,Entities,Console,Http}`), em tabelas próprias `forja_motor_*` com `business_id` e escopo global
   desde o início; as tabelas do time (`mcp_*`) continuam sem empresa e não recebem dado de cliente.
2. **Decide por regra medida.** Sinais, desvio, R$ em jogo, chance de dar certo, urgência, minutos do
   dono e risco são calculados em PHP puro, versionado e testado. A mesma entrada dá a mesma lista,
   e cada tarefa carrega a explicação em números.
3. **A IA só escreve.** O modelo redige o resumo e as mensagens, conversa com o dono e lê respostas
   de cliente por um leitor isolado, sem ferramentas, que devolve a intenção num JSON fechado. Ele
   não escolhe, não ordena, não define destinatário nem valor.
4. **Nada roda sem o dono.** Toda ação vira proposta e segue a ADR 0440: confirmação explícita,
   execução pelo mesmo serviço da tela com as permissões de quem confirma, auditoria. Envio ao cliente
   segue a ADR 0497.
5. **Aprende pelo dado.** Cada proposta grava a previsão; no fim da janela o motor confere no banco
   o que aconteceu (título baixado, orçamento aprovado), nunca pela palavra de alguém. Um grupo de
   controle sorteado (padrão 10% dos casos elegíveis) fica sem a ação do motor, para medir o ganho
   real. Entre empresas só circulam contagens agregadas, nunca dado de cliente.
6. **Avisa pouco.** Na hora, só acima de um limiar e com prazo curto ou risco fiscal; o resto vai ao
   resumo da manhã ou fica na lista. O limiar é configuração por empresa e o valor padrão é decidido
   à parte.
7. **Isolamento Tier 0.** Toda tabela nova tem `business_id` com escopo (ADR 0093); todo coletor de
   sinal recebe `business_id` no construtor, nunca do modelo (ADR 0141). Roda pelo agendador e pela
   fila que já existem, sem daemon (ADR 0062).

Fica **fora** desta ADR: o provedor de IA (a ADR 0252 vale até uma ADR nova), o limiar padrão, os
números de horas e preço, e os clientes do piloto.

## Justificativa

Regra explícita é o que permite pensar corretamente: dá para medir, testar, explicar e corrigir.
Separar decisão (código) de escrita (IA) deixa o custo de IA perto de zero por empresa, torna o
motor imune a texto de cliente na hora de decidir e mantém o dono como quem aprova. O grupo de
controle é o que separa resultado de coincidência e vira o número do relatório ao dono.

Reabrir se os gatilhos de revisão acenderem ou se surgir sinal que só um modelo consiga ler
(nesse caso o modelo vira um coletor de sinal, e a decisão continua em código).

## Consequências

**Positivas:** uma camada só para todas as frentes; decisões auditáveis e reproduzíveis; aprendizado
medido; custo de IA baixo; funções existentes reaproveitadas como ferramentas.

**Negativas / Trade-offs:** cada sinal novo exige código e teste; regras de conflito precisam ser
mantidas; o grupo de controle deixa uma fração dos casos sem a ação do motor (a régua normal segue).

**Riscos mitigados:** ação sem aprovação, decisão desviada por injeção, mistura de dados entre
empresas, aviso demais, ganho atribuído ao motor sem prova.

## Referências

- Claude Doc "Motor de decisão do oimpresso: desenho completo" (2026-12-12)
- ADR 0440 — proposta e confirmação · ADR 0497 — envio ao cliente com aprovação
- ADR 0141 — ferramentas com `business_id` no construtor · ADR 0093 — isolamento · ADR 0062 — sem daemons
- `Modules/Jana/Services/ApuracaoService.php`, `Modules/Jana/Services/AlertaService.php`,
  `Modules/Producao/Services/PainelDaProducao.php`, `Modules/Financeiro/Services/ReguaCobrancaConfig.php`
