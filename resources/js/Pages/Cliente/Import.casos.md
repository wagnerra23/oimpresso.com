---
id: resources-js-pages-cliente-import-casos
casos: Importar clientes em massa · /contacts/import
irmaos: Import.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o assistente de importação abrir (não cair no Blade legacy) não muda no refactor.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — Importar clientes em massa

> Fase 2 (lanes do Cliente). Âncora comportamental REAL (`ClienteImportInertiaTest`, Pest/CT100) — **não** o `Wave1ImportInertiaTest` (source-grep + `@group legacy-quarantine`). Deriva do SDD [§6.4 CU-CLI-13](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md).
>
> ⚖️ **Onde este UC roda, e com que força** (medido 2026-07-27): lane `PHP / Pest (Cliente · MySQL)` — [`cliente-pest.yml`](../../../../.github/workflows/cliente-pest.yml), criada 2026-07-27, **advisory** (não está em [`required-checks-baseline.json`](../../../../governance/required-checks-baseline.json): reprova visível, **não bloqueia merge**). **Antes dela** o teste rodava só no nightly do CT 100 e em nenhuma lane de PR. Onde a linha abaixo diz "passa no CI", leia-se **passava no nightly**.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC e passa (manifesto não regravado) · ⬜ não verificado · ❌ quebrou.

---

