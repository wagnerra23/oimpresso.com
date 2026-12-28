---
id: requisitos-asset-management-spec
module: AssetManagement
version: "1.0"
last_updated: "2026-12-28"
owner: wagner
status: ativo
anchor_format: "v1"
na_justified:
  D5: "Módulo legacy UltimatePOS de gestão de ativos (impressoras, máquinas, equipamentos). Cross-business interno — sem cliente externo pagante específico reportando dor. ADR 0121 §modular especializado legacy + ADR 0105 §cliente como sinal qualificado: módulo dormente sem sinal qualificado de cliente real ativo."
  D6.c: "Scaffold UltimatePOS v6 legacy — controllers usam DataTables server-side (yajra) com SQL determinístico simples, sem paginate Eloquent complexo nem eager-load com N+1 risk. Volume típico <2k assets/business — perf adequada sem otimização avançada."
  D9.b: "AssetManagement é módulo CRUD síncrono — sem jobs assíncronos Horizon. Operações de allocate/revoke/maintenance são single-shot via Controller. failed_jobs N/A por design."
related_adrs: [0011-alinhamento-padrao-jana, 0093-multi-tenant-isolation-tier-0, 0358-doutrina-de-teste-tenant-98-supersede-0101, 0394-endereco-de-ui-do-patrimonio-pages-patrimonio, 0414-patrimonio-auditoria-deep-link-e-formularios-em-drawer-react, 0105-cliente-como-sinal-guiar-sem-mandar, 0121-oimpresso-modular-especializado-por-vertical, 0153-module-grade-rubrica-v1, 0154-module-grade-v2-na-justificado, 0155-module-grade-v3-sub-dimensoes-gate-ci, 0156-module-grade-v3-errata-otel-helper-na-justified]
---
<!-- schema-allowlist: US ativas sob "## Tabela de US" + backlog sob "## Backlog (feature wish...)"; SPEC legacy UltimatePOS usa heading "## Tabela de US" em vez do canônico "## US ativas". -->

# SPEC — Modules/AssetManagement

> Catálogo append-only de User Stories aprovadas pro módulo de gestão de ativos físicos (notebooks, impressoras, servidores, móveis, veículos). Núcleo herdado UltimatePOS v6 ([ADR 0011](../../decisions/0011-alinhamento-padrao-jana.md)) — preserva schema legacy (`assets`, `asset_transactions`, `asset_warranties`, `asset_maintenances`) com isolamento multi-tenant manual via `where('business_id', ...)` ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)).

## Estado

- ✅ Em produção (legacy UltimatePOS, 7 controllers, 4 Entities)
- 🟡 Sem `BusinessScope` global — isolamento Tier 0 via filtro manual em Controllers e Services (os 4 Models estão em `grandfathered` em `governance/multi-tenant-scope-baseline.json:8-11`)
- ✅ Frontend Inertia/React em `resources/js/Pages/Patrimonio/` (Index, Bens, Alocacoes, Manutencoes, Configuracoes — [ADR 0394](../../decisions/0394-endereco-de-ui-do-patrimonio-pages-patrimonio.md)); formulários de escrita em drawer React ([ADR 0414](../../decisions/0414-patrimonio-auditoria-deep-link-e-formularios-em-drawer-react.md)). Medido em `origin/main` 2026-11-05: os 5 controllers de tela devolvem `Inertia::render` (`AssetController.php:284`, `:911`, `AssetAllocationController.php:167`, `AssetMaitenanceController.php:275`, `AssetSettingsController.php:92`) e nenhum controller chama `view(` (a única ocorrência, `AssetController.php:892`, é docblock). Até esta data esta linha dizia "Frontend Blade only".
- ✅ Depreciação gerencial linear pela vida útil do bem (US-ASSET-009); o prazo padrão por categoria segue aberto (US-ASSET-011)

## Tabela de US

