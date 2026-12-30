---
date: "2026-12-30"
time: "17:53 BRT"
slug: comvis-funcoes-ligadas-por-padrao
tldr: "Comunicação Visual: as 60 funções da gráfica nascem ligadas em toda empresa que tem o pacote e nunca escolheu (#13700 no main, deploy feito, as duas migrations rodaram em produção, lanes do main verdes no commit do merge). As telas não foram conferidas em produção: o smoke automático não mediu."
prs: [13700]
decided_by: [W]
us: ["US-COMVIS-089"]
related_adrs: [0093-multi-tenant-isolation-tier-0, 0358-doutrina-de-teste-tenant-98-supersede-0101]
next_steps:
  - "Conferir em produção as telas da Comunicação Visual (orçamento, Materiais e uma campanha) depois do deploy de 30/12, ação do [W]: o smoke automático não mediu nenhuma delas"
  - "Dar rota às telas do módulo em scripts/screen-smoke/routes.json, que não tem nenhuma, para o smoke pós-deploy passar a medir"
  - "Resposta do contador para o faturamento da OS (BRIEFING da ComunicacaoVisual, item B1): a função faturar_os já nasce ligada"
---

# Comunicação Visual: funções da gráfica ligadas por padrão

## TL;DR

As 60 funções da gráfica nascem ligadas em toda empresa que tem o pacote e nunca escolheu. O #13700 está no main, o deploy rodou as duas migrations em produção e as lanes do main fecharam verdes no commit do merge. Ninguém conferiu as telas em produção.

## Estado MCP no momento

O servidor MCP `oimpresso` não conectou nesta sessão de nuvem. Nenhuma tool do MCP foi chamada: não li cycle, tarefas nem sessões irmãs, e nenhuma tarefa foi atualizada lá.

## O que aconteceu

- **Pedido do [W] em 30/12:** "pode ligar tudo que foi feito para comunicação visual". Depois de ler a recomendação de ligar por empresa, uma a uma, as que agem sozinhas: "pode ligar as 17 também".
- **#13700** (46 arquivos, história US-COMVIS-089): as 60 funções de `RecursosDaGrafica::CATALOGO`, 43 de `SO_TELAS` e 17 de `AGEM_SOZINHAS`, ficam ligadas em quem tem o pacote e nunca escolheu. Duas migrations gravam isso na publicação. Para a empresa que recebe o pacote depois, `ligarPorPadraoAoAbrir()` grava na primeira abertura do orçamento ou de Materiais. Quem já tinha ligado ou desligado alguma fica como estava.
- **Consertos que as 17 ligadas pediram**, no mesmo PR: duas primeiras vendas da OS no mesmo instante criam um par de produtos só; o limite do cliente conta só a parcela vencida; desligar a liberação da produção solta a OS parada; o aviso de pronto que falha não derruba o avanço da etapa.
- **O que mudou para o usuário:** com "Só produzir com arte e sinal" ligada, levar a OS da arte à instalação passou de 4 cliques para 6 cliques e 2 campos. A tabela antes → depois das 60 está no corpo do #13700.
- **Para desligar:** a empresa desliga em Materiais. Em todas de uma vez, `php artisan comunicacao-visual:funcoes todas --desligar=<chave>` (workflow `grafica-funcoes.yml`).
- **Merge:** o [W] digitou "merge". Entrou por squash em 30/12 às 16:31 BRT, commit `28d2ffa3`, por REST com o SHA preso, depois de um ensaio do merge contra o main do momento. A árvore do squash saiu igual à do ensaio.

## Prova

- Deploy do commit `28d2ffa3`: sucesso. O log mostra as duas migrations com `DONE`.
- Lanes do push no main, no commit do merge, lidas job a job: Verticais com 4.504 testes passados (50.468 assertions), entre eles os 75 arquivos de teste do módulo e o teste novo da US-FIN-102, que entrou no main no mesmo intervalo; Domain com 1.131 (16.530); Financeiro com 1.724 (10.127); Estoque, Simultâneas e E2E verdes. Nenhuma falha.
- Dois vermelhos no commit do merge, nenhum deste PR: `Casos-coverage ratchet` traz as mesmas 6 violações dos dois commits anteriores do main, e `Screen Smoke After Merge` saiu como "não medido" (primeira pendência).

## Pendências

- [ ] **Telas não conferidas em produção.** `scripts/screen-smoke/routes.json` não tem nenhuma rota do módulo: as três telas alteradas saíram como `NAO MEDIDO`. No mesmo run, o juízo visual das outras rotas ficou indisponível por falta de crédito na conta da OpenAI. Falta abrir o orçamento, Materiais e uma campanha em produção. — owner: W
- [ ] Quantas empresas tiveram função ligada pela publicação não foi medido: esta sessão não alcança produção. `php artisan comunicacao-visual:funcoes todas --json` lê sem mudar nada.
- [ ] Com `faturar_os` ligada, a venda da OS nasce sem os passos do contador: produtos com NCM e CFOP vazios e natureza `pendente`. A resposta do contador segue pendente (BRIEFING do módulo, B1 e o checklist). — owner: W
- [ ] A tarefa T17 do Financeiro, na catraca de usabilidade, falha de vez em quando no main: 10 das 399 execuções do histórico. Causa não investigada.
- [ ] Três testes de navegador do módulo já falhavam em outros PRs de 30/12: o campo "Buscar cliente" sem papel de caixa de combinação e uma linha da calculadora que passa do quadro de 576px. Detalhe no corpo do #13700.

## Lições

- Depois do merge, Domain e Financeiro rodam uma execução por vez no main. A última lane do commit fechou 49 minutos depois do merge.
- `Screen Smoke After Merge` vermelho por `NAO MEDIDO` quer dizer tela sem rota no mapa do smoke, não regressão.
- Na sessão de nuvem, `gh pr view`, `gh pr list` e `gh repo view` são recusados. `scripts/gh/safe-merge.sh`, `test-lane-coverage.mjs --pr` e `agent-cost-per-pr.mjs --pr` não rodam ali, e `next-id.mjs` só enxerga o checkout. Os mesmos passos saíram por REST.
- Dois PRs abertos do mesmo módulo colidiram no número da história (088 virou 089) e no `_STATUS-GENERATED.md`: foram dois conflitos, cada um com um ciclo inteiro de CI.

## Onde está o detalhe

- Corpo do #13700: tabela antes → depois das 60 funções, a prova de valor e estoque por dois caminhos e os achados fora do escopo. O comentário de 30/12 no PR explica cada vermelho do CI.
- `memory/requisitos/ComunicacaoVisual/BRIEFING.md`, `SPEC.md` (US-COMVIS-089) e `CHANGELOG.md`.
