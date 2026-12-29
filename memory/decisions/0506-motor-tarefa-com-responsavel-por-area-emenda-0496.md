---
slug: 0506-motor-tarefa-com-responsavel-por-area-emenda-0496
number: 506
title: "Motor: cada tarefa tem uma área, e o dono escolhe quem da equipe responde por ela (emenda à ADR 0496)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-21"
module: projectmgmt
quarter: 2026-Q4
tags: [motor, jana, equipe, responsavel, area, chat, multi-tenant]
supersedes: []
superseded_by: []
related:
  - "0496-motor-de-decisao-regra-medida-ia-so-escreve"
  - "0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440"
  - "0498-motor-envio-sem-perguntar-dentro-de-limites-do-dono"
  - "0499-gerente-de-gabinete-jana-cerebro-unico-whatsapp-do-dono-mcp"
  - "0501-jana-modulo-nucleo-todo-modulo-se-conecta"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
review_triggers:
  - "Pedido para o responsável aprovar pagamento, preço ou margem"
  - "Pedido para avisar o responsável pelo WhatsApp (a ADR 0499 limita o aviso ao dono)"
  - "Empresa querendo mais de uma pessoa na mesma área"
---

# ADR 0506 — Tarefa do motor com responsável por área

## Contexto

Em 2026-12-21 o [W] decidiu que o trabalho do dia passa a chegar pelo chat: *"eu gostaria que todo
trabalho, seja feito no chat. acho muito mais fácil o sistema me avisar quando tenho que me mover"*.
Na mesma conversa ele aprovou começar pelo destinatário por papel: *"sim, comece pelo destinatário
por papel no motor"*.

Até aqui toda tarefa do motor ia para o dono. A tela do motor, o cartão dentro do título do
Financeiro, os cartões das telas do trabalho e a decisão conferiam só o papel `Admin#<empresa>` ou
o superadmin. O item 4 da ADR 0496 diz "nada roda sem o dono", e o RUNBOOK da tela única
recomendava "começar pelo dono". Numa empresa em que a cobrança é da Eliana e a OS é da Daniela,
o cartão de cobrança aparecia para quem não cobra, e o Financeiro escondia o cartão de quem cobra.

## Decisão

1. **Toda tarefa do motor pertence a uma área**, tirada do tipo da ação e fixada em código:
   financeiro, fiscal, produção, compras, comercial, pessoas ou dono. Tipo novo sem área cai em
   **dono** (fecha por padrão).
2. **O dono escolhe quem responde por cada área**, uma pessoa por área, só usuário da própria
   empresa. Sem escolha, nada muda: a área continua com o dono.
3. **O responsável vê e decide só as tarefas da área dele**, nos mesmos cartões e pelo mesmo
   caminho de decisão, com o mesmo recibo. O recibo diz `responsavel:<id>` em vez de `dono:<id>`.
4. **O dono continua vendo e decidindo tudo.** Escolher responsável não tira nada do dono.
5. **Fica sempre com o dono:** aprovar pagamento, pagar conta, preço, margem, metas de venda e o que
   ele mesmo pediu na conversa (recado e orçamento). Essas ações estão na área "dono" e não podem ir
   para outra pessoa. A regra mestre de valor segue intacta.
6. **Só o dono configura:** quem responde, os degraus de confiança, as regras e a chave de envio.
   O responsável não muda degrau e não aprova em lote.
7. **O aprendizado do jeito de escrever continua só com o dono.** Texto aprovado pelo responsável
   não ensina o "jeito do dono".
8. **O aviso no WhatsApp continua só para o dono** (ADR 0499). Levar o aviso ao responsável é outra
   decisão.
9. **Passar uma área para outra pessoa é do Jana Pro** ([W] 2026-12-21: "Sim, só no Pro"). Sem o
   Pro, escolher alguém é recusado e ninguém além do dono vê ou decide as tarefas; as escolhas já
   feitas ficam guardadas e voltam a valer quando o Pro volta. Devolver a área ao dono vale em
   qualquer plano. O plano é lido por `App\Support\Plataforma\PlanoDaJana`, o mesmo dono do selo
   do header (`jana_pro_module` na assinatura ativa da empresa).

O que muda na ADR 0496 é só o item 4: "nada roda sem o dono" passa a ser **nada roda sem o dono ou
sem a pessoa que o dono escolheu para aquela área**. O resto da 0496 continua.

## Consequências

**Positivas:** a cobrança chega a quem cobra, e o cartão volta a aparecer dentro do título do
Financeiro para essa pessoa. É o primeiro passo para cada pessoa da equipe receber o próprio
trabalho no chat da Jana. O recibo passa a dizer quem decidiu e em que papel.

**Negativas:** o dono deixa de ser o único ponto de controle das áreas que delegar. A defesa é ele
mesmo escolher, ver tudo e poder desfazer a escolha a qualquer hora.

**Fica para depois:** a tela onde o dono escolhe (Ajustes da Jana e a tela do motor), a lista das
tarefas do responsável na conversa da Jana, o aviso ao responsável e mais de uma pessoa por área.
