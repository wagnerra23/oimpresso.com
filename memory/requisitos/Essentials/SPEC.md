---
id: requisitos-essentials-spec
slug: modules-essentials-spec
title: "Modules/Essentials — SPEC"
type: spec
module: Essentials
owner: wagner
version: "1.1"
last_updated: "2026-12-22"
status: rascunho
authority: canonical
related_adrs:
  - 0014-essentials-pontowr2-integracao
  - 0093-multi-tenant-isolation-tier-0
  - 0094-constituicao-v2-7-camadas-8-principios
  - 0105-cliente-como-sinal-guiar-sem-mandar
  - 0143-fsm-pipeline-live-prod-marco-2026-05-12
  - 0153-module-grade-rubrica-v1
  - 0154-module-grade-v2-na-justificado
  - 0155-module-grade-v3-sub-dimensoes-gate-ci
  - 0156-module-grade-v3-errata-otel-helper-na-justified
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
  - 0440-jana-propoe-acao-usuario-confirma
na_justified:
  D5: "Utilitários backend compartilhados HRM/legado UltimatePOS — sem cliente direto Larissa/biz=4. Módulo transversal cross-business (helpers, traits, mailables compartilhados) seguindo proibições Tier 0 [memory/proibicoes.md](../../proibicoes.md) §Multi-tenant + Constituição v2 [ADR 0094](../../decisions/0094-constituicao-v2-7-camadas-8-principios.md)."
  D4.b: "Essentials é utilitário compartilhado backend HRM/Todo herdado UltimatePOS v6 — usa enum status simples em `essentials_leaves.status` (pending/approved/rejected) e `essentials_to_dos.status` (sem máquina de estados canônica FSM). Pipeline FSM canônico ([ADR 0143](../../decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md)) aplica a Sells/Repair (vendas + OS), não a HRM legacy. Migração futura possível via ADR de feature wish ([ADR 0105](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md) §cliente sinal qualificado: dormente sem dor real)."
pii: false
updated_at: "2026-12-22"
---

# Especificação funcional

## 3. User stories

