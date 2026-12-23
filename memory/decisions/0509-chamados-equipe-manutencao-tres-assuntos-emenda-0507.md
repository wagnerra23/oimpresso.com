---
slug: 0509-chamados-equipe-manutencao-tres-assuntos-emenda-0507
number: 509
title: "Chamados, Equipe e Manutenção são três assuntos, e a decisão do dono é na Jana (emenda à ADR 0507)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-22"
module: vozdocliente
quarter: 2026-Q4
tags: [chamados, equipe, manutencao, jana, navegacao, aprovacao, suporte]
supersedes: []
superseded_by: []
amends: ["0507-forja-vira-chamados-um-caminho-so-emenda-0495"]
related:
  - "0495-chamado-de-suporte-com-ia"
  - "0496-motor-de-decisao-regra-medida-ia-so-escreve"
  - "0368-funil-admissao-feature-pesquisa-propoe-w-admite"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
review_triggers:
  - "Ligar a rotina automática do Claude para pegar chamados"
  - "Pedido para avisar quem relatou fora do sistema (e-mail ou WhatsApp)"
---

# ADR 0509 — Chamados, Equipe e Manutenção são três assuntos

## Contexto

A ADR 0507 juntou tudo que era da Forja em seis abas de Chamados. Ao ver as abas, o [W] escreveu:
*"acho que precisa separar melhor os assuntos"*. O protótipo separado foi aprovado em 2026-12-22:
*"A separação do protótipo está aprovada: Chamados, Equipe, Jana e Manutenção."* Sobre levar ao
sistema também a conversa com quem relatou, respondeu *"Pode levar"*.

## Decisão

1. **Chamados** (`/voz-do-cliente`) é só o que os clientes relataram: Entrada, Em andamento e Concluídos.
2. **Equipe** (`/forja/trabalho`) é o trabalho de dentro: Lista, Quadro, Planejamento e Entregas.
   "Aprovar" vira um botão no topo, que só aparece quando há o que aprovar.
3. **Manutenção** recebe a parte técnica: saúde do sistema, MCP, integrador, acesso ao MCP e sessões.
4. **A decisão do dono é na Jana**, no canal Chamados, só do superadmin. Aprovar conclui o chamado e
   responde a quem relatou. Não publica nada.
5. **Quem relatou recebe resposta** dentro do sistema, em "Meus chamados": pergunta, resposta, e
   "Ainda não resolveu", que devolve o chamado para a Entrada.
6. **A tarefa não guarda o relato.** A Equipe lê o texto ao vivo, com a permissão do chamado.

## O que muda na ADR 0507

Os itens 1 (seis abas), 3 (onde espera quem não é superadmin), 7 (Técnico) e 9 (sem resposta a quem
relatou) passam a valer como descrito acima. O número único, o acompanhamento da tarefa e a privacidade
do relato continuam.

## Consequências

**Positivas:** cada tela responde uma pergunta só; quem relata sabe o que aconteceu.

**Negativas:** o menu da plataforma ganha um item (oito). O nome de código segue `forja.*`.

**Fica para depois:** a versão mais simples da tela Equipe que está no protótipo (gaveta da tarefa e
nova tarefa) e a rotina automática do Claude, que só liga com o ok do [W].
