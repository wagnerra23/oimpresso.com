---
id: requisitos-spreadsheet-spec
module: Spreadsheet
version: "2.0"
last_updated: "2026-12-29"
owner: wagner
status: ativo
anchor_format: "v1"
na_justified:
  D9.b: "Spreadsheet é módulo CRUD síncrono — sem jobs assíncronos. A notificação de compartilhamento é gravada na hora, sem fila. failed_jobs N/A."
related_adrs: [0093-multi-tenant-isolation-tier-0, 0094-constituicao-v2-7-camadas-8-principios, 0105-cliente-como-sinal-guiar-sem-mandar, 0153-module-grade-rubrica-v1, 0154-module-grade-v2-na-justificado, 0155-module-grade-v3-sub-dimensoes-gate-ci, 0156-module-grade-v3-errata-otel-helper-na-justified]
---

# SPEC — Modules/Spreadsheet

> Planilhas dentro do ERP: criar, editar no navegador, organizar em pastas e compartilhar com gente do
> próprio negócio. O módulo voltou a ser trabalhado pela decisão D1 do [W] em 2026-10-07. Lista e editor
> são React desde o F5 de 2026-12-17. Fluxo de ponta a ponta:
> [SDD-spreadsheet-v1.0.md](SDD-spreadsheet-v1.0.md).

## Contexto

- **Tela:** Inertia + React (`Spreadsheet/Index` e `Spreadsheet/Editor`). A grade é o Luckysheet, em versão fixa e com conferência de integridade (SRI).
- **Tabelas:** `sheet_spreadsheets` tem `business_id`. `sheet_spreadsheet_shares` não tem: guarda a planilha, o tipo de destinatário (`user`, `role` ou `todo`) e o id, e herda o negócio da planilha. `todo` é tarefa do Essentials, não "todos". As pastas são `categories` com `category_type = 'spreadsheet'`.
- **Acesso:** módulo no pacote (`spreadsheet_module`) mais `access.spreadsheet` para ver e `create.spreadsheet` para criar, gravar, excluir e mexer em pasta.
- **Isolamento:** filtro por `business_id` em cada consulta e global scope nos dois models ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)).

## Decidido pelo [W]

- **2026-12-29 — quem recebe a planilha também edita.** Vale para quem tem `create.spreadsheet`; sem ela, só vê. É o que o código já faz (UC-PLED-03).
- **2026-12-29 — duas pessoas na mesma planilha.** Quem abriu uma versão antiga não grava por cima: o editor avisa e mantém as alterações na tela (UC-PLED-23).
- **2026-12-29 — link público e planilha embutida saem do plano.** US-SHEET-003 e US-SHEET-005 canceladas; nunca existiram no código.

## User Stories

### US-SHEET-001 — Criar planilha

> status: done

**Implementado em:** `Modules/Spreadsheet/Http/Controllers/SpreadsheetController.php` · `Modules/Spreadsheet/Services/SpreadsheetService.php` · `resources/js/Pages/Spreadsheet/Editor.tsx` · verificado@4c0b653 (2026-12-29)
**Testado em:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetCriacaoConteudoTest.php` · `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php`
**Como** usuário com `create.spreadsheet`, **quero** criar uma planilha, solta ou já numa pasta, **pra** começar a preencher.

**Aceite:** nasce no meu negócio e em meu nome, mesmo que o corpo do pedido diga outra coisa (UC-PLED-12); a pasta tem que ser do meu negócio (UC-PLED-08); conteúdo acima de 1 MB é recusado (UC-PLED-11).

### US-SHEET-002 — Listar, abrir e editar

> status: done

**Implementado em:** `Modules/Spreadsheet/Http/Controllers/SpreadsheetController.php` · `resources/js/Pages/Spreadsheet/Index.tsx` · `resources/js/Pages/Spreadsheet/Editor.tsx` · verificado@4c0b653 (2026-12-29)
**Testado em:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetIndexContratoTest.php` · `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php`
**Como** usuário, **quero** ver as planilhas que criei e as que recebi e abrir uma para editar, **pra** trabalhar nos dados.

**Aceite:** a lista mostra as minhas e as recebidas, nunca as de outro negócio (UC-PLAN-02 e 03); planilha de colega sem compartilhamento dá 404 (UC-PLED-01 a 03); grava pelo botão "Salvar", sem gravação automática, e o conteúdo volta igual ao abrir (UC-PLED-13).

### US-SHEET-003 — Link público de leitura

> status: cancelled

**Implementado em:** _pendente_ — cancelada pelo [W] em 2026-12-29; não há token, validade nem rota pública.
**Como** dono da planilha, **quero** gerar um link com validade opcional, **pra** mostrar a planilha a alguém sem login.
- O compartilhamento que existe é interno ao negócio e está na US-SHEET-006.

### US-SHEET-004 — Ver e tirar compartilhamentos

> status: done

