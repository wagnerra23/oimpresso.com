---
casos: Documentacao/Busca — busca no acervo
irmaos: Busca.charter.md (lei) · memory/requisitos/Documentacao/ANTI-REGRESSAO-documentacao-blade.md (paridade)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-17"
---

# Casos de Uso & Aceite — Documentacao/Busca

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Regra G-2: UC declarado sem teste citando o id = órfão.
>
> **Fonte dos casos:** o contrato de paridade `AR-DOC-NNN` — **não** o `.tsx`. **Persona:** o time
> e quem entra novo. **Prefixo `UC-DOCBUSCA`:** `UC-BUSCA-01..04` já existem em outros `.casos.md`.

---

## UC-DOCBUSCA-01 · Sem índice, a busca diz que não sabe
- **Persona:** [M] buscando um runbook num ambiente sem o corpus sincronizado.
- **Aceite:** Dado o corpus inacessível · Quando busca um termo · Então a tela abre (HTTP 200) dizendo que o índice não está acessível — não "nenhum resultado" e não 503.
- **Teste:** `tests/Feature/DocumentacaoRouteTest.php` — `UC-DOCBUSCA-01 · …` (lane `ci-sqlite-pest`).
- **Regressão que defende:** colapsar "sem índice" em "nada encontrado" (AR-DOC-021).
- **Status: ⬜**

## UC-DOCBUSCA-02 · Termo curto demais não consulta o banco
- **Persona:** quem digita uma letra e aperta Enter.
- **Aceite:** Dado o corpus disponível · Quando busca um termo de 1 caractere · Então volta sem resultados e **nenhuma** consulta ao acervo é emitida.
- **Teste:** `tests/Feature/DocumentacaoRouteTest.php` — `UC-DOCBUSCA-02 · …`.
- **Regressão que defende:** varrer o acervo inteiro por uma letra (AR-DOC-022).
- **Status: ⬜**

## UC-DOCBUSCA-03 · "MCP" e "NFe" acham documento
- **Persona:** [F] procurando a documentação do MCP.
- **Aceite:** Dado um termo abaixo do mínimo do FULLTEXT · Quando busca · Então a consulta usa `MATCH … AGAINST` **ou** `LIKE` no título, ordena por relevância, limita a 25 e aplica o mesmo filtro de acesso do documento.
- **Teste:** `tests/Feature/DocumentacaoRouteTest.php` — `UC-DOCBUSCA-03 · …` (prova a consulta enviada; o sqlite não executa `MATCH`, então o resultado contra o FULLTEXT real é do smoke pós-deploy).
- **Regressão que defende:** tirar o `LIKE` "pra simplificar" e a busca voltar vazia sem erro (AR-DOC-023, AR-DOC-024).
- **Status: ⬜**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** o termo aparece destacado no título e no trecho (o destaque mora no `.tsx`; falta teste de componente — AR-DOC-025).
- **[BACKLOG]** trocar de lente mantém o termo da busca na URL.

## Trilha do tempo
- 2026-12-17 · [CC] trio nascido na onda 4 da US-DOC-001 (charter + casos + teste). Refs: UI-0013 · ADR 0264 G-1/G-2.