> As US do módulo estão em [User Stories canônicas](#user-stories-canônicas-us-ess-nnn), com o prefixo `US-ESS-NNN`.
> O placeholder `US-ESSE-001` do template saiu em 2026-12-22: as telas de tarefa apontam para US-ESS-001..004.

## 4. Regras de negócio (Gherkin)

> Formato: `Dado ... Quando ... Então ...`. Cada regra deve ser
> **testável** — idealmente tem 1 teste Feature que a valida.

### R-ESSE-001 · Isolamento multi-tenant por business_id

```gherkin
Dado que um usuário pertence ao business A
Quando ele acessa qualquer recurso do módulo Essentials
Então só vê registros com `business_id = A`
```

**Implementação:** Controllers fazem `where('business_id', session('business.id'))`  
**Testado em:** _lacuna — Modules/Essentials/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-ESSE-002 · Autorização Spatie `essentials.crud_leave_type`

```gherkin
Dado que um usuário **não** tem a permissão `essentials.crud_leave_type`
Quando ele tenta acessar a funcionalidade correspondente
Então recebe `403 Unauthorized`
```

**Implementação:** Controllers checam `$user->can('essentials.crud_leave_type')`  
**Testado em:** _lacuna — Modules/Essentials/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-ESSE-003 · Autorização Spatie `essentials.crud_all_leave`

```gherkin
Dado que um usuário **não** tem a permissão `essentials.crud_all_leave`
Quando ele tenta acessar a funcionalidade correspondente
Então recebe `403 Unauthorized`
```

**Implementação:** Controllers checam `$user->can('essentials.crud_all_leave')`  
**Testado em:** _lacuna — Modules/Essentials/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-ESSE-004 · Autorização Spatie `essentials.crud_own_leave`

```gherkin
Dado que um usuário **não** tem a permissão `essentials.crud_own_leave`
Quando ele tenta acessar a funcionalidade correspondente
Então recebe `403 Unauthorized`
```

**Implementação:** Controllers checam `$user->can('essentials.crud_own_leave')`  
**Testado em:** _lacuna — Modules/Essentials/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-ESSE-005 · Autorização Spatie `essentials.approve_leave`

```gherkin
Dado que um usuário **não** tem a permissão `essentials.approve_leave`
Quando ele tenta acessar a funcionalidade correspondente
Então recebe `403 Unauthorized`
```

**Implementação:** Controllers checam `$user->can('essentials.approve_leave')`  
**Testado em:** _lacuna — Modules/Essentials/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-ESSE-006 · Autorização Spatie `essentials.crud_all_attendance` — cedida ao Ponto

Presença saiu deste módulo em 2026-09-24 ([ADR 0014](../../decisions/0014-essentials-pontowr2-integracao.md), emenda, D1 [W]).
As rotas `/hrm/attendance*` respondem 301 para `/ponto/*` e nenhuma tela do Essentials é protegida por esta
permissão. A regra fica só como registro; a autorização de presença é do SPEC do Ponto.

### R-ESSE-007 · Autorização Spatie `essentials.view_own_attendance` — cedida ao Ponto

Presença saiu deste módulo em 2026-09-24 ([ADR 0014](../../decisions/0014-essentials-pontowr2-integracao.md), emenda, D1 [W]).
As rotas `/hrm/attendance*` respondem 301 para `/ponto/*` e nenhuma tela do Essentials é protegida por esta
permissão. A regra fica só como registro; a autorização de presença é do SPEC do Ponto.

---

## User Stories canônicas (US-ESS-NNN)

> Adicionadas Wave Massive 2026-05-16 — formaliza escopo do módulo Essentials (base UltimatePOS HRM + Todo + Project legacy) em US numeradas pra rastreio em `tasks-list module:Essentials` e cobertura de testes.

### US-ESS-001 · Listar tarefas (Todo) por business

**Implementado em:** `Modules/Essentials/Http/Controllers/ToDoController.php` · `resources/js/Pages/Essentials/Todo/Index.tsx` · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/MultiTenantTodoTest.php`

**Como** colaborador autenticado em business X
**Quero** acessar `/essentials/todo` e ver apenas tarefas do meu business
**Para** isolar dados multi-tenant

**Aceite:** Controller filtra `where('business_id', auth()->user()->business_id)`. Paginator Laravel padrão. Teste: `MultiTenantTodoTest::Todo biz=1 não aparece em listagem scoped biz=99`.

### US-ESS-002 · Criar tarefa Todo

**Implementado em:** `Modules/Essentials/Services/TodoService.php` (`criar`) · `resources/js/Pages/Essentials/Todo/Create.tsx` · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/TodoTest.php`

**Como** usuário com permissão `essentials.add_todos`
**Quero** criar tarefa com task/date/priority/status
**Para** acompanhar trabalho pessoal e atribuído

**Aceite:** `POST /essentials/todo` valida `task` + `date` obrigatórios. Persiste com `business_id` da session. `task_id` único auto-gerado. Teste: `TodoTest::store_cria_tarefa_e_redireciona_para_show`.

### US-ESS-003 · Editar tarefa (status/priority)

**Implementado em:** `Modules/Essentials/Http/Controllers/ToDoController.php` (`update`) · `resources/js/Pages/Essentials/Todo/Edit.tsx` · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/MultiTenantTodoTest.php`

**Como** owner ou assignee de tarefa do meu business
**Quero** PATCH em `/essentials/todo/{id}` mudando status
**Para** marcar progress (new → in_progress → completed)

**Aceite:** Update escopado por business_id. Tarefa de outro business = 404. Teste: `MultiTenantTodoTest::Todo biz=1 NÃO pode ser editada via update scoped biz=99`.

### US-ESS-004 · Deletar tarefa

**Implementado em:** `Modules/Essentials/Http/Controllers/ToDoController.php` (`destroy`) · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/MultiTenantTodoTest.php`

**Como** owner de tarefa com permissão `essentials.delete_todos`
**Quero** DELETE em `/essentials/todo/{id}` no meu business
**Para** remover tarefas concluídas/erradas

**Aceite:** Delete escopado. Cross-tenant retorna 0 affected rows. Teste: `MultiTenantTodoTest::Todo biz=1 NÃO pode ser deletada via destroy scoped biz=99`.

### US-ESS-005 · Solicitação de Leave (ausência)

**Implementado em:** `Modules/Essentials/Http/Controllers/EssentialsLeaveController.php` (`store`) · `Modules/Essentials/Services/LeaveBalanceService.php` · `resources/js/Pages/Essentials/Licencas/Index.tsx` · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/HrmLicencaTest.php` · `Modules/Essentials/Tests/Feature/MultiTenantLeaveTest.php`

**Como** colaborador
**Quero** criar `EssentialsLeave` (atestado/férias/folga) com start_date/end_date/reason
**Para** registrar afastamento formal

**Aceite:** Persistência scoped business_id. Status default `pending`. Workflow approve/reject via `changed_by`. Teste: `MultiTenantLeaveTest::Leave biz=1 não aparece em listagem scoped biz=99`.

### US-ESS-006 · Aprovar/Rejeitar Leave

**Implementado em:** `Modules/Essentials/Http/Controllers/EssentialsLeaveController.php` (`changeStatus`) · `Modules/Essentials/Services/LeaveBalanceService.php` · `resources/js/Pages/Essentials/Licencas/Index.tsx` · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/HrmLicencaTest.php` · `Modules/Essentials/Tests/Feature/MultiTenantLeaveTest.php`

**Como** gestor com permissão `essentials.crud_all_leave`
**Quero** mudar `status` de leave (pending → approved/rejected)
**Para** controlar ausências

**Aceite:** Update escopado. Audit via Spatie ActivityLog. Cross-tenant bloqueado. Teste: `MultiTenantLeaveTest::Leave biz=1 NÃO pode ter status mudado via update scoped biz=99`.

### US-ESS-007 · Compartilhar documentos via DocumentShare

**Implementado em:** `Modules/Essentials/Http/Controllers/DocumentShareController.php` · `resources/js/Pages/Essentials/Documents/Index.tsx` · verificado@dae526b (2026-12-22)

**Testado em:** `tests/Feature/Essentials/DocumentsIndexContratoTest.php`

**Como** owner de documento
**Quero** registrar `DocumentShare` linkando documento a usuários
**Para** controlar quem pode baixar/visualizar

**Aceite:** Resource `document-share` (edit/update). Owner business == document business_id. Bloqueio implícito de share cross-tenant. ⚠️ Auditoria 2026-12-22 (C2): o `update` do compartilhamento aceita usuário e papel de outro business e não confere o dono; correção aberta no [#13087](https://github.com/wagnerra23/oimpresso.com/pull/13087) (dono) e no lote de isolamento.

### US-ESS-008 · Calendário Reminder

**Implementado em:** `Modules/Essentials/Http/Controllers/ReminderController.php` · `resources/js/Pages/Essentials/Reminders/Index.tsx` · verificado@dae526b (2026-12-22)

**Testado em:** `tests/Feature/Essentials/RemindersIndexContratoTest.php`

**Como** usuário do meu business
**Quero** CRUD em `/essentials/reminder`
**Para** lembrar de tarefas/eventos

**Aceite:** Resource padrão com scope business_id. Teste smoke em `SmokeRoutesEssentialsTest::rota /essentials/reminder (resource) está registrada`.

### US-ESS-009 · Module install/uninstall por business

**Implementado em:** `Modules/Essentials/Http/Controllers/InstallController.php` · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/ScaffoldEssentialsTest.php`

**Como** admin do business
**Quero** ativar/desativar Essentials via `/essentials/install`
**Para** opt-in da capacidade

**Aceite:** Rotas `install`, `install/update`, `install/uninstall` registradas. Teste: `ScaffoldEssentialsTest::módulo Essentials está registrado no nWidart` + `SmokeRoutesEssentialsTest::rota /essentials/install/uninstall está registrada`.

### US-ESS-010 · Isolamento multi-tenant Tier 0 IRREVOGÁVEL ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))

**Implementado em:** `Modules/Essentials/Http/Controllers/ToDoController.php` · `Modules/Essentials/Http/Controllers/EssentialsLeaveController.php` · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/MultiTenantTodoTest.php` · `Modules/Essentials/Tests/Feature/MultiTenantLeaveTest.php`

**Como** plataforma multi-tenant
**Quero** que TODA query em Todo/Leave/Document/Reminder filtre por business_id
**Para** garantir zero vazamento de dados entre clientes (princípio Tier 0)

**Aceite:** Testes Pest no tenant fictício 98 contra o 99 ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md), que substitui a 0101) cobrem list/show/edit/delete/complete. Falha em qualquer cenário cross-tenant = incident. Suite: `MultiTenantTodoTest` + `MultiTenantLeaveTest`.

