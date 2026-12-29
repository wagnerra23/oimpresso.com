---
id: pages-spreadsheet-editor-casos
casos: Planilhas · editor (/spreadsheet/sheets/create e /spreadsheet/sheets/{id})
irmaos: Editor.charter.md (lei) · Editor.tsx (código)
tecnica: Caso de uso = narrativa do usuário + critério de aceite verificável (Dado/Quando/Então)
por_que: o editor abre e grava conteúdo de planilha compartilhada entre usuário, função e tarefa; quem abre e quem grava é Tier 0.
owner: wagner
last_run: "2026-12-29"
---

<!-- REVALIDAÇÃO 2026-12-29 (G-6, lote 2): o Editor.tsx não mudou. Este PR acrescenta UC-PLED-12/13/14/15 (rota: negócio da planilha nova, conteúdo de volta, histórico, exclusão com os compartilhamentos). Nenhum caso existente muda. -->

<!-- REVALIDAÇÃO 2026-12-29 (G-6): a tela não mudou desde 2026-12-23. Este PR acrescenta UC-PLED-11 (limite de 1 MB no conteúdo), que são de rota. Nenhum outro caso muda. -->

<!-- REVALIDAÇÃO 2026-12-29 (G-6): o Editor.tsx não mudou desde 2026-12-23. Este PR só acrescenta UC-PLED-09/10 (pacote no abrir/gravar/excluir), que são de rota. Nenhum caso existente muda. -->

<!-- REVALIDAÇÃO 2026-12-23 (G-6): a tela mudou em #13280/#13296 só onde o menu é montado (Page.layout). Reli os casos contra a tela de hoje e nenhum muda. Os UCs novos deste PR são de rota (backend), sem efeito no .tsx. -->

<!-- REVALIDAÇÃO 2026-12-22 (G-6): o comentário do topo e a origem do Luckysheet mudaram, sem mudar o que os casos pedem. Reli os casos contra a tela de hoje e nenhum muda. Sem rodar teste novo. -->

# Casos de Uso & Aceite — Planilhas (editor)

> Derivados da [SPEC](../../../../memory/requisitos/Spreadsheet/SPEC.md) US-SHEET-002, do comportamento
> das Blades `sheet/create.blade.php` e `sheet/show.blade.php` (quem importa, quem grava, para onde
> "Voltar" leva) e do [RUNBOOK](../../../../memory/requisitos/Spreadsheet/RUNBOOK-editor.md) — **não do
> `Editor.tsx`**.
> Testes: `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` (UC-PLED-01 a 07), lane
> `spreadsheet-pest`, MySQL, tenant 98 × 99.
> Status: 🧪 escrito e na lane, veredito ainda não emitido.

## UC-PLED-01 · Abro a minha e a recebida; a do colega não · `must`

**Dado** uma planilha minha, uma recebida e uma de colega sem compartilhamento **Quando** abro cada uma
**Então** as duas primeiras abrem **E** a do colega dá 404.

Status: 🧪

## UC-PLED-02 · [T0] Planilha de outro negócio não abre · `must`

**Dado** uma planilha de outro negócio compartilhada com o meu usuário **Quando** abro **Então** 404, sem
o nome dela na resposta.

Status: 🧪

## UC-PLED-03 · [T0] Ter uma planilha recebida não deixa gravar a do colega · `must`

**Dado** uma planilha recebida e outra do colega **Quando** gravo na do colega **Então** o nome dela não
muda **E** gravar na recebida passa.

Status: 🧪

## UC-PLED-04 · Abrir planilha devolve o editor React sem dado cru · `must`

**Dado** uma planilha minha **Quando** abro `/spreadsheet/sheets/{id}` **Então** recebo
`Spreadsheet/Editor` com `planilha = { id, nome, dados, minha: true }` e `pode_gravar` **E** a prop não
traz `business_id` nem `created_by`.

Status: 🧪

## UC-PLED-05 · Planilha nova abre o editor na pasta pedida · `must`

**Quando** abro `/spreadsheet/sheets/create?folder_id=N` **Então** recebo `Spreadsheet/Editor` com
`planilha = null` e `pasta_id = N`.

Status: 🧪

## UC-PLED-06 · Recebida: "Voltar" vai às tarefas, não à lista · `should`

**Dado** uma planilha recebida **Quando** abro **Então** `planilha.minha` é falso **E** `voltar` é a lista de
tarefas do Essentials quando a rota dele existe.

Status: 🧪

## UC-PLED-07 · F5: `?legacy=1` redireciona para o editor React · `must`

**Quando** abro `/spreadsheet/sheets/{id}?legacy=1` ou `/spreadsheet/sheets/create?legacy=1` **Então**
recebo um 302 para a mesma URL sem `legacy` (os outros parâmetros ficam) **E** ela abre `Spreadsheet/Editor`.
**Por quê:** as Blades `spreadsheet::sheet.show` e `spreadsheet::sheet.create` saíram no F5 (2026-12-17).

