---
date: "2026-12-29"
time: "19:46 BRT"
slug: spreadsheet-lote1-e-historico
tldr: "Planilha: os 5 itens do lote 1 (segurança e empresa) e o histórico sem conteúdo (#13664) estão no main. Base de conhecimento: teste de livro restrito a vários usuários (#13653) no main. Falta liberar a Maiara no livro de topo do item 29 em produção, ação do [W]."
prs: [13362, 13616, 13624, 13634, 13649, 13664, 13653]
decided_by: [W]
cycle: "CYCLE-2026-W52"
related_adrs: [0093-multi-tenant-isolation-tier-0, 0358-doutrina-de-teste-tenant-98-supersede-0101]
next_steps:
  - "Em produção, incluir a Maiara na lista de compartilhamento do livro de topo do item 29 da base de conhecimento (/essentials/knowledge-base/29), ação do [W]"
  - "Conferir o histórico de uma planilha em /auditoria depois do deploy (criar, editar só o conteúdo, compartilhar, excluir)"
---

# Planilha: lote 1 e histórico sem conteúdo; base de conhecimento com vários usuários

## Estado MCP no momento

Cycle ativo CYCLE-2026-W52 (Fila limpa + receita). Esta sessão não abriu nem mexeu em tarefa no MCP.

## O que aconteceu

- **Lote 1 da auditoria do Spreadsheet (segurança e empresa), um PR por item:** #13362, #13616, #13624, #13634 e #13649, todos no main.
- **#13664, histórico da planilha:** o [W] decidiu em 29/12 "Sim, sem conteúdo". Ficam registrados criar, editar, mudar de pasta, excluir, compartilhar e remover o compartilhamento, com quem e quando. `sheet_data` não entra em nenhum evento. Uma edição só de conteúdo grava `conteudo_alterado: true`, e salvar sem mudar nada não grava registro. Os compartilhamentos passaram a ser apagados um por um antes da planilha; o cascade da FK continua como segurança. Não há migration, e nenhum registro antigo foi apagado.
- **#13653, base de conhecimento:** testes por rota de livro restrito a 3 colegas (criar, editar, remover um), com a empresa 99 recusada. Não mexe no código.

## Prova

- CT 100, contêiner MySQL descartável, sem tocar no checkout de staging: 51 passaram, 302 assertions, 0 pulados. Com a correção desfeita, 7 dos 8 casos do histórico ficam vermelhos. A limpeza foi conferida depois.
- CI: os checks obrigatórios dos dois PRs estavam verdes no último commit quando entraram pelo merge automático, que o [W] mandou ligar.

## Pendências

- [ ] O 403 da Maiara no item 29 parece vir de dado de produção, não de código: ela não está na lista do livro de topo. A tela de edição envia a lista inteira de usuários, e o teste do #13653 prova isso. Não consultei produção. — owner: W
- [ ] O superadministrador não abre livro restrito (`exigirAcessoAoLivro` não o libera), e a página de 403 aparece em inglês cru. Ficam anotados; nenhuma decisão foi tomada.
- [ ] No CT 100 acabaram as faixas de rede do Docker. Os testes avulsos usam `--network bridge`.

## Lições

- A lista de testes de cada lane `*-pest.yml` precisa estar em ordem alfabética (`lane-lista-ordenada.mjs --write`).
- No Spatie, `tapActivity` recebe a interface `Contracts\Activity`. O PHPStan só aceita gravar nela por `getAttribute`/`setAttribute`, depois de checar `instanceof Model`.
