---
id: requisitos-jana-guia-dono-claude-mcp
title: "Guia do dono — ligar o seu Claude ao oimpresso (MCP de negócio)"
type: runbook
module: Jana
owner: W
status: ativo
last_validated: '2026-12-12'
related_us:
  - US-COPI-152
  - US-COPI-154
---

# Ligar o seu Claude ao oimpresso

Com isto o seu Claude passa a ler o motor de decisão da sua empresa: o resumo do dia, os
cartões de decisão, os títulos vencidos e as OS atrasadas. Ele **só lê e sugere**. Aprovar,
editar a mensagem ou recusar continua sendo no cartão dentro do oimpresso: cada resposta traz
o link do cartão.

A chave de um cliente só alcança os dados da empresa dele: as consultas internas da equipe do
oimpresso não aparecem nem podem ser chamadas (US-COPI-154).

## 1. Antes de começar

- Use o **seu** usuário de dono da empresa (o mesmo que abre a tela **Decisões do dia**,
  `/forja/motor`). As tools de negócio só aparecem para o dono da empresa.
- O usuário precisa da permissão `jana.mcp.use` (é a que libera o servidor MCP). Se faltar, o
  Claude recebe "não autorizado" ao conectar.
- O servidor MCP só responde no servidor onde ele está ligado (`MCP_TOOLS_EXPOSED=true`, hoje o
  CT 100), publicado em `mcp.oimpresso.com` — o mesmo endereço que a extensão `.dxt` do time usa.
  É o endereço usado abaixo.

## 2. Criar o seu token

Um jeito, à sua escolha:

- **Pela tela:** entre no oimpresso, abra `/team-mcp/team`, ache o seu usuário e clique em
  **Gerar token**. Copie na hora: o token (`mcp_...`) aparece uma vez só.
- **Pelo terminal do servidor:** `php artisan mcp:token:gerar --user=<seu id> --name="Claude do Wagner"`.

O token vale 180 dias. Guarde como senha: quem tiver o token lê os dados da sua empresa. Se
vazar, revogue na mesma tela (`/team-mcp/team` → seu usuário → tokens → revogar) e gere outro.

## 3. Ligar o Claude

Endereço do conector: `https://mcp.oimpresso.com/api/mcp`
Autenticação: cabeçalho `Authorization: Bearer mcp_...` (o seu token).

- **Claude Code (terminal):**
  `claude mcp add --transport http oimpresso https://mcp.oimpresso.com/api/mcp --header "Authorization: Bearer mcp_SEU_TOKEN"`
- **Claude Desktop:** na mesma tela `/team-mcp/team`, **Gerar .dxt** cria a extensão já com o
  seu token; abra o arquivo no Claude Desktop.
- **Conector personalizado que pede só a URL** (sem campo para o token): esse tipo de conector
  entra por login OAuth, que o servidor do oimpresso ainda não oferece. Use um dos dois acima.

## 4. O que pedir

| Você pergunta | Tool que o Claude usa |
|---|---|
| "Como está a empresa hoje?" | `motor-resumo` — resumo da manhã, números, comparação com a mesma época, decisões esperando |
| "O que precisa de mim?" | `motor-cartoes` com `so_o_que_precisa_de_mim` — cartões com motivo, valor, chance e link |
| "Me mostra a mensagem do cartão 123" | `motor-cartao` — o texto exato que iria ao cliente |
| "Por que a Gráfica Alfa está em primeiro?" | `motor-perguntar` — a conversa do motor, só responde |
| "Quem mais me deve?" | `financeiro-titulos-vencidos` |
| "Quais OS estão atrasadas?" | `producao-os-atrasadas` |

## 5. O que ele não faz

- Não aprova, não recusa, não edita e não manda mensagem a cliente.
- Não cria cobrança nem a regra "não cobrar": isso é pedido na tela, em **Pergunte ao motor**.
- Não vê outra empresa: a empresa é sempre a do usuário do token.
