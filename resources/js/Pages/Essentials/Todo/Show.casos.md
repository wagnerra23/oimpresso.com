---
id: resources-js-pages-essentials-todo-show-casos
casos: Essentials · Detalhe da tarefa · /essentials/todo/{id}
irmaos: Show.charter.md (lei) · Show.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-31"
---

# Casos de uso — /essentials/todo/{id} · Detalhe da tarefa

> **Status:** ✅ passa (provado no manifesto G-7) · 🧪 teste cita o UC, sem veredito ainda · ⬜ não verificado · ❌ quebrou.

> Os UC derivam do **contrato** — [`Show.charter.md`](Show.charter.md) + `ToDoController@show` — **nunca** do `.tsx` (§5 2026-06-05). Teste: [`TodoFormsContratoTest.php`](../../../../../Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php). Tenant 98 × 2 (ADR 0358), nunca biz=4.

> ⚖️ **Onde roda.** `PHP / Pest (Essentials · MySQL)` (`.github/workflows/essentials-pest.yml`), MySQL-only — pula no SQLite. Pest local é proibido ([ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

---

## UC-ETDS-01 · O detalhe traz os comentários e só o meu pode ser removido `[must]`
Status: 🧪 sem veredito
- **Persona:** colaborador — limpa um comentário que escreveu errado, sem poder apagar o do colega.
- **Aceite:** Dada uma tarefa com um comentário meu e um de colega · Quando abro o detalhe · Então chegam os dois, o meu com `can_delete = true` e o do colega com `can_delete = false`.
- **Teste:** `Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php` — `UC-ETDS-01 · …`
- **Regressão que defende:** charter Non-Goal *"NÃO remove comentário/anexo de terceiro (só quando `can_delete`)"*.

## UC-ETDS-02 · Tarefa de outro business não abre `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colaborador — link de outra empresa não abre aqui.
- **Aceite:** Dada uma tarefa minha e uma do outro tenant · Quando abro cada uma · Então a minha responde 200 (controle) e a alheia 404.
- **Teste:** `Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php` — `UC-ETDS-02 · …`
- **Regressão que defende:** charter Non-Goal *"NÃO exibe tarefa fora do escopo do usuário/business"* (ADR 0093).

## UC-ETDS-03 · Remover comentário só por DELETE, e só o meu `[must]`
Status: 🧪 sem veredito
- **Persona:** colaborador — apaga o próprio comentário sem que um link aberto, pré-carregado ou colado apague algo.
- **Aceite:** Dado um comentário meu e um de colega · Quando a URL de remoção é aberta por GET · Então responde 405 e nada some · Quando envio DELETE · Então o meu some e o do colega fica.
- **Teste:** `Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php` — `UC-ETDS-03 · …`
- **Regressão que defende:** exclusão por GET (prefetch/crawler apagando dado) + Non-Goal *"NÃO remove comentário/anexo de terceiro"*.

## UC-ETDS-04 · Remover anexo só por DELETE e só no meu business `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colaborador — remove anexo que subiu; id de anexo de outra empresa não é alcançável.
- **Aceite:** Dado um anexo meu e um de outro tenant · Quando abro a remoção por GET · Então 405 e o anexo fica · Quando envio DELETE do alheio · Então 404 e a linha fica · Quando envio DELETE do meu · Então ele some.
- **Teste:** `Modules/Essentials/Tests/Feature/TodoFormsContratoTest.php` — `UC-ETDS-04 · …`
- **Regressão que defende:** exclusão por GET + busca de `Media`/`ToDo` sem `business_id` no `deleteDocument` (ADR 0093).


## UC-ETDS-05 · "Docs compartilhados" só abre tarefa minha ou atribuída a mim `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colaborador — abre o diálogo de planilhas compartilhadas da tarefa; tarefa de colega que não envolve ele não abre trocando o id.
- **Aceite:** Dado uma tarefa criada por A e atribuída a B · Quando A ou B pedem `GET /essentials/view-todo-{id}-share-docs` · Então recebem `task_id` e `sheets`. Quando o colega C (nem criador, nem atribuído, sem papel de admin) pede o mesmo id · Então 404. Quando pede o id de uma tarefa de outro tenant criada por ele mesmo · Então 404.
- **Teste:** `tests/Feature/Essentials/DocumentoTarefaDonoTest.php` — `UC-ETDS-05 · …` (2 casos)
- **Regressão que defende:** auditoria Essentials 2026-12-22 (D13). O `viewSharedDocs` buscava `ToDo` só por `business_id`; agora usa o mesmo `scopedQueryForUser` do `show`.

## UC-ETDS-06 · Anexo novo de tarefa fica fora do webroot e só sai para quem enxerga a tarefa `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colaborador — anexa um arquivo à tarefa; quem não participa dela não abre o anexo por URL.
- **Aceite:** Dado uma tarefa criada por A no tenant 98 · Quando A envia um anexo por `POST /essentials/todo/upload-document` · Então ele grava em `media/` no disco `essentials_privado`, e não no `local`; A baixa por `GET /essentials/todo/anexo/{id}` e o colega C (nem criador nem atribuído) recebe 404. Anexo de tarefa de outro tenant é 404 mesmo para quem a criou.
- **Teste:** `tests/Feature/Essentials/UploadPrivadoEssentialsTest.php` — `UC-ETDS-06 · …` (2 casos)
- **Regressão que defende:** auditoria Essentials 2026-12-22 (A5). O anexo ia para `public/uploads/media` e a tela linkava a URL pública. Agora a tela linka a rota nova, que também serve o anexo antigo (fallback).

## UC-ETDS-07 · O detalhe mostra a OS só para quem pode vê-la `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colaborador — vai da tarefa para a OS.
- **Aceite:** Dada uma tarefa ligada a uma OS · Quando abro o detalhe · Então vejo o número com o caminho para a OS, sem valor. Sem permissão de ver a OS, a tela diz só que há uma ligação. Ligação que aponte para OS de outra empresa não mostra nada dela.
- **Teste:** `Modules/Essentials/Tests/Feature/TarefaLigadaAOsTest.php` — `UC-ETDS-07 · …`
- **Regressão que defende:** US-ESS-024, ADR 0093.

## UC-ETDS-08 · A tarefa no Calendário abre ela mesma `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** quem vê uma tarefa no Calendário e quer trabalhar nela.
- **Aceite:** Dada uma tarefa minha no período · Quando o Calendário carrega · Então o evento aponta para `/essentials/todo/{id}`, que abre · E tarefa de outra empresa não vira evento.
- **Teste:** `tests/Feature/Essentials/GuardPacotePermissaoTest.php` — `UC-ETDS-08 · …`
- **Regressão que defende:** todo evento levava à lista, sem dizer qual tarefa era.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Não-admin só vê tarefa própria ou atribuída (`scopedQueryForUser`) — vira UC com teste de usuário sem papel Admin.