### US-ESS-011 · Metas de venda por colaborador (tela Inertia)

**Implementado em:** `Modules/Essentials/Http/Controllers/SalesTargetController.php` (`index`, `paginarColaboradores`) · `resources/js/Pages/Essentials/Metas.tsx` (+ `Metas.charter.md`, `Metas.casos.md`) · rota `/hrm/sales-target` em `Modules/Essentials/Routes/web.php` · `Modules/Essentials/Tests/Feature/HrmMetasTest.php` · verificado@16fec05f7d (2026-09-05)

**Como** admin do business
**Quero** ver numa tela só quem tem meta de venda cadastrada e qual faixa paga qual comissão, e editar essas faixas
**Para** não precisar abrir um colaborador por vez no modal (a tela Blade mostrava só nome + botão)

**Regras:**

- A tela **não calcula** comissão. As faixas são exibidas como estão em `essentials_user_sales_targets`; ao salvar, voltam como texto pt-BR de 2 casas (`formatDecimalPtBR`) — a mesma forma do `@num_format` do Blade. `Util::num_uf` e `SalesTargetFaixaValidator` seguem sendo os únicos a interpretar e validar.
- A **apuração do realizado** (vendido no mês, faixa atingida, comissão em dinheiro) fica **fora** desta US: o produtor é `DashboardController::getUserSalesTargets`, admin-only e DataTables. É caminho de valor e exige US própria com a dupla prova da regra mestre.
- O ramo `request()->ajax()` do `index` permanece enquanto `sales_targets/index.blade.php` existir (sai na HRM-O8).