## UC-CIMP-01 · Abrir o assistente de importação (React, não o Blade velho)
- **Persona:** Larissa — vai importar a base de clientes de uma planilha; abre a tela de importação e vê o assistente moderno.
- **Aceite:** Dado qualquer empresa, com a chave `MWART_CLIENTE_IMPORT` ligada ou não (cutover F5 de 2026-10-27) · Quando faço `GET /contacts/import` · Então renderiza Inertia **`Cliente/Import`** (não o Blade `contact.import`) e o payload traz `zip_available` (banner de aviso se o PHP Zip faltar).
- **Teste:** `tests/Feature/Cliente/ClienteImportInertiaTest.php` — `GET /contacts/import renderiza Inertia Cliente/Import mesmo com a chave desligada`.
- **Regressão que defende:** a volta do Blade legado. Desde 2026-10-27 o teste roda com a chave desligada, e a view `contact.import` foi apagada.
- **Status: 🧪** — passou com a chave DESLIGADA no run 40496144297 da lane Cliente (2026-10-27, PR #10007); ✅ com o manifesto regravado.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG] Baixar o template XLSX (28 colunas)** — exige spec de download no harness.
- **[BACKLOG] Upload valida extensão + retorna count de sucesso/erro** — `postImportContacts` (multipart) exige teste de upload dedicado.
- **[BACKLOG] Banner de erro quando o PHP Zip não está disponível** — assertar `zip_available=false` num ambiente sem a extensão.
- **[BACKLOG] Soltar a planilha no dropzone anexa o arquivo** — `onDrop`/`onDragOver` entregues em 2026-08-18. Exige spec de browser com `DataTransfer` sintético; feature test HTTP não alcança.
- **[BACKLOG] Dropzone alcançável por teclado (Tab + Enter/Espaço abrem o seletor)** — `role="button"` + `tabIndex` + `onKeyDown` entregues em 2026-08-18. Exige spec de browser com axe; é o eixo `a11y_wcag` do scorecard, hoje 74 nesta tela.
- **[BACKLOG] Arquivo de extensão errada solto no dropzone é recusado com aviso** — o `accept` do `<input>` não vale pro drop (`DataTransfer` o ignora); a recusa passou a ser explícita em 2026-08-18. Exige o mesmo harness de browser.

## Rastreabilidade (UC → CU do SDD → US do SPEC)

| UC | CU (SDD §6) | US (SPEC) |
|---|---|---|
| UC-CIMP-01 | CU-CLI-13 | — |

> Coluna US vazia: a US de import (US-CRM-082, com dedupe/preview) está `todo` — o que existe hoje é o assistente básico, sem US própria.

## Como rodar a suíte
1. **Pest:** `docker exec oimpresso-staging php artisan test --filter=ClienteImportInertiaTest` no CT100 (nunca local/Hostinger).
2. **Manifesto:** `npm run casos:results` → 🧪 vira ✅.
3. **Cadência:** rodar ao fim de toda mexida em `Import.tsx` / `ContactController::getImportContacts`.

## Trilha do tempo
- 2026-10-27 · [CC] cutover F5: tela só React, fallback Blade apagado (sessão mig-nucleo-contatos-geral).
- 2026-08-20 · [CC] `last_run` re-bumpado por G-6, 2ª vez no mesmo PR. A revisão do próprio PR achou o `aria-label` estático do dropzone (o leitor de tela nunca anunciava o arquivo anexado) e o conserto tocou o `.tsx` de novo — **eu devia ter bumpado no mesmo commit do fix**, e não bumpei; o gate cobrou. Revalidação por ANÁLISE: o aceite do UC-CIMP-01 fala de rota, flag, componente Inertia e `zip_available`, e o diff de hoje tem **0 ocorrências** desses termos (só label de acessibilidade e a variável que o compõe). `Status: 🧪` **inalterado** — o teste segue sem re-rodar, e bumpar data não promove status.
- 2026-08-18 · [CC] `last_run` bumpado por G-6: `Import.tsx` mudou (Onda 2 — `onDrop`/`onDragOver`, teclado no dropzone, recusa de extensão no drop). **Revalidação por ANÁLISE, não por execução** — e a distinção importa: o UC-CIMP-01 afirma que a rota renderiza Inertia `Cliente/Import` com `zip_available`, e a mudança não toca rota, flag, render nem payload, logo o aceite segue verdadeiro. O teste **não foi re-rodado** nesta sessão (roda no CT 100 / lane advisory `cliente-pest`), e por isso o `Status: 🧪` **fica como está** — bumpar `last_run` não promove status. Os 3 comportamentos novos entraram como `[BACKLOG]` sem id: não têm teste que os defenda, e UC com id sem teste quebraria o G-2.
- 2026-07-27 · [CC] chip S-Cliente do passo 5 (agent `sdd-from-source`). **Nenhum UC reescrito.** Lane `PHP / Pest (Cliente · MySQL)` criada (**advisory**) — antes o teste não rodava em lane de PR nenhuma; + ponteiro pro SDD §6.4. Refs: [SDD Cliente](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md) · [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md).
- 2026-07-08 · [CC] criado — Fase 2 (lanes Cliente). Teste-âncora `ClienteImportInertiaTest` escrito nesta onda (o Wave1* era quarentena/source-grep). Refs: [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md) G-1/G-2.

---

## UC-CIMP-02 · Importar a mesma planilha de clientes de novo não repete · `must`

Importar a mesma planilha de clientes de novo não repete, com ou sem CNPJ, e diz quantos pulou.

- **Teste:** `Modules/Superadmin/Tests/Feature/EmpresaNovaEImportacaoTest.php` — `UC-CIMP-02 · importar a mesma planilha de clientes de novo não repete, com ou sem CNPJ, e diz quantos pulou`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CIMP-03 · Linha com erro desfaz tudo e diz a linha · `must`

Linha com erro desfaz tudo e diz a linha, em português.

- **Teste:** `Modules/Superadmin/Tests/Feature/EmpresaNovaEImportacaoTest.php` — `UC-CIMP-03 · linha com erro desfaz tudo e diz a linha, em português`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CIMP-04 · A planilha leva o bairro · `must`

O modelo que a tela baixa tem 28 colunas e a última é o Bairro, que a NF-e exige; ele chega ao cadastro. A planilha antiga, de 27 colunas, continua entrando.

- **Teste:** `Modules/Superadmin/Tests/Feature/EmpresaNovaEImportacaoTest.php` — `UC-CIMP-04 · o modelo que a tela baixa tem a coluna Bairro, e ele chega ao cadastro; a planilha antiga, sem ela, também entra`.
- **Regressão que defende:** não havia coluna para o bairro, e o modelo que o botão pedia não estava no sistema.

Status: 🧪 — verde em MySQL local em 2027-01-01; o veredito do CI entra no manifesto quando a lane rodar no PR.

## UC-CIMP-05 · O estado da planilha vira sigla, e o que não existe aponta a linha · `must`

"Santa Catarina" entra como SC. O que não é estado para a importação, e nada entra: a mensagem traz de uma vez todos os valores errados e as linhas de cada um, contadas sem o cabeçalho, e aparece na própria tela de importar. Linha com outro país guarda o estado de lá.

- **Teste:** `tests/Feature/Cliente/EstadoDoClienteTest.php` — `UC-CIMP-05`.
- **Regressão que defende:** a planilha gravava qualquer texto como estado, e a nota recusava depois.

Status: 🧪 — verde em MySQL local em 2027-01-01; o veredito do CI entra no manifesto quando a lane rodar no PR.

## UC-CIMP-06 · Arquivo que não abre: a tela diz o que fazer, e nunca mostra texto do programa · `must`

Arquivo estragado, vazio, só com o cabeçalho ou que não chegou tem frase própria. Erro inesperado tem uma frase só, e o detalhe fica no registro. Em todos, nada entra.

- **Teste:** `tests/Feature/Cliente/EstadoDoClienteTest.php` — `UC-CIMP-06`.
- **Regressão que defende:** a mensagem da biblioteca, em inglês e com o caminho da pasta do servidor, ia para a tela.

Status: 🧪 — verde em MySQL local em 2027-01-01; o veredito do CI entra no manifesto quando a lane rodar no PR.
