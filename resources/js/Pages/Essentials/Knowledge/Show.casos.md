---
id: resources-js-pages-essentials-knowledge-show-casos
casos: Essentials · Leitor da base de conhecimento · /essentials/knowledge-base/{id}
irmaos: Show.charter.md (lei) · Show.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-14"
---

# Casos de uso — /essentials/knowledge-base/{id} · Leitor da base de conhecimento

> **Status:** ✅ passa (provado no manifesto G-7) · 🧪 teste cita o UC, sem veredito ainda · ⬜ não verificado · ❌ quebrou.

> Os UC derivam do **contrato** — [`Show.charter.md`](Show.charter.md) + `KnowledgeBaseController@show` — **nunca** do `.tsx` (§5 2026-06-05). Teste: [`KnowledgeFormsContratoTest.php`](../../../../../Modules/Essentials/Tests/Feature/KnowledgeFormsContratoTest.php). Tenant 98 × 2 (ADR 0358), nunca biz=4.

> ⚖️ **Onde roda.** `PHP / Pest (Essentials · MySQL)` (`.github/workflows/essentials-pest.yml`), MySQL-only — pula no SQLite. Pest local é proibido ([ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

---

## UC-EKBS-01 · Abrir um artigo mostra o livro dele, com o conteúdo limpo `[must]`
Status: 🧪 sem veredito
- **Persona:** operador — chega num artigo por link e vê onde ele está no livro.
- **Aceite:** Dado livro → seção → artigo com `<script>` no conteúdo · Quando abro o artigo · Então chegam `book.id` do livro, `sectionId` da seção, `articleId` do artigo, e `item.content` traz o texto sem `<script`.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeFormsContratoTest.php` — `UC-EKBS-01 · …`
- **Regressão que defende:** charter Automation hook *"Resolve o livro de topo a partir de qualquer nó"* + Anti-hook *"NÃO renderiza HTML não-sanitizado"*.

## UC-EKBS-02 · Nó de outro business não abre `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** operador — link de outra empresa não abre aqui.
- **Aceite:** Dado um livro meu e um do outro tenant · Quando abro cada um · Então o meu responde 200 (controle) e o alheio 404.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeFormsContratoTest.php` — `UC-EKBS-02 · …`
- **Regressão que defende:** charter Non-Goal *"NÃO exibe nó de outro business"* (ADR 0093).

## UC-EKBS-03 · Anterior e Próximo já vêm pré-carregados `[should]`
Status: 🧪 sem veredito
- **Persona:** quem lê o manual da loja artigo por artigo — o próximo abre sem esperar o servidor.
- **Aceite:** Dado um artigo com vizinho anterior e próximo na ordem do livro · Quando a página monta · Então os dois links "Anterior" e "Próximo" são `Link` do Inertia com `prefetch="mount"` (cache de 1 min) e apontam para o vizinho certo.
- **Teste:** `tests/js/essentials-onda-f-usabilidade.test.tsx` — `UC-EKBS-03 · …` (componente).
- **Regressão que defende:** voltar a buscar o artigo vizinho só no clique (espera a cada página do livro).

## UC-EKBS-04 · Livro restrito: quem tem acesso abre pelo link, quem não tem é barrado `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** colega da loja — recebe o link de um artigo de um manual que não foi compartilhado com ele.
- **Aceite:** Dado um livro `only_with` do autor, com seção e artigo, e um colega na lista · Quando o autor, o colega da lista e o administrador da empresa (fora da lista) abrem o livro, a seção e o artigo · Então os três respondem 200 com o livro de topo · E quando um colega fora da lista abre os mesmos três links · Então os três respondem 403.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeLivroRestritoPeloLinkTest.php` — `UC-EKBS-04 · …`
- **Regressão que defende:** decisão [W] 2026-12-22 na B2 da auditoria do Essentials, *"Sim, barrar"*: o livro restrito barra também quem chega pelo link, com a mesma regra da lista (público, criado por mim ou eu na lista de acesso do livro de topo), mais o administrador da empresa. Antes só a lista escondia o livro; o `show` abria qualquer nó da empresa por id.

## UC-EKBS-05 · Livro público continua abrindo para qualquer colega `[must]`
Status: 🧪 sem veredito
- **Persona:** colega fora de qualquer lista — o manual aberto da loja segue aberto.
- **Aceite:** Dado um livro `public` com seção e artigo · Quando um colega que não está em lista nenhuma abre os três · Então os três respondem 200 com o livro de topo.
- **Teste:** `Modules/Essentials/Tests/Feature/KnowledgeLivroRestritoPeloLinkTest.php` — `UC-EKBS-05 · …`
- **Regressão que defende:** a barreira da UC-EKBS-04 fechar também o livro público.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] A `KnowledgeBasePolicy` não é chamada por ninguém e diverge da regra da lista (trata `share_with` nulo como público e olha o nó, não o livro de topo). Alinhar ou apagar é do lote 5; quem decide o acesso hoje é o `KnowledgeBaseController::exigirAcessoAoLivro`.