**Testado em:** `Modules/Essentials/Tests/Feature/HrmMetasTest.php`

**DoD:** os 7 UCs de `Metas.casos.md` verdes na lane `essentials-pest` (MySQL real, tenant 98) — render Inertia com as props, faixas exibidas como estão no banco, colaborador sem faixa como ausência (não zero fabricado), busca server-side sem vazar outro tenant, equivalência **medida** entre texto pt-BR e número cru na gravação, leitura do `num_uf` com controle negativo que pode ficar vermelho, e o ramo DataTables da Blade legada preservado. Nenhum valor gravado muda: `saveSalesTarget`, `montarFaixas`, `SalesTargetFaixaValidator` e `num_uf` ficam intactos.

### US-ESS-012 · Mural de mensagens internas por localidade

**Implementado em:** `Modules/Essentials/Http/Controllers/EssentialsMessageController.php` (`index`, `store`, `getNewMessages`) · `resources/js/Pages/Essentials/Messages/Index.tsx` (+ `Index.charter.md`) · rota `messages` em `Modules/Essentials/Routes/web.php` · smoke em `Modules/Essentials/Tests/Feature/SmokeRoutesEssentialsTest.php`

**Como** colaborador com `essentials.view_message`
**Quero** ler o mural do negocio e recortar por localidade
**Para** achar o recado da MINHA loja sem rolar o mural inteiro

**Regras:**

