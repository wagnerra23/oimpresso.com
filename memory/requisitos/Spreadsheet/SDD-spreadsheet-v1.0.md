---
id: requisitos-spreadsheet-sdd-planilhas-v1-0
slug: spreadsheet-sdd-planilhas
title: "SDD — Planilhas: criar, organizar, compartilhar e excluir"
type: sdd
module: Spreadsheet
status: ativo
owner: W
version: 1.0.0
last_updated: "2026-12-29"
related_docs:
  - SPEC.md
  - BRIEFING.md
  - RUNBOOK-spreadsheet-index.md
  - RUNBOOK-editor.md
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# SDD — Planilhas

> Derivado do código em `4c0b653` e dos casos `Index.casos.md` e `Editor.casos.md`. As decisões
> do [W] estão na [SPEC](SPEC.md).

## §1 — Visão geral

| Rota | Ação | Tela ou resposta |
|---|---|---|
| `GET /spreadsheet/sheets` | lista e pastas | `Spreadsheet/Index` |
| `GET /spreadsheet/sheets/create` | planilha nova, com `?folder_id` opcional | `Spreadsheet/Editor` |
| `GET /spreadsheet/sheets/{id}` | abrir | `Spreadsheet/Editor` |
| `POST /spreadsheet/sheets` · `PUT …/{id}` | gravar | volta para a lista · volta para o editor |
| `DELETE /spreadsheet/sheets/{id}` | excluir | JSON |
| `POST /spreadsheet/add-folder` | criar pasta; com `folder_id`, renomear | volta para a lista |
| `POST /spreadsheet/move-to-folder` | mover; `0` é "Sem pasta" | volta para a lista |
| `GET /spreadsheet/get-sheet/{id}/share` · `POST /spreadsheet/post-share-sheet` | ver e gravar o compartilhamento | JSON |

Todas passam por `throttle:60,1`.

## §2 — Quem pode o quê

| Ação | Módulo no pacote | Permissão | Dono da planilha |
|---|---|---|---|
| Ver a lista | sim | `access.spreadsheet` | — |
| Abrir | sim | `access.spreadsheet` ou `create.spreadsheet` | criou ou recebeu |
| Criar planilha ou pasta, renomear pasta | sim | `create.spreadsheet` | — |
| Gravar | sim | `create.spreadsheet` | criou ou recebeu (decisão do [W] em 2026-12-29) |
| Mover | sim | `create.spreadsheet` | criou |
| Compartilhar | sim | — | criou |
| Excluir | sim | `create.spreadsheet` | criou |

O superadmin passa por pacote e permissão e alcança qualquer planilha do negócio da sessão, menos para
excluir: a exclusão exige ter criado.

## §3 — Dados

- `sheet_spreadsheets`: `business_id`, `name`, `sheet_data`, `created_by`, `folder_id` (nulo é "Sem pasta").
- `sheet_spreadsheet_shares`: `sheet_spreadsheet_id`, `shared_with` (`user`, `role`, `todo`), `shared_id`. Sem `business_id`: o global scope vem da planilha. O banco apaga em cascata quando a planilha sai.
- Pastas: `categories` com `category_type = 'spreadsheet'`, um nível só.
- `sheet_data` é um texto JSON dentro de JSON, como a Blade gravava. O formato não muda.
- Guarda: nada é apagado por prazo (`Config/retention.php`).

## §5 — Fluxo de ponta a ponta

1. **Criar.** Pela lista ("Criar planilha") ou dentro de uma pasta ("Criar aqui"). O negócio e o autor vêm da sessão.
2. **Preencher.** Na grade ou importando `.xlsx`. O arquivo é lido no navegador; só o resultado vai para o servidor, ao salvar.
3. **Gravar.** Botão "Salvar" ou "Atualizar", até 1 MB. Não há gravação automática. A tela manda a versão que abriu (impressão do nome e do conteúdo); se a do banco já for outra, a rota recusa com aviso e nada é gravado (UC-PLED-23). Falha do servidor volta como erro (UC-PLED-24).
4. **Organizar.** Criar e renomear pasta, mover a planilha para outra pasta ou para "Sem pasta". Não há excluir pasta.
5. **Compartilhar.** Usuário, função ou tarefa do próprio negócio. Id de fora é ignorado. Salvar grava os novos e remove os desmarcados.
6. **Avisar.** Novo usuário e quem tem a nova função recebem um aviso no sistema. Tarefa não gera aviso.
7. **Abrir a recebida.** Pela lista, pelo aviso ou pela tarefa. O "Voltar" leva às tarefas do Essentials.
8. **Excluir.** Os compartilhamentos saem um a um e depois a planilha. Não há lixeira.
9. **Histórico.** Cada passo que grava planilha ou compartilhamento deixa autor e data, sem o conteúdo.

### Erros

| Situação | Resposta |
|---|---|
| Sem o módulo no pacote ou sem a permissão | 403 |
| Planilha de outro negócio, ou de colega sem compartilhamento | 404 ao abrir, gravar e compartilhar; ao mover, a de outro negócio volta erro no campo |
| Pasta de outro negócio ou categoria de outro tipo | erro no campo, nada grava |
| Conteúdo acima de 1 MB | erro no campo, nada grava |
| Excluir planilha que não criei | resposta de sucesso, sem apagar nada |

## §6 — Casos de uso

#### CU-PLAN-01 — Ver as minhas e as recebidas, por pasta

- **História:** US-SHEET-002
- **Contrato:** UC-PLAN-01 a 05, 11, 20, 21

#### CU-PLAN-02 — Criar planilha, solta ou em pasta

- **História:** US-SHEET-001
- **Contrato:** UC-PLED-05, 08, 12

#### CU-PLAN-03 — Abrir, editar e gravar

- **História:** US-SHEET-002
- **Contrato:** UC-PLED-01 a 04, 06, 07, 09 a 11, 13, 23, 24

#### CU-PLAN-04 — Organizar em pastas

- **História:** US-SHEET-007
- **Contrato:** UC-PLAN-13 a 18, 24, 25

#### CU-PLAN-05 — Compartilhar e tirar o compartilhamento

- **História:** US-SHEET-004, US-SHEET-006
- **Contrato:** UC-PLAN-06 a 09, 12, 19

#### CU-PLAN-06 — Excluir a que criei

- **História:** US-SHEET-009
- **Contrato:** UC-PLAN-10, UC-PLED-15

#### CU-PLAN-07 — Saber quem mexeu e quando

- **História:** US-SHEET-011
- **Contrato:** UC-PLED-14, 16 a 21, UC-PLAN-22, 23

#### CU-PLAN-08 — Importar .xlsx

- **História:** US-SHEET-008
- **Contrato:** UC-PLED-22

#### CU-PLAN-09 — Ser avisado do que recebi

- **História:** US-SHEET-010
- **Contrato:** UC-PLAN-26

## §9 — Dívidas

| # | Dívida |
|---|---|
| 1 | `SpreadsheetService` tem 6 métodos sem chamador; o controller usa só `createSpreadsheet` |
