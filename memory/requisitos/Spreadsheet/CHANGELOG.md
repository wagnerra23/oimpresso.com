# CHANGELOG — Modules/Spreadsheet

Mudanças observáveis. Append-only por release/wave. Desde a D1 [W] 2026-10-07 o módulo saiu do "bug-fix only": lista e editor em React, sem Blade desde 2026-12-17.

- 2026-12-29 — Link público (US-SHEET-003) e planilha embutida (US-SHEET-005) saem do plano (decisão [W] 2026-12-29). Nada muda no código.
- 2026-12-29 — Duas pessoas na mesma planilha (decisão [W] 2026-12-29): `update` recebe `versao`, trava a linha e recusa a gravação de quem abriu a versão antiga; falha do servidor volta como erro, não como "salva". UC-PLED-23 e 24.
- 2026-12-29 — Lista: botão "Renomear" na pasta e destino "Sem pasta" no "Mover"; o erro da rota aparece no diálogo e o segundo clique não manda outro pedido. Em `addFolder`, renomear passa pelo Model em vez de `update()` em massa, então fica no `activity_log` (`category`). Testes UC-PLAN-24/25.

- 2026-12-29 — Histórico sem conteúdo (decisão [W] 2026-12-29): `Spreadsheet` registra com `logAll()->logExcept(['sheet_data'])->logOnlyDirty()`, sem `dontSubmitEmptyLogs`, e marca `conteudo_alterado` na edição; `SpreadsheetShare` grava no registro o `business_id` da planilha dona. `update`, `destroy`, `moveToFolder` e as remoções de compartilhamento passam pelo Model em vez de `update()`/`delete()` em massa, então editar, mover, excluir e tirar compartilhamento passam a deixar registro. A exclusão apaga os compartilhamentos um a um antes da planilha; a cascata do banco fica como rede. Filtros, permissões, transações e respostas iguais. Registros antigos não mudam. Teste `SpreadsheetHistoricoTest` (UC-PLED-16..21, UC-PLAN-22/23).

- 2026-12-23 — Usuário com vários papéis vê e abre o que foi compartilhado com qualquer um deles (antes só o primeiro papel contava). Teste UC-PLAN-21.
- 2026-12-23 — Global scope (ADR 0093): `Spreadsheet` ganha `HasBusinessScope`; `SpreadsheetShare` (sem `business_id`) ganha `BelongsToBusinessViaParent` pela relação `spreadsheet`, sem migration. Consumidores conferidos: `SpreadsheetController`, `SpreadsheetService`, `DataController` (notificação e `getSharedSpreadsheetForGivenData` do Essentials). Teste UC-PLAN-20.
- 2026-12-23 — Requests: `sheet_data` com limite de 1 MiB no `store` e no `update` (string ou array); `store` passa a usar `StoreSpreadsheetRequest`; `ShareSpreadsheetRequest` alinhado aos campos da tela (`sheet_id`, `share.user/role/todo`, até 100 por tipo) e usado; `exists` de pasta e de planilha escopados ao negócio. Teste UC-PLED-11, UC-PLAN-19.
- 2026-12-23 — `show`, `update` e `destroy` passam a exigir o módulo no pacote (antes só a permissão); o `edit()` morto, que apontava para Blade inexistente e não tinha rota, saiu. Teste UC-PLED-09/10.
- 2026-12-23 — Pastas: `add-folder` e `move-to-folder` passam a exigir pacote com o módulo e `create.spreadsheet`; a pasta (no mover, no renomear e no `folder_id` da planilha nova) tem que ser deste negócio e do tipo planilha; mover para `0` é "Sem pasta"; só quem criou move. Teste `SpreadsheetSegurancaTest` (UC-PLAN-13..18, UC-PLED-08).
- 2026-12-22 — `update`/`destroy`/`postShareSpreadsheet` passam a capturar `\Throwable` e sempre dar `DB::rollBack()`: o `catch (Exception)` sem `use` nunca pegava nada e deixava transação aberta (erro 1205 na lane `spreadsheet-pest`).

- 2026-12-29 — Documentação alinhada ao código: SPEC sai de `arquivado` e ganha as US-SHEET-006 a 011; SDD de ponta a ponta criado; BRIEFING, SCOPE e RUNBOOKs sem as afirmações da época da Blade.

## Wave 28 — 2026-05-17 (polish 74-88 → ≥92 +4pp · D9+D2+D3)

### D9 +1 span `spreadsheet.share_with_user` (7º span SpreadsheetService)
- `SpreadsheetService::shareWithUser(int $spreadsheetId, int $sharedUserId, int $bizId): ?SpreadsheetShare` — novo método público com span dedicado. Canaliza criação de share por Service (antes inline no Controller), ganhando observabilidade + defesa em profundidade multi-tenant.
- **Multi-tenant Tier 0 ({@see ADR 0093}):** pre-check `Spreadsheet::where('business_id', $bizId)->where('id', ...)->exists()` ANTES de criar share — bloqueia cross-tenant leak acima do unique key + FK.
- **Idempotente**: `SpreadsheetShare::updateOrCreate` keyed por (spreadsheet, user) — re-chamar é no-op.
- **Fail-secure**: retorno `null` quando cross-tenant bloqueado + Log::warning estruturado.

### D2 +3 Pest Wave 28
- `Tests/Feature/Wave28SpreadsheetSaturationTest.php` (~7 cenários):
  - D9 W28 método novo + 7º span cumulativo + bizId Tier 0 obrigatório
  - D2 W28 retorno nullable fail-secure + idempotente + cross-tenant MySQL biz=1 vs biz=99 (skip SQLite ADR 0101)
  - D3 W28 CHANGELOG entry (este)

