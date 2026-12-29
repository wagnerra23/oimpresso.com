---
id: pages-spreadsheet-editor-casos
casos: Planilhas · editor (/spreadsheet/sheets/create e /spreadsheet/sheets/{id})
irmaos: Editor.charter.md (lei) · Editor.tsx (código)
tecnica: Caso de uso = narrativa do usuário + critério de aceite verificável (Dado/Quando/Então)
por_que: o editor abre e grava conteúdo de planilha compartilhada entre usuário, função e tarefa; quem abre e quem grava é Tier 0.
owner: wagner
last_run: "2026-12-29"
---

<!-- REVALIDAÇÃO 2026-12-29 (G-6, lote 5): o Editor.tsx não mudou. Este PR acrescenta UC-PLED-22 (importar), que sai do backlog. Nenhum caso existente muda. -->
<!-- REVALIDAÇÃO 2026-12-29 (G-6, lote 2): o Editor.tsx não mudou. Este PR acrescenta UC-PLED-12/13/14/15 (rota: negócio da planilha nova, conteúdo de volta, histórico, exclusão com os compartilhamentos). Nenhum caso existente muda. -->
<!-- REVALIDAÇÃO 2026-12-29 (G-6, histórico): o Editor.tsx não mudou. Este PR acrescenta UC-PLED-16 a 21 (histórico sem conteúdo) e corrige o texto do UC-PLED-14 e do UC-PLED-15, que diziam que gravar e excluir não deixavam registro e que só a cascata apagava os compartilhamentos. -->

<!-- REVALIDAÇÃO 2026-12-29 (G-6): a tela não mudou desde 2026-12-23. Este PR acrescenta UC-PLED-11 (limite de 1 MB no conteúdo), que são de rota. Nenhum outro caso muda. -->

<!-- REVALIDAÇÃO 2026-12-29 (G-6): o Editor.tsx não mudou desde 2026-12-23. Este PR só acrescenta UC-PLED-09/10 (pacote no abrir/gravar/excluir), que são de rota. Nenhum caso existente muda. -->

<!-- REVALIDAÇÃO 2026-12-23 (G-6): a tela mudou em #13280/#13296 só onde o menu é montado (Page.layout). Reli os casos contra a tela de hoje e nenhum muda. Os UCs novos deste PR são de rota (backend), sem efeito no .tsx. -->

<!-- REVALIDAÇÃO 2026-12-22 (G-6): o comentário do topo e a origem do Luckysheet mudaram, sem mudar o que os casos pedem. Reli os casos contra a tela de hoje e nenhum muda. Sem rodar teste novo. -->

<!-- REVALIDAÇÃO 2026-12-29 (G-6, ajuste visual): a tela ganhou margem e o nome da planilha voltou para a mesma linha dos botões. Reli os casos e nenhum muda: nada de dado, permissão ou rota mudou. -->