> US append-only em formato heading (anchor SPEC↔código ADR 0273, gramática v1). Owner [W] salvo indicado. Todas em produção legacy UltimatePOS — paths verificados existentes em `origin/main`.

### US-ASSET-001 · Cadastro de ativo (asset registry) `✅ done`

> status: done

`Asset::create` com `business_id` + `asset_code` auto-gerado sequencial per-biz via `setAndGetReferenceCount` quando vazio (sem constraint de unicidade no schema/request).

**Implementado em:** `Modules/AssetManagement/Http/Controllers/AssetController.php` · `AssetController@store` · `Modules/AssetManagement/Entities/Asset.php` · verificado@dad0b11 (2026-07-02)

**Aceite:** cadastrar pelo drawer grava valor e quantidade exatamente como digitados, na empresa de quem cadastra; a listagem só mostra bens da própria empresa. Contrato executável: UC-BENS-01 e UC-BENS-05 em `resources/js/Pages/Patrimonio/Bens.casos.md`.

### US-ASSET-002 · Alocação de ativo a colaborador (`transaction_type=allocate`) `✅ done`

> status: done

Vincula `receiver` (colaborador) + `quantity` reservada via `AssetTransaction` (schema real usa coluna `receiver`, não `user_id`).

**Implementado em:** `Modules/AssetManagement/Http/Controllers/AssetAllocationController.php` · verificado@dad0b11 (2026-07-02)

**Aceite:** alocar grava exatamente a quantidade e a data digitadas; editar só abre alocação da própria empresa. Contrato executável: UC-ALOC-01, UC-ALOC-06 e UC-ALOC-07 em `resources/js/Pages/Patrimonio/Alocacoes.casos.md`.

### US-ASSET-003 · Revogação/devolução de alocação (`transaction_type=revoke`) `✅ done`

> status: done

Restaura quantidade disponível.

**Implementado em:** `Modules/AssetManagement/Http/Controllers/RevokeAllocatedAssetController.php` · verificado@dad0b11 (2026-07-02)

**Aceite:** devolver e excluir devolução pelo drawer, com a alocação e a devolução escopadas na empresa. Contrato executável: UC-ALOC-08 em `resources/js/Pages/Patrimonio/Alocacoes.casos.md`.

### US-ASSET-004 · Log de manutenções `✅ done`

> status: done

`AssetMaintenance` com `status` + `priority` + `details` + `assigned_to` (schema real da migration `2022_03_26_062215_create_asset_maintenances_table.php` — **sem** colunas `maintenance_date`/`completion_date`/`cost`; o texto legado que as citava foi corrigido em 2026-07-02).

**Implementado em:** `Modules/AssetManagement/Http/Controllers/AssetMaitenanceController.php` · `Modules/AssetManagement/Entities/AssetMaintenance.php` · verificado@dad0b11 (2026-07-02)

**Aceite:** a listagem mostra só manutenções da empresa (quem só pode ver as suas vê só as suas); gravar não alcança outra empresa; a tela não mostra custo que o banco não guarda. Contrato executável: UC-MANU-01, UC-MANU-02, UC-MANU-03, UC-MANU-05 e UC-MANU-06 em `resources/js/Pages/Patrimonio/Manutencoes.casos.md`.

### US-ASSET-005 · Garantia/warranty (período + custo adicional) `✅ done`

> status: done

`AssetWarranty` com `start_date`/`end_date` + `additional_cost`/`additional_note`, accessor `is_in_warranty` em `Asset` (schema real da migration warranty — **não há** coluna `supplier`/fornecedor; texto legado corrigido em 2026-07-02).

**Implementado em:** `Modules/AssetManagement/Entities/AssetWarranty.php` · `Modules/AssetManagement/Entities/Asset.php` · `Asset::is_in_warranty` · verificado@dad0b11 (2026-07-02)

**Aceite:** garantia ligada ao bem e escopada pela empresa do bem; editar o bem não apaga nem alcança garantia de outra empresa; excluir o bem leva as garantias. Contrato executável: UC-BENS-06, UC-BENS-08, UC-BENS-09 e UC-BENS-11 em `resources/js/Pages/Patrimonio/Bens.casos.md`.

