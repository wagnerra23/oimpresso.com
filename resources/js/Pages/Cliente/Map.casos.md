---
id: resources-js-pages-cliente-map-casos
casos: Mapa dos clientes · /contacts/map
irmaos: Map.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o mapa abrir em React e não vazar cliente de outro tenant não muda no refactor.
owner: wagner
last_run: "2026-12-22"
---

> ℹ️ **`last_run` 2026-07-08 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Map.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **2 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- resources/js/Pages/Cliente/Map.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de Uso & Aceite — Mapa dos clientes

> Fase 2 (lanes do Cliente). Âncora comportamental REAL (`ClienteMapInertiaTest`, Pest/CT100) — **não** o `Wave1MapInertiaTest` (source-grep + `@group legacy-quarantine`). Deriva do SDD [§6.4 CU-CLI-14](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md).
>
> ⚖️ **Onde estes UC rodam, e com que força** (medido 2026-07-27): lane `PHP / Pest (Cliente · MySQL)` — [`cliente-pest.yml`](../../../../.github/workflows/cliente-pest.yml), criada 2026-07-27, **advisory** (não está em [`required-checks-baseline.json`](../../../../governance/required-checks-baseline.json): reprova visível, **não bloqueia merge**). **Antes dela** o teste rodava só no nightly do CT 100 e em nenhuma lane de PR. Onde as linhas abaixo dizem "passa no CI", leia-se **passava no nightly**.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC e passa (manifesto não regravado) · ⬜ não verificado · ❌ quebrou.

---

## UC-CMAP-01 · Abrir o mapa dos clientes (React, com as duas listas)
- **Persona:** Larissa — quer ver onde estão os clientes no mapa; abre a tela e vê o mapa + a lista lateral.
- **Aceite:** Dado qualquer empresa, com a chave `MWART_CLIENTE_MAP` ligada ou não (cutover F5 de 2026-10-27; o teste roda com ela desligada) · Quando faço `GET /contacts/map` · Então renderiza Inertia **`Cliente/Map`** (não o Blade `contact.contact_map`) com os props `contacts` (os que têm posição) e `all_contacts` (todos, pra lista pesquisável).
- **Teste:** `tests/Feature/Cliente/ClienteMapInertiaTest.php` — `GET /contacts/map renderiza Inertia Cliente/Map com contacts/all_contacts`.
- **Status: 🧪** — passou com a chave DESLIGADA no run 40496144297 da lane Cliente (2026-10-27, PR #10007); ✅ com o manifesto regravado.

---

## UC-CMAP-02 · O mapa não mostra cliente de outro tenant (Tier 0)
- **Persona:** operador — o mapa só pode plotar/listar clientes do próprio negócio (ADR 0093, Cliente é PII-heavy).
- **Aceite:** Dado um cliente cadastrado em OUTRO `business_id` · Quando abro `/contacts/map` no meu negócio · Então esse cliente estrangeiro **não** aparece em `all_contacts` (o global scope por `business_id` o esconde).
- **Teste:** `tests/Feature/Cliente/ClienteMapInertiaTest.php` — `Tier 0 — o mapa não lista cliente de outro business`.
- **Regressão que defende:** vazamento cross-tenant na listagem do mapa (`Contact::where('business_id')`).
- **Status: ⬜** — adversário trocado para o tenant fictício 99 em 2026-10-27 (antes: a primeira outra empresa do banco); vira 🧪 com o próximo run verde da lane Cliente.

---

## UC-CMAP-03 · A lista vem cortada, avisa disso, e a busca acha qualquer cliente
- **Persona:** operador de uma empresa com milhares de clientes — antes a tela carregava todos de uma vez.
- **Aceite:** Dado mais de 100 clientes · Quando abro o mapa · Então vêm 100, quem tem posição primeiro, e a tela diz "Mostrando 100 de N" · E buscar por nome ou cidade procura em todos.
- **Teste:** `tests/Feature/Cliente/ClienteMapInertiaTest.php` + `tests/js/cliente-mapa.test.tsx` — `UC-CMAP-03`.
- **Status: 🧪**

## UC-CMAP-04 · Cliente sem posição pode ser aberto, e a tela explica
- **Aceite:** Dado um cliente sem latitude e longitude · Quando clico nele · Então ele tem o selo "Sem posição", e no lugar do mapa a tela diz por que não abre · E o cliente aberto continua à vista quando a busca troca a lista.
- **Teste:** `tests/js/cliente-mapa.test.tsx` — `UC-CMAP-04`.
- **Regressão que defende:** a linha ficava desligada; numa empresa sem nenhuma posição registrada, a tela inteira ficava sem uso.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG] Clicar num item seleciona e renderiza o iframe OpenStreetMap** — e2e (iframe embed; provedor trocado de Google em 2026-08-26).
- **[BACKLOG] Cadastrar latitude e longitude** — nenhum formulário React tem o campo `position`; sem ele o mapa não ganha pontos (medido em 2026-12-22). Decisão [W].

## Rastreabilidade (UC → CU do SDD → US do SPEC)

| UC | CU (SDD §6) | US (SPEC) |
|---|---|---|
| UC-CMAP-01 | CU-CLI-14 | — |
| UC-CMAP-02 | CU-CLI-14 · CU-CLI-11 | — |
| UC-CMAP-03 | CU-CLI-14 | — |
| UC-CMAP-04 | CU-CLI-14 | — |

> Coluna US vazia: o mapa **não tem US** entre as 22 do SPEC.

## Como rodar a suíte
1. **Pest:** `docker exec oimpresso-staging php artisan test --filter=ClienteMapInertiaTest` no CT100 (nunca local/Hostinger).
2. **Manifesto:** `npm run casos:results` → 🧪 vira ✅.
3. **Cadência:** rodar ao fim de toda mexida em `Map.tsx` / `ContactController::contactMap`.

## Trilha do tempo
- 2026-10-27 · [CC] cutover F5: tela só React, fallback Blade apagado (sessão mig-nucleo-contatos-geral).
- 2026-07-27 · [CC] chip S-Cliente do passo 5 (agent `sdd-from-source`). **Nenhum UC reescrito.** Lane `PHP / Pest (Cliente · MySQL)` criada (**advisory**) — antes o teste não rodava em lane de PR nenhuma; + ponteiro pro SDD §6.4. Refs: [SDD Cliente](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md) · [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md).
- 2026-07-08 · [CC] criado — Fase 2 (lanes Cliente). Teste-âncora `ClienteMapInertiaTest` (render Inertia + Tier 0) escrito nesta onda. Refs: [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md) G-1/G-2 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
