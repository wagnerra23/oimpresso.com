---
date: "2026-12-29"
time: "07:27 BRT"
slug: connector-followup-e-field-force
tldr: "API do Connector: follow-up recusa id de outra empresa (#13351) e rotas mortas de field-force removidas (#13414). Os dois no main e testados em produção. Resta uma decisão do Wagner sobre permissão para criar follow-up pela API."
prs: [13351, 13414]
decided_by: [W]
related_adrs: [0093-multi-tenant-isolation-tier-0, 0358-doutrina-de-teste-tenant-98-supersede-0101]
next_steps:
  - "[W] decidir se criar follow-up pela API exige permissão, como a edição já exige"
---

# Connector: follow-up por empresa e field-force removido

## Estado MCP no momento

Sem cycle ativo em COPI. Nenhuma tarefa aberta por esta sessão. A US-CONN-012 (CRM pela API) segue `todo` no MCP; o status não foi mexido.

## O que aconteceu

- **#13351 (23/12):** criar e editar follow-up pela API responde 422 quando contato, responsável ou categoria é de outra empresa.
- **#13414 (25/12):** saíram `GET field-force`, `POST field-force/create` e `POST field-force/update-visit-status/{id}`. Só respondiam 403, porque o módulo FieldForce nunca existiu no repositório. Nenhuma migration nem tabela foi apagada.
- **No segundo merge do main:** o #13427 tinha passado a listar `field-force` em `RegrasDaCredencial`. Saiu junto, porque o UC-CONN-28 exige que toda área aponte para rota existente.

## Prova

- Lane Connector no commit final do #13414 (run 51765004929): 348 passaram, 0 falharam, 0 pulados. 47 obrigatórios verdes.
- Produção, 29/12: as 3 rotas respondem 404; 5 rotas vizinhas sem login respondem 401; a aba Documentação do Conector não lista field-force.
- Produção, 29/12, follow-up: criar e editar com contato, responsável ou categoria de outra empresa (fictícia) deu 422 nos 6 casos; com dados próprios, 201. Rodou pelo kernel HTTP numa transação desfeita, e outra conexão confirmou que nada sobrou. O login por token ficou só com os testes automáticos.

## Persistência

- Git: `memory/requisitos/Connector/CHANGELOG.md`, `SCOPE.md`, `SPEC.md`.
- CT 100: cópias `conn-l3-ff-antes` e `conn-l3-ff-depois` apagadas com autorização do [W].

## Próximos passos pra retomar

Só a decisão do [W]: hoje qualquer usuário da empresa cria follow-up pela API; editar exige permissão. A regra atual está escrita em `Modules/Connector/Http/Requests/StoreFollowUpRequest.php`.

## Lições

- Ao remover rota, procurar também o prefixo solto em listas de permissão. A citação nova entrou por outro PR, sem conflito de merge.
- Smoke de escrita em produção sem deixar rastro: kernel HTTP dentro de transação desfeita, com a conferência por outra conexão.
