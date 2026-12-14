---
slug: 0500-motor-de-decisao-muda-da-forja-para-a-jana
number: 500
title: "O motor de decisão muda da Forja para a Jana depois da troca das telas"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-14"
module: jana
quarter: 2026-Q4
tags: [jana, forja, motor-de-decisao, estrutura-de-modulo, nome]
supersedes: []
supersedes_partially:
  - "0496-motor-de-decisao-regra-medida-ia-so-escreve"
superseded_by: []
related:
  - "0496-motor-de-decisao-regra-medida-ia-so-escreve"
  - "0499-gerente-de-gabinete-jana-cerebro-unico-whatsapp-do-dono-mcp"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
review_triggers:
  - "Função nova de cliente criada na Forja fora das pastas Motor → mover para a Jana"
  - "Etapa 8 do plano da tela única concluída → começar a mudança de pasta"
---

# ADR 0500 — O motor de decisão muda da Forja para a Jana

## Contexto

A ADR 0496 (item 1) pôs o motor de decisão em `Modules/Forja`. A Forja é a ferramenta do time interno; o
motor é produto, usado pelo dono de cada empresa. A ADR 0499 já fez da Jana o cérebro único. O resultado é
um produto só com o código em dois módulos, e quem procura a Jana não acha metade dela. Em 2026-12-14 o [W]
pediu o nome e a estrutura do módulo e respondeu "Sim, pode registrar" à mudança.

## Decisão

1. O módulo do assistente é **Jana** (`Modules/Jana`, endereço `/ia`), com cinco partes: Conversa, Tarefas,
   Prontos, Metas e Ajustes. O detalhe fica em `memory/requisitos/Jana/RUNBOOK-tela-unica.md` §2.
2. O motor (pastas `Motor` de `Modules/Forja`) muda para `Modules/Jana/Motor` **depois da etapa 8** daquele
   plano, em PRs que só mudam arquivo de pasta, sem mudar comportamento.
3. As tabelas `forja_motor_*` **não são renomeadas**.
4. Até a mudança, nada novo de cliente nasce na Forja fora das pastas `Motor`.

Só a frase "o motor mora na Forja" da ADR 0496 deixa de valer. O resto dela continua: regra medida decide,
a IA só escreve e nada roda sem o dono.

## Consequências

**Positivas:** um nome, um módulo e um lugar para procurar; a Forja volta a ser só do time.

**Negativas / Trade-offs:** cerca de 280 arquivos mudam de endereço, com rotas, agendamentos e testes a
conferir; até lá o código segue em dois módulos; o nome antigo continua nas tabelas.
