---
casos: Documentacao/Doc — um documento do acervo
irmaos: Doc.charter.md (lei) · memory/requisitos/Documentacao/ANTI-REGRESSAO-documentacao-blade.md (paridade)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-22"
---

# Casos de Uso & Aceite — Documentacao/Doc

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Regra G-2: UC declarado sem teste citando o id = órfão.
>
> **Fonte dos casos:** o contrato de paridade `AR-DOC-NNN` da migração Blade→Inertia — **não** o
> `.tsx`. **Persona:** o time ([W], [F], [M], [L], [E]) e quem entra novo. A Larissa não usa esta superfície.
>
> **Prefixo `UC-DOCLER`, não `UC-DOC`:** `UC-DOC-01..07` já existem em outros `.casos.md`, e id
> casado num corpus global credita o teste de um no outro (§5 2026-09-04).

---

## UC-DOCLER-01 · Abrir um documento do acervo pelo rail
- **Persona:** [F] que segue um link do rail para o runbook de um módulo.
- **Aceite:** Dado um documento de tipo da documentação no corpus · Quando abre `/documentacao/{slug}` · Então recebe o HTML convertido no servidor, o sumário dos títulos, o item marcado no rail (`atual = slug`) e o link para o arquivo no git.
- **Teste:** `tests/Feature/DocumentacaoRouteTest.php` — `UC-DOCLER-01 · …` (lane `ci-sqlite-pest`; cria a tabela do corpus no sqlite e chama o controller direto).
- **Regressão que defende:** conversão de markdown migrar pro cliente, ou o item ativo do rail se perder (AR-DOC-003, AR-DOC-034).
- **Status: ⬜**

## UC-DOCLER-02 · O payload não leva o documento cru
- **Persona:** [W] garantindo que a migração não abriu o que a Blade mantinha no servidor.
- **Aceite:** Dado um documento com `metadata` e `content_md` · Quando a tela é servida · Então `doc` traz só `slug`, `title`, `type`, `module`, `git_path`, `git_sha`, `indexed_at`, `pii_redactions_count` — nunca `content_md`, `metadata`, `scope_required` nem `admin_only`.
- **Teste:** `tests/Feature/DocumentacaoRouteTest.php` — `UC-DOCLER-02 · …`.
- **Regressão que defende:** trocar o molde pelo model inteiro (AR-DOC-051).
- **Status: ⬜**

## UC-DOCLER-03 · Sem corpus, 503; documento fora do acervo, 404
- **Persona:** [F] diagnosticando um link quebrado.
- **Aceite:** Dado o corpus inacessível · Quando abre um documento · Então 503. Dado um slug de `session`/`handoff`, `admin_only` ou com `scope_required` · Quando abre · Então 404 honesto, sem vazar o conteúdo.
- **Teste:** `tests/Feature/DocumentacaoRouteTest.php` — `UC-DOCLER-03 · …`.
- **Regressão que defende:** colapsar os estados de falha num só, ou ampliar o acervo sem decisão (AR-DOC-031, AR-DOC-032).
- **Status: ⬜**

## UC-DOCLER-04 · Link relativo de documento em subpasta resolve
- **Persona:** quem lê um runbook em `memory/requisitos/<Mod>/` e clica num link relativo dele.
- **Aceite:** Dado um documento em subpasta com link relativo a um irmão · Quando a tela é servida · Então o link aponta para o arquivo da pasta do documento, não de `memory/`.
- **Teste:** `tests/Feature/DocumentacaoRouteTest.php` — `UC-DOCLER-04 · …`.
- **Regressão que defende:** a base de resolução voltar a ser `memory/` (AR-DOC-033).
- **Status: ⬜**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** anterior/próximo seguem a ordem visível da lente ativa (o cálculo mora no `.tsx`; falta teste de componente).

## Trilha do tempo
- 2026-12-17 · [CC] trio nascido na onda 3 da US-DOC-001 (charter + casos + teste). Refs: UI-0013 · ADR 0264 G-1/G-2.
