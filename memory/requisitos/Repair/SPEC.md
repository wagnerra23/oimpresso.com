---
id: requisitos-repair-spec
module: Repair
owner: wagner
version: "1.0"
last_updated: "2026-12-22"
---

# Especificação funcional

## 3. User stories

> Convenção do ID: `US-REPA-NNN`
> Campo `implementado_em` linka com a Page React que atende a story.

> `US-REPA-001` era o placeholder do scaffold, nunca escrito. Saiu em 2026-12-22; o ID fica
> reservado e não é reusado.

### US-REPA-002 · 3 testes do Wave18 quebram com `base_path()` fora do bootstrap do app

> owner: — · priority: p2 · type: story
> blocked_by: —

**Implementado em:** `Modules/Repair/Tests/Feature/Wave18RepairSaturationTest.php` · verificado@dae526b21d (2026-12-22) — consertado no [#6240](https://github.com/wagnerra23/oimpresso.com/pull/6240) (2026-08-25): a raiz do módulo sai de `dirname(__DIR__, 2)`, sem `base_path()`.

**Testado em:** `Modules/Repair/Tests/Feature/Wave18RepairSaturationTest.php` (declara `@covers-us US-REPA-002`), no job `Pest Repair` da `modules-pest.yml`. Medido em 2026-12-22 no [run 51067802212](https://github.com/wagnerra23/oimpresso.com/actions/runs/51067802212): os 6 testes do arquivo passam, entre eles os 3 que falhavam. Medição do CI, não do CT 100.

Achado da sessão 2026-08-05, ao diagnosticar a falha `Pest Repair` no [PR #5327](https://github.com/wagnerra23/oimpresso.com/pull/5327) — que **não tocou** `Modules/Repair/` (zero diff, medido).

**Sintoma:** 3 testes de `Modules/Repair/Tests/Feature/Wave18RepairSaturationTest.php` falham com `Call to undefined method Illuminate\Container\Container::basePath()`, em `vendor/laravel/framework/.../Foundation/helpers.php:206` (`base_path()` → `app()->basePath()`). Linhas do teste: **19** e **47**.

Afetados: `D2 Code Quality FormRequests → StartFsmActionRequest existe e tem rules` · `D7 retention canonica → Config/retention.php declara repair_job_sheets` · `D7 retention canonica → default enabled=false (gate manual ADR 0105)`.

**Hipótese (NÃO medida — exige CT 100):** o `app()` resolvido é o Container puro, sem `basePath()` — o grupo não está associado ao `TestCase` do Laravel (falta `uses(TestCase::class)`, ou o arquivo caiu fora do escopo do `uses()` do `Pest.php`). Os arquivos procurados **existem** (`Config/retention.php` declara `enabled`, `tabelas`, `repair_job_sheets => 1825`), logo não é ausência de arquivo: o helper falha **antes** de checar.

**Por que ninguém viu:** o job vem do `modules-pest.yml`, que é **matrix** — roda Arquivos, ComunicacaoVisual, Fiscal, NfeBrasil, Repair e Vestuario juntos sempre que **qualquer** path da lista muda. O #5327 tocou `Modules/NfeBrasil/Resources/lang/` e acordou a lane do Repair. E `Pest Repair` **não** está no `governance/required-checks-baseline.json` — é advisory, então o vermelho não bloqueia merge e passa despercebido. Mesma família da lápide §5 2026-07-28 em [`proibicoes.md`](../../proibicoes.md): *"defeito em teste que não roda é invisível até a lane ligar"*.

**Recibo:** [run 31040822015](https://github.com/wagnerra23/oimpresso.com/actions/runs/31040822015) — `Tests: 3 failed, 65 skipped, 80 passed (274 assertions)`.

**Definition of Done:**
- [x] Os 3 voltam a verde, com a causa escrita, por conserto e não por `skip` (#6240; verde no CI em 2026-12-22, ver acima).
- [x] Não se aplica: a correção não foi `uses(TestCase::class)`. O arquivo segue sem bootar o Laravel, como o docblock declara.

### US-REPA-003 · Configurar os padrões da folha de OS e o que sai impresso

> owner: — · priority: p2 · type: story
> blocked_by: —
>
> O campo de estado legado foi omitido de propósito: a fonte única de done-ness é o
> `**Implementado em:**` ([ADR 0273](../../decisions/0273-anchor-spec-codigo-formato-canonico-fluxo-novo.md)),
> e a [ADR 0302](../../decisions/0302-fonte-unica-doneness-anchor-aposenta-status-spec.md) o
> aposentou como derivado. Declará-lo aberto ao lado de uma âncora viva é o dual-source que o
> `doneness-lint` morde — e ele mordeu aqui, em 2026-09-05. O estado real está no `_parcial_`
> da âncora, e a lista de pendências está na DoD abaixo.

**Como** admin do negócio
**Quero** definir num lugar só os padrões que toda nova folha de OS assume e o que sai impresso na folha e na etiqueta
**Para** não repetir digitação a cada OS nem depender de quem lembra o padrão da casa

**Implementado em:** _parcial_ · `resources/js/Pages/Repair/Settings/Index.tsx` · `Modules/Repair/Http/Controllers/RepairSettingsController.php` · `Modules/Repair/Tests/Feature/RepairSettingsContratoTest.php` · verificado@a2a5cb4 (2026-09-05) — contrato de gravação provado; falta o smoke 1280px (ambiente) e o cutover da flag, que é decisão [W]

**Testado em:** `Modules/Repair/Tests/Feature/RepairSettingsContratoTest.php` (declara `@covers-us US-REPA-003`) — lane **Verticais · Pest (MySQL)**, allowlist. Veredito medido em 2026-09-05: 6 `pass` (17 assertions) · 2 `skip` (UC-RSET-07/08, por `system.repair_version` ausente no seed).

Escopo derivado do F1 PLAN em [`RUNBOOK-repair-settings.md`](RUNBOOK-repair-settings.md) (Onda 1 do export do Repair, autorizado por [W] em 2026-09-04) — **não inventado aqui**. A US registra o escopo que já foi decidido; o contrato executável vive em [`Index.casos.md`](../../../resources/js/Pages/Repair/Settings/Index.casos.md) (UC-RSET-01..08).

**Recorte:** cobre **2 das 5 abas** do hub Blade legado — `repair_settings_tab` (padrões da folha) e `jobsheet_settings_tab` (impressão/etiqueta). As abas de **Status de OS** e **Modelos de dispositivo** já têm Page própria e viva; esta tela **aponta** para elas em vez de reimplementar. A taxonomia de dispositivos fica para onda própria.

**Contrato que a tela não pode quebrar:** são **dois endpoints com colunas disjuntas** — `store()` grava `business.repair_settings`, `updateJobsheetSettings()` grava `business.repair_jobsheet_settings` — e ambos fazem `$request->only()` + `json_encode()`, isto é, **substituem o JSON inteiro**: chave ausente no POST some do banco. Daí os dois `<form>` separados, cada um enviando o conjunto completo do seu endpoint.

**Definition of Done:**
- [x] Contrato de gravação provado por Pest em MySQL real, tenant 98 — 6 `pass` (17 assertions) na lane `verticais-pest`, medido em 2026-09-05.
- [x] `casos.md` com UC citado por teste e Status derivado do manifesto (gate G-7).
- [ ] Smoke autenticado, dark, 1280px, com screenshot — pendente por ambiente (ver charter §Pendências).
- [ ] Flag `MWART_REPAIR_SETTINGS_INDEX` ligada por [W] após o smoke (F5 CUTOVER).
- [x] Header migrado para o canon `@/Components/PageHeader` (ADR 0189/0190): `resources/js/Pages/Repair/Settings/Index.tsx` importa `@/Components/PageHeader` (#6814, conferido em 2026-12-22).

### US-REPA-004 · Listar e filtrar as ordens de serviço abertas

> owner: — · priority: p3 · type: story
> blocked_by: —
>
> **Registro retroativo, não pedido novo.** A tela existe desde 2026-05-06 (PR #141) e está
> live; o que não existia era a US. Ela nasceu aqui porque o `charter-us-lint` mordeu ao
> tocarmos o charter — o gate é `no-new-lie`, e a dívida era real. O texto abaixo descreve a
> capacidade **medida em 2026-09-05**, não um escopo desejado: nenhuma fonte de negócio foi
> inventada. Se o dono quiser outro recorte, esta US é o lugar de corrigir.

**Como** técnico ou atendente do reparo
**Quero** ver as ordens de serviço numa lista filtrável por local, status e cliente
**Para** achar a OS que preciso atender sem abrir uma a uma

**Implementado em:** _parcial_ · `resources/js/Pages/Repair/JobSheet/Index.tsx` · `Modules/Repair/Http/Controllers/JobSheetController.php` · verificado@dae526b21d (2026-12-22) — a tela renderiza e filtra, tem `Index.casos.md` e teste de contrato (abaixo). Falta só o teto de 200 linhas da busca. Em 2026-09-05 não havia teste nem `casos.md`; os dois vieram depois.

**Testado em:** `Modules/Repair/Tests/Feature/RepairJobSheetIndexContratoTest.php` (declara `@covers-us US-REPA-004`) — lane **Verticais · Pest (MySQL)**, allowlist. 6 UCs: gate 403, flag OFF→Blade, flag ON→Inertia com as 3 props, `datatable_url` apontando ao endpoint compartilhado, ramo `ajax` preservado com a flag ON, e isolamento cross-tenant. **Veredito ainda não medido:** Pest é proibido fora do CT 100 ([proibicoes.md](../../proibicoes.md)), então a primeira execução real é a desta lane — os UCs pulam por ambiente em vez de assertar cego, e um `skipped` aqui é ausência de medição, nunca aprovação (LC-13).

**Contrato que a tela não pode quebrar:** a lista vem do **mesmo** endpoint que serve o Blade legado — `route('job-sheet.index')` sob `request()->ajax()`, no `JobSheetController@index`, que é triple-mode (DataTables JSON · Inertia · Blade). O endpoint devolve colunas com **HTML embutido** (`action`, `status`, `estimated_cost`, via `rawColumns`); a Page lê **apenas campos escalares**. Trocar o motor de dados desta tela **não pode** alterar o ramo `ajax`, sob pena de quebrar o Blade de quem não tem a flag.

**Definition of Done:**
- [x] `resources/js/Pages/Repair/JobSheet/Index.casos.md` com UC citado por teste (o `screen:files` mostra o trio completo em 2026-12-22).
- [x] Pest de contrato na lane MySQL real, tenant 98: `RepairJobSheetIndexContratoTest.php`, com isolamento cross-tenant.
- [ ] Teto de `length: '200'` resolvido: a busca segue fixa em 200 linhas sem paginação (`JobSheet/Index.tsx:108`, conferido em 2026-12-22). Inerte enquanto a tabela está vazia, silencioso quando não estiver.
- [x] Cor do selo de status na tabela: vem de `status_color` (`JobSheet/Index.tsx:273`).
### US-REPA-005 · Manter o catálogo de status e de modelos que as OS usam

> owner: — · priority: p2 · type: story
> blocked_by: —

**Como** admin do negócio
**Quero** cadastrar as etapas por que uma OS passa e os modelos de aparelho que a oficina atende
**Para** que quem abre a OS escolha de uma lista curada, em vez de digitar texto livre a cada vez

**Implementado em:** `resources/js/Pages/Repair/Status/Index.tsx` · `resources/js/Pages/Repair/DeviceModels/Index.tsx` · `resources/js/Pages/Repair/DeviceModels/Create.tsx` · `resources/js/Pages/Repair/DeviceModels/Edit.tsx` · `Modules/Repair/Http/Controllers/RepairStatusController.php` · `Modules/Repair/Http/Controllers/DeviceModelController.php` · verificado@c8b3ad7 (2026-09-05) — as 4 telas já estavam vivas em coexistência opt-in; esta US registra o que existe e o contrato que o defende.

**Testado em:** `Modules/Repair/Tests/Feature/RepairStatusContratoTest.php` e `Modules/Repair/Tests/Feature/DeviceModelsContratoTest.php` — lane **Verticais · Pest (MySQL)**, allowlist. Veredito medido no CT 100 em 2026-09-05, tenant 98: **20 `pass` (79 assertions), 0 `skip`**, estável em 3 rodadas com ordem aleatória diferente.

**Por que esta US nasce agora, e não é escopo novo:** a [US-REPA-003](#us-repa-003--configurar-os-padrões-da-folha-de-os-e-o-que-sai-impresso) recortou de propósito **2 das 5 abas** do hub Blade e registrou que *"as abas de Status de OS e Modelos de dispositivo já têm Page própria e viva; esta tela aponta para elas em vez de reimplementar"*. As 4 telas ficaram, portanto, vivas e **sem US que as declarasse** — o que só apareceu quando o `charter-us-lint` mordeu o charter do Status. Esta US documenta o que já roda; não propõe construção.

**Contrato que as telas não podem quebrar:** as duas portas de entrada são **diferentes**, e isso é contrato, não acaso. O catálogo de modelos exige `superadmin` **ou** a assinatura do `repair_module`; a tela de status exige `superadmin` **ou** (assinatura **e** `repair_status.access`) — e como essa permission não existe na base, na prática só superadmin entra. Quem for uniformizar precisa decidir **qual** dos dois gates é o certo. O contrato executável vive nos quatro `casos.md` ao lado das telas (UC-DMIDX-01..06, UC-DMCRE-01..04, UC-DMEDT-01..04, UC-RSTIDX-01..06).

**Definition of Done:**
- [x] Trio fechado nas 4 telas — charter + `casos.md` + teste citando cada UC (gates G-1/G-2).
- [x] Isolamento multi-tenant provado nas 3 portas (ler, mover, escrever no alheio) em MySQL real, tenant 98.
- [x] Testes na allowlist da lane `verticais-pest` — sem isso nasceriam mudos.
- [ ] Divergência do `store()` vs. risco R1 do [RUNBOOK-device-models](RUNBOOK-device-models.md) resolvida: o método devolve JSON cru, não redirect, e a página Inertia fica parada após salvar (registrado em UC-DMCRE-04). Corrigir o controller **ou** o R1 é decisão [W].
- [ ] `DeviceModelController::index()` sem `return` no caminho flag-off/não-ajax — devolve 200 com corpo vazio (registrado em UC-DMIDX-02). Decisão [W].
- [ ] Smoke autenticado 1280px com screenshot — pendente por ambiente, como na US-REPA-003.

### US-REPA-006 · Indicadores da OS de assistência no Painel

> owner: — · priority: p2 · type: story
> blocked_by: —

**Como** dono ou gerente da oficina
**Quero** ver quanto tempo a OS fica em cada etapa, quais estão paradas com o prazo vencido, quantas voltam em garantia e quanto cada técnico conclui
**Para** achar o gargalo sem montar planilha

**Implementado em:** _parcial_ · `Modules/Repair/Services/IndicadoresOsService.php` · `Modules/Repair/Http/Controllers/DashboardController.php` — os 4 indicadores saem da FSM (`sale_stage_history` + `repair_job_sheets.current_stage_id`, ADR 0143), sem contador paralelo, numa prop `indicadores` adiada (`Inertia::defer`). Falta a tela e o faturamento de serviço.

**Testado em:** `Modules/Repair/Tests/Feature/RepairDashboardIndicadoresContratoTest.php` (UC-RDSH-06..11) — lane **Verticais · Pest (MySQL)**, allowlist.

**Regras que o contrato fixa:**
- Janela fixa de 90 dias. Não é filtro: o charter põe "filtro por período" como Non-Goal.
- `sale_stage_history.transaction_id` guarda o id da OS no processo do Repair e o id da venda nos processos de venda, e esses ids colidem. Toda leitura filtra pelas etapas do processo do Repair **e** junta com `repair_job_sheets` do mesmo `business_id`.
- Taxa de garantia = OS com `garantia_acionada` ÷ OS com `entregue_completo`, as duas na janela. Garantia de OS entregue antes da janela fica fora, senão a taxa passa de 100%.
- Produtividade conta as OS que entraram em `concluido_aguardando_retirada`. Um orçamento rejeitado e devolvido sem conserto não conta.

**Definition of Done:**
- [x] Serviço e prop adiada com teste de contrato no tenant 98, inclusive o isolamento cross-tenant.
- [ ] Painéis na tela, seguindo o protótipo `repair-page.jsx` região `Painel`.
- [ ] Faturamento de serviço. Mexe em valor, então exige dupla prova e antes → depois aprovados pelo [W] (regra mestre, `proibicoes.md`).
- [ ] Smoke 1280px com screenshot.

### US-REPA-007 · Da folha da OS entregue à cobrança do serviço

> owner: — · priority: p2 · type: story
> blocked_by: —
> Origem: pedido [W] de 2026-12-21 (jornada "OS do reparo → cobrança", régua de usabilidade T28).

**Como** quem recebe pelo serviço da assistência técnica
**Quero** ver na folha da OS a cobrança que ela gerou e ir direto ao título
**Para** dar baixa sem procurar o cliente nem digitar o valor de novo

**Implementado em:** `Modules/Financeiro/Services/CobrancaDasVendas.php` · `Modules/Repair/Http/Controllers/JobSheetController.php` · `resources/js/Pages/Repair/_components/CobrancaDaOs.tsx`

**Testado em:** `Modules/Repair/Tests/Feature/JobSheetShowContratoTest.php` (UC-JSS-08, UC-JSS-09) — lane **Verticais · Pest (MySQL)** · `e2e/usabilidade-tarefas/tarefas2-servicos.spec.ts` (T28).

**Definition of Done:**
- [x] A folha mostra a situação da cobrança e o caminho até o título; quem não vê contas a receber não vê número nem valor.
- [x] Outra empresa não abre a OS nem baixa o título.
- [x] A venda da OS soma as peças e baixa o estoque: decisão [W] de 2026-12-21, entregue no [#12936](https://github.com/wagnerra23/oimpresso.com/pull/12936) (`Modules/Repair/Services/VendaDaOs.php`).
- [x] Concluir uma OS não conclui outra, e OS concluída ou com venda valendo não muda as peças: `Modules/Repair/Tests/Feature/RepairErrosPecasStatusContratoTest.php` (UC-JSP-13, UC-JSP-14).
- [ ] O que fazer com OS sem valor: hoje gera título zerado (regra de valor, [W]).
- [ ] Gatilho da venda (decisão W1, [W]): o código cria a venda quando o **status legado** (`status_id`) vira concluído (`Modules/Repair/Observers/JobSheetObserver.php`); a ADR 0192 descreve o gatilho pela **etapa FSM** (`current_stage_id`). Hoje, avançar a OS até o fim pelo painel FSM não gera venda. Fica registrado como está até o [W] escolher.

## 4. Regras de negócio (Gherkin)

> Formato: `Dado ... Quando ... Então ...`. Cada regra deve ser
> **testável** — idealmente tem 1 teste Feature que a valida.

### R-REPA-001 · Isolamento multi-tenant por business_id

```gherkin
Dado que um usuário pertence ao business A
Quando ele acessa qualquer recurso do módulo Repair
Então só vê registros com `business_id = A`
```

**Implementação:** Controllers fazem `where('business_id', session('business.id'))`  
**Testado em:** _lacuna — Modules/Repair/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-REPA-002 · Autorização Spatie `repair.create`

```gherkin
Dado que um usuário **não** tem a permissão `repair.create`
Quando ele tenta acessar a funcionalidade correspondente
Então recebe `403 Unauthorized`
```

**Implementação:** Controllers checam `$user->can('repair.create')`  
**Testado em:** _lacuna — Modules/Repair/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-REPA-003 · Autorização Spatie `repair.update`

```gherkin
Dado que um usuário **não** tem a permissão `repair.update`
Quando ele tenta acessar a funcionalidade correspondente
Então recebe `403 Unauthorized`
```

**Implementação:** Controllers checam `$user->can('repair.update')`  
**Testado em:** _lacuna — Modules/Repair/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-REPA-004 · Autorização Spatie `repair.view`

```gherkin
Dado que um usuário **não** tem a permissão `repair.view`
Quando ele tenta acessar a funcionalidade correspondente
Então recebe `403 Unauthorized`
```

**Implementação:** Controllers checam `$user->can('repair.view')`  
**Testado em:** _lacuna — Modules/Repair/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-REPA-005 · Autorização Spatie `repair.view_own`

```gherkin
Dado que um usuário **não** tem a permissão `repair.view_own`
Quando ele tenta acessar a funcionalidade correspondente
Então recebe `403 Unauthorized`
```

**Implementação:** Controllers checam `$user->can('repair.view_own')`  
**Testado em:** _lacuna — Modules/Repair/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-REPA-006 · Autorização Spatie `repair.delete`

```gherkin
Dado que um usuário **não** tem a permissão `repair.delete`
Quando ele tenta acessar a funcionalidade correspondente
Então recebe `403 Unauthorized`
```

**Implementação:** Controllers checam `$user->can('repair.delete')`  
**Testado em:** _lacuna — Modules/Repair/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-REPA-007 · Autorização Spatie `repair_status.update`

```gherkin
Dado que um usuário **não** tem a permissão `repair_status.update`
Quando ele tenta acessar a funcionalidade correspondente
Então recebe `403 Unauthorized`
```

**Implementação:** Controllers checam `$user->can('repair_status.update')`  
**Testado em:** _lacuna — Modules/Repair/Tests/Feature/PermissionsTest não existe (stub pendente; reconciliação 2026-07-01, cobertura a criar)_

### R-REPA-008 · Throttle do endpoint público `/repair-status` (obsoleta desde 2026-10-27)

> Regra **obsoleta**. O portal antigo (tela Blade + `POST /post-repair-status`) saiu no cutover
> MWART de 2026-10-27. Hoje `GET /repair-status` só redireciona para `/consulta-os`
> (`CustomerRepairStatusController::index`), ou responde 404 se o ConsultaOs não estiver ligado.
> O `throttle:30,1` continua no grupo da rota em `Modules/Repair/Routes/web.php`, mas protege
> só o redirecionamento.

A consulta pública de OS mora no módulo ConsultaOs, que aplica `throttle:30,1` nas rotas de
busca (`Modules/ConsultaOs/Routes/`). A regra de abuso, e o teste dela, pertencem àquele módulo.
Conferido em 2026-12-22.

---

## 5. Notas técnicas Wave 3 v3 booster (2026-05-16)

### D6.a · Inertia::defer já adotado em JobSheetController

Auditoria confirma `JobSheetController` já usa `Inertia::defer()` em props pesadas — refactor adicional desnecessário:

| Action | Linha | Defer aplicado em |
|---|---|---|
| `create()` | 376 | `options` (statuses + devices + brands + technicians + customers + groups) |
| `show()` | 550-552 | `parts`, `activities`, `anexos` |
| `edit()` | 706 | `options` (via `buildJobSheetEditOptions`) |

Pattern alinhado com skill `inertia-defer-default` (Tier B) e [RUNBOOK-inertia-defer-pattern.md](../_DesignSystem/RUNBOOK-inertia-defer-pattern.md). Confirmado por Wave L L2 + auditoria Wave 3.

### D7.a · PiiRedactor herdado (sem código próprio)

Repair NÃO duplica `PiiRedactor` — herda do core (`App\Services\PiiRedactor`). Detalhe em [PII-LGPD.md §2](PII-LGPD.md).

### D7.b · LogsActivity trait em JobSheet

[Entities/JobSheet.php](../../../Modules/Repair/Entities/JobSheet.php) recebeu trait `LogsActivity` Spatie + método `getActivitylogOptions()` listando 8 campos críticos (`status_id`, `service_staff`, `device_id`, `brand_id`, `device_model_id`, `defects`, `completed_on`, `current_stage_id`), com `logOnlyDirty()` + `dontSubmitEmptyLogs()` + `useLogName('repair_job_sheet')`.

Complementa, NÃO substitui, `sale_stage_history` FSM ([ADR 0143](../../decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md)).

### D9.a · OTel herdado

Repair NÃO emite traces/metrics próprios. Herda OTel auto-instrumentação + logs estruturados + health checks do core. Detalhe completo em [OBSERVABILITY.md §"Herança Core"](OBSERVABILITY.md).
