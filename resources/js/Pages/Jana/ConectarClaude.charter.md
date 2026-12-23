---
id: resources-js-pages-jana-conectar-claude-charter
page: /ia/conectar-claude
component: resources/js/Pages/Jana/ConectarClaude.tsx
owner: wagner
status: draft
last_validated: "2026-12-22"
parent_module: Jana
related_prototype: prototipo-ui/cowork/Wagner/conectar-claude-page.jsx
related_adrs: [53, 93, 104]
related_us: [US-COPI-155, US-COPI-154]
runbook: memory/requisitos/Jana/RUNBOOK-conectar-claude.md
related_casos:
  - resources/js/Pages/Jana/ConectarClaude.casos.md
alcance:
  rota: /ia/conectar-claude
  rota_nome: jana.conectar-claude.index
  permission: jana.access
  menu_hook: Modules/Jana/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: jana_module
tier: A
charter_version: 1
permissao: jana.access
---

# Page Charter — `/ia/conectar-claude` (Sistema › Conectar meu Claude)

## Mission

O dono da empresa liga o próprio Claude ao oimpresso sem pedir ajuda, e desliga quando quiser.

## Goals

- Criar uma conexão com nome e baixar o arquivo do Claude Desktop.
- Listar as próprias conexões ligadas, com o último uso e a validade.
- Desligar uma conexão, com confirmação.
- Dizer o que o Claude pode e o que não pode fazer.

## Non-Goals

- Ver ou desligar conexão de outra pessoa. Isso é da aba "Conexões de IA", em Plataforma › Manutenção.
- Mostrar a chave na tela.
- Aprovar, alterar ou enviar pelo Claude.

## Anti-hooks

- Não aceitar id de usuário nem de empresa em pedido: o dono é quem está logado (ADR 0093).
- Não mandar a chave nem o hash dela nas props, em log ou em mensagem de erro.
- Não abrir no Modo Suporte: a chave valeria na empresa do operador, não na que ele está vendo.
- Não listar conexão desligada ou vencida como ligada.

## UX targets

- Conectar em até 3 cliques. Cabe em 1280 px sem rolagem lateral.
- Erro ao lado do campo, dizendo o que fazer.