Status: 🧪

## UC-PLED-08 · [T0] Planilha nova não entra em pasta de outro negócio · `must`

**Dado** uma pasta de outro negócio **Quando** gravo planilha nova com `folder_id` dela **Então** volta
erro em `folder_id` **E** nenhuma planilha nasce; na minha pasta, ela nasce lá.
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLED-08`.

Status: 🧪

## UC-PLED-09 · Sem o módulo no pacote, a planilha não abre nem grava · `must`

**Dado** um negócio sem `spreadsheet_module` no pacote **Quando** abro, gravo ou excluo uma planilha minha
**Então** recebo 403 **E** ela não muda. Antes `show`/`update`/`destroy` só olhavam a permissão: o menu
escondia, a rota abria (auditoria Spreadsheet, lote 1.2).
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLED-09`.

Status: 🧪

## UC-PLED-10 · Com o módulo, a minha abre, grava e exclui; `/edit` não existe · `must`

**Dado** o módulo no pacote **Quando** abro, gravo e excluo a minha **Então** as três passam **E**
`/spreadsheet/sheets/{id}/edit` dá 404 (o método `edit()` apontava para Blade inexistente e saiu).
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLED-10`.

Status: 🧪

## UC-PLED-11 · Planilha acima de 1 MB não grava · `must`

**Dado** um conteúdo acima de 1 MB (string JSON, como a tela manda, ou array) **Quando** gravo planilha
nova ou existente **Então** volta erro em `sheet_data` **E** nada muda; abaixo do limite grava. Antes o
`update` não tinha limite e o `store` ignorava o próprio request (auditoria Spreadsheet, lote 1.3).
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLED-11`.

Status: 🧪

## UC-PLED-12 · [T0] Planilha nova nasce no meu negócio e em meu nome · `must`

**Dado** que estou logado num negócio **Quando** gravo planilha nova mandando no corpo `business_id` e
`created_by` de outro negócio **Então** ela nasce no negócio da minha sessão, com `created_by` = eu **E**
nada nasce no outro negócio. Fonte: [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
(o negócio vem da sessão, nunca do pedido). Substitui os testes de assinatura do `SpreadsheetService`
(`bizId` obrigatório), que não provavam comportamento (auditoria Spreadsheet, lote 2).
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetCriacaoConteudoTest.php` — `UC-PLED-12`.

Status: 🧪

## UC-PLED-13 · O conteúdo gravado volta igual ao abrir · `must`

**Dado** o conteúdo no formato que a tela manda (`JSON.stringify(getAllSheets())`) **Quando** gravo planilha
nova ou existente e a abro de novo **Então** `planilha.dados` volta igual ao que gravei. Fonte: comentário do
`Editor.tsx` (mesmo formato em `store` e `update`) e o cast `array` de `sheet_data`, antes só conferido
por leitura do Model (auditoria Spreadsheet, lote 2).
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetCriacaoConteudoTest.php` — `UC-PLED-13`.

Status: 🧪

## UC-PLED-14 · Criar e compartilhar ficam no histórico · `must`

**Dado** que crio uma planilha e a compartilho com um colega **Quando** olho o `activity_log` **Então** há
um registro `created` da planilha, no meu negócio, em meu nome e com a hora, **E** um `created` do
compartilhamento, em meu nome e com a hora. O caso prova só **quem e quando**: o que o histórico guarda do
conteúdo (`sheet_data` inteiro ou não) é decisão aberta do [W] e não é fixado aqui. Fonte: os Models usam `LogsActivity` (`logAll`, `logOnlyDirty`); antes só a presença da trait era
conferida (auditoria Spreadsheet, lote 2).
⚠️ Gravar e excluir **não** deixam registro hoje: `update`/`destroy` usam `Spreadsheet::where()->update()`/
`->delete()`, que não disparam evento de Model. Relatado como defeito do módulo, fora deste caso.
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetCriacaoConteudoTest.php` — `UC-PLED-14`.

Status: 🧪

## UC-PLED-15 · [T0] Excluir a planilha leva junto os compartilhamentos dela · `must`

**Dado** uma planilha minha compartilhada, outra minha compartilhada e uma de outro negócio compartilhada
**Quando** excluo a primeira **Então** ela e os compartilhamentos dela somem **E** os compartilhamentos das
outras duas ficam. Fonte: FK `sheet_spreadsheet_id` com cascade (migration do módulo), antes provada só por
consulta direta em biz=1 no `MultiTenantIsolationTest` (auditoria Spreadsheet, lote 2, item 2.1).
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetCriacaoConteudoTest.php` — `UC-PLED-15`.

Status: 🧪

## [BACKLOG] só no navegador

- [BACKLOG] Importar um `.xls` mostra "Só arquivos .xlsx".
- [BACKLOG] Salvar grava `sheet_data` no mesmo formato da Blade (string do `getAllSheets()`).