- O mural chega INTEIRO (nao e paginado) e o polling repoe a lista completa — por isso o recorte por localidade e client-side. Ida ao banco aqui seria custo sem ganho.
- Sao DOIS seletores de localidade com propositos opostos, e isso e proposital: o do cabecalho RECORTA o que se le; o do compositor define a localidade da mensagem a ENVIAR. Mexer num nao pode mexer no outro.
- Quem nao tem `essentials.view_message` ve o bloqueio com o motivo escrito, nunca a tela vazia sem explicacao.

**Fora desta US:** marcar mensagem como lida (individual ou em lote). Exige modelo de LEITURA POR DESTINATARIO, que `essentials_messages` nao tem — e enquanto nao tiver, contador de nao-lidas e legenda de "nova" sao decoracao. Escopo novo, decisao de [W].

**Testado em:** `Modules/Essentials/Tests/Feature/MessagesIndexTest.php`

**DoD:** a tela responde 200 com o component Inertia (`EssentialsBladeT1InertiaSmokeTest`), o recorte por localidade nao altera o que e enviado, e o vazio distingue "nao ha mensagens" de "nenhuma nesta localidade".

### US-ESS-013 · Base de conhecimento interna com busca

**Implementado em:** `Modules/Essentials/Http/Controllers/KnowledgeBaseController.php` (`index`) · `resources/js/Pages/Essentials/Knowledge/Index.tsx` (+ `Index.charter.md`) · resource `knowledge-base` em `Modules/Essentials/Routes/web.php` · `Modules/Essentials/Tests/Feature/KnowledgeIndexTest.php`

**Testado em:** `Modules/Essentials/Tests/Feature/KnowledgeIndexTest.php`

**Como** colaborador do business
**Quero** achar um artigo pelo que ele DIZ, nao pelo lugar onde ele esta
**Para** nao precisar abrir livro por livro procurando o procedimento

**Regras:**

- A arvore inteira (livro -> secao -> artigo) chega no payload, entao a busca e client-side. Ida ao banco aqui seria custo sem ganho.
- O conteudo e HTML: a busca tira as tags antes de comparar, senao buscar "li" casaria com todo `<li>` do texto.
- Com termo ativo as secoes abrem sozinhas — busca cujo resultado fica escondido atras de um collapse nao serve pra nada.
- A guarda do controller (`authorizeAccess`) e de ACESSO AO MODULO (`essentials_module` no pacote), nao por acao. Nao existe permissao `gerir_kb` neste modulo — quem entra na tela edita.

**Fora desta US:** leitura do artigo INLINE na propria tela. O protótipo desenha árvore lateral + painel de leitura; o vivo navega pra `/essentials/knowledge-base/{id}`, que e OUTRA tela com ancora propria. Fundir as duas e decisao de [W].

**DoD:** a tela responde 200 com o component Inertia e a arvore aninhada (livro -> secao -> artigo) chega inteira no payload — que e a pre-condicao da busca client-side.

---

### US-ESS-014 · Configurações do módulo por business (admin)

**Implementado em:** `Modules/Essentials/Http/Controllers/EssentialsSettingsController.php` (`edit`, `update`) · `resources/js/Pages/Essentials/Settings/Index.tsx` (+ `Index.charter.md`) · `Modules/Essentials/Routes/web.php`

**Testado em:** `Modules/Essentials/Tests/Feature/HrmPresencaCedeAoPontoTest.php` (UC-HRM-PRES-05)

**Como** administrador do business
**Quero** definir os prefixos de referência (tarefas, folha, afastamentos), as instruções de afastamento e se a meta de vendas é apurada sem impostos
**Para** que os documentos e o cálculo do módulo sigam a regra do meu negócio

**Regras:**

- Grava em `business.essentials_settings` (JSON) do próprio business, e só o admin vê e edita.
- Desde 2026-09-24 ([ADR 0014](../../decisions/0014-essentials-pontowr2-integracao.md) emenda) **não** configura tolerância de marcação nem exigência de localização: as 5 chaves de presença foram aposentadas, porque a jornada é do Ponto e lá a lei já fixa as duas coisas. Um save desta tela não grava mais essas chaves.

