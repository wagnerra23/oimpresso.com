---
id: requisitos-jana-runbook-conectar-claude
slug: jana-runbook-conectar-claude
title: "Jana — Runbook da tela Conectar meu Claude (/ia/conectar-claude)"
type: runbook
module: Jana
tela: Jana/ConectarClaude
owner: W
status: ativo
date: "2026-12-22"
last_validated: "2026-12-22"
related_adrs:
  - 0053-mcp-server-governanca-como-produto
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
preconditions:
  - "Usuário com o papel Admin da própria empresa (ou superadmin), fora do Modo Suporte"
  - "Jana no pacote da empresa (jana_module)"
  - "Trava US-COPI-154 no ar no servidor MCP: sem ela a chave de cliente vê ferramenta da equipe"
steps:
  - "Abrir Sistema › Conectar meu Claude"
  - "Conectar computador, dar um nome e baixar a conexão"
  - "Abrir o arquivo no Claude Desktop, confirmar a instalação e perguntar 'Como está a empresa hoje?'"
  - "Voltar à tela: a conexão mostra quando foi usada"
  - "Desligar e conferir que, em até um minuto, o Claude daquele computador deixa de responder"
---

# RUNBOOK — Conectar meu Claude (`/ia/conectar-claude`)

> **Irmãos:** [`ConectarClaude.charter.md`](../../../resources/js/Pages/Jana/ConectarClaude.charter.md) (lei) · [`ConectarClaude.casos.md`](../../../resources/js/Pages/Jana/ConectarClaude.casos.md) (casos) · [`jana-conectar-claude.contract.json`](../../../governance/design/contracts/jana-conectar-claude.contract.json) (textos)
> **Âncora de design:** `prototipo-ui/cowork/Wagner/conectar-claude-page.jsx`

## 1. De onde vem cada dado

| dado | dono |
|---|---|
| conexões | `mcp_tokens` do usuário logado, não desligadas e dentro da validade |
| nome | `mcp_tokens.name` |
| usado em | `mcp_tokens.last_used_at`, gravado pelo servidor MCP |
| validade | `mcp_tokens.expires_at`, padrão do `McpToken::gerar` |
| arquivo | `PacoteClaudeDesktop`, o mesmo da equipe |

## 2. Se der errado

- **O cliente não vê o item:** não tem o papel Admin da empresa, ou a Jana não está no pacote.
- **"Desligue uma conexão antes de criar outra":** já há 5 ligadas.
- **Desliguei e ele ainda responde:** o servidor MCP guarda a conferência da chave por até um minuto.
- **Notebook perdido:** desligar a conexão com aquele nome. As outras seguem.

## 3. Conferência depois do deploy

```bash
curl -sv https://oimpresso.com/ia/conectar-claude 2>&1 | grep '^< HTTP'   # 302 sem login
```

Logado: captura da tela com a lista. Não criar chave de cliente antes de conferir, com uma chave de fora da operadora, que o servidor lista só as ferramentas de negócio.
