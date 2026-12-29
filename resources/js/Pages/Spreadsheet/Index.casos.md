---
id: pages-spreadsheet-index-casos
casos: Planilhas · /spreadsheet/sheets
irmaos: Index.charter.md (lei) · Index.tsx (código)
tecnica: Caso de uso = narrativa do usuário + critério de aceite verificável (Dado/Quando/Então)
por_que: a lista junta planilhas criadas e recebidas por compartilhamento; o compartilhamento cruza usuário, função e tarefa, então o escopo de tenant é Tier 0.
owner: wagner
last_run: "2026-12-29"
---

<!-- REVALIDAÇÃO 2026-12-29 (G-6, 2ª do dia): a tela ganhou "Renomear" na pasta e "Sem pasta" no Mover (UC-PLAN-24 e 25, novos). Reli os demais casos contra a tela e nenhum muda. -->

<!-- REVALIDAÇÃO 2026-12-29 (G-6): a tela não mudou desde 2026-12-23. Este PR acrescenta UC-PLAN-19 (validação do compartilhamento) e o ajuste do UC-PLAN-17 (planilha alheia dá erro de validação), que são de rota. Nenhum outro caso muda. -->

<!-- REVALIDAÇÃO 2026-12-23 (G-6): a tela mudou em #13280/#13296 só onde o menu é montado (Page.layout). Reli os casos contra a tela de hoje e nenhum muda. Os UCs novos deste PR são de rota (backend), sem efeito no .tsx. -->

<!-- REVALIDAÇÃO 2026-12-22 (G-6): só o comentário do topo da tela mudou. Reli os casos contra a tela de hoje e nenhum muda. Sem rodar teste novo. -->

<!-- REVALIDAÇÃO 2026-12-29 (G-6, ajuste visual): a lupa deixou de cobrir o texto da busca e o conteúdo ganhou margem. Reli os casos e nenhum muda: nada de dado, permissão ou rota mudou. -->

# Casos de Uso & Aceite — Planilhas (lista e pastas)

> Derivados da [SPEC](../../../../memory/requisitos/Spreadsheet/SPEC.md) US-SHEET-002, do
> comportamento da Blade `sheet/index.blade.php` (o que cada pessoa vê, "Sem pasta", ações só para
> quem criou), do [RUNBOOK](../../../../memory/requisitos/Spreadsheet/RUNBOOK-spreadsheet-index.md) e
> da decisão D1 de [W] em 2026-10-07 — **não do `Index.tsx`**.
> Teste: `Modules/Spreadsheet/Tests/Feature/SpreadsheetIndexContratoTest.php`
> (lane `spreadsheet-pest`, MySQL, tenant 98 × 99).
> Status: 🧪 escrito e na lane, veredito ainda não emitido.

## UC-PLAN-01 · A Blade saiu: a lista é sempre React · `must`

**Dado** a flag `useV2SpreadsheetIndex` desligada **Quando** a pessoa abre `/spreadsheet/sheets`
**Então** recebe `Spreadsheet/Index` com `planilhas` e `pastas` adiadas **E** com `?legacy=1` é
redirecionada (302) para a mesma URL sem o parâmetro.
**Por quê:** F5 de 2026-12-17 ([W]: *"não deixe telas duplicadas no sistema"*): a Blade
`spreadsheet::sheet.index` e o partial de compartilhar foram apagados.

Status: 🧪

## UC-PLAN-02 · [T0] Planilha de outro business não aparece, nem compartilhada · `must`

**Dado** uma planilha do business 99 com compartilhamento apontando para o usuário do business 98
**Quando** esse usuário abre a lista **Então** ela não aparece.

Status: 🧪

## UC-PLAN-03 · Vejo as minhas e as recebidas, não as alheias · `must`

**Dado** no mesmo business uma planilha minha, uma de colega compartilhada comigo e uma de colega
não compartilhada **Quando** abro a lista **Então** vejo as duas primeiras, com `minha` certo em cada
uma, **E** não vejo a terceira.

Status: 🧪

## UC-PLAN-04 · Linha sem conteúdo da planilha, com contagem de compartilhamento · `must`

**Dado** uma planilha minha compartilhada com um usuário e uma função **Quando** a lista carrega
**Então** a linha traz `compartilhada.usuarios = 1` e `compartilhada.funcoes = 1` **E** não traz
`sheet_data`.

Status: 🧪

## UC-PLAN-05 · Pastas do business e "Sem pasta"; leitura sem `create.spreadsheet` · `must`

**Dado** pastas de planilha do business 98 e do 99 **Quando** abro a lista **Então** recebo só as do
98, em ordem alfabética, **E** planilha sem pasta chega com `pasta_id` nulo **E** sem
`create.spreadsheet` a tela recebe `podeCriar = false`.

Status: 🧪