**DoD:** o save grava as chaves vivas e não grava as aposentadas, e a tela não as entrega no payload.

---

### US-ESS-015 · Folha CLT: modelo de verba (rubrica, vigência, competência, item)

**Implementado em:** `Modules/Essentials/Database/Migrations/2026_10_27_100000_create_essentials_folha_modelo_verba_tables.php` · `Modules/Essentials/Entities/FolhaRubrica.php` · `Modules/Essentials/Entities/FolhaRubricaVigencia.php` · `Modules/Essentials/Entities/FolhaCompetencia.php` · `Modules/Essentials/Entities/FolhaItem.php`

**Testado em:** `Modules/Essentials/Tests/Feature/FolhaModeloVerbaContratoTest.php` (UC-FOLHA-VERBA-01 a 07)

**Como** responsável pela folha do business
**Quero** que cada verba diga em que incide (INSS, IRRF, FGTS) e em que competência foi apurada
**Para** que o motor de cálculo, quando vier, consiga montar as bases e reprocessar retroativos

**Regras** (passo 3 do §9 da [ADR-mãe da folha](../../decisions/proposals/2026-09-05-folha-com-encargos-modelo-e-fronteira.md), §2.7):

- As três incidências são booleanos independentes por vigência `AAAA-MM`, nunca um enum (§2.2).
- A incidência é resolvida pela competência pedida (§2.3). O item a lê pela competência de **apuração**, não pela de pagamento (§2.5).
- O item tem proveniência obrigatória (ponto, manual ou motor) e não aceita rubrica de outra empresa (Tier 0).
- Só o contrato: nenhum cálculo de valor, nenhuma tela, e nada lê estas tabelas na folha gerencial atual. A flag `essentials.folha_clt.enabled` nasce desligada. A folha não declara ao eSocial (§3).

**DoD:** os 7 casos de contrato passam na lane `essentials-pest`.

### US-ESS-016 · Gestão da empresa: comissão, metas, pessoas, resumo para o contador, lucro por cliente e painel

**Implementado em:** `app/Services/Gestao/FuncoesDaGestao.php` · `app/Services/Gestao/ComissaoDoMes.php` · `app/Services/Gestao/Metas.php` · `app/Services/Gestao/Pessoas.php` · `app/Services/Gestao/FolhaDoContador.php` · `app/Services/Gestao/LucroPorCliente.php` · `app/Services/Gestao/PainelDoDono.php`

