---
id: resources-js-pages-essentials-todo-create-casos
casos: Essentials · Nova tarefa · /essentials/todo/create
irmaos: Create.charter.md (lei) · Create.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-31"
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-ETDC-04; os demais UCs não mudam. -->

# Casos de uso — /essentials/todo/create · Nova tarefa

> **Status:** ✅ passa (provado no manifesto G-7) · 🧪 teste cita o UC, sem veredito ainda · ⬜ não verificado · ❌ quebrou.

> Os UC derivam do **contrato** — [`Create.charter.md`](Create.charter.md) + `ToDoController@create`/`@store` + US-ESS-002 do SPEC — **nunca** do `.tsx` (§5 2026-06-05). Teste: [`TodoFormsContratoTest.php`](../../../../../Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php). Tenant 98 × 2 (ADR 0358), nunca biz=4.

> ⚖️ **Onde roda.** `PHP / Pest (Essentials · MySQL)` (`.github/workflows/essentials-pest.yml`), MySQL-only — pula no SQLite. Pest local é proibido ([ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

---

## UC-ETDC-01 · Criar sem escolher atribuídos deixa a tarefa com o autor `[must]`
Status: 🧪 sem veredito
- **Persona:** colaborador — anota uma tarefa pra si sem pensar em atribuição.
- **Aceite:** Dado o form com título, data e prioridade, sem atribuídos · Quando salvo · Então a tarefa nasce no meu business, com `status = new`, `task_id` preenchido e `essentials_todos_users` contendo só eu.
- **Teste:** `Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php` — `UC-ETDC-01 · …`
- **Regressão que defende:** charter Mission *"senão a tarefa fica com ele mesmo"* + US-ESS-002 (*"`task_id` único auto-gerado"*).

## UC-ETDC-02 · O form recebe status e prioridades do servidor `[must]`
Status: 🧪 sem veredito
- **Persona:** colaborador — escolhe entre as opções que o sistema aceita.
- **Aceite:** Dado o form de criação · Quando ele abre · Então `statuses` traz `new, in_progress, on_hold, completed` e `priorities` traz `low, medium, high, urgent`, na ordem.
- **Teste:** `Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php` — `UC-ETDC-02 · …`
- **Regressão que defende:** charter §Goals *"prioridade/status (selects vindos do backend)"* — o mesmo conjunto que o `ToDoStoreRequest` aceita.

## UC-ETDC-03 · Criar pelo serviço grava no business informado, sem depender da sessão `[must]`
Status: ⬜ não verificado (aguarda o run do CI)
- **Persona:** a Jana, executando a tarefa que o usuário confirmou no chat (ADR 0440).
- **Aceite:** Dado `TodoService::criar($biz, $user, $campos)` chamado sem sessão de business · Quando grava · Então a tarefa nasce em `$biz`, com o autor como atribuído e `task_id` preenchido; a sessão vazia não muda o business.
- **Teste:** `Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php` — `UC-ETDC-03 · …`
- **Regressão que defende:** ADR 0440 §3 — confirmar executa pelo mesmo serviço da tela, com o `business_id` do servidor.

## UC-ETDC-04 · Depois das 21h, a tarefa nova nasce com a data de hoje `[must]`
- **Persona:** quem anota uma tarefa à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando crio a tarefa sem mexer na data · Então ela é enviada com início em 20/12.
- **Teste:** `tests/js/essentials-hoje-no-fuso-do-brasil.test.tsx` — `UC-ETDC-04` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-ETDC-05 · Criar a tarefa já ligada a uma OS `[must]`
Status: 🧪 sem veredito
- **Persona:** quem coordena o trabalho — a tarefa é de uma Ordem de Serviço.
- **Aceite:** Dado uma OS da minha empresa · Quando crio a tarefa e escolho a OS · Então `os_tipo` e `os_id` ficam gravados. Sem escolher OS, a tarefa nasce avulsa, com os dois nulos.
- **Teste:** `Modules/Essentials/Tests/Feature/TarefaLigadaAOsTest.php` — `UC-ETDC-05 · …`
- **Regressão que defende:** US-ESS-024.

## UC-ETDC-06 · OS de outra empresa ou sem acesso é recusada na rota `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colaborador — não liga tarefa a OS que não pode ver, nem mandando o id direto.
- **Aceite:** Quando envio o par de uma OS de outra empresa, sem a permissão dela, sem o pacote dela, inexistente, de origem desconhecida ou só metade do par · Então volta erro de campo e nada é gravado. Sem o módulo de Produção, a tarefa segue avulsa.
- **Teste:** `Modules/Essentials/Tests/Feature/TarefaLigadaAOsTest.php` — `UC-ETDC-06 · …`
- **Regressão que defende:** ADR 0093; a recusa vale no servidor, não só na lista da tela.

## UC-ETDC-07 · A lista de OS traz só as em aberto que eu vejo, sem valor `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colaborador — escolhe entre as OS do trabalho dele.
- **Aceite:** Quando abro Nova tarefa · Então `ordens` traz as OS em aberto da minha empresa que passo no gate de ver; OS concluída e de outra empresa não vêm, e o valor da OS nunca sai. Quem não vê OS recebe lista vazia.
- **Teste:** `Modules/Essentials/Tests/Feature/TarefaLigadaAOsTest.php` — `UC-ETDC-07 · …`
- **Regressão que defende:** mesmo gate por origem da lista geral de Ordens de Serviço (UC-PCOS-04).

## UC-ETDC-08 · Escolher a OS buscando pelo número ou cliente `[should]`
Status: 🧪 sem veredito
- **Persona:** quem cria a tarefa e lembra do cliente, não do número.
- **Aceite:** Quando digito "clinica" · Então aparece a OS da "Clínica" e posso escolhê-la. Empresa sem OS em aberto não vê o campo.
- **Teste:** `tests/js/essentials-os-da-tarefa.test.tsx` (Vitest do `Frontend / Vite build`) — `UC-ETDC-08 · …`
- **Regressão que defende:** US-ESS-024.

## UC-ETDC-09 · O Calendário leva à tela de criar tarefa, só para quem pode criar `[must]`
Status: 🧪 sem veredito
- **Persona:** quem está no Calendário e quer anotar uma tarefa.
- **Aceite:** Dado o Calendário aberto · Quando tenho o pacote e `essentials.add_todos` · Então "Adicionar tarefa" é um link para `/essentials/todo/create` · E sem a permissão o botão não aparece.
- **Teste:** `tests/Feature/Essentials/GuardPacotePermissaoTest.php` — `UC-ETDC-09 · …`
- **Regressão que defende:** o botão abria a rota numa janela da Blade, mas ela responde uma página inteira (Inertia).

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Notificação `NewTaskNotification` vai aos atribuídos e não ao autor — charter Anti-hook; hoje sem teste que cite.
