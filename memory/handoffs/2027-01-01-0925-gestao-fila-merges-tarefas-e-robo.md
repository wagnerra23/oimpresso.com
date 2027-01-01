# 2027-01-01 09:25 BRT — Gestão da fila de merges (aba Tarefas, menu e robô de revisão)

Pedido [W], 31/12: *"Pode gerenciar os pedidos até amanhã dividindo os lotes em chips pra gerenciar melhor os tokens"*. Autorização: *"Pode juntar os que ficarem verdes, menos o #13830"*.

## Estado MCP no momento do fechamento

`brief-fetch` (Brief #969): nenhum cycle ativo, 4 HITL pendentes do [W].

## Mergeados por esta sessão (trecho final da gerência)

- **#13842** aba Tarefas da Produção, com ou sem OS (US-PCP-037). As telas de OS passam a respeitar a loja da pessoa.
- **#13844** tira do teste do menu a chamada a `ramoLigar`, que não existe mais.
- **#13845** lista vazia na empresa de teste vira aviso, não tela quebrada.
- **#13846** pedido sem o setor não apaga o setor da pessoa; a rota ganhou a prova de salvar sem mexer.
- **#13866** o robô de revisão só acrescenta a revisão do próprio run.
- **#13864** revisão automática de Vendas, só acrescenta.

Fechados sem merge, com ok do [W]: **#13777** (só mudava horário e run) e **#13843** (apagava duas revisões já gravadas).

O **#13830** foi mergeado em 31/12 às 21h26 BRT pela conta do [W]. Não foi esta sessão.

## Conferido em produção, só leitura, na empresa 1

- **Menu** (#13839 e #13840): troca de tela de 0,7 a 0,9 s, sem erro no console.
- **Aba Tarefas:** abre, o formulário abre, Quadro e Pessoas respondem. A lista estava vazia.

## Não verificado

- Criar, assumir e concluir tarefa em produção; celular; usuário com menos acesso; duas pessoas assumindo a mesma tarefa ao mesmo tempo.
- O robô corrigido abrindo um PR real: depende do próximo deploy com tela alterada.

## Depois do primeiro registro

- **#13863** fechado sem merge, com ok do [W].
- **#13865** (estado do cliente e nota de serviço recusada): o [W] autorizou pôr no ar. Foi mergeado às 09h25 BRT pela conta dele, antes de esta sessão juntar, com dois testes vermelhos. Nenhum é regressão do PR:
  - UC-CRMLD-26 (`CrmLeadsContratoTest`) já falha no main.
  - "Testes que avisam" acusou uma rota aberta só no modo parcial; o modo completo deu 0 abertas em 351 provadas, no main e no ramo. Pela leitura do código, é a criação de lead com a opção `permissao_de_vendas` desligada, que dispensa a permissão de leads dentro da própria empresa.

## Pendências [W]

Nenhuma.

## Em voo / sem dono

- **#13867** (carga do financeiro) está em rascunho.
- O smoke pós-deploy fica vermelho por **NÃO MEDIDO** quando a tela alterada não tem rota em `routes.json`. Nos três últimos runs foram 20, 9 e 5 arquivos (Cliente, Fiscal, Patrimônio, Ponto, Vendas editar); nenhuma tela medida veio quebrada.
- `/producao/ordens` responde 404 na empresa 1. O controller dá 404 com a flag `useV2OrdensServico` desligada; o valor da flag em produção não foi lido.
- `selftest-registry-check` acusa `scripts/tests/shard-alvos.mjs`: tem `--selftest` e nenhum workflow o roda.
- No main, sem dono: o texto que UC-CRMLD-26 procura não está mais na ficha do lead; a exceção da criação de lead falta em `AbertasDeProposito`; e `POST menu-por-ramo` sobra em `fora-da-prova.txt`.