**Testado em:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` · `tests/Feature/GestaoPessoas/MetasTest.php` · `tests/Feature/GestaoPessoas/PessoasTest.php` · `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` · `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` · `tests/Feature/GestaoPessoas/PainelDoDonoTest.php` · `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` · `tests/gestao-telas.test.tsx`

**Como** dono de empresa com equipe
**Quero** ver comissão, metas, pessoas, horas e lucro por cliente no mesmo lugar
**Para** fechar o mês sem planilha e saber o que espera uma decisão minha

**Regras:**

- Cada função nasce desligada e a empresa liga em `/gestao/funcoes`; desligada, a tela não abre e nada é calculado.
- Quem vê o quê segue a permissão: a própria pessoa, o responsável do setor e quem administra.
- Comissão, folha e metas de mês fechado não mudam sozinhas; a diferença entra no primeiro mês aberto.
- Pedido sobreposto, aprovação do próprio pedido e segunda folha do mês só são recusados na empresa que liga cada regra em `/hrm/settings`; a folha nova também só deixa de listar quem saiu com a regra ligada.
- O a receber e o a pagar do painel leem também o que foi recebido, pago ou lançado direto no Financeiro.

**DoD:** os casos dos `*.casos.md` em `resources/js/Pages/Gestao/` passam na lane `essentials-pest`.

---

### US-ESS-023 · Folha gerencial com contracheque recalculado no servidor (Blade)

**Implementado em:** _parcial_ · `Modules/Essentials/Http/Controllers/PayrollController.php` · `Modules/Essentials/Services/PayrollTotalCalculator.php` · verificado@dae526b (2026-12-22) — tela em Blade (views `payroll` do módulo), sem Inertia; cálculo CLT bloqueado até o motor (ADR-mãe da folha)

**Testado em:** `tests/Feature/Calculo/CalculoValorPayrollTest.php`

**Como** responsável pela folha do business
**Quero** gerar o grupo de folha do mês, ver o contracheque de cada colaborador e registrar o pagamento
**Para** controlar a folha gerencial enquanto o cálculo CLT não existe

**Regras:**

- O total do contracheque é somado no servidor pelo `PayrollTotalCalculator` (desde 2026-09-05); o valor que vem do navegador não é usado.
- Não calcula INSS, IRRF nem FGTS: isso é do motor CLT ([ADR-mãe da folha](../../decisions/proposals/2026-09-05-folha-com-encargos-modelo-e-fronteira.md)). Não declara ao eSocial.
- Não cria título no Financeiro: não há ponte da folha com `fin_titulos` hoje.

**DoD:** os casos-verdade do contracheque batem com o esperado escrito à mão e com a recomputação independente, centavo a centavo.

### US-ESS-017 · Vales e descontos do colaborador

**Implementado em:** _pendente_ — o `EssentialsAllowanceAndDeductionController` (Blade, resource `allowance-deduction`) existe desde o UltimatePOS, mas não tem teste nem tela Inertia; a US fica pendente até ter os dois

**Como** responsável pela folha
**Quero** cadastrar vale ou desconto fixo ou percentual para um colaborador
**Para** que entre no contracheque gerencial

**DoD:** teste de contrato do cadastro no tenant 98, com o vizinho 99 sem ver nem alterar.

### US-ESS-018 · Feriados da empresa e da loja

**Implementado em:** `Modules/Essentials/Http/Controllers/EssentialsHolidayController.php` · `resources/js/Pages/Essentials/Holidays/Index.tsx` · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/HolidaysIndexContratoTest.php`

**Como** admin do business
**Quero** cadastrar feriados da empresa inteira ou de uma loja
**Para** que o Ponto e o prazo da Produção não contem esses dias como úteis

**Regras:** todos veem, só admin grava; quem não tem todas as lojas vê as suas e os feriados sem loja. ⚠️ Auditoria 2026-12-22 (A2): `location_id` aceita loja de outro business; correção é do lote de isolamento.

**DoD:** UC-EHOL-01..05 de `Holidays/Index.casos.md` verdes.

### US-ESS-019 · Painel do RH

**Implementado em:** `Modules/Essentials/Http/Controllers/DashboardController.php` (`hrmDashboard`) · `resources/js/Pages/Essentials/Painel.tsx` · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/HrmPainelTest.php`

**Como** gestor do business
**Quero** ver numa tela as licenças aprovadas, os próximos feriados e a equipe por setor
**Para** saber quem está fora sem abrir cada lista

**Regras:** só leitura; não mostra presença (é do Ponto) nem folha.

**DoD:** UC-PAINEL-00..03 de `Painel.casos.md` verdes.

### US-ESS-020 · Tipos de licença com limite e "conta como férias"

**Implementado em:** `Modules/Essentials/Http/Controllers/EssentialsLeaveTypeController.php` · `resources/js/Pages/Essentials/Tipos.tsx` · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Essentials/Tests/Feature/HrmTiposIndexTest.php`

**Como** admin do business
**Quero** cadastrar tipos de licença com limite por período e marcar os que contam como férias CLT
**Para** que o pedido de licença respeite o limite e o Ponto desconte férias certo (US-PONTO-018)

**Regras:** limite nulo continua nulo (não vira zero); o limite é aplicado pelo `LeaveBalanceService` no pedido e na aprovação (US-ESS-005/006); tipo em uso não é apagado.

**DoD:** UC-TIPOS-01..04 de `Tipos.casos.md` verdes.

### US-ESS-021 · Calendário da empresa para outros módulos