## UC-PLAN-06 · [T0] Não mexo no compartilhamento de planilha de outro negócio · `must`
- **Persona:** usuário de um negócio com o módulo de planilhas.
- **Aceite:** Dado uma planilha de outro negócio · Quando peço o compartilhamento dela ou gravo um compartilhamento nela ·
  Então recebo 404 · E os compartilhamentos dela não mudam.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` — `UC-PLAN-06 · [T0] não mexo no compartilhamento de planilha de outro negócio`.
- **Regressão que defende:** até 2026-10-27 o `post-share-sheet` aceitava qualquer `sheet_id` e criava ou apagava
  compartilhamento de planilha de outro negócio (ADR 0093).
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-07 · Só quem criou compartilha · `must`
- **Persona:** colega que recebeu a planilha.
- **Aceite:** Dado uma planilha que recebi · Quando tento compartilhá-la com um terceiro · Então recebo 404 · E nada muda.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` — `UC-PLAN-07 · só quem criou compartilha; colega que recebeu não redistribui`.
- **Regressão que defende:** a regra da Blade e da lista (Compartilhar só para quem criou) valer também no endpoint, não só
  no botão (SPEC US-SHEET-006; charter "quem recebeu abre e edita, mas não redistribui").
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-08 · [T0] Compartilhar só com gente do negócio · `must`
- **Persona:** dono da planilha.
- **Aceite:** Dado uma planilha minha · Quando compartilho com um colega e com um usuário de outro negócio · Então o colega
  entra · E o id de fora é ignorado.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` — `UC-PLAN-08 · [T0] o dono compartilha com gente do negócio; id de outro negócio é ignorado`.
- **Regressão que defende:** o `post-share-sheet` gravava qualquer id em `shared_id`, inclusive usuário de outro negócio
  (ADR 0093).
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-09 · Compartilhamento em JSON para a tela React · `must`
- **Persona:** dono da planilha abrindo "Compartilhar…" na lista.
- **Aceite:** Dado uma planilha minha compartilhada com um colega · Quando a tela pede o compartilhamento em JSON · Então
  recebo usuários, funções e tarefas do negócio, sem usuário de outro negócio · E `selecionados.user` traz o colega.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` — `UC-PLAN-09 · a tela React recebe o compartilhamento em JSON, só com gente do negócio`.
