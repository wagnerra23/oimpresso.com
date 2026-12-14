---
slug: 0499-gerente-de-gabinete-jana-cerebro-unico-whatsapp-do-dono-mcp
number: 499
title: "Gerente de gabinete: Jana como cérebro único, avisos no WhatsApp do dono, escopo gráfica e leitura pelo MCP"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-12"
module: projectmgmt
quarter: 2026-Q4
tags: [forja, motor, jana, whatsapp, mcp, gerente-de-gabinete, multi-tenant, aprovacao-humana]
supersedes: []
supersedes_partially: []
amends: []
superseded_by: []
related:
  - "0496-motor-de-decisao-regra-medida-ia-so-escreve"
  - "0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440"
  - "0498-motor-envio-sem-perguntar-dentro-de-limites-do-dono"
  - "0440-jana-propoe-acao-usuario-confirma"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
review_triggers:
  - "Ferramenta MCP de negócio que grava, aprova ou envia → violação, retirar a ferramenta"
  - "Resposta do dono no WhatsApp tratada como aprovação → violação, corrigir"
  - "Aviso ao dono enviado para número que não é do dono da empresa → desligar o aviso"
  - "Pedido para atender outro vertical (saúde, associação) → ADR própria"
---

# ADR 0499 — Gerente de gabinete: Jana como cérebro único, avisos no WhatsApp do dono, escopo gráfica e leitura pelo MCP

## Contexto

O plano do gerente de gabinete (documento "Usabilidade do motor", 12/12/2026) mostrou que o
oimpresso tem duas peças separadas: o motor de decisão (regra e medição decidem, ADR 0496) e a
Jana (conversa com IA de verdade, mas sem poder agir). Para ficar no nível do Claude Duet, o dono
precisa de uma conversa só, no celular, e de um gerente que conheça a empresa inteira. Em
2026-12-12 o [W] respondeu "Sim às 5" às decisões do plano.

## Decisão

1. **Jana é o cérebro único do gerente.** A Jana entende o pedido do dono e usa as funções do motor
   como ferramentas. A regra da ADR 0496 continua: regra e medição decidem o que propor, a IA
   entende e escreve, e nada sai sem cartão (ou sem regra do dono, ADR 0498).
2. **Avisos ao dono saem pelo WhatsApp do canal da própria empresa**, só para `business.owner_id`,
   com opt-in por empresa desligado por padrão. O celular do dono precisa ser diferente do número do
   canal; se for igual, nada é enviado. Responder no WhatsApp só devolve um link assinado: aprovar
   continua exigindo o cartão. O número do dono sai da caixa de clientes, do bot e da memória de
   cliente da empresa dele.
3. **Escopo agora é a gráfica.** Comunicação visual, produção, compras, fiscal, financeiro e vendas.
   Saúde, associação, oficina, vestuário e restaurante ficam fora até haver cliente deles.
4. **O dono pode ler a empresa pelo MCP** (`/api/mcp`) com o token pessoal dele. As ferramentas de
   negócio só leem: o `business_id` vem sempre do usuário do token, nunca de argumento, e só quem
   vê o motor na tela (`Admin#<empresa>` ou superadmin) recebe as ferramentas.
5. A fase 4b do motor (PR #12316) entrou no main.

## Justificativa

Unir os dois cérebros evita duas conversas e dois jeitos de entender o dono, sem abrir mão do
controle: a ação continua presa ao cartão. O WhatsApp é onde o dono já está, e o opt-in por empresa
mantém tudo desligado até ele querer. O MCP dá ao [W] um gerente na WR2 já, e as ferramentas que ele
usa são as mesmas que a Jana vai usar dentro do produto.

## Consequências

**Positivas:** o dono recebe o resumo e os avisos urgentes no celular sem abrir o sistema; o [W]
usa o próprio Claude como gerente da WR2; as ferramentas de leitura ficam prontas para a Jana.

**Negativas / Trade-offs:** o conector web do Claude.ai pede OAuth, que o servidor MCP ainda não tem,
então o dono liga pelo Claude Code ou pelo app de computador. Quem usa o MCP também vê as
ferramentas da equipe de desenvolvimento; para outros donos será preciso um servidor separado.
Conversa de dono que só tem ID interno do WhatsApp, sem número, ainda não sai da caixa de clientes.
