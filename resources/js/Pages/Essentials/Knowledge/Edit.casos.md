---
id: resources-js-pages-essentials-knowledge-edit-casos
casos: Essentials · Editar livro, seção ou artigo · /essentials/knowledge-base/{id}/edit
irmaos: Edit.charter.md (lei) · Edit.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-29"
---

# Casos de uso — /essentials/knowledge-base/{id}/edit · Editar livro, seção ou artigo

> **Status:** ✅ passa (provado no manifesto G-7) · 🧪 teste cita o UC, sem veredito ainda · ⬜ não verificado · ❌ quebrou.

> Os UC derivam do **contrato** — [`Edit.charter.md`](Edit.charter.md) + `KnowledgeBaseController@edit`/`@update` — **nunca** do `.tsx` (§5 2026-06-05). Teste: [`KnowledgeFormsContratoTest.php`](../../../../../Modules/Essentials/Tests/Feature/KnowledgeFormsContratoTest.php). Tenant 98 × 2 (ADR 0358), nunca biz=4.

> 🔎 **Revalidação 2026-12-28.** UC-EKBE-01 a 03 conferidos contra a tela, o formulário comum e o controller (usuários de acesso vindos de `assigned_user_ids` e envio por `PUT` no próprio nó), depois da onda F de usabilidade. Os testes que os citam passaram no CT 100 nesta data.

> ⚖️ **Onde roda.** `PHP / Pest (Essentials · MySQL)` (`.github/workflows/essentials-pest.yml`), MySQL-only — pula no SQLite. Pest local é proibido ([ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

---

## UC-EKBE-01 · A edição abre com os usuários de acesso já marcados `[must]`
Status: 🧪 sem veredito
- **Persona:** dono do manual — ajusta quem lê sem refazer a lista.
- **Aceite:** Dado um livro meu com um usuário em `essentials_kb_users` · Quando abro a edição · Então chega `kb.id` do livro e `kb.assigned_user_ids` com exatamente esse usuário.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeFormsContratoTest.php` — `UC-EKBE-01 · …`
- **Regressão que defende:** charter §Goals *"chips de usuários com acesso, iniciados a partir de `assigned_user_ids`"*.

## UC-EKBE-02 · Atualizar nó de outro business não acontece `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** operador — nunca altera manual de outra empresa, mesmo sabendo o id.
- **Aceite:** Dado um livro no **outro** tenant · Quando envio `PUT` com título novo · Então a resposta é 404 e o título no banco não muda.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeFormsContratoTest.php` — `UC-EKBE-02 · …`
- **Regressão que defende:** charter Non-Goal *"NÃO edita nó de outro business"* (ADR 0093).

## UC-EKBE-03 · Sem acesso ao livro, editar, salvar e apagar pelo link são barrados `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colega fora da lista de acesso de um livro restrito, que sabe o id de um nó dele.
- **Aceite:** Dado um livro `only_with` com seção e artigo, e eu fora da lista · Quando abro a edição dos três, envio `PUT` no artigo e `DELETE` na seção · Então tudo responde 403, o título não muda e os três nós seguem no banco · E um colega da lista não apaga a seção que não escreveu (403) · E o administrador apaga o artigo e o autor apaga a seção (controle) · E num livro de outra empresa abrir, editar, salvar e apagar respondem 404 e o livro segue no banco.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeLivroRestritoPeloLinkTest.php` — `UC-EKBE-03 · …`
- **Regressão que defende:** decisão [W] 2026-12-22 na B2 da auditoria do Essentials, *"Sim, barrar"*: o livro restrito barra também quem chega pelo link, com a mesma regra da lista (público, criado por mim ou eu na lista de acesso do livro de topo), mais o administrador da empresa.

## UC-EKBE-04 · Salvar a edição sem mexer mantém todos os colegas da lista; tirar um barra só ele `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** dono do manual — corrige o título ou ajusta quem lê, sem perder quem já tinha acesso.
- **Aceite:** Dado um livro restrito criado com três colegas marcados · Quando abro a edição · Então `kb.assigned_user_ids` traz os três · Quando salvo o formulário como veio · Então a lista continua com os três e cada um abre livro, seção e artigo · Quando salvo tirando um deles · Então só ele recebe 403, os outros dois seguem abrindo · E marcar junto um usuário de outra empresa recusa o pedido inteiro (erro em `user_ids.1`), sem mudar a lista nem o título.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeLivroVariosUsuariosTest.php` — `UC-EKBE-04 · …`
- **Regressão que defende:** relato de 2026-12-29 — livro liberado para a Maiara e o Felipe e só um dos dois passou. Prova que a lista sobrevive ao salvar e que a remoção atinge só quem saiu.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Mudar o pai do nó (reparent) — pendência do charter, decisão [W].