- **Regressão que defende:** a lista da Blade (`share_sheet`) usa os dropdowns do negócio; a tela React não pode ampliar isso
  (SPEC US-SHEET-006; ADR 0093).
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-10 · Excluir só a planilha que criei · `must`
- **Persona:** usuário com planilhas próprias e recebidas.
- **Aceite:** Dado uma planilha minha e uma recebida de colega · Quando excluo as duas pela tela · Então só a minha some.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` — `UC-PLAN-10 · excluir pela tela React só apaga planilha que eu criei`.
- **Regressão que defende:** a regra da Blade (excluir só quem criou) valer no endpoint chamado pela tela nova.
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-11 · A árvore abre com as pastas abertas e mostra esqueleto enquanto carrega · `should`
- **Persona:** quem abre a lista para achar uma planilha.
- **Aceite:** Dado pastas com planilhas · Quando a lista termina de carregar · Então todas as pastas e "Sem pasta" vêm abertas, como no protótipo (`planilhas-page.jsx`, `abertas` inicial) · E enquanto `planilhas`/`pastas` não chegam aparece um esqueleto com o formato da árvore, anunciado como "Carregando planilhas".
- **Teste:** `tests/js/spreadsheet-index-estados.test.tsx` — `UC-PLAN-11`.
- **Regressão que defende:** a lista abrir toda recolhida e esconder as planilhas atrás de um clique por pasta.
- **Status: ⬜** — escrito e no `ci.yml`; sem run do CI ainda.

## UC-PLAN-12 · Planilha recebida diz no menu por que não compartilho, movo nem excluo · `must`
- **Persona:** quem recebeu a planilha por compartilhamento.
- **Aceite:** Dado uma planilha recebida · Quando abro o menu "Ações de …" · Então "Compartilhar", "Mover" e "Excluir" vêm desabilitados com "— só quem criou" no próprio rótulo (o `title` não chega ao teclado nem ao leitor de tela) · E na minha planilha compartilhada o "Excluir" avisa que quem depende dela perde o acesso na hora.
- **Teste:** `tests/js/spreadsheet-index-estados.test.tsx` — `UC-PLAN-12`.
- **Regressão que defende:** ação desabilitada sem motivo legível, e exclusão sem aviso de quem perde o acesso.
- **Status: ⬜** — escrito e no `ci.yml`; sem run do CI ainda.

## UC-PLAN-13 · Sem `create.spreadsheet` não crio pasta nem movo planilha · `must`
- **Persona:** usuário que só lê planilhas.
- **Aceite:** Dado um usuário só com `access.spreadsheet` · Quando chamo `add-folder` ou `move-to-folder` · Então recebo 403 · E nada grava.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLAN-13`.
- **Regressão que defende:** até 2026-12-23 as duas rotas não checavam permissão; o botão escondia, a rota gravava (auditoria Spreadsheet, lote 1.1).
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-14 · Sem o módulo no pacote não crio pasta nem movo planilha · `must`
- **Aceite:** Dado um negócio sem `spreadsheet_module` no pacote · Quando chamo `add-folder` ou `move-to-folder` · Então recebo 403 · E nada grava.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLAN-14`.
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-15 · [T0] Não movo para pasta de outro negócio nem para categoria que não é de planilha · `must`
- **Aceite:** Dado uma planilha minha · Quando movo para pasta de outro negócio ou para uma categoria de produto · Então volta erro em `move_to_folder` · E a planilha fica na pasta em que estava.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLAN-15`.
- **Regressão que defende:** o id ia cru para `folder_id` (ADR 0093).
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-16 · Mover para 0 é "Sem pasta" · `must`
- **Aceite:** Dado uma planilha numa pasta · Quando movo para `0` · Então ela fica sem pasta · E volto para a lista.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLAN-16`.
- **Regressão que defende:** o `0` caía fora do `if` e a resposta saía vazia.
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-17 · [T0] Só movo planilha que criei, deste negócio · `must`
- **Aceite:** Dado uma planilha de colega e uma de outro negócio · Quando tento movê-las · Então recebo 404 · E nada muda.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLAN-17`.
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-18 · [T0] Não renomeio pasta de outro negócio · `must`
- **Aceite:** Dado uma pasta de outro negócio · Quando mando renomeá-la · Então volta erro em `folder_id` · E o nome dela não muda.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLAN-18`.
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-19 · O compartilhamento valida os campos que a tela manda · `must`
- **Aceite:** Dado uma planilha minha · Quando gravo o compartilhamento sem `sheet_id`, com `share.user` que não é lista ou com mais de 100 ids · Então recebo 422 no campo · E nada grava; no formato da tela (`sheet_id` + `share.user/role/todo`) grava.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLAN-19`.
- **Regressão que defende:** o `ShareSpreadsheetRequest` não era usado e pedia campos que ninguém manda.
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-26 · Quem passa a receber a planilha é avisado uma vez · `must`
- **Aceite:** Dado uma planilha minha · Quando compartilho com um colega e com uma função, e salvo de novo sem mudar nada · Então o colega e quem tem a função recebem um aviso cada, uma vez só · E eu, quem não tem a função e gente de outro negócio não recebem.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` — `UC-PLAN-26`.
- **Regressão que defende:** aviso repetido a cada gravação, ou aviso para fora do negócio (ADR 0093).
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-20 · [T0] Consulta sem filtro à mão não acha planilha nem compartilhamento de outro negócio · `must`
- **Aceite:** Dado uma planilha minha e uma de outro negócio, as duas compartilhadas com meu usuário · Quando consulto `Spreadsheet`/`SpreadsheetShare` com sessão e sem `where('business_id')` · Então só aparece a minha · E o diálogo de docs da tarefa (Essentials) e a rota seguem achando a minha.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLAN-20`.
- **Regressão que defende:** o Model não tinha global scope de `business_id` (ADR 0093); `SpreadsheetShare` passa a herdar o negócio da planilha, sem migration.
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-21 · Com dois papéis, vejo o compartilhado com cada um · `must`
- **Aceite:** Dado um usuário com dois papéis e uma planilha compartilhada com cada papel · Quando abro a lista e cada planilha · Então as duas aparecem e abrem · E a planilha compartilhada com um papel do negócio que eu não tenho não aparece e dá 404.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` — `UC-PLAN-21`.
- **Regressão que defende:** `roles()->first()` em `planilhaAcessivel`/`planilhasVisiveis`: só o primeiro papel contava.
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-22 · Mudar a planilha de pasta fica no histórico · `must`
- **Aceite:** Dado uma planilha minha sem pasta e uma pasta de planilha do meu negócio · Quando movo a planilha · Então há um `updated` no meu negócio, em meu nome, com a pasta antiga (vazia) e a nova, `conteudo_alterado = false` e sem o conteúdo da planilha.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetHistoricoTest.php` — `UC-PLAN-22`.
- **Regressão que defende:** `moveToFolder` gravava com `->update()` em massa, que não dispara evento do Model: a troca de pasta não deixava registro.
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-23 · Compartilhar e tirar o compartilhamento ficam no histórico do meu negócio · `must`
- **Aceite:** Dado uma planilha minha · Quando compartilho com um colega e depois mando a lista vazia · Então há um `created` e um `deleted` desse compartilhamento, no meu negócio, em meu nome, e o `deleted` traz o colega que saiu, sem o conteúdo da planilha.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetHistoricoTest.php` — `UC-PLAN-23`.
- **Regressão que defende:** a remoção saía por `->delete()` em massa, sem registro; e o registro do compartilhamento nascia sem `business_id` (o compartilhamento não tem a coluna), fora da tela de auditoria.
- **Status: ⬜** — escrito e na lane `spreadsheet-pest`; sem run do CI ainda.

## UC-PLAN-24 · Renomeio a pasta pela lista · `must`
- **Persona:** quem organiza as planilhas do negócio (`create.spreadsheet`).
- **Aceite:** Dado uma pasta do meu negócio com planilhas · Quando clico em "Renomear", troco o nome e salvo · Então só o nome muda, nenhuma pasta nova é criada e as planilhas continuam nela · E a troca fica no histórico em meu nome · E "Sem pasta" não tem o botão, quem só lê não vê o botão e recebe 403 na rota · E dois cliques em "Salvar nome" mandam um pedido só.
- **Teste:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php` e `tests/js/spreadsheet-index-estados.test.tsx` — `UC-PLAN-24`.
- **Regressão que defende:** a rota renomeava e a tela não oferecia (o protótipo oferece); a gravação em massa não deixava registro de quem renomeou.
- **Status: ⬜** — escrito e nas lanes `spreadsheet-pest` e `ci.yml`; sem run do CI ainda.

