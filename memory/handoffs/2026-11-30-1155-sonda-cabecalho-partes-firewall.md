---
date: "2026-11-30"
time: "1155 BRT"
slug: "sonda-cabecalho-partes-firewall"
tldr: "Continuação do handoff 2026-11-30-1040. Dois PRs da sonda do design-diff abertos: #11636 (tipografia do cabeçalho da tabela) e #11640 (snapshot sai em partes pelo resultado da ferramenta). O conserto do firewall passou numa run manual no main, mas a run agendada de 30/11 ainda não tinha disparado às 14:54 UTC. As 4 decisões de Vendas seguem com o [W]."
decided_by: [M]
cycle: null
prs: [11636, 11640]
us: []
next_steps:
  - "Até 01/12: confirmar a run agendada do devcontainer-firewall.yml (`gh run list --workflow devcontainer-firewall.yml --event schedule --limit 1`). Sem run agendada verde, o silêncio expira em 02/12 e o G6 volta a travar todo PR"
  - "#11636 está em conflito com o #11641 (mergeado 14:52 UTC, mexe no mesmo trecho do cabeçalho da sonda): resolver e rodar o --selftest de novo"
  - "#11640: revisar e mergear (CLEAN às 14:54 UTC)"
  - "Levar ao [W] as 4 decisões de Vendas da Nova devolução (lista abaixo)"
related_adrs: ["0130-handoff-append-only-mcp-first", "0438-artefato-substitui-cowork-como-superficie-do-prototipo"]
---

# Handoff 2026-11-30 11:55 BRT — Sonda: cabeçalho e snapshot em partes; firewall à espera da agendada

## TL;DR

Sessão que continuou o [handoff das 10:40](2026-11-30-1040-devolucao-sonda-medida-pendencias.md) (#11634, mergeado).
Saíram dois PRs da sonda `scripts/design/design-diff.mjs`, um por correção, cada um com
`--selftest` verde e mutante que derruba os asserts novos. O firewall não precisou de conserto:
a run manual no main passou em todos os passos; falta a run **agendada**, que é a que o vigia G6 conta.

## PRs

| PR | O quê | Estado às 14:54 UTC |
|---|---|---|
| #11636 | A sonda mede a tipografia do `th` (tamanho, peso, maiúsculas, espaçamento) do elemento que carrega o texto; cabeçalho sem texto ou só para leitor de tela (caixa de 1px) fica `null`. O `dimCelulas` compara os 4 campos (banda `tipografia`) e agrupa a divergência igual em uma linha `D4 cabeçalho.<campo>` que diz em quais colunas. `--selftest` 255 PASS (eram 244). | aberto, **em conflito** com o #11641 |
| #11640 | `--probe --partes <nome>` guarda o snapshot fatiado em `window.__DD_PARTES` e devolve recibo (fnv do todo e de cada parte); `--parte <nome> <i>` devolve a parte como string; `--juntar <saida> <partes...> --esperado <fnv> [--fnv-partes]` confere e só então grava. `--salvar` fica como está. `--selftest` 254 PASS. | aberto, CLEAN |

Os dois foram montados a partir de `origin/main` com índice temporário (`GIT_INDEX_FILE` +
`commit-tree`), porque o checkout `D:\oimpresso.com` estava em uso por outra sessão. Não trocaram
o branch do checkout.

**Conflito do #11636.** O #11641 (outra sessão, mergeado às 14:52 UTC) mudou o trecho que monta o
texto do cabeçalho na sonda — o mesmo IIFE `cabecalhos` onde o #11636 acrescenta `cabecalhosTipo`.
Resolver mantendo os dois: o texto vem do #11641, o `tipoDoCabecalho(th)` e o `cabecalhosTipo.push(tipo)`
do #11636. Depois, `--selftest` (o mutante da sonda procura `cabecalhosTipo.push(tipo)` uma única vez).

## Firewall

- Run agendada mais recente: 23/11, falha (a do `/meta`, consertada no #11375).
- A de 30/11 (cron 07:45 UTC) não tinha disparado às 14:54 UTC. As agendadas anteriores chegaram
  entre 17:28 e 19:29 UTC, então o atraso é o normal deste repo.
- Run manual no main: [46434812779](https://github.com/wagnerra23/oimpresso.com/actions/runs/46434812779),
  sucesso em todos os passos, inclusive o passo 0 do `/meta`. O conserto funciona; `init-firewall.sh` não foi mexido.
- A run manual **não** conta para o G6. O silêncio de `governance/cron-vermelho-esperado.json` vai até 01/12.

## Como foi testado o #11640 (para repetir)

- Navegador do app, `prototipo-ui/cowork/Wagner/devolucao-v3.html` servido por `python -m http.server` local.
- A sonda gerada por `--probe --partes devolucao --tam 1500` foi buscada da própria origem local
  (`fetch('/sonda-partes.js')` + `eval`), sem colar os ~36 KB na ferramenta.
- Recibo: 3 partes, 3.911 caracteres, fnv `1b319541`. Cada `--parte` lida pelo resultado da
  ferramenta e gravada como veio; `--juntar` rc 0 com o mesmo fnv; `--compare` leu o arquivo (rc 0);
  partes fora de ordem: rc 1.
- **Não testado** no Chrome conectado (outro computador). O canal é o mesmo, mas não foi medido lá.
- Na **produção** a ida da sonda continua precisando do contorno do handoff das 10:40
  (`upgrade-insecure-requests` bloqueia buscar no `localhost`). O #11640 resolve só a volta.

## Decisões de Vendas, do [W] (não executadas)

1. Peso do texto de Cliente (700 × 600) e de "Usar esta venda" (500 × 600).
2. A caixa de seleção que só a produção tem, e se o comparador deve contar coluna a mais como bug
   (do jeito atual o `--check` dessa tela fica em rc=1 para sempre).
3. O "Ações" só para leitor de tela.
4. Margem lateral 24 × 28 px e `maxWidth` none × 1480px.

## Caveats

- `design-diff-lote.mjs --selftest` dá 98/102 com o arquivo original e com os novos; as 4 falhas
  pedem a árvore de `resources/js` e não são destes PRs (rodei fora do checkout).
- O servidor MCP `oimpresso` segue respondendo 401; o retrato abaixo veio do conector `Oimpresso MCP — Maiara`.

## Estado MCP no momento do fechamento

Consultado em 2026-11-30 ~11:55 BRT pelo conector `Oimpresso MCP — Maiara`:

- `cycles-active`: nenhum cycle ativo em COPI.
- `my-work` (maiara-01): nenhuma task ativa.
- `sessions-recent` (3): três session logs de estado da arte de 2026-08-22 (agentes de IA gerando UI,
  escala de centenas de telas, fidelidade design → produção), reindexados hoje. Nenhum desta sessão.
- `decisions-search`: não consultado.
- As pendências acima não viraram task no MCP; vivem só aqui.