### US-ASSET-006 · Notificações de manutenção (mail) `✅ done`

> status: done

**Implementado em:** `Modules/AssetManagement/Notifications/AssetAssignedForMaintenance.php` · `Modules/AssetManagement/Notifications/AssetSentForMaintenance.php` · verificado@dad0b11 (2026-07-02)

**Aceite:** desligar o e-mail nas Configurações desliga o envio. Contrato executável: UC-CFG-04 em `resources/js/Pages/Patrimonio/Configuracoes.casos.md`.

### US-ASSET-007 · Settings per-business (prefix, notification) `✅ done`

> status: done

Coluna `asset_settings` em `business` table.

**Implementado em:** `Modules/AssetManagement/Http/Controllers/AssetSettingsController.php` · verificado@dad0b11 (2026-07-02)

**Aceite:** só o administrador configura; os prefixos exibidos são os da própria empresa; salvar grava o mesmo campo `asset_settings`. Contrato executável: UC-CFG-01, UC-CFG-03 e UC-CFG-05 em `resources/js/Pages/Patrimonio/Configuracoes.casos.md`.

### US-ASSET-008 · Multi-tenant isolation test biz=1 vs biz=99 (Tier 0) `✅ done`

> status: done

Owner [Claude] — Wave I-W 2026-05-16.

**Implementado em:** `Modules/AssetManagement/Tests/Feature/MultiTenantIsolationTest.php` · `Modules/AssetManagement/Tests/Feature/CrossTenantAssetTest.php` · verificado@dad0b11 (2026-07-02)

**Aceite:** dado de uma empresa nunca aparece nem é gravado em outra; os testes usam tenant fictício ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)), nunca o cliente piloto.

### US-ASSET-009 · Depreciação gerencial linear pela vida útil do bem — **P2** `✅ done`

> owner: — · priority: p2 · status: done · type: story

Como dono, quero ver quanto cada bem já perdeu de valor e quanto vale hoje, calculado de forma linear pelo prazo da categoria (editável no bem), para saber o valor do meu patrimônio sem esperar o contador.

**Implementado em:** `Modules/AssetManagement/Services/DepreciacaoGerencial.php` · `DepreciacaoGerencial::doPatrimonio` · `Modules/AssetManagement/Http/Controllers/AssetController.php` · `AssetController@dashboard` · verificado@7d99759 (2026-11-05)

**Testado em:** `Modules/AssetManagement/Tests/Feature/DepreciacaoGerencialTest.php`

**Aceite:** dado bens com vida útil em anos e data de compra, o card "Valor residual" do painel mostra a soma linear (valor de compra × meses que faltam ÷ meses totais), rotulada gerencial, e diz quantos bens sem vida útil ficaram fora; bem de outra empresa não entra. Contrato executável: UC-PAT-12 em `resources/js/Pages/Patrimonio/Index.casos.md`.