## UC-PLAN-25 · Tiro a planilha da pasta pelo "Mover" · `must`
- **Persona:** quem criou a planilha.
- **Aceite:** Dado uma planilha minha numa pasta · Quando abro "Mover para outra pasta…" · Então "Sem pasta" está entre os destinos e a pasta atual não · E confirmar manda `move_to_folder = 0` (a rota é o UC-PLAN-16) · E planilha que já está sem pasta não recebe "Sem pasta" como destino.
- **Teste:** `tests/js/spreadsheet-index-estados.test.tsx` — `UC-PLAN-25`.
- **Regressão que defende:** planilha que entrava numa pasta não tinha como sair dela pela tela.
- **Status: ⬜** — escrito e no `ci.yml`; sem run do CI ainda.

## Rastreabilidade

Casos do [SDD](../../../../memory/requisitos/Spreadsheet/SDD-spreadsheet-v1.0.md) §6 e histórias da SPEC que cada UC prova.

| UC | CU | US |
|---|---|---|
| UC-PLAN-01 | CU-PLAN-01 | US-SHEET-002 |
| UC-PLAN-02 | CU-PLAN-01 | US-SHEET-002 |
| UC-PLAN-03 | CU-PLAN-01 | US-SHEET-002 |
| UC-PLAN-04 | CU-PLAN-01 | US-SHEET-002 |
| UC-PLAN-05 | CU-PLAN-01 | US-SHEET-002 |
| UC-PLAN-06 | CU-PLAN-05 | US-SHEET-004, US-SHEET-006 |
| UC-PLAN-07 | CU-PLAN-05 | US-SHEET-004, US-SHEET-006 |
| UC-PLAN-08 | CU-PLAN-05 | US-SHEET-004, US-SHEET-006 |
| UC-PLAN-09 | CU-PLAN-05 | US-SHEET-004, US-SHEET-006 |
| UC-PLAN-10 | CU-PLAN-06 | US-SHEET-009 |
| UC-PLAN-11 | CU-PLAN-01 | US-SHEET-002 |
| UC-PLAN-12 | CU-PLAN-05 | US-SHEET-004, US-SHEET-006 |
| UC-PLAN-13 | CU-PLAN-04 | US-SHEET-007 |
| UC-PLAN-14 | CU-PLAN-04 | US-SHEET-007 |
| UC-PLAN-15 | CU-PLAN-04 | US-SHEET-007 |
| UC-PLAN-16 | CU-PLAN-04 | US-SHEET-007 |
| UC-PLAN-17 | CU-PLAN-04 | US-SHEET-007 |
| UC-PLAN-18 | CU-PLAN-04 | US-SHEET-007 |
| UC-PLAN-19 | CU-PLAN-05 | US-SHEET-004, US-SHEET-006 |
| UC-PLAN-20 | CU-PLAN-01 | US-SHEET-002 |
| UC-PLAN-21 | CU-PLAN-01 | US-SHEET-002 |
| UC-PLAN-22 | CU-PLAN-07 | US-SHEET-011 |
| UC-PLAN-23 | CU-PLAN-07 | US-SHEET-011 |
| UC-PLAN-24 | CU-PLAN-04 | US-SHEET-007 |
| UC-PLAN-25 | CU-PLAN-04 | US-SHEET-007 |
| UC-PLAN-26 | CU-PLAN-09 | US-SHEET-010 |
