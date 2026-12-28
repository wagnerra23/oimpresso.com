---
id: resources-js-pages-jana-conexoes-ia-charter
page: /superadmin/conexoes-ia
component: resources/js/Pages/Jana/ConexoesIa.tsx
owner: wagner
status: draft
last_validated: "2026-12-22"
parent_module: Jana
related_prototype: prototipo-ui/cowork/Wagner/conexoes-ia-page.jsx
related_adrs: [53, 93, 104]
related_us: [US-COPI-156, US-COPI-155]
runbook: memory/requisitos/Jana/RUNBOOK-conexoes-ia.md
related_casos:
  - resources/js/Pages/Jana/ConexoesIa.casos.md
alcance:
  rota: /superadmin/conexoes-ia
  rota_nome: jana.conexoes-ia.index
  permission: superadmin
  menu_hook: Modules/Superadmin/Http/Controllers/DataController.php::modifyAdminMenu
tier: A
charter_version: 1
permissao: superadmin
---

# Page Charter — `/superadmin/conexoes-ia` (Plataforma › Manutenção › Conexões de IA)

## Mission

Quem cuida da plataforma vê quem ligou o Claude em cada empresa e corta o acesso na hora.

## Goals

- Listar as conexões ligadas de todas as empresas, com pessoa, último uso, validade e consultas em 30 dias.
- Cortar uma conexão, ou todas de uma empresa cliente, com confirmação.

## Non-Goals

- Criar conexão. O dono cria em Sistema › Conectar meu Claude; a equipe, em Forja › Equipe.
- Mostrar o que foi perguntado ou respondido.
- Mudar o pacote da empresa.

## Anti-hooks

- Atravessa empresas de propósito: a rota exige o middleware `superadmin`, nunca `can('superadmin')` sozinho.
- Não mandar a chave nem o hash dela nas props.
- Não cortar todas as da equipe de uma vez: pararia as máquinas da própria plataforma.
- Não desligar por UPDATE direto: só `McpToken::revogar`, que também limpa o cache da chave.

## UX targets

- Achar uma empresa e cortar em 2 cliques e uma confirmação. Cabe em 1280 px.