- **Entregue em 2026-10-26** ([#9881](https://github.com/wagnerra23/oimpresso.com/pull/9881), `2654d9c532`): a vida útil vem do campo do próprio bem (`assets.depreciation`, em anos); a soma é `DepreciacaoGerencial.php:52` e o painel a chama em `AssetController.php:963`. Até 2026-11-05 esta US constava `status: todo` com âncora `_pendente_`.
- **O que NÃO foi entregue:** o prazo padrão por categoria. `DepreciacaoGerencial.php` não lê categoria e as Configurações não têm o campo (`git grep -niE categor` em `DepreciacaoGerencial.php` e `AssetSettingsController.php`: vazio). Essa parte da decisão [W] passou para a US-ASSET-011. O título original desta US era "Depreciação gerencial linear por categoria".

- **Decisão [W] 2026-10-26:** opção A, linear por categoria com prazo padrão editável no bem. Mostrar como valor **GERENCIAL**, rotulado assim, nunca como contábil. Promove o wish US-ASSET-W01 (só a parte linear; SAC e taxa fiscal ficam fora).
- Até esta data o painel devolvia `null` para o valor residual ("depreciação nunca é calculada", RESÍDUO 6 em `AssetController::dashboard`).
- Regra do protótipo do Patrimônio (`prototipo-ui/cowork/Wagner/patrimonio-data.jsx`, `depreciacao()`): meses desde a compra ÷ (prazo em anos × 12), limitado a 100%; residual = valor × quantidade × (1 − fração). Mexe em valor exibido: regra mestre (dupla prova).

### US-ASSET-010 · Manutenção preventiva com próxima data por bem — **P2** `✅ done`

> owner: — · priority: p2 · status: done · type: story

Como responsável pelo patrimônio, quero cadastrar a cada quantos dias um bem precisa de manutenção e ver os que estão vencendo, para não descobrir a falha só quando o bem para.

**Implementado em:** `Modules/AssetManagement/Services/VidaDoBem.php` · `Modules/AssetManagement/Http/Controllers/VidaDoBemController.php` · `resources/js/Pages/Patrimonio/Vida.tsx` · verificado@380732c (2026-12-25)

**Testado em:** `tests/Feature/Estoque/VidaDoBemTest.php`

**Aceite:** dado um bem com plano por dias, horas ou quilômetros, a tela mostra a próxima data ou o que falta de uso, e o vencido aparece primeiro; registrar a manutenção recomeça a contagem; bem de outra empresa ou filial não aparece.

- Desligada por empresa: regra `vida_do_bem`. O plano conta por dias, horas ou quilômetros.

- Origem: lacunas de 2026-10-25 (P2 "depreciação e manutenção preventiva"). Não depende da US-ASSET-009.
- Hoje só existe o registro de manutenção feita (US-ASSET-004) e o aviso por e-mail dela (US-ASSET-006).

### US-ASSET-011 · Prazo padrão de vida útil por categoria — **P2**

> owner: — · priority: p2 · status: todo · type: story

Como dono, quero definir nas Configurações um prazo padrão de vida útil por categoria de bem, que o bem herda quando não tem prazo próprio, para não preencher a vida útil bem a bem.

**Implementado em:** _pendente_

- Origem: a parte "prazo padrão por categoria" da decisão [W] de 2026-10-26 registrada na US-ASSET-009, que foi entregue só com a vida útil do próprio bem.
- Mexe em valor exibido (valor residual do painel): regra mestre — dupla prova e antes→depois no PR.

### US-ASSET-012 · Vida do bem: baixa, mudança de filial, custo de manutenção e conferência pela etiqueta — **P2** `✅ done`

> owner: wagner · priority: p2 · status: done · type: story · origin: revisao-de-qualidade-2026-12-24

Como responsável pelo patrimônio, quero dar baixa no que saiu, mudar o bem de filial, saber quanto ele custa para manter e conferir pela etiqueta quem ainda está no lugar.

**Implementado em:** `Modules/AssetManagement/Services/VidaDoBem.php` · `Modules/AssetManagement/Services/PainelDaVidaDoBem.php` · `Modules/AssetManagement/Http/Controllers/VidaDoBemController.php` · `resources/js/Pages/Patrimonio/Vida.tsx` · verificado@380732c (2026-12-25)

**Testado em:** `tests/Feature/Estoque/VidaDoBemTest.php` · `tests/js/patrimonio-vida.test.tsx`

**Aceite:** a baixa tira a quantidade com motivo, mostra o resultado e pode ser desfeita; a mudança de filial fica no histórico; a conferência pela etiqueta diz o que está e o que falta; com a regra desligada a tela não existe.

**Antes → depois**, com a regra `vida_do_bem` ligada (desligada, nada muda):

| Situação (dados fictícios) | Antes | Depois |
|---|---|---|
| 3 de 10 unidades vendidas | editar a quantidade à mão, sem registro | ficam 7, com motivo, recebido e resultado; dá para desfazer |
| 10 unidades de 120, vida de 10 anos, no 5º ano, 3 baixadas | residual do painel 600 | residual 420 (7 × 60) |

Resultado da baixa = recebido − residual gerencial do dia. Não lança no financeiro.

### US-ASSET-013 · Emprestar bem a contato, com conserto fora do saldo — **P1**

> owner: claude · priority: p1 · status: review · type: story

Como associação, quero emprestar um bem do Patrimônio a quem não é usuário do sistema, com prazo, e não emprestar o que está no conserto.

**Implementado em:** `Modules/AssetManagement/Services/EmprestimosDoPatrimonio.php` · `app/Contracts/Patrimonio/EmprestimoDeBens.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/EmprestimoAoAssociadoContratoTest.php`

**Aceite:** a alocação ganha `receiver_contact_id` e a manutenção ganha `quantidade`. Livres = quantidade − (saiu − voltou) − no conserto, na alocação a usuário, no empréstimo e na baixa. Manutenção sem quantidade não muda o saldo, como antes. Empréstimo a contato não se edita nem se apaga pelas telas do Patrimônio, e o bem emprestado não se exclui.

**Antes → depois:** bem de 10, com 7 fora e 1 no conserto com quantidade: 3 livres antes, 2 depois. Sem quantidade na manutenção: 3 e 3.

A tela de Alocações segue listando só usuários; o empréstimo aparece na ficha do bem como "Associado (empréstimo)", sem nome.

## Backlog (feature wish — sem sinal qualificado ADR 0105)

- ~~🔒 US-ASSET-W01: Depreciação automática linear/SAC (depreciation_rate + book_value)~~ → parte linear ativa como US-ASSET-009 (decisão [W] 2026-10-26)
- ~~🔒 US-ASSET-W02: Transferência entre filiais (transfer between BusinessLocations)~~ → US-ASSET-012
- ~~🔒 US-ASSET-W03: Disposal/baixa contábil com motivo + data~~ → baixa gerencial na US-ASSET-012; a contábil segue fora
- 🔒 US-ASSET-W04: QR code físico no ativo + scan mobile pra check-in/out
- ~~🔒 US-ASSET-W05: Migração Blade → Inertia/React (skill `mwart-process`)~~ → feita: as 5 telas são Inertia em `resources/js/Pages/Patrimonio/` (ADR 0394 e ADR 0414). Em 2026-11-05 restavam arquivos Blade em `Modules/AssetManagement/Resources/views/` que nenhum controller renderiza.

## Schema canônico

- `assets` — `business_id`, `name`, `asset_code`, `quantity`, `unit_price`, `is_allocatable`, `purchase_type`, `location_id` (relação Eloquent → BusinessLocation, sem FK física na migration)
- `asset_transactions` — `business_id`, `asset_id`, `receiver`, `receiver_contact_id`, `quantity`, `transaction_type` (allocate/revoke), `transaction_datetime`
- `asset_warranties` — `asset_id`, `start_date`, `end_date`, `additional_cost`, `additional_note`
- `asset_maintenances` — `business_id`, `asset_id`, `maitenance_id`, `status`, `priority`, `details`, `maintenance_note`, `quantidade`, `created_by`, `assigned_to`

## Refs

- [Modules/AssetManagement/Entities/Asset.php](../../../Modules/AssetManagement/Entities/Asset.php)
- [Modules/AssetManagement/Http/Controllers/](../../../Modules/AssetManagement/Http/Controllers/)
- [ADR 0093 Multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
- [ADR 0358 Doutrina de teste — tenant 98](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) (até 2026-11-05 esta linha apontava para `0101-tests-business-id-1-nunca-cliente.md`, arquivo que não existe; a 0358 supersede a doutrina de teste da antiga 0101)
- [BRIEFING.md](BRIEFING.md)
