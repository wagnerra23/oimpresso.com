---
id: requisitos-jana-runbook-conexoes-ia
slug: jana-runbook-conexoes-ia
title: "Jana — Runbook da tela Conexões de IA (/superadmin/conexoes-ia)"
type: runbook
module: Jana
tela: Jana/ConexoesIa
owner: W
status: ativo
date: "2026-12-22"
last_validated: "2026-12-22"
related_adrs:
  - 0053-mcp-server-governanca-como-produto
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
preconditions:
  - "Superadmin da plataforma (username em administrator_usernames)"
steps:
  - "Abrir Plataforma › Manutenção › Conexões de IA"
  - "Conferir a empresa, a pessoa, o último uso e as consultas em 30 dias"
  - "Cortar uma conexão, ou Cortar todas da empresa, e confirmar"
  - "Para impedir nova conexão, tirar a Jana do pacote da empresa em Clientes › Pacotes"
---

# RUNBOOK — Conexões de IA (`/superadmin/conexoes-ia`)

> **Irmãos:** [`ConexoesIa.charter.md`](../../../resources/js/Pages/Jana/ConexoesIa.charter.md) (lei) · [`ConexoesIa.casos.md`](../../../resources/js/Pages/Jana/ConexoesIa.casos.md) (casos) · [`jana-conexoes-ia.contract.json`](../../../governance/design/contracts/jana-conexoes-ia.contract.json) (textos)
> **Âncora de design:** `prototipo-ui/cowork/Wagner/conexoes-ia-page.jsx`

## 1. De onde vem cada dado

| dado | dono |
|---|---|
| conexões | `mcp_tokens` não desligadas e dentro da validade, de todas as empresas |
| empresa e pessoa | `users.business_id` do dono da chave |
| consultas em 30 dias | `mcp_audit_log`, chamadas de ferramenta que deram certo, por `mcp_token_id` |
| quem cortou | `mcp_tokens.revoked_by` e `revoked_at` |

## 2. Se der errado

- **Cortei e ainda responde:** o servidor MCP guarda a conferência da chave por até um minuto.
- **A empresa reapareceu:** o dono conectou de novo. Tire a Jana do pacote e corte outra vez.
- **Cortei uma chave da equipe:** gere outra em Forja › Equipe. A antiga não volta.

## 3. Conferência depois do deploy

```bash
curl -sv https://oimpresso.com/superadmin/conexoes-ia 2>&1 | grep '^< HTTP'   # 302 sem login
```

Logado como superadmin: captura da tela com a aba acesa. Não cortar chave real no teste.
