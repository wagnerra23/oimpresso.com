---
slug: 0507-forja-vira-chamados-um-caminho-so-emenda-0495
number: 507
title: "O módulo Forja vira Chamados: um caminho só, da entrada à entrega (emenda à ADR 0495)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-22"
module: vozdocliente
quarter: 2026-Q4
tags: [chamados, forja, voz-do-cliente, navegacao, aprovacao, suporte]
supersedes: []
superseded_by: []
amends: ["0495-chamado-de-suporte-com-ia"]
related:
  - "0495-chamado-de-suporte-com-ia"
  - "0496-motor-de-decisao-regra-medida-ia-so-escreve"
  - "0368-funil-admissao-feature-pesquisa-propoe-w-admite"
  - "0105-cliente-como-sinal-guiar-sem-mandar"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
review_triggers:
  - "Pedido para o cliente entrar no módulo Chamados"
  - "Pedido para avisar ou responder quem abriu o chamado (US-VOZDOCLIENTE-007)"
  - "Pedido para unir as tabelas do chamado e da tarefa numa só"
---

# ADR 0507 — O módulo Forja vira Chamados

## Contexto

Em 2026-12-22 o [W] pediu o redesenho da tela Chamados e quis poder agir sobre o chamado, não só ler.
Ao ver a ação "Virar tarefa", perguntou se aquilo não era a mesma aprovação da Forja. Em seguida
decidiu, textual: *"o Modulo Forja vai se tornar Chamados. Eu entendo melhor assim."* Recebeu a
proposta das seis abas e do comportamento de cada uma e respondeu: *"Pode seguir"*.

Até aqui o mesmo trabalho tinha dois nomes e duas portas: o relato do cliente em Chamados e a tarefa
da equipe na Forja, com números diferentes.

## Decisão

1. **Um módulo para a pessoa: Chamados.** O item "Forja" sai do menu. As telas dele são abas de
   Chamados, nesta ordem, que é o caminho do chamado: **Entrada**, **Aprovar**, **Em andamento**,
   **Concluídos**, **Planejamento** e **Técnico**.
2. **Um número só.** O chamado 12, quando aceito, é o trabalho CHAM-12. Se voltar e for aceito de
   novo, é CHAM-12-2.
3. **Aceitar** põe o chamado para andar. Aceito pelo superadmin, vai direto para Em andamento; aceito
   por outra pessoa, espera em Aprovar (ADR 0368).
4. **O chamado acompanha o trabalho.** Recusado ou cancelado, volta para a Entrada com o motivo.
   Concluído, o chamado fecha. Retomado, volta a andar.
5. **Fechar** pede motivo (resolvido, duplicado, não vamos fazer) e só vale na Entrada. Fechado reabre.
6. **O texto e o nome de quem abriu ficam na Entrada**, com a permissão que já existia
   (`vozdocliente.triar`, só a própria empresa, ou superadmin). O trabalho leva o número, a tela e um
   título escrito por quem aceitou.
7. **Cada aba usa a permissão que a tela dela já exigia.** Técnico é só do superadmin.
8. **"Decisões do dia" fica na Jana** (ADR 0496). `/forja` passa a levar a Chamados. Os endereços
   antigos continuam funcionando.
9. **O cliente não entra no módulo** e ainda não recebe resposta por ele.

## O que muda na ADR 0495

A 0495 registrou *"não misture os módulos"* e que o `VozDoCliente` não lê tabela de outro módulo.
Isso continua no código para o que entra: cada canal chama o contrato `AbrirChamado`. A emenda vale
para o que sai: ao aceitar, o `VozDoCliente` cria a tarefa pelo `TaskCrudService` da Jana, ouve a
mudança de situação dela e lê a situação para dizer em que aba o chamado está. Os módulos
`VozDoCliente` e `Forja` seguem separados no código; o que se une é o que a pessoa vê.

O item 4 da 0495 (a IA abre a tarefa pelo MCP) deve passar por este mesmo caminho quando for feito.

## Consequências

**Positivas:** uma porta, um nome e um número para o mesmo trabalho; quem abre a Entrada vê onde cada
chamado está.

**Negativas:** o menu da equipe passa a depender do módulo `VozDoCliente` instalado (conferido em
produção em 2026-12-22: instalado). Os nomes de código, rotas e permissões seguem `forja.*` e
`jana.mcp.*`, então quem lê o código encontra dois nomes.

**Fica para depois:** uma lista só de Entrada (hoje são duas telas, "Dos clientes" e "Da equipe"),
Concluídos mostrando só chamados, e a resposta ao cliente.
