---
date: "2026-12-14"
time: "11:50 BRT"
slug: onda-f-backend-crm-ponto-rh-relatorios
tldr: "Backend que faltou da onda F de usabilidade (CRM, Ponto, RH, Relatórios) entrou no main em 7 PRs, mais o link Config do Ponto e 9 testes de front do Ponto que não rodavam em lane nenhuma."
prs: [12362, 12364, 12366, 12368, 12370, 12380, 12383]
decided_by: [W]
next_steps:
  - "Decidir se o Ponto ganha editar configuração e turnos (hoje é Non-Goal do charter)"
  - "Smoke das telas novas nas empresas de teste 98/99 (esta sessão não tinha login)"
---

# Onda F — backend de CRM, Ponto, RH e Relatórios

## Estado MCP no momento do fechamento

O servidor MCP `oimpresso` não conectou nesta sessão (proxy recusou o túnel, 403). Não houve
`cycles-active`, `my-work`, `sessions-recent` nem `decisions-search`. O estado abaixo vem do
GitHub (`gh api`), conferido na hora do fechamento.

## O que aconteceu

O [W] pediu a lista do backend que ficou de fora da onda F (79 telas) e depois "pode fazer
todos". Um agente por módulo abriu um PR; a sessão corrigiu o que travava e mergeou com o "merge
se verde" do [W]. O item 6 do CRM (total da coluna do Funil soma só o filtrado) passou pela regra
de valor: tabela antes→depois mostrada e aprovada antes do merge. Os Relatórios também (total do
período e participação %).

| PR | Conteúdo |
|---|---|
| #12362 | Tarefa do RH: excluir comentário/documento por DELETE (GET → 405); documento preso ao business e apagado de verdade |
| #12364 | Itens de backend do RH |
| #12366 | Relatórios: total do período, links venda/compra, busca no estoque, ordenação, CSV de pagamentos, participação % |
| #12368 | CRM: 8 itens (login na gaveta, status do pedido, enviar/excluir campanha, reenviar proposta, período no Painel, filtro do Funil, resumo do Marketplace, ordem das Campanhas) |
| #12370 | Ponto: filtros no servidor em 5 listas, divergências, erro/timeout nos relatórios, trava do banco de horas |
| #12380 | Ponto: link Config dos Colaboradores ia para `/edit` (404); agora `/editar` (UC-COLIDX-06) |
| #12383 | CI: 9 testes de front do Ponto em `tests/js` não eram citados por nenhum workflow; agora rodam no job Frontend |

## Lições catalogadas

- **Fechar e reabrir PR para disparar CI é proibido**, e o agente do CRM fez isso no #12368 para
  acordar a lane Verticais. A lane roda em `ready_for_review`: tirar do rascunho é o caminho.
- **Teste de `tests/js` só roda se um workflow citar o arquivo.** Escrever o teste não basta; foi
  assim que 9 do Ponto ficaram sem rodar. Medir antes: o basename aparece em `.github/workflows/`?
- **Partial reload do Inertia devolve só as props pedidas.** O teste do Ponto conferia
  `props.filtros` pedindo só `colaboradores` e lia null.
- O `VendaDataTrocadaTest` que eu ia pôr numa lane já tinha sido posto por outra sessão (#12384).
  Conferir o `main` fresco antes de começar evitou um PR duplicado.

## Pendências (decisão do [W])

- Ponto: editar configuração e turnos (Non-Goal do charter hoje).
- #11955 (Relatórios, outra sessão) conflita com o `main` em vários arquivos.
- Advisories vermelhos em todo PR, não causados por estes: vigia de crons (silêncios expirados em
  `governance/cron-vermelho-esperado.json`), catraca de acoplamento da Forja, pr-critic com 429 da OpenAI.

## Próximos passos pra retomar

Nada em andamento. Para o smoke: logar no tenant 98 e abrir CRM Funil, Ponto Colaboradores e
Relatórios › Pagamentos.

## Pointers detalhados

- Corpo de cada PR acima (tabela antes→depois do Funil está no #12368).
- `resources/js/Pages/Ponto/Colaboradores/Index.casos.md` (UC-COLIDX-06).
