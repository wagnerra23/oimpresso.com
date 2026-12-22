---
id: resources-js-pages-repair-job-sheet-index-casos
casos: Lista de OS · /repair/job-sheet
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — "a lista vem do mesmo endpoint do Blade" e "OS de outro negócio não aparece" valem em qualquer troca do motor da tabela
owner: wagner
autor: "[CL] 2026-09-30"
last_run: "2026-12-22"
---

<!-- REVALIDAÇÃO 2026-12-22 (G-6): a tela mudou em 22/12 (status pelo nome puro). Reli os casos contra a tela de hoje e nenhum muda. Sem rodar teste novo. -->

# Casos de Uso & Aceite — Lista de OS

> Derivados do [Index.charter.md](Index.charter.md), da
> [US-REPA-004](../../../../../memory/requisitos/Repair/SPEC.md)
> (bloco *"Contrato que a tela não pode quebrar"*) e do
> [RUNBOOK-jobsheet-index.md](../../../../../memory/requisitos/Repair/RUNBOOK-jobsheet-index.md),
> mais o contrato real de `JobSheetController::index` — **não** do `.tsx`
> (teste derivado da implementação é tautológico, [§5 2026-06-05](../../../../../memory/proibicoes.md)).
>
> **Status:** ✅ passa (prova no manifesto) · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
>
> Defendidos por [`RepairJobSheetIndexContratoTest`](../../../../../Modules/Repair/Tests/Feature/RepairJobSheetIndexContratoTest.php),
> lane `PHP / Pest (Verticais · MySQL)`, tenant 98.
>
> ⚠️ **O teste nasceu antes destes casos** (2026-09-05, #6879) e já nomeava os UCs. Este arquivo
> fecha o trio: os UCs abaixo são os mesmos ids, agora com o contrato escrito. Nenhum teste foi
> reescrito para caber aqui.
>
> ⚠️ **Até 2026-09-30, metade dos UCs não era medida.** No manifesto
> (`scripts/casos-test-results.json`, gerado 2026-09-29) e no run
> [36571337250](https://github.com/wagnerra23/oimpresso.com/actions/runs/36571337250) da lane, os
> UCs 03, 04 e 06 saíam **`skipped`** — e `skipped` é ausência de medição, nunca aprovação (LC-13).
>
> **Causa medida em 2026-10-01** (sonda no run
> [36849371447](https://github.com/wagnerra23/oimpresso.com/actions/runs/36849371447), não dedução):
> 03/04 mandavam `X-Inertia-Version: test` e recebiam **409** (handshake de versão do Inertia);
> o 06 inseria a OS alheia em `business_id = 98 + 9001`, que não existe, e a FK
> `repair_job_sheets_business_id_foreign` rejeitava. Consertado no próprio teste: versão perguntada
> ao `HandleInertiaRequests`, e fixture própria nos tenants fictícios 98 e 99 (ADR 0358) com âncora
> positiva. Prova no run
> [36851236035](https://github.com/wagnerra23/oimpresso.com/actions/runs/36851236035): os 6 UCs
> `passed`, nenhum `skipped` (asserções no JUnit: 03=9 · 04=3 · 06=5).
>
> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10550). Nada
> do comportamento coberto pelos UCs mudou. Lane `PHP / Pest (Verticais · MySQL)` disparada no branch,
> run [42222751388](https://github.com/wagnerra23/oimpresso.com/actions/runs/42222751388) (verde): `RepairJobSheetIndexContratoTest` 7 testes, 43 asserções, 0 skipped.
>
> **Revalidação 2026-10-02 (thread 02 do playbook Repair, `last_run`).** A tela trocou o header shared
> pelo canon (título 22px). Lane `PHP / Pest (Verticais · MySQL)` no branch, run
> [37040619260](https://github.com/wagnerra23/oimpresso.com/actions/runs/37040619260) (verde): `RepairJobSheetIndexContratoTest` 6 testes, 21 asserções,
> 0 falhas, 0 skipped (01=1 · 02=1 · 03=9 · 04=3 · 05=2 · 06=5).
>
> **Revalidação 2026-10-02 (thread 05 do playbook Repair).** A tela ganhou o recorte em abas e as
> âncoras `data-contract`. Run [37041333904](https://github.com/wagnerra23/oimpresso.com/actions/runs/37041333904) da mesma lane (verde):
> `RepairJobSheetIndexContratoTest` 7 testes, 43 asserções, 0 falhas, 0 skipped (UC-JSIDX-07 = 22).
>
> Os UCs 03/04/06 ficam **🧪**, e não ✅, até o manifesto por-UC ser republicado pelo cron
> (`casos-results-publish`) — ✅ é o veredito do manifesto, não deste arquivo.
---

## UC-JSIDX-01 · Sem permissão de OS, a lista não existe
- **Persona:** usuário do negócio que não trabalha com reparo.
- **Aceite:** Dado usuário sem `superadmin` e sem nenhuma permissão de OS · Quando abro `/repair/job-sheet` · Então **403**, antes de qualquer render.
- **Por que é assim:** o gate do `index()` nega na entrada. O charter não declara o gate — o UC descreve o que o **controller** garante hoje, dito na cara em vez de fingir uma âncora documental.
- **Teste:** `RepairJobSheetIndexContratoTest` — *"UC-JSIDX-01: usuário sem superadmin nem permissão de job_sheet recebe 403"*.
- **Status: ✅** _pass no manifesto (2026-09-29)_

## UC-JSIDX-02 · Flag desligada preserva o Blade legado
- **Persona:** operador de um negócio que ainda não migrou para a tela nova.
- **Aceite:** Dado a flag MWART `repair_job_sheet_index` desligada · Quando abro a lista · Então recebo o Blade legado, sem header `X-Inertia`.
- **Por que é assim:** coexistência opt-in da migração MWART ([ADR 0104](../../../../../memory/decisions/0104-processo-mwart-canonico-unico-caminho.md)); o charter registra o status `live` dentro dessa coexistência.
- **Teste:** `RepairJobSheetIndexContratoTest` — *"UC-JSIDX-02: flag MWART OFF entrega Blade, sem header X-Inertia"*.
- **Status: ✅** _pass no manifesto (2026-09-29)_

## UC-JSIDX-03 · Flag ligada entrega a tela com o que ela precisa
- **Persona:** operador de negócio já migrado.
- **Aceite:** Dado a flag ligada · Quando abro a lista · Então recebo o componente `Repair/JobSheet/Index` com `filters`, `flags` e `datatable_url`.
- **Por que é assim:** o charter manda a tela respeitar as 3 flags vindas do Controller (`is_user_service_staff`, `show_serial_no`, `enable_brand_in_job_sheet`) e buscar a lista em `datatable_url`.
- **Teste:** `RepairJobSheetIndexContratoTest` — *"UC-JSIDX-03: flag MWART ON entrega Inertia Repair/JobSheet/Index com filters, flags e datatable_url"*.
- **Status: 🧪** _passed no run 36851236035 (9 asserções); o manifesto de 2026-09-29 ainda diz `skip`_

## UC-JSIDX-04 · A tela busca no endpoint COMPARTILHADO com o Blade
- **Persona:** ninguém — é armadilha de migração.
- **Aceite:** Dado a flag ligada · Quando a tela é montada · Então `datatable_url` aponta para `route('job-sheet.index')`, o mesmo endpoint que serve o Blade.
- **Por que é assim:** o Automation Hook do charter — *"A lista vem do MESMO endpoint que serve o Blade legado"* — e o contrato da US-REPA-004.
- **Regressão que defende:** apontar a tela para um endpoint exclusivo abre o caminho para alguém "limpar" o ramo `ajax` achando que só a tela o usa.
- **Teste:** `RepairJobSheetIndexContratoTest` — *"UC-JSIDX-04: datatable_url aponta para o endpoint que também serve o Blade"*.
- **Status: 🧪** _passed no run 36851236035 (3 asserções); o manifesto de 2026-09-29 ainda diz `skip`_

## UC-JSIDX-05 · O ramo `ajax` continua vivo com a flag ligada
- **Persona:** operador de qualquer negócio sem a flag — que hoje é a maioria.
- **Aceite:** Dado a flag ligada · Quando chega uma chamada `ajax` · Então a resposta ainda é o envelope DataTables, com a chave `data`.
- **Por que é assim:** o `index()` é triple-mode (DataTables JSON · Inertia · Blade). A US-REPA-004 diz: trocar o motor de dados desta tela **não pode** alterar o ramo `ajax`.
- **Regressão que defende:** se o envelope quebrar, o Blade legado de todo tenant sem a flag para de listar.
- **Teste:** `RepairJobSheetIndexContratoTest` — *"UC-JSIDX-05: com a flag ON, uma chamada ajax ainda devolve o envelope DataTables"*.
- **Status: ✅** _pass no manifesto (2026-09-29)_

## UC-JSIDX-06 · OS de outro negócio não aparece na lista (Tier 0)
- **Persona:** ninguém — a falha seria silenciosa e cruzaria a fronteira de tenant.
- **Aceite:** Dado uma OS do meu negócio e uma OS de outro `business_id` · Quando a lista é carregada · Então a minha aparece e a alheia **não** aparece no payload.
- **Por que é assim:** anti-hook literal do charter — *"Não acessa OS de outro `business_id`"* — [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md), Tier 0 irrevogável.
- **Teste:** `RepairJobSheetIndexContratoTest` — *"UC-JSIDX-06: a listagem ajax não devolve OS de outro business"*.
- **Por que a OS própria entra no aceite:** sem ela, a lista vazia por outro filtro (`permitted_locations()` vazio, recorte "só as minhas OS") faria a ausência da alheia passar por vácuo.
- **Status: 🧪** _passed no run 36851236035 (5 asserções); o manifesto de 2026-09-29 ainda diz `skip`_

## UC-JSIDX-07 · O recorte separa pendentes, concluídas, entrega vencida e todas
- **Persona:** atendente que abre a lista para saber o que ainda está na bancada e o que já passou do prazo prometido ao cliente.
- **Aceite:** Dado OS pendentes com prazo futuro, com prazo vencido e com prazo hoje, e uma OS concluída · Quando escolho a aba · Então:
  - **Pendentes** (default) traz as três pendentes e não a concluída;
  - **Concluídas** traz só a concluída;
  - **Entrega vencida** traz só a pendente com prazo num dia anterior a hoje; a que vence hoje e a concluída ficam fora;
  - **Todas** traz as quatro;
  - sem o parâmetro `recorte` (o que o Blade manda), o endpoint segue devolvendo as pendentes.
- **Por que é assim:** decisão [W] 2026-10-02, textual *"A tela ganha as abas"* — o recorte da rota `rep-folhas` do protótipo e do alvo `repair--jobsheet--index.alvo.json`. "Concluída" = status com `is_completed_status`; "Entrega vencida" = mesma regra do protótipo (`repair-data.jsx`, `atrasada`): pendente com prazo de entrega num dia anterior a hoje. O filtro é do backend, no mesmo endpoint compartilhado (UC-JSIDX-04/05), e herda o mesmo escopo de business, permissão e local.
- **Teste:** `RepairJobSheetIndexContratoTest` — *"UC-JSIDX-07: o recorte filtra pendentes, concluídas, entrega vencida e todas no backend"*.
- **Status: 🧪** _(teste cita o UC e passa — CI `PHP / Pest (Verticais · MySQL)`, run
  [37041333904](https://github.com/wagnerra23/oimpresso.com/actions/runs/37041333904), 2026-10-02: passed, 22 asserções, não pulado)_

## UC-JSIDX-08 · Com status cadastrado, a lista abre
- **Persona:** atendente de uma empresa que já configurou os status de reparo.
- **Aceite:** Dado ao menos 1 status de reparo na empresa · Quando abro `/repair/job-sheet` · Então a tela carrega e o filtro **Status** lista cada status pelo nome.
- **Por que é assim:** a Page lê `filters.status_dropdown` como mapa id → nome. Em 2026-12-01 a lista ficou em branco em produção na empresa 1 assim que ela ganhou status (erro React #31): o controller mandava o envelope `{statuses, template}` de `RepairStatus::forDropdown`. Com zero status o defeito não aparecia, por isso passou despercebido.
- **Teste:** `RepairJobSheetIndexContratoTest` — *"UC-JSIDX-08: com status cadastrado, filters.status_dropdown chega como mapa id => nome"*.
- **Status: 🧪** _(teste novo; veredito vem da lane `PHP / Pest (Verticais · MySQL)`)_

## UC-JSIDX-09 · Achar a OS pelo número, cliente ou aparelho
- **Persona:** atendente com o cliente no balcão perguntando da OS.
- **Aceite:** Dado a lista carregada · Quando digita parte do nº da OS, do nome do cliente ou do aparelho · Então só as linhas que casam ficam, e o rodapé diz "N de M OS". "/" fora de um campo leva o foco à busca. A busca é sobre o que já veio do servidor — o endpoint não muda.
- **Teste:** `tests/js/repair-jobsheet-lista.test.tsx`
- **Status: 🧪**

## UC-JSIDX-10 · Falha ao carregar oferece tentar de novo
- **Persona:** atendente com conexão instável.
- **Aceite:** Dado que a busca das OS falhou · Então a tela explica que a conexão falhou e oferece "Tentar de novo", que refaz a busca com os mesmos filtros.
- **Regressão que defende:** o erro sem saída — a única ação era recarregar a página e perder os filtros.
- **Teste:** `tests/js/repair-jobsheet-lista.test.tsx`
- **Status: 🧪**

## UC-JSIDX-11 · A linha leva à OS certa e mostra o status sem HTML
- **Persona:** atendente que clica no número da OS.
- **Aceite:** Dado a lista · Então cada linha traz o id da OS, o número leva a `/repair/job-sheet/{id}` e o status aparece como texto.
- **Regressão que defende:** o endpoint removia o `id` (todo link ia para `/repair/job-sheet/undefined`, 404) e a coluna Status mostrava a marcação HTML do Blade.
- **Teste:** `RepairJobSheetIndexContratoTest` · `tests/js/repair-jobsheet-lista.test.tsx`
- **Status: 🧪**

## UC-JSIDX-12 · A lista carrega no navegador e cabe em 1280
- **Persona:** atendente que abre a lista num monitor de 1280.
- **Aceite:** Dado um usuário autenticado do negócio · Quando abre `/repair/job-sheet` em 1280 e em 1440 · Então a lista sai do carregando e termina em tabela ou em vazio (nunca no estado de erro), as quatro abas Pendentes, Concluídas, Entrega vencida e Todas aparecem, não há scroll horizontal e não há erro de console.
- **Regressão que defende:** o endpoint compartilhado com o Blade quebrando só dentro do navegador (os testes de Feature não executam o `fetch` da tela).
- **Teste:** `tests/Browser/Repair/JobSheetIndexTest.php`
- **Status: ⬜** _(Pest Browser é só CI; o step nasce advisory em `visual-regression.yml`)_

## UC-JSIDX-13 · A lista não tem violação axe CRITICAL
- **Persona:** atendente com leitor de tela.
- **Aceite:** Dado a lista montada · Quando roda o axe · Então zero violação CRITICAL (`assertNoAccessibilityIssues(level: 0)`, o mesmo piso do UC-RPOE-05).
- **Teste:** `tests/Browser/Repair/JobSheetIndexTest.php`
- **Status: ⬜**

---

## Ainda sem teste (prosa, sem id)

- [BACKLOG] Filtrar por local, status e cliente devolve só as OS daquele recorte — Goal do charter e item do DoD da US-REPA-004; nenhum teste exercita os filtros hoje.
- [BACKLOG] A tela não escreve no banco ao listar — Automation Anti-hook do charter (*"Não escreve no banco"*, *"Não muda status de OS"*); sem teste.
- [BACKLOG] A tela não renderiza as colunas HTML do payload (`action`, `estimated_cost`; `status` virou UC-JSIDX-11) — UX Target do charter (R-OWASP); sem teste.

## Rastreabilidade

| UC | Defendido por | Eixo |
|---|---|---|
| 01 | `RepairJobSheetIndexContratoTest` | permissão |
| 02, 03 | `RepairJobSheetIndexContratoTest` | coexistência MWART (ADR 0104) |
| 04, 05 | `RepairJobSheetIndexContratoTest` | endpoint compartilhado — contrato da US-REPA-004 |
| 06 | `RepairJobSheetIndexContratoTest` | Tier 0 — isolamento (ADR 0093) |
| 07 | `RepairJobSheetIndexContratoTest` | recorte (abas) — decisão [W] 2026-10-02 |
| 09, 10 | `tests/js/repair-jobsheet-lista.test.tsx` | busca local e recuperação de erro |
| 11 | `RepairJobSheetIndexContratoTest` + `tests/js/repair-jobsheet-lista.test.tsx` | link da OS e status legível |
| 12, 13 | `tests/Browser/Repair/JobSheetIndexTest.php` | render no navegador e axe |
