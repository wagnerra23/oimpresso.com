---
id: resources-js-pages-financeiro-advisor-senha-charter
page-id: financeiro-advisor-senha
status: draft
owner: eliana
route: /advisor/senha/{contador}
controller: Modules\Financeiro\Http\Controllers\Advisor\AdvisorAuthController@senha
related_us: [US-FIN-102]
shell: none (portal do contador, fora do AppShellV2)
created: 2026-12-24
page: /advisor/senha/{contador}
component: resources/js/Pages/Financeiro/Advisor/Senha.tsx
last_validated: "2026-12-24"
parent_module: Financeiro
related_prototype: n/a (segue o Login do portal e o Design System)
tier: B
charter_version: 1
---

# Charter — Criar a senha do portal do contador

## Mission
O contador convidado cria a própria senha e entra no portal, sem que a empresa que convidou conheça essa senha.

## Goals
- Abrir só pelo link assinado enviado ao e-mail do contador, com prazo.
- Criar a senha uma vez; depois dela o link não troca mais nada.

## Non-Goals
- NÃO troca senha de quem já tem uma.
- NÃO mostra o link nem a senha para a empresa que convidou.

## UX targets
- Um cartão, dois campos, um botão. O erro aparece junto do campo, em português.

## Automation / Anti-hooks
- Anti-hook: a página nunca mostra dado de cliente (é antes do login).
- Função `portal_do_contador` desligada: 404.