**Implementado em:** `Modules/Essentials/Services/CalendarioDaEmpresaService.php` (`diasNaoUteis`, `expediente`) · verificado@dae526b (2026-12-22)

**Testado em:** `Modules/Producao/Tests/Feature/ProducaoTurnoCalendarioContratoTest.php`

**Como** módulo que conta dias úteis (Produção, US-PCP-028)
**Quero** pedir ao RH os dias não úteis de uma empresa e loja e o expediente do turno fixo
**Para** calcular prazo sem ler as tabelas do RH direto

**Regras:** implementa `App\Contracts\Rh\CalendarioDaEmpresa`; sempre filtrado pelo business pedido; feriado da loja e da empresa seguem a mesma regra do Ponto.

**DoD:** o contrato de turno e calendário da Produção passa no tenant 98 sem trazer feriado do 99.

### US-ESS-022 · Tarefa nova pela conversa da Jana

**Implementado em:** `app/Http/Controllers/Api/App/TarefasController.php` (`criar`) · `Modules/Essentials/Services/TodoService.php` (`criar`) · verificado@dae526b (2026-12-22)

**Testado em:** `tests/Feature/Essentials/AppTarefaNovaApiContratoTest.php`

**Como** usuário conversando com a Jana
**Quero** que a Jana proponha a tarefa e eu confirme antes de gravar
**Para** criar tarefa sem abrir a tela ([ADR 0440](../../decisions/0440-jana-propoe-acao-usuario-confirma.md))

**Regras:** o sistema grava, não a Jana; responsável de outra empresa volta 422 e nada é gravado; sem permissão de atribuir, a tarefa fica com quem criou.

**DoD:** os casos de `AppTarefaNovaApiContratoTest` verdes, incluindo o Tier 0 com controle positivo.

---

### US-ESS-024 · Tarefa ligada a uma Ordem de Serviço

**Implementado em:** `Modules/Essentials/Http/Requests/Concerns/ValidaOsDaTarefa.php` · `Modules/Producao/Services/OrdemDaTarefaService.php` · `resources/js/Pages/Essentials/_components/OsDaTarefa.tsx`

**Testado em:** `Modules/Essentials/Tests/Feature/TarefaLigadaAOsTest.php`

**Como** quem coordena ou executa o trabalho
**Quero** dizer de qual OS é a tarefa
**Para** ver juntas as tarefas de um mesmo trabalho (decisão [W] 2026-12-31)

**Regras:**
- A OS pode ser da Oficina, da Assistência técnica, da Comunicação Visual ou da Produção: a tarefa guarda `os_tipo` + `os_id`, sem FK. Tarefa sem OS continua valendo.
- Só liga a OS da mesma empresa e que a pessoa pode ver, pelo mesmo gate da lista geral de Ordens de Serviço. O valor da OS não sai pela tarefa.
- O Essentials não lê tabela de OS: pergunta ao contrato `App\Contracts\Producao\OrdemDaTarefa`.
- OS apagada não apaga a tarefa.

**Fora desta US:** mostrar as tarefas na ficha da OS e as abas Tarefas e Pessoas da Produção.

**DoD:** os casos de `TarefaLigadaAOsTest` verdes, com o Tier 0 e o controle positivo.

---

## Cobertura de testes Pest (2026-05-16 Wave Massive)

| Arquivo | Casos | Pré-req |
|---|---|---|
| `TodoTest.php` (existente) | 10 | MySQL UltimatePOS + business + admin user |
| `MultiTenantTodoTest.php` | 6 | MySQL UltimatePOS — pula em SQLite |
| `MultiTenantLeaveTest.php` | 5 | MySQL UltimatePOS — pula em SQLite |
| `SmokeRoutesEssentialsTest.php` | 11 | Sem banco — só Route container |
| `ScaffoldEssentialsTest.php` | 6 | Sem banco — Module::find + autoload |

**Total:** 38 casos cobrindo R-ESSE-001..007 + US-ESS-001..010 (retrato de 2026-05-16; o mapa atual de teste por US está nas linhas `**Testado em:**`).
