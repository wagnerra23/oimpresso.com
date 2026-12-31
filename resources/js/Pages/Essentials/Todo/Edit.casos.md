---
id: resources-js-pages-essentials-todo-edit-casos
casos: Essentials · Editar tarefa · /essentials/todo/{id}/edit
irmaos: Edit.charter.md (lei) · Edit.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-31"
---

# Casos de uso — /essentials/todo/{id}/edit · Editar tarefa

> **Status:** ✅ passa (provado no manifesto G-7) · 🧪 teste cita o UC, sem veredito ainda · ⬜ não verificado · ❌ quebrou.

> Os UC derivam do **contrato** — [`Edit.charter.md`](Edit.charter.md) + `ToDoController@edit`/`@update` + US-ESS-003 do SPEC — **nunca** do `.tsx` (§5 2026-06-05). Teste: [`TodoFormsContratoTest.php`](../../../../../Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php). Tenant 98 × 2 (ADR 0358), nunca biz=4.

> ⚖️ **Onde roda.** `PHP / Pest (Essentials · MySQL)` (`.github/workflows/essentials-pest.yml`), MySQL-only — pula no SQLite. Pest local é proibido ([ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

---

## UC-ETDE-01 · Salvar a edição grava os campos e volta pro detalhe `[must]`
Status: 🧪 sem veredito
- **Persona:** colaborador — corrige prioridade e título de uma tarefa.
- **Aceite:** Dada uma tarefa minha · Quando abro a edição e envio título, prioridade e status novos · Então a edição abre com `todo.id` dela, o `PUT` redireciona para `/essentials/todo/{id}` e o banco guarda os três valores.
- **Teste:** `Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php` — `UC-ETDE-01 · …`
- **Regressão que defende:** charter §Goals *"Submete via `PUT /essentials/todo/{id}`"* e *"retornam ao `show`"*.

## UC-ETDE-02 · Editar tarefa de outro business não acontece `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colaborador — nunca altera tarefa de outra empresa.
- **Aceite:** Dada uma tarefa no **outro** tenant · Quando abro a edição e envio o `PUT` · Então os dois respondem 404 e o título não muda.
- **Teste:** `Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php` — `UC-ETDE-02 · …`
- **Regressão que defende:** charter Non-Goal *"NÃO edita tarefa de outro business"* + US-ESS-003 (*"Tarefa de outro business = 404"*).

## UC-ETDE-03 · Trocar ou desligar a OS; salvar sem mexer nela a preserva `[must]`
Status: 🧪 sem veredito
- **Persona:** quem ligou a tarefa à OS errada.
- **Aceite:** Dada uma tarefa ligada a uma OS · Quando salvo sem enviar o par, ou troco só o status · Então a ligação fica. Quando escolho outra OS, troca; quando desligo, os dois campos ficam nulos. OS de outra empresa ou metade do par é recusada e nada muda.
- **Teste:** `Modules/Essentials/Tests/Feature/TarefaLigadaAOsTest.php` — `UC-ETDE-03 · …`
- **Regressão que defende:** formulário de edição não apaga campo que não enviou.

## UC-ETDE-04 · Quem não vê a OS edita a tarefa sem desfazer a ligação `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colaborador atribuído à tarefa, sem permissão de ver a OS.
- **Aceite:** Quando abro a edição · Então `os` vem nulo e `os_oculta` verdadeiro. Quando salvo outro campo · Então a ligação continua. Trocar por outra OS que eu não vejo é recusado.
- **Teste:** `Modules/Essentials/Tests/Feature/TarefaLigadaAOsTest.php` — `UC-ETDE-04 · …`
- **Regressão que defende:** US-ESS-024.

## UC-ETDE-05 · A OS já ligada aparece mesmo concluída `[should]`
Status: 🧪 sem veredito
- **Persona:** quem edita uma tarefa antiga.
- **Aceite:** Dada uma tarefa ligada a uma OS que saiu da lista de abertas · Quando abro a edição · Então ela aparece escolhida, com o botão de desligar. OS que não vejo aparece só como ligada, sem botão.
- **Teste:** `tests/js/essentials-os-da-tarefa.test.tsx` (Vitest do `Frontend / Vite build`) — `UC-ETDE-05 · …`
- **Regressão que defende:** US-ESS-024.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Renotificar atribuídos ao mudar a lista — pendência do charter, decisão [W].
