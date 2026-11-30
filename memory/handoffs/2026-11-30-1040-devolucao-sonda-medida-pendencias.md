---
date: "2026-11-30"
time: "1040 BRT"
slug: "devolucao-sonda-medida-pendencias"
tldr: "A Nova devolução (/sell-return/create) foi medida em produção com a sonda do design-diff nos dois temas, a 1440 px. A sonda ganhou peso e tamanho da célula (#11627, #11628) e o silêncio do devcontainer-firewall foi prorrogado até 01/12 (#11629). Restam: confirmar a run agendada do firewall, levar 4 decisões de Vendas ao [W] e 2 lacunas da sonda."
decided_by: [M]
cycle: null
prs: [11627, 11628, 11629]
us: []
next_steps:
  - "Confirmar a run agendada de 30/11 do devcontainer-firewall.yml; se falhou, consertar init-firewall.sh antes de 02/12"
  - "Levar ao [W] as 4 decisões de Vendas da Nova devolução (lista abaixo)"
  - "PR da sonda: medir a tipografia do cabeçalho (th) da tabela"
  - "PR da sonda: --salvar grava por download e nenhum navegador da sessão deixa o arquivo legível"
related_adrs: ["0130-handoff-append-only-mcp-first", "0438-artefato-substitui-cowork-como-superficie-do-prototipo"]
---

# Handoff 2026-11-30 10:40 BRT — Nova devolução medida; pendências da sonda e do firewall

## TL;DR

Ticket #11557. A Nova devolução foi medida com `design-diff.mjs --probe --salvar` nos dois lados
(produção logada × `prototipo-ui/cowork/Wagner/devolucao-v3.html`), temas claro e escuro, 1440 px.
Os snapshots conferiram com `--recibo` (rc 0). A tabela do #11625 está certa na produção:
cabeçalho 10,5px/600/maiúsculas/0,42px, célula 12,5px, padding 9×10, linha ~51px, botão 12,5px.

Com a sonda do main, o `--compare --check` sai rc=1 com 3 `DIVERGE(bug)` nos dois temas:
nº de colunas (7 × 6), peso de Cliente (700 × 600) e peso de "Usar esta venda" (500 × 600).

## O que entrou no main

| PR | O quê |
|---|---|
| #11627 | `dimCelulas` compara o peso do texto da célula (`D4 <col>.peso`) |
| #11628 | a sonda grava `fontPx` da célula com 2 casas e o comparador o compara (banda `tipografia` = 0) |
| #11629 | `governance/cron-vermelho-esperado.json`: silêncio do `devcontainer-firewall.yml` até 2026-12-01 (autorização [W] repassada por [M], registrada no PR) |

`--selftest` no main: 244 PASS, 0 FAIL.

## Pendências

1. **Firewall.** A run agendada de segunda 30/11 (07:45 UTC) não tinha disparado até 13:37 UTC.
   O vigia G6 só conta runs agendadas. Conferir com
   `gh run list --workflow devcontainer-firewall.yml --event schedule --limit 1`.
   Se passou: nada a fazer. Se falhou: consertar `init-firewall.sh` (o conserto do #11375 não bastou).
   O silêncio expira e o alarme volta em 02/12, travando todo PR.
2. **Decisões de Vendas, do [W]** (não mexer em Vendas sem ele — regra local):
   pesos de Cliente e de "Usar esta venda"; a caixa de seleção que só a produção tem (e se o
   comparador deve contar coluna a mais como bug, já que o pareamento já a identifica e isso deixa
   o `--check` em rc=1 para sempre nesta tela); o "Ações" em sr-only; margem 24 × 28 px e `maxWidth`
   none × 1480px.
3. **Sonda: cabeçalho.** A tipografia do `th` não é medida (os valores acima saíram por `getComputedStyle` à mão).
4. **Sonda: salvamento.** O `--salvar` grava por download. O Chrome conectado roda em outro computador
   (não alcança o `localhost` daqui; o download cai lá). O navegador do app não grava download em disco.

## Como medi nesta sessão (para repetir)

- Os **dois lados no navegador do app**, nesta máquina. Login em oimpresso.com feito pela [M] no painel.
- Protótipo servido por um servidor node local com CORS e um `POST /__save/<nome>` que grava o corpo em disco.
- Produção tem `upgrade-insecure-requests`: fetch para `http://localhost` falha. A sonda foi levada
  **minificada (esbuild) + gzip + base64**, conferida por sha256 dentro da página, e guardada em
  `sessionStorage`. A minificada dá o mesmo fnv da completa na mesma página.
- Saída: interceptar o `a.click()` da sonda, ler o blob e enviar por **form POST `text/plain`** para
  `http://localhost:5577/__form/<nome>` (navegação não é bloqueada). O `--recibo` confere o arquivo.
- Tema: a produção do usuário logado é escura. O claro foi aplicado com as três marcas do `useTheme.ts`
  (classe, `data-theme` no `html` e no `.cockpit`), sem mudar a preferência da conta.
- Mordida do tema: tirar só a classe `dark` **não** morde (por desenho: "ausência não é marca").
  `.cockpit` claro com `html` escuro morde: `NÃO MEDI`, rc=2.

## Caveats

- O checkout `D:\oimpresso.com` estava em uso por outra sessão (branch `fix/grupo5-diferencas-visuais`,
  arquivos alterados). Os 3 PRs foram montados com índice temporário (`GIT_INDEX_FILE` + `commit-tree`)
  a partir de `origin/main`, sem trocar de branch. O repo não tem hook de git.
- O servidor MCP `oimpresso` respondeu 401 na sessão inteira; o retrato abaixo veio do conector `Oimpresso MCP — Maiara`.
- O #11630 é da outra sessão; o vínculo dele com esta sessão foi desligado a pedido da [M].

## Estado MCP no momento do fechamento

Consultado em 2026-11-30 ~10:50 BRT pelo conector `Oimpresso MCP — Maiara`:

- `cycles-active`: nenhum cycle ativo em COPI.
- `my-work` (maiara-01): nenhuma task ativa.
- `decisions-search` e `sessions-recent`: não consultados.
- Pendências deste handoff não viraram task no MCP; elas vivem só aqui (seção Pendências).