<!-- REVALIDAÇÃO 2026-12-29 (G-6, conflito): gravar passou a mandar a versão aberta e a mostrar a recusa (UC-PLED-23 e 24, novos). Reli os demais casos e nenhum muda. -->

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
compartilhamento, em meu nome e com a hora. O caso prova **quem e quando**. O conteúdo não entra no
histórico: decisão [W] 2026-12-29 (*"O histórico da planilha registra só quem mudou e quando, sem o
conteúdo?"* → *"Sim, sem conteúdo"*), provada no UC-PLED-16. Fonte: os Models usam `LogsActivity`
(`logAll` sem `sheet_data`, `logOnlyDirty`); antes só a presença da trait era conferida (auditoria
Spreadsheet, lote 2).
Gravar, mudar de pasta, excluir e tirar o compartilhamento também deixam registro desde o PR do
histórico, que trocou o `update()`/`delete()` em massa pelo Model: UC-PLED-16 a 21 e UC-PLAN-22/23
(`SpreadsheetHistoricoTest.php`).
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetCriacaoConteudoTest.php` — `UC-PLED-14`.

Status: 🧪

## UC-PLED-15 · [T0] Excluir a planilha leva junto os compartilhamentos dela · `must`

**Dado** uma planilha minha compartilhada, outra minha compartilhada e uma de outro negócio compartilhada
**Quando** excluo a primeira **Então** ela e os compartilhamentos dela somem **E** os compartilhamentos das
outras duas ficam. Fonte: a exclusão apaga os compartilhamentos da planilha um a um, para cada um deixar
registro (UC-PLED-19), e a FK `sheet_spreadsheet_id` com cascade fica como rede; antes provada só por
consulta direta em biz=1 no `MultiTenantIsolationTest` (auditoria Spreadsheet, lote 2, item 2.1).
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetCriacaoConteudoTest.php` — `UC-PLED-15`.

Status: 🧪

## UC-PLED-16 · Criar planilha fica no histórico, sem o conteúdo · `must`

**Dado** que crio uma planilha com um texto marcado nas células **Quando** olho o `activity_log` **Então** há
um `created` no meu negócio, em meu nome e com a hora, com o nome da planilha, **E** nem a chave `sheet_data`
nem o texto das células aparecem no registro, embora o conteúdo tenha sido gravado na planilha. Fonte: decisão
[W] 2026-12-29, *"Sim, sem conteúdo"*.
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetHistoricoTest.php` — `UC-PLED-16`.

Status: 🧪

## UC-PLED-17 · Editar nome e conteúdo fica no histórico, sem o conteúdo · `must`

**Dado** uma planilha minha **Quando** gravo com outro nome e outro conteúdo **Então** há um `updated` em meu
nome com o nome antigo e o novo e `conteudo_alterado = true`, sem `sheet_data` nem o texto, novo ou antigo.
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetHistoricoTest.php` — `UC-PLED-17`.

Status: 🧪

## UC-PLED-18 · Editar só o conteúdo também fica no histórico · `must`

**Dado** uma planilha minha **Quando** gravo só outro conteúdo, com o mesmo nome **Então** há um `updated` em
meu nome, marcado com `conteudo_alterado = true`, sem campo nenhum de nome **E** sem o conteúdo. Fonte: tirar
`sheet_data` do registro junto com `dontSubmitEmptyLogs` faria essa edição sumir do histórico.
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetHistoricoTest.php` — `UC-PLED-18`.

Status: 🧪

## UC-PLED-19 · Excluir a planilha fica no histórico, junto com cada compartilhamento que sai com ela · `must`

**Dado** uma planilha minha compartilhada com um colega **Quando** excluo **Então** há um `deleted` da
planilha em meu nome, com o nome antigo e sem o conteúdo antigo, **E** um `deleted` do compartilhamento, no
meu negócio e em meu nome. Fonte: a exclusão apaga os compartilhamentos um a um antes da planilha; a cascata
do banco fica como rede.
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetHistoricoTest.php` — `UC-PLED-19`.

Status: 🧪

## UC-PLED-20 · [T0] Usuário de outro negócio não edita, não exclui e não deixa registro · `must`

**Dado** uma planilha minha e um usuário de outro negócio **Quando** ele tenta gravar e excluir pela rota
**Então** gravar dá 404, excluir não apaga nada **E** não há `updated` nem `deleted` dessa planilha, nem
registro em nome dele.
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetHistoricoTest.php` — `UC-PLED-20`.

Status: 🧪

## UC-PLED-21 · Gravar sem mudar nada não cria registro · `must`

**Dado** uma planilha minha **Quando** gravo de novo o mesmo nome e o mesmo conteúdo **Então** não há
`updated` no histórico **E**, como controle, gravar outro conteúdo cria um. Fonte: o Eloquent só registra
edição com campo alterado; no conteúdo, compara o JSON lido, não o texto.
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetHistoricoTest.php` — `UC-PLED-21`.

Status: 🧪

## UC-PLED-22 · Importar .xlsx troca o conteúdo na tela e só grava quando eu mando · `must`

**Dado** uma planilha que criei **Quando** escolho um `.xlsx` **Então** o conteúdo e o nome mudam na tela,
o estado vira "alterações não salvas" e nada é gravado até eu clicar em "Atualizar" **E** um `.xls` é
recusado com aviso **E** arquivo sem abas não apaga o que estava na tela **E** planilha recebida não
oferece importar.
**Teste:** `tests/js/spreadsheet-editor-importar.test.tsx` — `UC-PLED-22`.

Status: 🧪

## UC-PLED-23 · Quem abriu a versão antiga não grava por cima de quem gravou antes · `must`

**Dado** a mesma planilha aberta por mim e por um colega **Quando** ele grava e depois eu gravo **Então** a
minha gravação é recusada com aviso, a dele fica, e as minhas alterações continuam na tela, com um link
para abrir a versão atual **E** tentar de novo é recusado de novo **E** gravar várias vezes seguidas, clicar
duas vezes ou mover a planilha de pasta não vira conflito. Fonte: decisão [W] 2026-12-29.
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` e
`tests/js/spreadsheet-editor-conflito.test.tsx` — `UC-PLED-23`.

Status: 🧪

## UC-PLED-24 · Falha ao gravar não aparece como "salva" · `must`

**Dado** uma falha do servidor na gravação **Quando** gravo **Então** volta um erro, o conteúdo do banco não
muda e a tela segue em "alterações não salvas".
**Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` — `UC-PLED-24`.

Status: 🧪

## [BACKLOG] só no navegador

- [BACKLOG] Salvar grava `sheet_data` no mesmo formato da Blade (string do `getAllSheets()`).

## Rastreabilidade

Casos do [SDD](../../../../memory/requisitos/Spreadsheet/SDD-spreadsheet-v1.0.md) §6 e histórias da SPEC que cada UC prova.

| UC | CU | US |
|---|---|---|
| UC-PLED-01 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-02 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-03 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-04 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-05 | CU-PLAN-02 | US-SHEET-001 |
| UC-PLED-06 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-07 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-08 | CU-PLAN-02 | US-SHEET-001 |
| UC-PLED-09 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-10 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-11 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-12 | CU-PLAN-02 | US-SHEET-001 |
| UC-PLED-13 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-14 | CU-PLAN-07 | US-SHEET-011 |
| UC-PLED-15 | CU-PLAN-06 | US-SHEET-009 |
| UC-PLED-16 | CU-PLAN-07 | US-SHEET-011 |
| UC-PLED-17 | CU-PLAN-07 | US-SHEET-011 |
| UC-PLED-18 | CU-PLAN-07 | US-SHEET-011 |
| UC-PLED-19 | CU-PLAN-07 | US-SHEET-011 |
| UC-PLED-20 | CU-PLAN-07 | US-SHEET-011 |
| UC-PLED-21 | CU-PLAN-07 | US-SHEET-011 |
| UC-PLED-22 | CU-PLAN-08 | US-SHEET-008 |
| UC-PLED-23 | CU-PLAN-03 | US-SHEET-002 |
| UC-PLED-24 | CU-PLAN-03 | US-SHEET-002 |
