---
id: resources-js-pages-essentials-knowledge-create-casos
casos: Essentials · Novo livro, seção ou artigo · /essentials/knowledge-base/create
irmaos: Create.charter.md (lei) · Create.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-29"
---

# Casos de uso — /essentials/knowledge-base/create · Novo livro, seção ou artigo

> **Status:** ✅ passa (provado no manifesto G-7) · 🧪 teste cita o UC, sem veredito ainda · ⬜ não verificado · ❌ quebrou.

> Os UC derivam do **contrato** — [`Create.charter.md`](Create.charter.md) + `KnowledgeBaseController@create`/`@store` + `StoreKnowledgeBaseRequest` — **nunca** do `.tsx` (§5 2026-06-05). Teste: [`KnowledgeFormsContratoTest.php`](../../../../../Modules/Essentials/Tests/Feature/KnowledgeFormsContratoTest.php). Tenant 98 × 2 (ADR 0358), nunca biz=4.

> 🔎 **Revalidação 2026-12-28.** UC-EKBC-01 a 03 conferidos contra a tela, o formulário comum e o controller (tipo derivado do pai, lista de usuários só no livro e envio do acesso escolhido), depois da onda F de usabilidade. Os testes que os citam passaram no CT 100 nesta data.

> ⚖️ **Onde roda.** `PHP / Pest (Essentials · MySQL)` (`.github/workflows/essentials-pest.yml`), MySQL-only — pula no SQLite. Pest local é proibido ([ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

---

## UC-EKBC-01 · O form sabe onde o nó vai entrar `[must]`
Status: 🧪 sem veredito
- **Persona:** operador — clica "Adicionar seção" dentro de um livro e o form já sabe o pai.
- **Aceite:** Dado um livro e uma seção minha no tenant · Quando abro o form com `?parent=<seção>` · Então chegam `parent.id` e `parent.kb_type = section`; e sem `parent`, chega `parent = null` com a lista de usuários do dropdown do **meu** business (e só ela).
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeFormsContratoTest.php` — `UC-EKBC-01 · …`
- **Regressão que defende:** charter §Goals *"Deriva automaticamente o `kb_type` a partir do pai"* e *"chips multi-seleção de usuários do business"*.

## UC-EKBC-02 · Salvar um livro restrito grava no meu business com a lista de acesso `[must]`
Status: 🧪 sem veredito
- **Persona:** dono do manual — publica um livro só pra quem escolheu.
- **Aceite:** Dado o form de livro com `share_with = only_with` e um usuário marcado · Quando salvo · Então nasce um nó com `business_id` do meu tenant e `essentials_kb_users` contém exatamente o usuário marcado.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeFormsContratoTest.php` — `UC-EKBC-02 · …`
- **Regressão que defende:** charter §Goals *"Para tipo `knowledge_base`: seletor Compartilhar com"* + Non-Goal *"NÃO cria nó em outro business"*.

## UC-EKBC-03 · Sem acesso ao livro, criar item dentro dele é barrado `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colega fora da lista de acesso de um livro restrito.
- **Aceite:** Dado um livro `only_with` e eu fora da lista · Quando abro `create?parent=` com a seção dele e envio `POST` com `parent_id` do livro · Então os dois respondem 403 e nada é criado · E um colega da lista cria a seção (controle), com tipo `section`.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeLivroRestritoPeloLinkTest.php` — `UC-EKBC-03 · …`
- **Regressão que defende:** decisão [W] 2026-12-22 na B2 da auditoria do Essentials, *"Sim, barrar"*: o livro restrito barra também quem chega pelo link, com a mesma regra da lista (público, criado por mim ou eu na lista de acesso do livro de topo), mais o administrador da empresa.

## UC-EKBC-04 · Livro restrito criado com vários colegas marcados abre para cada um deles `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** dono do manual — libera o livro para várias pessoas de uma vez.
- **Aceite:** Dado o form de livro com `share_with = only_with` e três colegas marcados · Quando salvo e crio uma seção e um artigo dentro · Então `essentials_kb_users` tem exatamente os três · E cada um dos três abre livro, seção e artigo pelo link (200, com `book.id` do livro) · E um colega da empresa fora da lista recebe 403 nos três.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeLivroVariosUsuariosTest.php` — `UC-EKBC-04 · …`
- **Regressão que defende:** relato de 2026-12-29 — livro liberado para a Maiara e o Felipe e só um dos dois passou. O UC-EKBC-02 prova a gravação com um usuário só; este prova que a lista inteira vale, não só o último marcado.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [RESOLVIDO] O `store` aceitava `parent_id` de outra empresa. Consertado no #13111: a validação só aceita pai da própria empresa e nada é gravado. Defendido por `Modules/Essentials/Tests/Feature/AtribuicaoSoDaEmpresaTest.php`.
- [BACKLOG] Seção e artigo herdarem a visibilidade do livro — pendência do próprio charter.
