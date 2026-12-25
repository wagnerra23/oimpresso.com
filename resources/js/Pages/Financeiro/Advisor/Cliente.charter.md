---
id: resources-js-pages-financeiro-advisor-cliente-charter
page-id: financeiro-advisor-cliente
status: draft
owner: eliana
route: /advisor/cliente/{empresa}
controller: Modules\Financeiro\Http\Controllers\Advisor\AdvisorPortalController@cliente
related_us: [US-FIN-102]
shell: none (portal do contador, fora do AppShellV2)
created: 2026-12-24
page: /advisor/cliente/{empresa}
component: resources/js/Pages/Financeiro/Advisor/Cliente.tsx
last_validated: "2026-12-24"
parent_module: Financeiro
related_prototype: n/a (segue o Login do portal e o Design System)
tier: B
charter_version: 1
---

# Charter — Cliente do contador

## Mission
O contador vê o resultado do mês do cliente que deu acesso e baixa as contas do mês, sem pedir arquivo por mensagem.

## Goals
- Mostrar receitas, despesas e resultado do mês escolhido.
- Baixar as contas do mês em planilha.

## Non-Goals
- NÃO grava nada: não há botão que mude dado do cliente.
- NÃO soma clientes diferentes.

## UX targets
- Voltar para "Meus clientes" em um clique; o mês troca sem sair da página.

## Automation / Anti-hooks
- Anti-hook: cliente sem acesso ativo, ou com a função desligada, responde 404.
