---
id: resources-js-pages-forja-aprovacoes-index-casos
casos: Forja · mesa de aprovações · /forja/aprovacoes
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-23"
---

> ℹ️ **`last_run` 2026-09-11 → 2026-10-02 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#8508](https://github.com/wagnerra23/oimpresso.com/pull/8508) foram **4 atributos `data-contract`**
> (âncoras do contrato de tela `forja-aprovacoes.contract.json`) em elementos que já existiam. Zero handler, zero prop,
> zero copy, zero classe (verificado: removido o atributo `data-contract`, as linhas `-` e `+` do
> `git diff origin/main...HEAD -- Modules/Forja/Resources/js/Pages/Forja/Aprovacoes/Index.tsx` ficam idênticas).
> **Nenhum UC desta tela foi reexecutado**; o bump significa *trio reconciliado com a tela nesta data*.

> ℹ️ **`last_run` 2026-09-02 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- Modules/Forja/Resources/js/Pages/Forja/Aprovacoes/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de uso — /forja/aprovacoes

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (Pest escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.

> Os UC derivam do **contrato** — [`Index.charter.md`](Index.charter.md) (lei) + [ADR 0368](../../../../../memory/decisions/0368-funil-admissao-feature-pesquisa-propoe-w-admite.md) §3/§4/§5/§6 — **nunca** do `.tsx`. Persona: **[W]**, decidindo o que entra no sistema. Escopo é repo-wide, não por business — `mcp_tasks` é governança da plataforma ([ADR 0070](../../../../../memory/decisions/0070-jira-style-task-management-current-md-removed.md) + [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)).

> ⚠️ **Todos os UC nascem 🧪 e o motivo é honesto:** `AprovacoesMesaTest.php` entrou na allowlist do [`forja-pest.yml`](../../../../../.github/workflows/forja-pest.yml) **failing-first** — rodar Pest local é proibido (Tier 0, [ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md): CT 100/CI só), então o primeiro verde só pode acontecer no CI. O `✅` vem do manifesto `scripts/casos-test-results.json`, derivado do JUnit — **não se escreve à mão**.

## UC-APROV-01 — Acesso à mesa exige login + permissão
Status: 🧪 (1 teste cita este UC — anônimo no POST **e** autenticado-sem-permissão no GET. O usuário do 403 é filtrado pra **não-admin**: `Gate::before` libera qualquer ability pra `Admin#{biz}`, então com admin o caso passaria mesmo se o `can:` sumisse do controller.)
`AprovacoesController` exige login + `jana.mcp.usage.all`. A [ADR 0368 §4](../../../../../memory/decisions/0368-funil-admissao-feature-pesquisa-propoe-w-admite.md) é explícita em **não** criar permission de aprovação enquanto houver um único aprovador.
**Pronto quando:** anônimo recebe 302/401/403 no POST e autenticado sem a permissão recebe 403 no GET.

## UC-APROV-02 — A fila mostra só o que espera DECISÃO HUMANA
Status: 🧪 (1 teste cita este UC — e é um teste com **controle**: cria uma `pending_approval` e uma `blocked`, e exige que a primeira apareça **e a segunda não**. Assertar só "a que espera aparece" deixaria passar um service que listasse tudo.)
A fila é `McpTask::AWAITING_HUMAN` (`pending_approval`). `blocked` é trava **técnica** e não entra — a [ADR 0368 §3](../../../../../memory/decisions/0368-funil-admissao-feature-pesquisa-propoe-w-admite.md) criou o estado separado justamente porque o proxy antigo (`blocked` + `owner=wagner`) misturava "espera por alguém" com "depende de outra coisa", e nenhum relatório conseguia distinguir.
**Pronto quando:** task em `pending_approval` aparece na fila e task `blocked` **não** aparece.

## UC-APROV-03 — A ordem é por espera crescente
Status: 🧪 (1 teste cita este UC — cria as fixtures em ordem **invertida** à esperada, então um service que não ordenasse (ou ordenasse por inserção) cairia.)
Mais antigo primeiro. Prioridade **não** desempata: deixar um `p3` de três dias atrás de um `p0` de cinco minutos é exatamente como a fila envelhece sem ninguém ver.
**Pronto quando:** o item criado há 3 dias vem antes do criado há 5 minutos.

## UC-APROV-04 — A espera é visível e graduada
Status: 🧪 (1 teste cita este UC — as duas pontas da faixa, `ok` e `urgente`.)
Cada item carrega `espera_min` e uma faixa: `ok` · `atencao` (≥30min) · `urgente` (≥2h). É descritivo — **não bloqueia nada** e não decide nada.
**Pronto quando:** item de 2 minutos vem `ok` e item de 5 horas vem `urgente`.

## UC-APROV-05 — As decisões oferecidas DERIVAM do FSM
Status: 🧪 (2 testes citam este UC — a igualdade com `McpTask::TRANSITIONS` e o caso negativo do destino fora dele, que também confere que o estado **não** mudou.)
As saídas são `McpTask::TRANSITIONS['pending_approval']` = `todo` (admitida) · `backlog` (admitida-parqueada) · `cancelled` (recusada) — vocabulário da [ADR 0368 §6](../../../../../memory/decisions/0368-funil-admissao-feature-pesquisa-propoe-w-admite.md). Hardcodar a lista no service criaria um segundo lugar onde o fluxo é declarado, e os dois divergiriam na primeira mudança.
**Pronto quando:** o conjunto oferecido é igual ao do FSM, e destino fora dele responde 422 sem mutar a task.

## UC-APROV-06 — Admitir move a proposta pro fluxo normal
Status: 🧪 (1 teste cita este UC — a persistência real após o POST.)
`POST /forja/aprovacoes/{taskId}/decidir` com `destino=todo` reusa `TaskCrudService::update` — a mesma via da tool MCP `tasks-update`, então a decisão gera `mcp_task_events`.
**Pronto quando:** o POST devolve `ok:true` e o status persiste como `todo`.

## UC-APROV-07 — Recusar SEM motivo é barrado e nada muda
Status: 🧪 (1 teste cita este UC, com **duas metades**: (a) sem motivo → 422 e estado preservado; (b) com motivo → persiste. A metade (b) é **pré-condição anti-vácuo** — sem ela, (a) passaria igual se o controller fosse inerte, medindo não-execução e chamando de preservação (lápide §5 2026-07-24).)
[ADR 0368 §5](../../../../../memory/decisions/0368-funil-admissao-feature-pesquisa-propoe-w-admite.md): recusa exige motivo escrito, senão a mesma capacidade volta em três meses e consome a decisão de novo. Quem enforça é o `TaskCrudService` (throw dentro da transaction), não a UI.
**Pronto quando:** recusa sem motivo dá 422 com o estado intacto, e recusa com motivo persiste `cancelled` + grava `custom_fields['motivo_recusa']`.

## UC-APROV-08 — Item que já saiu da fila não é decidido de novo
Status: 🧪 (1 teste cita este UC.)
Decisão dupla sobre o mesmo item é pior que decisão perdida: outra aba, outra sessão ou a tool MCP podem ter movido o item. O controller responde 409 pedindo recarga em vez de reabrir.
**Pronto quando:** POST sobre task que não está em `pending_approval` responde 409.

## UC-APROV-09 — O histórico grava quem está logado
Status: 🧪 (1 teste cita este UC, em [`EquipeCasosDeTesteTest.php`](../../../../../Tests/Feature/EquipeCasosDeTesteTest.php).)
O servidor aceitava um nome de autor enviado no pedido, então dava para decidir em nome de outra pessoa. Vale também para aprovar, rejeitar e juntar na Triagem, que usam a mesma regra.
**Pronto quando:** decidir com `author: "outra-pessoa"` no pedido registra o usuário logado.

## UC-APROV-10 — Recusar de novo guarda o motivo novo
Status: 🧪 (1 teste cita este UC, em [`EquipeCasosDeTesteTest.php`](../../../../../Tests/Feature/EquipeCasosDeTesteTest.php).)
Item recusado, reaberto e recusado outra vez ficava com o motivo da primeira recusa. E o motivo antigo servia de passe para recusar sem escrever nada, contra a ADR 0368 §5.
**Pronto quando:** a segunda recusa sem motivo dá 422 e não muda nada; com motivo, grava o novo e preserva os outros campos.

---

## [BACKLOG] — declarado no charter, ainda sem teste que o defenda

Prosa honesta: cada item **está no charter** e **não tem** teste citando um UC. Vira UC quando ganhar teste — não antes ([`how-trabalhar.md`](../../../../../memory/how-trabalhar.md) §Pedido de tela/feature).

- [BACKLOG] Fila lateral navegável (`mesa-fila`) — o `ap-fila` do protótipo, agora com o markup dele (Onda 3) e operável por teclado (`role=listbox/option` + Enter/Espaço), que o `<li onClick>` cru do protótipo não é. Trocar o foco entre as submissões em espera é **só front** (`selId`); o dado já vinha inteiro do `ForjaAprovacoesService::fila()` e a ordem segue sendo do backend. Não vira UC porque não há teste que o exercite: a tela tem 0 E2E, e UC sem teste que o cite quebra o `casos-gate` G-2. Escolher item **não** decide nada e **não** reordena.
- [BACKLOG] Janela de 6s em que a decisão fica desfazível **antes** do POST (modelo "Undo Send") — hoje é comportamento só de front, sem teste E2E que o exercite.
- [BACKLOG] Atalhos de teclado `a`/`d`/`x` derivados do FSM, inertes enquanto o foco está no campo de motivo.
- [BACKLOG] Placar da equipe de agentes — **o backend chegou na Onda 3** (`ForjaAprovacoesService::placar()`, `cowork_handoffs` agrupado por `created_by`, janela 7d). Medido de verdade: sinal, critique (`gate_status.critique_score`), retrabalho (`rejected`) e entregas. **Duas colunas seguem sem fonte** e mostram "—": sessões-hoje e custo/quota são por **usuário** e o schema não tem vínculo papel→usuário — inventá-lo seria dado fantasma, e criar o campo é decisão [W]. Continua `[BACKLOG]`, não UC: nenhum teste o cita.
- [BACKLOG] Strip "ao vivo" por pessoa (executando / espera-você / offline) — **construída na Onda 3** (`ForjaAprovacoesService::aoVivo()`): quem é vem de `mcp_actors`, o que faz de `mcp_cc_sessions` (sessão aberta) e o custo do dia de `mcp_audit_log`. O eixo `nivel` do protótipo (sênior/júnior/artista) **não** foi replicado: não existe no schema, e o selo mostra o `trust_level` que existe. Continua `[BACKLOG]`, não UC: nenhum teste o cita.
- [BACKLOG] Alerta de handoff com problema no cabeçalho (`ap-handoff-alert`) — conta `stale` + conflito ack×checks delegando ao `ForjaMcpService::handoffs()` (dono do tema) e leva pra `/forja/handoffs`. Nasceu na Onda 3, sem teste que o cite.
- [BACKLOG] Absorver a Triagem como tipo "Proposta" da mesa + 301 de `/forja` — depende da decisão da `US-FORJA-006` (qual implementação sobrevive).
