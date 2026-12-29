---
page: /spreadsheet/sheets
component: resources/js/Pages/Spreadsheet/Index.tsx
status: live
smoke: "2026-12-29 — render prod OK biz=1 (navegador do app, sessão WR2 Sistemas, só leitura): /spreadsheet/sheets com cabeçalho, busca, 'Sem pasta' e estado vazio; Renomear pasta e mover para 'Sem pasta' ainda não publicados."
owner: wagner
parent_module: Spreadsheet
last_validated: '2026-12-29'
related_prototype: prototipo-ui/cowork/Wagner/planilhas-page.jsx
related_runbook: memory/requisitos/Spreadsheet/RUNBOOK-spreadsheet-index.md
related_us: [US-SHEET-002]
related_adrs:
  - 0104-processo-mwart-canonico-unico-caminho
  - 0093-multi-tenant-isolation-tier-0
charter_version: 3
---

# Charter — Planilhas (lista e pastas)

**Rota:** `/spreadsheet/sheets`.

**Aprovação:** [W] em 2026-12-29.

**Missão.** Mostrar as planilhas que a pessoa criou ou recebeu, agrupadas por pasta, com o caminho
para abrir e criar.

**Padrão de tela:** PT-01 Lista (variante árvore).
**Plano:** [RUNBOOK-spreadsheet-index.md](../../../../memory/requisitos/Spreadsheet/RUNBOOK-spreadsheet-index.md) ·
**Casos:** [Index.casos.md](./Index.casos.md).

## Âncora de design

`planilhas-page.jsx` → `PlanilhasPage` (lista): cabeçalho com "Nova pasta" e "Criar planilha",
busca, expandir/recolher, árvore de pastas com "Sem pasta" por último, linha com "Editada há",
autor, contagem de compartilhamento, "Abrir" e kebab.

## Goals

- Árvore: uma seção por pasta do business (ordem alfabética) + "Sem pasta" (`folder_id` nulo).
- Linha: nome, "Editada há …" (data completa no title), "criada por você" ou o autor, e
  "compartilhada com N usuários · N funções · N tarefas" quando houver.
- Busca por nome abre as pastas que têm resultado; sem resultado mostra estado vazio de busca.
- Renomear pasta: botão "Renomear" no cabeçalho de cada pasta, só para quem tem `create.spreadsheet`;
  "Sem pasta" não é pasta e não tem o botão. O nome muda para todo o negócio e as planilhas ficam nela.
- Mover: os destinos são as outras pastas do negócio e "Sem pasta"; a pasta atual não aparece.
- Quem não tem `create.spreadsheet` vê as ações de criar desabilitadas e o aviso de leitura.

## Non-Goals (NÃO faz)

- ❌ Editar a planilha aqui: "Abrir" e "Criar planilha" levam à tela `Spreadsheet/Editor` (React,
  thread 04b). Nova pasta, renomear pasta, mover, compartilhar e excluir acontecem nesta tela, pelos endpoints de
  sempre.
- ❌ Busca no conteúdo das células — só o nome.
- ❌ Link público e planilha embutida em outro site: fora do plano (decisão do [W] em 2026-12-29).

## Anti-hooks

- ❌ Não envia `sheet_data` na lista: DTO explícito (id, nome, pasta, data, autor, contagens).
- ❌ Não lista planilha de outro business, nem por compartilhamento ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
- ❌ A Blade não volta: o F5 de 2026-12-17 apagou a lista Blade e `?legacy=1` redireciona para a
  mesma URL sem o parâmetro (UC-PLAN-01). A flag `useV2SpreadsheetIndex` não é lida pelo controller
  desde o F5, então desligá-la não é rollback.

## Divergências declaradas

- Compartilhamento como **contagem**, como no protótipo. A Blade lista nomes de usuários e funções
  e nunca mostrou tarefas (o `elseif` dela repete `'role'`).
- No modal "Mover", o protótipo mostra também a pasta atual, com o botão "Mover" desabilitado; a tela
  deixa a pasta atual fora da lista.

## Dados / props

```
Spreadsheet/Index (Inertia)
  podeCriar: eager → bool
  planilhas: Inertia::defer → Array<{ id, nome, pasta_id|null, atualizada_em|null, criada_por|null,
                                      minha, compartilhada: { usuarios, funcoes, tarefas } }>
  pastas:    Inertia::defer → Array<{ id, nome }>
```

## Testes

`Modules/Spreadsheet/Tests/Feature/SpreadsheetIndexContratoTest.php` (lane `spreadsheet-pest`,
MySQL, tenant 98 × 99) — UC-PLAN-01 a 05; `SpreadsheetAcessoEditorTest.php` — UC-PLAN-06 a 10;
`SpreadsheetSegurancaTest.php` — UC-PLAN-13 a 21 e 24; `SpreadsheetHistoricoTest.php` — UC-PLAN-22 e 23.
`tests/js/spreadsheet-index-estados.test.tsx` (`ci.yml`) — UC-PLAN-11, 12, 24 e 25.