**Implementado em:** `Modules/Spreadsheet/Http/Controllers/SpreadsheetController.php` · `resources/js/Pages/Spreadsheet/_components/AcoesPlanilha.tsx` · verificado@4c0b653 (2026-12-29)
**Testado em:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` · `Modules/Spreadsheet/Tests/Feature/SpreadsheetHistoricoTest.php`
**Como** dono, **quero** ver com quem a planilha está compartilhada e desmarcar quem não deve mais ver, **pra** controlar o acesso.

**Aceite:** o diálogo abre com os destinatários atuais marcados (UC-PLAN-09); desmarcar e salvar remove o acesso e fica no histórico (UC-PLAN-23).

### US-SHEET-005 — Planilha embutida em outro site

> status: cancelled

**Implementado em:** _pendente_ — cancelada pelo [W] em 2026-12-29, junto com a US-SHEET-003, da qual dependia; sem rota.
**Como** usuário avançado, **quero** mostrar a planilha num site externo, **pra** exibir os dados sem desenvolvimento próprio.

### US-SHEET-006 — Compartilhar dentro do negócio

> status: done

**Implementado em:** `Modules/Spreadsheet/Http/Controllers/SpreadsheetController.php` · `Modules/Spreadsheet/Entities/SpreadsheetShare.php` · `resources/js/Pages/Spreadsheet/_components/AcoesPlanilha.tsx` · verificado@4c0b653 (2026-12-29)
**Testado em:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` · `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php`
**Como** dono, **quero** compartilhar com usuário, função ou tarefa, **pra** o time trabalhar na mesma planilha.

**Aceite:** só quem criou compartilha (UC-PLAN-06 e 07); destinatário de outro negócio é ignorado (UC-PLAN-08); quem tem vários papéis vê o que foi compartilhado com qualquer um deles (UC-PLAN-21); até 100 destinatários por tipo (UC-PLAN-19).

### US-SHEET-007 — Organizar em pastas

> status: done

**Implementado em:** `Modules/Spreadsheet/Http/Controllers/SpreadsheetController.php` · `resources/js/Pages/Spreadsheet/Index.tsx` · `resources/js/Pages/Spreadsheet/_components/AcoesPlanilha.tsx` · verificado@4c0b653 (2026-12-29)
**Testado em:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetSegurancaTest.php`
**Como** usuário com `create.spreadsheet`, **quero** criar e renomear pastas e mover planilhas entre elas, **pra** achar o que preciso.

**Aceite:** pasta e planilha são do meu negócio (UC-PLAN-15, 17 e 18); mover para "Sem pasta" tira da pasta (UC-PLAN-16 e 25); renomear muda só o nome (UC-PLAN-24).
- Pasta não dá acesso: o compartilhamento é por planilha. Não há subpasta nem excluir pasta.

### US-SHEET-008 — Importar .xlsx

> status: done

**Implementado em:** `resources/js/Pages/Spreadsheet/Editor.tsx` · `resources/js/Pages/Spreadsheet/_components/luckysheetCdn.ts` · verificado@4c0b653 (2026-12-29)
**Testado em:** `tests/js/spreadsheet-editor-importar.test.tsx` · `tests/js/spreadsheet-luckysheet-sri.test.ts`
**Como** quem criou a planilha, **quero** importar um arquivo do Excel, **pra** não digitar de novo.

**Aceite:** só na planilha que criei ou numa nova; arquivo que não é `.xlsx` é recusado com aviso; importar não grava sozinho (UC-PLED-22). Não há exportação.

### US-SHEET-009 — Excluir

> status: done

**Implementado em:** `Modules/Spreadsheet/Http/Controllers/SpreadsheetController.php` · `resources/js/Pages/Spreadsheet/_components/AcoesPlanilha.tsx` · verificado@4c0b653 (2026-12-29)
**Testado em:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php` · `Modules/Spreadsheet/Tests/Feature/SpreadsheetCriacaoConteudoTest.php`
**Como** quem criou, **quero** excluir a planilha, **pra** limpar a lista.

**Aceite:** só apago a que criei (UC-PLAN-10); os compartilhamentos dela saem junto (UC-PLED-15). Não há lixeira.

### US-SHEET-010 — Avisar quem recebeu

> status: done

**Implementado em:** `Modules/Spreadsheet/Notifications/SpreadsheetShared.php` · `Modules/Spreadsheet/Http/Controllers/DataController.php` · verificado@4c0b653 (2026-12-29)
**Testado em:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetAcessoEditorTest.php`
**Como** colega, **quero** ser avisado quando recebo uma planilha, **pra** abri-la pelo aviso.

**Aceite:** o aviso aparece no sistema (não vai e-mail) para o usuário marcado e para quem tem a função marcada, uma vez só (UC-PLAN-26). Compartilhar com uma tarefa não avisa ninguém.

### US-SHEET-011 — Histórico sem o conteúdo

> status: done

**Implementado em:** `Modules/Spreadsheet/Entities/Spreadsheet.php` · `Modules/Spreadsheet/Entities/SpreadsheetShare.php` · verificado@4c0b653 (2026-12-29)
**Testado em:** `Modules/Spreadsheet/Tests/Feature/SpreadsheetHistoricoTest.php`
**Como** dono do negócio, **quero** saber quem mexeu na planilha e quando, **pra** responder por ela.

**Aceite:** criar, editar, mover, excluir, compartilhar e tirar o compartilhamento deixam registro com autor e data, sem o conteúdo das células (UC-PLED-16 a 21, UC-PLAN-22 e 23). Decisão do [W] em 2026-12-29.

## Anti-padrões (NÃO fazer)

- ❌ Gravar conteúdo sem limite de tamanho.
- ❌ `withoutGlobalScopes()` em listagem: vaza planilha entre negócios.
- ❌ `->update()` ou `->delete()` em massa: não deixa registro no histórico.
- ❌ Guardar `sheet_data` no `activity_log`.
- ❌ Rota pública ou planilha embutida em outro site: fora do plano (decisão do [W] em 2026-12-29).

## Testes

A lista que o CI roda está em `.github/workflows/spreadsheet-pest.yml` (MySQL, empresas 98 e 99). Os
testes de tela estão em `tests/js/spreadsheet-*` e rodam no `ci.yml`.
