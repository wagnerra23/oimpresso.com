---
id: resources-js-pages-team-mcp-scorecard-index-casos
casos: Saúde do MCP · Scorecard Facts+Checks · /team-mcp/scorecard
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-31"
---

# Casos de uso — /team-mcp/scorecard

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (Pest escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.

> **Revalidação 2026-12-31 (G-6).** Desde 2026-12-22 a tela mudou só no `layout`: o título virou "Saúde do sistema" e a trilha, "Manutenção › Saúde do sistema" (#12994, #13314). Facts, checks, semáforo, erro e recarga são os mesmos. UC-SC-01 a 05 e 07 a 09 reconferidos contra a tela, o builder e os testes: seguem valendo. No manifesto de 2026-12-31 só UC-SC-02 e 09 têm veredito (pass); os outros seis continuam sem lane, como diz a nota do UC-SC-08.

> **Revalidação 2026-09-02** (`last_run` bumpado por G-6, [PR #6570](https://github.com/wagnerra23/oimpresso.com/pull/6570)).
> A tela mudou em **1 linha**: o glifo `⚠` do parágrafo de aviso (`mcp_audit_log ausente / Rodar
> migrations`) virou `<AlertTriangle className="inline h-3 w-3 mr-1 -mt-0.5" />` (regra R3 · ícone
> lucide no lugar de glifo de texto). Reconferido UC a UC: **nenhum status muda**. O UC-SC-04 fala
> dos ícones da LISTA de checks (`CheckCircle2`/`AlertCircle`), que é outra linha e ficou intacta;
> o UC-SC-06 (DS v6) só melhora, porque o glifo cru some. Os demais UC não tocam nesse parágrafo.
> Nenhum UC subiu de status — os 🧪 seguem 🧪 (a lane do `ScorecardContratoTest` continua ausente,
> ver a nota no fim do arquivo), e o ⬜ segue ⬜.

> Forja PR-3. A rota existia mas o componente nunca existiu (route quebrada) — este trio nasce com a Page. Padrão Facts+Checks (ADR 0091): Facts = números sem juízo, Checks = semáforo ok/fail. Persona: Wagner [W] (superadmin). Tela read-only.

## UC-SC-01 — A rota deixa de quebrar (a Page existe)
Status: 🧪 (2 testes de `ScorecardContratoTest` citam este UC — rota registrada apontando pro `ScorecardController`, e o `Inertia::render('team-mcp/Scorecard/Index')` cruzado com a existência do `.tsx` em disco. Segue 🧪 e não ✅ porque o ✅ vem do manifesto `scripts/casos-test-results.json`, derivado do JUnit do CI — não se escreve à mão.)
Antes deste PR, `ScorecardController@index` renderizava `team-mcp/Scorecard/Index` sem componente → Inertia 500.
**Pronto quando:** abrir `/team-mcp/scorecard` renderiza a tela (sem tela branca / 500).

## UC-SC-02 — Semáforo geral reflete os checks
Status: 🧪 (3 testes de render em `tests/js/forja-scorecard-semaforo.test.tsx` citam este UC — monta a tela em jsdom com 3/3 ok, 1 de 4 e 2 de 5 falhando e lê texto e token de cor do banner. Lane `forja-jsdom-gate.yml`. Verde local em 2026-10-07 (`vitest run`, 3 passed); o ✅ vem do manifesto do CI, não se escreve à mão.)
Banner no topo: verde "Tudo verde — N/N checks OK" quando todos passam; amarelo "N de M falhando" caso contrário.
**Pronto quando:** com todos os checks `ok=true`, o banner é verde com a contagem certa; com ≥1 `ok=false`, fica amarelo.

## UC-SC-03 — Facts são números reais do builder
Status: 🧪 (2 testes de `ScorecardContratoTest` citam este UC — as 7 chaves canônicas com tipos + o caminho de degradação sem schema MCP. Rodam **em sqlite**: o builder guarda todo acesso com `Schema::hasTable`, então a forma é provável sem MySQL. ⚠️ O `Wave23ScorecardRotateTest` já assertava esta estrutura desde a Wave 23, mas atrás de `requiresMcpSchema()` — que **pula** em sqlite — e sem citar UC nenhum; por isso este UC constava órfão apesar do comportamento estar coberto.)
KpiCards: tokens ativos · calls 7d · custo 7d (BRL) · devs ativos 7d, + Top tools (7d). Sem juízo, só contagem.
**Pronto quando:** os valores batem 1:1 com o retorno de `buildFacts()` (`tokens_ativos`, `calls_7d`, `cost_7d_brl`, `users_ativos_7d`, `top_tools_7d`).

## UC-SC-04 — Checks listam ok/fail com detalhe
Status: 🧪 (2 testes de `ScorecardContratoTest` citam este UC — forma `{name, ok:bool, detail}` de cada check + **controle negativo**: `checkSchema` de tabela inexistente tem que reprovar com "AUSENTE". Sem o controle negativo, um builder que devolvesse `ok=true` sempre passaria e o semáforo viraria decoração.)
Lista cada dimensão (schema mcp_tokens/audit_log, brief recente, tokens sem orphan, custo médio sanity) com ícone ok/fail + nome + detail + pill.
**Pronto quando:** cada item de `buildChecks()` aparece com `CheckCircle2` (ok) ou `AlertCircle` (fail) e o `detail` do backend.

## UC-SC-05 — Sem sparkline (sem dado fantasma · §3)
Status: 🧪 (1 teste de `ScorecardContratoTest` cita este UC — varre os Facts procurando marca de tempo nos itens de lista. Ancorado no **comportamento** ("não existe série no payload"), não numa chave literal: renomear o campo não pode fazer o vazamento passar.)
O builder só expõe pontos atuais (sem série). A tela NÃO renderiza sparkline fabricado — só Facts+Checks reais.
**Pronto quando:** não há nenhum gráfico de série na tela; nenhum dado derivado é apresentado como medido.

**DS v6 (sem cor crua)** — tokens semânticos (success/warning/destructive), `tabular-nums`, layout via `inline-flex`/`KpiGrid`, zero paleta crua, zero `rounded-xl+`. O juiz é `eslint ds/*` (catraca `config/eslint-baseline.json`) + `conformance-gate`.

> **Rebaixado de `UC-SC-06` em 2026-10-07 (playbook Forja thread 03).** Mesmo destino do gêmeo `UC-FORJA-06`, rebaixado em 2026-07-27 (#4879) e ratificado no [SDD do hub §6.5](../../../../../../../memory/requisitos/TeamMcp/SDD-tela-hub-team-mcp-v1.0.md): conformidade não é caso de uso, o critério de aceite é "gate X verde", e um teste que reafirmasse isso seria régua paralela (proibicoes.md §5, 2026-07-09). O SDD registrou a incoerência entre os gêmeos no §9.3 e a deixou "pra corrida que tratar o Scorecard" — é esta.
>
> **Medido antes de rebaixar:** `eslint` no `Index.tsx` em 2026-10-07 deu **0 violação de cor crua e 0 de `rounded-xl`**, e **1** `ds/*` de outro eixo — `ds/no-db-jargon-in-ui` na linha 162 (o aviso *"mcp_audit_log ausente / mcp_tokens ausente / Rodar migrations"*), já absorvido na catraca (`config/eslint-baseline.json`: `team-mcp/Scorecard/Index.tsx|no-restricted-syntax: 1`). A redação antiga dizia **"= 0 `ds/*`"** e estava falsa por causa dele. Fica como item de backlog abaixo, não como UC.

- **[BACKLOG] Aviso de schema ausente em linguagem de negócio** — a linha 162 mostra nome de tabela cru (`mcp_audit_log`, `mcp_tokens`) ao superadmin. Trocar pela frase de negócio zera a única entrada desta tela na catraca `ds/*`. Copy é decisão de quem mexer na tela.

## UC-SC-07 — Read-only (a tela não muta nada)
Status: 🧪 (1 teste de `ScorecardContratoTest` cita este UC — toda rota `team-mcp.scorecard.*` é GET-only, lido do registro de rotas. Roda em qualquer driver.)
Nenhuma ação edita estado; o único efeito é recarregar os dados deferidos (botão Atualizar / atalho R).
**Pronto quando:** não há nenhuma ação na tela que escreva no banco.

## UC-SC-08 — Acesso (auth + permissão)
Status: 🧪 (2 testes de `ScorecardContratoTest` citam este UC, em duas forças. **(a)** a stack de middleware do registro de rotas exige `auth` + a permissão — roda em qualquer driver, prova que a trava está **declarada**. **(b)** o 403 REAL com usuário autenticado sem a permissão — só produz veredito na lane MySQL `forja-pest.yml`; em sqlite pula, e skip **não é** cobertura. O usuário do caso (b) é filtrado por **não-admin**: o `Gate::before` do `AuthServiceProvider` libera qualquer ability pra quem tem `Admin#{business_id}`, e o 403 seria falso-verde.)
`/team-mcp/scorecard` exige login + `jana.mcp.usage.all` (mesma do TeamController). Repo-wide cross-business intencional (ADR 0093) pro superadmin ver saúde global.
**Pronto quando:** usuário sem `jana.mcp.usage.all` recebe 403.

> ⚠️ **Este arquivo de teste ainda não tem lane** (2026-07-28; reconferido em 2026-12-31, continua fora das duas listas). `ScorecardContratoTest.php` **não está** em `.github/ci-sqlite-pest.list` nem no `forja-pest.yml` — as duas são allowlists explícitas, e o chip que escreveu estes testes é proibido de editar arquivo global. Enquanto a entrada não for consolidada pelo parent, estes UC são **"verde impossível"**: o teste existe e não roda. Linhas reportadas na devolutiva do chip.

## UC-SC-09 — Sem checks, estado vazio; defer que falha vira erro
Status: 🧪 (2 testes citam este UC em [`ForjaGapsScorecardEstadosTest.php`](../../../../../Tests/Feature/ForjaGapsScorecardEstadosTest.php) — com `checks = []` a tela mostra "Nenhum check configurado." em vez de "0 de 0 checks falhando"; se o request deferido falhar (evento de erro do Inertia ou 30s sem resposta), sai de "Carregando…" para "Não foi possível carregar os checks." com "Tentar de novo". Perna de **registro** (lê o `.tsx`, qualquer driver): prova que o mecanismo está na tela, não o render — a tela não tem E2E. Achado do scorecard da thread 04 (playbook Forja, thread 08 PR-b).)
⚠️ O nome dos eventos (`httpException`, `networkError`) não foi conferido contra o `@inertiajs/core` instalado — o `app.tsx` usa o mesmo cast pelo mesmo motivo. O prazo de 30s cobre o caso em que nenhum evento chega.
**Pronto quando:** 0 checks não parece falha, e um defer que morreu não deixa a tela carregando para sempre.
