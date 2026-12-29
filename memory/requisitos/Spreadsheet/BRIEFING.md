---
id: requisitos-spreadsheet-briefing
module: Spreadsheet
status: parcial
status_nota: "lista e editor em React desde a F5 de 2026-12-17; lote 1 da auditoria (segurança e empresa) no main em 2026-12-29; histórico registra quem e quando, sem o conteúdo"
updated_at: "2026-12-29"
---

# BRIEFING — Modules/Spreadsheet

### 2026-12-29 — pastas: renomear e tirar da pasta pela lista

A lista ganhou "Renomear" em cada pasta e "Sem pasta" entre os destinos do "Mover", como no
protótipo. As rotas já aceitavam os dois; faltava a tela. Renomear exige `create.spreadsheet`, vale
para o negócio inteiro e fica no histórico em nome de quem trocou. Casos UC-PLAN-24 e UC-PLAN-25.

### 2026-12-29 — histórico: quem mudou e quando, sem o conteúdo

Decisão do [W] em 2026-12-29: *"O histórico da planilha registra só quem mudou e quando, sem o
conteúdo?"* → *"Sim, sem conteúdo"*. Desde este PR, o `activity_log` registra criar, editar, mudar de
pasta, excluir, compartilhar e tirar o compartilhamento, cada um com quem fez e quando. `sheet_data`
não entra em nenhum registro, nem o valor antigo. A edição que muda só o conteúdo fica registrada com
`conteudo_alterado = true`; gravar sem mudar nada não cria registro. A exclusão apaga os
compartilhamentos um a um antes da planilha, e cada um deixa o seu registro.

Desfazer pela auditoria tem limite: desfazer uma edição volta nome e pasta, não o conteúdo; exclusão
e compartilhamento não se desfazem. Registros antigos que guardaram o conteúdo ficam como estão.
Testes em `Tests/Feature/SpreadsheetHistoricoTest.php` (UC-PLED-16 a 21, UC-PLAN-22/23).

### 2026-12-29 — lote 1 da auditoria: quem abre, grava e enxerga planilha

Auditoria aprovada pelo [W] em 2026-12-22. O lote 1 entrou no main em cinco PRs, cada um com
teste pela rota nas empresas 98 e 99 em `Tests/Feature/SpreadsheetSegurancaTest.php` (lane
`spreadsheet-pest`):

| Item | PR | O que mudou |
|---|---|---|
| 1.1 pastas | #13362 | criar pasta e mover planilha exigem o módulo no pacote e `create.spreadsheet`; pasta e planilha têm de ser do próprio negócio; mover para 0 é "Sem pasta" |
| 1.2 pacote | #13616 | abrir, gravar e excluir exigem o módulo no pacote, não só a permissão; o `edit()` sem rota saiu |
| 1.3 formulários | #13624 | conteúdo da planilha até 1 MB ao criar e ao gravar; pasta e planilha do formulário só do próprio negócio; compartilhar com até 100 ids por lista |
| 1.4 empresa no model | #13634 | `Spreadsheet` filtra pela empresa da sessão sozinho (`HasBusinessScope`) e `SpreadsheetShare` pela planilha dona; os dois saíram da lista de models sem escopo |
| 1.5 vários papéis | #13649 | quem tem mais de um papel vê o que foi compartilhado com qualquer um deles; antes só o primeiro contava |

Fora de uma requisição (comando, aviso no app mobile) o escopo do model não filtra; quem protege
é o filtro por `business_id` escrito em cada consulta, que continua lá.

O que o `activity_log` grava de `sheet_data` foi decidido depois: nada (entrada acima). Os próximos
lotes da auditoria (testes antigos, SPEC) correm em outras sessões.

**Correção desta porta:** a lista "Capacidades hoje" abaixo citava link público com token UUID,
expiração e embed em iframe. Não existe nada disso no código nem nas rotas (`Routes/web.php`
tem só lista, editor, compartilhar com usuário/papel/tarefa, pastas e instalação; `Routes/api.php`
está vazio desde 2026-12-22). Os itens foram corrigidos lá.

> As entradas abaixo são registros datados. O estado de hoje está em "O que é" e "Capacidades hoje".

### 2026-10-13 — lista em React atrás de flag (thread telas-soltas/04)

D1 [W] 2026-10-07 tirou o módulo do "bug-fix only": Planilhas entra em produção na forma do
protótipo. `/spreadsheet/sheets` ganhou a tela `Spreadsheet/Index` (árvore de pastas, busca,
contagem de compartilhamento) atrás de `useV2SpreadsheetIndex`, **desligada**; a Blade segue
servindo. A consulta da lista agora agrupa os ramos de compartilhamento dentro do `business_id`
(Tier 0). Editor e ações de escrita seguem na Blade. Lane nova `spreadsheet-pest` (MySQL).
Pendências no recibo `prototipo-ui/cowork/Wagner/cowork-inbox/telas-soltas/playbook/_saida-04.md`.

### Refresh 2026-08-01 — capacidades inalteradas desde 2026-05-17

Verificado contra o código (working tree em `origin/main`). Desde a porta anterior (2026-05-17, Wave 26), **2 commits** tocaram `Modules/Spreadsheet/`, ambos sweeps cross-módulo de referência — **zero mudança de capacidade**:

- **[`6229fb42`](https://github.com/wagnerra23/oimpresso.com/commit/6229fb4238d8be30c3f401fb532b54110f164d31)** (2026-07-30) — rename `ProjectMgmt` → `Modules/Forja`: repontou 1 linha do `SCOPE.md` (`not_contains`).
- **[`c9da3549`](https://github.com/wagnerra23/oimpresso.com/commit/c9da3549d55dcd203d84181b1924f3d8927f3b03)** (2026-07-31) — deleção de `Modules/TeamMcp`: repontou 1 linha do `SCOPE.md` (`not_contains` → `Modules/Forja`). Diff no módulo = **+1/−1**.

Seções abaixo (O que é / Capacidades / Gaps / Testes) seguem fiéis ao código. Correção factual da lista de testes: a suíte hoje inclui também `SpreadsheetServiceContractTest.php`, `Wave26SpreadsheetSaturationTest.php`, `Wave27SpreadsheetPolishTest.php` e `Wave28SpreadsheetSaturationTest.php` (verificado via `ls Modules/Spreadsheet/Tests/Feature/`) — todos polish de saturação same-day 2026-05-17, sem capacidade nova.

### Wave 26 polish (2026-05-17) — saturation 74 → ≥85 (+11pp)

- **D1 Entities trait:** test `Tests/Feature/Wave26SpreadsheetSaturationTest.php` (~22 cenários):
  - `Spreadsheet` + `SpreadsheetShare` usam `LogsActivity` Spatie (audit trail D7.b append-only)
  - `getActivitylogOptions` canon: `logAll() + logOnlyDirty() + dontSubmitEmptyLogs()`
  - Table custom canon (`sheet_spreadsheets` + `sheet_spreadsheet_shares`)
  - `sheet_data` cast array; `shares()` hasMany via `sheet_spreadsheet_id`; $guarded = [id]
- **D1 cross-tenant guard preservar** (Wave 18 baseline): `sheet_spreadsheets.business_id` existe (ADR 0093); query `where(business_id)` manual no Controller isola biz=1 vs biz=99
- **D6 Controller:** `SpreadsheetController` existe + injeta `SpreadsheetService` via DI (Wave 18 D4); ACL canon (superadmin || hasPermission)
- **D7 LGPD:** Config/retention.php declara ≥2 entities canon (`sheet_spreadsheets` 1825d + `sheet_spreadsheet_shares` 1825d — janela fiscal Brasil 5y)
- **D4 Service contract preservado:** 6 métodos canon (create/update/delete/resolveNotifyableUsers/listForUser/getForUser); ≥6 spans `OtelHelper::spanBiz`; bizId Tier 0 obrigatório em CRUD; listForUser retorna LengthAwarePaginator; getForUser fail-secure nullable
- **D3 CHANGELOG + BRIEFING (este entry)** Wave 26



## O que é

Planilhas dentro do ERP. A pessoa cria, preenche no navegador (Luckysheet) ou importa um `.xlsx`,
organiza em pastas e compartilha com usuário, função ou tarefa do próprio negócio. Vendido por
assinatura. Fluxo completo em [SDD-spreadsheet-v1.0.md](SDD-spreadsheet-v1.0.md); requisitos em
[SPEC.md](SPEC.md).

**Uso:** em 2026-12-29 a produção não tinha nenhuma planilha nem compartilhamento gravado (contagem
só de leitura).

## Por que existe

Veio do UltimatePOS. O [W] decidiu em 2026-10-07 (D1) colocar as telas em produção na forma do
protótipo, e em 2026-12-22 aprovou a auditoria que fechou segurança, histórico e testes.

## Capacidades hoje

- ✅ CRUD planilhas (`sheet_spreadsheets`), lista e editor em React
- ✅ Compartilhar com usuário, papel ou tarefa do Essentials, dentro do próprio negócio (só quem criou compartilha)
- ✅ Notificação `SpreadsheetShared` ao convidado
- ✅ Organização por pasta (`folder_id` opcional): criar, renomear, mover e tirar da pasta
- ✅ Histórico de quem criou, editou, moveu, excluiu e compartilhou, e quando, sem o conteúdo (desde 2026-12-29)
- ✅ Multi-tenant: filtro por `business_id` em cada consulta e, desde 2026-12-29, global scope nos dois models
- ❌ Link público, expiração e embed em iframe: não existem (correção 2026-12-29)

## Diferencial vs concorrentes

- Vs Google Sheets/Excel Online: **perde em tudo** — Wagner não compete aqui
- Vantagem única: planilha vive dentro do próprio ERP, acesso integrado ao mesmo banco oimpresso (cliente não precisa SSO externo)

## Gaps reconhecidos

- 🟡 Duas pessoas gravando a mesma planilha: vale a última gravação, sem aviso. Quem recebe também edita (decisão do [W] em 2026-12-29); como tratar o conflito segue aberto.
- 🟡 Link público e planilha embutida não existem. Fazer ou tirar do plano é decisão aberta do [W].
- 🟡 Importa `.xlsx`, mas não exporta.
- 🟡 Excluir não tem lixeira, e desfazer pela auditoria não devolve o conteúdo.

## Estado de testes

Todos pela rota, nas empresas 98 e 99, na lane `spreadsheet-pest`. A lista está no próprio workflow. Os
testes de tela ficam em `tests/js/spreadsheet-*`.

## Wave 18 (2026-05-16) — D4 service + D8 observability

- SpreadsheetService: 2 métodos novos `listForUser()` + `getForUser()` (D4 service layer canônica) — extrai critério de "minhas + compartilhadas" do Controller pra service testável + instrumentado OtelHelper canonico
- ObservabilityTest contract garante todos 6 métodos público instrumentados com `spanBiz('spreadsheet.*')`
- Spans novos: `spreadsheet.list_for_user`, `spreadsheet.get_for_user`

## Decisões relacionadas

- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — Multi-tenant Tier 0
- [ADR 0011](../../decisions/0011-alinhamento-padrao-jana.md) — Padrão modular

## Próximo passo

Responder às duas decisões abertas do [W] (tabela no [SPEC](SPEC.md)) e aprovar os charters das telas.