### D3 W28 doc
- CHANGELOG (este entry); BRIEFING.md atualizado próxima sessão (out-of-scope deste agent).

### Preservado
- D1 W26 Entities LogsActivity Spatie (`logAll + logOnlyDirty + dontSubmitEmptyLogs`) + table custom canon
- D4 W26 6 métodos públicos canon (create/update/delete/resolveNotifyableUsers/listForUser/getForUser) com bizId Tier 0 obrigatório no CRUD
- D7 retention.php 1825d (janela fiscal Brasil 5y)

### Referências
- ADR 0093 Multi-tenant Tier 0 IRREVOGÁVEL · ADR 0101 Tests biz=1 · ADR 0155 Module Grade v3 D9 saturated +1

## Wave 26 — 2026-05-17 (polish 74 → ≥85 +11pp · D1+D4+D6+D7+D3)

### D1 Entities + cross-tenant guard preservado
- `Tests/Feature/Wave26SpreadsheetSaturationTest.php` (~22 cenários, ~9 MySQL-skipped):
  - Entities (Spreadsheet + SpreadsheetShare) usam `LogsActivity` Spatie + `getActivitylogOptions` canon (`logAll + logOnlyDirty + dontSubmitEmptyLogs`).
  - Table custom canon (`sheet_spreadsheets` + `sheet_spreadsheet_shares`); `sheet_data` cast array; relação `shares()` hasMany via `sheet_spreadsheet_id`; `$guarded = [id]` mass assignment safe.
  - Schema `sheet_spreadsheets.business_id` confirmado existir (ADR 0093 Tier 0); cross-tenant manual via `where('business_id', ...)` no Controller (biz=1 vs biz=99 isolation preservado).

### D4 Service contract preservado
- 6 métodos canon (`createSpreadsheet`, `updateSpreadsheet`, `deleteSpreadsheet`, `resolveNotifyableUsers`, `listForUser`, `getForUser`).
- ≥6 chamadas `OtelHelper::spanBiz` (1 por método público crítico).
- `bizId` Tier 0 obrigatório nos 3 métodos write (CRUD); `listForUser` retorna LengthAwarePaginator; `getForUser` fail-secure nullable retorno.

### D6 SpreadsheetController DI canon
- Confirmado: injeta `SpreadsheetService` via DI; ACL canon (`superadmin || hasThePermissionInSubscription + access.spreadsheet`).

### D7 LGPD preservado
- `Config/retention.php` declara ≥2 entities canon (`sheet_spreadsheets` 1825d + `sheet_spreadsheet_shares` 1825d — janela fiscal Brasil 5y).

### D3 docs
- CHANGELOG (este entry) + BRIEFING.md Wave 26.

### Referências
- ADR 0093 Multi-tenant Tier 0 IRREVOGÁVEL · ADR 0101 Tests biz=1 · ADR 0155 Module Grade v3 D4+D7 saturated · ADR 0159 Wave polish

## Wave 25 — 2026-05-16 (polish D7 LGPD declaração estável)

### Confirmação saturação D7 LGPD (sem alterações de código)
- `Spreadsheet` Model: `LogsActivity` Spatie já presente (`logAll()->logOnlyDirty()->dontSubmitEmptyLogs()`) — Wave 17.
- `SpreadsheetShare` Model: `LogsActivity` Spatie já presente — Wave 17.
- `Config/retention.php` declara 2 entities canônicas (`sheet_spreadsheets` 1825d / `sheet_spreadsheet_shares` 1825d — janela fiscal Brasil 5y).
- Strategy default `anonymize` + PiiRedactor best-effort pass sobre células texto (UGC opaco — limitação técnica documentada).
- **Status D7.b/c/a:** SATURATED — Modulo bucket `functional_horizontal` polish v3 ≥85 confirmado sem regressão.

### Pest local validado
- `Modules/Spreadsheet/Tests/Feature/ObservabilityTest` + `SpreadsheetServiceContractTest` mantém cobertura D9 OTel + Service contract.

### Referências
- ADR 0093 Multi-tenant Tier 0 IRREVOGÁVEL
- ADR 0101 Tests biz=1
- ADR 0155 Module Grade v3 (D7 saturated)
- ADR 0159 Wave 25 polish (level `none` — scaffold sem cliente, saturação serve baseline)

## Wave 18 — 2026-05-16 (governance saturation)

### D4 — Service layer canônica (ADR 0155 D4)
- `SpreadsheetService` ganha 2 métodos:
  - `listForUser(bizId, userId, folderId, perPage)`: extrai critério "minhas + compartilhadas comigo" (antes inlined em Controller)
  - `getForUser(id, bizId, userId)`: 1 ponto de truth pra ACL multi-tenant + share (antes espalhado em controllers)
- Ambos instrumentados `OtelHelper::spanBiz('spreadsheet.list_for_user' | 'spreadsheet.get_for_user')` — zero-cost se otel.enabled=false

### D8 — Observability contract test
- Novo Pest `ObservabilityTest.php`:
  - Verifica `SpreadsheetService` usa `App\Util\OtelHelper` canônico (não SDK OTel direto)
  - Garante 6 métodos público críticos instrumentados (regression detection se método novo for adicionado sem span)
  - Assinatura `bizId`/`userId` obrigatória nos métodos novos D4 (multi-tenant Tier 0 enforcement via reflection)

### Mantido
- `LogsActivity` em `Spreadsheet` + `SpreadsheetShare` (D7 audit trail)
- `Config/retention.php` (Wave 17) — 5 anos default conservador (planilha pode ser evidência operacional/contábil)
- Multi-tenant manual via `where('business_id', ...)` no Controller — Spreadsheet pre-data convenção `HasBusinessScope` global; back-compat preservada
