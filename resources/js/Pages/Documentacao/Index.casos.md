---
casos: Documentacao/Index — leitura guiada do Guia do Sistema
irmaos: Index.charter.md (lei) · memory/requisitos/Documentacao/ANTI-REGRESSAO-documentacao-blade.md (paridade)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-29"
---

> ℹ️ **`last_run` 2026-10-20 → 2026-10-29 (G-6): a capa ganhou o botão "Casos de uso por tela".**
> O botão aparece só para quem tem a permissão de ver a página nova (prop `podeVerCasosPorTela`, calculada no
> `DocumentacaoController@index` com `checkPermissionTo`). O comportamento é contrato da tela irmã:
> **UC-CASOSP-00** em `../Documentacao/CasosPorTela.casos.md`, provado por `CasosPorTelaContratoTest`.
> Nenhum UC desta tela mudou; os demais botões e o corpo da capa ficam como estavam.

> ℹ️ **`last_run` 2026-09-24 → 2026-10-07 (G-6), e o que mudou NÃO foi comportamento.**
> O playbook telas-soltas (thread 01) acrescenta 3 atributos `data-contract` (`doc-cabecalho` e `doc-lentebar` em `div` que embrulham o `PageHeader` e a `LenteBar`; `doc-corpo` no `doc-wrap`) para o contrato
> `governance/design/contracts/documentacao.contract.json`. Zero handler, zero dado, zero copy. Nenhum UC afirma âncora;
> **nenhum UC foi reexecutado** — o bump é o trio reconciliado com a tela nesta data.

# Casos de Uso & Aceite — Documentacao/Index

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Regra G-2: UC declarado sem teste citando o id = órfão.
>
> **Fonte dos casos:** o contrato de paridade `AR-DOC-NNN` da migração Blade→Inertia — **não** o
> `.tsx`. Caso derivado do código é tautológico: passa mesmo quando o comportamento está errado.
> **Persona:** quem lê documentação do sistema é o time ([W], [F], [M], [L], [E]) e quem entra novo.
> Não é tela de cliente final — a Larissa não usa esta superfície.

---

## UC-INDEX-01 · Ler o Guia do Sistema com rail e sumário
- **Persona:** alguém que entrou no time esta semana e precisa entender o sistema sem perguntar pra ninguém.
- **Aceite:** Dado o Guia presente no deploy · Quando abre `/documentacao` · Então vê o conteúdo renderizado, o sumário da página e o rail de documentos, e o payload traz HTML (não markdown cru).
- **Teste:** `tests/Feature/DocumentacaoRouteTest.php` — `UC-INDEX-01 · a capa entrega o Guia convertido NO SERVIDOR…` (lane `ci-sqlite-pest`; chama o controller direto, roda sem banco).
- **Regressão que defende:** conversão de markdown migrar pro cliente, ou o sumário virar manifesto commitado em vez de recalculado (AR-DOC-003, AR-DOC-004).
- **Status: ⬜**

## UC-INDEX-02 · Fonte ausente falha dizendo qual arquivo falta
- **Persona:** [F] investigando por que a documentação sumiu depois de um deploy.
- **Aceite:** Dado que `memory/GUIA-DO-SISTEMA.md` não está no deploy · Quando abre `/documentacao` · Então recebe 503 cuja mensagem **nomeia o arquivo ausente** — não uma página vazia nem um 500 genérico.
- **Teste:** `tests/Feature/DocumentacaoRouteTest.php` — `UC-INDEX-02 · Guia ausente no deploy…` (lane `ci-sqlite-pest`; chama o controller direto, roda sem banco).
- **Regressão que defende:** a falha honesta virar página em branco, que custa uma investigação inteira pra diagnosticar (AR-DOC-002).
- **Status: ⬜**

## UC-INDEX-03 · Trocar de lente mantém a numeração contínua
- **Persona:** [M] que só quer os documentos de operar.
- **Aceite:** Dado o rail com documentos das duas lentes · Quando filtra pela lente `operar` · Então os itens visíveis são numerados 1, 2, 3… **sem buracos**, porque o ordinal conta a ordem visível e não vem de `nav_order`.
- **Teste:** `tests/Feature/DocumentacaoRouteTest.php` — `UC-INDEX-03 · o rail e derivado do frontmatter…` (lane `ci-sqlite-pest`; chama o controller direto, roda sem banco).
- **Regressão que defende:** ordinal passar a sair de `nav_order` — aí filtrar deixa 1, 3, 7 e o leitor conclui que sumiu conteúdo (AR-DOC-012).
- **Status: ⬜**

---

## UC-INDEX-04 · Só o nível Interno abre a documentação · `[T0]`
- **Persona:** dono de uma empresa cliente que digita `/documentacao` no navegador.
- **Aceite:** Dado alguém sem `documentacao.interno.ver`, mesmo com o papel `Admin#{empresa}` · Quando abre a capa, a busca, o programa, os casos de uso ou um documento, exista ele ou não · Então recebe 403 e nenhum título. Com a permissão, ou estando em `administrator_usernames`, abre.
- **Teste:** `tests/Feature/Documentacao/DocumentacaoInternoContratoTest.php` — `UC-INDEX-04` (lane `acessos-pest`, MySQL).
- **Regressão que defende:** trocar a checagem por `can()`, que o `Gate::before` libera ao dono de qualquer empresa.
- **Status: ⬜**

## UC-INDEX-05 · Quem só vê casos por tela não recebe porta fechada
- **Persona:** Maiara — confere pedidos em "Casos de uso por tela" e não tem o nível Interno.
- **Aceite:** Dado alguém só com `documentacao.casos_tela.ver` · Quando abre `/documentacao/casos-por-tela` · Então a tela abre, sem o botão e sem o link para a documentação que ela não alcança.
- **Teste:** `tests/Feature/Documentacao/DocumentacaoInternoContratoTest.php` — `UC-INDEX-05`; o menu da conta em `tests/js/sidebar-configuracoes-sistema.test.tsx`.
- **Status: ⬜**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** documento que perde `nav_group` some do rail sem quebrar a página (AR-DOC-011).
- **[BACKLOG]** a busca deixa de ser oferecida quando o corpus está inacessível (AR-DOC-006).

## Trilha do tempo
- 2026-09-24 · [C] US-DOC-001 onda 2b: os 3 UCs passam a ser defendidos por casos Pest que chamam o controller (rodam em qualquer lane) em vez dos stubs e2e `fixme` de 2026-08-06, que só provavam presença. Status segue ⬜ até o CI registrar a execução.
- 2026-08-06 · [CC] UCs reais escritos a partir do contrato de paridade AR-DOC; persona corrigida (time, não Larissa). Refs: UI-0013 · ADR 0264 G-1/G-2 · ADR 0104.
- 2026-07-11 · [CC] carimbado por criar-tela.mjs — trio nascido junto (charter + casos + teste).
